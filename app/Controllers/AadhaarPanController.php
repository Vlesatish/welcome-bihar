<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Services\AadhaarPanService;
use App\Services\AuthService;
use App\Services\WalletService;
use PDO;

/**
 * Controller: Aadhaar to PAN Finder
 * - Admin: lookup + all recent lookups + API settings link
 * - Retailer & Distributor: lookup + their own recent lookups
 */
class AadhaarPanController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    private function requireAllowedUser(bool $isJson = false): array
    {
        if (!AuthService::check()) {
            if ($isJson) {
                $this->json(['success' => false, 'message' => 'Please log in first.'], 401);
            }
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
            if ($isJson) {
                $this->json(['success' => false, 'message' => 'Access denied.'], 403);
            }
            header('Location: /admin/dashboard');
            exit;
        }

        return $user;
    }

    private function isJsonRequest(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
        return $xhr === 'xmlhttprequest'
            || str_contains($accept, 'application/json')
            || !empty($_POST['ajax']);
    }

    private function json(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function fetchRecentLogs(int $userId, bool $isAdmin, string $search = '', string $statusFilter = ''): array
    {
        try {
            if ($isAdmin) {
                $where = [];
                $params = [];

                if ($search !== '') {
                    $like = '%' . $search . '%';
                    $where[] = "(l.aadhaar_no LIKE ? OR l.pan_no LIKE ? OR u.name LIKE ? OR u.mobile LIKE ?)";
                    array_push($params, $like, $like, $like, $like);
                }

                if (in_array($statusFilter, ['SUCCESS', 'FAILED'], true)) {
                    $where[] = "l.status = ?";
                    $params[] = $statusFilter;
                }

                $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
                $limit = $where ? 100 : 50;

                $stmt = $this->db->prepare("
                    SELECT l.*, u.name AS user_name, u.mobile AS user_mobile
                    FROM aadhaar_pan_logs l
                    LEFT JOIN users u ON u.id = l.user_id
                    {$whereSql}
                    ORDER BY l.id DESC
                    LIMIT {$limit}
                ");
                $stmt->execute($params);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            $stmt = $this->db->prepare("
                SELECT l.*
                FROM aadhaar_pan_logs l
                WHERE l.user_id = ?
                ORDER BY l.id DESC
                LIMIT 20
            ");
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('AadhaarPanController::fetchRecentLogs warning: ' . $e->getMessage());
            return [];
        }
    }

    private function fetchAdminStats(): array
    {
        $defaults = [
            'today_fee'   => 0.00,
            'month_fee'   => 0.00,
            'total_fee'   => 0.00,
            'total_count' => 0,
            'found_count' => 0,
        ];
        try {
            $row = $this->db->query("
                SELECT
                    COALESCE(SUM(CASE WHEN DATE(created_at) = CURDATE() THEN fee_charged ELSE 0 END), 0) AS today_fee,
                    COALESCE(SUM(CASE WHEN YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) THEN fee_charged ELSE 0 END), 0) AS month_fee,
                    COALESCE(SUM(fee_charged), 0) AS total_fee,
                    COUNT(*) AS total_count,
                    SUM(CASE WHEN status = 'SUCCESS' THEN 1 ELSE 0 END) AS found_count
                FROM aadhaar_pan_logs
            ")->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'today_fee'   => (float)($row['today_fee'] ?? 0),
                    'month_fee'   => (float)($row['month_fee'] ?? 0),
                    'total_fee'   => (float)($row['total_fee'] ?? 0),
                    'total_count' => (int)($row['total_count'] ?? 0),
                    'found_count' => (int)($row['found_count'] ?? 0),
                ];
            }
        } catch (\Throwable $e) {
            error_log('AadhaarPanController::fetchAdminStats warning: ' . $e->getMessage());
        }
        return $defaults;
    }

    /**
     * GET /services/aadhaar-to-pan
     */
    public function index(): void
    {
        $user = $this->requireAllowedUser(false);
        $userId = (int)$user['id'];
        $isAdmin = (($user['role'] ?? '') === 'ADMIN');

        $cfg = AadhaarPanService::getSettings();
        $serviceEnabled = (bool)$cfg['enabled'];
        $serviceFee = (float)$cfg['fee'];

        $searchQuery = $isAdmin ? trim((string)($_GET['q'] ?? '')) : '';
        $statusFilter = $isAdmin ? strtoupper(trim((string)($_GET['status'] ?? ''))) : '';
        if (!in_array($statusFilter, ['SUCCESS', 'FAILED'], true)) {
            $statusFilter = '';
        }

        $recentLogs = $this->fetchRecentLogs($userId, $isAdmin, $searchQuery, $statusFilter);
        $adminStats = $isAdmin ? $this->fetchAdminStats() : [];
        $result = null;

        require dirname(__DIR__) . '/Views/user/aadhaar_to_pan.php';
    }

    /**
     * POST /services/aadhaar-to-pan or /api/aadhaar-to-pan
     */
    public function lookup(): void
    {
        $isJson = $this->isJsonRequest();
        $user = $this->requireAllowedUser($isJson);
        $userId = (int)$user['id'];
        $userRole = (string)($user['role'] ?? 'USER');
        $isAdmin = ($userRole === 'ADMIN');

        // CSRF validation
        $csrfToken = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if (!AuthService::validateCsrfToken($csrfToken)) {
            if ($isJson) {
                $this->json(['success' => false, 'message' => 'Session expired. Please refresh the page.'], 419);
            }
            $_SESSION['flash_error'] = 'Session expired. Please refresh and try again.';
            header('Location: /services/aadhaar-to-pan');
            exit;
        }

        $cfg = AadhaarPanService::getSettings();
        if (!$cfg['enabled'] && !$isAdmin) {
            $msg = 'Service currently unavailable.';
            if ($isJson) {
                $this->json(['success' => false, 'message' => $msg], 503);
            }
            $_SESSION['flash_error'] = $msg;
            header('Location: /services/aadhaar-to-pan');
            exit;
        }

        $aadhaarNo = preg_replace('/\D/', '', (string)($_POST['aadhaar_no'] ?? ''));
        if (strlen($aadhaarNo) !== 12) {
            $msg = 'Enter valid 12-digit Aadhaar number.';
            if ($isJson) {
                $this->json(['success' => false, 'message' => $msg], 422);
            }
            $_SESSION['flash_error'] = $msg;
            header('Location: /services/aadhaar-to-pan');
            exit;
        }

        $fee = $isAdmin ? 0.00 : max(0.00, (float)$cfg['fee']);
        if ($fee > 0) {
            $balance = WalletService::getBalance($userId);
            if ($balance < $fee) {
                $msg = 'Insufficient wallet balance (Required: ₹' . number_format($fee, 2) . ').';
                if ($isJson) {
                    $this->json(['success' => false, 'message' => $msg], 402);
                }
                $_SESSION['flash_error'] = $msg;
                header('Location: /services/aadhaar-to-pan');
                exit;
            }
        }

        $apiResult = AadhaarPanService::findPan($aadhaarNo);
        $charged = 0.00;
        $newBalance = null;

        if (!empty($apiResult['success']) && $fee > 0) {
            try {
                $refId = 'A2P-' . date('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
                $debit = WalletService::debit(
                    $userId,
                    $fee,
                    'APPLICATION_FEE_DEBIT',
                    'AADHAAR_TO_PAN',
                    $refId,
                    'A2P_DEBIT_' . $refId,
                    'Aadhaar to PAN Lookup (' . substr($aadhaarNo, 0, 4) . 'XXXX' . substr($aadhaarNo, -4) . ')',
                    'आधार से पैन खोज (' . substr($aadhaarNo, 0, 4) . 'XXXX' . substr($aadhaarNo, -4) . ')',
                    'Aadhaar to PAN API lookup',
                    $userId
                );
                $charged = $fee;
                $newBalance = $debit['new_balance'] ?? null;
            } catch (\Throwable $e) {
                error_log('AadhaarPanController wallet debit error: ' . $e->getMessage());
                $msg = $e->getMessage();
                if ($isJson) {
                    $this->json(['success' => false, 'message' => $msg], 402);
                }
                $_SESSION['flash_error'] = $msg;
                header('Location: /services/aadhaar-to-pan');
                exit;
            }
        }

        // Record lookup history
        try {
            $ins = $this->db->prepare("
                INSERT INTO aadhaar_pan_logs (user_id, user_role, aadhaar_no, pan_no, status, message, fee_charged, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $ins->execute([
                $userId,
                $userRole,
                $aadhaarNo,
                !empty($apiResult['pan_no']) ? $apiResult['pan_no'] : null,
                !empty($apiResult['success']) ? 'SUCCESS' : 'FAILED',
                mb_substr((string)($apiResult['message'] ?? ''), 0, 250),
                $charged,
            ]);
        } catch (\Throwable $e) {
            error_log('AadhaarPanController log insert warning: ' . $e->getMessage());
        }

        if ($isJson) {
            $payload = [
                'success'     => !empty($apiResult['success']),
                'aadhaar_no'  => $apiResult['aadhaar_no'] ?? $aadhaarNo,
                'pan_no'      => $apiResult['pan_no'] ?? '',
                'message'     => $apiResult['message'] ?? '',
                'date_label'  => date('d M, h:i A'),
                'user_name'   => (string)($user['name'] ?? ''),
                'user_role'   => $userRole,
            ];
            if ($newBalance !== null) {
                $payload['new_balance'] = (float)$newBalance;
            }
            $this->json($payload);
        }

        // Non-AJAX fallback
        $serviceEnabled = (bool)$cfg['enabled'];
        $serviceFee = (float)$cfg['fee'];
        $searchQuery = '';
        $statusFilter = '';
        $recentLogs = $this->fetchRecentLogs($userId, $isAdmin);
        $adminStats = $isAdmin ? $this->fetchAdminStats() : [];
        $result = $apiResult;
        require dirname(__DIR__) . '/Views/user/aadhaar_to_pan.php';
    }
}
