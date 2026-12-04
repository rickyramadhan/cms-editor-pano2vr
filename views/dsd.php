<?php /** Menu "Export DSD" — antarmuka; logika di assets/js/dsd.js dan dsd-export.php */ ?>
<section class="op" id="dsdApp" aria-labelledby="dsdTitle">
    <header class="op-hero card">
        <div>
            <span class="eyebrow">PASFLIX / PESAWAT</span>
            <h2 id="dsdTitle">Export DSD (offline)</h2>
            <p>Membuat paket statis per lokasi untuk aplikasi offline: tanpa PHP, tanpa internet (cuaca, berita, Kata Kreator, peta online mati), AI Guide menjawab dari data lokal, tile dan video 360 diringankan. Video teaser, audio, 4 bahasa, Kirana, dan semua konten Smart Kit tetap. Hasil ditulis ke folder <b>terpisah</b>: <code id="dsdOut">…</code>. Sumber tidak diubah.</p>
        </div>
        <div class="op-hero__stats" id="dsdEnv" aria-live="polite"><span class="op-pill">Memuat…</span></div>
    </header>
    <div class="card op-card" id="dsdProblem" hidden></div>
    <div class="card op-card" id="dsdMain" hidden>
        <div class="op-toolbar">
            <input type="search" id="dsdSearch" placeholder="Cari lokasi…" aria-label="Cari lokasi">
            <div class="op-sel">
                <button type="button" class="translate" id="dsdSelTodo">Pilih yang belum</button>
                <button type="button" class="translate" id="dsdSelAll">Pilih semua tampil</button>
                <button type="button" class="translate" id="dsdSelNone">Kosongkan</button>
            </div>
        </div>
        <div class="op-opts">
            <label>Tile maksimum <select id="dsdLevel"><option value="1875" selected>1875 px (ringan, tidak buram)</option><option value="3750">3750 px (asli)</option></select></label>
            <label>Video 360 maksimum <select id="dsdVideo"><option value="1080">1080p</option><option value="1440" selected>1440p</option><option value="2160">2160p</option><option value="9999">Tanpa batas</option></select></label>
        </div>
        <div class="op-tablewrap"><table class="op-table"><thead><tr><th style="width:36px"><input type="checkbox" id="dsdAllBox" aria-label="Pilih semua"></th><th>Lokasi</th><th>Status DSD</th></tr></thead><tbody id="dsdRows"></tbody></table></div>
        <div class="op-bar">
            <span id="dsdSum" class="op-sum">0 dipilih</span>
            <button type="button" class="save" id="dsdRun" disabled>📦 Buat DSD yang dipilih</button>
        </div>
        <div class="op-note" id="dsdAdminNote" hidden>Hanya admin yang dapat membuat paket DSD.</div>
    </div>
    <div class="card op-card" id="dsdJob" hidden>
        <div class="op-job__h"><div><h3 id="dsdJobTitle">Pekerjaan</h3><small id="dsdJobSub"></small></div><button type="button" class="danger" id="dsdCancel" hidden>■ Hentikan</button></div>
        <div class="op-progress" aria-hidden="true"><i id="dsdBar"></i></div>
        <pre class="op-log" id="dsdLog" aria-live="polite"></pre>
        <div id="dsdResults"></div>
    </div>
    <div class="sh-toast" id="dsdToast" role="status" hidden></div>
</section>
<script id="dsdBoot" type="application/json"><?= json_encode(['csrf' => $_SESSION['cms_csrf']], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="assets/js/dsd.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/dsd.js')) ?>"></script>
