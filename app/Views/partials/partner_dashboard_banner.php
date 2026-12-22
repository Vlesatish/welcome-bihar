<?php
declare(strict_types=1);

/**
 * Compact Partner API Access notice shown on Retailer/Distributor dashboards when linked keys exist.
 * Relies on `$headerPartnerKeys` initialized in layouts/header.php.
 */
$pk = is_array($headerPartnerKeys ?? null) ? $headerPartnerKeys : ['pan_keys' => [], 'ration_keys' => [], 'has_any' => false];
if (!empty($pk['has_any'])):
    $panCount = count($pk['pan_keys']);
    $rcCount = count($pk['ration_keys']);
    $servicesText = [];
    if ($panCount > 0) $servicesText[] = "New PAN Card API ({$panCount} Key" . ($panCount > 1 ? 's' : '') . ')';
    if ($rcCount > 0) $servicesText[] = "Ration Card API ({$rcCount} Key" . ($rcCount > 1 ? 's' : '') . ')';
?>
<div class="alert alert-warning border-warning-subtle rounded-3 py-2.5 px-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2 shadow-2xs" style="background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);">
    <div class="d-flex align-items-center gap-2.5">
        <span class="d-inline-flex align-items-center justify-content-center rounded-2 bg-warning text-dark fw-bold" style="width:36px;height:36px;font-size:1.1rem;">
            <i class="bi bi-plug-fill"></i>
        </span>
        <div>
            <div class="fw-bold text-dark small">Partner API Access Enabled — <?= e(implode(' & ', $servicesText)) ?></div>
            <div class="text-muted" style="font-size: 0.76rem;">Aap apni website se direct entry bhejne ke liye apni API Key, JSON / PHP Sample Code aur Webhook yahan dekh sakte hain.</div>
        </div>
    </div>
    <a href="/partner/api-docs" class="btn btn-sm btn-dark fw-bold px-3">
        <i class="bi bi-code-slash text-warning me-1"></i>View My API Key &amp; Code
    </a>
</div>
<?php endif; ?>
