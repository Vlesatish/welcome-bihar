<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Config;
use App\Config\Database;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\NotificationService;
use App\Services\WalletService;
use Exception;
use PDO;

/**
 * Controller: New Ration Card Application (Bihar Smart PDS 2.0) + Chrome Extension Auto-Pilot API
 */
class RationCardController
{
    private PDO $db;

    public const OCCUPATIONS = [
        'HOUSE WIFE',
        'LABOUR',
        'AGRICULTURE LABOUR',
        'FARMER/ZAMINDAR',
        'BUSINESS',
        'SELF EMPLOYED',
        'SHOP KEEPER',
        'PRIVATE SERVICE',
        'GOVT. SERVICE',
        'TEACHER',
        'RETIRED',
        'UNEMPLOYED',
        'OTHER',
        'NOT AVAILABLE',
    ];

    public const QUALIFICATIONS = [
        '8th Pass',
        '10th Pass (Matriculation/SSC)',
        '12th Pass (HSC/Intermediate)',
        'Primary Education',
        'Middle School',
        'Higher Secondary (11th-12th)',
        'High School Diploma',
        'No Formal Education',
        'Diploma Holder',
        'Graduate (Bachelor\'s Degree)',
        'Bachelor of Arts',
        'Bachelor of Science',
        'Associate Degree in Arts',
        'Postgraduate (Master\'s Degree)',
        'Master of Business Administration',
        'Professional Certifications',
        'Doctorate (PhD)',
        'Doctor of Philosophy',
        'Others',
    ];

    public const CASTE_CATEGORIES = [
        '1-अनुसूचित जनजाति',
        '2-अनुसूचित जाती',
        '3-अत्यंत पिछड़ा वर्ग',
        '4-सामान्य वर्ग',
        '5-पिछड़ा वर्ग',
    ];

    public const MARITAL_STATUSES = [
        'Married',
        'Unmarried',
        'Widow / Widower',
        'Divorced',
        'Separated',
        'Not Available',
    ];

    public const GENDERS = [
        'F' => 'F (Female)',
        'M' => 'M (Male)',
        'T' => 'T (Transgender)',
        'N' => 'N (Not Specified)',
    ];

    public const RELATIONSHIPS = [
        'HUSBAND',
        'WIFE',
        'SON',
        'DAUGHTER',
        'FATHER',
        'MOTHER',
        'BROTHER',
        'SISTER',
        'DAUGHTER IN LAW',
        'SON IN LAW',
        'FATHER IN LAW',
        'MOTHER IN LAW',
        'BROTHER IN LAW',
        'SISTER IN LAW',
        'GRANDSON',
        'GRANDDAUGHTER',
        'OTHER',
    ];

    public const BIHAR_DISTRICTS = [
        'Araria', 'Arwal', 'Aurangabad', 'Banka', 'Begusarai', 'Bhagalpur', 'Bhojpur', 'Buxar',
        'Darbhanga', 'Gaya', 'Gopalganj', 'Jamui', 'Jehanabad', 'Kaimur (Bhabua)', 'Katihar',
        'Khagaria', 'Kishanganj', 'Lakhisarai', 'Madhepura', 'Madhubani', 'Munger', 'Muzaffarpur',
        'Nalanda', 'Nawada', 'Pashchim Champaran', 'Patna', 'Purba Champaran', 'Purnia', 'Rohtas',
        'Saharsa', 'Samastipur', 'Saran', 'Sheikhpura', 'Sheohar', 'Sitamarhi', 'Siwan', 'Supaul',
        'Vaishali',
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public static function getSettings(): array
    {
        $enabled = true;
        $fee = 0.00;
        try {
            $db = Database::getConnection();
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
            error_log('RationCardController::getSettings warning: ' . $e->getMessage());
        }

        return ['enabled' => $enabled, 'fee' => $fee];
    }

    private function requireAllowedUser(): array
    {
        if (!AuthService::check()) {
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
            header('Location: /admin/dashboard');
            exit;
        }
        return $user;
    }

    private function sendCorsHeaders(string $methods = 'GET, POST, OPTIONS'): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: ' . $methods);
        header('Access-Control-Allow-Headers: Content-Type, X-Worker-Key, X-CSRF-Token, Accept');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    private function getConfiguredWorkerKey(): string
    {
        $key = trim((string)Config::get('PAN_WORKER_API_KEY', ''));
        if ($key !== '' && (str_starts_with($key, 'change-me') || str_starts_with($key, 'GENERATE_SECURE'))) {
            $key = '';
        }
        if ($key === '') {
            try {
                $stmt = $this->db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'pan_worker_api_key' LIMIT 1");
                $stmt->execute();
                $key = trim((string)($stmt->fetchColumn() ?: ''));
            } catch (\Throwable $e) {
                $key = '';
            }
        }
        if ($key !== '' && (str_starts_with($key, 'change-me') || str_starts_with($key, 'GENERATE_SECURE'))) {
            $key = '';
        }
        return $key;
    }

    private function requireWorkerOrAdminAuth(): void
    {
        $configured = $this->getConfiguredWorkerKey();
        $provided = trim((string)($_SERVER['HTTP_X_WORKER_KEY'] ?? $_SERVER['REDIRECT_HTTP_X_WORKER_KEY'] ?? ''));
        if ($provided === '' && function_exists('getallheaders')) {
            $hdrs = getallheaders();
            if (is_array($hdrs)) {
                foreach ($hdrs as $k => $v) {
                    if (strcasecmp((string)$k, 'X-Worker-Key') === 0) {
                        $provided = trim((string)$v);
                        break;
                    }
                }
            }
        }
        if ($provided === '') {
            $provided = trim((string)($_GET['worker_key'] ?? ''));
        }

        if ($configured !== '' && $provided !== '' && hash_equals($configured, $provided)) {
            return;
        }

        if (AuthService::check() && AuthService::isAdmin()) {
            return;
        }

        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Unauthorized: invalid X-Worker-Key.']);
        exit;
    }

    private function json(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function saveSingleUpload(array $fileInfo, string $prefix, array $allowedExts, int $maxMb, array &$trackedFiles): ?string
    {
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
            throw new Exception("File size ({$mbText}) 2 MB limit se zyada hai! Kripya {$prefix} ka size {$maxMb} MB se kam karke upload karein.");
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            throw new Exception("{$prefix} must be " . strtoupper(implode(', ', $allowedExts)) . '.');
        }

        $relDir = 'uploads/rationcard/' . date('Y/m');
        $absDir = dirname(__DIR__, 2) . '/storage/' . $relDir;
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }

        $fileName = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        $destAbs = $absDir . '/' . $fileName;

        if (!move_uploaded_file($tmpPath, $destAbs)) {
            throw new Exception("Could not save {$prefix} file.");
        }

        $trackedFiles[] = $destAbs;
        return '/' . $relDir . '/' . $fileName;
    }

    private function extractNestedUpload(string $fieldName, int $index): array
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
     * GET /services/ration-card
     */
    public function index(): void
    {
        $user = $this->requireAllowedUser();
        $isAdmin = (($user['role'] ?? '') === 'ADMIN');
        $cfg = self::getSettings();
        $serviceEnabled = (bool)$cfg['enabled'];
        $serviceFee = (float)$cfg['fee'];
        $walletBalance = WalletService::getBalance((int)$user['id']);
        $csrfToken = AuthService::generateCsrfToken();

        require dirname(__DIR__) . '/Views/user/ration_card.php';
    }

    /**
     * POST /services/ration-card/apply
     */
    public function apply(): void
    {
        $user = $this->requireAllowedUser();
        $userId = (int)$user['id'];
        $userRole = (string)($user['role'] ?? 'USER');
        $isAdmin = ($userRole === 'ADMIN');

        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Session expired. Please refresh and try again.';
            header('Location: /services/ration-card');
            exit;
        }

        $cfg = self::getSettings();
        if (!$cfg['enabled'] && !$isAdmin) {
            $_SESSION['flash_error'] = 'New Ration Card service is currently disabled.';
            header('Location: /services/ration-card');
            exit;
        }

        $trackedFiles = [];

        try {
            // 1. Step 1: HOF Details
            $hofName = trim((string)($_POST['hof_name'] ?? ''));
            $hofFather = trim((string)($_POST['hof_father_name'] ?? ''));
            $hofMother = trim((string)($_POST['hof_mother_name'] ?? ''));
            $hofGender = strtoupper(trim((string)($_POST['hof_gender'] ?? 'F')));
            $hofDob = trim((string)($_POST['hof_dob'] ?? ''));
            $hofMarital = trim((string)($_POST['hof_marital_status'] ?? 'Married'));
            $hofSpouse = trim((string)($_POST['hof_spouse_name'] ?? ''));
            $hofAadhaar = preg_replace('/\D/', '', (string)($_POST['hof_aadhaar'] ?? ''));
            $hofEmail = trim((string)($_POST['hof_email'] ?? ''));
            $hofNationality = trim((string)($_POST['hof_nationality'] ?? 'Indian')) ?: 'Indian';
            $hofMobile = preg_replace('/\D/', '', (string)($_POST['hof_mobile'] ?? ''));

            $hofOccupation = trim((string)($_POST['hof_occupation'] ?? 'HOUSE WIFE'));
            $hofQualification = trim((string)($_POST['hof_qualification'] ?? '8th Pass'));
            $hofAnnualIncome = preg_replace('/[^\d.]/', '', (string)($_POST['hof_annual_income'] ?? ''));
            $hofIncomeCert = preg_replace('/\D/', '', trim((string)($_POST['hof_income_cert_id'] ?? '')));
            $hofPanAvail = (($_POST['hof_pan_available'] ?? 'No') === 'Yes') ? 'Yes' : 'No';
            $hofPanNo = strtoupper(trim((string)($_POST['hof_pan_no'] ?? '')));

            $hofMgnrega = (($_POST['hof_mgnrega'] ?? 'No') === 'Yes') ? 'Yes' : 'No';
            $hofMgnregaId = trim((string)($_POST['hof_mgnrega_id'] ?? ''));
            $hofEpic = strtoupper(trim((string)($_POST['hof_epic_no'] ?? '')));
            $hofCasteCategory = trim((string)($_POST['hof_caste_category'] ?? ''));
            $isGeneralCaste = str_starts_with($hofCasteCategory, '6-')
                || str_contains($hofCasteCategory, 'सामान्य')
                || stripos($hofCasteCategory, 'general') !== false;
            $hofCasteCert = $isGeneralCaste ? '' : preg_replace('/\D/', '', trim((string)($_POST['hof_caste_cert_no'] ?? '')));

            $hofIllness = (($_POST['hof_critical_illness'] ?? 'No') === 'Yes') ? 'Yes' : 'No';
            $hofDisability = (($_POST['hof_disability'] ?? 'No') === 'Yes') ? 'Yes' : 'No';
            $singleMemberType = trim((string)($_POST['single_member_type'] ?? 'Non-single Member Family'));

            if ($hofName === '' || $hofFather === '' || $hofMother === '') {
                throw new Exception('HOF Name, Father Name, and Mother Name are required.');
            }
            if (strlen($hofAadhaar) !== 12) {
                throw new Exception('Valid 12-digit HOF Aadhaar Number is required.');
            }
            if (strlen($hofMobile) !== 10) {
                throw new Exception('Valid 10-digit Phone Number is required.');
            }
            if ($hofDob === '') {
                throw new Exception('HOF Date of Birth is required.');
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

            // 2. Step 2: Address Details
            $addrType = (($_POST['address_type'] ?? 'Rural') === 'Urban') ? 'Urban' : 'Rural';
            $houseNo = trim((string)($_POST['house_no'] ?? '0'));
            if ($houseNo === '') {
                $houseNo = '0';
            }
            $street = trim((string)($_POST['street'] ?? ''));
            $landmark = trim((string)($_POST['landmark'] ?? ''));
            $wardNo = trim((string)($_POST['ward_no'] ?? ''));
            $area = trim((string)($_POST['area'] ?? ''));
            $postOffice = trim((string)($_POST['post_office'] ?? ''));
            $pincode = preg_replace('/\D/', '', (string)($_POST['pincode'] ?? ''));
            $state = trim((string)($_POST['state'] ?? 'Bihar')) ?: 'Bihar';
            $district = trim((string)($_POST['district'] ?? ''));
            $subDistrict = trim((string)($_POST['sub_district'] ?? ''));
            $village = trim((string)($_POST['village'] ?? ''));
            $gramPanchayat = trim((string)($_POST['gram_panchayat'] ?? ''));
            $sameAsPresent = !empty($_POST['same_as_present']);

            if ($district === '' || $subDistrict === '' || $village === '' || $postOffice === '' || strlen($pincode) !== 6) {
                throw new Exception('Complete Address (District, Sub-district/Block, Village, Post Office, 6-digit PIN) is required.');
            }

            // 3. Step 4: Common Details
            $common = [
                'gas_status'        => (($_POST['gas_status'] ?? 'No') === 'Yes') ? 'Yes' : 'No',
                'gas_consumer_no'   => trim((string)($_POST['gas_consumer_no'] ?? '')),
                'gas_company'       => trim((string)($_POST['gas_company'] ?? '')),
                'gas_agency'        => trim((string)($_POST['gas_agency'] ?? '')),
                'gas_cylinders'     => trim((string)($_POST['gas_cylinders'] ?? '')),
                'bank_add'          => (($_POST['bank_add'] ?? 'No') === 'Yes') ? 'Yes' : 'No',
                'bank_name'         => trim((string)($_POST['bank_name'] ?? '')),
                'branch_name'       => trim((string)($_POST['branch_name'] ?? '')),
                'account_no'        => trim((string)($_POST['account_no'] ?? '')),
                'ifsc'              => strtoupper(trim((string)($_POST['ifsc'] ?? ''))),
                'nominee_add'       => (($_POST['nominee_add'] ?? 'No') === 'Yes') ? 'Yes' : 'No',
                'fps_1'             => trim((string)($_POST['fps_1'] ?? '')),
                'fps_2'             => trim((string)($_POST['fps_2'] ?? '')),
                'nfsa_four_wheeler' => (($_POST['nfsa_four_wheeler'] ?? 'No') === 'Yes') ? 'Yes' : 'No',
                'nfsa_ac_tv'        => (($_POST['nfsa_ac_tv'] ?? 'No') === 'Yes') ? 'Yes' : 'No',
                'nfsa_plot_100'     => (($_POST['nfsa_plot_100'] ?? 'No') === 'Yes') ? 'Yes' : 'No',
                'nfsa_kutcha_room'  => (($_POST['nfsa_kutcha_room'] ?? 'No') === 'Yes') ? 'Yes' : 'No',
            ];

            // 4. Process Main Uploads
            // - Single Group/Family Photo powers HOF Photo, All Members Photo & Family Photo
            // - Single Merged Documents PDF/Image powers Caste Doc (non-General), Member Aadhaar/Birth & Address Proof
            $uploadedHofPhoto = $this->saveSingleUpload($_FILES['hof_photo'] ?? [], 'hof_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles);
            $uploadedFamilyPhoto = $this->saveSingleUpload($_FILES['family_photo_doc'] ?? [], 'family_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles);
            $groupPhoto = $uploadedFamilyPhoto ?: $uploadedHofPhoto;

            $uploadedMergedDoc = $this->saveSingleUpload($_FILES['merged_docs_file'] ?? [], 'merged_docs', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $uploadedAddrDoc = $this->saveSingleUpload($_FILES['address_proof_doc'] ?? [], 'addr_proof', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $uploadedCasteDoc = $isGeneralCaste ? null : $this->saveSingleUpload($_FILES['hof_caste_doc'] ?? [], 'caste_doc', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
            $masterDoc = $uploadedMergedDoc ?: $uploadedAddrDoc;

            if (!$groupPhoto) {
                throw new Exception('Family / Group Photo (JPG/PNG) is required.');
            }
            if (!$masterDoc) {
                throw new Exception('All Merged Documents (Aadhaar + Caste + Awasiya + Income PDF/JPG · Max 2 MB) is required.');
            }

            $docs = [
                'hof_photo'        => $groupPhoto,
                'family_photo'     => $groupPhoto,
                'merged_doc'       => $masterDoc,
                'hof_caste_doc'    => $isGeneralCaste ? null : ($uploadedCasteDoc ?: $masterDoc),
                'address_proof'    => $uploadedAddrDoc ?: $masterDoc,
                'other_doc'        => $this->saveSingleUpload($_FILES['other_doc'] ?? [], 'other_doc', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles),
            ];

            // 5. Process Family Members (auto-reuse HOF mobile, Group Photo, and Merged Documents)
            $members = [];
            $mNames = $_POST['member_name'] ?? [];
            if (is_array($mNames)) {
                foreach ($mNames as $idx => $mNameRaw) {
                    $mName = trim((string)$mNameRaw);
                    if ($mName === '') {
                        continue;
                    }
                    $mAadhaar = preg_replace('/\D/', '', (string)($_POST['member_aadhaar'][$idx] ?? ''));
                    if (strlen($mAadhaar) !== 12) {
                        throw new Exception("Member '{$mName}' requires a valid 12-digit Aadhaar Number.");
                    }
                    $mMobile = preg_replace('/\D/', '', (string)($_POST['member_mobile'][$idx] ?? ''));
                    if (strlen($mMobile) !== 10) {
                        $mMobile = $hofMobile;
                    }

                    $mPhoto = $this->saveSingleUpload($this->extractNestedUpload('member_photo', (int)$idx), 'm' . ($idx + 1) . '_photo', ['jpg', 'jpeg', 'png'], 5, $trackedFiles);
                    $mAadhaarDoc = $this->saveSingleUpload($this->extractNestedUpload('member_aadhaar_doc', (int)$idx), 'm' . ($idx + 1) . '_aadhaar', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
                    $mBirthDoc = $this->saveSingleUpload($this->extractNestedUpload('member_birth_cert', (int)$idx), 'm' . ($idx + 1) . '_birth', ['pdf', 'jpg', 'jpeg', 'png'], 2, $trackedFiles);
                    $memberDoc = $mAadhaarDoc ?: $masterDoc;

                    $members[] = [
                        'full_name'       => $mName,
                        'father_name'     => trim((string)($_POST['member_father'][$idx] ?? '')),
                        'mother_name'     => trim((string)($_POST['member_mother'][$idx] ?? 'Na')) ?: 'Na',
                        'gender'          => strtoupper(trim((string)($_POST['member_gender'][$idx] ?? 'M'))),
                        'relationship'    => strtoupper(trim((string)($_POST['member_relationship'][$idx] ?? 'SON'))),
                        'dob'             => trim((string)($_POST['member_dob'][$idx] ?? '')),
                        'marital_status'  => trim((string)($_POST['member_marital'][$idx] ?? '')) ?: 'Unmarried',
                        'spouse_name'     => trim((string)($_POST['member_spouse'][$idx] ?? '')),
                        'aadhaar_no'      => $mAadhaar,
                        'nationality'     => 'Indian',
                        'phone_no'        => $mMobile,
                        'occupation'      => trim((string)($_POST['member_occupation'][$idx] ?? '')) ?: 'UNEMPLOYED',
                        'qualification'   => trim((string)($_POST['member_qualification'][$idx] ?? '')) ?: '8th Pass',
                        'annual_income'   => preg_replace('/[^\d.]/', '', (string)($_POST['member_income'][$idx] ?? '')),
                        'pan_available'   => 'No',
                        'mgnrega'         => 'No',
                        'critical_illness'=> 'No',
                        'disability'      => 'No',
                        'photo'           => $mPhoto ?: $groupPhoto,
                        'aadhaar_doc'     => $memberDoc,
                        'birth_cert_doc'  => $mBirthDoc ?: $memberDoc,
                    ];
                }
            }

            if (empty($members) && $singleMemberType === '') {
                $singleMemberType = 'Single member Family';
            }

            // 6. Wallet Check & Atomic Debit
            $fee = $isAdmin ? 0.00 : max(0.00, (float)$cfg['fee']);
            $appRef = 'WB-RC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            if ($fee > 0) {
                $bal = WalletService::getBalance($userId);
                if ($bal < $fee) {
                    throw new Exception('Insufficient wallet balance (Required: ₹' . number_format($fee, 2) . ').');
                }
            }

            $formPayload = [
                'hof' => [
                    'full_name'        => $hofName,
                    'father_name'      => $hofFather,
                    'mother_name'      => $hofMother,
                    'gender'           => $hofGender,
                    'dob'              => $hofDob,
                    'marital_status'   => $hofMarital,
                    'spouse_name'      => $hofSpouse,
                    'aadhaar_no'       => $hofAadhaar,
                    'email'            => $hofEmail,
                    'nationality'      => $hofNationality,
                    'phone_no'         => $hofMobile,
                    'occupation'       => $hofOccupation,
                    'qualification'    => $hofQualification,
                    'annual_income'    => $hofAnnualIncome,
                    'income_cert_id'   => $hofIncomeCert,
                    'pan_available'    => $hofPanAvail,
                    'pan_no'           => $hofPanNo,
                    'mgnrega'          => $hofMgnrega,
                    'mgnrega_id'       => $hofMgnregaId,
                    'epic_no'          => $hofEpic,
                    'caste_category'   => $hofCasteCategory,
                    'caste_cert_no'    => $hofCasteCert,
                    'critical_illness' => $hofIllness,
                    'disability'       => $hofDisability,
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

            $this->db->beginTransaction();

            if ($fee > 0) {
                WalletService::debit(
                    $userId,
                    $fee,
                    'APPLICATION_FEE_DEBIT',
                    'RATION_CARD',
                    $appRef,
                    'RC_DEBIT_' . $appRef,
                    'New Ration Card Application (' . $hofName . ')',
                    'नया राशन कार्ड आवेदन (' . $hofName . ')',
                    'Smart PDS 2.0 New Ration Card Application',
                    $userId
                );
            }

            $ins = $this->db->prepare("
                INSERT INTO ration_card_applications (
                    app_ref, user_id, user_role, hof_name, hof_aadhaar, hof_mobile,
                    district, sub_district, village, members_count,
                    form_json, members_json, documents_json,
                    fee_charged, status, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', NOW(), NOW())
            ");
            $ins->execute([
                $appRef,
                $userId,
                $userRole,
                $hofName,
                $hofAadhaar,
                $hofMobile,
                $district,
                $subDistrict,
                $village,
                count($members),
                json_encode($formPayload, JSON_UNESCAPED_UNICODE),
                json_encode($members, JSON_UNESCAPED_UNICODE),
                json_encode($docs, JSON_UNESCAPED_UNICODE),
                $fee,
            ]);

            $this->db->commit();

            AuditService::log('RATION_CARD_SUBMITTED', 'RATION_CARD', $appRef, [
                'hof_name' => $hofName,
                'members'  => count($members),
                'fee'      => $fee,
            ]);

            $_SESSION['flash_success'] = "Ration Card application submitted ({$appRef}). Ready for Smart PDS Auto-Pilot!";
            header('Location: /services/ration-card/list');
            exit;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            foreach ($trackedFiles as $f) {
                @unlink($f);
            }
            $_SESSION['flash_error'] = $e->getMessage();
            header('Location: /services/ration-card');
            exit;
        }
    }

    /**
     * GET /services/ration-card/list
     */
    public function list(): void
    {
        $user = $this->requireAllowedUser();
        $userId = (int)$user['id'];
        $isAdmin = (($user['role'] ?? '') === 'ADMIN');

        $statusFilter = strtoupper(trim((string)($_GET['status'] ?? '')));
        if (!in_array($statusFilter, ['PENDING', 'IN_PROCESS', 'COMPLETED', 'REJECTED'], true)) {
            $statusFilter = '';
        }
        $search = trim((string)($_GET['q'] ?? ''));

        $where = [];
        $params = [];

        if (!$isAdmin) {
            $where[] = 'r.user_id = ?';
            $params[] = $userId;
        }
        if ($statusFilter !== '') {
            $where[] = 'r.status = ?';
            $params[] = $statusFilter;
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[] = '(r.app_ref LIKE ? OR r.hof_name LIKE ? OR r.hof_aadhaar LIKE ? OR r.hof_mobile LIKE ? OR r.smartpds_app_no LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $records = [];
        $counts = ['ALL' => 0, 'PENDING' => 0, 'IN_PROCESS' => 0, 'COMPLETED' => 0, 'REJECTED' => 0];
        try {
            $cWhere = $isAdmin ? '' : 'WHERE user_id = ?';
            $cStmt = $this->db->prepare("
                SELECT status, COUNT(*) AS cnt
                FROM ration_card_applications
                {$cWhere}
                GROUP BY status
            ");
            $cStmt->execute($isAdmin ? [] : [$userId]);
            foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $st = (string)$cr['status'];
                $cnt = (int)$cr['cnt'];
                $counts['ALL'] += $cnt;
                if (isset($counts[$st])) {
                    $counts[$st] = $cnt;
                }
            }

            $stmt = $this->db->prepare("
                SELECT r.*, u.name AS submitter_name, u.mobile AS submitter_mobile
                FROM ration_card_applications r
                LEFT JOIN users u ON u.id = r.user_id
                {$whereSql}
                ORDER BY r.id DESC
                LIMIT 100
            ");
            $stmt->execute($params);
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('RationCardController::list warning: ' . $e->getMessage());
        }

        $csrfToken = AuthService::generateCsrfToken();
        require dirname(__DIR__) . '/Views/user/ration_card_list.php';
    }

    /**
     * POST /services/ration-card/status (Admin manual Complete / Reject)
     */
    public function updateStatus(): void
    {
        if (!AuthService::check() || !AuthService::isAdmin()) {
            header('Location: /login');
            exit;
        }
        if (!AuthService::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Invalid CSRF token.';
            header('Location: /services/ration-card/list');
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        $action = strtoupper(trim((string)($_POST['action'] ?? '')));
        $smartpdsAppNo = strtoupper(trim((string)($_POST['smartpds_app_no'] ?? '')));
        $remarks = trim((string)($_POST['remarks'] ?? ''));

        $tracked = [];
        try {
            $receiptPath = $this->saveSingleUpload($_FILES['receipt_file'] ?? [], 'rc_receipt', ['pdf', 'jpg', 'jpeg', 'png'], 5, $tracked);
            if ($action === 'COMPLETED') {
                $this->completeRecord($id, $smartpdsAppNo, $remarks, $receiptPath, AuthService::id());
                $_SESSION['flash_success'] = 'Ration Card application marked Completed.';
            } elseif ($action === 'REJECTED') {
                $this->rejectRecord($id, $remarks !== '' ? $remarks : 'Rejected by Admin', AuthService::id());
                $_SESSION['flash_success'] = 'Ration Card application rejected (fee refunded if applicable).';
            } elseif ($action === 'PENDING') {
                $upd = $this->db->prepare("
                    UPDATE ration_card_applications
                    SET status = 'PENDING',
                        smartpds_app_no = NULL,
                        completed_at = NULL,
                        remarks = NULL,
                        updated_at = NOW()
                    WHERE id = ? AND status IN ('COMPLETED', 'IN_PROCESS', 'REJECTED')
                ");
                $upd->execute([$id]);
                $_SESSION['flash_success'] = 'Ration Card application moved back to Pending queue.';
            } else {
                throw new Exception('Invalid status action.');
            }
        } catch (\Throwable $e) {
            foreach ($tracked as $f) {
                @unlink($f);
            }
            $_SESSION['flash_error'] = $e->getMessage();
        }

        header('Location: /services/ration-card/list');
        exit;
    }

    /**
     * GET /services/ration-card/extension (Admin 1-click ZIP download of Smart PDS Auto-Pilot Extension)
     */
    public function downloadExtension(): void
    {
        if (!AuthService::check() || !AuthService::isAdmin()) {
            http_response_code(403);
            exit('Admin access required.');
        }

        $extDir = dirname(__DIR__, 2) . '/extension/smartpds-ration-auto-pilot';
        if (!is_dir($extDir) || !class_exists(\ZipArchive::class)) {
            $_SESSION['flash_error'] = 'Extension folder or PHP ZipArchive not available.';
            header('Location: /services/ration-card/list');
            exit;
        }

        $tmpZip = sys_get_temp_dir() . '/smartpds_ration_auto_pilot_' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            $_SESSION['flash_error'] = 'Could not create extension zip.';
            header('Location: /services/ration-card/list');
            exit;
        }

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($extDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $relPath = str_replace('\\', '/', substr($file->getPathname(), strlen($extDir) + 1));
                $zip->addFile($file->getPathname(), 'smartpds-ration-auto-pilot/' . $relPath);
            }
        }
        $zip->close();

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="welcome-bihar-smartpds-auto-pilot.zip"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    }

    private function completeRecord(int $id, string $smartpdsAppNo, string $remarks, ?string $receiptPath, ?int $actorId): void
    {
        $stmt = $this->db->prepare("SELECT * FROM ration_card_applications WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception('Application not found.');
        }

        $upd = $this->db->prepare("
            UPDATE ration_card_applications
            SET status = 'COMPLETED',
                smartpds_app_no = COALESCE(NULLIF(?, ''), smartpds_app_no),
                remarks = COALESCE(NULLIF(?, ''), remarks),
                receipt_file = COALESCE(?, receipt_file),
                processed_by = ?,
                completed_at = NOW(),
                updated_at = NOW()
            WHERE id = ?
        ");
        $upd->execute([$smartpdsAppNo, $remarks, $receiptPath, $actorId, $id]);

        try {
            NotificationService::notify(
                (int)$row['user_id'],
                'Ration Card Submitted on Smart PDS',
                "Application {$row['app_ref']} ({$row['hof_name']}) completed." . ($smartpdsAppNo !== '' ? " App No: {$smartpdsAppNo}" : ''),
                '/services/ration-card/list'
            );
        } catch (\Throwable $e) {}
    }

    private function rejectRecord(int $id, string $reason, ?int $actorId): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT * FROM ration_card_applications WHERE id = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new Exception('Application not found.');
            }
            if ($row['status'] === 'COMPLETED') {
                throw new Exception('Completed application cannot be rejected.');
            }

            $fee = (float)($row['fee_charged'] ?? 0);
            $shouldRefund = ($fee > 0 && (int)($row['is_refunded'] ?? 0) === 0);

            if ($shouldRefund) {
                WalletService::credit(
                    (int)$row['user_id'],
                    $fee,
                    'REFUND_CREDIT',
                    'RATION_CARD',
                    (string)$row['app_ref'],
                    'RC_REFUND_' . $row['app_ref'],
                    'Refund: Rejected Ration Card (' . $row['hof_name'] . ')',
                    'रिफंड: अस्वीकृत राशन कार्ड (' . $row['hof_name'] . ')',
                    $reason,
                    $actorId
                );
            }

            $upd = $this->db->prepare("
                UPDATE ration_card_applications
                SET status = 'REJECTED',
                    remarks = ?,
                    is_refunded = ?,
                    processed_by = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $upd->execute([$reason, $shouldRefund ? 1 : (int)$row['is_refunded'], $actorId, $id]);
            $this->db->commit();

            try {
                NotificationService::notify(
                    (int)$row['user_id'],
                    'Ration Card Rejected',
                    "Application {$row['app_ref']} ({$row['hof_name']}) rejected: {$reason}",
                    '/services/ration-card/list'
                );
            } catch (\Throwable $e) {}
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ==================== CHROME EXTENSION WORKER API ====================

    /**
     * GET /api/ration-card/queue
     */
    public function apiQueue(): void
    {
        $this->sendCorsHeaders('GET, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
        $status = strtoupper(trim((string)($_GET['status'] ?? '')));

        $where = [];
        $params = [];
        if ($status === 'ALL') {
            // all
        } elseif (in_array($status, ['PENDING', 'IN_PROCESS', 'COMPLETED', 'REJECTED'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        } else {
            $where[] = "status IN ('PENDING', 'IN_PROCESS')";
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $stmt = $this->db->prepare("
            SELECT *
            FROM ration_card_applications
            {$whereSql}
            ORDER BY FIELD(status, 'IN_PROCESS', 'PENDING', 'COMPLETED', 'REJECTED'), id ASC
            LIMIT {$limit}
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '') {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
            $baseUrl = ($isHttps ? 'https://' : 'http://') . $host;
        } else {
            $baseUrl = rtrim(Config::baseUrl(), '/');
        }
        $toAbs = static function (?string $rel) use ($baseUrl): ?string {
            if (!$rel) return null;
            $u = trim($rel);
            if ($u === '') return null;
            if (preg_match('#^https?://#i', $u)) return $u;
            return $baseUrl . '/' . ltrim($u, '/');
        };

        $queue = [];
        foreach ($rows as $r) {
            $form = json_decode((string)$r['form_json'], true) ?: [];
            $members = json_decode((string)$r['members_json'], true) ?: [];
            $docs = json_decode((string)$r['documents_json'], true) ?: [];

            $absDocs = [];
            foreach ($docs as $k => $v) {
                $absDocs[$k] = $toAbs(is_string($v) ? $v : null);
            }
            $groupPhotoUrl = $absDocs['family_photo'] ?? $absDocs['hof_photo'] ?? null;
            $masterDocUrl = $absDocs['merged_doc'] ?? $absDocs['address_proof'] ?? $absDocs['hof_caste_doc'] ?? null;
            $hofCasteCat = trim((string)($form['hof']['caste_category'] ?? ''));
            $isGenQueue = str_starts_with($hofCasteCat, '4-')
                || str_starts_with($hofCasteCat, '6-')
                || str_contains($hofCasteCat, 'सामान्य')
                || stripos($hofCasteCat, 'general') !== false;

            if (empty($absDocs['hof_photo']) && $groupPhotoUrl) {
                $absDocs['hof_photo'] = $groupPhotoUrl;
            }
            if (empty($absDocs['family_photo']) && $groupPhotoUrl) {
                $absDocs['family_photo'] = $groupPhotoUrl;
            }
            if (empty($absDocs['merged_doc']) && $masterDocUrl) {
                $absDocs['merged_doc'] = $masterDocUrl;
            }
            if (empty($absDocs['address_proof']) && $masterDocUrl) {
                $absDocs['address_proof'] = $masterDocUrl;
            }
            if (empty($absDocs['hof_caste_doc']) && $masterDocUrl) {
                $absDocs['hof_caste_doc'] = $masterDocUrl;
            }

            foreach ($members as &$m) {
                $m['photo_url'] = $toAbs($m['photo'] ?? null) ?: $groupPhotoUrl;
                $m['aadhaar_doc_url'] = $toAbs($m['aadhaar_doc'] ?? null) ?: $masterDocUrl;
                $m['birth_cert_doc_url'] = $toAbs($m['birth_cert_doc'] ?? null) ?: ($m['aadhaar_doc_url'] ?: $masterDocUrl);
            }
            unset($m);

            $queue[] = [
                'id'              => (int)$r['id'],
                'app_ref'         => $r['app_ref'],
                'status'          => $r['status'],
                'smartpds_app_no' => $r['smartpds_app_no'],
                'created_at'      => $r['created_at'],
                'hof_name'        => $r['hof_name'],
                'hof_aadhaar'     => $r['hof_aadhaar'],
                'hof_mobile'      => $r['hof_mobile'],
                'district'        => $r['district'],
                'sub_district'    => $r['sub_district'],
                'village'         => $r['village'],
                'members_count'   => (int)$r['members_count'],
                'hof'             => $form['hof'] ?? [],
                'address'         => $form['address'] ?? [],
                'common'          => $form['common'] ?? [],
                'members'         => $members,
                'documents'       => $absDocs,
            ];
        }

        $this->json(['success' => true, 'count' => count($queue), 'queue' => $queue]);
    }

    /**
     * POST /api/ration-card/start
     */
    public function apiStart(): void
    {
        $this->sendCorsHeaders('POST, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $input = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['success' => false, 'message' => 'Missing id'], 422);
        }

        $upd = $this->db->prepare("
            UPDATE ration_card_applications
            SET status = CASE WHEN status = 'PENDING' THEN 'IN_PROCESS' ELSE status END,
                updated_at = NOW()
            WHERE id = ?
        ");
        $upd->execute([$id]);
        $this->json(['success' => true]);
    }

    /**
     * POST /api/ration-card/complete
     */
    public function apiComplete(): void
    {
        $this->sendCorsHeaders('POST, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $input = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
        $id = (int)($input['id'] ?? 0);
        $smartpdsAppNo = strtoupper(trim((string)($input['smartpds_app_no'] ?? '')));
        $remarks = trim((string)($input['remarks'] ?? 'Completed via Smart PDS Auto-Pilot'));

        if ($id <= 0) {
            $this->json(['success' => false, 'message' => 'Missing id'], 422);
        }

        try {
            $this->completeRecord($id, $smartpdsAppNo, $remarks, null, AuthService::check() ? AuthService::id() : null);
            $this->json(['success' => true, 'smartpds_app_no' => $smartpdsAppNo]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * POST /api/ration-card/reject
     */
    public function apiReject(): void
    {
        $this->sendCorsHeaders('POST, OPTIONS');
        $this->requireWorkerOrAdminAuth();

        $input = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
        $id = (int)($input['id'] ?? 0);
        $reason = trim((string)($input['reason'] ?? $input['remarks'] ?? 'Rejected by operator'));

        if ($id <= 0) {
            $this->json(['success' => false, 'message' => 'Missing id'], 422);
        }

        try {
            $this->rejectRecord($id, $reason, AuthService::check() ? AuthService::id() : null);
            $this->json(['success' => true]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }
}
