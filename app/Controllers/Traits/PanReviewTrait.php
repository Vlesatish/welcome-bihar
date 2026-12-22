<?php
namespace App\Controllers\Traits;

use App\Services\AuthService;
use App\Services\NotificationService;
use App\Services\ApplicationCodeFieldService;
use DomainException;
use PDO;

trait PanReviewTrait
{
    private const DOCUMENTS = [
        'photo'=>'Photo', 'signature'=>'Signature', 'aadhar_card'=>'Aadhaar card',
        'pan_form'=>'DOB proof', 'old_pan'=>'Old PAN card'
    ];

    private function checkDuplicate(int $type, string $aadhaar, ?string $pan): void
    {
        // Serialize the check and insert even when the identifier has no rows yet.
        $lock = $this->db->prepare("SELECT id FROM data_types WHERE id=? AND code='pan_card' FOR UPDATE");
        $lock->execute([$type]);
        if (!$lock->fetchColumn()) throw new DomainException('PAN service unavailable.');
        if ($pan !== null) {
            $query = $this->db->prepare("SELECT a.id FROM applications a
                JOIN application_field_values f ON f.application_id=a.id AND f.field_name='existing_pan'
                WHERE a.data_type_id=? AND a.app_ref LIKE 'WB-COR-%' AND f.field_value=?
                AND a.status NOT IN ('REJECTED','COMPLETED') AND a.is_refunded=0 LIMIT 1");
            $query->execute([$type,$pan]);
            if ($query->fetchColumn()) throw new DomainException('इस PAN का करेक्शन पहले से चल रहा है। नई फीस नहीं काटी गई।');
        } else {
            $query = $this->db->prepare("SELECT id FROM applications WHERE data_type_id=? AND applicant_identifier=?
                AND app_ref NOT LIKE 'WB-COR-%' AND status<>'REJECTED' AND is_refunded=0 LIMIT 1");
            $query->execute([$type,$aadhaar]);
            if ($query->fetchColumn()) throw new DomainException('इस आधार पर नया PAN आवेदन पहले से दर्ज है। नई फीस नहीं काटी गई।');
        }
    }

    public function reviewDocuments(): void
    {
        $url = self::listUrl(false);
        try {
            if (!AuthService::check() || !AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
                throw new DomainException('Please sign in and refresh the page.');
            }
            $url = $this->changeDocuments($_POST);
            $_SESSION['flash_success'] = isset($_POST['resubmit']) ? 'दस्तावेज दोबारा जमा हुए। कोई फीस नहीं कटी।' : 'दस्तावेज सुधारने का अनुरोध भेजा गया।';
        } catch (\Throwable $e) {
            if (!$e instanceof DomainException) error_log($e->getMessage());
            $_SESSION['flash_error'] = $e instanceof DomainException ? $e->getMessage() : 'दस्तावेज सेव नहीं हुए। फाइल का प्रकार और साइज़ जाँचें।';
            $url = self::listUrl(!empty($_POST['correction']));
        }
        header('Location: '.$url,true,303);
        exit;
    }

    private function changeDocuments(array $post): string
    {
        $db = $this->db;
        $id = (int)($post['application_id'] ?? 0);
        $user = AuthService::user();
        if (!$user || $user['status'] !== 'ACTIVE') throw new DomainException('Inactive account.');
        $uid = (int)$user['id'];
        $tracked = [];
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT a.* FROM applications a JOIN data_types d ON d.id=a.data_type_id
                WHERE a.id=? AND d.code='pan_card' FOR UPDATE");
            $stmt->execute([$id]);
            $app = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$app || $app['is_refunded'] || $app['is_commission_paid'] || !in_array($app['status'],['PENDING','IN_PROCESS','UNDER_REVIEW'],true)) {
                throw new DomainException('This application cannot be changed.');
            }
            $correction = str_starts_with($app['app_ref'],'WB-COR-');
            $url = self::listUrl($correction);
            $owner = (int)$app['user_id'];
            $read = $db->prepare("SELECT field_value FROM application_field_values WHERE application_id=? AND field_name='pan_objection'");
            $read->execute([$id]);
            $open = $read->fetchColumn();
            $insert = $db->prepare("INSERT INTO application_field_values(application_id,field_name,field_value) VALUES (?,?,?)");
            $delete = $db->prepare("DELETE FROM application_field_values WHERE application_id=? AND field_name=?");
            if (isset($post['resubmit'])) {
                if (!$open || $uid !== $owner) throw new DomainException('Only the applicant can resubmit an open request.');
                $request = json_decode($open,true,512,JSON_THROW_ON_ERROR);
                if (($post['ticket'] ?? '') !== $request['ticket']) throw new DomainException('Refresh the application list.');
                foreach ($request['docs'] as $key) {
                    $allowed = in_array($key,['photo','signature'],true) ? ['jpg','jpeg','png'] : ['jpg','jpeg','png','pdf'];
                    $path = $this->saveUploadedDocument($key,self::DOCUMENTS[$key],$allowed,2,$tracked);
                    if (!$path) throw new DomainException('Upload required: '.self::DOCUMENTS[$key]);
                    $update = $db->prepare("UPDATE application_field_values SET field_value=? WHERE application_id=? AND field_name=?");
                    $update->execute([$path,$id,$key]);
                    if (!$update->rowCount()) $insert->execute([$id,$key,$path]);
                }
                $delete->execute([$id,'pan_objection']);
                $next = 'PENDING';
                $note = 'Documents resubmitted: '.implode(', ', $request['docs']);
                $recipient = (int)$request['staff'];
                $title = 'PAN documents resubmitted';
            } else {
                if ($uid === $owner || !(AuthService::isAdmin() || (AuthService::isOperator() && AuthService::canOperatorAccessApplication($uid,$id)))) {
                    throw new DomainException('Access denied.');
                }
                if ($open) throw new DomainException('An objection is already open.');
                $docs = array_keys(array_intersect_key(self::DOCUMENTS,array_flip((array)($post['docs'] ?? []))));
                $reason = trim($post['reason'] ?? '');
                if (!$docs || (!$correction && in_array('old_pan',$docs,true)) || $reason==='' || mb_strlen($reason)>500) {
                    throw new DomainException('दस्तावेज चुनें और 500 अक्षरों के अंदर कारण लिखें।');
                }
                $insert->execute([$id,'pan_objection',json_encode(['docs'=>$docs,'reason'=>$reason,'staff'=>$uid,'ticket'=>bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR)]);
                $next = 'UNDER_REVIEW';
                $note = 'Document objection ('.implode(', ',$docs).'): '.$reason;
                $recipient = $owner;
                $title = 'PAN document objection';
            }
            $db->prepare("UPDATE applications SET status=?,updated_at=NOW() WHERE id=?")->execute([$next,$id]);
            $db->prepare("INSERT INTO application_status_history(application_id,from_status,to_status,actor_user_id,actor_name,actor_role,remarks)
                VALUES(?,?,?,?,?,?,?)")->execute([$id,$app['status'],$next,$uid,$user['name'],$user['role'],$note]);
            NotificationService::create($recipient,$title,$app['app_ref'].' · '.$title,'INFO',$url.'?search='.urlencode($app['app_ref']));
            $db->commit();
            if (!$correction) {
                \App\Services\PanCardApiService::dispatchPartnerWebhook(
                    $db,
                    $id,
                    $next === 'UNDER_REVIEW' ? 'pan_card.objection' : 'pan_card.resubmitted'
                );
            }
            return $url;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            ApplicationCodeFieldService::cleanupTrackedFiles($tracked);
            throw $e;
        }
    }
}
