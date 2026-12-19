<?php
use App\Services\AuthService;
use App\Services\TranslationService;
use App\Services\WalletService;
use App\Services\NotificationService;

$currentUser = AuthService::user();
$currentRole = $currentUser['role'] ?? null;
$isDualRole = $currentUser ? AuthService::isDualRole((int)$currentUser['id']) : false;
$activeMode = AuthService::activePortalMode();
$profileBadge = 'Retailer';
if ($currentRole === 'ADMIN') {
    $profileBadge = 'Admin';
} elseif ($currentRole === 'DISTRIBUTOR') {
    $profileBadge = 'Distributor';
} elseif ($isDualRole) {
    $profileBadge = 'Dual Access';
} elseif ($currentRole === 'OPERATOR') {
    $profileBadge = 'Staff';
}
$walletBalance = $currentUser ? WalletService::getBalance($currentUser['id']) : 0.00;
$unreadNotifsCount = $currentUser ? NotificationService::getUnreadCount($currentUser['id']) : 0;
$recentNotifs = $currentUser ? NotificationService::getRecent($currentUser['id'], 5) : [];
$currentUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(AuthService::generateCsrfToken()) ?>">
    <title><?= e(__('app_name')) ?> - <?= e(__('app_tagline')) ?></title>
    <script>
        (function () {
            const origFetch = window.fetch;
            if (typeof origFetch !== 'function') return;
            window.fetch = function (input, init) {
                const opts = init ? Object.assign({}, init) : {};
                const method = String(opts.method || (input && input.method) || 'GET').toUpperCase();
                if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
                    const urlStr = typeof input === 'string' ? input : (input && input.url ? input.url : '');
                    const isSameOrigin = !/^https?:\/\//i.test(urlStr) || urlStr.startsWith(window.location.origin);
                    if (isSameOrigin) {
                        const meta = document.querySelector('meta[name="csrf-token"]');
                        if (meta && meta.content) {
                            const headers = new Headers(opts.headers || (input && input.headers) || {});
                            if (!headers.has('X-CSRF-Token')) {
                                headers.set('X-CSRF-Token', meta.content);
                            }
                            opts.headers = headers;
                        }
                    }
                }
                return origFetch.call(this, input, opts);
            };
        })();
    </script>
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Custom Stylesheet -->
    <link href="/assets/css/custom.css?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/css/custom.css') ?: time() ?>" rel="stylesheet">
    <style>
        .wb-sidebar-dropdown { position: relative; width: 100%; margin-bottom: 2px; }
        .wb-sidebar-dropdown-toggle { display: flex; align-items: center; width: 100%; cursor: pointer; user-select: none; }
        .wb-sidebar-dropdown-toggle .wb-dropdown-arrow { font-size: 0.72rem; margin-left: auto; color: #94a3b8; transition: transform 0.25s ease, color 0.18s ease; flex-shrink: 0; }
        @keyframes wbYellowBlink {
            0%, 100% { opacity: 1; transform: scale(1); box-shadow: 0 0 8px rgba(250, 204, 21, 0.9); }
            50% { opacity: 0.35; transform: scale(0.94); box-shadow: 0 0 2px rgba(250, 204, 21, 0.2); }
        }
        .wb-new-blink {
            margin-left: auto;
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 2px 6px;
            border-radius: 999px;
            background: #facc15;
            color: #0f172a;
            font-size: 0.6rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            line-height: 1.1;
            text-transform: uppercase;
            animation: wbYellowBlink 1.15s ease-in-out infinite;
            flex-shrink: 0;
        }
        .wb-new-blink-dot {
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: #0f172a;
            display: inline-block;
        }
    </style>
    <script>
        try {
            if (window.innerWidth >= 992 && localStorage.getItem('wb_sidebar_collapsed') === '1') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        } catch(e) {}
    </script>
</head>
<body>

<div class="wb-wrapper">

<?php if ($currentUser): ?>
    <!-- Mobile Backdrop -->
    <div class="wb-backdrop" id="wbBackdrop"></div>

    <!-- Responsive Left Sidebar -->
    <aside class="wb-sidebar" id="wbSidebar">
        <!-- Sidebar Brand -->
        <div class="wb-sidebar-brand">
            <a class="wb-brand" href="/">
                <span class="wb-emblem"><i class="bi bi-shield-check"></i></span>
                <span>
                    <span class="d-inline-flex align-items-center gap-1.5">
                        <span class="wb-brand-title">Welcome Bihar</span>
                        <span class="wb-brand-pill">PORTAL</span>
                    </span>
                    <small><?= e($isDualRole ? ($activeMode === 'OPERATOR' ? 'Staff Mode' : 'Retailer Mode') : ($profileBadge . ' Portal')) ?></small>
                </span>
            </a>
            <button class="d-lg-none" aria-label="Close navigation" id="wbSidebarClose" type="button"><i class="bi bi-x-lg"></i></button>
        </div>

        <!-- Sidebar Search Box -->
        <div class="wb-sidebar-search">
            <div class="wb-search-box">
                <i class="bi bi-search"></i>
                <input type="search" id="wbSidebarSearch" placeholder="Search services..." aria-label="Search sidebar services" autocomplete="off">
            </div>
        </div>

        <nav class="wb-sidebar-nav" aria-label="Main navigation">
            <div class="wb-nav-header">Workspace</div>
            <?php if ($currentRole === 'ADMIN'): ?>
                <a class="wb-sidebar-link <?= $currentUri === '/admin/dashboard' ? 'active' : '' ?>" href="/admin/dashboard">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
                <a class="wb-sidebar-link <?= (strpos($currentUri, '/admin/applications') === 0 || $currentUri === '/applications') ? 'active' : '' ?>" href="/admin/applications">
                    <i class="bi bi-folder2-open"></i>
                    <span>Applications</span>
                </a>
                <div class="wb-nav-header">PAN services</div>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/pan-card/list','/pan-card/list','/services/pan-card-list'], true) ? 'active' : '' ?>" href="/services/pan-card/list"><i class="bi bi-card-list"></i><span>New PAN Card List</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card/correction/list' ? 'active' : '' ?>" href="/services/pan-card/correction/list"><i class="bi bi-pencil-square"></i><span>PAN Correction List</span></a>
                <a class="wb-sidebar-link <?= (strpos($currentUri, '/services/pan-processor') === 0 || strpos($currentUri, '/pan-processor') === 0) ? 'active' : '' ?>" href="/services/pan-processor">
                    <i class="bi bi-file-earmark-pdf-fill text-info"></i>
                    <span>PAN Form Processor</span>
                    <span class="badge bg-info text-dark ms-auto" style="font-size: 0.65rem;">Auto</span>
                </a>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/aadhaar-to-pan', '/aadhaar-to-pan', '/services/pan-find'], true) ? 'active' : '' ?>" href="/services/aadhaar-to-pan">
                    <i class="bi bi-search text-warning"></i>
                    <span>Aadhaar to PAN</span>
                    <span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span>
                </a>
                <div class="wb-nav-header">Finance</div>
                <a class="wb-sidebar-link <?= $currentUri === '/admin/profit' ? 'active' : '' ?>" href="/admin/profit">
                    <i class="bi bi-graph-up-arrow"></i><span>Profit &amp; Loss</span>
                </a>
                <a class="wb-sidebar-link <?= $currentUri === '/partners' ? 'active' : '' ?>" href="/partners"><i class="bi bi-cash-stack"></i><span>PAN Commission &amp; Wallet</span></a>
                <div class="wb-nav-header">People & routing</div>
                <a class="wb-sidebar-link <?= (strpos($currentUri, '/admin/users') === 0 && strpos($currentUri, '/admin/users/location-report') === false) ? 'active' : '' ?>" href="/admin/users">
                    <i class="bi bi-people"></i>
                    <span>Users & Operators</span>
                </a>
                <a class="wb-sidebar-link <?= (strpos($currentUri, '/admin/users/location-report') === 0 || strpos($currentUri, '/admin/location-report') === 0) ? 'active' : '' ?>" href="/admin/users/location-report">
                    <i class="bi bi-geo-alt-fill text-warning"></i>
                    <span>Location Directory</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/staff-routing') === 0 ? 'active' : '' ?>" href="/admin/staff-routing">
                    <i class="bi bi-diagram-3 text-info"></i>
                    <span>Staff Routing</span>
                </a>
                <div class="wb-nav-header">Services</div>
                <a class="wb-sidebar-link <?= (strpos($currentUri, '/admin/block-rates') === 0 || strpos($currentUri, '/admin/data-types/rate-rules') === 0) ? 'active' : '' ?>" href="/admin/block-rates">
                    <i class="bi bi-currency-rupee text-warning"></i>
                    <span>Block Rates & Pricing</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/application-code-forms') === 0 ? 'active' : '' ?>" href="/admin/application-code-forms">
                    <i class="bi bi-ui-checks-grid text-primary"></i>
                    <span>Application Code Forms</span>
                </a>
                <a class="wb-sidebar-link <?= (strpos($currentUri, '/admin/data-types') === 0 && strpos($currentUri, '/admin/data-types/rate-rules') === false) ? 'active' : '' ?>" href="/admin/data-types">
                    <i class="bi bi-sliders"></i>
                    <span>Service Management</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/locations') === 0 ? 'active' : '' ?>" href="/admin/locations">
                    <i class="bi bi-geo-alt"></i>
                    <span>Districts & Blocks</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/service-availability') === 0 ? 'active' : '' ?>" href="/admin/service-availability">
                    <i class="bi bi-toggle-on text-success"></i>
                    <span>Service Availability</span>
                </a>

                <div class="wb-nav-header">Administration</div>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/reconciliation') === 0 ? 'active' : '' ?>" href="/admin/reconciliation">
                    <i class="bi bi-arrow-left-right"></i>
                    <span>Reconciliation</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/audit-logs') === 0 ? 'active' : '' ?>" href="/admin/audit-logs">
                    <i class="bi bi-journal-text"></i>
                    <span>Audit Trail</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/whatsapp') === 0 ? 'active' : '' ?>" href="/admin/whatsapp/logs">
                    <i class="bi bi-whatsapp text-success"></i>
                    <span>WhatsApp Delivery</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/settings') === 0 ? 'active' : '' ?>" href="/admin/settings">
                    <i class="bi bi-gear"></i>
                    <span>System Settings</span>
                </a>
                <div class="px-3 pt-2 pb-1">
                    <form method="POST" action="/admin/system-update" onsubmit="return confirm('Run 1-Click System & Database Update now? This will synchronize all database columns, tables, and migrations.')">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm w-100 text-start d-flex align-items-center justify-content-between px-2.5 py-1.5 shadow-2xs" style="border-radius: 8px; font-size: 0.76rem; font-weight: 600; background: #fffbeb; color: #92400e; border: 1px solid #fde68a;">
                            <span class="d-flex align-items-center gap-2">
                                <i class="bi bi-cloud-arrow-down-fill text-warning"></i>
                                <span>1-Click Update</span>
                            </span>
                            <span class="badge bg-warning text-dark py-0.5 px-1.5" style="font-size: 0.65rem;">Sync</span>
                        </button>
                    </form>
                </div>

            <?php elseif ($currentRole === 'DISTRIBUTOR'): ?>
                <a class="wb-sidebar-link <?= $currentUri === '/distributor/dashboard' ? 'active' : '' ?>" href="/distributor/dashboard">
                    <i class="bi bi-grid"></i>
                    <span>Dashboard</span>
                </a>
                <?php
                $isDistWalletActive = strpos($currentUri, '/wallet/') === 0 || $currentUri === '/partners';
                ?>
                <div class="wb-sidebar-dropdown <?= $isDistWalletActive ? 'open' : '' ?>">
                    <a class="wb-sidebar-link wb-sidebar-dropdown-toggle <?= $isDistWalletActive ? 'active' : 'collapsed' ?>"
                       data-bs-toggle="collapse"
                       href="#distWalletSubmenu"
                       role="button"
                       aria-expanded="<?= $isDistWalletActive ? 'true' : 'false' ?>"
                       aria-controls="distWalletSubmenu">
                        <i class="bi bi-wallet2 text-warning"></i>
                        <span>Wallet &amp; Ledger</span>
                        <i class="bi bi-chevron-down wb-dropdown-arrow ms-auto"></i>
                    </a>
                    <div class="collapse <?= $isDistWalletActive ? 'show' : '' ?>" id="distWalletSubmenu">
                        <div class="wb-sidebar-submenu">
                            <a class="wb-submenu-link <?= $currentUri === '/wallet/topup' ? 'active' : '' ?>" href="/wallet/topup">
                                <span>Add Balance</span>
                            </a>
                            <a class="wb-submenu-link <?= strpos($currentUri, '/wallet/passbook') === 0 ? 'active' : '' ?>" href="/wallet/passbook">
                                <span>Wallet Ledger</span>
                            </a>
                            <a class="wb-submenu-link <?= $currentUri === '/partners' ? 'active' : '' ?>" href="/partners">
                                <span>PAN Commission &amp; Wallet</span>
                            </a>
                        </div>
                    </div>
                </div>
                <div class="wb-nav-header">All Services</div>
                <a class="wb-sidebar-link <?= $currentUri === '/applications/new' ? 'active' : '' ?>" href="/applications/new"><i class="bi bi-plus-square"></i><span>New Application</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/applications' ? 'active' : '' ?>" href="/applications"><i class="bi bi-file-earmark-text"></i><span>My Applications</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card' ? 'active' : '' ?>" href="/services/pan-card"><i class="bi bi-person-vcard"></i><span>PAN Card Apply</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card/correction' ? 'active' : '' ?>" href="/services/pan-card/correction"><i class="bi bi-pencil-square"></i> <span>PAN Card Correction</span><span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span></a>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/pan-card/list','/pan-card/list','/services/pan-card-list'], true) ? 'active' : '' ?>" href="/services/pan-card/list"><i class="bi bi-card-list"></i><span>New PAN Card List</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card/correction/list' ? 'active' : '' ?>" href="/services/pan-card/correction/list"><i class="bi bi-pencil-square"></i><span>PAN Correction List</span></a>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/aadhaar-to-pan', '/aadhaar-to-pan', '/services/pan-find'], true) ? 'active' : '' ?>" href="/services/aadhaar-to-pan"><i class="bi bi-search text-warning"></i><span>Aadhaar to PAN</span><span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span></a>
                <div class="wb-nav-header">Retailer team</div>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/distributor/retailers') === 0 ? 'active' : '' ?>" href="/distributor/retailers/new">
                    <i class="bi bi-person-plus-fill"></i>
                    <span>Add Retailer</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/distributor/team') === 0 ? 'active' : '' ?>" href="/distributor/team">
                    <i class="bi bi-people"></i>
                    <span>Team & Scope</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/distributor/applications') === 0 ? 'active' : '' ?>" href="/distributor/applications">
                    <i class="bi bi-folder2-open"></i>
                    <span>Team Applications</span>
                </a>

            <?php elseif ($currentRole === 'OPERATOR' || ($isDualRole && $activeMode === 'OPERATOR')): ?>
                <a class="wb-sidebar-link <?= $currentUri === '/admin/dashboard' ? 'active' : '' ?>" href="/admin/dashboard">
                    <i class="bi bi-speedometer2"></i>
                    <span>Staff Dashboard</span>
                </a>
                <a class="wb-sidebar-link <?= ($currentUri === '/admin/applications' && empty($_GET['status'])) ? 'active' : '' ?>" href="/admin/applications">
                    <i class="bi bi-folder2-open"></i>
                    <span>Assigned Applications</span>
                </a>
                <?php
                    $headerOpAssignedCodes = $currentUser ? \App\Services\AuthService::getOperatorAssignedCodes((int)$currentUser['id']) : [];
                    $headerHasPanAssigned = in_array('PAN', $headerOpAssignedCodes, true) || in_array('PAN_CARD', $headerOpAssignedCodes, true);
                ?>
                <?php if ($headerHasPanAssigned): ?>
                <div class="wb-nav-header">PAN services</div>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/pan-card/list','/pan-card/list','/services/pan-card-list'], true) ? 'active' : '' ?>" href="/services/pan-card/list"><i class="bi bi-card-list"></i><span>New PAN Card List</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card/correction/list' ? 'active' : '' ?>" href="/services/pan-card/correction/list"><i class="bi bi-pencil-square"></i><span>PAN Correction List</span></a>
                <?php endif; ?>
                <div class="wb-nav-header">Application status</div>
                <a class="wb-sidebar-link <?= ($currentUri === '/admin/applications' && ($_GET['status'] ?? '') === 'PENDING') ? 'active' : '' ?>" href="/admin/applications?status=PENDING">
                    <i class="bi bi-hourglass-split text-warning"></i>
                    <span>Pending</span>
                </a>
                <a class="wb-sidebar-link <?= ($currentUri === '/admin/applications' && ($_GET['status'] ?? '') === 'IN_PROCESS') ? 'active' : '' ?>" href="/admin/applications?status=IN_PROCESS">
                    <i class="bi bi-gear-wide-connected text-info"></i>
                    <span>In Process</span>
                </a>
                <a class="wb-sidebar-link <?= ($currentUri === '/admin/applications' && ($_GET['status'] ?? '') === 'APPROVED') ? 'active' : '' ?>" href="/admin/applications?status=APPROVED">
                    <i class="bi bi-check-circle-fill text-success"></i>
                    <span>Approved</span>
                </a>
                <a class="wb-sidebar-link <?= ($currentUri === '/admin/applications' && ($_GET['status'] ?? '') === 'REJECTED') ? 'active' : '' ?>" href="/admin/applications?status=REJECTED">
                    <i class="bi bi-x-circle-fill text-danger"></i>
                    <span>Rejected</span>
                </a>
                <div class="wb-nav-header">Account</div>
                <a class="wb-sidebar-link <?= $currentUri === '/user/profile' ? 'active' : '' ?>" href="/user/profile">
                    <i class="bi bi-person-gear"></i>
                    <span>Profile</span>
                </a>

            <?php elseif ($currentRole === 'USER'): ?>
                <a class="wb-sidebar-link <?= $currentUri === '/user/dashboard' ? 'active' : '' ?>" href="/user/dashboard">
                    <i class="bi bi-grid"></i>
                    <span>Dashboard</span>
                </a>
                <?php
                $isWalletParentActive = strpos($currentUri, '/wallet/') === 0;
                ?>
                <div class="wb-sidebar-dropdown <?= $isWalletParentActive ? 'open' : '' ?>">
                    <a class="wb-sidebar-link wb-sidebar-dropdown-toggle <?= $isWalletParentActive ? 'active' : 'collapsed' ?>"
                       data-bs-toggle="collapse"
                       href="#walletLedgerSubmenu"
                       role="button"
                       aria-expanded="<?= $isWalletParentActive ? 'true' : 'false' ?>"
                       aria-controls="walletLedgerSubmenu">
                        <i class="bi bi-wallet2"></i>
                        <span>Wallet &amp; Ledger</span>
                        <i class="bi bi-chevron-down wb-dropdown-arrow ms-auto"></i>
                    </a>
                    <div class="collapse <?= $isWalletParentActive ? 'show' : '' ?>" id="walletLedgerSubmenu">
                        <div class="wb-sidebar-submenu">
                            <a class="wb-submenu-link <?= $currentUri === '/wallet/topup' ? 'active' : '' ?>" href="/wallet/topup">
                                <span>Add Balance</span>
                            </a>
                            <a class="wb-submenu-link <?= strpos($currentUri, '/wallet/passbook') === 0 ? 'active' : '' ?>" href="/wallet/passbook">
                                <span>Wallet Ledger</span>
                            </a>
                        </div>
                    </div>
                </div>
                <div class="wb-nav-header">All Services</div>
                <a class="wb-sidebar-link <?= $currentUri === '/applications/new' ? 'active' : '' ?>" href="/applications/new">
                    <i class="bi bi-plus-circle"></i>
                    <span>New Application</span>
                </a>
                <?php
                $isPanApplyActive = ($currentUri === '/services/pan-card' || $currentUri === '/pan-card' || $currentUri === '/services/pan-card/apply');
                $isPanListActive = ($currentUri === '/services/pan-card/list' || $currentUri === '/pan-card/list' || $currentUri === '/services/pan-card-list');
                $isPanParentActive = $currentUri === '/services/pan-card/correction/list' || $currentUri === '/services/pan-card/correction' || $isPanApplyActive || $isPanListActive;
                ?>
                <div class="wb-sidebar-dropdown <?= $isPanParentActive ? 'open' : '' ?>">
                    <a class="wb-sidebar-link wb-sidebar-dropdown-toggle <?= $isPanParentActive ? 'active' : 'collapsed' ?>" 
                       data-bs-toggle="collapse" 
                       href="#panCardSubmenu" 
                       role="button" 
                       aria-expanded="<?= $isPanParentActive ? 'true' : 'false' ?>" 
                       aria-controls="panCardSubmenu">
                        <i class="bi bi-credit-card-2-front"></i>
                        <span>PAN Card</span>
                        <i class="bi bi-chevron-down wb-dropdown-arrow ms-auto"></i>
                    </a>
                    <div class="collapse <?= $isPanParentActive ? 'show' : '' ?>" id="panCardSubmenu">
                        <div class="wb-sidebar-submenu">
                            <a class="wb-submenu-link <?= $isPanApplyActive ? 'active' : '' ?>" href="/services/pan-card">
                                <i class="bi bi-plus-circle"></i>
                                <span>New Pan Card Apply</span>
                            </a>
                            <a class="wb-submenu-link <?= $currentUri === '/services/pan-card/correction' ? 'active' : '' ?>" href="/services/pan-card/correction"><i class="bi bi-pencil-square"></i> <span>PAN Card Correction</span><span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span></a>
                            <a class="wb-submenu-link <?= in_array($currentUri, ['/services/pan-card/list','/pan-card/list','/services/pan-card-list'], true) ? 'active' : '' ?>" href="/services/pan-card/list"><i class="bi bi-card-list"></i><span>New PAN Card List</span></a>
                            <a class="wb-submenu-link <?= $currentUri === '/services/pan-card/correction/list' ? 'active' : '' ?>" href="/services/pan-card/correction/list"><i class="bi bi-pencil-square"></i><span>PAN Correction List</span></a>
                        </div>
                    </div>
                </div>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/aadhaar-to-pan', '/aadhaar-to-pan', '/services/pan-find'], true) ? 'active' : '' ?>" href="/services/aadhaar-to-pan">
                    <i class="bi bi-search"></i>
                    <span>Aadhaar to PAN</span>
                    <span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span>
                </a>
                <a class="wb-sidebar-link <?= ($currentUri === '/applications' && $currentUri !== '/applications/new') ? 'active' : '' ?>" href="/applications">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Application List</span>
                </a>
                <div class="wb-nav-header">Account</div>
                <a class="wb-sidebar-link <?= $currentUri === '/user/profile' ? 'active' : '' ?>" href="/user/profile">
                    <i class="bi bi-person-gear"></i>
                    <span>Profile</span>
                </a>
            <?php endif; ?>
        </nav>

        <!-- Sidebar User Footer -->
        <div class="wb-sidebar-footer">
            <div class="d-flex align-items-center gap-2 user-info">
                <span class="wb-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim($currentUser['name']),0,1))) ?></span>
                <div class="overflow-hidden">
                    <span class="user-name" title="<?= e($currentUser['name']) ?>"><?= e($currentUser['name']) ?></span>
                    <span class="user-role"><?= e($currentUser['center_name'] ?: $currentUser['role']) ?></span>
                </div>
            </div>
            <a href="/logout" class="wb-signout" title="Logout" aria-label="Logout">
                <i class="bi bi-box-arrow-right"></i>
            </a>
        </div>
    </aside>

    <!-- Main Content Wrapper -->
    <div class="wb-main-wrapper" id="wbMainWrapper">
        <?php
            $topbarTitles = [
                '/wallet/topup' => 'Wallet Recharge - Welcome Bihar',
                '/wallet/passbook' => 'Wallet Passbook - Welcome Bihar',
                '/user/dashboard' => 'Dashboard - Welcome Bihar',
                '/admin/dashboard' => 'Dashboard - Welcome Bihar',
                '/distributor/dashboard' => 'Dashboard - Welcome Bihar',
                '/applications/new' => 'New Application - Welcome Bihar',
                '/applications' => 'Applications - Welcome Bihar',
                '/services/pan-card' => 'PAN Card Apply - Welcome Bihar',
                '/services/pan-card/correction' => 'PAN Card Correction - Welcome Bihar',
                '/services/aadhaar-to-pan' => 'Aadhaar to PAN - Welcome Bihar',
                '/user/profile' => 'Profile Settings - Welcome Bihar',
                '/admin/settings' => 'System Settings - Welcome Bihar',
                '/admin/reconciliation' => 'Reconciliation - Welcome Bihar',
            ];
            $resolvedTopbarTitle = $topbarTitles[$currentUri] ?? 'Welcome Bihar';
        ?>
        <!-- Sleek Minimal Topbar -->
        <header class="wb-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="wb-topbar-toggle" id="wbSidebarToggle" aria-controls="wbSidebar" type="button" aria-label="Toggle navigation" title="Toggle Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="d-none d-md-block fw-bold text-dark fs-6">
                    <span><?= e($resolvedTopbarTitle) ?></span>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2.5">

                <?php if ($isDualRole): ?>
                    <!-- Header Mode Switcher (POST + CSRF) -->
                    <form method="POST" action="/switch-mode" class="d-inline-flex align-items-center bg-white border rounded-pill p-1 shadow-2xs me-1">
                        <?= csrf_field() ?>
                        <button type="submit" name="mode" value="RETAILER" class="btn btn-sm rounded-pill px-2.5 py-0.5 border-0 fw-semibold <?= $activeMode === 'RETAILER' ? 'bg-primary text-white shadow-xs' : 'text-secondary bg-transparent' ?>" style="font-size: 0.76rem;" title="Switch to Retailer Mode">
                            <i class="bi bi-shop me-1"></i> Retailer Mode
                        </button>
                        <button type="submit" name="mode" value="OPERATOR" class="btn btn-sm rounded-pill px-2.5 py-0.5 border-0 fw-semibold <?= $activeMode === 'OPERATOR' ? 'bg-warning text-dark shadow-xs' : 'text-secondary bg-transparent' ?>" style="font-size: 0.76rem;" title="Switch to Operator Mode">
                            <i class="bi bi-briefcase me-1"></i> Operator Mode
                        </button>
                    </form>
                <?php endif; ?>

                <!-- Wallet Balance Badge -->
                <a href="<?= ($currentRole === 'USER' && $activeMode === 'RETAILER') ? '/wallet/topup' : '/wallet/passbook' ?>" class="wb-topbar-wallet" title="Wallet Balance">
                    <i class="bi bi-wallet2"></i>
                    <span class="topbar-balance-text font-monospace" data-wallet-balance>₹<?= number_format($walletBalance, 2) ?></span>
                </a>

                <!-- Notification Bell Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-sm btn-light border rounded-circle p-2 position-relative shadow-2xs" style="width: 36px; height: 36px;" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications" aria-label="Notifications">
                        <i class="bi bi-bell text-secondary"></i>
                        <?php if ($unreadNotifsCount > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem;">
                                <?= $unreadNotifsCount > 9 ? '9+' : $unreadNotifsCount ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2 p-0" style="min-width: 300px; max-width: 360px;">
                        <li class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
                            <span class="fw-bold small text-dark"><i class="bi bi-bell me-1"></i> Notifications</span>
                            <?php if ($unreadNotifsCount > 0): ?>
                                <span class="badge bg-primary"><?= $unreadNotifsCount ?> Unread</span>
                            <?php endif; ?>
                        </li>
                        <?php if (empty($recentNotifs)): ?>
                            <li class="p-3 text-center text-muted small">No notifications yet</li>
                        <?php else: ?>
                            <?php foreach ($recentNotifs as $n): ?>
                                <li>
                                    <a class="dropdown-item py-2 px-3 border-bottom <?= $n['is_read'] ? 'text-muted' : 'bg-light fw-semibold text-dark' ?>" href="<?= e($n['link'] ?: '#') ?>" style="white-space: normal;">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="small fw-bold text-primary"><?= e($n['title']) ?></span>
                                            <span class="text-muted" style="font-size: 0.68rem;"><?= date('d M, H:i', strtotime($n['created_at'])) ?></span>
                                        </div>
                                        <div class="small text-secondary" style="font-size: 0.78rem;"><?= e($n['message']) ?></div>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                </div>

                <!-- User Dropdown Menu -->
                <div class="dropdown ms-1">
                    <button class="btn btn-sm bg-transparent border-0 rounded-pill px-2 py-1 fw-semibold d-flex align-items-center gap-2 text-dark" type="button" data-bs-toggle="dropdown">
                        <span class="wb-topbar-avatar"><?= e(mb_strtoupper(mb_substr(trim($currentUser['name']), 0, 1))) ?></span>
                        <span class="d-none d-sm-inline"><?= e($currentUser['name']) ?></span>
                        <i class="bi bi-chevron-down small text-muted"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2">
                        <li>
                            <h6 class="dropdown-header d-flex align-items-center justify-content-between gap-2">
                                <span><?= e($currentUser['email'] ?: $currentUser['mobile']) ?></span>
                                <span class="badge bg-primary-subtle text-primary border"><?= e($profileBadge) ?></span>
                            </h6>
                        </li>
                        <li><a class="dropdown-item" href="/user/profile"><i class="bi bi-person me-2"></i> <?= e(__('profile')) ?></a></li>
                        <?php if ($currentRole === 'USER' && $activeMode === 'RETAILER'): ?>
                            <li><a class="dropdown-item" href="/wallet/topup"><i class="bi bi-qr-code me-2"></i> <?= e(__('topup_wallet')) ?></a></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="/logout"><i class="bi bi-box-arrow-right me-2"></i> <?= e(__('logout')) ?></a></li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- Main Body Content -->
        <main class="container-fluid px-3 px-lg-4 py-3 flex-grow-1">

<?php else: ?>
    <!-- Non-authenticated Layout (Login / Register) -->
    <div class="wb-main-wrapper no-sidebar" id="wbMainWrapper">
        <header class="wb-public-nav d-flex align-items-center justify-content-between px-3 px-md-4 py-2 border-bottom">
            <a class="wb-brand d-flex align-items-center gap-2 text-decoration-none" href="/">
                <span class="d-inline-flex align-items-center justify-content-center bg-warning text-dark rounded-circle" style="width: 38px; height: 38px;">
                    <i class="bi bi-shield-check fs-5"></i>
                </span>
                <span class="fs-5 fw-bold text-white tracking-tight">Welcome Bihar</span>
            </a>
            <div class="d-flex align-items-center gap-2">
                <?php if ($currentUri === '/login'): ?>
                    <a href="/register" class="btn btn-sm btn-warning rounded-pill px-3 fw-bold shadow-sm">
                        <i class="bi bi-person-plus-fill me-1"></i> Register Here
                    </a>
                <?php else: ?>
                    <a href="/login" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i> <?= e(__('login')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="<?= in_array($currentUri, ['/login', '/register'], true) ? 'p-0 flex-grow-1 d-flex flex-column w-100' : 'container-fluid px-3 px-lg-4 py-4 flex-grow-1' ?>">
<?php endif; ?>

    <!-- Flash Alerts -->
    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <?= e($_SESSION['flash_success']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
            <?= e($_SESSION['flash_error']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['flash_info'])): ?>
        <div class="alert alert-info alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-info-circle-fill me-2 fs-5"></i>
            <?= e($_SESSION['flash_info']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['flash_info']); ?>
    <?php endif; ?>
