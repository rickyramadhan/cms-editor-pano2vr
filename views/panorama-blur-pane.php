<?php
/**
 * Panorama Kalibrasi › Blur privasi: cari wajah, plat nomor, dan papan reklame di semua panorama tur ini (AI panorama-checker),
 * tambah area sendiri, bandingkan Sebelum/Sesudah, lalu blur langsung di tile tur. Alur di assets/js/panorama-blur.js,
 * server di panorama-blur.php + includes/panorama-blur.php, mesin di tools/panorama-blur/pblur.py.
 */
$pb = $pbState ?? null;
$pbCats = [
    ['face', 'Wajah', 'orang yang wajahnya terlihat', true],
    ['plate', 'Plat nomor', 'mobil, motor, bus, truk', true],
    ['billboard', 'Papan reklame', 'baliho, spanduk iklan', true],
    ['head', 'Kepala orang', 'cadangan wajah menyamping/kecil; patung bisa ikut', false],
    ['text', 'Tulisan & logo', 'nama toko, merek (OCR)', false],
];
?>
<section class="card section hcal pb" id="pblur">
    <div class="section-heading">
        <div><span class="step">BP</span><div><h2>Blur Privasi</h2><p>AI mencari wajah, plat nomor, dan papan reklame di panorama tur ini. Periksa hasilnya, tambah area yang terlewat, lalu terapkan: blur ditulis langsung ke tile tur, tile asli dicadangkan.</p></div></div>
        <?php if ($pb !== null): ?>
        <div class="object-head-actions">
            <button type="button" class="oi-load-btn" id="pbUndo" title="Kembalikan tile dari blur terakhir" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg><span>Urungkan blur</span><b class="oi-load-count" id="pbUndoCount" hidden>0</b></button>
            <button type="button" class="oi-load-btn" id="pbScan" title="Cari wajah, plat nomor, dan papan reklame di panorama yang dicentang"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M7 12h10"/></svg><span>Pindai</span></button>
            <button type="button" class="save object-save" id="pbApply" disabled title="Blur semua area yang dicentang dan belum di-blur"><span class="oi-save-label">Terapkan blur</span><b class="hcal-apply-count" id="pbApplyCount">0</b></button>
        </div>
        <?php endif; ?>
    </div>

<?php if ($pb === null): ?>
    <div class="hcal-empty"><strong>Lokasi ini belum punya tur lokal.</strong><span>Blur bekerja langsung pada tile panorama di komputer ini. Pilih lokasi yang turnya sudah ada di sidebar.</span></div>
<?php else: ?>
    <?php if (empty($pb['available'])): ?>
    <div class="hcal-empty pb-unavailable"><strong>Mesin AI belum siap di komputer ini.</strong><span><?= e((string) $pb['reason']) ?></span></div>
    <?php endif; ?>
    <div class="hcal-grid pb-grid">
        <div class="hcal-stage-col pb-stage-col">
            <div class="pb-toolbar">
                <label class="pb-node-pick"><span>Panorama</span><select id="pbNode"></select></label>
                <div class="pb-nav" role="group" aria-label="Pindah panorama">
                    <button type="button" class="pb-icon" id="pbPrev" title="Panorama sebelumnya" aria-label="Panorama sebelumnya"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                    <button type="button" class="pb-icon" id="pbNext" title="Panorama berikutnya" aria-label="Panorama berikutnya"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                </div>
                <span class="pb-toolbar-gap"></span>
                <div class="pb-seg" id="pbShowSeg" role="group" aria-label="Tampilan panorama" hidden>
                    <button type="button" data-show="now" class="is-on">Sesudah</button><button type="button" data-show="orig">Sebelum</button>
                </div>
                <button type="button" class="translate pb-mark" id="pbMark" aria-pressed="false" title="Seret kotak di panorama untuk menandai area yang perlu di-blur"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="6" width="16" height="12" rx="1.5" stroke-dasharray="3 2.5"/><path d="M12 9v6M9 12h6"/></svg><span>Tandai area</span></button>
                <div class="pb-nav" role="group" aria-label="Perbesar">
                    <button type="button" class="pb-icon" id="pbZoomOut" title="Perkecil" aria-label="Perkecil"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12"/></svg></button>
                    <button type="button" class="pb-icon" id="pbZoomIn" title="Perbesar" aria-label="Perbesar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg></button>
                    <button type="button" class="pb-icon" id="pbZoomFit" title="Seluruh panorama (0)" aria-label="Seluruh panorama"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
                </div>
            </div>
            <div class="pb-view" id="pbView" tabindex="0" aria-label="Pratinjau panorama datar. Seret untuk menggeser, roda mouse untuk memperbesar.">
                <div class="pb-layer" id="pbLayer">
                    <img id="pbImg" alt="" draggable="false">
                    <svg id="pbSvg" viewBox="0 0 2000 1000" preserveAspectRatio="none" aria-hidden="true"></svg>
                    <div class="pb-draft" id="pbDraft" hidden></div>
                </div>
                <div class="pb-busy" id="pbBusy" hidden><i class="pb-spin" aria-hidden="true"></i><strong id="pbBusyTitle">Memuat panorama…</strong><span id="pbBusyText"></span><div class="hcal-bar" id="pbBusyBar" hidden><i id="pbBusyFill"></i></div></div>
            </div>
            <p class="hcal-hint" id="pbHint">Seret untuk menggeser, roda mouse untuk memperbesar. Klik kotak berwarna untuk melihat Sebelum/Sesudah-nya.</p>
            <figure class="pb-cmp-wrap" id="pbCmpWrap" hidden>
                <figcaption><b id="pbCmpType"></b><span id="pbCmpText"></span></figcaption>
                <div class="pb-cmp" id="pbCmp" style="--p:50%">
                    <img id="pbCmpAfter" alt="Sesudah di-blur">
                    <img id="pbCmpBefore" alt="Sebelum di-blur">
                    <i class="pb-cmp-line" aria-hidden="true"></i>
                    <span class="pb-cmp-tag is-before">Sebelum</span><span class="pb-cmp-tag is-after">Sesudah</span>
                    <input type="range" id="pbCmpRange" min="0" max="100" value="50" aria-label="Geser pembatas Sebelum / Sesudah">
                </div>
            </figure>
        </div>
        <aside class="hcal-side pb-side" aria-label="Pengaturan dan hasil blur">
            <div class="pb-box">
                <h3>Yang dicari</h3>
                <ul class="pb-cats" id="pbCats">
                    <?php foreach ($pbCats as [$key, $label, $note, $on]): ?>
                    <li><label><input type="checkbox" data-cat="<?= e($key) ?>"<?= $on ? ' checked' : '' ?>><i class="pb-dot t-<?= e($key) ?>" aria-hidden="true"></i><span><b><?= e($label) ?></b><small><?= e($note) ?></small></span></label></li>
                    <?php endforeach; ?>
                </ul>
                <div class="pb-objects" id="pbObjects"></div>
                <form class="pb-add-obj" id="pbObjForm" autocomplete="off">
                    <input type="text" id="pbObjLabel" maxlength="40" placeholder="Objek lain, mis. tempat sampah" aria-label="Nama objek lain yang perlu di-blur">
                    <input type="text" id="pbObjPrompt" maxlength="40" placeholder="kata kunci AI (Inggris)" aria-label="Kata kunci bahasa Inggris untuk AI" hidden>
                    <button type="submit" class="pb-icon" title="Tambah objek" aria-label="Tambah objek"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg></button>
                </form>
            </div>
            <div class="hcal-status pb-status" id="pbStatus" role="status" aria-live="polite">
                <p class="hcal-status-text" id="pbStatusText">Centang panorama di bawah lalu tekan <b>Pindai</b>. Belum ada yang berubah di tur sampai Anda menekan <b>Terapkan blur</b>.</p>
                <div class="hcal-bar" id="pbBar" hidden><i id="pbBarFill"></i></div>
                <div class="pb-status-meta" id="pbStatusMeta" hidden><span id="pbStatusTime"></span><button type="button" class="pb-link" id="pbStop">Hentikan</button></div>
            </div>
            <div class="pb-box pb-regions-box">
                <h3><span id="pbRegTitle">Area di panorama ini</span><small id="pbRegCount"></small></h3>
                <ul class="pb-regions" id="pbRegions"></ul>
            </div>
            <div class="pb-box pb-panos-box">
                <h3><label class="pb-all"><input type="checkbox" id="pbAll" checked><span>Panorama</span></label><small id="pbPanoCount"></small></h3>
                <ul class="pb-panos" id="pbPanos"></ul>
            </div>
        </aside>
    </div>
    <div class="voice-progress oi-toast" id="pbToast" data-cms-toast="only" role="status" aria-live="polite"></div>
    <script type="application/json" id="pbState"><?= json_encode($pb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script src="assets/js/panorama-blur.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/panorama-blur.js') ?>" defer></script>
<?php endif; ?>
</section>
