/* hotspot-inspect.js — menu "AI Hotspot" (Inspeksi Penitikan, docs/inspeksi-penitikan.md).
 *
 * Data: GET hotspot-inspect.php?lokasi= -> { nodes[{id,name,air,north,issues,hotspots[...]}], stats, review{hotspots,adds,nodes} }.
 * Kartu perjalanan (sebelum klik | tiba | melihat balik) dirender di sini dari tile kubus tur (cf_0..5/l_0/c_0/tile_0.webp), tanpa memuat tur.
 * Pratinjau perangkat: tur sungguhan di dua bingkai (desktop 1366x768, HP 390x844, ?cms_preview), dibuka di panorama & arah hotspot;
 * lebar tampil hotspot diukur dengan jejak visual mesin Kalibrasi (hotspot-calibration-engine.js › _visibleRects).
 * Simpan: hotspot-editor-save.php (heApply) per panorama; catatan/tanda cek: POST hotspot-inspect.php action "review".
 * Arah Pano2VR: pan positif = berputar ke kiri; kompas = pannorth - pan.
 */
(() => {
  'use strict';
  const stEl = document.getElementById('hiState'); if (!stEl) return;
  const S = JSON.parse(stEl.textContent || '{}');
  const $ = (id) => document.getElementById(id);
  const el = (t, c, x) => { const e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; };
  const toast = (m, k = 'success') => { try { (window.cmsToast?.[k] || window.cmsToast)?.(m); } catch (e) { /* opsional */ } };
  const LV = { error: 'Galat', warn: 'Peringatan', info: 'Info', ok: 'Lulus' };
  const CODE = { arah: 'Arah', balik: 'Jalan balik', jauh: 'Lompatan jauh', lompat: 'Melewati panorama', ramai: 'Menumpuk', judul: 'Judul', langit: 'Di atas horizon', utara: 'Arah utara', buntu: 'Buntu', akses: 'Nama akses', tiba: 'Pandangan tiba', lokasi: 'Lokasi terdekat' };
  const KIND = { land: 'Darat', dg: 'Drone ke darat', air: 'Drone' };
  let data = null, filter = 'all', sel = null, findQ = '';

  const level = (h) => { const r = review(h); if (r?.checked && r.verdict === 'ok') return 'ok'; const l = h.issues.map((i) => i.level); return l.includes('error') ? 'error' : l.includes('warn') ? 'warn' : l.includes('info') ? 'info' : 'ok'; };
  const key = (n, h) => n.id + '|' + h.id;
  const review = (h) => data?.review?.hotspots?.[h._key] || null;
  const nodeOf = (id) => data.nodes.find((n) => n.id === id);
  const thumb = (id) => S.tourBase.replace(/[^/]+\/$/, '') + 'smart-kit/packs/' + (S.region || 'badung') + '/' + S.location + '/img/scenes/' + id + '.webp';

  async function load() {
    $('hiList').innerHTML = '<p class="hi-loading">Memeriksa penitikan…</p>';
    const r = await fetch('hotspot-inspect.php?lokasi=' + encodeURIComponent(S.location), { cache: 'no-store' });
    const j = await r.json(); if (!r.ok) { $('hiList').innerHTML = ''; $('hiList').append(el('p', 'hi-loading', j.message || 'Gagal memeriksa.')); return; }
    data = j;
    for (const n of data.nodes) for (const h of n.hotspots) { h._key = key(n, h); h._node = n; }
    summary(); filters(); list();
    const pend = Object.values(data.review.hotspots || {}).filter((r) => !r.checked && r.fix && r.verdict !== 'ok').length + (data.review.adds || []).filter((a) => !a.done).length;
    $('hiApplyAll').hidden = !pend; $('hiApplyAll').lastChild.textContent = `Terapkan semua usulan inspektur (${pend})`;
    if (sel) { const n = nodeOf(sel.node); const h = n?.hotspots.find((x) => x.id === sel.id); if (h) detail(h); }
  }

  function summary() {
    const s = data.stats; $('hiScore').textContent = s.score + '%';
    $('hiScore').parentElement.style.setProperty('--p', s.score);
    const c = $('hiCounts'); c.innerHTML = '';
    const by = {}; for (const n of data.nodes) for (const i of [...n.issues, ...n.hotspots.flatMap((h) => h.issues)]) by[i.code] = (by[i.code] || 0) + 1;
    c.append(el('span', 'hi-chip', `${data.nodes.length} panorama · ${s.hotspots} hotspot`));
    for (const [k, v] of Object.entries(by).sort((a, b) => b[1] - a[1])) c.append(el('span', 'hi-chip', `${CODE[k] || k} ${v}`));
    const rv = Object.keys(data.review.hotspots || {}).length; if (rv) c.append(el('span', 'hi-chip is-ai', `Inspektur AI: ${rv} hotspot dinilai`));
  }

  function filters() {
    const box = $('hiFilters'); box.innerHTML = '';
    const all = data.nodes.flatMap((n) => n.hotspots);
    const n = (f) => all.filter((h) => f(h)).length;
    for (const [k, label, f] of [['all', 'Semua', () => true], ['error', 'Galat', (h) => level(h) === 'error'], ['warn', 'Peringatan', (h) => level(h) === 'warn'], ['ai', 'Usulan inspektur', (h) => { const r = review(h); return r && r.verdict !== 'ok' && !r.checked; }], ['todo', 'Belum dicek', (h) => !review(h)?.checked]]) {
      if (k === 'all' && addsList().length) { const ab = el('button', 'hi-filter' + (filter === 'add' ? ' is-on' : ''), `Usulan tambah ${addsList().length}`); ab.type = 'button'; ab.onclick = () => { filter = 'add'; filters(); list(); }; box.append(ab); }
      const b = el('button', 'hi-filter' + (filter === k ? ' is-on' : ''), `${label} ${n(f)}`); b.type = 'button'; b.onclick = () => { filter = k; filters(); list(); }; box.append(b);
    }
  }
  const pass = (h) => {
    if (findQ && !(h.title + ' ' + h.toName + ' ' + h._node.name + ' ' + h._node.id).toLowerCase().includes(findQ)) return false;
    const r = review(h);
    if (filter === 'add') return false;
    return filter === 'all' || (filter === 'ai' ? r && r.verdict !== 'ok' && !r.checked : filter === 'todo' ? !r?.checked : level(h) === filter);
  };

  const ADD_KIND = { balik: 'Jalan balik', drone: 'Drone ke darat', yatim: 'Panorama tak terjangkau' };
  /* usulan tambah hotspot (mesin) + catatan inspektur; selalu dicek visual dulu di detail sebelum ditambah */
  function addsList() {
    const seen = new Set(), out = [];
    for (const a of [...(data.review.adds || []).filter((x) => !x.done).map((x) => ({ ...x, kind: x.kind || 'balik', why: x.note || '', ai: true })), ...(data.adds || [])]) {
      const k = a.node + '>' + a.to; if (seen.has(k) || nodeOf(a.node)?.hotspots.some((x) => x.to === a.to)) continue; seen.add(k); out.push(a);
    }
    return out;
  }
  function extras(box) {
    const adds = addsList();
    if (adds.length) {
      const g = el('details', 'hi-node'); g.open = filter === 'add';
      const s = el('summary'); const t = el('span', 'hi-nt'); t.append(el('b', null, `Usulan tambah hotspot (${adds.length})`), el('small', null, 'jalan balik · drone ke darat · panorama tak terjangkau')); s.append(t, el('i', 'hi-dot is-info')); g.append(s);
      for (const a of adds) {
        const b = el('button', 'hi-hs' + (sel?.add === a.node + '>' + a.to ? ' is-sel' : '')); b.type = 'button';
        b.append(el('i', 'hi-dot is-info'), el('span', 'hi-ht', `${ADD_KIND[a.kind] || a.kind}: ${nodeOf(a.node)?.name || a.node} → ${a.title}`)); if (a.ai) b.append(el('em', 'hi-v is-ubah', 'inspektur'));
        b.onclick = () => { sel = { add: a.node + '>' + a.to }; list(); addDetail(a); }; g.append(b);
      }
      box.append(g);
    }
    const nb = data.nearby || [];
    if (nb.length) {
      const g = el('details', 'hi-node'); const bad = nb.filter((x) => x.issues.length);
      const s = el('summary'); const t = el('span', 'hi-nt'); t.append(el('b', null, 'Hotspot lokasi terdekat'), el('small', null, `${nb.length} lokasi · dicek dengan GPS tur tujuan · drone ${nb[0].drone}`)); s.append(t, el('i', 'hi-dot is-' + (bad.some((x) => x.issues.some((i) => i.level === 'error')) ? 'error' : bad.length ? 'warn' : 'ok'))); g.append(s);
      for (const x of nb) {
        const p = el('p', 'hi-nissue is-' + (x.issues[0]?.level || 'ok'));
        p.textContent = `${x.name}${x.hidden ? ' (disembunyikan)' : ''} · ${x.gpsKm ?? '?'} km · pan ${x.pan ?? '–'}° (GPS ${x.gpsPan ?? '?'}°)` + (x.issues.length ? ' · ' + x.issues.map((i) => i.msg).join(' ') : ' · sesuai');
        g.append(p);
      }
      const a = el('a', 'pin-btn', 'Perbaiki di tab URL Lokasi'); a.href = `?tab=urlloc&lokasi=${encodeURIComponent(S.location)}`; g.append(a);
      box.append(g);
    }
    const log = data.review.changelog || [];
    if (log.length) {
      const g = el('details', 'hi-node'); const sm = data.review.summary || {};
      const s = el('summary'); const t = el('span', 'hi-nt');
      t.append(el('b', null, `Log perubahan inspektur (${log.length})`), el('small', null, sm.score ? `skor ${sm.score} · ${sm.date || ''}` : 'catatan perubahan untuk tim penitikan'));
      s.append(t, el('i', 'hi-dot is-ok')); g.append(s);
      for (const x of log) {
        const lv = x.type === 'hapus' ? 'warn' : x.type === 'tambah' ? 'info' : 'ai';
        g.append(el('p', 'hi-nissue is-' + lv, `[${x.type}] ${x.target}: ${x.detail}`));
      }
      box.append(g);
    }
  }
  function addDetail(a) {
    const box = $('hiDetail'); box.innerHTML = ''; const n = nodeOf(a.node), to = nodeOf(a.to);
    const head = el('header', 'hi-dh'); head.append(el('h3', null, `Tambah: ${n?.name || a.node} → ${a.title}`), el('p', null, `${ADD_KIND[a.kind] || a.kind} · ${a.node} → ${a.to} · pan ${a.pan}°, tilt ${a.tilt}°`)); box.append(head);
    box.append(el('p', 'hi-ai is-ubah', a.why || 'Usulan mesin dari GPS.'));
    const cards = el('div', 'hi-cards'); box.append(cards);
    const cv = (title) => { const f = el('figure'); const c = el('canvas'); c.width = 400; c.height = 250; f.append(c, el('figcaption', null, title)); cards.append(f); return c; };
    render(cv('Posisi usulan (lingkaran biru). Pastikan tepat di tempat tujuan.'), a.node, a.pan, Math.max(-60, Math.min(5, (+a.tilt) + 10)), 75, [{ pan: +a.pan, tilt: +a.tilt, c: '#4fa3ff', t: 'usulan' }]).catch(() => {});
    if (to) render(cv('Tujuan: ' + to.name), to.id, 0, -5, 90, []).catch(() => {});
    const act = el('div', 'hi-actions');
    const b = el('button', 'pin-btn is-primary', 'Tambah hotspot ini'); b.type = 'button'; b.onclick = () => addBack(a, b); act.append(b);
    box.append(act);
  }

  function list() {
    const box = $('hiList'); box.innerHTML = '';
    if (!findQ && (filter === 'all' || filter === 'add')) extras(box);
    for (const n of data.nodes) {
      const hs = n.hotspots.filter(pass); if (!hs.length && !(filter === 'all' && !findQ)) continue;
      const g = el('details', 'hi-node'); g.open = hs.some((h) => sel && h._key === sel.node + '|' + sel.id) || filter !== 'all' || !!findQ;
      const s = el('summary'); const im = el('img'); im.loading = 'lazy'; im.alt = ''; im.src = thumb(n.id); im.onerror = () => { if (im.dataset.f) { im.remove(); return; } im.dataset.f = '1'; im.src = S.tourBase + `tiles/${n.id}/cf_0/l_0/c_0/tile_0.webp`; };
      const t = el('span', 'hi-nt'); t.append(el('b', null, n.name), el('small', null, `${n.id} · ${n.hotspots.length} hotspot${n.air ? ' · drone' : ''}`));
      const worst = ['error', 'warn', 'info'].find((l) => n.hotspots.some((h) => level(h) === l) || n.issues.some((i) => i.level === l)) || 'ok';
      s.append(im, t, el('i', 'hi-dot is-' + worst)); g.append(s);
      for (const i of n.issues) g.append(el('p', 'hi-nissue is-' + i.level, `${CODE[i.code] || i.code}: ${i.msg}`));
      const nn = data.review.nodes?.[n.id]; if (nn) g.append(el('p', 'hi-nissue is-ai', 'Inspektur: ' + nn));
      for (const h of hs) {
        const r = review(h), b = el('button', 'hi-hs' + (sel && h._key === sel.node + '|' + sel.id ? ' is-sel' : '')); b.type = 'button';
        b.append(el('i', 'hi-dot is-' + level(h)), el('span', 'hi-ht', `${h.title || '(tanpa judul)'} → ${h.toName}`));
        if (r) b.append(el('em', 'hi-v is-' + r.verdict + (r.checked ? ' is-done' : ''), r.checked ? 'dicek' : r.verdict));
        b.onclick = () => { sel = { node: n.id, id: h.id }; list(); detail(h); };
        g.append(b);
      }
      box.append(g);
    }
    if (!box.childElementCount) box.append(el('p', 'hi-loading', 'Tidak ada hotspot untuk saringan ini.'));
  }

  /* ---------- render pandangan dari tile kubus (l_0) ---------- */
  const faceCache = new Map();
  function faces(node) {
    if (faceCache.has(node)) return faceCache.get(node);
    const p = Promise.all([0, 1, 2, 3, 4, 5].map((f) => new Promise((res, rej) => {
      const im = new Image(); im.crossOrigin = 'anonymous';
      im.onload = () => { const c = document.createElement('canvas'); c.width = im.width; c.height = im.height; const x = c.getContext('2d'); x.drawImage(im, 0, 0); res({ d: x.getImageData(0, 0, c.width, c.height).data, n: c.width }); };
      im.onerror = rej; im.src = S.tourBase + `tiles/${node}/cf_${f}/l_0/c_0/tile_0.webp`;
    })));
    faceCache.set(node, p); return p;
  }
  const ray = (pan, tilt) => { const p = pan * Math.PI / 180, t = tilt * Math.PI / 180; return [-Math.sin(p) * Math.cos(t), Math.sin(t), Math.cos(p) * Math.cos(t)]; };
  function basis(pan, tilt) {   // kolom: kanan, atas, depan
    const f = ray(pan, tilt), r = ray(pan - 90, 0), u = [r[1] * f[2] - r[2] * f[1], r[2] * f[0] - r[0] * f[2], r[0] * f[1] - r[1] * f[0]];
    return { f, r, u: [-u[0], -u[1], -u[2]] };
  }
  async function render(canvas, node, pan, tilt, fov, marks) {
    const F = await faces(node), W = canvas.width, H = canvas.height, ctx = canvas.getContext('2d'), img = ctx.createImageData(W, H), o = img.data;
    const { f, r, u } = basis(pan, tilt), k = Math.tan(fov * Math.PI / 360) / (W / 2);
    for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
      const a = (x - W / 2 + 0.5) * k, b = (H / 2 - y - 0.5) * k;
      const dx = f[0] + a * r[0] + b * u[0], dy = f[1] + a * r[1] + b * u[1], dz = f[2] + a * r[2] + b * u[2];
      const ax = Math.abs(dx), ay = Math.abs(dy), az = Math.abs(dz); let fi, s, t;
      if (az >= ax && az >= ay) { fi = dz > 0 ? 0 : 2; s = dx / dz; t = dz > 0 ? -dy / dz : dy / dz; }
      else if (ax >= ay) { fi = dx > 0 ? 1 : 3; s = dx > 0 ? -dz / dx : dz / -dx; t = dx > 0 ? -dy / dx : dy / dx; }
      else { fi = dy > 0 ? 4 : 5; s = dy > 0 ? dx / dy : dx / -dy; t = dy > 0 ? dz / dy : dz / dy; }
      const face = F[fi], n = face.n - 2;   // tile l_0 bertepi 1 px (overlap)
      const px = Math.min(n - 1, Math.max(0, ((s + 1) / 2 * n) | 0)) + 1, py = Math.min(n - 1, Math.max(0, ((t + 1) / 2 * n) | 0)) + 1, q = (py * face.n + px) * 4, w = (y * W + x) * 4;
      o[w] = face.d[q]; o[w + 1] = face.d[q + 1]; o[w + 2] = face.d[q + 2]; o[w + 3] = 255;
    }
    ctx.putImageData(img, 0, 0);
    for (const m of marks || []) {   // penanda: titik (pan, tilt) diproyeksikan ke pandangan
      const d = ray(m.pan, m.tilt), z = d[0] * f[0] + d[1] * f[1] + d[2] * f[2]; if (z <= 0) continue;
      const sx = W / 2 + (d[0] * r[0] + d[1] * r[1] + d[2] * r[2]) / z / k, sy = H / 2 - (d[0] * u[0] + d[1] * u[1] + d[2] * u[2]) / z / k;
      ctx.lineWidth = m.w || 3; ctx.strokeStyle = m.c; ctx.beginPath(); ctx.arc(sx, sy, m.r || 14, 0, 7); ctx.stroke();
      if (m.t) { ctx.font = '600 12px system-ui'; ctx.fillStyle = '#fff'; ctx.strokeStyle = '#000'; ctx.lineWidth = 3; ctx.strokeText(m.t, sx + 16, sy + 4); ctx.fillText(m.t, sx + 16, sy + 4); }
    }
  }

  /* ---------- detail hotspot ---------- */
  const fix = (h) => { const r = review(h); return r?.fix || (Object.keys(h.suggest).some((k) => k !== 'back') ? { ...h.suggest, back: undefined } : null); };
  function detail(h) {
    const n = h._node, to = nodeOf(h.to), r = review(h), box = $('hiDetail'); box.innerHTML = '';
    const head = el('header', 'hi-dh');
    head.append(el('h3', null, `${h.title || '(tanpa judul)'} → ${h.toName}`), el('p', null, `${n.name} (${n.id} · ${h.id}) · ${KIND[h.kind] || h.kind}` + (h.dist != null ? ` · ${Math.round(h.dist)} m · arah GPS ${Math.round(h.bearing)}°, hotspot ${Math.round(h.heading)}° (selisih ${h.delta > 0 ? '+' : ''}${Math.round(h.delta)}°, toleransi ${Math.round(h.tol)}°)` : '')));
    box.append(head);
    const iss = el('ul', 'hi-issues'); for (const i of h.issues) { const li = el('li', 'is-' + i.level); li.append(el('b', null, (CODE[i.code] || i.code) + ' '), document.createTextNode(i.msg)); iss.append(li); }
    if (!h.issues.length) iss.append(el('li', 'is-ok', 'Mesin tidak menemukan masalah.'));
    box.append(iss);
    if (r) { const a = el('div', 'hi-ai is-' + r.verdict); a.append(el('b', null, `Inspektur AI: ${r.verdict}${r.checked ? ' · sudah dicek' : ''}`), el('p', null, r.note || '')); box.append(a); }
    // kartu perjalanan
    const cards = el('div', 'hi-cards'); box.append(cards);
    const cv = (title) => { const f = el('figure'); const c = el('canvas'); c.width = 400; c.height = 250; f.append(c, el('figcaption', null, title)); cards.append(f); return c; };
    const fx = fix(h), ct = Math.max(-35, Math.min(5, h.tilt + 12));
    const marks = [{ pan: h.pan, tilt: h.tilt, c: '#f5a623', t: 'sekarang' }]; if (fx && (fx.pan != null || fx.tilt != null)) marks.push({ pan: fx.pan ?? h.pan, tilt: fx.tilt ?? h.tilt, c: '#4fa3ff', t: 'usulan' });
    render(cv('1 · Sebelum klik: arah hotspot'), n.id, h.pan, ct, 75, marks).catch(() => {});
    if (to) {
      const tg = (h.target || '').split('/').map(Number), back = to.hotspots.find((x) => x.to === n.id);
      const ap = tg.length >= 2 && Number.isFinite(tg[0]) ? tg[0] : (h.bearing != null ? to.north - h.bearing : 0);
      const sa = (fx?.target || '').split('/').map(Number), useS = sa.length >= 2 && Number.isFinite(sa[0]);
      render(cv((useS ? '2 · Tiba (usulan pandangan) di ' : '2 · Tiba di ') + to.name), to.id, useS ? sa[0] : ap, Math.max(-50, Math.min(10, useS ? sa[1] : tg.length >= 2 && Number.isFinite(tg[1]) ? tg[1] : -5)), 75, []).catch(() => {});
      const bp = h.bearing != null ? to.north - ((h.bearing + 180) % 360) : back ? back.pan : ap + 180;
      render(cv(back ? '3 · Melihat balik (lingkaran = hotspot balik)' : '3 · Melihat balik: TIDAK ADA hotspot balik'), to.id, bp, -10, 75, back ? [{ pan: back.pan, tilt: back.tilt, c: '#fff' }] : (h.suggest.back?.pan != null ? [{ pan: h.suggest.back.pan, tilt: h.suggest.back.tilt, c: '#4fa3ff', t: 'usulan balik' }] : [])).catch(() => {});
    }
    // usulan + aksi
    const act = el('div', 'hi-actions');
    const desc = [];
    if (r?.verdict === 'hapus') desc.push('hapus hotspot ini');
    else if (fx) { if (fx.pan != null) desc.push(`pan ${h.pan.toFixed(1)} → ${(+fx.pan).toFixed(1)}`); if (fx.tilt != null) desc.push(`tilt ${h.tilt.toFixed(1)} → ${(+fx.tilt).toFixed(1)}`); if (fx.title) desc.push(`judul "${fx.title}"`); if (fx.target) desc.push(`pandangan tiba ${fx.target}`); }
    const back = (data.review.adds || []).find((a) => a.node === h.to && a.to === n.id && !a.done) || h.suggest.back;
    if (desc.length) { const b = el('button', 'pin-btn is-primary', 'Terapkan usulan: ' + desc.join(', ')); b.type = 'button'; b.onclick = () => applyOne(h, r?.verdict === 'hapus' ? { del: true } : fx, b); act.append(b); }
    if (back && back.pan != null && !to?.hotspots.some((x) => x.to === n.id)) { const b = el('button', 'pin-btn', `Tambah hotspot balik di ${to?.name || h.to}`); b.type = 'button'; b.onclick = () => addBack(back, b); act.append(b); }
    const ok = el('button', 'pin-btn', r?.checked ? 'Batalkan tanda cek' : 'Tandai sudah dicek'); ok.type = 'button'; ok.onclick = () => saveReview(h, { checked: !r?.checked, verdict: r?.verdict || 'ok' }); act.append(ok);
    const ed = el('a', 'pin-btn', 'Buka di Editor Panorama'); ed.href = `?tab=panorama&lokasi=${encodeURIComponent(S.location)}`; act.append(ed);
    box.append(act);
    // pratinjau perangkat
    const pv = el('div', 'hi-devices'); const pb = el('button', 'pin-btn', 'Pratinjau desktop & HP (tur asli)'); pb.type = 'button';
    pb.onclick = () => { pb.remove(); devices(pv, h, fx); };
    box.append(el('h4', null, 'Ukuran di perangkat'), pb, pv);
  }

  /* ---------- pratinjau desktop / HP ---------- */
  let engineSrc = null;
  async function devices(box, h, fx) {
    box.innerHTML = '';
    if (!engineSrc) engineSrc = await fetch('assets/js/hotspot-calibration-engine.js?v=' + S.engineVer).then((r) => r.text()).catch(() => '');
    for (const [name, w, hgt, sc] of [['Desktop 1366×768', 1366, 768, 0.42], ['HP 390×844', 390, 844, 0.42]]) {
      const fig = el('figure', 'hi-dev'), wrap = el('div', 'hi-frame'); wrap.style.width = w * sc + 'px'; wrap.style.height = hgt * sc + 'px';
      const f = el('iframe'); f.width = w; f.height = hgt; f.style.transform = `scale(${sc})`; f.title = name; f.src = S.tourBase + '?cms_preview=' + Date.now();
      const cap = el('figcaption', null, name + ' · memuat…'); wrap.append(f); fig.append(wrap, cap); box.append(fig);
      const live = fx && (fx.pan != null || fx.tilt != null) ? el('label', 'hi-try') : null;
      (async () => {
        let c = null; for (let i = 0; i < 300 && !(c = f.contentWindow)?.pano?.getPointHotspotIds?.().length; i++) await new Promise((r) => setTimeout(r, 200));
        if (!c?.pano) { cap.textContent = name + ' · tur tidak termuat'; return; }
        const P = c.pano;
        // layar pembuka tur menutupi panorama & HUD: pilih Tanpa suara, Lewati teaser, Jelajahi sendiri (pratinjau = tampilan menjelajah biasa)
        const OPEN = /^\s*(tanpa suara|without sound|lewati|skip|jelajahi sendiri|explore on my own)\s*$/i;
        for (let i = 0, idle = 0; i < 80 && idle < 10; i++) {
          const roots = [c.document]; for (const e of c.document.querySelectorAll('*')) if (e.shadowRoot) roots.push(e.shadowRoot);   // onboarding Badung ada di shadow DOM
          const b = roots.flatMap((r) => [...r.querySelectorAll('button, [role=button]')]).find((x) => x.getClientRects().length && (x.classList.contains('audioNo') || (x.matches('.ob-wel__opt') && !x.matches('.is-main')) || OPEN.test(x.textContent || '')));
          if (b) { b.click(); idle = 0; } else idle++;
          await new Promise((r) => setTimeout(r, 300));
        }
        if (c.SmartKit?.scenes?.cur?.() !== h._node.id) { P.openNext('{' + h._node.id + '}', ''); for (let i = 0; i < 100 && P.getCurrentNode() !== h._node.id; i++) await new Promise((r) => setTimeout(r, 100)); }
        await new Promise((r) => setTimeout(r, 900));
        P.setPan(h.pan); P.setTilt(Math.max(-40, h.tilt + 8));
        if (engineSrc && !c.__HSCAL) { const s = c.document.createElement('script'); s.textContent = engineSrc; c.document.head.append(s); }
        const measure = () => {
          const div = P.getHotspot(h.id)?.div; const rs = div && c.__HSCAL ? c.__HSCAL._visibleRects(div) : [];
          if (!rs.length) { cap.textContent = name + ' · hotspot tidak tampak di layar'; return; }
          const u = rs.reduce((a, q) => ({ l: Math.min(a.l, q.l), t: Math.min(a.t, q.t), r: Math.max(a.r, q.r), b: Math.max(a.b, q.b) }));
          const pw = Math.round(u.r - u.l), pct = Math.round(100 * pw / w), bad = pct > 22 ? ' · TERLALU BESAR' : (pct < 6 || pw < 44) ? ' · TERLALU KECIL' : ' · pas';
          cap.textContent = `${name} · lebar hotspot ${pw}px (${pct}% layar)${bad}`; cap.className = /BESAR|KECIL/.test(bad) ? 'is-bad' : 'is-ok';
        };
        setTimeout(measure, 700);
        if (live) { const cb = el('input'); cb.type = 'checkbox'; cb.onchange = () => { P.updateHotspot(h.id, cb.checked ? (fx.pan ?? h.pan) : h.pan, cb.checked ? (fx.tilt ?? h.tilt) : h.tilt); setTimeout(measure, 300); }; live.append(cb, document.createTextNode(' coba posisi usulan (belum disimpan)')); fig.append(live); }
      })();
    }
  }

  /* ---------- simpan ---------- */
  async function post(url, body) {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: S.csrf, ...body }) });
    const j = await r.json().catch(() => ({})); if (!r.ok || j.success === false) throw new Error(j.message || 'Gagal menyimpan.'); return j;
  }
  const saveNode = (nodeId, ops) => post('hotspot-editor-save.php', { id_lokasi: S.location, nodeId, ...ops });
  async function saveReview(h, patch) { try { await post('hotspot-inspect.php', { lokasi: S.location, action: 'review', key: h._key, review: { ...(review(h) || {}), ...patch } }); await load(); } catch (e) { toast(e.message, 'error'); } }
  function opsFor(h, f) {
    if (f.del) return { delete: [h.id] };
    const u = { id: h.id }; if (f.pan != null) u.pan = +f.pan; if (f.tilt != null) u.tilt = +f.tilt; if (f.title) u.title = f.title; if (f.url) u.url = f.url; if (f.target) u.target = f.target; return { update: [u] };
  }
  async function applyOne(h, f, btn) {
    btn.disabled = true;
    try { const j = await saveNode(h._node.id, opsFor(h, f)); await post('hotspot-inspect.php', { lokasi: S.location, action: 'review', key: h._key, review: { ...(review(h) || { verdict: f.del ? 'hapus' : 'ubah' }), checked: true } }); toast(j.message); if (f.del) sel = null; await load(); }
    catch (e) { toast(e.message, 'error'); btn.disabled = false; }
  }
  const tpl = (node) => nodeOf(node)?.hotspots.find((x) => x.skin === 'hotspot_darat_project');
  async function addBack(a, btn) {
    btn && (btn.disabled = true);
    try { const dg = nodeOf(a.node)?.air && !nodeOf(a.to)?.air, t = dg ? (nodeOf(a.node)?.hotspots.find((x) => x.kind === 'dg') || tpl(a.node)) : tpl(a.node); const j = await saveNode(a.node, { add: [{ skinid: t?.skin || 'hotspot_darat_project', title: a.title, url: '{' + a.to + '}', pan: +a.pan, tilt: +(a.tilt ?? -12), ...(t ? { copyFromNode: a.node, copyFromId: t.id } : {}) }] }); toast(j.message); await load(); }
    catch (e) { toast(e.message, 'error'); btn && (btn.disabled = false); }
  }
  async function applyAll() {
    const b = $('hiApplyAll'); b.disabled = true;
    const byNode = new Map(); let n = 0;
    for (const nd of data.nodes) for (const h of nd.hotspots) {
      const r = review(h); if (!r || r.checked || r.verdict === 'ok' || (!r.fix && r.verdict !== 'hapus')) continue;
      const o = opsFor(h, r.verdict === 'hapus' ? { del: true } : r.fix); const cur = byNode.get(nd.id) || { update: [], delete: [], add: [], keys: [] };
      cur.update.push(...(o.update || [])); cur.delete.push(...(o.delete || [])); cur.keys.push(h._key); byNode.set(nd.id, cur);
    }
    for (const a of data.review.adds || []) {
      if (a.done || nodeOf(a.node)?.hotspots.some((x) => x.to === a.to)) continue;
      const t = tpl(a.node), cur = byNode.get(a.node) || { update: [], delete: [], add: [], keys: [] };
      cur.add.push({ skinid: 'hotspot_darat_project', title: a.title, url: '{' + a.to + '}', pan: +a.pan, tilt: +(a.tilt ?? -12), ...(t ? { copyFromNode: a.node, copyFromId: t.id } : {}) }); byNode.set(a.node, cur);
    }
    const fails = [];
    for (const [node, o] of byNode) {
      try { await saveNode(node, { update: o.update, delete: o.delete, add: o.add }); n += o.update.length + o.delete.length + o.add.length;
        for (const k of o.keys) await post('hotspot-inspect.php', { lokasi: S.location, action: 'review', key: k, review: { ...(data.review.hotspots[k] || {}), checked: true } }); }
      catch (e) { fails.push(node + ': ' + e.message); }
    }
    toast(fails.length ? `${n} perubahan tersimpan, ${fails.length} panorama gagal: ${fails[0]}` : `${n} perubahan tersimpan.`, fails.length ? 'error' : 'success');
    b.disabled = false; await load();
  }

  $('hiReload').onclick = () => { faceCache.clear(); load(); };
  $('hiApplyAll').onclick = () => { if (confirm('Terapkan semua usulan inspektur yang belum dicek? pano.xml dicadangkan otomatis sebelum disimpan.')) applyAll(); };
  $('hiFind').oninput = (e) => { findQ = e.target.value.trim().toLowerCase(); list(); };
  load().catch((e) => { $('hiList').textContent = e.message; });
})();
