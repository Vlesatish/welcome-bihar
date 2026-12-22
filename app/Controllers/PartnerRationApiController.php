<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Config;
use App\Config\Database;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\RationCardApiService;
use App\Services\WalletService;
use Exception;
use PDO;

/**
 * External Website Partner REST API (v1) + Admin API Key & Docs Management
 * for Smart PDS 2.0 Bina OTP Ration Card Applications.
 */
class PartnerRationApiController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Send CORS headers for API endpoints and handle preflight OPTIONS cleanly.
     */
    private function sendCors(string $methods = 'GET, POST, OPTIONS'): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: ' . $methods);
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Api-Key, Accept');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    /**
     * Emit a JSON response and halt execution.
     *
     * @param array<string, mixed> $payload
     */
    private function json(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Extract Partner API Key from X-Api-Key header, Bearer token, query param, or parsed body.
     *
     * @param array<string, mixed> $bodyInput
     */
    private function extractApiKey(array $bodyInput = []): string
    {
        $candidates = [
            $_SERVER['HTTP_X_API_KEY'] ?? '',
            $_SERVER['REDIRECT_HTTP_X_API_KEY'] ?? '',
        ];

        $authHdr = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($authHdr === '' && function_exists('getallheaders')) {
            foreach ((getallheaders() ?: []) as $hk => $hv) {
                if (strcasecmp((string)$hk, 'X-Api-Key') === 0) {
                    $candidates[] = (string)$hv;
                } elseif (strcasecmp((string)$hk, 'Authorization') === 0) {
                    $authHdr = (string)$hv;
                }
            }
        }
        if (preg_match('/^\s*Bearer\s+(.+)$/i', $authHdr, $m)) {
            $candidates[] = $m[1];
        }
        $candidates[] = $_GET['api_key'] ?? '';
        $candidates[] = $bodyInput['api_key'] ?? '';

        foreach ($candidates as $c) {
            $trimmed = trim((string)$c);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }
        return '';
    }

    /**
     * Authenticate external partner API request and resolve effective wallet user & fee.
     *
     * @param array<string, mixed> $bodyInput
     * @return array<string, mixed>
     */
    private function authenticatePartner(array $bodyInput = []): array
    {
        $apiKey = $this->extractApiKey($bodyInput);
        if ($apiKey === '') {
            $this->json(['success' => false, 'message' => 'Missing API key. Send X-Api-Key header or Authorization: Bearer <key>.'], 401);
        }

        $stmt = $this->db->prepare("
            SELECT p.*, u.role AS linked_role, u.status AS linked_status, u.name AS linked_name
            FROM ration_card_api_partners p
            LEFT JOIN users u ON u.id = p.user_id
            WHERE p.api_key = ?
            LIMIT 1
        ");
        $stmt->execute([$apiKey]);
        $partner = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$partner || (int)$partner['is_active'] !== 1) {
            $this->json(['success' => false, 'message' => 'Invalid or disabled Partner API key.'], 401);
        }

        $resolvedUserId = (int)($partner['user_id'] ?? 0);
        $resolvedRole = (string)($partner['linked_role'] ?? '');
        if ($resolvedUserId > 0) {
            if (strtoupper((string)$partner['linked_status']) !== 'ACTIVE') {
                $this->json(['success' => false, 'message' => 'Linked Welcome Bihar user account is inactive or suspended.'], 403);
            }
        } else {
            $adminRow = $this->db->query("SELECT id, role FROM users WHERE role = 'ADMIN' AND status = 'ACTIVE' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$adminRow) {
                $this->json(['success' => false, 'message' => 'No active system admin account available.'], 500);
            }
            $resolvedUserId = (int)$adminRow['id'];
            $resolvedRole = (string)$adminRow['role'];
        }

        $cfg = RationCardApiService::getSettings($this->db);
        if ($partner['custom_fee'] !== null && is_numeric($partner['custom_fee'])) {
            $effectiveFee = max(0.00, round((float)$partner['custom_fee'], 2));
        } elseif ($resolvedRole === 'ADMIN') {
            $effectiveFee = 0.00;
        } else {
            $effectiveFee = $cfg['fee'];
        }

        $partner['resolved_user_id'] = $resolvedUserId;
        $partner['resolved_role'] = $resolvedRole ?: 'USER';
        $partner['effective_fee'] = $effectiveFee;
        $partner['service_enabled'] = $cfg['enabled'];

        return $partner;
    }

    /**
     * Build the current portal base URL cleanly.
     */
    private function currentBaseUrl(): string
    {
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return rtrim(Config::baseUrl(), '/');
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        return ($isHttps ? 'https://' : 'http://') . $host;
    }

    /**
     * Read JSON body or multipart $_POST cleanly, decoding JSON strings inside multipart fields.
     *
     * @return array<string, mixed>
     */
    private function parseRequestBody(): array
    {
        $raw = (string)file_get_contents('php://input');
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if ($raw !== '' && str_contains($contentType, 'application/json')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $data = $_POST;
        foreach (['hof', 'address', 'common', 'members'] as $jsonKey) {
            if (isset($data[$jsonKey]) && is_string($data[$jsonKey])) {
                $parsed = json_decode($data[$jsonKey], true);
                if (is_array($parsed)) {
                    $data[$jsonKey] = $parsed;
                }
            }
        }
        return $data;
    }

    // ==================== EXTERNAL PARTNER REST API v1 ====================

    /**
     * GET /api/v1/ration-card/meta
     * Return dropdown masters, upload limits, fee, and linked wallet balance.
     */
    public function meta(): void
    {
        $this->sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $bal = WalletService::getBalance((int)$partner['resolved_user_id']);

        $this->json([
            'success' => true,
            'data' => [
                'service_enabled'     => (bool)$partner['service_enabled'],
                'partner_name'        => $partner['partner_name'],
                'fee_per_application' => (float)$partner['effective_fee'],
                'wallet_balance'      => $bal,
                'upload_limits'       => [
                    'family_photo_max_mb' => 5,
                    'family_photo_types'  => ['jpg', 'jpeg', 'png'],
                    'merged_docs_max_mb'  => 2,
                    'merged_docs_types'   => ['pdf', 'jpg', 'jpeg', 'png'],
                ],
                'masters' => [
                    'caste_categories' => RationCardController::CASTE_CATEGORIES,
                    'occupations'      => RationCardController::OCCUPATIONS,
                    'qualifications'   => RationCardController::QUALIFICATIONS,
                    'marital_statuses' => RationCardController::MARITAL_STATUSES,
                    'genders'          => array_keys(RationCardController::GENDERS),
                    'relationships'    => RationCardController::RELATIONSHIPS,
                    'bihar_districts'  => RationCardController::BIHAR_DISTRICTS,
                ],
            ],
        ]);
    }

    /**
     * GET /api/v1/ration-card/balance
     */
    public function balance(): void
    {
        $this->sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $uid = (int)$partner['resolved_user_id'];

        $this->json([
            'success' => true,
            'data' => [
                'partner_name'        => $partner['partner_name'],
                'linked_user_id'      => $uid,
                'wallet_balance'      => WalletService::getBalance($uid),
                'fee_per_application' => (float)$partner['effective_fee'],
            ],
        ]);
    }

    /**
     * POST /api/v1/ration-card/apply
     * Accept external website Ration Card entries (JSON+Base64 or Multipart) into PENDING Auto-Pilot queue.
     */
    public function apply(): void
    {
        $this->sendCors('POST, OPTIONS');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->json(['success' => false, 'message' => 'Method Not Allowed. Use POST.'], 405);
        }

        $input = $this->parseRequestBody();
        $partner = $this->authenticatePartner($input);

        if (!$partner['service_enabled'] && $partner['resolved_role'] !== 'ADMIN') {
            $this->json(['success' => false, 'message' => 'New Ration Card service is currently disabled by Admin.'], 503);
        }

        $externalRef = trim((string)($input['external_ref'] ?? ''));
        $callbackUrl = trim((string)($input['callback_url'] ?? ''));
        if ($callbackUrl !== '' && !RationCardApiService::isSafeWebhookUrl($callbackUrl)) {
            $this->json(['success' => false, 'message' => 'Invalid or unsafe callback_url (must be public http/https URL).'], 422);
        }

        if ($externalRef !== '') {
            $dupStmt = $this->db->prepare("
                SELECT id, app_ref, status, smartpds_app_no, created_at
                FROM ration_card_applications
                WHERE partner_id = ? AND external_ref = ?
                LIMIT 1
            ");
            $dupStmt->execute([(int)$partner['id'], $externalRef]);
            $existing = $dupStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $this->json([
                    'success'   => false,
                    'duplicate' => true,
                    'message'   => "Duplicate external_ref '{$externalRef}' already submitted.",
                    'data'      => [
                        'id'              => (int)$existing['id'],
                        'app_ref'         => $existing['app_ref'],
                        'external_ref'    => $externalRef,
                        'status'          => $existing['status'],
                        'smartpds_app_no' => $existing['smartpds_app_no'],
                        'created_at'      => $existing['created_at'],
                    ],
                ], 409);
            }
        }

        $trackedFiles = [];
        try {
            // Accept both multipart file uploads and Base64 JSON strings
            $groupPhoto = RationCardApiService::saveSingleUpload($_FILES['family_photo_doc'] ?? [], 'family_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles)
                ?: RationCardApiService::saveSingleUpload($_FILES['hof_photo'] ?? [], 'hof_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles)
                ?: RationCardApiService::saveBase64Upload((string)($input['family_photo_base64'] ?? $input['hof_photo_base64'] ?? ''), 'family_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles);

            $masterDoc = RationCardApiService::saveSingleUpload($_FILES['merged_docs_file'] ?? [], 'merged_docs', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles)
                ?: RationCardApiService::saveSingleUpload($_FILES['address_proof_doc'] ?? [], 'addr_proof', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles)
                ?: RationCardApiService::saveBase64Upload((string)($input['merged_docs_base64'] ?? $input['merged_pdf_base64'] ?? ''), 'merged_docs', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);

            if (!$groupPhoto) {
                throw new Exception('Family / Group Photo is required (send family_photo_doc file or family_photo_base64, max 5 MB).');
            }
            if (!$masterDoc) {
                throw new Exception('All Merged Documents PDF/Image is required (send merged_docs_file or merged_docs_base64, max 2 MB).');
            }

            $extraDocs = [
                'address_proof' => null,
                'hof_caste_doc' => null,
                'other_doc'     => null,
            ];

            $norm = RationCardApiService::validateAndNormalizePayload($input, $groupPhoto, $masterDoc, $extraDocs, $trackedFiles);
            $saved = RationCardApiService::persistApplication(
                $this->db,
                $norm,
                (int)$partner['resolved_user_id'],
                (string)$partner['resolved_role'],
                (float)$partner['effective_fee'],
                (int)$partner['id'],
                $externalRef,
                $callbackUrl
            );

            $this->json([
                'success' => true,
                'message' => 'Application received and queued for Smart PDS Auto-Pilot.',
                'data'    => $saved,
            ], 201);
        } catch (\Throwable $e) {
            foreach ($trackedFiles as $f) {
                @unlink($f);
            }
            $this->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * GET /api/v1/ration-card/status
     * Fetch live Smart PDS status, Application No (RC2026...), remarks, and receipt link.
     */
    public function status(): void
    {
        $this->sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();

        $appRef = trim((string)($_GET['app_ref'] ?? ''));
        $externalRef = trim((string)($_GET['external_ref'] ?? ''));
        $id = (int)($_GET['id'] ?? 0);

        if ($appRef === '' && $externalRef === '' && $id <= 0) {
            $this->json(['success' => false, 'message' => 'Provide app_ref, external_ref, or id query parameter.'], 422);
        }

        $where = ['partner_id = ?'];
        $params = [(int)$partner['id']];
        if ($appRef !== '') {
            $where[] = 'app_ref = ?';
            $params[] = $appRef;
        } elseif ($externalRef !== '') {
            $where[] = 'external_ref = ?';
            $params[] = $externalRef;
        } else {
            $where[] = 'id = ?';
            $params[] = $id;
        }

        $stmt = $this->db->prepare("SELECT * FROM ration_card_applications WHERE " . implode(' AND ', $where) . " LIMIT 1");
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $this->json(['success' => false, 'message' => 'Application not found for this Partner API key.'], 404);
        }

        $receiptUrl = !empty($row['receipt_file'])
            ? $this->currentBaseUrl() . '/api/v1/ration-card/receipt?app_ref=' . urlencode((string)$row['app_ref'])
            : null;

        $this->json([
            'success' => true,
            'data' => [
                'id'              => (int)$row['id'],
                'app_ref'         => $row['app_ref'],
                'external_ref'    => $row['external_ref'],
                'status'          => $row['status'],
                'smartpds_app_no' => $row['smartpds_app_no'],
                'hof_name'        => $row['hof_name'],
                'hof_aadhaar'     => $row['hof_aadhaar'],
                'district'        => $row['district'],
                'sub_district'    => $row['sub_district'],
                'village'         => $row['village'],
                'members_count'   => (int)$row['members_count'],
                'fee_charged'     => (float)$row['fee_charged'],
                'is_refunded'     => (int)($row['is_refunded'] ?? 0) === 1,
                'remarks'         => $row['remarks'],
                'receipt_url'     => $receiptUrl,
                'completed_at'    => $row['completed_at'],
                'created_at'      => $row['created_at'],
                'updated_at'      => $row['updated_at'],
            ],
        ]);
    }

    /**
     * GET /api/v1/ration-card/list
     * Paginated list of applications submitted by this Partner API key.
     */
    public function listApplications(): void
    {
        $this->sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();

        $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $status = strtoupper(trim((string)($_GET['status'] ?? '')));

        $where = ['partner_id = ?'];
        $params = [(int)$partner['id']];
        if (in_array($status, ['PENDING', 'IN_PROCESS', 'COMPLETED', 'REJECTED'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $stmt = $this->db->prepare("
            SELECT id, app_ref, external_ref, status, smartpds_app_no, hof_name,
                   hof_aadhaar, district, sub_district, village, members_count,
                   fee_charged, is_refunded, remarks, receipt_file, completed_at, created_at, updated_at
            FROM ration_card_applications
            WHERE {$whereSql}
            ORDER BY id DESC
            LIMIT {$limit} OFFSET {$offset}
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $baseUrl = $this->currentBaseUrl();
        $items = array_map(static function (array $r) use ($baseUrl): array {
            return [
                'id'              => (int)$r['id'],
                'app_ref'         => $r['app_ref'],
                'external_ref'    => $r['external_ref'],
                'status'          => $r['status'],
                'smartpds_app_no' => $r['smartpds_app_no'],
                'hof_name'        => $r['hof_name'],
                'hof_aadhaar'     => $r['hof_aadhaar'],
                'district'        => $r['district'],
                'sub_district'    => $r['sub_district'],
                'village'         => $r['village'],
                'members_count'   => (int)$r['members_count'],
                'fee_charged'     => (float)$r['fee_charged'],
                'is_refunded'     => (int)($r['is_refunded'] ?? 0) === 1,
                'remarks'         => $r['remarks'],
                'receipt_url'     => !empty($r['receipt_file']) ? $baseUrl . '/api/v1/ration-card/receipt?app_ref=' . urlencode((string)$r['app_ref']) : null,
                'completed_at'    => $r['completed_at'],
                'created_at'      => $r['created_at'],
                'updated_at'      => $r['updated_at'],
            ];
        }, $rows);

        $this->json([
            'success' => true,
            'page'    => $page,
            'count'   => count($items),
            'data'    => $items,
        ]);
    }

    /**
     * GET /api/v1/ration-card/receipt
     * Stream receipt file for a partner's own application without exposing internal worker keys.
     */
    public function receipt(): void
    {
        $this->sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $appRef = trim((string)($_GET['app_ref'] ?? ''));

        if ($appRef === '') {
            $this->json(['success' => false, 'message' => 'Missing app_ref'], 422);
        }

        $stmt = $this->db->prepare("SELECT receipt_file FROM ration_card_applications WHERE partner_id = ? AND app_ref = ? LIMIT 1");
        $stmt->execute([(int)$partner['id'], $appRef]);
        $relPath = trim((string)($stmt->fetchColumn() ?: ''));

        if ($relPath === '' || str_contains($relPath, '..')) {
            $this->json(['success' => false, 'message' => 'Receipt not uploaded yet.'], 404);
        }

        $storBase = realpath(dirname(__DIR__, 2) . '/storage/uploads');
        $subPath = ltrim(preg_replace('#^/?uploads/#i', '', $relPath), '/');
        $absFile = $storBase !== false ? realpath($storBase . DIRECTORY_SEPARATOR . $subPath) : false;

        if ($storBase === false || $absFile === false || !str_starts_with($absFile, $storBase . DIRECTORY_SEPARATOR) || !is_file($absFile)) {
            $this->json(['success' => false, 'message' => 'Receipt file not found on disk.'], 404);
        }

        $ext = strtolower(pathinfo($absFile, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'application/octet-stream',
        };
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($absFile));
        header('Content-Disposition: inline; filename="' . basename($absFile) . '"');
        readfile($absFile);
        exit;
    }

    // ==================== ADMIN KEY & DOCS MANAGEMENT ====================

    private function requireAdmin(): void
    {
        if (!AuthService::check() || !AuthService::isAdmin()) {
            header('Location: /login');
            exit;
        }
    }

    /**
     * GET /admin/ration-card-api
     */
    public function adminIndex(): void
    {
        $this->requireAdmin();

        $partners = $this->db->query("
            SELECT p.*, u.name AS user_name, u.mobile AS user_mobile, u.role AS user_role,
                   COALESCE(w.balance, 0) AS wallet_balance
            FROM ration_card_api_partners p
            LEFT JOIN users u ON u.id = p.user_id
            LEFT JOIN wallets w ON w.user_id = p.user_id
            ORDER BY p.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $users = $this->db->query("
            SELECT u.id, u.name, u.mobile, u.role, COALESCE(w.balance, 0) AS balance
            FROM users u
            LEFT JOIN wallets w ON w.user_id = u.id
            WHERE u.status = 'ACTIVE' AND u.role IN ('USER', 'DISTRIBUTOR', 'ADMIN')
            ORDER BY FIELD(u.role, 'USER', 'DISTRIBUTOR', 'ADMIN'), u.name ASC
            LIMIT 300
        ")->fetchAll(PDO::FETCH_ASSOC);

        $cfg = RationCardApiService::getSettings($this->db);
        $baseUrl = $this->currentBaseUrl();
        $csrfToken = AuthService::generateCsrfToken();

        require dirname(__DIR__) . '/Views/admin/ration_card_api.php';
    }

    /**
     * POST /admin/ration-card-api/create
     */
    public function adminCreate(): void
    {
        $this->requireAdmin();
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /admin/ration-card-api');
            exit;
        }

        $partnerName = trim((string)($_POST['partner_name'] ?? ''));
        $userId = (int)($_POST['user_id'] ?? 0);
        $customFeeRaw = trim((string)($_POST['custom_fee'] ?? ''));
        $webhookUrl = trim((string)($_POST['webhook_url'] ?? ''));

        if ($partnerName === '') {
            $_SESSION['flash_error'] = 'Partner / Website name is required.';
            header('Location: /admin/ration-card-api');
            exit;
        }
        if ($customFeeRaw !== '' && (!is_numeric($customFeeRaw) || (float)$customFeeRaw < 0)) {
            $_SESSION['flash_error'] = 'Custom fee must be 0 or greater.';
            header('Location: /admin/ration-card-api');
            exit;
        }
        if ($webhookUrl !== '' && !RationCardApiService::isSafeWebhookUrl($webhookUrl)) {
            $_SESSION['flash_error'] = 'Webhook URL must be a valid public HTTP/HTTPS URL.';
            header('Location: /admin/ration-card-api');
            exit;
        }

        $customFee = $customFeeRaw !== '' ? number_format(max(0.0, (float)$customFeeRaw), 2, '.', '') : null;
        $linkedUserId = $userId > 0 ? $userId : null;
        $apiKey = 'wb_rc_live_' . bin2hex(random_bytes(16));

        $stmt = $this->db->prepare("
            INSERT INTO ration_card_api_partners (partner_name, api_key, user_id, custom_fee, webhook_url, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, 1, NOW())
        ");
        $stmt->execute([$partnerName, $apiKey, $linkedUserId, $customFee, $webhookUrl !== '' ? $webhookUrl : null]);

        AuditService::log('PARTNER_API_KEY_CREATED', 'RATION_CARD_API', (string)$this->db->lastInsertId(), [
            'partner_name' => $partnerName,
            'user_id'      => $linkedUserId,
            'custom_fee'   => $customFee,
        ], AuthService::id(), 'ADMIN');

        $_SESSION['flash_success'] = "API Key created for '{$partnerName}'! Copy key & docs below.";
        header('Location: /admin/ration-card-api');
        exit;
    }

    /**
     * POST /admin/ration-card-api/toggle
     */
    public function adminToggle(): void
    {
        $this->requireAdmin();
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /admin/ration-card-api');
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("UPDATE ration_card_api_partners SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?")->execute([$id]);
            $_SESSION['flash_success'] = 'Partner API Key status updated.';
        }
        header('Location: /admin/ration-card-api');
        exit;
    }

    /**
     * POST /admin/ration-card-api/delete
     */
    public function adminDelete(): void
    {
        $this->requireAdmin();
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /admin/ration-card-api');
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("DELETE FROM ration_card_api_partners WHERE id = ?")->execute([$id]);
            $_SESSION['flash_success'] = 'Partner API Key deleted.';
        }
        header('Location: /admin/ration-card-api');
        exit;
    }
}
