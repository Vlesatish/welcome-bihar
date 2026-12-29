<?php
namespace App\Controllers;

use App\Config\Database;
use App\Services\AuthService;
use App\Services\AuditService;
use Exception;

class SettingsController
{
    public function __construct()
    {
        if (!AuthService::isAdmin()) {
            header('Location: /login');
            exit;
        }
    }

    public function index(): void
    {
        $db = Database::getConnection();

        $rows = $db->query("SELECT setting_key, setting_value, setting_group, description FROM settings")->fetchAll();
        $settings = [];
        foreach ($rows as $r) {
            $settings[$r['setting_key']] = $r['setting_value'];
        }

        // Enrich with WhatsApp provider health status
        $wa = \App\Services\WhatsAppNotificationService::getSettings();
        $settings['is_env_controlled'] = $wa['is_env_controlled'];
        $settings['whatsapp_provider_blocked'] = $wa['provider_blocked'];
        $settings['whatsapp_provider_blocked_reason'] = $wa['provider_blocked_reason'];
        $settings['whatsapp_last_status'] = $wa['last_status'];
        $settings['whatsapp_last_status_checked_at'] = $wa['last_status_checked_at'];

        require dirname(__DIR__) . '/Views/admin/settings.php';
    }

    public function save(): void
    {
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /admin/settings');
            exit;
        }

        $db = Database::getConnection();

        $allowedKeys = [
            'portal_name', 'portal_tagline', 'default_language', 'support_phone', 'support_email',
            'support_whatsapp_enabled', 'support_whatsapp_number', 'support_whatsapp_message',
            'distributor_review_required', 'refund_on_rejection',
            'gateway_auto_upi', 'gateway_merchant_name', 'gateway_upi_id',
            'allapi_mode', 'allapi_base_url', 'allapi_create_endpoint', 'allapi_status_endpoint',
            'allapi_redirect_url', 'allapi_callback_url', 'allapi_token',
            'whatsapp_enabled', 'whatsapp_api_base_url', 'whatsapp_api_token', 'whatsapp_session_id', 'whatsapp_default_country_code',
            'otp_whatsapp_enabled', 'otp_whatsapp_base_url', 'otp_whatsapp_token', 'otp_whatsapp_session_id',
            'portal_notice_enabled', 'portal_notice_badge', 'portal_notice_style', 'portal_notice_text',
            'pan_worker_api_key',
            'aadhaar_pan_enabled', 'aadhaar_pan_api_url', 'aadhaar_pan_api_key', 'aadhaar_pan_fee',
            'ration_card_enabled', 'ration_card_fee'
        ];

        // Sanitize Floating WhatsApp Support number (digits only)
        if (isset($_POST['support_whatsapp_number'])) {
            $_POST['support_whatsapp_number'] = preg_replace('/\D+/', '', (string)$_POST['support_whatsapp_number']);
        }

        // Validate Ration Card fee is non-negative numeric
        if (isset($_POST['ration_card_fee']) && trim((string)$_POST['ration_card_fee']) !== '') {
            if (!is_numeric($_POST['ration_card_fee']) || (float)$_POST['ration_card_fee'] < 0) {
                $_SESSION['flash_error'] = 'Ration Card application fee must be 0 or greater.';
                header('Location: /admin/settings#ration-card-settings');
                exit;
            }
            $_POST['ration_card_fee'] = number_format(max(0.0, (float)$_POST['ration_card_fee']), 2, '.', '');
        }

        // Security check for Aadhaar to PAN API URL: must use HTTPS
        if (isset($_POST['aadhaar_pan_api_url']) && trim((string)$_POST['aadhaar_pan_api_url']) !== '') {
            $apUrl = trim((string)$_POST['aadhaar_pan_api_url']);
            $apParsed = parse_url($apUrl);
            $apScheme = strtolower($apParsed['scheme'] ?? '');
            $apHost = strtolower($apParsed['host'] ?? '');
            if ($apScheme !== 'https' || $apHost === '') {
                $_SESSION['flash_error'] = 'Security Error: Aadhaar to PAN API URL must be a valid HTTPS URL.';
                header('Location: /admin/settings#aadhaar-pan-settings');
                exit;
            }
        }

        // Validate Aadhaar to PAN fee is non-negative numeric
        if (isset($_POST['aadhaar_pan_fee']) && trim((string)$_POST['aadhaar_pan_fee']) !== '') {
            if (!is_numeric($_POST['aadhaar_pan_fee']) || (float)$_POST['aadhaar_pan_fee'] < 0) {
                $_SESSION['flash_error'] = 'Aadhaar to PAN lookup fee must be 0 or greater.';
                header('Location: /admin/settings#aadhaar-pan-settings');
                exit;
            }
            $_POST['aadhaar_pan_fee'] = number_format(max(0.0, (float)$_POST['aadhaar_pan_fee']), 2, '.', '');
        }

        // Security check for Dedicated Forgot Password OTP WhatsApp Base URL
        if (isset($_POST['otp_whatsapp_base_url']) && trim((string)$_POST['otp_whatsapp_base_url']) !== '') {
            $oUrl = trim((string)$_POST['otp_whatsapp_base_url']);
            $oParsed = parse_url($oUrl);
            $oScheme = strtolower($oParsed['scheme'] ?? '');
            $oHost = strtolower($oParsed['host'] ?? '');
            $allowedOtpHosts = ['wa.panmitra.in', 'www.wa.panmitra.in', 'wbapi.in', 'www.wbapi.in'];
            if ($oScheme !== 'https' || !in_array($oHost, $allowedOtpHosts, true)) {
                $_SESSION['flash_error'] = 'Security Error: OTP WhatsApp Base URL must use HTTPS and host wa.panmitra.in or wbapi.in';
                header('Location: /admin/settings#otp-whatsapp-settings');
                exit;
            }
            $_POST['otp_whatsapp_base_url'] = rtrim($oUrl, '/');
        }

        // Security check for WhatsApp API Base URL: restrict strictly to wbapi.in and HTTPS
        if (isset($_POST['whatsapp_api_base_url']) && trim((string)$_POST['whatsapp_api_base_url']) !== '') {
            $wUrl = trim((string)$_POST['whatsapp_api_base_url']);
            $parsed = parse_url($wUrl);
            $scheme = strtolower($parsed['scheme'] ?? '');
            $host = strtolower($parsed['host'] ?? '');
            if ($scheme !== 'https' || $host !== 'wbapi.in') {
                $_SESSION['flash_error'] = 'Security Error: WhatsApp API Base URL must use HTTPS and host wbapi.in';
                header('Location: /admin/settings');
                exit;
            }
        }

        // Security check for ALL API Base URL: restrict strictly to HTTPS and allowed allapi.in host
        if (isset($_POST['allapi_base_url']) && trim((string)$_POST['allapi_base_url']) !== '') {
            $aUrl = trim((string)$_POST['allapi_base_url']);
            $parsed = parse_url($aUrl);
            $scheme = strtolower($parsed['scheme'] ?? '');
            $host = strtolower($parsed['host'] ?? '');
            $allowedAllApiHosts = ['allapi.in', 'www.allapi.in', 'api.allapi.in'];
            if ($scheme !== 'https' || !in_array($host, $allowedAllApiHosts, true)) {
                $_SESSION['flash_error'] = 'Security Error: ALL API Base URL must use HTTPS and an official allapi.in host.';
                header('Location: /admin/settings');
                exit;
            }
        }

        // Security check for ALL API relative endpoint paths (prevent scheme/host override)
        foreach (['allapi_create_endpoint', 'allapi_status_endpoint'] as $epKey) {
            if (isset($_POST[$epKey]) && trim((string)$_POST[$epKey]) !== '') {
                $epVal = trim((string)$_POST[$epKey]);
                if (!str_starts_with($epVal, '/') || str_contains($epVal, '://') || str_starts_with($epVal, '//')) {
                    $_SESSION['flash_error'] = 'Security Error: ALL API endpoint paths must be relative paths starting with /.';
                    header('Location: /admin/settings');
                    exit;
                }
            }
        }

        // Security check for redirect/callback URLs (only allow http/https, no javascript:/data:)
        foreach (['allapi_redirect_url', 'allapi_callback_url'] as $cbKey) {
            if (isset($_POST[$cbKey]) && trim((string)$_POST[$cbKey]) !== '') {
                $cbVal = trim((string)$_POST[$cbKey]);
                $cbScheme = strtolower((string)(parse_url($cbVal, PHP_URL_SCHEME) ?? ''));
                if (!in_array($cbScheme, ['http', 'https'], true)) {
                    $_SESSION['flash_error'] = 'Security Error: Callback and redirect URLs must use HTTP or HTTPS.';
                    header('Location: /admin/settings');
                    exit;
                }
            }
        }

        $stmt = $db->prepare("
            INSERT INTO settings (setting_key, setting_value, updated_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ");

        $updatedCount = 0;
        $waUpdated = false;
        $hasEnvEnabled = (getenv('WHATSAPP_ENABLED') !== false || isset($_ENV['WHATSAPP_ENABLED']));

        foreach ($allowedKeys as $key) {
            if ($key === 'whatsapp_enabled' && $hasEnvEnabled) {
                // If controlled by environment, do not pretend database setting controls it
                continue;
            }

            if (isset($_POST[$key])) {
                $val = trim((string)$_POST[$key]);
                // If API token is blank on submit, preserve existing token!
                if ($key === 'allapi_token' && $val === '') {
                    continue;
                }
                if ($key === 'whatsapp_api_token' && $val === '') {
                    continue;
                }
                if ($key === 'otp_whatsapp_token' && $val === '') {
                    continue;
                }
                if ($key === 'aadhaar_pan_api_key' && $val === '') {
                    continue;
                }
                $stmt->execute([$key, $val]);
                $updatedCount++;
                if (str_starts_with($key, 'whatsapp_')) {
                    $waUpdated = true;
                }
            }
        }

        // Checkbox toggles that may be unchecked in POST
        if (!isset($_POST['gateway_auto_upi'])) {
            $stmt->execute(['gateway_auto_upi', '0']);
        }
        if (!isset($_POST['distributor_review_required'])) {
            $stmt->execute(['distributor_review_required', '0']);
        }
        if (!isset($_POST['refund_on_rejection'])) {
            $stmt->execute(['refund_on_rejection', '0']);
        }
        if (!$hasEnvEnabled && !isset($_POST['whatsapp_enabled'])) {
            $stmt->execute(['whatsapp_enabled', '0']);
            $waUpdated = true;
        }
        if (!isset($_POST['aadhaar_pan_enabled'])) {
            $stmt->execute(['aadhaar_pan_enabled', '0']);
        }
        if (!isset($_POST['ration_card_enabled'])) {
            $stmt->execute(['ration_card_enabled', '0']);
        }
        if (!isset($_POST['support_whatsapp_enabled'])) {
            $stmt->execute(['support_whatsapp_enabled', '0']);
        }
        if (!isset($_POST['otp_whatsapp_enabled'])) {
            $stmt->execute(['otp_whatsapp_enabled', '0']);
        }
        if (!isset($_POST['portal_notice_enabled'])) {
            $stmt->execute(['portal_notice_enabled', '0']);
        }

        AuditService::log('SETTINGS_UPDATED', 'SETTINGS', 'SYSTEM', ['updated_keys' => $updatedCount]);
        if ($waUpdated) {
            AuditService::log('WHATSAPP_SETTINGS_UPDATED', 'SETTINGS', 'WHATSAPP', ['updated' => true]);

            // Auto-check connection status on credential update
            $statusRes = \App\Services\WhatsAppNotificationService::checkSessionStatus();
            if ($statusRes['status'] === 'Connected') {
                \App\Services\WhatsAppNotificationService::unblockProvider();
            }
        }

        $_SESSION['flash_success'] = 'System settings updated successfully.';
        header('Location: /admin/settings');
        exit;
    }

    public function checkWhatsAppSession(): void
    {
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /admin/settings#whatsapp-settings');
            exit;
        }

        $res = \App\Services\WhatsAppNotificationService::checkSessionStatus();
        if ($res['status'] === 'Connected') {
            $_SESSION['flash_success'] = 'WhatsApp Session Status: Connected. ' . $res['message'];
        } elseif ($res['status'] === 'Disconnected') {
            $_SESSION['flash_warning'] = 'WhatsApp Session Status: Disconnected. ' . $res['message'];
        } elseif ($res['status'] === 'Not Configured') {
            $_SESSION['flash_info'] = 'WhatsApp Session Status: Not Configured. ' . $res['message'];
        } else {
            $_SESSION['flash_error'] = 'WhatsApp Session Status: ' . $res['status'] . '. ' . $res['message'];
        }

        header('Location: /admin/settings#whatsapp-settings');
        exit;
    }

    public function unblockWhatsApp(): void
    {
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /admin/settings#whatsapp-settings');
            exit;
        }

        // Verify session first! Allow ADMIN to clear block only after successful session check
        $res = \App\Services\WhatsAppNotificationService::checkSessionStatus();
        if ($res['status'] === 'Connected') {
            \App\Services\WhatsAppNotificationService::unblockProvider();
            $_SESSION['flash_success'] = 'Provider block cleared successfully! Session verified as Connected.';
        } else {
            $_SESSION['flash_error'] = 'Cannot clear block: Session verification returned ' . $res['status'] . ' (' . $res['message'] . '). Please ensure valid credentials are saved before unblocking.';
        }

        header('Location: /admin/settings#whatsapp-settings');
        exit;
    }
}
