<?php
declare(strict_types=1);

require dirname(__DIR__) . '/layouts/header.php';

$partners = is_array($partners ?? null) ? $partners : [];
$users = is_array($users ?? null) ? $users : [];
$cfg = is_array($cfg ?? null) ? $cfg : ['enabled' => true, 'fee' => 0.00];
$baseUrl = rtrim((string)($baseUrl ?? \App\Config\Config::baseUrl()), '/');
$apiBase = $baseUrl . '/api/v1/ration-card';

$sampleKey = 'YOUR_PARTNER_API_KEY';
foreach ($partners as $pRow) {
    if ((int)($pRow['is_active'] ?? 0) === 1 && !empty($pRow['api_key'])) {
        $sampleKey = (string)$pRow['api_key'];
        break;
    }
}
?>

<div class="py-2">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h1 class="h5 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                <i class="bi bi-plug-fill text-primary"></i>
                <span>Ration Card Partner API Keys &amp; Docs</span>
            </h1>
            <div class="text-muted small">External websites yahan se API ke zariye Bina OTP Ration Card entries bhej sakti hain — jo seedha Smart PDS Auto-Pilot Extension se process hongi.</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="/services/ration-card/list" class="btn btn-sm btn-outline-primary fw-semibold">
                <i class="bi bi-list-check me-1"></i>Ration Card List
            </a>
            <a href="/services/ration-card/extension" class="btn btn-sm btn-warning fw-bold">
                <i class="bi bi-download me-1"></i>Extension ZIP
            </a>
            <a href="/admin/settings#ration-card-settings" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-gear me-1"></i>Settings
            </a>
        </div>
    </div>

    <!-- Flow Banner -->
    <div class="alert alert-primary border-primary-subtle rounded-3 py-2.5 px-3 small mb-3 d-flex align-items-center flex-wrap gap-2">
        <i class="bi bi-diagram-3-fill fs-5 text-primary"></i>
        <span><strong>Flow:</strong> Partner Website Form &rarr; <code>POST /api/v1/ration-card/apply</code> &rarr; Welcome Bihar Queue (<code>PENDING</code>) &rarr; Chrome Extension Auto-Pilot &rarr; <code>COMPLETED</code> (RC2026...) / <code>REJECTED</code> (+ Auto Refund &amp; Webhook)</span>
    </div>

    <div class="row g-3">
        <!-- Create API Key Card -->
        <div class="col-lg-5">
            <div class="card border shadow-sm rounded-3 bg-white h-100">
                <div class="card-header bg-white py-2.5 px-3 border-bottom">
                    <h2 class="h6 fw-bold mb-0 text-dark"><i class="bi bi-key-fill text-warning me-1"></i>Create Partner API Key</h2>
                </div>
                <div class="card-body p-3">
                    <form method="POST" action="/admin/ration-card-api/create">
                        <?= csrf_field() ?>
                        <div class="mb-2.5">
                            <label class="form-label small fw-semibold text-secondary mb-1">Partner / Website Name <span class="text-danger">*</span></label>
                            <input type="text" name="partner_name" class="form-control form-control-sm" placeholder="e.g. Digital Seva Partner" required>
                        </div>

                        <div class="mb-2.5">
                            <label class="form-label small fw-semibold text-secondary mb-1">Linked Welcome Bihar Account (Wallet)</label>
                            <select name="user_id" class="form-select form-select-sm">
                                <option value="0">Admin / Portal Account (No Retailer Wallet Debit)</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= (int)$u['id'] ?>">
                                        <?= e((string)$u['name']) ?> (<?= e((string)$u['role']) ?> · ₹<?= number_format((float)$u['balance'], 2) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="text-muted mt-1" style="font-size: 0.72rem;">Agar kisi retailer/partner ki wallet se paise katne &amp; reject par refund karne hain to unka account choose karein.</div>
                        </div>

                        <div class="mb-2.5">
                            <label class="form-label small fw-semibold text-secondary mb-1">Custom Fee per Application (₹)</label>
                            <input type="number" name="custom_fee" class="form-control form-control-sm" min="0" step="0.01" placeholder="Blank = Default (₹<?= number_format((float)$cfg['fee'], 2) ?>) / Admin Free">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">Default Webhook Callback URL (Optional)</label>
                            <input type="url" name="webhook_url" class="form-control form-control-sm font-monospace" placeholder="https://partner-site.com/api/ration-webhook">
                        </div>

                        <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold py-2">
                            <i class="bi bi-plus-circle me-1"></i>Generate API Key
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Existing Partner Keys -->
        <div class="col-lg-7">
            <div class="card border shadow-sm rounded-3 bg-white h-100">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between">
                    <h2 class="h6 fw-bold mb-0 text-dark"><i class="bi bi-shield-lock text-success me-1"></i>Partner API Keys (<?= count($partners) ?>)</h2>
                    <span class="badge bg-light text-secondary border font-monospace">Header: X-Api-Key</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light text-muted text-uppercase" style="font-size: 0.68rem;">
                            <tr>
                                <th class="ps-3">Partner / API Key</th>
                                <th>Wallet Account</th>
                                <th>Fee / Calls</th>
                                <th>Status</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($partners)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        No Partner API keys yet. Left form se ek nayi key banayein.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($partners as $p): ?>
                                    <?php
                                        $isActive = ((int)$p['is_active'] === 1);
                                        $feeLabel = ($p['custom_fee'] !== null)
                                            ? '₹' . number_format((float)$p['custom_fee'], 2)
                                            : (!empty($p['user_id']) && ($p['user_role'] ?? '') !== 'ADMIN'
                                                ? 'Default (₹' . number_format((float)$cfg['fee'], 2) . ')'
                                                : 'Free (₹0)');
                                    ?>
                                    <tr>
                                        <td class="ps-3">
                                            <div class="fw-bold text-dark"><?= e((string)$p['partner_name']) ?></div>
                                            <div class="d-flex align-items-center gap-1 mt-1">
                                                <code class="bg-light border rounded px-1.5 py-0.5 text-primary" style="font-size: 0.72rem;"><?= e((string)$p['api_key']) ?></code>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5 js-copy-text"
                                                        data-copy="<?= e((string)$p['api_key']) ?>" title="Copy API Key">
                                                    <i class="bi bi-clipboard"></i>
                                                </button>
                                            </div>
                                            <?php if (!empty($p['webhook_url'])): ?>
                                                <div class="text-muted text-truncate mt-0.5" style="max-width: 240px; font-size: 0.68rem;">
                                                    <i class="bi bi-broadcast me-1"></i><?= e((string)$p['webhook_url']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($p['user_id'])): ?>
                                                <div class="fw-semibold text-dark"><?= e((string)$p['user_name']) ?></div>
                                                <div class="text-success font-monospace" style="font-size: 0.72rem;">Bal: ₹<?= number_format((float)$p['wallet_balance'], 2) ?></div>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border">Admin / Portal</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <div class="fw-semibold"><?= e($feeLabel) ?></div>
                                            <div class="text-muted" style="font-size: 0.7rem;"><?= (int)$p['requests_count'] ?> entries</div>
                                        </td>
                                        <td>
                                            <span class="badge <?= $isActive ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary border' ?>">
                                                <?= $isActive ? 'ACTIVE' : 'PAUSED' ?>
                                            </span>
                                        </td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <form method="POST" action="/admin/ration-card-api/toggle" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning py-0.5 px-2" title="Enable / Pause">
                                                    <i class="bi <?= $isActive ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                </button>
                                            </form>
                                            <form method="POST" action="/admin/ration-card-api/delete" class="d-inline" onsubmit="return confirm('Delete this Partner API key? Existing applications remain in list.');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-0.5 px-2" title="Delete Key">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Partner Developer API Documentation -->
        <div class="col-12">
            <div class="card border shadow-sm rounded-3 bg-white">
                <div class="card-header bg-dark text-white py-2.5 px-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-code-slash text-warning me-2"></i>API Integration Documentation (Partner Developer ko bhejein)</h2>
                    <button type="button" class="btn btn-sm btn-warning fw-bold py-0.5 px-2.5 js-copy-el" data-target="#rcApiDocsSummary">
                        <i class="bi bi-clipboard-check me-1"></i>Copy Quick Guide
                    </button>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="p-2.5 rounded-3 bg-light border h-100">
                                <div class="small fw-bold text-primary mb-1">1. Submit Entry (POST)</div>
                                <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/apply</code>
                                <div class="text-muted" style="font-size: 0.74rem;">Supports JSON (<code>family_photo_base64</code> + <code>merged_docs_base64</code>) OR Multipart Form (<code>family_photo_doc</code> + <code>merged_docs_file</code> max 2 MB).</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-2.5 rounded-3 bg-light border h-100">
                                <div class="small fw-bold text-success mb-1">2. Check Status (GET)</div>
                                <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/status?app_ref=WB-RC-...</code>
                                <div class="text-muted" style="font-size: 0.74rem;">Returns <code>PENDING</code>, <code>IN_PROCESS</code>, <code>COMPLETED</code> (+ <code>smartpds_app_no</code> RC2026...), or <code>REJECTED</code> (+ remarks &amp; refund status).</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-2.5 rounded-3 bg-light border h-100">
                                <div class="small fw-bold text-indigo mb-1">3. Meta, List &amp; Balance (GET)</div>
                                <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/meta</code>
                                <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/list</code>
                                <code class="d-block text-dark small"><?= e($apiBase) ?>/balance</code>
                            </div>
                        </div>
                    </div>

                    <ul class="nav nav-tabs mb-3" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabJsonApply" type="button">JSON + Base64 Payload</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabPhpCurl" type="button">PHP cURL Sample (Multipart)</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabStatusWebhook" type="button">Status &amp; Webhook Response</button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="tabJsonApply">
                            <div class="d-flex justify-content-end mb-1">
                                <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#codeJsonApply"><i class="bi bi-clipboard me-1"></i>Copy JSON</button>
                            </div>
<pre id="codeJsonApply" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">POST <?= e($apiBase) ?>/apply
Headers:
  X-Api-Key: <?= e($sampleKey) ?>

  Content-Type: application/json

Body:
{
  "external_ref": "PARTNER_ORDER_1001",
  "callback_url": "https://partner-site.com/api/ration-webhook",
  "hof": {
    "full_name": "SITA DEVI",
    "father_name": "RAM PRASAD",
    "mother_name": "GEETA DEVI",
    "gender": "F",
    "dob": "15/05/1990",
    "marital_status": "Married",
    "spouse_name": "RAMESH KUMAR",
    "aadhaar_no": "412345678901",
    "phone_no": "9876543210",
    "occupation": "HOUSE WIFE",
    "qualification": "8th Pass",
    "annual_income": "90000",
    "income_cert_id": "2026123456",
    "caste_category": "5-पिछड़ा वर्ग",
    "caste_cert_no": "2026654321",
    "single_member_type": "Non-single Member Family"
  },
  "address": {
    "address_type": "Rural",
    "house_no": "0",
    "street": "Main Road",
    "post_office": "BIHTA",
    "pincode": "801103",
    "district": "Patna",
    "sub_district": "Bihta",
    "village": "Amhara",
    "gram_panchayat": "Amhara"
  },
  "members": [
    {
      "full_name": "RAMESH KUMAR",
      "father_name": "MOHAN SAH",
      "mother_name": "SHANTI DEVI",
      "relationship": "HUSBAND",
      "gender": "M",
      "dob": "10/03/1986",
      "marital_status": "Married",
      "spouse_name": "SITA DEVI",
      "aadhaar_no": "498765432109",
      "occupation": "LABOUR",
      "qualification": "10th Pass (Matriculation/SSC)"
    }
  ],
  "family_photo_base64": "data:image/jpeg;base64,/9j/4AAQ...",
  "merged_docs_base64": "data:application/pdf;base64,JVBERi0..."
}</pre>
                        </div>

                        <div class="tab-pane fade" id="tabPhpCurl">
                            <div class="d-flex justify-content-end mb-1">
                                <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#codePhpCurl"><i class="bi bi-clipboard me-1"></i>Copy PHP</button>
                            </div>
<pre id="codePhpCurl" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">&lt;?php
$ch = curl_init('<?= e($apiBase) ?>/apply');
$postData = [
    'external_ref' => 'ORDER_' . time(),
    'callback_url' => 'https://partner-site.com/webhook.php',
    'hof' => json_encode([
        'full_name' => 'SITA DEVI', 'father_name' => 'RAM PRASAD', 'mother_name' => 'GEETA DEVI',
        'gender' => 'F', 'dob' => '15/05/1990', 'marital_status' => 'Married', 'spouse_name' => 'RAMESH KUMAR',
        'aadhaar_no' => '412345678901', 'phone_no' => '9876543210',
        'occupation' => 'HOUSE WIFE', 'qualification' => '8th Pass', 'annual_income' => '90000',
        'income_cert_id' => '2026123456', 'caste_category' => '5-पिछड़ा वर्ग', 'caste_cert_no' => '2026654321',
    ], JSON_UNESCAPED_UNICODE),
    'address' => json_encode([
        'address_type' => 'Rural', 'house_no' => '0', 'post_office' => 'BIHTA', 'pincode' => '801103',
        'district' => 'Patna', 'sub_district' => 'Bihta', 'village' => 'Amhara',
    ], JSON_UNESCAPED_UNICODE),
    'members' => json_encode([
        [
            'full_name' => 'RAMESH KUMAR', 'father_name' => 'MOHAN SAH', 'mother_name' => 'SHANTI DEVI',
            'relationship' => 'HUSBAND', 'gender' => 'M', 'dob' => '10/03/1986',
            'marital_status' => 'Married', 'aadhaar_no' => '498765432109',
        ],
    ], JSON_UNESCAPED_UNICODE),
    'family_photo_doc' => new CURLFile('/path/to/family_photo.jpg', 'image/jpeg', 'family_photo.jpg'),
    'merged_docs_file' => new CURLFile('/path/to/merged_under_2mb.pdf', 'application/pdf', 'merged.pdf'),
];

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $postData,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['X-Api-Key: <?= e($sampleKey) ?>'],
]);
$response = json_decode(curl_exec($ch), true);
curl_close($ch);
print_r($response);</pre>
                        </div>

                        <div class="tab-pane fade" id="tabStatusWebhook">
                            <div class="d-flex justify-content-end mb-1">
                                <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#codeStatusWebhook"><i class="bi bi-clipboard me-1"></i>Copy Sample</button>
                            </div>
<pre id="codeStatusWebhook" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">// 1. Apply Success Response (HTTP 201):
{
  "success": true,
  "message": "Application received and queued for Smart PDS Auto-Pilot.",
  "data": {
    "id": 15,
    "app_ref": "WB-RC-20261222-A1B2C3",
    "external_ref": "PARTNER_ORDER_1001",
    "status": "PENDING",
    "fee_charged": 0,
    "wallet_balance": 500
  }
}

// 2. GET <?= e($apiBase) ?>/status?app_ref=WB-RC-20261222-A1B2C3 (or ?external_ref=PARTNER_ORDER_1001)
// 3. Automatic Webhook POST to callback_url when Smart PDS Extension completes or rejects:
{
  "event": "ration_card.completed",
  "id": 15,
  "app_ref": "WB-RC-20261222-A1B2C3",
  "external_ref": "PARTNER_ORDER_1001",
  "hof_name": "SITA DEVI",
  "status": "COMPLETED",
  "smartpds_app_no": "RC202600000004230582",
  "remarks": "Auto-submitted via Smart PDS Auto-Pilot",
  "is_refunded": false,
  "fee_charged": 0
}</pre>
                        </div>
                    </div>

                    <textarea id="rcApiDocsSummary" class="d-none">Welcome Bihar - Ration Card Partner API v1
Base URL: <?= e($apiBase) ?>

Header: X-Api-Key: <?= e($sampleKey) ?>


Endpoints:
1) GET  <?= e($apiBase) ?>/meta     (Dropdown masters + limits: Photo max 5MB, Merged PDF max 2MB)
2) GET  <?= e($apiBase) ?>/balance  (Wallet balance & fee)
3) POST <?= e($apiBase) ?>/apply    (Submit Ration Card entry -> auto-queued for Smart PDS Extension)
4) GET  <?= e($apiBase) ?>/status?app_ref=WB-RC-...  (Live status + RC2026... number + remarks)
5) GET  <?= e($apiBase) ?>/list     (All partner applications)</textarea>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    function copyString(txt, btn) {
        const markDone = () => {
            if (!btn) return;
            const prev = btn.innerHTML;
            btn.innerHTML = '<i class="bi bi-check2"></i> Copied';
            setTimeout(() => { btn.innerHTML = prev; }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(txt).then(markDone).catch(() => {});
        } else {
            const ta = document.createElement('textarea');
            ta.value = txt;
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); markDone(); } catch (_) {}
            ta.remove();
        }
    }

    document.addEventListener('click', function (e) {
        const cBtn = e.target.closest('.js-copy-text');
        if (cBtn) {
            copyString(cBtn.getAttribute('data-copy') || '', cBtn);
            return;
        }
        const elBtn = e.target.closest('.js-copy-el');
        if (elBtn) {
            const target = document.querySelector(elBtn.getAttribute('data-target') || '');
            if (target) {
                copyString(target.value !== undefined ? target.value : target.textContent, elBtn);
            }
        }
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
