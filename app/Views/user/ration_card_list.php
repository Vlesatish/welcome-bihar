<?php
declare(strict_types=1);

require dirname(__DIR__) . '/layouts/header.php';

$isAdmin = !empty($isAdmin);
$records = is_array($records ?? null) ? $records : [];
$counts = is_array($counts ?? null) ? $counts : ['ALL' => 0, 'PENDING' => 0, 'IN_PROCESS' => 0, 'COMPLETED' => 0, 'REJECTED' => 0];
$statusFilter = (string)($statusFilter ?? '');
$search = (string)($search ?? '');
?>

<div class="py-2">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <h1 class="h5 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
            <i class="bi bi-card-checklist text-primary"></i>
            <span>Ration Card List (Smart PDS 2.0)</span>
        </h1>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($isAdmin): ?>
                <a href="/admin/ration-card-api" class="btn btn-sm btn-outline-dark fw-bold">
                    <i class="bi bi-plug-fill text-primary me-1"></i>Partner API &amp; Docs
                </a>
                <a href="/services/ration-card/extension" class="btn btn-sm btn-warning fw-bold">
                    <i class="bi bi-download me-1"></i>Download SmartPDS Extension
                </a>
            <?php endif; ?>
            <a href="/services/ration-card" class="btn btn-sm btn-primary fw-bold">
                <i class="bi bi-plus-circle me-1"></i>Bina Otp New Ration Apply
            </a>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="card border shadow-sm rounded-3 bg-white mb-3">
        <div class="card-body p-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex flex-wrap gap-1.5">
                <?php
                    $tabs = [
                        ''           => 'All (' . (int)$counts['ALL'] . ')',
                        'PENDING'    => 'Pending (' . (int)$counts['PENDING'] . ')',
                        'IN_PROCESS' => 'In Process (' . (int)$counts['IN_PROCESS'] . ')',
                        'COMPLETED'  => 'Completed (' . (int)$counts['COMPLETED'] . ')',
                        'REJECTED'   => 'Rejected (' . (int)$counts['REJECTED'] . ')',
                    ];
                ?>
                <?php foreach ($tabs as $val => $lbl): ?>
                    <a href="/services/ration-card/list<?= $val !== '' ? '?status=' . urlencode($val) : '' ?>"
                       class="btn btn-sm <?= $statusFilter === $val ? 'btn-primary fw-bold' : 'btn-outline-secondary' ?>">
                        <?= e($lbl) ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <form method="GET" action="/services/ration-card/list" class="d-flex gap-1.5">
                <?php if ($statusFilter !== ''): ?>
                    <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                <?php endif; ?>
                <input type="text" name="q" class="form-control form-control-sm" style="width: 210px;" placeholder="Ref / HOF / Aadhaar / RC No" value="<?= e($search) ?>">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button>
                <?php if ($search !== ''): ?>
                    <a href="/services/ration-card/list" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Records Table -->
    <div class="card border shadow-sm rounded-3 bg-white">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light text-muted text-uppercase" style="font-size: 0.7rem;">
                    <tr>
                        <th class="ps-3 py-2.5">Ref / Date</th>
                        <?php if ($isAdmin): ?><th class="py-2.5">User</th><?php endif; ?>
                        <th class="py-2.5">HOF &amp; Aadhaar</th>
                        <th class="py-2.5">Location</th>
                        <th class="py-2.5">Members</th>
                        <th class="py-2.5">SmartPDS App No</th>
                        <th class="py-2.5">Status</th>
                        <th class="text-end pe-3 py-2.5">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($records)): ?>
                        <tr>
                            <td colspan="<?= $isAdmin ? 8 : 7 ?>" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-1 opacity-50"></i>
                                No Ration Card applications found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($records as $r): ?>
                            <?php
                                $st = strtoupper((string)$r['status']);
                                $stBadge = match ($st) {
                                    'COMPLETED'  => 'bg-success-subtle text-success border-success-subtle',
                                    'IN_PROCESS' => 'bg-info-subtle text-info-emphasis border-info-subtle',
                                    'REJECTED'   => 'bg-danger-subtle text-danger border-danger-subtle',
                                    default      => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                                };
                                $form = json_decode((string)$r['form_json'], true) ?: [];
                                $members = json_decode((string)$r['members_json'], true) ?: [];
                                $docs = json_decode((string)$r['documents_json'], true) ?: [];
                                $modalPayload = [
                                    'id'              => (int)$r['id'],
                                    'app_ref'         => $r['app_ref'],
                                    'external_ref'    => $r['external_ref'] ?? null,
                                    'partner_name'    => $r['partner_name'] ?? null,
                                    'status'          => $st,
                                    'smartpds_app_no' => $r['smartpds_app_no'],
                                    'remarks'         => $r['remarks'],
                                    'receipt_file'    => $r['receipt_file'],
                                    'hof'             => $form['hof'] ?? [],
                                    'address'         => $form['address'] ?? [],
                                    'common'          => $form['common'] ?? [],
                                    'members'         => $members,
                                    'documents'       => $docs,
                                ];
                            ?>
                            <tr>
                                <td class="ps-3 text-nowrap">
                                    <div class="fw-bold font-monospace text-primary"><?= e((string)$r['app_ref']) ?></div>
                                    <?php if (!empty($r['external_ref'])): ?>
                                        <div class="text-indigo font-monospace" style="font-size: 0.68rem;">Ext: <?= e((string)$r['external_ref']) ?></div>
                                    <?php endif; ?>
                                    <div class="text-muted" style="font-size: 0.72rem;"><?= date('d M, h:i A', strtotime((string)$r['created_at'])) ?></div>
                                </td>
                                <?php if ($isAdmin): ?>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e((string)($r['submitter_name'] ?: ('User #' . $r['user_id']))) ?></div>
                                        <div class="text-muted" style="font-size: 0.7rem;">
                                            <?= e((string)$r['user_role']) ?>
                                            <?php if (!empty($r['partner_name'])): ?>
                                                · <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.64rem;">API: <?= e((string)$r['partner_name']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <div class="fw-bold text-dark"><?= e((string)$r['hof_name']) ?></div>
                                    <div class="font-monospace text-muted" style="font-size: 0.74rem;"><?= e((string)$r['hof_aadhaar']) ?> · <?= e((string)$r['hof_mobile']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e((string)$r['district']) ?></div>
                                    <div class="text-muted" style="font-size: 0.72rem;"><?= e((string)$r['sub_district']) ?> · <?= e((string)$r['village']) ?></div>
                                </td>
                                <td class="font-monospace fw-bold"><?= (int)$r['members_count'] + 1 ?></td>
                                <td>
                                    <?php if (!empty($r['smartpds_app_no'])): ?>
                                        <span class="font-monospace fw-bold text-success"><?= e((string)$r['smartpds_app_no']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge border <?= $stBadge ?>"><?= e($st) ?></span>
                                    <?php if (!empty($r['remarks'])): ?>
                                        <div class="text-muted mt-0.5" style="font-size: 0.72rem; max-width: 260px; white-space: normal; line-height: 1.35;"><?= e((string)$r['remarks']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0.5 px-2 js-rc-view"
                                            data-payload="<?= e(json_encode($modalPayload, JSON_UNESCAPED_UNICODE)) ?>">
                                        <i class="bi bi-eye"></i> View
                                    </button>
                                    <?php if (!empty($r['receipt_file'])): ?>
                                        <a href="<?= e((string)$r['receipt_file']) ?>" target="_blank" class="btn btn-sm btn-outline-success py-0.5 px-2" title="Receipt">
                                            <i class="bi bi-file-earmark-arrow-down"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($isAdmin && in_array($st, ['PENDING', 'IN_PROCESS'], true)): ?>
                                        <button type="button" class="btn btn-sm btn-success py-0.5 px-2 js-rc-action"
                                                data-id="<?= (int)$r['id'] ?>" data-ref="<?= e((string)$r['app_ref']) ?>" data-mode="COMPLETED">
                                            Done
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 js-rc-action"
                                                data-id="<?= (int)$r['id'] ?>" data-ref="<?= e((string)$r['app_ref']) ?>" data-mode="REJECTED">
                                            Reject
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($isAdmin && in_array($st, ['COMPLETED', 'IN_PROCESS', 'REJECTED'], true)): ?>
                                        <form method="POST" action="/services/ration-card/status" class="d-inline" onsubmit="return confirm('Move this application back to PENDING queue?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                            <input type="hidden" name="action" value="PENDING">
                                            <button type="submit" class="btn btn-sm btn-outline-warning py-0.5 px-2 fw-semibold" title="Move back to Pending">
                                                <i class="bi bi-arrow-counterclockwise"></i> Pending
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div class="modal fade" id="rcViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom">
                <h5 class="modal-title h6 fw-bold mb-0" id="rcViewTitle">Application Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="rcViewBody"></div>
        </div>
    </div>
</div>

<?php if ($isAdmin): ?>
<!-- Admin Status Modal -->
<div class="modal fade" id="rcActionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <form method="POST" action="/services/ration-card/status" enctype="multipart/form-data" class="modal-content rounded-4 border-0 shadow-lg">
            <?= csrf_field() ?>
            <input type="hidden" name="id" id="rcActId">
            <input type="hidden" name="action" id="rcActMode">
            <div class="modal-header border-bottom">
                <h5 class="modal-title h6 fw-bold mb-0" id="rcActTitle">Update Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="rcActCompleteFields">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">SmartPDS Application Number</label>
                        <input type="text" name="smartpds_app_no" class="form-control form-control-sm font-monospace" placeholder="RC20260000000...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Receipt / Slip (Optional)</label>
                        <input type="file" name="receipt_file" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold">Remarks</label>
                    <textarea name="remarks" class="form-control form-control-sm" rows="2" placeholder="Optional note / rejection reason"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary fw-bold" id="rcActSubmitBtn">Confirm</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' })[c]);
    }

    document.addEventListener('click', function (e) {
        const viewBtn = e.target.closest('.js-rc-view');
        if (viewBtn) {
            const p = JSON.parse(viewBtn.getAttribute('data-payload') || '{}');
            const h = p.hof || {};
            const a = p.address || {};
            const d = p.documents || {};
            const mList = Array.isArray(p.members) ? p.members : [];

            document.getElementById('rcViewTitle').textContent = (p.app_ref || 'Details') + ' · ' + (h.full_name || '');

            const docLabels = {
                family_photo: 'Family Photo',
                hof_photo: 'HOF Photo',
                merged_doc: 'All Merged Documents',
                address_proof: 'Address Proof',
                hof_caste_doc: 'Caste Document',
                other_doc: 'Other Document'
            };
            const seenUrls = new Set();
            const docOrder = ['family_photo', 'merged_doc', 'hof_photo', 'address_proof', 'hof_caste_doc', 'other_doc'];
            const orderedEntries = [
                ...docOrder.filter(k => d[k]).map(k => [k, d[k]]),
                ...Object.entries(d).filter(([k, u]) => u && !docOrder.includes(k))
            ];
            let docLinks = orderedEntries
                .filter(([, url]) => {
                    if (!url || seenUrls.has(url)) return false;
                    seenUrls.add(url);
                    return true;
                })
                .map(([k, url]) => '<a class="btn btn-xs btn-outline-primary me-1 mb-1" target="_blank" href="' + esc(url) + '">' + esc(docLabels[k] || k) + '</a>')
                .join('') || '<span class="text-muted">None</span>';

            let membersHtml = mList.length
                ? mList.map((m, i) =>
                    '<div class="border rounded-2 p-2 mb-2 bg-light">' +
                        '<strong>#' + (i + 1) + ' ' + esc(m.full_name) + '</strong> (' + esc(m.relationship) + ', ' + esc(m.gender) + ', DOB: ' + esc(m.dob) + ')<br>' +
                        '<span class="text-muted">Father: ' + esc(m.father_name) + ' · Aadhaar: <code>' + esc(m.aadhaar_no) + '</code></span>' +
                        '<div class="mt-1">' +
                            (m.photo ? '<a class="btn btn-xs btn-outline-secondary me-1" target="_blank" href="' + esc(m.photo) + '">Photo</a>' : '') +
                            (m.aadhaar_doc ? '<a class="btn btn-xs btn-outline-secondary me-1" target="_blank" href="' + esc(m.aadhaar_doc) + '">Aadhaar Doc</a>' : '') +
                            (m.birth_cert_doc ? '<a class="btn btn-xs btn-outline-secondary me-1" target="_blank" href="' + esc(m.birth_cert_doc) + '">Birth Cert</a>' : '') +
                        '</div>' +
                    '</div>'
                ).join('')
                : '<div class="text-muted">No extra members</div>';

            document.getElementById('rcViewBody').innerHTML =
                '<div class="mb-3"><h6 class="fw-bold text-primary mb-1">HOF Details</h6>' +
                '<div class="row g-1">' +
                    '<div class="col-6"><b>Name:</b> ' + esc(h.full_name) + '</div>' +
                    '<div class="col-6"><b>Aadhaar:</b> <code>' + esc(h.aadhaar_no) + '</code></div>' +
                    '<div class="col-6"><b>Father:</b> ' + esc(h.father_name) + '</div>' +
                    '<div class="col-6"><b>Mother:</b> ' + esc(h.mother_name) + '</div>' +
                    '<div class="col-6"><b>DOB / Gender:</b> ' + esc(h.dob) + ' / ' + esc(h.gender) + '</div>' +
                    '<div class="col-6"><b>Mobile:</b> ' + esc(h.phone_no) + '</div>' +
                    '<div class="col-6"><b>Caste:</b> ' + esc(h.caste_category) + ' (' + esc(h.caste_cert_no) + ')</div>' +
                    '<div class="col-6"><b>Income:</b> ₹' + esc(h.annual_income) + ' (' + esc(h.income_cert_id) + ')</div>' +
                '</div></div>' +
                '<div class="mb-3"><h6 class="fw-bold text-primary mb-1">Address</h6>' +
                '<div>' + esc(a.address_type) + ' · House ' + esc(a.house_no) + ', ' + esc(a.street) + ', ' + esc(a.village) + ', PO: ' + esc(a.post_office) + ', Block: ' + esc(a.sub_district) + ', Dist: ' + esc(a.district) + ' - ' + esc(a.pincode) + '</div></div>' +
                '<div class="mb-3"><h6 class="fw-bold text-primary mb-1">Documents</h6>' + docLinks + '</div>' +
                '<div><h6 class="fw-bold text-primary mb-1">Members (' + mList.length + ')</h6>' + membersHtml + '</div>';

            new bootstrap.Modal(document.getElementById('rcViewModal')).show();
        }

        const actBtn = e.target.closest('.js-rc-action');
        if (actBtn) {
            const mode = actBtn.getAttribute('data-mode');
            document.getElementById('rcActId').value = actBtn.getAttribute('data-id');
            document.getElementById('rcActMode').value = mode;
            document.getElementById('rcActTitle').textContent = (mode === 'COMPLETED' ? 'Complete ' : 'Reject ') + actBtn.getAttribute('data-ref');
            document.getElementById('rcActCompleteFields').classList.toggle('d-none', mode !== 'COMPLETED');
            const submitBtn = document.getElementById('rcActSubmitBtn');
            submitBtn.className = 'btn btn-sm fw-bold ' + (mode === 'COMPLETED' ? 'btn-success' : 'btn-danger');
            submitBtn.textContent = mode === 'COMPLETED' ? 'Mark Completed' : 'Reject & Refund';
            new bootstrap.Modal(document.getElementById('rcActionModal')).show();
        }
    });
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
