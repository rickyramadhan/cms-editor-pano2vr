/*
 * hotspot-load.js: tombol "Load Hotspot" di Audit › Editor pano.xml.
 *
 * Posisi hotspot (pan/tilt) yang pernah diatur lewat CMS (Kalibrasi Hotspot, "Edit di panorama", editor Object Informasi) diingat di memori pano.xml.
 * Setelah tur di-export ulang dari Pano2VR, posisi itu kembali ke bawaan Pano2VR; tombol ini membandingkan catatan dengan pano.xml SEKARANG, menampilkan
 * hotspot yang posisinya berbeda, lalu (atas pilihan pengguna) menuliskannya kembali ke pano.xml dengan cadangan. Berdiri sendiri:
 * keadaan halaman diberikan lewat HsLoad.init({ button, url, csrf, locationId, initial, toast, isDirty }), jadi mudah diuji tanpa halaman CMS.
 */
(() => {
  'use strict';
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const deg = (value) => String(Number(Number(value).toFixed(2))) + '°';
  const when = (iso) => {
    const date = new Date(iso);
    if (!iso || Number.isNaN(date.getTime())) return '';
    try { return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(date); } catch (e) { return iso; }
  };

  function init(opts) {
    const button = opts.button;
    if (!button || button.dataset.hsLoadReady) return null;
    button.dataset.hsLoadReady = '1';
    const countEl = button.querySelector('.oi-load-count');
    const toast = opts.toast || (() => {});
    let dialog = null, requestId = 0, scan = null, busy = false;

    const baseTitle = button.getAttribute('title') || '';
    function setBadge(count) {
      if (countEl) { countEl.hidden = !count; countEl.textContent = count ? String(count) : ''; }
      button.classList.toggle('has-missing', count > 0);
      button.setAttribute('aria-label', 'Load Hotspot' + (count ? ', ' + count + ' hotspot berbeda dari posisi tersimpan' : ''));
      button.title = count ? count + ' hotspot posisinya berbeda dari yang tersimpan di memori CMS (biasanya setelah export ulang). Klik untuk memuatnya kembali.' : baseTitle;
    }

    // ── dialog ─────────────────────────────────────────────────────────────
    function ensureDialog() {
      if (dialog) return dialog;
      dialog = document.createElement('dialog');
      dialog.className = 'oi-load-dialog hs-load-dialog';
      dialog.setAttribute('aria-labelledby', 'hsLoadTitle');
      dialog.innerHTML = '<div class="oi-load-card"><header><h3 id="hsLoadTitle">Load Hotspot</h3><button type="button" class="oi-load-x" data-hs-close aria-label="Tutup">×</button></header><div class="oi-load-body" aria-live="polite"></div><footer></footer></div>';
      document.body.append(dialog);
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-hs-close]')) { if (!busy) dialog.close(); }
        else if (event.target.closest('[data-hs-retry]')) run();
        else if (event.target.closest('[data-hs-all]')) toggleAll();
        else if (event.target.closest('[data-hs-apply]')) apply();
        else if (event.target.closest('[data-hs-ignore]')) ignorePinning();
      });
      dialog.addEventListener('change', (event) => { if (event.target.matches('.hs-load-pick')) refreshApply(); });
      dialog.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
      return dialog;
    }
    const body = () => dialog.querySelector('.oi-load-body');
    const foot = () => dialog.querySelector('footer');
    const close = '<button type="button" class="oi-load-secondary" data-hs-close>Tutup</button>';

    function renderLoading(text) {
      body().innerHTML = '<p class="oi-load-wait"><span class="oi-load-spin" aria-hidden="true"></span>' + esc(text) + '</p>';
      foot().innerHTML = busy ? '' : close;
    }
    function renderError(message) {
      body().innerHTML = '<p class="oi-load-error" role="alert"><b>Gagal.</b> ' + esc(message) + '</p>';
      foot().innerHTML = close + '<button type="button" class="oi-load-primary" data-hs-retry>Coba lagi</button>';
    }
    const orphanNote = (sum, orphans) => sum.orphans
      ? '<p class="oi-load-note">' + sum.orphans + ' catatan posisi tidak punya hotspot pasangan di pano.xml ini (hotspotnya dihapus, atau id-nya berubah setelah export ulang)' + (orphans && orphans.length ? ': <span class="hs-load-mono">' + esc(orphans.slice(0, 6).join(', ')) + (sum.orphans > 6 ? ' …' : '') + '</span>' : '') + '. Catatan itu tidak disentuh.</p>'
      : '';

    function renderResult(result) {
      const sum = result.summary, items = result.items || [], pin = result.pinning || {};
      const pinNote = pin.hasChange && pin.summaryText
        ? '<p class="oi-load-note"><b>Penitikan baru terdeteksi:</b> ' + esc(pin.summaryText) + ' (hanya penitikan hotspot panorama — Video 360, Object Info, dan URL Konten tidak terpengaruh).</p>'
        : '';
      const ignoreBtn = pin.hasChange ? '<button type="button" class="oi-load-secondary" data-hs-ignore>Pakai penitikan baru (Abaikan)</button>' : '';
      if (!sum.remembered && !pin.hasChange) {
        body().innerHTML = '<p class="oi-load-ok"><b>Belum ada posisi hotspot yang tersimpan untuk tur ini.</b> Posisi dicatat otomatis setiap Anda menggeser hotspot lewat Kalibrasi Hotspot, “Edit di panorama”, atau editor Object Informasi. Bila tur di-export ulang dari Pano2VR setelah itu, tombol ini memuatnya kembali.</p>';
        foot().innerHTML = close; return;
      }
      if (!sum.differ) {
        body().innerHTML = (pin.hasChange
          ? '<p class="oi-load-lead"><b>Proyek tur ini memiliki penitikan hotspot baru dari export ulang Pano2VR.</b></p>' + pinNote + orphanNote(sum, result.orphans) + '<p class="oi-load-note">Tidak ada posisi lama yang perlu ditimpa. Klik <b>Pakai penitikan baru (Abaikan)</b> untuk menerima penitikan terbaru dan menyembunyikan notifikasi.</p>'
          : '<p class="oi-load-ok"><b>Semua posisi sudah sesuai.</b> ' + sum.same + ' hotspot yang pernah Anda atur posisinya sudah berada di tempat yang tersimpan di pano.xml, tidak ada yang perlu dimuat.</p>' + orphanNote(sum, result.orphans) + '<p class="oi-load-note">Bila tur di-export ulang dari Pano2VR dan posisinya kembali ke bawaan, tombol ini akan menyala dan memuatnya kembali.</p>');
        foot().innerHTML = close + ignoreBtn; return;
      }
      let lastNode = null;
      const rows = items.map((item, index) => {
        const head = item.node !== lastNode ? '<li class="hs-load-group" aria-hidden="true"><b>' + esc(item.panorama) + '</b><span>' + esc(item.node) + '</span></li>' : '';
        lastNode = item.node;
        const [, oldId] = String(item.key).split('|');
        const tags = '<span class="oi-load-tag">Memori CMS' + (when(result.updated) ? ' · ' + esc(when(result.updated)) : '') + '</span>' + (item.match === 'tujuan' ? '<span class="oi-load-tag hs-load-tag-alt">Dipasangkan lewat tujuan (id lama ' + esc(oldId) + ')</span>' : '');
        const warn = item.warn ? '<span class="oi-load-why">' + esc(item.warn) + '</span>' : '';
        const pos = '<span class="hs-load-pos"><span>pan ' + deg(item.from.pan) + ' → <b>' + deg(item.to.pan) + '</b></span><span>tilt ' + deg(item.from.tilt) + ' → <b>' + deg(item.to.tilt) + '</b></span></span>';
        return head + '<li class="' + (item.warn ? 'is-warn' : '') + '"><label><input type="checkbox" class="oi-load-pick hs-load-pick" data-i="' + index + '"' + (item.warn ? '' : ' checked') + '><span class="oi-load-name"><b>' + esc(item.title) + '</b><span class="oi-load-meta">' + esc(item.id) + (item.url ? ' · ' + esc(item.url) : '') + '</span>' + pos + tags + warn + '</span></label></li>';
      }).join('');
      body().innerHTML = '<p class="oi-load-lead"><b>' + sum.differ + ' hotspot posisinya berbeda dari yang tersimpan.</b> Biasanya terjadi setelah tur di-export ulang dari Pano2VR: posisi hasil kalibrasi/edit Anda kembali ke bawaan. Pilih yang ingin dikembalikan ke posisi lama (kolom <b>tebal</b>), atau klik <b>Pakai penitikan baru (Abaikan)</b> bila ingin memakai penitikan dari export terbaru.</p>' +
        pinNote +
        '<div class="oi-load-bar"><button type="button" class="oi-load-link" data-hs-all></button></div>' +
        '<ul class="oi-load-list hs-load-list">' + rows + '</ul>' + orphanNote(sum, result.orphans) +
        '<p class="oi-load-note">Posisi ditulis langsung ke pano.xml dan dicadangkan dulu (jenis media); halaman dimuat ulang sesudahnya. Hotspot bertanda kuning tidak dicentang: tujuannya berbeda dari saat posisinya dicatat, jadi periksa dulu.</p>';
      foot().innerHTML = '<button type="button" class="oi-load-secondary" data-hs-close>Batal</button>' + ignoreBtn + '<button type="button" class="oi-load-primary" data-hs-apply></button>';
      refreshApply();
    }
    const picks = () => Array.from(dialog.querySelectorAll('.hs-load-pick'));
    function refreshApply() {
      const chosen = picks().filter((box) => box.checked).length, all = dialog.querySelector('[data-hs-all]'), go = dialog.querySelector('[data-hs-apply]');
      if (go) { go.disabled = chosen === 0; go.textContent = chosen ? 'Muat ' + chosen + ' hotspot' : 'Pilih hotspot dulu'; }
      if (all) all.textContent = chosen === picks().length ? 'Kosongkan pilihan' : 'Pilih semua';
    }
    function toggleAll() { const all = picks(), on = !all.every((box) => box.checked); all.forEach((box) => { box.checked = on; }); refreshApply(); }

    // ── pemindaian + muat ───────────────────────────────────────────────────
    async function post(payload) {
      const response = await fetch(opts.url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: opts.csrf, id_lokasi: opts.locationId, ...payload }) });
      let data = null;
      try { data = await response.json(); } catch (e) { throw new Error('Jawaban server tidak terbaca (HTTP ' + response.status + ').'); }
      if (!response.ok || !data.success) throw new Error(data.message || 'Server menolak permintaan.');
      return data;
    }
    async function run() {
      const mine = ++requestId;
      renderLoading('Membandingkan posisi hotspot dengan pano.xml…');
      try {
        const data = await post({ mode: 'scan' });
        if (mine !== requestId) return;
        scan = data;
        const badgeCount = data.pinning && data.pinning.ignored ? 0 : (data.summary.differ || (data.pinning && data.pinning.hasChange ? data.pinning.totalChanges : 0));
        setBadge(badgeCount);
        renderResult(data);
      } catch (error) { if (mine === requestId) renderError(error.message); }
    }
    async function ignorePinning() {
      if (busy) return;
      busy = true; renderLoading('Menyimpan penitikan baru sebagai baseline…');
      try {
        const data = await post({ mode: 'ignore' });
        busy = false; dialog.close();
        setBadge(0);
        document.getElementById('hsPinningBanner')?.remove();
        document.querySelector('[data-pinning-chip=' + JSON.stringify(opts.locationId) + ']')?.remove();
        toast(data.message || 'Penitikan baru diterima.', 'success');
      } catch (error) { busy = false; renderError(error.message); }
    }
    async function apply() {
      if (!scan || busy) return;
      const chosen = picks().filter((box) => box.checked).map((box) => scan.items[Number(box.dataset.i)]).filter(Boolean);
      if (!chosen.length) return;
      if (opts.isDirty && opts.isDirty() && !window.confirm('Ada perubahan yang belum disimpan di editor pano.xml. Memuat hotspot memuat ulang halaman dan membuang perubahan itu. Lanjutkan?')) return;
      busy = true; renderLoading('Menulis ' + chosen.length + ' hotspot ke pano.xml…');
      try {
        const data = await post({ mode: 'apply', keys: chosen.map((item) => item.key) });
        busy = false; dialog.close();
        toast(data.message || chosen.length + ' hotspot dimuat.', 'success');
        window.cmsPanoEditorDirty = false;   // perubahan editor yang belum disimpan sudah dikonfirmasi dibuang
        setTimeout(() => location.reload(), 1100);
      } catch (error) { busy = false; renderError(error.message); }
    }
    button.addEventListener('click', () => {
      ensureDialog();
      if (!dialog.open) dialog.showModal();
      run();
    });
    // fokus kembali ke tombol saat dialog tertutup (pemakai keyboard tidak kehilangan tempat)
    document.addEventListener('close', (event) => { if (dialog && event.target === dialog) button.focus(); }, true);

    // ── keadaan awal dari server (lencana + pemberitahuan sekali per sesi) ──
    const initial = opts.initial;
    if (initial && initial.summary) {
      const pin = initial.pinning || {};
      const activeCount = pin.ignored ? 0 : (initial.summary.differ || (pin.hasChange ? pin.totalChanges : 0));
      setBadge(activeCount);
      if (activeCount > 0 && !pin.ignored) {
        let seen = false;
        const flag = 'hsLoadHint:' + opts.locationId + ':' + (pin.hash || '');
        try { seen = sessionStorage.getItem(flag) === '1'; sessionStorage.setItem(flag, '1'); } catch (e) { /* penyimpanan tidak tersedia: tampilkan saja */ }
        if (!seen) toast(initial.summary.differ > 0
          ? initial.summary.differ + ' hotspot posisinya berbeda dari yang pernah Anda atur (export ulang Pano2VR). Klik Load Hotspot untuk memuat lama atau abaikan.'
          : 'Terdeteksi penitikan hotspot baru di pano.xml (' + (pin.summaryText || activeCount + ' perubahan') + ').', 'warn');
      }
    }
    if (new URLSearchParams(location.search).get('open') === 'hsload') {
      queueMicrotask(() => button.click());
    }
    return { rescan: run, setBadge };
  }

  window.HsLoad = { init };
})();
