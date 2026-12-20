<?php
declare(strict_types=1);

use App\Controllers\RationCardController;

require dirname(__DIR__) . '/layouts/header.php';

$isAdmin = !empty($isAdmin);
$serviceEnabled = isset($serviceEnabled) ? (bool)$serviceEnabled : true;
$serviceFee = isset($serviceFee) ? (float)$serviceFee : 0.00;
$walletBalance = isset($walletBalance) ? (float)$walletBalance : 0.00;
$hasEnoughBalance = $isAdmin || ($walletBalance >= $serviceFee);
$feeLabel = fmod($serviceFee, 1.0) == 0.0 ? number_format($serviceFee, 0) : number_format($serviceFee, 2);
?>

<style>
.rc-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}
.rc-steps {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
    padding: 0.85rem 1.15rem;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
}
.rc-step-btn {
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #475569;
    border-radius: 10px;
    padding: 0.55rem 0.75rem;
    font-size: 0.8rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    transition: all 0.16s ease;
    text-align: left;
}
.rc-step-btn .num {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: #e2e8f0;
    color: #334155;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.72rem;
    flex-shrink: 0;
}
.rc-step-btn.active {
    background: #1d4ed8;
    border-color: #1d4ed8;
    color: #ffffff;
}
.rc-step-btn.active .num {
    background: #facc15;
    color: #0f172a;
}
.rc-sec-title {
    font-size: 0.78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #1e3a8a;
    background: #eff6ff;
    border-left: 3px solid #2563eb;
    padding: 0.45rem 0.75rem;
    border-radius: 6px;
    margin-bottom: 0.9rem;
}
.rc-label {
    font-size: 0.74rem;
    font-weight: 700;
    color: #334155;
    margin-bottom: 0.25rem;
    display: block;
}
.rc-req { color: #dc2626; }
.rc-member-box {
    border: 1px solid #cbd5e1;
    border-radius: 12px;
    background: #f8fafc;
    padding: 1rem;
    margin-bottom: 0.9rem;
}
@media (max-width: 767px) {
    .rc-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>

<div class="py-2">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <h1 class="h5 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
            <i class="bi bi-card-heading text-primary"></i>
            <span>New Ration Card (Smart PDS 2.0)</span>
            <?php if (!$isAdmin && $serviceFee > 0): ?>
                <span class="badge bg-warning text-dark font-monospace">₹<?= e($feeLabel) ?></span>
            <?php endif; ?>
        </h1>
        <div class="d-flex align-items-center gap-2">
            <?php if ($isAdmin): ?>
                <a href="/services/ration-card/extension" class="btn btn-sm btn-warning fw-bold">
                    <i class="bi bi-puzzle-fill me-1"></i>Chrome Extension
                </a>
                <a href="/admin/settings#ration-card-settings" class="btn btn-sm btn-outline-secondary" title="Settings">
                    <i class="bi bi-gear"></i>
                </a>
            <?php endif; ?>
            <a href="/services/ration-card/list" class="btn btn-sm btn-outline-primary fw-semibold">
                <i class="bi bi-list-ul me-1"></i>Ration Card List
            </a>
        </div>
    </div>

    <?php if (!$serviceEnabled && !$isAdmin): ?>
        <div class="alert alert-warning rounded-3">Service currently unavailable.</div>
    <?php else: ?>
        <?php if (!$hasEnoughBalance): ?>
            <div class="alert alert-danger py-2 px-3 rounded-3 small d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <span>Insufficient wallet balance (Required: <strong>₹<?= e($feeLabel) ?></strong>)</span>
                <a href="/wallet/topup" class="btn btn-sm btn-danger fw-bold rounded-pill px-3">Top-Up Wallet</a>
            </div>
        <?php endif; ?>

        <div class="rc-card">
            <div class="rc-steps">
                <button type="button" class="rc-step-btn active" data-rc-step="1"><span class="num">1</span><span>HOF Details</span></button>
                <button type="button" class="rc-step-btn" data-rc-step="2"><span class="num">2</span><span>Address Details</span></button>
                <button type="button" class="rc-step-btn" data-rc-step="3"><span class="num">3</span><span>Members</span></button>
                <button type="button" class="rc-step-btn" data-rc-step="4"><span class="num">4</span><span>Common &amp; Submit</span></button>
            </div>

            <form id="rationCardForm" method="POST" action="/services/ration-card/apply" enctype="multipart/form-data" class="p-3 p-md-4" novalidate>
                <?= csrf_field() ?>
                <div id="rcFormError" class="alert alert-danger py-2 px-3 small fw-semibold d-none mb-3"></div>

                <!-- ==================== STEP 1: HOF DETAILS ==================== -->
                <div class="rc-pane" data-rc-pane="1">
                    <div class="rc-sec-title">Personal Details (Head of Family)</div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="rc-label">Head of Family Name <span class="rc-req">*</span></label>
                            <input type="text" name="hof_name" class="form-control form-control-sm" placeholder="e.g. Soni Kumari" required>
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Father's Name <span class="rc-req">*</span></label>
                            <input type="text" name="hof_father_name" class="form-control form-control-sm" placeholder="e.g. Brijnand Singh" required>
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Mother's Name <span class="rc-req">*</span></label>
                            <input type="text" name="hof_mother_name" class="form-control form-control-sm" placeholder="e.g. Mina Devi" required>
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="rc-label">Gender <span class="rc-req">*</span></label>
                            <select name="hof_gender" class="form-select form-select-sm" required>
                                <?php foreach (RationCardController::GENDERS as $k => $lbl): ?>
                                    <option value="<?= e($k) ?>" <?= $k === 'F' ? 'selected' : '' ?>><?= e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">DOB (DD/MM/YYYY) <span class="rc-req">*</span></label>
                            <input type="text" name="hof_dob" class="form-control form-control-sm font-monospace" placeholder="01/01/1989" maxlength="10" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Marital Status <span class="rc-req">*</span></label>
                            <select name="hof_marital_status" class="form-select form-select-sm" required>
                                <?php foreach (RationCardController::MARITAL_STATUSES as $ms): ?>
                                    <option value="<?= e($ms) ?>" <?= $ms === 'Married' ? 'selected' : '' ?>><?= e($ms) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Spouse Name</label>
                            <input type="text" name="hof_spouse_name" class="form-control form-control-sm" placeholder="Optional">
                        </div>

                        <div class="col-md-3">
                            <label class="rc-label">Aadhaar Number <span class="rc-req">*</span></label>
                            <input type="text" name="hof_aadhaar" class="form-control form-control-sm font-monospace js-digits" data-max="12" maxlength="12" inputmode="numeric" placeholder="12-digit Aadhaar" required>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Phone Number <span class="rc-req">*</span></label>
                            <input type="text" id="hof_mobile" name="hof_mobile" class="form-control form-control-sm font-monospace js-digits" data-max="10" maxlength="10" inputmode="numeric" placeholder="10-digit mobile" required>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Email ID</label>
                            <input type="email" name="hof_email" class="form-control form-control-sm" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">HOF Photograph (JPG/PNG)</label>
                            <input type="file" name="hof_photo" class="form-control form-control-sm" accept=".jpg,.jpeg,.png">
                        </div>
                    </div>

                    <div class="rc-sec-title">Occupation &amp; Caste Details</div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="rc-label">Occupation Status <span class="rc-req">*</span></label>
                            <select name="hof_occupation" class="form-select form-select-sm" required>
                                <?php foreach (RationCardController::OCCUPATIONS as $occ): ?>
                                    <option value="<?= e($occ) ?>" <?= $occ === 'HOUSE WIFE' ? 'selected' : '' ?>><?= e($occ) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Qualification <span class="rc-req">*</span></label>
                            <select name="hof_qualification" class="form-select form-select-sm" required>
                                <?php foreach (RationCardController::QUALIFICATIONS as $q): ?>
                                    <option value="<?= e($q) ?>" <?= $q === '8th Pass' ? 'selected' : '' ?>><?= e($q) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Annual Income (₹) <span class="rc-req">*</span></label>
                            <input type="number" name="hof_annual_income" class="form-control form-control-sm font-monospace" placeholder="90000" value="90000" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Income Certificate ID <span class="rc-req">*</span></label>
                            <input type="text" name="hof_income_cert_id" class="form-control form-control-sm font-monospace" placeholder="e.g. 65465465" required>
                        </div>

                        <div class="col-md-4">
                            <label class="rc-label">Caste Category Type <span class="rc-req">*</span></label>
                            <select name="hof_caste_category" class="form-select form-select-sm" required>
                                <option value="">Select</option>
                                <?php foreach (RationCardController::CASTE_CATEGORIES as $cc): ?>
                                    <option value="<?= e($cc) ?>"><?= e($cc) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Caste Certificate Number <span class="rc-req">*</span></label>
                            <input type="text" name="hof_caste_cert_no" class="form-control form-control-sm font-monospace" placeholder="e.g. 1471638" required>
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Caste Category Document (PDF/JPG/PNG)</label>
                            <input type="file" name="hof_caste_doc" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                        </div>

                        <div class="col-md-3">
                            <label class="rc-label">Single Member Card Type <span class="rc-req">*</span></label>
                            <select name="single_member_type" class="form-select form-select-sm" required>
                                <option value="Non-single Member Family" selected>Non-single Member Family</option>
                                <option value="Single member Family">Single member Family</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">PAN Available?</label>
                            <select name="hof_pan_available" class="form-select form-select-sm">
                                <option value="No" selected>No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">PAN Number</label>
                            <input type="text" name="hof_pan_no" class="form-control form-control-sm font-monospace text-uppercase" maxlength="10" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">EPIC / Voter ID</label>
                            <input type="text" name="hof_epic_no" class="form-control form-control-sm font-monospace text-uppercase" placeholder="Optional">
                        </div>
                    </div>

                    <input type="hidden" name="hof_nationality" value="Indian">
                    <input type="hidden" name="hof_mgnrega" value="No">
                    <input type="hidden" name="hof_critical_illness" value="No">
                    <input type="hidden" name="hof_disability" value="No">

                    <div class="d-flex justify-content-end pt-2 border-top">
                        <button type="button" class="btn btn-primary btn-sm fw-bold px-4 js-rc-next" data-next="2">Next: Address &rarr;</button>
                    </div>
                </div>

                <!-- ==================== STEP 2: ADDRESS DETAILS ==================== -->
                <div class="rc-pane d-none" data-rc-pane="2">
                    <div class="rc-sec-title">Present &amp; Permanent Residence Address</div>
                    <div class="row g-3 mb-3">
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Address Type <span class="rc-req">*</span></label>
                            <select name="address_type" class="form-select form-select-sm" required>
                                <option value="Rural" selected>Rural</option>
                                <option value="Urban">Urban</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">House No. / Bldg. <span class="rc-req">*</span></label>
                            <input type="text" name="house_no" class="form-control form-control-sm" value="0" required>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Street / Road / Lane <span class="rc-req">*</span></label>
                            <input type="text" name="street" class="form-control form-control-sm" placeholder="e.g. Dema" required>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Area / Locality / Sector <span class="rc-req">*</span></label>
                            <input type="text" name="area" class="form-control form-control-sm" placeholder="e.g. Mohanpur" required>
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="rc-label">Landmark</label>
                            <input type="text" name="landmark" class="form-control form-control-sm" placeholder="Optional">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Ward No.</label>
                            <input type="text" name="ward_no" class="form-control form-control-sm" placeholder="Optional">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Post Office <span class="rc-req">*</span></label>
                            <input type="text" name="post_office" class="form-control form-control-sm" placeholder="e.g. Mohanpur" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">PIN Code <span class="rc-req">*</span></label>
                            <input type="text" name="pincode" class="form-control form-control-sm font-monospace js-digits" data-max="6" maxlength="6" inputmode="numeric" placeholder="e.g. 824231" required>
                        </div>

                        <div class="col-md-3">
                            <label class="rc-label">District <span class="rc-req">*</span></label>
                            <select name="district" class="form-select form-select-sm" required>
                                <option value="">Select District</option>
                                <?php foreach (RationCardController::BIHAR_DISTRICTS as $d): ?>
                                    <option value="<?= e($d) ?>"><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Sub-district / Tehsil (Block) <span class="rc-req">*</span></label>
                            <input type="text" name="sub_district" class="form-control form-control-sm" placeholder="e.g. Mohanpur" required>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Village / Town / City <span class="rc-req">*</span></label>
                            <input type="text" name="village" class="form-control form-control-sm" placeholder="e.g. Diwan" required>
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Gram Panchayat</label>
                            <input type="text" name="gram_panchayat" class="form-control form-control-sm" placeholder="e.g. Diwan">
                        </div>

                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="same_as_present" id="same_as_present" value="1" checked>
                                <label class="form-check-label small fw-semibold text-dark" for="same_as_present">
                                    Permanent Address same as Present Residence Address
                                </label>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="state" value="Bihar">

                    <div class="d-flex justify-content-between pt-2 border-top">
                        <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold js-rc-next" data-next="1">&larr; Back</button>
                        <button type="button" class="btn btn-primary btn-sm fw-bold px-4 js-rc-next" data-next="3">Next: Members &rarr;</button>
                    </div>
                </div>

                <!-- ==================== STEP 3: FAMILY MEMBERS ==================== -->
                <div class="rc-pane d-none" data-rc-pane="3">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                        <div class="rc-sec-title mb-0 flex-grow-1">Family Members (Other than HOF)</div>
                        <button type="button" id="btnAddRcMember" class="btn btn-sm btn-primary fw-bold px-3">
                            <i class="bi bi-person-plus-fill me-1"></i>Add Member
                        </button>
                    </div>

                    <div id="rcMembersContainer"></div>
                    <div id="rcNoMembersHint" class="text-center py-4 border rounded-3 bg-light text-muted small mb-3">
                        No extra members added. Click <strong>Add Member</strong> to add Husband / Wife / Children.
                    </div>

                    <div class="d-flex justify-content-between pt-2 border-top">
                        <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold js-rc-next" data-next="2">&larr; Back</button>
                        <button type="button" class="btn btn-primary btn-sm fw-bold px-4 js-rc-next" data-next="4">Next: Common &amp; Submit &rarr;</button>
                    </div>
                </div>

                <!-- ==================== STEP 4: COMMON DETAILS & ENCLOSURES ==================== -->
                <div class="rc-pane d-none" data-rc-pane="4">
                    <div class="rc-sec-title">Enclosures (Documents)</div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="rc-label">Address Proof (PDF/JPG/PNG)</label>
                            <input type="file" name="address_proof_doc" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Family Photograph (JPG/PNG)</label>
                            <input type="file" name="family_photo_doc" class="form-control form-control-sm" accept=".jpg,.jpeg,.png">
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Other Document (Optional)</label>
                            <input type="file" name="other_doc" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                    </div>

                    <div class="rc-sec-title">Gas, Bank, Nominee &amp; NFSA Criteria</div>
                    <div class="row g-3 mb-3">
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Gas Connection?</label>
                            <select name="gas_status" class="form-select form-select-sm">
                                <option value="No" selected>No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Add Bank Details?</label>
                            <select name="bank_add" id="rcBankAdd" class="form-select form-select-sm">
                                <option value="No" selected>No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Add Nominee?</label>
                            <select name="nominee_add" class="form-select form-select-sm">
                                <option value="No" selected>No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Preferred FPS (Optional)</label>
                            <input type="text" name="fps_1" class="form-control form-control-sm" placeholder="Auto 1st recommended">
                        </div>
                    </div>

                    <div id="rcBankFields" class="row g-3 mb-3 d-none p-2.5 bg-light rounded-3 border">
                        <div class="col-md-3">
                            <label class="rc-label">Bank Name</label>
                            <input type="text" name="bank_name" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Branch Name</label>
                            <input type="text" name="branch_name" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">Account Number</label>
                            <input type="text" name="account_no" class="form-control form-control-sm font-monospace">
                        </div>
                        <div class="col-md-3">
                            <label class="rc-label">IFSC Code</label>
                            <input type="text" name="ifsc" class="form-control form-control-sm font-monospace text-uppercase">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Four Wheeler?</label>
                            <select name="nfsa_four_wheeler" class="form-select form-select-sm"><option value="No" selected>No</option><option value="Yes">Yes</option></select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">AC / TV?</label>
                            <select name="nfsa_ac_tv" class="form-select form-select-sm"><option value="No" selected>No</option><option value="Yes">Yes</option></select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Plot/Flat ≥100 sqm?</label>
                            <select name="nfsa_plot_100" class="form-select form-select-sm"><option value="No" selected>No</option><option value="Yes">Yes</option></select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">1-Room Kutcha?</label>
                            <select name="nfsa_kutcha_room" class="form-select form-select-sm"><option value="No" selected>No</option><option value="Yes">Yes</option></select>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center pt-3 border-top flex-wrap gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold js-rc-next" data-next="3">&larr; Back</button>
                        <button type="submit" id="rcSubmitBtn" class="btn btn-success fw-bold px-4 py-2 shadow-sm" <?= !$hasEnoughBalance ? 'disabled' : '' ?>>
                            <i class="bi bi-check-circle-fill me-1"></i>
                            Submit Application<?php if (!$isAdmin && $serviceFee > 0): ?> · ₹<?= e($feeLabel) ?><?php endif; ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<template id="rcMemberTemplate">
    <div class="rc-member-box">
        <div class="d-flex align-items-center justify-content-between mb-2 pb-1.5 border-bottom">
            <strong class="small text-primary">Member #<span class="m-idx">1</span></strong>
            <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2 js-remove-member"><i class="bi bi-trash"></i> Remove</button>
        </div>
        <div class="row g-2.5">
            <div class="col-md-3">
                <label class="rc-label">Full Name <span class="rc-req">*</span></label>
                <input type="text" name="member_name[]" class="form-control form-control-sm" placeholder="Full Name" required>
            </div>
            <div class="col-md-3">
                <label class="rc-label">Father's Name <span class="rc-req">*</span></label>
                <input type="text" name="member_father[]" class="form-control form-control-sm" placeholder="Father's Name" required>
            </div>
            <div class="col-md-3">
                <label class="rc-label">Mother's Name</label>
                <input type="text" name="member_mother[]" class="form-control form-control-sm" value="Na" placeholder="Na">
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Relationship <span class="rc-req">*</span></label>
                <select name="member_relationship[]" class="form-select form-select-sm" required>
                    <?php foreach (RationCardController::RELATIONSHIPS as $rel): ?>
                        <option value="<?= e($rel) ?>"><?= e($rel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label class="rc-label">Gender <span class="rc-req">*</span></label>
                <select name="member_gender[]" class="form-select form-select-sm" required>
                    <?php foreach (RationCardController::GENDERS as $k => $lbl): ?>
                        <option value="<?= e($k) ?>" <?= $k === 'M' ? 'selected' : '' ?>><?= e($k) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="rc-label">DOB (DD/MM/YYYY) <span class="rc-req">*</span></label>
                <input type="text" name="member_dob[]" class="form-control form-control-sm font-monospace" placeholder="01/01/2010" maxlength="10" required>
            </div>
            <div class="col-6 col-md-2">
                <label class="rc-label">Marital Status</label>
                <select name="member_marital[]" class="form-select form-select-sm js-m-marital">
                    <?php foreach (RationCardController::MARITAL_STATUSES as $ms): ?>
                        <option value="<?= e($ms) ?>" <?= $ms === 'Unmarried' ? 'selected' : '' ?>><?= e($ms) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 m-spouse-wrap d-none">
                <label class="rc-label">Spouse Name <span class="rc-req">*</span></label>
                <input type="text" name="member_spouse[]" class="form-control form-control-sm m-spouse-input" placeholder="Spouse Name">
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Aadhaar Number <span class="rc-req">*</span></label>
                <input type="text" name="member_aadhaar[]" class="form-control form-control-sm font-monospace js-digits" data-max="12" maxlength="12" inputmode="numeric" placeholder="12-digit Aadhaar" required>
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Phone Number</label>
                <input type="text" name="member_mobile[]" class="form-control form-control-sm font-monospace js-digits m-mobile" data-max="10" maxlength="10" inputmode="numeric" placeholder="Same as HOF">
            </div>

            <div class="col-6 col-md-3">
                <label class="rc-label">Occupation</label>
                <select name="member_occupation[]" class="form-select form-select-sm">
                    <?php foreach (RationCardController::OCCUPATIONS as $occ): ?>
                        <option value="<?= e($occ) ?>" <?= $occ === 'LABOUR' ? 'selected' : '' ?>><?= e($occ) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Qualification</label>
                <select name="member_qualification[]" class="form-select form-select-sm">
                    <?php foreach (RationCardController::QUALIFICATIONS as $q): ?>
                        <option value="<?= e($q) ?>" <?= $q === '8th Pass' ? 'selected' : '' ?>><?= e($q) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Photo (Optional)</label>
                <input type="file" name="member_photo[]" class="form-control form-control-sm" accept=".jpg,.jpeg,.png">
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Aadhaar Doc (PDF/JPG)</label>
                <input type="file" name="member_aadhaar_doc[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
            </div>
            <div class="col-md-4">
                <label class="rc-label">Birth Certificate (Minor &lt;18)</label>
                <input type="file" name="member_birth_cert[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
            </div>
            <input type="hidden" name="member_income[]" value="">
        </div>
    </div>
</template>

<script>
(function () {
    const stepBtns = document.querySelectorAll('[data-rc-step]');
    const panes = document.querySelectorAll('[data-rc-pane]');

    function showStep(stepNum) {
        stepBtns.forEach(b => b.classList.toggle('active', b.getAttribute('data-rc-step') === String(stepNum)));
        panes.forEach(p => p.classList.toggle('d-none', p.getAttribute('data-rc-pane') !== String(stepNum)));
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    stepBtns.forEach(b => b.addEventListener('click', () => showStep(b.getAttribute('data-rc-step'))));
    document.querySelectorAll('.js-rc-next').forEach(b => {
        b.addEventListener('click', () => showStep(b.getAttribute('data-next')));
    });

    document.addEventListener('input', function (e) {
        if (e.target.classList && e.target.classList.contains('js-digits')) {
            const max = parseInt(e.target.getAttribute('data-max') || '12', 10);
            e.target.value = e.target.value.replace(/\D/g, '').slice(0, max);
        }
    });

    const bankSel = document.getElementById('rcBankAdd');
    const bankBox = document.getElementById('rcBankFields');
    if (bankSel && bankBox) {
        bankSel.addEventListener('change', () => bankBox.classList.toggle('d-none', bankSel.value !== 'Yes'));
    }

    const container = document.getElementById('rcMembersContainer');
    const tpl = document.getElementById('rcMemberTemplate');
    const hint = document.getElementById('rcNoMembersHint');
    const addBtn = document.getElementById('btnAddRcMember');

    function refreshMemberNumbers() {
        const boxes = container ? container.querySelectorAll('.rc-member-box') : [];
        boxes.forEach((box, idx) => {
            const el = box.querySelector('.m-idx');
            if (el) el.textContent = String(idx + 1);
        });
        if (hint) hint.classList.toggle('d-none', boxes.length > 0);
    }

    function syncMemberSpouse(box) {
        if (!box) return;
        const mSel = box.querySelector('.js-m-marital');
        const wrap = box.querySelector('.m-spouse-wrap');
        const inp = box.querySelector('.m-spouse-input');
        if (!mSel || !wrap || !inp) return;
        const isMarried = (mSel.value === 'Married');
        wrap.classList.toggle('d-none', !isMarried);
        inp.required = isMarried;
        if (!isMarried) {
            inp.value = '';
        } else if (!inp.value.trim()) {
            const rel = box.querySelector('select[name="member_relationship[]"]')?.value || '';
            if (rel === 'HUSBAND' || rel === 'WIFE') {
                const hofName = document.querySelector('input[name="hof_name"]')?.value?.trim() || '';
                if (hofName) inp.value = hofName;
            }
        }
    }

    if (addBtn && container && tpl) {
        addBtn.addEventListener('click', () => {
            const clone = tpl.content.cloneNode(true);
            const hofMob = document.getElementById('hof_mobile')?.value || '';
            const mMob = clone.querySelector('.m-mobile');
            if (mMob && hofMob) mMob.value = hofMob;
            container.appendChild(clone);
            const addedBox = container.lastElementChild;
            syncMemberSpouse(addedBox);
            refreshMemberNumbers();
        });

        container.addEventListener('change', (e) => {
            const box = e.target.closest('.rc-member-box');
            if (!box) return;
            if (e.target.name === 'member_relationship[]') {
                const rel = e.target.value;
                const mSel = box.querySelector('.js-m-marital');
                if ((rel === 'HUSBAND' || rel === 'WIFE') && mSel) {
                    mSel.value = 'Married';
                }
                syncMemberSpouse(box);
            } else if (e.target.classList.contains('js-m-marital')) {
                syncMemberSpouse(box);
            }
        });

        container.addEventListener('click', (e) => {
            const rm = e.target.closest('.js-remove-member');
            if (rm) {
                rm.closest('.rc-member-box')?.remove();
                refreshMemberNumbers();
            }
        });
    }

    // HOF Marital Status -> require Spouse Name when Married
    const hofMarital = document.querySelector('select[name="hof_marital_status"]');
    const hofSpouse = document.querySelector('input[name="hof_spouse_name"]');
    function syncHofSpouse() {
        if (!hofMarital || !hofSpouse) return;
        const isMarried = (hofMarital.value === 'Married');
        hofSpouse.required = isMarried;
        hofSpouse.placeholder = isMarried ? 'Required for Married' : 'Optional';
    }
    if (hofMarital && hofSpouse) {
        hofMarital.addEventListener('change', syncHofSpouse);
        syncHofSpouse();
    }

    const form = document.getElementById('rationCardForm');
    const errBox = document.getElementById('rcFormError');
    if (form) {
        form.addEventListener('submit', function (e) {
            form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
            if (errBox) {
                errBox.classList.add('d-none');
                errBox.textContent = '';
            }

            const fields = Array.from(form.querySelectorAll('input[required], select[required], textarea[required]'));
            for (const el of fields) {
                if (el.disabled) continue;
                const val = String(el.value || '').trim();
                let badMsg = '';

                if (!val) {
                    badMsg = 'Required field missing';
                } else if ((el.name === 'hof_aadhaar' || el.name === 'member_aadhaar[]') && val.replace(/\D/g, '').length !== 12) {
                    badMsg = '12-digit Aadhaar Number required';
                } else if (el.name === 'hof_mobile' && val.replace(/\D/g, '').length !== 10) {
                    badMsg = '10-digit Phone Number required';
                } else if (el.name === 'pincode' && val.replace(/\D/g, '').length !== 6) {
                    badMsg = '6-digit PIN Code required';
                }

                if (badMsg) {
                    e.preventDefault();
                    const pane = el.closest('[data-rc-pane]');
                    const stepNum = pane ? pane.getAttribute('data-rc-pane') : '1';
                    showStep(stepNum);
                    el.classList.add('is-invalid');
                    const lbl = el.closest('div')?.querySelector('label')?.textContent?.replace('*', '').trim() || el.name;
                    if (errBox) {
                        errBox.textContent = `Step ${stepNum}: "${lbl}" — ${badMsg}`;
                        errBox.classList.remove('d-none');
                    }
                    setTimeout(() => { el.focus(); el.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 80);
                    return;
                }
            }

            const btn = document.getElementById('rcSubmitBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Submitting...';
            }
        });
    }
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
