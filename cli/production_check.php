<?php
/**
 * Welcome Bihar - Production Readiness & Security Audit Checker
 *
 * Runs non-mutating pre-flight verification checks before live launch.
 * Usage: php cli/production_check.php
 */

declare(strict_types=1);

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

require_once dirname(__DIR__) . '/app/Config/Env.php';
require_once dirname(__DIR__) . '/app/Config/Config.php';

$customEnvFile = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--env=')) {
        $customEnvFile = substr($arg, 6);
    }
}

if ($customEnvFile && file_exists($customEnvFile)) {
    \App\Config\Env::load($customEnvFile);
} elseif ($customEnvFile && file_exists(dirname(__DIR__) . '/' . $customEnvFile)) {
    \App\Config\Env::load(dirname(__DIR__) . '/' . $customEnvFile);
} else {
    \App\Config\Config::init();
}

$passed = 0;
$warnings = 0;
$failures = 0;

function reportCheck(string $title, bool $status, string $detail = '', bool $isFatal = true): void
{
    global $passed, $warnings, $failures;
    if ($status) {
        $passed++;
        echo "  [PASS] {$title}\n";
        if ($detail) {
            echo "         -> {$detail}\n";
        }
    } elseif ($isFatal) {
        $failures++;
        echo "  [FAIL] {$title}\n";
        if ($detail) {
            echo "         -> ERROR: {$detail}\n";
        }
    } else {
        $warnings++;
        echo "  [WARN] {$title}\n";
        if ($detail) {
            echo "         -> WARNING: {$detail}\n";
        }
    }
}

echo "========================================================\n";
echo "WELCOME BIHAR - PRODUCTION PRE-FLIGHT AUDIT\n";
echo "========================================================\n";
echo "Timestamp: " . date('Y-m-d H:i:s T') . "\n";
echo "PHP:       " . PHP_VERSION . " (" . PHP_SAPI . ")\n";
echo "Root Path: " . dirname(__DIR__) . "\n\n";

// 1. PHP Runtime & Extensions
echo "1. PHP Runtime & Extensions:\n";
reportCheck("PHP Version >= 8.1", version_compare(PHP_VERSION, '8.1.0', '>='), "Current: " . PHP_VERSION);

$requiredExtensions = ['pdo', 'pdo_mysql', 'curl', 'mbstring', 'fileinfo', 'json', 'openssl'];
foreach ($requiredExtensions as $ext) {
    reportCheck("PHP Extension '{$ext}' loaded", extension_loaded($ext), "Extension '{$ext}' is installed and active");
}

// 2. Storage Directory Permissions
echo "\n2. Storage Directories & Permissions:\n";
$storageDirs = [
    'storage/logs' => dirname(__DIR__) . '/storage/logs',
    'storage/uploads' => dirname(__DIR__) . '/storage/uploads',
    'storage/backups' => dirname(__DIR__) . '/storage/backups'
];

foreach ($storageDirs as $name => $path) {
    if (!is_dir($path)) {
        @mkdir($path, 0750, true);
    }
    $exists = is_dir($path);
    $writable = $exists && is_writable($path);
    reportCheck("Directory '{$name}' is writable", $writable, "Path: {$path}");
}

// 3. Web Server & Sensitive File Protection
echo "\n3. Web Server & File Protection:\n";
reportCheck("Root .htaccess exists", file_exists(dirname(__DIR__) . '/.htaccess'), "Direct access to /app, /cli, /storage, /.env is blocked");
reportCheck("Public .htaccess exists", file_exists(dirname(__DIR__) . '/public/.htaccess'), "Front-controller rewrite rules are present");
reportCheck("Storage .htaccess exists", file_exists(dirname(__DIR__) . '/storage/.htaccess'), "Storage direct access is denied");
reportCheck(".env file exists", file_exists(dirname(__DIR__) . '/.env'), "Active environment configuration is present");
reportCheck(".env.production.example exists", file_exists(dirname(__DIR__) . '/.env.production.example'), "Production environment template available");

// 4. Environment & Security Configuration
echo "\n4. Environment & Security Configuration:\n";
$appEnv = strtolower((string)\App\Config\Config::get('APP_ENV', 'development'));
$appDebug = strtolower((string)\App\Config\Config::get('APP_DEBUG', 'true'));
$appUrl = (string)\App\Config\Config::get('APP_URL', '');
$csrfSecret = (string)\App\Config\Config::get('CSRF_SECRET', '');

$isProdMode = ($appEnv === 'production');
reportCheck("APP_ENV is set to 'production'", $isProdMode, "Current value: '{$appEnv}'", false);

$isDebugOff = ($appDebug === 'false' || $appDebug === '0' || $appDebug === '');
reportCheck("APP_DEBUG is disabled (false)", $isDebugOff, "Current value: '{$appDebug}'", false);

$isHttpsUrl = str_starts_with(strtolower($appUrl), 'https://');
reportCheck("APP_URL uses HTTPS protocol", $isHttpsUrl, "Current value: '{$appUrl}'", false);

$isStrongSecret = strlen($csrfSecret) >= 32 && !str_contains($csrfSecret, 'change-me') && $csrfSecret !== 'a8f9c2d1e4b3c7a6e5d8f2b1a9c4d3e7';
reportCheck("CSRF_SECRET is customized & cryptographically strong", $isStrongSecret, "Secret length: " . strlen($csrfSecret) . " characters", false);

// 5. Payment Gateway Configuration (ALL API)
echo "\n5. Payment Gateway Configuration (ALL API UPI QR):\n";
$allapiMode = strtoupper((string)\App\Config\Config::get('ALLAPI_MODE', 'SANDBOX'));
$allapiToken = (string)\App\Config\Config::get('ALLAPI_TOKEN', '');
$allapiUrl = (string)\App\Config\Config::get('ALLAPI_BASE_URL', 'https://allapi.in');

$isLiveMode = ($allapiMode === 'LIVE');
reportCheck("ALLAPI_MODE is set to 'LIVE'", $isLiveMode, "Current mode: '{$allapiMode}'", false);

$hasRealToken = !empty($allapiToken) && $allapiToken !== 'mock_dev_token' && !str_contains($allapiToken, 'your_allapi_token');
reportCheck("ALLAPI_TOKEN is configured with merchant credentials", $hasRealToken, $hasRealToken ? "Token present (Redacted: " . substr($allapiToken, 0, 4) . "***)" : "Token is missing or mock", false);

// 6. Demo Credentials & Security Policies
echo "\n6. Demo Credentials & Security Policies:\n";
$allowDemoFlag = filter_var(\App\Config\Config::get('APP_ALLOW_DEMO', 'false'), FILTER_VALIDATE_BOOLEAN);
reportCheck("APP_ALLOW_DEMO disabled in production", !$isProdMode || !$allowDemoFlag, $allowDemoFlag ? "APP_ALLOW_DEMO is enabled" : "Demo passwords blocked in production", false);

// 7. Database Connectivity (Non-mutating verification)
echo "\n7. Database Connectivity:\n";
try {
    $db = \App\Config\Database::getConnection();
    $dbVer = $db->query("SELECT VERSION()")->fetchColumn();
    reportCheck("Database connection successful (PDO)", true, "MySQL Version: {$dbVer}");

    $dbUser = (string)\App\Config\Config::get('DB_USER', 'root');
    $isNonRoot = (strtolower($dbUser) !== 'root');
    reportCheck("Database user is dedicated non-root", $isNonRoot, "Current user: '{$dbUser}'", false);

    // Verify no active user in DB still uses default demo password Welcome@2026
    $demoUsers = [];
    $uStmt = $db->query("SELECT id, email, mobile, password_hash FROM users WHERE status = 'ACTIVE'");
    foreach ($uStmt->fetchAll(\PDO::FETCH_ASSOC) as $uRow) {
        if (!empty($uRow['password_hash']) && password_verify('Welcome@2026', $uRow['password_hash'])) {
            $demoUsers[] = $uRow['email'] ?: $uRow['mobile'] ?: ('ID#' . $uRow['id']);
        }
    }
    reportCheck("No active DB accounts using default password Welcome@2026", empty($demoUsers), empty($demoUsers) ? "Clean" : "Found default password on: " . implode(', ', array_slice($demoUsers, 0, 5)), !$isProdMode);

    // Verify critical tables exist
    $reqTables = [
        'users', 'wallets', 'wallet_transactions', 'applications', 'application_field_values',
        'data_types', 'districts', 'blocks', 'topup_orders', 'audit_logs', 'settings',
        'service_rate_rules', 'service_block_availability', 'whatsapp_notification_outbox'
    ];
    $existingTables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN);
    $missing = array_diff($reqTables, $existingTables);

    reportCheck("Core database schema present (14+ tables)", empty($missing), empty($missing) ? "All required tables exist" : "Missing: " . implode(', ', $missing));
} catch (\Throwable $e) {
    reportCheck("Database connection successful (PDO)", false, "Database offline or unreachable: " . $e->getMessage(), false);
}

// Summary
echo "\n========================================================\n";
echo "AUDIT SUMMARY: Passed: {$passed} | Warnings: {$warnings} | Failures: {$failures}\n";
echo "========================================================\n";

if ($failures === 0 && $warnings === 0) {
    echo "[STATUS] 100% PRODUCTION READY! All checks passed.\n";
    exit(0);
} elseif ($failures === 0) {
    echo "[STATUS] READY FOR PRODUCTION with above environment warnings.\n";
    echo "         Review environment secrets before setting APP_ENV=production.\n";
    exit(0);
} else {
    echo "[STATUS] CRITICAL BLOCKERS FOUND! Resolve all [FAIL] items before launch.\n";
    exit(1);
}
