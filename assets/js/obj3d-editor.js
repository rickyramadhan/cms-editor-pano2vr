/* Panel editor objek 3D (objek-3d.php). Tur berjalan di iframe satu-origin; obj3d-runtime.js di dalamnya menggambar dan menggeser. */
(() => {
  'use strict';
  const S = window.OBJ3D_STATE, $ = (id) => document.getElementById(id);
  // PHP menulis array kosong sebagai [], padahal di sini selalu peta.
  const data = { nodes: Object.assign({}, S.data.nodes) };
  let win = null, api = null, node = '', selected = null, undo = [], dirty = false, before = '', line = 0, tongue = 'id';

  const scene = () => {
    const s = data.nodes[node] || (data.nodes[node] = {});
    s.objects = s.objects || [];
    s.spots = Object.assign({}, s.spots);
    s.measures = s.measures || [];
    return s;
  };
  const current = () => {
    if (!selected) return null;
    if (selected.startsWith('ukur:')) return null;   // punya panel sendiri
    if (selected.startsWith('spot:')) return scene().spots[selected.slice(5)] || { turn: 0, lay: 0, roll: 0 };
    return scene().objects.find((o) => o.id === selected) || null;
  };
  const say = (text) => { $('msg').textContent = text; };
  const remember = () => { undo.push(JSON.stringify(data)); if (undo.length > 100) undo.shift(); };
  const changed = () => { dirty = true; api.refresh(); render(); };

  function change(fn) {
    remember();
    const o = current();
    fn(o);
    if (selected && selected.startsWith('spot:')) scene().spots[selected.slice(5)] = o;
    changed();
  }

  function select(id) {
    if (selected !== id) line = 0;
    selected = id;
    api.select(id && !id.startsWith('spot:') ? id : null);
    render();
  }

  function render() {
    const items = $('items');
    items.replaceChildren();
    const add = (id, label) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = label;
      b.classList.toggle('on', id === selected);
      b.onclick = () => select(id);
      items.append(b);
    };
    for (const o of scene().objects) add(o.id, o.type === 'image' ? 'Gambar: ' + o.src.split('/').pop() : 'Tulisan: ' + o.text.slice(0, 30));
    for (const m of scene().measures) add('ukur:' + m.id, 'Garis ukur: ' + (m.title.id || m.title.en || 'tanpa tulisan'));
    for (const id of win.pano.getPointHotspotIds().filter((x) => !/^(bdg_loc_|__)/.test(x))) add('spot:' + id, 'Hotspot: ' + ((win.pano.getHotspot(id) || {}).title || id));

    const o = current(), spot = !!selected && selected.startsWith('spot:');
    $('props').hidden = !o;
    $('undo').disabled = !undo.length;
    $('save').disabled = !dirty;
    renderUkur();
    if (!o) return;
    $('objOnly').style.display = spot ? 'none' : 'grid';
    $('textOnly').style.display = o.type === 'text' ? 'grid' : 'none';
    for (const el of document.querySelectorAll('[data-k]')) {
      if (document.activeElement === el) continue;
      el.value = o[el.dataset.k] ?? (el.type === 'color' ? '#ffffff' : el.tagName === 'INPUT' ? 0 : '');
    }
    if (spot) return;
    const a = o.action || { type: 'none', value: '' };
    $('actionType').value = a.type;
    $('actionNode').hidden = a.type !== 'node';
    $('actionValue').hidden = a.type !== 'url' && a.type !== 'popup';
    $('actionValue').placeholder = a.type === 'url' ? 'https://...' : 'Teks yang ditampilkan';
    if (document.activeElement !== $('actionValue')) $('actionValue').value = a.value;
    $('actionNode').value = a.value;
  }

  function addObject(extra) {
    const id = 'o' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    remember();
    scene().objects.push({ id, pan: Number(win.pano.getPan().toFixed(2)), tilt: Number(win.pano.getTilt().toFixed(2)), size: 20, turn: 0, lay: 0, roll: 0, action: { type: 'none', value: '' }, ...extra });
    selected = id;
    api.select(id);
    changed();
  }

  /* ---------- Garis ukur ---------- */
  const LANGS = { id: 'Indonesia', en: 'Inggris', zh: 'Mandarin', ar: 'Arab', ru: 'Rusia', ja: 'Jepang', ko: 'Korea', hi: 'Hindi', ms: 'Melayu', fr: 'Prancis', de: 'Jerman', nl: 'Belanda', es: 'Spanyol', it: 'Italia', pt: 'Portugis', th: 'Thailand', vi: 'Vietnam', tl: 'Filipina', tr: 'Turki', pl: 'Polandia', sv: 'Swedia' };
  const newId = (c) => c + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
  const ukur = () => (selected && selected.startsWith('ukur:') ? scene().measures.find((m) => 'ukur:' + m.id === selected) : null) || null;
  const two = (v) => Math.round(v * 100) / 100;
  const show = (v) => (typeof v === 'number' ? v.toLocaleString('id-ID', { maximumFractionDigits: 2 }) : '');
  /* "1.100" = seribu seratus, "3,55" dan "3.55" = tiga koma lima lima. */
  function number(text) {
    let t = text.replace(/[^\d.,]/g, '');
    if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
    else if (/^\d{1,3}(\.\d{3})+$/.test(t)) t = t.replace(/\./g, '');
    const v = Number(t);
    return t === '' || !Number.isFinite(v) ? null : two(Math.min(v, 10000000));
  }
  const setText = (o, key, text) => { o[key] = Object.assign({}, o[key]); if (text) o[key][tongue] = text; else delete o[key][tongue]; };
  const newLine = (pan, tilt) => ({ id: newId('g'), name: { id: 'Panjang', en: 'Length' }, value: null, unit: 'meter', color: '#ffffff', width: 6, heads: 'both', points: [[two(pan + 9), two(tilt)], [two(pan - 9), two(tilt)]], label: null });
  function changeUkur(fn) {
    const m = ukur();
    if (!m) return;
    remember();
    fn(m, m.lines[line]);
    changed();
  }
  function renderUkur() {
    const m = ukur();
    $('ukur').hidden = !m;
    if (!m) return;
    line = Math.min(line, Math.max(0, m.lines.length - 1));
    api.line(line);
    const l = m.lines[line], put = (id, v) => { if (document.activeElement !== $(id)) $(id).value = v; };
    $('ukLang').value = tongue;
    $('ukLangHelp').hidden = tongue === 'id';
    put('ukTitle', (m.title || {})[tongue] || '');
    $('ukLines').replaceChildren(...m.lines.map((x, i) => {
      const b = document.createElement('button'), dot = document.createElement('i');
      b.type = 'button';
      dot.style.background = x.color;
      b.append(dot, ((x.name || {}).id || 'Garis ' + (i + 1)) + (typeof x.value === 'number' ? ': ' + show(x.value) + { meter: ' m', kilometer: ' km', centimeter: ' cm' }[x.unit] : ''));
      b.classList.toggle('on', i === line);
      b.onclick = () => { line = i; render(); };
      return b;
    }));
    $('ukLine').hidden = !l;
    $('ukFollow').checked = m.follow !== false;
    $('ukClean').checked = m.clean !== false;
    put('ukTime', m.time || 6); $('ukTimeOut').value = show(m.time || 6);
    put('ukShift', m.shift || 0); $('ukShiftOut').value = show(m.shift || 0);
    if (!l) return;
    put('ukName', (l.name || {})[tongue] || '');
    put('ukValue', show(l.value));
    $('ukUnit').value = l.unit;
    put('ukColor', l.color);
    $('ukHeads').value = l.heads;
    put('ukWidth', l.width);
  }
  for (const [code, name] of Object.entries(LANGS)) $('ukLang').add(new Option(name, code));
  $('ukLang').onchange = () => { tongue = $('ukLang').value; render(); };
  $('addUkur').onclick = () => {
    const p = win.pano, pan = p.getPan(), tilt = p.getTilt(), m = { id: newId('u'), pan: two(pan), tilt: two(tilt), title: { id: 'Informasi Ukuran', en: 'Measurements' }, view: { pan: two(pan), tilt: two(tilt), fov: two(p.getFov()) }, follow: true, clean: true, time: 6, shift: 0, lines: [newLine(pan, tilt - 6)] };
    remember();
    scene().measures.push(m);
    line = 0;
    selected = 'ukur:' + m.id;
    api.select(selected);
    changed();
  };
  $('ukTitle').oninput = () => changeUkur((m) => setText(m, 'title', $('ukTitle').value));
  $('ukAdd').onclick = () => changeUkur((m) => { if (m.lines.length < 12) { m.lines.push(newLine(win.pano.getPan(), win.pano.getTilt())); line = m.lines.length - 1; } });
  $('ukName').oninput = () => changeUkur((m, l) => setText(l, 'name', $('ukName').value));
  $('ukValue').oninput = () => changeUkur((m, l) => { l.value = number($('ukValue').value); });
  $('ukValue').onblur = () => setTimeout(render);
  $('ukUnit').onchange = () => changeUkur((m, l) => { l.unit = $('ukUnit').value; });
  $('ukColor').oninput = () => changeUkur((m, l) => { l.color = $('ukColor').value; });
  $('ukHeads').onchange = () => changeUkur((m, l) => { l.heads = $('ukHeads').value; });
  $('ukWidth').oninput = () => changeUkur((m, l) => { l.width = Number($('ukWidth').value); });
  $('ukFlip').onclick = () => changeUkur((m, l) => { l.points.reverse(); });
  $('ukDrop').onclick = () => changeUkur((m) => { m.lines.splice(line, 1); line = 0; });
  $('ukView').onclick = () => { changeUkur((m) => { m.view = { pan: two(win.pano.getPan()), tilt: two(win.pano.getTilt()), fov: two(win.pano.getFov()) }; }); say('Pandangan ini dipakai saat garis selesai digambar.'); };
  $('ukLook').onclick = () => { const v = (ukur() || {}).view, p = win.pano; if (v) { p.setPan(v.pan); p.setTilt(v.tilt); p.setFov(v.fov); } };
  $('ukFollow').onchange = () => changeUkur((m) => { m.follow = $('ukFollow').checked; });
  $('ukClean').onchange = () => changeUkur((m) => { m.clean = $('ukClean').checked; });
  $('ukTime').oninput = () => changeUkur((m) => { m.time = Number($('ukTime').value); });
  $('ukShift').oninput = () => changeUkur((m) => { m.shift = Number($('ukShift').value); });
  $('ukPlay').onclick = () => { const m = ukur(); if (m && m.lines.length) api.preview(m.id); };
  $('ukRemove').onclick = () => { const m = ukur(); if (!m) return; remember(); scene().measures = scene().measures.filter((x) => x !== m); selected = null; api.select(null); changed(); };

  async function post(body) {
    body.set('csrf', S.csrf);
    body.set('id_lokasi', S.location);
    const r = await fetch('objek-3d.php', { method: 'POST', body });
    const d = await r.json().catch(() => ({ message: 'Server menjawab ' + r.status }));
    if (!d.success) throw new Error(d.message);
    return d;
  }

  $('addText').onclick = () => addObject({ type: 'text', size: 40, text: 'Tulisan', color: '#ffffff', bg: '#000000b3' });
  $('addImage').onclick = () => $('file').click();
  $('file').onchange = async () => {
    const file = $('file').files[0];
    $('file').value = '';
    if (!file) return;
    say('Mengunggah...');
    try {
      const body = new FormData();
      body.set('image', file);
      addObject({ type: 'image', src: (await post(body)).src });
      say('');
    } catch (e) { say(e.message); }
  };

  for (const el of document.querySelectorAll('[data-k]')) {
    el.addEventListener('input', () => change((o) => { o[el.dataset.k] = el.type === 'range' ? Number(el.value) : el.value; }));
  }
  // Lantai: permukaan menghadap ke atas; langit-langit: ke bawah; berdiri: tegak lurus tanah. Semua bergantung tinggi objek.
  for (const b of document.querySelectorAll('[data-pose]')) {
    b.onclick = () => change((o) => {
      const h = selected.startsWith('spot:') ? Number((win.pano.getHotspot(selected.slice(5)) || {}).tilt) || 0 : o.tilt;
      o.lay = Math.round({ stand: h, floor: 90 + h, ceil: h - 90, face: 0 }[b.dataset.pose]);
      if (b.dataset.pose === 'face') o.turn = o.roll = 0;
    });
  }
  $('actionType').onchange = () => change((o) => { o.action = { type: $('actionType').value, value: $('actionType').value === 'node' ? S.nodes[0].id : '' }; });
  $('actionNode').onchange = () => change((o) => { o.action.value = $('actionNode').value; });
  $('actionValue').oninput = () => change((o) => { o.action.value = $('actionValue').value; });
  $('remove').onclick = () => { remember(); scene().objects = scene().objects.filter((o) => o.id !== selected); selected = null; changed(); };
  $('undo').onclick = () => { const last = undo.pop(); if (!last) return; data.nodes = JSON.parse(last).nodes; dirty = true; api.set(data); render(); };
  $('save').onclick = async () => {
    say('Menyimpan...');
    try {
      const body = new FormData();
      body.set('data', JSON.stringify(data));
      const d = await post(body);
      dirty = false;
      render();
      say(d.message);
    } catch (e) { say(e.message); }
  };
  addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });

  for (const n of S.nodes) {
    $('pano').add(new Option(n.name, n.id));
    $('actionNode').add(new Option(n.name, n.id));
  }
  // Tombol pemutar: HUD tur disembunyikan, jadi zoom dan putar disediakan di sini.
  for (const b of document.querySelectorAll('[data-cam]')) {
    b.onclick = () => {
      if (!win || !win.pano) return;
      const [what, by] = b.dataset.cam.split(':'), p = win.pano;
      if (what === 'fov') p.setFov(Math.max(8, Math.min(120, p.getFov() > 40 || Number(by) > 0 && p.getFov() >= 30 ? p.getFov() + Number(by) : p.getFov() * (Number(by) < 0 ? 0.75 : 1.35))));
      else if (what === 'pan') p.setPan(p.getPan() + Number(by));
      else p.setTilt(p.getTilt() + Number(by));
    };
  }
  $('pano').onchange = () => {
    if (win.SmartKit && win.SmartKit.scenes) win.SmartKit.scenes.go($('pano').value);
    else win.pano.openNext('{' + $('pano').value + '}');
  };

  function attach() {
    api = win.OBJ3D;
    api.set(data);
    api.editor({ onSelect: (id) => { if (selected !== id) line = 0; selected = id; render(); }, onLine: (i) => { line = i; render(); }, onStart: () => { before = JSON.stringify(data); }, onChange: () => { undo.push(before); changed(); } });
    // Panorama bisa berganti dari dalam tur (hotspot, menu): panel mengikuti.
    setInterval(() => {
      // #hotspots menerima geser panorama; tur mematikannya sampai layar sambutan ditutup. Harus inline: aturan tur memakai !important.
      const layer = win.document.getElementById('hotspots');
      if (layer) layer.style.setProperty('pointer-events', 'auto', 'important');
      const now = api.node();
      if (!now || now === node) return;
      node = now;
      line = 0;
      selected = null;
      $('pano').value = node;
      scene();
      setTimeout(render, 800);
      render();
    }, 300);
  }

  $('frame').onload = () => {
    win = $('frame').contentWindow;
    const boot = () => {
      if (!win.pano || !win.pano.getCurrentNode || !win.pano.getCurrentNode()) return void setTimeout(boot, 300);
      // HUD tur (menu, chat) disembunyikan supaya tidak menutupi objek.
      const css = win.document.createElement('style');
      css.textContent = 'body > :not(#container):not(script):not(style), #template-skin-boot-cover { display: none !important; }';
      win.document.head.append(css);
      const start = () => { if (S.node) $('pano').value = S.node; if (S.node) $('pano').onchange(); attach(); };
      if (win.OBJ3D) {
        if (win.OBJ3D.version === 3) return void start();
        // Tur menyimpan skrip versi lama: lepaskan lapisannya lalu muat yang terbaru. Berkas tur tidak diubah.
        win.OBJ3D.set(data);
        for (const el of win.document.querySelectorAll('#obj3d-root')) el.remove();
        delete win.OBJ3D;
      }
      const s = win.document.createElement('script');
      s.dataset.editor = '1';
      s.src = new URL(S.runtime, location.href).href;
      s.onload = start;
      win.document.body.append(s);
    };
    boot();
  };
  $('frame').src = S.tour + 'index.html?obj3d-edit=1';
})();
