<?php require dirname(__DIR__) . '/layouts/header.php'; ?>

<!-- Page Header -->
<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2 pb-2 border-bottom">
    <h1 class="h4 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
        <i class="bi bi-gear text-primary"></i>
        <span>Settings</span>
    </h1>
</div>

<form method="POST" action="/admin/settings">
    <?= csrf_field() ?>

    <div class="row g-3">
        <!-- 1. MAIN PAYMENT SETTINGS CARD -->
        <div class="col-12">
            <div class="card shadow-sm border rounded-3 bg-white" style="border: 1px solid #e2e8f0;">
                <div class="card-header bg-white py-3 px-3.5 border-bottom d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-qr-code-scan text-primary"></i>
                        <h2 class="h6 fw-bold mb-0 text-dark">UPI QR Gateway Settings</h2>
                    </div>
                    <?php if (!empty($settings['allapi_token'])): ?>
                        <span class="badge bg-success-subtle text-success border border-success fw-bold px-2.5 py-1" style="font-size: 0.72rem;">
                            <i class="bi bi-shield-check me-1"></i>Token Configured
                        </span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning fw-bold px-2.5 py-1" style="font-size: 0.72rem;">
                            <i class="bi bi-exclamation-triangle me-1"></i>Token Not Set
                        </span>
                    <?php endif; ?>
                </div>

                <div class="card-body p-4">
                    <div class="row g-3">
                        <!-- Automatic UPI Toggle -->
                        <div class="col-12">
                            <div class="form-check form-switch p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between">
                                <div>
                                    <label class="form-check-label fw-bold text-dark d-block" for="gateway_auto_upi">
                                        Automatic UPI Gateway
                                    </label>
                                    <span class="text-muted small">Enable automated UPI dynamic QR generation and real-time wallet recharge for retailers.</span>
                                </div>
                                <input class="form-check-input ms-3" type="checkbox" role="switch" name="gateway_auto_upi" id="gateway_auto_upi" value="1"
                                       <?= ((int)($settings['gateway_auto_upi'] ?? 1) === 1) ? 'checked' : '' ?> style="width: 2.5em; height: 1.25em; cursor: pointer;">
                            </div>
                        </div>

                        <!-- Gateway Mode (LIVE vs SANDBOX) -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">
                                Gateway Integration Mode <span class="text-danger">*</span>
                                <?php if (($settings['allapi_mode'] ?? 'LIVE') === 'LIVE'): ?>
                                    <span class="badge bg-success ms-1" style="font-size: 0.65rem;"><i class="bi bi-broadcast me-1"></i>LIVE (Real Payments)</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark ms-1" style="font-size: 0.65rem;"><i class="bi bi-cone-striped me-1"></i>SANDBOX (Simulation)</span>
                                <?php endif; ?>
                            </label>
                            <select name="allapi_mode" class="form-select form-select-sm fw-bold">
                                <option value="LIVE" <?= ($settings['allapi_mode'] ?? 'LIVE') === 'LIVE' ? 'selected' : '' ?>>LIVE (Production - Real allapi.in UPI QR & Payments)</option>
                                <option value="SANDBOX" <?= ($settings['allapi_mode'] ?? '') === 'SANDBOX' ? 'selected' : '' ?>>SANDBOX (Offline Simulation Only)</option>
                            </select>
                            <div class="form-text small" style="font-size: 0.7rem;">Set to LIVE for real merchant collections. Set to SANDBOX only for offline demo testing.</div>
                        </div>

                        <!-- Merchant Name -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">Merchant Name <span class="text-danger">*</span></label>
                            <input type="text" name="gateway_merchant_name" class="form-control form-control-sm" value="<?= e($settings['gateway_merchant_name'] ?? '') ?>" placeholder="Enter Merchant Display Name" required>
                            <div class="form-text small" style="font-size: 0.7rem;">Display name shown to retailers on the UPI payment screen.</div>
                        </div>

                        <!-- UPI ID -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">UPI ID (VPA) <span class="text-danger">*</span></label>
                            <input type="text" name="gateway_upi_id" class="form-control form-control-sm font-monospace" value="<?= e($settings['gateway_upi_id'] ?? '') ?>" placeholder="e.g. merchant@okhdfcbank" required>
                            <div class="form-text small" style="font-size: 0.7rem;">Official merchant UPI virtual payment address connected with provider.</div>
                        </div>

                        <!-- API Token (SECURE: Not rendered in value attribute!) -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">
                                API Token
                                <?php if (!empty($settings['allapi_token'])): ?>
                                    <span class="badge bg-success-subtle text-success border border-success ms-1" style="font-size: 0.65rem;">Active</span>
                                <?php endif; ?>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-key-fill"></i></span>
                                <input type="password" name="allapi_token" class="form-control form-control-sm font-monospace" value="" placeholder="<?= !empty($settings['allapi_token']) ? '•••••••••••••••••••••••••••••••• (Leave blank to keep existing token)' : 'Enter API token...' ?>" autocomplete="new-password">
                            </div>
                            <div class="form-text small" style="font-size: 0.7rem;">
                                Security: Token is never exposed in HTML source. Submitting blank preserves the current token.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. ADVANCED PROVIDER SECTION (Collapsible) -->
        <div class="col-12">
            <div class="card shadow-sm border rounded-3 bg-white" style="border: 1px solid #e2e8f0;">
                <div class="card-header bg-light py-2.5 px-3.5 d-flex align-items-center justify-content-between" style="cursor: pointer;" data-bs-toggle="collapse" data-bs-target="#collapseAdvanced" aria-expanded="false">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-sliders2 text-muted"></i>
                        <span class="small fw-bold text-dark">Advanced Provider Endpoints & Callbacks</span>
                    </div>
                    <i class="bi bi-chevron-down text-muted small"></i>
                </div>

                <div class="collapse" id="collapseAdvanced">
                    <div class="card-body p-4">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label small fw-bold text-dark mb-1">Provider Base URL</label>
                                <input type="url" name="allapi_base_url" class="form-control form-control-sm font-monospace" value="<?= e($settings['allapi_base_url'] ?? 'https://allapi.in') ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-dark mb-1">Create Order Endpoint</label>
                                <input type="text" name="allapi_create_endpoint" class="form-control form-control-sm font-monospace" value="<?= e($settings['allapi_create_endpoint'] ?? '/order/create') ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-dark mb-1">Status Check Endpoint</label>
                                <input type="text" name="allapi_status_endpoint" class="form-control form-control-sm font-monospace" value="<?= e($settings['allapi_status_endpoint'] ?? '/order/status') ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-dark mb-1">Return / Redirect URL <span class="text-muted fw-normal">(Blank = Auto active domain)</span></label>
                                <input type="text" name="allapi_redirect_url" class="form-control form-control-sm font-monospace" value="<?= e($settings['allapi_redirect_url'] ?? '') ?>" placeholder="<?= e(\App\Config\Config::baseUrl() . '/wallet/passbook') ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-dark mb-1">Callback / Webhook URL</label>
                                <input type="text" name="allapi_callback_url" class="form-control form-control-sm font-monospace" value="<?= e($settings['allapi_callback_url'] ?? (\App\Config\Config::baseUrl() . '/api/webhook/allapi')) ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. WORKFLOW RULES & REFUND POLICIES -->
        <div class="col-12">
            <div class="card shadow-sm border rounded-3 bg-white" style="border: 1px solid #e2e8f0;">
                <div class="card-header bg-white py-2.5 px-3.5 border-bottom">
                    <span class="small fw-bold text-dark"><i class="bi bi-shield-check text-primary me-1"></i>Workflow & Refund Policy</span>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-check form-switch p-2.5 bg-light rounded-3 border d-flex align-items-center justify-content-between m-0">
                                <div>
                                    <label class="form-check-label small fw-bold text-dark d-block" for="dist_review_check">
                                        Distributor Review Step
                                    </label>
                                    <span class="text-muted" style="font-size: 0.72rem;">Distributors review operator requests before final pass.</span>
                                </div>
                                <input class="form-check-input ms-2" type="checkbox" role="switch" name="distributor_review_required" id="dist_review_check" value="1"
                                       <?= ((int)($settings['distributor_review_required'] ?? 1) === 1) ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-check form-switch p-2.5 bg-light rounded-3 border d-flex align-items-center justify-content-between m-0">
                                <div>
                                    <label class="form-check-label small fw-bold text-dark d-block" for="refund_check">
                                        Automatic Refund on Rejection
                                    </label>
                                    <span class="text-muted" style="font-size: 0.72rem;">Automatically credit fee back to submitting wallet exactly once.</span>
                                </div>
                                <input class="form-check-input ms-2" type="checkbox" role="switch" name="refund_on_rejection" id="refund_check" value="1"
                                       <?= ((int)($settings['refund_on_rejection'] ?? 1) === 1) ? 'checked' : '' ?>>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- 4. WHATSAPP NOTIFICATION SETTINGS (WBAPI) -->
        <div class="col-12" id="whatsapp-settings">
            <div class="card shadow-sm border rounded-3 bg-white" style="border: 1px solid #e2e8f0;">
                <div class="card-header bg-white py-3 px-3.5 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-whatsapp text-success fs-5"></i>
                        <div>
                            <h2 class="h6 fw-bold mb-0 text-dark">WhatsApp Notifications (WBAPI)</h2>
                            <span class="text-muted small" style="font-size: 0.72rem;">Server-side notifications to Block Operators via WBAPI</span>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <?php
                        $waEnabled = ((int)($settings['whatsapp_enabled'] ?? 1) === 1);
                        $hasToken = !empty($settings['whatsapp_api_token']) || !empty($_ENV['WHATSAPP_API_TOKEN']) || getenv('WHATSAPP_API_TOKEN') !== false;
                        $hasSession = !empty($settings['whatsapp_session_id']) || !empty($_ENV['WHATSAPP_SESSION_ID']) || getenv('WHATSAPP_SESSION_ID') !== false;
                        $sessionStatus = $settings['whatsapp_last_status'] ?? (!$hasToken || !$hasSession ? 'Not Configured' : 'Disconnected');
                        $isEnvControlled = !empty($settings['is_env_controlled']);
                        ?>

                        <!-- Session Connection Status Badge -->
                        <?php if ($sessionStatus === 'Connected'): ?>
                            <span class="badge bg-success-subtle text-success border border-success fw-bold px-2.5 py-1" style="font-size: 0.72rem;">
                                <i class="bi bi-wifi me-1"></i>Connected
                            </span>
                        <?php elseif ($sessionStatus === 'Disconnected'): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning fw-bold px-2.5 py-1" style="font-size: 0.72rem;">
                                <i class="bi bi-wifi-off me-1"></i>Disconnected
                            </span>
                        <?php elseif ($sessionStatus === 'API Error'): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger fw-bold px-2.5 py-1" style="font-size: 0.72rem;">
                                <i class="bi bi-exclamation-triangle me-1"></i>API Error
                            </span>
                        <?php else: ?>
                            <span class="badge bg-secondary-subtle text-secondary border border-secondary fw-bold px-2.5 py-1" style="font-size: 0.72rem;">
                                <i class="bi bi-question-circle me-1"></i>Not Configured
                            </span>
                        <?php endif; ?>

                        <!-- Check Connection Button (Does not send real test WhatsApp message) -->
                        <button type="submit" form="checkSessionForm" class="btn btn-outline-secondary btn-sm py-0.5 px-2.5 rounded-pill fw-bold" style="font-size: 0.7rem;" title="Query connect-api.php status endpoint without sending messages">
                            <i class="bi bi-arrow-repeat me-1"></i>Check Connection
                        </button>
                    </div>
                </div>

                <div class="card-body p-4">
                    <!-- Provider Block Alert Banner -->
                    <?php if (!empty($settings['whatsapp_provider_blocked'])): ?>
                        <div class="alert alert-danger py-2.5 px-3 small d-flex align-items-center justify-content-between mb-3 rounded-3 border-danger shadow-2xs">
                            <div>
                                <i class="bi bi-shield-slash-fill me-2 fs-6 text-danger"></i>
                                <strong>Provider Sending Blocked:</strong> <?= e($settings['whatsapp_provider_blocked_reason'] ?: 'Authentication failure (HTTP 401).') ?>
                                <div class="text-muted mt-0.5" style="font-size: 0.7rem;">Automated sending is halted. Save updated credentials and click 'Clear Block & Verify' to restore service.</div>
                            </div>
                            <button type="submit" form="unblockForm" class="btn btn-sm btn-danger rounded-pill px-3 py-1 fw-bold text-nowrap" style="font-size: 0.72rem;">
                                <i class="bi bi-unlock-fill me-1"></i>Clear Block & Verify
                            </button>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3">
                        <!-- Enable Toggle -->
                        <div class="col-12">
                            <div class="form-check form-switch p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between">
                                <div>
                                    <label class="form-check-label fw-bold text-dark d-inline-flex align-items-center" for="whatsapp_enabled">
                                        <span>Enable WhatsApp Notifications</span>
                                        <?php if ($isEnvControlled): ?>
                                            <span class="badge bg-info-subtle text-info border border-info ms-2" style="font-size: 0.68rem;">
                                                <i class="bi bi-file-earmark-code me-1"></i>Controlled by environment
                                            </span>
                                        <?php endif; ?>
                                    </label>
                                    <span class="text-muted small d-block">
                                        Automatically send WhatsApp notifications to active Block Operators when an application is submitted.
                                        <?php if ($isEnvControlled): ?>
                                            <em class="text-secondary">(Active state locked by WHATSAPP_ENABLED in .env)</em>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <input class="form-check-input ms-3" type="checkbox" role="switch" name="whatsapp_enabled" id="whatsapp_enabled" value="1"
                                       <?= $waEnabled ? 'checked' : '' ?> <?= $isEnvControlled ? 'disabled' : '' ?> style="width: 2.5em; height: 1.25em; cursor: pointer;">
                            </div>
                        </div>

                        <!-- API Base URL -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">
                                API Base URL <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-link-45deg"></i></span>
                                <input type="url" name="whatsapp_api_base_url" class="form-control form-control-sm font-monospace"
                                       value="<?= e($settings['whatsapp_api_base_url'] ?? 'https://wbapi.in') ?>"
                                       placeholder="https://wbapi.in" required pattern="https://wbapi\.in/?.*">
                            </div>
                            <div class="form-text small" style="font-size: 0.7rem;">
                                Host is strictly restricted to <code class="text-dark">wbapi.in</code> using HTTPS. Server uses <code class="text-dark">POST /send-api.php</code>.
                            </div>
                        </div>

                        <!-- Default Country Code -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">
                                Default Country Code <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-globe"></i></span>
                                <input type="text" name="whatsapp_default_country_code" class="form-control form-control-sm font-monospace"
                                       value="<?= e($settings['whatsapp_default_country_code'] ?? '91') ?>"
                                       placeholder="91" maxlength="5" required>
                            </div>
                            <div class="form-text small" style="font-size: 0.7rem;">
                                Standard country calling prefix prepended to 10-digit operator mobile numbers (e.g. 91).
                            </div>
                        </div>

                        <!-- Session ID -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">
                                WhatsApp Session ID
                                <?php if ($hasSession): ?>
                                    <span class="badge bg-success-subtle text-success border border-success ms-1" style="font-size: 0.65rem;">Active</span>
                                <?php endif; ?>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-chat-dots-fill"></i></span>
                                <input type="text" name="whatsapp_session_id" class="form-control form-control-sm font-monospace"
                                       value="<?= e($settings['whatsapp_session_id'] ?? '') ?>"
                                       placeholder="e.g. session_abc123" autocomplete="off">
                            </div>
                            <div class="form-text small" style="font-size: 0.7rem;">
                                Connected WhatsApp session ID configured in your WBAPI console.
                            </div>
                        </div>

                        <!-- API Token (SECURE: Masked display, never exposed in value attribute) -->
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">
                                API Token
                                <?php if ($hasToken): ?>
                                    <span class="badge bg-success-subtle text-success border border-success ms-1" style="font-size: 0.65rem;">Active</span>
                                <?php endif; ?>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-key-fill"></i></span>
                                <input type="password" name="whatsapp_api_token" class="form-control form-control-sm font-monospace"
                                       value=""
                                       placeholder="<?= $hasToken ? '•••••••••••••••••••••••••••••••• (Leave blank to keep current token)' : 'Enter WBAPI x-api-key token...' ?>"
                                       autocomplete="new-password">
                            </div>
                            <div class="form-text small" style="font-size: 0.7rem;">
                                Security: Token is never rendered in HTML or JS. Leave blank to preserve existing token.
                            </div>
                        </div>

                        <!-- Quick Link to Delivery Logs -->
                        <div class="col-12 mt-2 pt-2 border-top d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <span class="small text-muted" style="font-size: 0.74rem;">
                                <i class="bi bi-info-circle me-1"></i>Track dispatched notifications, response codes, and operator message statuses in real time.
                            </span>
                            <a href="/admin/whatsapp/logs" class="btn btn-outline-success btn-sm rounded-pill px-3 py-1 fw-bold" style="font-size: 0.76rem;">
                                <i class="bi bi-journal-text me-1"></i>View WhatsApp Delivery Logs
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. CHROME EXTENSION (UTI PAN AUTO-PILOT) WORKER KEY -->
        <?php
            $envWorkerKey = trim((string)\App\Config\Config::get('PAN_WORKER_API_KEY', ''));
            if ($envWorkerKey !== '' && (str_starts_with($envWorkerKey, 'change-me') || str_starts_with($envWorkerKey, 'GENERATE_SECURE'))) {
                $envWorkerKey = '';
            }
            $dbWorkerKey = trim((string)($settings['pan_worker_api_key'] ?? ''));
            $effectiveWorkerKey = $envWorkerKey !== '' ? $envWorkerKey : $dbWorkerKey;
        ?>
        <div class="col-12" id="pan-extension-settings">
            <div class="card border bg-white">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-puzzle text-primary"></i>
                        <span>PAN Chrome Extension Key</span>
                    </h2>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge <?= $effectiveWorkerKey !== '' ? 'bg-success-subtle text-success border border-success' : 'bg-warning-subtle text-warning-emphasis border border-warning' ?>">
                            <?= $effectiveWorkerKey !== '' ? 'Configured' : 'Not Set' ?>
                        </span>
                        <a href="/admin/pan-card-api" class="btn btn-sm btn-outline-dark fw-semibold py-0 px-2" style="font-size: 0.75rem;">
                            <i class="bi bi-plug-fill text-primary me-1"></i>PAN Partner API &amp; Docs
                        </a>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold text-secondary mb-1">Worker API Key (X-Worker-Key)</label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="pan_worker_api_key" id="pan_worker_api_key_input"
                                       class="form-control font-monospace fw-semibold"
                                       value="<?= e($effectiveWorkerKey) ?>"
                                       placeholder="Click Generate, then Save Settings"
                                       <?= $envWorkerKey !== '' ? 'readonly' : '' ?>>
                                <button type="button" class="btn btn-outline-secondary" onclick="copyPanWorkerKey()">
                                    <i class="bi bi-clipboard me-1"></i>Copy
                                </button>
                                <?php if ($envWorkerKey === ''): ?>
                                    <button type="button" class="btn btn-outline-primary" onclick="generatePanWorkerKey()">
                                        <i class="bi bi-key me-1"></i>Generate
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-4 small text-muted">
                            <?= $envWorkerKey !== '' ? 'Set via server .env (PAN_WORKER_API_KEY)' : 'Paste same key in Chrome Extension.' ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. AADHAAR TO PAN API SETTINGS -->
        <?php
            $a2pEnabled = ((int)($settings['aadhaar_pan_enabled'] ?? 1) === 1);
            $a2pApiUrl = trim((string)($settings['aadhaar_pan_api_url'] ?? \App\Services\AadhaarPanService::DEFAULT_API_URL));
            $a2pHasKey = !empty($settings['aadhaar_pan_api_key']) || !empty($_ENV['AADHAAR_PAN_API_KEY']) || getenv('AADHAAR_PAN_API_KEY') !== false;
            $a2pFee = number_format(max(0.0, (float)($settings['aadhaar_pan_fee'] ?? 0)), 2, '.', '');
        ?>
        <div class="col-12" id="aadhaar-pan-settings">
            <div class="card border bg-white">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-credit-card-2-front text-primary"></i>
                        <span>Aadhaar to PAN API</span>
                    </h2>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge <?= $a2pEnabled ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>">
                            <?= $a2pEnabled ? 'Active' : 'Disabled' ?>
                        </span>
                        <a href="/services/aadhaar-to-pan" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 0.75rem;">
                            Open Tool
                        </a>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-12">
                            <div class="form-check form-switch p-2.5 bg-light rounded-3 border d-flex align-items-center justify-content-between m-0">
                                <label class="form-check-label small fw-bold text-dark" for="aadhaar_pan_enabled">
                                    Enable Aadhaar to PAN Service
                                </label>
                                <input class="form-check-input ms-2" type="checkbox" role="switch" name="aadhaar_pan_enabled" id="aadhaar_pan_enabled" value="1"
                                       <?= $a2pEnabled ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-secondary mb-1">API Endpoint URL</label>
                            <input type="url" name="aadhaar_pan_api_url" class="form-control form-control-sm font-monospace"
                                   value="<?= e($a2pApiUrl) ?>"
                                   placeholder="https://tech4point.shop/api/v12/pan-find.php" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">
                                API Key
                                <?php if ($a2pHasKey): ?>
                                    <span class="badge bg-success-subtle text-success border border-success ms-1" style="font-size: 0.65rem;">Configured</span>
                                <?php endif; ?>
                            </label>
                            <input type="password" name="aadhaar_pan_api_key" class="form-control form-control-sm font-monospace"
                                   value=""
                                   placeholder="<?= $a2pHasKey ? '•••••••• (Leave blank to keep existing)' : 'Enter API Key' ?>"
                                   autocomplete="new-password">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fee per Lookup (₹)</label>
                            <input type="number" name="aadhaar_pan_fee" class="form-control form-control-sm"
                                   min="0" step="0.01" value="<?= e($a2pFee) ?>">
                        </div>

                        <?php
                            $serverIp = trim((string)($_SERVER['SERVER_ADDR'] ?? ''));
                            if ($serverIp === '' || str_contains($serverIp, ':')) {
                                $resolvedHost = @gethostbyname((string)($_SERVER['HTTP_HOST'] ?? ''));
                                if (filter_var($resolvedHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                                    $serverIp = $resolvedHost;
                                }
                            }
                        ?>
                        <?php if ($serverIp !== ''): ?>
                        <div class="col-12">
                            <div class="small text-muted d-flex align-items-center gap-2">
                                <span>Server IPv4 (for API Whitelist):</span>
                                <code class="fw-bold text-dark"><?= e($serverIp) ?></code>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. RATION CARD (SMART PDS 2.0) SETTINGS -->
        <?php
            $rcEnabled = ((int)($settings['ration_card_enabled'] ?? 1) === 1);
            $rcFee = number_format(max(0.0, (float)($settings['ration_card_fee'] ?? 0)), 2, '.', '');
        ?>
        <div class="col-12" id="ration-card-settings">
            <div class="card border bg-white">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-card-heading text-primary"></i>
                        <span>Ration Card (Smart PDS 2.0)</span>
                    </h2>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge <?= $rcEnabled ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>">
                            <?= $rcEnabled ? 'Active' : 'Disabled' ?>
                        </span>
                        <a href="/admin/ration-card-api" class="btn btn-sm btn-outline-dark fw-semibold py-0 px-2" style="font-size: 0.75rem;">
                            <i class="bi bi-plug-fill text-primary me-1"></i>Partner API &amp; Docs
                        </a>
                        <a href="/services/ration-card/extension" class="btn btn-sm btn-outline-warning text-dark fw-semibold py-0 px-2" style="font-size: 0.75rem;">
                            <i class="bi bi-download me-1"></i>Extension ZIP
                        </a>
                        <a href="/services/ration-card/list" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 0.75rem;">
                            Open List
                        </a>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-6">
                            <div class="form-check form-switch p-2.5 bg-light rounded-3 border d-flex align-items-center justify-content-between m-0">
                                <label class="form-check-label small fw-bold text-dark" for="ration_card_enabled">
                                    Enable New Ration Card Service
                                </label>
                                <input class="form-check-input ms-2" type="checkbox" role="switch" name="ration_card_enabled" id="ration_card_enabled" value="1"
                                       <?= $rcEnabled ? 'checked' : '' ?>>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">Application Fee (₹)</label>
                            <input type="number" name="ration_card_fee" class="form-control form-control-sm"
                                   min="0" step="0.01" value="<?= e($rcFee) ?>">
                        </div>
                        <div class="col-md-3 small text-muted">
                            Extension uses same <code>X-Worker-Key</code> above.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 6. SUPERSHOP24 FLOATING WHATSAPP HELPDESK SETTINGS -->
        <?php
            $waHelpEnabled = ((int)($settings['support_whatsapp_enabled'] ?? 1) === 1);
            $waHelpNum = trim((string)($settings['support_whatsapp_number'] ?? ($settings['support_phone'] ?? '')));
            $waHelpMsg = trim((string)($settings['support_whatsapp_message'] ?? 'Hello SuperShop24 Support, mujhe portal help chahiye.'));
        ?>
        <div class="col-12" id="support-whatsapp-settings">
            <div class="card border bg-white">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-whatsapp text-success"></i>
                        <span>Floating WhatsApp Support Button (SuperShop24 Helpdesk)</span>
                    </h2>
                    <span class="badge <?= ($waHelpEnabled && $waHelpNum !== '') ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>">
                        <?= ($waHelpEnabled && $waHelpNum !== '') ? 'Live on Portal' : 'Set Number to Show' ?>
                    </span>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <div class="form-check form-switch p-2.5 bg-light rounded-3 border d-flex align-items-center justify-content-between m-0">
                                <label class="form-check-label small fw-bold text-dark" for="support_whatsapp_enabled">
                                    Show Floating WhatsApp Button
                                </label>
                                <input class="form-check-input ms-2" type="checkbox" role="switch" name="support_whatsapp_enabled" id="support_whatsapp_enabled" value="1"
                                       <?= $waHelpEnabled ? 'checked' : '' ?>>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">WhatsApp Support Number</label>
                            <input type="text" name="support_whatsapp_number" class="form-control form-control-sm font-monospace"
                                   value="<?= e($waHelpNum) ?>" placeholder="e.g. 919876543210 or 9876543210">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Default Greeting Message</label>
                            <input type="text" name="support_whatsapp_message" class="form-control form-control-sm"
                                   value="<?= e($waHelpMsg) ?>" placeholder="Hello SuperShop24 Support...">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 7. DEDICATED FORGOT PASSWORD OTP WHATSAPP GATEWAY -->
        <?php
            $otpWaEnabled = ((int)($settings['otp_whatsapp_enabled'] ?? 0) === 1);
            $otpWaBase = trim((string)($settings['otp_whatsapp_base_url'] ?? 'https://wa.panmitra.in'));
            $otpWaHasToken = !empty($settings['otp_whatsapp_token']);
            $otpWaSession = trim((string)($settings['otp_whatsapp_session_id'] ?? ''));
        ?>
        <div class="col-12" id="otp-whatsapp-settings">
            <div class="card border bg-white">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-shield-lock-fill text-primary"></i>
                        <span>Forgot Password OTP WhatsApp (Dedicated Gateway)</span>
                    </h2>
                    <span class="badge <?= ($otpWaEnabled && $otpWaHasToken && $otpWaSession !== '') ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>">
                        <?= ($otpWaEnabled && $otpWaHasToken && $otpWaSession !== '') ? 'Dedicated OTP Active' : 'Using Main WhatsApp' ?>
                    </span>
                </div>
                <div class="card-body p-3">
                    <div class="small text-muted mb-3">
                        Sirf <strong>Forgot Password OTP</strong> is alag WhatsApp gateway (<code>wa.panmitra.in</code> ya <code>wbapi.in</code>) se jaayega. Baaki sabhi application notifications aapke upar wale main WhatsApp gateway se hi jaati rahengi.
                    </div>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <div class="form-check form-switch p-2.5 bg-light rounded-3 border d-flex align-items-center justify-content-between m-0">
                                <label class="form-check-label small fw-bold text-dark" for="otp_whatsapp_enabled">
                                    Use Separate OTP Gateway
                                </label>
                                <input class="form-check-input ms-2" type="checkbox" role="switch" name="otp_whatsapp_enabled" id="otp_whatsapp_enabled" value="1"
                                       <?= $otpWaEnabled ? 'checked' : '' ?>>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">OTP API Base URL</label>
                            <input type="url" name="otp_whatsapp_base_url" class="form-control form-control-sm font-monospace"
                                   value="<?= e($otpWaBase) ?>" placeholder="https://wa.panmitra.in">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">
                                OTP API Token
                                <?php if ($otpWaHasToken): ?>
                                    <span class="badge bg-success-subtle text-success border border-success ms-1" style="font-size: 0.62rem;">Saved</span>
                                <?php endif; ?>
                            </label>
                            <input type="password" name="otp_whatsapp_token" class="form-control form-control-sm font-monospace"
                                   value="" placeholder="<?= $otpWaHasToken ? '•••••••••••• (Blank = keep saved)' : 'Paste x-api-key token' ?>" autocomplete="new-password">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-secondary mb-1">OTP Session ID</label>
                            <input type="text" name="otp_whatsapp_session_id" class="form-control form-control-sm font-monospace"
                                   value="<?= e($otpWaSession) ?>" placeholder="e.g. u439_JANTATRADEZONE">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 8. LIVE NEON NOTICE / ANNOUNCEMENT BAR -->
        <?php
            $noticeEnabled = ((int)($settings['portal_notice_enabled'] ?? 0) === 1);
            $noticeBadge = trim((string)($settings['portal_notice_badge'] ?? 'LIVE UPDATE')) ?: 'LIVE UPDATE';
            $noticeStyle = trim((string)($settings['portal_notice_style'] ?? 'cyan'));
            if (!in_array($noticeStyle, ['cyan', 'amber', 'emerald', 'rose'], true)) {
                $noticeStyle = 'cyan';
            }
            $noticeText = trim((string)($settings['portal_notice_text'] ?? ''));
        ?>
        <div class="col-12" id="portal-notice-settings">
            <div class="card border bg-white">
                <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-megaphone-fill text-primary"></i>
                        <span>Live Neon Notice / Announcement Bar (Dashboard Top)</span>
                    </h2>
                    <span class="badge <?= ($noticeEnabled && $noticeText !== '') ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>">
                        <?= ($noticeEnabled && $noticeText !== '') ? 'Live on Dashboard' : 'Hidden' ?>
                    </span>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <div class="form-check form-switch p-2.5 bg-light rounded-3 border d-flex align-items-center justify-content-between m-0">
                                <label class="form-check-label small fw-bold text-dark" for="portal_notice_enabled">
                                    Show Live Notice Ticker
                                </label>
                                <input class="form-check-input ms-2" type="checkbox" role="switch" name="portal_notice_enabled" id="portal_notice_enabled" value="1"
                                       <?= $noticeEnabled ? 'checked' : '' ?>>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Badge Label</label>
                            <input type="text" name="portal_notice_badge" class="form-control form-control-sm" maxlength="24"
                                   value="<?= e($noticeBadge) ?>" placeholder="LIVE UPDATE / OFFER / NOTICE">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Neon Color Style</label>
                            <select name="portal_notice_style" class="form-select form-select-sm">
                                <option value="cyan" <?= $noticeStyle === 'cyan' ? 'selected' : '' ?>>Neon Cyan-Indigo (Default)</option>
                                <option value="amber" <?= $noticeStyle === 'amber' ? 'selected' : '' ?>>Neon Gold (Offer / Promo)</option>
                                <option value="emerald" <?= $noticeStyle === 'emerald' ? 'selected' : '' ?>>Neon Emerald (Service Active)</option>
                                <option value="rose" <?= $noticeStyle === 'rose' ? 'selected' : '' ?>>Neon Rose (Urgent Alert)</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-secondary mb-1">Announcement Message (Hindi / English)</label>
                            <input type="text" name="portal_notice_text" class="form-control form-control-sm" maxlength="400"
                                   value="<?= e($noticeText) ?>" placeholder="e.g. SuperShop24 par New PAN Card &amp; Bina OTP Ration Card fast processing 24x7 live hai!">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end mt-3 mb-4">
        <button type="submit" class="btn btn-sm btn-primary px-4 py-1.5 fw-bold">
            <i class="bi bi-save me-1"></i> Save Settings
        </button>
    </div>
</form>

<script>
function generatePanWorkerKey() {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    let out = 'wb_pan_';
    const arr = new Uint32Array(24);
    (window.crypto || window.msCrypto).getRandomValues(arr);
    for (let i = 0; i < arr.length; i++) {
        out += chars[arr[i] % chars.length];
    }
    const inp = document.getElementById('pan_worker_api_key_input');
    if (inp) inp.value = out;
}
function copyPanWorkerKey() {
    const inp = document.getElementById('pan_worker_api_key_input');
    if (!inp || !inp.value) return;
    navigator.clipboard?.writeText(inp.value).then(() => alert('Copied!')).catch(() => { inp.select(); document.execCommand('copy'); });
}
</script>

<!-- Dedicated Action Forms for WhatsApp Status and Unblock with CSRF Protection -->
<form id="checkSessionForm" method="POST" action="/admin/whatsapp/check-session" class="d-none">
    <?= csrf_field() ?>
</form>

<form id="unblockForm" method="POST" action="/admin/whatsapp/unblock" class="d-none">
    <?= csrf_field() ?>
</form>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
