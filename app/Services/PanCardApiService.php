<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Config;
use DateTimeImmutable;
use DomainException;
use Exception;
use PDO;

/**
 * Shared New PAN Card validation, persistence, status serialization, and webhook service.
 * Used uniformly by both the web form (PanCardController) and Partner REST API v1.
 */
class PanCardApiService
{
    public const STATES = [
        'Andaman and Nicobar Islands',
        'Andhra Pradesh',
        'Arunachal Pradesh',
        'Assam',
        'Bihar',
        'Chandigarh',
        'Chhattisgarh',
        'Dadra and Nagar Haveli and Daman and Diu',
        'Delhi',
        'Goa',
        'Gujarat',
        'Haryana',
        'Himachal Pradesh',
        'Jammu and Kashmir',
        'Jharkhand',
        'Karnataka',
        'Kerala',
        'Ladakh',
        'Lakshadweep',
        'Madhya Pradesh',
        'Maharashtra',
        'Manipur',
        'Meghalaya',
        'Mizoram',
        'Nagaland',
        'Odisha',
        'Puducherry',
        'Punjab',
        'Rajasthan',
        'Sikkim',
        'Tamil Nadu',
        'Telangana',
        'Tripura',
        'Uttar Pradesh',
        'Uttarakhand',
        'West Bengal',
    ];

    public const GENDERS = ['Male', 'Female', 'Transgender'];
    public const GUARDIAN_TYPES = ['FATHER', 'MOTHER'];

    private const STATE_ALIASES = [
        'orissa' => 'Odisha',
        'pondicherry' => 'Puducherry',
        'andaman & nicobar islands' => 'Andaman and Nicobar Islands',
        'andaman and nicobar' => 'Andaman and Nicobar Islands',
        'jammu & kashmir' => 'Jammu and Kashmir',
        'dadra & nagar haveli and daman & diu' => 'Dadra and Nagar Haveli and Daman and Diu',
        'nct of delhi' => 'Delhi',
        'new delhi' => 'Delhi',
    ];

    /**
     * Load active PAN Card data_type configuration and fee settings.
     *
     * @return array{data_type_id: int, enabled: bool, fee: float, distributor_commission: float}
     */
    public static function getServiceConfig(PDO $db): array
    {
        $row = $db->query("
            SELECT id, fee_amount, distributor_commission, is_active
            FROM data_types
            WHERE code = 'pan_card'
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);

        $dataTypeId = $row ? (int)$row['id'] : 5;
        $enabled = $row ? ((int)($row['is_active'] ?? 1) === 1) : true;
        $fee = ($row && (float)$row['fee_amount'] > 0) ? round((float)$row['fee_amount'], 2) : 107.00;
        $distCommission = ($row && isset($row['distributor_commission'])) ? round((float)$row['distributor_commission'], 2) : 5.00;

        return [
            'data_type_id'           => $dataTypeId,
            'enabled'                => $enabled,
            'fee'                    => $fee,
            'distributor_commission' => $distCommission,
        ];
    }

    /**
     * Calculate applicant age at today's apply date from DD-MM-YYYY, DD/MM/YYYY, or YYYY-MM-DD.
     */
    public static function calculateAgeAtApplyDate(string $dobStr): ?int
    {
        $dt = self::parseDobDate($dobStr);
        if (!$dt) {
            return null;
        }
        $today = new DateTimeImmutable('today');
        if ($dt > $today) {
            return null;
        }
        return (int)$dt->diff($today)->y;
    }

    /**
     * Parse DD-MM-YYYY, DD/MM/YYYY, or YYYY-MM-DD strictly into DateTimeImmutable.
     */
    private static function parseDobDate(string $rawDob): ?DateTimeImmutable
    {
        $clean = trim(str_replace('/', '-', $rawDob));
        if ($clean === '') {
            return null;
        }

        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $clean, $m)) {
            $dt = DateTimeImmutable::createFromFormat('!d-m-Y', $clean);
            return ($dt && $dt->format('d-m-Y') === $clean) ? $dt : null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $clean, $m)) {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $clean);
            return ($dt && $dt->format('Y-m-d') === $clean) ? $dt : null;
        }

        return null;
    }

    /**
     * Normalize DOB into canonical DD-MM-YYYY format used by PAN web portal and UTI Extension.
     *
     * @throws Exception
     */
    public static function normalizeDob(string $rawDob): string
    {
        $dt = self::parseDobDate($rawDob);
        if (!$dt) {
            throw new Exception('Valid DATE OF BIRTH is required in DD-MM-YYYY or YYYY-MM-DD format.');
        }
        if ($dt > new DateTimeImmutable('today')) {
            throw new Exception('DATE OF BIRTH cannot be a future date.');
        }
        return $dt->format('d-m-Y');
    }

    /**
     * Normalize gender codes (M/F/T/Male/Female/Transgender) into canonical labels.
     *
     * @throws Exception
     */
    public static function normalizeGender(string $raw): string
    {
        return match (strtolower(trim($raw))) {
            'm', 'male' => 'Male',
            'f', 'female' => 'Female',
            't', 'tg', 'transgender', 'other' => 'Transgender',
            default => throw new Exception('Please provide a valid GENDER (Male, Female, or Transgender).'),
        };
    }

    /**
     * Match incoming state name against canonical Indian States/UTs (case-insensitive).
     *
     * @throws Exception
     */
    public static function normalizeState(string $raw): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($raw)) ?? '';
        if ($clean === '') {
            throw new Exception('Please select STATE.');
        }

        $lower = strtolower($clean);
        if (isset(self::STATE_ALIASES[$lower])) {
            return self::STATE_ALIASES[$lower];
        }

        foreach (self::STATES as $canonical) {
            if (strtolower($canonical) === $lower) {
                return $canonical;
            }
        }

        throw new Exception("Unsupported STATE '{$clean}'. Query GET /api/v1/pan-card/meta for the supported states list.");
    }

    /**
     * Validate and normalize all New PAN Card fields from web form or Partner API input.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws Exception
     */
    public static function validateAndNormalizePayload(
        array $input,
        string $photoPath,
        string $sigPath,
        string $aadharPath,
        ?string $panFormPath
    ): array {
        // Support optional nested `applicant` or `address` objects cleanly while letting top-level keys win.
        $merged = array_merge(
            is_array($input['address'] ?? null) ? $input['address'] : [],
            is_array($input['applicant'] ?? null) ? $input['applicant'] : [],
            $input
        );

        $fullName = trim((string)($merged['full_name'] ?? ''));
        $gender = self::normalizeGender((string)($merged['gender'] ?? ''));
        $dob = self::normalizeDob((string)($merged['dob'] ?? ''));
        $state = self::normalizeState((string)($merged['state'] ?? ''));
        $aadhaarNo = preg_replace('/\D/', '', (string)($merged['aadhaar_no'] ?? $merged['aadhar_no'] ?? '')) ?? '';
        $mobileNo = preg_replace('/\D/', '', (string)($merged['mobile_no'] ?? $merged['mobile'] ?? $merged['phone_no'] ?? '')) ?? '';
        $emailId = strtolower(trim((string)($merged['email_id'] ?? $merged['email'] ?? '')));
        $fatherName = trim((string)($merged['father_name'] ?? ''));
        $motherName = trim((string)($merged['mother_name'] ?? ''));
        $husbandName = trim((string)($merged['husband_name'] ?? ''));
        $village = trim((string)($merged['village'] ?? ''));
        $postOffice = trim((string)($merged['post_office'] ?? ''));
        $blockName = trim((string)($merged['block_name'] ?? $merged['block'] ?? ''));
        $districtName = trim((string)($merged['district_name'] ?? $merged['district'] ?? ''));
        $pincode = preg_replace('/\D/', '', (string)($merged['pincode'] ?? '')) ?? '';

        $minorGuardianType = strtoupper(trim((string)($merged['minor_guardian_type'] ?? 'FATHER')));
        if (!in_array($minorGuardianType, self::GUARDIAN_TYPES, true)) {
            $minorGuardianType = 'FATHER';
        }
        $fatherAadhaarNo = preg_replace('/\D/', '', (string)($merged['father_aadhaar_no'] ?? $merged['guardian_aadhaar_no'] ?? '')) ?? '';

        $ageAtApply = self::calculateAgeAtApplyDate($dob);
        $isMinorApplicant = ($ageAtApply !== null && $ageAtApply < 18);

        if (mb_strlen($fullName) < 2) {
            throw new Exception('FULL NAME is required (minimum 2 characters).');
        }
        if (strlen($aadhaarNo) !== 12) {
            throw new Exception('AADHAAR NO must be exactly 12 digits.');
        }
        if (strlen($mobileNo) !== 10) {
            throw new Exception('MOBILE NO must be exactly 10 digits.');
        }
        if ($emailId === '' || !filter_var($emailId, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Valid EMAIL ID is required to deliver E-Pan Card.');
        }
        if (mb_strlen($fatherName) < 2) {
            throw new Exception('FATHER NAME is required.');
        }
        if (mb_strlen($motherName) < 2) {
            throw new Exception('MOTHER NAME is required.');
        }
        if ($village === '') {
            throw new Exception('VILLAGE is required.');
        }
        if ($postOffice === '') {
            throw new Exception('POST OFFICE is required.');
        }
        if ($blockName === '') {
            throw new Exception('BLOCK NAME is required.');
        }
        if ($districtName === '') {
            throw new Exception('DISTRICT NAME is required.');
        }
        if (strlen($pincode) !== 6) {
            throw new Exception('PINCODE must be exactly 6 digits.');
        }
        if ($isMinorApplicant && strlen($fatherAadhaarNo) !== 12) {
            $guardianLabel = ($minorGuardianType === 'MOTHER') ? 'MOTHER' : 'FATHER';
            throw new Exception("Minor Case (Age under 18): {$guardianLabel} AADHAAR NO must be exactly 12 digits.");
        }

        return [
            'full_name'           => $fullName,
            'gender'              => $gender,
            'dob'                 => $dob,
            'state'               => $state,
            'aadhaar_no'          => $aadhaarNo,
            'mobile_no'           => $mobileNo,
            'email_id'            => $emailId,
            'father_name'         => $fatherName,
            'mother_name'         => $motherName,
            'husband_name'        => $husbandName,
            'village'             => $village,
            'post_office'         => $postOffice,
            'block_name'          => $blockName,
            'district_name'       => $districtName,
            'pincode'             => $pincode,
            'is_minor'            => $isMinorApplicant,
            'minor_guardian_type' => $isMinorApplicant ? $minorGuardianType : '',
            'father_aadhaar_no'   => $isMinorApplicant ? $fatherAadhaarNo : '',
            'field_data' => [
                'full_name'           => $fullName,
                'gender'              => $gender,
                'dob'                 => $dob,
                'state'               => $state,
                'aadhaar_no'          => $aadhaarNo,
                'mobile_no'           => $mobileNo,
                'email_id'            => $emailId,
                'father_name'         => $fatherName,
                'mother_name'         => $motherName,
                'husband_name'        => $husbandName,
                'village'             => $village,
                'post_office'         => $postOffice,
                'block_name'          => $blockName,
                'district_name'       => $districtName,
                'pincode'             => $pincode,
                'photo'               => $photoPath,
                'signature'           => $sigPath,
                'aadhar_card'         => $aadharPath,
                'pan_form'            => (string)($panFormPath ?? ''),
                'is_minor'            => $isMinorApplicant ? '1' : '0',
                'minor_guardian_type' => $isMinorApplicant ? $minorGuardianType : '',
                'father_aadhaar_no'   => $isMinorApplicant ? $fatherAadhaarNo : '',
            ],
        ];
    }

    /**
     * Resolve district_id, block_id, and assigned operator via StaffRoutingService.
     *
     * @param array<string, mixed> $submitterUser
     * @return array{district_id: int, block_id: int, assigned_operator_id: ?int, assignment_method: string}
     */
    private static function resolveLocationAndRouting(
        PDO $db,
        string $districtName,
        string $blockName,
        array $submitterUser
    ): array {
        $resolvedDistId = null;
        if ($districtName !== '') {
            $dStmt = $db->prepare("SELECT id FROM districts WHERE name LIKE ? OR name_hi LIKE ? LIMIT 1");
            $dStmt->execute(['%' . $districtName . '%', '%' . $districtName . '%']);
            $resolvedDistId = $dStmt->fetchColumn() ?: null;
        }
        if (!$resolvedDistId && !empty($submitterUser['profile_district_id'])) {
            $resolvedDistId = (int)$submitterUser['profile_district_id'];
        }
        if (!$resolvedDistId) {
            $resolvedDistId = (int)($db->query("SELECT id FROM districts LIMIT 1")->fetchColumn() ?: 1);
        }

        $resolvedBlockId = null;
        if ($blockName !== '' && $resolvedDistId) {
            $bStmt = $db->prepare("SELECT id FROM blocks WHERE district_id = ? AND (name LIKE ? OR name_hi LIKE ?) LIMIT 1");
            $bStmt->execute([$resolvedDistId, '%' . $blockName . '%', '%' . $blockName . '%']);
            $resolvedBlockId = $bStmt->fetchColumn() ?: null;
        }
        if (!$resolvedBlockId && $blockName !== '') {
            $bAnyStmt = $db->prepare("SELECT id, district_id FROM blocks WHERE name LIKE ? OR name_hi LIKE ? LIMIT 1");
            $bAnyStmt->execute(['%' . $blockName . '%', '%' . $blockName . '%']);
            $bRow = $bAnyStmt->fetch(PDO::FETCH_ASSOC);
            if ($bRow) {
                $resolvedBlockId = (int)$bRow['id'];
                $resolvedDistId = (int)$bRow['district_id'];
            }
        }
        if (!$resolvedBlockId && !empty($submitterUser['profile_block_id'])) {
            $resolvedBlockId = (int)$submitterUser['profile_block_id'];
        }
        if (!$resolvedBlockId) {
            $bFallback = $db->prepare("SELECT id FROM blocks WHERE district_id = ? LIMIT 1");
            $bFallback->execute([$resolvedDistId]);
            $resolvedBlockId = (int)($bFallback->fetchColumn() ?: 1);
        }

        $assignedOperatorId = StaffRoutingService::resolveOperatorForApplication(
            (int)$resolvedDistId,
            (int)$resolvedBlockId,
            'PAN_CARD',
            $db
        );

        return [
            'district_id'          => (int)$resolvedDistId,
            'block_id'             => (int)$resolvedBlockId,
            'assigned_operator_id' => $assignedOperatorId ?: null,
            'assignment_method'    => $assignedOperatorId ? 'AUTO' : 'UNASSIGNED',
        ];
    }

    /**
     * Persist a validated New PAN Card (or Correction) application inside an atomic DB transaction.
     *
     * @param PDO $db
     * @param array<string, mixed> $norm Validated output from validateAndNormalizePayload().
     * @param array<string, mixed> $submitter Submitter user record (`id`, `role`, `name`, `parent_distributor_id`, `profile_district_id`, `profile_block_id`).
     * @param array<string, mixed> $options Optional controls (`data_type_id`, `fee`, `dist_commission`, `skip_wallet_debit`, `correction`, `extra_fields`, `partner_id`, `external_ref`, `callback_url`).
     * @return array<string, mixed>
     * @throws Exception|DomainException
     */
    public static function persistApplication(
        PDO $db,
        array $norm,
        array $submitter,
        array $options = []
    ): array {
        $userId = (int)$submitter['id'];
        $userRole = (string)($submitter['role'] ?? 'USER');
        $panDataTypeId = (int)($options['data_type_id'] ?? self::getServiceConfig($db)['data_type_id']);
        $correction = !empty($options['correction']);
        $extraFields = is_array($options['extra_fields'] ?? null) ? $options['extra_fields'] : [];
        $fee = max(0.00, round((float)($options['fee'] ?? 0.00), 2));
        $skipWalletDebit = !empty($options['skip_wallet_debit']) || ($fee <= 0.00);
        $partnerId = !empty($options['partner_id']) ? (int)$options['partner_id'] : null;
        $externalRef = trim((string)($options['external_ref'] ?? ''));
        $callbackUrl = trim((string)($options['callback_url'] ?? ''));

        if (!$skipWalletDebit) {
            $currentBalance = WalletService::getBalance($userId);
            if ($currentBalance < $fee) {
                throw new Exception(
                    "Insufficient wallet balance (Available: ₹" . number_format($currentBalance, 2)
                    . ", Required: ₹" . number_format($fee, 2) . "). Please recharge your wallet first."
                );
            }
        }

        $label = $correction ? 'PAN Correction' : 'New Pan Card';
        $appRef = ($correction ? 'WB-COR-' : 'WB-') . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

        $parentDistributorId = !empty($submitter['parent_distributor_id']) ? (int)$submitter['parent_distributor_id'] : null;
        $distCommission = (float)($options['dist_commission'] ?? 5.00);
        if ($userRole === 'DISTRIBUTOR') {
            $parentDistributorId = $userId;
            $distCommission = 5.00;
        } elseif ($parentDistributorId) {
            $rateStmt = $db->prepare("
                SELECT r.amount
                FROM users u
                LEFT JOIN distributor_rates r ON r.user_id = u.id
                WHERE u.id = ? AND u.role = 'DISTRIBUTOR' AND u.status = 'ACTIVE'
            ");
            $rateStmt->execute([$parentDistributorId]);
            $distRow = $rateStmt->fetch(PDO::FETCH_ASSOC);
            if (!$distRow || $userRole === 'ADMIN' || $parentDistributorId === $userId) {
                $parentDistributorId = null;
            }
            $distCommission = (float)($distRow['amount'] ?? $distCommission);
        }
        if ($correction && isset($options['correction_commission'])) {
            $distCommission = (float)$options['correction_commission'];
        }

        $db->beginTransaction();
        try {
            // Serialize duplicate check using FOR UPDATE lock on PAN data_type
            $lockStmt = $db->prepare("SELECT id FROM data_types WHERE id = ? AND code = 'pan_card' FOR UPDATE");
            $lockStmt->execute([$panDataTypeId]);
            if (!$lockStmt->fetchColumn()) {
                throw new DomainException('PAN service unavailable.');
            }

            if ($correction && !empty($extraFields['existing_pan'])) {
                $dupStmt = $db->prepare("
                    SELECT a.id FROM applications a
                    JOIN application_field_values f ON f.application_id = a.id AND f.field_name = 'existing_pan'
                    WHERE a.data_type_id = ? AND a.app_ref LIKE 'WB-COR-%' AND f.field_value = ?
                      AND a.status NOT IN ('REJECTED','COMPLETED') AND a.is_refunded = 0
                    LIMIT 1
                ");
                $dupStmt->execute([$panDataTypeId, $extraFields['existing_pan']]);
                if ($dupStmt->fetchColumn()) {
                    throw new DomainException('इस PAN का करेक्शन पहले से चल रहा है। नई फीस नहीं काटी गई।', 409);
                }
            } else {
                $dupStmt = $db->prepare("
                    SELECT id FROM applications
                    WHERE data_type_id = ? AND applicant_identifier = ?
                      AND app_ref NOT LIKE 'WB-COR-%' AND status <> 'REJECTED' AND is_refunded = 0
                    LIMIT 1
                ");
                $dupStmt->execute([$panDataTypeId, $norm['aadhaar_no']]);
                if ($dupStmt->fetchColumn()) {
                    throw new DomainException('इस आधार पर नया PAN आवेदन पहले से दर्ज है। नई फीस नहीं काटी गई।', 409);
                }
            }

            if (!$skipWalletDebit) {
                WalletService::debit(
                    $userId,
                    $fee,
                    'APPLICATION_FEE_DEBIT',
                    'APPLICATION',
                    $appRef,
                    'PANCARD_DEBIT_' . $appRef . '_' . time(),
                    "{$label} Application Fee (Ref: {$appRef})",
                    "{$label} आवेदन शुल्क (Ref: {$appRef})",
                    "Pan card application for {$norm['full_name']} ({$norm['aadhaar_no']})",
                    $userId
                );
            }

            $routing = self::resolveLocationAndRouting($db, $norm['district_name'], $norm['block_name'], $submitter);

            $insApp = $db->prepare("
                INSERT INTO applications (
                    app_ref, external_ref, user_id, partner_id, distributor_id, data_type_id, application_code,
                    assigned_operator_id, assigned_at, assignment_method,
                    district_id, block_id, applicant_name, applicant_mobile, applicant_identifier,
                    fee_debited, commission_credited, status, remarks, callback_url, is_locked, created_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, 'PAN_CARD',
                    ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, 'PENDING', ?, ?, 1, NOW(), NOW()
                )
            ");
            $insApp->execute([
                $appRef,
                $externalRef !== '' ? $externalRef : null,
                $userId,
                $partnerId,
                $parentDistributorId,
                $panDataTypeId,
                $routing['assigned_operator_id'],
                $routing['assigned_operator_id'] ? date('Y-m-d H:i:s') : null,
                $routing['assignment_method'],
                $routing['district_id'],
                $routing['block_id'],
                $norm['full_name'],
                $norm['mobile_no'],
                $norm['aadhaar_no'],
                $skipWalletDebit ? 0.00 : $fee,
                $parentDistributorId ? $distCommission : 0.00,
                "{$label} - Village: {$norm['village']}, PO: {$norm['post_office']}, Block: {$norm['block_name']}, Dist: {$norm['district_name']}, PIN: {$norm['pincode']}",
                $callbackUrl !== '' ? $callbackUrl : null,
            ]);
            $appId = (int)$db->lastInsertId();

            if ($routing['assigned_operator_id']) {
                StaffRoutingService::recordAssignment(
                    $appId,
                    (int)$routing['assigned_operator_id'],
                    'PAN_CARD',
                    'AUTO',
                    $userId,
                    "Automatic staff routing for {$label}",
                    $db
                );
            }

            $fieldData = $norm['field_data'];
            if ($correction && !empty($extraFields)) {
                $fieldData += $extraFields;
            }

            $cfStmt = $db->prepare("SELECT field_name, id FROM application_code_fields WHERE application_code = 'PAN_CARD'");
            $cfStmt->execute();
            $codeFieldMap = $cfStmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

            $insFv = $db->prepare("
                INSERT INTO application_field_values (application_id, field_id, code_field_id, field_name, field_value, created_at)
                VALUES (?, NULL, ?, ?, ?, NOW())
            ");
            foreach ($fieldData as $fKey => $fVal) {
                $insFv->execute([$appId, $codeFieldMap[$fKey] ?? null, (string)$fKey, (string)$fVal]);
            }

            $db->prepare("
                INSERT INTO application_status_history (
                    application_id, from_status, to_status, actor_user_id, actor_name, actor_role, remarks, created_at
                ) VALUES (
                    ?, 'NONE', 'PENDING', ?, ?, ?, ?, NOW()
                )
            ")->execute([
                $appId,
                $userId,
                (string)($submitter['name'] ?? 'Partner API'),
                $userRole,
                $partnerId !== null
                    ? "{$label} submitted via Partner API. Queued for portal processing."
                    : "{$label} submitted. Pending operator verification.",
            ]);

            if ($partnerId !== null) {
                $db->prepare("
                    UPDATE pan_card_api_partners
                    SET requests_count = requests_count + 1,
                        last_used_at = NOW()
                    WHERE id = ?
                ")->execute([$partnerId]);
            }

            AuditService::log(
                $partnerId !== null ? 'PARTNER_PANCARD_SUBMITTED' : 'PANCARD_APPLICATION_SUBMITTED',
                'APPLICATION',
                (string)$appId,
                [
                    'app_ref'        => $appRef,
                    'external_ref'   => $externalRef !== '' ? $externalRef : null,
                    'partner_id'     => $partnerId,
                    'applicant_name' => $norm['full_name'],
                    'aadhaar_no'     => $norm['aadhaar_no'],
                    'mobile_no'      => $norm['mobile_no'],
                    'fee_debited'    => $skipWalletDebit ? 0.00 : $fee,
                ],
                $userId,
                $userRole
            );

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return [
            'id'             => $appId,
            'app_ref'        => $appRef,
            'external_ref'   => $externalRef !== '' ? $externalRef : null,
            'status'         => 'PENDING',
            'is_minor'       => (bool)$norm['is_minor'],
            'fee_charged'    => $skipWalletDebit ? 0.00 : $fee,
            'wallet_balance' => WalletService::getBalance($userId),
        ];
    }

    /**
     * Extract UTI coupon / acknowledgment number if recorded in remarks or portal_tracking_json.
     */
    public static function extractUtiCoupon(string $remarks, ?string $portalTrackingJson = null): ?string
    {
        if ($portalTrackingJson) {
            $decoded = json_decode($portalTrackingJson, true);
            if (is_array($decoded)) {
                foreach (['uti_ref_no', 'coupon_no', 'ack_no'] as $k) {
                    if (!empty($decoded[$k]) && is_string($decoded[$k])) {
                        return trim($decoded[$k]);
                    }
                }
            }
        }
        if (preg_match('/\(Ref:\s*([A-Za-z0-9_-]+)\)/i', $remarks, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * Build a consistent API / Webhook status representation for a PAN Card application.
     *
     * @param array<string, mixed> $row Row from `applications`.
     * @param array<string, string> $fields Key/value map from `application_field_values`.
     * @return array<string, mixed>
     */
    public static function serializeStatusPayload(array $row, array $fields, string $baseUrl): array
    {
        $objectionRaw = $fields['pan_objection'] ?? '';
        $objectionObj = $objectionRaw !== '' ? json_decode($objectionRaw, true) : null;
        $hasObjection = is_array($objectionObj) && !empty($objectionObj['docs']);

        $receiptRel = trim((string)($row['result_file'] ?? ($fields['receiving'] ?? '')));
        $receiptUrl = $receiptRel !== ''
            ? rtrim($baseUrl, '/') . '/api/v1/pan-card/receipt?app_ref=' . urlencode((string)$row['app_ref'])
            : null;

        return [
            'id'               => (int)$row['id'],
            'app_ref'          => $row['app_ref'],
            'external_ref'     => $row['external_ref'] ?? null,
            'status'           => $row['status'],
            'applicant_name'   => $row['applicant_name'] ?: ($fields['full_name'] ?? ''),
            'aadhaar_no'       => $row['applicant_identifier'] ?: ($fields['aadhaar_no'] ?? ''),
            'mobile_no'        => $row['applicant_mobile'] ?: ($fields['mobile_no'] ?? ''),
            'email_id'         => $fields['email_id'] ?? '',
            'state'            => $fields['state'] ?? '',
            'district_name'    => $fields['district_name'] ?? '',
            'block_name'       => $fields['block_name'] ?? '',
            'is_minor'         => ($fields['is_minor'] ?? '0') === '1',
            'uti_coupon_no'    => self::extractUtiCoupon((string)($row['remarks'] ?? ''), $row['portal_tracking_json'] ?? null),
            'has_objection'    => $hasObjection,
            'objection'        => $hasObjection ? [
                'docs'   => array_values((array)$objectionObj['docs']),
                'reason' => (string)($objectionObj['reason'] ?? ''),
            ] : null,
            'remarks'          => $row['remarks'] ?? null,
            'admin_remarks'    => $row['admin_remarks'] ?? null,
            'rejection_reason' => $row['rejection_reason'] ?? null,
            'has_receipt'      => $receiptRel !== '',
            'receipt_url'      => $receiptUrl,
            'fee_charged'      => (float)($row['fee_debited'] ?? 0),
            'is_refunded'      => (int)($row['is_refunded'] ?? 0) === 1,
            'completed_at'     => $row['completed_at'] ?? null,
            'created_at'       => $row['created_at'] ?? null,
            'updated_at'       => $row['updated_at'] ?? null,
        ];
    }

    /**
     * Dispatch a non-blocking webhook event when a Partner PAN Card application changes state.
     */
    public static function dispatchPartnerWebhook(PDO $db, int $appId, string $event): void
    {
        try {
            $stmt = $db->prepare("
                SELECT a.*, p.webhook_url AS partner_webhook_url
                FROM applications a
                LEFT JOIN pan_card_api_partners p ON p.id = a.partner_id
                WHERE a.id = ? AND (a.partner_id IS NOT NULL OR (a.callback_url IS NOT NULL AND a.callback_url <> ''))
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
            if ($targetUrl === '' || !PartnerApiHelper::isSafeWebhookUrl($targetUrl)) {
                return;
            }

            $fvStmt = $db->prepare("
                SELECT field_name, field_value
                FROM application_field_values
                WHERE application_id = ? AND field_name IN ('full_name','aadhaar_no','mobile_no','email_id','state','district_name','block_name','is_minor','pan_objection','receiving')
            ");
            $fvStmt->execute([$appId]);
            $fields = $fvStmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

            $baseUrl = rtrim(Config::baseUrl(), '/');
            $payload = ['event' => $event] + self::serializeStatusPayload($row, $fields, $baseUrl);
            PartnerApiHelper::postWebhookJson($targetUrl, $event, $payload);
        } catch (\Throwable $e) {
            error_log('PAN Partner webhook dispatch failed: ' . $e->getMessage());
        }
    }
}
