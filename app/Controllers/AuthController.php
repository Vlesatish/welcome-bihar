<?php
namespace App\Controllers;

use App\Config\Database;
use App\Services\AuthService;
use App\Services\TranslationService;
use App\Services\WalletService;
use App\Services\AuditService;
use App\Services\WhatsAppNotificationService;

class AuthController
{
    private function sendNoCacheHeaders(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    public function csrfToken(): void
    {
        $this->sendNoCacheHeaders();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['csrf_token' => AuthService::generateCsrfToken()]);
        exit;
    }

    public function showLogin(): void
    {
        $this->sendNoCacheHeaders();
        if (AuthService::check()) {
            $this->redirectBasedOnRole();
            return;
        }

        require dirname(__DIR__) . '/Views/auth/login.php';
    }

    public function login(): void
    {
        if (!AuthService::validateAuthFormCsrf($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid request token (CSRF). Please try again.';
            header('Location: /login');
            exit;
        }

        $identifier = trim($_POST['identifier'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        if (empty($identifier) || empty($password)) {
            $_SESSION['flash_error'] = __('required_field', 'Please enter your mobile/email and password.');
            header('Location: /login');
            exit;
        }

        $result = AuthService::attempt($identifier, $password);
        if ($result['success']) {
            $this->redirectBasedOnRole();
            return;
        }

        $_SESSION['flash_error'] = $result['message'];
        header('Location: /login');
        exit;
    }

    public function showRegister(): void
    {
        $this->sendNoCacheHeaders();
        if (AuthService::check()) {
            $this->redirectBasedOnRole();
            return;
        }

        $db = Database::getConnection();
        // Fetch active districts for kiosk registration
        $districts = $db->query("SELECT id, name, name_hi FROM districts WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
        $states = \App\Config\Config::indianStates();

        require dirname(__DIR__) . '/Views/auth/register.php';
    }

    public function register(): void
    {
        if (!AuthService::validateAuthFormCsrf($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /register');
            exit;
        }

        $name = trim($_POST['name'] ?? '');
        $mobile = preg_replace('/\D/', '', trim($_POST['mobile'] ?? ''));
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $centerName = trim($_POST['center_name'] ?? '');
        $profileState = trim($_POST['profile_state'] ?? '');
        $allowedStates = \App\Config\Config::indianStates();
        $isBihar = (strcasecmp($profileState, 'Bihar') === 0);
        $districtId = $isBihar ? (int)($_POST['district_id'] ?? 0) : null;
        $blockId = $isBihar ? (int)($_POST['block_id'] ?? 0) : null;
        $centerAddress = trim($_POST['center_address'] ?? '');
        $distributorId = null;

        if ($profileState === '' || !in_array($profileState, $allowedStates, true)) {
            $_SESSION['flash_error'] = 'Please select a valid State.';
            header('Location: /register');
            exit;
        }

        if (empty($name) || strlen($mobile) !== 10 || empty($email) || strlen($password) < 6) {
            $_SESSION['flash_error'] = 'Please fill all required registration fields.';
            header('Location: /register');
            exit;
        }

        if ($isBihar && (empty($districtId) || empty($blockId))) {
            $_SESSION['flash_error'] = 'Please select your Center District and Block for Bihar.';
            header('Location: /register');
            exit;
        }

        $db = Database::getConnection();

        $ref = strtoupper(trim($_POST['ref'] ?? ''));
        if ($ref !== '') {
            $lookup = $db->prepare("SELECT id FROM users WHERE id=? AND role='DISTRIBUTOR' AND status='ACTIVE'");
            $lookup->execute([preg_match('/^WB([1-9][0-9]{0,9})$/D',$ref,$match) ? $match[1] : 0]);
            $distributorId = $lookup->fetchColumn();
            if (!$distributorId) {
                $_SESSION['flash_error'] = 'Invalid or inactive distributor code.';
                header('Location: /register');
                exit;
            }
        }

        if ($isBihar) {
            // Validate district is active
            $chkDist = $db->prepare("SELECT id FROM districts WHERE id = ? AND is_active = 1 LIMIT 1");
            $chkDist->execute([$districtId]);
            if (!$chkDist->fetch()) {
                $_SESSION['flash_error'] = 'Please select a valid active District.';
                header('Location: /register');
                exit;
            }

            // Validate block belongs to district and is active (Strict Rule: Selected Block must belong to selected District)
            $chkBlk = $db->prepare("SELECT id FROM blocks WHERE id = ? AND district_id = ? AND is_active = 1 LIMIT 1");
            $chkBlk->execute([$blockId, $districtId]);
            if (!$chkBlk->fetch()) {
                $_SESSION['flash_error'] = 'The selected Block does not belong to the selected District or is invalid.';
                header('Location: /register');
                exit;
            }
        }

        // Check unique mobile or email
        $chk = $db->prepare("SELECT id FROM users WHERE mobile = ? OR email = ? LIMIT 1");
        $chk->execute([$mobile, $email]);
        if ($chk->fetch()) {
            $_SESSION['flash_error'] = 'Mobile number or email is already registered. Please login.';
            header('Location: /register');
            exit;
        }

        $db->beginTransaction();
        try {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
            $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
            $hash = password_hash($password, PASSWORD_BCRYPT);

            $ins = $db->prepare("
                INSERT INTO users (
                    uuid, role, name, mobile, email, password_hash, status,
                    parent_distributor_id, preferred_lang, center_name,
                    profile_state, profile_district_id, profile_block_id, center_address,
                    created_at
                ) VALUES (
                    ?, 'USER', ?, ?, ?, ?, 'ACTIVE',
                    ?, 'hi', ?,
                    ?, ?, ?, ?,
                    NOW()
                )
            ");
            $ins->execute([
                $uuid, $name, $mobile, $email, $hash,
                $distributorId, $centerName,
                $profileState, $districtId, $blockId, $centerAddress
            ]);
            $newUserId = (int)$db->lastInsertId();

            // Initialize user wallet
            WalletService::getOrCreateWallet($newUserId);

            AuditService::log('USER_REGISTER', 'USER', (string)$newUserId, [
                'name' => $name,
                'mobile' => $mobile,
                'profile_state' => $profileState,
                'profile_district_id' => $districtId,
                'profile_block_id' => $blockId
            ], $newUserId, 'USER');

            $db->commit();

            $_SESSION['flash_success'] = 'Registration successful! You may now login.';
            header('Location: /login');
            exit;
        } catch (\Exception $e) {
            $db->rollBack();
            $_SESSION['flash_error'] = 'Registration failed: ' . $e->getMessage();
            header('Location: /register');
            exit;
        }
    }


    /**
     * Ensure redirect stays on same-site path, preventing open redirect vulnerabilities
     */
    public static function sanitizeSameSiteRedirect(string $url): string
    {
        // Strip potential header-injection characters
        $clean = str_replace(["\r", "\n", "\t", "\0"], '', trim($url));

        // Parse URL components
        $parts = parse_url($clean);
        if ($parts === false) {
            return '/';
        }

        // If an external host is present, verify it matches our current HTTP_HOST
        if (!empty($parts['host'])) {
            $allowedHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
            if (strcasecmp($parts['host'], $allowedHost) !== 0) {
                return '/';
            }
        }

        // Extract path and validate it is a single-slash relative path
        $path = $parts['path'] ?? '/';

        // Disallow protocol-relative URLs (//example.com) or backslashes (/\example.com)
        if (!str_starts_with($path, '/') || str_starts_with($path, '//') || str_starts_with($path, '/\\')) {
            $path = '/';
        }

        // Append query string if present
        if (!empty($parts['query'])) {
            $path .= '?' . $parts['query'];
        }

        return $path;
    }

    public function logout(): void
    {
        AuthService::logout();
        header('Location: /login');
        exit;
    }

    /**
     * Switch active portal mode for dual-role users (POST + CSRF strictly required)
     */
    public function switchMode(): void
    {
        if (!AuthService::check()) {
            header('Location: /login');
            exit;
        }

        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid request security token (CSRF).';
            header('Location: /');
            exit;
        }

        $userId = AuthService::id();
        $targetMode = strtoupper(trim((string)($_POST['mode'] ?? '')));
        $previousMode = AuthService::activePortalMode();

        if ($targetMode === 'OPERATOR') {
            if (!AuthService::canAccessOperatorMode($userId)) {
                $_SESSION['flash_error'] = 'Access denied: You do not have active operator permissions.';
                header('Location: /user/dashboard');
                exit;
            }
            AuthService::setActivePortalMode('OPERATOR');
            AuditService::log('PORTAL_MODE_CHANGED', 'USER', (string)$userId, [
                'previous_mode' => $previousMode,
                'new_mode' => 'OPERATOR',
                'user_id' => $userId
            ], $userId, 'USER');
            $_SESSION['flash_success'] = 'Switched to Staff Mode.';
            header('Location: /admin/dashboard');
            exit;
        }

        if ($targetMode === 'RETAILER') {
            if (!AuthService::canAccessRetailerMode($userId)) {
                $_SESSION['flash_error'] = 'Access denied: You do not have retailer permissions.';
                header('Location: /admin/dashboard');
                exit;
            }
            AuthService::setActivePortalMode('RETAILER');
            AuditService::log('PORTAL_MODE_CHANGED', 'USER', (string)$userId, [
                'previous_mode' => $previousMode,
                'new_mode' => 'RETAILER',
                'user_id' => $userId
            ], $userId, 'USER');
            $_SESSION['flash_success'] = 'Switched to Retailer Mode.';
            header('Location: /user/dashboard');
            exit;
        }

        header('Location: /');
        exit;
    }

    private function redirectBasedOnRole(): void
    {
        $role = AuthService::role();
        if ($role === 'ADMIN') {
            header('Location: /admin/dashboard');
        } elseif ($role === 'DISTRIBUTOR') {
            header('Location: /distributor/dashboard');
        } elseif (AuthService::activePortalMode() === 'OPERATOR') {
            header('Location: /admin/dashboard');
        } else {
            header('Location: /user/dashboard');
        }
        exit;
    }

    public function showForgotPassword(): void
    {
        $this->sendNoCacheHeaders();
        if (AuthService::check()) {
            $this->redirectBasedOnRole();
            return;
        }

        if (isset($_GET['restart'])) {
            unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_mobile_masked']);
        }

        $waAvailable = WhatsAppNotificationService::isOtpReady();
        $step = (($_SESSION['fp_step'] ?? 'request') === 'verify' && !empty($_SESSION['fp_user_id']))
            ? 'verify'
            : 'request';
        $maskedMobile = (string)($_SESSION['fp_mobile_masked'] ?? '');

        require dirname(__DIR__) . '/Views/auth/forgot_password.php';
    }

    public function sendForgotOtp(): void
    {
        if (!AuthService::validateAuthFormCsrf($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid request token (CSRF). Please try again.';
            header('Location: /forgot-password');
            exit;
        }

        $identifier = trim((string)($_POST['identifier'] ?? ''));
        if ($identifier === '') {
            $_SESSION['flash_error'] = 'Apna registered Mobile Number ya Email darj karein.';
            header('Location: /forgot-password');
            exit;
        }

        if (!WhatsAppNotificationService::isOtpReady()) {
            $_SESSION['flash_error'] = 'WhatsApp OTP service abhi configured nahi hai. Kripya Admin se Users & Operators panel se password reset karwayein.';
            header('Location: /forgot-password');
            exit;
        }

        $db = Database::getConnection();
        $digits = preg_replace('/\D/', '', $identifier);
        $mobile10 = strlen($digits) >= 10 ? substr($digits, -10) : '';

        $stmt = $db->prepare("
            SELECT id, name, role, mobile, email, status
            FROM users
            WHERE status = 'ACTIVE' AND (LOWER(email) = LOWER(?) OR mobile = ? OR mobile = ?)
            LIMIT 1
        ");
        $stmt->execute([$identifier, $identifier, $mobile10 !== '' ? $mobile10 : $identifier]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$user || empty($user['mobile'])) {
            $_SESSION['flash_error'] = 'Is Mobile/Email par koi Active account nahi mila. Agar account band hai to Admin se sampark karein.';
            header('Location: /forgot-password');
            exit;
        }

        $uid = (int)$user['id'];
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));

        $rateStmt = $db->prepare("
            SELECT COUNT(*) FROM password_reset_otps
            WHERE (user_id = ? OR request_ip = ?) AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        ");
        $rateStmt->execute([$uid, $ip]);
        if ((int)$rateStmt->fetchColumn() >= 3) {
            $_SESSION['flash_error'] = 'Aapne thodi der me kai OTP request bheji hain. Kripya 15 minute baad dobara koshish karein.';
            header('Location: /forgot-password');
            exit;
        }

        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash = password_hash($otp, PASSWORD_BCRYPT);

        // Invalidate previous unused OTPs for this user
        $db->prepare("UPDATE password_reset_otps SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")->execute([$uid]);

        $ins = $db->prepare("
            INSERT INTO password_reset_otps (user_id, mobile, otp_hash, attempts, expires_at, request_ip, created_at)
            VALUES (?, ?, ?, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE), ?, NOW())
        ");
        $ins->execute([$uid, (string)$user['mobile'], $otpHash, $ip]);
        $otpRowId = (int)$db->lastInsertId();

        $appName = (string)\App\Config\Config::get('APP_NAME', 'Welcome Bihar');
        $msg = "🔐 *{$appName} Password Reset OTP*\n\n"
             . "Namaste {$user['name']},\n"
             . "Aapka password reset OTP hai: *{$otp}*\n\n"
             . "⏳ Yeh OTP 10 minute tak valid hai. Kisi ke saath share na karein.";

        $sendRes = WhatsAppNotificationService::sendDirectText((string)$user['mobile'], $msg, 'PASSWORD_RESET_OTP', $uid, true);
        if (empty($sendRes['success'])) {
            $db->prepare("UPDATE password_reset_otps SET used_at = NOW() WHERE id = ?")->execute([$otpRowId]);
            $_SESSION['flash_error'] = 'WhatsApp par OTP bhejne me dikkaat aayi: ' . ($sendRes['error'] ?? 'Unknown error') . '. Kripya Admin se password reset karwayein.';
            header('Location: /forgot-password');
            exit;
        }

        $_SESSION['fp_user_id'] = $uid;
        $_SESSION['fp_mobile_masked'] = WhatsAppNotificationService::maskPhone((string)$user['mobile']);
        $_SESSION['fp_step'] = 'verify';

        AuditService::log('PASSWORD_RESET_OTP_SENT', 'USER', (string)$uid, [
            'mobile' => WhatsAppNotificationService::maskPhone((string)$user['mobile']),
        ], $uid, (string)$user['role']);

        $_SESSION['flash_success'] = 'Aapke registered WhatsApp number (' . $_SESSION['fp_mobile_masked'] . ') par 6-digit OTP bhej diya gaya hai.';
        header('Location: /forgot-password');
        exit;
    }

    public function verifyForgotOtpAndReset(): void
    {
        if (!AuthService::validateAuthFormCsrf($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid request token (CSRF). Please try again.';
            header('Location: /forgot-password');
            exit;
        }

        $uid = (int)($_SESSION['fp_user_id'] ?? 0);
        if ($uid <= 0) {
            $_SESSION['flash_error'] = 'Session expired. Kripya dubara Mobile/Email daal kar OTP mangwayein.';
            unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_mobile_masked']);
            header('Location: /forgot-password');
            exit;
        }

        $otp = preg_replace('/\D/', '', (string)($_POST['otp'] ?? ''));
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if (strlen($otp) !== 6) {
            $_SESSION['flash_error'] = 'Valid 6-digit WhatsApp OTP darj karein.';
            header('Location: /forgot-password');
            exit;
        }
        if (strlen($newPassword) < 6) {
            $_SESSION['flash_error'] = 'Naya password kam se kam 6 characters ka hona chahiye.';
            header('Location: /forgot-password');
            exit;
        }
        if ($newPassword !== $confirmPassword) {
            $_SESSION['flash_error'] = 'Naya password aur Confirm password match nahi kar rahe.';
            header('Location: /forgot-password');
            exit;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT id, otp_hash, attempts, expires_at
            FROM password_reset_otps
            WHERE user_id = ? AND used_at IS NULL
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->execute([$uid]);
        $otpRow = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$otpRow || strtotime((string)$otpRow['expires_at']) < time()) {
            unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_mobile_masked']);
            $_SESSION['flash_error'] = 'OTP expire ho chuka hai ya invalid hai. Kripya naya OTP mangwayein.';
            header('Location: /forgot-password');
            exit;
        }

        if ((int)$otpRow['attempts'] >= 5) {
            $db->prepare("UPDATE password_reset_otps SET used_at = NOW() WHERE id = ?")->execute([(int)$otpRow['id']]);
            unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_mobile_masked']);
            $_SESSION['flash_error'] = 'Kai baar galat OTP daalne ke kaaran yeh OTP cancel ho gaya. Kripya naya OTP bhejein.';
            header('Location: /forgot-password');
            exit;
        }

        if (!password_verify($otp, (string)$otpRow['otp_hash'])) {
            $db->prepare("UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id = ?")->execute([(int)$otpRow['id']]);
            $left = max(0, 4 - (int)$otpRow['attempts']);
            $_SESSION['flash_error'] = "Galat OTP! Bache huye attempts: {$left}.";
            header('Location: /forgot-password');
            exit;
        }

        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?")->execute([$hash, $uid]);
            $db->prepare("UPDATE password_reset_otps SET used_at = NOW() WHERE id = ?")->execute([(int)$otpRow['id']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $_SESSION['flash_error'] = 'Password update karne me error aaya. Dobara try karein.';
            header('Location: /forgot-password');
            exit;
        }

        unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_mobile_masked']);
        AuditService::log('PASSWORD_RESET_OTP_SUCCESS', 'USER', (string)$uid, ['method' => 'whatsapp_otp'], $uid, 'USER');

        $_SESSION['flash_success'] = 'Password successfully reset ho gaya! Ab aap naye password se login kar sakte hain.';
        header('Location: /login');
        exit;
    }
}
