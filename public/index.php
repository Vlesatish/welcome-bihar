<?php
/**
 * Welcome Bihar - Front Controller & Application Router
 * Bihar Unified District & Block Citizen Services Data Portal
 */

declare(strict_types=1);

// Built-in PHP development server: serve existing static assets directly (excluding protected /uploads/)
if (php_sapi_name() === 'cli-server') {
    $urlPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if ($urlPath !== null && $urlPath !== '/' && $urlPath !== '') {
        // Automatically redirect accidental subfolder prefixes (e.g. /user/uploads/...) to /uploads/...
        if (preg_match('#^/(?:user|admin|applications)/(uploads/.+)$#i', $urlPath, $m)) {
            header('Location: /' . $m[1], true, 301);
            exit;
        }

        // Route /uploads/* through the secured PHP handler below (enforces realpath + auth)
        if (!str_starts_with($urlPath, '/uploads/')) {
            $pubRoot = realpath(__DIR__);
            $staticFile = realpath(__DIR__ . $urlPath);
            if ($pubRoot !== false && $staticFile !== false && str_starts_with($staticFile, $pubRoot . DIRECTORY_SEPARATOR) && is_file($staticFile)) {
                return false;
            }
        }
    }
}

// Autoloader for App namespace
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (!file_exists($file) && $class === 'App\\Controllers\\PanCardController') {
        $file = $baseDir . 'PanCardController.php';
    }
    if (file_exists($file)) {
        require $file;
    }
});

// Initialize Configuration, Environment, and Helpers
require_once dirname(__DIR__) . '/app/helpers.php';
\App\Config\Config::init();
\App\Services\SystemUpdateService::ensureSchema();

// Environment-aware error reporting: fail safe to production defaults if .env is missing
$isProduction = strtolower((string)\App\Config\Config::get('APP_ENV', 'production')) === 'production'
    || strtolower((string)\App\Config\Config::get('APP_DEBUG', 'false')) === 'false';

$logDir = dirname(__DIR__) . '/storage/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
ini_set('error_log', $logDir . '/app.log');

if ($isProduction) {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
}

// Set security headers
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), camera=(self), microphone=()');

$isHttps = \App\Config\Config::isHttpsRequest();

if ($isHttps && $isProduction) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$requestMethod = $_SERVER['REQUEST_METHOD'];

// Validate active user status on every protected request
if (\App\Services\AuthService::check()) {
    $currentAuthUser = \App\Services\AuthService::user();
    if (!$currentAuthUser) {
        \App\Services\AuthService::logout();
        if (str_starts_with($requestUri, '/api/')) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Your account is inactive or session has expired.']);
            exit;
        }
        $_SESSION['flash_error'] = 'Your account has been deactivated or suspended. Please contact administrator.';
        header('Location: /login');
        exit;
    }

    // Server-side active portal mode validation and immediate revocation enforcement
    \App\Services\AuthService::validateAndSyncActiveMode();
}

// Normalize accidental subfolder prefixes (/user/uploads/...) and handle upload file delivery
if (preg_match('#^/(?:user|admin|applications)/(uploads/.+)$#i', $requestUri, $pMatch)) {
    header('Location: /' . $pMatch[1], true, 301);
    exit;
}
if (str_starts_with($requestUri, '/uploads/')) {
    $decodedUri = rawurldecode($requestUri);
    // Block path traversal sequences, backslashes, and null bytes
    if (str_contains($decodedUri, '..') || str_contains($decodedUri, '\\') || str_contains($decodedUri, "\0")) {
        http_response_code(400);
        exit('Invalid file path.');
    }

    // Allow only non-PII public subfolders without authentication; all citizen uploads require auth or valid worker key
    $isPublicAsset = (bool)preg_match('#^/uploads/(?:notices|branding|qr)/#i', $decodedUri);
    $workerKeyConfigured = trim((string)\App\Config\Config::get('PAN_WORKER_API_KEY', ''));
    if ($workerKeyConfigured !== '' && (str_starts_with($workerKeyConfigured, 'change-me') || str_starts_with($workerKeyConfigured, 'GENERATE_SECURE'))) {
        $workerKeyConfigured = '';
    }
    if ($workerKeyConfigured === '') {
        try {
            $wkDb = \App\Config\Database::getConnection();
            $wkStmt = $wkDb->prepare("SELECT setting_value FROM settings WHERE setting_key = 'pan_worker_api_key' LIMIT 1");
            $wkStmt->execute();
            $workerKeyConfigured = trim((string)($wkStmt->fetchColumn() ?: ''));
        } catch (\Throwable $e) {
            $workerKeyConfigured = '';
        }
    }
    if ($workerKeyConfigured !== '' && (str_starts_with($workerKeyConfigured, 'change-me') || str_starts_with($workerKeyConfigured, 'GENERATE_SECURE'))) {
        $workerKeyConfigured = '';
    }
    $providedWorkerKey = trim((string)($_SERVER['HTTP_X_WORKER_KEY'] ?? $_SERVER['REDIRECT_HTTP_X_WORKER_KEY'] ?? ''));
    if ($providedWorkerKey === '' && function_exists('getallheaders')) {
        $hdrs = getallheaders();
        if (is_array($hdrs)) {
            foreach ($hdrs as $hk => $hv) {
                if (strcasecmp((string)$hk, 'X-Worker-Key') === 0) {
                    $providedWorkerKey = trim((string)$hv);
                    break;
                }
            }
        }
    }
    if ($providedWorkerKey === '') {
        $providedWorkerKey = trim((string)($_GET['worker_key'] ?? ''));
    }
    $hasValidWorkerKey = ($workerKeyConfigured !== '' && $providedWorkerKey !== '' && hash_equals($workerKeyConfigured, $providedWorkerKey));

    if (!$isPublicAsset && !\App\Services\AuthService::check() && !$hasValidWorkerKey) {
        http_response_code(403);
        exit('Authentication required to access uploaded documents.');
    }

    $pubUploadsBase = realpath(__DIR__ . '/uploads');
    $storUploadsBase = realpath(dirname(__DIR__) . '/storage/uploads');
    $relSubPath = substr($decodedUri, strlen('/uploads/'));

    $targetFile = null;
    if ($storUploadsBase !== false) {
        $cand = realpath($storUploadsBase . DIRECTORY_SEPARATOR . $relSubPath);
        if ($cand !== false && str_starts_with($cand, $storUploadsBase . DIRECTORY_SEPARATOR) && is_file($cand)) {
            $targetFile = $cand;
        }
    }
    if ($targetFile === null && $pubUploadsBase !== false) {
        $cand = realpath($pubUploadsBase . DIRECTORY_SEPARATOR . $relSubPath);
        if ($cand !== false && str_starts_with($cand, $pubUploadsBase . DIRECTORY_SEPARATOR) && is_file($cand)) {
            $targetFile = $cand;
        }
    }

    if ($targetFile !== null) {
        $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
        $mimes = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif'
        ];
        if (!isset($mimes[$ext])) {
            http_response_code(403);
            exit('File type not permitted.');
        }
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($targetFile));
        header('Content-Type: ' . $mimes[$ext]);
        header('Content-Length: ' . filesize($targetFile));
        header('Content-Disposition: inline; filename="' . $safeName . '"');
        header('Cache-Control: private, max-age=300');
        readfile($targetFile);
        exit;
    }

    http_response_code(404);
    exit('File not found.');
}

// Route Dispatcher
try {
    switch ($requestUri) {
        // Landing & Auth
        case '/':
            if (\App\Services\AuthService::check()) {
                $role = \App\Services\AuthService::role();
                $activeMode = \App\Services\AuthService::activePortalMode();
                if ($role === 'ADMIN' || $role === 'OPERATOR' || $activeMode === 'OPERATOR') header('Location: /admin/dashboard');
                elseif ($role === 'DISTRIBUTOR') header('Location: /distributor/dashboard');
                else header('Location: /user/dashboard');
                exit;
            }
            require dirname(__DIR__) . '/app/Views/public/home.php';
            exit;

        case '/login':
            $ctrl = new \App\Controllers\AuthController();
            if ($requestMethod === 'POST') $ctrl->login();
            else $ctrl->showLogin();
            break;

        case '/register':
            $ctrl = new \App\Controllers\AuthController();
            if ($requestMethod === 'POST') $ctrl->register();
            else $ctrl->showRegister();
            break;

        case '/logout':
            $ctrl = new \App\Controllers\AuthController();
            $ctrl->logout();
            break;

        case '/auth/csrf-token':
            (new \App\Controllers\AuthController())->csrfToken();
            break;

        case '/forgot-password':
            (new \App\Controllers\AuthController())->showForgotPassword();
            break;

        case '/forgot-password/send':
            if ($requestMethod !== 'POST') { header('Location: /forgot-password'); exit; }
            (new \App\Controllers\AuthController())->sendForgotOtp();
            break;

        case '/forgot-password/reset':
            if ($requestMethod !== 'POST') { header('Location: /forgot-password'); exit; }
            (new \App\Controllers\AuthController())->verifyForgotOtpAndReset();
            break;


        // Dashboard alias & User Dashboard
        case '/dashboard':
            if (\App\Services\AuthService::check()) {
                $role = \App\Services\AuthService::role();
                $activeMode = \App\Services\AuthService::activePortalMode();
                if ($role === 'ADMIN' || $role === 'OPERATOR' || $activeMode === 'OPERATOR') {
                    header('Location: /admin/dashboard' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
                    exit;
                } elseif ($role === 'DISTRIBUTOR') {
                    header('Location: /distributor/dashboard' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
                    exit;
                } else {
                    $ctrl = new \App\Controllers\UserController();
                    $ctrl->dashboard();
                    break;
                }
            } else {
                header('Location: /login');
                exit;
            }

        case '/switch-mode':
            $ctrl = new \App\Controllers\AuthController();
            $ctrl->switchMode();
            break;

        // User
        case '/user/dashboard':
            $ctrl = new \App\Controllers\UserController();
            $ctrl->dashboard();
            break;

        case '/user/profile':
            $ctrl = new \App\Controllers\UserController();
            if ($requestMethod === 'POST') $ctrl->updateProfile();
            else $ctrl->profile();
            break;

        // Distributor
        case '/partners':
            (new \App\Controllers\PartnerController())->index();
            break;

        case '/distributor/dashboard':
            $ctrl = new \App\Controllers\DistributorController();
            $ctrl->dashboard();
            break;

        case '/distributor/team':
            $ctrl = new \App\Controllers\DistributorController();
            $ctrl->team();
            break;

        case '/distributor/retailers/new':
            $ctrl = new \App\Controllers\DistributorController();
            if ($requestMethod === 'POST') {
                $ctrl->createRetailer();
            } else {
                $ctrl->addRetailer();
            }
            break;

        case '/distributor/retailers/create':
            $ctrl = new \App\Controllers\DistributorController();
            $ctrl->createRetailer();
            break;

        case '/distributor/applications':
            $ctrl = new \App\Controllers\DistributorController();
            $ctrl->applications();
            break;

        case '/distributor/applications/review':
            $ctrl = new \App\Controllers\DistributorController();
            $ctrl->reviewApplication();
            break;

        // Admin
        case '/admin':
        case '/admin/dashboard':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->dashboard();
            break;

        case '/admin/profit':
            (new \App\Controllers\ProfitController())->index();
            break;

        case '/admin/system-update':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->systemUpdate();
            break;

        case '/admin/applications':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->adminApplications();
            break;

        case '/admin/applications/reassign':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->reassignStaff();
            break;

        case '/admin/applications/route-unassigned':
        case '/admin/staff-routing/route-unassigned':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->routeUnassignedApplications();
            break;

        case '/admin/staff-routing':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->staffRouting();
            break;

        case '/admin/staff-routing/save':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->saveStaffRouting();
            break;

        case '/admin/staff-routing/api-block-data':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->apiGetBlockStaffRouting();
            break;

        case '/admin/rtps-queue':
        case '/admin/rtps':
            $redirectUrl = '/admin/applications';
            if (!empty($_SERVER['QUERY_STRING'])) {
                $redirectUrl .= '?' . $_SERVER['QUERY_STRING'];
            }
            header('Location: ' . $redirectUrl, true, 301);
            exit;

        case '/admin/rtps-queue/attach':
        case '/admin/rtps-queue/unavailable':
            header('Location: /admin/applications', true, 301);
            exit;

        case '/admin/applications/trigger-rtps':
        case '/admin/rtps-queue/trigger':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->triggerRtpsQueueCheck();
            break;

        case '/admin/applications/auto-fetch':
        case '/admin/rtps-queue/auto-fetch':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->autoFetchRtpsCertificate();
            break;

        case '/admin/applications/poll-status':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->pollApplicationStatus();
            break;

        case '/admin/applications/smartpds-track':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->smartPdsTrack();
            break;

        case '/admin/applications/rtps-captcha':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->getRtpsCaptcha();
            break;

        case '/admin/users':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->users();
            break;

        case '/admin/users/export-csv':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->exportUsersCsv();
            break;

        case '/admin/users/update-profile-location':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->updateUserProfileLocation();
            break;

        case '/admin/users/location-report':
        case '/admin/location-report':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->locationReport();
            break;

        case '/admin/users/location-report/export-csv':
        case '/admin/location-report/export-csv':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->exportLocationReportCsv();
            break;

        case '/admin/users/detail':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->userDetail();
            break;

        case '/admin/users/update-status':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->updateUserStatus();
            break;

        case '/admin/operators/create':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->createOperator();
            break;

        case '/admin/users/reset-password':
        case '/admin/operators/reset-password':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->resetOperatorPassword();
            break;

        case '/admin/operators/reassign':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->reassignOperator();
            break;

        case '/admin/operators/grant-access':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->grantOperatorAccess();
            break;

        case '/admin/operators/edit-assignment':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->editOperatorAssignment();
            break;

        case '/admin/operators/api-assignments':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->apiOperatorAssignments();
            break;

        case '/admin/operators/save-block-assignment':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->saveOperatorBlockAssignment();
            break;

        case '/admin/operators/toggle-block-assignment':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->toggleOperatorBlockAssignment();
            break;

        case '/admin/operators/remove-block-assignment':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->removeOperatorBlockAssignment();
            break;

        case '/admin/operators/suspend-access':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->suspendOperatorAccess();
            break;

        case '/admin/operators/restore-access':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->restoreOperatorAccess();
            break;

        case '/admin/operators/remove-access':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->removeOperatorAccess();
            break;

        case '/admin/users/add-perm':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->addLocationPermission();
            break;

        case '/admin/users/remove-perm':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->removeLocationPermission();
            break;

        case '/admin/users/wallet-adjust':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->manualWalletAdjustment();
            break;

        case '/admin/locations':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->index();
            break;

        case '/admin/locations/save-district':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->saveDistrict();
            break;

        case '/admin/locations/save-block':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->saveBlock();
            break;

        case '/admin/locations/export-csv':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->exportCsv();
            break;

        case '/admin/locations/import-csv':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->importCsv();
            break;

        case '/admin/service-availability':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->serviceAvailabilityIndex();
            break;

        case '/admin/service-availability/toggle':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->toggleServiceAvailability();
            break;

        case '/admin/service-availability/quick-activate':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->quickActivate();
            break;

        case '/admin/data-types':

            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->index();
            break;

        case '/admin/data-types/save':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->saveDataType();
            break;

        case '/admin/data-types/toggle-status':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->toggleStatus();
            break;

        case '/admin/data-types/reorder':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->reorderPriority();
            break;

        case '/admin/data-types/notice':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->saveNotice();
            break;

        case '/admin/data-types/delete':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->deleteDataType();
            break;

        case '/admin/block-rates':
        case '/admin/data-types/rate-rules':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->rateRules();
            break;

        case '/admin/block-rates/save-fallbacks':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->saveFallbackRates();
            break;

        case '/admin/block-rates/quick-rate':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->quickUpdateRate();
            break;

        case '/admin/data-types/rate-rules/save':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->saveRateRule();
            break;

        case '/admin/data-types/rate-rules/toggle':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->toggleRateRule();
            break;

        case '/admin/data-types/rate-rules/delete':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->deleteRateRule();
            break;

        case '/admin/data-types/rate-rules/add-location':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->addLocationBlock();
            break;

        case '/admin/data-types/rate-rules/add-app-code':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->addCustomAppCode();
            break;

        case '/admin/data-types/rate-rules/rename-app-code':
        case '/admin/block-rates/rename-app-code':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->renameAppCode();
            break;

        case '/admin/data-types/fields':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->fields();
            break;

        case '/admin/data-types/fields/save':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->saveField();
            break;

        case '/admin/data-types/fields/delete':
            $ctrl = new \App\Controllers\DataTypeController();
            $ctrl->deleteField();
            break;

        case '/admin/application-code-forms':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->index();
            break;

        case '/admin/application-code-forms/save':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->saveField();
            break;

        case '/admin/application-code-forms/toggle':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->toggleActive();
            break;

        case '/admin/application-code-forms/delete':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->deleteField();
            break;

        case '/admin/application-code-forms/reorder':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->reorder();
            break;

        case '/admin/application-code-forms/init-core':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->initializeCoreFields();
            break;

        case '/admin/application-code-forms/delete-code':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->deleteCode();
            break;

        case '/admin/settings':
            $ctrl = new \App\Controllers\SettingsController();
            if ($requestMethod === 'POST') $ctrl->save();
            else $ctrl->index();
            break;

        case '/admin/reconciliation':
            $ctrl = new \App\Controllers\ReconciliationController();
            $ctrl->index();
            break;

        case '/admin/reconciliation/recheck':
            $ctrl = new \App\Controllers\ReconciliationController();
            $ctrl->recheckStatus();
            break;

        case '/admin/reconciliation/verify':
            $ctrl = new \App\Controllers\ReconciliationController();
            $ctrl->manualVerify();
            break;

        case '/admin/audit-logs':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->auditLogs();
            break;

        case '/admin/whatsapp/logs':
        case '/admin/whatsapp-logs':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->whatsappLogs();
            break;

        case '/admin/whatsapp/retry':
            $ctrl = new \App\Controllers\AdminController();
            $ctrl->whatsappRetry();
            break;

        case '/admin/whatsapp/check-session':
            $ctrl = new \App\Controllers\SettingsController();
            $ctrl->checkWhatsAppSession();
            break;

        case '/admin/whatsapp/unblock':
            $ctrl = new \App\Controllers\SettingsController();
            $ctrl->unblockWhatsApp();
            break;

        // Pan Card Service (Sirf Aadhaar Card Se)
        case '/services/pan-card/documents':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PanCardController())->reviewDocuments();
            break;

        case '/services/pan-card/correction':
            $ctrl = new \App\Controllers\PanCardController();
            if ($requestMethod === 'POST') $ctrl->apply(true);
            else $ctrl->index(true);
            break;

        case '/services/pan-card':
        case '/pan-card':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->index();
            break;

        case '/services/pan-card/correction/old-pan':
            (new \App\Controllers\PanCardController())->oldPan();
            break;

        case '/services/pan-card/correction/list':
            (new \App\Controllers\PanCardController())->list(true);
            break;

        case '/services/pan-card/list':
        case '/pan-card/list':
        case '/services/pan-card-list':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->list();
            break;

        case '/services/pan-processor':
        case '/services/pan-card/processor':
        case '/pan-processor':
        case '/pan-auto-processor':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->processor();
            break;

        case '/services/pan-card/apply':
        case '/pan-card/apply':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->apply();
            break;

        // Aadhaar to PAN Finder (Tech4Point API v12)
        case '/services/aadhaar-to-pan':
        case '/aadhaar-to-pan':
        case '/services/pan-find':
            $ctrl = new \App\Controllers\AadhaarPanController();
            if ($requestMethod === 'POST') $ctrl->lookup();
            else $ctrl->index();
            break;

        case '/api/aadhaar-to-pan':
            if ($requestMethod !== 'POST') {
                http_response_code(405);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
                exit;
            }
            (new \App\Controllers\AadhaarPanController())->lookup();
            break;

        // New Ration Card (Smart PDS 2.0) + Chrome Extension Auto-Pilot API
        case '/services/ration-card':
        case '/ration-card':
            $ctrl = new \App\Controllers\RationCardController();
            if ($requestMethod === 'POST') $ctrl->apply();
            else $ctrl->index();
            break;

        case '/services/ration-card/apply':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\RationCardController())->apply();
            break;

        case '/services/ration-card/list':
        case '/ration-card/list':
            (new \App\Controllers\RationCardController())->list();
            break;

        case '/services/ration-card/status':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\RationCardController())->updateStatus();
            break;

        case '/services/ration-card/extension':
            (new \App\Controllers\RationCardController())->downloadExtension();
            break;

        case '/api/ration-card/queue':
            (new \App\Controllers\RationCardController())->apiQueue();
            break;

        case '/api/ration-card/start':
            (new \App\Controllers\RationCardController())->apiStart();
            break;

        case '/api/ration-card/complete':
            (new \App\Controllers\RationCardController())->apiComplete();
            break;

        case '/api/ration-card/reject':
            (new \App\Controllers\RationCardController())->apiReject();
            break;

        // External Partner Website REST API v1 (Ration Card Queue + Status + Meta)
        case '/api/v1/ration-card/meta':
            (new \App\Controllers\PartnerRationApiController())->meta();
            break;

        case '/api/v1/ration-card/balance':
            (new \App\Controllers\PartnerRationApiController())->balance();
            break;

        case '/api/v1/ration-card/apply':
            (new \App\Controllers\PartnerRationApiController())->apply();
            break;

        case '/api/v1/ration-card/status':
            (new \App\Controllers\PartnerRationApiController())->status();
            break;

        case '/api/v1/ration-card/list':
            (new \App\Controllers\PartnerRationApiController())->listApplications();
            break;

        case '/api/v1/ration-card/receipt':
            (new \App\Controllers\PartnerRationApiController())->receipt();
            break;

        case '/admin/ration-card-api':
            (new \App\Controllers\PartnerRationApiController())->adminIndex();
            break;

        case '/admin/ration-card-api/create':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PartnerRationApiController())->adminCreate();
            break;

        case '/admin/ration-card-api/toggle':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PartnerRationApiController())->adminToggle();
            break;

        case '/admin/ration-card-api/delete':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PartnerRationApiController())->adminDelete();
            break;

        // External Partner Website REST API v1 (New PAN Card Queue + Status + Receipt)
        case '/api/v1/pan-card/meta':
            (new \App\Controllers\PartnerPanApiController())->meta();
            break;

        case '/api/v1/pan-card/balance':
            (new \App\Controllers\PartnerPanApiController())->balance();
            break;

        case '/api/v1/pan-card/apply':
            (new \App\Controllers\PartnerPanApiController())->apply();
            break;

        case '/api/v1/pan-card/status':
            (new \App\Controllers\PartnerPanApiController())->status();
            break;

        case '/api/v1/pan-card/list':
            (new \App\Controllers\PartnerPanApiController())->listApplications();
            break;

        case '/api/v1/pan-card/receipt':
            (new \App\Controllers\PartnerPanApiController())->receipt();
            break;

        case '/admin/pan-card-api':
            (new \App\Controllers\PartnerPanApiController())->adminIndex();
            break;

        case '/admin/pan-card-api/create':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PartnerPanApiController())->adminCreate();
            break;

        case '/admin/pan-card-api/toggle':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PartnerPanApiController())->adminToggle();
            break;

        case '/admin/pan-card-api/delete':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PartnerPanApiController())->adminDelete();
            break;

        case '/admin/partner-api/search-users':
            (new \App\Controllers\PartnerApiPortalController())->adminSearchUsers();
            break;

        case '/partner/api-docs':
            (new \App\Controllers\PartnerApiPortalController())->apiDocs();
            break;

        case '/partner/api-docs/webhook':
            if ($requestMethod !== 'POST') { http_response_code(405); break; }
            (new \App\Controllers\PartnerApiPortalController())->updateWebhook();
            break;

        case '/api/uti-crop':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->utiCrop();
            break;

        case '/api/pan-card/queue':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->apiQueue();
            break;

        case '/api/pan-card/complete':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->apiComplete();
            break;

        case '/api/pan-card/attach-receipt':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->apiAttachReceipt();
            break;

        case '/api/pan-card/reject':
            $ctrl = new \App\Controllers\PanCardController();
            $ctrl->apiReject();
            break;

        // Applications
        case '/applications':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->index();
            break;

        case '/applications/new':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->wizard();
            break;

        case '/applications/submit':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->submit();
            break;

        case '/applications/view':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->view();
            break;

        case '/applications/update-status':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->updateStatus();
            break;

        case '/applications/export-csv':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->exportCsv();
            break;

        case '/applications/auto-fetch':
            if ($requestMethod !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->autoFetchRtpsCertificate();
            break;

        case '/applications/poll-status':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->pollApplicationStatus();
            break;

        case '/applications/smartpds-track':
            if ($requestMethod !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->smartPdsTrack();
            break;

        case '/applications/rtps-captcha':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->getRtpsCaptcha();
            break;

        // Wallet & Payment
        case '/wallet/passbook':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->passbook();
            break;

        case '/wallet/passbook/export-csv':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->exportPassbookCsv();
            break;

        case '/wallet/topup':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->showTopup();
            break;

        case '/wallet/topup/initiate':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->initiateTopup();
            break;

        case '/wallet/topup/manual':
            if ($requestMethod !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->submitManualTopup();
            break;

        case '/wallet/topup/pay':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->showPaymentQr();
            break;

        case '/wallet/topup/status':
        case '/wallet/topup/check-status':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->checkStatus();
            break;

        case '/wallet/topup/reconcile-pending':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->reconcilePending();
            break;

        case '/wallet/topup/callback':
            // Browser return callback: redirect to pay page or passbook with message
            $orderId = $_GET['order_id'] ?? '';
            $_SESSION['flash_info'] = 'Returned from UPI payment. Checking payment status...';
            header('Location: /wallet/topup/pay?order_id=' . urlencode($orderId));
            exit;

        // API endpoints
        case '/api/districts':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->getDistricts();
            break;

        case '/api/blocks':
        case '/api/locations/blocks':
        case '/locations/blocks':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->getBlocks();
            break;

        case '/api/service-districts':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->getServiceDistricts();
            break;

        case '/api/service-blocks':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->getServiceBlocks();
            break;

        case '/api/service-application-codes':
            $ctrl = new \App\Controllers\LocationController();
            $ctrl->getServiceApplicationCodes();
            break;

        case '/api/application-code-fields':
            $ctrl = new \App\Controllers\ApplicationCodeFieldController();
            $ctrl->apiGetFields();
            break;


        case '/api/block-rates/calculate':
        case '/api/calculate-fee':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->calculateFee();
            break;

        case '/api/block-rates':
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->getBlockRates();
            break;

        case '/api/requests':
            $ctrl = new \App\Controllers\ApplicationController();
            if ($requestMethod === 'POST') {
                $ctrl->apiSubmitRequest();
            } else {
                $ctrl->apiGetRequests();
            }
            break;

        case '/api/requests/batch':
            if ($requestMethod !== 'POST') { http_response_code(405); header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Method Not Allowed']); exit; }
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->apiSubmitBatch();
            break;

        case '/api/requests/update-status':
            if ($requestMethod !== 'POST') { http_response_code(405); header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Method Not Allowed']); exit; }
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->apiUpdateStatus();
            break;

        case '/api/requests/chat':
            $ctrl = new \App\Controllers\ApplicationController();
            if ($requestMethod === 'POST') {
                $ctrl->apiSendChat();
            } else {
                $ctrl->apiGetChat();
            }
            break;

        case '/api/requests/upload':
            if ($requestMethod !== 'POST') { http_response_code(405); header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Method Not Allowed']); exit; }
            $ctrl = new \App\Controllers\ApplicationController();
            $ctrl->apiUploadFile();
            break;

        case '/api/webhook/allapi':
            $ctrl = new \App\Controllers\WalletController();
            $ctrl->webhook();
            break;

        default:
            // Check parameterized REST routes for requests
            if (preg_match('#^/api/requests/(\d+)/(status|chat)$#', $requestUri, $m)) {
                $ctrl = new \App\Controllers\ApplicationController();
                $_GET['id'] = (int)$m[1];
                if ($m[2] === 'status') {
                    $ctrl->apiUpdateStatus();
                } elseif ($m[2] === 'chat') {
                    if ($requestMethod === 'POST') $ctrl->apiSendChat();
                    else $ctrl->apiGetChat();
                }
                break;
            }

            http_response_code(404);
            require dirname(__DIR__) . '/app/Views/layouts/404.php';
            break;
    }
} catch (\Throwable $e) {
    error_log("Unhandled Application Exception [{$e->getFile()}:{$e->getLine()}]: " . $e->getMessage() . "\n" . $e->getTraceAsString());
    http_response_code(500);

    $isProduction = strtolower((string)\App\Config\Config::get('APP_ENV', 'production')) === 'production'
        || strtolower((string)\App\Config\Config::get('APP_DEBUG', 'false')) === 'false';

    if (str_starts_with($requestUri, '/api/') || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => $isProduction ? 'Internal server error. Please try again later.' : $e->getMessage()
        ]);
        exit;
    }

    echo "<div style='font-family: sans-serif; padding: 2rem; max-width: 800px; margin: auto;'>";
    echo "<h2 style='color: #dc3545;'>An unexpected error occurred</h2>";
    if ($isProduction) {
        echo "<p style='color: #666;'>We encountered an internal error while processing your request. The incident has been recorded in the secure system log. Please try again shortly or contact support.</p>";
    } else {
        echo "<p style='color: #666;'>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>";
        echo "<pre style='background: #f8f9fa; padding: 1rem; border: 1px solid #ddd; border-radius: 4px; overflow-x: auto; font-size: 0.85rem;'>" . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . "</pre>";
    }
    echo "<a href='/' style='display: inline-block; padding: 0.5rem 1rem; background: #0d6efd; color: #fff; text-decoration: none; border-radius: 4px;'>Return to Homepage</a>";
    echo "</div>";
}
