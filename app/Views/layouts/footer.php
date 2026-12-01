</main>

    <!-- Compact Clean Footer -->
    <footer class="bg-white border-top py-2 px-3 px-lg-4 mt-auto">
        <div class="d-flex flex-wrap align-items-center justify-content-between text-muted small">
            <div>
                <span class="fw-semibold text-dark"><i class="bi bi-shield-check text-warning me-1"></i> Welcome Bihar</span>
                <span class="mx-2">&bull;</span>
                <span>District & Block Citizen Services Data Portal</span>
            </div>
            <div>
                <span>&copy; <?= date('Y') ?> Welcome Bihar. All Rights Reserved.</span>
            </div>
        </div>
    </footer>
</div><!-- /.wb-main-wrapper -->
</div><!-- /.wb-wrapper -->

<!-- Bootstrap 5.3 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Custom Application JS -->
<script src="/assets/js/app.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/app.js') ?: time() ?>"></script>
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

</body>
</html>
