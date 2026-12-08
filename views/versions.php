<?php /** Menu "Versi & Deploy" — pendeteksi versi lokal vs online per komponen & lokasi (Badung, Jakarta, dll.) */ ?>
<style>
.vm-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
.vm-tab{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:10px;border:1px solid var(--border,#e2e8f0);background:var(--surface,#fff);color:inherit;font-weight:600;cursor:pointer;transition:.15s}
.vm-tab.active{background:#6d3fc7;color:#fff;border-color:#6d3fc7}
.vm-dot{width:8px;height:8px;border-radius:50%;display:inline-block;background:#94a3b8}
.vm-dot.sync{background:#16a34a}.vm-dot.outdated{background:#d97706}.vm-dot.warn{background:#64748b}
.vm-bar-top{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px}
.vm-url-form{display:flex;gap:8px;align-items:center;flex:1;min-width:260px}
.vm-url-form input{flex:1;min-width:200px;padding:8px 12px;border-radius:8px;border:1px solid var(--border,#cbd5e1);font-family:monospace;font-size:13px}
.vm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-bottom:16px}
.vm-comp{border:1px solid var(--border,#e2e8f0);border-radius:12px;padding:14px;background:var(--surface,#fff);display:flex;flex-direction:column;gap:8px}
.vm-comp-h{display:flex;align-items:center;justify-content:space-between;gap:8px}
.vm-comp-h strong{font-size:15px}
.vm-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap}
.vm-badge.sync{background:#dcfce7;color:#166534}
.vm-badge.outdated{background:#fef3c7;color:#92400e}
.vm-badge.missing_online,.vm-badge.missing_local{background:#fee2e2;color:#991b1b}
.vm-badge.no_manifest,.vm-badge.online_only{background:#e2e8f0;color:#334155}
.vm-kv{display:grid;grid-template-columns:56px 1fr;gap:4px 8px;font-size:12.5px;align-items:baseline}
.vm-kv span{color:#64748b;font-weight:600}
.vm-kv code{font-size:12px;word-break:break-all;background:rgba(15,23,42,.05);padding:2px 6px;border-radius:5px}
.vm-meta{font-size:11.5px;color:#64748b}
.vm-alert{padding:10px 14px;border-radius:10px;background:#fef9c3;border:1px solid #fde047;color:#713f12;font-size:13px;margin-bottom:14px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.vm-summary-strip{display:flex;flex-wrap:wrap;gap:14px;font-size:13px;padding:10px 14px;border-radius:10px;background:rgba(109,63,199,.06);margin-bottom:14px}
.vm-summary-strip code{font-weight:700}
</style>

<section class="op" id="vmApp" aria-labelledby="vmTitle">
    <header class="op-hero card">
        <div>
            <span class="eyebrow">VERSION MONITOR</span>
            <h2 id="vmTitle">Pendeteksi Versi Lokal &amp; Online</h2>
            <p>Bandingkan versi <b>lokal</b> dan <b>online</b> secara langsung untuk <code>smart-kit</code>, <code>govirtual-ai</code>, <code>assets</code>, dan setiap <code>location</code> di Badung &amp; Jakarta. Klik <b>Stamp version.json</b> setelah perubahan lokal agar server online ikut terbaca setelah diunggah.</p>
        </div>
        <div class="op-hero__stats" id="vmHeroStats" aria-live="polite"><span class="op-pill">Memuat…</span></div>
    </header>

    <div class="vm-tabs" id="vmRegionTabs" role="tablist" aria-label="Pilih wilayah"></div>

    <div class="card op-card">
        <div class="vm-bar-top">
            <form class="vm-url-form" id="vmUrlForm">
                <label for="vmDeployUrl" style="font-weight:600;font-size:13px;white-space:nowrap">URL Online:</label>
                <input type="url" id="vmDeployUrl" placeholder="https://badung.govirtual.id" autocomplete="off">
                <button type="submit" class="translate" id="vmSaveUrlBtn">Simpan URL</button>
                <a href="#" id="vmOpenOnline" target="_blank" rel="noopener" class="translate" style="text-decoration:none" hidden>Buka ↗</a>
            </form>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="translate" id="vmRefreshBtn">🔄 Cek Ulang</button>
                <button type="button" class="save" id="vmStampBtn">🏷️ Stamp version.json Lokal</button>
                <button type="button" class="translate" id="vmStampAllBtn">🏷️ Stamp Badung + Jakarta</button>
            </div>
        </div>

        <div id="vmStaleBanner" class="vm-alert" hidden>
            <span>⚠️ File lokal sudah berubah sejak <code>version.json</code> terakhir dibuat (atau belum pernah di-stamp). Klik <b>Stamp version.json Lokal</b> sebelum upload ke server.</span>
        </div>

        <div class="vm-summary-strip" id="vmSummaryStrip">Memindai lokal &amp; mengecek server online…</div>

        <div class="vm-grid" id="vmComponentGrid"></div>

        <div class="op-toolbar" style="margin-top:8px">
            <input type="search" id="vmLocSearch" placeholder="Cari slug lokasi…" aria-label="Cari lokasi">
            <div class="op-sel">
                <select id="vmLocFilter" aria-label="Filter status lokasi">
                    <option value="all">Semua lokasi</option>
                    <option value="outdated">Perlu upload / Beda</option>
                    <option value="missing_online">Belum ada di online</option>
                    <option value="sync">Sinkron</option>
                    <option value="no_manifest">Online belum ada version.json</option>
                </select>
            </div>
        </div>

        <div class="op-tablewrap">
            <table class="op-table">
                <thead>
                    <tr>
                        <th>Lokasi</th>
                        <th style="width:70px">Node</th>
                        <th>Versi Lokal</th>
                        <th>Versi Online</th>
                        <th style="width:170px">Status</th>
                        <th style="width:110px">Cek Live</th>
                    </tr>
                </thead>
                <tbody id="vmLocRows">
                    <tr><td colspan="6" style="text-align:center;padding:24px;color:#64748b">Memuat data versi…</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="sh-toast" id="vmToast" role="status" hidden></div>
</section>

<script id="vmBoot" type="application/json"><?= json_encode([
    'csrf' => $_SESSION['cms_csrf'],
    'activeProject' => (string) ($activeProject['id'] ?? 'badung'),
], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="assets/js/versions.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/versions.js')) ?>"></script>
