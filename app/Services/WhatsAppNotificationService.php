<?php
/**
 * WhatsApp Notification Service for Welcome Bihar Portal
 * Uses WBAPI (https://wa.panmitra.in/api.php) server-side endpoints:
 * - Send API:    POST https://wbapi.in/send-api.php
 * - Connect API: POST https://wbapi.in/connect-api.php
 */

declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use PDO;
use Throwable;

class WhatsAppNotificationService
{
    public const ALLOWED_API_HOST = 'wbapi.in';
    public const DEFAULT_BASE_URL = 'https://wbapi.in';
    public const SEND_ENDPOINT = '/send-api.php';
    public const CONNECT_ENDPOINT = '/connect-api.php';
    public const MAX_ATTEMPTS = 6;

    /**
     * Optional custom/mock transport for automated testing.
     * Callable signature: function(string $url, array $headers, array $postFields): array
     * Must return: ['http_code' => int, 'body' => string, 'error' => string, 'headers' => array]
     */
    private static $transport = null;

    /**
     * Set or reset the HTTP transport (used for mock testing without real network calls)
     */
    public static function setTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /**
     * Fetch configured WhatsApp settings with environment variable priority
     */
    public static function getSettings(): array
    {
        $db = Database::getConnection();
        $keys = [
            'whatsapp_enabled',
            'whatsapp_api_base_url',
            'whatsapp_api_token',
            'whatsapp_session_id',
            'whatsapp_default_country_code',
            'whatsapp_provider_blocked',
            'whatsapp_provider_blocked_reason',
            'whatsapp_last_status',
            'whatsapp_last_status_checked_at'
        ];

        $inClause = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $db->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($inClause)");
        $stmt->execute($keys);
        $dbSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        // Environment variable detection
        $hasEnvEnabled = (getenv('WHATSAPP_ENABLED') !== false || isset($_ENV['WHATSAPP_ENABLED']));
        $envEnabled = getenv('WHATSAPP_ENABLED') !== false ? getenv('WHATSAPP_ENABLED') : ($_ENV['WHATSAPP_ENABLED'] ?? null);
        $envBaseUrl = getenv('WHATSAPP_API_BASE_URL') !== false ? getenv('WHATSAPP_API_BASE_URL') : ($_ENV['WHATSAPP_API_BASE_URL'] ?? null);
        $envToken = getenv('WHATSAPP_API_TOKEN') !== false ? getenv('WHATSAPP_API_TOKEN') : ($_ENV['WHATSAPP_API_TOKEN'] ?? null);
        $envSession = getenv('WHATSAPP_SESSION_ID') !== false ? getenv('WHATSAPP_SESSION_ID') : ($_ENV['WHATSAPP_SESSION_ID'] ?? null);
        $envCode = getenv('WHATSAPP_DEFAULT_COUNTRY_CODE') !== false ? getenv('WHATSAPP_DEFAULT_COUNTRY_CODE') : ($_ENV['WHATSAPP_DEFAULT_COUNTRY_CODE'] ?? null);

        $enabledVal = $envEnabled !== null ? (string)$envEnabled : (string)($dbSettings['whatsapp_enabled'] ?? '1');
        $baseUrl = $envBaseUrl ?: ($dbSettings['whatsapp_api_base_url'] ?? self::DEFAULT_BASE_URL);
        $token = $envToken ?: ($dbSettings['whatsapp_api_token'] ?? '');
        $sessionId = $envSession ?: ($dbSettings['whatsapp_session_id'] ?? '');
        $countryCode = $envCode ?: ($dbSettings['whatsapp_default_country_code'] ?? '91');

        $isProviderBlocked = ((int)($dbSettings['whatsapp_provider_blocked'] ?? 0) === 1);
        $providerBlockedReason = (string)($dbSettings['whatsapp_provider_blocked_reason'] ?? '');

        return [
            'enabled' => $enabledVal === '1' || strtolower($enabledVal) === 'true',
            'is_env_controlled' => $hasEnvEnabled,
            'api_base_url' => trim($baseUrl),
            'api_token' => trim($token),
            'session_id' => trim($sessionId),
            'default_country_code' => preg_replace('/\D/', '', (string)$countryCode) ?: '91',
            'provider_blocked' => $isProviderBlocked,
            'provider_blocked_reason' => $providerBlockedReason,
            'last_status' => (string)($dbSettings['whatsapp_last_status'] ?? 'Not Configured'),
            'last_status_checked_at' => (string)($dbSettings['whatsapp_last_status_checked_at'] ?? '')
        ];
    }

    /**
     * Check if sending is allowed (requires enabled AND provider health not blocked)
     */
    public static function isSendingAllowed(?array $settings = null): array
    {
        if ($settings === null) {
            $settings = self::getSettings();
        }

        if (!$settings['enabled']) {
            return [
                'allowed' => false,
                'status' => 'disabled',
                'reason' => 'WhatsApp notifications are currently disabled.'
            ];
        }

        if ($settings['provider_blocked']) {
            return [
                'allowed' => false,
                'status' => 'blocked',
                'reason' => 'Provider sending blocked: ' . ($settings['provider_blocked_reason'] ?: 'Authentication failure (HTTP 401).')
            ];
        }

        return ['allowed' => true, 'status' => 'active', 'reason' => 'OK'];
    }

    /**
     * Block sending due to provider authentication error (HTTP 401)
     * Sets runtime health flag in database without modifying .env
     */
    public static function blockProvider(string $reason): void
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                INSERT INTO settings (setting_key, setting_value, setting_group, description, updated_at)
                VALUES ('whatsapp_provider_blocked', '1', 'NOTIFICATION', 'Runtime health block flag', NOW())
                ON DUPLICATE KEY UPDATE setting_value = '1', updated_at = NOW()
            ");
            $stmt->execute();

            $stmt2 = $db->prepare("
                INSERT INTO settings (setting_key, setting_value, setting_group, description, updated_at)
                VALUES ('whatsapp_provider_blocked_reason', ?, 'NOTIFICATION', 'Runtime health block reason', NOW())
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
            ");
            $stmt2->execute([$reason]);

            AuditService::log('WHATSAPP_SETTINGS_UPDATED', 'SETTINGS', 'whatsapp_provider_blocked', [
                'action' => 'provider_blocked',
                'reason' => $reason
            ]);
            error_log("WhatsApp provider sending blocked: " . $reason);
        } catch (Throwable $e) {
            error_log("Failed to set provider block: " . $e->getMessage());
        }
    }

    /**
     * Clear provider health block (allowed when admin updates credentials and verifies session)
     */
    public static function unblockProvider(): void
    {
        try {
            $db = Database::getConnection();
            $db->exec("
                UPDATE settings
                SET setting_value = '0', updated_at = NOW()
                WHERE setting_key = 'whatsapp_provider_blocked'
            ");
            $db->exec("
                UPDATE settings
                SET setting_value = '', updated_at = NOW()
                WHERE setting_key = 'whatsapp_provider_blocked_reason'
            ");

            AuditService::log('WHATSAPP_SETTINGS_UPDATED', 'SETTINGS', 'whatsapp_provider_blocked', [
                'action' => 'provider_unblocked'
            ]);
        } catch (Throwable $e) {
            error_log("Failed to clear provider block: " . $e->getMessage());
        }
    }

    /**
     * Send in-app notification to all active ADMIN users
     * Never exposes API tokens or unmasked mobile numbers
     */
    public static function alertAdmins(string $title, string $message, string $type = 'WARNING', ?string $link = '/admin/whatsapp/logs'): void
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->query("SELECT id FROM users WHERE role = 'ADMIN' AND status = 'ACTIVE'");
            $adminIds = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

            foreach ($adminIds as $adminId) {
                NotificationService::create((int)$adminId, $title, $message, $type, $link);
            }
        } catch (Throwable $e) {
            error_log("Failed to alert admins: " . $e->getMessage());
        }
    }

    /**
     * Check WBAPI session connection status using connect-api.php endpoint
     * Returns: ['status' => 'Connected' | 'Disconnected' | 'Not Configured' | 'API Error', 'message' => string]
     * Does NOT send any test WhatsApp message!
     */
    public static function checkSessionStatus(?array $settings = null): array
    {
        if ($settings === null) {
            $settings = self::getSettings();
        }

        $apiToken = $settings['api_token'];
        $sessionId = $settings['session_id'];

        if (empty($apiToken) || empty($sessionId)) {
            self::saveLastStatus('Not Configured');
            return [
                'status' => 'Not Configured',
                'message' => 'API Token or Session ID is not configured.'
            ];
        }

        $baseUrl = rtrim($settings['api_base_url'] ?: self::DEFAULT_BASE_URL, '/');
        $parsedUrl = parse_url($baseUrl);
        $host = strtolower($parsedUrl['host'] ?? '');
        $scheme = strtolower($parsedUrl['scheme'] ?? '');

        if ($scheme !== 'https' || $host !== self::ALLOWED_API_HOST) {
            self::saveLastStatus('API Error');
            return [
                'status' => 'API Error',
                'message' => "Security rejection: API Base URL host must strictly be https://" . self::ALLOWED_API_HOST
            ];
        }

        $connectUrl = $baseUrl . self::CONNECT_ENDPOINT;
        $headers = [
            'x-api-key: ' . $apiToken
        ];
        $postFields = [
            'sessionId' => $sessionId,
            'action' => 'status'
        ];

        $response = self::executeHttpRequest($connectUrl, $headers, $postFields);
        $httpCode = $response['http_code'];
        $rawBody = $response['body'];
        $curlError = $response['error'];

        $json = null;
        if (!empty($rawBody)) {
            $json = @json_decode($rawBody, true);
        }

        // Handle 401 Unauthorized
        if ($httpCode === 401) {
            self::saveLastStatus('API Error');
            self::blockProvider('Invalid API token or unauthorized session (HTTP 401)');
            self::alertAdmins(
                'WhatsApp API Authentication Failed (HTTP 401)',
                'WBAPI rejected the API credentials. Provider sending is blocked until updated.',
                'DANGER',
                '/admin/settings#whatsapp-settings'
            );
            return [
                'status' => 'API Error',
                'message' => 'Authentication failed (HTTP 401): Invalid API token or unauthorized session.'
            ];
        }

        // Handle HTTP errors
        if ($httpCode >= 400 || $httpCode === 0) {
            self::saveLastStatus('API Error');
            $errMsg = $curlError ?: "Provider returned HTTP {$httpCode}";
            return [
                'status' => 'API Error',
                'message' => "Connection check failed ({$errMsg})"
            ];
        }

        // Parse JSON response
        $statusStr = '';
        if (is_array($json)) {
            $statusStr = strtolower((string)($json['data']['status'] ?? ($json['status'] ?? ($json['data']['connection'] ?? ''))));
            if (empty($statusStr) && isset($json['success']) && ($json['success'] === true || $json['success'] === 'true')) {
                $statusStr = 'connected';
            }
        }

        $connectedTokens = ['connected', 'authenticated', 'working', 'open', 'ready', 'active', 'online'];
        $disconnectedTokens = ['disconnected', 'closed', 'qr', 'not_connected', 'connecting', 'offline', 'scan_qr'];

        if (in_array($statusStr, $connectedTokens, true)) {
            self::saveLastStatus('Connected');
            // If was blocked, clear the block now that session is verified
            if ($settings['provider_blocked']) {
                self::unblockProvider();
            }
            return [
                'status' => 'Connected',
                'message' => 'WhatsApp session is connected and active.'
            ];
        }

        if (in_array($statusStr, $disconnectedTokens, true) || $statusStr === '') {
            self::saveLastStatus('Disconnected');
            self::alertAdmins(
                'WhatsApp Session Disconnected',
                'Connected WhatsApp session is currently offline or disconnected on WBAPI. Please reconnect your session.',
                'WARNING',
                '/admin/settings#whatsapp-settings'
            );
            return [
                'status' => 'Disconnected',
                'message' => 'WhatsApp session is disconnected or scanning QR code is required on WBAPI.'
            ];
        }

        self::saveLastStatus('Disconnected');
        return [
            'status' => 'Disconnected',
            'message' => 'WhatsApp session status: ' . htmlspecialchars($statusStr, ENT_QUOTES, 'UTF-8')
        ];
    }

    /**
     * Persist last verified session status in settings table
     */
    private static function saveLastStatus(string $status): void
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                INSERT INTO settings (setting_key, setting_value, setting_group, description, updated_at)
                VALUES ('whatsapp_last_status', ?, 'NOTIFICATION', 'Last checked WhatsApp connection status', NOW())
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
            ");
            $stmt->execute([$status]);

            $stmt2 = $db->prepare("
                INSERT INTO settings (setting_key, setting_value, setting_group, description, updated_at)
                VALUES ('whatsapp_last_status_checked_at', NOW(), 'NOTIFICATION', 'Timestamp of last WhatsApp status check', NOW())
                ON DUPLICATE KEY UPDATE setting_value = NOW(), updated_at = NOW()
            ");
            $stmt2->execute();
        } catch (Throwable $e) {
            error_log("Failed to save last status: " . $e->getMessage());
        }
    }

    /**
     * Recover stuck outbox records that have been in PROCESSING for more than 2 minutes
     * Safely resets them to PENDING so they can be reclaimed
     */
    public static function recoverStuckWorkers(): int
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                UPDATE whatsapp_notification_outbox
                SET status = 'PENDING',
                    lock_token = NULL,
                    locked_at = NULL,
                    last_error = 'Recovered from stuck PROCESSING state (>2 minutes)',
                    updated_at = NOW()
                WHERE status = 'PROCESSING'
                  AND (locked_at <= NOW() - INTERVAL 2 MINUTE OR (locked_at IS NULL AND updated_at <= NOW() - INTERVAL 2 MINUTE))
            ");
            $stmt->execute();
            $recovered = $stmt->rowCount();
            if ($recovered > 0) {
                error_log("WhatsApp Outbox: Recovered {$recovered} stuck PROCESSING records back to PENDING.");
            }
            return $recovered;
        } catch (Throwable $e) {
            error_log("Failed to recover stuck workers: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Normalize Indian mobile phone number to country code format (e.g. 91XXXXXXXXXX)
     * - Strips spaces, +, dashes, brackets, and non-digits
     * - Strips single leading 0 on 11-digit Indian numbers (0XXXXXXXXXX)
     * - Prepends 91 to 10-digit Indian numbers starting with 6-9
     * - Keeps 12-digit numbers starting with 91 followed by 6-9
     * - Returns null if invalid
     */
    public static function normalizePhone(?string $phone, string $defaultCountryCode = '91'): ?string
    {
        if ($phone === null) {
            return null;
        }

        $cleaned = preg_replace('/[\s+\-()\[\]]/', '', $phone);
        $cleaned = preg_replace('/\D/', '', $cleaned);

        if ($cleaned === '') {
            return null;
        }

        // 11 digits starting with 0 followed by 6-9 (e.g. 09876543210)
        if (strlen($cleaned) === 11 && str_starts_with($cleaned, '0')) {
            $cleaned = substr($cleaned, 1);
        }

        // 10 digits starting with 6-9
        if (strlen($cleaned) === 10) {
            if (preg_match('/^[6-9]\d{9}$/', $cleaned)) {
                return $defaultCountryCode . $cleaned;
            }
            return null;
        }

        // 12 digits starting with 91 followed by 6-9
        if (strlen($cleaned) === 12 && str_starts_with($cleaned, '91')) {
            $tenDigit = substr($cleaned, 2);
            if (preg_match('/^[6-9]\d{9}$/', $tenDigit)) {
                return $cleaned;
            }
            return null;
        }

        return null;
    }

    /**
     * Mask mobile number for safe display in UI and audit logs (e.g. 91******1234)
     */
    public static function maskPhone(?string $phone): string
    {
        if (empty($phone)) {
            return 'N/A';
        }
        $digits = preg_replace('/\D/', '', $phone);
        $len = strlen($digits);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return substr($digits, 0, 2) . str_repeat('*', max(0, $len - 6)) . substr($digits, -4);
    }

    /**
     * Mask API token for safe display (never expose actual token in HTML/JS)
     */
    public static function maskToken(?string $token): string
    {
        if (empty($token)) {
            return '';
        }
        $len = strlen($token);
        if ($len <= 8) {
            return '••••••••';
        }
        return substr($token, 0, 3) . str_repeat('*', max(6, $len - 7)) . substr($token, -4);
    }

    /**
     * Check if a field value should be skipped (empty, null, whitespace, N/A, unchecked)
     */
    private static function isFieldValueEmpty(mixed $value, string $fieldType = ''): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_array($value) || is_object($value)) {
            return true;
        }
        $str = trim((string)$value);
        if ($str === '') {
            return true;
        }
        $upper = strtoupper($str);
        if (in_array($upper, ['N/A', 'NA', '-', '--', 'NULL', 'NONE', 'UNCHECKED', 'OFF', 'FALSE', 'EMPTY'], true)) {
            return true;
        }
        if (in_array(strtolower($fieldType), ['checkbox', 'bool', 'boolean'], true) && ($str === '0' || $upper === 'NO')) {
            return true;
        }
        return false;
    }

    /**
     * Format clean human-readable label for a field
     */
    private static function formatFieldLabel(string $fieldName, ?string $explicitLabel = null): string
    {
        $explicitLabel = trim((string)$explicitLabel);
        if ($explicitLabel !== '') {
            $lower = strtolower($explicitLabel);
            if (in_array($lower, ['applicant', 'applicant name', 'name of applicant'], true)) {
                return 'Applicant Name';
            }
            if (in_array($lower, ['application no', 'application no.', 'application number', 'app no', 'app number'], true)) {
                return 'Application Number';
            }
            if (in_array($lower, ['mobile', 'mobile no', 'mobile no.', 'mobile number', 'contact mobile number'], true)) {
                return 'Mobile Number';
            }
            if (in_array($lower, ['aadhaar', 'aadhaar no', 'aadhaar no.', 'aadhaar number', 'head aadhaar number', 'uid'], true)) {
                return 'Aadhaar Number';
            }
            if (in_array($lower, ['reg no', 'reg no.', 'registration no', 'registration number'], true)) {
                return 'Registration Number';
            }
            return $explicitLabel;
        }

        $fn = strtolower(trim($fieldName));
        $map = [
            'applicant_name' => 'Applicant Name',
            'application_number' => 'Application Number',
            'applicant_identifier' => 'Application Number',
            'mobile_number' => 'Mobile Number',
            'mobile_no' => 'Mobile Number',
            'mobile' => 'Mobile Number',
            'aadhaar_number' => 'Aadhaar Number',
            'aadhaar_no' => 'Aadhaar Number',
            'aadhaar' => 'Aadhaar Number',
            'registration_number' => 'Registration Number',
            'reg_no' => 'Registration Number',
            'father_name' => 'Father Name',
            'father_or_husband_name' => 'Father / Husband Name',
            'mother_name' => 'Mother Name',
            'gender' => 'Gender',
            'dob' => 'Date of Birth',
            'email' => 'Email',
            'address' => 'Address',
            'pincode' => 'Pincode',
            'pin_code' => 'Pincode',
            'ration_card_no' => 'Ration Card Number',
            'annual_income' => 'Annual Income',
            'certificate_type' => 'Certificate Type'
        ];

        if (isset($map[$fn])) {
            return $map[$fn];
        }

        return ucwords(str_replace(['_', '-'], ' ', $fn));
    }

    /**
     * Decode HTML entities, strip tags, and trim string for clean WhatsApp delivery
     */
    private static function decodeAndClean(mixed $val): string
    {
        if ($val === null) {
            return '';
        }
        $str = trim((string)$val);
        if ($str === '') {
            return '';
        }
        $decoded = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(strip_tags($decoded));
    }

    /**
     * Mask Aadhaar number to format: XXXX-XXXX-1234
     */
    private static function maskAadhaar(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) >= 4) {
            $last4 = substr($digits, -4);
            return "XXXX-XXXX-{$last4}";
        }
        return "XXXX-XXXX-" . $digits;
    }

    /**
     * Determine if a field is an Aadhaar field requiring masking.
     * Strictly NEVER masks Application Number, Applicant Name, Mobile Number, or Registration Number.
     */
    private static function isAadhaarField(string $fieldName, string $fieldType, string $label): bool
    {
        $fn = strtolower(trim($fieldName));
        $lbl = strtolower(trim($label));
        $ft = strtolower(trim($fieldType));

        // Explicitly NEVER mask Application Number, Applicant Name, Mobile Number, or Registration Number
        if (in_array($fn, ['application_number', 'applicant_identifier', 'app_num', 'applicant_name', 'mobile', 'mobile_no', 'mobile_number', 'registration_number', 'reg_no'], true)) {
            return false;
        }
        if (in_array($lbl, ['application number', 'applicant name', 'mobile number', 'registration number'], true)) {
            return false;
        }

        // Only mask if field type, field name, or label specifically indicates Aadhaar
        if ($ft === 'aadhaar') {
            return true;
        }
        if (stripos($fn, 'aadhaar') !== false || stripos($fn, 'uid') !== false) {
            return true;
        }
        if (stripos($lbl, 'aadhaar') !== false) {
            return true;
        }

        return false;
    }

    /**
     * Build clean WhatsApp message for application notification.
     * Includes Location, App No, Applicant Name, and ALL submitted additional/custom inputs unmasked.
     * Excludes internal metadata, rates, status, and blank values.
     */
    public static function buildMessage(array $data, ?PDO $db = null, ?int $applicationId = null): string
    {
        $appId = $applicationId ?: (int)($data['application_id'] ?? ($data['id'] ?? 0));
        $districtName = self::decodeAndClean($data['district_name'] ?? '');
        $blockName = self::decodeAndClean($data['block_name'] ?? '');

        // If district or block missing and DB available, resolve from application record
        if (($districtName === '' || $blockName === '') && $db !== null && $appId > 0) {
            try {
                $locStmt = $db->prepare("
                    SELECT d.name as district_name, b.name as block_name
                    FROM applications a
                    LEFT JOIN districts d ON d.id = a.district_id
                    LEFT JOIN blocks b ON b.id = a.block_id
                    WHERE a.id = ?
                ");
                $locStmt->execute([$appId]);
                $loc = $locStmt->fetch(PDO::FETCH_ASSOC);
                if ($loc) {
                    if ($districtName === '' && !empty($loc['district_name'])) {
                        $districtName = self::decodeAndClean($loc['district_name']);
                    }
                    if ($blockName === '' && !empty($loc['block_name'])) {
                        $blockName = self::decodeAndClean($loc['block_name']);
                    }
                }
            } catch (\Throwable $e) {}
        }

        $locationStr = '';
        if ($districtName !== '' && $blockName !== '') {
            $locationStr = "Location: {$districtName} > {$blockName}";
        } elseif ($districtName !== '') {
            $locationStr = "Location: {$districtName}";
        } elseif ($blockName !== '') {
            $locationStr = "Location: {$blockName}";
        }

        // Keys to strictly exclude (system internals, rates, status, references, technical details)
        $excludedKeys = [
            'id', 'application_id', 'field_id', 'code_field_id', 'data_type_id', 'service_id',
            'user_id', 'retailer_id', 'operator_id', 'assigned_operator_id',
            'district_id', 'block_id', 'district_name', 'block_name', 'district', 'block',
            'rate', 'rate_snapshot', 'fee', 'fee_amount', 'wallet', 'wallet_balance',
            'commission', 'distributor_commission', 'total_fee', 'payment_status',
            'status', 'from_status', 'to_status', 'assignment_status', 'state', 'assignment_method',
            'batch_id', 'batch_ref', 'batch_reference', 'batch_name', 'batch_count',
            'batch_total', 'total_count', 'raw_item',
            'app_ref', 'application_ref', 'reference', 'reference_no', 'ref_no',
            'created_at', 'updated_at', 'date', 'time', 'timestamp',
            'form_data', 'field_values', 'fields', 'ip_address', 'user_agent',
            'lock_token', 'locked_at', 'attempts', 'event_key', 'event_type',
            'service_name', 'operator_name', 'operator_mobile', 'actor_name', 'actor_role',
            'remarks', 'notes', 'description', 'heading', 'application_code'
        ];

        // 1. Resolve Application Number (Rule 1, 2, 3, 4, 10 - prioritize actual submitted value, preserve 100%)
        $resolvedAppNumber = '';
        if ($db !== null && $appId > 0) {
            try {
                $numStmt = $db->prepare("
                    SELECT field_value FROM application_field_values
                    WHERE application_id = ? AND LOWER(TRIM(field_name)) IN ('application_number', 'applicant_identifier')
                    ORDER BY id ASC LIMIT 1
                ");
                $numStmt->execute([$appId]);
                $afvNum = $numStmt->fetchColumn();
                if ($afvNum !== false && trim((string)$afvNum) !== '') {
                    $resolvedAppNumber = self::decodeAndClean($afvNum);
                }
            } catch (\Throwable $e) {}
        }
        if ($resolvedAppNumber === '' && !empty($data['fields']) && is_array($data['fields'])) {
            foreach ($data['fields'] as $f) {
                if (!is_array($f)) continue;
                $fn = strtolower(trim((string)($f['field_name'] ?? '')));
                if (in_array($fn, ['application_number', 'applicant_identifier'], true)) {
                    $v = self::decodeAndClean($f['field_value'] ?? ($f['value'] ?? ''));
                    if ($v !== '') {
                        $resolvedAppNumber = $v;
                        break;
                    }
                }
            }
        }
        if ($resolvedAppNumber === '') {
            $topNum = self::decodeAndClean($data['application_number'] ?? ($data['applicant_identifier'] ?? ''));
            if ($topNum !== '') {
                $resolvedAppNumber = $topNum;
            }
        }
        if ($resolvedAppNumber === '' && $db !== null && $appId > 0) {
            try {
                $dbNum = $db->query("SELECT applicant_identifier FROM applications WHERE id = " . (int)$appId)->fetchColumn();
                if ($dbNum !== false && trim((string)$dbNum) !== '') {
                    $resolvedAppNumber = self::decodeAndClean($dbNum);
                }
            } catch (\Throwable $e) {}
        }

        // 2. Resolve Applicant Name
        $resolvedApplicantName = '';
        if ($db !== null && $appId > 0) {
            try {
                $nameStmt = $db->prepare("
                    SELECT field_value FROM application_field_values
                    WHERE application_id = ? AND LOWER(TRIM(field_name)) = 'applicant_name'
                    ORDER BY id ASC LIMIT 1
                ");
                $nameStmt->execute([$appId]);
                $afvName = $nameStmt->fetchColumn();
                if ($afvName !== false && trim((string)$afvName) !== '') {
                    $resolvedApplicantName = self::decodeAndClean($afvName);
                }
            } catch (\Throwable $e) {}
        }
        if ($resolvedApplicantName === '' && !empty($data['fields']) && is_array($data['fields'])) {
            foreach ($data['fields'] as $f) {
                if (!is_array($f)) continue;
                $fn = strtolower(trim((string)($f['field_name'] ?? '')));
                if ($fn === 'applicant_name') {
                    $v = self::decodeAndClean($f['field_value'] ?? ($f['value'] ?? ''));
                    if ($v !== '') {
                        $resolvedApplicantName = $v;
                        break;
                    }
                }
            }
        }
        if ($resolvedApplicantName === '') {
            $topName = self::decodeAndClean($data['applicant_name'] ?? '');
            if ($topName !== '') {
                $resolvedApplicantName = $topName;
            }
        }
        if ($resolvedApplicantName === '' && $db !== null && $appId > 0) {
            try {
                $dbName = $db->query("SELECT applicant_name FROM applications WHERE id = " . (int)$appId)->fetchColumn();
                if ($dbName !== false && trim((string)$dbName) !== '') {
                    $resolvedApplicantName = self::decodeAndClean($dbName);
                }
            } catch (\Throwable $e) {}
        }

        // Mark handled labels and names to prevent duplicate lines
        $seenLabels = [
            'applicationnumber' => true,
            'applicantname' => true
        ];
        $seenNames = [
            'applicationnumber' => true,
            'applicantidentifier' => true,
            'applicantname' => true
        ];

        // Core structural keys skipped even in dynamic field tables (already formatted in Location / App No / Name)
        $coreOnlySkip = [
            'application_number', 'applicant_identifier', 'applicant_name',
            'application_code', 'district_id', 'block_id', 'district_name', 'block_name'
        ];

        $otherLines = [];

        // 3. Process remaining dynamic submitted values from application_field_values in form order (all additional inputs unmasked)
        if ($db !== null && $appId > 0) {
            try {
                $fStmt = $db->prepare("
                    SELECT 
                        afv.id,
                        afv.field_name,
                        afv.field_value,
                        COALESCE(NULLIF(TRIM(acf.label), ''), NULLIF(TRIM(dtf.label_en), '')) AS field_label,
                        COALESCE(acf.field_type, dtf.field_type, '') AS field_type
                    FROM application_field_values afv
                    LEFT JOIN application_code_fields acf ON afv.code_field_id = acf.id
                    LEFT JOIN data_type_fields dtf ON afv.field_id = dtf.id
                    WHERE afv.application_id = ?
                    ORDER BY afv.id ASC
                ");
                $fStmt->execute([$appId]);
                $dbFields = $fStmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($dbFields as $row) {
                    $fName = strtolower(trim((string)$row['field_name']));
                    $fType = strtolower(trim((string)$row['field_type']));
                    $val = self::decodeAndClean($row['field_value']);

                    if ($fType === 'file' || in_array($fName, $coreOnlySkip, true)) {
                        continue;
                    }
                    if (self::isFieldValueEmpty($val, $fType)) {
                        continue;
                    }

                    $label = self::formatFieldLabel($fName, $row['field_label'] ?? null);
                    $normLabel = strtolower(preg_replace('/[^a-z0-9]/', '', $label));
                    $normName = strtolower(preg_replace('/[^a-z0-9]/', '', $fName));

                    if (isset($seenLabels[$normLabel]) || isset($seenNames[$normName])) {
                        continue;
                    }

                    $otherLines[] = "{$label}: {$val}";
                    $seenLabels[$normLabel] = true;
                    $seenNames[$normName] = true;
                }
            } catch (\Throwable $e) {}
        }

        // 4. Process structured fields array if provided in $data['fields']
        if (!empty($data['fields']) && is_array($data['fields'])) {
            foreach ($data['fields'] as $f) {
                if (!is_array($f)) continue;
                $fName = strtolower(trim((string)($f['field_name'] ?? '')));
                $fType = strtolower(trim((string)($f['field_type'] ?? '')));
                $val = self::decodeAndClean($f['field_value'] ?? ($f['value'] ?? ''));

                if ($fType === 'file' || in_array($fName, $coreOnlySkip, true)) {
                    continue;
                }
                if (self::isFieldValueEmpty($val, $fType)) {
                    continue;
                }

                $label = self::formatFieldLabel($fName, $f['field_label'] ?? ($f['label'] ?? null));
                $normLabel = strtolower(preg_replace('/[^a-z0-9]/', '', $label));
                $normName = strtolower(preg_replace('/[^a-z0-9]/', '', $fName));

                if (isset($seenLabels[$normLabel]) || isset($seenNames[$normName])) {
                    continue;
                }

                $otherLines[] = "{$label}: {$val}";
                $seenLabels[$normLabel] = true;
                $seenNames[$normName] = true;
            }
        }

        // 5. Process any other user input key-values passed in $data (preserving submission order)
        foreach ($data as $key => $val) {
            $keyLower = strtolower(trim((string)$key));
            if (in_array($keyLower, $excludedKeys, true) || $keyLower === 'applicant_mobile' || is_array($val) || is_object($val)) {
                continue;
            }
            $valStr = self::decodeAndClean($val);
            if (self::isFieldValueEmpty($valStr)) {
                continue;
            }

            $label = self::formatFieldLabel($keyLower, null);
            $normLabel = strtolower(preg_replace('/[^a-z0-9]/', '', $label));
            $normName = strtolower(preg_replace('/[^a-z0-9]/', '', $keyLower));

            if (isset($seenLabels[$normLabel]) || isset($seenNames[$normName])) {
                continue;
            }

            $otherLines[] = "{$label}: {$valStr}";
            $seenLabels[$normLabel] = true;
            $seenNames[$normName] = true;
        }

        // 6. Assemble final format: Location, App No, Applicant Name, and all additional submitted inputs
        $lines = [];
        if ($locationStr !== '') {
            $lines[] = $locationStr;
        }
        if ($resolvedAppNumber !== '' && !self::isFieldValueEmpty($resolvedAppNumber)) {
            $lines[] = "App No {$resolvedAppNumber}";
        }
        if ($resolvedApplicantName !== '' && !self::isFieldValueEmpty($resolvedApplicantName)) {
            $lines[] = "Applicant Name: {$resolvedApplicantName}";
        }
        foreach ($otherLines as $extraLine) {
            $lines[] = $extraLine;
        }

        return implode("\n", $lines);
    }

    /**
     * Optional notification when operator access is enabled for a user account
     * Does NOT include passwords, Aadhaar, wallet details or sensitive form data.
     */
    public static function queueOperatorAccessNotification(
        int $userId,
        string $mobile,
        PDO $db
    ): void {
        try {
            $settings = self::getSettings();
            $normalizedMobile = self::normalizePhone($mobile, $settings['default_country_code']);
            if (!$normalizedMobile) {
                return;
            }

            $message = "Operator access has been enabled for your account.";
            $eventKey = "OPERATOR_ACCESS_ENABLED:{$userId}:" . time();

            $outboxInsert = $db->prepare("
                INSERT INTO whatsapp_notification_outbox (
                    event_key, event_type, application_id, recipient_user_id, recipient_mobile,
                    message_body, status, attempts, next_attempt_at, last_error, created_at, updated_at
                ) VALUES (
                    ?, 'OPERATOR_ACCESS_GRANTED', NULL, ?, ?,
                    ?, 'PENDING', 0, NOW(), NULL, NOW(), NOW()
                )
                ON DUPLICATE KEY UPDATE updated_at = NOW()
            ");
            $outboxInsert->execute([$eventKey, $userId, $normalizedMobile, $message]);
        } catch (\Throwable $e) {
            error_log("Failed to queue operator access notification: " . $e->getMessage());
        }
    }

    /**
     * Queue notification inside the application submission transaction.
     * Routes ONLY to the single assigned operator (applications.assigned_operator_id).
     * If application is unassigned, records outbox status as SKIPPED with reason 'No assigned staff'.
     *
     * @return array Summary of queued, skipped, and operator counts
     */
    public static function queueSubmissionNotification(
        int $applicationId,
        int $districtId,
        int $blockId,
        array $appData,
        PDO $db,
        ?int $targetOperatorId = null,
        bool $isReassign = false
    ): array {
        $settings = self::getSettings();

        // Ensure district and block names are available for Location line
        if (empty($appData['district_name']) || empty($appData['block_name'])) {
            try {
                if ($districtId > 0 && empty($appData['district_name'])) {
                    $appData['district_name'] = (string)$db->query("SELECT name FROM districts WHERE id = " . (int)$districtId)->fetchColumn();
                }
                if ($blockId > 0 && empty($appData['block_name'])) {
                    $appData['block_name'] = (string)$db->query("SELECT name FROM blocks WHERE id = " . (int)$blockId)->fetchColumn();
                }
            } catch (\Throwable $e) {}
        }

        $messageBody = self::buildMessage($appData, $db, $applicationId);
        $appRef = (string)($appData['app_ref'] ?? "ID #{$applicationId}");
        $districtName = (string)($appData['district_name'] ?? 'District');
        $blockName = (string)($appData['block_name'] ?? 'Block');
        $applicationCode = (string)($appData['application_code'] ?? '');
        if (empty($applicationCode) || $applicationCode === 'WB-PASS') {
            try {
                $dbCode = (string)$db->query("SELECT application_code FROM applications WHERE id = " . (int)$applicationId)->fetchColumn();
                if (!empty($dbCode)) {
                    $applicationCode = $dbCode;
                }
            } catch (\Throwable $e) {}
        }
        if (empty($applicationCode)) {
            $applicationCode = 'WB-PASS';
        }

        if ($targetOperatorId === null && !empty($appData['assigned_operator_id'])) {
            $targetOperatorId = (int)$appData['assigned_operator_id'];
        }

        $outboxInsert = $db->prepare("
            INSERT INTO whatsapp_notification_outbox (
                event_key, event_type, application_id, recipient_user_id, recipient_mobile,
                message_body, status, attempts, next_attempt_at, last_error, created_at, updated_at
            ) VALUES (
                ?, 'APPLICATION_SUBMITTED', ?, ?, ?,
                ?, ?, ?, ?, ?, NOW(), NOW()
            )
            ON DUPLICATE KEY UPDATE
                recipient_mobile = IF(status = 'SENT', recipient_mobile, VALUES(recipient_mobile)),
                message_body = IF(status = 'SENT', message_body, VALUES(message_body)),
                status = IF(status IN ('SKIPPED', 'FAILED'), VALUES(status), status),
                attempts = IF(status IN ('SKIPPED', 'FAILED'), 0, attempts),
                next_attempt_at = IF(status IN ('SKIPPED', 'FAILED'), VALUES(next_attempt_at), next_attempt_at),
                last_error = IF(status IN ('SKIPPED', 'FAILED'), VALUES(last_error), last_error),
                updated_at = NOW()
        ");

        // Case 1: Unassigned application (no assigned staff)
        if (empty($targetOperatorId) || (int)$targetOperatorId <= 0) {
            $noOpKey = "APPLICATION_SUBMITTED_NO_STAFF:{$applicationId}";
            $reason = 'No assigned staff';
            $outboxInsert->execute([
                $noOpKey,
                $applicationId,
                null,
                'UNASSIGNED',
                $messageBody,
                'SKIPPED',
                0,
                null,
                $reason
            ]);

            AuditService::log('WHATSAPP_NOTIFICATION_SKIPPED', 'APPLICATION', (string)$applicationId, [
                'event_key' => $noOpKey,
                'reason' => $reason,
                'district_id' => $districtId,
                'block_id' => $blockId,
                'application_code' => $applicationCode
            ]);

            // Admin In-App Alert
            self::alertAdmins(
                'Unassigned Application',
                "Application {$appRef} ({$applicationCode}) for location {$districtName} > {$blockName} has no assigned staff. WhatsApp notification skipped.",
                'WARNING',
                '/admin/applications?assignment_status=UNASSIGNED'
            );

            return [
                'operators_found' => 0,
                'queued_count' => 0,
                'skipped_count' => 1,
                'warning' => $reason
            ];
        }

        // Case 2: Fetch the single assigned operator, confirming active status and matching block
        // Exclude the submitting account from receiving assignment WhatsApp
        $submittingUserId = (int)($appData['user_id'] ?? 0);
        if ($submittingUserId > 0 && $targetOperatorId === $submittingUserId) {
            $skipKey = "APPLICATION_SUBMITTED_CREATOR_EXCLUDED:{$applicationId}:{$targetOperatorId}";
            $reason = 'Submitting retailer excluded from operator notification';
            $outboxInsert->execute([
                $skipKey,
                $applicationId,
                $targetOperatorId,
                'CREATOR',
                $messageBody,
                'SKIPPED',
                0,
                null,
                $reason
            ]);
            return [
                'operators_found' => 0,
                'queued_count' => 0,
                'skipped_count' => 1,
                'warning' => $reason
            ];
        }

        $opStmt = $db->prepare("
            SELECT u.id, u.name, u.mobile
            FROM users u
            WHERE u.id = ?
              AND (
                  u.role = 'OPERATOR'
                  OR EXISTS (
                      SELECT 1 FROM user_role_assignments ura
                      WHERE ura.user_id = u.id AND ura.role_code = 'OPERATOR' AND ura.is_active = 1
                  )
              )
              AND u.status = 'ACTIVE'
              AND (
                  (u.assigned_district_id = ? AND u.assigned_block_id = ?)
                  OR u.assigned_all_districts = 1
                  OR EXISTS (
                      SELECT 1 FROM operator_block_assignments oba
                      WHERE oba.operator_user_id = u.id AND oba.district_id = ? AND oba.block_id = ? AND oba.is_active = 1
                  )
                  OR EXISTS (
                      SELECT 1 FROM applications a
                      WHERE a.id = ? AND a.assigned_operator_id = u.id
                  )
              )
              AND (
                  EXISTS (
                      SELECT 1 FROM applications a
                      WHERE a.id = ? AND a.assigned_operator_id = u.id
                  )
                  OR NOT EXISTS (
                      SELECT 1 FROM operator_application_code_assignments oaca_chk
                      WHERE oaca_chk.operator_user_id = u.id AND oaca_chk.district_id = ? AND oaca_chk.block_id = ? AND oaca_chk.is_active = 1
                  )
                  OR EXISTS (
                      SELECT 1 FROM operator_application_code_assignments oaca
                      WHERE oaca.operator_user_id = u.id AND oaca.district_id = ? AND oaca.block_id = ? AND UPPER(TRIM(oaca.application_code)) = UPPER(TRIM(?)) AND oaca.is_active = 1
                  )
              )
            LIMIT 1
        ");
        $opStmt->execute([
            $targetOperatorId,
            $districtId, $blockId,
            $districtId, $blockId,
            $applicationId,
            $applicationId,
            $districtId, $blockId,
            $districtId, $blockId,
            $applicationCode
        ]);
        $op = $opStmt->fetch(PDO::FETCH_ASSOC);

        if (!$op) {
            $invalidOpKey = "APPLICATION_SUBMITTED_INVALID_OPERATOR:{$applicationId}:{$targetOperatorId}";
            $reason = 'Assigned operator is inactive or invalid for location';
            $outboxInsert->execute([
                $invalidOpKey,
                $applicationId,
                $targetOperatorId,
                'INVALID',
                $messageBody,
                'SKIPPED',
                0,
                null,
                $reason
            ]);

            self::alertAdmins(
                'Operator WhatsApp Skipped',
                "WhatsApp notification for {$appRef} ({$applicationCode}) skipped because assigned operator #{$targetOperatorId} is inactive.",
                'WARNING',
                '/admin/whatsapp/logs'
            );

            return [
                'operators_found' => 0,
                'queued_count' => 0,
                'skipped_count' => 1,
                'warning' => $reason
            ];
        }

        $operators = [$op];
        $queuedCount = 0;
        $skippedCount = 0;
        $seenMobiles = [];

        foreach ($operators as $op) {
            $opId = (int)$op['id'];
            $opName = (string)($op['name'] ?? 'Operator');
            $rawMobile = (string)($op['mobile'] ?? '');
            $normalizedMobile = self::normalizePhone($rawMobile, $settings['default_country_code']);

            $eventKey = $isReassign
                ? "APPLICATION_REASSIGNED_OPERATOR:{$applicationId}:{$opId}:" . time()
                : "APPLICATION_SUBMITTED_OPERATOR:{$applicationId}:{$opId}";

            if (!$normalizedMobile) {
                // Operator exists but mobile is invalid
                $reason = 'Invalid operator mobile number format: ' . substr(preg_replace('/[^0-9]/', '', $rawMobile) ?: 'empty', 0, 10);
                $outboxInsert->execute([
                    $eventKey,
                    $applicationId,
                    $opId,
                    substr($rawMobile ?: 'INVALID', 0, 20),
                    $messageBody,
                    'SKIPPED',
                    0,
                    null,
                    $reason
                ]);

                AuditService::log('WHATSAPP_NOTIFICATION_SKIPPED', 'APPLICATION', (string)$applicationId, [
                    'event_key' => $eventKey,
                    'operator_id' => $opId,
                    'reason' => $reason
                ]);

                // Real Admin In-App Alert (without sensitive full mobile)
                self::alertAdmins(
                    'Invalid Operator Mobile Number',
                    "Block Operator '{$opName}' assigned to {$districtName} > {$blockName} has an invalid mobile format. WhatsApp notification was skipped.",
                    'WARNING',
                    '/admin/users'
                );

                $skippedCount++;
                continue;
            }

            // Remove duplicate recipients when multiple accounts have the same mobile number
            if (isset($seenMobiles[$normalizedMobile])) {
                $reason = "Duplicate mobile number already queued for operator #{$seenMobiles[$normalizedMobile]}";
                $outboxInsert->execute([
                    $eventKey,
                    $applicationId,
                    $opId,
                    $normalizedMobile,
                    $messageBody,
                    'SKIPPED',
                    0,
                    null,
                    $reason
                ]);

                $skippedCount++;
                continue;
            }

            $seenMobiles[$normalizedMobile] = $opId;

            // Insert pending outbox row
            $outboxInsert->execute([
                $eventKey,
                $applicationId,
                $opId,
                $normalizedMobile,
                $messageBody,
                'PENDING',
                0,
                date('Y-m-d H:i:s'),
                null
            ]);

            AuditService::log('WHATSAPP_NOTIFICATION_QUEUED', 'APPLICATION', (string)$applicationId, [
                'event_key' => $eventKey,
                'operator_id' => $opId,
                'recipient_mobile' => self::maskPhone($normalizedMobile)
            ]);

            $queuedCount++;
        }

        return [
            'operators_found' => count($operators),
            'queued_count' => $queuedCount,
            'skipped_count' => $skippedCount
        ];
    }

    /**
     * Dispatch pending outbox rows with atomic token claim and stuck recovery
     *
     * @param int $limit Maximum number of pending messages to process
     * @param int|null $specificId Optional specific outbox ID (for admin retry)
     * @return array Summary of dispatched results
     */
    public static function dispatchPending(int $limit = 20, ?int $specificId = null): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(90);
        }

        // 1. Recover records stuck in PROCESSING for more than 2 minutes
        self::recoverStuckWorkers();

        // 2. Check if sending is allowed
        $settings = self::getSettings();
        $allowedCheck = self::isSendingAllowed($settings);
        if (!$allowedCheck['allowed']) {
            return [
                'status' => $allowedCheck['status'],
                'message' => $allowedCheck['reason'],
                'processed' => 0
            ];
        }

        $db = Database::getConnection();

        // 3. Find eligible candidate IDs
        if ($specificId !== null) {
            $stmt = $db->prepare("
                SELECT id FROM whatsapp_notification_outbox
                WHERE id = ?
                  AND status = 'PENDING'
                  AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
                  AND (lock_token IS NULL OR locked_at <= NOW() - INTERVAL 2 MINUTE)
                LIMIT 1
            ");
            $stmt->execute([$specificId]);
        } else {
            $stmt = $db->prepare("
                SELECT id FROM whatsapp_notification_outbox
                WHERE status = 'PENDING'
                  AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
                  AND (lock_token IS NULL OR locked_at <= NOW() - INTERVAL 2 MINUTE)
                ORDER BY id ASC
                LIMIT ?
            ");
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
            $stmt->execute();
        }

        $candidateIds = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $results = [
            'sent' => 0,
            'failed' => 0,
            'retrying' => 0,
            'processed' => 0
        ];

        // 4. Claim and send each candidate atomically
        foreach ($candidateIds as $cid) {
            $claimToken = bin2hex(random_bytes(16));

            // Atomic database claim: only the worker that matches and claims gets to send
            $claimStmt = $db->prepare("
                UPDATE whatsapp_notification_outbox
                SET status = 'PROCESSING',
                    lock_token = :token,
                    locked_at = NOW(),
                    updated_at = NOW()
                WHERE id = :id
                  AND status = 'PENDING'
                  AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
                  AND (lock_token IS NULL OR locked_at <= NOW() - INTERVAL 2 MINUTE)
            ");
            $claimStmt->execute([
                ':token' => $claimToken,
                ':id' => (int)$cid
            ]);

            if ($claimStmt->rowCount() === 0) {
                continue; // Claimed by another concurrent process
            }

            // Fetch the freshly claimed row
            $fetchStmt = $db->prepare("SELECT * FROM whatsapp_notification_outbox WHERE id = ? AND lock_token = ?");
            $fetchStmt->execute([(int)$cid, $claimToken]);
            $row = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                continue;
            }

            // Send via atomic lock
            $res = self::sendOne($row, $claimToken, $settings);
            $results['processed']++;
            if ($res['status'] === 'SENT') {
                $results['sent']++;
            } elseif ($res['status'] === 'FAILED') {
                $results['failed']++;
            } elseif ($res['status'] === 'PENDING') {
                $results['retrying']++;
            }
        }

        return $results;
    }

    /**
     * Lightweight non-blocking opportunistic sweep for due outbox retries.
     * Safe to invoke during dashboard/status polls without stalling concurrent requests.
     */
    public static function dispatchDueIfAny(int $limit = 15): void
    {
        try {
            $db = Database::getConnection();
            $hasDue = (bool)$db->query("
                SELECT 1 FROM whatsapp_notification_outbox
                WHERE (status = 'PENDING' AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()))
                   OR (status = 'PROCESSING' AND locked_at <= NOW() - INTERVAL 2 MINUTE)
                LIMIT 1
            ")->fetchColumn();
            if (!$hasDue) {
                return;
            }

            $lockDir = dirname(__DIR__, 2) . '/storage/locks';
            if (!is_dir($lockDir)) {
                @mkdir($lockDir, 0755, true);
            }
            $lockFp = @fopen($lockDir . '/whatsapp_dispatcher.lock', 'c+');
            if (!$lockFp || !@flock($lockFp, LOCK_EX | LOCK_NB)) {
                if ($lockFp) {
                    @fclose($lockFp);
                }
                return;
            }
            try {
                self::dispatchPending($limit);
            } finally {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        } catch (Throwable $e) {
            error_log("WhatsApp dispatchDueIfAny notice: " . $e->getMessage());
        }
    }

    /**
     * Resolve submitted PDF attachment(s) for an application (if any).
     * Strictly checks application_field_values for file fields with valid PDF files on disk.
     * Resolve attached photos and PDF document(s) for an application.
     * Resolves valid file paths stored in public/uploads or storage/uploads.
     * Returns an empty array if the application has no uploaded media/photo/PDF files.
     *
     * @param int $applicationId
     * @param PDO $db
     * @return array List of valid attachment descriptors: [['full_path' => string, 'file_name' => string, 'field_label' => string, 'mime_type' => string, 'is_photo' => bool]]
     */
    public static function getApplicationAttachments(int $applicationId, PDO $db): array
    {
        if ($applicationId <= 0) {
            return [];
        }

        $attachments = [];
        $baseDir = dirname(__DIR__, 2);
        $storageBase = realpath($baseDir . '/storage');
        $publicBase = realpath($baseDir . '/public');

        try {
            // Fetch applicant_identifier and applicant_name for clean filename creation
            $appStmt = $db->prepare("SELECT applicant_identifier, applicant_name FROM applications WHERE id = ?");
            $appStmt->execute([$applicationId]);
            $appInfo = $appStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $appIdent = !empty($appInfo['applicant_identifier']) ? trim((string)$appInfo['applicant_identifier']) : "APP_{$applicationId}";
            $cleanIdent = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $appIdent);

            $stmt = $db->prepare("
                SELECT 
                    afv.id,
                    afv.field_name,
                    afv.field_value,
                    COALESCE(NULLIF(TRIM(acf.label), ''), NULLIF(TRIM(dtf.label_en), ''), afv.field_name) AS field_label,
                    COALESCE(acf.field_type, dtf.field_type, '') AS field_type
                FROM application_field_values afv
                LEFT JOIN application_code_fields acf ON afv.code_field_id = acf.id
                LEFT JOIN data_type_fields dtf ON afv.field_id = dtf.id
                WHERE afv.application_id = ?
                ORDER BY afv.id ASC
            ");
            $stmt->execute([$applicationId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $rawVal = trim((string)($row['field_value'] ?? ''));
                if ($rawVal === '') {
                    continue;
                }

                $fType = strtolower(trim((string)$row['field_type']));
                $ext = strtolower(pathinfo($rawVal, PATHINFO_EXTENSION));

                $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
                // Must be typed as file or have an allowed document/photo extension
                if ($fType !== 'file' && !in_array($ext, $allowedExts, true)) {
                    continue;
                }

                // Check candidate paths in storage or public
                $candidatePaths = [];
                if ($storageBase) {
                    $candidatePaths[] = $storageBase . '/' . ltrim($rawVal, '/\\');
                }
                if ($publicBase) {
                    $candidatePaths[] = $publicBase . '/' . ltrim($rawVal, '/\\');
                }

                $resolvedPath = null;
                foreach ($candidatePaths as $cand) {
                    if (file_exists($cand) && is_file($cand)) {
                        $realCand = realpath($cand);
                        // Security check: must reside inside storage or public directories
                        if ($realCand && (
                            ($storageBase && str_starts_with(str_replace('\\', '/', $realCand), str_replace('\\', '/', $storageBase))) ||
                            ($publicBase && str_starts_with(str_replace('\\', '/', $realCand), str_replace('\\', '/', $publicBase)))
                        )) {
                            $resolvedPath = $realCand;
                            break;
                        }
                    }
                }

                if ($resolvedPath === null) {
                    continue;
                }

                // Verify file MIME type
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $resolvedPath);
                finfo_close($finfo);

                $allowedMimes = [
                    'application/pdf' => 'pdf',
                    'image/jpeg' => 'jpg',
                    'image/jpg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($allowedMimes[$mime])) {
                    continue;
                }

                $fileExt = $allowedMimes[$mime];
                $cleanLabel = preg_replace('/[^a-zA-Z0-9_\-]/', '_', trim((string)$row['field_label']));
                $fileName = trim("{$cleanLabel}_{$cleanIdent}.{$fileExt}", '_');
                if (empty($fileName) || $fileName === ".{$fileExt}") {
                    $defaultBase = str_starts_with($mime, 'image/') ? 'Photo' : 'Document';
                    $fileName = "{$defaultBase}_{$cleanIdent}.{$fileExt}";
                }

                $attachments[] = [
                    'full_path' => $resolvedPath,
                    'file_name' => $fileName,
                    'field_label' => (string)$row['field_label'],
                    'mime_type' => $mime,
                    'is_photo' => str_starts_with($mime, 'image/')
                ];
            }

            // Sort attachments so applicant photo / images come first, followed by PDFs
            usort($attachments, function ($a, $b) {
                $aPhoto = $a['is_photo'] ?? false;
                $bPhoto = $b['is_photo'] ?? false;
                if ($aPhoto && !$bPhoto) return -1;
                if (!$aPhoto && $bPhoto) return 1;
                return 0;
            });
        } catch (\Throwable $e) {
            error_log("Failed resolving attachments for application {$applicationId}: " . $e->getMessage());
        }

        return $attachments;
    }

    /**
     * Backward-compatible alias for getApplicationAttachments
     */
    public static function getApplicationPdfAttachments(int $applicationId, PDO $db): array
    {
        return self::getApplicationAttachments($applicationId, $db);
    }

    /**
     * Send a single outbox row using POST https://wbapi.in/send-api.php (multipart/form-data)
     * Enforces atomic claim token check and reliable retry schedule.
     * If the application has attached PDF document(s), sends as a WhatsApp document with PDF attached.
     */
    public static function sendOne(array $row, ?string $claimToken = null, ?array $settings = null): array
    {
        $db = Database::getConnection();
        if ($settings === null) {
            $settings = self::getSettings();
        }

        $rowId = (int)$row['id'];
        $appId = (int)$row['application_id'];
        $recipientUserId = $row['recipient_user_id'] ? (int)$row['recipient_user_id'] : null;
        $toMobile = (string)$row['recipient_mobile'];
        $messageBody = (string)$row['message_body'];
        $attempts = (int)$row['attempts'] + 1;

        // Never send a SENT record again
        $currStmt = $db->prepare("SELECT status, lock_token FROM whatsapp_notification_outbox WHERE id = ?");
        $currStmt->execute([$rowId]);
        $curr = $currStmt->fetch(PDO::FETCH_ASSOC);
        if (!$curr) {
            return ['status' => 'FAILED', 'error' => 'Outbox record not found'];
        }
        if ($curr['status'] === 'SENT') {
            return ['status' => 'SENT', 'error' => 'Record has already been sent'];
        }

        // Validate or establish atomic claim token
        if ($claimToken !== null) {
            if ($curr['lock_token'] !== $claimToken || $curr['status'] !== 'PROCESSING') {
                return ['status' => 'FAILED', 'error' => 'Lock token mismatch or row not claimed'];
            }
        } else {
            // Unclaimed direct call: atomically claim row now to prevent duplicate send
            $claimToken = bin2hex(random_bytes(16));
            $claimStmt = $db->prepare("
                UPDATE whatsapp_notification_outbox
                SET status = 'PROCESSING',
                    lock_token = :token,
                    locked_at = NOW(),
                    updated_at = NOW()
                WHERE id = :id
                  AND status != 'SENT'
                  AND (lock_token IS NULL OR locked_at <= NOW() - INTERVAL 2 MINUTE)
            ");
            $claimStmt->execute([':token' => $claimToken, ':id' => $rowId]);
            if ($claimStmt->rowCount() === 0) {
                return ['status' => 'FAILED', 'error' => 'Unable to claim row (already sent or locked by another worker)'];
            }
        }

        // Security check: validate API base URL host is strictly wbapi.in
        $baseUrl = rtrim($settings['api_base_url'] ?: self::DEFAULT_BASE_URL, '/');
        $parsedUrl = parse_url($baseUrl);
        $host = strtolower($parsedUrl['host'] ?? '');
        $scheme = strtolower($parsedUrl['scheme'] ?? '');

        if ($scheme !== 'https' || $host !== self::ALLOWED_API_HOST) {
            $errorMsg = "Security rejection: WhatsApp API host must be strictly https://" . self::ALLOWED_API_HOST;
            self::markFailedPermanent($db, $rowId, $claimToken, $attempts, 400, $errorMsg, $appId, $recipientUserId, $toMobile);
            return ['status' => 'FAILED', 'error' => $errorMsg];
        }

        $apiToken = $settings['api_token'];
        $sessionId = $settings['session_id'];

        if (empty($apiToken) || empty($sessionId)) {
            $errorMsg = "Configuration error: WhatsApp API token or Session ID is not configured.";
            self::markFailedPermanent($db, $rowId, $claimToken, $attempts, 400, $errorMsg, $appId, $recipientUserId, $toMobile);
            return ['status' => 'FAILED', 'error' => $errorMsg];
        }

        $endpointUrl = $baseUrl . self::SEND_ENDPOINT;

        // Check if application has attached photo or document(s)
        $attachments = ($appId > 0) ? self::getApplicationAttachments($appId, $db) : [];

        if (!empty($attachments)) {
            // Application with attached photo or document: send as WhatsApp document message with media attached
            $primaryAttachment = $attachments[0];
            $attMime = $primaryAttachment['mime_type'] ?? 'application/octet-stream';
            $cfile = new \CURLFile($primaryAttachment['full_path'], $attMime, $primaryAttachment['file_name']);

            $postFields = [
                'type' => 'document',
                'to' => $toMobile,
                'media' => $cfile,
                'text' => $messageBody,
                'sessionId' => $sessionId
            ];
        } else {
            // Standard text message (for applications without photo or document)
            $postFields = [
                'type' => 'text',
                'to' => $toMobile,
                'text' => $messageBody,
                'sessionId' => $sessionId
            ];
        }

        $headers = [
            'x-api-key: ' . $apiToken
        ];

        // Execute request via mock transport or server-side cURL (with 1 fast inline retry on transient timeout / 5xx)
        $response = self::executeHttpRequest($endpointUrl, $headers, $postFields);
        $httpCode = $response['http_code'];
        $rawBody = $response['body'];
        $curlError = $response['error'];
        $respHeaders = $response['headers'] ?? [];

        $json = !empty($rawBody) ? @json_decode($rawBody, true) : null;
        $isSuccess = ($httpCode >= 200 && $httpCode < 300)
            && is_array($json)
            && isset($json['success'])
            && ($json['success'] === true || $json['success'] === 'true' || $json['success'] === 1);

        if (!$isSuccess && ($httpCode === 0 || $httpCode >= 500)) {
            usleep(400000);
            $response = self::executeHttpRequest($endpointUrl, $headers, $postFields);
            $httpCode = $response['http_code'];
            $rawBody = $response['body'];
            $curlError = $response['error'];
            $respHeaders = $response['headers'] ?? [];
            $json = !empty($rawBody) ? @json_decode($rawBody, true) : null;
            $isSuccess = ($httpCode >= 200 && $httpCode < 300)
                && is_array($json)
                && isset($json['success'])
                && ($json['success'] === true || $json['success'] === 'true' || $json['success'] === 1);
        }

        if ($isSuccess) {
            $rawStatus = strtolower(trim((string)($json['data']['status'] ?? 'sent')));
            $providerStatus = ($rawStatus === 'pending' || $rawStatus === '') ? 'sent' : $rawStatus;
            $providerMsgId = $json['data']['messageId'] ?? ($json['data']['id'] ?? ($json['data']['key']['id'] ?? null));

            $update = $db->prepare("
                UPDATE whatsapp_notification_outbox
                SET status = 'SENT',
                    lock_token = NULL,
                    locked_at = NULL,
                    attempts = ?,
                    response_code = ?,
                    provider_status = ?,
                    provider_message_id = ?,
                    last_error = NULL,
                    sent_at = NOW(),
                    updated_at = NOW(),
                    next_attempt_at = NULL
                WHERE id = ? AND (lock_token = ? OR ? IS NULL)
            ");
            $update->execute([$attempts, $httpCode, $providerStatus, $providerMsgId, $rowId, $claimToken, $claimToken]);

            AuditService::log('WHATSAPP_NOTIFICATION_SENT', 'APPLICATION', (string)$appId, [
                'outbox_id' => $rowId,
                'recipient_id' => $recipientUserId,
                'recipient_mobile' => self::maskPhone($toMobile),
                'provider_status' => $providerStatus,
                'attempts' => $attempts,
                'has_attachment' => !empty($attachments),
                'attachment_count' => count($attachments)
            ]);

            // If there are additional attachments, dispatch them as additional document messages
            if (count($attachments) > 1) {
                for ($i = 1; $i < count($attachments); $i++) {
                    $extraAtt = $attachments[$i];
                    if (file_exists($extraAtt['full_path'])) {
                        $extraMime = $extraAtt['mime_type'] ?? 'application/octet-stream';
                        $extraCfile = new \CURLFile($extraAtt['full_path'], $extraMime, $extraAtt['file_name']);
                        $extraCaption = "Attachment #" . ($i + 1) . " (" . $extraAtt['field_label'] . ") - Application #{$appId}";
                        $extraFields = [
                            'type' => 'document',
                            'to' => $toMobile,
                            'media' => $extraCfile,
                            'text' => $extraCaption,
                            'sessionId' => $sessionId
                        ];
                        try {
                            self::executeHttpRequest($endpointUrl, $headers, $extraFields);
                        } catch (\Throwable $e) {}
                    }
                }
            }

            // Auto-transition application from PENDING to IN_PROCESS upon confirmed WhatsApp notification delivery
            if ($appId > 0) {
                try {
                    $chkApp = $db->prepare("SELECT id, status, app_ref FROM applications WHERE id = ? LIMIT 1");
                    $chkApp->execute([$appId]);
                    $appRow = $chkApp->fetch(PDO::FETCH_ASSOC);

                    if ($appRow && $appRow['status'] === 'PENDING') {
                        $updApp = $db->prepare("
                            UPDATE applications 
                            SET status = 'IN_PROCESS', 
                                updated_at = NOW() 
                            WHERE id = ? AND status = 'PENDING'
                        ");
                        $updApp->execute([$appId]);

                        if ($updApp->rowCount() > 0) {
                            $hist = $db->prepare("
                                INSERT INTO application_status_history (
                                    application_id, from_status, to_status, actor_user_id,
                                    actor_name, actor_role, remarks, created_at
                                ) VALUES (
                                    ?, 'PENDING', 'IN_PROCESS', ?,
                                    'WhatsApp Notification System', 'SYSTEM', 'Auto-transitioned to IN_PROCESS upon confirmed WhatsApp notification sent to operator', NOW()
                                )
                            ");
                            $hist->execute([$appId, $recipientUserId]);

                            AuditService::log('APPLICATION_AUTO_IN_PROCESS', 'APPLICATION', (string)$appId, [
                                'app_ref' => $appRow['app_ref'],
                                'outbox_id' => $rowId,
                                'trigger' => 'WHATSAPP_CONFIRMED_SENT'
                            ]);

                            // Auto-enqueue application into RTPS Certificate Check Queue if eligible
                            try {
                                \App\Services\RtpsCertificateService::enqueueApplication($appId);
                            } catch (\Throwable $qe) {
                                error_log("Failed to enqueue application {$appId} to RTPS Queue: " . $qe->getMessage());
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    error_log("Failed to auto-transition application {$appId} to IN_PROCESS: " . $e->getMessage());
                }
            }

            return ['status' => 'SENT', 'data' => $json['data'] ?? []];
        }

        // Error handling based on HTTP code and provider response
        $sanitizedError = self::sanitizeError($httpCode, $curlError, $rawBody, $json);

        // 400: Invalid or missing field -> Permanent failure
        if ($httpCode === 400) {
            self::markFailedPermanent($db, $rowId, $claimToken, $attempts, $httpCode, $sanitizedError, $appId, $recipientUserId, $toMobile);
            return ['status' => 'FAILED', 'error' => $sanitizedError];
        }

        // 401: Invalid API token -> Permanent failure, block provider sending, alert admin
        if ($httpCode === 401) {
            self::markFailedPermanent($db, $rowId, $claimToken, $attempts, $httpCode, $sanitizedError, $appId, $recipientUserId, $toMobile);
            self::blockProvider('Provider rejected API token with HTTP 401 Unauthorized');
            self::alertAdmins(
                'WhatsApp API Authentication Failed (HTTP 401)',
                'WBAPI rejected the API credentials. Provider sending is blocked until updated in Settings.',
                'DANGER',
                '/admin/settings#whatsapp-settings'
            );
            return ['status' => 'FAILED', 'error' => $sanitizedError];
        }

        // Check if Retry-After is supplied on 429
        $customDelay = null;
        if ($httpCode === 429) {
            $retryAfterHeader = $respHeaders['retry-after'] ?? ($respHeaders['Retry-After'] ?? null);
            if ($retryAfterHeader !== null && is_numeric($retryAfterHeader)) {
                $customDelay = max(60, min(86400, (int)$retryAfterHeader));
            }
            self::alertAdmins(
                'WhatsApp Quota Reached (HTTP 429)',
                'WBAPI message quota or rate limit reached. Delivery has been postponed and will retry automatically.',
                'WARNING',
                '/admin/whatsapp/logs'
            );
        }

        // Check max attempts
        if ($attempts >= self::MAX_ATTEMPTS) {
            $finalErr = "Max retries reached (" . self::MAX_ATTEMPTS . "). {$sanitizedError}";
            self::markFailedPermanent($db, $rowId, $claimToken, $attempts, $httpCode, $finalErr, $appId, $recipientUserId, $toMobile);
            self::alertAdmins(
                'WhatsApp Notification Delivery Failed',
                "WhatsApp notification for application #{$appId} failed permanently after " . self::MAX_ATTEMPTS . " attempts.",
                'DANGER',
                '/admin/whatsapp/logs'
            );
            return ['status' => 'FAILED', 'error' => $finalErr];
        }

        // Reliable Retry Backoff Schedule:
        // Attempt 1 -> +10s, Attempt 2 -> +30s, Attempt 3 -> +90s, Attempt 4 -> +5m, Attempt 5+ -> +10m
        $delaySeconds = $customDelay ?: match ($attempts) {
            1 => 10,
            2 => 30,
            3 => 90,
            4 => 300,
            default => 600
        };

        $nextAttemptAt = date('Y-m-d H:i:s', time() + $delaySeconds);

        $update = $db->prepare("
            UPDATE whatsapp_notification_outbox
            SET status = 'PENDING',
                lock_token = NULL,
                locked_at = NULL,
                attempts = ?,
                response_code = ?,
                last_error = ?,
                next_attempt_at = ?,
                updated_at = NOW()
            WHERE id = ? AND (lock_token = ? OR ? IS NULL)
        ");
        $update->execute([$attempts, $httpCode ?: null, $sanitizedError, $nextAttemptAt, $rowId, $claimToken, $claimToken]);

        AuditService::log('WHATSAPP_NOTIFICATION_FAILED', 'APPLICATION', (string)$appId, [
            'outbox_id' => $rowId,
            'recipient_id' => $recipientUserId,
            'recipient_mobile' => self::maskPhone($toMobile),
            'http_code' => $httpCode,
            'attempts' => $attempts,
            'next_attempt_at' => $nextAttemptAt,
            'error' => $sanitizedError
        ]);

        return [
            'status' => 'PENDING',
            'attempts' => $attempts,
            'next_attempt_at' => $nextAttemptAt,
            'error' => $sanitizedError
        ];
    }

    /**
     * Permanent failure helper
     */
    private static function markFailedPermanent(
        PDO $db,
        int $rowId,
        ?string $claimToken,
        int $attempts,
        int $httpCode,
        string $error,
        int $appId,
        ?int $recipientUserId,
        string $toMobile
    ): void {
        $update = $db->prepare("
            UPDATE whatsapp_notification_outbox
            SET status = 'FAILED',
                lock_token = NULL,
                locked_at = NULL,
                attempts = ?,
                response_code = ?,
                last_error = ?,
                next_attempt_at = NULL,
                updated_at = NOW()
            WHERE id = ? AND (lock_token = ? OR ? IS NULL)
        ");
        $update->execute([$attempts, $httpCode ?: null, $error, $rowId, $claimToken, $claimToken]);

        AuditService::log('WHATSAPP_NOTIFICATION_FAILED', 'APPLICATION', (string)$appId, [
            'outbox_id' => $rowId,
            'recipient_id' => $recipientUserId,
            'recipient_mobile' => self::maskPhone($toMobile),
            'http_code' => $httpCode,
            'attempts' => $attempts,
            'permanent' => true,
            'error' => $error
        ]);
    }

    /**
     * Sanitize error message to prevent leaking tokens, raw URLs, or credentials
     */
    private static function sanitizeError(int $httpCode, string $curlError, ?string $rawBody, ?array $json): string
    {
        if ($httpCode === 401) {
            return "Authentication failed (HTTP 401): Invalid API token or unauthorized session.";
        }
        if ($httpCode === 400) {
            $msg = $json['message'] ?? ($json['error'] ?? 'Bad request / invalid parameters');
            return "Invalid request (HTTP 400): " . htmlspecialchars(substr((string)$msg, 0, 150), ENT_QUOTES, 'UTF-8');
        }
        if ($httpCode === 429) {
            return "Provider rate limit or quota exceeded (HTTP 429). Retry scheduled.";
        }
        if ($httpCode === 502) {
            return "Provider gateway error (HTTP 502). Retry scheduled.";
        }
        if (!empty($curlError)) {
            // Strip any long token-like strings
            return "Connection error: " . preg_replace('/[a-zA-Z0-9_-]{20,}/', '***', substr($curlError, 0, 150));
        }
        if ($json === null && !empty($rawBody)) {
            return "Provider returned invalid non-JSON response (HTTP {$httpCode}).";
        }
        if (isset($json['message'])) {
            return "Provider error (HTTP {$httpCode}): " . htmlspecialchars(substr((string)$json['message'], 0, 150), ENT_QUOTES, 'UTF-8');
        }
        return "Temporary provider failure (HTTP {$httpCode}). Retry scheduled.";
    }

    /**
     * Execute server-side HTTP request via cURL with SSL verification and short timeouts
     */
    private static function executeHttpRequest(string $url, array $headers, array $postFields): array
    {
        // If a mock transport is registered, use it
        if (self::$transport !== null && is_callable(self::$transport)) {
            return call_user_func(self::$transport, $url, $headers, $postFields);
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        // Resolve CA certificate bundle for reliable SSL verification (prevents Windows OpenSSL issuer errors)
        $caPath = self::getCaBundlePath();
        if ($caPath !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $caPath);
        }

        $rawResponse = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $error = curl_error($ch);
        curl_close($ch);

        $parsedHeaders = [];
        $body = '';

        if ($rawResponse !== false && is_string($rawResponse)) {
            $headerText = substr($rawResponse, 0, $headerSize);
            $body = substr($rawResponse, $headerSize);

            foreach (explode("\r\n", $headerText) as $line) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $parsedHeaders[strtolower(trim($k))] = trim($v);
                }
            }
        }

        return [
            'http_code' => $httpCode,
            'body' => $body,
            'error' => $error ?: '',
            'headers' => $parsedHeaders
        ];
    }

    /**
     * Resolve CA certificate bundle path to ensure strict SSL verification works reliably across Windows and Linux
     */
    private static function getCaBundlePath(): ?string
    {
        $iniCa = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');
        if (!empty($iniCa) && file_exists($iniCa)) {
            return $iniCa;
        }

        $projectCa = dirname(__DIR__, 2) . '/storage/cacert.pem';
        if (file_exists($projectCa)) {
            return $projectCa;
        }

        $knownPaths = [
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            'C:\\xampp\\perl\\vendor\\lib\\Mozilla\\CA\\cacert.pem',
            'C:\\xampp\\phpMyAdmin\\vendor\\composer\\ca-bundle\\res\\cacert.pem',
            'C:\\Windows\\System32\\curl-ca-bundle.crt',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt'
        ];
        foreach ($knownPaths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Admin action: Retry a FAILED outbox message.
     * Prevents duplicates by atomically resetting FAILED row to PENDING and invoking atomic dispatcher.
     * Never calls sendOne() directly on an unclaimed row!
     * Never touches a SENT row!
     */
    public static function retryFailedMessage(int $outboxId, int $adminUserId): array
    {
        $db = Database::getConnection();

        // Atomic check and reset: ONLY works on FAILED records!
        $resetStmt = $db->prepare("
            UPDATE whatsapp_notification_outbox
            SET status = 'PENDING',
                lock_token = NULL,
                locked_at = NULL,
                next_attempt_at = NOW(),
                last_error = CONCAT('Admin retry requested by admin #', ?, ' at ', NOW()),
                updated_at = NOW()
            WHERE id = ? AND status = 'FAILED'
        ");
        $resetStmt->execute([$adminUserId, $outboxId]);

        if ($resetStmt->rowCount() === 0) {
            // Check why it wasn't updated
            $chk = $db->prepare("SELECT status FROM whatsapp_notification_outbox WHERE id = ?");
            $chk->execute([$outboxId]);
            $currentStatus = $chk->fetchColumn();

            if ($currentStatus === 'SENT') {
                return [
                    'success' => false,
                    'error' => 'This message has already been delivered successfully. Duplicate sending is prevented.'
                ];
            }
            if ($currentStatus === 'PROCESSING') {
                return [
                    'success' => false,
                    'error' => 'This message is currently being processed by another worker.'
                ];
            }
            if ($currentStatus === 'PENDING') {
                return [
                    'success' => false,
                    'error' => 'This message is already queued for delivery.'
                ];
            }

            return [
                'success' => false,
                'error' => 'Record not found or not eligible for retry.'
            ];
        }

        AuditService::log('WHATSAPP_NOTIFICATION_QUEUED', 'APPLICATION', (string)$outboxId, [
            'action' => 'admin_retry',
            'outbox_id' => $outboxId,
            'admin_user_id' => $adminUserId
        ]);

        // Dispatch via atomic claim token (never calls sendOne on an unclaimed row!)
        $dispatchSummary = self::dispatchPending(1, $outboxId);

        return [
            'success' => true,
            'result' => $dispatchSummary
        ];
    }

    /**
     * Load dedicated Forgot Password OTP WhatsApp gateway settings (optional override).
     * When enabled with token + sessionId, ONLY Forgot Password OTPs use this gateway;
     * all other portal notifications keep using the main WhatsApp settings unchanged.
     */
    public static function getOtpSettings(): array
    {
        $out = [
            'enabled'    => false,
            'base_url'   => 'https://wa.panmitra.in',
            'api_token'  => '',
            'session_id' => '',
        ];
        try {
            $db = Database::getConnection();
            $rows = $db->query("
                SELECT setting_key, setting_value
                FROM settings
                WHERE setting_key IN ('otp_whatsapp_enabled', 'otp_whatsapp_base_url', 'otp_whatsapp_token', 'otp_whatsapp_session_id')
            ")->fetchAll(PDO::FETCH_KEY_PAIR);

            if (is_array($rows)) {
                $out['enabled'] = ((string)($rows['otp_whatsapp_enabled'] ?? '0') === '1');
                if (!empty(trim((string)($rows['otp_whatsapp_base_url'] ?? '')))) {
                    $out['base_url'] = rtrim(trim((string)$rows['otp_whatsapp_base_url']), '/');
                }
                $out['api_token'] = trim((string)($rows['otp_whatsapp_token'] ?? ''));
                $out['session_id'] = trim((string)($rows['otp_whatsapp_session_id'] ?? ''));
            }
        } catch (\Throwable $e) {}
        return $out;
    }

    /**
     * Check whether Forgot Password OTP WhatsApp messaging is ready (dedicated OTP gateway OR main WhatsApp gateway).
     */
    public static function isOtpReady(?array $settings = null): bool
    {
        $otpCfg = self::getOtpSettings();
        if ($otpCfg['enabled'] && $otpCfg['api_token'] !== '' && $otpCfg['session_id'] !== '') {
            $parsed = parse_url($otpCfg['base_url']);
            $scheme = strtolower((string)($parsed['scheme'] ?? ''));
            $host = strtolower((string)($parsed['host'] ?? ''));
            $allowedOtpHosts = ['wa.panmitra.in', 'www.wa.panmitra.in', 'wbapi.in', 'www.wbapi.in'];
            if ($scheme === 'https' && in_array($host, $allowedOtpHosts, true)) {
                return true;
            }
        }

        if ($settings === null) {
            $settings = self::getSettings();
        }
        $allowedCheck = self::isSendingAllowed($settings);
        return !empty($allowedCheck['allowed'])
            && trim((string)($settings['api_token'] ?? '')) !== ''
            && trim((string)($settings['session_id'] ?? '')) !== '';
    }

    /**
     * Send an immediate text WhatsApp message synchronously (used for Forgot Password OTPs).
     * Uses dedicated OTP WhatsApp gateway if configured, otherwise falls back to main WhatsApp settings.
     * Records a redacted audit entry in audit_logs without persisting raw OTP secrets.
     *
     * @return array{success: bool, error: ?string, to?: string}
     */
    public static function sendDirectText(
        string $mobile,
        string $messageBody,
        string $eventType = 'PASSWORD_RESET_OTP',
        ?int $userId = null,
        bool $redactBodyInLog = true
    ): array {
        $settings = self::getSettings();
        $otpCfg = ($eventType === 'PASSWORD_RESET_OTP') ? self::getOtpSettings() : ['enabled' => false, 'api_token' => '', 'session_id' => '', 'base_url' => ''];
        $useDedicatedOtp = ($otpCfg['enabled'] && $otpCfg['api_token'] !== '' && $otpCfg['session_id'] !== '');

        if ($useDedicatedOtp) {
            $baseUrl = rtrim($otpCfg['base_url'] ?: 'https://wa.panmitra.in', '/');
            $parsedUrl = parse_url($baseUrl);
            $host = strtolower((string)($parsedUrl['host'] ?? ''));
            $scheme = strtolower((string)($parsedUrl['scheme'] ?? ''));
            $allowedOtpHosts = ['wa.panmitra.in', 'www.wa.panmitra.in', 'wbapi.in', 'www.wbapi.in'];
            if ($scheme !== 'https' || !in_array($host, $allowedOtpHosts, true)) {
                return [
                    'success' => false,
                    'error'   => 'Dedicated OTP WhatsApp API host is invalid (allowed: wa.panmitra.in or wbapi.in).',
                ];
            }
            $apiToken = $otpCfg['api_token'];
            $sessionId = $otpCfg['session_id'];
        } else {
            $allowedCheck = self::isSendingAllowed($settings);
            if (empty($allowedCheck['allowed'])) {
                return [
                    'success' => false,
                    'error'   => (string)($allowedCheck['reason'] ?? 'WhatsApp service is disabled or not configured.'),
                ];
            }

            $baseUrl = rtrim($settings['api_base_url'] ?: self::DEFAULT_BASE_URL, '/');
            $parsedUrl = parse_url($baseUrl);
            $host = strtolower((string)($parsedUrl['host'] ?? ''));
            $scheme = strtolower((string)($parsedUrl['scheme'] ?? ''));
            if ($scheme !== 'https' || $host !== self::ALLOWED_API_HOST) {
                return [
                    'success' => false,
                    'error'   => 'WhatsApp API host configuration is invalid.',
                ];
            }

            $apiToken = $settings['api_token'];
            $sessionId = $settings['session_id'];
            if ($apiToken === '' || $sessionId === '') {
                return [
                    'success' => false,
                    'error'   => 'WhatsApp API token or Session ID is not configured.',
                ];
            }
        }

        $toMobile = self::normalizePhone($mobile, $settings['default_country_code']);
        if (!$toMobile) {
            return [
                'success' => false,
                'error'   => 'Valid 10-digit WhatsApp mobile number is required.',
            ];
        }

        $endpointUrl = $baseUrl . self::SEND_ENDPOINT;
        $headers = ['x-api-key: ' . $apiToken];
        $postFields = [
            'type'      => 'text',
            'to'        => $toMobile,
            'text'      => $messageBody,
            'sessionId' => $sessionId,
        ];

        $response = self::executeHttpRequest($endpointUrl, $headers, $postFields);
        $httpCode = (int)($response['http_code'] ?? 0);
        $rawBody = (string)($response['body'] ?? '');
        $curlError = (string)($response['error'] ?? '');

        $json = $rawBody !== '' ? @json_decode($rawBody, true) : null;
        $isSuccess = ($httpCode >= 200 && $httpCode < 300)
            && is_array($json)
            && isset($json['success'])
            && ($json['success'] === true || $json['success'] === 'true' || $json['success'] === 1);

        $errorMsg = null;
        if (!$isSuccess) {
            if (is_array($json) && !empty($json['message'])) {
                $errorMsg = (string)$json['message'];
            } elseif (is_array($json) && !empty($json['error'])) {
                $errorMsg = (string)$json['error'];
            } else {
                $errorMsg = $curlError !== '' ? $curlError : "WhatsApp API rejected OTP message (HTTP {$httpCode}).";
            }
        }

        try {
            $loggedBody = $redactBodyInLog ? '[Transactional OTP message - content redacted]' : $messageBody;
            $providerId = is_array($json['data'] ?? null) ? (string)($json['data']['messageId'] ?? ($json['data']['id'] ?? '')) : '';
            AuditService::log($isSuccess ? 'WHATSAPP_DIRECT_SENT' : 'WHATSAPP_DIRECT_FAILED', 'USER', (string)($userId ?? 0), [
                'event_type'  => $eventType,
                'gateway'     => $useDedicatedOtp ? ('dedicated_otp:' . $host) : 'main_whatsapp',
                'to'          => self::maskPhone($toMobile),
                'http_code'   => $httpCode,
                'provider_id' => $providerId !== '' ? $providerId : null,
                'body_log'    => $loggedBody,
                'error'       => $errorMsg,
            ], $userId);
        } catch (\Throwable $e) {
            error_log('WhatsApp sendDirectText audit log error: ' . $e->getMessage());
        }

        return [
            'success' => $isSuccess,
            'error'   => $errorMsg,
            'to'      => $toMobile,
        ];
    }
}
