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
    try { current = localStorage.getItem('ss24_theme_v2') || 'dark'; } catch (e) {}
    applyUi(current);

    if (btn) {
        btn.addEventListener('click', function () {
            const next = root.classList.contains('ss24-neon-dark') ? 'light' : 'dark';
            try { localStorage.setItem('ss24_theme_v2', next); } catch (e) {}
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

<?php if (!empty($ss24WaHelpUrl)): ?>
<a href="<?= e($ss24WaHelpUrl) ?>"
   target="_blank"
   rel="noopener noreferrer"
   class="ss24-wa-float no-print"
   title="Help &amp; Support on WhatsApp - SuperShop24"
   aria-label="Help &amp; Support on WhatsApp">
    <span class="ss24-wa-pulse"></span>
    <i class="bi bi-whatsapp"></i>
    <span class="ss24-wa-label">Help &amp; Support</span>
</a>
<?php endif; ?>

</body>
</html>
