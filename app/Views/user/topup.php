<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<?php
    $balance = (float)($balance ?? 0);
    $recentOrders = isset($recentOrders) && is_array($recentOrders) ? $recentOrders : [];
    $autoUpiEnabled = isset($autoUpiEnabled) ? (bool)$autoUpiEnabled : true;
    $merchantName = trim((string)($merchantName ?? 'Welcome Bihar'));
    $merchantUpiId = trim((string)($merchantUpiId ?? ''));

    $prefillAmtRaw = isset($_GET['amount']) && is_numeric($_GET['amount']) ? (float)$_GET['amount'] : 0;
    $prefillAmt = ($prefillAmtRaw >= 50 && $prefillAmtRaw <= 50000) ? $prefillAmtRaw : 50;
    $quickAmounts = [50, 100, 200, 500, 1000, 2000];
?>

<style>
.wr-shell {
    max-width: 1320px;
    margin: 0 auto;
}
.wr-header-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 0.95rem 1.4rem;
    box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
}
.wr-title {
    font-size: 1.32rem;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.02em;
}
.wr-title-accent {
    background: linear-gradient(135deg, #4f46e5 0%, #2563eb 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.wr-balance-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    background: #dcfce7;
    border: 1px solid #86efac;
    color: #047857;
    border-radius: 999px;
    padding: 0.4rem 1rem;
    font-size: 0.88rem;
    font-weight: 600;
}
.wr-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 18px rgba(15, 23, 42, 0.045);
    overflow: hidden;
}
.wr-card-header {
    background: #ffffff;
    padding: 1rem 1.35rem;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}
.wr-auto-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.65rem;
    border-radius: 6px;
    background: #dcfce7;
    color: #15803d;
    border: 1px solid #bbf7d0;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}
.wr-orders-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.75rem;
    border-radius: 999px;
    background: #f8fafc;
    color: #475569;
    border: 1px solid #e2e8f0;
    font-size: 0.76rem;
    font-weight: 600;
}
.wr-amount-label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
}
.wr-amount-box {
    display: flex;
    align-items: stretch;
    border: 1.5px solid #cbd5e1;
    border-radius: 11px;
    background: #ffffff;
    overflow: hidden;
    height: 54px;
    transition: border-color 0.18s ease, box-shadow 0.18s ease;
}
.wr-amount-box:focus-within {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
}
.wr-rupee-prefix {
    width: 48px;
    background: #f8fafc;
    border-right: 1px solid #e2e8f0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    font-weight: 700;
    color: #475569;
    flex-shrink: 0;
}
.wr-amount-box input {
    border: 0 !important;
    outline: none !important;
    box-shadow: none !important;
    padding: 0 1rem;
    font-size: 1.25rem;
    font-weight: 700;
    color: #0f172a;
    width: 100%;
    background: transparent;
}
.wr-chip-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}
.wr-quick-chip {
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #1e293b;
    border-radius: 8px;
    padding: 0.34rem 0.72rem;
    font-size: 0.82rem;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    transition: all 0.15s ease;
}
.wr-quick-chip:hover {
    background: #f8fafc;
    border-color: #93c5fd;
    color: #1d4ed8;
}
.wr-quick-chip.active {
    background: #eff6ff;
    border-color: #3b82f6;
    color: #1d4ed8;
    box-shadow: 0 1px 4px rgba(37, 99, 235, 0.12);
}
.wr-pay-btn {
    width: 100%;
    border-radius: 11px !important;
    background: linear-gradient(135deg, #fde047 0%, #facc15 52%, #f59e0b 100%);
    border: 1px solid #eab308;
    color: #0f172a;
    font-weight: 700;
    font-size: 0.96rem;
    padding: 0.82rem 1.25rem;
    box-shadow: 0 6px 16px -4px rgba(245, 158, 11, 0.38);
    transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
}
.wr-pay-btn:hover:not(:disabled) {
    filter: brightness(0.98);
    transform: translateY(-1px);
    box-shadow: 0 8px 20px -4px rgba(245, 158, 11, 0.48);
    color: #0f172a;
}
.wr-pay-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
.wr-manual-toggle {
    width: 100%;
    background: #ffffff;
    border: 0;
    padding: 0.95rem 1.3rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-weight: 600;
    font-size: 0.9rem;
    color: #1e293b;
    cursor: pointer;
    text-align: left;
}
.wr-manual-toggle:hover {
    background: #f8fafc;
}
.wr-manual-toggle .wr-caret {
    color: #475569;
    transition: transform 0.2s ease;
}
.wr-manual-toggle[aria-expanded="true"] .wr-caret {
    transform: rotate(180deg);
}
.wr-table-scroll {
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: #38bdf8 #e0f2fe;
}
.wr-table-scroll::-webkit-scrollbar {
    height: 7px;
}
.wr-table-scroll::-webkit-scrollbar-track {
    background: #e0f2fe;
    border-radius: 999px;
}
.wr-table-scroll::-webkit-scrollbar-thumb {
    background: #38bdf8;
    border-radius: 999px;
}
.wr-table th {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #64748b;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    padding: 0.85rem 1rem;
    white-space: nowrap;
}
.wr-table td {
    padding: 0.9rem 1rem;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.86rem;
    white-space: nowrap;
    vertical-align: middle;
}
.wr-table tbody tr:last-child td {
    border-bottom: 0;
}
.wr-table tbody tr:hover {
    background: #f8fafc;
}
.wr-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.24rem 0.68rem;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.03em;
}
.wr-st-pending {
    background: #fef3c7;
    color: #b45309;
}
.wr-st-paid {
    background: #dcfce7;
    color: #15803d;
}
.wr-st-failed {
    background: #fee2e2;
    color: #dc2626;
}
.wr-st-expired {
    background: #f1f5f9;
    color: #475569;
}

@keyframes pulseSuccess {
    0% { transform: scale(0.6); opacity: 0; }
    70% { transform: scale(1.1); }
    100% { transform: scale(1); opacity: 1; }
}

/* Remove browser number input spin arrows */
#topup_amount_input::-webkit-outer-spin-button,
#topup_amount_input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
#topup_amount_input {
    -moz-appearance: textfield;
    appearance: textfield;
}
</style>

<div class="wr-shell py-2">
    <!-- Top Header Banner Card -->
    <div class="wr-header-card d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <h1 class="wr-title mb-0">
            Wallet <span class="wr-title-accent">Recharge</span>
        </h1>
        <div class="wr-balance-pill">
            <span>Current Balance:</span>
            <strong class="font-monospace" data-wallet-balance>₹<?= number_format($balance, 2) ?></strong>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        <!-- LEFT COLUMN: Instant Online Recharge + Optional Manual QR Accordion -->
        <div class="col-12 col-lg-5">
            <!-- Instant Online Recharge Card -->
            <div class="wr-card mb-3">
                <div class="wr-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-lightning-charge-fill text-warning fs-5"></i>
                        <h2 class="h6 fw-bold mb-0 text-dark">Instant Online Recharge (UPI / QR)</h2>
                    </div>
                    <?php if ($autoUpiEnabled): ?>
                        <span class="wr-auto-badge">AUTOMATIC</span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary border">DISABLED</span>
                    <?php endif; ?>
                </div>

                <div class="card-body p-4">
                    <?php if (!$autoUpiEnabled): ?>
                        <div class="alert alert-warning small mb-3 rounded-3">
                            <i class="bi bi-info-circle me-1"></i>
                            Automatic UPI gateway is currently paused by Admin. Use the Manual QR / Screenshot option below.
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="/wallet/topup/initiate" id="topup-initiate-form">
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-1.5">
                                <label for="topup_amount_input" class="wr-amount-label mb-0">
                                    RECHARGE AMOUNT (₹) <span class="text-danger">*</span>
                                </label>
                                <span class="text-muted" style="font-size: 0.7rem;">Min ₹50 &ndash; Max ₹50,000</span>
                            </div>

                            <div class="wr-amount-box">
                                <span class="wr-rupee-prefix">₹</span>
                                <input type="number"
                                       name="amount"
                                       id="topup_amount_input"
                                       min="50"
                                       max="50000"
                                       step="any"
                                       value="<?= e((string)$prefillAmt) ?>"
                                       placeholder="50"
                                       required
                                       autocomplete="off">
                            </div>

                            <div class="wr-chip-grid mt-3">
                                <?php foreach ($quickAmounts as $quickAmt): ?>
                                    <button type="button"
                                            class="wr-quick-chip <?= ((float)$prefillAmt === (float)$quickAmt) ? 'active' : '' ?>"
                                            data-quick-amount="<?= $quickAmt ?>">
                                        ₹<?= number_format($quickAmt) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <div id="amount-validation-feedback" class="text-danger small mt-2 d-none" style="font-size: 0.8rem;"></div>
                        </div>

                        <button type="submit"
                                id="btn-submit-topup"
                                class="btn wr-pay-btn d-flex align-items-center justify-content-center gap-2 mt-2"
                                <?= !$autoUpiEnabled ? 'disabled' : '' ?>>
                            <i class="bi bi-lightning-charge-fill"></i>
                            <span>Pay Online (Instant UPI)</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Collapsible Card: Manual QR / Screenshot Upload (Optional) -->
            <div class="wr-card">
                <button class="wr-manual-toggle collapsed"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#collapseManualTopup"
                        aria-expanded="false"
                        aria-controls="collapseManualTopup">
                    <span>Manual QR / Screenshot Upload (Optional)</span>
                    <i class="bi bi-caret-down-fill wr-caret small"></i>
                </button>
                <div class="collapse" id="collapseManualTopup">
                    <div class="card-body p-4 pt-2 border-top">
                        <?php if ($merchantUpiId !== ''): ?>
                            <div class="p-3 bg-light rounded-3 border mb-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                <div>
                                    <div class="text-uppercase text-muted fw-bold" style="font-size: 0.68rem; letter-spacing: 0.04em;">Merchant UPI ID</div>
                                    <div class="fw-bold text-dark font-monospace small mt-0.5"><?= e($merchantUpiId) ?></div>
                                    <div class="text-muted" style="font-size: 0.72rem;"><?= e($merchantName) ?></div>
                                </div>
                                <div id="manualUpiQrPreview"
                                     class="bg-white p-1.5 rounded-2 border"
                                     data-upi-id="<?= e($merchantUpiId) ?>"
                                     data-merchant-name="<?= e($merchantName) ?>"></div>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="/wallet/topup/manual" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <div class="row g-2.5">
                                <div class="col-sm-6">
                                    <label class="form-label small fw-semibold text-secondary mb-1">Amount Paid (₹) <span class="text-danger">*</span></label>
                                    <input type="number" name="manual_amount" class="form-control form-control-sm" min="50" max="50000" step="any" placeholder="Min 50" required>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label small fw-semibold text-secondary mb-1">12-Digit UTR / Ref No. <span class="text-danger">*</span></label>
                                    <input type="text" name="manual_utr" class="form-control form-control-sm font-monospace" minlength="6" maxlength="32" placeholder="e.g. 429812345678" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold text-secondary mb-1">Payment Screenshot <span class="text-muted fw-normal">(JPG, PNG, PDF)</span></label>
                                    <input type="file" name="payment_screenshot" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold text-secondary mb-1">Remarks <span class="text-muted fw-normal">(Optional)</span></label>
                                    <input type="text" name="manual_notes" class="form-control form-control-sm" maxlength="200" placeholder="Payment app name or note">
                                </div>
                                <div class="col-12 mt-2">
                                    <button type="submit" class="btn btn-sm btn-primary fw-semibold w-100 py-2">
                                        <i class="bi bi-cloud-arrow-up me-1"></i> Submit for Admin Verification
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: Recent Online Recharges -->
        <div class="col-12 col-lg-7">
            <div class="wr-card">
                <div class="wr-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-clock text-primary fs-5"></i>
                        <h2 class="h6 fw-bold mb-0 text-dark">Recent Online Recharges</h2>
                    </div>
                    <span class="wr-orders-pill font-monospace"><?= count($recentOrders) ?> Orders</span>
                </div>

                <div class="wr-table-scroll">
                    <table class="table wr-table mb-0">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>UTR / Mode</th>
                                <th>Date</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentOrders)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted small">
                                        <i class="bi bi-inbox fs-3 d-block mb-1 opacity-50"></i>
                                        No recent recharge orders found
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recentOrders as $ro): ?>
                                    <?php
                                        $st = strtoupper((string)($ro['status'] ?? 'PENDING'));
                                        $isManualOrder = (($ro['provider'] ?? 'ALL_API') === 'MANUAL_UPI');
                                        $utrOrMode = trim((string)($ro['provider_utr'] ?: ($isManualOrder ? 'MANUAL' : ($ro['provider_txn_id'] ?: '-'))));
                                    ?>
                                    <tr>
                                        <td class="fw-bold text-dark font-monospace">
                                            <?= e($ro['order_id']) ?>
                                        </td>
                                        <td class="fw-bold text-dark">
                                            ₹<?= number_format((float)$ro['amount'], 2) ?>
                                        </td>
                                        <td>
                                            <?php if ($st === 'PAID'): ?>
                                                <span class="wr-status-pill wr-st-paid">
                                                    <i class="bi bi-check2"></i> SUCCESS
                                                </span>
                                            <?php elseif ($st === 'FAILED'): ?>
                                                <span class="wr-status-pill wr-st-failed">FAILED</span>
                                            <?php elseif ($st === 'EXPIRED'): ?>
                                                <span class="wr-status-pill wr-st-expired">EXPIRED</span>
                                            <?php else: ?>
                                                <span class="wr-status-pill wr-st-pending">
                                                    &bull; PENDING
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="font-monospace text-dark">
                                            <?= e($utrOrMode ?: '-') ?>
                                        </td>
                                        <td class="text-muted">
                                            <?= date('Y-m-d H:i', strtotime($ro['created_at'])) ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($st === 'PENDING' && !$isManualOrder): ?>
                                                <button type="button"
                                                        class="btn btn-xs btn-outline-warning fw-bold py-1 px-2.5 rounded-2 btn-open-qr"
                                                        data-order-id="<?= e($ro['order_id']) ?>">
                                                    Pay / Check
                                                </button>
                                            <?php elseif ($isManualOrder && !empty($ro['qr_image_url'])): ?>
                                                <a href="<?= e($ro['qr_image_url']) ?>" target="_blank" class="btn btn-xs btn-outline-secondary py-1 px-2 rounded-2">
                                                    <i class="bi bi-image"></i> Proof
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: UPI Payment & Dynamic QR Modal -->
<div class="modal fade" id="qrModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 380px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-0 pb-0 pt-3 px-3.5 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-shield-check text-success fs-5"></i>
                    <span class="fw-bold text-dark small text-uppercase" style="letter-spacing: 0.5px;">UPI Scan &amp; Pay</span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3.5 pt-2 text-center">
                <!-- Loading State -->
                <div id="qrLoadingState" class="py-5">
                    <div class="spinner-border text-warning" role="status" style="width: 2.75rem; height: 2.75rem;">
                        <span class="visually-hidden">Loading QR...</span>
                    </div>
                    <div class="small text-muted mt-2 fw-semibold">Connecting to UPI Gateway...</div>
                </div>

                <!-- Ready State -->
                <div id="qrReadyState" style="display: none;">
                    <div class="p-2.5 bg-light rounded-3 border mb-3 text-start d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.65rem; letter-spacing: 0.5px;">Order Reference</div>
                            <div class="d-flex align-items-center gap-1.5">
                                <span class="font-monospace fw-bold text-dark small" id="qrModalOrderId">&mdash;</span>
                                <button type="button" id="btnCopyOrderId" class="btn btn-link btn-sm p-0 text-primary text-decoration-none" title="Copy Order ID">
                                    <i class="bi bi-clipboard"></i>
                                </button>
                                <span id="copyFeedback" class="badge bg-success small py-0.5 px-1.5" style="display: none; font-size: 0.65rem;">Copied!</span>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.65rem; letter-spacing: 0.5px;">Pay Amount</div>
                            <span class="badge bg-primary text-white fs-6 fw-bold px-2.5 py-1" id="qrModalAmountBadge">₹0.00</span>
                        </div>
                    </div>

                    <div id="qrCanvasWrapper" class="d-flex justify-content-center align-items-center my-2" style="min-height: 240px;">
                        <div id="qrCanvasContainer" class="p-2 bg-white rounded-3 border shadow-2xs d-inline-block"></div>
                        <img id="qrModalImg" src="" alt="Payment QR" class="img-fluid rounded-3 border shadow-2xs" style="display: none; width: 230px; height: 230px; object-fit: contain;">
                    </div>

                    <div class="small text-muted my-2 d-flex align-items-center justify-content-center gap-1.5" id="qrPollingStatusText">
                        <span class="spinner-grow spinner-grow-sm text-warning" style="width: 8px; height: 8px;"></span>
                        <span>Awaiting UPI payment confirmation...</span>
                    </div>

                    <div class="mt-3 pt-2 border-top">
                        <div class="small text-muted fw-semibold mb-2 text-uppercase" style="font-size: 0.68rem; letter-spacing: 0.5px;">Pay with UPI App</div>
                        <div class="row g-1.5 mb-2">
                            <div class="col-6">
                                <a id="upiIntentPhonePe" href="#" class="btn btn-sm btn-outline-secondary w-100 py-1.5 fw-bold d-flex align-items-center justify-content-center gap-1 text-dark" style="font-size: 0.78rem;">
                                    <i class="bi bi-phone text-primary"></i> PhonePe
                                </a>
                            </div>
                            <div class="col-6">
                                <a id="upiIntentGPay" href="#" class="btn btn-sm btn-outline-secondary w-100 py-1.5 fw-bold d-flex align-items-center justify-content-center gap-1 text-dark" style="font-size: 0.78rem;">
                                    <i class="bi bi-google text-danger"></i> Google Pay
                                </a>
                            </div>
                            <div class="col-6">
                                <a id="upiIntentPaytm" href="#" class="btn btn-sm btn-outline-secondary w-100 py-1.5 fw-bold d-flex align-items-center justify-content-center gap-1 text-dark" style="font-size: 0.78rem;">
                                    <i class="bi bi-wallet text-info"></i> Paytm
                                </a>
                            </div>
                            <div class="col-6">
                                <a id="upiIntentBhim" href="#" class="btn btn-sm btn-outline-secondary w-100 py-1.5 fw-bold d-flex align-items-center justify-content-center gap-1 text-dark" style="font-size: 0.78rem;">
                                    <i class="bi bi-upc-scan text-success"></i> BHIM / Other
                                </a>
                            </div>
                        </div>

                        <div id="paymentUrlWrapper" style="display: none;" class="mb-2">
                            <a id="directPaymentUrl" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border w-100 py-1 text-muted small fw-semibold">
                                <i class="bi bi-box-arrow-up-right me-1"></i> Open Gateway Payment Page
                            </a>
                        </div>

                        <button type="button" id="btnManualRecheck" class="btn btn-sm btn-outline-primary w-100 py-1.5 fw-bold rounded-2 mt-1">
                            <i class="bi bi-arrow-repeat me-1"></i> Re-check Status Now
                        </button>
                    </div>
                </div>

                <!-- Success State -->
                <div id="qrSuccessState" class="py-4 text-center" style="display: none;">
                    <div class="mb-3">
                        <div class="d-inline-flex align-items-center justify-content-center bg-success text-white rounded-circle shadow" style="width: 80px; height: 80px; animation: pulseSuccess 0.4s ease;">
                            <i class="bi bi-check-lg" style="font-size: 3.5rem;"></i>
                        </div>
                    </div>
                    <h5 class="fw-bold text-success mb-1">Payment Successful!</h5>
                    <p class="text-dark fw-semibold mb-2 fs-6">₹<span id="qrSuccessAmount">0.00</span> Credited to Wallet</p>
                    <div class="d-inline-block bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill small fw-bold mb-2">
                        <i class="bi bi-wallet2 me-1"></i> Balance: ₹<span id="qrSuccessNewBalance">&mdash;</span>
                    </div>
                    <div class="small text-muted mt-2">
                        <span class="spinner-grow spinner-grow-sm me-1"></span> Refreshing wallet page...
                    </div>
                </div>

                <!-- Error / Terminal State (Failed / Expired) -->
                <div id="qrErrorState" class="py-4 text-center" style="display: none;">
                    <i class="bi bi-exclamation-circle-fill text-danger fs-1"></i>
                    <h6 class="fw-bold text-danger mt-2 mb-1" id="qrErrorTitle">Payment Error</h6>
                    <p id="qrErrorMsg" class="small text-muted mb-3 px-3"></p>
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-secondary px-3" data-bs-dismiss="modal">Close</button>
                        <button type="button" id="btnRetryFromError" class="btn btn-sm btn-warning px-3 fw-bold">Try Again</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Standalone High-Speed QR Generator -->
<script src="/assets/js/qrcode.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('qrModal');
    const qrModal = new bootstrap.Modal(modalEl, { backdrop: 'static' });
    const form = document.getElementById('topup-initiate-form');
    const submitBtn = document.getElementById('btn-submit-topup');
    const amountInput = document.getElementById('topup_amount_input');
    const quickChips = document.querySelectorAll('.wr-quick-chip');
    const loadingState = document.getElementById('qrLoadingState');
    const readyState = document.getElementById('qrReadyState');
    const successState = document.getElementById('qrSuccessState');
    const errorState = document.getElementById('qrErrorState');
    const errorTitle = document.getElementById('qrErrorTitle');
    const errorMsg = document.getElementById('qrErrorMsg');
    const btnCopy = document.getElementById('btnCopyOrderId');
    const copyFeedback = document.getElementById('copyFeedback');
    const btnRecheck = document.getElementById('btnManualRecheck');
    const btnRetryError = document.getElementById('btnRetryFromError');
    const autoUpiAllowed = <?= $autoUpiEnabled ? 'true' : 'false' ?>;

    let pollInterval = null;
    let activeOrderId = null;
    let currentFixedUri = '';
    let isSubmitting = false;
    const POLL_INTERVAL_MS = 3500; // ~3.5 seconds strictly per specification
    const feedback = document.getElementById('amount-validation-feedback');

    function syncQuickChips() {
        const curVal = amountInput ? parseFloat(amountInput.value) : NaN;
        quickChips.forEach(chip => {
            const chipVal = parseFloat(chip.getAttribute('data-quick-amount'));
            chip.classList.toggle('active', !isNaN(curVal) && curVal === chipVal);
        });
    }

    quickChips.forEach(chip => {
        chip.addEventListener('click', function () {
            const val = this.getAttribute('data-quick-amount');
            if (amountInput && val) {
                amountInput.value = val;
                amountInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    });

    // Optional manual UPI QR preview when accordion opens
    const manualCollapse = document.getElementById('collapseManualTopup');
    const manualQrContainer = document.getElementById('manualUpiQrPreview');
    if (manualCollapse && manualQrContainer) {
        let manualQrRendered = false;
        manualCollapse.addEventListener('shown.bs.collapse', function () {
            if (manualQrRendered || typeof QRCode === 'undefined') return;
            const upiId = manualQrContainer.getAttribute('data-upi-id');
            const mName = manualQrContainer.getAttribute('data-merchant-name') || 'Merchant';
            if (!upiId) return;
            const upiUri = 'upi://pay?pa=' + encodeURIComponent(upiId) + '&pn=' + encodeURIComponent(mName) + '&cu=INR';
            new QRCode(manualQrContainer, {
                text: upiUri,
                width: 84,
                height: 84,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
            manualQrRendered = true;
        });
    }

    // Amount validation logic
    function validateAmount(showError = false) {
        const rawVal = amountInput ? amountInput.value.trim() : '';
        syncQuickChips();

        if (!autoUpiAllowed) {
            if (submitBtn) submitBtn.disabled = true;
            return false;
        }

        if (rawVal === '') {
            if (submitBtn) submitBtn.disabled = true;
            if (feedback) {
                if (showError) {
                    feedback.textContent = 'Please enter an amount.';
                    feedback.classList.remove('d-none');
                } else {
                    feedback.classList.add('d-none');
                }
            }
            return false;
        }

        const val = parseFloat(rawVal);
        if (isNaN(val) || val <= 0) {
            if (submitBtn) submitBtn.disabled = true;
            if (feedback) {
                if (showError) {
                    feedback.textContent = 'Please enter a valid positive amount.';
                    feedback.classList.remove('d-none');
                } else {
                    feedback.classList.add('d-none');
                }
            }
            return false;
        }

        if (val < 50) {
            if (submitBtn) submitBtn.disabled = true;
            if (feedback) {
                if (showError) {
                    feedback.textContent = 'Minimum amount is ₹50.';
                    feedback.classList.remove('d-none');
                } else {
                    feedback.classList.add('d-none');
                }
            }
            return false;
        }

        if (val > 50000) {
            if (submitBtn) submitBtn.disabled = true;
            if (feedback) {
                if (showError) {
                    feedback.textContent = 'Maximum amount is ₹50,000.';
                    feedback.classList.remove('d-none');
                } else {
                    feedback.classList.add('d-none');
                }
            }
            return false;
        }

        if (feedback) {
            feedback.textContent = '';
            feedback.classList.add('d-none');
        }
        if (submitBtn) submitBtn.disabled = false;
        return true;
    }

    if (amountInput) {
        amountInput.addEventListener('input', function () {
            validateAmount(this.value.trim() !== '');
        });
        amountInput.addEventListener('blur', function () {
            if (this.value.trim() !== '') {
                validateAmount(true);
            }
        });
    }

    // Initialize button & chip states
    validateAmount(false);

    // Copy Order ID
    if (btnCopy) {
        btnCopy.addEventListener('click', function () {
            const orderId = document.getElementById('qrModalOrderId').textContent.trim();
            if (!orderId || orderId === '—') return;
            navigator.clipboard.writeText(orderId).then(() => {
                copyFeedback.style.display = 'inline';
                setTimeout(() => { copyFeedback.style.display = 'none'; }, 2000);
            }).catch(() => {});
        });
    }

    function showState(state) {
        loadingState.style.display = (state === 'loading') ? 'block' : 'none';
        readyState.style.display = (state === 'ready') ? 'block' : 'none';
        successState.style.display = (state === 'success') ? 'block' : 'none';
        errorState.style.display = (state === 'error') ? 'block' : 'none';
    }

    function stopPolling() {
        if (pollInterval) {
            clearInterval(pollInterval);
            pollInterval = null;
        }
    }

    function updateTopbarBalance(newBal) {
        if (newBal === null || newBal === undefined) return;
        const num = parseFloat(newBal);
        if (isNaN(num)) return;
        const formatted = '₹' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.querySelectorAll('.topbar-balance-text, [data-wallet-balance]').forEach(el => {
            el.textContent = formatted;
        });
    }

    function setUpiAppIntents(fixedUri, paymentUrl) {
        currentFixedUri = fixedUri || '';
        const uri = fixedUri || '';

        const phonePeLink = document.getElementById('upiIntentPhonePe');
        const gPayLink = document.getElementById('upiIntentGPay');
        const paytmLink = document.getElementById('upiIntentPaytm');
        const bhimLink = document.getElementById('upiIntentBhim');
        const payUrlWrapper = document.getElementById('paymentUrlWrapper');
        const directPayUrl = document.getElementById('directPaymentUrl');

        if (uri) {
            phonePeLink.href = uri.replace(/^upi:\/\//i, 'phonepe://');
            gPayLink.href = uri.replace(/^upi:\/\//i, 'tez://upi/');
            paytmLink.href = uri.replace(/^upi:\/\//i, 'paytmmp://');
            bhimLink.href = uri;
        } else {
            phonePeLink.href = '#';
            gPayLink.href = '#';
            paytmLink.href = '#';
            bhimLink.href = '#';
        }

        if (paymentUrl) {
            directPayUrl.href = paymentUrl;
            payUrlWrapper.style.display = 'block';
        } else {
            payUrlWrapper.style.display = 'none';
        }
    }

    function renderQr(data) {
        document.getElementById('qrModalOrderId').textContent = data.order_id || '';
        const amt = parseFloat(data.amount || 0);
        document.getElementById('qrModalAmountBadge').textContent = '₹' + amt.toFixed(2);
        document.getElementById('qrSuccessAmount').textContent = amt.toFixed(2);

        setUpiAppIntents(data.fixed_uri, data.payment_url);

        const container = document.getElementById('qrCanvasContainer');
        const fallbackImg = document.getElementById('qrModalImg');
        container.innerHTML = '';

        if (data.fixed_uri && typeof QRCode !== 'undefined') {
            try {
                new QRCode(container, {
                    text: data.fixed_uri,
                    width: 230,
                    height: 230,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
                container.style.display = 'inline-block';
                fallbackImg.style.display = 'none';
            } catch (e) {
                container.style.display = 'none';
                fallbackImg.src = data.qr_image_url || '';
                fallbackImg.style.display = 'block';
            }
        } else if (data.qr_image_url) {
            container.style.display = 'none';
            fallbackImg.src = data.qr_image_url;
            fallbackImg.style.display = 'block';
        }

        showState('ready');
        startPolling(data.order_id);
    }

    function handleSuccess(data) {
        stopPolling();
        if (data.amount) {
            document.getElementById('qrSuccessAmount').textContent = parseFloat(data.amount).toFixed(2);
        }
        if (data.new_balance !== undefined && data.new_balance !== null) {
            document.getElementById('qrSuccessNewBalance').textContent = parseFloat(data.new_balance).toFixed(2);
            updateTopbarBalance(data.new_balance);
        }
        showState('success');
        setTimeout(function () {
            window.location.href = '/wallet/topup';
        }, 2200);
    }

    function handleTerminalFailure(status, message) {
        stopPolling();
        errorTitle.textContent = (status === 'EXPIRED') ? 'Order Expired' : 'Payment Failed';
        errorMsg.textContent = message || ((status === 'EXPIRED') ? 'This payment order has expired. Please initiate a new recharge.' : 'Payment failed or was declined by the bank.');
        showState('error');
    }

    function pollCheck(orderId) {
        if (!orderId) return;
        fetch('/wallet/topup/status?order_id=' + encodeURIComponent(orderId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(data => {
            if (data && (data.status === 'PAID' || data.credited)) {
                handleSuccess(data);
            } else if (data && (data.status === 'FAILED' || data.status === 'EXPIRED')) {
                handleTerminalFailure(data.status, data.message);
            }
        })
        .catch(() => {});
    }

    function startPolling(orderId) {
        stopPolling();
        activeOrderId = orderId;
        pollInterval = setInterval(function () {
            if (!activeOrderId) {
                stopPolling();
                return;
            }
            pollCheck(activeOrderId);
        }, POLL_INTERVAL_MS);
    }

    // Modal closed -> immediately stop polling & restore button
    modalEl.addEventListener('hidden.bs.modal', function () {
        stopPolling();
        activeOrderId = null;
        isSubmitting = false;
        validateAmount(false);
        if (submitBtn) {
            submitBtn.innerHTML = '<i class="bi bi-lightning-charge-fill"></i> <span>Pay Online (Instant UPI)</span>';
        }
    });

    // Manual Recheck button clicked
    if (btnRecheck) {
        btnRecheck.addEventListener('click', function () {
            if (!activeOrderId) return;
            btnRecheck.disabled = true;
            btnRecheck.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Checking...';
            fetch('/wallet/topup/status?order_id=' + encodeURIComponent(activeOrderId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data && (data.status === 'PAID' || data.credited)) {
                    handleSuccess(data);
                } else if (data && (data.status === 'FAILED' || data.status === 'EXPIRED')) {
                    handleTerminalFailure(data.status, data.message);
                } else {
                    btnRecheck.disabled = false;
                    btnRecheck.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i> Re-check Status Now';
                }
            })
            .catch(() => {
                btnRecheck.disabled = false;
                btnRecheck.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i> Re-check Status Now';
            });
        });
    }

    // Retry from error state button
    if (btnRetryError) {
        btnRetryError.addEventListener('click', function () {
            qrModal.hide();
            if (form) form.requestSubmit();
        });
    }

    // Form submit -> AJAX initiate and open QR modal
    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (isSubmitting) return;

            if (!validateAmount(true)) {
                if (amountInput) amountInput.focus();
                return;
            }

            isSubmitting = true;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> <span>Generating QR...</span>';

            showState('loading');
            qrModal.show();

            const formData = new FormData(form);
            formData.append('ajax', '1');

            fetch('/wallet/topup/initiate', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success && (data.qr_image_url || data.fixed_uri)) {
                    renderQr(data);
                } else {
                    errorTitle.textContent = 'Initiation Failed';
                    errorMsg.textContent = data.message || 'Unable to generate QR code.';
                    showState('error');
                }
            })
            .catch(() => {
                errorTitle.textContent = 'Connection Error';
                errorMsg.textContent = 'Network error while generating QR. Please try again.';
                showState('error');
            })
            .finally(() => {
                isSubmitting = false;
                validateAmount(false);
                submitBtn.innerHTML = '<i class="bi bi-lightning-charge-fill"></i> <span>Pay Online (Instant UPI)</span>';
            });
        });
    }

    // "Pay / Check" button clicked on pending orders in the table
    document.querySelectorAll('.btn-open-qr').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const orderId = this.getAttribute('data-order-id');
            if (!orderId) return;

            showState('loading');
            qrModal.show();

            fetch('/wallet/topup/pay?order_id=' + encodeURIComponent(orderId) + '&ajax=1', {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'PAID') {
                    handleSuccess(data);
                    return;
                }
                if (data.success && (data.qr_image_url || data.fixed_uri)) {
                    renderQr(data);
                } else {
                    errorTitle.textContent = 'Order Unavailable';
                    errorMsg.textContent = data.message || 'Could not load QR code.';
                    showState('error');
                }
            })
            .catch(() => {
                errorTitle.textContent = 'Network Error';
                errorMsg.textContent = 'Failed to load QR code.';
                showState('error');
            });
        });
    });

    // Check for URL parameter open_order
    const urlParams = new URLSearchParams(window.location.search);
    const autoOpenOrder = urlParams.get('open_order');
    if (autoOpenOrder) {
        showState('loading');
        qrModal.show();
        fetch('/wallet/topup/pay?order_id=' + encodeURIComponent(autoOpenOrder) + '&ajax=1', {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'PAID') {
                handleSuccess(data);
                return;
            }
            if (data.success && (data.qr_image_url || data.fixed_uri)) {
                renderQr(data);
            } else {
                errorTitle.textContent = 'Order Unavailable';
                errorMsg.textContent = data.message || 'Could not load QR code.';
                showState('error');
            }
        })
        .catch(() => {
            errorTitle.textContent = 'Network Error';
            errorMsg.textContent = 'Failed to load QR code.';
            showState('error');
        });
    }

    // Non-blocking background reconciliation for pending orders after page loads
    const hasPendingOrder = document.querySelector('.btn-open-qr');
    if (hasPendingOrder) {
        setTimeout(function () {
            fetch('/wallet/topup/reconcile-pending', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data && data.reconciled > 0) {
                    updateTopbarBalance(data.new_balance);
                    if (!activeOrderId) {
                        window.location.reload();
                    }
                }
            })
            .catch(() => {});
        }, 1500);
    }
});
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
