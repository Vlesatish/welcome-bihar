<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Config;
use Exception;
use PDO;

/**
 * Shared HTTP, authentication, file validation, webhook, and Admin CRUD helpers
 * for Welcome Bihar External Partner REST APIs.
 */
class PartnerApiHelper
{
    /**
     * Allow-listed partner tables supported by shared helpers (prevents SQL identifier injection).
     */
    private const ALLOWED_PARTNER_TABLES = [
        'ration_card_api_partners',
        'pan_card_api_partners',
    ];

    /**
     * Send strict Partner API CORS headers and terminate preflight OPTIONS cleanly.
     */
    public static function sendCors(string $methods = 'GET, POST, OPTIONS'): void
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
     * Emit a JSON response with HTTP status code and halt execution.
     *
     * @param array<string, mixed> $payload
     */
    public static function jsonResponse(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Resolve current portal base URL cleanly from request headers or fallback config.
     */
    public static function currentBaseUrl(): string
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
     * Read JSON body or multipart $_POST cleanly, decoding specified JSON string keys in multipart forms.
     *
     * @param list<string> $jsonKeys
     * @return array<string, mixed>
     */
    public static function parseRequestBody(array $jsonKeys = []): array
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
        foreach ($jsonKeys as $jsonKey) {
            if (isset($data[$jsonKey]) && is_string($data[$jsonKey])) {
                $parsed = json_decode($data[$jsonKey], true);
                if (is_array($parsed)) {
                    $data[$jsonKey] = $parsed;
                }
            }
        }
        return $data;
    }

    /**
     * Extract Partner API Key from X-Api-Key header, Bearer token, query string, or body.
     *
     * @param array<string, mixed> $bodyInput
     */
    public static function extractApiKey(array $bodyInput = []): string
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

        foreach ($candidates as $candidate) {
            $trimmed = trim((string)$candidate);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }
        return '';
    }

    /**
     * Authenticate a Partner API key against an allowed partner table and compute effective fee.
     *
     * @param PDO $db Active PDO connection.
     * @param string $partnerTable Partner table name.
     * @param float $defaultFee Service base fee when partner custom_fee is null.
     * @param bool $serviceEnabled Whether the service is globally enabled.
     * @param array<string, mixed> $bodyInput Parsed body fallback for api_key.
     * @return array<string, mixed>
     */
    public static function authenticatePartner(
        PDO $db,
        string $partnerTable,
        float $defaultFee,
        bool $serviceEnabled,
        array $bodyInput = []
    ): array {
        if (!in_array($partnerTable, self::ALLOWED_PARTNER_TABLES, true)) {
            self::jsonResponse(['success' => false, 'message' => 'Internal partner configuration error.'], 500);
        }

        $apiKey = self::extractApiKey($bodyInput);
        if ($apiKey === '') {
            self::jsonResponse(['success' => false, 'message' => 'Missing API key. Send X-Api-Key header or Authorization: Bearer <key>.'], 401);
        }

        $stmt = $db->prepare("
            SELECT p.*, u.role AS linked_role, u.status AS linked_status, u.name AS linked_name
            FROM `{$partnerTable}` p
            LEFT JOIN users u ON u.id = p.user_id
            WHERE p.api_key = ?
            LIMIT 1
        ");
        $stmt->execute([$apiKey]);
        $partner = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$partner || (int)$partner['is_active'] !== 1) {
            self::jsonResponse(['success' => false, 'message' => 'Invalid or disabled Partner API key.'], 401);
        }

        $resolvedUserId = (int)($partner['user_id'] ?? 0);
        $resolvedRole = (string)($partner['linked_role'] ?? '');
        if ($resolvedUserId > 0) {
            if (strtoupper((string)$partner['linked_status']) !== 'ACTIVE') {
                self::jsonResponse(['success' => false, 'message' => 'Linked Welcome Bihar user account is inactive or suspended.'], 403);
            }
        } else {
            $adminRow = $db->query("SELECT id, role FROM users WHERE role = 'ADMIN' AND status = 'ACTIVE' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$adminRow) {
                self::jsonResponse(['success' => false, 'message' => 'No active system admin account available.'], 500);
            }
            $resolvedUserId = (int)$adminRow['id'];
            $resolvedRole = (string)$adminRow['role'];
        }

        if ($partner['custom_fee'] !== null && is_numeric($partner['custom_fee'])) {
            $effectiveFee = max(0.00, round((float)$partner['custom_fee'], 2));
        } elseif ($resolvedRole === 'ADMIN') {
            $effectiveFee = 0.00;
        } else {
            $effectiveFee = max(0.00, round($defaultFee, 2));
        }

        $partner['resolved_user_id'] = $resolvedUserId;
        $partner['resolved_role'] = $resolvedRole ?: 'USER';
        $partner['effective_fee'] = $effectiveFee;
        $partner['service_enabled'] = $serviceEnabled;

        return $partner;
    }

    /**
     * Validate binary magic bytes and MIME type against allowed extensions.
     *
     * @param list<string> $allowedExts
     * @throws Exception
     */
    public static function validateBinaryMime(string $binaryOrPath, bool $isPath, string $ext, array $allowedExts, string $label): void
    {
        if (!in_array($ext, $allowedExts, true)) {
            throw new Exception("Invalid file extension '.{$ext}' for {$label}. Allowed: " . strtoupper(implode(', ', $allowedExts)) . '.');
        }

        $allowedMimeMap = [
            'pdf'  => ['application/pdf'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'webp' => ['image/webp'],
        ];

        if (!function_exists('finfo_open')) {
            return;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? ($isPath ? finfo_file($finfo, $binaryOrPath) : finfo_buffer($finfo, $binaryOrPath)) : false;
        if ($finfo) {
            finfo_close($finfo);
        }

        $expectedMimes = $allowedMimeMap[$ext] ?? [];
        if ($detectedMime !== false && !empty($expectedMimes) && !in_array(strtolower((string)$detectedMime), $expectedMimes, true)) {
            throw new Exception("File content for {$label} does not match '.{$ext}' format (detected: {$detectedMime}).");
        }
    }

    /**
     * Detect extension from file magic bytes for raw base64 payloads without trusting filenames alone.
     */
    public static function detectBinaryExt(string $bytes): string
    {
        if (str_starts_with($bytes, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        if (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return 'webp';
        }
        return '';
    }

    /**
     * Save either an uploaded $_FILES entry or a Base64/Data-URI string into protected storage.
     *
     * @param array<string, mixed> $fileInfo Entry from $_FILES (or empty array).
     * @param string $rawBase64 Raw base64 or data URI fallback string.
     * @param string $relSubDir Subdirectory relative to storage/uploads/ (e.g. 'pancard/2026/12').
     * @param string $prefix Filename prefix.
     * @param string $label Human-readable field label for error messages.
     * @param list<string> $allowedExts Allowed lowercase extensions.
     * @param int $maxMb Maximum size in megabytes.
     * @param list<string> $trackedFiles Output list of absolute paths saved on disk for rollback cleanup.
     * @return string|null Relative `/uploads/...` URL path or null when omitted.
     * @throws Exception
     */
    public static function saveFileOrBase64(
        array $fileInfo,
        string $rawBase64,
        string $relSubDir,
        string $prefix,
        string $label,
        array $allowedExts,
        int $maxMb,
        array &$trackedFiles
    ): ?string {
        $relFolder = 'uploads/' . trim($relSubDir, '/');
        $absDir = dirname(__DIR__, 2) . '/storage/' . $relFolder;

        $err = $fileInfo['error'] ?? UPLOAD_ERR_NO_FILE;
        if (!empty($fileInfo) && $err !== UPLOAD_ERR_NO_FILE) {
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                throw new Exception("{$label} file size exceeds the maximum limit of {$maxMb}MB.");
            }
            if ($err !== UPLOAD_ERR_OK || empty($fileInfo['tmp_name'])) {
                throw new Exception("Failed to upload {$label} (error code {$err}).");
            }

            $size = (int)($fileInfo['size'] ?? 0);
            if ($size <= 0 || $size > $maxMb * 1024 * 1024) {
                $mbText = $size > 0 ? number_format($size / (1024 * 1024), 2) . ' MB' : 'empty';
                throw new Exception("{$label} size ({$mbText}) exceeds maximum {$maxMb}MB limit.");
            }

            $ext = strtolower(pathinfo((string)($fileInfo['name'] ?? ''), PATHINFO_EXTENSION));
            self::validateBinaryMime((string)$fileInfo['tmp_name'], true, $ext, $allowedExts, $label);

            if (!is_dir($absDir)) {
                @mkdir($absDir, 0755, true);
            }
            $fileName = $prefix . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
            $destAbs = $absDir . '/' . $fileName;

            if (!@move_uploaded_file((string)$fileInfo['tmp_name'], $destAbs)) {
                throw new Exception("Failed to save uploaded {$label}.");
            }

            $trackedFiles[] = $destAbs;
            return '/' . $relFolder . '/' . $fileName;
        }

        $trimmed = trim($rawBase64);
        if ($trimmed === '') {
            return null;
        }

        $declaredExt = '';
        if (preg_match('#^data:([^;]+);(?:[^;]+;)*base64,(.+)$#is', $trimmed, $m)) {
            $mime = strtolower(trim($m[1]));
            $b64 = $m[2];
            $declaredExt = match ($mime) {
                'application/pdf' => 'pdf',
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => '',
            };
        } else {
            // Avoid accidentally treating non-base64 form strings as base64 unless valid base64
            $b64 = $trimmed;
        }

        $b64 = preg_replace('/\s+/', '', $b64);
        $decoded = base64_decode((string)$b64, true);
        if ($decoded === false || $decoded === '') {
            throw new Exception("Invalid base64 payload for {$label}.");
        }

        $size = strlen($decoded);
        if ($size > $maxMb * 1024 * 1024) {
            $mbText = number_format($size / (1024 * 1024), 2) . ' MB';
            throw new Exception("{$label} size ({$mbText}) exceeds maximum {$maxMb}MB limit.");
        }

        $detectedExt = self::detectBinaryExt($decoded) ?: $declaredExt;
        self::validateBinaryMime($decoded, false, $detectedExt, $allowedExts, $label);

        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }
        $fileName = $prefix . '_' . bin2hex(random_bytes(10)) . '.' . $detectedExt;
        $destAbs = $absDir . '/' . $fileName;

        if (@file_put_contents($destAbs, $decoded) === false) {
            throw new Exception("Failed to store {$label} file.");
        }

        $trackedFiles[] = $destAbs;
        return '/' . $relFolder . '/' . $fileName;
    }

    /**
     * Stream an uploaded file stored under storage/uploads or public/uploads safely without directory traversal.
     */
    public static function streamUploadFile(string $relPath, string $missingMsg = 'Receipt not uploaded yet.'): void
    {
        $clean = trim($relPath);
        if ($clean === '' || str_contains($clean, '..') || str_contains($clean, '\\') || str_contains($clean, "\0")) {
            self::jsonResponse(['success' => false, 'message' => $missingMsg], 404);
        }

        // If result_file is an explicit HTTPS external URL, emit JSON URL / redirect safely
        if (preg_match('#^https://#i', $clean) && filter_var($clean, FILTER_VALIDATE_URL)) {
            header('Location: ' . $clean, true, 302);
            exit;
        }

        $subPath = ltrim(preg_replace('#^/?uploads/#i', '', rawurldecode($clean)), '/');
        $rootDir = dirname(__DIR__, 2);
        $candidateRoots = [
            realpath($rootDir . '/storage/uploads'),
            realpath($rootDir . '/public/uploads'),
        ];

        $absFile = null;
        foreach ($candidateRoots as $baseRoot) {
            if ($baseRoot === false) {
                continue;
            }
            $cand = realpath($baseRoot . DIRECTORY_SEPARATOR . $subPath);
            if ($cand !== false && str_starts_with($cand, $baseRoot . DIRECTORY_SEPARATOR) && is_file($cand)) {
                $absFile = $cand;
                break;
            }
        }

        if ($absFile === null) {
            self::jsonResponse(['success' => false, 'message' => 'Receipt file not found on disk.'], 404);
        }

        $ext = strtolower(pathinfo($absFile, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($absFile));
        header('Content-Disposition: inline; filename="' . basename($absFile) . '"');
        readfile($absFile);
        exit;
    }

    /**
     * Validate webhook callback URL to permit HTTP/HTTPS destinations while blocking internal SSRF targets.
     */
    public static function isSafeWebhookUrl(string $url): bool
    {
        $clean = trim($url);
        if ($clean === '') {
            return false;
        }
        $parts = parse_url($clean);
        if (!$parts) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        $isLocalEnv = strtolower((string)Config::get('APP_ENV', 'production')) !== 'production';
        if ($isLocalEnv && in_array($host, ['localhost', '127.0.0.1'], true)) {
            return true;
        }

        $ips = @gethostbynamel($host);
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Dispatch a non-blocking JSON webhook POST request safely.
     *
     * @param array<string, mixed> $payloadData
     */
    public static function postWebhookJson(string $targetUrl, string $event, array $payloadData): void
    {
        $cleanUrl = trim($targetUrl);
        if ($cleanUrl === '' || !self::isSafeWebhookUrl($cleanUrl) || !function_exists('curl_init')) {
            return;
        }

        $json = json_encode($payloadData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }

        $ch = curl_init($cleanUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-WelcomeBihar-Event: ' . $event,
                'User-Agent: WelcomeBihar-Webhook/1.0',
            ],
        ]);
        @curl_exec($ch);
        curl_close($ch);
    }

    /**
     * Require authenticated Admin session for Admin Partner API pages.
     */
    public static function requireAdminSession(): void
    {
        if (!AuthService::check() || !AuthService::isAdmin()) {
            header('Location: /login');
            exit;
        }
    }

    /**
     * Fetch existing partner keys (with linked wallet info) and selectable portal accounts.
     *
     * @return array{partners: list<array<string, mixed>>, users: list<array<string, mixed>>}
     */
    public static function loadAdminKeyManagerData(PDO $db, string $partnerTable): array
    {
        if (!in_array($partnerTable, self::ALLOWED_PARTNER_TABLES, true)) {
            return ['partners' => [], 'users' => []];
        }

        $partners = $db->query("
            SELECT p.*, u.name AS user_name, u.mobile AS user_mobile, u.role AS user_role,
                   COALESCE(w.balance, 0) AS wallet_balance
            FROM `{$partnerTable}` p
            LEFT JOIN users u ON u.id = p.user_id
            LEFT JOIN wallets w ON w.user_id = p.user_id
            ORDER BY p.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'partners' => $partners,
            'users'    => self::searchUsersForPicker($db, '', 300),
        ];
    }

    /**
     * Search active portal users (Retailers, Distributors, Admins) by name, mobile, email, center name, or ID.
     *
     * @return list<array<string, mixed>>
     */
    public static function searchUsersForPicker(PDO $db, string $query = '', int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $q = trim($query);

        $where = ["u.status = 'ACTIVE'", "u.role IN ('USER', 'DISTRIBUTOR', 'ADMIN')"];
        $params = [];

        if ($q !== '') {
            $like = '%' . $q . '%';
            $orParts = [
                'u.name LIKE ?',
                'u.mobile LIKE ?',
                'u.email LIKE ?',
                'u.center_name LIKE ?',
            ];
            $params = [$like, $like, $like, $like];
            if (ctype_digit($q)) {
                $orParts[] = 'u.id = ?';
                $params[] = (int)$q;
            }
            $where[] = '(' . implode(' OR ', $orParts) . ')';
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $db->prepare("
            SELECT u.id, u.name, u.mobile, u.email, u.center_name, u.role, COALESCE(w.balance, 0) AS balance
            FROM users u
            LEFT JOIN wallets w ON w.user_id = u.id
            WHERE {$whereSql}
            ORDER BY FIELD(u.role, 'USER', 'DISTRIBUTOR', 'ADMIN'), u.name ASC
            LIMIT {$limit}
        ");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Admin JSON endpoint to search linked wallet user accounts asynchronously.
     */
    public static function handleAdminSearchUsers(PDO $db): void
    {
        if (!AuthService::check() || !AuthService::isAdmin()) {
            self::jsonResponse(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $q = trim((string)($_GET['q'] ?? ''));
        $users = self::searchUsersForPicker($db, $q, 100);
        self::jsonResponse([
            'success' => true,
            'count'   => count($users),
            'users'   => $users,
        ]);
    }

    /**
     * Fetch PAN and Ration Card Partner API keys linked to a specific logged-in user ID.
     *
     * @return array{pan_keys: list<array<string, mixed>>, ration_keys: list<array<string, mixed>>, has_any: bool, has_active: bool}
     */
    public static function getUserPartnerKeys(PDO $db, int $userId): array
    {
        $result = [
            'pan_keys'    => [],
            'ration_keys' => [],
            'has_any'     => false,
            'has_active'  => false,
        ];
        if ($userId <= 0) {
            return $result;
        }

        foreach ([
            'pan_keys'    => 'pan_card_api_partners',
            'ration_keys' => 'ration_card_api_partners',
        ] as $bucket => $table) {
            try {
                $stmt = $db->prepare("
                    SELECT id, partner_name, api_key, user_id, custom_fee, webhook_url, is_active, requests_count, last_used_at, created_at
                    FROM `{$table}`
                    WHERE user_id = ?
                    ORDER BY is_active DESC, id DESC
                ");
                $stmt->execute([$userId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $result[$bucket] = $rows;
                foreach ($rows as $r) {
                    $result['has_any'] = true;
                    if ((int)($r['is_active'] ?? 0) === 1) {
                        $result['has_active'] = true;
                    }
                }
            } catch (\Throwable $e) {
                // Table may not exist yet before System Update runs
            }
        }

        return $result;
    }

    /**
     * Fast check indicating whether a logged-in user has at least one linked Partner API key.
     */
    public static function hasPartnerApiAccess(PDO $db, int $userId): bool
    {
        return self::getUserPartnerKeys($db, $userId)['has_any'];
    }

    /**
     * Allow a linked Partner user to update webhook_url on their own linked API key safely.
     *
     * @throws Exception On invalid table, unsafe URL, or ownership mismatch.
     */
    public static function updatePartnerWebhookByOwner(
        PDO $db,
        string $partnerTable,
        int $keyId,
        int $ownerUserId,
        string $webhookUrl
    ): void {
        if (!in_array($partnerTable, self::ALLOWED_PARTNER_TABLES, true) || $keyId <= 0 || $ownerUserId <= 0) {
            throw new Exception('Invalid partner key request.');
        }

        $cleanUrl = trim($webhookUrl);
        if ($cleanUrl !== '' && !self::isSafeWebhookUrl($cleanUrl)) {
            throw new Exception('Webhook URL must be a valid public HTTP/HTTPS URL.');
        }

        $chk = $db->prepare("SELECT id FROM `{$partnerTable}` WHERE id = ? AND user_id = ? LIMIT 1");
        $chk->execute([$keyId, $ownerUserId]);
        if (!$chk->fetchColumn()) {
            throw new Exception('Partner API key not found for your account.');
        }

        $upd = $db->prepare("UPDATE `{$partnerTable}` SET webhook_url = ? WHERE id = ? AND user_id = ?");
        $upd->execute([$cleanUrl !== '' ? $cleanUrl : null, $keyId, $ownerUserId]);
    }

    /**
     * Shared Admin handler to create a Partner API key record.
     */
    public static function handleAdminCreateKey(
        PDO $db,
        string $partnerTable,
        string $keyPrefix,
        string $auditTargetType,
        string $redirectUrl
    ): void {
        self::requireAdminSession();
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: ' . $redirectUrl);
            exit;
        }
        if (!in_array($partnerTable, self::ALLOWED_PARTNER_TABLES, true)) {
            $_SESSION['flash_error'] = 'Invalid partner table.';
            header('Location: ' . $redirectUrl);
            exit;
        }

        $partnerName = trim((string)($_POST['partner_name'] ?? ''));
        $userId = (int)($_POST['user_id'] ?? 0);
        $customFeeRaw = trim((string)($_POST['custom_fee'] ?? ''));
        $webhookUrl = trim((string)($_POST['webhook_url'] ?? ''));

        if ($partnerName === '') {
            $_SESSION['flash_error'] = 'Partner / Website name is required.';
            header('Location: ' . $redirectUrl);
            exit;
        }
        if ($customFeeRaw !== '' && (!is_numeric($customFeeRaw) || (float)$customFeeRaw < 0)) {
            $_SESSION['flash_error'] = 'Custom fee must be 0 or greater.';
            header('Location: ' . $redirectUrl);
            exit;
        }
        if ($webhookUrl !== '' && !self::isSafeWebhookUrl($webhookUrl)) {
            $_SESSION['flash_error'] = 'Webhook URL must be a valid public HTTP/HTTPS URL.';
            header('Location: ' . $redirectUrl);
            exit;
        }

        $customFee = $customFeeRaw !== '' ? number_format(max(0.0, (float)$customFeeRaw), 2, '.', '') : null;
        $linkedUserId = $userId > 0 ? $userId : null;
        $apiKey = $keyPrefix . bin2hex(random_bytes(16));

        $stmt = $db->prepare("
            INSERT INTO `{$partnerTable}` (partner_name, api_key, user_id, custom_fee, webhook_url, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, 1, NOW())
        ");
        $stmt->execute([$partnerName, $apiKey, $linkedUserId, $customFee, $webhookUrl !== '' ? $webhookUrl : null]);

        AuditService::log('PARTNER_API_KEY_CREATED', $auditTargetType, (string)$db->lastInsertId(), [
            'partner_name' => $partnerName,
            'user_id'      => $linkedUserId,
            'custom_fee'   => $customFee,
        ], AuthService::id(), 'ADMIN');

        $_SESSION['flash_success'] = "API Key created for '{$partnerName}'! Copy key & docs below.";
        header('Location: ' . $redirectUrl);
        exit;
    }

    /**
     * Shared Admin handler to toggle Partner API key active state.
     */
    public static function handleAdminToggleKey(PDO $db, string $partnerTable, string $redirectUrl): void
    {
        self::requireAdminSession();
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: ' . $redirectUrl);
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && in_array($partnerTable, self::ALLOWED_PARTNER_TABLES, true)) {
            $db->prepare("UPDATE `{$partnerTable}` SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?")->execute([$id]);
            $_SESSION['flash_success'] = 'Partner API Key status updated.';
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    /**
     * Shared Admin handler to delete a Partner API key record.
     */
    public static function handleAdminDeleteKey(PDO $db, string $partnerTable, string $redirectUrl): void
    {
        self::requireAdminSession();
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: ' . $redirectUrl);
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && in_array($partnerTable, self::ALLOWED_PARTNER_TABLES, true)) {
            $db->prepare("DELETE FROM `{$partnerTable}` WHERE id = ?")->execute([$id]);
            $_SESSION['flash_success'] = 'Partner API Key deleted.';
        }
        header('Location: ' . $redirectUrl);
        exit;
    }
}
