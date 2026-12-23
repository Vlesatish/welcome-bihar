<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<?php
$roleLabels = [
    'USER'        => 'Retailer',
    'OPERATOR'    => 'Operator',
    'DISTRIBUTOR' => 'Distributor',
    'ADMIN'       => 'Admin',
];
$roleCode  = strtoupper((string)($targetUser['role'] ?? 'USER'));
$roleLabel = $roleLabels[$roleCode] ?? $roleCode;

$statusCode = strtoupper((string)($targetUser['status'] ?? 'INACTIVE'));
$statusCls  = match ($statusCode) {
    'ACTIVE'           => 'ud-tag-green',
    'BLOCKED'          => 'ud-tag-red',
    'PENDING_APPROVAL' => 'ud-tag-amber',
    default            => 'ud-tag-gray',
};

$balance       = (float)($targetUser['balance'] ?? 0);
$totalCredited = (float)($targetUser['total_credited'] ?? 0);
$totalDebited  = (float)($targetUser['total_debited'] ?? 0);

$appTotal      = (int)($appStats['total'] ?? 0);
$appPending    = (int)($appStats['pending'] ?? 0);
$appProcessing = (int)($appStats['processing'] ?? 0);
$appApproved   = (int)($appStats['approved'] ?? 0);
$appRejected   = (int)($appStats['rejected'] ?? 0);

$txns          = $passbook['transactions'] ?? [];
$txnTotal      = (int)($passbook['total'] ?? count($txns));

$districtName  = trim((string)($targetUser['profile_district_name'] ?? ''));
$blockName     = trim((string)($targetUser['profile_block_name'] ?? ''));
$locationText  = trim($districtName . ($districtName !== '' && $blockName !== '' ? ' › ' : '') . $blockName);

$cleanMobile   = preg_replace('/\D+/', '', (string)($targetUser['mobile'] ?? ''));
$waNumber      = (strlen($cleanMobile) === 10) ? ('91' . $cleanMobile) : $cleanMobile;
$assignedCount = count($assignedBlockRows);
?>

<style>
.ud-wrap { max-width: 1280px; }
.ud-box {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
}
.ud-box-head {
    padding: 12px 16px;
    border-bottom: 1px solid #eef2f7;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.ud-box-title {
    font-size: 0.9rem;
    font-weight: 700;
    color: #0f172a;
    margin: 0;
}
.ud-avatar {
    width: 46px;
    height: 46px;
    border-radius: 8px;
    background: #2563eb;
    color: #fff;
    font-size: 1.2rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.ud-tag {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    font-size: 0.72rem;
    font-weight: 600;
    border-radius: 4px;
    border: 1px solid transparent;
}
.ud-tag-green { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
.ud-tag-red   { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
.ud-tag-amber { background: #fffbeb; color: #b45309; border-color: #fde68a; }
.ud-tag-blue  { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
.ud-tag-gray  { background: #f1f5f9; color: #475569; border-color: #cbd5e1; }

.ud-stat-strip {
    display: flex;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}
.ud-stat-item {
    border: none;
    background: transparent;
    padding: 4px 0;
    text-align: right;
    cursor: pointer;
}
.ud-stat-item:hover .ud-stat-val { color: #2563eb !important; }
.ud-stat-val {
    font-size: 1.08rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
}
.ud-stat-lbl {
    font-size: 0.72rem;
    color: #64748b;
    font-weight: 500;
}
.ud-stat-sep {
    width: 1px;
    height: 28px;
    background: #e2e8f0;
}

.ud-tabs {
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
}
.ud-tabs .nav-link {
    border: none;
    border-bottom: 2px solid transparent;
    border-radius: 0;
    background: transparent;
    color: #64748b;
    font-size: 0.875rem;
    font-weight: 600;
    padding: 10px 16px;
    margin-bottom: -1px;
}
.ud-tabs .nav-link:hover { color: #0f172a; }
.ud-tabs .nav-link.active {
    color: #2563eb;
    border-bottom-color: #2563eb;
    background: transparent;
}
.ud-tabs .ud-cnt {
    font-size: 0.72rem;
    font-weight: 600;
    color: #64748b;
    background: #f1f5f9;
    padding: 1px 6px;
    border-radius: 4px;
    margin-left: 5px;
}
.ud-tabs .nav-link.active .ud-cnt {
    background: #eff6ff;
    color: #2563eb;
}

.ud-kv {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 9px 0;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.86rem;
}
.ud-kv:last-child { border-bottom: none; padding-bottom: 0; }
.ud-kv-k { color: #64748b; font-weight: 500; white-space: nowrap; }
.ud-kv-v { color: #0f172a; font-weight: 600; text-align: right; }

.ud-btn { border-radius: 6px !important; }
.ud-amt-btn {
    border: 1px solid #cbd5e1;
    background: #f8fafc;
    color: #334155;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 3px 9px;
    border-radius: 4px;
    cursor: pointer;
}
.ud-amt-btn:hover { background: #e2e8f0; color: #0f172a; }
.ud-wallet-bar {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    padding: 8px 12px;
    font-size: 0.8rem;
}
</style>

<div class="ud-wrap">

<!-- Top Bar -->
<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2 small">
        <a href="/admin/users" class="btn btn-sm btn-outline-secondary ud-btn px-2.5">
            <i class="bi bi-arrow-left me-1"></i>Users
        </a>
        <span class="text-muted">/</span>
        <span class="fw-semibold text-dark"><?= e($targetUser['name']) ?></span>
        <span class="text-muted">#<?= (int)$targetUser['id'] ?></span>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($roleCode !== 'ADMIN'): ?>
            <button type="button" class="btn btn-sm btn-outline-danger ud-btn px-2.5 fw-semibold"
                    onclick="switchUserDetailTab('tab-overview'); setTimeout(() => { const el=document.getElementById('detail_reset_new_password'); if(el){ el.scrollIntoView({behavior:'smooth',block:'center'}); el.focus(); } }, 150);">
                <i class="bi bi-key-fill me-1"></i>Reset Password
            </button>
        <?php endif; ?>
        <?php if (!empty($cleanMobile)): ?>
            <a href="tel:<?= e($cleanMobile) ?>" class="btn btn-sm btn-outline-primary ud-btn px-2.5">
                <i class="bi bi-telephone me-1"></i>Call
            </a>
            <a href="https://wa.me/<?= e($waNumber) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success ud-btn px-2.5">
                <i class="bi bi-whatsapp me-1"></i>WhatsApp
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Compact Header Card -->
<div class="ud-box p-3 px-4 mb-3">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="ud-avatar">
                <?= strtoupper(substr(trim((string)($targetUser['name'] ?? 'U')), 0, 1)) ?>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="h5 fw-bold mb-0 text-dark"><?= e($targetUser['name']) ?></h1>
                    <span class="ud-tag <?= $statusCls ?>"><?= e($statusCode) ?></span>
                    <span class="ud-tag ud-tag-blue"><?= e($roleLabel) ?></span>
                    <?php if ($operatorAccessActive && $roleCode !== 'OPERATOR'): ?>
                        <span class="ud-tag ud-tag-green">Operator</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex align-items-center gap-3 flex-wrap text-muted small mt-1">
                    <span class="text-dark fw-medium"><i class="bi bi-telephone me-1 text-secondary"></i><?= e($targetUser['mobile']) ?></span>
                    <?php if (!empty($targetUser['center_name'])): ?>
                        <span><i class="bi bi-shop me-1 text-secondary"></i><?= e($targetUser['center_name']) ?></span>
                    <?php endif; ?>
                    <?php if ($locationText !== ''): ?>
                        <span><i class="bi bi-geo-alt me-1 text-danger"></i><?= e($locationText) ?></span>
                    <?php else: ?>
                        <span class="text-warning-emphasis"><i class="bi bi-geo-alt me-1"></i>No Location</span>
                    <?php endif; ?>
                    <?php if (!empty($targetUser['created_at'])): ?>
                        <span><?= date('d M Y', strtotime($targetUser['created_at'])) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="ud-stat-strip">
            <button type="button" class="ud-stat-item" onclick="switchUserDetailTab('tab-wallet')">
                <div class="ud-stat-val text-success">₹<?= number_format($balance, 2) ?></div>
                <div class="ud-stat-lbl">Wallet</div>
            </button>
            <div class="ud-stat-sep"></div>
            <button type="button" class="ud-stat-item" onclick="switchUserDetailTab('tab-apps')">
                <div class="ud-stat-val"><?= $appTotal ?></div>
                <div class="ud-stat-lbl">Applications</div>
            </button>
            <div class="ud-stat-sep"></div>
            <button type="button" class="ud-stat-item" onclick="switchUserDetailTab('tab-operator')">
                <div class="ud-stat-val <?= $operatorAccessActive ? 'text-success' : ($hasOperatorCapability ? 'text-warning-emphasis' : 'text-muted') ?>">
                    <?= $operatorAccessActive ? ($assignedCount . ' Blocks') : ($hasOperatorCapability ? 'Paused' : 'Off') ?>
                </div>
                <div class="ud-stat-lbl">Operator</div>
            </button>
        </div>
    </div>
</div>

<!-- Clean Underline Tabs -->
<ul class="nav ud-tabs mb-3" id="userDetailTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="btn-tab-overview" data-bs-toggle="tab" data-bs-target="#tab-overview" type="button" role="tab">
            Profile
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="btn-tab-wallet" data-bs-toggle="tab" data-bs-target="#tab-wallet" type="button" role="tab">
            Wallet<span class="ud-cnt">₹<?= number_format($balance, 0) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="btn-tab-apps" data-bs-toggle="tab" data-bs-target="#tab-apps" type="button" role="tab">
            Applications<span class="ud-cnt"><?= $appTotal ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="btn-tab-operator" data-bs-toggle="tab" data-bs-target="#tab-operator" type="button" role="tab">
            Operator<span class="ud-cnt"><?= $operatorAccessActive ? $assignedCount : ($hasOperatorCapability ? 'Paused' : 'Off') ?></span>
        </button>
    </li>
</ul>

<!-- Tab Contents -->
<div class="tab-content" id="userDetailTabContent">

    <!-- TAB 1: PROFILE -->
    <div class="tab-pane fade show active" id="tab-overview" role="tabpanel">
        <div class="row g-3">
            <!-- Shop & Profile -->
            <div class="col-lg-6">
                <div class="ud-box h-100">
                    <div class="ud-box-head">
                        <h2 class="ud-box-title">Shop Details</h2>
                        <button type="button" class="btn btn-sm btn-outline-primary ud-btn py-1 px-2.5" data-bs-toggle="modal" data-bs-target="#editUserDetailLocationModal">
                            <i class="bi bi-pencil me-1"></i>Edit
                        </button>
                    </div>
                    <div class="p-3 px-4">
                        <div class="ud-kv pt-0">
                            <span class="ud-kv-k">Shop Name</span>
                            <span class="ud-kv-v"><?= !empty($targetUser['center_name']) ? e($targetUser['center_name']) : '<span class="text-muted fw-normal">--</span>' ?></span>
                        </div>
                        <div class="ud-kv">
                            <span class="ud-kv-k">District</span>
                            <span class="ud-kv-v"><?= $districtName !== '' ? e($districtName) : '<span class="text-muted fw-normal">Not Set</span>' ?></span>
                        </div>
                        <div class="ud-kv">
                            <span class="ud-kv-k">Block</span>
                            <span class="ud-kv-v"><?= $blockName !== '' ? e($blockName) : '<span class="text-muted fw-normal">Not Set</span>' ?></span>
                        </div>
                        <div class="ud-kv">
                            <span class="ud-kv-k">Address</span>
                            <span class="ud-kv-v" style="max-width: 65%;"><?= !empty($targetUser['center_address']) ? nl2br(e($targetUser['center_address'])) : '<span class="text-muted fw-normal">--</span>' ?></span>
                        </div>
                        <div class="ud-kv">
                            <span class="ud-kv-k">Mobile</span>
                            <span class="ud-kv-v"><?= e($targetUser['mobile']) ?></span>
                        </div>
                        <div class="ud-kv">
                            <span class="ud-kv-k">Email</span>
                            <span class="ud-kv-v"><?= !empty($targetUser['email']) ? e($targetUser['email']) : '<span class="text-muted fw-normal">--</span>' ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Account Settings -->
            <div class="col-lg-6">
                <div class="ud-box h-100">
                    <div class="ud-box-head">
                        <h2 class="ud-box-title">Account</h2>
                    </div>
                    <div class="p-3 px-4">
                        <form method="POST" action="/admin/users/update-status">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary mb-1">Status</label>
                                <select name="status" class="form-select form-select-sm ud-btn">
                                    <option value="ACTIVE" <?= $targetUser['status'] === 'ACTIVE' ? 'selected' : '' ?>>Active</option>
                                    <option value="INACTIVE" <?= $targetUser['status'] === 'INACTIVE' ? 'selected' : '' ?>>Inactive</option>
                                    <option value="BLOCKED" <?= $targetUser['status'] === 'BLOCKED' ? 'selected' : '' ?>>Blocked</option>
                                    <?php if ($targetUser['status'] === 'PENDING_APPROVAL'): ?>
                                        <option value="PENDING_APPROVAL" selected>Pending</option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <?php if ($targetUser['role'] === 'USER'): ?>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary mb-1">Distributor</label>
                                    <select name="parent_distributor_id" class="form-select form-select-sm ud-btn">
                                        <option value="">None (Direct)</option>
                                        <?php foreach ($distributors as $dist): ?>
                                            <option value="<?= (int)$dist['id'] ?>" <?= (int)($targetUser['parent_distributor_id'] ?? 0) === (int)$dist['id'] ? 'selected' : '' ?>>
                                                <?= e($dist['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <?php if ($targetUser['role'] !== 'OPERATOR'): ?>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" name="assigned_all_districts" id="all_dist_switch" value="1"
                                           <?= (int)($targetUser['assigned_all_districts'] ?? 0) === 1 ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-semibold text-dark" for="all_dist_switch">
                                        All 38 Districts Access
                                    </label>
                                </div>
                            <?php endif; ?>

                            <button type="submit" class="btn btn-sm btn-primary ud-btn px-4 fw-semibold">
                                Save
                            </button>
                        </form>

                        <?php if ($roleCode !== 'ADMIN'): ?>
                        <hr class="my-3 text-muted opacity-25">
                        <h3 class="small fw-bold text-danger mb-2">
                            <i class="bi bi-key-fill me-1"></i>Reset Password (Admin Override)
                        </h3>
                        <form method="POST" action="/admin/users/reset-password" class="row g-2 align-items-end">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                            <input type="hidden" name="redirect_to" value="detail">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-secondary mb-1" for="detail_reset_new_password">New Password (min 6)</label>
                                <input type="password" name="new_password" id="detail_reset_new_password" minlength="6" class="form-control form-control-sm ud-btn" placeholder="New password" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-secondary mb-1" for="detail_reset_confirm_password">Confirm Password</label>
                                <input type="password" name="confirm_password" id="detail_reset_confirm_password" minlength="6" class="form-control form-control-sm ud-btn" placeholder="Confirm password" required>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-sm btn-outline-danger ud-btn fw-semibold px-3">
                                    <i class="bi bi-shield-lock me-1"></i>Update User Password
                                </button>
                            </div>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: WALLET -->
    <div class="tab-pane fade" id="tab-wallet" role="tabpanel">
        <div class="row g-3">
            <!-- Credit / Debit Form -->
            <div class="col-lg-4">
                <div class="ud-box">
                    <div class="ud-box-head">
                        <h2 class="ud-box-title">Update Wallet</h2>
                    </div>
                    <div class="p-3">
                        <div class="ud-wallet-bar mb-3">
                            <div><span class="text-muted">Bal</span> <strong class="text-success">₹<?= number_format($balance, 2) ?></strong></div>
                            <div><span class="text-muted">In</span> <strong class="text-dark">₹<?= number_format($totalCredited, 0) ?></strong></div>
                            <div><span class="text-muted">Out</span> <strong class="text-secondary">₹<?= number_format($totalDebited, 0) ?></strong></div>
                        </div>

                        <form method="POST" action="/admin/users/wallet-adjust" id="walletAdjustForm" onsubmit="return confirmWalletAdjust()">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <input type="radio" class="btn-check" name="direction" id="dir_credit" value="CREDIT" checked onchange="syncWalletDirectionUI()">
                                    <label class="btn btn-sm btn-outline-success w-100 ud-btn fw-semibold" for="dir_credit">+ Credit</label>
                                </div>
                                <div class="col-6">
                                    <input type="radio" class="btn-check" name="direction" id="dir_debit" value="DEBIT" onchange="syncWalletDirectionUI()">
                                    <label class="btn btn-sm btn-outline-danger w-100 ud-btn fw-semibold" for="dir_debit">- Debit</label>
                                </div>
                            </div>

                            <div class="mb-2">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light fw-bold">₹</span>
                                    <input type="number" name="amount" id="wallet_adjust_amount" min="1" max="100000" step="0.01" class="form-control fw-bold" placeholder="Amount" required>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-1 mb-3">
                                <?php foreach ([100, 500, 1000, 2000, 5000] as $presetAmt): ?>
                                    <button type="button" class="ud-amt-btn" onclick="document.getElementById('wallet_adjust_amount').value='<?= $presetAmt ?>'">
                                        ₹<?= number_format($presetAmt) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <div class="mb-3">
                                <input type="text" name="reason" class="form-control form-control-sm ud-btn" placeholder="Remark" required>
                            </div>

                            <button type="submit" id="walletAdjustSubmitBtn" class="btn btn-sm btn-success fw-semibold w-100 ud-btn py-2">
                                Credit ₹
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Passbook Table -->
            <div class="col-lg-8">
                <div class="ud-box h-100">
                    <div class="ud-box-head">
                        <h2 class="ud-box-title">Transactions</h2>
                        <span class="text-muted small"><?= $txnTotal ?></span>
                    </div>
                    <?php if (empty($txns)): ?>
                        <div class="text-center py-5 text-muted small">No transactions</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr class="text-muted" style="font-size: 0.72rem;">
                                        <th class="ps-3">DATE</th>
                                        <th>NOTE</th>
                                        <th class="text-end">AMOUNT</th>
                                        <th class="text-end pe-3">BALANCE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($txns as $t): ?>
                                        <?php $isCredit = strtoupper((string)($t['direction'] ?? '')) === 'CREDIT'; ?>
                                        <tr>
                                            <td class="ps-3 text-nowrap text-muted">
                                                <?= !empty($t['created_at']) ? date('d M, h:i A', strtotime($t['created_at'])) : '--' ?>
                                            </td>
                                            <td>
                                                <div class="fw-medium text-dark"><?= e($t['description_en'] ?: $t['type']) ?></div>
                                                <?php if (!empty($t['remarks'])): ?>
                                                    <div class="text-muted" style="font-size: 0.74rem;"><?= e($t['remarks']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end fw-bold text-nowrap <?= $isCredit ? 'text-success' : 'text-danger' ?>">
                                                <?= $isCredit ? '+' : '-' ?>₹<?= number_format((float)($t['amount'] ?? 0), 2) ?>
                                            </td>
                                            <td class="text-end pe-3 text-dark text-nowrap">
                                                ₹<?= number_format((float)($t['balance_after'] ?? 0), 2) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: APPLICATIONS -->
    <div class="tab-pane fade" id="tab-apps" role="tabpanel">
        <div class="ud-box">
            <div class="ud-box-head flex-wrap">
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <h2 class="ud-box-title">Applications</h2>
                    <div class="d-flex align-items-center gap-2 small text-muted">
                        <span>All <strong class="text-dark"><?= $appTotal ?></strong></span>
                        <span>&middot;</span>
                        <span>Process <strong class="text-primary"><?= $appProcessing + $appPending ?></strong></span>
                        <span>&middot;</span>
                        <span>Approved <strong class="text-success"><?= $appApproved ?></strong></span>
                        <span>&middot;</span>
                        <span>Rejected <strong class="text-danger"><?= $appRejected ?></strong></span>
                    </div>
                </div>
                <?php if ($appTotal > 0): ?>
                    <a href="/admin/applications?retailer_id=<?= (int)$targetUser['id'] ?>" class="btn btn-sm btn-outline-primary ud-btn py-1 px-2.5">
                        View All
                    </a>
                <?php endif; ?>
            </div>

            <?php if (empty($recentApplications)): ?>
                <div class="text-center py-5 text-muted small">No applications</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr class="text-muted" style="font-size: 0.72rem;">
                                <th class="ps-3">APP NO.</th>
                                <th>CODE</th>
                                <th>APPLICANT</th>
                                <th>LOCATION</th>
                                <th>FEE</th>
                                <th>STATUS</th>
                                <th>DATE</th>
                                <th class="text-end pe-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentApplications as $app): ?>
                                <?php
                                $aStatus = strtoupper((string)($app['status'] ?? 'PENDING'));
                                $aCls = match ($aStatus) {
                                    'APPROVED', 'COMPLETED' => 'ud-tag-green',
                                    'IN_PROCESS', 'UNDER_REVIEW' => 'ud-tag-blue',
                                    'REJECTED' => 'ud-tag-red',
                                    default => 'ud-tag-amber',
                                };
                                $displayAppNo = !empty($app['applicant_identifier']) ? $app['applicant_identifier'] : $app['app_ref'];
                                ?>
                                <tr>
                                    <td class="ps-3 fw-semibold text-dark"><?= e($displayAppNo) ?></td>
                                    <td><span class="ud-tag ud-tag-blue"><?= e($app['application_code'] ?: '--') ?></span></td>
                                    <td class="text-dark"><?= e($app['applicant_name']) ?></td>
                                    <td class="text-muted"><?= e($app['district_name'] ?: '--') ?> › <?= e($app['block_name'] ?: '--') ?></td>
                                    <td class="fw-semibold text-dark">₹<?= number_format((float)($app['fee_debited'] ?? 0), 0) ?></td>
                                    <td><span class="ud-tag <?= $aCls ?>"><?= e(str_replace('_', ' ', $aStatus)) ?></span></td>
                                    <td class="text-muted text-nowrap"><?= !empty($app['created_at']) ? date('d M Y', strtotime($app['created_at'])) : '--' ?></td>
                                    <td class="text-end pe-3">
                                        <a href="/admin/applications?search=<?= urlencode((string)$displayAppNo) ?>" class="btn btn-xs btn-outline-secondary ud-btn py-0.5 px-2">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TAB 4: OPERATOR -->
    <div class="tab-pane fade" id="tab-operator" role="tabpanel">
        <!-- Simple 1-line Operator Status Bar -->
        <div class="ud-box p-3 px-4 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="fw-semibold small text-dark">Operator Status:</span>
                <?php if ($operatorAccessActive): ?>
                    <span class="ud-tag ud-tag-green">Active</span>
                <?php elseif ($hasOperatorCapability): ?>
                    <span class="ud-tag ud-tag-amber">Suspended</span>
                <?php else: ?>
                    <span class="ud-tag ud-tag-gray">Not Operator</span>
                <?php endif; ?>
            </div>

            <?php if ($hasOperatorCapability): ?>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($operatorAccessActive): ?>
                        <form method="POST" action="/admin/operators/suspend-access" class="d-inline" onsubmit="return confirm('Suspend operator access?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-warning ud-btn px-3">Suspend</button>
                        </form>
                    <?php else: ?>
                        <form method="POST" action="/admin/operators/restore-access" class="d-inline" onsubmit="return confirm('Restore operator access?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-success ud-btn px-3">Restore</button>
                        </form>
                    <?php endif; ?>

                    <form method="POST" action="/admin/operators/remove-access" class="d-inline" onsubmit="return confirm('Remove operator role?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger ud-btn px-3">Remove Role</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <div class="row g-3">
            <!-- Assigned Blocks -->
            <div class="col-lg-7">
                <div class="ud-box h-100">
                    <div class="ud-box-head">
                        <h2 class="ud-box-title">Assigned Blocks (<?= $assignedCount ?>)</h2>
                    </div>
                    <?php if (empty($assignedBlockRows)): ?>
                        <div class="text-center py-5 text-muted small">No blocks assigned</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr class="text-muted" style="font-size: 0.72rem;">
                                        <th class="ps-3">DISTRICT</th>
                                        <th>BLOCK</th>
                                        <th>CODES</th>
                                        <th>STATUS</th>
                                        <th class="text-end pe-3">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignedBlockRows as $blk): ?>
                                        <tr>
                                            <td class="ps-3 fw-semibold text-dark"><?= e($blk['district_name']) ?></td>
                                            <td class="fw-semibold text-primary"><?= e($blk['block_name']) ?></td>
                                            <td>
                                                <?php if (!empty($blk['codes'])): ?>
                                                    <div class="d-flex flex-wrap gap-1">
                                                        <?php foreach ($blk['codes'] as $c): ?>
                                                            <span class="ud-tag ud-tag-blue"><?= e($c) ?></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="ud-tag ud-tag-gray">All</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="ud-tag <?= (int)$blk['is_active'] === 1 ? 'ud-tag-green' : 'ud-tag-gray' ?>">
                                                    <?= (int)$blk['is_active'] === 1 ? 'Active' : 'Off' ?>
                                                </span>
                                            </td>
                                            <td class="text-end pe-3">
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-primary btn-sm py-0.5 px-2"
                                                            onclick='openEditCodesModal(<?= (int)$blk["district_id"] ?>, <?= htmlspecialchars(json_encode((string)$blk["district_name"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8") ?>, <?= (int)$blk["block_id"] ?>, <?= htmlspecialchars(json_encode((string)$blk["block_name"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8") ?>, <?= htmlspecialchars(json_encode($blk["codes"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8") ?>)'
                                                            title="Edit">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <form method="POST" action="/admin/operators/toggle-block-assignment" class="d-inline">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                                                        <input type="hidden" name="district_id" value="<?= (int)$blk['district_id'] ?>">
                                                        <input type="hidden" name="block_id" value="<?= (int)$blk['block_id'] ?>">
                                                        <input type="hidden" name="is_active" value="<?= (int)$blk['is_active'] === 1 ? '0' : '1' ?>">
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm py-0.5 px-2" title="Toggle">
                                                            <i class="bi <?= (int)$blk['is_active'] === 1 ? 'bi-toggle-on text-success' : 'bi-toggle-off text-muted' ?>"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="/admin/operators/remove-block-assignment" class="d-inline" onsubmit="return confirm('Remove <?= htmlspecialchars($blk['block_name'], ENT_QUOTES, 'UTF-8') ?>?');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                                                        <input type="hidden" name="district_id" value="<?= (int)$blk['district_id'] ?>">
                                                        <input type="hidden" name="block_id" value="<?= (int)$blk['block_id'] ?>">
                                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0.5 px-2" title="Remove">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Add Block Form -->
            <div class="col-lg-5">
                <div class="ud-box">
                    <div class="ud-box-head">
                        <h2 class="ud-box-title">Add Block</h2>
                        <span id="add_blk_codes_badge" class="ud-tag ud-tag-gray">Select Block</span>
                    </div>
                    <div class="p-3">
                        <form method="POST" action="/admin/operators/save-block-assignment" id="addBlockAssignmentForm">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold text-secondary mb-1">District</label>
                                    <select name="district_id" id="add_blk_district_id" class="form-select form-select-sm ud-btn" onchange="onAddDistrictChange(this.value)" required>
                                        <option value="">Select</option>
                                        <?php foreach ($districts as $d): ?>
                                            <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold text-secondary mb-1">Block</label>
                                    <select name="block_id" id="add_blk_block_id" class="form-select form-select-sm ud-btn" onchange="onAddBlockChange()" required disabled>
                                        <option value="">Select</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary mb-1">Codes</label>
                                <div id="add_blk_codes_container" class="p-2.5 bg-light border rounded d-flex flex-wrap gap-1 align-items-center" style="min-height: 46px;">
                                    <span class="text-muted small">Select block first</span>
                                </div>
                            </div>

                            <div class="row g-2 align-items-end">
                                <div class="col-5">
                                    <select name="status" class="form-select form-select-sm ud-btn">
                                        <option value="ACTIVE" selected>Active</option>
                                        <option value="INACTIVE">Inactive</option>
                                    </select>
                                </div>
                                <div class="col-7">
                                    <button type="submit" class="btn btn-sm btn-success fw-semibold ud-btn w-100">
                                        + Add Block
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

</div>

<!-- MODAL: EDIT CODES -->
<div class="modal fade" id="modalEditBlockCodes" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 10px;">
            <form method="POST" action="/admin/operators/save-block-assignment" id="editCodesForm">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                <input type="hidden" name="district_id" id="edit_modal_dist_id" value="">
                <input type="hidden" name="block_id" id="edit_modal_blk_id" value="">
                <input type="hidden" name="status" value="ACTIVE">

                <div class="modal-header py-3 px-4">
                    <h5 class="modal-title fw-bold fs-6">Edit Codes</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="small mb-3">
                        <strong id="edit_modal_dist_name">--</strong> › <strong class="text-primary" id="edit_modal_blk_name">--</strong>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-semibold text-secondary">Service Codes</span>
                        <div class="d-flex gap-2 small">
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="toggleAllEditCodes(true)">All</button>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" onclick="toggleAllEditCodes(false)">Clear</button>
                        </div>
                    </div>
                    <div id="edit_modal_codes_container" class="p-3 bg-light border rounded d-flex flex-wrap gap-2" style="max-height: 220px; overflow-y: auto;"></div>
                </div>

                <div class="modal-footer py-2 px-4 bg-light">
                    <button type="button" class="btn btn-sm btn-outline-secondary ud-btn" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary ud-btn fw-semibold px-3">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDIT LOCATION -->
<div class="modal fade" id="editUserDetailLocationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 10px;">
            <div class="modal-header py-3 px-4">
                <h5 class="modal-title fw-bold fs-6">Edit Shop Location</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="/admin/users/update-profile-location">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Shop Name</label>
                        <input type="text" name="center_name" class="form-control form-control-sm ud-btn" value="<?= e($targetUser['center_name'] ?? '') ?>">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">District *</label>
                            <select name="profile_district_id" id="detail_edit_district_id" class="form-select form-select-sm ud-btn" onchange="onUserDetailDistrictChange(this.value)" required>
                                <option value="">Select</option>
                                <?php foreach ($districts as $d): ?>
                                    <option value="<?= (int)$d['id'] ?>" <?= (int)($targetUser['profile_district_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                                        <?= e($d['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Block *</label>
                            <select name="profile_block_id" id="detail_edit_block_id" class="form-select form-select-sm ud-btn" required>
                                <option value="">Select</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold text-secondary mb-1">Address</label>
                        <textarea name="center_address" class="form-control form-control-sm ud-btn" rows="2"><?= e($targetUser['center_address'] ?? '') ?></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-4">
                    <button type="button" class="btn btn-sm btn-outline-secondary ud-btn" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary ud-btn fw-semibold px-3">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const UD_STORAGE_KEY = 'wb_user_detail_tab_<?= (int)$targetUser['id'] ?>';

function switchUserDetailTab(tabId) {
    const btn = document.getElementById('btn-' + tabId);
    if (btn && window.bootstrap && bootstrap.Tab) {
        bootstrap.Tab.getOrCreateInstance(btn).show();
        try { sessionStorage.setItem(UD_STORAGE_KEY, tabId); } catch (e) {}
    }
}

function syncWalletDirectionUI() {
    const isDebit = document.getElementById('dir_debit')?.checked;
    const submitBtn = document.getElementById('walletAdjustSubmitBtn');
    if (!submitBtn) return;
    if (isDebit) {
        submitBtn.className = 'btn btn-sm btn-danger fw-semibold w-100 ud-btn py-2';
        submitBtn.textContent = 'Debit ₹';
    } else {
        submitBtn.className = 'btn btn-sm btn-success fw-semibold w-100 ud-btn py-2';
        submitBtn.textContent = 'Credit ₹';
    }
}

function confirmWalletAdjust() {
    const isDebit = document.getElementById('dir_debit')?.checked;
    const amt = document.getElementById('wallet_adjust_amount')?.value || '0';
    return confirm((isDebit ? 'Debit ₹' : 'Credit ₹') + amt + '?');
}

function onAddDistrictChange(districtId) {
    const blockSelect = document.getElementById('add_blk_block_id');
    const container = document.getElementById('add_blk_codes_container');
    const badge = document.getElementById('add_blk_codes_badge');

    if (!blockSelect) return;
    blockSelect.innerHTML = '<option value="">Loading...</option>';
    blockSelect.disabled = true;

    if (container) container.innerHTML = '<span class="text-muted small">Select block first</span>';
    if (badge) { badge.textContent = 'Select Block'; badge.className = 'ud-tag ud-tag-gray'; }

    if (!districtId) {
        blockSelect.innerHTML = '<option value="">Select</option>';
        return;
    }

    fetch('/api/blocks?district_id=' + encodeURIComponent(districtId))
        .then(res => res.json())
        .then(blocks => {
            blockSelect.innerHTML = '<option value="">Select</option>';
            if (Array.isArray(blocks) && blocks.length > 0) {
                blocks.forEach(b => {
                    const opt = document.createElement('option');
                    opt.value = b.id || b.block_id;
                    opt.textContent = b.name || b.block_name;
                    blockSelect.appendChild(opt);
                });
                blockSelect.disabled = false;
            } else {
                blockSelect.innerHTML = '<option value="">No blocks</option>';
            }
        }).catch(() => {
            blockSelect.innerHTML = '<option value="">Error</option>';
        });
}

async function onAddBlockChange() {
    const distId = document.getElementById('add_blk_district_id')?.value;
    const blkId = document.getElementById('add_blk_block_id')?.value;
    const container = document.getElementById('add_blk_codes_container');
    const badge = document.getElementById('add_blk_codes_badge');

    if (!container) return;
    if (!distId || !blkId) {
        container.innerHTML = '<span class="text-muted small">Select block first</span>';
        if (badge) { badge.textContent = 'Select Block'; badge.className = 'ud-tag ud-tag-gray'; }
        return;
    }

    container.innerHTML = '<span class="text-muted small">Loading...</span>';
    const fallbackCodes = <?= json_encode($allApplicationCodes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    try {
        const res = await fetch(`/admin/staff-routing/api-block-data?district_id=${encodeURIComponent(distId)}&block_id=${encodeURIComponent(blkId)}`);
        const data = await res.json();
        const codes = (data.rate_codes && data.rate_codes.length > 0) ? data.rate_codes : (data.active_codes || []);
        const list = (codes && codes.length > 0) ? codes : fallbackCodes;
        renderCodeCheckboxes(container, list, true);
        if (badge) { badge.textContent = list.length + ' Codes'; badge.className = 'ud-tag ud-tag-green'; }
    } catch (e) {
        renderCodeCheckboxes(container, fallbackCodes, true);
        if (badge) { badge.textContent = fallbackCodes.length + ' Codes'; badge.className = 'ud-tag ud-tag-gray'; }
    }
}

function renderCodeCheckboxes(container, codesList, defaultChecked = false, checkedSet = []) {
    let html = '';
    const upperChecked = checkedSet.map(c => String(c).toUpperCase());
    const prefix = container.id.includes('modal') ? 'mcode_' : 'bcode_';

    codesList.forEach(item => {
        const rawCode = (typeof item === 'object' ? item.code : item);
        const code = String(rawCode).toUpperCase().replace(/[^A-Z0-9_-]/g, '');
        const fee = (typeof item === 'object' && item.fee_amount) ? (' ₹' + parseFloat(item.fee_amount).toFixed(0)) : '';
        const isChecked = upperChecked.length > 0 ? upperChecked.includes(code) : defaultChecked;
        const inputId = `${prefix}${code}`;

        html += `
            <div class="form-check form-check-inline m-0">
                <input class="btn-check" type="checkbox" name="application_codes[]" value="${code}" id="${inputId}" ${isChecked ? 'checked' : ''} autocomplete="off">
                <label class="btn btn-sm btn-outline-primary ud-btn py-0.5 px-2 small fw-semibold" for="${inputId}">${code}${fee}</label>
            </div>
        `;
    });
    container.innerHTML = html;
}

async function openEditCodesModal(distId, distName, blkId, blkName, currentCodes) {
    document.getElementById('edit_modal_dist_id').value = distId;
    document.getElementById('edit_modal_blk_id').value = blkId;
    document.getElementById('edit_modal_dist_name').textContent = distName;
    document.getElementById('edit_modal_blk_name').textContent = blkName;

    const container = document.getElementById('edit_modal_codes_container');
    container.innerHTML = '<span class="text-muted small">Loading...</span>';

    new bootstrap.Modal(document.getElementById('modalEditBlockCodes')).show();

    const fallbackCodes = <?= json_encode($allApplicationCodes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    try {
        const res = await fetch(`/admin/staff-routing/api-block-data?district_id=${encodeURIComponent(distId)}&block_id=${encodeURIComponent(blkId)}`);
        const data = await res.json();
        let codes = (data.rate_codes && data.rate_codes.length > 0) ? data.rate_codes : (data.active_codes || []);
        if (!codes || codes.length === 0) codes = fallbackCodes;
        renderCodeCheckboxes(container, codes, false, currentCodes || []);
    } catch (e) {
        renderCodeCheckboxes(container, fallbackCodes, false, currentCodes || []);
    }
}

function toggleAllEditCodes(checkState) {
    document.querySelectorAll('#edit_modal_codes_container input[type="checkbox"]').forEach(c => c.checked = checkState);
}

window.userDetailBlocksGrouped = <?= json_encode($allBlocksGrouped ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function onUserDetailDistrictChange(distId, selectedBlockId = 0) {
    const blkSelect = document.getElementById('detail_edit_block_id');
    if (!blkSelect) return;
    blkSelect.innerHTML = '<option value="">Select</option>';
    if (!distId || !window.userDetailBlocksGrouped || !window.userDetailBlocksGrouped[distId]) {
        blkSelect.disabled = true;
        return;
    }
    window.userDetailBlocksGrouped[distId].forEach(b => {
        const opt = document.createElement('option');
        opt.value = b.id;
        opt.textContent = b.name + (b.name_hi ? ' (' + b.name_hi + ')' : '');
        if (selectedBlockId && parseInt(b.id, 10) === parseInt(selectedBlockId, 10)) {
            opt.selected = true;
        }
        blkSelect.appendChild(opt);
    });
    blkSelect.disabled = false;
}

document.addEventListener('DOMContentLoaded', function () {
    const currentDist = <?= (int)($targetUser['profile_district_id'] ?? 0) ?>;
    const currentBlock = <?= (int)($targetUser['profile_block_id'] ?? 0) ?>;
    if (currentDist > 0) onUserDetailDistrictChange(currentDist, currentBlock);

    document.querySelectorAll('#userDetailTabs button[data-bs-toggle="tab"]').forEach(btn => {
        btn.addEventListener('shown.bs.tab', function (ev) {
            const tabId = (ev.target.getAttribute('data-bs-target') || '').replace(/^#/, '');
            if (tabId) { try { sessionStorage.setItem(UD_STORAGE_KEY, tabId); } catch (e) {} }
        });
    });

    const hashTab = (window.location.hash || '').replace(/^#/, '');
    let savedTab = '';
    try { savedTab = sessionStorage.getItem(UD_STORAGE_KEY) || ''; } catch (e) {}
    const initialTab = hashTab || savedTab;
    if (initialTab && document.getElementById('btn-' + initialTab)) {
        switchUserDetailTab(initialTab);
    }
});
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
