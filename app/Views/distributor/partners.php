<?php
require dirname(__DIR__).'/layouts/header.php';
$esc = static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
$money = static fn($value)=>'₹'.number_format((float)$value,2);
$start = static function($target=0) { ?>
<form method="post" action="/partners" class="d-flex flex-wrap gap-2 align-items-center">
<?= csrf_field() ?><?php if ($target): ?><input type="hidden" name="target" value="<?= (int)$target ?>"><?php endif ?>
<input type="hidden" name="token" value="<?= bin2hex(random_bytes(16)) ?>">
<?php };
?>
<div class="container-fluid py-3">
<h3>PAN commission &amp; wallet</h3>
<p class="text-muted">Commission is credited once on completion. Correction rates are fixed at submission. Pending amounts are estimates.</p>
<?php if ($admin): ?>
<section class="card p-3 mb-4" id="correction-rates">
<h5>PAN Correction · Fees &amp; commission</h5>
<p class="small">हर पैकेज में शामिल हैं <strong><?= $esc(\App\Services\PanCorrection::commonLabel()) ?></strong>। सिर्फ अतिरिक्त बदलाव चुनें। बेस पैकेज की दर सेव करने के लिए सभी विकल्प खाली छोड़ें।</p>
<?php $start() ?>
<div class="d-flex flex-wrap gap-3 w-100 mb-2">
<?php foreach (\App\Services\PanCorrection::extras() as $key=>$title): ?>
<label><input type="checkbox" name="changes[]" value="<?= $esc($key) ?>"> <?= $esc($title) ?></label>
<?php endforeach ?>
</div>
<label>Total fee (₹)<input class="form-control" type="number" name="fee" min=".01" step=".01" required></label>
<label>Commission (₹)<input class="form-control" type="number" name="commission" min="0" step=".01" required></label>
<button class="btn btn-primary align-self-end" name="action" value="correction_rate">Save combination</button>
</form>
<?php foreach ($correctionRates as $combo=>$price): ?>
<div class="border-top mt-3 pt-2">
<?php $start() ?>
<input type="hidden" name="action" value="correction_rate">
<strong class="me-auto"><?= $esc(implode(' + ',array_map(fn($k)=>\App\Services\PanCorrection::FIELDS[$k],explode('+',$combo)))) ?></strong>
<input type="hidden" name="saved_key" value="<?= $esc($combo) ?>">
<?php foreach(explode('+',$combo) as $key): ?><input type="hidden" name="changes[]" value="<?= $esc($key) ?>"><?php endforeach ?>
<label>Fee ₹ <input type="number" style="width:100px" name="fee" value="<?= $esc($price['fee']) ?>" min=".01" step=".01" required></label>
<label>Commission ₹ <input type="number" style="width:100px" name="commission" value="<?= $esc($price['commission']) ?>" min="0" step=".01" required></label>
<button class="btn btn-outline-primary btn-sm">Update</button>
<button class="btn btn-outline-danger btn-sm" name="remove" value="1" formnovalidate onclick="return confirm('Disable this combination for new entries?')">Disable</button>
</form></div>
<?php endforeach ?>
</section>
<div class="row g-3 mb-4">
<div class="col-lg-6"><div class="card p-3 h-100"><h5>Make a distributor</h5>
<p>ऐसे सक्रिय <a href="/admin/users">रिटेलर</a> का मोबाइल नंबर डालें जो किसी डिस्ट्रीब्यूटर से जुड़ा नहीं है।</p>
<?php $start() ?><input class="form-control w-auto" name="mobile" type="tel" inputmode="tel" maxlength="18" required aria-label="Retailer mobile number" placeholder="10-digit mobile number">
<button class="btn btn-primary" name="action" value="promote">Make distributor</button></form></div></div>
<div class="col-lg-6"><div class="card p-3 h-100"><h5>Default team PAN rate (₹)</h5>
<p>Clear an individual rate to restore this default.</p>
<?php $start() ?><input class="form-control w-auto" type="number" min=".01" step=".01" name="amount" required value="<?= $esc($base) ?>">
<button class="btn btn-primary" name="action" value="base">Save default</button></form></div></div></div>
<?php else: ?>
<div class="row g-3 mb-3">
<?php foreach (['Wallet'=>$balance,'Today • PAN'=>$income['today'],'This month • PAN'=>$income['monthly']] as $label=>$value): ?>
<div class="col-md-4"><div class="card shadow-sm p-3"><?= $label ?><strong class="fs-4 text-success"><?= $money($value) ?></strong></div></div>
<?php endforeach ?>
</div>
<div class="card p-3 mb-3"><h5>Invite retailers · WB<?= (int)$id ?></h5>
<input aria-label="Referral link" class="form-control mb-2" readonly id="invite" value="/register?ref=WB<?= (int)$id ?>">
<script>const inviteLink=document.getElementById('invite');inviteLink.value=location.origin+inviteLink.value;inviteLink.onclick=()=>inviteLink.select()</script>
<div><a href="/distributor/retailers/new">Add retailer</a> · <a href="/distributor/team">Team (<?= count($team) ?> active)</a> · <a href="/distributor/applications">Applications</a></div></div>
<div class="row g-3 mb-4">
<?php foreach (['transfer'=>'Transfer to retailer','withdraw'=>'Request UPI withdrawal'] as $kind=>$title): ?>
<div class="col-lg-6"><div class="card p-3 h-100"><h5><?= $title ?></h5>
<?php $start() ?>
<?php if ($kind==='transfer'): ?>
<select name="target" class="form-select" required><option value="">Choose retailer</option>
<?php foreach ($team as $member): ?><option value="<?= $member['id'] ?>"><?= $esc($member['name']) ?> #<?= $member['id'] ?></option><?php endforeach ?></select>
<?php else: ?><input class="form-control" name="upi" placeholder="Your UPI ID" required><?php endif ?>
<input class="form-control w-auto" name="amount" type="number" min=".01" step=".01" placeholder="Amount (₹)" required>
<button class="btn btn-primary" name="action" value="<?= $kind ?>"><?= $title ?></button></form>
<small class="mt-2"><?= $kind==='transfer'?'Transfers are immediate. Verify the retailer ID.':'Debited now and returned if rejected. Admin pays manually.' ?></small></div></div>
<?php endforeach ?></div>
<?php endif ?>
<div class="card p-3 mb-3">
<h5>Own new PAN entries · ₹5 on completion</h5>
<?php if ($admin): $start(); ?>
<label><input type="checkbox" name="enabled" value="1" <?= $selfEnabled ? 'checked' : '' ?>> Enable for all distributors</label>
<button class="btn btn-outline-primary btn-sm" name="action" value="self_rate">Save option</button></form>
<?php else: ?>
<div><?= $selfEnabled ? 'Enabled' : 'Disabled' ?> · <a href="/services/pan-card">Apply for PAN</a> · <a href="/services/pan-card/list">My PAN Card List</a></div>
<?php endif ?>
<small>Correction entries use separate rates. The own-entry switch also applies to corrections. The setting at completion applies to pending PAN entries.</small>
</div>
<h5>PAN applications</h5>
<div class="table-responsive mb-4"><table class="table table-hover align-middle">
<thead><tr><th>Distributor</th><th>Own</th><th>Team</th><th>Own earned</th><th>Completed</th><th>Pending (est.)</th><th>Total received</th><th>Team rate (₹)</th></tr></thead>
<tbody><?php foreach ($partners as $p): $rate=$p['amount']??$base; ?>
<tr><td><?= $esc($p['name']) ?> #<?= $p['id'] ?><br><small><?= $esc($p['status']) ?></small></td>
<td><?= $p['own_count'] ?></td><td><?= $p['total']-$p['own_count'] ?></td><td><?= $money($p['own_paid']) ?></td><td><?= $p['completed'] ?></td><td><?= $money($p['correction_pending'] + $p['waiting']*$rate + ($selfEnabled ? 5*$p['own_pending'] : 0)) ?></td><td class="text-success"><?= $money($p['earned']) ?></td>
<td><?php if ($admin): $start($p['id']); ?><input class="form-control" style="width:100px" name="amount" type="number" step=".01" min=".01" placeholder="<?= $esc($base) ?>" value="<?= $esc($p['amount']) ?>">
<button class="btn btn-outline-primary btn-sm" name="action" value="rate">Save</button></form><?php else: echo $money($rate); endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<h5>Withdrawals &amp; transfers</h5>
<?php if ($admin): ?><p>Verify the UPI ID and pay manually before marking paid. Rejecting returns the funds immediately.</p><?php endif ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>ID / Date</th><th>Distributor</th><th>Destination</th><th>Amount</th><th>Status / Reference</th></tr></thead><tbody>
<?php foreach ($requests as $item): ?>
<tr><td>#<?= $item['id'] ?><br><?= $esc($item['created_at']) ?></td><td><?= $esc($item['name']) ?> #<?= $item['user_id'] ?></td><td><?= $esc($item['destination']) ?></td><td><?= $money($item['amount']) ?></td>
<td><?= $esc($item['state'].' '.$item['receipt']) ?>
<?php if ($admin && $item['state']==='PENDING'): $start($item['id']); ?>
<input class="form-control w-auto" placeholder="Payment UTR" name="receipt" required>
<button class="btn btn-success btn-sm" name="action" value="paid">Approve as paid</button>
<button class="btn btn-outline-danger btn-sm" formnovalidate name="action" value="reject">Reject &amp; refund</button></form>
<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table></div></div>
<?php require dirname(__DIR__).'/layouts/footer.php'; ?>
