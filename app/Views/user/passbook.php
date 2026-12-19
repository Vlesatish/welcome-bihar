<?php require dirname(__DIR__) . '/layouts/header.php'; ?>
<style>
.pb-ledger{max-width:1240px;margin:auto;color:#152947;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}
.pb-ledger .bar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.pb-ledger h1{font-size:1.3rem;font-weight:700;margin:0}
.pb-ledger .btn,.pb-ledger summary{display:inline-flex;align-items:center;justify-content:center;gap:7px;border-radius:10px;min-height:42px;font-weight:600;font-size:.9rem}
.pb-ledger .balance{background:linear-gradient(110deg,#153998,#286af5);padding:20px;border-radius:16px;color:white;margin:14px 0;box-shadow:0 5px 15px #234abe20}
.pb-ledger .balance strong{display:block;font-size:1.8rem;letter-spacing:-.03em}
.pb-ledger .sheet{border:1px solid #e1e8f3;background:white;border-radius:16px;box-shadow:0 4px 14px #13386d08}
.pb-ledger details{padding:10px 16px}
.pb-ledger summary{display:flex;justify-content:space-between;list-style:none;cursor:pointer}
.pb-ledger summary::-webkit-details-marker{display:none}
.pb-ledger details[open] .bi-chevron-down{transform:rotate(180deg)}
.pb-ledger form{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,155px),1fr));align-items:end;gap:10px;padding:8px 0}
.pb-ledger label,.pb-ledger .muted{color:#526681;font-size:.82rem}
.pb-ledger :is(input,select){margin-top:4px;min-width:0;width:100%;height:44px;font-size:1rem;border-radius:9px}
.pb-ledger .entry{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1.4fr) repeat(2,minmax(0,1fr));gap:12px;align-items:center;padding:16px;border-top:1px solid #eaf0f7;font-size:.95rem}
.pb-ledger .head{font-size:.8rem;background:#f5f8fd;color:#526681;font-weight:600}
.pb-ledger .entry:not(.head):hover{background:#f9fbff}
.pb-ledger .kind{display:flex;gap:10px;align-items:center}
.pb-ledger .kind i{display:grid;place-items:center;flex:0 0 36px;height:36px;border-radius:12px;background:#ffedf0;color:#bc3049}
.pb-ledger .credit i{background:#def8ef;color:#087857}
.pb-ledger .mobile-label{display:none}
.pb-ledger .page-link{min-width:40px;min-height:42px;text-align:center;padding:10px 6px}
@media(max-width:850px){
.pb-ledger .entry{grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);padding:14px 12px;gap:6px 8px}
.pb-ledger .head{display:none}
.pb-ledger .amount{grid-area:1/2;align-self:start}
.pb-ledger .when{grid-column:1;grid-row:2}
.pb-ledger .closing{grid-column:2;grid-row:2;font-size:.85rem}
.pb-ledger .mobile-label{display:block;color:#526681;font-weight:400;font-size:.76rem}
.pb-ledger .kind{align-items:start;gap:6px}
.pb-ledger .kind i{flex-basis:26px;height:26px;border-radius:8px}
.pb-ledger .balance{padding:14px}
.pb-ledger .balance strong{font-size:1.45rem}
.pb-ledger .btn{min-height:44px}
.pb-ledger .pagination{flex-wrap:wrap}
.pb-ledger h1{font-size:1.08rem}
}
</style>
<div class="pb-ledger py-2">
    <div class="bar">
        <h1>Wallet Passbook</h1>
        <a class="btn btn-outline-success" href="/wallet/passbook/export-csv?<?= e(http_build_query($_GET)) ?>"><i class="bi bi-download"></i> CSV</a>
    </div>
    <div class="bar balance">
        <a href="/wallet/topup" class="text-white text-decoration-none" title="Go to Wallet Recharge"><small><i class="bi bi-wallet2 me-1"></i> Available balance</small>
            <strong>₹<?= number_format($balance, 2) ?></strong>
        </a>
        <a href="/wallet/topup" class="btn btn-light text-primary"><i class="bi bi-plus-lg"></i> Top Up</a>
    </div>
    <div class="sheet">
        <details <?= !empty($filters) ? 'open' : '' ?>>
            <summary>
                <span>Transactions <span class="badge rounded-pill bg-primary ms-1"><?= number_format($totalRecords ?? count($transactions)) ?></span></span>
                <span class="text-primary"><i class="bi bi-sliders"></i> Filters <i class="bi bi-chevron-down ms-1"></i></span>
            </summary>
            <form method="get" action="/wallet/passbook">
                <label>Type<select name="type" class="form-select">
                    <option value="">All Types</option>
                    <option value="TOPUP_CREDIT" <?= ($type ?? '') === 'TOPUP_CREDIT' ? 'selected' : '' ?>>Recharge</option>
                    <option value="APPLICATION_FEE_DEBIT" <?= ($type ?? '') === 'APPLICATION_FEE_DEBIT' ? 'selected' : '' ?>>Application Fee</option>
                    <option value="COMMISSION_CREDIT" <?= ($type ?? '') === 'COMMISSION_CREDIT' ? 'selected' : '' ?>>Commission</option>
                    <option value="REFUND_CREDIT" <?= ($type ?? '') === 'REFUND_CREDIT' ? 'selected' : '' ?>>Refund</option>
                    <option value="ADMIN_ADJUSTMENT" <?= ($type ?? '') === 'ADMIN_ADJUSTMENT' ? 'selected' : '' ?>>Adjustment</option>
                </select></label>
                <label>Direction<select name="direction" class="form-select">
                    <option value="">All directions</option>
                    <option value="CREDIT" <?= ($direction ?? '') === 'CREDIT' ? 'selected' : '' ?>>Credit (+)</option>
                    <option value="DEBIT" <?= ($direction ?? '') === 'DEBIT' ? 'selected' : '' ?>>Debit (-)</option>
                </select></label>
                <label>From<input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>"></label>
                <label>To<input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>"></label>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary flex-fill">Apply</button>
                    <a class="btn btn-outline-secondary flex-fill" href="/wallet/passbook">Reset</a>
                </div>
            </form>
        </details>
        <?php if (!$transactions): ?>
            <div class="text-center py-5 muted border-top"><i class="bi bi-receipt d-block fs-3"></i>No transactions found</div>
        <?php else: ?>
            <div class="entry head"><span>Transaction</span><span>Date &amp; time</span><span class="text-end">Amount</span><span class="text-end">Balance after</span></div>
            <?php foreach ($transactions as $tx): ?>
                <?php
                    $isCredit = ($tx['direction'] === 'CREDIT');
                    $rawDesc = $tx['description_en'] ?: ($tx['description_hi'] ?: '');
                    $rawType = $tx['type'] ?? '';

                    if (stripos($rawDesc, 'recharge') !== false || stripos($rawDesc, 'topup') !== false || $rawType === 'TOPUP_CREDIT') {
                        $title = 'Wallet Recharge';
                    } elseif (stripos($rawDesc, 'application') !== false || stripos($rawDesc, 'service fee') !== false || $rawType === 'APPLICATION_FEE_DEBIT') {
                        $title = 'Application Fee';
                    } elseif (stripos($rawDesc, 'commission') !== false || $rawType === 'COMMISSION_CREDIT') {
                        $title = 'Commission';
                    } elseif (stripos($rawDesc, 'refund') !== false || $rawType === 'REFUND_CREDIT') {
                        $title = 'Refund';
                    } else {
                        $title = 'Adjustment';
                    }

                    // Extract short reference or batch if available
                    preg_match('/(BATCH-[A-Za-z0-9\-]+|WB-[A-Za-z0-9\-]+|TXN-[A-Za-z0-9\-]+)/', $rawDesc, $match);
                    $refTag = $match[1] ?? '';
                ?>
                <article class="entry">
                    <div class="kind <?= $isCredit ? 'credit' : '' ?>">
                        <i class="bi bi-arrow-<?= $isCredit ? 'down-left' : 'up-right' ?>"></i>
                        <div>
                            <strong><?= e($title) ?></strong>
                            <div class="muted"><?= e($tx['txn_ref']) ?></div>
                            <?php if ($refTag && $refTag !== $tx['txn_ref']): ?>
                                <div class="muted">#<?= e($refTag) ?></div>
                            <?php endif ?>
                        </div>
                    </div>
                    <div class="when muted"><?= date('d M Y, h:i A', strtotime($tx['created_at'])) ?></div>
                    <strong class="amount text-end <?= $isCredit ? 'text-success' : 'text-danger' ?>">
                        <?= $isCredit ? '+' : '−' ?>₹<?= number_format($tx['amount'], 2) ?>
                    </strong>
                    <div class="closing text-end"><span class="mobile-label">Balance after</span>₹<?= number_format($tx['balance_after'], 2) ?></div>
                </article>
            <?php endforeach ?>
            <!-- Pagination -->
            <?php if (($totalPages ?? 1) > 1): ?>
                <div class="card-footer  border-top py-3 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="small text-muted" style="font-size: 0.75rem;">
                        Page <?= $page ?> of <?= $totalPages ?>
                    </div>
                    <ul class="pagination pagination-sm mb-0">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a aria-label="Previous page" class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">&laquo;</a>
                            </li>
                        <?php endif; ?>

                        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <li class="page-item">
                                <a aria-label="Next page" class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">&raquo;</a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
