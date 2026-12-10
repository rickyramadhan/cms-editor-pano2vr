<link rel="stylesheet" href="assets/css/hotspot-connect.css?v=<?= filemtime(__DIR__ . '/../assets/css/hotspot-connect.css') ?>">
<dialog class="ac-dialog" id="acDialog" aria-labelledby="acTitle">
    <header><div><div class="ac-title-row"><h3 id="acTitle">Auto Hotspot Connect</h3><button type="button" class="ac-map-open" id="acMapOpen" disabled aria-haspopup="dialog" title="Buka peta jalur"><svg viewBox="0 0 120 40" aria-hidden="true"></svg><span><strong>Peta jalur</strong><small>Menunggu pemeriksaan</small></span></button></div><p>Periksa jalan balik, sambungkan panorama drone ke darat di bawahnya, dan isi judul hotspot yang kosong.</p></div><button type="button" class="translate" data-ac-close>Tutup</button></header>
    <div class="ac-controls"><span class="ac-controls-label">Jarak GPS maksimum</span><label>Darat ke darat <input type="number" id="acRadius" min="1" max="1000" step="1" value="80"> m</label><label>Drone ke darat <input type="number" id="acRadiusAir" min="1" max="2000" step="1" value="250"> m</label><button type="button" class="translate" id="acScan">Periksa ulang</button></div>
    <div class="ac-status"><span id="acStatus" role="status"></span><progress id="acProgress" max="1"></progress></div>
    <div class="ac-list" id="acList" aria-label="Progres per panorama"></div>
    <footer><label><input type="checkbox" id="acAll" disabled> Pilih semua</label><button type="button" class="save" id="acApply" disabled>Simpan pilihan ke pano.xml</button></footer>
</dialog>
<dialog class="ac-map-dialog" id="acMapDialog" aria-labelledby="acMapTitle">
    <header><div><h3 id="acMapTitle">Peta jalur panorama</h3><p class="ac-map-status" role="status"></p></div><button type="button" data-map-close>Tutup</button></header>
    <div class="ac-map-body">
        <div class="ac-map-stage">
            <svg class="ac-map-svg" aria-label="Peta panorama: titik = panorama, garis = hotspot"></svg>
            <div class="ac-map-tools"><button type="button" data-map-zoom="in" aria-label="Perbesar">+</button><button type="button" data-map-zoom="out" aria-label="Perkecil">&minus;</button><button type="button" data-map-fit>Pas</button></div>
            <div class="ac-map-tip" hidden></div>
            <p class="ac-map-scale" hidden>Skala diringkas: titik yang jauh digambar lebih dekat ke tengah, arahnya tetap. Jarak sebenarnya ada di rute.</p>
        </div>
        <aside class="ac-map-side">
            <label>Dari <select data-map-from></select></label>
            <label>Ke <select data-map-to></select></label>
            <div class="ac-map-info" aria-live="polite"></div>
            <div class="ac-map-legend" aria-label="Keterangan peta">
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><circle cx="14" cy="6" r="4.5" class="ac-map-dot"/></svg>Panorama darat</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><path d="M14 0.5L19.5 6L14 11.5L8.5 6Z" class="ac-map-dot"/></svg>Panorama drone</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><circle cx="14" cy="6" r="4.5" class="ac-map-dot" data-legend="split"/></svg>Terpisah dari jalur utama</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><line x1="1" y1="6" x2="27" y2="6" class="ac-map-edge"/></svg>Hotspot yang sudah ada</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><line x1="1" y1="6" x2="27" y2="6" class="ac-map-edge" data-kind="new"/></svg>Usulan yang dicentang</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><line x1="1" y1="6" x2="27" y2="6" class="ac-map-edge" data-kind="journey"/></svg>Penghubung jalur</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><line x1="1" y1="6" x2="19" y2="6" class="ac-map-edge"/><path d="M27 6L19 2L19 10Z" class="ac-map-arrow"/></svg>Hanya satu arah</div>
            </div>
        </aside>
    </div>
</dialog>
<dialog class="ac-map-dialog" id="acViewMapDialog" aria-labelledby="acViewMapTitle">
    <header><div><h3 id="acViewMapTitle">Peta koneksi penitikan</h3><p class="ac-map-status" role="status"></p></div><button type="button" data-map-close>Tutup</button></header>
    <div class="ac-map-body">
        <div class="ac-map-stage">
            <svg class="ac-map-svg" aria-label="Peta koneksi: titik = panorama, garis = hotspot yang sudah ada di pano.xml"></svg>
            <div class="ac-map-tools"><button type="button" data-map-zoom="in" aria-label="Perbesar">+</button><button type="button" data-map-zoom="out" aria-label="Perkecil">&minus;</button><button type="button" data-map-fit>Pas</button></div>
            <div class="ac-map-tip" hidden></div>
            <p class="ac-map-scale" hidden>Skala diringkas: titik yang jauh digambar lebih dekat ke tengah, arahnya tetap. Jarak sebenarnya ada di rute.</p>
        </div>
        <aside class="ac-map-side">
            <label>Dari <select data-map-from></select></label>
            <label>Ke <select data-map-to></select></label>
            <div class="ac-map-info" aria-live="polite"></div>
            <div class="ac-map-legend" aria-label="Keterangan peta">
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><circle cx="14" cy="6" r="4.5" class="ac-map-dot"/></svg>Panorama darat</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><path d="M14 0.5L19.5 6L14 11.5L8.5 6Z" class="ac-map-dot"/></svg>Panorama drone</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><circle cx="14" cy="6" r="4.5" class="ac-map-dot" data-legend="split"/></svg>Terpisah dari jalur utama</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><circle cx="14" cy="6" r="4" class="ac-map-dot" data-legend="empty"/></svg>Belum punya hotspot keluar</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><line x1="1" y1="6" x2="27" y2="6" class="ac-map-edge"/></svg>Hotspot penitikan</div>
                <div><svg viewBox="0 0 28 12" aria-hidden="true"><line x1="1" y1="6" x2="19" y2="6" class="ac-map-edge"/><path d="M27 6L19 2L19 10Z" class="ac-map-arrow"/></svg>Hanya satu arah</div>
            </div>
        </aside>
    </div>
</dialog>
<script type="application/json" id="acState"><?= json_encode([
    'project' => $activeProject['id'], 'location' => $auditId, 'csrf' => $_SESSION['cms_csrf'],
    'names' => (object) $smartSceneNames, 'panoramas' => $hotspotLiveState['panoramas'] ?? []
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script type="module" src="assets/js/hotspot-connect.mjs?v=<?= filemtime(__DIR__ . '/../assets/js/hotspot-connect.mjs') ?>"></script>
<script type="module" src="assets/js/hotspot-connect-view.mjs?v=<?= filemtime(__DIR__ . '/../assets/js/hotspot-connect-view.mjs') ?>"></script>
