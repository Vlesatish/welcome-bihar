<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Config;
use App\Config\Database;
use PDO;

/**
 * Aadhaar to PAN Lookup Service (Tech4Point API v12)
 */
class AadhaarPanService
{
    public const DEFAULT_API_URL = 'https://tech4point.shop/api/v12/pan-find.php';
    public const DEFAULT_API_KEY = 'AK474217';

    /**
     * Load Aadhaar to PAN API configuration from settings table / env
     */
    public static function getSettings(): array
    {
        $enabled = true;
        $apiUrl = self::DEFAULT_API_URL;
        $apiKey = trim((string)Config::get('AADHAAR_PAN_API_KEY', ''));
        $fee = 0.00;

        try {
            $db = Database::getConnection();
            $stmt = $db->query("
                SELECT setting_key, setting_value
                FROM settings
                WHERE setting_key IN (
                    'aadhaar_pan_enabled',
                    'aadhaar_pan_api_url',
                    'aadhaar_pan_api_key',
                    'aadhaar_pan_fee'
                )
            ");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];

            if (isset($rows['aadhaar_pan_enabled'])) {
                $enabled = ((int)$rows['aadhaar_pan_enabled'] === 1);
            }
            if (!empty($rows['aadhaar_pan_api_url'])) {
                $apiUrl = trim((string)$rows['aadhaar_pan_api_url']);
            }
            if ($apiKey === '' && !empty($rows['aadhaar_pan_api_key'])) {
                $apiKey = trim((string)$rows['aadhaar_pan_api_key']);
            }
            if (isset($rows['aadhaar_pan_fee']) && is_numeric($rows['aadhaar_pan_fee'])) {
                $fee = max(0.00, round((float)$rows['aadhaar_pan_fee'], 2));
            }
        } catch (\Throwable $e) {
            error_log('AadhaarPanService::getSettings warning: ' . $e->getMessage());
        }

        if ($apiKey === '') {
            $apiKey = self::DEFAULT_API_KEY;
        }

        return [
            'enabled' => $enabled,
            'api_url' => $apiUrl,
            'api_key' => $apiKey,
            'fee'     => $fee,
        ];
    }

    /**
     * Call Tech4Point Aadhaar to PAN Finder API
     *
     * GET https://tech4point.shop/api/v12/pan-find.php?api_key=KEY&aadhaar_no=12DIGITS
     */
    public static function findPan(string $aadhaarNo): array
    {
        $aadhaar = preg_replace('/\D/', '', $aadhaarNo);
        if (strlen($aadhaar) !== 12) {
            return [
                'success'    => false,
                'aadhaar_no' => $aadhaar,
                'pan_no'     => '',
                'code'       => 'INVALID_AADHAAR',
                'message'    => 'Enter valid 12-digit Aadhaar number.',
            ];
        }

        $cfg = self::getSettings();
        $apiUrl = trim((string)$cfg['api_url']);
        $apiKey = trim((string)$cfg['api_key']);

        if ($apiUrl === '' || $apiKey === '') {
            return [
                'success'    => false,
                'aadhaar_no' => $aadhaar,
                'pan_no'     => '',
                'code'       => 'NOT_CONFIGURED',
                'message'    => 'API not configured.',
            ];
        }

        $sep = str_contains($apiUrl, '?') ? '&' : '?';
        $requestUrl = $apiUrl . $sep . http_build_query([
            'api_key'    => $apiKey,
            'aadhaar_no' => $aadhaar,
        ]);

        if (!function_exists('curl_init')) {
            return [
                'success'    => false,
                'aadhaar_no' => $aadhaar,
                'pan_no'     => '',
                'code'       => 'CURL_MISSING',
                'message'    => 'Server cURL extension is unavailable.',
            ];
        }

        $ch = curl_init($requestUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'WelcomeBihar-Portal/1.0',
        ]);

        $caBundle = dirname(__DIR__, 2) . '/storage/cacert.pem';
        if (is_file($caBundle)) {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }

        $rawBody = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($rawBody === false || $curlErr !== '') {
            error_log('AadhaarPanService cURL error: ' . $curlErr);
            return [
                'success'    => false,
                'aadhaar_no' => $aadhaar,
                'pan_no'     => '',
                'code'       => 'NETWORK_ERROR',
                'message'    => 'Unable to reach server. Please try again.',
            ];
        }

        $decoded = json_decode((string)$rawBody, true);
        if (!is_array($decoded)) {
            error_log('AadhaarPanService invalid JSON (HTTP ' . $httpCode . '): ' . substr((string)$rawBody, 0, 300));
            return [
                'success'    => false,
                'aadhaar_no' => $aadhaar,
                'pan_no'     => '',
                'code'       => 'INVALID_RESPONSE',
                'message'    => 'Invalid response from API server.',
            ];
        }

        $statusVal = $decoded['status'] ?? false;
        $isSuccess = ($statusVal === true || $statusVal === 1 || $statusVal === '1' || strtolower((string)$statusVal) === 'true');
        $code = strtoupper(trim((string)($decoded['code'] ?? '')));
        $message = trim((string)($decoded['message'] ?? ''));

        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $panNo = strtoupper(trim((string)($data['pan_no'] ?? $decoded['pan_no'] ?? '')));
        $respAadhaar = preg_replace('/\D/', '', (string)($data['aadhaar_no'] ?? $decoded['aadhaar_no'] ?? $aadhaar));
        if (strlen($respAadhaar) !== 12) {
            $respAadhaar = $aadhaar;
        }

        if ($isSuccess && $panNo !== '') {
            return [
                'success'    => true,
                'aadhaar_no' => $respAadhaar,
                'pan_no'     => $panNo,
                'code'       => $code !== '' ? $code : 'SUCCESS',
                'message'    => $message !== '' ? $message : 'PAN found',
            ];
        }

        return [
            'success'    => false,
            'aadhaar_no' => $aadhaar,
            'pan_no'     => '',
            'code'       => $code !== '' ? $code : 'PAN_NOT_FOUND',
            'message'    => $message !== '' ? $message : 'PAN not found for this Aadhaar.',
        ];
    }
}
