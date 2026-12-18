<?php
namespace App\Controllers;

use App\Config\Database;
use App\Services\AuthService;
use App\Services\WalletService;
use App\Services\AuditService;
use DomainException;

class PartnerController extends DistributorController
{
    private function rows($sql, ...$args): array
    {
        $stmt = Database::getConnection()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function index(): void
    {
        $db = Database::getConnection();
        $id = AuthService::id();
        $admin = AuthService::isAdmin();
        $role = $admin ? 'ADMIN' : 'DISTRIBUTOR';
        if (!$this->rows("SELECT id FROM users WHERE id=? AND role=? AND status='ACTIVE'", $id, $role)) {
            http_response_code(403);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
                    throw new DomainException('Refresh the page and retry.');
                }
                $db->beginTransaction();
                $this->change($id, $admin, $_POST);
                $db->commit();
                $_SESSION['flash_success'] = ($_POST['action'] ?? '') === 'promote'
                    ? 'रिटेलर अब डिस्ट्रीब्यूटर है। नए डैशबोर्ड के लिए दोबारा लॉगिन करें।'
                    : 'Saved successfully.';
            } catch (\Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                if (!$e instanceof DomainException) error_log($e->getMessage());
                $_SESSION['flash_error'] = $e instanceof DomainException ? $e->getMessage() : 'Unable to save. Check for duplicate requests or references.';
            }
            header('Location: /partners', true, 303);
            exit;
        }

        $base = $db->query("SELECT distributor_commission FROM data_types WHERE code='pan_card'")->fetchColumn();
        $selfEnabled = $db->query("SELECT setting_value FROM settings WHERE setting_key='pan_self_commission'")->fetchColumn() !== '0';
        if ($admin) $correctionRates = \App\Services\PanCorrection::pricing();
        $partners = $this->rows("SELECT u.id,u.name,u.status,r.amount,COUNT(a.id) total,
            SUM(IF(a.user_id=u.id,1,0)) own_count,
            SUM(IF(a.user_id=u.id AND a.is_commission_paid=1,a.commission_credited,0)) own_paid,
            SUM(IF(a.user_id=u.id AND a.app_ref NOT LIKE 'WB-COR-%' AND a.is_commission_paid=0 AND a.is_refunded=0 AND a.fee_debited>=5 AND a.status NOT IN ('REJECTED','COMPLETED'),1,0)) own_pending,
            SUM(IF(a.app_ref LIKE 'WB-COR-%' AND a.is_commission_paid=0 AND a.is_refunded=0 AND a.status NOT IN ('REJECTED','COMPLETED') AND (a.user_id<>u.id OR ?=1),a.commission_credited,0)) correction_pending,
            SUM(IF(a.status='COMPLETED',1,0)) completed,
            SUM(IF(a.is_commission_paid=1,a.commission_credited,0)) earned,
            SUM(IF(a.user_id<>u.id AND a.app_ref NOT LIKE 'WB-COR-%' AND a.is_commission_paid=0 AND a.is_refunded=0 AND a.status NOT IN ('REJECTED','COMPLETED'),1,0)) waiting
            FROM users u LEFT JOIN distributor_rates r ON r.user_id=u.id
            LEFT JOIN applications a ON a.distributor_id=u.id AND a.data_type_id=(SELECT id FROM data_types WHERE code='pan_card')
            WHERE u.role='DISTRIBUTOR' AND (?=1 OR u.id=?)
            GROUP BY u.id,u.name,u.status,r.amount ORDER BY u.name", (int)$selfEnabled,(int)$admin,$id);
        $requests = $this->rows("SELECT p.*,u.name FROM distributor_requests p JOIN users u ON u.id=p.user_id
            WHERE (?=1 OR p.user_id=?) ORDER BY p.state='PENDING' DESC,p.id DESC", (int)$admin,$id);
        if (!$admin) {
            $balance = WalletService::getBalance($id);
            $team = $this->rows("SELECT id,name FROM users WHERE parent_distributor_id=? AND role='USER' AND status='ACTIVE'", $id);
            $income = $this->rows("SELECT SUM(IF(w.created_at>=CURDATE(),w.amount,0)) today,SUM(w.amount) monthly
                FROM wallet_transactions w JOIN applications a ON a.id=w.reference_id JOIN data_types d ON d.id=a.data_type_id
                WHERE w.user_id=? AND w.type='COMMISSION_CREDIT' AND w.reference_type='APPLICATION' AND w.status='SUCCESS'
                AND d.code='pan_card' AND a.is_commission_paid=1 AND w.created_at>=DATE_FORMAT(NOW(),'%Y-%m-01')",$id)[0];
        }
        require dirname(__DIR__).'/Views/distributor/partners.php';
    }

    private function change(int $id, bool $admin, array $post): void
    {
        $db = Database::getConnection();
        $action = $post['action'] ?? '';
        $target = (int)($post['target'] ?? 0);
        $amount = trim($post['amount'] ?? '');
        if (!$this->rows("SELECT id FROM users WHERE id=? AND role=? AND status='ACTIVE' FOR UPDATE",$id,$admin?'ADMIN':'DISTRIBUTOR')) {
            throw new DomainException('Account unavailable.');
        }
        if (in_array($action,['transfer','withdraw','base','rate'],true) && !($action==='rate' && $amount==='')) {
            if (!preg_match('/^[0-9]{1,7}(\.[0-9]{1,2})?$/D',$amount) || (float)$amount<=0) {
                throw new DomainException('Enter a positive amount with up to two decimal places.');
            }
        }
        if ($admin && $action==='correction_bulk') {
            \App\Services\PanCorrection::saveRates($post['rates'] ?? []);
        } elseif ($admin && $action==='correction_rate') {
            \App\Services\PanCorrection::save($post);
        } elseif ($admin && $action==='self_rate') {
            $enabled = isset($post['enabled']) ? '1' : '0';
            $db->prepare("INSERT INTO settings(setting_key,setting_value) VALUES ('pan_self_commission',?)
                ON DUPLICATE KEY UPDATE setting_value=?")->execute([$enabled,$enabled]);
            $amount = $enabled;
        } elseif ($admin && $action==='promote') {
            $mobile = preg_replace('/[\s-]+/', '', (string)($post['mobile'] ?? ''));
            if (!preg_match('/^(?:\+?91)?([0-9]{10})$/D', $mobile, $match)) {
                throw new DomainException('रजिस्टर्ड मोबाइल नंबर के 10 अंक डालें।');
            }
            $number = $match[1];
            $matches = $this->rows("SELECT id,role,status,parent_distributor_id FROM users
                WHERE mobile IN (?,?,?) FOR UPDATE", $number, '91'.$number, '+91'.$number);
            if (!$matches) throw new DomainException('इस मोबाइल नंबर से कोई अकाउंट नहीं मिला।');
            if (count($matches) !== 1) throw new DomainException('इस नंबर से कई अकाउंट मिले। Users में नंबर जाँचें।');
            $retailer = $matches[0];
            if ($retailer['role'] === 'DISTRIBUTOR') throw new DomainException('यह अकाउंट पहले से डिस्ट्रीब्यूटर है।');
            if ($retailer['role'] !== 'USER') throw new DomainException('यह अकाउंट रिटेलर नहीं है।');
            if ($retailer['status'] !== 'ACTIVE') throw new DomainException('पहले रिटेलर का अकाउंट एक्टिव करें।');
            if ($retailer['parent_distributor_id'] !== null) {
                throw new DomainException('यह रिटेलर पहले से किसी डिस्ट्रीब्यूटर से जुड़ा है। Users → Detail में Distributor को None (Direct) करके सेव करें।');
            }
            $target = (int)$retailer['id'];
            $stmt = $db->prepare("UPDATE users SET role='DISTRIBUTOR' WHERE id=? AND role='USER' AND status='ACTIVE' AND parent_distributor_id IS NULL");
            $stmt->execute([$target]);
            if (!$stmt->rowCount()) throw new DomainException('Use an active independent retailer ID.');
        } elseif ($admin && in_array($action,['rate','base'],true)) {
            $pan = $this->rows("SELECT fee_amount FROM data_types WHERE code='pan_card' FOR UPDATE");
            if (!$pan || (float)$amount > $pan[0]['fee_amount']) throw new DomainException('Check PAN setup and fee.');
            if ($action==='base') {
                $db->prepare("UPDATE data_types SET distributor_commission=? WHERE code='pan_card'")->execute([$amount]);
            } else {
                if (!$this->rows("SELECT id FROM users WHERE role='DISTRIBUTOR' AND id=?",$target)) throw new DomainException('Invalid distributor.');
                $db->prepare("DELETE FROM distributor_rates WHERE user_id=?")->execute([$target]);
                if ($amount!=='') $db->prepare("INSERT INTO distributor_rates VALUES (?,?)")->execute([$target,$amount]);
            }
        } elseif (!$admin && in_array($action,['transfer','withdraw'],true)) {
            $token = $post['token'] ?? '';
            if (!preg_match('/^[a-f0-9]{32}$/D',$token)) throw new DomainException('Refresh the form.');
            $transfer = $action==='transfer';
            $dest = trim($post['upi'] ?? '');
            if ($transfer) {
                if ($target===$id || !$this->rows("SELECT id FROM users WHERE id=? AND parent_distributor_id=? AND role='USER' AND status='ACTIVE' FOR UPDATE",$target,$id)) throw new DomainException('Choose your own active retailer.');
                $dest = 'Retailer #'.$target;
            } elseif (!preg_match('/^[\w.-]{2,80}@[a-zA-Z0-9]{2,30}$/D',$dest)) {
                throw new DomainException('Enter a valid UPI ID.');
            }
            $db->prepare("INSERT INTO distributor_requests(user_id,token,amount,destination,state) VALUES(?,?,?,?,?)")
                ->execute([$id,$token,$amount,$dest,$transfer?'TRANSFERRED':'PENDING']);
            $ref = $db->lastInsertId();
            if ((float)WalletService::getOrCreateWallet($id)['balance']<(float)$amount) throw new DomainException('Insufficient balance.');
            WalletService::debit($id,$amount,'ADMIN_ADJUSTMENT','DISTRIBUTOR',$ref,"partner-out-$ref",$transfer?"Transfer to $dest":"Withdrawal #$ref",$transfer?'रिटेलर ट्रांसफर':'निकासी अनुरोध',null,$id);
            if ($transfer) WalletService::credit($target,$amount,'ADMIN_ADJUSTMENT','DISTRIBUTOR',$ref,"partner-in-$ref","From distributor #$id",'डिस्ट्रीब्यूटर से प्राप्त',null,$id);
        } elseif ($admin && in_array($action,['paid','reject'],true)) {
            $row = $this->rows("SELECT * FROM distributor_requests WHERE id=? AND state='PENDING' FOR UPDATE",$target)[0] ?? null;
            if (!$row) throw new DomainException('Request unavailable or already processed.');
            $receipt = null;
            if ($action==='paid') {
                $receipt = trim($post['receipt'] ?? '');
                if (!preg_match('/^[A-Za-z0-9-]{6,80}$/D',$receipt)) throw new DomainException('Enter the payment reference.');
            } else {
                WalletService::credit($row['user_id'],$row['amount'],'REFUND_CREDIT','DISTRIBUTOR',(string)$target,"partner-return-$target","Withdrawal #$target rejected",'निकासी वापस',null,$id);
            }
            $db->prepare("UPDATE distributor_requests SET state=?,receipt=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?")
                ->execute([$receipt?'PAID':'REJECTED',$receipt,$id,$target]);
        } else {
            throw new DomainException('Invalid action.');
        }
        AuditService::log('PARTNER_'.strtoupper($action),'USER',(string)$id,['target'=>$target,'amount'=>$amount,'request'=>$ref??null]);
    }
}
