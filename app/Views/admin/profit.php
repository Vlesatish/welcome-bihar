<?php
require dirname(__DIR__).'/layouts/header.php';
$cash = static fn($n)=>($n<0?'−':'').'₹'.number_format(abs($n)/100,2);
$net = static function ($row) use ($cash) {
    if ($row['net']===null) return '<span class="text-warning-emphasis">Cost missing · '.$row['missing'].'</span>';
    $color = $row['net']<0?'danger':($row['net']>0?'success':'secondary');
    return '<strong class="text-'.$color.'">'.$cash($row['net']).'</strong>';
};
$monthLabel = $date->format('F Y');
$daily = $report['days'][$selected];
$monthly = $report['month'];
$metrics = ['fees'=>'Fees','commission'=>'Commission paid','cost'=>'Service costs','expense'=>'Other expenses'];
?>
<div class="container-fluid py-3">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
<div><h3 class="fw-bold mb-1">Profit &amp; Loss</h3><small class="text-muted">Completed applications · India time · ₹ INR</small></div>
<form class="d-flex gap-2 flex-wrap" method="get" action="/admin/profit">
<a class="btn btn-outline-secondary" href="?date=<?= $first->modify('-1 month')->format('Y-m-d') ?>" aria-label="Previous month">‹</a>
<input class="form-control w-auto" type="date" name="date" aria-label="Report date" required value="<?= $selected ?>">
<button class="btn btn-primary">View</button>
<a class="btn btn-outline-secondary" href="?date=<?= $end->format('Y-m-d') ?>" aria-label="Next month">›</a>
<a class="btn btn-outline-primary" href="/admin/profit">Today</a>
</form></div>
<?php if ($monthly['missing']): ?>
<div class="alert alert-warning">इस महीने <?= $monthly['missing'] ?> आवेदनों की लागत सेट नहीं है। <a href="#costs">लागत जोड़ें</a> और सही शुरुआती तारीख चुनें। लागत नहीं लगती तो 0 भरें।</div>
<?php endif ?>
<div class="row g-3">
<?php foreach ([$date->format('d M Y')=>$daily,$monthLabel=>$monthly] as $label=>$row): ?>
<div class="col-xl-6"><section class="card border-0 shadow-sm h-100 p-3">
<div class="d-flex justify-content-between align-items-center"><h5 class="mb-0"><?= $label ?></h5>
<span class="badge bg-light text-dark border"><?= $row['count'] ?> completed</span></div>
<div class="text-muted mt-3 small"><?= $row['net']===null?'Net result':($row['net']<0?'Net loss':'Net profit') ?></div>
<div class="fs-3 mb-3"><?= $net($row) ?></div>
<div class="row g-2 border-top pt-2">
<?php foreach ($metrics as $key=>$title): ?>
<div class="col-6 col-md-3"><div class="text-muted small"><?= $title ?></div><b><?= $key==='cost' && $row['missing']?'Incomplete':$cash($row[$key]) ?></b></div>
<?php endforeach ?>
</div></section></div>
<?php endforeach ?>
</div>
<p class="small text-muted mt-3">Profit = completed fees − paid commission − service costs − other expenses. Pending, approved-only, rejected and refunded entries are excluded. Wallet recharges, transfers and withdrawals are excluded. Unrecorded expenses are treated as ₹0.</p>
<div id="costs" class="row g-3 mb-3">
<section class="col-xl-7"><div class="card h-100 p-3">
<h5>Service cost per application</h5>
<p class="small text-muted">अपनी लागत भरें। कमीशन अलग से कटता है। दर चुनी हुई तारीख से अगली दर तक लागू होगी।</p>
<form method="post" class="d-flex flex-wrap gap-2 align-items-end">
<?= csrf_field() ?>
<label class="small flex-grow-1">Service<select name="service" class="form-select" required>
<option value="">Choose service</option>
<?php foreach ($services as $key=>$name): ?>
<option value="<?= e($key) ?>"><?= e($name) ?></option>
<?php endforeach ?></select></label>
<label class="small">From<input class="form-control" type="date" name="day" required value="<?= $selected ?>"></label>
<label class="small">Cost (₹)<input class="form-control" style="width:110px" type="number" name="amount" required step=".01" min="0"></label>
<button class="btn btn-primary">Save rate</button></form>
<details class="mt-3"><summary>Saved rates and effective dates</summary>
<?php foreach ($rates as $key=>$history): foreach (array_reverse($history,true) as $start=>$value): ?>
<div class="d-flex justify-content-between gap-2 small border-top py-2"><span><?= e($services[$key]??$key) ?></span><span><?= e($start) ?> · <?= $cash($value) ?></span></div>
<?php endforeach; endforeach ?>
</details></div></section>
<section class="col-xl-5"><div class="card h-100 p-3">
<h5>Other expenses · <?= $date->format('d M Y') ?></h5>
<p class="small text-muted">किराया, वेतन और अन्य खर्च का दिन भर का कुल जोड़ भरें। सेव करने पर उस दिन का पुराना कुल बदल जाएगा।</p>
<form method="post" class="d-flex flex-wrap gap-2 align-items-end">
<?= csrf_field() ?><input type="hidden" name="service" value="expense"><input type="hidden" name="day" value="<?= $selected ?>">
<label class="small">Daily total (₹)<input class="form-control" name="amount" type="number" step=".01" min="0" required value="<?= number_format($daily['expense']/100,2,'.','') ?>"></label>
<button class="btn btn-outline-primary">Save total</button></form>
</div></section></div>
<?php foreach (['services'=>'Service breakdown','days'=>'Daily breakdown'] as $section=>$heading): ?>
<section class="card p-3 mb-3"><h5><?= $heading ?> · <?= $monthLabel ?></h5>
<div class="table-responsive" style="max-height:440px"><table class="table table-hover align-middle text-end text-nowrap mb-0">
<thead class="table-light sticky-top"><tr><th class="text-start"><?= $section==='days'?'Date':'Service' ?></th><th>Completed</th><th>Fees</th><th>Commission</th><th>Cost</th>
<?php if ($section==='days'): ?><th>Expenses</th><th>Net profit / loss</th><?php else: ?><th>Before other expenses</th><?php endif ?></tr></thead><tbody>
<?php if (!$report[$section]): ?><tr><td colspan="6" class="text-center py-3">No completed applications this month.</td></tr><?php endif ?>
<?php foreach ($report[$section] as $k=>$row): ?>
<tr class="<?= $k===$selected?'table-primary':'' ?>"><td class="text-start">
<?php if ($section==='days'): ?><a href="?date=<?= $k ?>"><?= $k ?></a><?php else: echo e($services[$k]??$k); endif ?></td>
<td><?= $row['count'] ?></td><td><?= $cash($row['fees']) ?></td><td><?= $cash($row['commission']) ?></td>
<td><?= $row['missing']?'Incomplete':$cash($row['cost']) ?></td>
<?php if ($section==='days'): ?><td><?= $cash($row['expense']) ?></td><?php endif ?>
<td><?= $net($row) ?></td></tr>
<?php endforeach ?>
</tbody></table></div></section>
<?php endforeach ?>
</div>
<?php require dirname(__DIR__).'/layouts/footer.php'; ?>
