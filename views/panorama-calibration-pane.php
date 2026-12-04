<?php
/**
 * Tab "Panorama Kalibrasi": dua sub-tab.
 *   hotspot  Hotspot bertabrakan: geser hotspot yang saling menimpa (views/hotspot-calibration-pane.php)
 *   blur     Blur privasi: wajah, plat nomor, papan reklame di tile panorama (views/panorama-blur-pane.php)
 * Pilihan diingat di sesi ($kalSub, index.php), jadi pindah lokasi tetap di sub-tab yang sama.
 */
$kalSub = ($kalSub ?? 'hotspot') === 'blur' ? 'blur' : 'hotspot';
$kalHref = static fn(string $sub): string => '?tab=kalibrasi&amp;lokasi=' . e($selectedId) . '&amp;kal=' . $sub;
?>
<nav class="oi-subtabs pk-subtabs" aria-label="Jenis kalibrasi panorama">
    <a href="<?= $kalHref('hotspot') ?>" class="<?= $kalSub === 'hotspot' ? 'is-on' : '' ?>" <?= $kalSub === 'hotspot' ? 'aria-current="page"' : '' ?>><i data-lucide="crosshair" aria-hidden="true"></i>Hotspot bertabrakan</a>
    <a href="<?= $kalHref('blur') ?>" class="<?= $kalSub === 'blur' ? 'is-on' : '' ?>" <?= $kalSub === 'blur' ? 'aria-current="page"' : '' ?>><i data-lucide="scan-face" aria-hidden="true"></i>Blur wajah, plat &amp; reklame</a>
</nav>
<?php require __DIR__ . ($kalSub === 'blur' ? '/panorama-blur-pane.php' : '/hotspot-calibration-pane.php'); ?>
