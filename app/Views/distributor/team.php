<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <h1 class="h4 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
        <i class="bi bi-people text-primary"></i>
        <span>Team</span>
        <span class="badge bg-light text-secondary border small"><?= count($team) ?></span>
    </h1>
    <a href="/distributor/retailers/new" class="btn btn-sm btn-primary fw-semibold">
        <i class="bi bi-person-plus me-1"></i>Add Retailer
    </a>
</div>

<div class="wb-card">
    <div class="card-body p-0">
        <?php if (empty($team)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-people fs-1 opacity-50 d-block mb-2"></i>
                <h5 class="fw-bold mt-2 text-dark">No Retailers Assigned Yet</h5>
                <p class="small text-muted mb-3">No operators or retailers are currently assigned to your distributor network.</p>
                <a href="/distributor/retailers/new" class="btn btn-primary fw-bold rounded-pill px-4 py-2 shadow-sm" style="background: linear-gradient(135deg, #2563eb, #1d4ed8); border: none;">
                    <i class="bi bi-person-plus-fill me-1"></i> Add Your First Retailer
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Operator Name</th>
                            <th>Contact Mobile & Email</th>
                            <th>Center / Shop Name</th>
                            <th>Wallet Balance</th>
                            <th>Total Applications</th>
                            <th>Status</th>
                            <th>Registered</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($team as $member): ?>
                            <tr>
                                <td class="fw-bold text-dark">
                                    <i class="bi bi-person-circle text-primary me-1"></i>
                                    <?= e($member['name']) ?>
                                </td>
                                <td>
                                    <div><i class="bi bi-telephone text-muted me-1"></i><?= e($member['mobile']) ?></div>
                                    <div class="small text-muted"><i class="bi bi-envelope text-muted me-1"></i><?= e($member['email']) ?></div>
                                </td>
                                <td>
                                    <span class="fw-semibold text-secondary"><?= e($member['center_name'] ?: 'N/A') ?></span>
                                </td>
                                <td class="fw-bold text-primary">
                                    ₹<?= number_format((float)($member['balance'] ?? 0), 2) ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border px-2 py-1"><?= (int)$member['app_count'] ?> Applications</span>
                                </td>
                                <td>
                                    <span class="badge <?= $member['status'] === 'ACTIVE' ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                                        <?= e($member['status']) ?>
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    <?= date('d M Y', strtotime($member['created_at'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
