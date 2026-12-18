<?php
require dirname(__DIR__) . '/layouts/header.php';

$esc = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$money = static fn($value) => '₹' . number_format((float)$value, 2);
$start = static function ($target = 0) { ?>
<form method="post" action="/partners" class="d-flex flex-wrap gap-2 align-items-center">
<?= csrf_field() ?><?php if ($target): ?><input type="hidden" name="target" value="<?= (int)$target ?>"><?php endif ?>
<input type="hidden" name="token" value="<?= bin2hex(random_bytes(16)) ?>">
<?php };
?>

<?php if (!$admin): require __DIR__ . '/wallet.php'; else: ?>
<style>
.pcw-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}
.pcw-header {
    padding: 0.85rem 1.15rem;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem;
}
.pcw-table th {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    padding: 0.65rem 0.75rem;
}
.pcw-table td {
    font-size: 0.83rem;
    padding: 0.55rem 0.75rem;
}
</style>

<div class="py-2">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <h1 class="h4 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
            <i class="bi bi-cash-stack text-primary"></i>
            <span>PAN Commission &amp; Wallet</span>
        </h1>
    </div>

    <!-- 1. Quick Settings Row (3 Equal Cards) -->
    <div class="row g-3 mb-3">
        <!-- Make Distributor -->
        <div class="col-lg-4">
            <div class="pcw-card h-100">
                <div class="pcw-header">
                    <span class="fw-bold text-dark small"><i class="bi bi-person-plus-fill text-primary me-1.5"></i>Make Distributor</span>
                    <a href="/admin/users" class="small text-decoration-none">Users &rarr;</a>
                </div>
                <div class="p-3">
                    <?php $start() ?>
                        <input class="form-control form-control-sm flex-grow-1" style="min-width: 140px;" name="mobile" type="tel" inputmode="tel" maxlength="18" required aria-label="Retailer mobile number" placeholder="Retailer mobile">
                        <button class="btn btn-sm btn-primary fw-semibold" name="action" value="promote">Promote</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Default Team PAN Rate -->
        <div class="col-lg-4">
            <div class="pcw-card h-100">
                <div class="pcw-header">
                    <span class="fw-bold text-dark small"><i class="bi bi-currency-rupee text-success me-1.5"></i>Default Team Rate</span>
                </div>
                <div class="p-3">
                    <?php $start() ?>
                        <input class="form-control form-control-sm font-monospace flex-grow-1" style="min-width: 110px;" type="number" min=".01" step=".01" name="amount" required value="<?= $esc($base) ?>" placeholder="₹">
                        <button class="btn btn-sm btn-primary fw-semibold" name="action" value="base">Save</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Own PAN Commission Toggle -->
        <div class="col-lg-4">
            <div class="pcw-card h-100">
                <div class="pcw-header">
                    <span class="fw-bold text-dark small"><i class="bi bi-toggle-on text-warning me-1.5"></i>Own PAN Commission</span>
                    <span class="badge bg-light text-dark border font-monospace">₹5</span>
                </div>
                <div class="p-3">
                    <?php $start() ?>
                        <label class="form-check form-switch mb-0 me-auto small fw-semibold text-dark d-flex align-items-center gap-2">
                            <input class="form-check-input m-0" type="checkbox" role="switch" name="enabled" value="1" <?= $selfEnabled ? 'checked' : '' ?>>
                            <span>Enable for Distributors</span>
                        </label>
                        <button class="btn btn-sm btn-outline-primary fw-semibold" name="action" value="self_rate">Save</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Distributors / PAN Applications Summary -->
    <section class="pcw-card mb-3">
        <div class="pcw-header">
            <span class="fw-bold text-dark small"><i class="bi bi-people text-primary me-1.5"></i>Distributors</span>
            <span class="badge bg-light text-secondary border font-monospace"><?= count($partners) ?></span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 pcw-table">
                <thead class="table-light">
                    <tr>
                        <th>Distributor</th>
                        <th>Own</th>
                        <th>Team</th>
                        <th>Own Earned</th>
                        <th>Completed</th>
                        <th>Pending</th>
                        <th>Total Paid</th>
                        <th>Team Rate (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($partners)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No distributors yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($partners as $p): $rate = $p['amount'] ?? $base; ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark"><?= $esc($p['name']) ?> <span class="text-muted fw-normal">#<?= (int)$p['id'] ?></span></div>
                                    <span class="badge bg-light text-secondary border" style="font-size: 0.65rem;"><?= $esc($p['status']) ?></span>
                                </td>
                                <td class="font-monospace"><?= (int)$p['own_count'] ?></td>
                                <td class="font-monospace"><?= (int)($p['total'] - $p['own_count']) ?></td>
                                <td class="font-monospace"><?= $money($p['own_paid']) ?></td>
                                <td class="font-monospace"><?= (int)$p['completed'] ?></td>
                                <td class="font-monospace text-muted"><?= $money($p['correction_pending'] + $p['waiting'] * $rate + ($selfEnabled ? 5 * $p['own_pending'] : 0)) ?></td>
                                <td class="font-monospace fw-bold text-success"><?= $money($p['earned']) ?></td>
                                <td>
                                    <?php $start($p['id']) ?>
                                        <input class="form-control form-control-sm font-monospace" style="width: 90px;" name="amount" type="number" step=".01" min=".01" placeholder="<?= $esc($base) ?>" value="<?= $esc($p['amount']) ?>">
                                        <button class="btn btn-outline-primary btn-sm fw-semibold" name="action" value="rate">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- 3. Withdrawals & Transfers -->
    <section class="pcw-card mb-3">
        <div class="pcw-header">
            <span class="fw-bold text-dark small"><i class="bi bi-arrow-left-right text-success me-1.5"></i>Withdrawals &amp; Transfers</span>
            <span class="badge bg-light text-secondary border font-monospace"><?= count($requests) ?></span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 pcw-table">
                <thead class="table-light">
                    <tr>
                        <th>ID / Date</th>
                        <th>Distributor</th>
                        <th>Destination</th>
                        <th>Amount</th>
                        <th>Status / Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requests)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No requests yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($requests as $item): ?>
                            <?php
                                $st = strtoupper((string)($item['state'] ?? ''));
                                $stCls = $st === 'PAID' || $st === 'COMPLETED'
                                    ? 'bg-success-subtle text-success border-success-subtle'
                                    : ($st === 'REJECTED' ? 'bg-danger-subtle text-danger border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border-warning-subtle');
                            ?>
                            <tr>
                                <td class="text-nowrap">
                                    <div class="fw-bold font-monospace">#<?= (int)$item['id'] ?></div>
                                    <div class="text-muted" style="font-size: 0.72rem;"><?= $esc($item['created_at']) ?></div>
                                </td>
                                <td class="fw-semibold text-dark"><?= $esc($item['name']) ?> <span class="text-muted fw-normal">#<?= (int)$item['user_id'] ?></span></td>
                                <td class="font-monospace small"><?= $esc($item['destination']) ?></td>
                                <td class="font-monospace fw-bold text-dark"><?= $money($item['amount']) ?></td>
                                <td>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="badge border <?= $stCls ?>"><?= $esc($st) ?></span>
                                        <?php if (!empty($item['receipt'])): ?>
                                            <span class="font-monospace small text-muted"><?= $esc($item['receipt']) ?></span>
                                        <?php endif; ?>
                                        <?php if ($st === 'PENDING'): ?>
                                            <?php $start($item['id']) ?>
                                                <input class="form-control form-control-sm font-monospace" style="width: 150px;" placeholder="UTR Number" name="receipt" required>
                                                <button class="btn btn-success btn-sm fw-semibold" name="action" value="paid">Paid</button>
                                                <button class="btn btn-outline-danger btn-sm fw-semibold" formnovalidate name="action" value="reject">Reject</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- 4. PAN Correction Rates -->
    <?php
        $packages = \App\Services\PanCorrection::combinations();
        $activeCount = count(array_intersect_key($correctionRates, $packages));
    ?>
    <section class="pcw-card mb-3" id="correction-rates">
        <div class="pcw-header">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-pencil-square text-warning"></i>
                <span class="fw-bold text-dark small">PAN Correction Rates</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace"><?= $activeCount ?> / <?= count($packages) ?> Active</span>
            </div>
        </div>
        <form method="post" action="/partners">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="correction_bulk">
            <div class="table-responsive" style="max-height: 55vh;">
                <table class="table table-hover align-middle mb-0 pcw-table">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th style="width: 48px;">#</th>
                            <th>Package</th>
                            <th style="width: 130px;">Fee (₹)</th>
                            <th style="width: 130px;">Commission (₹)</th>
                            <th style="width: 110px;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $n = 0; foreach ($packages as $combo => $keys):
                            $price = $correctionRates[$combo] ?? [];
                            $prefix = 'rates[' . $esc($combo) . ']';
                            $label = $keys ? implode(' + ', array_map(fn($k) => \App\Services\PanCorrection::FIELDS[$k], $keys)) : 'Base package';
                        ?>
                            <tr>
                                <td class="text-muted font-monospace"><?= ++$n ?></td>
                                <td class="fw-semibold text-dark">
                                    <?= $esc($label) ?>
                                    <input type="hidden" name="<?= $prefix ?>[previous]" value="<?= $esc(($price['fee'] ?? '') . '/' . ($price['commission'] ?? '')) ?>">
                                </td>
                                <?php foreach (['fee', 'commission'] as $field): ?>
                                    <td>
                                        <input class="form-control form-control-sm font-monospace" style="width: 105px;" type="number"
                                               aria-label="<?= $esc($label . ' ' . $field) ?>"
                                               name="<?= $prefix ?>[<?= $field ?>]"
                                               value="<?= $esc($price[$field] ?? '') ?>"
                                               min="<?= $field === 'fee' ? '0.01' : '0' ?>"
                                               step="0.01" placeholder="—">
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-nowrap">
                                    <?php if ($price): ?>
                                        <label class="small text-danger fw-semibold mb-0">
                                            <input type="checkbox" name="<?= $prefix ?>[remove]" value="1"> Disable
                                        </label>
                                    <?php else: ?>
                                        <span class="text-muted small">Off</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="p-3 bg-light border-top d-flex align-items-center justify-content-between">
                <span class="small text-muted">Base: <?= $esc(\App\Services\PanCorrection::commonLabel()) ?></span>
                <button class="btn btn-sm btn-primary fw-bold px-4">Save Rates</button>
            </div>
        </form>
    </section>
</div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
