<?php
/**
 * Sub-tab "Posisi & ukuran hotspot" (tab Panorama Kalibrasi):
 * Sekali klik ("Perbaiki semua") untuk menyelaraskan seluruh lokasi sekaligus:
 *   1. Deteksi jalan/paving 360° dari cubemap panorama & anti-tabrak (>= 12°),
 *   2. Ukuran 3D proporsional (70–95% darat sesuai lebar jalur, 55–65% drone ke darat),
 *   3. Set as View (arah tiba hotspot@target) + tampilan awal (<view><start>) FoV lega 126°/135° agar hotspot lanjutan langsung tampak,
 *   4. Perapian judul otomatis (hapus angka akhiran, typo umum, & Unnamed/default).
 *
 * Semua perubahan disimpan dengan cadangan pano.xml, memori CMS, cache ?ts=, dan tombol Urungkan 1 klik.
 */
$hlay = $hlayState ?? null;
$hlayOpts = [
    ['pos', 'hlayOptPos', 'land', 'Posisi jalan & anti-tabrak', 'deteksi jalur 360° dari cubemap · pisahkan jarak ≥12°'],
    ['size', 'hlayOptSize', 'dg', 'Ukuran 3D proporsional', '70–95% darat sesuai lebar jalur · 55–65% drone ke darat'],
    ['views', 'hlayOptViews', 'air', 'Set as View & FoV lega', 'FoV 126°/135° · langsung menghadap hotspot lanjutan'],
    ['titles', 'hlayOptTitles', 'oi', 'Rapikan judul bermasalah', 'hapus angka akhiran, perbaiki typo & Unnamed/default'],
];
?>
<section class="card section hcal" id="hlay">
    <div class="section-heading">
        <div><span class="step">PU</span><div><h2>Posisi, Ukuran &amp; Arah Tiba Hotspot</h2><p>Sekali klik untuk merapikan seluruh panorama lokasi ini: posisi hotspot di atas jalan, ukuran 3D proporsional, arah tiba (<em>Set as View</em>) FoV lega, anti-tabrak, serta perapian judul.</p></div></div>
        <?php if ($hlay !== null): ?>
        <div class="object-head-actions">
            <button type="button" class="oi-load-btn" id="hlayUndo" title="Kembalikan posisi, ukuran, arah tiba, &amp; judul sebelum perbaikan terakhir" <?= empty($hlay['undo']) ? 'disabled' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg><span>Urungkan</span><b class="oi-load-count" id="hlayUndoCount" <?= empty($hlay['undo']) ? 'hidden' : '' ?>><?= (int) ($hlay['undo']['count'] ?? 0) ?></b></button>
            <button type="button" class="oi-load-btn" id="hlayCancel" hidden><span>Batalkan</span></button>
            <button type="button" class="oi-load-btn" id="hlayScan" title="Analisis dan tampilkan pratinjau Sebelum/Sesudah tanpa langsung menyimpan"><span>Periksa dulu</span></button>
            <button type="button" class="save object-save" id="hlayApply" hidden disabled><span class="oi-save-label">Terapkan</span><b class="hcal-apply-count" id="hlayApplyCount">0</b></button>
            <button type="button" class="save object-save" id="hlayFixAll" title="Sekali klik: analisis seluruh panorama di lokasi ini lalu langsung perbaiki posisi, ukuran, arah tiba, dan judul hotspot"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/></svg><span class="oi-save-label">Perbaiki semua</span></button>
        </div>
        <?php endif; ?>
    </div>

<?php if ($hlay === null): ?>
    <div class="hcal-empty"><strong>Lokasi ini belum punya tur lokal.</strong><span>Pilih lokasi yang turnya sudah ada di sidebar untuk memperbaiki posisi, ukuran, dan arah tiba hotspot.</span></div>
<?php else: ?>
    <div class="hcal-grid">
        <div class="hcal-stage-col">
            <div class="hcal-compare" id="hlayCompare" data-mode="single">
                <figure class="hcal-pane is-before" id="hlayPaneBefore" hidden>
                    <figcaption><b>Sebelum</b><span id="hlayCapBefore">kondisi awal</span></figcaption>
                    <div class="hcal-stage">
                        <div class="hcal-frame-wrap" id="hlayFrameWrapB"><iframe id="hlayFrameB" title="Tur: kondisi hotspot sebelum perbaikan" tabindex="-1" allow="autoplay; fullscreen" src="about:blank"></iframe></div>
                        <div class="hcal-cover" id="hlayCoverB" hidden><strong>Menyiapkan pembanding…</strong><span>Tur dimuat sekali lagi dengan kondisi sebelum perbaikan.</span></div>
                    </div>
                </figure>
                <figure class="hcal-pane is-after" id="hlayPaneAfter">
                    <figcaption id="hlayAfterCap" hidden><b>Sesudah</b><span id="hlayCapAfter">hasil perbaikan</span></figcaption>
                    <div class="hcal-stage" id="hlayStage">
                        <div class="hcal-frame-wrap" id="hlayFrameWrap">
                            <iframe id="hlayFrame" title="Tur untuk perbaikan posisi, ukuran, &amp; arah tiba hotspot" tabindex="-1" allow="autoplay; fullscreen" src="about:blank"></iframe>
                        </div>
                        <div class="hcal-cover" id="hlayCover"><strong><?= e($hlay['name']) ?></strong><span>Tekan <b>Perbaiki semua</b> untuk sekali klik menyelaraskan seluruh hotspot &amp; arah pandang di lokasi ini.</span></div>
                    </div>
                </figure>
            </div>
            <p class="hcal-hint" id="hlayHint">Membaca langsung tile cubemap 360° (cepat &amp; akurat), menyelaraskan posisi ke jalan, mengatur ukuran 3D, dan menyetel <em>Set as View</em> FoV lega (126° darat / 135° drone). Cadangan <code>pano.xml</code> dibuat otomatis dan bisa dikembalikan lewat tombol <b>Urungkan</b>.</p>
        </div>
        <aside class="hcal-side" aria-label="Pengaturan dan hasil perbaikan">
            <ul class="hcal-kinds" aria-label="Fitur yang dijalankan saat Perbaiki semua">
                <?php foreach ($hlayOpts as [$optKey, $id, $dot, $label, $note]): ?>
                <li>
                    <label for="<?= e($id) ?>" style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;width:100%">
                        <input type="checkbox" id="<?= e($id) ?>" data-opt="<?= e($optKey) ?>" checked style="margin-top:3px;accent-color:var(--accent,#0f766e)">
                        <i class="hcal-dot k-<?= e($dot) ?>" aria-hidden="true" style="margin-top:5px"></i>
                        <span><b><?= e($label) ?></b><small><?= e($note) ?></small></span>
                    </label>
                </li>
                <?php endforeach; ?>
            </ul>
            <div class="hcal-status" id="hlayStatus" role="status" aria-live="polite">
                <p class="hcal-status-text" id="hlayStatusText">Tekan <b>Perbaiki semua</b> untuk sekali klik memperbaiki seluruh lokasi ini, atau <b>Periksa dulu</b> bila ingin meninjau sebelum disimpan.</p>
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
