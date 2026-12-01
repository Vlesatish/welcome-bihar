<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use DateTime;
use DateTimeZone;
use Exception;
use PDO;

class RtpsCertificateService
{
    private static function applyCurlTlsOptions(\CurlHandle $ch): void
    {
        $sslVerifyRaw = \App\Config\Config::get('CURL_SSL_VERIFY', 'true');
        $sslVerify = filter_var($sslVerifyRaw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($sslVerify === null) {
            $sslVerify = true;
        }
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $sslVerify);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $sslVerify ? 2 : 0);
        $caBundle = dirname(__DIR__, 2) . '/storage/cacert.pem';
        if ($sslVerify && is_file($caBundle)) {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }
    }

    /**
     * Establish a live session with ServiceOnline portal and fetch fresh CAPTCHA image.
     * Returns session_id, csrf_token, and base64-encoded image data.
     */
    public static function fetchCaptchaSession(): array
    {
        $sessionId = bin2hex(random_bytes(16));
        $cookieJar = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'so_cap_sess_' . $sessionId . '.txt';

        $curlFn = function (string $url, $post = null, ?string $referer = null) use ($cookieJar): array {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
            curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
            self::applyCurlTlsOptions($ch);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36');
            if ($referer) {
                curl_setopt($ch, CURLOPT_REFERER, $referer);
            }
            if ($post !== null) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
            }
            $res = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return [$code, $res ?: ''];
        };

        try {
            // 1. Visit citizenApplication.html to obtain session cookies and CSRF token
            list($caCode, $caHtml) = $curlFn(self::SERVICEONLINE_BASE_URL . '/officials/citizenApplication.html');
            if ($caCode !== 200 || empty($caHtml)) {
                return ['success' => false, 'message' => "Portal citizenApplication.html unreachable (HTTP {$caCode})"];
            }

            preg_match('/(?:name="OWASP_CSRFTOKEN"\s+value="|setAttribute\(\s*"value",\s*")([A-Z0-9\-]{20,})/i', $caHtml, $csrfM);
            $csrfToken = $csrfM[1] ?? '';

            // 2. Fetch captcha image
            list($cCap, $capBytes) = $curlFn(
                self::SERVICEONLINE_BASE_URL . '/officials/captchaImage',
                null,
                self::SERVICEONLINE_BASE_URL . '/officials/citizenApplication.html'
            );

            if ($cCap !== 200 || empty($capBytes) || strlen($capBytes) < 50) {
                return ['success' => false, 'message' => "Unable to fetch captcha image from portal (HTTP {$cCap})"];
            }

            // Save session metadata
            $metaFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'so_meta_' . $sessionId . '.json';
            file_put_contents($metaFile, json_encode([
                'session_id' => $sessionId,
                'cookie_file' => $cookieJar,
                'csrf_token' => $csrfToken,
                'created_at' => time()
            ]));

            return [
                'success' => true,
                'session_id' => $sessionId,
                'csrf_token' => $csrfToken,
                'captcha_image' => 'data:image/jpeg;base64,' . base64_encode($capBytes)
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Captcha fetch exception: ' . $e->getMessage()];
        }
    }

    public const PORTAL_URL = 'https://swcs.bihar.gov.in/RtpsReportView/certificate_download.jsp';
    public const PORTAL_DOWNLOAD_ACTION = 'https://swcs.bihar.gov.in/RtpsReportView/certificateDownload.do';
    public const SERVICEONLINE_BASE_URL = 'https://serviceonline.bihar.gov.in';

    /**
     * Resolve the service type for the RTPS Portal form ('RTPS' or 'OTHER')
     */
    /**
     * Detect specific application code from code and/or application number (e.g. BCCCO/2026/12721009 -> BCCCO)
     */
    public static function detectApplicationCode(string $applicationCode = '', string $applicationNumber = ''): string
    {
        $code = strtoupper(trim($applicationCode));
        $appNum = strtoupper(trim($applicationNumber));

        if (!empty($code) && $code !== 'OTHER' && $code !== 'RTPS') {
            return $code;
        }

        if (SmartPdsService::isRationCardApplication($appNum, $code)) {
            return 'EPDS';
        }

        if (preg_match('/^([A-Z]{3,10})/i', $appNum, $m)) {
            return strtoupper($m[1]);
        }

        return !empty($code) ? $code : 'RTPS';
    }

    /**
     * Resolve the service type for the portal tracker ('RTPS', 'SMARTPDS', or 'OTHER')
     */
    public static function resolveServiceType(string $applicationCode = '', string $applicationNumber = ''): string
    {
        $code = strtoupper(trim($applicationCode));
        $appNum = strtoupper(trim($applicationNumber));

        if (SmartPdsService::isRationCardApplication($appNum, $code)) {
            return 'SMARTPDS';
        }

        if (empty($code) || $code === 'OTHER' || $code === 'RTPS') {
            if (preg_match('/^([A-Z]{3,10})/i', $appNum, $m)) {
                $code = strtoupper($m[1]);
            }
        }

        // Known Bihar RTPS prefixes:
        // BCCCO (Caste), BRCCO (Residence), BICCO (Income), BOBC (OBC), NCLCO (Non-Creamy Layer),
        // EWSCO (Economically Weaker Section), DMCO, SDMCO, ROTI, RTPS
        if (preg_match('/^(BCC|BRC|BIC|BOBC|NCL|EWS|DM|SDM|ROTI|RTPS)/i', $code)
            || preg_match('/^(BCC|BRC|BIC|BOBC|NCL|EWS|DM|SDM|ROTI|RTPS)/i', $appNum)) {
            return 'RTPS';
        }

        return 'OTHER';
    }

    /**
     * Calculate the next check time in Asia/Kolkata timezone.
     * Default: 5 hours from current time (runs every 5 hours).
     * Supported presets:
     * - '5_hours' / null: Now + 5 hours
     * - '7_am_today' / '7am_today': Today 07:00:00 (for immediate test verification)
     * - '7_am_tomorrow' / '7am_tomorrow': Tomorrow 07:00:00
     * - 'due_now' / 'now': 1 minute in the past (immediately eligible)
     */
    public static function calculateNextCheckTime(int $intervalHours = 4, ?string $preset = null): string
    {
        $tz = new DateTimeZone('Asia/Kolkata');
        $now = new DateTime('now', $tz);

        if ($preset === '7_am_today' || $preset === '7am_today') {
            return $now->format('Y-m-d 07:00:00');
        }

        if ($preset === '7_am_tomorrow' || $preset === '7am_tomorrow') {
            $tom = (clone $now)->modify('+1 day');
            return $tom->format('Y-m-d 07:00:00');
        }

        if ($preset === 'due_now' || $preset === 'now') {
            $past = (clone $now)->modify('-1 minute');
            return $past->format('Y-m-d H:i:s');
        }

        // Default: 4 hours from now (har 4 ghante me run ho)
        $next = (clone $now)->modify("+{$intervalHours} hours");
        return $next->format('Y-m-d H:i:s');
    }

    /**
     * Automatically enqueue an application into the RTPS Certificate Check Queue
     * when it is routed / moved to IN_PROCESS.
     */
    public static function enqueueApplication(int $appId): ?int
    {
        $db = Database::getConnection();

        $appStmt = $db->prepare("
            SELECT id, app_ref, application_code, applicant_identifier, applicant_name,
                   district_id, block_id, status, result_file
            FROM applications
            WHERE id = ?
            LIMIT 1
        ");
        $appStmt->execute([$appId]);
        $app = $appStmt->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            return null;
        }

        // Only queue if certificate is not already attached and not in terminal REJECTED state
        if (!empty($app['result_file']) || $app['status'] === 'REJECTED') {
            return null;
        }

        $appNum = trim((string)$app['applicant_identifier']);
        $appCode = self::detectApplicationCode((string)$app['application_code'], $appNum);

        // Auto-heal applications table if code was empty or OTHER
        if ((empty($app['application_code']) || $app['application_code'] === 'OTHER') && !empty($appCode) && $appCode !== 'OTHER') {
            $db->prepare("UPDATE applications SET application_code = ? WHERE id = ?")->execute([$appCode, $appId]);
        }

        $applicantName = trim((string)$app['applicant_name']);
        $districtId = (int)$app['district_id'];
        $blockId = (int)$app['block_id'];
        $serviceType = self::resolveServiceType($appCode, $appNum);
        $nextCheckAt = self::calculateNextCheckTime();

        // Check if queue entry exists
        $chk = $db->prepare("SELECT id, status, check_count FROM rtps_certificate_queue WHERE application_id = ?");
        $chk->execute([$appId]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            // If already attached, do not overwrite
            if ($existing['status'] === 'ATTACHED') {
                return (int)$existing['id'];
            }

            $upd = $db->prepare("
                UPDATE rtps_certificate_queue
                SET service_type = ?,
                    application_code = ?,
                    application_number = ?,
                    applicant_name = ?,
                    district_id = ?,
                    block_id = ?,
                    status = IF(status = 'ATTACHED', 'ATTACHED', 'QUEUED'),
                    next_check_at = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $upd->execute([
                $serviceType,
                $appCode,
                $appNum,
                $applicantName,
                $districtId,
                $blockId,
                $nextCheckAt,
                $existing['id']
            ]);

            return (int)$existing['id'];
        }

        // Insert new queue record with all required validated fields populated
        $ins = $db->prepare("
            INSERT INTO rtps_certificate_queue (
                application_id, service_type, application_code, application_number,
                applicant_name, district_id, block_id, status, portal_url,
                check_count, next_check_at, last_status_message, created_at, updated_at
            ) VALUES (
                ?, ?, ?, ?,
                ?, ?, ?, 'QUEUED', ?,
                0, ?, 'Queued for automatic scheduled checking (Every 4 Hours) Asia/Kolkata', NOW(), NOW()
            )
        ");
        $ins->execute([
            $appId,
            $serviceType,
            $appCode,
            $appNum,
            $applicantName,
            $districtId,
            $blockId,
            ($serviceType === 'SMARTPDS' ? SmartPdsService::PORTAL_URL : self::PORTAL_URL),
            $nextCheckAt
        ]);

        $queueId = (int)$db->lastInsertId();

        AuditService::log('RTPS_CERTIFICATE_ENQUEUED', 'APPLICATION', (string)$appId, [
            'queue_id' => $queueId,
            'application_number' => $appNum,
            'applicant_name' => $applicantName,
            'service_type' => $serviceType,
            'next_check_at' => $nextCheckAt
        ]);

        // Auto-dispatch non-blocking background worker immediately so no manual clicking is required
        self::dispatchBackgroundWorker($appId);

        return $queueId;
    }

    /**
     * Asynchronously launch background worker without blocking web request.
     * If $appId > 0, checks that application immediately.
     * If $appId === 0, checks due applications from the queue.
     */
    public static function dispatchBackgroundWorker(int $appId = 0): bool
    {
        $rootPath = dirname(dirname(__DIR__));
        $cliScript = $rootPath . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'check_rtps_certificates.php';
        if (!file_exists($cliScript)) {
            return false;
        }

        $phpBin = PHP_BINARY;
        if (empty($phpBin) || !file_exists($phpBin)) {
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $defaultWinPhp = 'C:\\xampp\\php\\php.exe';
                $phpBin = file_exists($defaultWinPhp) ? $defaultWinPhp : 'php';
            } else {
                $phpBin = 'php';
            }
        }

        $arg = ($appId > 0) ? "--app-id={$appId}" : "--limit=20";

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $cmd = sprintf('start /B "" %s %s %s > NUL 2>&1', escapeshellarg($phpBin), escapeshellarg($cliScript), $arg);
            $p = popen($cmd, 'r');
            if ($p !== false) {
                pclose($p);
                return true;
            }
        } else {
            $cmd = sprintf('nohup %s %s %s > /dev/null 2>&1 &', escapeshellarg($phpBin), escapeshellarg($cliScript), $arg);
            exec($cmd, $out, $ret);
            return ($ret === 0);
        }
        return false;
    }

    /**
     * Smart interpolation of application submission date from known database anchors.
     * Maps reference number sequence to calendar dates so checks succeed on attempt 1 in 1-2 seconds.
     */
    public static function estimateDateFromAnchors(string $appNum): array
    {
        $matches = [];
        if (!preg_match('/^([A-Z]+)\/([0-9]{4})\/([0-9]+)$/i', trim($appNum), $matches)) {
            return [];
        }
        $code = strtoupper($matches[1]);
        $year = $matches[2];
        $num = (int)$matches[3];

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                SELECT a.applicant_identifier, v.field_value as sub_date
                FROM applications a
                JOIN application_field_values v ON a.id = v.application_id
                WHERE v.field_name = 'submission_date'
                  AND a.applicant_identifier LIKE ?
            ");
            $stmt->execute(["{$code}/{$year}/%"]);
            $anchors = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (preg_match('/\/([0-9]+)$/', $row['applicant_identifier'], $m)) {
                    $anchorNum = (int)$m[1];
                    $d = str_replace('/', '-', $row['sub_date']);
                    $ts = strtotime($d);
                    if ($ts && $ts > 0) {
                        $anchors[$anchorNum] = $ts;
                    }
                }
            }

            if (empty($anchors)) {
                return [];
            }

            ksort($anchors);
            $anchorNums = array_keys($anchors);

            if (isset($anchors[$num])) {
                return [date('d/m/Y', $anchors[$num])];
            }

            $estimatedTs = null;
            if (count($anchors) >= 2) {
                $firstNum = $anchorNums[0];
                $lastNum = end($anchorNums);
                $firstTs = $anchors[$firstNum];
                $lastTs = $anchors[$lastNum];

                if ($lastNum > $firstNum && $lastTs > $firstTs) {
                    $rate = ($lastTs - $firstTs) / ($lastNum - $firstNum);
                    $estimatedTs = (int)round($firstTs + ($num - $firstNum) * $rate);
                }
            }

            if (!$estimatedTs) {
                $closestNum = null;
                $minDiff = PHP_INT_MAX;
                foreach ($anchorNums as $aN) {
                    $diff = abs($num - $aN);
                    if ($diff < $minDiff) {
                        $minDiff = $diff;
                        $closestNum = $aN;
                    }
                }
                $estimatedTs = $anchors[$closestNum];
            }

            $dates = [];
            $dates[] = date('d/m/Y', $estimatedTs);
            $dates[] = date('d/m/Y', strtotime('+1 day', $estimatedTs));
            $dates[] = date('d/m/Y', strtotime('-1 day', $estimatedTs));
            $dates[] = date('d/m/Y', strtotime('+2 days', $estimatedTs));
            $dates[] = date('d/m/Y', strtotime('-2 days', $estimatedTs));

            return array_unique($dates);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ensure Windows native OCR script exists in application-owned storage/scripts directory (not shared /tmp)
     */
    private static function ensureOcrScript(): string
    {
        $scriptsDir = dirname(__DIR__, 2) . '/storage/scripts';
        if (!is_dir($scriptsDir)) {
            @mkdir($scriptsDir, 0750, true);
        }
        $psPath = $scriptsDir . '/wb_ocr.ps1';
        if (!file_exists($psPath) || filesize($psPath) < 50) {
            $code = <<<'POWERSHELL'
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$asTaskGeneric = [System.WindowsRuntimeSystemExtensions].GetMethods() | ? { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' }
function Await($WinRtTask, $ResultType) {
    $asTask = $asTaskGeneric.MakeGenericMethod($ResultType)
    $netTask = $asTask.Invoke($null, @($WinRtTask))
    $netTask.Wait(-1) | Out-Null
    $netTask.Result
}
[Windows.Storage.StorageFile, Windows.Storage, ContentType = WindowsRuntime] | Out-Null
[Windows.Media.Ocr.OcrEngine, Windows.Foundation, ContentType = WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapDecoder, Windows.Foundation, ContentType = WindowsRuntime] | Out-Null
$imagePath = [System.IO.Path]::GetFullPath($args[0])
$file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($imagePath)) ([Windows.Storage.StorageFile])
$stream = Await ($file.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
$decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
$bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
$engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()
if ($null -eq $engine) { exit 1 }
$ocrResult = Await ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
Write-Output $ocrResult.Text
POWERSHELL;
            @file_put_contents($psPath, $code);
        }
        return $psPath;
    }

    /**
     * Solve ServicePlus 6-digit captcha using color-filtering and Windows native OCR
     */
    public static function solveServiceOnlineCaptcha(string $rawImgBytes): ?string
    {
        $rawPath = sys_get_temp_dir() . '/so_cap_' . uniqid() . '.jpg';
        file_put_contents($rawPath, $rawImgBytes);

        $ocrTarget = $rawPath;
        $tempFiles = [$rawPath];

        if (function_exists('imagecreatefromjpeg') && function_exists('imagepng')) {
            $img = @imagecreatefromjpeg($rawPath);
            if ($img) {
                $w = imagesx($img);
                $h = imagesy($img);
                $out = imagecreatetruecolor($w, $h);
                $white = imagecolorallocate($out, 255, 255, 255);
                $black = imagecolorallocate($out, 0, 0, 0);
                imagefill($out, 0, 0, $white);

                for ($y = 0; $y < $h; $y++) {
                    for ($x = 0; $x < $w; $x++) {
                        $rgb = imagecolorat($img, $x, $y);
                        $r = ($rgb >> 16) & 0xFF;
                        $g = ($rgb >> 8) & 0xFF;
                        $b = $rgb & 0xFF;
                        if ($g > 100 && $g > ($r + 30) && $g > ($b + 30)) {
                            imagesetpixel($out, $x, $y, $black);
                        }
                    }
                }

                $cleanPath = sys_get_temp_dir() . '/so_clean_' . uniqid() . '.png';
                imagepng($out, $cleanPath);
                imagedestroy($img);
                imagedestroy($out);
                $ocrTarget = $cleanPath;
                $tempFiles[] = $cleanPath;
            }
        }

        $res = '';
        if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
            $psScript = self::ensureOcrScript();
            $cmd = 'powershell -ExecutionPolicy Bypass -File ' . escapeshellarg($psScript) . ' ' . escapeshellarg($ocrTarget);
            $res = (string)@shell_exec($cmd);
        } else {
            // Cross-platform Linux fallback using tesseract if installed
            $tessCheck = trim((string)@shell_exec('command -v tesseract 2>/dev/null'));
            if ($tessCheck !== '') {
                $cmd = 'tesseract ' . escapeshellarg($ocrTarget) . ' stdout --psm 7 -c tessedit_char_whitelist=0123456789 2>/dev/null';
                $res = (string)@shell_exec($cmd);
            }
        }

        foreach ($tempFiles as $tf) {
            @unlink($tf);
        }

        $digits = preg_replace('/[^0-9]/', '', trim((string)$res));
        return (strlen($digits) === 6) ? $digits : null;
    }

    /**
     * Real-time live check and certificate download from serviceonline.bihar.gov.in tracking flow.
     * Overcomes the 24-hour delay on swcs.bihar.gov.in by downloading certificates the same day they are approved.
     */
    public static function fetchLiveCertificateFromServiceOnline(string $applicationNumber, string $applicantName, array $candidateDates = [], string $fatherName = '', string $motherName = '', array $customParams = []): array {
        $appNum = trim($applicationNumber);
        $cleanName = trim(preg_replace('/\s+/', ' ', $applicantName));
        if (empty($appNum) || empty($cleanName)) {
            return ['success' => false, 'message' => 'Missing Application Number or Applicant Name.'];
        }

        $cleanNameNormalized = trim(preg_replace('/^(Mr\.?|Mrs\.?|Ms\.?|Shri\.?|Smt\.?)\s+/i', '', $cleanName));

        $dates = [];
        foreach ($candidateDates as $d) {
            $ts = is_numeric($d) ? (int)$d : strtotime(str_replace('/', '-', (string)$d));
            if ($ts && $ts > 0) {
                $dates[] = date('d/m/Y', $ts);
                $dates[] = date('d/m/Y', strtotime("-1 day", $ts));
                $dates[] = date('d/m/Y', strtotime("+1 day", $ts));
            }
        }

        // Smart reference number anchor interpolation (hits exact date in 1-2 seconds)
        $anchorDates = self::estimateDateFromAnchors($appNum);
        foreach ($anchorDates as $aD) {
            $dates[] = $aD;
        }

        $nowTs = time();
        $dates[] = date('d/m/Y', $nowTs);
        for ($k = 1; $k <= 3; $k++) {
            $dates[] = date('d/m/Y', strtotime("-{$k} days", $nowTs));
        }
        $dates = array_unique(array_filter($dates));

        $cookieJar = tempnam(sys_get_temp_dir(), 'so_ck_');

        $curlFn = function (string $url, $post = null, ?string $referer = null) use ($cookieJar): array {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
            curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
            self::applyCurlTlsOptions($ch);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36');
            if ($referer) {
                curl_setopt($ch, CURLOPT_REFERER, $referer);
            }
            if ($post !== null) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
            }
            $res = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return [$code, $res ?: ''];
        };

        try {
            $curlFn(self::SERVICEONLINE_BASE_URL . '/');

            $isManualSession = false;
            $manualSessionFile = '';
            $capSessId = trim((string)($customParams['captcha_session_id'] ?? ''));
            if ($capSessId !== '' && preg_match('/^[a-f0-9]{32}$/', $capSessId)) {
                $metaFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'so_meta_' . $capSessId . '.json';
                if (file_exists($metaFile)) {
                    $meta = json_decode((string)file_get_contents($metaFile), true);
                    if (!empty($meta['cookie_file']) && file_exists($meta['cookie_file'])) {
                        $cookieJar = $meta['cookie_file'];
                        $csrfToken = $meta['csrf_token'] ?? '';
                        $isManualSession = true;
                        $manualSessionFile = $metaFile;
                    }
                }
            }

            if ($isManualSession && !empty($customParams['captcha_answer'])) {
                // Manual User/Admin Captcha flow: Single authoritative attempt using user input
                $trackUsing = !empty($customParams['track_using']) ? (int)$customParams['track_using'] : 1;
                $dateStr = !empty($customParams['apply_date']) ? trim($customParams['apply_date']) : date('d/m/Y');
                $captcha = trim($customParams['captcha_answer']);

                $postStep1 = [
                    'OWASP_CSRFTOKEN' => $csrfToken,
                    'track_option' => 'R',
                    'spdv_appl_ref_no' => $appNum,
                    'trackusing' => (string)$trackUsing,
                    'applyDate' => $dateStr,
                    'captchaAnswer' => $captcha,
                    'whichTab' => 'liATab1',
                    'submitFlag' => '',
                    'otpDivShowFlag' => '',
                ];

                list($c1, $res1) = $curlFn(
                    self::SERVICEONLINE_BASE_URL . '/officials/citizenServiceTrackList.do',
                    $postStep1,
                    self::SERVICEONLINE_BASE_URL . '/officials/citizenApplication.html'
                );

                if ($c1 === 200 && stripos($res1, "secTabOpen = 'YES'") !== false) {
                    $step1Success = true;
                    $s1Html = $res1;
                    $matchedDate = $dateStr;
                    $matchedTrackUsing = $trackUsing;
                } else {
                    $msg = 'CAPTCHA answer galat hai ya di gayi tithi (date) portal par match nahi hui. Kripya dobara check karein.';
                    if (stripos($res1, 'Invalid Captcha') !== false || stripos($res1, 'captcha') !== false) {
                        $msg = 'CAPTCHA answer galat hai. Kripya naya CAPTCHA refresh karke dalein.';
                    }
                    return ['success' => false, 'message' => $msg];
                }
            } else {
            $caCode = 0;
            $caHtml = '';
            for ($caAtt = 1; $caAtt <= 3; $caAtt++) {
                list($caCode, $caHtml) = $curlFn(
                    self::SERVICEONLINE_BASE_URL . '/officials/citizenApplication.html',
                    null,
                    self::SERVICEONLINE_BASE_URL . '/'
                );
                if ($caCode === 200 && !empty($caHtml)) {
                    break;
                }
                usleep(400000);
            }

            if ($caCode !== 200 || empty($caHtml)) {
                return ['success' => false, 'message' => "Live portal citizenApplication.html unreachable (HTTP $caCode)"];
            }

            // Extract OWASP_CSRFTOKEN from input tag or JavaScript setAttribute
            preg_match('/(?:name="OWASP_CSRFTOKEN"\s+value="|setAttribute\(\s*"value",\s*")([A-Z0-9\-]{20,})/i', $caHtml, $csrfM);
            $csrfToken = $csrfM[1] ?? '';

            $trackOptions = [1, 2]; // 1 = Submission Date (primary), 2 = Delivery Date
            $step1Success = false;
            $s1Html = '';
            $matchedDate = '';
            $matchedTrackUsing = 2;

            foreach ($dates as $dateStr) {
                foreach ($trackOptions as $trackUsing) {
                    $captcha = null;
                    for ($att = 1; $att <= 3; $att++) {
                        list($cCap, $capBytes) = $curlFn(
                            self::SERVICEONLINE_BASE_URL . '/officials/captchaImage',
                            null,
                            self::SERVICEONLINE_BASE_URL . '/officials/citizenApplication.html'
                        );
                        if ($cCap === 200 && !empty($capBytes)) {
                            $captcha = self::solveServiceOnlineCaptcha($capBytes);
                            if (!empty($captcha)) break;
                        }
                        usleep(200000);
                    }

                    if (empty($captcha)) {
                        continue;
                    }

                    $postStep1 = [
                        'OWASP_CSRFTOKEN' => $csrfToken,
                        'track_option' => 'R',
                        'spdv_appl_ref_no' => $appNum,
                        'trackusing' => (string)$trackUsing,
                        'applyDate' => $dateStr,
                        'captchaAnswer' => $captcha,
                        'whichTab' => 'liATab1',
                        'submitFlag' => '',
                        'otpDivShowFlag' => '',
                    ];

                    list($c1, $res1) = $curlFn(
                        self::SERVICEONLINE_BASE_URL . '/officials/citizenServiceTrackList.do',
                        $postStep1,
                        self::SERVICEONLINE_BASE_URL . '/officials/citizenApplication.html'
                    );

                    if ($c1 === 200 && stripos($res1, "secTabOpen = 'YES'") !== false) {
                        $step1Success = true;
                        $s1Html = $res1;
                        $matchedDate = $dateStr;
                        $matchedTrackUsing = $trackUsing;
                        break 2;
                    }
                }
            }

            } // end auto-solve else

            if (!$step1Success || empty($s1Html)) {
                return [
                    'success' => false,
                    'message' => 'Application reference or date not matched on serviceonline.bihar.gov.in tracking.'
                ];
            }

            preg_match('/applRefServiceId\s*=\s*\'([^\']+)\'/i', $s1Html, $sidM);
            $serviceId = $sidM[1] ?? '4630012';

            preg_match('/applRefBaseServiceId\s*=\s*\'([^\']+)\'/i', $s1Html, $bsidM);
            $baseServiceId = $bsidM[1] ?? '463';

            $postRaf = [
                'OWASP_CSRFTOKEN' => $csrfToken,
                'track_option' => 'R',
                'spdv_appl_ref_no' => $appNum,
                'trackusing' => (string)$matchedTrackUsing,
                'applyDate' => $matchedDate,
                'whichTab' => 'liATab2',
                'docSelectedVal' => '1',
                'viewDocument' => '1',
                'trackThrough' => 'A',
                'trackThroughOption' => 'A',
                'trackThroughOptionSelectedVal' => 'A',
                'serviceId' => $serviceId,
                'currentServiceId' => $serviceId,
                'applRefHiddenServiceId' => $serviceId,
                'currentBaseServiceId' => $baseServiceId,
            ];

            list($cRaf, $rafHtml) = $curlFn(
                self::SERVICEONLINE_BASE_URL . '/officials/renderAdditionalFields.do',
                $postRaf,
                self::SERVICEONLINE_BASE_URL . '/officials/citizenServiceTrackList.do'
            );

            preg_match('/name="attributeIds"\s+id="attributeIds"\s+value="([^"]+)"/i', $rafHtml, $attrM);
            $rawAttrs = trim($attrM[1] ?? '', ',');
            $attrIds = explode(',', $rawAttrs);

            $nameVal = $cleanNameNormalized;
            $fatherVal = !empty($fatherName) ? trim($fatherName) : 'NA';
            $motherVal = !empty($motherName) ? trim($motherName) : 'NA';

            $postStep2 = $postRaf;
            $postStep2['attributeIds'] = ',' . $rawAttrs;

            $applAttrArr = [];
            $applAttrEditArr = [];

            foreach ($attrIds as $idx => $aId) {
                $aId = trim($aId);
                if (empty($aId)) continue;

                $val = $nameVal;
                if ($idx === 1) $val = $fatherVal;
                if ($idx === 2) $val = $motherVal;

                $postStep2[$aId] = $val;
                $applAttrArr[] = "('$aId',''$val'')";
                $applAttrEditArr[] = "{$aId}~$~{$val}~$@~";
            }

            $postStep2['serviceReportInboxApplAttrString'] = "'" . implode(',', $applAttrArr) . "'";
            $postStep2['serviceReportInboxapplAttrStringEdit'] = implode('', $applAttrEditArr);

            list($c2, $s2Html) = $curlFn(
                self::SERVICEONLINE_BASE_URL . '/officials/citizenServiceTrackList.do',
                $postStep2,
                self::SERVICEONLINE_BASE_URL . '/officials/renderAdditionalFields.do'
            );

            $parsedTable = self::parseTrackingTable($s2Html);
            if (empty($parsedTable)) {
                $isRejected = (stripos($s2Html, 'Rejected') !== false);
                $isUnderProcess = (stripos($s2Html, 'Under Process') !== false || stripos($s2Html, 'Forwarded') !== false);
                return [
                    'success' => false,
                    'status' => $isRejected ? 'REJECTED' : 'IN_PROCESS',
                    'portal_status' => $isRejected ? 'Rejected' : ($isUnderProcess ? 'Under Process' : 'Pending'),
                    'message' => $isRejected ? 'Application rejected on portal.' : 'Application is under process on portal.'
                ];
            }

            $evaluation = self::evaluateRtpsStatus($parsedTable);

            if ($evaluation['action'] === 'REJECT') {
                return [
                    'success' => false,
                    'status' => 'REJECTED',
                    'portal_status' => 'Rejected',
                    'rejected_step' => $evaluation['rejected_step'] ?? 3,
                    'rejection_reason' => $evaluation['rejection_reason'] ?? $evaluation['message'],
                    'rejected_task' => $evaluation['rejected_task'] ?? 'Field Verification',
                    'message' => $evaluation['message']
                ];
            }

            if ($evaluation['action'] === 'SHOW_STATUS') {
                return [
                    'success' => false,
                    'status' => 'IN_PROCESS',
                    'portal_status' => $evaluation['portal_status'],
                    'message' => $evaluation['message']
                ];
            }

            // action === 'DOWNLOAD_CERTIFICATE'
            $certDoc = $evaluation['cert_doc'];
            $applID = $certDoc['applID'];
            $spdiCurrentProcId = $certDoc['spdiCurrentProcId'];
            $applicationCertId = $certDoc['applicationCertId'];
            $token = $certDoc['token'];
            $certTitle = trim($certDoc['title'] ?? 'Certificate');

            preg_match('/name="relatedDocumentToken"\s+value="([^"]+)"/i', $s2Html, $relM);
            $relToken = $relM[1] ?? '';
            parse_str($relToken, $csrfArr);

            $downloadPost = array_merge($csrfArr, [
                'token' => $token,
                'applicationId' => $applID,
                'applicationCertId' => $applicationCertId,
                'currentProcessId' => $spdiCurrentProcId,
            ]);

            list($cDl, $pdfBytes) = $curlFn(
                self::SERVICEONLINE_BASE_URL . '/officials/viewDeliveredCertificate.do',
                $downloadPost,
                self::SERVICEONLINE_BASE_URL . '/officials/citizenServiceTrackList.do'
            );

            if ($cDl === 200 && is_string($pdfBytes) && strlen($pdfBytes) >= 500 && strncmp($pdfBytes, '%PDF-', 5) === 0) {
                return [
                    'success' => true,
                    'status' => 'DELIVERED',
                    'portal_status' => 'Delivered',
                    'pdf' => $pdfBytes,
                    'size' => strlen($pdfBytes),
                    'matched_service' => $certTitle,
                    'matched_date' => $matchedDate,
                    'message' => 'Official certificate PDF downloaded live from serviceonline.bihar.gov.in tracking.'
                ];
            }

            return [
                'success' => false,
                'status' => 'IN_PROCESS',
                'portal_status' => 'Delivered (PDF Not Available)',
                'message' => "Download request returned HTTP $cDl or non-PDF binary."
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'ServiceOnline tracking exception: ' . $e->getMessage()
            ];
        } finally {
            if (file_exists($cookieJar)) {
                @unlink($cookieJar);
            }
        }
    }

    /**
     * Parse HTML tracking table rows from ServicePlus citizenServiceTrackList.do
     */
    public static function parseTrackingTable(string $html): array
    {
        $rows = [];
        if (!preg_match('/<table[^>]*>(?:(?!<\/table>).)*?Task Name.*?<\/table>/si', $html, $tableMatch)) {
            return $rows;
        }

        preg_match_all('/<tr[^>]*>(.*?)<\/tr>/si', $tableMatch[0], $trMatches);

        foreach ($trMatches[1] as $tr) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/si', $tr, $tdMatches);
            if (count($tdMatches[1]) >= 5) {
                $sNo = trim(strip_tags($tdMatches[1][0]));
                $taskName = trim(strip_tags($tdMatches[1][1]));
                $formDetail = trim(strip_tags($tdMatches[1][2]));
                $issuedDocRaw = $tdMatches[1][3];
                $issuedDocText = trim(strip_tags($issuedDocRaw));
                $status = trim(strip_tags($tdMatches[1][4]));
                $remarksRaw = $tdMatches[1][5] ?? '';
                $remarks = trim(strip_tags($remarksRaw));
                if (preg_match('/<input[^>]*value=["\']([^"\']+)["\']/i', $remarksRaw, $valM)) {
                    $remarks = trim(html_entity_decode($valM[1], ENT_QUOTES, 'UTF-8'));
                } elseif (preg_match('/(?:title|onclick|data-original-title|data-content)=["\']([^"\']+)["\']/i', $remarksRaw, $remM)) {
                    $remarksAttr = trim(strip_tags(html_entity_decode($remM[1], ENT_QUOTES, 'UTF-8')));
                    if (!empty($remarksAttr) && !in_array(strtolower($remarksAttr), ['view', 'click here', 'javascript:;'])) {
                        $remarks = $remarksAttr;
                    }
                }

                $docLink = null;
                if (preg_match("/showDocument\('([^']+)','([^']+)','([^']+)','([^']+)','([0-9]+)','([^']+)'\)/i", $issuedDocRaw, $m)) {
                    $docLink = [
                        'applID' => $m[1],
                        'spdiCurrentProcId' => $m[2],
                        'applicationCertId' => $m[3],
                        'token' => $m[6],
                        'type' => $m[5],
                        'title' => $issuedDocText,
                    ];
                }

                $numKey = is_numeric($sNo) ? (int)$sNo : count($rows) + 1;
                $rows[$numKey] = [
                    's_no' => $sNo,
                    'task_name' => $taskName,
                    'form_detail' => $formDetail,
                    'issued_doc' => $issuedDocText,
                    'issued_doc_link' => $docLink,
                    'status' => $status,
                    'remarks' => $remarks,
                ];
            }
        }

        return $rows;
    }

    /**
     * Evaluate workflow stages according to Bihar RTPS ServicePlus business rules:
     * - Row 3 (Field Verification): If 'Under Process' -> 'Pending'. If other -> exact text (e.g. 'Forwarded to CO').
     * - Row 4 (Delivery of Application): If 'Under Process' -> 'Sign Pending (RO/CO Sign Baki Hai)'.
     * - Row 4: If 'Delivered' / 'Completed' -> Only attach if real Certificate PDF link is present; otherwise show status.
     */
    /**
     * Evaluate workflow stages according to Bihar RTPS ServicePlus business rules:
     * - Parses entire workflow table in chronological sequence.
     * - Intermediate Step 1 (Application Submission) is always 'Completed'; never treated as overall approval!
     * - Task name containing 'Rejection-Approval' is NOT a rejection unless status column is 'Rejected'.
     * - Newer approval/reopening supersedes older historical rejection.
     * - If rejected: extracts rejection reason without inventing text ('Official portal par rejected; reason abhi load nahi hua' if missing).
     * - Keeps field-verification remarks separate from final-decision remarks.
     * - Prevents attaching Acknowledgment, Application Form, or Print Form Details as certificate.
     */
    public static function evaluateRtpsStatus(array $parsedRows): array
    {
        if (empty($parsedRows)) {
            return [
                'action' => 'SHOW_STATUS',
                'status' => 'IN_PROCESS',
                'portal_status' => 'Under Process',
                'message' => 'Status details not yet loaded from portal.',
                'cert_doc' => null
            ];
        }

        // Sort rows by s_no numeric ascending
        ksort($parsedRows);

        // Collect all task remarks
        $allTaskRemarks = [];
        $fieldVerificationRemarks = '';
        foreach ($parsedRows as $r) {
            $tName = trim((string)($r['task_name'] ?? ''));
            $rem = trim((string)($r['remarks'] ?? ''));
            if (!empty($rem) && !in_array(strtolower($rem), ['view', 'click here', 'na', 'n/a', '-', 'null'], true)) {
                $allTaskRemarks[$tName] = $rem;
                if (stripos($tName, 'field') !== false || stripos($tName, 'verification') !== false || stripos($tName, 'inquiry') !== false) {
                    $fieldVerificationRemarks = $rem;
                }
            }
        }

        // 1. Identify decisions chronologically
        // A row is rejected ONLY if its status column contains 'Rejected' (case-insensitive)
        // Task name having 'Rejection' (e.g. 'Rejection-Approval') is NEVER a rejection by itself!
        $hasRejection = false;
        $rejectedRow = null;
        $rejectedRowIndex = 0;
        $latestDecisiveRow = null;
        $latestDecisiveIndex = 0;

        foreach ($parsedRows as $k => $r) {
            $statusStr = trim((string)($r['status'] ?? ''));
            $isRowRejected = (stripos($statusStr, 'Rejected') !== false);

            if ($isRowRejected) {
                $hasRejection = true;
                $rejectedRow = $r;
                $rejectedRowIndex = is_numeric($r['s_no'] ?? '') ? (int)$r['s_no'] : (int)$k;
                $latestDecisiveRow = $r;
                $latestDecisiveIndex = $rejectedRowIndex;
            } elseif (!empty($statusStr) && !in_array(strtolower($statusStr), ['na', 'n/a', '-'], true)) {
                // If this is a later step with decisive active status
                $rowIdx = is_numeric($r['s_no'] ?? '') ? (int)$r['s_no'] : (int)$k;
                if ($rowIdx > 1) { // Ignore row 1 (Submission Completed) for later decisions
                    $latestDecisiveRow = $r;
                    $latestDecisiveIndex = $rowIdx;
                }
            }
        }

        // Check if there was a historical rejection that was superseded by a later active/completed step
        if ($hasRejection && $latestDecisiveRow !== null && $latestDecisiveIndex > $rejectedRowIndex) {
            $latestStatus = trim((string)($latestDecisiveRow['status'] ?? ''));
            // If the latest decisive step is Completed or Delivered or Forwarded, the rejection was superseded!
            if (stripos($latestStatus, 'Rejected') === false && (stripos($latestStatus, 'Completed') !== false || stripos($latestStatus, 'Delivered') !== false || stripos($latestStatus, 'Forwarded') !== false)) {
                // Rejection was reopened or appealed successfully; do NOT reject based on old row!
                $hasRejection = false;
                $rejectedRow = null;
            }
        }

        // If authoritative current status is Rejected
        if ($hasRejection && $rejectedRow !== null) {
            $rejStep = is_numeric($rejectedRow['s_no'] ?? '') ? (int)$rejectedRow['s_no'] : 3;
            $rejReason = '';

            $rawRemarks = trim((string)($rejectedRow['remarks'] ?? ''));
            if (!empty($rawRemarks) && !in_array(strtolower($rawRemarks), ['view', 'click here', 'na', 'n/a', '-', 'null'], true)) {
                $rejReason = $rawRemarks;
            }

            // If rejected row remark is empty, check if field inquiry had remarks
            if (empty($rejReason) && !empty($fieldVerificationRemarks)) {
                $rejReason = $fieldVerificationRemarks;
            }

            // If still empty: STRICT RULE - DO NOT INVENT A REASON!
            if (empty($rejReason)) {
                $rejReason = 'Official portal par rejected; reason abhi load nahi hua';
            }

            $rejTask = !empty($rejectedRow['task_name']) ? trim($rejectedRow['task_name']) : 'Field Verification';

            return [
                'action' => 'REJECT',
                'status' => 'REJECTED',
                'portal_status' => 'Rejected',
                'rejected_step' => $rejStep,
                'rejection_reason' => $rejReason,
                'rejected_task' => $rejTask,
                'field_remarks' => $fieldVerificationRemarks,
                'task_remarks' => $allTaskRemarks,
                'message' => $rejReason,
                'cert_doc' => null,
            ];
        }

        // 2. Identify Step 3 (Verification) and Step 4 (Delivery)
        $row3 = $parsedRows[3] ?? null;
        $row4 = $parsedRows[4] ?? null;

        if (!$row3 || !$row4) {
            foreach ($parsedRows as $r) {
                $task = strtolower((string)($r['task_name'] ?? ''));
                if (str_contains($task, 'verification') || str_contains($task, 'inquiry')) {
                    $row3 = $row3 ?: $r;
                }
                if (str_contains($task, 'delivery') || str_contains($task, 'approval') || str_contains($task, 'issuance')) {
                    $row4 = $row4 ?: $r;
                }
            }
        }

        $row3Status = trim((string)($row3['status'] ?? ''));
        $row4Status = trim((string)($row4['status'] ?? ''));

        // Check Step 4 (Delivery / Final Approval)
        if ($row4 && (stripos($row4Status, 'Delivered') !== false || stripos($row4Status, 'Completed') !== false)) {
            $doc = $row4['issued_doc_link'] ?? null;
            $docTitle = strtolower((string)($row4['issued_doc'] ?? ''));

            // Never attach acknowledgment, print form details, or application form as certificate!
            $isInvalidDoc = (
                str_contains($docTitle, 'acknowledgment') ||
                str_contains($docTitle, 'acknowledgement') ||
                str_contains($docTitle, 'receipt') ||
                str_contains($docTitle, 'print form') ||
                str_contains($docTitle, 'form details') ||
                str_contains($docTitle, 'application form')
            );

            if ($doc && !$isInvalidDoc) {
                return [
                    'action' => 'DOWNLOAD_CERTIFICATE',
                    'status' => 'DELIVERED',
                    'portal_status' => 'Delivered',
                    'message' => 'Official certificate generated and ready for download.',
                    'cert_doc' => $doc,
                    'task_remarks' => $allTaskRemarks,
                    'field_remarks' => $fieldVerificationRemarks
                ];
            }

            return [
                'action' => 'SHOW_STATUS',
                'status' => 'IN_PROCESS',
                'portal_status' => 'Delivered (PDF Not Available)',
                'message' => 'Status is Delivered/Completed on portal, but certificate PDF is not yet available.',
                'cert_doc' => null,
                'task_remarks' => $allTaskRemarks,
                'field_remarks' => $fieldVerificationRemarks
            ];
        }

        // Check Step 3 (Field Verification stage)
        if ($row3 && !in_array(strtolower($row3Status), ['completed', 'delivered'], true)) {
            if (stripos($row3Status, 'under process') !== false) {
                return [
                    'action' => 'SHOW_STATUS',
                    'status' => 'IN_PROCESS',
                    'portal_status' => 'Pending',
                    'message' => 'Field Verification: Under Process (Pending).',
                    'cert_doc' => null,
                    'task_remarks' => $allTaskRemarks,
                    'field_remarks' => $fieldVerificationRemarks
                ];
            } else {
                return [
                    'action' => 'SHOW_STATUS',
                    'status' => 'IN_PROCESS',
                    'portal_status' => $row3Status ?: 'Field Verification',
                    'message' => "Field Verification: {$row3Status}.",
                    'cert_doc' => null,
                    'task_remarks' => $allTaskRemarks,
                    'field_remarks' => $fieldVerificationRemarks
                ];
            }
        }

        // Step 3 is completed, check Step 4
        if ($row4 && stripos($row4Status, 'under process') !== false) {
            return [
                'action' => 'SHOW_STATUS',
                'status' => 'IN_PROCESS',
                'portal_status' => 'Sign Pending (RO/CO Sign Baki Hai)',
                'message' => 'Delivery of Application: Under Process (Digital Signature Pending).',
                'cert_doc' => null,
                'task_remarks' => $allTaskRemarks,
                'field_remarks' => $fieldVerificationRemarks
            ];
        }

        // Default status
        $finalStatus = !empty($row4Status) ? $row4Status : (!empty($row3Status) ? $row3Status : 'Under Process');
        return [
            'action' => 'SHOW_STATUS',
            'status' => 'IN_PROCESS',
            'portal_status' => $finalStatus,
            'message' => "Live Portal Status: {$finalStatus}.",
            'cert_doc' => null,
            'task_remarks' => $allTaskRemarks,
            'field_remarks' => $fieldVerificationRemarks
        ];
    }

    /**
     * Connects to Bihar RTPS portal session, fetches form token,
     * submits application reference & applicant name, and returns PDF binary if ready.
     * First checks live same-day tracking on serviceonline.bihar.gov.in,
     * and falls back to swcs.bihar.gov.in report download.
     */
    public static function fetchCertificateFromPortal(string $applicationNumber, string $applicantName, string $serviceType = 'RTPS', array $candidateDates = [], string $fatherName = '', string $motherName = '', array $customParams = []): array {
        $appNum = trim($applicationNumber);
        $cleanName = trim(preg_replace('/\s+/', ' ', $applicantName));

        if (empty($appNum) || empty($cleanName)) {
            return [
                'success' => false,
                'message' => 'Missing Application Number or Applicant Name for portal check.'
            ];
        }

        $cleanNameNormalized = trim(preg_replace('/^(Mr\.?|Mrs\.?|Ms\.?|Shri\.?|Smt\.?)\s+/i', '', $cleanName));

        // Name casing variants - Bihar portal requires strict casing match
        $nameVariants = array_unique(array_filter([
            ucwords(strtolower($cleanNameNormalized)), // Title Case
            $cleanNameNormalized,                      // Raw normalized
            $cleanName,                                // Raw string
            strtoupper($cleanNameNormalized)           // UPPERCASE
        ]));

        $candidateServices = ['RTPS', 'OTHER'];
        $incoming = strtoupper(trim($serviceType));
        if ($incoming && !in_array($incoming, $candidateServices)) {
            array_unshift($candidateServices, $incoming);
        }

        // 1. FAST-PATH: Direct instant download from swcs.bihar.gov.in (takes ~1.5s, no submission date required)
        $swcsRes = self::downloadFromSwcsDirect($appNum, $nameVariants, $candidateServices);
        if (!empty($swcsRes['success']) && !empty($swcsRes['pdf'])) {
            return $swcsRes;
        }

        // 2. LIVE TRACKING: Check serviceonline.bihar.gov.in for live processing status / delivered certificate
        // Overcomes the 24-hour sync delay between ServicePlus and swcs.bihar.gov.in
        $liveRes = self::fetchLiveCertificateFromServiceOnline(
            $appNum,
            $cleanName,
            $candidateDates,
            $fatherName,
            $motherName,
            $customParams
        );

        if (!empty($liveRes['success']) && !empty($liveRes['pdf'])) {
            return $liveRes;
        }

        if (!empty($liveRes['status']) && in_array($liveRes['status'], ['IN_PROCESS', 'REJECTED'])) {
            return $liveRes;
        }

        // 3. Fallback: If SWCS portal confirmed the application is genuine and pending at RO/CO office
        if (!empty($swcsRes['is_pending'])) {
            return [
                'success' => false,
                'status' => 'IN_PROCESS',
                'portal_status' => 'Under Process (Govt Office)',
                'message' => 'Application verified on RTPS portal — Certificate is currently under process at RO/CO office (आवेदन ब्लॉक स्तर पर प्रक्रियाधीन है).'
            ];
        }

        return [
            'success' => false,
            'message' => $liveRes['message'] ?? 'Certificate not yet generated or pending on RTPS portal. Next check scheduled.'
        ];
    }

    /**
     * Direct download via SWCS portal (swcs.bihar.gov.in/RtpsReportView/certificate_download.jsp)
     * Extremely fast (1-2s), does not require citizen submission date.
     */
    public static function downloadFromSwcsDirect(string $appNum, array $nameVariants, array $candidateServices): array
    {
        $cookieJar = tempnam(sys_get_temp_dir(), 'rtps_swcs_');
        try {
            $ch1 = curl_init(self::PORTAL_URL);
            curl_setopt($ch1, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch1, CURLOPT_COOKIEJAR, $cookieJar);
            curl_setopt($ch1, CURLOPT_COOKIEFILE, $cookieJar);
            curl_setopt($ch1, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch1, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch1, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36');
            $html = curl_exec($ch1);
            $initHttpCode = curl_getinfo($ch1, CURLINFO_HTTP_CODE);
            curl_close($ch1);

            if ($initHttpCode !== 200 || empty($html)) {
                return ['success' => false, 'message' => "SWCS portal unreachable (HTTP {$initHttpCode})"];
            }

            $actionUrl = self::PORTAL_DOWNLOAD_ACTION;
            if (preg_match('/action=["\']([^"\']*certificateDownload\.do[^"\']*)["\']/i', $html, $actMatch)) {
                $rawAction = html_entity_decode($actMatch[1]);
                if (strncmp($rawAction, 'http', 4) === 0) {
                    $actionUrl = $rawAction;
                } elseif (str_starts_with($rawAction, '/')) {
                    $actionUrl = 'https://swcs.bihar.gov.in' . $rawAction;
                } else {
                    $actionUrl = 'https://swcs.bihar.gov.in/RtpsReportView/' . ltrim($rawAction, '/');
                }
            }

            $isPendingOnPortal = false;
            foreach ($candidateServices as $svc) {
                foreach ($nameVariants as $testName) {
                    $postFields = http_build_query([
                        'serviceType' => $svc,
                        'appl_ref_no' => $appNum,
                        'applicant_name_en' => $testName,
                    ]);

                    $ch2 = curl_init($actionUrl);
                    curl_setopt($ch2, CURLOPT_POST, true);
                    curl_setopt($ch2, CURLOPT_POSTFIELDS, $postFields);
                    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch2, CURLOPT_COOKIEJAR, $cookieJar);
                    curl_setopt($ch2, CURLOPT_COOKIEFILE, $cookieJar);
                    curl_setopt($ch2, CURLOPT_SSL_VERIFYPEER, false);
                    curl_setopt($ch2, CURLOPT_TIMEOUT, 20);
                    curl_setopt($ch2, CURLOPT_REFERER, self::PORTAL_URL);
                    curl_setopt($ch2, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36');
                    $respBody = curl_exec($ch2);
                    $respHttpCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
                    curl_close($ch2);

                    if ($respHttpCode === 200 && !empty($respBody)) {
                        if (strncmp($respBody, '%PDF-', 5) === 0) {
                            return [
                                'success' => true,
                                'pdf' => $respBody,
                                'matched_service' => $svc,
                                'matched_name' => $testName,
                                'source' => 'SWCS'
                            ];
                        }
                        if (stripos($respBody, 'Certificate not available due to pending') !== false) {
                            $isPendingOnPortal = true;
                        }
                    }
                }
            }

            if ($isPendingOnPortal) {
                return [
                    'success' => false,
                    'is_pending' => true,
                    'status' => 'IN_PROCESS',
                    'portal_status' => 'Under Process (Govt Office)',
                    'message' => 'Application verified on RTPS portal — Certificate is currently under process at RO/CO office (आवेदन ब्लॉक स्तर पर प्रक्रियाधीन है).'
                ];
            }

            return ['success' => false, 'message' => 'No certificate PDF returned from SWCS'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'SWCS communication exception: ' . $e->getMessage()];
        } finally {
            if (file_exists($cookieJar)) {
                @unlink($cookieJar);
            }
        }
    }

    /**
     * Perform an immediate portal check for a single application and attach if ready
     */
    public static function checkAndProcessApplication(int $appId, array $options = []): array
    {
        $db = Database::getConnection();

        $stmt = $db->prepare("
            SELECT id, app_ref, application_code, applicant_identifier, applicant_name, status, result_file, created_at
            FROM applications
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$appId]);
        $app = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            return ['success' => false, 'message' => "Application ID {$appId} not found."];
        }

        if (!empty($app['result_file']) && $app['status'] === 'COMPLETED') {
            return ['success' => true, 'already_completed' => true, 'result_file' => $app['result_file']];
        }

        $appNum = trim((string)$app['applicant_identifier']);
        $applicantName = trim((string)$app['applicant_name']);
        $detectedCode = self::detectApplicationCode((string)$app['application_code'], $appNum);
        $serviceType = self::resolveServiceType($detectedCode, $appNum);

        // Auto-heal application code in applications table if needed
        if ((empty($app['application_code']) || $app['application_code'] === 'OTHER') && !empty($detectedCode) && $detectedCode !== 'OTHER') {
            $db->prepare("UPDATE applications SET application_code = ? WHERE id = ?")->execute([$detectedCode, $appId]);
        }

        // Atomic per-application lock to prevent duplicate concurrent checks
        // Also auto-recovers stale CHECKING states (> 10 minutes old)
        $lockStmt = $db->prepare("
            UPDATE rtps_certificate_queue
            SET status = 'CHECKING',
                application_code = ?,
                service_type = ?,
                updated_at = NOW()
            WHERE application_id = ?
              AND (status != 'CHECKING' OR updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE))
        ");
        $lockStmt->execute([$detectedCode, $serviceType, $appId]);

        if (empty($options['force']) && $lockStmt->rowCount() === 0) {
            $chkLock = $db->prepare("SELECT status, updated_at FROM rtps_certificate_queue WHERE application_id = ?");
            $chkLock->execute([$appId]);
            $qLock = $chkLock->fetch(PDO::FETCH_ASSOC);
            if ($qLock && $qLock['status'] === 'CHECKING') {
                return ['success' => false, 'message' => 'Application check is already in progress. Please wait a moment.'];
            }
        }

        // Delegate Bihar SmartPDS Ration Card (RC2026...) applications to SmartPdsService
        if ($serviceType === 'SMARTPDS' || SmartPdsService::isRationCardApplication($appNum, $detectedCode)) {
            return SmartPdsService::checkAndSyncApplication($appId, $options);
        }

        // Collect candidate dates and applicant details
        $candidateDates = [];
        if (!empty($app['created_at'])) {
            $candidateDates[] = date('d/m/Y', strtotime((string)$app['created_at']));
        }
        $candidateDates[] = date('d/m/Y');
        $candidateDates[] = date('d/m/Y', strtotime('-1 day'));

        $fatherName = '';
        $motherName = '';
        try {
            $fStmt = $db->prepare("SELECT field_name, field_value FROM application_field_values WHERE application_id = ?");
            $fStmt->execute([$appId]);
            while ($fRow = $fStmt->fetch(PDO::FETCH_ASSOC)) {
                $fName = strtolower(trim((string)$fRow['field_name']));
                $fVal = trim((string)$fRow['field_value']);
                if (str_contains($fName, 'father')) $fatherName = $fVal;
                if (str_contains($fName, 'mother')) $motherName = $fVal;
                if (str_contains($fName, 'date') && !empty($fVal)) $candidateDates[] = $fVal;
            }
        } catch (\Throwable $e) {}

        $fetchRes = self::fetchCertificateFromPortal($appNum, $applicantName, $serviceType, $candidateDates, $fatherName, $motherName, $options);

        if (!empty($fetchRes['success']) && !empty($fetchRes['pdf'])) {
            // Update queue with matched service if different
            if (!empty($fetchRes['matched_service'])) {
                $db->prepare("UPDATE rtps_certificate_queue SET service_type = ? WHERE application_id = ?")
                   ->execute([$fetchRes['matched_service'], $appId]);
            }

            if (!empty($fetchRes['matched_date'])) {
                try {
                    $chkField = $db->prepare("SELECT id FROM application_field_values WHERE application_id = ? AND field_name = 'submission_date'");
                    $chkField->execute([$appId]);
                    $fId = $chkField->fetchColumn();
                    if ($fId) {
                        $db->prepare("UPDATE application_field_values SET field_value = ? WHERE id = ?")->execute([$fetchRes['matched_date'], $fId]);
                    } else {
                        $db->prepare("INSERT INTO application_field_values (application_id, field_name, field_value, created_at) VALUES (?, 'submission_date', ?, NOW())")->execute([$appId, $fetchRes['matched_date']]);
                    }
                } catch (\Throwable $e) {}
            }

            // Attach genuine PDF and transition status to COMPLETED
            $attachRes = self::attachCertificatePdf($appId, $fetchRes['pdf'], null, null, 'SYSTEM');
            return [
                'success' => true,
                'status' => 'ATTACHED',
                'app_id' => $appId,
                'result_file' => $attachRes['result_file'],
                'message' => 'Official certificate PDF downloaded and attached automatically in background.'
            ];
        }

        // Live Portal Status returned (Pending, Forwarded to CO, Sign Pending, Rejected, etc.)
        $portalStatus = $fetchRes['portal_status'] ?? null;
        $reason = $fetchRes['message'] ?? 'Certificate not yet generated on portal';

        if (!empty($fetchRes['status']) && $fetchRes['status'] === 'REJECTED') {
            $rejReason = !empty($fetchRes['rejection_reason'])
                ? $fetchRes['rejection_reason']
                : 'Official portal par rejected; reason abhi load nahi hua';

            // Conflict Protection:
            // If local record already has an attached certificate PDF verified on disk or status is COMPLETED,
            // DO NOT delete the certificate file or blindly overwrite status! Flag for Admin Review.
            $hasLocalCertificate = (
                !empty($app['result_file']) &&
                file_exists(dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($app['result_file'], '/\\')) &&
                filesize(dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($app['result_file'], '/\\')) >= 1000
            );

            if ($hasLocalCertificate || $app['status'] === 'COMPLETED') {
                $conflictMsg = 'CONFLICT DETECTED: Local certificate exists on disk (' . ($app['result_file'] ?? '') . '), but official portal returned Rejected. Flagged for Admin Review.';

                $db->prepare("
                    UPDATE rtps_certificate_queue
                    SET last_status_message = ?,
                        updated_at = NOW()
                    WHERE application_id = ?
                ")->execute([$conflictMsg, $appId]);

                $db->prepare("
                    UPDATE applications
                    SET admin_remarks = CONCAT(IFNULL(admin_remarks, ''), '\n[PORTAL CONFLICT REVIEW REQUIRED]: Official portal reports Rejected (' , ?, ') but certificate is already attached.')
                    WHERE id = ?
                ")->execute([$rejReason, $appId]);

                AuditService::log('RTPS_STATUS_CONFLICT_REVIEW_REQUIRED', 'APPLICATION', (string)$appId, [
                    'reason' => $conflictMsg,
                    'portal_rejection_reason' => $rejReason,
                    'local_file' => $app['result_file'] ?? ''
                ]);

                return [
                    'success' => false,
                    'conflict' => true,
                    'status' => $app['status'],
                    'portal_status' => 'Rejected (Conflict Review)',
                    'rejection_reason' => $rejReason,
                    'app_id' => $appId,
                    'message' => $conflictMsg
                ];
            }

            // Normal rejection: Local certificate does not exist, portal returned Rejected.
            // Transition status through ApplicationService::updateStatus for atomic idempotent wallet refund.
            $actorUserId = $options['actor_user_id'] ?? 1;
            $actorRole = $options['actor_role'] ?? 'SYSTEM';
            $actorName = $options['actor_name'] ?? 'System Operator';

            ApplicationService::updateStatus(
                $appId,
                'REJECTED',
                (int)$actorUserId,
                (string)$actorRole,
                (string)$actorName,
                $rejReason,
                $rejReason,
                'Official Portal: ' . $rejReason
            );

            $db->prepare("
                UPDATE rtps_certificate_queue
                SET status = 'FAILED',
                    last_checked_at = NOW(),
                    last_status_message = ?,
                    updated_at = NOW()
                WHERE application_id = ?
            ")->execute(['Rejected on portal: ' . $rejReason, $appId]);

            return [
                'success' => false,
                'status' => 'REJECTED',
                'portal_status' => 'Rejected',
                'rejected_step' => $fetchRes['rejected_step'] ?? 3,
                'rejection_reason' => $rejReason,
                'field_remarks' => $fetchRes['field_remarks'] ?? '',
                'task_remarks' => $fetchRes['task_remarks'] ?? [],
                'app_id' => $appId,
                'message' => $rejReason
            ];
        }

        // Not ready yet: mark unavailable and reschedule for next check
        self::markCertificateUnavailable($appId, $reason, null, null, $portalStatus);
        return [
            'success' => false,
            'status' => 'IN_PROCESS',
            'portal_status' => $portalStatus ?: 'Under Process',
            'app_id' => $appId,
            'message' => $reason
        ];
    }

    /**
     * Attach downloaded certificate PDF to application and mark it APPROVED/COMPLETED
     */
    public static function attachCertificatePdf(
        int $appId,
        string $filePathOrBinary,
        ?string $originalFileName = null,
        ?int $actorUserId = null,
        ?string $actorRole = 'SYSTEM'
    ): array {
        // 1. Determine whether $filePathOrBinary is raw binary string, URL, or existing file path
        $binary = null;
        if (strncmp($filePathOrBinary, '%PDF-', 5) === 0) {
            $binary = $filePathOrBinary;
        } elseif (preg_match('/^https?:\/\//i', trim($filePathOrBinary))) {
            $ch = curl_init(trim($filePathOrBinary));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            $binary = curl_exec($ch);
            curl_close($ch);
        } elseif (strlen($filePathOrBinary) < 1000 && @file_exists($filePathOrBinary) && @is_file($filePathOrBinary)) {
            $binary = file_get_contents($filePathOrBinary);
        } else {
            $binary = $filePathOrBinary;
        }

        if (empty($binary) || strlen($binary) < 64) {
            throw new Exception("Invalid or empty certificate file content.");
        }

        // 2. Validate PDF signature (%PDF-)
        if (strncmp($binary, '%PDF-', 5) !== 0) {
            throw new Exception("Validation failed: The attached document is not a valid PDF file. Header '%PDF-' not detected.");
        }

        $db = Database::getConnection();

        $appStmt = $db->prepare("
            SELECT id, app_ref, status, applicant_identifier, applicant_name
            FROM applications
            WHERE id = ?
            LIMIT 1
        ");
        $appStmt->execute([$appId]);
        $app = $appStmt->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            throw new Exception("Application ID {$appId} not found.");
        }

        // 3. Save PDF securely into a healthy, writable upload directory
        $cleanRef = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)($app['applicant_identifier'] ?: $app['app_ref']));
        $safeFileName = 'rtps_cert_' . $appId . '_' . $cleanRef . '_' . date('Ymd_His') . '.pdf';
        $baseUploads = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads';

        $candidateSubfolders = [
            ['sub' => 'documents/rtps_results', 'web' => '/uploads/documents/rtps_results/'],
            ['sub' => 'documents', 'web' => '/uploads/documents/'],
            ['sub' => 'rtps_results', 'web' => '/uploads/rtps_results/'],
            ['sub' => 'results', 'web' => '/uploads/results/'],
        ];

        $targetDir = null;
        $webDirPrefix = null;

        foreach ($candidateSubfolders as $cand) {
            $dir = $baseUploads . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cand['sub']);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            if (is_dir($dir)) {
                $probe = $dir . DIRECTORY_SEPARATOR . '.probe_' . uniqid() . '.tmp';
                $testFp = @fopen($probe, 'wb');
                if ($testFp) {
                    fclose($testFp);
                    @unlink($probe);
                    $targetDir = $dir;
                    $webDirPrefix = $cand['web'];
                    break;
                }
            }
        }

        if (!$targetDir) {
            throw new Exception("Unable to find a writable uploads directory on drive.");
        }

        $destPath = $targetDir . DIRECTORY_SEPARATOR . $safeFileName;
        $webPath = rtrim($webDirPrefix, '/') . '/' . $safeFileName;

        // Write in 8KB binary chunks to support USB external drives and avoid Windows errno=22 (EINVAL) >64KB buffer limit
        $fp = @fopen($destPath, 'wb');
        if (!$fp) {
            throw new Exception("Unable to open {$destPath} for writing.");
        }
        $totalBytes = strlen($binary);
        $offset = 0;
        while ($offset < $totalBytes) {
            $chunk = substr($binary, $offset, 8192);
            $w = fwrite($fp, $chunk);
            if ($w === false || $w === 0) {
                break;
            }
            $offset += $w;
        }
        fflush($fp);
        fclose($fp);
        clearstatcache(true, $destPath);

        if ($offset !== $totalBytes || !file_exists($destPath) || filesize($destPath) < 64) {
            throw new Exception("Failed to write certificate PDF to disk at {$destPath}.");
        }

        // 4. Update application status to APPROVED or COMPLETED
        // If current status is IN_PROCESS or PENDING or UNDER_REVIEW, transition to COMPLETED
        $currentStatus = $app['status'];
        if ($currentStatus !== 'COMPLETED') {
            $effectiveActorId = $actorUserId ?: 1;
            $effectiveRole = $actorRole ?: 'SYSTEM';
            $actorName = 'System Operator';
            if ($actorUserId) {
                $uStmt = $db->prepare("SELECT name FROM users WHERE id = ?");
                $uStmt->execute([$actorUserId]);
                $actorName = (string)($uStmt->fetchColumn() ?: 'Operator #' . $actorUserId);
            }

            ApplicationService::updateStatus(
                $appId,
                'COMPLETED',
                $effectiveActorId,
                $effectiveRole,
                $actorName,
                'RTPS Certificate successfully downloaded and verified from official portal.',
                null,
                'Certificate attached from RTPS portal',
                $webPath
            );
        } else {
            // If already COMPLETED, simply ensure result_file points to the certificate
            $upd = $db->prepare("UPDATE applications SET result_file = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$webPath, $appId]);
        }

        // 5. Update rtps_certificate_queue
        $qUpd = $db->prepare("
            UPDATE rtps_certificate_queue
            SET status = 'ATTACHED',
                certificate_file = ?,
                last_checked_at = NOW(),
                last_status_message = 'Certificate PDF downloaded, verified, and attached successfully. Application completed.',
                updated_at = NOW()
            WHERE application_id = ?
        ");
        $qUpd->execute([$webPath, $appId]);

        AuditService::log('RTPS_CERTIFICATE_ATTACHED', 'APPLICATION', (string)$appId, [
            'file_path' => $webPath,
            'file_size' => strlen($binary),
            'attached_by' => $actorUserId,
            'attached_by_role' => $actorRole
        ], $actorUserId, $actorRole);

        return [
            'success' => true,
            'app_id' => $appId,
            'result_file' => $webPath,
            'status' => 'COMPLETED',
            'message' => 'Certificate PDF attached and application completed successfully.'
        ];
    }

    /**
     * Mark certificate as unavailable on the portal (e.g. still under process).
     * Keeps application IN_PROCESS and schedules next check in 5 hours (or custom time).
     */
    public static function markCertificateUnavailable(
        int $appId,
        string $reason = 'Certificate not generated yet on RTPS portal',
        ?int $actorUserId = null,
        ?string $customNextCheckAt = null,
        ?string $portalStatus = null
    ): void {
        $db = Database::getConnection();
        $nextCheckAt = $customNextCheckAt ?: self::calculateNextCheckTime(4);

        $upd = $db->prepare("
            UPDATE rtps_certificate_queue
            SET status = 'UNAVAILABLE',
                check_count = check_count + 1,
                last_checked_at = NOW(),
                next_check_at = ?,
                last_status_message = ?,
                updated_at = NOW()
            WHERE application_id = ?
        ");
        $upd->execute([$nextCheckAt, $reason, $appId]);

        // Ensure application stays IN_PROCESS and record live portal remarks
        if (!empty($portalStatus)) {
            $db->prepare("
                UPDATE applications
                SET status = 'IN_PROCESS',
                    admin_remarks = ?,
                    remarks = ?,
                    updated_at = NOW()
                WHERE id = ?
            ")->execute([$portalStatus, $reason, $appId]);
        } else {
            $db->prepare("
                UPDATE applications
                SET status = 'IN_PROCESS',
                    updated_at = NOW()
                WHERE id = ? AND status = 'PENDING'
            ")->execute([$appId]);
        }

        AuditService::log('RTPS_CERTIFICATE_CHECK_UNAVAILABLE', 'APPLICATION', (string)$appId, [
            'reason' => $reason,
            'next_check_at' => $nextCheckAt,
            'actor_user_id' => $actorUserId
        ], $actorUserId, 'SYSTEM');
    }

    /**
     * Mark a portal communication or network error.
     * Keeps application IN_PROCESS and schedules retry in 5 hours (or custom time).
     */
    public static function markPortalError(
        int $appId,
        string $errorMessage,
        ?int $actorUserId = null,
        ?string $customNextCheckAt = null
    ): void {
        $db = Database::getConnection();
        $nextCheckAt = $customNextCheckAt ?: self::calculateNextCheckTime(4);

        $upd = $db->prepare("
            UPDATE rtps_certificate_queue
            SET status = 'FAILED',
                check_count = check_count + 1,
                last_checked_at = NOW(),
                next_check_at = ?,
                last_status_message = ?,
                updated_at = NOW()
            WHERE application_id = ?
        ");
        $upd->execute([
            $nextCheckAt,
            'Portal Communication Issue: ' . $errorMessage . ' (Application remains In Process; will retry in 4 hours)',
            $appId
        ]);

        AuditService::log('RTPS_PORTAL_CHECK_ERROR', 'APPLICATION', (string)$appId, [
            'error' => $errorMessage,
            'next_check_at' => $nextCheckAt
        ], $actorUserId, 'SYSTEM');
    }

    /**
     * Process scheduled queue checks (Every 4 Hours or 7:00 AM Morning Check)
     */
    public static function processScheduledQueue(int $limit = 50, bool $force = false): array
    {
        $db = Database::getConnection();

        // Auto-enqueue any unqueued SmartPDS (RC2026...) applications so existing records sync automatically
        try {
            $missingRcIds = $db->query("
                SELECT a.id FROM applications a
                LEFT JOIN rtps_certificate_queue q ON q.application_id = a.id
                WHERE q.id IS NULL
                  AND a.status IN ('IN_PROCESS', 'PENDING', 'UNDER_REVIEW')
                  AND a.applicant_identifier REGEXP '^RC[0-9]{8,}'
                LIMIT 25
            ")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($missingRcIds as $mId) {
                self::enqueueApplication((int)$mId);
            }
        } catch (\Throwable $e) {}

        $sql = "
            SELECT q.*, a.status as app_status, a.app_ref, a.result_file, a.created_at as app_created_at,
                   d.name as district_name, b.name as block_name
            FROM rtps_certificate_queue q
            JOIN applications a ON a.id = q.application_id
            LEFT JOIN districts d ON d.id = q.district_id
            LEFT JOIN blocks b ON b.id = q.block_id
            WHERE a.status IN ('IN_PROCESS', 'PENDING', 'UNDER_REVIEW')
              AND q.status != 'ATTACHED'
        ";

        if (!$force) {
            $sql .= " AND q.next_check_at <= NOW()";
        }

        $sql .= " ORDER BY q.next_check_at ASC LIMIT " . (int)$limit;

        $items = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $processed = 0;
        $ready = 0;
        $unavailable = 0;
        $errors = 0;

        foreach ($items as $item) {
            $processed++;
            $appId = (int)$item['application_id'];
            try {
                // Route SmartPDS Ration Card (RC2026...) queue items to br.smartpds.nic.in API
                if (
                    strtoupper((string)$item['service_type']) === 'SMARTPDS'
                    || SmartPdsService::isRationCardApplication((string)$item['application_number'], (string)$item['application_code'])
                ) {
                    $pdsRes = SmartPdsService::checkAndSyncApplication($appId, ['force' => true]);
                    if (!empty($pdsRes['success'])) {
                        if (in_array($pdsRes['status'] ?? '', ['APPROVED', 'REJECTED'], true)) {
                            $ready++;
                        } else {
                            $unavailable++;
                        }
                    } else {
                        self::markPortalError($appId, $pdsRes['message'] ?? 'SmartPDS check error');
                        $errors++;
                    }
                    continue;
                }

                $candidateDates = [];
                if (!empty($item['app_created_at'])) {
                    $candidateDates[] = date('d/m/Y', strtotime((string)$item['app_created_at']));
                }
                $candidateDates[] = date('d/m/Y');
                $candidateDates[] = date('d/m/Y', strtotime('-1 day'));

                $fatherName = '';
                $motherName = '';
                try {
                    $fStmt = $db->prepare("SELECT field_name, field_value FROM application_field_values WHERE application_id = ?");
                    $fStmt->execute([$appId]);
                    while ($fRow = $fStmt->fetch(PDO::FETCH_ASSOC)) {
                        $fName = strtolower(trim((string)$fRow['field_name']));
                        $fVal = trim((string)$fRow['field_value']);
                        if (str_contains($fName, 'father')) $fatherName = $fVal;
                        if (str_contains($fName, 'mother')) $motherName = $fVal;
                        if (str_contains($fName, 'date') && !empty($fVal)) $candidateDates[] = $fVal;
                    }
                } catch (\Throwable $e) {}

                // Fetch certificate from Bihar RTPS official portal (Live ServiceOnline First, SWCS Fallback)
                $fetchRes = self::fetchCertificateFromPortal(
                    (string)$item['application_number'],
                    (string)$item['applicant_name'],
                    (string)$item['service_type'],
                    $candidateDates,
                    $fatherName,
                    $motherName
                );

                if (!empty($fetchRes['success']) && !empty($fetchRes['pdf'])) {
                    self::attachCertificatePdf($appId, $fetchRes['pdf'], null, null, 'SYSTEM');
                    $ready++;
                } else {
                    self::markCertificateUnavailable(
                        $appId,
                        $fetchRes['message'] ?? 'Certificate pending on portal; next check scheduled in 4 hours.'
                    );
                    $unavailable++;
                }
            } catch (\Throwable $e) {
                self::markPortalError($appId, 'Verification error: ' . $e->getMessage());
                $errors++;
            }
        }

        return [
            'total_eligible' => count($items),
            'processed' => $processed,
            'ready' => $ready,
            'unavailable' => $unavailable,
            'errors' => $errors,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
    /**
     * Dispatch an asynchronous non-blocking queue check process in the background.
     * Returns instantly (<5ms) so web requests and page loads are never blocked!
     */
    public static function dispatchAsyncDueCheck(int $limit = 5): void
    {
        $tickFile = sys_get_temp_dir() . '/wb_rtps_auto_tick.time';
        $nowTs = time();

        if (file_exists($tickFile)) {
            $lastRun = (int)@file_get_contents($tickFile);
            if (($nowTs - $lastRun) < 120) {
                // Rate limit background dispatches to once per 2 minutes
                return;
            }
        }

        try {
            $db = Database::getConnection();
            $dueCount = (int)$db->query("
                SELECT COUNT(*) 
                FROM rtps_certificate_queue q
                JOIN applications a ON a.id = q.application_id
                WHERE a.status IN ('IN_PROCESS', 'PENDING', 'UNDER_REVIEW')
                  AND q.status != 'ATTACHED'
                  AND q.next_check_at <= NOW()
            ")->fetchColumn();

            if ($dueCount <= 0) {
                return;
            }

            @file_put_contents($tickFile, (string)$nowTs);

            $cliScript = dirname(dirname(__DIR__)) . '/cli/check_rtps_certificates.php';
            if (file_exists($cliScript)) {
                if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                    pclose(popen('start /B "" php ' . escapeshellarg($cliScript) . ' --limit=' . (int)$limit . ' > NUL 2>&1', 'r'));
                } else {
                    exec('php ' . escapeshellarg($cliScript) . ' --limit=' . (int)$limit . ' > /dev/null 2>&1 &');
                }
            }
        } catch (\Throwable $e) {}
    }

    public static function autoCheckDueQueue(int $limit = 10): ?array
    {
        self::dispatchAsyncDueCheck($limit);
        return null;
    }
    /**
     * Get queue statistics for Admin & Operator Dashboards
     */
    public static function getQueueStats(): array
    {
        $db = Database::getConnection();

        $row = $db->query("
            SELECT
                COUNT(*) as total_queued,
                SUM(CASE WHEN q.status IN ('QUEUED', 'PENDING_CHECK') THEN 1 ELSE 0 END) as pending_check,
                SUM(CASE WHEN q.status = 'CHECKING' THEN 1 ELSE 0 END) as checking,
                SUM(CASE WHEN q.status = 'UNAVAILABLE' THEN 1 ELSE 0 END) as unavailable,
                SUM(CASE WHEN q.status = 'ATTACHED' THEN 1 ELSE 0 END) as attached_completed,
                SUM(CASE WHEN q.status = 'FAILED' THEN 1 ELSE 0 END) as failed_retrying,
                SUM(CASE WHEN q.next_check_at <= NOW() AND q.status != 'ATTACHED' THEN 1 ELSE 0 END) as due_now
            FROM rtps_certificate_queue q
            JOIN applications a ON a.id = q.application_id
        ")->fetch(PDO::FETCH_ASSOC);

        return [
            'total_queued' => (int)($row['total_queued'] ?? 0),
            'pending_check' => (int)($row['pending_check'] ?? 0),
            'checking' => (int)($row['checking'] ?? 0),
            'unavailable' => (int)($row['unavailable'] ?? 0),
            'attached_completed' => (int)($row['attached_completed'] ?? 0),
            'failed_retrying' => (int)($row['failed_retrying'] ?? 0),
            'due_now' => (int)($row['due_now'] ?? 0)
        ];
    }

    /**
     * Get list of queue items with filters and pagination
     */
    public static function getQueueItems(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $db = Database::getConnection();

        $where = ["1=1"];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = "q.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['district_id'])) {
            $where[] = "q.district_id = ?";
            $params[] = (int)$filters['district_id'];
        }

        if (!empty($filters['block_id'])) {
            $where[] = "q.block_id = ?";
            $params[] = (int)$filters['block_id'];
        }

        if (!empty($filters['search'])) {
            $s = '%' . trim($filters['search']) . '%';
            $where[] = "(q.application_number LIKE ? OR q.applicant_name LIKE ? OR a.app_ref LIKE ?)";
            $params[] = $s;
            $params[] = $s;
            $params[] = $s;
        }

        $whereSql = implode(' AND ', $where);

        $cntStmt = $db->prepare("
            SELECT COUNT(*)
            FROM rtps_certificate_queue q
            JOIN applications a ON a.id = q.application_id
            WHERE {$whereSql}
        ");
        $cntStmt->execute($params);
        $total = (int)$cntStmt->fetchColumn();

        $offset = max(0, ($page - 1) * $perPage);

        $stmt = $db->prepare("
            SELECT q.*,
                   a.app_ref, a.status as app_status, a.result_file, a.created_at as app_created_at,
                   d.name as district_name, b.name as block_name,
                   u.name as retailer_name, u.mobile as retailer_mobile
            FROM rtps_certificate_queue q
            JOIN applications a ON a.id = q.application_id
            JOIN users u ON u.id = a.user_id
            LEFT JOIN districts d ON d.id = q.district_id
            LEFT JOIN blocks b ON b.id = q.block_id
            WHERE {$whereSql}
            ORDER BY q.next_check_at ASC, q.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ");
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int)ceil($total / max(1, $perPage))
        ];
    }
}