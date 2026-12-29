/* Objek 3D (gambar, GIF, tulisan) di panorama Pano2VR, dan arah hotspot. Disalin CMS ke obj3d.js di folder tur,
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

  function select(id) {
    if (selected !== id) { selected = id; version++; }
  }

  function start() {
    const host = document.getElementById('container');
    if (!host || !P() || !P().getPositionAngles) return void setTimeout(start, 300);
    const css = document.createElement('style');
    // z-index 4: di atas lapisan #hotspots pemutar, yang kalau tidak menelan klik objek.
    css.textContent = '#obj3d-root{position:absolute;inset:0;overflow:hidden;pointer-events:none;z-index:4}' +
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
    const loop = () => { try { draw(); } catch (e) { /* panorama sedang dimuat */ } requestAnimationFrame(loop); };
    loop();
    // Hotspot dipasang ulang oleh pemutar saat pindah panorama.
    setInterval(() => { try { turnSpots(); } catch (e) { /* belum siap */ } }, 250);
  }

  window.OBJ3D = {
    version: 2,
    data: () => data,
    set(next) { data = next; version++; key = ''; },
    node,
    refresh() { version++; },
    editor(callbacks) { edit = callbacks; version++; if (!gizmo) makeGizmo(); },
    select,
  };
  start();
})();
