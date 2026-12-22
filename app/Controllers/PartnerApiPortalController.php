<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Services\AuthService;
use App\Services\PanCardApiService;
use App\Services\PartnerApiHelper;
use App\Services\RationCardApiService;
use App\Services\WalletService;
use PDO;

/**
 * Logged-in Partner Self-Service API Portal & Admin User Picker Search.
 */
class PartnerApiPortalController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * GET /admin/partner-api/search-users
     * Live AJAX search for Admin Partner Account picker dropdown.
     */
    public function adminSearchUsers(): void
    {
        PartnerApiHelper::handleAdminSearchUsers($this->db);
    }

    /**
     * GET /partner/api-docs
     * Show linked Partner API keys, wallet balance, webhook editor, and code documentation
     * to a logged-in Retailer, Distributor, or Admin whose account has been made a partner.
     */
    public function apiDocs(): void
    {
        if (!AuthService::check()) {
            $_SESSION['flash_error'] = 'Please log in to view your API access.';
            header('Location: /login');
            exit;
        }

        $user = AuthService::user();
        $userId = (int)$user['id'];
        $userRole = strtoupper((string)($user['role'] ?? 'USER'));

        $keysData = PartnerApiHelper::getUserPartnerKeys($this->db, $userId);
        $panKeys = $keysData['pan_keys'];
        $rationKeys = $keysData['ration_keys'];

        $panCfg = PanCardApiService::getServiceConfig($this->db);
        $rationCfg = RationCardApiService::getSettings($this->db);
        WalletService::getOrCreateWallet($userId);
        $walletBalance = WalletService::getBalance($userId);

        $baseUrl = PartnerApiHelper::currentBaseUrl();
        $csrfToken = AuthService::generateCsrfToken();

        require dirname(__DIR__) . '/Views/user/partner_api_docs.php';
    }

    /**
     * POST /partner/api-docs/webhook
     * Allow linked Partner account to save/update their own Webhook Callback URL.
     */
    public function updateWebhook(): void
    {
        if (!AuthService::check()) {
            header('Location: /login');
            exit;
        }

        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid security token (CSRF). Please refresh and try again.';
            header('Location: /partner/api-docs');
            exit;
        }

        $user = AuthService::user();
        $userId = (int)$user['id'];
        $service = strtolower(trim((string)($_POST['service'] ?? '')));
        $keyId = (int)($_POST['key_id'] ?? 0);
        $webhookUrl = trim((string)($_POST['webhook_url'] ?? ''));

        $table = match ($service) {
            'pan'    => 'pan_card_api_partners',
            'ration' => 'ration_card_api_partners',
            default  => '',
        };

        try {
            if ($table === '') {
                throw new \Exception('Unknown API service type.');
            }
            PartnerApiHelper::updatePartnerWebhookByOwner($this->db, $table, $keyId, $userId, $webhookUrl);
            $_SESSION['flash_success'] = $webhookUrl !== ''
                ? 'Webhook callback URL updated successfully.'
                : 'Webhook callback URL cleared.';
        } catch (\Throwable $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        header('Location: /partner/api-docs');
        exit;
    }
}
