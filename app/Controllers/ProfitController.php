<?php
namespace App\Controllers;

use App\Config\Database;
use App\Services\AuthService;
use App\Services\AuditService;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

final class ProfitController
{
    public function index(): void
    {
        $user = AuthService::user();
        if (!$user || $user['role'] !== 'ADMIN' || $user['status'] !== 'ACTIVE') {
            http_response_code(403);
            return;
        }
        $db = Database::getConnection();
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
        $date = self::parseDate($_GET['date'] ?? '') ?? $today;
        $first = $date->modify('first day of this month');
        $end = $first->modify('+1 month');
        $services = ['new'=>'New PAN', 'correction'=>'PAN Correction'];
        foreach ($db->query("SELECT id,name_en FROM data_types WHERE code <> 'pan_card' ORDER BY name_en") as $type) {
            $services['s'.$type['id']] = $type['name_en'];
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
                    throw new DomainException('Refresh the page and retry.');
                }
                $day = self::parseDate($_POST['day'] ?? '');
                $key = $_POST['service'] ?? '';
                if (!$day || (!isset($services[$key]) && $key !== 'expense')) {
                    throw new DomainException('Select a valid date and service.');
                }
                $amount = trim($_POST['amount'] ?? '');
                if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$amount)) {
                    throw new DomainException('Enter a non-negative amount with up to two decimal places.');
                }
                $setting = 'profit.'.$key.'.'.$day->format('Y-m-d');
                $save = $db->prepare("INSERT INTO settings(setting_key,setting_value,setting_group)
                    VALUES(?,?,'PROFIT') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
                $save->execute([$setting,$amount]);
                AuditService::log('PROFIT_SETTING','SETTING',$setting,['amount'=>$amount]);
                $date = $day;
                $_SESSION['flash_success'] = 'Saved. The report has been recalculated.';
            } catch (DomainException $e) {
                $_SESSION['flash_error'] = $e->getMessage();
            }
            header('Location: /admin/profit?date='.$date->format('Y-m-d'), true, 303);
            exit;
        }

        $selected = $date->format('Y-m-d');
        $rates = $expenses = [];
        $settings = $db->prepare("SELECT setting_key,setting_value FROM settings WHERE setting_key LIKE 'profit.%'
            AND (setting_key NOT LIKE 'profit.expense.%' OR setting_key LIKE ?) ORDER BY setting_key");
        $settings->execute(['profit.expense.'.$date->format('Y-m').'%']);
        foreach ($settings as $row) {
            [, $service, $day] = explode('.',$row['setting_key'],3);
            $paise = (int)round((float)$row['setting_value']*100);
            if ($service === 'expense') $expenses[$day] = $paise;
            else $rates[$service][$day] = $paise;
        }
        $report = self::report($db,$first,$end,$rates,$expenses);
        require dirname(__DIR__).'/Views/admin/profit.php';
    }

    private static function parseDate($value): ?DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^20\d\d-\d\d-\d\d$/D',$value)) return null;
        $day = DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Kolkata'));
        return $day && $day->format('Y-m-d') === $value ? $day : null;
    }

    public static function rateOn(array $rates, string $day): ?int
    {
        $value = null;
        foreach ($rates as $start=>$rate) {
            if ($start > $day) break;
            $value = $rate;
        }
        return $value;
    }

    // All monetary calculations use integer paise. Never count top-ups or wallet transfers.
    public static function report(PDO $db, DateTimeImmutable $first, DateTimeImmutable $end, array $rates, array $expenses): array
    {
        $empty = ['count'=>0,'fees'=>0,'commission'=>0,'cost'=>0,'expense'=>0,'missing'=>0,'net'=>0];
        $days = $byService = [];
        $month = $empty;
        for ($d=$first; $d<$end; $d=$d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            $days[$key] = $empty;
            $days[$key]['expense'] = $expenses[$key] ?? 0;
        }
        $query = $db->prepare("SELECT DATE(a.completed_at) AS day_key,
            CASE WHEN d.code <> 'pan_card' THEN CONCAT('s',d.id)
                 WHEN a.app_ref LIKE 'WB-COR-%' THEN 'correction' ELSE 'new' END AS service_key,
            COUNT(*) AS n, SUM(a.fee_debited) AS fees,
            SUM(IF(a.is_commission_paid=1,a.commission_credited,0)) AS commission
            FROM applications a JOIN data_types d ON d.id=a.data_type_id
            WHERE a.status='COMPLETED' AND a.is_refunded=0 AND a.completed_at>=? AND a.completed_at<?
            GROUP BY day_key,service_key");
        $query->execute([$first->format('Y-m-d'),$end->format('Y-m-d')]);
        foreach ($query as $row) {
            $day = $row['day_key'];
            $key = $row['service_key'];
            $rate = self::rateOn($rates[$key] ?? [],$day);
            $n = (int)$row['n'];
            $byService[$key] ??= $empty;
            $values = ['count'=>$n,'fees'=>(int)round($row['fees']*100),
                'commission'=>(int)round($row['commission']*100),
                'cost'=>($rate ?? 0)*$n,'missing'=>$rate===null ? $n : 0];
            foreach ($values as $field=>$value) {
                $days[$day][$field] += $value;
                $byService[$key][$field] += $value;
            }
        }
        foreach ($days as $day=>$values) {
            foreach ($values as $field=>$value) $month[$field] += $value;
        }
        $finish = static function(array $row): array {
            $row['net'] = $row['missing'] ? null : $row['fees']-$row['commission']-$row['cost']-$row['expense'];
            return $row;
        };
        return ['days'=>array_map($finish,$days),'services'=>array_map($finish,$byService),'month'=>$finish($month)];
    }
}
