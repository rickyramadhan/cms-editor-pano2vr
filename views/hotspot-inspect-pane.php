<?php
/**
 * Menu "AI Hotspot": Inspeksi Penitikan (docs/inspeksi-penitikan.md).
 * Data: hotspot-inspect.php (pemeriksaan mesin + catatan inspektur AI). Tampilan & aksi: assets/js/hotspot-inspect.js.
 * Perbaikan disimpan lewat hotspot-editor-save.php (heApply: validasi, cadangan pano.xml, memori posisi).
 */
$hi = $hiState ?? null;
?>
<section class="card section hi" id="hi">
    <div class="section-heading">
        <div><span class="step">AI</span><div><h2>AI Hotspot · Inspeksi Penitikan</h2><p>Memeriksa apakah hotspot membuat pengunjung berjalan dari ruang ke ruang: arah sesuai GPS dan foto, ada jalan balik, judul sesuai tujuan, tidak menumpuk, dan ukurannya pas di desktop maupun HP.</p></div></div>
        <?php if ($hi !== null): ?><div class="object-head-actions"><button type="button" class="pin-btn" id="hiReload"><i data-lucide="refresh-cw" aria-hidden="true"></i>Periksa ulang</button><button type="button" class="pin-btn is-primary" id="hiApplyAll" hidden><i data-lucide="wand-sparkles" aria-hidden="true"></i>Terapkan semua usulan inspektur</button></div><?php endif; ?>
    </div>
    <?php if ($hi === null): ?>
        <p class="hi-empty">Pilih lokasi yang punya tur (pano.xml) di daftar kiri.</p>
    <?php else: ?>
        <div class="hi-summary" id="hiSummary"><div class="hi-score"><b id="hiScore">–</b><small>lulus</small></div><div class="hi-counts" id="hiCounts"></div></div>
        <div class="hi-toolbar">
            <div class="hi-filters" id="hiFilters" role="tablist" aria-label="Saring hotspot"></div>
            <input type="search" id="hiFind" placeholder="Cari panorama / judul…" aria-label="Cari">
        </div>
        <div class="hi-body">
            <nav class="hi-list" id="hiList" aria-label="Panorama dan hotspot"><p class="hi-loading">Memeriksa penitikan…</p></nav>
            <article class="hi-detail" id="hiDetail"><p class="hi-hint">Pilih hotspot di daftar untuk melihat kartu perjalanan, catatan inspektur, dan pratinjau desktop / HP.</p></article>
        </div>
        <script type="application/json" id="hiState"><?= json_encode($hi + ['engineVer' => (int) @filemtime(__DIR__ . '/../assets/js/hotspot-calibration-engine.js')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
        <link rel="stylesheet" href="assets/css/hotspot-inspect.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/hotspot-inspect.css') ?>">
        <script src="assets/js/hotspot-inspect.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/hotspot-inspect.js') ?>" defer></script>
    <?php endif; ?>
</section>
