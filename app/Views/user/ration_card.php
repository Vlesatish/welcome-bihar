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
.rc-shell {
    max-width: 1080px;
    margin: 0 auto;
    padding-bottom: 2rem;
}
.rc-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #1d4ed8 100%);
    color: #ffffff;
    border-radius: 16px;
    padding: 1rem 1.35rem;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.14);
    margin-bottom: 1.15rem;
}
.rc-hero-icon {
    width: 40px;
    height: 40px;
    border-radius: 11px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.22);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    color: #fde047;
    flex-shrink: 0;
}
.rc-sec-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    margin-bottom: 1rem;
    overflow: hidden;
}
.rc-sec-head {
    padding: 0.72rem 1.2rem;
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.rc-sec-head-left {
    display: flex;
    align-items: center;
    gap: 10px;
}
.rc-sec-num {
    width: 26px;
    height: 26px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
    flex-shrink: 0;
}
.rc-num-blue { background: linear-gradient(135deg, #2563eb, #1d4ed8); }
.rc-num-indigo { background: linear-gradient(135deg, #4f46e5, #4338ca); }
.rc-num-emerald { background: linear-gradient(135deg, #059669, #047857); }
.rc-num-amber { background: linear-gradient(135deg, #d97706, #b45309); }

.rc-sec-heading {
    font-size: 0.88rem;
    font-weight: 800;
    color: #0f172a;
    margin: 0;
    letter-spacing: -0.01em;
}
.rc-sec-body {
    padding: 1.15rem 1.2rem;
}
.rc-label {
    font-size: 0.77rem;
    font-weight: 600;
    color: #334155;
    margin-bottom: 0.32rem;
    display: block;
}
.rc-req { color: #ef4444; }
.rc-shell .form-control,
.rc-shell .form-select {
    height: 38px;
    font-size: 0.84rem;
    font-weight: 500;
    color: #0f172a;
    background-color: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 9px;
    padding: 0.42rem 0.75rem;
    transition: all 0.15s ease;
}
.rc-shell .form-control:focus,
.rc-shell .form-select:focus {
    background-color: #ffffff;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
}
.rc-shell .form-control.is-invalid,
.rc-shell .form-select.is-invalid {
    border-color: #dc2626;
    background-color: #fef2f2;
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.12);
}
.rc-upload-tile {
    border: 1.5px dashed #cbd5e1;
    border-radius: 12px;
    background: #f8fafc;
    padding: 0.85rem 0.95rem;
    transition: all 0.18s ease;
    height: 100%;
}
.rc-upload-tile:hover {
    border-color: #3b82f6;
    background: #eff6ff;
}
.rc-upload-tile.has-file {
    border-style: solid;
    border-color: #10b981;
    background: #ecfdf5;
}
.rc-upload-tile.has-error {
    border-style: solid;
    border-color: #dc2626;
    background: #fef2f2;
}
.rc-upload-tile input[type="file"] {
    height: auto;
    padding: 0.35rem 0.55rem;
    background: #ffffff;
    font-size: 0.78rem;
}
.rc-member-box {
    border: 1px solid #cbd5e1;
    border-left: 4px solid #059669;
    border-radius: 12px;
    background: #f8fafc;
    padding: 1rem 1.05rem;
    margin-bottom: 0.85rem;
}
.rc-member-box .form-control,
.rc-member-box .form-select {
    background-color: #ffffff;
}
.rc-submit-bar {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 0.95rem 1.2rem;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}
.rc-submit-btn {
    background: linear-gradient(135deg, #059669, #047857);
    border: 0;
    border-radius: 10px;
    padding: 0.65rem 1.85rem;
    font-size: 0.9rem;
    font-weight: 700;
    color: #ffffff;
    box-shadow: 0 6px 16px rgba(5, 150, 105, 0.28);
    transition: all 0.18s ease;
}
.rc-submit-btn:hover:not(:disabled) {
    background: linear-gradient(135deg, #047857, #065f46);
    transform: translateY(-1px);
    color: #ffffff;
}
.rc-submit-btn:disabled {
    opacity: 0.6;
}
</style>

<div class="rc-shell py-2">
    <!-- Top Banner -->
    <div class="rc-hero d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <span class="rc-hero-icon"><i class="bi bi-card-heading"></i></span>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="h6 fw-bold mb-0 text-white">Bina Otp New Ration Apply</h1>
                    <span class="badge rounded-pill" style="background:rgba(250,204,21,0.2);color:#fde047;border:1px solid rgba(250,204,21,0.4);font-size:0.68rem;">Smart PDS 2.0</span>
                    <?php if (!$isAdmin && $serviceFee > 0): ?>
                        <span class="badge bg-warning text-dark font-monospace">₹<?= e($feeLabel) ?></span>
                    <?php endif; ?>
                </div>
                <div style="font-size:0.75rem;color:rgba(255,255,255,0.78);margin-top:2px;">Bihar Food &amp; Consumer Protection Department</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if ($isAdmin): ?>
                <a href="/services/ration-card/extension" class="btn btn-sm btn-warning fw-bold rounded-3 px-3">
                    <i class="bi bi-puzzle-fill me-1"></i>Extension
                </a>
                <a href="/admin/settings#ration-card-settings" class="btn btn-sm btn-outline-light rounded-3" title="Settings">
                    <i class="bi bi-gear"></i>
                </a>
            <?php endif; ?>
            <a href="/services/ration-card/list" class="btn btn-sm btn-light fw-bold text-primary rounded-3 px-3">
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

        <form id="rationCardForm" method="POST" action="/services/ration-card/apply" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div id="rcFormError" class="alert alert-danger py-2 px-3 rounded-3 small fw-semibold d-none mb-3"></div>

            <!-- ==================== 1. HOF DETAILS ==================== -->
            <div class="rc-sec-card">
                <div class="rc-sec-head">
                    <div class="rc-sec-head-left">
                        <span class="rc-sec-num rc-num-blue">1</span>
                        <h2 class="rc-sec-heading">Head of Family (HOF) Details</h2>
                    </div>
                </div>
                <div class="rc-sec-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="rc-label">Head of Family Name <span class="rc-req">*</span></label>
                            <input type="text" name="hof_name" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Father's Name <span class="rc-req">*</span></label>
                            <input type="text" name="hof_father_name" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Mother's Name <span class="rc-req">*</span></label>
                            <input type="text" name="hof_mother_name" class="form-control" required>
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="rc-label">Gender <span class="rc-req">*</span></label>
                            <select name="hof_gender" class="form-select" required>
                                <option value="">Select</option>
                                <?php foreach (RationCardController::GENDERS as $k => $lbl): ?>
                                    <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">DOB (DD/MM/YYYY) <span class="rc-req">*</span></label>
                            <input type="text" name="hof_dob" class="form-control font-monospace js-dob" inputmode="numeric" maxlength="10" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Marital Status <span class="rc-req">*</span></label>
                            <select name="hof_marital_status" class="form-select" required>
                                <option value="">Select</option>
                                <?php foreach (RationCardController::MARITAL_STATUSES as $ms): ?>
                                    <option value="<?= e($ms) ?>"><?= e($ms) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Spouse Name <span id="hofSpouseReq" class="rc-req">*</span></label>
                            <input type="text" name="hof_spouse_name" class="form-control">
                        </div>

                        <div class="col-6 col-md-4">
                            <label class="rc-label">Aadhaar Number <span class="rc-req">*</span></label>
                            <input type="text" name="hof_aadhaar" class="form-control font-monospace js-digits" data-max="12" maxlength="12" inputmode="numeric" required>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="rc-label">Mobile Number (All Members) <span class="rc-req">*</span></label>
                            <input type="text" id="hof_mobile" name="hof_mobile" class="form-control font-monospace js-digits" data-max="10" maxlength="10" inputmode="numeric" required>
                        </div>
                        <div class="col-md-4">
                            <label class="rc-label">Family Type <span class="rc-req">*</span></label>
                            <select name="single_member_type" class="form-select" required>
                                <option value="">Select</option>
                                <option value="Non-single Member Family">Non-single Member Family</option>
                                <option value="Single member Family">Single member Family</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="rc-label">Occupation <span class="rc-req">*</span></label>
                            <select name="hof_occupation" class="form-select" required>
                                <option value="">Select</option>
                                <?php foreach (RationCardController::OCCUPATIONS as $occ): ?>
                                    <option value="<?= e($occ) ?>"><?= e($occ) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Qualification <span class="rc-req">*</span></label>
                            <select name="hof_qualification" class="form-select" required>
                                <option value="">Select</option>
                                <?php foreach (RationCardController::QUALIFICATIONS as $q): ?>
                                    <option value="<?= e($q) ?>"><?= e($q) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Annual Income (₹) <span class="rc-req">*</span></label>
                            <input type="number" name="hof_annual_income" class="form-control font-monospace" value="90000" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Income Certificate ID <span class="rc-req">*</span></label>
                            <input type="text" name="hof_income_cert_id" class="form-control font-monospace js-digits" inputmode="numeric" pattern="[0-9]+" data-max="30" maxlength="30" required>
                        </div>

                        <div class="col-md-6">
                            <label class="rc-label">Caste Category Type <span class="rc-req">*</span></label>
                            <select name="hof_caste_category" id="rcCasteCategory" class="form-select" required>
                                <option value="">Select</option>
                                <?php foreach (RationCardController::CASTE_CATEGORIES as $cc): ?>
                                    <option value="<?= e($cc) ?>"><?= e($cc) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6" id="rcCasteCertWrap">
                            <label class="rc-label">Caste Certificate Number <span class="rc-req">*</span></label>
                            <input type="text" name="hof_caste_cert_no" id="rcCasteCertInput" class="form-control font-monospace js-digits" inputmode="numeric" pattern="[0-9]+" data-max="30" maxlength="30" required>
                        </div>
                    </div>
                </div>
            </div>

            <input type="hidden" name="hof_email" value="">
            <input type="hidden" name="hof_pan_available" value="No">
            <input type="hidden" name="hof_pan_no" value="">
            <input type="hidden" name="hof_epic_no" value="">
            <input type="hidden" name="hof_nationality" value="Indian">
            <input type="hidden" name="hof_mgnrega" value="No">
            <input type="hidden" name="hof_critical_illness" value="No">
            <input type="hidden" name="hof_disability" value="No">

            <!-- ==================== 2. ADDRESS DETAILS ==================== -->
            <div class="rc-sec-card">
                <div class="rc-sec-head">
                    <div class="rc-sec-head-left">
                        <span class="rc-sec-num rc-num-indigo">2</span>
                        <h2 class="rc-sec-heading">Address Details</h2>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="same_as_present" id="same_as_present" value="1" checked>
                        <label class="form-check-label small fw-semibold text-secondary" for="same_as_present">
                            Same Permanent Address
                        </label>
                    </div>
                </div>
                <div class="rc-sec-body">
                    <div class="row g-3">
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Address Type <span class="rc-req">*</span></label>
                            <select name="address_type" class="form-select" required>
                                <option value="">Select</option>
                                <option value="Rural">Rural</option>
                                <option value="Urban">Urban</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">House No. / Bldg. <span class="rc-req">*</span></label>
                            <input type="text" name="house_no" class="form-control" value="0" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Street / Road / Lane <span class="rc-req">*</span></label>
                            <input type="text" name="street" class="form-control" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Area / Locality / Sector <span class="rc-req">*</span></label>
                            <input type="text" name="area" class="form-control" required>
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="rc-label">Landmark</label>
                            <input type="text" name="landmark" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Ward No.</label>
                            <input type="text" name="ward_no" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Post Office <span class="rc-req">*</span></label>
                            <input type="text" name="post_office" class="form-control" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">PIN Code <span class="rc-req">*</span></label>
                            <input type="text" name="pincode" class="form-control font-monospace js-digits" data-max="6" maxlength="6" inputmode="numeric" required>
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="rc-label">District <span class="rc-req">*</span></label>
                            <select name="district" id="rcDistrict" class="form-select" required>
                                <option value="">Select</option>
                                <?php foreach (RationCardController::BIHAR_DISTRICTS as $d): ?>
                                    <option value="<?= e($d) ?>"><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Block / Sub-district <span class="rc-req">*</span></label>
                            <select name="sub_district" id="rcBlock" class="form-select" required disabled>
                                <option value="">Select District first</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Village / Town / City <span class="rc-req">*</span></label>
                            <select name="village" id="rcVillage" class="form-select" required disabled>
                                <option value="">Select Block first</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="rc-label">Gram Panchayat</label>
                            <input type="text" name="gram_panchayat" class="form-control">
                        </div>
                    </div>
                </div>
            </div>
            <input type="hidden" name="state" value="Bihar">

            <!-- ==================== 3. FAMILY MEMBERS ==================== -->
            <div class="rc-sec-card">
                <div class="rc-sec-head">
                    <div class="rc-sec-head-left">
                        <span class="rc-sec-num rc-num-emerald">3</span>
                        <h2 class="rc-sec-heading">Family Members <span class="text-muted fw-normal small">(Other than HOF)</span></h2>
                    </div>
                    <button type="button" id="btnAddRcMember" class="btn btn-sm btn-primary fw-bold rounded-3 px-3">
                        <i class="bi bi-person-plus-fill me-1"></i>Add Member
                    </button>
                </div>
                <div class="rc-sec-body">
                    <div id="rcMembersContainer"></div>
                    <div id="rcNoMembersHint" class="text-center py-3 border border-dashed rounded-3 bg-light text-secondary small">
                        <i class="bi bi-people me-1 text-primary"></i>Click <strong>Add Member</strong> to add family members
                    </div>
                </div>
            </div>

            <!-- ==================== 4. FAMILY PHOTO & MERGED DOCUMENTS ==================== -->
            <div class="rc-sec-card">
                <div class="rc-sec-head">
                    <div class="rc-sec-head-left">
                        <span class="rc-sec-num rc-num-amber">4</span>
                        <h2 class="rc-sec-heading">Family Photo &amp; All Merged Documents</h2>
                    </div>
                </div>
                <div class="rc-sec-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="rc-upload-tile">
                                <label class="rc-label d-flex align-items-center gap-1">
                                    <i class="bi bi-image text-primary"></i>
                                    <span>Family / Group Photo (JPG/PNG · Max 5 MB) <span class="rc-req">*</span></span>
                                </label>
                                <input type="file" name="family_photo_doc" class="form-control js-rc-file" accept=".jpg,.jpeg,.png" data-max-mb="5" required>
                                <div class="text-muted mt-1" style="font-size:0.72rem;">HOF, All Members &amp; Family Photo me yahi photo upload hoga</div>
                                <div class="js-file-msg d-none mt-2"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="rc-upload-tile">
                                <label class="rc-label d-flex align-items-center gap-1">
                                    <i class="bi bi-file-earmark-pdf text-danger"></i>
                                    <span>All Merged Documents (PDF/JPG/PNG · Max 2 MB) <span class="rc-req">*</span></span>
                                </label>
                                <input type="file" name="merged_docs_file" class="form-control js-rc-file" accept=".pdf,.jpg,.jpeg,.png" data-max-mb="2" required>
                                <div class="text-muted mt-1" style="font-size:0.72rem;">All Family Aadhaar + Caste + Awasiya + Income ek PDF me merge karein (Size <strong>2 MB se kam</strong> rakhein)</div>
                                <div class="js-file-msg d-none mt-2"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <input type="hidden" name="fps_1" value="">
            <input type="hidden" name="gas_status" value="No">
            <input type="hidden" name="bank_add" value="No">
            <input type="hidden" name="nominee_add" value="No">
            <input type="hidden" name="nfsa_four_wheeler" value="No">
            <input type="hidden" name="nfsa_ac_tv" value="No">
            <input type="hidden" name="nfsa_plot_100" value="No">
            <input type="hidden" name="nfsa_kutcha_room" value="No">

            <!-- Submit Footer -->
            <div class="rc-submit-bar">
                <div class="small text-secondary d-flex align-items-center gap-2">
                    <i class="bi bi-shield-check text-success fs-5"></i>
                    <span>All mandatory (<span class="rc-req fw-bold">*</span>) fields checked before submission</span>
                </div>
                <button type="submit" id="rcSubmitBtn" class="rc-submit-btn" <?= !$hasEnoughBalance ? 'disabled' : '' ?>>
                    <i class="bi bi-check-circle-fill me-1"></i>
                    Submit Application<?php if (!$isAdmin && $serviceFee > 0): ?> · ₹<?= e($feeLabel) ?><?php endif; ?>
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<template id="rcMemberTemplate">
    <div class="rc-member-box">
        <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom">
            <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 fw-bold">
                <i class="bi bi-person-fill me-1"></i>Member #<span class="m-idx">1</span>
            </span>
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 rounded-3 js-remove-member">
                <i class="bi bi-trash me-1"></i>Remove
            </button>
        </div>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="rc-label">Full Name <span class="rc-req">*</span></label>
                <input type="text" name="member_name[]" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="rc-label">Father's Name <span class="rc-req">*</span></label>
                <input type="text" name="member_father[]" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="rc-label">Mother's Name <span class="rc-req">*</span></label>
                <input type="text" name="member_mother[]" class="form-control" required>
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Relationship <span class="rc-req">*</span></label>
                <select name="member_relationship[]" class="form-select" required>
                    <option value="">Select</option>
                    <?php foreach (RationCardController::RELATIONSHIPS as $rel): ?>
                        <option value="<?= e($rel) ?>"><?= e($rel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label class="rc-label">Gender <span class="rc-req">*</span></label>
                <select name="member_gender[]" class="form-select" required>
                    <option value="">Select</option>
                    <?php foreach (RationCardController::GENDERS as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($k) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="rc-label">DOB (DD/MM/YYYY) <span class="rc-req">*</span></label>
                <input type="text" name="member_dob[]" class="form-control font-monospace js-dob" inputmode="numeric" maxlength="10" required>
            </div>
            <div class="col-6 col-md-2">
                <label class="rc-label">Marital Status <span class="rc-req">*</span></label>
                <select name="member_marital[]" class="form-select js-m-marital" required>
                    <option value="">Select</option>
                    <?php foreach (RationCardController::MARITAL_STATUSES as $ms): ?>
                        <option value="<?= e($ms) ?>"><?= e($ms) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 m-spouse-wrap d-none">
                <label class="rc-label">Spouse Name <span class="rc-req">*</span></label>
                <input type="text" name="member_spouse[]" class="form-control m-spouse-input">
            </div>
            <div class="col-6 col-md-3">
                <label class="rc-label">Aadhaar Number <span class="rc-req">*</span></label>
                <input type="text" name="member_aadhaar[]" class="form-control font-monospace js-digits" data-max="12" maxlength="12" inputmode="numeric" required>
            </div>

            <div class="col-6 col-md-6">
                <label class="rc-label">Occupation</label>
                <select name="member_occupation[]" class="form-select">
                    <option value="">Select</option>
                    <?php foreach (RationCardController::OCCUPATIONS as $occ): ?>
                        <option value="<?= e($occ) ?>"><?= e($occ) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-6">
                <label class="rc-label">Qualification</label>
                <select name="member_qualification[]" class="form-select">
                    <option value="">Select</option>
                    <?php foreach (RationCardController::QUALIFICATIONS as $q): ?>
                        <option value="<?= e($q) ?>"><?= e($q) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <input type="hidden" name="member_income[]" value="">
        </div>
    </div>
</template>

<script>
(function () {
    document.addEventListener('input', function (e) {
        if (!e.target || !e.target.classList) return;
        if (e.target.classList.contains('js-digits')) {
            const max = parseInt(e.target.getAttribute('data-max') || '12', 10);
            e.target.value = e.target.value.replace(/\D/g, '').slice(0, max);
        } else if (e.target.classList.contains('js-dob')) {
            const digits = e.target.value.replace(/\D/g, '').slice(0, 8);
            let out = digits;
            if (digits.length > 4) {
                out = digits.slice(0, 2) + '/' + digits.slice(2, 4) + '/' + digits.slice(4);
            } else if (digits.length > 2) {
                out = digits.slice(0, 2) + '/' + digits.slice(2);
            }
            e.target.value = out;
        }
    });

    // Validate file size (< 2 MB for Merged PDF/Docs, < 5 MB for Photo) and update upload tile feedback
    document.addEventListener('change', function (e) {
        if (!e.target || !e.target.classList || !e.target.classList.contains('js-rc-file')) return;
        const inp = e.target;
        const tile = inp.closest('.rc-upload-tile');
        const msgBox = tile ? tile.querySelector('.js-file-msg') : null;
        const maxMb = parseFloat(inp.getAttribute('data-max-mb') || '2');
        const file = inp.files && inp.files[0] ? inp.files[0] : null;

        if (!file) {
            if (tile) tile.classList.remove('has-file', 'has-error');
            if (msgBox) {
                msgBox.className = 'js-file-msg d-none mt-2';
                msgBox.textContent = '';
            }
            return;
        }

        const sizeMb = file.size / (1024 * 1024);
        if (maxMb > 0 && file.size > maxMb * 1024 * 1024) {
            inp.value = '';
            if (tile) {
                tile.classList.remove('has-file');
                tile.classList.add('has-error');
            }
            const warnText = '⚠️ File size ' + sizeMb.toFixed(2) + ' MB hai! Kripya PDF/File ka size ' + maxMb + ' MB se kam karke dubara upload karein.';
            if (msgBox) {
                msgBox.className = 'js-file-msg alert alert-warning border-warning py-1.5 px-2.5 mt-2 mb-0 small fw-semibold text-danger';
                msgBox.textContent = warnText;
            }
            alert('⚠️ Warning: File size ' + sizeMb.toFixed(2) + ' MB hai!\n\nKripya size ' + maxMb + ' MB se kam karke upload karein.');
            return;
        }

        if (tile) {
            tile.classList.remove('has-error');
            tile.classList.add('has-file');
        }
        if (msgBox) {
            msgBox.className = 'js-file-msg mt-2 small fw-semibold text-success';
            msgBox.textContent = '✓ ' + file.name + ' (' + sizeMb.toFixed(2) + ' MB / ' + maxMb + ' MB OK)';
        }
    });

    // Cascading Bihar District -> Block -> Village dropdowns (38 Districts, 534 Blocks, 42,645 Villages)
    const distSel = document.getElementById('rcDistrict');
    const blockSel = document.getElementById('rcBlock');
    const villageSel = document.getElementById('rcVillage');
    let biharLocations = null;

    function fillSelectOptions(sel, items, placeholderText) {
        if (!sel) return;
        sel.innerHTML = '';
        const defOpt = document.createElement('option');
        defOpt.value = '';
        defOpt.textContent = placeholderText;
        sel.appendChild(defOpt);
        if (!Array.isArray(items) || !items.length) {
            sel.disabled = true;
            return;
        }
        const frag = document.createDocumentFragment();
        for (let i = 0; i < items.length; i++) {
            const opt = document.createElement('option');
            opt.value = items[i];
            opt.textContent = items[i];
            frag.appendChild(opt);
        }
        sel.appendChild(frag);
        sel.disabled = false;
    }

    function updateBlocksForDistrict() {
        if (!distSel || !blockSel || !villageSel) return;
        const d = distSel.value;
        fillSelectOptions(villageSel, [], 'Select Block first');
        if (!d) {
            fillSelectOptions(blockSel, [], 'Select District first');
            return;
        }
        if (!biharLocations) {
            fillSelectOptions(blockSel, [], 'Loading blocks...');
            return;
        }
        const blocksObj = biharLocations[d] || {};
        const blocks = Object.keys(blocksObj);
        fillSelectOptions(blockSel, blocks, blocks.length ? 'Select Block' : 'No blocks found');
    }

    function updateVillagesForBlock() {
        if (!distSel || !blockSel || !villageSel) return;
        const d = distSel.value;
        const b = blockSel.value;
        if (!d || !b || !biharLocations) {
            fillSelectOptions(villageSel, [], 'Select Block first');
            return;
        }
        const villages = (biharLocations[d] && biharLocations[d][b]) ? biharLocations[d][b] : [];
        fillSelectOptions(villageSel, villages, villages.length ? 'Select Village' : 'No villages found');
    }

    if (distSel && blockSel && villageSel) {
        distSel.addEventListener('change', updateBlocksForDistrict);
        blockSel.addEventListener('change', updateVillagesForBlock);

        fetch('/assets/data/bihar_locations.json')
            .then(r => r.ok ? r.json() : null)
            .then(data => {
                if (!data || typeof data !== 'object') return;
                biharLocations = data;
                const currentDist = distSel.value;
                const distKeys = Object.keys(data);
                if (distKeys.length) {
                    fillSelectOptions(distSel, distKeys, 'Select');
                    if (currentDist && data[currentDist]) {
                        distSel.value = currentDist;
                        updateBlocksForDistrict();
                    }
                }
            })
            .catch(() => {});
    }

    // Caste Category -> Hide & disable Caste Cert No for General (सामान्य)
    const casteSel = document.getElementById('rcCasteCategory');
    const casteCertWrap = document.getElementById('rcCasteCertWrap');
    const casteCertInput = document.getElementById('rcCasteCertInput');

    function isGeneralCaste(val) {
        const v = String(val || '').trim();
        return v.startsWith('4-') || v.startsWith('6-') || v.includes('सामान्य') || v.toLowerCase().includes('general');
    }

    function syncCasteFields() {
        if (!casteSel) return;
        const isGen = isGeneralCaste(casteSel.value);
        if (casteCertWrap) casteCertWrap.classList.toggle('d-none', isGen);
        if (casteCertInput) {
            casteCertInput.disabled = isGen;
            casteCertInput.required = !isGen;
            if (isGen) casteCertInput.value = '';
        }
    }
    if (casteSel) {
        casteSel.addEventListener('change', syncCasteFields);
        syncCasteFields();
    }

    // Family Members dynamic rows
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
    const hofSpouseReq = document.getElementById('hofSpouseReq');
    function syncHofSpouse() {
        if (!hofMarital || !hofSpouse) return;
        const isMarried = (hofMarital.value === 'Married');
        hofSpouse.required = isMarried;
        if (hofSpouseReq) hofSpouseReq.classList.toggle('d-none', !isMarried);
    }
    if (hofMarital && hofSpouse) {
        hofMarital.addEventListener('change', syncHofSpouse);
        syncHofSpouse();
    }

    // Clean submit validation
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
                let badMsg = '';

                if (el.type === 'file') {
                    if (!el.files || el.files.length === 0) {
                        badMsg = 'Please upload file';
                    } else {
                        const maxMb = parseFloat(el.getAttribute('data-max-mb') || '0');
                        const f = el.files[0];
                        if (maxMb > 0 && f && f.size > maxMb * 1024 * 1024) {
                            badMsg = 'File size ' + (f.size / (1024 * 1024)).toFixed(2) + ' MB hai — kripya ' + maxMb + ' MB se kam karein';
                        }
                    }
                } else {
                    const val = String(el.value || '').trim();
                    if (!val) {
                        badMsg = 'Required field missing';
                    } else if ((el.name === 'hof_aadhaar' || el.name === 'member_aadhaar[]') && val.replace(/\D/g, '').length !== 12) {
                        badMsg = '12-digit Aadhaar Number required';
                    } else if (el.name === 'hof_mobile' && val.replace(/\D/g, '').length !== 10) {
                        badMsg = '10-digit Mobile Number required';
                    } else if (el.name === 'pincode' && val.replace(/\D/g, '').length !== 6) {
                        badMsg = '6-digit PIN Code required';
                    } else if ((el.name === 'hof_income_cert_id' || el.name === 'hof_caste_cert_no') && !/^\d+$/.test(val)) {
                        badMsg = 'Only number digits (0-9) allowed';
                    } else if (el.classList.contains('js-dob') && !/^\d{2}\/\d{2}\/\d{4}$/.test(val)) {
                        badMsg = 'Valid DD/MM/YYYY date required';
                    }
                }

                if (badMsg) {
                    e.preventDefault();
                    el.classList.add('is-invalid');
                    const lbl = el.closest('div')?.querySelector('label')?.textContent?.replace('*', '').trim() || el.name;
                    if (errBox) {
                        errBox.textContent = `"${lbl}" — ${badMsg}`;
                        errBox.classList.remove('d-none');
                    }
                    el.focus();
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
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
