<?php
declare(strict_types=1);

require dirname(__DIR__) . '/layouts/header.php';

$balance = (float)($balance ?? 0);
$totalTeamMembers = (int)($totalTeamMembers ?? 0);
$reviewEnabled = !empty($reviewEnabled);
$stats = is_array($stats ?? null) ? $stats : [];
$myStats = is_array($myStats ?? null) ? $myStats : ['total' => 0, 'active' => 0, 'approved' => 0, 'rejected' => 0];
$permittedLocations = is_array($permittedLocations ?? null) ? $permittedLocations : [];
$recentApplications = is_array($recentApplications ?? null) ? $recentApplications : [];
$myRecentApplications = is_array($myRecentApplications ?? null) ? $myRecentApplications : [];

$defaultTab = (empty($recentApplications) && !empty($myRecentApplications)) ? 'mine' : 'team';
$distName = trim((string)($currentUser['name'] ?? 'Distributor'));
$centerName = trim((string)($currentUser['center_name'] ?? ''));

$teamTotal = (int)($stats['total'] ?? 0);
$teamPending = (int)($stats['pending'] ?? 0);
$teamApproved = (int)($stats['approved'] ?? 0);
$teamRejected = (int)($stats['rejected'] ?? 0);
$commissionEarned = (float)($stats['total_commission_earned'] ?? 0);
?>

<style>
.dist-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #1d4ed8 100%);
    border-radius: 16px;
    padding: 1.25rem 1.5rem;
    color: #ffffff;
    position: relative;
    overflow: hidden;
    box-shadow: 0 8px 24px -6px rgba(15, 23, 42, 0.25);
}
.dist-hero::after {
    content: '';
    position: absolute;
    right: -40px;
    top: -40px;
    width: 180px;
    height: 180px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(250, 204, 21, 0.22) 0%, transparent 70%);
    pointer-events: none;
}
.dist-kpi {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 1.1rem 1.2rem;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
    overflow: hidden;
    transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}
.dist-kpi:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 22px -6px rgba(15, 23, 42, 0.09);
}
.dist-kpi-blue   { border-left: 4px solid #2563eb; }
.dist-kpi-purple { border-left: 4px solid #7c3aed; }
.dist-kpi-green  { border-left: 4px solid #059669; }
.dist-kpi-amber  { border-left: 4px solid #d97706; }

.dist-kpi-label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #64748b;
}
.dist-kpi-value {
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
    margin-top: 0.25rem;
}
.dist-kpi-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    flex-shrink: 0;
}
.dist-kpi-footer {
    margin-top: 0.85rem;
    padding-top: 0.65rem;
    border-top: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    font-size: 0.78rem;
}

.dist-quick-tile {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 0.85rem 0.95rem;
    text-decoration: none;
    color: #0f172a;
    height: 100%;
    transition: all 0.18s ease;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    position: relative;
}
.dist-quick-tile:hover {
    border-color: #93c5fd;
    background: #f8fafc;
    transform: translateY(-2px);
    box-shadow: 0 8px 18px -6px rgba(37, 99, 235, 0.14);
    color: #0f172a;
}
.dist-quick-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    flex-shrink: 0;
}
.dist-quick-title {
    font-size: 0.84rem;
    font-weight: 700;
    line-height: 1.2;
}
.dist-quick-sub {
    font-size: 0.7rem;
    color: #64748b;
    margin-top: 2px;
}

.dist-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}
.dist-panel-header {
    padding: 0.9rem 1.15rem;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem;
}
.dist-mini-stat {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 0.7rem 0.85rem;
    text-align: center;
}
.dist-mini-stat .num {
    font-size: 1.25rem;
    font-weight: 800;
    line-height: 1.1;
}
.dist-mini-stat .lbl {
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    margin-top: 3px;
}
.dist-tab-btn {
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #475569;
    font-size: 0.76rem;
    font-weight: 700;
    padding: 0.32rem 0.75rem;
    border-radius: 999px;
    cursor: pointer;
    transition: all 0.15s ease;
}
.dist-tab-btn.active {
    background: #1d4ed8;
    border-color: #1d4ed8;
    color: #ffffff;
}
</style>

<!-- 1. Welcome Banner -->
<div class="dist-hero mb-3">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 position-relative" style="z-index: 1;">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge bg-warning text-dark fw-bold px-2 py-1" style="font-size: 0.66rem; letter-spacing: 0.04em;">DISTRIBUTOR PORTAL</span>
                <?php if ($centerName !== ''): ?>
                    <span class="small text-white-50 fw-semibold"><?= e($centerName) ?></span>
                <?php endif; ?>
            </div>
            <h1 class="h4 fw-bold mb-0 text-white">Welcome, <?= e($distName) ?></h1>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="/wallet/topup" class="btn btn-sm btn-warning fw-bold px-3 py-1.5 shadow-sm">
                <i class="bi bi-wallet2 me-1"></i>Add Balance
            </a>
            <a href="/distributor/retailers/new" class="btn btn-sm btn-light text-dark fw-bold px-3 py-1.5 shadow-sm">
                <i class="bi bi-person-plus-fill text-success me-1"></i>Add Retailer
            </a>
            <a href="/applications/new" class="btn btn-sm btn-outline-light fw-semibold px-3 py-1.5">
                <i class="bi bi-plus-circle me-1"></i>New Application
            </a>
        </div>
    </div>
</div>

<!-- 2. Equal-Height Executive KPI Cards -->
<div class="row g-3 mb-3">
    <!-- Wallet Balance -->
    <div class="col-6 col-xl-3">
        <div class="dist-kpi dist-kpi-blue">
            <a href="/wallet/topup" class="d-flex align-items-start justify-content-between gap-2 text-decoration-none text-reset" title="Go to Wallet Recharge">
                <div>
                    <div class="dist-kpi-label"><?= e(__('wallet_balance')) ?></div>
                    <div class="dist-kpi-value" data-wallet-balance>₹<?= number_format($balance, 2) ?></div>
                </div>
                <div class="dist-kpi-icon" style="background: #eff6ff; color: #2563eb;">
                    <i class="bi bi-wallet2"></i>
                </div>
            </a>
            <div class="dist-kpi-footer">
                <a href="/wallet/passbook" class="text-primary fw-semibold text-decoration-none">Passbook &rarr;</a>
                <a href="/wallet/topup" class="badge bg-primary-subtle text-primary text-decoration-none">+ Recharge</a>
            </div>
        </div>
    </div>

    <!-- Active Retailers -->
    <div class="col-6 col-xl-3">
        <div class="dist-kpi dist-kpi-purple">
            <div class="d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="dist-kpi-label">Retailer Team</div>
                    <div class="dist-kpi-value"><?= number_format($totalTeamMembers) ?></div>
                </div>
                <div class="dist-kpi-icon" style="background: #f5f3ff; color: #7c3aed;">
                    <i class="bi bi-people-fill"></i>
                </div>
            </div>
            <div class="dist-kpi-footer">
                <a href="/distributor/team" class="fw-semibold text-decoration-none" style="color: #7c3aed;">Manage Team &rarr;</a>
                <a href="/distributor/retailers/new" class="badge bg-light text-dark border text-decoration-none">+ Add</a>
            </div>
        </div>
    </div>

    <!-- Commissions Earned -->
    <div class="col-6 col-xl-3">
        <div class="dist-kpi dist-kpi-green">
            <div class="d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="dist-kpi-label">Commission Earned</div>
                    <div class="dist-kpi-value text-success">₹<?= number_format($commissionEarned, 2) ?></div>
                </div>
                <div class="dist-kpi-icon" style="background: #ecfdf5; color: #059669;">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
            <div class="dist-kpi-footer">
                <a href="/partners" class="text-success fw-semibold text-decoration-none">PAN Earnings &rarr;</a>
                <span class="text-muted"><?= $teamTotal ?> Apps</span>
            </div>
        </div>
    </div>

    <!-- Review Queue -->
    <div class="col-6 col-xl-3">
        <div class="dist-kpi dist-kpi-amber">
            <div class="d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="dist-kpi-label">Team Pending</div>
                    <div class="dist-kpi-value" style="color: #b45309;"><?= number_format($teamPending) ?></div>
                </div>
                <div class="dist-kpi-icon" style="background: #fffbeb; color: #d97706;">
                    <i class="bi bi-clipboard-check-fill"></i>
                </div>
            </div>
            <div class="dist-kpi-footer">
                <a href="/distributor/applications" class="fw-semibold text-decoration-none" style="color: #b45309;">View Queue &rarr;</a>
                <span class="badge <?= $reviewEnabled ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                    <?= $reviewEnabled ? 'Review ON' : 'Review OFF' ?>
                </span>
            </div>
        </div>
    </div>
</div>

<!-- 3. Quick Services Grid -->
<div class="row g-2.5 mb-3">
    <div class="col-6 col-md-4 col-xl-2">
        <a href="/services/pan-card" class="dist-quick-tile">
            <span class="dist-quick-icon" style="background: #eff6ff; color: #1d4ed8;"><i class="bi bi-person-vcard-fill"></i></span>
            <div>
                <div class="dist-quick-title">PAN Apply</div>
                <div class="dist-quick-sub">New PAN Card</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="/services/pan-card/correction" class="dist-quick-tile">
            <span class="dist-quick-icon" style="background: #fef3c7; color: #b45309;"><i class="bi bi-pencil-square"></i></span>
            <div class="flex-grow-1 min-w-0">
                <div class="dist-quick-title d-flex align-items-center gap-1">
                    <span>PAN Correction</span>
                </div>
                <div class="dist-quick-sub">Update Details</div>
            </div>
            <span class="wb-new-blink position-absolute top-0 end-0 m-1.5" style="margin-left: 0;">NEW</span>
        </a>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="/services/aadhaar-to-pan" class="dist-quick-tile">
            <span class="dist-quick-icon" style="background: #ecfdf5; color: #059669;"><i class="bi bi-search"></i></span>
            <div class="flex-grow-1 min-w-0">
                <div class="dist-quick-title">Aadhaar to PAN</div>
                <div class="dist-quick-sub">Instant Find</div>
            </div>
            <span class="wb-new-blink position-absolute top-0 end-0 m-1.5" style="margin-left: 0;">NEW</span>
        </a>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="/applications/new" class="dist-quick-tile">
            <span class="dist-quick-icon" style="background: #f5f3ff; color: #7c3aed;"><i class="bi bi-file-earmark-plus-fill"></i></span>
            <div>
                <div class="dist-quick-title">New Service</div>
                <div class="dist-quick-sub">RTPS / Citizen</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="/partners" class="dist-quick-tile">
            <span class="dist-quick-icon" style="background: #ecfeff; color: #0891b2;"><i class="bi bi-piggy-bank-fill"></i></span>
            <div>
                <div class="dist-quick-title">Commission</div>
                <div class="dist-quick-sub">PAN &amp; Payout</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="/distributor/team" class="dist-quick-tile">
            <span class="dist-quick-icon" style="background: #fff1f2; color: #e11d48;"><i class="bi bi-diagram-3-fill"></i></span>
            <div>
                <div class="dist-quick-title">My Team</div>
                <div class="dist-quick-sub"><?= $totalTeamMembers ?> Retailers</div>
            </div>
        </a>
    </div>
</div>

<!-- 4. Main Content Grid: Recent Applications + Overview Sidebar -->
<div class="row g-3">
    <!-- Left: Recent Applications (Team & Own Tabs) -->
    <div class="col-12 col-xl-8">
        <div class="dist-panel h-100">
            <div class="dist-panel-header">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <i class="bi bi-folder2-open text-primary fs-6"></i>
                    <span class="fw-bold text-dark small">Recent Applications</span>
                    <div class="d-inline-flex gap-1 ms-1">
                        <button type="button" class="dist-tab-btn <?= $defaultTab === 'team' ? 'active' : '' ?>" data-dist-tab="team">
                            Team (<?= count($recentApplications) ?>)
                        </button>
                        <button type="button" class="dist-tab-btn <?= $defaultTab === 'mine' ? 'active' : '' ?>" data-dist-tab="mine">
                            My Own (<?= count($myRecentApplications) ?>)
                        </button>
                    </div>
                </div>
                <a href="/distributor/applications" id="distViewAllLink" class="btn btn-sm btn-outline-primary fw-semibold py-1 px-2.5" style="font-size: 0.76rem;">
                    View All &rarr;
                </a>
            </div>

            <!-- Tab 1: Team Submissions -->
            <div id="distTabTeam" class="<?= $defaultTab === 'team' ? '' : 'd-none' ?>">
                <?php if (empty($recentApplications)): ?>
                    <div class="text-center py-5 px-3 text-muted">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light border mb-2" style="width: 56px; height: 56px;">
                            <i class="bi bi-people text-secondary fs-4"></i>
                        </div>
                        <div class="fw-semibold text-dark small">No team applications yet</div>
                        <div class="small text-muted mb-3">Add retailers under your network to track their submissions and earn commissions.</div>
                        <a href="/distributor/retailers/new" class="btn btn-sm btn-primary fw-semibold px-3">
                            <i class="bi bi-person-plus me-1"></i>Add Your First Retailer
                        </a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light text-muted text-uppercase" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3 py-2.5">Reference</th>
                                    <th class="py-2.5">Service</th>
                                    <th class="py-2.5">Retailer</th>
                                    <th class="py-2.5">Applicant</th>
                                    <th class="py-2.5">Commission</th>
                                    <th class="py-2.5">Status</th>
                                    <th class="py-2.5">Date</th>
                                    <th class="text-end pe-3 py-2.5">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentApplications as $app): ?>
                                    <tr>
                                        <td class="ps-3">
                                            <a href="/applications/view?id=<?= (int)$app['id'] ?>" class="fw-bold font-monospace text-decoration-none text-primary">
                                                <?= e((string)$app['app_ref']) ?>
                                            </a>
                                        </td>
                                        <td class="fw-semibold text-dark"><?= e((string)($app['dt_name_en'] ?: $app['application_code'] ?: 'Service')) ?></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= e((string)$app['operator_name']) ?></div>
                                            <?php if (!empty($app['center_name'])): ?>
                                                <div class="text-muted" style="font-size: 0.7rem;"><?= e((string)$app['center_name']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= e((string)$app['applicant_name']) ?></div>
                                            <?php if (!empty($app['applicant_mobile'])): ?>
                                                <div class="text-muted" style="font-size: 0.7rem;"><?= e((string)$app['applicant_mobile']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold text-success text-nowrap">
                                            <?= !empty($app['is_commission_paid']) ? '+₹' . number_format((float)$app['commission_credited'], 2) : (!empty($app['is_refunded']) || in_array($app['status'], ['REJECTED', 'COMPLETED'], true) ? '₹0' : '<span class="text-muted fw-normal">Pending</span>') ?>
                                        </td>
                                        <td>
                                            <span class="badge-status badge-<?= strtolower((string)$app['status']) ?>">
                                                <?= e(__('status_' . strtolower((string)$app['status']))) ?>
                                            </span>
                                        </td>
                                        <td class="text-muted text-nowrap"><?= date('d M, h:i A', strtotime((string)$app['created_at'])) ?></td>
                                        <td class="text-end pe-3">
                                            <a href="/applications/view?id=<?= (int)$app['id'] ?>" class="btn btn-sm btn-outline-primary py-0.5 px-2">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab 2: My Own Applications -->
            <div id="distTabMine" class="<?= $defaultTab === 'mine' ? '' : 'd-none' ?>">
                <?php if (empty($myRecentApplications)): ?>
                    <div class="text-center py-5 px-3 text-muted">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light border mb-2" style="width: 56px; height: 56px;">
                            <i class="bi bi-file-earmark-text text-secondary fs-4"></i>
                        </div>
                        <div class="fw-semibold text-dark small">No personal applications yet</div>
                        <div class="small text-muted mb-3">Submit a new PAN or citizen service application anytime.</div>
                        <a href="/applications/new" class="btn btn-sm btn-primary fw-semibold px-3">
                            <i class="bi bi-plus-circle me-1"></i>New Application
                        </a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light text-muted text-uppercase" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3 py-2.5">Reference</th>
                                    <th class="py-2.5">Service</th>
                                    <th class="py-2.5">Applicant</th>
                                    <th class="py-2.5">Fee</th>
                                    <th class="py-2.5">Status</th>
                                    <th class="py-2.5">Date</th>
                                    <th class="text-end pe-3 py-2.5">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myRecentApplications as $app): ?>
                                    <tr>
                                        <td class="ps-3">
                                            <a href="/applications/view?id=<?= (int)$app['id'] ?>" class="fw-bold font-monospace text-decoration-none text-primary">
                                                <?= e((string)$app['app_ref']) ?>
                                            </a>
                                        </td>
                                        <td class="fw-semibold text-dark"><?= e((string)($app['dt_name_en'] ?: $app['application_code'] ?: 'Service')) ?></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= e((string)$app['applicant_name']) ?></div>
                                            <?php if (!empty($app['applicant_mobile'])): ?>
                                                <div class="text-muted" style="font-size: 0.7rem;"><?= e((string)$app['applicant_mobile']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-semibold text-dark text-nowrap">₹<?= number_format((float)($app['fee_debited'] ?? 0), 2) ?></td>
                                        <td>
                                            <span class="badge-status badge-<?= strtolower((string)$app['status']) ?>">
                                                <?= e(__('status_' . strtolower((string)$app['status']))) ?>
                                            </span>
                                        </td>
                                        <td class="text-muted text-nowrap"><?= date('d M, h:i A', strtotime((string)$app['created_at'])) ?></td>
                                        <td class="text-end pe-3">
                                            <a href="/applications/view?id=<?= (int)$app['id'] ?>" class="btn btn-sm btn-outline-primary py-0.5 px-2">
                                                <i class="bi bi-eye"></i>
                                            </a>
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

    <!-- Right: Overview, Scope & Shortcuts -->
    <div class="col-12 col-xl-4">
        <div class="dist-panel mb-3">
            <div class="dist-panel-header">
                <span class="fw-bold text-dark small"><i class="bi bi-bar-chart-fill text-primary me-1.5"></i>Application Summary</span>
                <span class="badge bg-light text-secondary border"><?= (int)$myStats['total'] + $teamTotal ?> Total</span>
            </div>
            <div class="p-3">
                <div class="row g-2">
                    <div class="col-6">
                        <div class="dist-mini-stat">
                            <div class="num text-primary"><?= (int)$myStats['total'] ?></div>
                            <div class="lbl">My Apps</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="dist-mini-stat">
                            <div class="num text-success"><?= $teamApproved + (int)$myStats['approved'] ?></div>
                            <div class="lbl">Approved</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="dist-mini-stat">
                            <div class="num text-warning"><?= $teamPending + (int)$myStats['active'] ?></div>
                            <div class="lbl">In Progress</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="dist-mini-stat">
                            <div class="num text-danger"><?= $teamRejected + (int)$myStats['rejected'] ?></div>
                            <div class="lbl">Rejected</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="dist-panel">
            <div class="dist-panel-header">
                <span class="fw-bold text-dark small"><i class="bi bi-geo-alt-fill text-danger me-1.5"></i>Permitted Area</span>
            </div>
            <div class="p-3">
                <?php if (!empty($permittedLocations)): ?>
                    <div class="d-flex flex-wrap gap-1.5">
                        <?php foreach ($permittedLocations as $pl): ?>
                            <span class="badge bg-light text-dark border px-2.5 py-1.5 fw-semibold">
                                <?= e((string)$pl['district_name']) ?><?= !empty($pl['block_name']) ? ' · ' . e((string)$pl['block_name']) : ' (All Blocks)' ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="d-flex align-items-center gap-2 small text-success fw-semibold">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>All Districts &amp; Blocks Enabled</span>
                    </div>
                <?php endif; ?>

                <div class="mt-3 pt-2.5 border-top d-flex flex-column gap-1.5">
                    <a href="/services/pan-card/list" class="d-flex align-items-center justify-content-between text-decoration-none small text-dark py-1 px-2 rounded hover-bg-light">
                        <span><i class="bi bi-card-list text-primary me-2"></i>New PAN Card List</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="/services/pan-card/correction/list" class="d-flex align-items-center justify-content-between text-decoration-none small text-dark py-1 px-2 rounded hover-bg-light">
                        <span><i class="bi bi-pencil-square text-warning me-2"></i>PAN Correction List</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="/wallet/passbook" class="d-flex align-items-center justify-content-between text-decoration-none small text-dark py-1 px-2 rounded hover-bg-light">
                        <span><i class="bi bi-receipt text-success me-2"></i>Wallet Passbook</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const btns = document.querySelectorAll('[data-dist-tab]');
    const tabTeam = document.getElementById('distTabTeam');
    const tabMine = document.getElementById('distTabMine');
    const viewAll = document.getElementById('distViewAllLink');
    if (!btns.length || !tabTeam || !tabMine) return;

    btns.forEach(function (b) {
        b.addEventListener('click', function () {
            const target = b.getAttribute('data-dist-tab');
            btns.forEach(x => x.classList.toggle('active', x === b));
            tabTeam.classList.toggle('d-none', target !== 'team');
            tabMine.classList.toggle('d-none', target !== 'mine');
            if (viewAll) {
                viewAll.setAttribute('href', target === 'mine' ? '/applications' : '/distributor/applications');
            }
        });
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
