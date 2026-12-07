<?php
/**
 * Tab "Panorama Kalibrasi": tiga sub-tab.
 *   hotspot  Hotspot bertabrakan: geser hotspot yang saling menimpa (views/hotspot-calibration-pane.php)
 *   blur     Blur privasi: wajah, plat nomor, papan reklame di tile panorama (views/panorama-blur-pane.php)
 *   layout   Posisi & ukuran hotspot: paskan arah ke jalan/permukaan & sesuaikan ukuran 3D otomatis (views/hotspot-layout-pane.php)
 * Pilihan diingat di sesi ($kalSub, index.php), jadi pindah lokasi tetap di sub-tab yang sama.
 */
$kalSub = in_array($kalSub ?? 'hotspot', ['hotspot', 'blur', 'layout'], true) ? $kalSub : 'hotspot';
$kalHref = static fn(string $sub): string => '?tab=kalibrasi&amp;lokasi=' . e($selectedId) . '&amp;kal=' . $sub;
?>
<nav class="oi-subtabs pk-subtabs" aria-label="Jenis kalibrasi panorama">
    <a href="<?= $kalHref('hotspot') ?>" class="<?= $kalSub === 'hotspot' ? 'is-on' : '' ?>" <?= $kalSub === 'hotspot' ? 'aria-current="page"' : '' ?>><i data-lucide="crosshair" aria-hidden="true"></i>Hotspot bertabrakan</a>
    <a href="<?= $kalHref('blur') ?>" class="<?= $kalSub === 'blur' ? 'is-on' : '' ?>" <?= $kalSub === 'blur' ? 'aria-current="page"' : '' ?>><i data-lucide="scan-face" aria-hidden="true"></i>Blur wajah, plat &amp; reklame</a>
    <a href="<?= $kalHref('layout') ?>" class="<?= $kalSub === 'layout' ? 'is-on' : '' ?>" <?= $kalSub === 'layout' ? 'aria-current="page"' : '' ?>><i data-lucide="compass" aria-hidden="true"></i>Posisi &amp; ukuran hotspot</a>
</nav>
<?php
if ($kalSub === 'blur') require __DIR__ . '/panorama-blur-pane.php';
elseif ($kalSub === 'layout') require __DIR__ . '/hotspot-layout-pane.php';
else require __DIR__ . '/hotspot-calibration-pane.php';
?>
