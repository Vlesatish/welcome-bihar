<?php
namespace App\Config;

class Config
{
    public static function init(): void
    {
        // Load environment strictly from project root (never from public webroot)
        $rootEnv = dirname(__DIR__, 2) . '/.env';

        if (file_exists($rootEnv)) {
            Env::load($rootEnv);
        }

        // Load Translation & Security Helpers
        require_once dirname(__DIR__) . '/Services/TranslationService.php';

        // Timezone
        date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Kolkata');

        // Session settings
        if (session_status() === PHP_SESSION_NONE) {
            $sessionLifetime = max(7200, (int)($_ENV['SESSION_LIFETIME'] ?? 7200));
            $sessionDir = dirname(__DIR__, 2) . '/storage/sessions';
            if (!is_dir($sessionDir)) {
                @mkdir($sessionDir, 0700, true);
            }
            if (is_dir($sessionDir) && is_writable($sessionDir)) {
                session_save_path($sessionDir);
            }

            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_path', '/');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_samesite', 'Lax');
            ini_set('session.cookie_secure', self::isHttpsRequest() ? '1' : '0');
            ini_set('session.gc_maxlifetime', (string)$sessionLifetime);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '1000');

            session_start();
        }

        // Set default language in session if not set (English default)
        if (!isset($_SESSION['lang'])) {
            $_SESSION['lang'] = $_ENV['APP_DEFAULT_LANG'] ?? 'en';
        }
    }

    /**
     * Detect whether the current incoming request actually arrived over HTTPS (including proxies/Cloudflare).
     */
    public static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
            return true;
        }
        $cfVisitor = strtolower((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''));
        if ($cfVisitor !== '' && str_contains($cfVisitor, '"https"')) {
            return true;
        }
        return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $default;
    }

    public static function baseUrl(): string
    {
        $appUrl = $_ENV['APP_URL'] ?? '';
        if (!empty($appUrl)) {
            return rtrim($appUrl, '/');
        }

        $protocol = self::isHttpsRequest() ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
        return $protocol . $host;
    }

    /**
     * Standard list of Indian States & Union Territories (Bihar first for fast selection)
     */
    public static function indianStates(): array
    {
        return [
            'Bihar',
            'Andhra Pradesh',
            'Arunachal Pradesh',
            'Assam',
            'Chhattisgarh',
            'Goa',
            'Gujarat',
            'Haryana',
            'Himachal Pradesh',
            'Jharkhand',
            'Karnataka',
            'Kerala',
            'Madhya Pradesh',
            'Maharashtra',
            'Manipur',
            'Meghalaya',
            'Mizoram',
            'Nagaland',
            'Odisha',
            'Punjab',
            'Rajasthan',
            'Sikkim',
            'Tamil Nadu',
            'Telangana',
            'Tripura',
            'Uttar Pradesh',
            'Uttarakhand',
            'West Bengal',
            'Andaman and Nicobar Islands',
            'Chandigarh',
            'Dadra and Nagar Haveli and Daman and Diu',
            'Delhi',
            'Jammu and Kashmir',
            'Ladakh',
            'Lakshadweep',
            'Puducherry',
        ];
    }
}
