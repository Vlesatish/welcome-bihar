<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<div class="ss24-auth-stage flex-grow-1 d-flex align-items-center justify-content-center py-5 px-3">
    <div class="w-100" style="max-width: 450px;">
        <div class="card ss24-auth-card border-0 p-4 p-sm-5">
            <div class="text-center mb-4 pb-1">
                <div class="ss24-auth-brand-chip mb-3">
                    <i class="bi bi-lightning-charge-fill text-info"></i>
                    <span>SuperShop<span class="ss24-accent-24">24</span></span>
                </div>
                <div class="d-block">
                    <div class="ss24-auth-icon-ring mb-3">
                        <i class="bi bi-key-fill fs-2"></i>
                    </div>
                </div>
                <h1 class="h4 fw-bold text-dark mb-1">Forgot Password</h1>
                <p class="text-muted small mb-0">
                    <?= ($step ?? 'request') === 'verify'
                        ? 'WhatsApp OTP verify karke naya password set karein'
                        : 'WhatsApp OTP se apna password recover karein' ?>
                </p>
            </div>

            <?php if (($step ?? 'request') === 'verify'): ?>
                <div class="alert alert-success py-2 px-3 small mb-3">
                    <i class="bi bi-whatsapp me-1"></i>
                    OTP bheja gaya: <strong class="font-monospace"><?= e($maskedMobile ?: 'Registered Mobile') ?></strong>
                </div>

                <form method="POST" action="/forgot-password/reset" autocomplete="off">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary" for="fp_otp">6-Digit WhatsApp OTP</label>
                        <input type="text" inputmode="numeric" maxlength="6" pattern="\d{6}"
                               class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3 font-monospace"
                               id="fp_otp" name="otp" placeholder="Enter 6-digit OTP" required autofocus>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary" for="fp_new_pass">New Password (Min 6 chars)</label>
                        <input type="password" minlength="6"
                               class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3"
                               id="fp_new_pass" name="new_password" placeholder="••••••••" required>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-semibold text-secondary" for="fp_confirm_pass">Confirm Password</label>
                        <input type="password" minlength="6"
                               class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3"
                               id="fp_confirm_pass" name="confirm_password" placeholder="••••••••" required>
                    </div>

                    <button type="submit" class="btn ss24-neon-cta btn-lg w-100 fw-bold py-2 rounded-3 mb-3">
                        Verify OTP &amp; Reset Password
                    </button>
                </form>

                <div class="text-center pt-1">
                    <a href="/forgot-password?restart=1" class="small text-secondary text-decoration-none">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Dubara OTP bhejein / Number badlein
                    </a>
                </div>
            <?php else: ?>
                <?php if (empty($waAvailable)): ?>
                    <div class="alert alert-warning border-warning-subtle small mb-3">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        WhatsApp OTP abhi portal settings me active/configured nahi hai. Kripya <strong>Admin</strong> se sampark karein — Admin <code>Users &amp; Operators</code> panel se 1 click me aapka password reset kar sakte hain.
                    </div>
                <?php endif; ?>

                <form method="POST" action="/forgot-password/send" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold text-secondary" for="fp_identifier">
                            Registered Mobile Number or Email
                        </label>
                        <input type="text"
                               class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3"
                               id="fp_identifier" name="identifier"
                               placeholder="Enter 10-digit mobile or email" required autofocus>
                    </div>

                    <button type="submit" class="btn ss24-neon-cta btn-lg w-100 fw-bold py-2 rounded-3 mb-3"
                            <?= empty($waAvailable) ? 'disabled' : '' ?>>
                        <i class="bi bi-whatsapp me-1"></i> Send WhatsApp OTP
                    </button>
                </form>
            <?php endif; ?>

            <div class="text-center pt-2 border-top mt-2">
                <a href="/login" class="fw-semibold text-primary text-decoration-none small">
                    <i class="bi bi-arrow-left me-1"></i>Back to Login
                </a>
            </div>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
