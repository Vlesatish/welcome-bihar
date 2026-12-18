<?php
declare(strict_types=1);

require dirname(__DIR__) . '/layouts/header.php';

$isAdmin = !empty($isAdmin);
$serviceEnabled = isset($serviceEnabled) ? (bool)$serviceEnabled : true;
$serviceFee = isset($serviceFee) ? (float)$serviceFee : 0.00;
$result = $result ?? null;
$recentLogs = isset($recentLogs) && is_array($recentLogs) ? $recentLogs : [];
$totalLogs = count($recentLogs);
$adminStats = isset($adminStats) && is_array($adminStats) ? $adminStats : [];
$searchQuery = isset($searchQuery) ? (string)$searchQuery : '';
$statusFilter = isset($statusFilter) ? (string)$statusFilter : '';
?>

<div class="row g-3 g-lg-4 py-3">
    <!-- LEFT: Compact Aadhaar to PAN Card (Matches Wallet Recharge style) -->
    <div class="col-12 col-lg-5 col-xl-4">
        <div class="card shadow-sm border rounded-3 bg-white" style="border: 1px solid #e2e8f0;">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-credit-card-2-front text-primary fs-5"></i>
                        <h1 class="h6 fw-bold mb-0 text-dark">Aadhaar to PAN</h1>
                    </div>
                    <div class="d-flex align-items-center gap-1.5">
                        <?php if (!$isAdmin && $serviceFee > 0): ?>
                            <span class="badge bg-light text-dark border font-monospace">₹<?= number_format($serviceFee, 2) ?></span>
                        <?php endif; ?>
                        <?php if ($isAdmin): ?>
                            <span class="badge <?= $serviceEnabled ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary border' ?>">
                                <?= $serviceEnabled ? 'ON' : 'OFF' ?>
                            </span>
                            <a href="/admin/settings#aadhaar-pan-settings" class="btn btn-sm btn-outline-secondary py-0 px-2" title="API Settings">
                                <i class="bi bi-gear"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!$serviceEnabled && !$isAdmin): ?>
                    <div class="alert alert-warning mb-0 py-2 small text-center">
                        Service currently unavailable.
                    </div>
                <?php else: ?>
                    <form id="a2pForm" method="POST" action="/services/aadhaar-to-pan" autocomplete="off">
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="aadhaar_no" class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                                Aadhaar Number
                            </label>
                            <div class="input-group input-group-lg">
                                <span class="input-group-text bg-light fw-bold text-dark border-end-0">
                                    <i class="bi bi-person-vcard"></i>
                                </span>
                                <input
                                    type="text"
                                    id="aadhaar_no"
                                    name="aadhaar_no"
                                    class="form-control form-control-lg fw-bold text-dark border-start-0 font-monospace"
                                    inputmode="numeric"
                                    maxlength="12"
                                    pattern="[0-9]{12}"
                                    placeholder="Enter Aadhaar number"
                                    value="<?= e((string)($result['aadhaar_no'] ?? '')) ?>"
                                    required
                                    autofocus
                                >
                            </div>
                        </div>

                        <?php $feeLabel = fmod($serviceFee, 1.0) == 0.0 ? number_format($serviceFee, 0) : number_format($serviceFee, 2); ?>
                        <button type="submit" id="a2pSubmitBtn" class="btn btn-warning btn-lg w-100 fw-bold shadow-sm py-2.5 d-flex align-items-center justify-content-center gap-2">
                            <span class="btn-label d-inline-flex align-items-center gap-2">
                                <i class="bi bi-search"></i>
                                <span>Find PAN Number<?php if (!$isAdmin && $serviceFee > 0): ?> · ₹<?= e($feeLabel) ?><?php endif; ?></span>
                            </span>
                            <span class="btn-spin d-none">
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                                Checking...
                            </span>
                        </button>
                        <?php if (!$isAdmin && $serviceFee > 0): ?>
                            <div class="text-center text-muted small mt-2 fw-semibold" style="font-size: 0.76rem;">
                                शुल्क: <strong class="text-dark">₹<?= e($feeLabel) ?></strong> वॉलेट से कटेगा (PAN मिलने पर)
                            </div>
                        <?php endif; ?>
                    </form>

                    <!-- Inline Instant Result -->
                    <div id="a2pResultBox" class="<?= $result ? 'mt-3' : 'd-none mt-3' ?>">
                        <?php if ($result && !empty($result['success'])): ?>
                            <div class="p-3 rounded-3 bg-success-subtle border border-success-subtle">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <div>
                                        <div class="text-success text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.5px;">PAN Number</div>
                                        <div class="font-monospace fw-bold text-success fs-4" style="letter-spacing: 0.08em;"><?= e((string)$result['pan_no']) ?></div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-success fw-bold js-copy-pan" data-pan="<?= e((string)$result['pan_no']) ?>">
                                        <i class="bi bi-clipboard me-1"></i>Copy
                                    </button>
                                </div>
                            </div>
                        <?php elseif ($result && empty($result['success'])): ?>
                            <div class="p-2.5 rounded-3 bg-danger-subtle border border-danger-subtle text-danger small fw-semibold text-center">
                                <?= e((string)($result['message'] ?? 'PAN not found')) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- RIGHT: Recent Aadhaar to PAN History (Matches Recent Top-Up Orders style) -->
    <div class="col-12 col-lg-7 col-xl-8">
        <?php if ($isAdmin): ?>
            <div class="row g-2 mb-3">
                <div class="col-4">
                    <div class="card shadow-2xs border rounded-3 bg-white p-2.5">
                        <div class="text-muted text-uppercase fw-bold" style="font-size: 0.65rem; letter-spacing: 0.04em;">Today</div>
                        <div class="fw-bold text-success font-monospace fs-5">₹<?= number_format((float)($adminStats['today_fee'] ?? 0), 2) ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="card shadow-2xs border rounded-3 bg-white p-2.5">
                        <div class="text-muted text-uppercase fw-bold" style="font-size: 0.65rem; letter-spacing: 0.04em;">This Month</div>
                        <div class="fw-bold text-primary font-monospace fs-5">₹<?= number_format((float)($adminStats['month_fee'] ?? 0), 2) ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="card shadow-2xs border rounded-3 bg-white p-2.5">
                        <div class="text-muted text-uppercase fw-bold" style="font-size: 0.65rem; letter-spacing: 0.04em;">Total · <?= (int)($adminStats['found_count'] ?? 0) ?> Found</div>
                        <div class="fw-bold text-dark font-monospace fs-5">₹<?= number_format((float)($adminStats['total_fee'] ?? 0), 2) ?></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border rounded-3 bg-white" style="border: 1px solid #e2e8f0;">
            <div class="card-header bg-white py-3 px-3.5 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history text-primary"></i>
                    <h2 class="h6 fw-bold mb-0 text-dark">Recent Aadhaar to PAN</h2>
                    <span class="badge bg-light text-secondary border font-monospace" id="a2pCountBadge"><?= $totalLogs ?> Records</span>
                </div>
                <?php if ($isAdmin): ?>
                    <form method="GET" action="/services/aadhaar-to-pan" class="d-flex align-items-center gap-1.5 flex-wrap">
                        <input type="text" name="q" class="form-control form-control-sm" style="width: 175px;" placeholder="Aadhaar / PAN / User" value="<?= e($searchQuery) ?>">
                        <select name="status" class="form-select form-select-sm" style="width: 105px;">
                            <option value="">All</option>
                            <option value="SUCCESS" <?= $statusFilter === 'SUCCESS' ? 'selected' : '' ?>>Found</option>
                            <option value="FAILED" <?= $statusFilter === 'FAILED' ? 'selected' : '' ?>>Failed</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold px-2.5"><i class="bi bi-search"></i></button>
                        <?php if ($searchQuery !== '' || $statusFilter !== ''): ?>
                            <a href="/services/aadhaar-to-pan" class="btn btn-sm btn-outline-secondary px-2" title="Clear"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light text-muted small text-uppercase fw-bold" style="font-size: 0.72rem;">
                            <tr>
                                <?php if ($isAdmin): ?>
                                    <th class="ps-3 py-2.5">User</th>
                                    <th class="py-2.5">Aadhaar Number</th>
                                <?php else: ?>
                                    <th class="ps-3 py-2.5">Aadhaar Number</th>
                                <?php endif; ?>
                                <th class="py-2.5">PAN Number</th>
                                <th class="py-2.5">Status</th>
                                <?php if ($isAdmin): ?>
                                    <th class="py-2.5">Fee</th>
                                <?php endif; ?>
                                <th class="py-2.5">Date</th>
                                <th class="text-end pe-3 py-2.5">Action</th>
                            </tr>
                        </thead>
                        <tbody id="a2pLogsTbody">
                            <?php if (empty($recentLogs)): ?>
                                <tr id="a2pEmptyRow">
                                    <td colspan="<?= $isAdmin ? 7 : 5 ?>" class="text-center py-4 text-muted small">
                                        <i class="bi bi-inbox fs-3 d-block mb-1 opacity-50"></i>
                                        No records found
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recentLogs as $log): ?>
                                    <?php $isOk = strtoupper((string)($log['status'] ?? '')) === 'SUCCESS' && !empty($log['pan_no']); ?>
                                    <tr>
                                        <?php if ($isAdmin): ?>
                                            <td class="ps-3 small">
                                                <div class="fw-bold text-dark"><?= e((string)($log['user_name'] ?: ('User #' . $log['user_id']))) ?></div>
                                                <div class="text-muted" style="font-size: 0.7rem;"><?= e((string)($log['user_role'] ?? '')) ?></div>
                                            </td>
                                            <td class="font-monospace small fw-bold text-dark">
                                                <?= e((string)$log['aadhaar_no']) ?>
                                            </td>
                                        <?php else: ?>
                                            <td class="ps-3 font-monospace small fw-bold text-dark">
                                                <?= e((string)$log['aadhaar_no']) ?>
                                            </td>
                                        <?php endif; ?>
                                        <td class="font-monospace fw-bold text-dark">
                                            <?= $isOk ? e((string)$log['pan_no']) : '<span class="text-muted fw-normal">—</span>' ?>
                                        </td>
                                        <td>
                                            <?php if ($isOk): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 small fw-bold">
                                                    <i class="bi bi-check-circle-fill me-1"></i>FOUND
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 small fw-bold" title="<?= e((string)($log['message'] ?? '')) ?>">
                                                    FAILED
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($isAdmin): ?>
                                            <td class="font-monospace small fw-semibold text-dark text-nowrap">
                                                <?= (float)($log['fee_charged'] ?? 0) > 0 ? '₹' . number_format((float)$log['fee_charged'], 0) : '<span class="text-muted">—</span>' ?>
                                            </td>
                                        <?php endif; ?>
                                        <td class="small text-muted text-nowrap">
                                            <?= date('d M, h:i A', strtotime((string)$log['created_at'])) ?>
                                        </td>
                                        <td class="text-end pe-3">
                                            <?php if ($isOk): ?>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning fw-bold py-0.5 px-2.5 rounded-2 shadow-2xs js-copy-pan"
                                                        data-pan="<?= e((string)$log['pan_no']) ?>"
                                                        style="font-size: 0.75rem;">
                                                    Copy PAN
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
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

<script>
(function () {
    const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
    const form = document.getElementById('a2pForm');
    const input = document.getElementById('aadhaar_no');
    const btn = document.getElementById('a2pSubmitBtn');
    const resultBox = document.getElementById('a2pResultBox');
    const tbody = document.getElementById('a2pLogsTbody');
    const countBadge = document.getElementById('a2pCountBadge');
    let recordCount = <?= (int)$totalLogs ?>;

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function copyText(text, triggerBtn) {
        if (!text) return;
        const done = () => {
            if (!triggerBtn) return;
            const orig = triggerBtn.innerHTML;
            triggerBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copied';
            setTimeout(() => { triggerBtn.innerHTML = orig; }, 1400);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(done);
        } else {
            const ta = document.createElement('textarea');
            ta.value = text;
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            done();
        }
    }

    document.addEventListener('click', function (e) {
        const copyBtn = e.target.closest('.js-copy-pan');
        if (copyBtn) {
            copyText(copyBtn.getAttribute('data-pan') || '', copyBtn);
        }
    });

    if (!form || !input || !btn || !resultBox) return;

    const btnLabel = btn.querySelector('.btn-label');
    const btnSpin = btn.querySelector('.btn-spin');

    input.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 12);
    });

    function prependRow(data, aadhaar) {
        if (!tbody) return;
        const emptyRow = document.getElementById('a2pEmptyRow');
        if (emptyRow) emptyRow.remove();

        const ok = !!(data && data.success && data.pan_no);
        const uid = escapeHtml((data && data.aadhaar_no) ? data.aadhaar_no : aadhaar);
        const pan = ok ? escapeHtml(data.pan_no) : '';
        const dateLabel = escapeHtml((data && data.date_label) ? data.date_label : 'Just now');
        const msg = escapeHtml((data && data.message) ? data.message : '');

        let userCell = '';
        if (isAdmin) {
            userCell =
                '<td class="ps-3 small">' +
                    '<div class="fw-bold text-dark">' + escapeHtml((data && data.user_name) ? data.user_name : 'Admin') + '</div>' +
                    '<div class="text-muted" style="font-size: 0.7rem;">' + escapeHtml((data && data.user_role) ? data.user_role : 'ADMIN') + '</div>' +
                '</td>' +
                '<td class="font-monospace small fw-bold text-dark">' + uid + '</td>';
        } else {
            userCell = '<td class="ps-3 font-monospace small fw-bold text-dark">' + uid + '</td>';
        }

        const panCell = '<td class="font-monospace fw-bold text-dark">' + (ok ? pan : '<span class="text-muted fw-normal">—</span>') + '</td>';
        const statusCell = ok
            ? '<td><span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 small fw-bold"><i class="bi bi-check-circle-fill me-1"></i>FOUND</span></td>'
            : '<td><span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 small fw-bold" title="' + msg + '">FAILED</span></td>';
        const feeCell = isAdmin ? '<td class="font-monospace small fw-semibold text-dark text-nowrap"><span class="text-muted">—</span></td>' : '';
        const dateCell = '<td class="small text-muted text-nowrap">' + dateLabel + '</td>';
        const actionCell = ok
            ? '<td class="text-end pe-3"><button type="button" class="btn btn-sm btn-outline-warning fw-bold py-0.5 px-2.5 rounded-2 shadow-2xs js-copy-pan" data-pan="' + pan + '" style="font-size: 0.75rem;">Copy PAN</button></td>'
            : '<td class="text-end pe-3"><span class="text-muted small">—</span></td>';

        const tr = document.createElement('tr');
        tr.innerHTML = userCell + panCell + statusCell + feeCell + dateCell + actionCell;
        tbody.insertBefore(tr, tbody.firstChild);

        recordCount += 1;
        if (countBadge) {
            countBadge.textContent = recordCount + ' Records';
        }
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const aadhaar = input.value.replace(/\D/g, '');
        if (aadhaar.length !== 12) {
            resultBox.classList.remove('d-none');
            resultBox.innerHTML = '<div class="p-2.5 rounded-3 bg-danger-subtle border border-danger-subtle text-danger small fw-semibold text-center">Enter 12-digit Aadhaar number.</div>';
            input.focus();
            return;
        }

        btn.disabled = true;
        btnLabel.classList.add('d-none');
        btnSpin.classList.remove('d-none');
        resultBox.classList.add('d-none');
        resultBox.innerHTML = '';

        try {
            const fd = new FormData(form);
            fd.set('aadhaar_no', aadhaar);
            fd.set('ajax', '1');

            const res = await fetch('/api/aadhaar-to-pan', {
                method: 'POST',
                body: fd,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();

            resultBox.classList.remove('d-none');
            if (data && data.success && data.pan_no) {
                const pan = escapeHtml(data.pan_no);
                resultBox.innerHTML =
                    '<div class="p-3 rounded-3 bg-success-subtle border border-success-subtle">' +
                        '<div class="d-flex align-items-center justify-content-between gap-2">' +
                            '<div>' +
                                '<div class="text-success text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.5px;">PAN Number</div>' +
                                '<div class="font-monospace fw-bold text-success fs-4" style="letter-spacing: 0.08em;">' + pan + '</div>' +
                            '</div>' +
                            '<button type="button" class="btn btn-sm btn-outline-success fw-bold js-copy-pan" data-pan="' + pan + '">' +
                                '<i class="bi bi-clipboard me-1"></i>Copy' +
                            '</button>' +
                        '</div>' +
                    '</div>';

                if (typeof data.new_balance === 'number') {
                    document.querySelectorAll('[data-wallet-balance]').forEach(function (el) {
                        el.textContent = '₹' + data.new_balance.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    });
                }
            } else {
                const msg = escapeHtml((data && data.message) ? data.message : 'PAN not found.');
                resultBox.innerHTML = '<div class="p-2.5 rounded-3 bg-danger-subtle border border-danger-subtle text-danger small fw-semibold text-center">' + msg + '</div>';
            }

            if (res.ok) {
                prependRow(data, aadhaar);
            }
        } catch (err) {
            resultBox.classList.remove('d-none');
            resultBox.innerHTML = '<div class="p-2.5 rounded-3 bg-danger-subtle border border-danger-subtle text-danger small fw-semibold text-center">Network error. Please try again.</div>';
        } finally {
            btn.disabled = false;
            btnLabel.classList.remove('d-none');
            btnSpin.classList.add('d-none');
        }
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
