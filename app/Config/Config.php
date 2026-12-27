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

    /**
     * Trusted portal hosts allowed for dynamic multi-domain baseUrl(), CORS, and payment callbacks.
     */
    public const DEFAULT_PORTAL_HOSTS = [
        'bihargo.xyz',
        'www.bihargo.xyz',
        'supershop24.in',
        'www.supershop24.in',
        'welcomebihar.in',
        'www.welcomebihar.in',
        'localhost',
        '127.0.0.1',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $default;
    }

    /**
     * Collect normalized trusted portal hostnames (without ports).
     *
     * @return list<string>
     */
    public static function allowedHosts(): array
    {
        $hosts = self::DEFAULT_PORTAL_HOSTS;

        $appUrl = trim((string)($_ENV['APP_URL'] ?? ''));
        if ($appUrl !== '') {
            $parsedHost = strtolower((string)(parse_url($appUrl, PHP_URL_HOST) ?? ''));
            if ($parsedHost !== '') {
                $hosts[] = $parsedHost;
            }
        }

        $extra = trim((string)($_ENV['APP_ALLOWED_HOSTS'] ?? getenv('APP_ALLOWED_HOSTS') ?: ''));
        if ($extra !== '') {
            foreach (explode(',', $extra) as $item) {
                $clean = strtolower(trim($item));
                $clean = preg_replace('/:\d+$/', '', $clean) ?? '';
                if ($clean !== '' && preg_match('/^[a-z0-9.-]+$/', $clean)) {
                    $hosts[] = $clean;
                }
            }
        }

        $serverName = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? '')));
        if ($serverName !== '' && !in_array($serverName, ['_', '*'], true) && preg_match('/^[a-z0-9.-]+$/', $serverName)) {
            $hosts[] = $serverName;
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Validate a Host header value (with optional :port) against trusted portal domains.
     */
    public static function isTrustedPortalHost(string $hostWithPort): bool
    {
        $clean = strtolower(trim($hostWithPort));
        if ($clean === '' || !preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/', $clean)) {
            return false;
        }
        $hostOnly = preg_replace('/:\d+$/', '', $clean) ?? '';
        return in_array($hostOnly, self::allowedHosts(), true);
    }

    /**
     * Return the incoming request Host[:port] if strictly trusted, otherwise empty string.
     */
    public static function requestHost(): string
    {
        $raw = trim((string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''));
        if (str_contains($raw, ',')) {
            $raw = trim(explode(',', $raw)[0]);
        }
        return self::isTrustedPortalHost($raw) ? $raw : '';
    }

    /**
     * Return allowed HTTPS/HTTP origin URLs across configured portal hosts for strict CORS checks.
     *
     * @return list<string>
     */
    public static function allowedOrigins(): array
    {
        $origins = [self::baseUrl()];
        foreach (self::allowedHosts() as $h) {
            if (in_array($h, ['localhost', '127.0.0.1'], true)) {
                $origins[] = 'http://' . $h;
                $origins[] = 'http://' . $h . ':8080';
                $origins[] = 'http://' . $h . ':8090';
            } else {
                $origins[] = 'https://' . $h;
                $origins[] = 'http://' . $h;
            }
        }
        return array_values(array_unique($origins));
    }

    public static function baseUrl(): string
    {
        $protocol = self::isHttpsRequest() ? 'https://' : 'http://';
        $reqHost = self::requestHost();
        if ($reqHost !== '') {
            return $protocol . $reqHost;
        }

        $appUrl = trim((string)($_ENV['APP_URL'] ?? ''));
        if ($appUrl !== '') {
            return rtrim($appUrl, '/');
        }

        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '' && preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $host)) {
            return $protocol . $host;
        }

        return 'http://localhost:8080';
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
