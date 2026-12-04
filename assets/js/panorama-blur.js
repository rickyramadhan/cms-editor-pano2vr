/* panorama-blur.js — tab CMS "Panorama Kalibrasi" › Blur privasi.
 *
 * Alur: (1) "Pindai" menjalankan AI panorama-checker di latar (panorama-blur.php action scan -> tools/panorama-blur/pblur.py), kemajuan
 * dipantau tiap ±1 dtk dan hasil per panorama muncul begitu selesai; (2) area tampil sebagai kotak berwarna di pratinjau datar, bisa
 * dicentang/dimatikan, dan area yang terlewat ditandai sendiri dengan "Tandai area" (seret kotak); (3) tiap area punya banding
 * Sebelum/Sesudah (geser pembatasnya); (4) "Terapkan blur" menulis blur ke tile tur (tile asli dicadangkan), "Urungkan blur"
 * mengembalikan tile dari Terapkan terakhir. Pekerjaan latar tetap berjalan walau halaman ditutup; saat dibuka lagi, pemantauan menyambung.
 */
(() => {
  'use strict';
  const root = document.getElementById('pblur'), stateEl = document.getElementById('pbState');
  if (!root || !stateEl) return;
  const S = JSON.parse(stateEl.textContent || '{}');
  const $ = (id) => document.getElementById(id);
  const API = S.api || 'panorama-blur.php';
  const toast = (message, kind = 'success') => { try { (window.cmsToast?.[kind] || window.cmsToast)?.(message); } catch (e) { /* toast opsional */ } };
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const TYPE = { face: 'Wajah', plate: 'Plat nomor', billboard: 'Papan reklame', head: 'Kepala orang', text: 'Tulisan / logo', object: 'Objek', manual: 'Area manual' };
  const KIND = { scan: 'Memindai', apply: 'Menerapkan blur', undo: 'Mengurungkan blur' };
  const NOUN = { scan: 'Pemindaian', apply: 'Penerapan blur', undo: 'Urungkan blur' };   // untuk hasil akhir: "Pemindaian gagal", bukan "Memindai gagal"
  const STOPPED = { scan: 'Hasil panorama yang sudah selesai tetap tersimpan.', apply: 'Panorama yang sudah selesai tetap ter-blur; pakai Urungkan blur untuk mengembalikannya.', undo: 'Sebagian tile mungkin sudah dikembalikan. Tekan Urungkan blur lagi untuk menuntaskannya.' };
  const ACTIVE = ['queued', 'waiting', 'running'];
  const store = {
    get(k, d) { try { const v = localStorage.getItem('pblur.' + k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
    set(k, v) { try { localStorage.setItem('pblur.' + k, JSON.stringify(v)); } catch (e) { /* penyimpanan lokal penuh/dimatikan */ } },
  };
  const el = {
    node: $('pbNode'), prev: $('pbPrev'), next: $('pbNext'), seg: $('pbShowSeg'), mark: $('pbMark'), zin: $('pbZoomIn'), zout: $('pbZoomOut'), zfit: $('pbZoomFit'),
    view: $('pbView'), layer: $('pbLayer'), img: $('pbImg'), svg: $('pbSvg'), draft: $('pbDraft'), busy: $('pbBusy'), busyTitle: $('pbBusyTitle'), busyText: $('pbBusyText'),
    busyBar: $('pbBusyBar'), busyFill: $('pbBusyFill'), hint: $('pbHint'),
    cmpWrap: $('pbCmpWrap'), cmp: $('pbCmp'), cmpA: $('pbCmpBefore'), cmpB: $('pbCmpAfter'), cmpRange: $('pbCmpRange'), cmpType: $('pbCmpType'), cmpText: $('pbCmpText'),
    cats: $('pbCats'), objects: $('pbObjects'), objForm: $('pbObjForm'), objLabel: $('pbObjLabel'), objPrompt: $('pbObjPrompt'),
    status: $('pbStatus'), statusText: $('pbStatusText'), bar: $('pbBar'), barFill: $('pbBarFill'), meta: $('pbStatusMeta'), time: $('pbStatusTime'), stop: $('pbStop'),
    regions: $('pbRegions'), regTitle: $('pbRegTitle'), regCount: $('pbRegCount'), panos: $('pbPanos'), panoCount: $('pbPanoCount'), all: $('pbAll'),
    scan: $('pbScan'), apply: $('pbApply'), applyCount: $('pbApplyCount'), undo: $('pbUndo'), undoCount: $('pbUndoCount'),
  };
  const panos = (S.panoramas || []).filter((p) => p.node);
  const order = panos.map((p) => p.node);
  const nameOf = (node) => (panos.find((p) => p.node === node)?.name || '') || node;
  const titles = () => Object.fromEntries(panos.map((p) => [p.node, nameOf(p.node)]));
  let nodes = {}, job = null, undo = null, available = !!S.available, reason = S.reason || '';
  let cur = store.get('cur.' + S.location, '') ;
  if (!order.includes(cur)) cur = order[0] || '';
  let stopping = '', selected = '', marking = false, showOrig = false, pollTimer = 0, imgBusy = false, adding = false, refreshed = new Set();
  const unchecked = new Set(store.get('unchecked.' + S.location, []));
  let objects = store.get('objects', []);
  const catsSaved = store.get('cats', null);
  if (catsSaved) el.cats.querySelectorAll('[data-cat]').forEach((c) => { if (c.dataset.cat in catsSaved) c.checked = !!catsSaved[c.dataset.cat]; });

  const post = async (action, body = {}) => {
    const res = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: S.csrf, id_lokasi: S.location, action, ...body }) });
    const data = await res.json().catch(() => ({ success: false, message: 'Jawaban server tidak terbaca (HTTP ' + res.status + ').' }));
    if (!data.success) throw new Error(data.message || 'Permintaan gagal.');
    return data;
  };
  const imgUrl = (node, f, v) => API + '?img=1&lokasi=' + encodeURIComponent(S.location) + '&node=' + encodeURIComponent(node) + '&f=' + encodeURIComponent(f) + (v ? '&v=' + v : '');
  const isActive = () => !!job && ACTIVE.includes(job.state);
  const regionsOf = (node) => nodes[node]?.regions || [];
  const pending = (node) => regionsOf(node).filter((r) => r.on && !r.applied);
  const counts = (list) => list.reduce((m, r) => (m[r.type] = (m[r.type] || 0) + 1, m), {});
  const countText = (c) => Object.entries(c).map(([t, n]) => n + ' ' + (TYPE[t] || t).toLowerCase()).join(' · ');
  const dur = (s) => { s = Math.max(0, Math.round(s)); return s < 60 ? s + ' dtk' : Math.floor(s / 60) + ' mnt ' + String(s % 60).padStart(2, '0') + ' dtk'; };

  /* ------------------------------------------------ penampil datar (zoom + geser + tandai area) */
  let z = 1, tx = 0, ty = 0;
  const vw = () => el.view.clientWidth || 800, vh = () => el.view.clientHeight || 400;
  const clampView = () => {
    const W = vw() * z, H = W / 2;
    tx = Math.min(0, Math.max(vw() - W, tx));
    ty = H <= vh() ? (vh() - H) / 2 : Math.min(0, Math.max(vh() - H, ty));
  };
  const paint = () => { clampView(); el.layer.style.width = (vw() * z) + 'px'; el.layer.style.transform = 'translate(' + tx.toFixed(1) + 'px,' + ty.toFixed(1) + 'px)'; el.view.dataset.zoom = z > 1.01 ? 'in' : 'fit'; };
  const zoomAt = (f, cx = vw() / 2, cy = vh() / 2) => {
    const nz = Math.min(12, Math.max(1, z * f)), k = nz / z;
    tx = cx - (cx - tx) * k; ty = cy - (cy - ty) * k; z = nz; paint();
  };
  const focusRegion = (r) => {   // perbesar ke area yang dipilih bila masih seluruh panorama
    if (!r?.poly?.length) return;
    const xs = r.poly.map((p) => p[0]), ys = r.poly.map((p) => p[1]);
    const cx = (Math.min(...xs) + Math.max(...xs)) / 2, cy = (Math.min(...ys) + Math.max(...ys)) / 2;
    const span = Math.max(Math.max(...xs) - Math.min(...xs), (Math.max(...ys) - Math.min(...ys)) / 2, 0.01);
    if (z < 1.5) z = Math.min(8, Math.max(2.5, 0.18 / span));
    const W = vw() * z;
    tx = vw() / 2 - (((cx % 1) + 1) % 1) * W; ty = vh() / 2 - cy * W / 2; paint();
  };
  if ('ResizeObserver' in window) new ResizeObserver(paint).observe(el.view);
  window.addEventListener('resize', paint);
  el.view.addEventListener('wheel', (e) => {
    e.preventDefault();
    const r = el.view.getBoundingClientRect();
    zoomAt(e.deltaY < 0 ? 1.25 : 0.8, e.clientX - r.left, e.clientY - r.top);
  }, { passive: false });
  el.zin.addEventListener('click', () => zoomAt(1.5));
  el.zout.addEventListener('click', () => zoomAt(1 / 1.5));
  el.zfit.addEventListener('click', () => { z = 1; paint(); });
  el.view.addEventListener('keydown', (e) => {
    if (e.key === '+' || e.key === '=') zoomAt(1.25); else if (e.key === '-') zoomAt(0.8); else if (e.key === '0') { z = 1; paint(); }
    else if (e.key === 'Escape' && marking) setMarking(false); else return;
    e.preventDefault();
  });
  el.view.addEventListener('dblclick', (e) => { if (marking) return; const r = el.view.getBoundingClientRect(); zoomAt(2, e.clientX - r.left, e.clientY - r.top); });

  const frac = (e) => { const r = el.layer.getBoundingClientRect(); return [(e.clientX - r.left) / r.width, Math.min(1, Math.max(0, (e.clientY - r.top) / r.height))]; };
  let drag = null;
  el.view.addEventListener('pointerdown', (e) => {
    if (e.button !== 0 || imgBusy) return;
    el.view.setPointerCapture(e.pointerId);
    drag = { x: e.clientX, y: e.clientY, tx, ty, moved: false, start: frac(e), target: e.target };
    if (marking) { el.draft.hidden = false; drawDraft(drag.start, drag.start); }
  });
  el.view.addEventListener('pointermove', (e) => {
    if (!drag) return;
    if (Math.abs(e.clientX - drag.x) + Math.abs(e.clientY - drag.y) > 4) drag.moved = true;
    if (marking) { drawDraft(drag.start, frac(e)); return; }
    tx = drag.tx + e.clientX - drag.x; ty = drag.ty + e.clientY - drag.y; paint();
  });
  const endDrag = (e) => {
    if (!drag) return;
    const d = drag; drag = null;
    if (marking) {
      const end = frac(e);
      if (!d.moved) { el.draft.hidden = true; return; }
      addRegion([Math.min(d.start[0], end[0]), Math.min(d.start[1], end[1]), Math.max(d.start[0], end[0]), Math.max(d.start[1], end[1])]);
      return;
    }
    if (!d.moved) { const g = d.target.closest?.('[data-id]'); if (g) select(g.dataset.id, false); }
  };
  el.view.addEventListener('pointerup', endDrag);
  el.view.addEventListener('pointercancel', () => { drag = null; if (!adding) el.draft.hidden = true; });
  const drawDraft = (a, b) => {
    const x0 = Math.min(a[0], b[0]), y0 = Math.min(a[1], b[1]);
    Object.assign(el.draft.style, { left: (x0 * 100) + '%', top: (y0 * 100) + '%', width: (Math.abs(b[0] - a[0]) * 100) + '%', height: (Math.abs(b[1] - a[1]) * 100) + '%' });
  };
  const setMarking = (on) => {
    marking = on; el.mark.setAttribute('aria-pressed', on ? 'true' : 'false'); el.mark.classList.toggle('is-on', on); el.view.classList.toggle('is-marking', on);
    el.hint.textContent = on ? 'Seret kotak di sekitar wajah, plat, atau papan yang terlewat. Esc untuk batal.' : 'Seret untuk menggeser, roda mouse untuk memperbesar. Klik kotak berwarna untuk melihat Sebelum/Sesudah-nya.';
    if (!on && !adding) el.draft.hidden = true;
  };
  el.mark.addEventListener('click', () => setMarking(!marking));

  /* ------------------------------------------------ gambar panorama + kotak area */
  const showBusy = (title, text = '', pct = null) => {
    el.busy.hidden = false; el.busyTitle.textContent = title; el.busyText.textContent = text;
    el.busyBar.hidden = pct === null; if (pct !== null) el.busyFill.style.width = Math.max(2, Math.min(100, pct)) + '%';
  };
  const hideBusy = () => { el.busy.hidden = true; };
  const loadImage = () => {
    const n = nodes[cur] || {};
    const useOrig = showOrig && n.orig;
    const url = imgUrl(cur, useOrig ? 'orig' : 'pano', useOrig ? n.orig : n.pano);
    if (el.img.dataset.src === url) return;
    el.img.dataset.src = url; imgBusy = true;
    if (!n.pano) showBusy('Menyiapkan pratinjau panorama…', 'Tile dirakit sekali menjadi gambar datar; berikutnya langsung tampil.');
    else showBusy('Memuat panorama…');
    el.img.src = url;
  };
  el.img.addEventListener('load', () => {
    imgBusy = false; renderBusy();
    if (nodes[cur] && !nodes[cur].pano) nodes[cur].pano = Date.now();   // pratinjau baru dibuat server
  });
  el.img.addEventListener('error', () => {
    imgBusy = false; hideBusy();
    showBusy('Pratinjau panorama gagal dibuat.', available ? 'Muat ulang halaman, atau periksa tile panorama ini.' : reason);
  });
  const svgNS = 'http://www.w3.org/2000/svg';
  const drawRegions = () => {
    el.svg.textContent = '';
    for (const r of regionsOf(cur)) {
      if (!r.poly?.length) continue;
      const g = document.createElementNS(svgNS, 'g');
      g.dataset.id = r.id;
      g.setAttribute('class', 't-' + r.type + (r.on ? '' : ' is-off') + (r.applied ? ' is-applied' : '') + (r.id === selected ? ' is-sel' : ''));
      const t = document.createElementNS(svgNS, 'title');
      t.textContent = (r.label || TYPE[r.type]) + (r.applied ? ' — sudah di-blur' : r.on ? ' — akan di-blur' : ' — tidak di-blur');
      g.appendChild(t);
      const xs = r.poly.map((p) => p[0]);
      const shifts = [0]; if (Math.min(...xs) < 0) shifts.push(1); if (Math.max(...xs) > 1) shifts.push(-1);
      for (const s of shifts) {
        const p = document.createElementNS(svgNS, 'polygon');
        p.setAttribute('points', r.poly.map(([x, y]) => ((x + s) * 2000).toFixed(1) + ',' + (y * 1000).toFixed(1)).join(' '));
        p.setAttribute('vector-effect', 'non-scaling-stroke');
        g.appendChild(p);
      }
      el.svg.appendChild(g);
    }
  };

  /* ------------------------------------------------ banding Sebelum / Sesudah */
  el.cmpRange.addEventListener('input', () => el.cmp.style.setProperty('--p', el.cmpRange.value + '%'));
  const showCompare = (r) => {
    if (!r) { el.cmpWrap.hidden = true; return; }
    el.cmpWrap.hidden = false;
    el.cmpType.textContent = TYPE[r.type] || 'Area';
    el.cmpType.className = 't-' + r.type;
    const state = r.applied ? 'sudah di-blur di tur' : r.on ? 'pratinjau, di-blur saat Terapkan' : 'tidak di-blur (centang dimatikan)';
    el.cmpText.textContent = (r.label && r.label !== TYPE[r.type] ? r.label + ' · ' : '') + (r.score ? 'keyakinan AI ' + Math.round(r.score * 100) + '% · ' : '') + state;
    el.cmpA.src = imgUrl(cur, r.id + '-a', r.v || 1);
    el.cmpB.src = imgUrl(cur, r.id + '-b', r.v || 1);
    el.cmp.classList.toggle('is-off', !r.on && !r.applied);
  };
  const select = (id, zoom = true) => {
    selected = id;
    const r = regionsOf(cur).find((x) => x.id === id);
    drawRegions(); renderRegions(); showCompare(r);
    if (r && zoom) focusRegion(r);
  };

  /* ------------------------------------------------ daftar area panorama ini */
  const renderRegions = () => {
    const n = nodes[cur], list = regionsOf(cur);
    el.regTitle.textContent = 'Area di ' + nameOf(cur);
    el.regCount.textContent = list.length ? list.length + ' area' : '';
    if (!list.length) {
      const msg = !n?.scanned ? 'Panorama ini belum dipindai. Tekan <b>Pindai</b>, atau pakai <b>Tandai area</b> untuk menandai sendiri.'
        : 'Tidak ada temuan. Bila ada yang terlewat, pakai <b>Tandai area</b>.';
      el.regions.innerHTML = '<li class="pb-empty">' + msg + '</li>' + warnHtml(n);
      return;
    }
    el.regions.innerHTML = list.map((r) => {
      const meta = [r.manual ? 'ditandai sendiri' : (r.score ? 'keyakinan ' + Math.round(r.score * 100) + '%' + (r.low && !r.applied ? ' (rendah, periksa dulu)' : '') : 'otomatis')];
      if (r.label && r.label !== TYPE[r.type]) meta.unshift(esc(r.label));
      const side = r.applied ? '<span class="pb-badge">sudah di-blur</span>'
        : r.manual ? '<button type="button" class="pb-del" data-del="' + esc(r.id) + '" title="Hapus area ini" aria-label="Hapus area ini"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>' : '';
      return '<li class="pb-reg' + (r.id === selected ? ' is-sel' : '') + (r.on || r.applied ? '' : ' is-off') + '" data-id="' + esc(r.id) + '">'
        + '<input type="checkbox" data-toggle="' + esc(r.id) + '"' + (r.on || r.applied ? ' checked' : '') + (r.applied || isActive() && job.kind !== 'scan' ? ' disabled' : '') + ' aria-label="Blur ' + esc(TYPE[r.type] || 'area') + '">'
        + '<button type="button" class="pb-reg-main" data-pick="' + esc(r.id) + '"><i class="pb-dot t-' + esc(r.type) + '" aria-hidden="true"></i><span><b>' + esc(TYPE[r.type] || 'Area') + '</b><small>' + meta.join(' · ') + '</small></span></button>'
        + side + '</li>';
    }).join('') + warnHtml(n);
  };
  const warnHtml = (n) => (n?.warnings || []).length ? '<li class="pb-warn">Sebagian deteksi gagal: ' + esc(n.warnings.join(' | ').slice(0, 300)) + '</li>' : '';
  el.regions.addEventListener('click', async (e) => {
    const pick = e.target.closest('[data-pick]'), del = e.target.closest('[data-del]');
    if (pick) select(pick.dataset.pick);
    if (del) {
      try { const d = await post('remove', { node: cur, id: del.dataset.del }); nodes[cur] = d.node; if (selected === del.dataset.del) selected = ''; renderAll(); showCompare(regionsOf(cur).find((r) => r.id === selected)); }
      catch (err) { toast(err.message, 'error'); }
    }
  });
  el.regions.addEventListener('change', async (e) => {
    const box = e.target.closest('[data-toggle]');
    if (!box) return;
    try { const d = await post('toggle', { node: cur, ids: [box.dataset.toggle], on: box.checked }); nodes[cur] = d.node; renderAll(); if (selected) showCompare(regionsOf(cur).find((r) => r.id === selected)); }
    catch (err) { box.checked = !box.checked; toast(err.message, 'error'); }
  });
  el.regions.addEventListener('mouseover', (e) => { const li = e.target.closest('[data-id]'); el.svg.querySelectorAll('.is-hover').forEach((g) => g.classList.remove('is-hover')); if (li) el.svg.querySelector('[data-id="' + CSS.escape(li.dataset.id) + '"]')?.classList.add('is-hover'); });
  el.regions.addEventListener('mouseleave', () => el.svg.querySelectorAll('.is-hover').forEach((g) => g.classList.remove('is-hover')));

  /* ------------------------------------------------ daftar panorama */
  const renderPanos = () => {
    const working = isActive() ? job.cur?.node : '';
    el.panos.innerHTML = panos.map((p) => {
      const n = nodes[p.node] || {}, list = n.regions || [];
      const applied = list.filter((r) => r.applied).length, todo = list.filter((r) => r.on && !r.applied).length;
      let sub = !n.scanned && !list.length ? 'belum dipindai' : list.length ? countText(counts(list)) : 'tidak ada temuan';
      if (applied) sub += ' · ' + applied + ' sudah di-blur';
      const flag = p.node === working ? '<i class="pb-spin is-sm" aria-label="sedang diproses"></i>' : todo ? '<b class="pb-todo" title="' + todo + ' area menunggu Terapkan">' + todo + '</b>' : '';
      return '<li class="pb-pano' + (p.node === cur ? ' is-cur' : '') + (p.node === working ? ' is-work' : '') + '" data-node="' + esc(p.node) + '">'
        + '<input type="checkbox" data-check="' + esc(p.node) + '"' + (unchecked.has(p.node) ? '' : ' checked') + ' aria-label="Sertakan ' + esc(nameOf(p.node)) + ' saat Pindai">'
        + '<button type="button" class="pb-pano-main" data-open="' + esc(p.node) + '">' + (p.thumb ? '<img src="' + esc(p.thumb) + '" alt="" loading="lazy">' : '<i class="pb-thumb-empty"></i>')
        + '<span><b>' + esc(nameOf(p.node)) + '</b><small>' + esc(sub) + '</small></span></button>' + flag + '</li>';
    }).join('');
    const on = panos.length - [...unchecked].filter((n) => order.includes(n)).length;
    el.panoCount.textContent = on + ' dari ' + panos.length + ' dicentang';
    el.all.checked = on === panos.length; el.all.indeterminate = on > 0 && on < panos.length;
  };
  el.panos.addEventListener('click', (e) => { const b = e.target.closest('[data-open]'); if (b) openNode(b.dataset.open); });
  el.panos.addEventListener('change', (e) => {
    const c = e.target.closest('[data-check]'); if (!c) return;
    if (c.checked) unchecked.delete(c.dataset.check); else unchecked.add(c.dataset.check);
    store.set('unchecked.' + S.location, [...unchecked]); renderPanos();
  });
  el.all.addEventListener('change', () => {
    if (el.all.checked) unchecked.clear(); else order.forEach((n) => unchecked.add(n));
    store.set('unchecked.' + S.location, [...unchecked]); renderPanos();
  });

  /* ------------------------------------------------ pilih panorama */
  el.node.innerHTML = panos.map((p) => '<option value="' + esc(p.node) + '">' + esc(nameOf(p.node)) + (nameOf(p.node) !== p.node ? ' (' + esc(p.node) + ')' : '') + '</option>').join('');
  const openNode = (node) => {
    if (!order.includes(node)) return;
    if (node !== cur) { cur = node; selected = ''; showOrig = false; z = 1; store.set('cur.' + S.location, cur); }
    el.node.value = cur;
    const list = regionsOf(cur);
    if (!selected && list.length) selected = (list.find((r) => r.on && !r.applied) || list[0]).id;
    renderAll(); loadImage(); paint();
    showCompare(list.find((r) => r.id === selected));
  };
  el.node.addEventListener('change', () => openNode(el.node.value));
  el.prev.addEventListener('click', () => openNode(order[(order.indexOf(cur) - 1 + order.length) % order.length]));
  el.next.addEventListener('click', () => openNode(order[(order.indexOf(cur) + 1) % order.length]));
  el.seg.addEventListener('click', (e) => {
    const b = e.target.closest('[data-show]'); if (!b) return;
    showOrig = b.dataset.show === 'orig';
    el.seg.querySelectorAll('[data-show]').forEach((x) => x.classList.toggle('is-on', x === b));
    loadImage();
  });

  /* ------------------------------------------------ objek tambahan */
  const renderObjects = () => {
    el.objects.innerHTML = objects.map((o, i) => '<span class="pb-chip"><i class="pb-dot t-object" aria-hidden="true"></i>' + esc(o.label) + ' <small>' + esc(o.prompt) + '</small><button type="button" data-obj-del="' + i + '" aria-label="Hapus ' + esc(o.label) + '">×</button></span>').join('');
  };
  el.objects.addEventListener('click', (e) => { const b = e.target.closest('[data-obj-del]'); if (!b) return; objects.splice(Number(b.dataset.objDel), 1); store.set('objects', objects); renderObjects(); });
  let trTimer = 0, trSeq = 0;
  el.objLabel.addEventListener('input', () => {
    clearTimeout(trTimer);
    const text = el.objLabel.value.trim();
    el.objPrompt.hidden = text === '';
    if (!text) { el.objPrompt.value = ''; return; }
    if (el.objPrompt.dataset.edited === '1') return;
    trTimer = setTimeout(async () => {   // AI pencari objek hanya mengerti bahasa Inggris
      const seq = ++trSeq;
      try { const en = await window.cmsTranslateRemote?.(text, 'en'); if (seq === trSeq && en && el.objPrompt.dataset.edited !== '1') el.objPrompt.value = String(en).toLowerCase().replace(/[^a-z0-9 -]/g, '').trim(); }
      catch (e) { /* terjemahan gagal: isi sendiri */ }
    }, 500);
  });
  el.objPrompt.addEventListener('input', () => { el.objPrompt.dataset.edited = el.objPrompt.value ? '1' : ''; });
  el.objForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const label = el.objLabel.value.trim(), prompt = el.objPrompt.value.trim().toLowerCase();
    if (!label) return;
    if (!/^[a-z0-9 -]{2,40}$/.test(prompt)) { el.objPrompt.hidden = false; el.objPrompt.focus(); toast('Isi kata kunci bahasa Inggris untuk AI, mis. "trash can".', 'error'); return; }
    objects.push({ label, prompt }); store.set('objects', objects);
    el.objLabel.value = ''; el.objPrompt.value = ''; el.objPrompt.dataset.edited = ''; el.objPrompt.hidden = true; renderObjects();
  });
  el.cats.addEventListener('change', () => store.set('cats', Object.fromEntries([...el.cats.querySelectorAll('[data-cat]')].map((c) => [c.dataset.cat, c.checked]))));

  /* ------------------------------------------------ status + tombol */
  const renderJob = () => {
    const active = isActive();
    root.classList.toggle('is-busy', active);
    el.scan.disabled = active || !available;
    el.undo.disabled = active || !undo || !available;
    el.undoCount.hidden = !undo; el.undoCount.textContent = undo ? String(undo.count) : '0';
    el.undo.title = undo ? 'Kembalikan tile dari blur terakhir (' + undo.regions + ' area di ' + undo.panoramas + ' panorama, ' + (undo.time || '').replace('T', ' ') + ')' : 'Belum ada blur yang bisa diurungkan';
    const todo = order.reduce((s, n) => s + pending(n).length, 0);
    el.applyCount.textContent = String(todo);
    el.apply.disabled = active || !todo || !available;
    el.mark.disabled = !available;
    el.status.classList.remove('is-ok', 'is-warn', 'is-bad');
    el.meta.hidden = !active; el.bar.hidden = !active;
    if (!available) { el.status.classList.add('is-warn'); el.statusText.textContent = reason; return; }
    if (active) {
      const where = job.cur ? 'Panorama ' + job.cur.i + ' dari ' + job.cur.n + ' · ' + esc(job.cur.title || nameOf(job.cur.node)) : '';
      el.statusText.innerHTML = '<b>' + KIND[job.kind] + '</b>' + (where ? ' — ' + where : '') + '<br><span class="pb-stage">' + esc(job.stage || '') + '</span>';
      el.barFill.style.width = Math.max(2, Number(job.pct) || 0) + '%';
      const elapsed = (job.now || Date.now() / 1000) - (job.started || job.created || job.now);
      const pct = Number(job.pct) || 0;
      el.time.textContent = (job.state === 'waiting' ? 'Menunggu giliran · ' : '') + 'berjalan ' + dur(elapsed) + (pct > 3 && pct < 100 ? ' · perkiraan sisa ' + dur(elapsed * (100 - pct) / pct) : '');
      el.stop.disabled = stopping === job.id; el.stop.textContent = stopping === job.id ? 'Menghentikan…' : 'Hentikan';
      return;
    }
    if (job && job.state === 'failed') { el.status.classList.add('is-bad'); el.statusText.innerHTML = '<b>' + NOUN[job.kind] + ' gagal.</b> ' + esc(job.error || ''); return; }
    if (job && job.state === 'cancelled') { el.status.classList.add('is-warn'); el.statusText.innerHTML = '<b>' + NOUN[job.kind] + ' dihentikan.</b> ' + (STOPPED[job.kind] || ''); return; }
    if (todo) { el.statusText.innerHTML = '<b>' + todo + ' area</b> siap di-blur. Periksa tiap area (Sebelum/Sesudah), matikan centang yang bukan privasi, lalu tekan <b>Terapkan blur</b>.'; return; }
    const applied = order.reduce((s, n) => s + regionsOf(n).filter((r) => r.applied).length, 0);
    if (applied) { el.status.classList.add('is-ok'); el.statusText.innerHTML = '<b>' + applied + ' area sudah di-blur</b> di tur ini. Pindai lagi untuk mencari yang lain, atau Urungkan blur untuk mengembalikan tile asli.'; return; }
    const scanned = order.filter((n) => nodes[n]?.scanned).length;
    el.statusText.innerHTML = scanned ? '<b>' + scanned + ' panorama</b> sudah dipindai, tidak ada yang perlu di-blur. Bila ada yang terlewat, pakai <b>Tandai area</b>.'
      : 'Centang panorama di bawah lalu tekan <b>Pindai</b>. Tur belum berubah sampai Anda menekan <b>Terapkan blur</b>.';
  };
  const renderBusy = () => {
    if (imgBusy) return;
    const active = isActive();
    if (active && (job.kind !== 'scan' || job.cur?.node === cur)) {
      showBusy(job.kind === 'scan' ? 'Memindai panorama ini…' : KIND[job.kind] + '…', job.stage || '', Number(job.pct) || 0);
    } else if (adding) showBusy('Menyiapkan area baru…', 'Membuat pratinjau Sebelum/Sesudah.');
    else hideBusy();
  };
  const renderAll = () => {
    renderPanos(); renderRegions(); drawRegions(); renderJob(); renderBusy();
    const n = nodes[cur];
    el.seg.hidden = !(n && n.orig && (n.regions || []).some((r) => r.applied));   // setelah Urungkan, pano-orig masih ada tetapi tidak ada yang dibandingkan
    if (el.seg.hidden && showOrig) { showOrig = false; el.seg.querySelectorAll('[data-show]').forEach((x) => x.classList.toggle('is-on', x.dataset.show === 'now')); loadImage(); }
  };

  /* ------------------------------------------------ pekerjaan latar */
  const finish = async (j) => {
    try { const d = await post('state'); nodes = d.nodes || nodes; undo = d.undo; } catch (e) { /* data lama tetap dipakai */ }
    const r = j.result || {};
    if (j.state === 'done') {
      if (j.kind === 'scan') {
        const sum = Object.values(j.summary || {}), found = sum.reduce((s, x) => s + (x.found || 0), 0);
        toast('Pemindaian selesai: ' + found + ' area ditemukan di ' + sum.filter((x) => x.found).length + ' dari ' + sum.length + ' panorama.');
      } else if (j.kind === 'apply') toast((r.regions || 0) + ' area di-blur (' + (r.files || 0) + ' berkas tile diganti, aslinya dicadangkan). ' + (j.postNote || ''));
      else toast('Blur diurungkan: tile asli dikembalikan.');
    } else if (j.state === 'failed') toast(NOUN[j.kind] + ' gagal: ' + (j.error || ''), 'error');
    el.img.dataset.src = ''; loadImage();
    const list = regionsOf(cur);
    if (!list.find((x) => x.id === selected)) selected = list.length ? (list.find((x) => x.on && !x.applied) || list[0]).id : '';
    renderAll(); showCompare(list.find((x) => x.id === selected));
  };
  const poll = async () => {
    clearTimeout(pollTimer);
    if (!job) return;
    try {
      const d = await post('status', { job: job.id, have: job.kind === 'scan' ? [...refreshed] : [] });
      job = d.job; undo = d.undo;
      for (const [k, v] of Object.entries(d.nodes || {})) {
        nodes[k] = v; if (job.kind === 'scan') refreshed.add(k);
        if (k === cur) { el.img.dataset.src = ''; loadImage(); }
      }
      if (!ACTIVE.includes(job.state)) { await finish(job); return; }
      renderAll();
    } catch (e) { el.statusText.textContent = 'Memantau proses: ' + e.message; }
    pollTimer = setTimeout(poll, 1100);
  };
  const startJob = async (action, body, confirmText) => {
    if (confirmText && !window.confirm(confirmText)) return;
    try {
      const d = await post(action, body);
      job = d.job; refreshed = new Set(); renderAll(); poll();
    } catch (e) { toast(e.message, 'error'); }
  };
  el.scan.addEventListener('click', () => {
    const list = order.filter((n) => !unchecked.has(n));
    if (!list.length) { toast('Centang minimal satu panorama di daftar.', 'error'); return; }
    const cats = Object.fromEntries([...el.cats.querySelectorAll('[data-cat]')].map((c) => [c.dataset.cat, c.checked]));
    if (!Object.values(cats).some(Boolean) && !objects.length) { toast('Pilih minimal satu jenis yang dicari.', 'error'); return; }
    startJob('scan', { nodes: list, cats, objects, titles: titles() });
  });
  el.apply.addEventListener('click', () => {
    const list = order.filter((n) => pending(n).length), total = list.reduce((s, n) => s + pending(n).length, 0);
    startJob('apply', { nodes: list, titles: titles() }, 'Blur ' + total + ' area di ' + list.length + ' panorama?\n\nBlur ditulis langsung ke tile tur. Tile asli dicadangkan dan bisa dikembalikan dengan "Urungkan blur".');
  });
  el.undo.addEventListener('click', () => {
    if (!undo) return;
    startJob('undo', { titles: titles() }, 'Kembalikan tile asli dari blur terakhir (' + undo.regions + ' area di ' + undo.panoramas + ' panorama)?');
  });
  el.stop.addEventListener('click', async () => {
    if (!job) return;
    stopping = job.id; renderJob();
    try { await post('cancel', { job: job.id }); toast('Permintaan berhenti dikirim; proses berhenti setelah langkah yang sedang berjalan.', 'info'); }
    catch (e) { toast(e.message, 'error'); stopping = ''; renderJob(); }
  });

  /* ------------------------------------------------ area manual */
  const addRegion = async (rect) => {
    if (rect[2] - rect[0] < 0.0015 || rect[3] - rect[1] < 0.003) { el.draft.hidden = true; toast('Kotak terlalu kecil; perbesar panorama lalu seret lagi.', 'error'); return; }
    adding = true; el.draft.classList.add('is-saving'); renderBusy();
    try {
      const d = await post('add', { node: cur, rect });
      nodes[cur] = d.node; selected = d.id;
      setMarking(false);
      renderAll(); showCompare(regionsOf(cur).find((r) => r.id === selected));
      toast('Area ditambahkan. Tekan Terapkan blur untuk menulisnya ke tur.');
    } catch (e) { toast(e.message, 'error'); }
    adding = false; el.draft.classList.remove('is-saving'); el.draft.hidden = true; renderBusy();
  };

  /* ------------------------------------------------ mulai */
  const boot = async () => {
    renderObjects(); el.node.value = cur;
    showBusy('Memuat data blur…');
    try {
      const d = await post('state');
      nodes = d.nodes || {}; job = d.job; undo = d.undo; available = d.available; reason = d.reason || '';
    } catch (e) { toast(e.message, 'error'); }
    openNode(cur);
    if (isActive()) poll();
  };
  boot();
})();
