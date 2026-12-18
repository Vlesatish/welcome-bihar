<?php
declare(strict_types=1);

require dirname(__DIR__) . '/layouts/header.php';

$isAdmin = !empty($isAdmin);
$serviceEnabled = isset($serviceEnabled) ? (bool)$serviceEnabled : true;
$serviceFee = isset($serviceFee) ? (float)$serviceFee : 0.00;
$result = $result ?? null;
$adminLogs = isset($adminLogs) && is_array($adminLogs) ? $adminLogs : [];
$adminStats = isset($adminStats) && is_array($adminStats) ? $adminStats : ['total' => 0, 'success' => 0, 'failed' => 0];
?>

<style>
.a2p-card {
    max-width: 440px;
    margin: 1.25rem auto 1.5rem;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
    overflow: hidden;
}
.a2p-header {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}
.a2p-input {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 1.15rem;
    letter-spacing: 0.1em;
    font-weight: 600;
    padding: 0.65rem 0.9rem;
    border-radius: 10px;
}
.a2p-result {
    border-radius: 12px;
    padding: 1rem 1.1rem;
    margin-top: 1rem;
}
.a2p-result-ok {
    background: #f0fdf4;
    border: 1px solid #86efac;
}
.a2p-result-err {
    background: #fef2f2;
    border: 1px solid #fca5a5;
    color: #991b1b;
}
.a2p-pan-value {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 1.45rem;
    font-weight: 800;
    letter-spacing: 0.12em;
    color: #065f46;
}
.a2p-aadhaar-value {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.9rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    color: #334155;
}
</style>

<div class="a2p-card">
    <div class="a2p-header">
        <h1 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
            <i class="bi bi-credit-card-2-front text-primary"></i>
            <span>Aadhaar to PAN</span>
        </h1>
        <div class="d-flex align-items-center gap-2">
            <?php if (!$isAdmin && $serviceFee > 0): ?>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">₹<?= number_format($serviceFee, 2) ?></span>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <span class="badge <?= $serviceEnabled ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary' ?>">
                    <?= $serviceEnabled ? 'ON' : 'OFF' ?>
                </span>
                <a href="/admin/settings#aadhaar-pan-settings" class="btn btn-sm btn-outline-secondary py-0 px-2" title="API Settings">
                    <i class="bi bi-gear"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="p-3 p-sm-4">
        <?php if (!$serviceEnabled && !$isAdmin): ?>
            <div class="alert alert-warning mb-0 py-2 small text-center">
                Service currently unavailable.
            </div>
        <?php else: ?>
            <form id="a2pForm" method="POST" action="/services/aadhaar-to-pan" autocomplete="off">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="aadhaar_no" class="form-label small fw-semibold text-secondary mb-1">Aadhaar Number</label>
                    <input
                        type="text"
                        id="aadhaar_no"
                        name="aadhaar_no"
                        class="form-control a2p-input"
                        inputmode="numeric"
                        maxlength="12"
                        pattern="[0-9]{12}"
                        placeholder="000000000000"
                        value="<?= e((string)($result['aadhaar_no'] ?? '')) ?>"
                        required
                        autofocus
                    >
                </div>

                <button type="submit" id="a2pSubmitBtn" class="btn btn-primary w-100 fw-semibold py-2">
                    <span class="btn-label">Submit</span>
                    <span class="btn-spin d-none">
                        <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                        Checking...
                    </span>
                </button>
            </form>

            <div id="a2pResultBox" class="<?= $result ? '' : 'd-none' ?>">
                <?php if ($result && !empty($result['success'])): ?>
                    <div class="a2p-result a2p-result-ok">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <div>
                                <div class="small text-success fw-semibold">PAN Number</div>
                                <div class="a2p-pan-value" id="a2pPanText"><?= e((string)$result['pan_no']) ?></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success" id="a2pCopyBtn" title="Copy PAN">
                                <i class="bi bi-clipboard"></i>
                            </button>
                        </div>
                        <div class="mt-2 pt-2 border-top border-success-subtle d-flex justify-content-between align-items-center">
                            <span class="small text-muted">Aadhaar</span>
                            <span class="a2p-aadhaar-value" id="a2pAadhaarText"><?= e((string)$result['aadhaar_no']) ?></span>
                        </div>
                    </div>
                <?php elseif ($result && empty($result['success'])): ?>
                    <div class="a2p-result a2p-result-err small fw-semibold text-center">
                        <?= e((string)($result['message'] ?? 'PAN not found')) ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($isAdmin): ?>
<div class="card border shadow-sm rounded-3 bg-white mt-3">
    <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div class="fw-bold small text-dark d-flex align-items-center gap-2">
            <i class="bi bi-clock-history text-primary"></i>
            <span>Recent Lookups</span>
        </div>
        <div class="d-flex align-items-center gap-2 small">
            <span class="badge bg-light text-dark border">Total: <?= (int)$adminStats['total'] ?></span>
            <span class="badge bg-success-subtle text-success border border-success-subtle">Found: <?= (int)$adminStats['success'] ?></span>
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Failed: <?= (int)$adminStats['failed'] ?></span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">Time</th>
                    <th>User</th>
                    <th>Role</th>
                    <th>Aadhaar</th>
                    <th>PAN</th>
                    <th>Status</th>
                    <th class="pe-3 text-end">Fee</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($adminLogs)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">No lookups yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($adminLogs as $log): ?>
                        <tr>
                            <td class="ps-3 text-muted text-nowrap"><?= date('d M, H:i', strtotime((string)$log['created_at'])) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= e((string)($log['user_name'] ?: ('User #' . $log['user_id']))) ?></div>
                                <?php if (!empty($log['user_mobile'])): ?>
                                    <div class="text-muted" style="font-size: 0.72rem;"><?= e((string)$log['user_mobile']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-light text-secondary border"><?= e((string)$log['user_role']) ?></span></td>
                            <td class="font-monospace"><?= e((string)$log['aadhaar_no']) ?></td>
                            <td class="font-monospace fw-bold text-success"><?= !empty($log['pan_no']) ? e((string)$log['pan_no']) : '-' ?></td>
                            <td>
                                <?php if (($log['status'] ?? '') === 'SUCCESS'): ?>
                                    <span class="badge bg-success-subtle text-success">Found</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger" title="<?= e((string)($log['message'] ?? '')) ?>">Failed</span>
                                <?php endif; ?>
                            </td>
                            <td class="pe-3 text-end">₹<?= number_format((float)($log['fee_charged'] ?? 0), 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    const form = document.getElementById('a2pForm');
    const input = document.getElementById('aadhaar_no');
    const btn = document.getElementById('a2pSubmitBtn');
    const resultBox = document.getElementById('a2pResultBox');
    if (!form || !input || !btn || !resultBox) return;

    const btnLabel = btn.querySelector('.btn-label');
    const btnSpin = btn.querySelector('.btn-spin');

    input.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 12);
    });

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function bindCopy(panValue) {
        const copyBtn = document.getElementById('a2pCopyBtn');
        if (!copyBtn) return;
        copyBtn.addEventListener('click', function () {
            const done = () => {
                copyBtn.innerHTML = '<i class="bi bi-check-lg"></i>';
                setTimeout(() => { copyBtn.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(panValue).then(done).catch(done);
            } else {
                const ta = document.createElement('textarea');
                ta.value = panValue;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                done();
            }
        });
    }

    const existingPan = document.getElementById('a2pPanText');
    if (existingPan) {
        bindCopy(existingPan.textContent.trim());
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const aadhaar = input.value.replace(/\D/g, '');
        if (aadhaar.length !== 12) {
            resultBox.classList.remove('d-none');
            resultBox.innerHTML = '<div class="a2p-result a2p-result-err small fw-semibold text-center">Enter 12-digit Aadhaar number.</div>';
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
                const uid = escapeHtml(data.aadhaar_no || aadhaar);
                resultBox.innerHTML =
                    '<div class="a2p-result a2p-result-ok">' +
                        '<div class="d-flex align-items-center justify-content-between gap-2">' +
                            '<div>' +
                                '<div class="small text-success fw-semibold">PAN Number</div>' +
                                '<div class="a2p-pan-value" id="a2pPanText">' + pan + '</div>' +
                            '</div>' +
                            '<button type="button" class="btn btn-sm btn-outline-success" id="a2pCopyBtn" title="Copy PAN">' +
                                '<i class="bi bi-clipboard"></i>' +
                            '</button>' +
                        '</div>' +
                        '<div class="mt-2 pt-2 border-top border-success-subtle d-flex justify-content-between align-items-center">' +
                            '<span class="small text-muted">Aadhaar</span>' +
                            '<span class="a2p-aadhaar-value">' + uid + '</span>' +
                        '</div>' +
                    '</div>';
                bindCopy(data.pan_no);

                if (typeof data.new_balance === 'number') {
                    document.querySelectorAll('[data-wallet-balance]').forEach(function (el) {
                        el.textContent = '₹' + data.new_balance.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    });
                }
            } else {
                const msg = escapeHtml((data && data.message) ? data.message : 'PAN not found.');
                resultBox.innerHTML = '<div class="a2p-result a2p-result-err small fw-semibold text-center">' + msg + '</div>';
            }
        } catch (err) {
            resultBox.classList.remove('d-none');
            resultBox.innerHTML = '<div class="a2p-result a2p-result-err small fw-semibold text-center">Network error. Please try again.</div>';
        } finally {
            btn.disabled = false;
            btnLabel.classList.remove('d-none');
            btnSpin.classList.add('d-none');
        }
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
