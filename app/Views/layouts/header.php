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
$headerPartnerKeys = ($currentUser && in_array($currentRole, ['USER', 'DISTRIBUTOR'], true))
    ? \App\Services\PartnerApiHelper::getUserPartnerKeys(\App\Config\Database::getConnection(), (int)$currentUser['id'])
    : ['pan_keys' => [], 'ration_keys' => [], 'has_any' => false, 'has_active' => false];

// Resolve WhatsApp Help & Support URL + Live Notice Ticker once for header + footer
$ss24WaHelpEnabled = true;
$ss24WaHelpUrl = '';
$ss24Notice = ['enabled' => false, 'badge' => 'LIVE UPDATE', 'style' => 'cyan', 'text' => ''];
try {
    $hDb = \App\Config\Database::getConnection();
    $hWaRows = $hDb->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('support_whatsapp_enabled','support_whatsapp_number','support_whatsapp_message','support_phone','portal_notice_enabled','portal_notice_badge','portal_notice_style','portal_notice_text')")->fetchAll(\PDO::FETCH_KEY_PAIR);
    if (isset($hWaRows['support_whatsapp_enabled'])) {
        $ss24WaHelpEnabled = ((string)$hWaRows['support_whatsapp_enabled'] === '1');
    }
    if (((string)($hWaRows['portal_notice_enabled'] ?? '0')) === '1' && trim((string)($hWaRows['portal_notice_text'] ?? '')) !== '') {
        $nStyle = trim((string)($hWaRows['portal_notice_style'] ?? 'cyan'));
        if (!in_array($nStyle, ['cyan', 'amber', 'emerald', 'rose'], true)) {
            $nStyle = 'cyan';
        }
        $ss24Notice = [
            'enabled' => true,
            'badge'   => trim((string)($hWaRows['portal_notice_badge'] ?? 'LIVE UPDATE')) ?: 'LIVE UPDATE',
            'style'   => $nStyle,
            'text'    => trim((string)$hWaRows['portal_notice_text']),
        ];
    }
    $hWaNum = trim((string)($hWaRows['support_whatsapp_number'] ?? ''));
    if ($hWaNum === '') {
        $hWaNum = trim((string)($hWaRows['support_phone'] ?? ''));
    }
    if ($hWaNum === '') {
        $adminMob = $hDb->query("SELECT mobile FROM users WHERE role = 'ADMIN' AND mobile IS NOT NULL AND mobile != '' ORDER BY id ASC LIMIT 1")->fetchColumn();
        if ($adminMob !== false) {
            $hWaNum = trim((string)$adminMob);
        }
    }
    $hWaDigits = preg_replace('/\D+/', '', $hWaNum);
    if (strlen($hWaDigits) === 10) {
        $hWaDigits = '91' . $hWaDigits;
    }
    $hWaMsg = trim((string)($hWaRows['support_whatsapp_message'] ?? ''));
    if ($hWaMsg === '') {
        $hWaMsg = 'Hello SuperShop24 Support, mujhe portal help chahiye.';
    }
    if ($ss24WaHelpEnabled && strlen($hWaDigits) >= 10 && strlen($hWaDigits) <= 15) {
        $ss24WaHelpUrl = 'https://wa.me/' . $hWaDigits . '?text=' . rawurlencode($hWaMsg);
    }
} catch (\Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="en" class="ss24-neon">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(AuthService::generateCsrfToken()) ?>">
    <?php
        $seoBaseUrl = rtrim(\App\Config\Config::baseUrl(), '/');
        $seoPath = $currentUri === '/' ? '' : $currentUri;
        $seoCanonical = $seoBaseUrl . ($seoPath === '' ? '/' : $seoPath);
        $seoTitle = $currentUri === '/'
            ? 'SuperShop24 (S24) - Digital Seva, PAN Card & Ration Card Portal'
            : __('app_name') . ' (S24) - ' . __('app_tagline');
        $seoDesc = 'SuperShop24 (S24 / supershop24.in) - Fast 24x7 Digital Seva & Citizen Services Portal for New PAN Card Apply, PAN Correction, Bina OTP Ration Card, Aadhaar to PAN, Instant UPI Wallet & Partner API.';
        $seoOgImg = $seoBaseUrl . '/assets/img/supershop24-og.png';
        $isPrivateRoute = $currentUser || preg_match('#^/(admin|user|distributor|wallet|applications|services|partner|api)/?#', $currentUri);
    ?>
    <title><?= e($seoTitle) ?></title>
    <meta name="description" content="<?= e($seoDesc) ?>">
    <meta name="keywords" content="SuperShop24, S24, S24 Portal, SuperShop, SuperShop Login, supershop24.in, Digital Seva Portal, New PAN Card Apply, PAN Correction, Bina OTP Ration Card, Aadhaar to PAN, CSC Portal, Retailer Portal">
    <meta name="robots" content="<?= $isPrivateRoute ? 'noindex, nofollow' : 'index, follow' ?>">
    <meta name="theme-color" content="#06b6d4">
    <link rel="canonical" href="<?= e($seoCanonical) ?>">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/favicon.svg') ?: time() ?>">
    <link rel="shortcut icon" href="/favicon.svg?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/favicon.svg') ?: time() ?>">
    <link rel="apple-touch-icon" href="/assets/img/supershop24-logo.svg?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/img/supershop24-logo.svg') ?: time() ?>">

    <!-- OpenGraph / WhatsApp / Social Share Card -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="SuperShop24 (S24)">
    <meta property="og:title" content="<?= e($seoTitle) ?>">
    <meta property="og:description" content="<?= e($seoDesc) ?>">
    <meta property="og:url" content="<?= e($seoCanonical) ?>">
    <meta property="og:image" content="<?= e($seoOgImg) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($seoTitle) ?>">
    <meta name="twitter:description" content="<?= e($seoDesc) ?>">
    <meta name="twitter:image" content="<?= e($seoOgImg) ?>">
    <?php if (!$isPrivateRoute): ?>
    <script type="application/ld+json">
    <?= json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'WebSite',
                'name' => 'SuperShop24',
                'alternateName' => ['S24', 'S24 Portal', 'SuperShop', 'SuperShop24 Portal', 'supershop24.in'],
                'url' => $seoBaseUrl . '/',
                'description' => $seoDesc,
            ],
            [
                '@type' => 'Organization',
                'name' => 'SuperShop24',
                'alternateName' => ['S24', 'SuperShop'],
                'url' => $seoBaseUrl,
                'logo' => $seoBaseUrl . '/assets/img/supershop24-logo.svg',
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
    </script>
    <?php endif; ?>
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
    <!-- SuperShop24 Neon Theme -->
    <link href="/assets/css/neon-supershop24.css?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/css/neon-supershop24.css') ?: time() ?>" rel="stylesheet">
    <style>
        .wb-sidebar-dropdown { position: relative; width: 100%; margin-bottom: 2px; }
        .wb-sidebar-dropdown-toggle { display: flex; align-items: center; width: 100%; cursor: pointer; user-select: none; }
        .wb-sidebar-dropdown-toggle .wb-dropdown-arrow { font-size: 0.72rem; margin-left: 0.35rem; color: #94a3b8; transition: transform 0.25s ease, color 0.18s ease; flex-shrink: 0; }
        .wb-sidebar-dropdown-toggle:hover .wb-dropdown-arrow { color: #ffffff; }
        .wb-sidebar-dropdown-toggle[aria-expanded="true"] .wb-dropdown-arrow,
        .wb-sidebar-dropdown-toggle:not(.collapsed) .wb-dropdown-arrow,
        .wb-sidebar-dropdown.open .wb-dropdown-arrow { transform: rotate(180deg); color: #60a5fa; }
        .wb-sidebar-submenu { display: flex !important; flex-direction: column !important; gap: 3px !important; padding: 0.35rem 0 0.35rem 0.85rem !important; margin: 4px 0 6px 1.15rem !important; border-left: 2px solid rgba(255, 255, 255, 0.15) !important; }
        .wb-submenu-link { display: flex !important; align-items: center !important; gap: 0.65rem !important; padding: 0.48rem 0.75rem !important; border-radius: 6px !important; color: #cbd5e1 !important; text-decoration: none !important; font-size: 0.84rem !important; font-weight: 500 !important; line-height: 1.25 !important; transition: all 0.18s ease !important; background: transparent !important; }
        .wb-submenu-link i { font-size: 0.95rem !important; width: 18px !important; text-align: center !important; color: #94a3b8 !important; transition: color 0.18s ease !important; flex-shrink: 0 !important; }
        .wb-submenu-link:hover { background: rgba(255, 255, 255, 0.08) !important; color: #ffffff !important; text-decoration: none !important; }
        .wb-submenu-link:hover i { color: #60a5fa !important; }
        .wb-submenu-link.active { background: rgba(37, 99, 235, 0.25) !important; color: #93c5fd !important; font-weight: 600 !important; box-shadow: inset 3px 0 0 #3b82f6 !important; }
        .wb-submenu-link.active i { color: #60a5fa !important; }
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
<body class="ss24-neon-body">

<div class="wb-wrapper">

<?php if ($currentUser): ?>
    <!-- Mobile Backdrop -->
    <div class="wb-backdrop" id="wbBackdrop"></div>

    <!-- Responsive Left Sidebar -->
    <aside class="wb-sidebar" id="wbSidebar">
        <!-- Sidebar Brand -->
        <div class="wb-sidebar-brand">
            <a class="wb-brand ss24-brand-logo" href="/">
                <img src="/assets/img/supershop24-logo.svg?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/img/supershop24-logo.svg') ?: time() ?>" alt="SuperShop24" class="wb-emblem ss24-logo-img">
                <span class="ss24-brand-text">SuperShop<span class="ss24-accent-24">24</span><small><?= e($isDualRole ? ($activeMode === 'OPERATOR' ? 'Staff' : 'Retailer') : $profileBadge) ?> portal</small></span>
            </a>
            <button class="d-lg-none" aria-label="Close navigation" id="wbSidebarClose" type="button"><i class="bi bi-x-lg"></i></button>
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
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/pan-card-api') === 0 ? 'active' : '' ?>" href="/admin/pan-card-api">
                    <i class="bi bi-plug-fill text-info"></i>
                    <span>PAN Partner API</span>
                </a>
                <div class="wb-nav-header">Ration Card</div>
                <a class="wb-sidebar-link <?= $currentUri === '/services/ration-card' ? 'active' : '' ?>" href="/services/ration-card">
                    <i class="bi bi-card-heading text-info"></i>
                    <span>Bina Otp New Ration Apply</span>
                    <span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span>
                </a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/ration-card/list' ? 'active' : '' ?>" href="/services/ration-card/list">
                    <i class="bi bi-list-check"></i>
                    <span>Ration Card List</span>
                </a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/admin/ration-card-api') === 0 ? 'active' : '' ?>" href="/admin/ration-card-api">
                    <i class="bi bi-plug-fill text-warning"></i>
                    <span>Partner API &amp; Docs</span>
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
                        <button type="submit" class="btn btn-sm btn-outline-warning w-100 text-start d-flex align-items-center justify-content-between px-2.5 py-1.5 shadow-2xs" style="border-radius: 6px; font-size: 0.76rem; font-weight: 600;">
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
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
                <a class="wb-sidebar-link <?= $currentUri === '/applications/new' ? 'active' : '' ?>" href="/applications/new"><i class="bi bi-plus-square"></i><span>New Application</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/applications' ? 'active' : '' ?>" href="/applications"><i class="bi bi-file-earmark-text"></i><span>My Applications</span></a>
                <div class="wb-nav-header">PAN services</div>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card' ? 'active' : '' ?>" href="/services/pan-card"><i class="bi bi-person-vcard"></i><span>PAN Card Apply</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card/correction' ? 'active' : '' ?>" href="/services/pan-card/correction"><i class="bi bi-pencil-square"></i> <span>PAN Card Correction</span><span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span></a>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/pan-card/list','/pan-card/list','/services/pan-card-list'], true) ? 'active' : '' ?>" href="/services/pan-card/list"><i class="bi bi-card-list"></i><span>New PAN Card List</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/pan-card/correction/list' ? 'active' : '' ?>" href="/services/pan-card/correction/list"><i class="bi bi-pencil-square"></i><span>PAN Correction List</span></a>
                <a class="wb-sidebar-link <?= in_array($currentUri, ['/services/aadhaar-to-pan', '/aadhaar-to-pan', '/services/pan-find'], true) ? 'active' : '' ?>" href="/services/aadhaar-to-pan"><i class="bi bi-search text-warning"></i><span>Aadhaar to PAN</span><span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span></a>
                <div class="wb-nav-header">Ration Card</div>
                <a class="wb-sidebar-link <?= $currentUri === '/services/ration-card' ? 'active' : '' ?>" href="/services/ration-card"><i class="bi bi-card-heading text-info"></i><span>Bina Otp New Ration Apply</span><span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/ration-card/list' ? 'active' : '' ?>" href="/services/ration-card/list"><i class="bi bi-list-check"></i><span>Ration Card List</span></a>
                <div class="wb-nav-header">Finance</div>
                <a class="wb-sidebar-link <?= $currentUri === '/wallet/topup' ? 'active' : '' ?>" href="/wallet/topup"><i class="bi bi-wallet2"></i><span>Wallet Recharge</span></a>
                <a class="wb-sidebar-link <?= $currentUri === '/partners' ? 'active' : '' ?>" href="/partners"><i class="bi bi-cash-stack"></i><span>PAN Commission &amp; Wallet</span></a>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/wallet/passbook') === 0 ? 'active' : '' ?>" href="/wallet/passbook">
                    <i class="bi bi-wallet2"></i>
                    <span>Wallet Passbook</span>
                </a>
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
                <?php if (!empty($headerPartnerKeys['has_any'])): ?>
                <div class="wb-nav-header">Developer API</div>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/partner/api-docs') === 0 ? 'active' : '' ?>" href="/partner/api-docs">
                    <i class="bi bi-code-square text-warning"></i>
                    <span>My API &amp; Docs</span>
                    <span class="badge bg-warning text-dark ms-auto" style="font-size: 0.65rem;">API</span>
                </a>
                <?php endif; ?>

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
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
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
                    <i class="bi bi-search text-warning"></i>
                    <span>Aadhaar to PAN</span>
                    <span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span>
                </a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/ration-card' ? 'active' : '' ?>" href="/services/ration-card">
                    <i class="bi bi-card-heading text-info"></i>
                    <span>Bina Otp New Ration Apply</span>
                    <span class="wb-new-blink"><span class="wb-new-blink-dot"></span>NEW</span>
                </a>
                <a class="wb-sidebar-link <?= $currentUri === '/services/ration-card/list' ? 'active' : '' ?>" href="/services/ration-card/list">
                    <i class="bi bi-list-check"></i>
                    <span>Ration Card List</span>
                </a>
                <a class="wb-sidebar-link <?= ($currentUri === '/applications' && $currentUri !== '/applications/new') ? 'active' : '' ?>" href="/applications">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Application List</span>
                </a>
                <div class="wb-nav-header">Finance</div>
                <a class="wb-sidebar-link <?= $currentUri === '/wallet/passbook' ? 'active' : '' ?>" href="/wallet/passbook">
                    <i class="bi bi-receipt"></i>
                    <span>Wallet Passbook</span>
                </a>
                <a class="wb-sidebar-link <?= $currentUri === '/wallet/topup' ? 'active' : '' ?>" href="/wallet/topup">
                    <i class="bi bi-qr-code-scan"></i>
                    <span>Top Up Wallet</span>
                </a>
                <div class="wb-nav-header">Account</div>
                <?php if (!empty($headerPartnerKeys['has_any'])): ?>
                <a class="wb-sidebar-link <?= strpos($currentUri, '/partner/api-docs') === 0 ? 'active' : '' ?>" href="/partner/api-docs">
                    <i class="bi bi-code-square text-warning"></i>
                    <span>My API &amp; Docs</span>
                    <span class="badge bg-warning text-dark ms-auto" style="font-size: 0.65rem;">API</span>
                </a>
                <?php endif; ?>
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
        <!-- Sleek Minimal Topbar -->
        <header class="wb-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="wb-topbar-toggle" id="wbSidebarToggle" aria-controls="wbSidebar" type="button" aria-label="Toggle navigation" title="Toggle Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="d-none d-md-flex align-items-center gap-2 fw-bold fs-6 ss24-topbar-brand">
                    <span class="ss24-topbar-dot"></span>
                    <span>SuperShop<span class="ss24-accent-24">24</span></span>
                    <span class="ss24-neon-pill-badge">LIVE</span>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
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
                <a href="/wallet/topup" class="btn btn-sm ss24-wallet-pill d-flex align-items-center gap-1.5 px-3 py-1.5 text-decoration-none" title="Wallet Recharge">
                    <i class="bi bi-wallet2"></i>
                    <span class="fw-bold topbar-balance-text" data-wallet-balance>₹<?= number_format($walletBalance, 2) ?></span>
                </a>

                <?php if ($currentRole === 'USER' && $activeMode === 'RETAILER'): ?>
                    <a href="/wallet/topup" class="btn btn-sm ss24-neon-cta px-3 py-1.5 fw-bold d-none d-sm-inline-flex align-items-center gap-1">
                        <i class="bi bi-plus-lg"></i>
                        <span>Top-Up</span>
                    </a>
                <?php endif; ?>

                <!-- Notification Bell Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-sm ss24-icon-pill position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications" aria-label="Notifications">
                        <i class="bi bi-bell-fill fs-6"></i>
                        <?php if ($unreadNotifsCount > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger ss24-notif-badge" style="font-size: 0.62rem;">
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
                    <button class="btn btn-sm ss24-user-pill px-2.5 py-1 fw-semibold d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
                        <span class="ss24-user-mini-avatar"><?= e(mb_strtoupper(mb_substr(trim($currentUser['name']),0,1))) ?></span>
                        <span class="d-none d-sm-inline text-dark"><?= e($currentUser['name']) ?></span>
                        <span class="ss24-role-chip"><?= e($profileBadge) ?></span>
                        <i class="bi bi-chevron-down small text-muted"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2">
                        <li><h6 class="dropdown-header"><?= e($currentUser['email'] ?: $currentUser['mobile']) ?></h6></li>
                        <li><a class="dropdown-item" href="/user/profile"><i class="bi bi-person me-2"></i> <?= e(__('profile')) ?></a></li>
                        <li><a class="dropdown-item" href="/wallet/topup"><i class="bi bi-qr-code me-2"></i> <?= e(__('topup_wallet')) ?></a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="/logout"><i class="bi bi-box-arrow-right me-2"></i> <?= e(__('logout')) ?></a></li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- Main Body Content -->
        <main class="container-fluid px-3 px-lg-4 py-3 flex-grow-1">
            <?php if (!empty($ss24Notice['enabled']) && $ss24Notice['text'] !== ''): ?>
                <?php $noticeHash = substr(md5($ss24Notice['badge'] . '|' . $ss24Notice['text']), 0, 12); ?>
                <div class="ss24-notice-bar ss24-notice-<?= e($ss24Notice['style']) ?> no-print mb-3" id="ss24NoticeBar" data-notice-hash="<?= e($noticeHash) ?>">
                    <span class="ss24-notice-badge">
                        <span class="ss24-notice-dot"></span>
                        <?= e($ss24Notice['badge']) ?>
                    </span>
                    <div class="ss24-notice-viewport">
                        <div class="ss24-notice-track">
                            <span><?= e($ss24Notice['text']) ?></span>
                        </div>
                    </div>
                    <button type="button" class="ss24-notice-close" aria-label="Hide notice" title="Hide notice" onclick="(function(){const el=document.getElementById('ss24NoticeBar');if(el){try{sessionStorage.setItem('ss24_hide_notice',el.dataset.noticeHash||'1');}catch(e){}el.remove();}})()">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <script>
                    try {
                        const nb = document.getElementById('ss24NoticeBar');
                        if (nb && sessionStorage.getItem('ss24_hide_notice') === nb.dataset.noticeHash) {
                            nb.remove();
                        }
                    } catch (e) {}
                </script>
            <?php endif; ?>

<?php else: ?>
    <!-- Non-authenticated Layout (Login / Register) -->
    <div class="wb-main-wrapper no-sidebar" id="wbMainWrapper">
        <header class="wb-public-nav ss24-public-nav d-flex align-items-center justify-content-between px-3 px-md-4 py-2 border-bottom">
            <a class="wb-brand ss24-brand-logo d-flex align-items-center gap-2 text-decoration-none" href="/">
                <img src="/assets/img/supershop24-logo.svg?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/img/supershop24-logo.svg') ?: time() ?>" alt="SuperShop24" class="ss24-logo-img" style="width: 38px; height: 38px;">
                <span class="fs-5 fw-bold text-white tracking-tight">SuperShop<span class="ss24-accent-24">24</span></span>
            </a>
            <div class="d-flex align-items-center gap-2">
                <?php if ($ss24WaHelpUrl !== ''): ?>
                    <a href="<?= e($ss24WaHelpUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm ss24-wa-nav-btn rounded-pill px-3 fw-bold d-inline-flex align-items-center gap-1" title="WhatsApp Help &amp; Support">
                        <i class="bi bi-whatsapp"></i>
                        <span class="d-none d-sm-inline">Help &amp; Support</span>
                    </a>
                <?php endif; ?>
                <?php if ($currentUri === '/'): ?>
                    <a href="/login" class="btn btn-sm ss24-neon-outline rounded-pill px-3 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i> <?= e(__('login')) ?>
                    </a>
                    <a href="/register" class="btn btn-sm ss24-neon-cta rounded-pill px-3 fw-bold shadow-sm">
                        <i class="bi bi-person-plus-fill me-1"></i> Register
                    </a>
                <?php elseif ($currentUri === '/login'): ?>
                    <a href="/register" class="btn btn-sm ss24-neon-cta rounded-pill px-3 fw-bold shadow-sm">
                        <i class="bi bi-person-plus-fill me-1"></i> Register Here
                    </a>
                <?php else: ?>
                    <a href="/login" class="btn btn-sm ss24-neon-outline rounded-pill px-3 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i> <?= e(__('login')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="<?= in_array($currentUri, ['/', '/login', '/register', '/forgot-password'], true) ? 'p-0 flex-grow-1 d-flex flex-column w-100' : 'container-fluid px-3 px-lg-4 py-4 flex-grow-1' ?>">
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
