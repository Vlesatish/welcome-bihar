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

                        <?php require dirname(__DIR__) . '/partials/partner_account_picker.php'; ?>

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
            <?php
                $docService = 'pan';
                $docHeading = 'New PAN Card API Documentation (API User / Developer ko bhejein)';
                require dirname(__DIR__) . '/partials/partner_api_docs_tabs.php';
            ?>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
