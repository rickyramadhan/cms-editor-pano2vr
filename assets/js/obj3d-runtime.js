/* Objek 3D (gambar, GIF, tulisan, garis ukur) di panorama Pano2VR, dan arah hotspot. Disalin CMS ke obj3d.js di folder tur,
 * didahului window.__OBJ3D_DATA. Sudut dalam derajat. tilt 0 pada "lay" = menghadap kamera; positif = rebah ke belakang. */
(function () {
  'use strict';
  // Di editor, salinan tertanam di tur diam: editor memuat versi terbarunya sendiri.
  if (window.OBJ3D || (location.search.includes('obj3d-edit') && !(document.currentScript || {}).dataset?.editor)) return;
  const R = 1000, BASE = 400, rad = Math.PI / 180;
  let data = window.__OBJ3D_DATA || { nodes: {} }, root = null, key = '', version = 0, edit = null, selected = null, gizmo = null;
  const els = new Map();
  const P = () => window.pano;
  const node = () => String(P().getCurrentNode() || '').replace(/[{}]/g, '');
  const scene = () => data.nodes[node()] || {};
  const objects = () => scene().objects || [];
  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const norm = (v) => ((v + 180) % 360 + 360) % 360 - 180;
  // getPositionAngles memberi pan bertanda terbalik dari getPan/setPan.
  const angles = (x, y) => { const a = P().getPositionAngles(x, y); return { pan: -Number(a.pan), tilt: Number(a.tilt) }; };

  /* Panjang fokus diukur dari pemutarnya sendiri, supaya tidak bergantung pada fovmode tur. */
  function focal(w, h, camTilt) {
    const up = camTilt <= 0, d = Math.abs(angles(w / 2, up ? h / 4 : h * 0.75).tilt - camTilt);
    return d > 0.01 && d < 89 ? (h / 4) / Math.tan(d * rad) : (h / 2) / Math.tan(P().getFov() * rad / 2);
  }

  function build(o) {
    const el = document.createElement('div');
    el.className = 'obj3d';
    el.dataset.id = o.id;
    const inner = document.createElement(o.type === 'image' ? 'img' : 'span');
    if (o.type === 'image') { inner.draggable = false; inner.alt = o.alt || ''; inner.onload = () => { version++; }; }
    el.append(inner);
    el.addEventListener('pointerdown', (e) => { if (edit) drag(e, o.id); });
    for (const t of ['mousedown', 'touchstart']) el.addEventListener(t, (e) => e.stopPropagation(), { passive: true });
    el.addEventListener('click', (e) => { e.stopPropagation(); if (!edit) act(objects().find((x) => x.id === o.id)); });
    root.append(el);
    return el;
  }

  function fill(el, o) {
    const inner = el.firstChild;
    if (o.type === 'image') { if (inner.getAttribute('src') !== o.src) inner.src = o.src; }
    else {
      inner.textContent = o.text;
      inner.style.color = o.color || '#ffffff';
      inner.style.background = o.bg || 'transparent';
    }
    const clickable = !!(o.action && o.action.type !== 'none');
    el.style.pointerEvents = edit || clickable ? 'auto' : 'none';
    el.style.cursor = edit ? 'grab' : clickable ? 'pointer' : '';
    el.classList.toggle('is-selected', !!edit && o.id === selected);
  }

  function act(o) {
    const a = o && o.action;
    if (!a) return;
    if (a.type === 'url' && /^https?:\/\//i.test(a.value)) window.open(a.value, '_blank', 'noopener');
    else if (a.type === 'node') {
      if (window.SmartKit && window.SmartKit.scenes) window.SmartKit.scenes.go(a.value);
      else P().openNext('{' + a.value + '}');
    } else if (a.type === 'popup') {
      const box = document.createElement('div');
      box.className = 'obj3d-pop';
      const card = document.createElement('div');
      card.textContent = a.value;
      box.append(card);
      box.onclick = () => box.remove();
      root.parentNode.append(box);
    }
  }

  function drag(e, id) {
    if (e.button) return;
    e.preventDefault(); e.stopPropagation();
    select(id);
    edit.onSelect(id);
    const o = objects().find((x) => x.id === id), r = root.getBoundingClientRect();
    const grab = angles(e.clientX - r.left, e.clientY - r.top), off = { pan: norm(o.pan - grab.pan), tilt: o.tilt - grab.tilt };
    let moved = false;
    const move = (ev) => {
      const a = angles(ev.clientX - r.left, ev.clientY - r.top);
      if (!moved) { moved = true; edit.onStart(); }
      o.pan = Math.round(norm(a.pan + off.pan) * 100) / 100;
      o.tilt = Math.round(clamp(a.tilt + off.tilt, -90, 90) * 100) / 100;
      version++;
    };
    const up = () => { removeEventListener('pointermove', move); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); if (moved) edit.onChange(); };
    addEventListener('pointermove', move); addEventListener('pointerup', up); addEventListener('pointercancel', up);
  }

  /* Tiga pegangan di sekitar objek terpilih, seperti di aplikasi. */
  function makeGizmo() {
    gizmo = document.createElement('div');
    gizmo.className = 'obj3d-gizmo';
    const snap = (v) => { const n = Math.round(v / 45) * 45; return Math.round(Math.abs(v - n) < 3 ? n : v); };
    const grips = { roll: ['⟳', 'Putar'], lay: ['↕', 'Tidurkan atau tegakkan'], turn: ['↔', 'Belokkan'] };
    for (const [kind, [mark, label]] of Object.entries(grips)) {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'is-' + kind; b.textContent = mark; b.title = label + '. Klik dua kali: 0';
      for (const t of ['mousedown', 'touchstart']) b.addEventListener(t, (ev) => ev.stopPropagation(), { passive: true });
      b.addEventListener('dblclick', (ev) => { ev.stopPropagation(); const o = objects().find((x) => x.id === selected); if (!o) return; edit.onStart(); o[kind] = 0; version++; edit.onChange(); });
      b.addEventListener('pointerdown', (e) => {
        const o = objects().find((x) => x.id === selected);
        if (e.button || !o) return;
        e.preventDefault(); e.stopPropagation();
        const g = gizmo.getBoundingClientRect(), c = { x: g.x + g.width / 2, y: g.y + g.height / 2 }, from = { x: e.clientX, y: e.clientY, v: o[kind] || 0 };
        const at = (ev) => Math.atan2(ev.clientY - c.y, ev.clientX - c.x) / rad;
        const start = at(e);
        let moved = false;
        const move = (ev) => {
          if (!moved) { moved = true; edit.onStart(); }
          o[kind] = kind === 'roll' ? snap(norm(from.v + at(ev) - start))
            : snap(clamp(from.v + (kind === 'lay' ? from.y - ev.clientY : ev.clientX - from.x) * 0.6, -90, 90));
          version++;
        };
        const up = () => { removeEventListener('pointermove', move); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); if (moved) edit.onChange(); };
        addEventListener('pointermove', move); addEventListener('pointerup', up); addEventListener('pointercancel', up);
      });
      gizmo.append(b);
    }
    root.parentNode.append(gizmo);
  }

  /* Hotspot bawaan skin: isinya diputar relatif terhadap arah aslinya, posisinya tetap diatur pemutar. */
  function turnSpots() {
    const spots = scene().spots || {};
    for (const id of P().getPointHotspotIds()) {
      const div = (P().getHotspot(id) || {}).div, s = spots[id];
      if (!div) continue;
      const css = s ? `perspective(800px) rotateY(${s.turn || 0}deg) rotateX(${s.lay || 0}deg) rotateZ(${s.roll || 0}deg)` : '';
      for (const child of div.children) {
        if (!s && !child.dataset.obj3d) continue;
        if (child.dataset.obj3dBase === undefined) child.dataset.obj3dBase = child.style.transform;
        if (child.dataset.obj3d !== css) { child.style.transform = (css + ' ' + child.dataset.obj3dBase).trim(); child.dataset.obj3d = css; }
        if (!css) { delete child.dataset.obj3d; delete child.dataset.obj3dBase; }
      }
    }
  }

  function draw() {
    const w = root.clientWidth, h = root.clientHeight, camPan = P().getPan(), camTilt = P().getTilt();
    const now = [node(), camPan, camTilt, P().getFov(), w, h, version].join('|');
    if (now === key || !w) return;
    key = now;
    const f = focal(w, h, camTilt), list = objects(), seen = new Set();
    root.style.perspective = f + 'px';
    for (const o of list) {
      seen.add(o.id);
      let el = els.get(o.id);
      if (!el) els.set(o.id, el = build(o));
      fill(el, o);
      // Objek di belakang kamera disembunyikan: perspektif CSS menggambarnya terbalik.
      const facing = Math.sin(o.tilt * rad) * Math.sin(camTilt * rad) + Math.cos(o.tilt * rad) * Math.cos(camTilt * rad) * Math.cos((o.pan - camPan) * rad);
      el.style.visibility = facing > 0.2 ? '' : 'hidden';
      const scale = 2 * R * Math.tan((o.size || 20) * rad / 2) / BASE;
      el.style.transform = `translateZ(${f}px) rotateX(${camTilt}deg) rotateY(${-camPan}deg) rotateY(${o.pan}deg) rotateX(${-o.tilt}deg) translateZ(${-R}px) ` +
        `rotateY(${o.turn || 0}deg) rotateX(${o.lay || 0}deg) rotateZ(${o.roll || 0}deg) scale(${scale}) translate(-50%,-50%)`;
    }
    for (const [id, el] of els) if (!seen.has(id)) { el.remove(); els.delete(id); }
    if (gizmo) {
      const el = els.get(selected), o = list.find((x) => x.id === selected);
      gizmo.hidden = !el || !o || el.style.visibility === 'hidden';
      if (!gizmo.hidden) {
        const a = el.getBoundingClientRect(), r = root.getBoundingClientRect();
        // Kotak mengikuti tepi objek (dibatasi layar) supaya pegangan tidak menutupinya.
        const x1 = clamp(a.left - r.x, 48, w - 48), x2 = clamp(a.right - r.x, 48, w - 48), y1 = clamp(a.top - r.y, 48, h - 48), y2 = clamp(a.bottom - r.y, 48, h - 48);
        Object.assign(gizmo.style, { left: x1 + 'px', top: y1 + 'px', width: x2 - x1 + 'px', height: y2 - y1 + 'px' });
      }
    }
  }

  /* ---------- Garis ukur ----------
   * scene().measures = [{ id, pan, tilt, title:{id,en,…}, view:{pan,tilt,fov}, follow, clean, time, shift, lines:[{ id, name:{…}, value, unit, color, width, heads, points:[[pan,tilt],…], label:[pan,tilt]|null }] }]
   * Tombol di panorama; saat diklik hotspot disembunyikan, kamera bergerak, panah digambar dari ujung ke ujung. Klik di mana saja: kembali semula. */
  const HINT = { id: 'Klik di mana saja untuk kembali', en: 'Click anywhere to go back', zh: '点击任意处返回', ar: 'انقر في أي مكان للعودة', ru: 'Нажмите в любом месте, чтобы вернуться', ja: '画面をクリックすると戻ります', ko: '아무 곳이나 클릭하면 돌아갑니다',
    hi: 'वापस जाने के लिए कहीं भी क्लिक करें', ms: 'Klik di mana-mana untuk kembali', fr: 'Cliquez n’importe où pour revenir', de: 'Klicken Sie irgendwo, um zurückzukehren', nl: 'Klik ergens om terug te gaan', es: 'Haga clic en cualquier lugar para volver',
    it: 'Fai clic ovunque per tornare indietro', pt: 'Clique em qualquer lugar para voltar', th: 'คลิกที่ใดก็ได้เพื่อย้อนกลับ', vi: 'Nhấp vào bất kỳ đâu để quay lại', tl: 'Mag-click kahit saan para bumalik', tr: 'Geri dönmek için herhangi bir yere tıklayın', pl: 'Kliknij w dowolnym miejscu, aby wrócić', sv: 'Klicka var som helst för att gå tillbaka' };
  const LONG = 40;   // derajat: garis sepanjang ini digambar sambil kamera mengikutinya
  let canvas = null, layer = null, hint = null, active = null, painted = false, ukKey = '', editLine = 0, press = null;
  const tags = new Map(), labels = new Map(), grips = [], prepared = new WeakMap();
  const measures = () => scene().measures || [];
  const ease = (u) => { u = clamp(u, 0, 1); return u * u * (3 - 2 * u); };
  const glide = (u) => { u = clamp(u, 0, 1); return u - Math.sin(2 * Math.PI * u) / (2 * Math.PI) * 0.85; };   // pelan di kedua ujung, rata di tengah
  const mix = (a, b, k) => a + (b - a) * k;
  const near = (a, b) => a + norm(b - a);   // sudut b yang paling dekat dengan a
  const dir = (pan, tilt) => { const y = -pan * rad, c = Math.cos(tilt * rad); return [Math.sin(y) * c, Math.sin(tilt * rad), Math.cos(y) * c]; };
  const ang = (v) => ({ pan: -Math.atan2(v[0], v[2]) / rad, tilt: Math.asin(clamp(v[1], -1, 1)) / rad });
  const unit3 = (v) => { const n = Math.hypot(v[0], v[1], v[2]) || 1; return [v[0] / n, v[1] / n, v[2] / n]; };
  const gap = (a, b) => Math.acos(clamp(a[0] * b[0] + a[1] * b[1] + a[2] * b[2], -1, 1)) / rad;

  function lang() {
    const K = window.SmartKitI18n, get = (f) => { try { return f() || ''; } catch (e) { return ''; } };
    const l = get(() => K.teks.get()) || get(() => K.lang()) || get(() => window.SmartKit.lang.get()) || get(() => P().getLanguage()) || document.documentElement.lang || 'id';
    return String(l).toLowerCase().split(/[-_]/)[0];
  }
  const pick = (t) => { if (!t || typeof t === 'string') return t || ''; const l = lang(); return t[l] || (l !== 'id' && t.en) || t.id || ''; };
  function amount(line, part) {
    if (typeof line.value !== 'number') return '';
    const d = Math.min(2, (String(line.value).split('.')[1] || '').length), o = { style: 'unit', unit: line.unit || 'meter', minimumFractionDigits: d, maximumFractionDigits: d, numberingSystem: 'latn' };
    const v = line.value * part;
    try { return new Intl.NumberFormat(lang(), o).format(v); } catch (e) { return v.toFixed(d) + ' m'; }
  }

  function camera() {
    const p = P(), w = root.clientWidth, h = root.clientHeight, pan = p.getPan(), tilt = p.getTilt(), y = -pan * rad;
    const f = p.getVFov ? (h / 2) / Math.tan(p.getVFov() * rad / 2) : focal(w, h, tilt), F = dir(pan, tilt), Rt = [Math.cos(y), 0, -Math.sin(y)];
    return { w, h, pan, tilt, f, F, R: Rt, U: [F[1] * Rt[2] - F[2] * Rt[1], F[2] * Rt[0] - F[0] * Rt[2], F[0] * Rt[1] - F[1] * Rt[0]], flat: !p.getProjection || p.getProjection() === 4 };
  }
  const eye = (c, v) => [v[0] * c.R[0] + v[2] * c.R[2], v[0] * c.U[0] + v[1] * c.U[1] + v[2] * c.U[2], v[0] * c.F[0] + v[1] * c.F[1] + v[2] * c.F[2]];
  const onScreen = (c, e) => ({ x: c.w / 2 + c.f * e[0] / e[2], y: c.h / 2 - c.f * e[1] / e[2] });
  const locate = (c, pan, tilt) => { const e = eye(c, dir(pan, tilt)); return e[2] > 0.05 ? onScreen(c, e) : null; };

  /* Titik-titik garis dirapatkan (±1°) supaya tebalnya bisa menipis ke kejauhan. */
  function prepare(line) {
    const key = JSON.stringify(line.points), old = prepared.get(line);
    if (old && old.key === key) return old;
    const pts = line.points.map((p) => dir(p[0], p[1])), out = [{ v: pts[0], a: 0 }];
    let a = 0;
    for (let i = 1; i < pts.length; i++) {
      const g = gap(pts[i - 1], pts[i]), n = Math.max(1, Math.ceil(g));
      for (let k = 1; k <= n; k++) {
        const v = unit3([0, 1, 2].map((j) => mix(pts[i - 1][j], pts[i][j], k / n)));
        a += gap(out[out.length - 1].v, v);
        out.push({ v, a });
      }
    }
    const made = { key, pts: out, len: a, ground: line.points.every((p) => p[1] < 0) };
    prepared.set(line, made);
    return made;
  }
  function along(pre, a) {
    const s = pre.pts;
    let i = 1;
    while (i < s.length - 1 && s[i].a < a) i++;
    const g = s[i].a - s[i - 1].a;
    return unit3([0, 1, 2].map((j) => mix(s[i - 1].v[j], s[i].v[j], g ? clamp((a - s[i - 1].a) / g, 0, 1) : 1)));
  }

  /* Satu garis menjadi bidang pita + kepala panah di layar. part = bagian yang sudah tergambar (0..1). */
  function shape(c, line, part) {
    const pre = prepare(line), end = pre.len * part, zn = 0.03, runs = [];
    const all = pre.pts.filter((s) => s.a < end).concat({ v: along(pre, end), a: end });
    const thick = (v) => (line.width || 6) * (pre.ground ? 0.42 + 0.9 * clamp(-v[1], 0, 1) : 1) * clamp(c.f / 740, 0.62, 1.5);
    let run = null, prev = null;
    for (const s of all) {
      const e = eye(c, s.v), cur = { e, w: thick(s.v) };
      if (prev && (prev.e[2] > zn) !== (e[2] > zn)) {
        const k = (zn - prev.e[2]) / (e[2] - prev.e[2]), cut = { e: [mix(prev.e[0], e[0], k), mix(prev.e[1], e[1], k), zn], w: mix(prev.w, cur.w, k), cut: true };
        if (e[2] > zn) { run = [cut]; runs.push(run); } else run.push(cut);
      } else if (!prev && e[2] > zn) { run = []; runs.push(run); }
      if (e[2] > zn) run.push(cur);
      prev = cur;
    }
    const path = new Path2D(), heads = line.heads || 'both';
    const poly = (p) => {   // arah putar disamakan supaya bidang yang bertumpuk tidak berlubang
      let area = 0;
      p.forEach((q, i) => { const n = p[(i + 1) % p.length]; area += q[0] * n[1] - n[0] * q[1]; });
      if (area < 0) p.reverse();
      p.forEach((q, i) => (i ? path.lineTo(q[0], q[1]) : path.moveTo(q[0], q[1])));
      path.closePath();
    };
    runs.forEach((r, ri) => {
      const pts = [];
      for (const q of r) { const s = onScreen(c, q.e), l = pts[pts.length - 1]; if (!l || Math.hypot(s.x - l.x, s.y - l.y) > 0.4) pts.push({ x: s.x, y: s.y, w: q.w }); }
      if (pts.length < 2) return;
      let total = 0;
      for (let i = 1; i < pts.length; i++) total += Math.hypot(pts[i].x - pts[i - 1].x, pts[i].y - pts[i - 1].y);
      const head = (list) => {   // list berawal dari ujung panah; dipotong di pangkal kepala
        const tip = list[0], len = Math.min(clamp(tip.w * 3.4, 12, 34), total * 0.36);
        let left = len, i = 0;
        while (i < list.length - 2) { const g = Math.hypot(list[i + 1].x - list[i].x, list[i + 1].y - list[i].y); if (g >= left) break; left -= g; i++; }
        const a = list[i], b = list[i + 1], g = Math.hypot(b.x - a.x, b.y - a.y) || 1, k = Math.min(1, left / g), base = { x: mix(a.x, b.x, k), y: mix(a.y, b.y, k), w: mix(a.w, b.w, k) };
        const n = Math.hypot(tip.x - base.x, tip.y - base.y) || 1, dx = (tip.x - base.x) / n, dy = (tip.y - base.y) / n, half = len * 0.42;
        poly([[tip.x, tip.y], [base.x - dy * half, base.y + dx * half], [base.x + dx * len * 0.16, base.y + dy * len * 0.16], [base.x + dy * half, base.y - dx * half]]);
        list.splice(0, i + 1, { x: base.x + dx * len * 0.2, y: base.y + dy * len * 0.2, w: base.w });
      };
      if (ri === 0 && !r[0].cut && heads === 'both') head(pts);
      if (ri === runs.length - 1 && !r[r.length - 1].cut && heads !== 'none') { pts.reverse(); head(pts); pts.reverse(); }
      if (pts.length < 2) return;
      const L = [], Rr = [];
      pts.forEach((q, i) => {
        const a = pts[Math.max(0, i - 1)], b = pts[Math.min(pts.length - 1, i + 1)], n = Math.hypot(b.x - a.x, b.y - a.y) || 1, nx = -(b.y - a.y) / n * q.w / 2, ny = (b.x - a.x) / n * q.w / 2;
        L.push([q.x + nx, q.y + ny]); Rr.push([q.x - nx, q.y - ny]);
      });
      poly(L.concat(Rr.reverse()));
    });
    return path;
  }

  function buildTag(m) {
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'obj3d-uk-tag';
    b.innerHTML = '<span class="obj3d-uk-pill"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20 20 4M4 13v7h7M20 11V4h-7"/></svg></i><em dir="auto"></em></span><s></s><u></u>';
    for (const t of ['mousedown', 'touchstart']) b.addEventListener(t, (e) => e.stopPropagation(), { passive: true });
    b.addEventListener('pointerdown', (e) => { if (edit) { if (selected !== 'ukur:' + m.id) { select('ukur:' + m.id); edit.onSelect(selected); } const now = measures().find((x) => x.id === m.id); grab(e, now.pan, now.tilt, (p, t) => { now.pan = p; now.tilt = t; }); } });
    b.addEventListener('click', (e) => { e.stopPropagation(); if (!edit) open(measures().find((x) => x.id === m.id)); });
    root.append(b);
    return b;
  }
  function buildLabel(line) {
    const d = document.createElement('div');
    d.className = 'obj3d-uk-label'; d.dir = 'auto';
    d.append(document.createElement('span'), document.createElement('b'));
    d.addEventListener('pointerdown', (e) => {
      const m = editing(), i = m ? m.lines.indexOf(line) : -1;
      if (i < 0) return;
      if (editLine !== i) { editLine = i; edit.onLine(i); }
      const at = labelAt(line);
      grab(e, at.pan, at.tilt, (p, t) => { line.label = [p, t]; });
    });
    for (const t of ['mousedown', 'touchstart']) d.addEventListener(t, (e) => e.stopPropagation(), { passive: true });
    layer.append(d);
    return d;
  }
  const labelAt = (line) => { if (line.label) return { pan: line.label[0], tilt: line.label[1] }; const pre = prepare(line); return ang(along(pre, pre.len / 2)); };
  const editing = () => (edit && !active && selected && selected.startsWith('ukur:') ? measures().find((m) => 'ukur:' + m.id === selected) : null) || null;

  /* Geser satu titik di panorama (hanya di editor). */
  function grab(e, pan, tilt, put) {
    if (!edit || e.button) return;
    e.preventDefault(); e.stopPropagation();
    const r = root.getBoundingClientRect(), g = angles(e.clientX - r.left, e.clientY - r.top), off = { pan: norm(pan - g.pan), tilt: tilt - g.tilt }, two = (v) => Math.round(v * 100) / 100;
    let moved = false;
    const move = (ev) => {
      const a = angles(ev.clientX - r.left, ev.clientY - r.top);
      if (!moved) { moved = true; edit.onStart(); }
      put(two(norm(a.pan + off.pan)), two(clamp(a.tilt + off.tilt, -90, 90)));
      version++;
    };
    const up = () => { removeEventListener('pointermove', move); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); if (moved) edit.onChange(); };
    addEventListener('pointermove', move); addEventListener('pointerup', up); addEventListener('pointercancel', up);
  }
  /* Pegangan titik garis yang sedang diedit: bulat = titik, kecil = tarik untuk menambah titik, klik dua kali = hapus titik. */
  function drawGrips(c) {
    const m = editing(), line = m && m.lines[editLine], want = line ? line.points.length * 2 - 1 : 0;
    while (grips.length > want) grips.pop().remove();
    while (grips.length < want) {
      const n = grips.length, d = document.createElement('div');
      for (const t of ['mousedown', 'touchstart']) d.addEventListener(t, (e) => e.stopPropagation(), { passive: true });
      d.addEventListener('pointerdown', (e) => {
        const l = (editing() || { lines: [] }).lines[editLine];
        if (!l) return;
        let i = n >> 1;
        if (n % 2) {
          const at = ang(unit3(dir(...l.points[i]).map((v, j) => v + dir(...l.points[i + 1])[j])));
          let added = false;
          grab(e, at.pan, at.tilt, (p, t) => { if (!added) { added = true; l.points.splice(++i, 0, [p, t]); } l.points[i] = [p, t]; });
        } else grab(e, l.points[i][0], l.points[i][1], (p, t) => { l.points[i] = [p, t]; });
      });
      d.addEventListener('dblclick', (e) => {
        e.stopPropagation();
        const l = (editing() || { lines: [] }).lines[editLine];
        if (!l || n % 2 || l.points.length < 3) return;
        edit.onStart(); l.points.splice(n >> 1, 1); version++; edit.onChange();
      });
      layer.append(d); grips.push(d);
    }
    grips.forEach((d, n) => {
      const i = n >> 1, p = line.points, s = n % 2 ? (() => { const v = unit3(dir(...p[i]).map((x, j) => x + dir(...p[i + 1])[j])), e = eye(c, v); return e[2] > 0.05 ? onScreen(c, e) : null; })() : locate(c, p[i][0], p[i][1]);
      d.className = 'obj3d-uk-grip' + (n % 2 ? ' is-mid' : '');
      d.title = n % 2 ? 'Tarik untuk menambah titik' : 'Geser titik. Klik dua kali: hapus';
      d.style.display = s ? '' : 'none';
      if (s) d.style.transform = `translate(${s.x}px,${s.y}px)`;
    });
  }

  /* Kamera mengikuti ujung panah, lalu berakhir di pandangan yang disimpan. */
  function cameraPath(pre, from, view) {
    const N = 160, pan = [], tilt = [];
    for (let i = 0; i <= N; i++) {
      const a = ang(along(pre, pre.len * glide(i / N))), b = ease((i / N - 0.66) / 0.34), prev = i ? pan[i - 1] : from.pan, h = near(prev, a.pan);
      pan.push(mix(h, near(h, view.pan), b));
      tilt.push(mix(a.tilt < 0 ? a.tilt * 0.55 - 14 : a.tilt * 0.9 - 14, view.tilt, b));
    }
    const soft = (list) => {
      const s = N * 0.055, r = Math.ceil(s * 3), out = list.map((_, i) => { let t = 0, n = 0; for (let k = -r; k <= r; k++) { const g = Math.exp(-k * k / (2 * s * s)); t += list[clamp(i + k, 0, N)] * g; n += g; } return t / n; });
      const miss = list[N] - out[N];
      return out.map((v, i) => v + miss * ease(i / N));
    };
    const P1 = soft(pan), T1 = soft(tilt);
    return (u) => { const q = clamp(u, 0, 1) * N, i = Math.min(N - 1, Math.floor(q)); return { pan: mix(P1[i], P1[i + 1], q - i), tilt: mix(T1[i], T1[i + 1], q - i) }; };
  }
  const look = (v) => { const p = P(); if (p.setPanTiltFov) p.setPanTiltFov(v.pan, v.tilt, v.fov); else { p.setPan(v.pan); p.setTilt(v.tilt); p.setFov(v.fov); } };
  const now3 = () => ({ pan: P().getPan(), tilt: P().getTilt(), fov: P().getFov() });
  const travel = (a, b, most) => clamp(0.55 + gap(dir(a.pan, a.tilt), dir(b.pan, b.tilt)) / 120, 0.6, most);
  const swing = (a, b, t) => (s) => { const k = ease(s / t); return { pan: mix(a.pan, near(a.pan, b.pan), k), tilt: mix(a.tilt, b.tilt, k), fov: mix(a.fov, b.fov, k) }; };

  function open(m) {
    if (!m || !m.lines.length || (active && !active.closing)) return;
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches, here = now3(), tall = root.clientHeight > root.clientWidth * 1.15;
    const v = m.view || { pan: m.pan, tilt: m.tilt, fov: here.fov }, view = { pan: v.pan + (tall ? m.shift || 0 : 0), tilt: v.tilt, fov: v.fov * (tall ? 0.82 : 1) };   // HP tegak: diperbesar sedikit dan boleh digeser
    const pres = m.lines.map(prepare), lead = pres.findIndex((p) => p.len >= LONG), follow = !still && m.follow !== false && lead >= 0;
    try { P().stopAutorotate(); } catch (e) { /* pemutar lama */ }
    const a = active = { m, node: node(), from: active ? active.from : here, start: performance.now(), lines: [], lead: follow ? lead : -1, cam: null, camEnd: 0, alpha: 1, closing: 0 };
    let next;
    if (still) { look(view); a.lines = pres.map(() => [0, 0]); } else if (follow) {
      const path = cameraPath(pres[lead], here, view), first = path(0), wide = Math.max(view.fov * 1.06, Math.min(here.fov, view.fov * 1.12)), t1 = travel(here, first, 1.7), t2 = m.time || 6, turn = swing(here, { ...first, fov: wide }, t1);
      a.cam = (s) => (s < t1 ? turn(s) : { ...path((s - t1) / t2), fov: mix(wide, view.fov, ease(((s - t1) / t2 - 0.6) / 0.4)) });
      a.camEnd = t1 + t2; next = t1 + t2 * 0.9;
      a.lines = pres.map((p) => (p.len >= LONG ? [t1, t1 + t2] : [next += 0.12, next += 0.5]));
    } else {
      const t1 = travel(here, view, 1.7);
      a.cam = swing(here, view, t1); a.camEnd = t1; next = t1 * 0.75;
      a.lines = pres.map((p) => { const from = next; next += p.len >= LONG ? 1.4 : 0.7; return [from, next]; });
    }
    document.documentElement.classList.add('obj3d-ukur-on');
    document.documentElement.classList.toggle('obj3d-ukur-clean', m.clean !== false);
    dress(m.clean !== false);
    hint.textContent = pick(HINT); hint.style.bottom = edit ? '76px' : ''; hint.hidden = false;
    ukKey = '';
  }
  function close(quick) {
    const a = active;
    if (!a || (a.closing && !quick)) return;
    document.documentElement.classList.remove('obj3d-ukur-on', 'obj3d-ukur-clean');
    hint.hidden = true; ukKey = ''; dress(false);
    if (quick) { active = null; return; }
    a.closing = performance.now();
    const here = now3();
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) { a.cam = () => a.from; a.camEnd = 0.3; } else { const t = travel(here, a.from, 1.5); a.cam = swing(here, a.from, t); a.camEnd = t; }
  }
  /* Menu Smart Kit berada di shadow DOM: aturannya dititipkan di sana. Judul lokasi tetap tampil. */
  /* Menu tur ada di shadow DOM: ditandai lewat atribut di #shell (Safari dan Firefox tidak mengenal :host-context). */
  function dress(on) {
    for (const host of document.querySelectorAll('.smt-fe-shell')) {
      const shell = host.shadowRoot && host.shadowRoot.getElementById('shell');
      if (!shell) continue;
      if (!host.shadowRoot.getElementById('obj3d-ukur-css')) {
        const css = document.createElement('style');
        css.id = 'obj3d-ukur-css';
        css.textContent = '#shell[data-ukur] > *{transition:opacity .35s!important}#shell[data-ukur] > :not(header):not(.scrim){opacity:0!important;pointer-events:none!important}#shell[data-ukur] > :not(header):not(.scrim) *{pointer-events:none!important}';
        host.shadowRoot.append(css);
      }
      shell.toggleAttribute('data-ukur', on);
    }
  }

  function frameUkur() {
    if (!root || !P()) return;
    const c = camera(), t = performance.now(), a = active, id = node();
    if (!c.w) return;
    if (a && a.node !== id) { close(true); return frameUkur(); }
    const list = measures(), sel = editing(), s = a ? (t - (a.closing || a.start)) / 1000 : 0, live = a && (a.closing || s < Math.max(a.camEnd, ...a.lines.map((l) => l[1])) + 0.6);
    const key = [id, c.pan, c.tilt, c.f, c.w, c.h, c.flat, version, lang(), selected, editLine, !!a].join('|');
    if (live || key !== ukKey) {
      ukKey = key;
      paint(c, a, s, list, sel);
    }
    if (a && a.cam) {
      if (s < a.camEnd + 0.05) look(a.cam(Math.min(s, a.camEnd))); else a.cam = null;
    }
    if (a && a.closing && s >= Math.max(a.camEnd, 0.4)) { active = null; ukKey = ''; }
  }

  function paint(c, a, s, list, sel) {
    // tombol
    const used = new Set();
    for (const m of list) {
      if (!edit && !m.lines.length) continue;
      used.add(m.id);
      let el = tags.get(m.id);
      if (!el) tags.set(m.id, el = buildTag(m));
      const at = c.flat && !(a && !a.closing) ? locate(c, m.pan, m.tilt) : null, text = pick(m.title) || 'Informasi Ukuran', em = el.querySelector('em');
      if (em.textContent !== text) em.textContent = text;
      el.style.visibility = at && at.x > -80 && at.x < c.w + 80 && at.y > 0 && at.y < c.h + 90 ? '' : 'hidden';
      el.classList.toggle('is-selected', !!edit && selected === 'ukur:' + m.id);
      if (at) {
        el.style.transform = `translate(${at.x}px,${at.y}px)`;
        const half = el.firstChild.offsetWidth / 2, x = clamp(at.x, half + 10, Math.max(half + 10, c.w - half - 10));   // papan nama tidak keluar layar
        el.firstChild.style.transform = `translate(calc(-50% + ${Math.round(x - at.x)}px),0)`;
      }
    }
    for (const [k, el] of tags) if (!used.has(k)) { el.remove(); tags.delete(k); }

    // garis dan angka
    const m = a ? a.m : sel, dpr = Math.min(2, devicePixelRatio || 1), W = Math.round(c.w * dpr), H = Math.round(c.h * dpr);
    canvas.hidden = !m;
    if (m && (canvas.width !== W || canvas.height !== H)) { canvas.width = W; canvas.height = H; }
    const g = canvas.getContext('2d');
    g.setTransform(dpr, 0, 0, dpr, 0, 0); g.clearRect(0, 0, c.w, c.h);
    const alpha = a && a.closing ? 1 - clamp(s / 0.35, 0, 1) : 1, show = new Set();
    layer.style.opacity = alpha; g.globalAlpha = alpha; g.lineJoin = 'round';
    if (m && c.flat) m.lines.forEach((line, i) => {
      const time = a ? a.lines[i] : null, raw = !a || a.closing ? 1 : time[1] > time[0] ? clamp((s - time[0]) / (time[1] - time[0]), 0, 1) : 1, part = raw >= 1 ? 1 : prepare(line).len >= LONG ? glide(raw) : ease(raw);
      if (part > 0.004) {
        const path = shape(c, line, part);
        g.strokeStyle = 'rgba(8,10,18,.2)'; g.lineWidth = 8; g.stroke(path);
        g.strokeStyle = 'rgba(8,10,18,.62)'; g.lineWidth = 3; g.stroke(path);
        g.fillStyle = line.color || '#ffffff'; g.fill(path);
      }
      let el = labels.get(line);
      if (!el) labels.set(line, el = buildLabel(line));
      show.add(line);
      const leads = a && !a.closing && i === a.lead, name = pick(line.name), num = amount(line, leads ? part : 1), at = labelAt(line);
      if (el.firstChild.textContent !== name) el.firstChild.textContent = name;
      if (el.lastChild.textContent !== num) el.lastChild.textContent = num;
      el.style.setProperty('--uk', line.color || '#ffffff');
      let q = locate(c, at.pan, at.tilt);
      if (q && !line.label) q.y -= 34;
      if (leads && s < time[1] + 0.5) {   // angka ikut ujung panah sambil menghitung naik, lalu duduk di tempatnya
        const v = ang(along(prepare(line), prepare(line).len * part)), h = locate(c, v.pan, v.tilt), k = ease((s - time[1]) / 0.5);
        if (h) {   // di sisi yang menjauhi ujung garis panjang lain, supaya tidak menutupinya
          const j = m.lines.findIndex((l, n) => n !== i && prepare(l).len >= LONG), o = j < 0 ? null : ang(along(prepare(m.lines[j]), prepare(m.lines[j]).len * part)), e = o && locate(c, o.pan, o.tilt);
          let dx = 0, dy = -1;
          if (e) { const far = Math.hypot(h.x - e.x, h.y - e.y), t = ease((far - 14) / 50); dx = mix(0, (h.x - e.x) / (far || 1), t); dy = mix(-1, (h.y - e.y) / (far || 1), t); }
          h.x += dx * (el.offsetWidth / 2 + 24); h.y += dy * (el.offsetHeight / 2 + 26);
          q = q && k > 0 ? { x: mix(h.x, q.x, k), y: mix(h.y, q.y, k) } : h;
        }
      }
      const pre = prepare(line), mid = pre.len < LONG ? ang(along(pre, pre.len / 2)) : null, hit = mid && locate(c, mid.pan, mid.tilt);   // garis pendek yang terlihat: angkanya ikut tampil, digeser ke dalam layar
      const near2 = (z, x, y) => z && z.x > -x && z.x < c.w + x && z.y > -y && z.y < c.h + y, on = q && (leads ? raw > 0.02 : raw >= 1) && (near2(q, 90, 40) || near2(hit, 0, 0));
      el.classList.toggle('is-on', !!on);
      if (q) {
        const hw = el.offsetWidth / 2 + 8, hh = el.offsetHeight / 2 + 8;
        el.style.transform = `translate(${clamp(q.x, hw, Math.max(hw, c.w - hw))}px,${clamp(q.y, hh, Math.max(hh, c.h - hh))}px) translate(-50%,-50%)`;
      }
    });
    for (const [k, el] of labels) if (!show.has(k)) { el.remove(); labels.delete(k); }
    layer.classList.toggle('is-edit', !!sel);
    drawGrips(c);
  }

  function startUkur() {
    canvas = document.createElement('canvas'); canvas.className = 'obj3d-uk-canvas'; canvas.hidden = true; canvas.setAttribute('aria-hidden', 'true');
    layer = document.createElement('div'); layer.className = 'obj3d-uk-layer';
    hint = document.createElement('button'); hint.type = 'button'; hint.className = 'obj3d-uk-hint'; hint.hidden = true; hint.onclick = () => close();
    root.append(canvas, layer, hint);
    // Klik (bukan geser) di mana saja menutup; menggeser panorama melepas kamera, garisnya tetap menempel.
    addEventListener('pointerdown', (e) => { press = active ? { x: e.clientX, y: e.clientY, many: !!press, a: active } : null; }, true);
    addEventListener('pointermove', (e) => { if (press && active && Math.hypot(e.clientX - press.x, e.clientY - press.y) > 8) { press.moved = true; active.cam = null; } }, true);
    addEventListener('pointercancel', () => { if (press) press.moved = true; if (active && press) active.cam = null; }, true);
    addEventListener('pointerup', (e) => { const p = press; press = null; if (p && !p.moved && !p.many && p.a === active && !e.button) close(); }, true);
    addEventListener('wheel', () => { if (active) active.cam = null; }, { capture: true, passive: true });
    addEventListener('keydown', (e) => { if (e.key === 'Escape' && active && !active.closing) { e.stopPropagation(); close(); } }, true);
    // 'repaint' = panorama baru saja digambar: garis digambar di saat yang sama supaya tidak bergoyang. Bila panorama diam, putaran biasa yang menggambar.
    try { P().addListener('repaint', () => { painted = true; try { frameUkur(); } catch (e) { /* sedang memuat */ } }); } catch (e) { /* pemutar lama */ }
  }

  function select(id) {
    if (selected !== id) { selected = id; editLine = 0; version++; }
  }

  function start() {
    const host = document.getElementById('container');
    if (!host || !P() || !P().getPositionAngles) return void setTimeout(start, 300);
    const css = document.createElement('style');
    // z-index 4: di atas lapisan #hotspots pemutar, yang kalau tidak menelan klik objek.
    css.textContent = '#obj3d-root{position:absolute;inset:0;overflow:hidden;pointer-events:none;z-index:4}' +
      // garis ukur
      '#obj3d-root [hidden]{display:none!important}.obj3d-uk-canvas,.obj3d-uk-layer{position:absolute;inset:0;width:100%;height:100%}.obj3d-uk-canvas,.obj3d-uk-layer{pointer-events:none}.obj3d-uk-grip,.obj3d-uk-layer.is-edit .obj3d-uk-label{pointer-events:auto}.obj3d-uk-layer.is-edit .obj3d-uk-label{cursor:grab;touch-action:none}' +
      '.obj3d-uk-tag{position:absolute;left:0;top:0;width:0;height:0;padding:0;border:0;background:none;pointer-events:auto;cursor:pointer;font:600 13px/1.2 "Plus Jakarta Sans",system-ui,sans-serif;color:#17131f;touch-action:none}' +
      '.obj3d-uk-pill{position:absolute;left:0;bottom:40px;display:flex;align-items:center;gap:8px;padding:5px 13px 5px 5px;border-radius:9px;background:#fff;box-shadow:0 3px 12px rgba(0,0,0,.35);white-space:nowrap;transition:background .2s,color .2s}' +
      '.obj3d-uk-pill i{display:grid;place-items:center;width:27px;height:27px;border-radius:6px;background:#7b26d0;color:#fff;transition:background .2s,color .2s}.obj3d-uk-pill svg{width:16px;height:16px}.obj3d-uk-pill em{font-style:normal}' +
      '.obj3d-uk-tag s{position:absolute;left:-1px;bottom:5px;width:2px;height:36px;background:#fff;box-shadow:0 0 3px rgba(0,0,0,.5)}.obj3d-uk-tag u{position:absolute;left:-7px;top:-7px;width:14px;height:14px;box-sizing:border-box;border-radius:50%;border:3px solid #fff;background:#7b26d0;box-shadow:0 0 5px rgba(0,0,0,.5)}' +
      '.obj3d-uk-tag:hover .obj3d-uk-pill,.obj3d-uk-tag:focus-visible .obj3d-uk-pill{background:#7b26d0;color:#fff}.obj3d-uk-tag:hover i,.obj3d-uk-tag:focus-visible i{background:#fff;color:#7b26d0}.obj3d-uk-tag:focus-visible{outline:none}.obj3d-uk-tag:focus-visible .obj3d-uk-pill{outline:3px solid #fff}' +
      '.obj3d-uk-tag.is-selected .obj3d-uk-pill{outline:3px dashed #1a5cff}' +
      '.obj3d-uk-label{position:absolute;left:0;top:0;display:grid;justify-items:center;opacity:0;transition:opacity .35s;text-align:center;white-space:nowrap;font-family:"Plus Jakarta Sans",system-ui,sans-serif;color:var(--uk);paint-order:stroke fill;-webkit-text-stroke:5px rgba(8,10,18,.72);text-shadow:0 2px 10px rgba(0,0,0,.55)}.obj3d-uk-label.is-on{opacity:1}' +
      '.obj3d-uk-label span{max-width:15em;white-space:normal;text-wrap:balance;font-size:16px;font-weight:700;line-height:1.2}.obj3d-uk-label b{font-size:31px;font-weight:800;line-height:1.12;font-variant-numeric:tabular-nums}' +
      '.obj3d-uk-hint{position:absolute;left:50%;bottom:26px;transform:translateX(-50%);width:max-content;box-sizing:border-box;max-width:calc(100% - 32px);padding:9px 18px;border:0;border-radius:999px;background:rgba(12,10,20,.72);color:#fff;font:600 13px/1.3 "Plus Jakarta Sans",system-ui,sans-serif;cursor:pointer;pointer-events:auto}' +
      '.obj3d-uk-grip{position:absolute;left:-9px;top:-9px;width:18px;height:18px;box-sizing:border-box;border-radius:50%;border:3px solid #fff;background:#1a5cff;box-shadow:0 0 5px rgba(0,0,0,.6);cursor:grab;touch-action:none}.obj3d-uk-grip.is-mid{left:-5px;top:-5px;width:10px;height:10px;border-width:2px;background:#fff;border-color:#1a5cff}' +
      '@media(max-width:700px),(max-height:500px){.obj3d-uk-tag{font-size:12px}.obj3d-uk-pill{bottom:32px;padding:4px 10px 4px 4px;gap:6px}.obj3d-uk-pill i{width:23px;height:23px}.obj3d-uk-tag s{height:28px}.obj3d-uk-label span{font-size:12.5px;max-width:10em}.obj3d-uk-label b{font-size:22px}.obj3d-uk-label{-webkit-text-stroke-width:4px}.obj3d-uk-hint{font-size:12px}}' +
      '@media(max-height:500px){.obj3d-uk-hint{left:auto;right:16px;bottom:16px;transform:none}}' +
      'html.obj3d-ukur-on :is(#hotspots > *,#smt-pinlayer,#hotspottext,.obj3d,.smt-layer-hud > *,.smt-root > *,#tour-chat){transition:opacity .35s}' +
      'html.obj3d-ukur-on #hotspots > *,html.obj3d-ukur-on #smt-pinlayer,html.obj3d-ukur-on #hotspottext,html.obj3d-ukur-on .obj3d,html.obj3d-ukur-clean .smt-layer-hud > :not(.smt-fe-shell),html.obj3d-ukur-clean .smt-root > :not(.smt-layer-hud):not(.smt-layer-sheets),html.obj3d-ukur-clean #tour-chat{opacity:0!important;pointer-events:none!important}html.obj3d-ukur-on #hotspots *,html.obj3d-ukur-clean .smt-layer-hud > :not(.smt-fe-shell) *{pointer-events:none!important}' +
      '.obj3d{position:absolute;left:50%;top:50%;transform-origin:0 0;line-height:1.25;white-space:pre;text-align:center;user-select:none;touch-action:none}' +
      '.obj3d img{display:block;width:400px}.obj3d span{display:block;padding:8px 18px;border-radius:12px;font:700 48px/1.25 system-ui,sans-serif;text-shadow:0 2px 6px rgba(0,0,0,.55)}' +
      '.obj3d.is-selected{outline:5px dashed #1a5cff}.obj3d-gizmo{position:absolute;z-index:6;pointer-events:none}' +
      '.obj3d-gizmo button{position:absolute;width:38px;height:38px;margin:-19px;border-radius:50%;border:2px solid #fff;background:#1a5cff;color:#fff;font:700 18px system-ui;cursor:grab;touch-action:none;pointer-events:auto}' +
      '.obj3d-gizmo .is-roll{left:50%;top:-28px}.obj3d-gizmo .is-lay{left:calc(100% + 28px);top:50%;cursor:ns-resize}.obj3d-gizmo .is-turn{left:-28px;top:50%;cursor:ew-resize}' +
      '.obj3d-pop{position:absolute;inset:0;z-index:5;display:grid;place-items:center;background:rgba(0,0,0,.5);cursor:pointer}' +
      '.obj3d-pop div{max-width:min(480px,86vw);padding:24px;border-radius:14px;background:#fff;color:#10212b;font:16px/1.5 system-ui;white-space:pre-wrap}';
    document.head.append(css);
    root = document.createElement('div');
    root.id = 'obj3d-root';
    host.append(root);
    startUkur();
    const loop = () => {
      try { draw(); if (!painted) frameUkur(); } catch (e) { /* panorama sedang dimuat */ }
      painted = false;
      requestAnimationFrame(loop);
    };
    loop();
    // Hotspot dipasang ulang oleh pemutar saat pindah panorama.
    setInterval(() => { try { turnSpots(); } catch (e) { /* belum siap */ } }, 250);
  }

  window.OBJ3D = {
    version: 3,
    data: () => data,
    set(next) { data = next; version++; key = ''; },
    node,
    refresh() { version++; },
    editor(callbacks) { edit = callbacks; version++; if (!gizmo) makeGizmo(); },
    select,
    line(i) { editLine = i; version++; },
    preview(id) { if (active) close(true); open(measures().find((m) => m.id === id)); },
    stop() { close(); },
  };
  start();
})();
