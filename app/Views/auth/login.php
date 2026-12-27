<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<!-- SuperShop24 Neon Cyber Login Page -->
<div class="ss24-auth-stage flex-grow-1 d-flex align-items-center justify-content-center py-5 px-3">
    <div class="w-100" style="max-width: 430px;">
        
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
                        <i class="bi bi-shield-lock-fill fs-2"></i>
                    </div>
                </div>
                <h1 class="h4 fw-bold text-dark mb-1">Portal Login</h1>
                <p class="text-muted small mb-0">Digital Seva &amp; Citizen Services Portal</p>
            </div>

            <!-- Login Form -->
            <form method="POST" action="/login" autocomplete="off" id="portalLoginForm">
                <?= csrf_field() ?>

                <!-- Identifier -->
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-secondary" for="login_identifier">
                        Mobile Number or Email
                    </label>
                    <input type="text" 
                           class="form-control form-control-lg fs-6 py-2 px-3 border rounded-3" 
                           id="login_identifier" 
                           name="identifier"
                           placeholder="Enter your mobile or email" 
                           required 
                           autofocus>
                </div>

                <!-- Password with Toggle -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold text-secondary mb-0" for="login_password">
                            Password
                        </label>
                        <a href="/forgot-password" class="small text-primary text-decoration-none fw-semibold">
                            Forgot Password?
                        </a>
                    </div>
                    <div class="position-relative">
                        <input type="password" 
                               class="form-control form-control-lg fs-6 py-2 px-3 pe-5 border rounded-3" 
                               id="login_password" 
                               name="password"
                               placeholder="••••••••" 
                               required>
                        <button class="btn btn-link position-absolute end-0 top-50 translate-middle-y text-secondary text-decoration-none pe-3" 
                                type="button" 
                                id="togglePasswordBtn" 
                                onclick="togglePasswordVisibility()" 
                                tabindex="-1">
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn ss24-neon-cta btn-lg w-100 fw-bold py-2 rounded-3 mb-3">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Sign In to SuperShop24
                </button>
            </form>

            <!-- Clean Footer Link -->
            <div class="text-center pt-2">
                <span class="text-muted small">Don't have an account?</span>
                <a href="/register" class="fw-semibold text-primary text-decoration-none small ms-1">
                    Register Here
                </a>
            </div>

        </div>
    </div>
</div>

<script>
function togglePasswordVisibility() {
    const pwd = document.getElementById('login_password');
    const icon = document.getElementById('togglePasswordIcon');
    if (!pwd) return;
    if (pwd.type === 'password') {
        pwd.type = 'text';
        icon.classList.replace('bi-eye', 'bi-eye-slash');
    } else {
        pwd.type = 'password';
        icon.classList.replace('bi-eye-slash', 'bi-eye');
    }
}
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
