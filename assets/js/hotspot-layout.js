/* hotspot-layout.js v2 — pengendali sub-tab "Posisi, Ukuran & Arah Tiba Hotspot".
 *
 * Dua mode:
 *   1. "Perbaiki semua" (1 klik): muat tur -> analisis cubemap 360° + GPS + tinggi drone + anti-tabrak + Set as View FoV lega + judul
 *      -> langsung simpan ke pano.xml (cadangan otomatis + jurnal Urungkan), lalu tampilkan ringkasan & pratinjau Sebelum/Sesudah.
 *   2. "Periksa dulu": analisis saja tanpa menyimpan, tampilkan daftar perubahan yang bisa dicentang/ditinjau,
 *      lalu simpan saat pengguna menekan "Terapkan".
 */
(() => {
  'use strict';
  const root = document.getElementById('hlay'), stateEl = document.getElementById('hlayState');
  if (!root || !stateEl) return;
  const S = JSON.parse(stateEl.textContent || '{}');
  const $ = (id) => document.getElementById(id);
  const toast = (message, kind = 'success') => { try { (window.cmsToast?.[kind] || window.cmsToast)?.(message); } catch (e) { /* opsional */ } };
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (n) => (Math.round(Number(n) * 100) / 100).toFixed(1);
  const VIEW = { w: 1366, h: 768 };
  const KIND = { land: 'Hotspot darat', dg: 'Drone ke darat', air: 'Drone', view: 'Tampilan awal' };

  const el = {
    frame: $('hlayFrame'), wrap: $('hlayFrameWrap'), cover: $('hlayCover'),
    frameB: $('hlayFrameB'), wrapB: $('hlayFrameWrapB'), coverB: $('hlayCoverB'), paneB: $('hlayPaneBefore'),
    compare: $('hlayCompare'), capA: $('hlayAfterCap'), capAText: $('hlayCapAfter'), capBText: $('hlayCapBefore'),
    hint: $('hlayHint'), fixAll: $('hlayFixAll'), scan: $('hlayScan'), cancel: $('hlayCancel'),
    apply: $('hlayApply'), applyCount: $('hlayApplyCount'), undo: $('hlayUndo'), undoCount: $('hlayUndoCount'),
    status: $('hlayStatus'), statusText: $('hlayStatusText'), bar: $('hlayBar'), barFill: $('hlayBarFill'), result: $('hlayResult'),
  };

  let calSrc = '', engineSrc = '', busy = false, cancelled = false, results = null, appliedNow = false;
  let win = null, beforeWin = null, beforeLoading = null;
  const HINT = el.hint ? el.hint.textContent : '';

  const getOptions = () => {
    const out = { pos: true, size: true, views: true, titles: true };
    root.querySelectorAll('input[data-opt]').forEach((cb) => { out[cb.dataset.opt] = !!cb.checked; });
    return out;
  };

  const ZOOM = 0.7, FOCUS = { x: 0.5, y: 0.62 };
  const fitWrap = (wrap) => {
    const w = wrap.clientWidth || 700;
    if (wrap.classList.contains('is-crop')) {
      const h = wrap.clientHeight || 300;
      wrap.style.setProperty('--s', String(ZOOM));
      wrap.style.setProperty('--tx', (w * FOCUS.x - VIEW.w / 2 * ZOOM).toFixed(1) + 'px');
      wrap.style.setProperty('--ty', (h * FOCUS.y - VIEW.h / 2 * ZOOM).toFixed(1) + 'px');
    } else wrap.style.setProperty('--s', String(w / VIEW.w));
  };
  const fit = () => { fitWrap(el.wrap); fitWrap(el.wrapB); };
  if ('ResizeObserver' in window) { const ro = new ResizeObserver(fit); ro.observe(el.wrap); ro.observe(el.wrapB); }
  window.addEventListener('resize', fit); fit();

  const setCompare = (on) => {
    el.compare.dataset.mode = on ? 'compare' : 'single';
    el.wrap.classList.toggle('is-crop', on); el.wrapB.classList.toggle('is-crop', on);
    el.paneB.hidden = !on; el.capA.hidden = !on;
    if (el.hint) el.hint.textContent = on ? 'Perbandingan Sebelum (atas, FoV 100°) dan Sesudah (bawah, FoV 126° lega). Tekan Lihat pada item lain untuk memeriksa panorama lainnya.' : HINT;
    fit();
  };
  const disposeBefore = () => { beforeWin = null; beforeLoading = null; try { el.frameB.src = 'about:blank'; } catch (e) { /* abaikan */ } };

  const setStatus = (html, tone = '', pct = null) => {
    el.statusText.innerHTML = html;
    el.status.className = 'hcal-status' + (tone ? ' is-' + tone : '');
    if (pct === null) el.bar.hidden = true;
    else { el.bar.hidden = false; el.barFill.style.width = Math.round(Math.max(0, Math.min(1, pct)) * 100) + '%'; }
  };

  const pickedMoves = () => (results ? [...el.result.querySelectorAll('input[data-i]:checked')].map((c) => results.moves[Number(c.dataset.i)]).filter(Boolean) : []);
  const startViewsCount = () => (results && results.startViews ? results.startViews.length : 0);

  function refresh() {
    el.fixAll.hidden = busy;
    el.scan.hidden = busy;
    el.cancel.hidden = !busy;
    root.classList.toggle('is-busy', busy);
    root.querySelectorAll('input[data-opt]').forEach((cb) => { cb.disabled = busy; });
    const n = pickedMoves().length + (appliedNow ? 0 : startViewsCount());
    const hasAny = !!results && (results.moves.length > 0 || startViewsCount() > 0);
    const canApply = !busy && !appliedNow && hasAny;
    el.apply.hidden = !canApply;
    el.apply.disabled = !canApply || n === 0;
    el.applyCount.textContent = String(n);
    el.undo.disabled = busy || !S.undo;
    el.undoCount.hidden = !S.undo;
    if (S.undo) el.undoCount.textContent = String(S.undo.count);
  }
  const setBusy = (on) => { busy = on; refresh(); };

  async function loadInto(frame) {
    const w = await new Promise((resolve, reject) => {
      const timer = setTimeout(() => reject(new Error('Tur tidak selesai dimuat dalam 60 detik.')), 60000);
      const done = () => { clearTimeout(timer); frame.removeEventListener('load', done); resolve(frame.contentWindow); };
      frame.addEventListener('load', done);
      frame.src = S.tourBase + '?cms_preview=' + Date.now();
    });
    if (!calSrc) {
      const r = await fetch('assets/js/hotspot-calibration-engine.js?v=' + (S.calVer || ''), { cache: 'no-store' });
      if (!r.ok) throw new Error('Mesin dasar kalibrasi tidak dapat dimuat.');
      calSrc = await r.text();
    }
    if (!engineSrc) {
      const r = await fetch('assets/js/hotspot-layout-engine.js?v=' + (S.engineVer || ''), { cache: 'no-store' });
      if (!r.ok) throw new Error('Mesin posisi & ukuran tidak dapat dimuat.');
      engineSrc = await r.text();
    }
    const s1 = w.document.createElement('script'); s1.textContent = calSrc; w.document.head.appendChild(s1);
    const s2 = w.document.createElement('script'); s2.textContent = engineSrc; w.document.head.appendChild(s2);
    if (!w.__HSLAY) throw new Error('Mesin posisi & ukuran gagal dipasang di tur.');
    return w;
  }

  async function openTour() { el.cover.hidden = true; win = await loadInto(el.frame); return win; }

  function ensureBefore() {
    if (beforeWin && beforeWin.__HSLAY) return Promise.resolve(beforeWin);
    if (!beforeLoading) {
      el.coverB.hidden = false;
      beforeLoading = loadInto(el.frameB).then(async (w) => { await w.__HSCAL.prepare(); beforeWin = w; el.coverB.hidden = true; return w; })
        .catch((e) => { beforeLoading = null; el.coverB.hidden = true; throw e; });
    }
    return beforeLoading;
  }

  const progress = (i, n, name) => setStatus('Menganalisis cubemap 360° panorama <b>' + Math.min(i + 1, n) + '/' + n + '</b> · ' + esc(name), '', n ? i / n : 0);

  async function post(extra) {
    const r = await fetch('hotspot-calibration-apply.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ csrf: S.csrf, id_lokasi: S.location, journal: 'layout', ...extra }),
    });
    let d; try { d = await r.json(); } catch (e) { throw new Error('Respons server tidak valid.'); }
    if (!d.success) throw new Error(d.message || 'Gagal.');
    return d;
  }

  function buildPayload(movesList, startViewsList) {
    const out = [];
    for (const m of movesList || []) {
      const row = { source: 'hotspot', scene: m.scene, id: m.id, pan: m.to.pan, tilt: m.to.tilt, label: m.label, kind: m.kind };
      if (m.canSize && m.to.size !== m.from.size) row.size = m.to.size;
      if (m.to.target !== m.from.target) row.target = m.to.target;
      if (m.to.title && m.to.title !== m.from.title) row.title = m.to.title;
      out.push(row);
    }
    for (const sv of startViewsList || []) {
      out.push({ source: 'startview', scene: sv.scene, id: 'start', pan: sv.to.pan, tilt: sv.to.tilt, fov: sv.to.fov, label: sv.label, kind: 'view' });
    }
    return out;
  }

  function render(savedMessage = '') {
    const st = results.stats, moves = results.moves, svCount = startViewsCount();
    const tile = (n, label, cls) => '<div class="' + (cls || '') + '"><b>' + n + '</b><small>' + label + '</small></div>';
    let html = '<div class="hcal-sum">'
      + tile(st.scenes, 'panorama')
      + tile(moves.length, appliedNow ? 'hotspot diperbaiki' : 'hotspot disesuaikan', moves.length ? (appliedNow ? '' : 'is-warn') : '')
      + tile(st.viewsFixed, 'Set as View')
      + tile(st.resized + st.titlesFixed, 'ukuran/judul')
      + '</div>';
    const byScene = new Map();
    moves.forEach((m, i) => {
      if (!byScene.has(m.scene)) byScene.set(m.scene, { name: m.sceneName, moves: [] });
      byScene.get(m.scene).moves.push([m, i]);
    });
    const kind = (k) => '<i class="hcal-kind k-' + esc(k) + '">' + esc(KIND[k] || k) + '</i>';
    html += '<div class="hcal-list">';
    for (const [id, g] of byScene) {
      html += '<section class="hcal-scene"><h4>' + esc(g.name) + '<small>' + esc(id) + '</small></h4>';
      for (const [m, i] of g.moves) {
        const parts = [];
        if (Math.abs(m.from.pan - m.to.pan) >= 0.5 || Math.abs(m.from.tilt - m.to.tilt) >= 0.5) {
          parts.push('pan ' + num(m.from.pan) + '° → ' + num(m.to.pan) + '° · tilt ' + num(m.from.tilt) + '° → ' + num(m.to.tilt) + '°');
        }
        if (m.canSize && m.from.size !== m.to.size) parts.push('ukuran ' + m.from.size + '% → ' + m.to.size + '%');
        if (m.to.target !== m.from.target) parts.push('view ' + m.to.target);
        const cbHtml = appliedNow ? '' : '<input type="checkbox" id="hlayM' + i + '" data-i="' + i + '" checked>';
        html += '<div class="hcal-move">' + cbHtml + '<label class="hcal-top" for="hlayM' + i + '">' + kind(m.kind) + '<b>' + esc(m.label) + '</b></label>'
          + '<span class="hcal-delta">' + esc(parts.join(' · ') || 'Penyesuaian') + '</span>'
          + '<span class="hcal-why">' + esc(m.reason.join(' · ')) + '</span><button type="button" class="hcal-see" data-see="' + i + '">Lihat</button></div>';
      }
      html += '</section>';
    }
    html += '</div>';
    el.result.innerHTML = byScene.size ? html : html.replace('<div class="hcal-list"></div>', '');
    el.result.hidden = false;

    const totalChanges = moves.length + svCount;
    if (!totalChanges) {
      setStatus('<b>Semua hotspot &amp; tampilan sudah optimal</b> di ' + st.scenes + ' panorama lokasi ini. Tidak ada yang perlu diubah.', 'ok');
    } else if (appliedNow) {
      setStatus('<b>Selesai! ' + esc(savedMessage) + '</b> Klik <b>Lihat</b> untuk membandingkan Sebelum &amp; Sesudah, atau tekan <b>Urungkan</b> bila ingin mengembalikan.', 'ok');
    } else {
      setStatus('<b>' + moves.length + ' hotspot</b>' + (svCount ? ' dan <b>' + svCount + ' tampilan awal panorama</b>' : '') + ' siap diperbaiki. Tinjau lalu tekan <b>Terapkan</b>.', 'ok');
    }
    refresh();
  }

  async function runFlow(autoApply) {
    if (busy) return;
    const opts = getOptions();
    if (!opts.pos && !opts.size && !opts.views && !opts.titles) {
      toast('Centang minimal satu opsi perbaikan.', 'info');
      return;
    }
    cancelled = false; results = null; appliedNow = false;
    el.result.hidden = true; setCompare(false); disposeBefore(); setBusy(true);
    try {
      setStatus('Memuat tur…', '', 0.02);
      const w = await openTour();
      const out = await w.__HSLAY.run({ nodes: S.nodes, tourBase: S.tourBase, options: opts, isCancelled: () => cancelled, onProgress: progress });
      if (out.cancelled) { setStatus('Dibatalkan. Tidak ada yang diubah.'); toast('Dibatalkan.', 'info'); return; }
      results = JSON.parse(JSON.stringify(out));
      let savedMsg = '';
      const payload = buildPayload(results.moves, results.startViews);
      if (autoApply && payload.length > 0) {
        setStatus('Menyimpan ' + payload.length + ' perbaikan ke pano.xml…', '', 0.95);
        const res = await post({ action: 'apply', moves: payload });
        S.undo = res.undo;
        appliedNow = true;
        savedMsg = res.message;
        toast(res.message);
      }
      render(savedMsg);
    } catch (e) {
      setStatus('Gagal: ' + esc(e.message), 'bad');
      toast('Gagal: ' + e.message, 'error');
    } finally {
      setBusy(false);
    }
    if (results && results.moves.length) preview(0);
  }

  async function preview(index) {
    const m = results && results.moves[index];
    if (!m || busy || !win || !win.__HSLAY) return;
    setBusy(true); setCompare(true);
    el.result.querySelectorAll('.hcal-move').forEach((row) => row.classList.toggle('is-viewing', row.querySelector('[data-see]')?.dataset.see === String(index)));
    const szBefore = m.canSize ? ' · ukuran ' + m.from.size + '%' : '';
    const szAfter = m.canSize ? ' · ukuran ' + m.to.size + '%' : '';
    el.capBText.textContent = m.label + ' (pan ' + num(m.from.pan) + '°, tilt ' + num(m.from.tilt) + '°' + szBefore + ')';
    el.capAText.textContent = m.label + ' (pan ' + num(m.to.pan) + '°, tilt ' + num(m.to.tilt) + '°' + szAfter + ')';
    const keepHtml = el.statusText.innerHTML, keepClass = el.status.className, firstTime = !beforeWin;
    if (firstTime) setStatus('Menyiapkan tampilan pembanding…', '', null);
    try {
      const scene = results.moves.filter((x) => x.scene === m.scene);
      const wb = await ensureBefore();
      await Promise.all([wb.__HSLAY.show(m.scene, scene, 'before', m), win.__HSLAY.show(m.scene, scene, 'after', m)]);
      el.compare.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    } catch (e) {
      toast('Pembanding gagal ditampilkan: ' + e.message, 'error');
    } finally {
      if (firstTime) { el.statusText.innerHTML = keepHtml; el.status.className = keepClass; el.bar.hidden = true; }
      setBusy(false);
    }
  }

  async function applyPicked() {
    const payload = buildPayload(pickedMoves(), results ? results.startViews : []);
    if (!payload.length || busy) return;
    setBusy(true); setStatus('Menyimpan ' + payload.length + ' perbaikan…', '', 0.5);
    try {
      const res = await post({ action: 'apply', moves: payload });
      S.undo = res.undo; appliedNow = true;
      toast(res.message);
      render(res.message);
    } catch (e) {
      setStatus('Gagal: ' + esc(e.message), 'bad');
      toast('Gagal menerapkan: ' + e.message, 'error');
    } finally {
      setBusy(false);
    }
  }

  async function undo() {
    if (!S.undo || busy) return;
    if (!window.confirm('Kembalikan ' + S.undo.count + ' perubahan posisi, ukuran, arah tiba, & judul sebelum perbaikan terakhir?')) return;
    setBusy(true);
    try {
      const res = await post({ action: 'undo' });
      S.undo = res.undo; results = null; appliedNow = false;
      el.result.hidden = true; disposeBefore(); setCompare(false);
      el.frame.src = 'about:blank'; el.cover.hidden = false; win = null;
      setStatus('Semua perubahan dikembalikan. Tekan <b>Perbaiki semua</b> bila ingin menjalankan lagi.');
      toast(res.message, 'info');
    } catch (e) {
      setStatus('Gagal: ' + esc(e.message), 'bad');
      toast('Gagal mengurungkan: ' + e.message, 'error');
    } finally {
      setBusy(false);
    }
  }

  el.fixAll.addEventListener('click', () => runFlow(true));
  el.scan.addEventListener('click', () => runFlow(false));
  el.cancel.addEventListener('click', () => { cancelled = true; setStatus('Membatalkan setelah panorama ini selesai…'); });
  el.apply.addEventListener('click', applyPicked);
  el.undo.addEventListener('click', undo);
  el.result.addEventListener('change', (e) => { if (e.target.matches('input[data-i]')) refresh(); });
  el.result.addEventListener('click', (e) => { const b = e.target.closest('[data-see]'); if (b) preview(Number(b.dataset.see)); });
  refresh();
})();
