<?php
declare(strict_types=1);

require dirname(__DIR__) . '/layouts/header.php';

$partners = is_array($partners ?? null) ? $partners : [];
$users = is_array($users ?? null) ? $users : [];
$cfg = is_array($cfg ?? null) ? $cfg : ['enabled' => true, 'fee' => 107.00];
$baseUrl = rtrim((string)($baseUrl ?? \App\Config\Config::baseUrl()), '/');
$apiBase = $baseUrl . '/api/v1/pan-card';

$sampleKey = 'YOUR_PAN_PARTNER_API_KEY';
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
                <i class="bi bi-credit-card-2-front-fill text-primary"></i>
                <span>New PAN Card Partner API Keys &amp; Docs</span>
            </h1>
            <div class="text-muted small">External websites aur API users yahan se New PAN Card entries bhej sakte hain — jo seedha aapke portal queue aur UTI Auto-Pilot se process hongi.</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="/services/pan-card/list" class="btn btn-sm btn-outline-primary fw-semibold">
                <i class="bi bi-card-list me-1"></i>New PAN Card List
            </a>
            <a href="/services/pan-processor" class="btn btn-sm btn-dark fw-semibold">
                <i class="bi bi-file-earmark-pdf-fill text-warning me-1"></i>PAN Processor
            </a>
            <a href="/admin/data-types" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-sliders me-1"></i>PAN Fee Settings
            </a>
        </div>
    </div>

    <!-- Flow Banner -->
    <div class="alert alert-primary border-primary-subtle rounded-3 py-2.5 px-3 small mb-3 d-flex align-items-center flex-wrap gap-2">
        <i class="bi bi-diagram-3-fill fs-5 text-primary"></i>
        <span><strong>Flow:</strong> Partner Website Form &rarr; <code>POST /api/v1/pan-card/apply</code> &rarr; Welcome Bihar Portal Queue (<code>PENDING</code> + Auto Staff Routing &amp; UTI Extension) &rarr; <code>COMPLETED</code> (+ Receiving Slip) / <code>REJECTED</code> (+ Auto Wallet Refund &amp; Webhook)</span>
    </div>

    <div class="row g-3">
        <!-- Create API Key Card -->
        <div class="col-lg-5">
            <div class="card border shadow-sm rounded-3 bg-white h-100">
                <div class="card-header bg-white py-2.5 px-3 border-bottom">
                    <h2 class="h6 fw-bold mb-0 text-dark"><i class="bi bi-key-fill text-warning me-1"></i>Create PAN Partner API Key</h2>
                </div>
                <div class="card-body p-3">
                    <form method="POST" action="/admin/pan-card-api/create">
                        <?= csrf_field() ?>
                        <div class="mb-2.5">
                            <label class="form-label small fw-semibold text-secondary mb-1">Partner / Website Name <span class="text-danger">*</span></label>
                            <input type="text" name="partner_name" class="form-control form-control-sm" placeholder="e.g. Digital Seva PAN Partner" required>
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
                            <div class="text-muted mt-1" style="font-size: 0.72rem;">Retailer/Distributor select karne par submit par wallet se fee kategi aur reject hone par automatically refund hogi.</div>
                        </div>

                        <div class="mb-2.5">
                            <label class="form-label small fw-semibold text-secondary mb-1">Custom Fee per PAN Application (₹)</label>
                            <input type="number" name="custom_fee" class="form-control form-control-sm" min="0" step="0.01" placeholder="Blank = Default (₹<?= number_format((float)$cfg['fee'], 2) ?>) / Admin Free">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">Default Webhook Callback URL (Optional)</label>
                            <input type="url" name="webhook_url" class="form-control form-control-sm font-monospace" placeholder="https://partner-site.com/api/pan-webhook">
                        </div>

                        <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold py-2">
                            <i class="bi bi-plus-circle me-1"></i>Generate PAN API Key
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Existing Partner Keys -->
        <div class="col-lg-7">
            <div class="card border shadow-sm rounded-3 bg-white h-100">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between">
                    <h2 class="h6 fw-bold mb-0 text-dark"><i class="bi bi-shield-lock text-success me-1"></i>PAN Partner API Keys (<?= count($partners) ?>)</h2>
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
                                        No PAN Partner API keys yet. Left form se ek nayi key generate karein.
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
                                            <form method="POST" action="/admin/pan-card-api/toggle" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning py-0.5 px-2" title="Enable / Pause">
                                                    <i class="bi <?= $isActive ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                </button>
                                            </form>
                                            <form method="POST" action="/admin/pan-card-api/delete" class="d-inline" onsubmit="return confirm('Delete this PAN Partner API key? Existing applications remain in list.');">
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
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-code-slash text-warning me-2"></i>New PAN Card API Documentation (API User / Developer ko bhejein)</h2>
                    <button type="button" class="btn btn-sm btn-warning fw-bold py-0.5 px-2.5 js-copy-el" data-target="#panApiDocsSummary">
                        <i class="bi bi-clipboard-check me-1"></i>Copy Quick Guide
                    </button>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="p-2.5 rounded-3 bg-light border h-100">
                                <div class="small fw-bold text-primary mb-1">1. Submit PAN Entry (POST)</div>
                                <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/apply</code>
                                <div class="text-muted" style="font-size: 0.74rem;">Supports JSON+Base64 or Multipart (<code>photo</code>, <code>signature</code> JPG/PNG; <code>aadhar_card</code> &amp; optional <code>pan_form</code> PDF/JPG/PNG, max 2 MB each).</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-2.5 rounded-3 bg-light border h-100">
                                <div class="small fw-bold text-success mb-1">2. Status &amp; Receiving Slip (GET)</div>
                                <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/status?app_ref=WB-...</code>
                                <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/receipt?app_ref=WB-...</code>
                                <div class="text-muted" style="font-size: 0.74rem;">Returns <code>PENDING</code>, <code>IN_PROCESS</code>, <code>UNDER_REVIEW</code>, <code>COMPLETED</code> (+ <code>receipt_url</code> &amp; <code>uti_coupon_no</code>), or <code>REJECTED</code> (+ refund).</div>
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
                            <button class="nav-link active fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabPanJsonApply" type="button">JSON + Base64 Payload</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabPanPhpCurl" type="button">PHP cURL Sample (Multipart)</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabPanStatusWebhook" type="button">Status, Receipt &amp; Webhook</button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="tabPanJsonApply">
                            <div class="d-flex justify-content-end mb-1">
                                <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#codePanJsonApply"><i class="bi bi-clipboard me-1"></i>Copy JSON</button>
                            </div>
<pre id="codePanJsonApply" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">POST <?= e($apiBase) ?>/apply
Headers:
  X-Api-Key: <?= e($sampleKey) ?>

  Content-Type: application/json

Body:
{
  "external_ref": "PARTNER_PAN_1001",
  "callback_url": "https://partner-site.com/api/pan-webhook",
  "full_name": "RAMESH KUMAR",
  "gender": "Male",
  "dob": "01-01-2003",
  "state": "Bihar",
  "aadhaar_no": "412345678901",
  "mobile_no": "9876543210",
  "email_id": "ramesh@example.com",
  "father_name": "SURESH KUMAR",
  "mother_name": "SUNITA DEVI",
  "husband_name": "",
  "village": "Rampur",
  "post_office": "Bihta",
  "block_name": "Bihta",
  "district_name": "Patna",
  "pincode": "801103",
  "minor_guardian_type": "FATHER",
  "father_aadhaar_no": "",
  "photo_base64": "data:image/jpeg;base64,/9j/4AAQ...",
  "signature_base64": "data:image/jpeg;base64,/9j/4AAQ...",
  "aadhar_card_base64": "data:application/pdf;base64,JVBERi0...",
  "pan_form_base64": ""
}
/* Note: Agar applicant ki age 18 saal se kam hai (Minor case), to father_aadhaar_no (12 digits) mandatory hai. */</pre>
                        </div>

                        <div class="tab-pane fade" id="tabPanPhpCurl">
                            <div class="d-flex justify-content-end mb-1">
                                <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#codePanPhpCurl"><i class="bi bi-clipboard me-1"></i>Copy PHP</button>
                            </div>
<pre id="codePanPhpCurl" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">&lt;?php
$ch = curl_init('<?= e($apiBase) ?>/apply');
$postData = [
    'external_ref'  => 'PAN_ORDER_' . time(),
    'callback_url'  => 'https://partner-site.com/pan-webhook.php',
    'full_name'     => 'RAMESH KUMAR',
    'gender'        => 'Male',
    'dob'           => '01-01-2003',
    'state'         => 'Bihar',
    'aadhaar_no'    => '412345678901',
    'mobile_no'     => '9876543210',
    'email_id'      => 'ramesh@example.com',
    'father_name'   => 'SURESH KUMAR',
    'mother_name'   => 'SUNITA DEVI',
    'husband_name'  => '',
    'village'       => 'Rampur',
    'post_office'   => 'Bihta',
    'block_name'    => 'Bihta',
    'district_name' => 'Patna',
    'pincode'       => '801103',
    'photo'         => new CURLFile('/path/to/photo.jpg', 'image/jpeg', 'photo.jpg'),
    'signature'     => new CURLFile('/path/to/signature.jpg', 'image/jpeg', 'signature.jpg'),
    'aadhar_card'   => new CURLFile('/path/to/aadhaar.pdf', 'application/pdf', 'aadhaar.pdf'),
    // 'pan_form'   => new CURLFile('/path/to/dob_proof.pdf', 'application/pdf', 'dob_proof.pdf'), // Optional
];

curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $postData,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['X-Api-Key: <?= e($sampleKey) ?>'],
]);
$response = json_decode(curl_exec($ch), true);
curl_close($ch);
print_r($response);</pre>
                        </div>

                        <div class="tab-pane fade" id="tabPanStatusWebhook">
                            <div class="d-flex justify-content-end mb-1">
                                <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#codePanStatusWebhook"><i class="bi bi-clipboard me-1"></i>Copy Sample</button>
                            </div>
<pre id="codePanStatusWebhook" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">// 1. Apply Success Response (HTTP 201):
{
  "success": true,
  "message": "New PAN Card application received and queued for portal processing.",
  "data": {
    "id": 102,
    "app_ref": "WB-20261222-A9C3E",
    "external_ref": "PARTNER_PAN_1001",
    "status": "PENDING",
    "is_minor": false,
    "fee_charged": 107,
    "wallet_balance": 893
  }
}

// 2. Poll Status: GET <?= e($apiBase) ?>/status?app_ref=WB-20261222-A9C3E (or ?external_ref=PARTNER_PAN_1001)
// 3. Download Receipt Slip (with X-Api-Key header): GET <?= e($apiBase) ?>/receipt?app_ref=WB-20261222-A9C3E

// 4. Automatic Webhook POST to callback_url on status transitions:
// Events: pan_card.in_process | pan_card.completed | pan_card.receipt_attached | pan_card.rejected | pan_card.objection
{
  "event": "pan_card.completed",
  "id": 102,
  "app_ref": "WB-20261222-A9C3E",
  "external_ref": "PARTNER_PAN_1001",
  "status": "COMPLETED",
  "applicant_name": "RAMESH KUMAR",
  "aadhaar_no": "412345678901",
  "uti_coupon_no": "U-123456789",
  "has_receipt": true,
  "receipt_url": "<?= e($apiBase) ?>/receipt?app_ref=WB-20261222-A9C3E",
  "is_refunded": false,
  "fee_charged": 107,
  "remarks": "UTI PAN processed via Extension (Ref: U-123456789)"
}</pre>
                        </div>
                    </div>

                    <textarea id="panApiDocsSummary" class="d-none">Welcome Bihar - New PAN Card Partner API v1
Base URL: <?= e($apiBase) ?>

Header: X-Api-Key: <?= e($sampleKey) ?>


Endpoints:
1) GET  <?= e($apiBase) ?>/meta                   (Fee, states, genders, upload limits <= 2MB, minor rules)
2) GET  <?= e($apiBase) ?>/balance                (Linked wallet balance & fee)
3) POST <?= e($apiBase) ?>/apply                  (Submit New PAN Card -> auto-queued for Welcome Bihar Portal & UTI Extension)
4) GET  <?= e($apiBase) ?>/status?app_ref=WB-...  (Live status, UTI ref, remarks, objection, receipt URL)
5) GET  <?= e($apiBase) ?>/receipt?app_ref=WB-... (Download receiving slip with X-Api-Key)
6) GET  <?= e($apiBase) ?>/list                   (All partner PAN applications)</textarea>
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
