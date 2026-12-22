<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Services\AuthService;
use App\Services\PanCardApiService;
use App\Services\PartnerApiHelper;
use App\Services\WalletService;
use DomainException;
use Exception;
use PDO;

/**
 * External Website Partner REST API (v1) + Admin API Key & Docs Management
 * for New PAN Card Applications (`PAN_CARD`).
 */
class PartnerPanApiController
{
    private const PARTNER_TABLE = 'pan_card_api_partners';
    private const ADMIN_ROUTE = '/admin/pan-card-api';
    private const KEY_PREFIX = 'wb_pan_live_';

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Authenticate external partner key and load live PAN Card configuration.
     *
     * @param array<string, mixed> $bodyInput
     * @return array<string, mixed>
     */
    private function authenticatePartner(array $bodyInput = []): array
    {
        $cfg = PanCardApiService::getServiceConfig($this->db);
        $partner = PartnerApiHelper::authenticatePartner(
            $this->db,
            self::PARTNER_TABLE,
            (float)$cfg['fee'],
            (bool)$cfg['enabled'],
            $bodyInput
        );
        $partner['service_cfg'] = $cfg;
        return $partner;
    }

    // ==================== EXTERNAL PARTNER REST API v1 ====================

    /**
     * GET /api/v1/pan-card/meta
     * Return fee, wallet balance, upload constraints, minor case rules, and canonical state/gender masters.
     */
    public function meta(): void
    {
        PartnerApiHelper::sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $bal = WalletService::getBalance((int)$partner['resolved_user_id']);

        PartnerApiHelper::jsonResponse([
            'success' => true,
            'data'    => [
                'service_enabled'     => (bool)$partner['service_enabled'],
                'partner_name'        => $partner['partner_name'],
                'fee_per_application' => (float)$partner['effective_fee'],
                'wallet_balance'      => $bal,
                'upload_limits'       => [
                    'photo_max_mb'         => 2,
                    'photo_types'          => ['jpg', 'jpeg', 'png'],
                    'signature_max_mb'     => 2,
                    'signature_types'      => ['jpg', 'jpeg', 'png'],
                    'aadhar_card_max_mb'   => 2,
                    'aadhar_card_types'    => ['pdf', 'jpg', 'jpeg', 'png'],
                    'pan_form_required'    => false,
                    'pan_form_max_mb'      => 2,
                    'pan_form_types'       => ['pdf', 'jpg', 'jpeg', 'png'],
                ],
                'minor_rules' => [
                    'age_below'       => 18,
                    'required_fields' => ['father_aadhaar_no'],
                    'optional_fields' => ['minor_guardian_type'],
                ],
                'masters' => [
                    'states'         => PanCardApiService::STATES,
                    'genders'        => PanCardApiService::GENDERS,
                    'guardian_types' => PanCardApiService::GUARDIAN_TYPES,
                ],
            ],
        ]);
    }

    /**
     * GET /api/v1/pan-card/balance
     */
    public function balance(): void
    {
        PartnerApiHelper::sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $uid = (int)$partner['resolved_user_id'];

        PartnerApiHelper::jsonResponse([
            'success' => true,
            'data'    => [
                'partner_name'        => $partner['partner_name'],
                'linked_user_id'      => $uid,
                'wallet_balance'      => WalletService::getBalance($uid),
                'fee_per_application' => (float)$partner['effective_fee'],
            ],
        ]);
    }

    /**
     * POST /api/v1/pan-card/apply
     * Accept external website New PAN Card submissions (JSON+Base64 or Multipart Form)
     * into Welcome Bihar's portal & UTI Auto-Pilot queue.
     */
    public function apply(): void
    {
        PartnerApiHelper::sendCors('POST, OPTIONS');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            PartnerApiHelper::jsonResponse(['success' => false, 'message' => 'Method Not Allowed. Use POST.'], 405);
        }

        $input = PartnerApiHelper::parseRequestBody(['applicant', 'address']);
        $partner = $this->authenticatePartner($input);
        $cfg = $partner['service_cfg'];

        if (!$partner['service_enabled'] && $partner['resolved_role'] !== 'ADMIN') {
            PartnerApiHelper::jsonResponse(['success' => false, 'message' => 'New PAN Card service is currently disabled by Administrator.'], 503);
        }

        $externalRef = trim((string)($input['external_ref'] ?? ''));
        $callbackUrl = trim((string)($input['callback_url'] ?? ''));
        if ($callbackUrl !== '' && !PartnerApiHelper::isSafeWebhookUrl($callbackUrl)) {
            PartnerApiHelper::jsonResponse(['success' => false, 'message' => 'Invalid or unsafe callback_url (must be public http/https URL).'], 422);
        }

        if ($externalRef !== '') {
            $dupStmt = $this->db->prepare("
                SELECT id, app_ref, status, remarks, created_at
                FROM applications
                WHERE partner_id = ? AND external_ref = ? AND (application_code = 'PAN_CARD' OR data_type_id = ?)
                LIMIT 1
            ");
            $dupStmt->execute([(int)$partner['id'], $externalRef, (int)$cfg['data_type_id']]);
            $existing = $dupStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                PartnerApiHelper::jsonResponse([
                    'success'   => false,
                    'duplicate' => true,
                    'message'   => "Duplicate external_ref '{$externalRef}' already submitted.",
                    'data'      => [
                        'id'           => (int)$existing['id'],
                        'app_ref'      => $existing['app_ref'],
                        'external_ref' => $externalRef,
                        'status'       => $existing['status'],
                        'remarks'      => $existing['remarks'],
                        'created_at'   => $existing['created_at'],
                    ],
                ], 409);
            }
        }

        $trackedFiles = [];
        try {
            $subDir = 'pancard/' . date('Y/m');

            $photoB64 = (string)($input['photo_base64'] ?? (is_string($input['photo'] ?? null) ? $input['photo'] : ''));
            $sigB64 = (string)($input['signature_base64'] ?? (is_string($input['signature'] ?? null) ? $input['signature'] : ''));
            $aadharB64 = (string)($input['aadhar_card_base64']
                ?? $input['aadhaar_card_base64']
                ?? (is_string($input['aadhar_card'] ?? null) ? $input['aadhar_card'] : (is_string($input['aadhaar_card'] ?? null) ? $input['aadhaar_card'] : '')));
            $panFormB64 = (string)($input['pan_form_base64']
                ?? $input['dob_proof_base64']
                ?? (is_string($input['pan_form'] ?? null) ? $input['pan_form'] : (is_string($input['dob_proof'] ?? null) ? $input['dob_proof'] : '')));

            $photoPath = PartnerApiHelper::saveFileOrBase64(
                $_FILES['photo'] ?? [],
                $photoB64,
                $subDir,
                'photo',
                'Photo',
                ['jpg', 'jpeg', 'png'],
                2,
                $trackedFiles
            );
            $sigPath = PartnerApiHelper::saveFileOrBase64(
                $_FILES['signature'] ?? [],
                $sigB64,
                $subDir,
                'signature',
                'Signature',
                ['jpg', 'jpeg', 'png'],
                2,
                $trackedFiles
            );
            $aadharPath = PartnerApiHelper::saveFileOrBase64(
                $_FILES['aadhar_card'] ?? ($_FILES['aadhaar_card'] ?? []),
                $aadharB64,
                $subDir,
                'aadhar_card',
                'Aadhar Card',
                ['pdf', 'jpg', 'jpeg', 'png'],
                2,
                $trackedFiles
            );
            $panFormPath = PartnerApiHelper::saveFileOrBase64(
                $_FILES['pan_form'] ?? ($_FILES['dob_proof'] ?? []),
                $panFormB64,
                $subDir,
                'pan_form',
                'Date Of Birth Proof',
                ['pdf', 'jpg', 'jpeg', 'png'],
                2,
                $trackedFiles
            );

            if (empty($photoPath)) {
                throw new Exception('PHOTO is required (send photo file or photo_base64, JPG/PNG max 2MB).');
            }
            if (empty($sigPath)) {
                throw new Exception('SIGNATURE is required (send signature file or signature_base64, JPG/PNG max 2MB).');
            }
            if (empty($aadharPath)) {
                throw new Exception('AADHAR CARD is required (send aadhar_card file or aadhar_card_base64, PDF/JPG/PNG max 2MB).');
            }

            $norm = PanCardApiService::validateAndNormalizePayload($input, $photoPath, $sigPath, $aadharPath, $panFormPath);

            $userStmt = $this->db->prepare("
                SELECT id, name, role, parent_distributor_id, profile_district_id, profile_block_id
                FROM users
                WHERE id = ?
                LIMIT 1
            ");
            $userStmt->execute([(int)$partner['resolved_user_id']]);
            $submitter = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [
                'id'   => (int)$partner['resolved_user_id'],
                'name' => (string)$partner['partner_name'],
                'role' => (string)$partner['resolved_role'],
            ];

            $effectiveFee = (float)$partner['effective_fee'];
            $saved = PanCardApiService::persistApplication($this->db, $norm, $submitter, [
                'data_type_id'      => (int)$cfg['data_type_id'],
                'fee'               => $effectiveFee,
                'dist_commission'   => (float)$cfg['distributor_commission'],
                'skip_wallet_debit' => ($effectiveFee <= 0.00),
                'partner_id'        => (int)$partner['id'],
                'external_ref'      => $externalRef,
                'callback_url'      => $callbackUrl,
            ]);

            PartnerApiHelper::jsonResponse([
                'success' => true,
                'message' => 'New PAN Card application received and queued for portal processing.',
                'data'    => $saved,
            ], 201);
        } catch (DomainException $de) {
            foreach ($trackedFiles as $f) {
                @unlink($f);
            }
            $isDup = ($de->getCode() === 409);
            PartnerApiHelper::jsonResponse([
                'success'   => false,
                'duplicate' => $isDup,
                'message'   => $de->getMessage(),
            ], $isDup ? 409 : 422);
        } catch (\Throwable $e) {
            foreach ($trackedFiles as $f) {
                @unlink($f);
            }
            PartnerApiHelper::jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * GET /api/v1/pan-card/status
     * Fetch live PAN application status, UTI ref/remarks, objection info, and receipt download URL.
     */
    public function status(): void
    {
        PartnerApiHelper::sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $panDtId = (int)$partner['service_cfg']['data_type_id'];

        $appRef = trim((string)($_GET['app_ref'] ?? ''));
        $externalRef = trim((string)($_GET['external_ref'] ?? ''));
        $id = (int)($_GET['id'] ?? 0);

        if ($appRef === '' && $externalRef === '' && $id <= 0) {
            PartnerApiHelper::jsonResponse(['success' => false, 'message' => 'Provide app_ref, external_ref, or id query parameter.'], 422);
        }

        $where = ['partner_id = ?', "(application_code = 'PAN_CARD' OR data_type_id = ?)", "app_ref NOT LIKE 'WB-COR-%'"];
        $params = [(int)$partner['id'], $panDtId];

        if ($appRef !== '') {
            $where[] = 'app_ref = ?';
            $params[] = $appRef;
        } elseif ($externalRef !== '') {
            $where[] = 'external_ref = ?';
            $params[] = $externalRef;
        } else {
            $where[] = 'id = ?';
            $params[] = $id;
        }

        $stmt = $this->db->prepare("SELECT * FROM applications WHERE " . implode(' AND ', $where) . " LIMIT 1");
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            PartnerApiHelper::jsonResponse(['success' => false, 'message' => 'PAN application not found for this Partner API key.'], 404);
        }

        $fvStmt = $this->db->prepare("
            SELECT field_name, field_value
            FROM application_field_values
            WHERE application_id = ?
              AND field_name IN ('full_name','aadhaar_no','mobile_no','email_id','state','district_name','block_name','is_minor','pan_objection','receiving')
        ");
        $fvStmt->execute([(int)$row['id']]);
        $fields = $fvStmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        PartnerApiHelper::jsonResponse([
            'success' => true,
            'data'    => PanCardApiService::serializeStatusPayload($row, $fields, PartnerApiHelper::currentBaseUrl()),
        ]);
    }

    /**
     * GET /api/v1/pan-card/list
     * Paginated list of PAN applications submitted via this Partner API key.
     */
    public function listApplications(): void
    {
        PartnerApiHelper::sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $panDtId = (int)$partner['service_cfg']['data_type_id'];

        $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $status = strtoupper(trim((string)($_GET['status'] ?? '')));

        $where = ['partner_id = ?', "(application_code = 'PAN_CARD' OR data_type_id = ?)", "app_ref NOT LIKE 'WB-COR-%'"];
        $params = [(int)$partner['id'], $panDtId];

        if (in_array($status, ['PENDING', 'IN_PROCESS', 'UNDER_REVIEW', 'APPROVED', 'COMPLETED', 'REJECTED'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);

        $stmt = $this->db->prepare("
            SELECT *
            FROM applications
            WHERE {$whereSql}
            ORDER BY id DESC
            LIMIT {$limit} OFFSET {$offset}
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $fieldsByApp = [];
        if (!empty($rows)) {
            $appIds = array_column($rows, 'id');
            $placeholders = implode(',', array_fill(0, count($appIds), '?'));
            $fvStmt = $this->db->prepare("
                SELECT application_id, field_name, field_value
                FROM application_field_values
                WHERE application_id IN ({$placeholders})
                  AND field_name IN ('full_name','aadhaar_no','mobile_no','email_id','state','district_name','block_name','is_minor','pan_objection','receiving')
            ");
            $fvStmt->execute($appIds);
            foreach ($fvStmt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                $fieldsByApp[(int)$fr['application_id']][$fr['field_name']] = $fr['field_value'];
            }
        }

        $baseUrl = PartnerApiHelper::currentBaseUrl();
        $items = array_map(
            static fn (array $r): array => PanCardApiService::serializeStatusPayload(
                $r,
                $fieldsByApp[(int)$r['id']] ?? [],
                $baseUrl
            ),
            $rows
        );

        PartnerApiHelper::jsonResponse([
            'success' => true,
            'page'    => $page,
            'count'   => count($items),
            'data'    => $items,
        ]);
    }

    /**
     * GET /api/v1/pan-card/receipt
     * Stream PAN receiving screenshot/slip for a partner's own application securely.
     */
    public function receipt(): void
    {
        PartnerApiHelper::sendCors('GET, OPTIONS');
        $partner = $this->authenticatePartner();
        $panDtId = (int)$partner['service_cfg']['data_type_id'];
        $appRef = trim((string)($_GET['app_ref'] ?? ''));

        if ($appRef === '') {
            PartnerApiHelper::jsonResponse(['success' => false, 'message' => 'Missing app_ref query parameter.'], 422);
        }

        $stmt = $this->db->prepare("
            SELECT a.id, a.result_file
            FROM applications a
            WHERE a.partner_id = ? AND a.app_ref = ? AND (a.application_code = 'PAN_CARD' OR a.data_type_id = ?)
            LIMIT 1
        ");
        $stmt->execute([(int)$partner['id'], $appRef, $panDtId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            PartnerApiHelper::jsonResponse(['success' => false, 'message' => 'Application not found for this Partner API key.'], 404);
        }

        $relPath = trim((string)($row['result_file'] ?? ''));
        if ($relPath === '') {
            $fv = $this->db->prepare("SELECT field_value FROM application_field_values WHERE application_id = ? AND field_name = 'receiving' LIMIT 1");
            $fv->execute([(int)$row['id']]);
            $relPath = trim((string)($fv->fetchColumn() ?: ''));
        }

        PartnerApiHelper::streamUploadFile($relPath, 'Receipt not uploaded yet.');
    }

    // ==================== ADMIN KEY & DOCS MANAGEMENT ====================

    /**
     * GET /admin/pan-card-api
     */
    public function adminIndex(): void
    {
        PartnerApiHelper::requireAdminSession();
        $data = PartnerApiHelper::loadAdminKeyManagerData($this->db, self::PARTNER_TABLE);
        $partners = $data['partners'];
        $users = $data['users'];
        $cfg = PanCardApiService::getServiceConfig($this->db);
        $baseUrl = PartnerApiHelper::currentBaseUrl();
        $csrfToken = AuthService::generateCsrfToken();

        require dirname(__DIR__) . '/Views/admin/pan_card_api.php';
    }

    /**
     * POST /admin/pan-card-api/create
     */
    public function adminCreate(): void
    {
        PartnerApiHelper::handleAdminCreateKey(
            $this->db,
            self::PARTNER_TABLE,
            self::KEY_PREFIX,
            'PAN_CARD_API',
            self::ADMIN_ROUTE
        );
    }

    /**
     * POST /admin/pan-card-api/toggle
     */
    public function adminToggle(): void
    {
        PartnerApiHelper::handleAdminToggleKey($this->db, self::PARTNER_TABLE, self::ADMIN_ROUTE);
    }

    /**
     * POST /admin/pan-card-api/delete
     */
    public function adminDelete(): void
    {
        PartnerApiHelper::handleAdminDeleteKey($this->db, self::PARTNER_TABLE, self::ADMIN_ROUTE);
    }
}
