<?php
declare(strict_types=1);

/**
 * Shared Partner API Integration Documentation card (reused by Admin Key Manager & Partner Self-Service Portal).
 * Expects:
 * - $docService ('pan' | 'ration')
 * - $apiBase    (full API base URL, e.g. https://bihargo.xyz/api/v1/pan-card)
 * - $sampleKey  (actual partner API key or sample key)
 * Optional:
 * - $docHeading (string card header title)
 * - $docFeeLabel (optional fee info string shown in docs)
 */
$docService = ($docService ?? 'pan') === 'ration' ? 'ration' : 'pan';
$apiBase = rtrim((string)($apiBase ?? ''), '/');
$sampleKey = (string)($sampleKey ?? 'YOUR_PARTNER_API_KEY');
$pfx = $docService === 'ration' ? 'rcDoc_' : 'panDoc_';
$heading = (string)($docHeading ?? ($docService === 'ration'
    ? 'Ration Card API Integration Documentation'
    : 'New PAN Card API Documentation'));
?>
<div class="card border shadow-sm rounded-3 bg-white">
    <div class="card-header bg-dark text-white py-2.5 px-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h2 class="h6 fw-bold mb-0">
            <i class="bi bi-code-slash text-warning me-2"></i><?= e($heading) ?>
        </h2>
        <button type="button" class="btn btn-sm btn-warning fw-bold py-0.5 px-2.5 js-copy-el" data-target="#<?= $pfx ?>Summary">
            <i class="bi bi-clipboard-check me-1"></i>Copy Quick Guide
        </button>
    </div>
    <div class="card-body p-3">
        <?php if ($docService === 'pan'): ?>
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
                        <div class="text-muted" style="font-size: 0.74rem;">Returns <code>PENDING</code>, <code>IN_PROCESS</code>, <code>UNDER_REVIEW</code>, <code>COMPLETED</code> (+ <code>receipt_url</code> &amp; <code>uti_coupon_no</code>), or <code>REJECTED</code> (+ auto refund).</div>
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
                    <button class="nav-link active fw-semibold small" data-bs-toggle="tab" data-bs-target="#<?= $pfx ?>tabJson" type="button">JSON + Base64 Payload</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#<?= $pfx ?>tabPhp" type="button">PHP cURL Sample (Multipart)</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#<?= $pfx ?>tabWebhook" type="button">Status, Receipt &amp; Webhook</button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="<?= $pfx ?>tabJson">
                    <div class="d-flex justify-content-end mb-1">
                        <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#<?= $pfx ?>codeJson"><i class="bi bi-clipboard me-1"></i>Copy JSON</button>
                    </div>
<pre id="<?= $pfx ?>codeJson" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">POST <?= e($apiBase) ?>/apply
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

                <div class="tab-pane fade" id="<?= $pfx ?>tabPhp">
                    <div class="d-flex justify-content-end mb-1">
                        <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#<?= $pfx ?>codePhp"><i class="bi bi-clipboard me-1"></i>Copy PHP</button>
                    </div>
<pre id="<?= $pfx ?>codePhp" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">&lt;?php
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

                <div class="tab-pane fade" id="<?= $pfx ?>tabWebhook">
                    <div class="d-flex justify-content-end mb-1">
                        <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#<?= $pfx ?>codeWebhook"><i class="bi bi-clipboard me-1"></i>Copy Sample</button>
                    </div>
<pre id="<?= $pfx ?>codeWebhook" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">// 1. Apply Success Response (HTTP 201):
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

            <textarea id="<?= $pfx ?>Summary" class="d-none">Welcome Bihar - New PAN Card Partner API v1
Base URL: <?= e($apiBase) ?>

Header: X-Api-Key: <?= e($sampleKey) ?>


Endpoints:
1) GET  <?= e($apiBase) ?>/meta                   (Fee, states, genders, upload limits <= 2MB, minor rules)
2) GET  <?= e($apiBase) ?>/balance                (Linked wallet balance & fee)
3) POST <?= e($apiBase) ?>/apply                  (Submit New PAN Card -> auto-queued for Welcome Bihar Portal & UTI Extension)
4) GET  <?= e($apiBase) ?>/status?app_ref=WB-...  (Live status, UTI ref, remarks, objection, receipt URL)
5) GET  <?= e($apiBase) ?>/receipt?app_ref=WB-... (Download receiving slip with X-Api-Key)
6) GET  <?= e($apiBase) ?>/list                   (All partner PAN applications)</textarea>

        <?php else: ?>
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
                        <div class="small fw-bold text-success mb-1">2. Check Status &amp; Receipt (GET)</div>
                        <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/status?app_ref=WB-RC-...</code>
                        <code class="d-block text-dark small mb-1"><?= e($apiBase) ?>/receipt?app_ref=WB-RC-...</code>
                        <div class="text-muted" style="font-size: 0.74rem;">Returns <code>PENDING</code>, <code>IN_PROCESS</code>, <code>COMPLETED</code> (+ <code>smartpds_app_no</code> RC2026...), or <code>REJECTED</code> (+ remarks &amp; refund).</div>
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
                    <button class="nav-link active fw-semibold small" data-bs-toggle="tab" data-bs-target="#<?= $pfx ?>tabJson" type="button">JSON + Base64 Payload</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#<?= $pfx ?>tabPhp" type="button">PHP cURL Sample (Multipart)</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#<?= $pfx ?>tabWebhook" type="button">Status &amp; Webhook Response</button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="<?= $pfx ?>tabJson">
                    <div class="d-flex justify-content-end mb-1">
                        <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#<?= $pfx ?>codeJson"><i class="bi bi-clipboard me-1"></i>Copy JSON</button>
                    </div>
<pre id="<?= $pfx ?>codeJson" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">POST <?= e($apiBase) ?>/apply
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

                <div class="tab-pane fade" id="<?= $pfx ?>tabPhp">
                    <div class="d-flex justify-content-end mb-1">
                        <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#<?= $pfx ?>codePhp"><i class="bi bi-clipboard me-1"></i>Copy PHP</button>
                    </div>
<pre id="<?= $pfx ?>codePhp" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">&lt;?php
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

                <div class="tab-pane fade" id="<?= $pfx ?>tabWebhook">
                    <div class="d-flex justify-content-end mb-1">
                        <button type="button" class="btn btn-xs btn-outline-primary js-copy-el" data-target="#<?= $pfx ?>codeWebhook"><i class="bi bi-clipboard me-1"></i>Copy Sample</button>
                    </div>
<pre id="<?= $pfx ?>codeWebhook" class="bg-dark text-light p-3 rounded-3 small mb-0" style="overflow-x:auto;">// 1. Apply Success Response (HTTP 201):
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

            <textarea id="<?= $pfx ?>Summary" class="d-none">Welcome Bihar - Ration Card Partner API v1
Base URL: <?= e($apiBase) ?>

Header: X-Api-Key: <?= e($sampleKey) ?>


Endpoints:
1) GET  <?= e($apiBase) ?>/meta     (Dropdown masters + limits: Photo max 5MB, Merged PDF max 2MB)
2) GET  <?= e($apiBase) ?>/balance  (Wallet balance & fee)
3) POST <?= e($apiBase) ?>/apply    (Submit Ration Card entry -> auto-queued for Smart PDS Extension)
4) GET  <?= e($apiBase) ?>/status?app_ref=WB-RC-...  (Live status + RC2026... number + remarks)
5) GET  <?= e($apiBase) ?>/receipt?app_ref=WB-RC-... (Download receipt slip with X-Api-Key)
6) GET  <?= e($apiBase) ?>/list     (All partner applications)</textarea>
        <?php endif; ?>
    </div>
</div>
<script>
if (!window.__wbPartnerDocsCopyBound) {
    window.__wbPartnerDocsCopyBound = true;
    const copyString = (txt, btn) => {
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
    };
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
}
</script>
