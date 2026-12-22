<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Config;
use App\Config\Database;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\NotificationService;
use App\Services\RationCardApiService;
use App\Services\WalletService;
use Exception;
use PDO;

/**
 * Controller: New Ration Card Application (Bihar Smart PDS 2.0) + Chrome Extension Auto-Pilot API
 */
class RationCardController
{
    private PDO $db;

    public const OCCUPATIONS = [
        'HOUSE WIFE',
        'LABOUR',
        'AGRICULTURE LABOUR',
        'FARMER/ZAMINDAR',
        'BUSINESS',
        'SELF EMPLOYED',
        'SHOP KEEPER',
        'PRIVATE SERVICE',
        'GOVT. SERVICE',
        'TEACHER',
        'RETIRED',
        'UNEMPLOYED',
        'OTHER',
        'NOT AVAILABLE',
    ];

    public const QUALIFICATIONS = [
        '8th Pass',
        '10th Pass (Matriculation/SSC)',
        '12th Pass (HSC/Intermediate)',
        'Primary Education',
        'Middle School',
        'Higher Secondary (11th-12th)',
        'High School Diploma',
        'No Formal Education',
        'Diploma Holder',
        'Graduate (Bachelor\'s Degree)',
        'Bachelor of Arts',
        'Bachelor of Science',
        'Associate Degree in Arts',
        'Postgraduate (Master\'s Degree)',
        'Master of Business Administration',
        'Professional Certifications',
        'Doctorate (PhD)',
        'Doctor of Philosophy',
        'Others',
    ];

    public const CASTE_CATEGORIES = [
        '1-अनुसूचित जनजाति',
        '2-अनुसूचित जाती',
        '3-अत्यंत पिछड़ा वर्ग',
        '4-सामान्य वर्ग',
        '5-पिछड़ा वर्ग',
    ];

    public const MARITAL_STATUSES = [
        'Married',
        'Unmarried',
        'Widow / Widower',
        'Divorced',
        'Separated',
        'Not Available',
    ];

    public const GENDERS = [
        'F' => 'F (Female)',
        'M' => 'M (Male)',
        'T' => 'T (Transgender)',
        'N' => 'N (Not Specified)',
    ];

    public const RELATIONSHIPS = [
        'HUSBAND',
        'WIFE',
        'SON',
        'DAUGHTER',
        'FATHER',
        'MOTHER',
        'BROTHER',
        'SISTER',
        'DAUGHTER IN LAW',
        'SON IN LAW',
        'FATHER IN LAW',
        'MOTHER IN LAW',
        'BROTHER IN LAW',
        'SISTER IN LAW',
        'GRANDSON',
        'GRANDDAUGHTER',
        'OTHER',
    ];

    public const BIHAR_DISTRICTS = [
        'Araria', 'Arwal', 'Aurangabad', 'Banka', 'Begusarai', 'Bhagalpur', 'Bhojpur', 'Buxar',
        'Darbhanga', 'Gaya', 'Gopalganj', 'Jamui', 'Jehanabad', 'Kaimur (Bhabua)', 'Katihar',
        'Khagaria', 'Kishanganj', 'Lakhisarai', 'Madhepura', 'Madhubani', 'Munger', 'Muzaffarpur',
        'Nalanda', 'Nawada', 'Pashchim Champaran', 'Patna', 'Purba Champaran', 'Purnia', 'Rohtas',
        'Saharsa', 'Samastipur', 'Saran', 'Sheikhpura', 'Sheohar', 'Sitamarhi', 'Siwan', 'Supaul',
        'Vaishali',
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public static function getSettings(): array
    {
        return RationCardApiService::getSettings(Database::getConnection());
    }

    private function requireAllowedUser(): array
    {
        if (!AuthService::check()) {
            header('Location: /login');
            exit;
        }
        $user = AuthService::user();
        $role = $user['role'] ?? '';
        $activeMode = AuthService::activePortalMode();
        $allowed = ($role === 'ADMIN')
            || ($role === 'DISTRIBUTOR')
            || ($role === 'USER' && $activeMode !== 'OPERATOR');

        if (!$allowed) {
            header('Location: /admin/dashboard');
            exit;
        }
        return $user;
    }

    private function sendCorsHeaders(string $methods = 'GET, POST, OPTIONS'): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: ' . $methods);
        header('Access-Control-Allow-Headers: Content-Type, X-Worker-Key, X-CSRF-Token, Accept');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    private function getConfiguredWorkerKey(): string
    {
        $key = trim((string)Config::get('PAN_WORKER_API_KEY', ''));
        if ($key !== '' && (str_starts_with($key, 'change-me') || str_starts_with($key, 'GENERATE_SECURE'))) {
            $key = '';
        }
        if ($key === '') {
            try {
                $stmt = $this->db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'pan_worker_api_key' LIMIT 1");
                $stmt->execute();
                $key = trim((string)($stmt->fetchColumn() ?: ''));
            } catch (\Throwable $e) {
                $key = '';
            }
        }
        if ($key !== '' && (str_starts_with($key, 'change-me') || str_starts_with($key, 'GENERATE_SECURE'))) {
            $key = '';
        }
        return $key;
    }

    private function requireWorkerOrAdminAuth(): void
    {
        $configured = $this->getConfiguredWorkerKey();
        $provided = trim((string)($_SERVER['HTTP_X_WORKER_KEY'] ?? $_SERVER['REDIRECT_HTTP_X_WORKER_KEY'] ?? ''));
        if ($provided === '' && function_exists('getallheaders')) {
            $hdrs = getallheaders();
            if (is_array($hdrs)) {
                foreach ($hdrs as $k => $v) {
                    if (strcasecmp((string)$k, 'X-Worker-Key') === 0) {
                        $provided = trim((string)$v);
                        break;
                    }
                }
            }
        }
        if ($provided === '') {
            $provided = trim((string)($_GET['worker_key'] ?? ''));
        }

        if ($configured !== '' && $provided !== '' && hash_equals($configured, $provided)) {
            return;
        }

        if (AuthService::check() && AuthService::isAdmin()) {
            return;
        }

        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Unauthorized: invalid X-Worker-Key.']);
        exit;
    }

    private function json(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function saveSingleUpload(array $fileInfo, string $prefix, array $allowedExts, int $maxMb, array &$trackedFiles): ?string
    {
        return RationCardApiService::saveSingleUpload($fileInfo, $prefix, $allowedExts, $maxMb, $trackedFiles);
    }

    /**
     * GET /services/ration-card
     */
    public function index(): void
    {
        $user = $this->requireAllowedUser();
        $isAdmin = (($user['role'] ?? '') === 'ADMIN');
        $cfg = self::getSettings();
        $serviceEnabled = (bool)$cfg['enabled'];
        $serviceFee = (float)$cfg['fee'];
        $walletBalance = WalletService::getBalance((int)$user['id']);
        $csrfToken = AuthService::generateCsrfToken();

        require dirname(__DIR__) . '/Views/user/ration_card.php';
    }

    /**
     * POST /services/ration-card/apply
     */
    public function apply(): void
    {
        $user = $this->requireAllowedUser();
        $userId = (int)$user['id'];
        $userRole = (string)($user['role'] ?? 'USER');
        $isAdmin = ($userRole === 'ADMIN');

        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Session expired. Please refresh and try again.';
            header('Location: /services/ration-card');
            exit;
        }

        $cfg = self::getSettings();
        if (!$cfg['enabled'] && !$isAdmin) {
            $_SESSION['flash_error'] = 'New Ration Card service is currently disabled.';
            header('Location: /services/ration-card');
            exit;
        }

        $trackedFiles = [];

        try {
            $uploadedHofPhoto = $this->saveSingleUpload($_FILES['hof_photo'] ?? [], 'hof_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles);
            $uploadedFamilyPhoto = $this->saveSingleUpload($_FILES['family_photo_doc'] ?? [], 'family_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles);
            $groupPhoto = $uploadedFamilyPhoto ?: $uploadedHofPhoto;

            $uploadedMergedDoc = $this->saveSingleUpload($_FILES['merged_docs_file'] ?? [], 'merged_docs', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $uploadedAddrDoc = $this->saveSingleUpload($_FILES['address_proof_doc'] ?? [], 'addr_proof', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $casteCategoryRaw = RationCardApiService::normalizeCasteCategory((string)($_POST['hof_caste_category'] ?? ''));
            $isGeneralCaste = RationCardApiService::isGeneralCaste($casteCategoryRaw);
            $uploadedCasteDoc = $isGeneralCaste ? null : $this->saveSingleUpload($_FILES['hof_caste_doc'] ?? [], 'caste_doc', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $masterDoc = $uploadedMergedDoc ?: $uploadedAddrDoc;

            if (!$groupPhoto) {
                throw new Exception('Family / Group Photo (JPG/PNG) is required.');
            }
            if (!$masterDoc) {
                throw new Exception('All Merged Documents (Aadhaar + Caste + Awasiya + Income PDF/JPG · Max 2 MB) is required.');
            }

            $extraDocs = [
                'address_proof' => $uploadedAddrDoc,
                'hof_caste_doc' => $uploadedCasteDoc,
                'other_doc'     => $this->saveSingleUpload($_FILES['other_doc'] ?? [], 'other_doc', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles),
            ];

            $norm = RationCardApiService::validateAndNormalizePayload($_POST, $groupPhoto, $masterDoc, $extraDocs, $trackedFiles);
            $fee = $isAdmin ? 0.00 : max(0.00, (float)$cfg['fee']);
            $saved = RationCardApiService::persistApplication($this->db, $norm, $userId, $userRole, $fee);

            $_SESSION['flash_success'] = "Ration Card application submitted ({$saved['app_ref']}). Ready for Smart PDS Auto-Pilot!";
            header('Location: /services/ration-card/list');
            exit;
        } catch (\Throwable $e) {
            foreach ($trackedFiles as $f) {
                @unlink($f);
            }
            $_SESSION['flash_error'] = $e->getMessage();
            header('Location: /services/ration-card');
            exit;
        }
    }

    /**
     * GET /services/ration-card/list
     */
    public function list(): void
    {
        $user = $this->requireAllowedUser();
        $userId = (int)$user['id'];
        $isAdmin = (($user['role'] ?? '') === 'ADMIN');

        $statusFilter = strtoupper(trim((string)($_GET['status'] ?? '')));
        if (!in_array($statusFilter, ['PENDING', 'IN_PROCESS', 'COMPLETED', 'REJECTED'], true)) {
            $statusFilter = '';
        }
        $search = trim((string)($_GET['q'] ?? ''));

        $where = [];
        $params = [];

        if (!$isAdmin) {
            $where[] = 'r.user_id = ?';
            $params[] = $userId;
        }
        if ($statusFilter !== '') {
            $where[] = 'r.status = ?';
            $params[] = $statusFilter;
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[] = '(r.app_ref LIKE ? OR r.external_ref LIKE ? OR r.hof_name LIKE ? OR r.hof_aadhaar LIKE ? OR r.hof_mobile LIKE ? OR r.smartpds_app_no LIKE ? OR p.partner_name LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $records = [];
        $counts = ['ALL' => 0, 'PENDING' => 0, 'IN_PROCESS' => 0, 'COMPLETED' => 0, 'REJECTED' => 0];
        try {
            $cWhere = $isAdmin ? '' : 'WHERE user_id = ?';
            $cStmt = $this->db->prepare("
                SELECT status, COUNT(*) AS cnt
                FROM ration_card_applications
                {$cWhere}
                GROUP BY status
            ");
            $cStmt->execute($isAdmin ? [] : [$userId]);
            foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $st = (string)$cr['status'];
                $cnt = (int)$cr['cnt'];
                $counts['ALL'] += $cnt;
                if (isset($counts[$st])) {
                    $counts[$st] = $cnt;
                }
            }

            $stmt = $this->db->prepare("
                SELECT r.*, u.name AS submitter_name, u.mobile AS submitter_mobile, p.partner_name
                FROM ration_card_applications r
                LEFT JOIN users u ON u.id = r.user_id
                LEFT JOIN ration_card_api_partners p ON p.id = r.partner_id
                {$whereSql}
                ORDER BY r.id DESC
                LIMIT 100
            ");
            $stmt->execute($params);
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('RationCardController::list warning: ' . $e->getMessage());
        }

        $csrfToken = AuthService::generateCsrfToken();
        require dirname(__DIR__) . '/Views/user/ration_card_list.php';
    }

    /**
     * POST /services/ration-card/status (Admin manual Complete / Reject)
     */
    public function updateStatus(): void
    {
        if (!AuthService::check() || !AuthService::isAdmin()) {
            header('Location: /login');
            exit;
        }
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /services/ration-card/list');
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        $action = strtoupper(trim((string)($_POST['action'] ?? '')));
        $smartpdsAppNo = strtoupper(trim((string)($_POST['smartpds_app_no'] ?? '')));
        $remarks = trim((string)($_POST['remarks'] ?? ''));

        $tracked = [];
        try {
            $receiptPath = $this->saveSingleUpload($_FILES['receipt_file'] ?? [], 'rc_receipt', ['pdf', 'jpg', 'jpeg', 'png'], 5, $tracked);
            if ($action === 'COMPLETED') {
                $this->completeRecord($id, $smartpdsAppNo, $remarks, $receiptPath, AuthService::id());
                $_SESSION['flash_success'] = 'Ration Card application marked Completed.';
            } elseif ($action === 'REJECTED') {
                $this->rejectRecord($id, $remarks !== '' ? $remarks : 'Rejected by Admin', AuthService::id());
                $_SESSION['flash_success'] = 'Ration Card application rejected (fee refunded if applicable).';
            } elseif ($action === 'PENDING') {
                $upd = $this->db->prepare("
                    UPDATE ration_card_applications
                    SET status = 'PENDING',
                        smartpds_app_no = NULL,
                        completed_at = NULL,
                        remarks = NULL,
                        updated_at = NOW()
                    WHERE id = ? AND status IN ('COMPLETED', 'IN_PROCESS', 'REJECTED')
                ");
                $upd->execute([$id]);
                $_SESSION['flash_success'] = 'Ration Card application moved back to Pending queue.';
            } else {
                throw new Exception('Invalid status action.');
            }
        } catch (\Throwable $e) {
            foreach ($tracked as $f) {
                @unlink($f);
            }
            $_SESSION['flash_error'] = $e->getMessage();
        }

        header('Location: /services/ration-card/list');
        exit;
    }

    /**
     * GET /services/ration-card/extension (Admin 1-click ZIP download of Smart PDS Auto-Pilot Extension)
     */
    public function downloadExtension(): void
    {
        if (!AuthService::check() || !AuthService::isAdmin()) {
            http_response_code(403);
            exit('Admin access required.');
        }

        $extDir = dirname(__DIR__, 2) . '/extension/smartpds-ration-auto-pilot';
        if (!is_dir($extDir) || !class_exists(\ZipArchive::class)) {
            $_SESSION['flash_error'] = 'Extension folder or PHP ZipArchive not available.';
            header('Location: /services/ration-card/list');
            exit;
        }

        $tmpZip = sys_get_temp_dir() . '/smartpds_ration_auto_pilot_' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            $_SESSION['flash_error'] = 'Could not create extension zip.';
            header('Location: /services/ration-card/list');
            exit;
        }

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($extDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $relPath = str_replace('\\', '/', substr($file->getPathname(), strlen($extDir) + 1));
                $zip->addFile($file->getPathname(), 'smartpds-ration-auto-pilot/' . $relPath);
            }
        }
        $zip->close();

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="welcome-bihar-smartpds-auto-pilot.zip"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    }

    private function completeRecord(int $id, string $smartpdsAppNo, string $remarks, ?string $receiptPath, ?int $actorId): void
    {
        $stmt = $this->db->prepare("SELECT * FROM ration_card_applications WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception('Application not found.');
        }

        $upd = $this->db->prepare("
            UPDATE ration_card_applications
            SET status = 'COMPLETED',
                smartpds_app_no = COALESCE(NULLIF(?, ''), smartpds_app_no),
                remarks = COALESCE(NULLIF(?, ''), remarks),
                receipt_file = COALESCE(?, receipt_file),
                processed_by = ?,
                completed_at = NOW(),
                updated_at = NOW()
            WHERE id = ?
        ");
        $upd->execute([$smartpdsAppNo, $remarks, $receiptPath, $actorId, $id]);

        try {
            NotificationService::notify(
                (int)$row['user_id'],
                'Ration Card Submitted on Smart PDS',
                "Application {$row['app_ref']} ({$row['hof_name']}) completed." . ($smartpdsAppNo !== '' ? " App No: {$smartpdsAppNo}" : ''),
                '/services/ration-card/list'
            );
        } catch (\Throwable $e) {}

        RationCardApiService::dispatchPartnerWebhook($this->db, $id, 'ration_card.completed');
    }

    private function rejectRecord(int $id, string $reason, ?int $actorId): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT * FROM ration_card_applications WHERE id = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new Exception('Application not found.');
            }
            if ($row['status'] === 'COMPLETED') {
                throw new Exception('Completed application cannot be rejected.');
            }

            $fee = (float)($row['fee_charged'] ?? 0);
            $shouldRefund = ($fee > 0 && (int)($row['is_refunded'] ?? 0) === 0);

            if ($shouldRefund) {
                WalletService::credit(
                    (int)$row['user_id'],
                    $fee,
                    'REFUND_CREDIT',
                    'RATION_CARD',
                    (string)$row['app_ref'],
                    'RC_REFUND_' . $row['app_ref'],
                    'Refund: Rejected Ration Card (' . $row['hof_name'] . ')',
                    'रिफंड: अस्वीकृत राशन कार्ड (' . $row['hof_name'] . ')',
                    $reason,
                    $actorId
                );
            }

            $upd = $this->db->prepare("
                UPDATE ration_card_applications
                SET status = 'REJECTED',
                    remarks = ?,
                    is_refunded = ?,
                    processed_by = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $upd->execute([$reason, $shouldRefund ? 1 : (int)$row['is_refunded'], $actorId, $id]);
            $this->db->commit();

            try {
                NotificationService::notify(
                    (int)$row['user_id'],
                    'Ration Card Rejected',
                    "Application {$row['app_ref']} ({$row['hof_name']}) rejected: {$reason}",
                    '/services/ration-card/list'
                );
            } catch (\Throwable $e) {}

            RationCardApiService::dispatchPartnerWebhook($this->db, $id, 'ration_card.rejected');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ==================== CHROME EXTENSION WORKER API ====================

    /**
     * GET /api/ration-card/queue
     */
    public function apiQueue(): void
    {
        $this->sendCorsHeaders('GET, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
        $status = strtoupper(trim((string)($_GET['status'] ?? '')));

        $where = [];
        $params = [];
        if ($status === 'ALL') {
            // all
        } elseif (in_array($status, ['PENDING', 'IN_PROCESS', 'COMPLETED', 'REJECTED'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        } else {
            $where[] = "status IN ('PENDING', 'IN_PROCESS')";
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $stmt = $this->db->prepare("
            SELECT *
            FROM ration_card_applications
            {$whereSql}
            ORDER BY FIELD(status, 'IN_PROCESS', 'PENDING', 'COMPLETED', 'REJECTED'), id ASC
            LIMIT {$limit}
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '') {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
            $baseUrl = ($isHttps ? 'https://' : 'http://') . $host;
        } else {
            $baseUrl = rtrim(Config::baseUrl(), '/');
        }
        $toAbs = static function (?string $rel) use ($baseUrl): ?string {
            if (!$rel) return null;
            $u = trim($rel);
            if ($u === '') return null;
            if (preg_match('#^https?://#i', $u)) return $u;
            return $baseUrl . '/' . ltrim($u, '/');
        };

        $queue = [];
        foreach ($rows as $r) {
            $form = json_decode((string)$r['form_json'], true) ?: [];
            $members = json_decode((string)$r['members_json'], true) ?: [];
            $docs = json_decode((string)$r['documents_json'], true) ?: [];

            $absDocs = [];
            foreach ($docs as $k => $v) {
                $absDocs[$k] = $toAbs(is_string($v) ? $v : null);
            }
            $groupPhotoUrl = $absDocs['family_photo'] ?? $absDocs['hof_photo'] ?? null;
            $masterDocUrl = $absDocs['merged_doc'] ?? $absDocs['address_proof'] ?? $absDocs['hof_caste_doc'] ?? null;
            $hofCasteCat = trim((string)($form['hof']['caste_category'] ?? ''));
            $isGenQueue = str_starts_with($hofCasteCat, '4-')
                || str_starts_with($hofCasteCat, '6-')
                || str_contains($hofCasteCat, 'सामान्य')
                || stripos($hofCasteCat, 'general') !== false;

            if (empty($absDocs['hof_photo']) && $groupPhotoUrl) {
                $absDocs['hof_photo'] = $groupPhotoUrl;
            }
            if (empty($absDocs['family_photo']) && $groupPhotoUrl) {
                $absDocs['family_photo'] = $groupPhotoUrl;
            }
            if (empty($absDocs['merged_doc']) && $masterDocUrl) {
                $absDocs['merged_doc'] = $masterDocUrl;
            }
            if (empty($absDocs['address_proof']) && $masterDocUrl) {
                $absDocs['address_proof'] = $masterDocUrl;
            }
            if (empty($absDocs['hof_caste_doc']) && $masterDocUrl) {
                $absDocs['hof_caste_doc'] = $masterDocUrl;
            }

            foreach ($members as &$m) {
                $m['photo_url'] = $toAbs($m['photo'] ?? null) ?: $groupPhotoUrl;
                $m['aadhaar_doc_url'] = $toAbs($m['aadhaar_doc'] ?? null) ?: $masterDocUrl;
                $m['birth_cert_doc_url'] = $toAbs($m['birth_cert_doc'] ?? null) ?: ($m['aadhaar_doc_url'] ?: $masterDocUrl);
            }
            unset($m);

            $queue[] = [
                'id'              => (int)$r['id'],
                'app_ref'         => $r['app_ref'],
                'status'          => $r['status'],
                'smartpds_app_no' => $r['smartpds_app_no'],
                'created_at'      => $r['created_at'],
                'hof_name'        => $r['hof_name'],
                'hof_aadhaar'     => $r['hof_aadhaar'],
                'hof_mobile'      => $r['hof_mobile'],
                'district'        => $r['district'],
                'sub_district'    => $r['sub_district'],
                'village'         => $r['village'],
                'members_count'   => (int)$r['members_count'],
                'hof'             => $form['hof'] ?? [],
                'address'         => $form['address'] ?? [],
                'common'          => $form['common'] ?? [],
                'members'         => $members,
                'documents'       => $absDocs,
            ];
        }

        $this->json(['success' => true, 'count' => count($queue), 'queue' => $queue]);
    }

    /**
     * POST /api/ration-card/start
     */
    public function apiStart(): void
    {
        $this->sendCorsHeaders('POST, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $input = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['success' => false, 'message' => 'Missing id'], 422);
        }

        $upd = $this->db->prepare("
            UPDATE ration_card_applications
            SET status = 'IN_PROCESS',
                updated_at = NOW()
            WHERE id = ? AND status = 'PENDING'
        ");
        $upd->execute([$id]);
        if ($upd->rowCount() > 0) {
            RationCardApiService::dispatchPartnerWebhook($this->db, $id, 'ration_card.in_process');
        }
        $this->json(['success' => true]);
    }

    /**
     * POST /api/ration-card/complete
     */
    public function apiComplete(): void
    {
        $this->sendCorsHeaders('POST, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $input = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
        $id = (int)($input['id'] ?? 0);
        $smartpdsAppNo = strtoupper(trim((string)($input['smartpds_app_no'] ?? '')));
        $remarks = trim((string)($input['remarks'] ?? 'Completed via Smart PDS Auto-Pilot'));

        if ($id <= 0) {
            $this->json(['success' => false, 'message' => 'Missing id'], 422);
        }

        try {
            $this->completeRecord($id, $smartpdsAppNo, $remarks, null, AuthService::check() ? AuthService::id() : null);
            $this->json(['success' => true, 'smartpds_app_no' => $smartpdsAppNo]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * POST /api/ration-card/reject
     */
    public function apiReject(): void
    {
        $this->sendCorsHeaders('POST, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $input = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
        $id = (int)($input['id'] ?? 0);
        $reason = trim((string)($input['reason'] ?? $input['remarks'] ?? 'Rejected by operator'));

        if ($id <= 0) {
            $this->json(['success' => false, 'message' => 'Missing id'], 422);
        }

        try {
            $this->rejectRecord($id, $reason, AuthService::check() ? AuthService::id() : null);
            $this->json(['success' => true]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }
}
