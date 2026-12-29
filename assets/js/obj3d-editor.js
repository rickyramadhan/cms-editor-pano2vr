/* Panel editor objek 3D (objek-3d.php). Tur berjalan di iframe satu-origin; obj3d-runtime.js di dalamnya menggambar dan menggeser. */
(() => {
  'use strict';
  const S = window.OBJ3D_STATE, $ = (id) => document.getElementById(id);
  // PHP menulis array kosong sebagai [], padahal di sini selalu peta.
  const data = { nodes: Object.assign({}, S.data.nodes) };
  let win = null, api = null, node = '', selected = null, undo = [], dirty = false, before = '';

  const scene = () => {
    const s = data.nodes[node] || (data.nodes[node] = {});
    s.objects = s.objects || [];
    s.spots = Object.assign({}, s.spots);
    return s;
  };
  const current = () => {
    if (!selected) return null;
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
    for (const id of win.pano.getPointHotspotIds().filter((x) => !/^(bdg_loc_|__)/.test(x))) add('spot:' + id, 'Hotspot: ' + ((win.pano.getHotspot(id) || {}).title || id));

    const o = current(), spot = !!selected && selected.startsWith('spot:');
    $('props').hidden = !o;
    $('undo').disabled = !undo.length;
    $('save').disabled = !dirty;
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
      if (what === 'fov') p.setFov(Math.max(30, Math.min(120, p.getFov() + Number(by))));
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
    api.editor({ onSelect: (id) => { selected = id; render(); }, onStart: () => { before = JSON.stringify(data); }, onChange: () => { undo.push(before); changed(); } });
    // Panorama bisa berganti dari dalam tur (hotspot, menu): panel mengikuti.
    setInterval(() => {
      // #hotspots menerima geser panorama; tur mematikannya sampai layar sambutan ditutup. Harus inline: aturan tur memakai !important.
      const layer = win.document.getElementById('hotspots');
      if (layer) layer.style.setProperty('pointer-events', 'auto', 'important');
      const now = api.node();
      if (!now || now === node) return;
      node = now;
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
        if (win.OBJ3D.version === 2) return void start();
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
