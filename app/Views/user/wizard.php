<?php require dirname(__DIR__) . '/layouts/header.php'; ?>
<?php
    $finalFee = (float)($pricingInfo['final_fee'] ?? ($activeDataType['fee_amount'] ?? 50.00));
    $currentUserId = (int)$currentUser['id'];
?>

<style>
/* Clean Full-Width Editable Table Styles (Labour Card 2.0 Row-Entry Flow) */
.table-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 0.65rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.03);
}
.entry-table th {
    font-size: 0.74rem;
    font-weight: 700;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.025em;
    background-color: #f8fafc;
    border-bottom: 1.5px solid #cbd5e1;
    white-space: nowrap;
    padding: 0.6rem 0.5rem;
}
.entry-table td {
    font-size: 0.82rem;
    vertical-align: top;
    padding: 0.5rem 0.45rem;
    border-color: #f1f5f9;
}
.entry-table tbody tr:hover {
    background-color: #f8fafc;
}
.row-serial-badge {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background-color: #0f172a;
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.72rem;
    font-weight: 800;
}
.bottom-bar {
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    border-bottom-left-radius: 0.65rem;
    border-bottom-right-radius: 0.65rem;
    padding: 0.75rem 1rem;
}
.metric-badge {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    padding: 0.35rem 0.75rem;
    border-radius: 0.5rem;
    font-size: 0.8rem;
}
/* Stack the existing controls when the table would overflow the workspace. */
.entry-label { display: none; }
.batch-entry { container-type: inline-size; }
@container (max-width: 1100px) {
    .batch-entry .table-responsive { min-height: 0 !important; overflow: visible; }
    .batch-entry .entry-table, .batch-entry #entriesTableBody {
        display: block; min-width: 0 !important; width: 100%; border: 0;
    }
    .entry-table thead { display: none; }
    .entry-table .entry-row {
        display: grid; grid-template-columns: minmax(0,1fr) auto; gap: 12px;
        padding: 12px; border: none; scroll-margin-top: 84px;
    }
    .entry-table .entry-row + .entry-row { border-top: 7px solid #edf2fa; }
    .entry-table .entry-row > td {
        grid-column: 1 / -1; min-width: 0; border: none; padding: 0;
        background: transparent; overflow-wrap: anywhere; box-shadow: none;
    }
    .entry-table .entry-row:hover { background: white; }
    .entry-table td:has(.row-details-cell > span.text-muted:only-child) { display: none; }
    .entry-table .entry-row > td:first-child {
        grid-area: 1 / 1; display: flex; align-items: center; gap: 8px;
        font-weight: 700; color: #1e40af;
    }
    .entry-table .entry-row > td:first-child::before { content: "Entry"; }
    .entry-table .row-serial-badge { background: #e0ebff; color: #164aba; }
    .entry-table .entry-row > td:last-child { grid-area: 1 / 2; }
    .entry-table .btn-delete-row { width: 42px; height: 40px; }
    .entry-table .entry-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; color: #344563; }
    .entry-table :is(.form-control,.form-select) {
        width: 100% !important; min-width: 0 !important; max-width: 100%; min-height: 46px;
        font-size: 16px !important; padding-inline-start: 11px; scroll-margin-top: 96px;
    }
    .entry-table .row-details-cell, .entry-table .row-details-cell * { min-width: 0 !important; max-width: 100%; }
    .entry-table .entry-row > td:has(.row-rate) {
        background: #eff6ff; border-radius: 8px; padding: 9px 12px; color: #1e40af; font-weight: 600;
    }
    .entry-table .entry-row > td:has(.row-rate)::before { content: "Entry fee"; float: left; }
    .batch-entry .card-header { flex-wrap: wrap; gap: 6px; padding: 10px 12px !important; }
    .batch-entry .card-footer { padding: 12px !important; }
    .batch-entry .card-footer > *, .batch-entry .card-footer button, .batch-entry .card-footer > div > div {
        width: 100%; justify-content: center !important; min-height: 44px;
    }
    .batch-entry #btnAddRow .bi-plus-lg { display: none; }
}
@container (min-width: 560px) and (max-width: 1100px) {
    .entry-table .entry-row { grid-template-columns: repeat(2,minmax(0,1fr)); }
    .entry-table .entry-row > td:last-child { justify-self: end; }
    .entry-table .entry-row > td:nth-child(n+2):nth-child(-n+5) { grid-column: auto; }
}
@container (max-width: 1100px) {
    .entry-table .entry-row:only-child > td:is(:first-child,:last-child),
    .entry-table td:has(.row-rate):has(.row-rate-spinner.d-none):not(:has(.row-rate:not(.text-muted))) { display: none; }
    .entry-table .entry-row { gap: 10px; }
    .entry-table .entry-label { margin-bottom: 3px; }
    .batch-entry .card-footer > div { justify-content: space-between !important; }
    .batch-entry .card-footer > div > div { flex: 1; min-width: 0; padding-inline: 6px !important; }
    .batch-entry .card-footer #btnSubmitAll { flex: 1; padding-inline: 8px !important; }
}
</style>

<!-- TOAST CONTAINER -->
<div id="toast-container" class="position-fixed top-0 end-0 p-3" style="z-index: 1080;"></div>

<div class="container-fluid px-2 px-md-4 py-2 mb-5" style="max-width: 1400px;">

    <?php if (empty($districts)): ?>
        <div class="alert alert-warning py-3 px-3.5 mb-3 rounded-3 shadow-2xs d-flex align-items-center gap-2">
            <i class="bi bi-info-circle-fill text-warning fs-5"></i>
            <div>
                कोई ब्लॉक उपलब्ध नहीं है। एडमिन से संपर्क करें।
            </div>
        </div>
    <?php endif; ?>

    <!-- FULL-WIDTH EDITABLE APPLICATIONS TABLE CARD -->

    <div class="batch-entry card shadow-sm border rounded-3 bg-white mb-3" style="border: 1px solid #e2e8f0;">
        <div class="card-header bg-white d-flex align-items-center gap-2 px-3 py-2">
            <h1 class="h6 fw-bold mb-0 me-auto">New Application</h1>
            <a href="/applications" class="btn btn-sm btn-outline-primary" aria-label="Application List"><i class="bi bi-list-ul"></i> List</a>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetAllRows()" aria-label="Reset all entries" title="Reset all entries"><i class="bi bi-arrow-counterclockwise"></i></button>
        </div>

        <div class="table-responsive" style="min-height: 220px;">
            <table class="table table-sm table-bordered align-middle mb-0 entry-table" style="min-width: 950px;">
                <thead>
                    <tr>
                        <th style="width: 40px;" class="text-center">#</th>
                        <th style="width: 175px;">District *</th>
                        <th style="width: 175px;">Block *</th>
                        <th style="width: 165px;">Application Code *</th>
                        <th style="width: 220px;">Application Number *</th>
                        <th style="min-width: 210px;">Applicant Name *</th>
                        <th style="width: 200px;">Additional Fields</th>
                        <th style="width: 95px;" class="text-end">Rate</th>
                        <th style="width: 50px;" class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody id="entriesTableBody">
                    <!-- Dynamic Rows populated via JavaScript -->
                </tbody>
            </table>
        </div>

        <!-- Bottom Action Bar (Left: + Add Row | Right: Total Fee & Submit Button) -->
        <div class="card-footer bg-white border-top p-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <!-- Left: + Add Row Button -->
            <button type="button" id="btnAddRow" class="btn btn-primary btn-sm px-3.5 py-2 fw-bold rounded-2 shadow-xs d-flex align-items-center gap-1.5" onclick="addNewRow()">
                <i class="bi bi-plus-lg"></i>
                <span id="btnAddRowText">+ Add Entry</span>
            </button>

            <!-- Right: Total Fee and Submit All Button -->
            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <div class="d-flex align-items-center gap-1 px-3 py-1.5 bg-light border rounded-2 shadow-2xs">
                    <span class="text-muted small">Total</span>
                    <strong class="text-primary font-monospace" id="metricTotalFee">₹0.00</strong>
                </div>

                <!-- Submit All Button (Green) -->
                <button type="button" id="btnSubmitAll" class="btn btn-success btn-sm px-4 py-2 fw-bold rounded-2 shadow-sm d-flex align-items-center gap-2" onclick="handleSubmitAll()">
                    <i class="bi bi-send-check" id="submitIcon"></i>
                    <span id="submitBtnText">Submit</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Shortfall Alert -->
    <div id="walletShortfallAlert" class="alert alert-danger py-2 px-3 rounded-2 shadow-2xs d-flex align-items-center justify-content-between small d-none mb-3">
        <div>
            <i class="bi bi-exclamation-triangle-fill text-danger me-1"></i>
            <span>Insufficient Wallet Balance! Shortfall: <strong id="shortfallAmount" class="font-monospace">₹0.00</strong></span>
        </div>
        <a href="/wallet/topup" class="btn btn-xs btn-danger py-0.5 px-3 fw-bold rounded-pill">Recharge Wallet</a>
    </div>

</div>

<!-- UPDATED RATES CONFIRMATION POPUP MODAL -->
<div class="modal fade" id="modalPriceChange" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 500px;">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header bg-warning-subtle border-0 px-4 pt-4 pb-2">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Rate Update Detected</h5>
                        <p class="text-muted small mb-0" style="font-size: 0.76rem;">Rate rules were updated on the server</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <p class="text-secondary small mb-3" id="priceChangeDescription">
                    The rates for your batch have changed. Please review the updated rates below:
                </p>
                <div class="table-responsive rounded-3 border mb-3">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.8rem;">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Applicant</th>
                                <th class="text-end">Previous</th>
                                <th class="text-end text-primary">New Rate</th>
                            </tr>
                        </thead>
                        <tbody id="priceChangeTableBody">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
                <div class="p-3 bg-light rounded-3 d-flex justify-content-between align-items-center border">
                    <span class="fw-semibold text-secondary small">New Total Batch Fee:</span>
                    <strong class="fs-5 text-primary font-monospace" id="modalNewTotalFee">₹0.00</strong>
                </div>
            </div>
            <div class="modal-footer bg-light border-0 px-4 py-3 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold" data-bs-dismiss="modal">
                    Cancel
                </button>
                <button type="button" id="btnConfirmPriceChange" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold shadow-sm d-inline-flex align-items-center gap-1">
                    <i class="bi bi-check2-circle"></i>
                    <span>Accept &amp; Submit</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- GENERAL ALERT / NOTICE MODAL -->
<div class="modal fade" id="modalGeneralAlert" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content rounded-4 border-0 shadow-lg text-center p-4">
            <div class="my-2">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle p-3 mb-2" id="alertModalIconWrapper" style="width: 70px; height: 70px; background-color: #fee2e2; color: #dc2626;">
                    <i id="alertModalIcon" class="bi bi-exclamation-triangle-fill fs-2"></i>
                </div>
            </div>
            <h5 class="fw-bold text-dark mb-2" id="alertModalTitle">Notice</h5>
            <p class="text-secondary small mb-4" id="alertModalBody"></p>
            <div class="d-flex justify-content-center">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4 fw-bold" data-bs-dismiss="modal">
                    OK
                </button>
            </div>
        </div>
    </div>
</div>

<!-- SUCCESS CONFIRMATION MODAL -->
<div class="modal fade" id="modalBatchSuccess" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 380px;">
        <div class="modal-content rounded-4 border-0 shadow-lg text-center p-4">
            <div class="my-3">
                <i class="bi bi-check-circle-fill text-success" style="font-size: 4rem;"></i>
            </div>
            <h4 class="h5 fw-bold text-dark mb-4">Your Application Submitted</h4>
            <div class="d-flex justify-content-center">
                <a href="/applications" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold">
                    <i class="bi bi-folder2-open me-1"></i> View Applications
                </a>
            </div>
        </div>
    </div>
</div>

<!-- LIGHTBOX ZOOM MODAL -->
<div class="modal fade" id="modalImageZoom" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-transparent border-0 text-center">
            <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3 z-3" data-bs-dismiss="modal"></button>
            <img id="modalZoomImg" src="" alt="Zoomed Preview" class="img-fluid rounded-4 shadow-lg" style="max-height: 85vh;">
        </div>
    </div>
</div>

<script>
// Master Districts data passed from server
window.DISTRICTS = window.DISTRICTS_DATA = <?= json_encode(array_map(function($d) {
    return [
        'id' => (int)$d['id'],
        'name' => $d['name'],
        'name_hi' => $d['name_hi'] ?? '',
        'state' => $d['state'] ?? 'Bihar'
    ];
}, $districts)) ?>;

// Copied Data if redirected from Application List
window.COPIED_DATA = <?= !empty($copiedData) ? json_encode($copiedData) : 'null' ?>;

</script>

<?php require __DIR__ . '/wizard_script.php'; ?>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
