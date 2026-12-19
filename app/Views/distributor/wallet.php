<style>
.dw{max-width:1280px;margin:auto;overflow-wrap:anywhere;--line:#e2e9f3;color:#152947}
.dw h1{font-size:1.35rem;font-weight:700;margin:0 0 16px}
.dw h2{font-size:1rem;font-weight:650;margin:0 0 14px;display:flex;align-items:center;gap:9px}
.dw h2 i{color:#2563eb}
.dw .tiles,.dw .metrics{display:grid;gap:14px;grid-template-columns:repeat(3,minmax(0,1fr))}
.dw .panel{background:white;border:1px solid var(--line);border-radius:15px;padding:18px;min-width:0;box-shadow:0 3px 12px #163a7107}
.dw .tiles{margin-bottom:14px}
.dw small,.dw dt{font-size:.81rem;color:#536784;font-weight:500}
.dw .stat{display:flex;align-items:center;justify-content:space-between;gap:6px}
.dw .stat strong{display:block;font-size:clamp(1.15rem,2vw,1.65rem);letter-spacing:-.03em}
.dw .stat i{padding:9px 12px;background:#ffffff26;border-radius:12px;font-size:1.15rem}
.dw .stat:first-child{background:linear-gradient(115deg,#163eab,#286af5);color:white;border:0}
.dw .stat:first-child small{color:#edf5ff}
.dw .stat:nth-child(2) i{background:#def8ef;color:#047857}
.dw .stat:last-child i{background:#f0ebff;color:#7348d6}
.dw .actions{grid-template-columns:repeat(2,minmax(0,1fr))}
.dw .btn,.dw input,.dw select{min-height:42px;border-radius:9px;min-width:0;font-size:.92rem}
.dw .amount{flex:1 1 110px;width:0}
.dw .links{display:flex;flex-wrap:wrap;gap:8px}
.dw .links a{display:inline-flex;align-items:center;gap:6px;padding:8px 11px;border-radius:8px;background:#eff5ff;color:#184aba;font-size:.85rem;text-decoration:none;font-weight:600}
.dw .links a:hover{background:#dceaff}
.dw .metrics{grid-template-columns:repeat(6,minmax(0,1fr));background:#f6f9fe;border-radius:10px;padding:14px}
.dw dd{font-size:1.05rem;font-weight:650;margin:2px 0 0}
.dw .record{display:grid;grid-template-columns:1fr 1fr .7fr 1fr;gap:10px;border-top:1px solid var(--line);padding:12px 0;align-items:center}
@media(max-width:1000px){.dw .metrics{grid-template-columns:repeat(3,minmax(0,1fr))}.dw .stat:not(:first-child) i{display:none}}
@media(max-width:700px){
.dw .tiles,.dw .metrics,.dw .record{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.dw .stat:first-child{grid-column:1/-1}.dw .actions{grid-template-columns:minmax(0,1fr)}
.dw .panel,.dw .metrics{padding:12px}.dw .btn,.dw input,.dw select{font-size:16px;min-height:44px}
.dw .links a{flex:auto;justify-content:center;min-height:42px}
}
</style>
<div class="dw py-2">
<h1>PAN Commission &amp; Wallet</h1>
<div class="tiles">
<?php foreach ([['Balance',$balance,'wallet2'],['Earned today',$income['today'],'graph-up-arrow'],['This month',$income['monthly'],'calendar3']] as $idx => [$label,$value,$icon]): ?>
<?php if ($idx === 0): ?>
<a href="/wallet/topup" class="panel stat text-decoration-none" title="Go to Wallet Recharge"><div><small><?= $label ?></small><strong><?= $money($value) ?></strong></div><i class="bi bi-<?= $icon ?>"></i></a>
<?php else: ?>
<div class="panel stat"><div><small><?= $label ?></small><strong><?= $money($value) ?></strong></div><i class="bi bi-<?= $icon ?>"></i></div>
<?php endif ?>
<?php endforeach ?>
</div>
<div class="tiles actions">
<?php foreach (['transfer'=>'Retailer transfer','withdraw'=>'UPI withdrawal'] as $kind=>$title): $send=$kind==='transfer'; ?>
<section class="panel">
<h2><i class="bi bi-<?= $send?'send':'bank' ?>"></i><?= $title ?></h2>
<?php if ($send && !count($team)): ?>
<a class="btn btn-outline-primary" href="/distributor/retailers/new">+ Add retailer</a>
<small class="d-block mt-2">No active retailers</small>
<?php else: ?>
<?php $start() ?>
<?php if ($send): ?>
<select name="target" class="form-select" aria-label="Retailer" required><option value="">Choose retailer</option>
<?php foreach ($team as $member): ?><option value="<?= (int)$member['id'] ?>"><?= $esc($member['name']) ?> #<?= (int)$member['id'] ?></option><?php endforeach ?></select>
<?php else: ?><input class="form-control" name="upi" aria-label="Your UPI ID" placeholder="Your UPI ID" required><?php endif ?>
<input class="form-control amount" name="amount" type="number" inputmode="decimal" min=".01" step=".01" placeholder="Amount (₹)" aria-label="Amount (₹)" required>
<button class="btn btn-primary" name="action" value="<?= $kind ?>"><?= $send?'Transfer':'Request' ?></button></form>
<?php endif ?>
</section>
<?php endforeach ?>
</div>
<section class="panel mb-3">
<h2><i class="bi bi-credit-card"></i>PAN summary</h2>
<?php foreach ($partners as $p): $rate=$p['amount']??$base; ?>
<dl class="metrics mb-2">
<?php foreach (['Own'=>$p['own_count'],'Team'=>$p['total']-$p['own_count'],'Completed'=>$p['completed'],'Own earned'=>$money($p['own_paid']),'Pending'=>$money($p['correction_pending']+$p['waiting']*$rate+($selfEnabled?5*$p['own_pending']:0)),'Received'=>$money($p['earned'])] as $label=>$value): ?>
<div><dt><?= $label ?></dt><dd><?= $esc($value) ?></dd></div>
<?php endforeach ?>
</dl>
<small class="d-block mb-3">Rate · Own <?= $selfEnabled?'₹5':'Off' ?> · Team <?= $money($rate) ?></small>
<?php endforeach ?>
<div class="links"><a href="/services/pan-card">+ PAN Apply</a><a href="/services/pan-card/correction">+ PAN Correction</a><a href="/services/pan-card/list">New PAN List</a><a href="/services/pan-card/correction/list">Correction List</a></div>
</section>
<section class="panel mb-3">
<h2><i class="bi bi-people"></i>Invite retailers <span class="badge bg-light text-primary">WB<?= (int)$id ?></span></h2>
<div class="d-flex gap-2 mb-2">
<input aria-label="Referral link" class="form-control" readonly id="invite" value="/register?ref=WB<?= (int)$id ?>">
<button type="button" class="btn btn-outline-primary text-nowrap" id="copyInvite" aria-live="polite">Copy link</button>
</div>
<div class="links"><a href="/distributor/retailers/new">+ Add retailer</a><a href="/distributor/team">Team (<?= count($team) ?> active)</a><a href="/distributor/applications">Applications</a></div>
<script>
(() => {
 const link=document.getElementById('invite'), button=document.getElementById('copyInvite');
 link.value=location.origin+link.value;
 link.onclick=()=>link.select();
 button.onclick=async()=>{
   try {await navigator.clipboard.writeText(link.value); button.textContent='Copied!'}
   catch {link.focus(); link.select(); button.textContent='Copy manually'}
   setTimeout(()=>button.textContent='Copy link',2200);
 };
})();
</script>
</section>
<section class="panel">
<h2><i class="bi bi-clock-history"></i>Withdrawals &amp; transfers</h2>
<?php if (!$requests): ?><small>No transactions yet</small><?php endif ?>
<?php foreach ($requests as $item): ?>
<div class="record">
<small>#<?= (int)$item['id'] ?> · <?= $esc($item['created_at']) ?></small>
<span><?= $esc($item['destination']) ?></span>
<strong><?= $money($item['amount']) ?></strong>
<div><b><?= $esc($item['state']) ?></b> <small><?= $esc($item['receipt']) ?></small></div>
</div>
<?php endforeach ?>
</section>
</div>
