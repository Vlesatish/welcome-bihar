<?php
declare(strict_types=1);

require dirname(__DIR__) . '/layouts/header.php';

$panKeys = is_array($panKeys ?? null) ? $panKeys : [];
$rationKeys = is_array($rationKeys ?? null) ? $rationKeys : [];
$hasAny = !empty($panKeys) || !empty($rationKeys);
$panCfg = is_array($panCfg ?? null) ? $panCfg : ['enabled' => true, 'fee' => 107.00];
$rationCfg = is_array($rationCfg ?? null) ? $rationCfg : ['enabled' => true, 'fee' => 0.00];
$walletBalance = (float)($walletBalance ?? 0);
$userRole = (string)($userRole ?? 'USER');
$baseUrl = rtrim((string)($baseUrl ?? \App\Config\Config::baseUrl()), '/');

$renderKeyCards = static function (
    array $keys,
    string $serviceType,
    string $serviceTitle,
    float $defaultFee,
    string $userRole,
    string $csrfToken
): void {
    foreach ($keys as $k):
        $isActive = ((int)($k['is_active'] ?? 0) === 1);
        $feeLabel = ($k['custom_fee'] !== null && is_numeric($k['custom_fee']))
            ? '₹' . number_format((float)$k['custom_fee'], 2)
            : ($userRole === 'ADMIN' ? 'Free (₹0.00)' : 'Default (₹' . number_format($defaultFee, 2) . ')');
        ?>
        <div class="col-lg-6">
            <div class="card border shadow-sm rounded-3 bg-white h-100">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <span class="badge <?= $serviceType === 'pan' ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-info-subtle text-info-emphasis border border-info-subtle' ?> me-1">
                            <?= e($serviceTitle) ?>
                        </span>
                        <strong class="text-dark small"><?= e((string)$k['partner_name']) ?></strong>
                    </div>
                    <span class="badge <?= $isActive ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary border' ?>">
                        <?= $isActive ? 'ACTIVE' : 'PAUSED' ?>
                    </span>
                </div>
                <div class="card-body p-3">
                    <div class="mb-2.5">
                        <div class="text-muted fw-semibold mb-1" style="font-size: 0.72rem;">YOUR API KEY (<code>X-Api-Key</code> Header)</div>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control font-monospace fw-bold text-primary bg-light" value="<?= e((string)$k['api_key']) ?>" readonly>
                            <button type="button" class="btn btn-outline-primary fw-semibold js-copy-text" data-copy="<?= e((string)$k['api_key']) ?>">
                                <i class="bi bi-clipboard me-1"></i>Copy Key
                            </button>
                        </div>
                    </div>

                    <div class="row g-2 mb-3 small">
                        <div class="col-6">
                            <div class="p-2 rounded-2 bg-light border">
                                <div class="text-muted" style="font-size: 0.68rem;">FEE PER APPLICATION</div>
                                <div class="fw-bold text-dark"><?= e($feeLabel) ?></div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-2 bg-light border">
                                <div class="text-muted" style="font-size: 0.68rem;">API ENTRIES SUBMITTED</div>
                                <div class="fw-bold text-dark"><?= (int)($k['requests_count'] ?? 0) ?> entries</div>
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="/partner/api-docs/webhook" class="d-flex gap-2 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="service" value="<?= e($serviceType) ?>">
                        <input type="hidden" name="key_id" value="<?= (int)$k['id'] ?>">
                        <div class="flex-grow-1">
                            <label class="form-label text-muted fw-semibold mb-1" style="font-size: 0.72rem;">
                                Default Webhook Callback URL (Optional)
                            </label>
                            <input type="url" name="webhook_url" class="form-control form-control-sm font-monospace"
                                   value="<?= e((string)($k['webhook_url'] ?? '')) ?>"
                                   placeholder="https://your-website.com/api/webhook">
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-dark fw-semibold text-nowrap">
                            <i class="bi bi-save me-1"></i>Save URL
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    endforeach;
};
?>

<div class="py-2">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h1 class="h5 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                <i class="bi bi-plug-fill text-primary"></i>
                <span>My Partner API Keys &amp; Integration Docs</span>
            </h1>
            <div class="text-muted small">Apni website se seedha Welcome Bihar portal me applications submit karne ke liye apni API key aur ready-to-use PHP / JSON code yahan se copy karein.</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 font-monospace" style="font-size: 0.8rem;">
                Wallet Balance: ₹<?= number_format($walletBalance, 2) ?>
            </span>
            <a href="/wallet/topup" class="btn btn-sm btn-warning fw-bold">
                <i class="bi bi-wallet2 me-1"></i>Top Up Wallet
            </a>
        </div>
    </div>

    <?php if (!$hasAny): ?>
        <div class="card border shadow-sm rounded-3 bg-white">
            <div class="card-body p-5 text-center">
                <i class="bi bi-key fs-1 text-secondary opacity-50 d-block mb-2"></i>
                <h2 class="h6 fw-bold text-dark">Abhi Koi Partner API Key Active Nahi Hai</h2>
                <p class="text-muted small mb-0">Jab Admin aapke account ko PAN Card ya Ration Card Partner API se link karenge, to aapki API key aur integration code yahan apne aap dikhne lagenge.</p>
            </div>
        </div>
    <?php else: ?>
        <!-- My Linked Keys -->
        <div class="row g-3 mb-4">
            <?php $renderKeyCards($panKeys, 'pan', 'New PAN Card API', (float)$panCfg['fee'], $userRole, $csrfToken); ?>
            <?php $renderKeyCards($rationKeys, 'ration', 'Ration Card API', (float)$rationCfg['fee'], $userRole, $csrfToken); ?>
        </div>

        <!-- Ready Code & Documentation pre-filled with the Partner's actual API Key -->
        <?php if (!empty($panKeys) && !empty($rationKeys)): ?>
            <ul class="nav nav-pills mb-3 gap-2" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold btn-sm" data-bs-toggle="pill" data-bs-target="#partnerDocsPan" type="button">
                        <i class="bi bi-person-vcard me-1"></i>New PAN Card API Code &amp; Docs
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold btn-sm" data-bs-toggle="pill" data-bs-target="#partnerDocsRation" type="button">
                        <i class="bi bi-card-heading me-1"></i>Ration Card API Code &amp; Docs
                    </button>
                </li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="partnerDocsPan">
                    <?php
                        $docService = 'pan';
                        $apiBase = $baseUrl . '/api/v1/pan-card';
                        $sampleKey = (string)$panKeys[0]['api_key'];
                        $docHeading = 'New PAN Card API Code & Integration Docs (Pre-filled with your Key)';
                        require dirname(__DIR__) . '/partials/partner_api_docs_tabs.php';
                    ?>
                </div>
                <div class="tab-pane fade" id="partnerDocsRation">
                    <?php
                        $docService = 'ration';
                        $apiBase = $baseUrl . '/api/v1/ration-card';
                        $sampleKey = (string)$rationKeys[0]['api_key'];
                        $docHeading = 'Ration Card API Code & Integration Docs (Pre-filled with your Key)';
                        require dirname(__DIR__) . '/partials/partner_api_docs_tabs.php';
                    ?>
                </div>
            </div>
        <?php elseif (!empty($panKeys)): ?>
            <?php
                $docService = 'pan';
                $apiBase = $baseUrl . '/api/v1/pan-card';
                $sampleKey = (string)$panKeys[0]['api_key'];
                $docHeading = 'New PAN Card API Code & Integration Docs (Pre-filled with your Key)';
                require dirname(__DIR__) . '/partials/partner_api_docs_tabs.php';
            ?>
        <?php else: ?>
            <?php
                $docService = 'ration';
                $apiBase = $baseUrl . '/api/v1/ration-card';
                $sampleKey = (string)$rationKeys[0]['api_key'];
                $docHeading = 'Ration Card API Code & Integration Docs (Pre-filled with your Key)';
                require dirname(__DIR__) . '/partials/partner_api_docs_tabs.php';
            ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
