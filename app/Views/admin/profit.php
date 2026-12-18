<?php
require dirname(__DIR__) . '/layouts/header.php';

$cash = static fn($n) => ($n < 0 ? '−' : '') . '₹' . number_format(abs($n) / 100, 2);
$net = static function ($row) use ($cash) {
    if ($row['net'] === null) {
        return '<span class="text-warning-emphasis fw-bold">Cost Missing (' . (int)$row['missing'] . ')</span>';
    }
    $color = $row['net'] < 0 ? 'danger' : ($row['net'] > 0 ? 'success' : 'secondary');
    return '<strong class="text-' . $color . '">' . $cash($row['net']) . '</strong>';
};

$monthLabel = $date->format('F Y');
$daily = $report['days'][$selected];
$monthly = $report['month'];
$metrics = [
    'fees'       => 'Fees',
    'commission' => 'Commission',
    'cost'       => 'Cost',
    'expense'    => 'Expense',
];
?>

<style>
.pl-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}
.pl-kpi {
    padding: 1.1rem 1.25rem;
    height: 100%;
}
.pl-kpi-profit  { border-left: 4px solid #059669; }
.pl-kpi-loss    { border-left: 4px solid #dc2626; }
.pl-kpi-missing { border-left: 4px solid #d97706; }
.pl-kpi-neutral { border-left: 4px solid #2563eb; }
.pl-header {
    padding: 0.85rem 1.15rem;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}
.pl-table th {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    padding: 0.65rem 0.75rem;
}
.pl-table td {
    font-size: 0.84rem;
    padding: 0.6rem 0.75rem;
}
</style>

<div class="py-2">
    <!-- Top Bar -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h1 class="h4 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
            <i class="bi bi-graph-up-arrow text-primary"></i>
            <span>Profit &amp; Loss</span>
        </h1>
        <form class="d-flex align-items-center gap-1.5 flex-wrap" method="get" action="/admin/profit">
            <a class="btn btn-sm btn-outline-secondary" href="?date=<?= $first->modify('-1 month')->format('Y-m-d') ?>" aria-label="Previous month">&lsaquo;</a>
            <input class="form-control form-control-sm w-auto" type="date" name="date" aria-label="Report date" required value="<?= e($selected) ?>">
            <button class="btn btn-sm btn-primary fw-semibold px-3">View</button>
            <a class="btn btn-sm btn-outline-secondary" href="?date=<?= $end->format('Y-m-d') ?>" aria-label="Next month">&rsaquo;</a>
            <a class="btn btn-sm btn-outline-primary fw-semibold" href="/admin/profit">Today</a>
        </form>
    </div>

    <?php if (!empty($monthly['missing'])): ?>
        <div class="alert alert-warning py-2 px-3 mb-3 rounded-3 d-flex align-items-center justify-content-between flex-wrap gap-2 small">
            <span class="fw-semibold">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                <?= (int)$monthly['missing'] ?> applications missing service cost
            </span>
            <a href="#costs" class="btn btn-sm btn-warning fw-bold py-0.5 px-2.5">Set Cost</a>
        </div>
    <?php endif; ?>

    <!-- Day & Month Summary Cards -->
    <div class="row g-3 mb-3">
        <?php foreach ([$date->format('d M Y') => $daily, $monthLabel => $monthly] as $label => $row): ?>
            <?php
                $accent = $row['net'] === null
                    ? 'pl-kpi-missing'
                    : ($row['net'] > 0 ? 'pl-kpi-profit' : ($row['net'] < 0 ? 'pl-kpi-loss' : 'pl-kpi-neutral'));
            ?>
            <div class="col-xl-6">
                <section class="pl-card pl-kpi <?= $accent ?>">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark"><?= e($label) ?></span>
                        <span class="badge bg-light text-secondary border font-monospace"><?= (int)$row['count'] ?> Completed</span>
                    </div>
                    <div class="fs-3 fw-bold my-2"><?= $net($row) ?></div>
                    <div class="row g-2 border-top pt-2 mt-1">
                        <?php foreach ($metrics as $key => $title): ?>
                            <div class="col-6 col-sm-3">
                                <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.66rem; letter-spacing: 0.04em;"><?= $title ?></div>
                                <div class="fw-bold text-dark small font-monospace">
                                    <?= ($key === 'cost' && !empty($row['missing'])) ? '<span class="text-warning-emphasis">Missing</span>' : $cash($row[$key]) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Cost & Daily Expense Inputs -->
    <div id="costs" class="row g-3 mb-3">
        <div class="col-xl-7">
            <section class="pl-card h-100">
                <div class="pl-header">
                    <span class="fw-bold text-dark small"><i class="bi bi-sliders text-primary me-1.5"></i>Service Cost</span>
                </div>
                <div class="p-3">
                    <form method="post" class="row g-2 align-items-end">
                        <?= csrf_field() ?>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-secondary mb-1">Service</label>
                            <select name="service" class="form-select form-select-sm" required>
                                <option value="">Select service</option>
                                <?php foreach ($services as $key => $name): ?>
                                    <option value="<?= e($key) ?>"><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">From</label>
                            <input class="form-control form-control-sm" type="date" name="day" required value="<?= e($selected) ?>">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold text-secondary mb-1">Cost (₹)</label>
                            <input class="form-control form-control-sm" type="number" name="amount" required step=".01" min="0" placeholder="0.00">
                        </div>
                        <div class="col-12 col-md-2">
                            <button class="btn btn-sm btn-primary w-100 fw-semibold">Save</button>
                        </div>
                    </form>

                    <?php if (!empty($rates)): ?>
                        <details class="mt-2.5">
                            <summary class="small fw-semibold text-primary" style="cursor: pointer;">Saved Rates</summary>
                            <div class="mt-2 border-top">
                                <?php foreach ($rates as $key => $history): foreach (array_reverse($history, true) as $start => $value): ?>
                                    <div class="d-flex justify-content-between gap-2 small border-bottom py-1.5">
                                        <span class="text-dark"><?= e($services[$key] ?? $key) ?></span>
                                        <span class="text-muted font-monospace"><?= e($start) ?> · <strong class="text-dark"><?= $cash($value) ?></strong></span>
                                    </div>
                                <?php endforeach; endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <div class="col-xl-5">
            <section class="pl-card h-100">
                <div class="pl-header">
                    <span class="fw-bold text-dark small"><i class="bi bi-wallet text-warning me-1.5"></i>Daily Expense</span>
                    <span class="badge bg-light text-secondary border"><?= e($date->format('d M Y')) ?></span>
                </div>
                <div class="p-3">
                    <form method="post" class="row g-2 align-items-end">
                        <?= csrf_field() ?>
                        <input type="hidden" name="service" value="expense">
                        <input type="hidden" name="day" value="<?= e($selected) ?>">
                        <div class="col-8">
                            <label class="form-label small fw-semibold text-secondary mb-1">Total Expense (₹)</label>
                            <input class="form-control form-control-sm font-monospace" name="amount" type="number" step=".01" min="0" required value="<?= number_format($daily['expense'] / 100, 2, '.', '') ?>">
                        </div>
                        <div class="col-4">
                            <button class="btn btn-sm btn-outline-primary w-100 fw-semibold">Save</button>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </div>

    <!-- Breakdown Tables -->
    <?php foreach (['services' => 'Service Breakdown', 'days' => 'Daily Breakdown'] as $section => $heading): ?>
        <section class="pl-card mb-3">
            <div class="pl-header">
                <span class="fw-bold text-dark small"><?= $heading ?></span>
                <span class="badge bg-light text-secondary border"><?= e($monthLabel) ?></span>
            </div>
            <div class="table-responsive" style="max-height: 420px;">
                <table class="table table-hover align-middle text-end text-nowrap mb-0 pl-table">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th class="text-start"><?= $section === 'days' ? 'Date' : 'Service' ?></th>
                            <th>Count</th>
                            <th>Fees</th>
                            <th>Commission</th>
                            <th>Cost</th>
                            <?php if ($section === 'days'): ?>
                                <th>Expense</th>
                                <th>Net</th>
                            <?php else: ?>
                                <th>Net</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report[$section])): ?>
                            <tr>
                                <td colspan="<?= $section === 'days' ? 7 : 6 ?>" class="text-center text-muted py-4">No completed records.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($report[$section] as $k => $row): ?>
                                <tr class="<?= $k === $selected ? 'table-primary' : '' ?>">
                                    <td class="text-start fw-semibold">
                                        <?php if ($section === 'days'): ?>
                                            <a href="?date=<?= e($k) ?>" class="text-decoration-none font-monospace"><?= e($k) ?></a>
                                        <?php else: ?>
                                            <?= e($services[$k] ?? $k) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-monospace"><?= (int)$row['count'] ?></td>
                                    <td class="font-monospace"><?= $cash($row['fees']) ?></td>
                                    <td class="font-monospace"><?= $cash($row['commission']) ?></td>
                                    <td class="font-monospace"><?= !empty($row['missing']) ? '<span class="text-warning-emphasis">Missing</span>' : $cash($row['cost']) ?></td>
                                    <?php if ($section === 'days'): ?>
                                        <td class="font-monospace"><?= $cash($row['expense']) ?></td>
                                    <?php endif; ?>
                                    <td class="font-monospace"><?= $net($row) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
