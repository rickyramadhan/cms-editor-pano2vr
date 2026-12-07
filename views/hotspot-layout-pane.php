<?php
/**
 * Sub-tab "Posisi & ukuran hotspot" (tab Panorama Kalibrasi):
 * Memeriksa semua hotspot di seluruh panorama lokasi ini, memaskan posisi hotspot darat ke atas jalan/paving
 * (tidak nempel di tembok/semak), menyelaraskan sudut tilt darat & drone, serta menyesuaikan ukuran 3D (%)
 * sesuai jarak & lebar koridor jalan.
 *
 * Tombol utama "Perbaiki semua": sekali klik langsung analisis + simpan ke pano.xml (dengan cadangan & tombol Urungkan).
 * Tombol "Periksa dulu": tampilkan pratinjau Sebelum/Sesudah dulu sebelum disimpan.
 */
$hlay = $hlayState ?? null;
$hlayRules = [
    ['land', 'Hotspot darat', 'paskan ke tengah jalan/paving · ukuran 68–100%'],
    ['dg', 'Drone ke darat', 'tilt sesuai tinggi drone · ukuran 55–68%'],
    ['air', 'Drone', 'tilt sesuai selisih tinggi · ukuran 75–100%'],
];
?>
<section class="card section hcal" id="hlay">
    <div class="section-heading">
        <div><span class="step">PU</span><div><h2>Posisi &amp; Ukuran Hotspot</h2><p>Menyelaraskan arah, kemiringan (tilt), dan ukuran 3D semua hotspot di lokasi ini agar berdiri rapi di atas jalan/jalur dan proporsional dengan ruang panorama.</p></div></div>
        <?php if ($hlay !== null): ?>
        <div class="object-head-actions">
            <button type="button" class="oi-load-btn" id="hlayUndo" title="Kembalikan posisi &amp; ukuran hotspot sebelum perbaikan terakhir" <?= empty($hlay['undo']) ? 'disabled' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg><span>Urungkan</span><b class="oi-load-count" id="hlayUndoCount" <?= empty($hlay['undo']) ? 'hidden' : '' ?>><?= (int) ($hlay['undo']['count'] ?? 0) ?></b></button>
            <button type="button" class="oi-load-btn" id="hlayCancel" hidden><span>Batalkan</span></button>
            <button type="button" class="oi-load-btn" id="hlayScan" title="Analisis dan tampilkan pratinjau Sebelum/Sesudah tanpa langsung menyimpan"><span>Periksa dulu</span></button>
            <button type="button" class="save object-save" id="hlayApply" hidden disabled><span class="oi-save-label">Terapkan</span><b class="hcal-apply-count" id="hlayApplyCount">0</b></button>
            <button type="button" class="save object-save" id="hlayFixAll" title="Sekali klik: analisis semua panorama di lokasi ini lalu langsung perbaiki posisi &amp; ukuran hotspot"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/></svg><span class="oi-save-label">Perbaiki semua</span></button>
        </div>
        <?php endif; ?>
    </div>

<?php if ($hlay === null): ?>
    <div class="hcal-empty"><strong>Lokasi ini belum punya tur lokal.</strong><span>Pilih lokasi yang turnya sudah ada di sidebar untuk memperbaiki posisi dan ukuran hotspot.</span></div>
<?php else: ?>
    <div class="hcal-grid">
        <div class="hcal-stage-col">
            <div class="hcal-compare" id="hlayCompare" data-mode="single">
                <figure class="hcal-pane is-before" id="hlayPaneBefore" hidden>
                    <figcaption><b>Sebelum</b><span id="hlayCapBefore">posisi &amp; ukuran awal</span></figcaption>
                    <div class="hcal-stage">
                        <div class="hcal-frame-wrap" id="hlayFrameWrapB"><iframe id="hlayFrameB" title="Tur: posisi &amp; ukuran sebelum perbaikan" tabindex="-1" allow="autoplay; fullscreen" src="about:blank"></iframe></div>
                        <div class="hcal-cover" id="hlayCoverB" hidden><strong>Menyiapkan pembanding…</strong><span>Tur dimuat sekali lagi dengan kondisi sebelum perbaikan.</span></div>
                    </div>
                </figure>
                <figure class="hcal-pane is-after" id="hlayPaneAfter">
                    <figcaption id="hlayAfterCap" hidden><b>Sesudah</b><span id="hlayCapAfter">hasil perbaikan</span></figcaption>
                    <div class="hcal-stage" id="hlayStage">
                        <div class="hcal-frame-wrap" id="hlayFrameWrap">
                            <iframe id="hlayFrame" title="Tur untuk perbaikan posisi &amp; ukuran hotspot" tabindex="-1" allow="autoplay; fullscreen" src="about:blank"></iframe>
                        </div>
                        <div class="hcal-cover" id="hlayCover"><strong><?= e($hlay['name']) ?></strong><span>Tekan <b>Perbaiki semua</b> untuk langsung menyelaraskan semua hotspot di lokasi ini.</span></div>
                    </div>
                </figure>
            </div>
            <p class="hcal-hint" id="hlayHint">Menganalisis tampilan panorama (deteksi permukaan jalan/paving &amp; lebar jalur) serta jarak GPS/tinggi drone. Setiap perbaikan otomatis membuat cadangan <code>pano.xml</code> dan bisa dibatalkan dengan tombol <b>Urungkan</b>.</p>
        </div>
        <aside class="hcal-side" aria-label="Hasil perbaikan posisi dan ukuran">
            <ul class="hcal-kinds" aria-label="Aturan penyesuaian per jenis hotspot">
                <?php foreach ($hlayRules as [$key, $label, $note]): ?>
                <li><i class="hcal-dot k-<?= e($key) ?>" aria-hidden="true"></i><span><b><?= e($label) ?></b><small><?= e($note) ?></small></span></li>
                <?php endforeach; ?>
            </ul>
            <div class="hcal-status" id="hlayStatus" role="status" aria-live="polite">
                <p class="hcal-status-text" id="hlayStatusText">Tekan <b>Perbaiki semua</b> untuk sekali klik memperbaiki semua hotspot di lokasi ini, atau <b>Periksa dulu</b> bila ingin meninjau sebelum disimpan.</p>
                <div class="hcal-bar" id="hlayBar" hidden><i id="hlayBarFill"></i></div>
            </div>
            <div class="hcal-result" id="hlayResult" hidden></div>
        </aside>
    </div>
    <div class="voice-progress oi-toast" id="hlayProgress" data-cms-toast="only" role="status" aria-live="polite"></div>
    <script type="application/json" id="hlayState"><?= json_encode($hlay + [
        'calVer' => (int) @filemtime(__DIR__ . '/../assets/js/hotspot-calibration-engine.js'),
        'engineVer' => (int) @filemtime(__DIR__ . '/../assets/js/hotspot-layout-engine.js'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script src="assets/js/hotspot-layout.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/hotspot-layout.js') ?>" defer></script>
<?php endif; ?>
</section>
