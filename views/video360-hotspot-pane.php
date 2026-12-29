<?php
/** Tab "Video 360" › Hotspot di Panorama: ikon video 360 yang bisa digeser di panorama tur (includes/video360-hotspots.php, assets/js/video360-hotspots.js). */
$v3h = $video360HotspotState ?? null;
if ($v3h === null) return;
if (isset($v3h['error'])): ?>
<section class="card section v3h"><div class="v3h-empty-note">Editor hotspot Video 360 tidak dapat dimuat: <?= e($v3h['error']) ?></div></section>
<?php return; endif;
$v3hTour = null;
foreach ($v3h['tours'] as $v3hCandidate) if ($v3hCandidate['id'] === $v3h['selected']) { $v3hTour = $v3hCandidate; break; }
$v3hLokasi = ($v3h['mode'] ?? 'semua') === 'lokasi';   // tab Video › sub-tab Video 360: lokasi mengikuti lokasi CMS yang dibuka
?>
<?php if ($v3h['markerCss'] !== ''): ?><link rel="stylesheet" href="<?= e($v3h['markerCss']) ?>"><?php endif; ?>
<link rel="stylesheet" href="assets/css/video360-hotspots.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/video360-hotspots.css') ?>">
<section class="card section v3h<?= $v3h['markerCss'] === '' ? ' no-kitcss' : '' ?><?= $v3hLokasi ? ' is-lokasi' : '' ?>" id="v3h">
    <div class="section-heading">
        <?php if ($v3hLokasi): ?>
        <div><span class="step">360</span><div><h2>Video 360 di <?= e($v3hTour['name'] ?? $v3h['selected']) ?></h2><p>Daftar video 360 di lokasi ini beserta panorama tempat masing-masing dipasang. Klik video untuk membuka panoramanya, seret ikonnya untuk memindahkan, lalu Simpan.</p></div></div>
        <?php else: ?>
        <div><span class="step">HS</span><div><h2>Hotspot Video 360 di Panorama</h2><p>Tempatkan ikon video di panorama tur. Pengunjung mengetuknya untuk memutar video 360 layar penuh, lalu menutupnya dengan tombol X. Seret ikon untuk memindahkannya.</p></div></div>
        <?php endif; ?>
        <div class="object-head-actions"><button type="button" class="save object-save" id="v3hSave" title="Simpan hotspot Video 360 (Ctrl+S)" disabled><span class="oi-save-label">Simpan</span><kbd>Ctrl+S</kbd></button></div>
    </div>
    <?php if (!$v3h['runtime']): ?><p class="v3h-warn">Front-end tur project ini belum menggambar hotspot Video 360 (baru tersedia di UI Badung, <code>js/video360-spots.js</code>). Hotspot tetap tersimpan, tetapi belum tampil di tur.</p><?php endif; ?>
    <?php $v3hListIds = (array) ($v3h['lists'][$v3h['selected']] ?? []); if ($v3hListIds !== []): $v3hListNames = array_map(static fn($id): string => trim((string) (((array) (((array) $v3h['data']['videos'])[$id] ?? []))['title']['id'] ?? '')) ?: (string) $id, $v3hListIds); ?>
    <p class="v3h-note v3h-listnote"><b><?= count($v3hListIds) ?> video</b> di lokasi ini dibuka lewat tombol Video 360 di kanan atas tur, tanpa ikon di panorama: <?= e(implode(', ', $v3hListNames)) ?>.</p>
    <?php endif; ?>
    <div class="v3h-grid">
        <div class="v3h-main">
            <div class="v3h-pick">
                <label<?= $v3hLokasi ? ' hidden' : '' ?>><span>Lokasi</span><select id="v3hTour"><?php foreach ($v3h['tours'] as $v3hT): $v3hN = count((array) ($v3h['data']['spots']->{$v3hT['id']} ?? [])); ?><option value="<?= e($v3hT['id']) ?>"<?= $v3hT['id'] === $v3h['selected'] ? ' selected' : '' ?>><?= e($v3hT['name']) ?><?= $v3hN ? ' · ' . $v3hN . ' video' : '' ?></option><?php endforeach; ?></select></label>
                <label><span>Panorama</span><select id="v3hNode" data-pano-thumbs><?php foreach ((array) ($v3hTour['nodes'] ?? []) as $v3hNode): ?><option value="<?= e($v3hNode['id']) ?>" data-thumb="<?= e($v3hNode['thumb']) ?>" data-sub="<?= e($v3hNode['id']) ?>"><?= e($v3hNode['name'] !== '' ? $v3hNode['name'] : $v3hNode['id']) ?></option><?php endforeach; ?></select></label>
            </div>
            <div class="v3h-stage" id="v3hStage">
                <div class="v3h-pano" id="v3hPano"></div>
                <div class="v3h-empty" id="v3hEmpty" hidden></div>
                <div class="v3h-loading" id="v3hLoading">Memuat panorama…</div>
                <div class="v3h-cross" aria-hidden="true"></div>
            </div>
            <p class="v3h-hint" id="v3hHint">Seret ikon video untuk memindahkannya, lalu tekan Simpan.</p>
        </div>
        <aside class="v3h-side" aria-label="Hotspot Video 360">
            <form class="v3h-add" id="v3hAdd" autocomplete="off">
                <h3>Tambah di panorama ini</h3>
                <div class="v3h-add-row">
                    <label><span>Video</span><select id="v3hAddVideo"></select></label>
                    <button type="submit" class="oi-load-secondary">Tambah</button>
                </div>
                <p class="v3h-note">Ikon dipasang di tengah tampilan (tanda +). Arahkan panorama dulu ke tempat video direkam.</p>
            </form>
            <h3 class="v3h-side-title" id="v3hHereTitle">Video 360 di lokasi ini</h3>
            <div class="v3h-list" id="v3hList"></div>
            <div class="v3h-detail-box" id="v3hDetail"></div>
            <?php if ($v3hLokasi): ?>
            <p class="v3h-note">Video di lokasi lain: pilih lokasinya di daftar lokasi CMS, atau lihat semuanya di <a href="?tab=video360&amp;lokasi=<?= e($v3h['selected']) ?>">tab Video 360</a>.</p>
            <?php else: ?>
            <details class="v3h-all" id="v3hAllBox" open>
                <summary>Semua hotspot <b id="v3hAllCount">0</b></summary>
                <div class="v3h-all-list" id="v3hAll"></div>
            </details>
            <?php endif; ?>
        </aside>
    </div>
    <div class="voice-progress oi-toast" id="v3hProgress" data-cms-toast="only" role="status" aria-live="polite"></div>
    <script type="application/json" id="v3hState"><?= json_encode($v3h, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script src="assets/js/video360-hotspots.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/video360-hotspots.js') ?>" defer></script>
</section>
