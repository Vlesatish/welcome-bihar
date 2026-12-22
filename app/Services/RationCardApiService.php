<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Config;
use App\Controllers\RationCardController;
use Exception;
use PDO;

/**
 * Shared Ration Card submission, file handling, Partner API auth, and Webhook service.
 * Used uniformly by both the web form (RationCardController) and Partner REST API.
 */
class RationCardApiService
{
    /**
     * Load Ration Card service settings (`enabled`, `fee`).
     *
     * @param PDO $db Active PDO connection.
     * @return array{enabled: bool, fee: float}
     */
    public static function getSettings(PDO $db): array
    {
        $enabled = true;
        $fee = 0.00;
        try {
            $rows = $db->query("
                SELECT setting_key, setting_value
                FROM settings
                WHERE setting_key IN ('ration_card_enabled', 'ration_card_fee')
            ")->fetchAll(PDO::FETCH_KEY_PAIR);

            if (isset($rows['ration_card_enabled'])) {
                $enabled = ((int)$rows['ration_card_enabled'] === 1);
            }
            if (isset($rows['ration_card_fee']) && is_numeric($rows['ration_card_fee'])) {
                $fee = max(0.00, round((float)$rows['ration_card_fee'], 2));
            }
        } catch (\Throwable $e) {
            error_log('RationCardApiService::getSettings warning: ' . $e->getMessage());
        }

        return ['enabled' => $enabled, 'fee' => $fee];
    }

    /**
     * Build the storage directory path and relative URL prefix for Ration Card uploads.
     *
     * @return array{relDir: string, absDir: string}
     */
    private static function ensureUploadDir(): array
    {
        $relDir = 'uploads/rationcard/' . date('Y/m');
        $absDir = dirname(__DIR__, 2) . '/storage/' . $relDir;
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }
        return ['relDir' => $relDir, 'absDir' => $absDir];
    }

    /**
     * Validate and move a PHP $_FILES upload entry into protected storage.
     *
     * @param array<string, mixed> $fileInfo Entry from $_FILES.
     * @param string $prefix Filename prefix.
     * @param list<string> $allowedExts Allowed lowercase extensions.
     * @param int $maxMb Maximum allowed size in megabytes.
     * @param list<string> $trackedFiles Output list of saved paths for rollback cleanup.
     * @return string|null Relative path (/uploads/...) or null if no file uploaded.
     * @throws Exception On invalid size, extension, or move failure.
     */
    public static function saveSingleUpload(
        array $fileInfo,
        string $prefix,
        array $allowedExts,
        int $maxMb,
        array &$trackedFiles
    ): ?string {
        $err = $fileInfo['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new Exception("File size zyada hai! Kripya {$maxMb} MB se kam size ki file upload karein.");
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new Exception("File upload failed for {$prefix} (code {$err}).");
        }

        $tmpPath = (string)($fileInfo['tmp_name'] ?? '');
        $origName = (string)($fileInfo['name'] ?? '');
        $size = (int)($fileInfo['size'] ?? 0);

        if ($size <= 0 || $size > $maxMb * 1024 * 1024) {
            $mbText = $size > 0 ? number_format($size / (1024 * 1024), 2) . ' MB' : 'empty';
            throw new Exception("File size ({$mbText}) {$maxMb} MB limit se zyada hai! Kripya {$prefix} ka size {$maxMb} MB se kam karke upload karein.");
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            throw new Exception("{$prefix} must be " . strtoupper(implode(', ', $allowedExts)) . '.');
        }

        $dirs = self::ensureUploadDir();
        $fileName = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        $destAbs = $dirs['absDir'] . '/' . $fileName;

        if (!move_uploaded_file($tmpPath, $destAbs)) {
            throw new Exception("Could not save {$prefix} file.");
        }

        $trackedFiles[] = $destAbs;
        return '/' . $dirs['relDir'] . '/' . $fileName;
    }

    /**
     * Decode and persist a Base64 or Data-URI file payload safely into protected storage.
     *
     * @param string $rawInput Raw Base64 string or data:<mime>;base64,... string.
     * @param string $prefix Filename prefix.
     * @param list<string> $allowedExts Allowed lowercase extensions.
     * @param int $maxMb Maximum allowed decoded byte size in MB.
     * @param list<string> $trackedFiles Output list of saved paths for rollback cleanup.
     * @return string|null Relative path (/uploads/...) or null if empty input.
     * @throws Exception On invalid base64, disallowed signature/type, or oversized payload.
     */
    public static function saveBase64Upload(
        string $rawInput,
        string $prefix,
        array $allowedExts,
        int $maxMb,
        array &$trackedFiles
    ): ?string {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            return null;
        }

        $declaredExt = '';
        if (preg_match('#^data:([a-z0-9.+/-]+);base64,(.+)$#is', $trimmed, $m)) {
            $mime = strtolower($m[1]);
            $b64 = $m[2];
            $declaredExt = match ($mime) {
                'application/pdf' => 'pdf',
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/png' => 'png',
                default => '',
            };
        } else {
            $b64 = $trimmed;
        }

        $b64 = preg_replace('/\s+/', '', $b64);
        $decoded = base64_decode((string)$b64, true);
        if ($decoded === false || $decoded === '') {
            throw new Exception("Invalid base64 payload for {$prefix}.");
        }

        $size = strlen($decoded);
        if ($size > $maxMb * 1024 * 1024) {
            $mbText = number_format($size / (1024 * 1024), 2) . ' MB';
            throw new Exception("File size ({$mbText}) {$maxMb} MB limit se zyada hai! Kripya {$prefix} ka size {$maxMb} MB se kam karein.");
        }

        $detectedExt = self::detectBinaryExt($decoded) ?: $declaredExt;
        if ($detectedExt === '' || !in_array($detectedExt, $allowedExts, true)) {
            throw new Exception("{$prefix} must be a valid " . strtoupper(implode(', ', $allowedExts)) . ' file.');
        }

        $dirs = self::ensureUploadDir();
        $fileName = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $detectedExt;
        $destAbs = $dirs['absDir'] . '/' . $fileName;

        if (file_put_contents($destAbs, $decoded) === false) {
            throw new Exception("Could not save {$prefix} file.");
        }

        $trackedFiles[] = $destAbs;
        return '/' . $dirs['relDir'] . '/' . $fileName;
    }

    /**
     * Detect file extension using file magic bytes rather than trusting filenames alone.
     */
    private static function detectBinaryExt(string $bytes): string
    {
        if (str_starts_with($bytes, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        return '';
    }

    /**
     * Extract an indexed entry from a nested $_FILES upload array.
     *
     * @return array<string, mixed>
     */
    public static function extractNestedUpload(string $fieldName, int $index): array
    {
        if (!isset($_FILES[$fieldName]['name'][$index])) {
            return ['error' => UPLOAD_ERR_NO_FILE];
        }
        return [
            'name'     => $_FILES[$fieldName]['name'][$index] ?? '',
            'type'     => $_FILES[$fieldName]['type'][$index] ?? '',
            'tmp_name' => $_FILES[$fieldName]['tmp_name'][$index] ?? '',
            'error'    => $_FILES[$fieldName]['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $_FILES[$fieldName]['size'][$index] ?? 0,
        ];
    }

    /**
     * Normalize DOB into DD/MM/YYYY format (auto-converts YYYY-MM-DD from HTML date inputs).
     */
    public static function normalizeDob(string $rawDob): string
    {
        $val = trim($rawDob);
        if ($val === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m)) {
            return "{$m[3]}/{$m[2]}/{$m[1]}";
        }
        return $val;
    }

    /**
     * Normalize Gender string into Smart PDS code ('F', 'M', 'T', 'N').
     */
    public static function normalizeGender(string $raw): string
    {
        $u = strtoupper(trim($raw));
        return match ($u) {
            'F', 'FEMALE' => 'F',
            'M', 'MALE' => 'M',
            'T', 'TRANSGENDER' => 'T',
            'N', 'NOT SPECIFIED' => 'N',
            default => $u !== '' ? substr($u, 0, 1) : 'F',
        };
    }

    /**
     * Normalize Caste Category input (supports full Smart PDS labels, numeric 1-5 prefixes, or aliases).
     */
    public static function normalizeCasteCategory(string $raw): string
    {
        $val = trim($raw);
        if ($val === '') {
            return '';
        }
        $lower = strtolower($val);
        $aliasMap = [
            '1' => '1-अनुसूचित जनजाति',
            'st' => '1-अनुसूचित जनजाति',
            '2' => '2-अनुसूचित जाती',
            'sc' => '2-अनुसूचित जाती',
            '3' => '3-अत्यंत पिछड़ा वर्ग',
            'ebc' => '3-अत्यंत पिछड़ा वर्ग',
            '4' => '4-सामान्य वर्ग',
            'gen' => '4-सामान्य वर्ग',
            'general' => '4-सामान्य वर्ग',
            'ur' => '4-सामान्य वर्ग',
            '5' => '5-पिछड़ा वर्ग',
            'bc' => '5-पिछड़ा वर्ग',
            'obc' => '5-पिछड़ा वर्ग',
        ];
        if (isset($aliasMap[$lower])) {
            return $aliasMap[$lower];
        }
        if (preg_match('/^([1-5])\s*-/', $val, $m) && isset($aliasMap[$m[1]])) {
            return $aliasMap[$m[1]];
        }
        return $val;
    }

    /**
     * Check whether a Smart PDS caste string represents General category.
     */
    public static function isGeneralCaste(string $casteCategory): bool
    {
        return str_starts_with($casteCategory, '4-')
            || str_starts_with($casteCategory, '6-')
            || str_contains($casteCategory, 'सामान्य')
            || stripos($casteCategory, 'general') !== false;
    }

    /**
     * Validate and normalize HOF, Address, Common Details, and Family Members from flat or nested payloads.
     *
     * @param array<string, mixed> $input Raw request body / $_POST payload.
     * @param string $groupPhoto Relative uploaded path of the family/group photo.
     * @param string $masterDoc Relative uploaded path of the merged documents PDF/image.
     * @param array<string, ?string> $extraDocs Optional overrides: address_proof, hof_caste_doc, other_doc.
     * @param list<string> $trackedFiles Tracked file paths for cleanup on error.
     * @return array{
     *   hofName: string, hofAadhaar: string, hofMobile: string,
     *   district: string, subDistrict: string, village: string,
     *   formPayload: array<string, mixed>, members: list<array<string, mixed>>, docs: array<string, ?string>
     * }
     * @throws Exception On any missing/invalid field.
     */
    public static function validateAndNormalizePayload(
        array $input,
        string $groupPhoto,
        string $masterDoc,
        array $extraDocs,
        array &$trackedFiles
    ): array {
        $hofIn = is_array($input['hof'] ?? null) ? $input['hof'] : [];
        $addrIn = is_array($input['address'] ?? null) ? $input['address'] : [];
        $commonIn = is_array($input['common'] ?? null) ? $input['common'] : [];

        $pick = static function (array $primary, array $fallback, array $keys, string $default = ''): string {
            foreach ($keys as $k) {
                if (isset($primary[$k]) && trim((string)$primary[$k]) !== '') {
                    return trim((string)$primary[$k]);
                }
                if (isset($fallback[$k]) && trim((string)$fallback[$k]) !== '') {
                    return trim((string)$fallback[$k]);
                }
            }
            return $default;
        };

        // 1. HOF Details
        $hofName = $pick($hofIn, $input, ['full_name', 'hof_name', 'name']);
        $hofFather = $pick($hofIn, $input, ['father_name', 'hof_father_name']);
        $hofMother = $pick($hofIn, $input, ['mother_name', 'hof_mother_name']);
        $hofGender = self::normalizeGender($pick($hofIn, $input, ['gender', 'hof_gender'], 'F'));
        $hofDob = self::normalizeDob($pick($hofIn, $input, ['dob', 'hof_dob']));
        $hofMarital = $pick($hofIn, $input, ['marital_status', 'hof_marital_status'], 'Married');
        $hofSpouse = $pick($hofIn, $input, ['spouse_name', 'hof_spouse_name']);
        $hofAadhaar = preg_replace('/\D/', '', $pick($hofIn, $input, ['aadhaar_no', 'hof_aadhaar', 'aadhaar'])) ?? '';
        $hofEmail = $pick($hofIn, $input, ['email', 'hof_email']);
        $hofNationality = $pick($hofIn, $input, ['nationality', 'hof_nationality'], 'Indian');
        $hofMobile = preg_replace('/\D/', '', $pick($hofIn, $input, ['phone_no', 'hof_mobile', 'mobile'])) ?? '';
        $hofOccupation = $pick($hofIn, $input, ['occupation', 'hof_occupation'], 'HOUSE WIFE');
        $hofQualification = $pick($hofIn, $input, ['qualification', 'hof_qualification'], '8th Pass');
        $hofAnnualIncome = preg_replace('/[^\d.]/', '', $pick($hofIn, $input, ['annual_income', 'hof_annual_income'], '90000')) ?? '90000';
        $hofIncomeCert = preg_replace('/\D/', '', $pick($hofIn, $input, ['income_cert_id', 'hof_income_cert_id'])) ?? '';
        $hofPanAvail = ($pick($hofIn, $input, ['pan_available', 'hof_pan_available'], 'No') === 'Yes') ? 'Yes' : 'No';
        $hofPanNo = strtoupper($pick($hofIn, $input, ['pan_no', 'hof_pan_no']));
        $hofMgnrega = ($pick($hofIn, $input, ['mgnrega', 'hof_mgnrega'], 'No') === 'Yes') ? 'Yes' : 'No';
        $hofMgnregaId = $pick($hofIn, $input, ['mgnrega_id', 'hof_mgnrega_id']);
        $hofEpic = strtoupper($pick($hofIn, $input, ['epic_no', 'hof_epic_no']));
        $hofCasteCategory = self::normalizeCasteCategory($pick($hofIn, $input, ['caste_category', 'hof_caste_category']));
        $isGeneralCaste = self::isGeneralCaste($hofCasteCategory);
        $hofCasteCert = $isGeneralCaste ? '' : (preg_replace('/\D/', '', $pick($hofIn, $input, ['caste_cert_no', 'hof_caste_cert_no'])) ?? '');
        $hofIllness = ($pick($hofIn, $input, ['critical_illness', 'hof_critical_illness'], 'No') === 'Yes') ? 'Yes' : 'No';
        $hofDisability = ($pick($hofIn, $input, ['disability', 'hof_disability'], 'No') === 'Yes') ? 'Yes' : 'No';
        $singleMemberType = $pick($hofIn, $input, ['single_member_type'], 'Non-single Member Family');

        if ($hofName === '' || $hofFather === '' || $hofMother === '') {
            throw new Exception('HOF Name, Father Name, and Mother Name are required.');
        }
        if (strlen($hofAadhaar) !== 12) {
            throw new Exception('Valid 12-digit HOF Aadhaar Number is required.');
        }
        if (strlen($hofMobile) !== 10) {
            throw new Exception('Valid 10-digit Phone Number is required.');
        }
        if ($hofDob === '' || !preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $hofDob)) {
            throw new Exception('Valid HOF Date of Birth (DD/MM/YYYY) is required.');
        }
        if ($hofIncomeCert === '') {
            throw new Exception('Valid numeric Income Certificate ID (digits only) is required.');
        }
        if ($hofCasteCategory === '') {
            throw new Exception('Caste Category Type is required.');
        }
        if (!$isGeneralCaste && $hofCasteCert === '') {
            throw new Exception('Valid numeric Caste Certificate Number (digits only) is required for non-General categories.');
        }

        // 2. Address Details
        $addrType = ($pick($addrIn, $input, ['address_type'], 'Rural') === 'Urban') ? 'Urban' : 'Rural';
        $houseNo = $pick($addrIn, $input, ['house_no'], '0') ?: '0';
        $street = $pick($addrIn, $input, ['street']);
        $landmark = $pick($addrIn, $input, ['landmark']);
        $wardNo = $pick($addrIn, $input, ['ward_no']);
        $area = $pick($addrIn, $input, ['area']);
        $postOffice = $pick($addrIn, $input, ['post_office']);
        $pincode = preg_replace('/\D/', '', $pick($addrIn, $input, ['pincode'])) ?? '';
        $state = $pick($addrIn, $input, ['state'], 'Bihar') ?: 'Bihar';
        $district = $pick($addrIn, $input, ['district']);
        $subDistrict = $pick($addrIn, $input, ['sub_district', 'block']);
        $village = $pick($addrIn, $input, ['village']);
        $gramPanchayat = $pick($addrIn, $input, ['gram_panchayat']);
        $sameAsPresent = isset($addrIn['same_as_present'])
            ? (bool)$addrIn['same_as_present']
            : (!isset($input['same_as_present']) || !empty($input['same_as_present']));

        if ($district === '' || $subDistrict === '' || $village === '' || $postOffice === '' || strlen($pincode) !== 6) {
            throw new Exception('Complete Address (district, sub_district/block, village, post_office, 6-digit pincode) is required.');
        }

        // 3. Common Details
        $common = [
            'gas_status'        => ($pick($commonIn, $input, ['gas_status'], 'No') === 'Yes') ? 'Yes' : 'No',
            'gas_consumer_no'   => $pick($commonIn, $input, ['gas_consumer_no']),
            'gas_company'       => $pick($commonIn, $input, ['gas_company']),
            'gas_agency'        => $pick($commonIn, $input, ['gas_agency']),
            'gas_cylinders'     => $pick($commonIn, $input, ['gas_cylinders']),
            'bank_add'          => ($pick($commonIn, $input, ['bank_add'], 'No') === 'Yes') ? 'Yes' : 'No',
            'bank_name'         => $pick($commonIn, $input, ['bank_name']),
            'branch_name'       => $pick($commonIn, $input, ['branch_name']),
            'account_no'        => $pick($commonIn, $input, ['account_no']),
            'ifsc'              => strtoupper($pick($commonIn, $input, ['ifsc'])),
            'nominee_add'       => ($pick($commonIn, $input, ['nominee_add'], 'No') === 'Yes') ? 'Yes' : 'No',
            'fps_1'             => $pick($commonIn, $input, ['fps_1']),
            'fps_2'             => $pick($commonIn, $input, ['fps_2']),
            'nfsa_four_wheeler' => ($pick($commonIn, $input, ['nfsa_four_wheeler'], 'No') === 'Yes') ? 'Yes' : 'No',
            'nfsa_ac_tv'        => ($pick($commonIn, $input, ['nfsa_ac_tv'], 'No') === 'Yes') ? 'Yes' : 'No',
            'nfsa_plot_100'     => ($pick($commonIn, $input, ['nfsa_plot_100'], 'No') === 'Yes') ? 'Yes' : 'No',
            'nfsa_kutcha_room'  => ($pick($commonIn, $input, ['nfsa_kutcha_room'], 'No') === 'Yes') ? 'Yes' : 'No',
        ];

        $docs = [
            'hof_photo'     => $groupPhoto,
            'family_photo'  => $groupPhoto,
            'merged_doc'    => $masterDoc,
            'hof_caste_doc' => $isGeneralCaste ? null : ($extraDocs['hof_caste_doc'] ?: $masterDoc),
            'address_proof' => $extraDocs['address_proof'] ?: $masterDoc,
            'other_doc'     => $extraDocs['other_doc'] ?? null,
        ];

        // 4. Family Members (supports both structured JSON objects and HTML parallel arrays)
        $members = self::normalizeMembers($input, $hofMobile, $groupPhoto, $masterDoc, $trackedFiles);
        if (empty($members) && $singleMemberType === '') {
            $singleMemberType = 'Single member Family';
        }

        $formPayload = [
            'hof' => [
                'full_name'          => $hofName,
                'father_name'        => $hofFather,
                'mother_name'        => $hofMother,
                'gender'             => $hofGender,
                'dob'                => $hofDob,
                'marital_status'     => $hofMarital,
                'spouse_name'        => $hofSpouse,
                'aadhaar_no'         => $hofAadhaar,
                'email'              => $hofEmail,
                'nationality'        => $hofNationality,
                'phone_no'           => $hofMobile,
                'occupation'         => $hofOccupation,
                'qualification'      => $hofQualification,
                'annual_income'      => $hofAnnualIncome,
                'income_cert_id'     => $hofIncomeCert,
                'pan_available'      => $hofPanAvail,
                'pan_no'             => $hofPanNo,
                'mgnrega'            => $hofMgnrega,
                'mgnrega_id'         => $hofMgnregaId,
                'epic_no'            => $hofEpic,
                'caste_category'     => $hofCasteCategory,
                'caste_cert_no'      => $hofCasteCert,
                'critical_illness'   => $hofIllness,
                'disability'         => $hofDisability,
                'single_member_type' => $singleMemberType,
            ],
            'address' => [
                'address_type'    => $addrType,
                'house_no'        => $houseNo,
                'street'          => $street !== '' ? $street : $village,
                'landmark'        => $landmark,
                'ward_no'         => $wardNo,
                'area'            => $area !== '' ? $area : $subDistrict,
                'post_office'     => $postOffice,
                'pincode'         => $pincode,
                'state'           => $state,
                'district'        => $district,
                'sub_district'    => $subDistrict,
                'village'         => $village,
                'gram_panchayat'  => $gramPanchayat !== '' ? $gramPanchayat : $village,
                'same_as_present' => $sameAsPresent,
            ],
            'common' => $common,
        ];

        return [
            'hofName'     => $hofName,
            'hofAadhaar'  => $hofAadhaar,
            'hofMobile'   => $hofMobile,
            'district'    => $district,
            'subDistrict' => $subDistrict,
            'village'     => $village,
            'formPayload' => $formPayload,
            'members'     => $members,
            'docs'        => $docs,
        ];
    }

    /**
     * Normalize family members from either API object lists (`members[]`) or HTML form arrays (`member_name[]`).
     *
     * @param array<string, mixed> $input
     * @param list<string> $trackedFiles
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    private static function normalizeMembers(
        array $input,
        string $hofMobile,
        string $groupPhoto,
        string $masterDoc,
        array &$trackedFiles
    ): array {
        $members = [];

        if (isset($input['members']) && is_array($input['members'])) {
            foreach ($input['members'] as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $mName = trim((string)($m['full_name'] ?? $m['name'] ?? ''));
                if ($mName === '') {
                    continue;
                }
                $mAadhaar = preg_replace('/\D/', '', (string)($m['aadhaar_no'] ?? $m['aadhaar'] ?? '')) ?? '';
                if (strlen($mAadhaar) !== 12) {
                    throw new Exception("Member '{$mName}' requires a valid 12-digit aadhaar_no.");
                }
                $mFather = trim((string)($m['father_name'] ?? ''));
                $mDob = self::normalizeDob((string)($m['dob'] ?? ''));
                if ($mFather === '' || $mDob === '') {
                    throw new Exception("Member '{$mName}' requires father_name and dob (DD/MM/YYYY).");
                }
                $mMobile = preg_replace('/\D/', '', (string)($m['phone_no'] ?? $m['mobile'] ?? '')) ?? '';
                if (strlen($mMobile) !== 10) {
                    $mMobile = $hofMobile;
                }

                $members[] = [
                    'full_name'       => $mName,
                    'father_name'     => $mFather,
                    'mother_name'     => trim((string)($m['mother_name'] ?? 'Na')) ?: 'Na',
                    'gender'          => self::normalizeGender((string)($m['gender'] ?? 'M')),
                    'relationship'    => strtoupper(trim((string)($m['relationship'] ?? 'SON'))),
                    'dob'             => $mDob,
                    'marital_status'  => trim((string)($m['marital_status'] ?? 'Unmarried')) ?: 'Unmarried',
                    'spouse_name'     => trim((string)($m['spouse_name'] ?? '')),
                    'aadhaar_no'      => $mAadhaar,
                    'nationality'     => trim((string)($m['nationality'] ?? 'Indian')) ?: 'Indian',
                    'phone_no'        => $mMobile,
                    'occupation'      => trim((string)($m['occupation'] ?? 'UNEMPLOYED')) ?: 'UNEMPLOYED',
                    'qualification'   => trim((string)($m['qualification'] ?? '8th Pass')) ?: '8th Pass',
                    'annual_income'   => preg_replace('/[^\d.]/', '', (string)($m['annual_income'] ?? '')) ?? '',
                    'pan_available'   => 'No',
                    'mgnrega'         => 'No',
                    'critical_illness'=> 'No',
                    'disability'      => 'No',
                    'photo'           => $groupPhoto,
                    'aadhaar_doc'     => $masterDoc,
                    'birth_cert_doc'  => $masterDoc,
                ];
            }
            return $members;
        }

        $mNames = $input['member_name'] ?? [];
        if (!is_array($mNames)) {
            return [];
        }

        foreach ($mNames as $idx => $mNameRaw) {
            $mName = trim((string)$mNameRaw);
            if ($mName === '') {
                continue;
            }
            $mAadhaar = preg_replace('/\D/', '', (string)($input['member_aadhaar'][$idx] ?? '')) ?? '';
            if (strlen($mAadhaar) !== 12) {
                throw new Exception("Member '{$mName}' requires a valid 12-digit Aadhaar Number.");
            }
            $mMobile = preg_replace('/\D/', '', (string)($input['member_mobile'][$idx] ?? '')) ?? '';
            if (strlen($mMobile) !== 10) {
                $mMobile = $hofMobile;
            }

            $mPhoto = self::saveSingleUpload(self::extractNestedUpload('member_photo', (int)$idx), 'm' . ($idx + 1) . '_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles);
            $mAadhaarDoc = self::saveSingleUpload(self::extractNestedUpload('member_aadhaar_doc', (int)$idx), 'm' . ($idx + 1) . '_aadhaar', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $mBirthDoc = self::saveSingleUpload(self::extractNestedUpload('member_birth_cert', (int)$idx), 'm' . ($idx + 1) . '_birth', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $memberDoc = $mAadhaarDoc ?: $masterDoc;

            $members[] = [
                'full_name'       => $mName,
                'father_name'     => trim((string)($input['member_father'][$idx] ?? '')),
                'mother_name'     => trim((string)($input['member_mother'][$idx] ?? 'Na')) ?: 'Na',
                'gender'          => self::normalizeGender((string)($input['member_gender'][$idx] ?? 'M')),
                'relationship'    => strtoupper(trim((string)($input['member_relationship'][$idx] ?? 'SON'))),
                'dob'             => self::normalizeDob((string)($input['member_dob'][$idx] ?? '')),
                'marital_status'  => trim((string)($input['member_marital'][$idx] ?? '')) ?: 'Unmarried',
                'spouse_name'     => trim((string)($input['member_spouse'][$idx] ?? '')),
                'aadhaar_no'      => $mAadhaar,
                'nationality'     => 'Indian',
                'phone_no'        => $mMobile,
                'occupation'      => trim((string)($input['member_occupation'][$idx] ?? '')) ?: 'UNEMPLOYED',
                'qualification'   => trim((string)($input['member_qualification'][$idx] ?? '')) ?: '8th Pass',
                'annual_income'   => preg_replace('/[^\d.]/', '', (string)($input['member_income'][$idx] ?? '')) ?? '',
                'pan_available'   => 'No',
                'mgnrega'         => 'No',
                'critical_illness'=> 'No',
                'disability'      => 'No',
                'photo'           => $mPhoto ?: $groupPhoto,
                'aadhaar_doc'     => $memberDoc,
                'birth_cert_doc'  => $mBirthDoc ?: $memberDoc,
            ];
        }

        return $members;
    }

    /**
     * Persist a normalized Ration Card application inside a DB transaction (including wallet debit and partner audit).
     *
     * @param PDO $db Active PDO connection.
     * @param array<string, mixed> $norm Normalized output from validateAndNormalizePayload().
     * @param int $userId Submitter / Wallet owner user ID.
     * @param string $userRole Submitter role.
     * @param float $fee Fee to charge (0 for free).
     * @param int|null $partnerId Partner ID if submitted via external API.
     * @param string|null $externalRef Optional partner reference ID.
     * @param string|null $callbackUrl Optional webhook URL for this application.
     * @return array{id: int, app_ref: string, external_ref: ?string, status: string, fee_charged: float, wallet_balance: float}
     * @throws Exception On insufficient balance or DB failure.
     */
    public static function persistApplication(
        PDO $db,
        array $norm,
        int $userId,
        string $userRole,
        float $fee,
        ?int $partnerId = null,
        ?string $externalRef = null,
        ?string $callbackUrl = null
    ): array {
        $fee = max(0.00, round($fee, 2));
        if ($fee > 0) {
            $bal = WalletService::getBalance($userId);
            if ($bal < $fee) {
                throw new Exception('Insufficient wallet balance (Required: ₹' . number_format($fee, 2) . ').');
            }
        }

        $appRef = 'WB-RC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        $db->beginTransaction();
        try {
            if ($fee > 0) {
                WalletService::debit(
                    $userId,
                    $fee,
                    'APPLICATION_FEE_DEBIT',
                    'RATION_CARD',
                    $appRef,
                    'RC_DEBIT_' . $appRef,
                    'New Ration Card Application (' . $norm['hofName'] . ')',
                    'नया राशन कार्ड आवेदन (' . $norm['hofName'] . ')',
                    $partnerId !== null ? 'Partner API New Ration Card Application' : 'Smart PDS 2.0 New Ration Card Application',
                    $userId
                );
            }

            $ins = $db->prepare("
                INSERT INTO ration_card_applications (
                    app_ref, external_ref, user_id, partner_id, user_role,
                    hof_name, hof_aadhaar, hof_mobile,
                    district, sub_district, village, members_count,
                    form_json, members_json, documents_json,
                    fee_charged, status, callback_url, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', ?, NOW(), NOW())
            ");
            $ins->execute([
                $appRef,
                $externalRef !== '' ? $externalRef : null,
                $userId,
                $partnerId,
                $userRole,
                $norm['hofName'],
                $norm['hofAadhaar'],
                $norm['hofMobile'],
                $norm['district'],
                $norm['subDistrict'],
                $norm['village'],
                count($norm['members']),
                json_encode($norm['formPayload'], JSON_UNESCAPED_UNICODE),
                json_encode($norm['members'], JSON_UNESCAPED_UNICODE),
                json_encode($norm['docs'], JSON_UNESCAPED_UNICODE),
                $fee,
                $callbackUrl !== '' ? $callbackUrl : null,
            ]);
            $newId = (int)$db->lastInsertId();

            if ($partnerId !== null) {
                $pUpd = $db->prepare("
                    UPDATE ration_card_api_partners
                    SET requests_count = requests_count + 1,
                        last_used_at = NOW()
                    WHERE id = ?
                ");
                $pUpd->execute([$partnerId]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        AuditService::log(
            $partnerId !== null ? 'PARTNER_RATION_CARD_SUBMITTED' : 'RATION_CARD_SUBMITTED',
            'RATION_CARD',
            $appRef,
            [
                'hof_name'     => $norm['hofName'],
                'members'      => count($norm['members']),
                'fee'          => $fee,
                'partner_id'   => $partnerId,
                'external_ref' => $externalRef,
            ],
            $userId,
            $userRole
        );

        return [
            'id'             => $newId,
            'app_ref'        => $appRef,
            'external_ref'   => $externalRef !== '' ? $externalRef : null,
            'status'         => 'PENDING',
            'fee_charged'    => $fee,
            'wallet_balance' => WalletService::getBalance($userId),
        ];
    }

    /**
     * Validate webhook callback URL to allow HTTP/HTTPS public destinations while blocking SSRF targets.
     */
    public static function isSafeWebhookUrl(string $url): bool
    {
        $clean = trim($url);
        if ($clean === '') {
            return false;
        }
        $parts = parse_url($clean);
        if (!$parts) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        $isLocalEnv = strtolower((string)Config::get('APP_ENV', 'production')) !== 'production';
        if ($isLocalEnv && in_array($host, ['localhost', '127.0.0.1'], true)) {
            return true;
        }

        $ips = @gethostbynamel($host);
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Fire a non-blocking JSON webhook notification when an application changes status.
     * Failures are logged silently so extension/admin operations never break.
     */
    public static function dispatchPartnerWebhook(PDO $db, int $appId, string $event): void
    {
        try {
            $stmt = $db->prepare("
                SELECT r.*, p.webhook_url AS partner_webhook_url
                FROM ration_card_applications r
                LEFT JOIN ration_card_api_partners p ON p.id = r.partner_id
                WHERE r.id = ?
                LIMIT 1
            ");
            $stmt->execute([$appId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return;
            }

            $targetUrl = trim((string)($row['callback_url'] ?? ''));
            if ($targetUrl === '') {
                $targetUrl = trim((string)($row['partner_webhook_url'] ?? ''));
            }
            if ($targetUrl === '' || !self::isSafeWebhookUrl($targetUrl)) {
                return;
            }

            $payload = json_encode([
                'event'           => $event,
                'id'              => (int)$row['id'],
                'app_ref'         => $row['app_ref'],
                'external_ref'    => $row['external_ref'],
                'hof_name'        => $row['hof_name'],
                'hof_aadhaar'     => $row['hof_aadhaar'],
                'status'          => $row['status'],
                'smartpds_app_no' => $row['smartpds_app_no'],
                'remarks'         => $row['remarks'],
                'is_refunded'     => (int)($row['is_refunded'] ?? 0) === 1,
                'fee_charged'     => (float)($row['fee_charged'] ?? 0),
                'completed_at'    => $row['completed_at'],
                'updated_at'      => $row['updated_at'],
            ], JSON_UNESCAPED_UNICODE);

            if (function_exists('curl_init') && $payload !== false) {
                $ch = curl_init($targetUrl);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $payload,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 4,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_HTTPHEADER     => [
                        'Content-Type: application/json',
                        'X-WelcomeBihar-Event: ' . $event,
                        'User-Agent: WelcomeBihar-Webhook/1.0',
                    ],
                ]);
                @curl_exec($ch);
                curl_close($ch);
            }
        } catch (\Throwable $e) {
            error_log('Partner webhook dispatch failed: ' . $e->getMessage());
        }
    }
}
