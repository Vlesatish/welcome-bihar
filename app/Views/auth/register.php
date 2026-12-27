<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<!-- SuperShop24 Neon Cyber Register Page -->
<div class="ss24-auth-stage flex-grow-1 d-flex align-items-center justify-content-center py-5 px-3">
    <div class="w-100" style="max-width: 560px;">
        
        <!-- Neon Frosted Auth Card -->
        <div class="card ss24-auth-card border-0 p-4 p-sm-5">
            
            <!-- Brand Header -->
            <div class="text-center mb-4 pb-1">
                <div class="ss24-auth-brand-chip mb-3">
                    <i class="bi bi-lightning-charge-fill text-info"></i>
                    <span>SuperShop<span class="ss24-accent-24">24</span></span>
                </div>
                <div class="d-block">
                    <div class="ss24-auth-icon-ring mb-3">
                        <i class="bi bi-person-plus-fill fs-2"></i>
                    </div>
                </div>
                <h1 class="h4 fw-bold text-dark mb-1"><?= e(__('register', 'Register Here')) ?></h1>
                <p class="text-muted small mb-0">Create your SuperShop24 CSC / Cyber Cafe Account</p>
            </div>

            <!-- Registration Form -->
            <form method="POST" action="/register" autocomplete="off">
                <?= csrf_field() ?>
                <?php $refCode = trim((string)($_GET['ref'] ?? '')); ?>
                <?php if ($refCode !== ''): ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary" for="ref">Distributor Code</label>
                        <input class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3 bg-light" id="ref" name="ref" maxlength="12" value="<?= htmlspecialchars($refCode, ENT_QUOTES) ?>" readonly>
                    </div>
                <?php endif; ?>

                <div class="row g-3">
                    <!-- Operator Name -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">
                            Operator Full Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="name" class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3" placeholder="e.g. Ramesh Kumar" required>
                    </div>

                    <!-- Mobile -->
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">
                            Mobile Number <span class="text-danger">*</span>
                        </label>
                        <input type="tel" name="mobile" class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3" pattern="^[6-9][0-9]{9}$" placeholder="10-digit mobile" required>
                    </div>

                    <!-- Email -->
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">
                            Email Address <span class="text-danger">*</span>
                        </label>
                        <input type="email" name="email" class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3" placeholder="operator@gmail.com" autocomplete="off" required>
                    </div>

                    <!-- Center Name -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">
                            Center / Kiosk Name
                        </label>
                        <input type="text" name="center_name" class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3" placeholder="e.g. Maa Sharda Digital Seva Kendra">
                    </div>

                    <!-- State Selection -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">
                            State <span class="text-danger">*</span>
                        </label>
                        <select name="profile_state" id="register_state" class="form-select form-select-lg fs-6 py-2 px-3 border rounded-3" required>
                            <option value="">-- Select State --</option>
                            <?php foreach (($states ?? \App\Config\Config::indianStates()) as $stName): ?>
                                <option value="<?= e($stName) ?>"><?= e($stName) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Operating District (Bihar Only) -->
                    <div class="col-md-6 d-none" id="register_district_wrap">
                        <label class="form-label small fw-semibold text-secondary">
                            Center District <span class="text-danger">*</span>
                        </label>
                        <select name="district_id" id="register_district_id" class="form-select form-select-lg fs-6 py-2 px-3 border rounded-3">
                            <option value="">-- <?= e(__('select_district')) ?> --</option>
                            <?php foreach ($districts as $d): ?>
                                <option value="<?= $d['id'] ?>">
                                    <?= e($d['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Operating Block (Bihar Only) -->
                    <div class="col-md-6 d-none" id="register_block_wrap">
                        <label class="form-label small fw-semibold text-secondary">
                            Center Block <span class="text-danger">*</span>
                        </label>
                        <select name="block_id" id="register_block_id" class="form-select form-select-lg fs-6 py-2 px-3 border rounded-3" disabled>
                            <option value="">-- Select Block --</option>
                        </select>
                    </div>

                    <!-- Center Address -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">
                            Center / Shop Address
                        </label>
                        <input type="text" name="center_address" class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3" placeholder="Shop / Office address, Market, Pincode">
                    </div>


                    <!-- Password -->
                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">
                            Account Password <span class="text-danger">*</span>
                        </label>
                        <input type="password" name="password" minlength="6" class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3" placeholder="Minimum 6 characters" autocomplete="new-password" required>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="mt-4 mb-3">
                    <button type="submit" class="btn ss24-neon-cta btn-lg w-100 fw-bold py-2 rounded-3">
                        <i class="bi bi-rocket-takeoff-fill me-1"></i> Create SuperShop24 Account
                    </button>
                </div>
            </form>

            <!-- Clean Footer Link -->
            <div class="text-center pt-2">
                <span class="text-muted small">Already have an account?</span>
                <a href="/login" class="fw-semibold text-primary text-decoration-none small ms-1">
                    Sign In
                </a>
            </div>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const stateSelect = document.getElementById('register_state');
    const distWrap = document.getElementById('register_district_wrap');
    const blkWrap = document.getElementById('register_block_wrap');
    const distSelect = document.getElementById('register_district_id');
    const blkSelect = document.getElementById('register_block_id');

    function toggleBiharFields() {
        const isBihar = stateSelect && stateSelect.value === 'Bihar';
        if (distWrap) distWrap.classList.toggle('d-none', !isBihar);
        if (blkWrap) blkWrap.classList.toggle('d-none', !isBihar);
        if (distSelect) {
            distSelect.required = isBihar;
            distSelect.disabled = !isBihar;
            if (!isBihar) distSelect.value = '';
        }
        if (blkSelect) {
            blkSelect.required = isBihar;
            if (!isBihar) {
                blkSelect.innerHTML = '<option value="">-- Select Block --</option>';
                blkSelect.disabled = true;
            } else if (!distSelect || !distSelect.value) {
                blkSelect.disabled = true;
            }
        }
    }

    function loadBlocks(distId) {
        if (!blkSelect) return;
        blkSelect.innerHTML = '<option value="">-- Select Block --</option>';
        if (!distId) {
            blkSelect.disabled = true;
            return;
        }

        blkSelect.disabled = true;
        blkSelect.innerHTML = '<option value="">Loading blocks...</option>';

        fetch('/api/blocks?district_id=' + encodeURIComponent(distId))
            .then(res => {
                if (!res.ok) throw new Error('Failed to load blocks');
                return res.json();
            })
            .then(blocks => {
                blkSelect.innerHTML = '<option value="">-- Select Block --</option>';
                if (Array.isArray(blocks) && blocks.length > 0) {
                    blocks.forEach(b => {
                        const opt = document.createElement('option');
                        opt.value = b.id;
                        opt.textContent = b.name + (b.name_hi ? ' (' + b.name_hi + ')' : '');
                        blkSelect.appendChild(opt);
                    });
                    blkSelect.disabled = false;
                } else {
                    blkSelect.innerHTML = '<option value="">-- No Blocks Found --</option>';
                    blkSelect.disabled = false;
                }
            })
            .catch(err => {
                console.error('Error fetching blocks:', err);
                blkSelect.innerHTML = '<option value="">-- Select Block --</option>';
                blkSelect.disabled = false;
            });
    }

    if (stateSelect) {
        stateSelect.addEventListener('change', toggleBiharFields);
        toggleBiharFields();
    }

    if (distSelect && blkSelect) {
        distSelect.addEventListener('change', function () {
            loadBlocks(this.value);
        });

        if (stateSelect && stateSelect.value === 'Bihar' && distSelect.value) {
            loadBlocks(distSelect.value);
        }
    }
});
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
