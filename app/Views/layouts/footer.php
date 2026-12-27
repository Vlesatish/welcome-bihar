</main>

    <!-- Compact Clean Footer -->
    <footer class="ss24-footer bg-white border-top py-2 px-3 px-lg-4 mt-auto">
        <div class="d-flex flex-wrap align-items-center justify-content-between text-muted small">
            <div>
                <span class="fw-semibold text-dark ss24-footer-brand"><i class="bi bi-lightning-charge-fill text-info me-1"></i> SuperShop<span class="ss24-accent-24">24</span></span>
                <span class="mx-2">&bull;</span>
                <span>Digital Seva &amp; Citizen Services Portal</span>
            </div>
            <div>
                <span>&copy; <?= date('Y') ?> SuperShop24. All Rights Reserved.</span>
            </div>
        </div>
    </footer>
</div><!-- /.wb-main-wrapper -->
</div><!-- /.wb-wrapper -->

<!-- Bootstrap 5.3 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Custom Application JS -->
<script src="/assets/js/app.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/app.js') ?: time() ?>"></script>
<script>
(function () {
    const btn = document.getElementById('ss24ThemeToggle');
    const icon = document.getElementById('ss24ThemeIcon');
    const label = document.getElementById('ss24ThemeLabel');
    const root = document.documentElement;

    function applyUi(mode) {
        const isDark = mode === 'dark';
        root.setAttribute('data-ss24-theme', isDark ? 'dark' : 'light');
        root.classList.toggle('ss24-neon-dark', isDark);
        root.classList.toggle('ss24-neon-light', !isDark);
        if (icon) {
            icon.className = isDark ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars-fill text-info';
        }
        if (label) {
            label.textContent = isDark ? 'Light' : 'Neon';
        }
    }

    let current = 'dark';
    try { current = localStorage.getItem('ss24_theme') || 'dark'; } catch (e) {}
    applyUi(current);

    if (btn) {
        btn.addEventListener('click', function () {
            const next = root.classList.contains('ss24-neon-dark') ? 'light' : 'dark';
            try { localStorage.setItem('ss24_theme', next); } catch (e) {}
            applyUi(next);
        });
    }
})();
</script>
<?php
    $footerUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '/';
    $needsUtiCrop = \App\Services\AuthService::check() && (
        str_starts_with($footerUri, '/services/pan-card') ||
        str_starts_with($footerUri, '/applications') ||
        str_starts_with($footerUri, '/admin/applications') ||
        str_starts_with($footerUri, '/admin/dashboard')
    );
?>
<?php if ($needsUtiCrop): ?>
<!-- UTI PSA Photo & Signature Cropping Engine -->
<script src="/assets/js/uti_crop_tool.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/uti_crop_tool.js') ?: time() ?>"></script>
<?php require __DIR__ . '/uti_crop_modal.php'; ?>
<?php endif; ?>

<?php
    $waSupportEnabled = true;
    $waSupportPhone = '';
    $waSupportMsg = 'Hello SuperShop24 Support, mujhe portal help chahiye.';
    try {
        $fDb = \App\Config\Database::getConnection();
        $fRows = $fDb->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('support_whatsapp_enabled','support_whatsapp_number','support_whatsapp_message','support_phone')")->fetchAll(\PDO::FETCH_KEY_PAIR);
        if (isset($fRows['support_whatsapp_enabled'])) {
            $waSupportEnabled = ((string)$fRows['support_whatsapp_enabled'] === '1');
        }
        $rawWaNum = trim((string)($fRows['support_whatsapp_number'] ?? ''));
        if ($rawWaNum === '') {
            $rawWaNum = trim((string)($fRows['support_phone'] ?? ''));
        }
        $waDigits = preg_replace('/\D+/', '', $rawWaNum);
        if (strlen($waDigits) === 10) {
            $waDigits = '91' . $waDigits;
        }
        if (strlen($waDigits) >= 10 && strlen($waDigits) <= 15) {
            $waSupportPhone = $waDigits;
        }
        if (!empty(trim((string)($fRows['support_whatsapp_message'] ?? '')))) {
            $waSupportMsg = trim((string)$fRows['support_whatsapp_message']);
        }
    } catch (\Throwable $e) {}
?>
<?php if ($waSupportEnabled && $waSupportPhone !== ''): ?>
<a href="https://wa.me/<?= e($waSupportPhone) ?>?text=<?= rawurlencode($waSupportMsg) ?>"
   target="_blank"
   rel="noopener noreferrer"
   class="ss24-wa-float no-print"
   title="WhatsApp Support - SuperShop24"
   aria-label="WhatsApp Support">
    <span class="ss24-wa-pulse"></span>
    <i class="bi bi-whatsapp"></i>
    <span class="ss24-wa-label">Helpdesk</span>
</a>
<?php endif; ?>

</body>
</html>
