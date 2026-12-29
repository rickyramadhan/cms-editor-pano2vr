/* hotspot-live-agent.js — agen editor hotspot langsung.
 *
 * Dijalankan DI DALAM tur sungguhan (iframe satu-origin) oleh assets/js/hotspot-live-editor.js, SETELAH assets/js/hotspot-calibration-engine.js
 * (memakai prepare(), visibleRects(), blockNav() darinya). Tur ditampilkan apa adanya dengan HUD asli Smart Kit; agen hanya menambahkan:
 *   - memilih hotspot dengan klik (klik TIDAK memindahkan ke panorama tujuan), dan menggeser hotspot dengan menarik (posisi diubah langsung di tur lewat pano.updateHotspot);
 *   - kotak biru yang menandai hotspot terpilih (ikut bergerak saat panorama digeser);
 *   - pratinjau hotspot BARU dengan menyalin tampilan HUD asli sebuah hotspot sejenis di panorama itu (pano.addHotspot), dan mengganti judul/foto salinannya;
 *   - menyembunyikan hotspot yang ditandai hapus, dan memperbarui label judul secara langsung.
 * Tak ada yang ditulis ke berkas di sini: semua perubahan dikirim ke CMS lewat callback dan baru disimpan setelah pengguna menekan Simpan.
 *
 * API: window.__HSLIVE.start({ select(id), move(id, pan, tilt), drop(id, pan, tilt), sceneLost() }), openScene(id), list(), select(id), focus(id), setPos(id, pan, tilt),
 *      setTitle(id, text), setHidden(id, on), addPreview(tempId, pan, tilt, title, skin, thumb, { kind: 'land'|'door'|'air'|'dg', inAir, dist }), removePreview(tempId), viewCenter(), stop(),
 *      setDist(id, distance3D) (ukuran: hotspot 3D tampak sebesar 1/distance3D), distOf(id)
 *      Lapisan Editor Panorama: list() juga memuat Objek Info ("oi:<id>") dan lokasi terdekat ("near:<id>") dengan layer:true; setPos/focus/select/tarik berlaku juga untuk keduanya.
 */
(function () {
  'use strict';
  if (window.__HSLIVE && window.__HSLIVE.version >= 1) return;
  const E = window.__HSCAL;
  if (!E) throw new Error('hotspot-live-agent.js membutuhkan hotspot-calibration-engine.js.');
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const frames = (n) => new Promise((r) => { let k = n, done = false; const fin = () => { if (!done) { done = true; r(); } }; const f = () => { if (--k <= 0) fin(); else requestAnimationFrame(f); }; requestAnimationFrame(f); setTimeout(fin, 60 * n + 250); });   // pewaktu cadangan: rAF berhenti di halaman latar/tersembunyi, editor tidak boleh ikut menggantung
  const P = () => window.pano;
  const norm = (p) => ((p + 180) % 360 + 360) % 360 - 180;
  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const V360_PREFIX = '__v360_';   // hotspot pemutar untuk ikon Video 360 yang digambar editor (lihat blok Video 360)

  let cb = {}, scene = '', selected = null, drag = null, selRaf = 0, watch = 0, started = false, aiming = false, aimBack = null;
  const previews = new Set();   // id hotspot pratinjau (belum ada di pano.xml)

  const ids = () => P().getPointHotspotIds().filter((id) => !String(id).startsWith('bdg_loc_') && !String(id).startsWith(V360_PREFIX));   // + ikon Video 360 milik editor (lapisan sendiri)   // hotspot "lokasi terdekat" (nearby-locs.js) bukan hotspot pano.xml: tak boleh ikut disunting/disimpan
  const divOf = (id) => { try { return P().getHotspot(id)?.div || null; } catch (e) { return null; } };

  /* ---------- lapisan lain (Editor Panorama gabungan) ----------
     Objek Info (WebElement pano.xml) dan "lokasi terdekat" (URL Lokasi, panorama drone) bukan point hotspot, jadi tidak dikenal pano.getHotspot.
     Keduanya diambil dari pengumpul mesin kalibrasi (E._collect), yang sudah tahu cara membaca + menggeser posisinya di tur.
     Id di editor: "oi:<id WebElement>" dan "near:<id lokasi tujuan>". Hanya posisi yang bisa diubah di sini. */
  let layers = new Map();
  const isLayer = (id) => layers.has(id);
  function collectLayers() {
    layers = new Map();
    let all = []; try { all = E._collect(); } catch (e) { all = []; }
    for (const it of all) {
      if (it.source === 'webelement') layers.set('oi:' + it.id, it);
      else if (it.source === 'lokasi') layers.set('near:' + it.id, it);
    }
    for (const [id, v] of v360) layers.set(id, v);
  }
  function layerEls(id) {   // elemen tampilan lapisan (untuk mengenali klik): pembungkus pin Objek Info / kartu lokasi terdekat
    const it = layers.get(id); if (!it) return [];
    if (it.source === 'webelement') {   // bagian pin yang bisa diklik (papan judul, titik, garis, tombol); bukan pembungkusnya yang selebar layar
      const c = document.getElementById(it.id); if (!c) return [];
      const root = c.closest('.hotspot-wrapper') || c;   // pembungkus di luar WebElement (tur lama) atau di dalamnya (Badung)
      return [...root.querySelectorAll('.oi-plate, .tour-svg-dot, .tour-svg-path, .oi-pulse'), ...(document.getElementById('btn-' + it.id) ? [document.getElementById('btn-' + it.id)] : [])];
    }
    if (it.source === 'v360') { const d = it.el || divOf(it.hs); return d ? [d] : []; }
    return [...document.querySelectorAll('#bdg-locs .bdg-loc, .bdg-loc-root .bdg-loc, .smt-pin.kb-lok')].filter((a) => (a.querySelector('.bdg-loc__t b, .kb-lok__tx b')?.textContent || '').trim() === it.label);   // Badung (.bdg-loc) / Kotabaru (kotabaru-ui js/lokasi.js, .kb-lok)
  }
  const idFromPath = (path) => {
    for (const id of ids()) { const d = divOf(id); if (d && path.includes(d)) return id; }
    for (const id of layers.keys()) if (layerEls(id).some((d) => path.includes(d))) return id;
    return null;
  };
  const posOf = (id) => { const it = layers.get(id); if (it) return { pan: Number(it.pan), tilt: Number(it.tilt) }; const h = P().getHotspot(id); return h ? { pan: Number(h.pan), tilt: Number(h.tilt) } : null; };

  /* label judul pada HUD: Badung (.bl/.tt di .bdg-hs), Karawang (.vt-gd__nt/.vt-ha__name/.vt-ud__name/.kr-door b di .kb-hs), Jakarta (.jk-hs__name/.jk-lh__title), dan elemen teks bawaan skin Pano2VR */
  function setLabel(root, text) {
    if (!root) return;
    root.querySelectorAll('.bl, .tt, .vt-gd__nt, .vt-ud__name, .kr-door b, .jk-hs__name, .jk-lh__title').forEach((n) => { n.textContent = text; });
    root.querySelectorAll('.vt-ha__name').forEach((n) => { const t = String(text || '').trim(); n.textContent = !t ? '' : (/^drone\b/i.test(t) ? t : 'Drone ' + t); });
    root.querySelectorAll('.ggskin_text').forEach((t) => { const d = t.ggTextDiv || t.firstElementChild; if (d) d.textContent = text; });
  }
  function setThumb(root, thumb) {
    if (!root || !thumb) return;
    root.querySelectorAll('.bi, .vt-gd__ph, .vt-ha__ph, .vt-ud__ph').forEach((n) => { n.style.backgroundImage = 'url("' + thumb + '")'; });
    root.querySelectorAll('.jk-hs__thumb img, .jk-lh__thumb img').forEach((n) => n.setAttribute('src', thumb));
  }

  const isKarawang = () => document.documentElement.dataset.smtFrontend === 'karawang-ui' || !!document.querySelector('link[href*="karawang-ui/"]');
  function kindOf(div, skin) {
    const tag = div && div.querySelector(':scope > .bdg-hs');
    if (tag) return tag.classList.contains('t-air') ? 'air' : (tag.classList.contains('t-dg') ? 'dg' : (tag.classList.contains('t-door') ? 'door' : 'land'));
    const kb = div && div.querySelector(':scope > .kb-hs');
    if (kb) return kb.classList.contains('kb-hs--ha') ? 'air' : (kb.classList.contains('kb-hs--ud') ? 'dg' : 'land');
    return /drone/i.test(skin || '') ? 'air' : 'land';
  }

  function list() {
    const out = [];
    for (const id of ids()) {
      if (previews.has(id)) continue;
      const h = P().getHotspot(id); if (!h) continue;
      out.push({ id, title: String(h.title || ''), url: String(h.url || ''), target: String(h.target || ''), skin: String(h.skinid || ''), pan: Number(h.pan), tilt: Number(h.tilt), kind: kindOf(h.div, h.skinid), d3: h.use3D ? Number(h.distance3D) || 0 : 0 });
    }
    collectLayers();
    for (const [id, it] of layers) out.push({ id, layer: true, rawId: String(it.id), slug: String(it.sourceSlug || ''), title: String(it.label || it.id), url: '', target: '', skin: '', pan: Number(it.pan), tilt: Number(it.tilt), kind: it.source === 'webelement' ? 'oi' : it.source === 'v360' ? 'v360' : 'near', video: it.video || '', d3: 0 });
    return out;
  }

  /* ---------- kotak pemilihan (ikut bergerak) ---------- */
  function layer() {
    let l = document.getElementById('__hslive_sel');
    if (!l) {
      l = document.createElement('div'); l.id = '__hslive_sel'; l.style.cssText = 'position:fixed;left:0;top:0;right:0;bottom:0;z-index:2147483000;pointer-events:none';
      const b = document.createElement('div'); b.style.cssText = 'position:absolute;box-sizing:border-box;display:none;border:2.5px solid #1a5cff;border-radius:12px;box-shadow:0 0 0 3px rgba(26,92,255,.28)';
      l.append(b); document.body.append(l);
    }
    return l;
  }
  function selLoop() {
    const box = layer().firstElementChild;
    const lay = selected ? layers.get(selected) : null;
    const d = selected && !lay ? divOf(selected) : null;
    let u = null;
    if (lay || d) { try { const rs = lay ? lay.rects() : E._visibleRects(d); if (rs.length) u = rs.reduce((a, r) => ({ l: Math.min(a.l, r.l), t: Math.min(a.t, r.t), r: Math.max(a.r, r.r), b: Math.max(a.b, r.b) })); } catch (e) { /* hotspot sedang dibangun ulang */ } }
    if (!u) box.style.display = 'none';
    else { box.style.display = 'block'; box.style.left = (u.l - 6) + 'px'; box.style.top = (u.t - 6) + 'px'; box.style.width = (u.r - u.l + 12) + 'px'; box.style.height = (u.b - u.t + 12) + 'px'; }
    selRaf = requestAnimationFrame(selLoop);
  }
  function select(id, silent) {
    selected = id || null;
    if (!silent && cb.select) cb.select(selected);
  }

  /* ---------- klik = pilih, tarik = geser ---------- */
  const container = () => document.getElementById('container') || document.body;
  function angles(x, y) { const r = container().getBoundingClientRect(); return P().getPositionAngles(x - r.left, y - r.top); }
  function onDown(e) {
    if (!started || (e.button != null && e.button !== 0)) return;
    const id = idFromPath(e.composedPath ? e.composedPath() : []); if (!id) return;
    e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();
    if (aiming) return;   // mode atur arah tiba: hotspot panorama tujuan hanya patokan, tidak dipilih/digeser/diikuti
    if (e.altKey) { if (e.type === 'pointerdown' && cb.follow) cb.follow(id); return; }   // Alt+klik: editor pindah ke panorama tujuan hotspot ini
    select(id);
    if (e.type !== 'pointerdown') return;   // mousedown/touchstart susulan hanya ditahan agar panorama tidak ikut bergeser
    const h = posOf(id), first = angles(e.clientX, e.clientY);
    if (!h) return;
    drag = { id, x: e.clientX, y: e.clientY, pan: h.pan, tilt: h.tilt, first, tiltOffset: h.tilt - Number(first.tilt), moved: false, cur: null };
    try { P().stopAutorotate && P().stopAutorotate(); P().setLocked(true); } catch (err) { /* lanjut */ }
    document.body.classList.add('__hslive_drag');
  }
  function onMove(e) {
    if (!drag) return;
    if (!drag.moved && Math.hypot(e.clientX - drag.x, e.clientY - drag.y) < 4) return;   // ambang kecil: ketukan biasa tidak menggeser
    drag.moved = true; e.preventDefault(); e.stopPropagation();
    const a = angles(e.clientX, e.clientY);
    const pan = drag.pan - norm(Number(a.pan) - Number(drag.first.pan)), tilt = clamp(Number(a.tilt) + drag.tiltOffset, -90, 90);
    drag.cur = { pan, tilt };
    setPos(drag.id, pan, tilt);
    if (cb.move) cb.move(drag.id, pan, tilt);
  }
  function onUp() {
    if (!drag) return;
    const d = drag; drag = null;
    try { P().setLocked(false); } catch (err) { /* lanjut */ }
    document.body.classList.remove('__hslive_drag');
    if (d.moved && d.cur && cb.drop) cb.drop(d.id, d.cur.pan, d.cur.tilt);
  }
  function swallow(e) {   // klik/ketuk lanjutan pada hotspot: jangan pindah ke panorama tujuan
    if (!started) return;
    if (idFromPath(e.composedPath ? e.composedPath() : [])) { e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation(); }
  }
  function altHint(on) { document.body.classList.toggle('__hslive_alt', !!on && !aiming); }   // kursor tanda Alt+klik = buka panorama tujuan
  function onAltKey(e) { if (e.key !== 'Alt') return; e.preventDefault(); altHint(e.type === 'keydown'); }   // preventDefault: Alt tidak memindah fokus ke menu browser
  const onBlur = () => altHint(false);
  const OPT = { capture: true, passive: false };
  const bound = [['pointerdown', onDown], ['mousedown', onDown], ['touchstart', onDown], ['pointermove', onMove], ['pointerup', onUp], ['pointercancel', onUp], ['click', swallow], ['dblclick', swallow], ['auxclick', swallow], ['contextmenu', swallow], ['keydown', onAltKey], ['keyup', onAltKey], ['blur', onBlur]];

  /* HUD bawaan (header, cuaca, dock, minimap, chat, kartu sambutan) disembunyikan: yang dibutuhkan editor hanya panorama + hotspot-nya.
     Hotspot (darat/drone/Objek Info/lokasi terdekat) ada di #container, bukan di anak <body> lain, jadi aman. */
  const KEEP = (e) => e.id === 'container' || /^(SCRIPT|LINK|STYLE|NOSCRIPT|AUDIO|VIDEO|TEMPLATE|META)$/.test(e.tagName) || /^__(hcal|hslive)/.test(e.id);
  let chromeObs = null;
  function hideChrome() { for (const c of document.body.children) if (!KEEP(c)) c.setAttribute('data-hslive-chrome', '1'); }

  function start(callbacks) {
    cb = callbacks || {};
    if (!started) {
      started = true;
      const css = document.createElement('style'); css.id = '__hslive_css';
      css.textContent = '.ggskin_hotspot, .ggskin_hotspot * { cursor: grab !important; } body.__hslive_alt .ggskin_hotspot, body.__hslive_alt .ggskin_hotspot * { cursor: alias !important; } body.__hslive_aim .ggskin_hotspot, body.__hslive_aim .ggskin_hotspot * { cursor: default !important; } body.__hslive_drag, body.__hslive_drag * { cursor: grabbing !important; } [data-hslive-hidden="1"], [data-hslive-chrome="1"] { display: none !important; }';
      document.head.append(css);
      hideChrome(); chromeObs = new MutationObserver(hideChrome); chromeObs.observe(document.body, { childList: true });
      for (const [ev, fn] of bound) window.addEventListener(ev, fn, OPT);
      E._blockNav();
    }
    cancelAnimationFrame(selRaf); selRaf = requestAnimationFrame(selLoop);
    clearInterval(watch);
    watch = setInterval(() => {   // pindah panorama lewat jalan lain (menu, tautan): kembalikan ke panorama yang sedang disunting
      try { if (scene && window.SmartKit.scenes.cur() !== scene) { window.SmartKit.scenes.go(scene); setTimeout(() => cb.sceneLost && cb.sceneLost(), 2600); } } catch (e) { /* abaikan */ }
    }, 900);
  }
  function stop() {
    started = false; clearInterval(watch); cancelAnimationFrame(selRaf);
    if (chromeObs) { chromeObs.disconnect(); chromeObs = null; }
    for (const [ev, fn] of bound) window.removeEventListener(ev, fn, OPT);
    const l = document.getElementById('__hslive_sel'); if (l) l.remove();
  }

  async function openScene(id) {
    scene = id; selected = null; previews.clear(); for (const it of [...v360.values()]) v360Remove(it.id);   // ikon Video 360 dipasang ulang editor per panorama
    const here = window.SmartKit.scenes.cur() === id;   // tur memang dibuka di panorama ini (mis. panorama awal): cukup jeda singkat
    if (window.SmartKit.scenes.go(id) === false) throw new Error('Panorama ' + id + ' tidak ada di tur ini.');
    await sleep(here ? 700 : 2600);
    for (let i = 0; i < 10 && window.SmartKit.scenes.cur() !== id; i++) await sleep(400);
    // jangan pernah menyunting panorama lain: id Point01.. ada di banyak panorama, simpan akan menimpa hotspot yang salah
    if (window.SmartKit.scenes.cur() !== id) throw new Error('Tur tidak berpindah ke panorama ' + id + ' (sekarang di ' + window.SmartKit.scenes.cur() + ').');
    try { if (P().stopAutorotate) P().stopAutorotate(); } catch (e) { /* lanjut */ }
    return list();
  }

  /* ---------- mode atur arah tiba ----------
     Panorama tujuan dibuka PERSIS seperti klik hotspot di tur (openNext + target), jadi yang terlihat = yang dilihat pengunjung saat tiba.
     Hotspot panorama tujuan tetap tampil sebagai patokan; pengawas menjaga tur di panorama tujuan sampai aimEnd. */
  const view = () => ({ pan: Number(P().getPan()), tilt: Number(P().getTilt()), fov: Number(P().getFov()) });
  async function aimStart(sceneId, target) {
    if (!aiming) aimBack = { scene, ...view() };
    aiming = true; select(null, true); drag = null; altHint(false); document.body.classList.add('__hslive_aim');
    scene = sceneId; previews.clear();
    P().openNext('{' + sceneId + '}', target || '');
    for (let i = 0; i < 30 && window.SmartKit.scenes.cur() !== sceneId; i++) await sleep(200);
    if (window.SmartKit.scenes.cur() !== sceneId) throw new Error('Panorama ' + sceneId + ' tidak terbuka.');
    await sleep(600);   // transisi + hotspot panorama tujuan terpasang
    try { if (P().stopAutorotate) P().stopAutorotate(); } catch (e) { /* lanjut */ }
    return view();
  }
  async function aimEnd() {   // kembali ke panorama yang disunting, kamera seperti sebelum mode atur arah
    const back = aimBack; aimBack = null;
    try {
      if (back && back.scene) {
        await openScene(back.scene);
        try { P().setPan(back.pan); P().setTilt(back.tilt); P().setFov(back.fov); } catch (e) { /* arah awal Pano2VR */ }
      }
    } finally { aiming = false; document.body.classList.remove('__hslive_aim'); if (back && back.scene) scene = back.scene; }   // gagal: pengawas tetap mengembalikan tur ke panorama yang disunting
  }

  async function focus(id) {
    const h = posOf(id); if (!h) return;
    P().setPan(h.pan); P().setTilt(h.tilt); await frames(3);
  }
  function setPos(id, pan, tilt) {
    const lay = layers.get(id);
    if (lay) { try { lay.move(pan, tilt); } catch (e) { /* lapisan sedang dibangun ulang */ } return; }
    P().updateHotspot(id, pan, tilt); syncLen(id, tilt);
  }
  function setTitle(id, text) { const d = divOf(id); if (d) { d.dataset.hsliveEdited = '1'; setLabel(d, text); } }
  function setHidden(id, on) { const d = divOf(id); if (d) d.dataset.hsliveHidden = on ? '1' : ''; }

  /* Pratinjau hotspot baru = tampilan HUD asli. Skin Badung (shell.html › tagHS) menggambar tiap hotspot sebagai .bdg-hs dengan kelas menurut JENIS,
     bukan menurut skin: t-air = menuju panorama drone (foto bulat + cincin), t-dg = dari drone ke darat (kartu bersiku + panah turun), tanpa kelas = darat;
     in-air = hotspot berada di panorama drone (diperkecil). Skin Karawang (karawang-ui › hotspots.js) menggambar .kb-hs dengan markup prototipe ?versi=2
     (vt-gd = darat ke darat bergantungan + tiang + titik lantai, vt-ha--b = drone bulat + lencana belah ketupat, vt-ud = drone ke darat berel + chevron + cincin). */
  const LEN_MIN = 26, LEN_MAX = 74;   // sama dengan shell.html: panjang garis hotspot darat menurut tilt
  const lenFor = (tilt) => (LEN_MIN + (LEN_MAX - LEN_MIN) * clamp((-Number(tilt) - 4) / 10, 0, 1)).toFixed(0) + 'px';
  const tagOf = (div) => (div && div.querySelector ? div.querySelector(':scope > .bdg-hs') : null);
  const kbOf = (div) => (div && div.querySelector ? div.querySelector(':scope > .kb-hs') : null);
  const kindClass = (div) => {
    const t = tagOf(div);
    if (t) return t.classList.contains('t-air') ? 'air' : (t.classList.contains('t-dg') ? 'dg' : (t.classList.contains('t-door') ? 'door' : 'land'));
    const k = kbOf(div);
    if (k) return k.classList.contains('kb-hs--ha') ? 'air' : (k.classList.contains('kb-hs--ud') ? 'dg' : 'land');
    return null;
  };
  const KR_CHEV = '<svg class="vt-ud__chev" viewBox="0 0 30 18" aria-hidden="true"><path d="M3 4 15 15 27 4"/></svg>';
  function scratchKarawang(want) {
    const k = want === 'air' ? 'ha' : (want === 'dg' ? 'ud' : 'gd');
    const r = document.createElement('div');
    r.className = 'ggskin ggskin_hotspot'; r.dataset.kbHs = '1'; r.dataset.hsliveEdited = '1';
    r.style.cssText = 'position:absolute;left:0;top:0;width:1px;height:1px;visibility:visible;z-index:1;pointer-events:auto';
    const b = document.createElement('div');
    b.className = 'kb-hs kb-hs--' + k + ' vt-hs vt-hs--' + (k === 'ha' ? 'air' : k);
    const css = [...document.querySelectorAll('link[rel="stylesheet"][href*="karawang-ui/"]')].map((l) => l.href)[0];
    const gantungan = css ? css.replace(/karawang-ui\/.*$/, 'karawang-ui/img/hs-gantungan.svg') : '';
    if (k === 'ha') {
      b.innerHTML = '<span class="vt-hs__btn vt-ha vt-ha--b" role="button" tabindex="0"><span class="vt-ha__orb"><span class="vt-ha__track"></span><span class="vt-ha__ph"></span><span class="vt-ha__badge"><i class="vt-ha__fly"></i></span></span><b class="vt-ha__name"></b></span>';
    } else if (k === 'ud') {
      b.innerHTML = '<span class="vt-hs__btn vt-ud" role="button" tabindex="0"><b class="vt-ud__name"></b><span class="vt-ud__card"><span class="vt-ud__ph"></span><i class="vt-ud__k"></i><i class="vt-ud__k"></i><i class="vt-ud__k"></i><i class="vt-ud__k"></i></span><span class="vt-ud__dn"><span class="vt-ud__rail"></span>' + KR_CHEV + KR_CHEV + KR_CHEV + '<span class="vt-ud__ring"></span></span></span>';
    } else {
      const or = gantungan ? '<img class="vt-gd__or vt-gd__or--g is-l" src="' + gantungan + '" alt="" aria-hidden="true"><img class="vt-gd__or vt-gd__or--g is-r" src="' + gantungan + '" alt="" aria-hidden="true">' : '';
      b.innerHTML = '<span class="vt-hs__btn vt-gd" role="button" tabindex="0"><span class="vt-gd__card"><b class="vt-gd__name"><span class="vt-gd__nt"></span></b><span class="vt-gd__frame"><span class="vt-gd__ph"></span>' + or + '</span></span><span class="vt-gd__line"></span><span class="vt-gd__dot"><i class="vt-gd__halo"></i></span></span>';
    }
    r.append(b); return r;
  }
  function scratchBadung() {   // panorama tanpa hotspot sama sekali: bangun kerangka .bdg-hs yang sama dengan buatan tagHS
    const r = document.createElement('div'); r.className = 'ggskin ggskin_hotspot'; r.dataset.bdgHs = '1';
    const b = document.createElement('div'); b.className = 'bdg-hs';
    b.innerHTML = '<span class="bl"></span><span class="bn"></span><span class="bc"><i class="bi"></i><i class="bk"></i><i class="bt"></i><i class="tt"></i></span><span class="bq"></span><i class="bp"></i>';
    const css = [...document.querySelectorAll('link[rel="stylesheet"][href*="badung-ui/"]')].map((l) => l.href)[0];
    if (css) b.style.setProperty('--drone', 'url("' + css.replace(/badung-ui\/.*$/, 'badung-ui/img/drone.png') + '")');
    r.append(b); return r;
  }
  /* kelas jenis = tagHS (shell.html): t-gnd (darat ke darat, desain 21 Des 2026) dan t-door tidak boleh tertinggal dari hotspot contoh */
  function tagKind(tag, kind, inAir) {
    tag.classList.toggle('t-air', kind === 'air'); tag.classList.toggle('t-dg', kind === 'dg');
    if (inAir != null) tag.classList.toggle('in-air', !!inAir);
    const door = kind === 'door' && !tag.classList.contains('in-air'); tag.classList.toggle('t-door', door);
    if (door && !tag.querySelector('.dp')) tag.querySelector('.bc')?.insertAdjacentHTML('beforeend', '<span class="dp" aria-hidden="true"><i class="dd"></i><i class="dw"><i class="da"></i></i></span>');   // ikon pintu + panah (css/badung-hs-pintu.css)
    const gnd = kind === 'land' && !tag.classList.contains('in-air') && !!document.querySelector('link[href*="badung-hs-darat"]');
    tag.classList.toggle('t-gnd', gnd);
    if (gnd && !tag.querySelector(':scope > .gr')) tag.insertAdjacentHTML('beforeend', '<span class="gv" aria-hidden="true"><i></i><i></i><i></i></span><span class="gr" aria-hidden="true"><i class="g1"></i><i class="g2"></i><i class="g3"></i></span>');
    if (gnd && !tag.querySelector(':scope > .gp')) tag.insertAdjacentHTML('beforeend', '<span class="gp" aria-hidden="true"></span>');
  }
  /* tanda panorama drone yang belum disimpan: tur menggambar ulang hotspot aslinya (BDG_AIR), pratinjau hotspot baru diganti kelasnya di sini */
  function setAir(sceneId, on, kinds) {
    try { if (window.BDG_AIR) window.BDG_AIR.set(sceneId, on); } catch (e) { /* tur versi lama */ }
    for (const [id, k] of Object.entries(kinds || {})) { const t = previews.has(id) && tagOf(divOf(id)); if (t) tagKind(t, k.kind, k.inAir); }
  }
  function addPreview(tempId, pan, tilt, title, skin, thumb, opt) {
    const want = opt && opt.kind;
    const pool = ids().filter((id) => !previews.has(id)).map((id) => P().getHotspot(id)).filter((h) => h && h.div);
    const hit = want === 'loc' ? (pool.find((h) => String(h.skinid || '') === skin) || null)   // "Lokasi lain": hanya contoh berskin sama, selain itu titik polos (bukan tiruan hotspot darat)
      : (want && pool.find((h) => kindClass(h.div) === want)) || pool.find((h) => String(h.skinid || '') === skin && (!want || tagOf(h.div) || kbOf(h.div))) || pool.find((h) => tagOf(h.div) || kbOf(h.div)) || pool[0] || null;
    const tpl = hit ? hit.div : null;
    let node, real = !!tpl;
    if (want !== 'loc' && isKarawang()) {
      // Karawang: tiap jenis (vt-gd, vt-ha--b, vt-ud) punya struktur DOM berbeda, jadi selalu bangun kerangka sesuai jenis yang diminta
      node = scratchKarawang(want || (/drone/i.test(skin || '') ? 'air' : 'land')); real = true;
    } else if (tpl) {
      node = tpl.cloneNode(true); node.removeAttribute('id'); node.querySelectorAll('[id]').forEach((n) => n.removeAttribute('id')); node.dataset.hsliveHidden = '';
      // gaya posisi akar hotspot contoh ikut tersalin (mis. left:-1000px; visibility:hidden saat contohnya sedang di luar layar): atur ulang agar tampil tepat di titik hotspot baru
      node.style.cssText = 'position:absolute;left:0;top:0;width:1px;height:1px;visibility:visible;z-index:1;pointer-events:auto';
    }
    else if (want !== 'loc' && document.documentElement.classList.contains('bdg-ui')) { node = scratchBadung(); real = true; }
    else { node = document.createElement('div'); node.style.cssText = 'width:44px;height:44px;margin:-22px 0 0 -22px;border-radius:50%;background:#1a5cff;border:3px solid #fff;box-shadow:0 4px 12px rgba(0,0,0,.4)'; node.title = title; }
    const tag = tagOf(node);
    if (tag && want) {
      tagKind(tag, want, opt.inAir);
      tag.style.setProperty('--len', lenFor(tilt));
    }
    setLabel(node, title); setThumb(node, thumb);
    previews.add(tempId);
    P().addHotspot(tempId, pan, tilt, node);
    // 3D distort seperti hotspot asli: skin.js memasang ggUse3d/gg3dDistance dari use3D/distance3D pano.xml, lalu pemutar menggambar hotspot dengan
    // perspective + rotateY/rotateX + translate3d sehingga menempel ke bola panorama. pano.addHotspot() tidak pernah menyetelnya (hasilnya datar),
    // jadi disetel di objek hotspot internal pemutar. Jarak 3D = contoh sejenis (drone 571.5, darat 475.7 di proyek Badung/Karawang).
    const d3 = Number(opt && opt.dist) || Number(hit && hit.use3D && hit.distance3D) || (want === 'air' ? 571.503 : want && want !== 'loc' ? 475.718 : 0);   // opt.dist: jarak dari editor (ukuran yang dipilih)
    if (d3 > 0 && (!hit || hit.use3D || !tpl || isKarawang())) use3d(tempId, d3);
    return real;
  }
  /* objek hotspot internal pemutar (nama properti diperkecil per versi): dicari dari bentuknya, bukan dari namanya */
  function internalHotspot(id) {
    const p = P();
    for (const k of Object.keys(p)) { const v = p[k]; if (!Array.isArray(v) || !v.length) continue; const h = v.find((x) => x && x.id === id && x.type === 'point' && x.j && x.j.__div); if (h) return h; }
    return null;
  }
  function use3d(id, dist) {
    try {
      const h = internalHotspot(id); if (!h) return false;
      h.j.ggUse3d = true; h.j.gg3dDistance = dist; h.use3D = true; h.distance3D = dist;
      const c = P().getHotspot(id); if (c) P().updateHotspot(id, Number(c.pan), Number(c.tilt));   // gambar ulang di bingkai berikutnya
      return true;
    } catch (e) { return false; }
  }
  function distOf(id) { try { const h = internalHotspot(id); return h && h.j.ggUse3d ? Number(h.j.gg3dDistance) || 0 : 0; } catch (e) { return 0; } }
  function syncLen(id, tilt) { if (previews.has(id)) { const t = tagOf(divOf(id)); if (t) t.style.setProperty('--len', lenFor(tilt)); } }   // garis hotspot darat baru ikut tilt saat ditarik
  function removePreview(tempId) { previews.delete(tempId); try { P().removeHotspot(tempId); } catch (e) { /* sudah hilang */ } if (selected === tempId) selected = null; }
  function viewCenter() { return { pan: Number(P().getPan()), tilt: Number(P().getTilt()) }; }

  /* ---------- Video 360 (Editor Panorama) ----------
     Runtime tur (badung-ui js/video360-spots.js) menggambar ikon video dari hotspots.json di lapisan #bdg-v360 tanpa cara menggesernya dari luar.
     Selama mengedit, lapisan itu disembunyikan dan editor menggambar sendiri ikon yang sama (kelas .bdg-v360 asli, jadi gaya CSS tur berlaku)
     sebagai hotspot 3D pemutar (jarak 640 = D3 runtime), sehingga bisa dipilih + ditarik seperti hotspot lain. Id editor "v360:<kunci>". */
  const v360 = new Map();
  const V360_D3 = 640;
  const V360_ICON = '<svg class="bdg-v360__ic" viewBox="0 0 64 64" aria-hidden="true" focusable="false"><g class="bdg-v360__orb"><path d="M32 4a28 28 0 1 1-24.25 14" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round"/></g><circle cx="32" cy="32" r="20" fill="#fff"/><path d="M27.5 23.5v17l13.5-8.5z" fill="#1a5cff"/></svg>';
  function v360Style() {
    if (document.getElementById('__hslive_v360')) return;
    const st = document.createElement('style'); st.id = '__hslive_v360';
    st.textContent = '#bdg-v360, #jk-v360 { display: none !important; } .__hslive-v360 { --k: 1; --kt: 1; position: absolute; left: 0; top: 0; width: 1px; height: 1px; pointer-events: auto; font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", sans-serif; } .__hslive-v360.in-air { --k: .6; --kt: .8; } .__hslive-v360.is-jk { --k: 1; } @media (max-width: 1100px) { .__hslive-v360.is-jk { --k: .82; } }'   // variabel ukuran runtime dipasang di #bdg-v360, jadi disalin ke ikon editor
      + '.__hslive-v360.no-kit .bdg-v360 { position: absolute; left: -26px; top: -26px; width: 52px; height: 52px; padding: 0; border: 0; border-radius: 50%; background: #1a5cff; box-shadow: 0 4px 14px rgba(0,0,0,.45); }'
      + '.__hslive-v360.no-kit .bdg-v360__hd, .__hslive-v360.no-kit .bdg-v360__im, .__hslive-v360.no-kit .bdg-v360__q { display: none; }';
    document.head.append(st);
  }
  /* Tur Jakarta (frontends/jakarta/js/video360.js) menggambar kartunya sendiri di #jk-v360 (kartu foto + judul + "Video 360° · durasi" + garis + titik),
     jarak 3D 700. Editor memakai markup + kelas yang sama supaya yang digeser adalah kartu yang sama persis dengan tur; #jk-v360 disembunyikan. */
  const isJk = () => document.documentElement.dataset.smtFrontend === 'jakarta' || !!document.getElementById('jk-v360');
  const JK_PLAY = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg>';
  const JK_360 = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3.2-6.9"/><path d="M21 4v4.5h-4.5"/><path d="M10 8.8v6.4l5.2-3.2z" fill="currentColor"/></svg>';
  function v360NodeJk(title, thumb, dur) {
    const root = document.createElement('div'); root.className = 'ggskin smt-pin-root jk-v360-root __hslive-v360 is-jk';
    const ref = document.querySelector('#jk-v360 .jk-v360');   // kartu asli di panorama ini (bila ada): ikon + teks jenis sesuai bahasa tur
    const pl = ref?.querySelector('.jk-v360__pl')?.innerHTML || JK_PLAY, bd = ref?.querySelector('.jk-v360__bd')?.innerHTML || JK_360 + '<i>360°</i>';
    root.innerHTML = '<button type="button" class="jk-v360" tabindex="-1"><span class="jk-v360__card"><span class="jk-v360__im"><img alt="" decoding="async" draggable="false"></span><span class="jk-v360__pl">' + pl + '</span><span class="jk-v360__bd">' + bd + '</span>'
      + '<span class="jk-v360__tx"><b class="jk-v360__t"></b><small><span class="jk-v360__k"></span><span class="jk-v360__d"></span></small></span></span><span class="jk-v360__line"></span><span class="jk-v360__dot"></span></button>';
    root.querySelector('.jk-v360__t').textContent = title || '';
    root.querySelector('.jk-v360__k').textContent = (ref?.querySelector('.jk-v360__k')?.textContent || 'Video 360°');
    const d = root.querySelector('.jk-v360__d'); d.textContent = dur || ''; d.hidden = !dur;
    const img = root.querySelector('img'); img.addEventListener('error', () => root.querySelector('.jk-v360').classList.add('no-img')); if (thumb) img.src = thumb;
    return root;
  }
  function v360Node(title, thumb, dur) {
    if (isJk()) return v360NodeJk(title, thumb, dur);
    const root = document.createElement('div'); root.className = 'ggskin smt-pin-root bdg-v360-root __hslive-v360';
    const ic = document.querySelector('#bdg-v360 .bdg-v360__ic');   // ikon asli tur bila ada
    root.innerHTML = '<button type="button" class="bdg-v360" tabindex="-1"><span class="bdg-v360__hd"><b class="bdg-v360__t"></b></span><span class="bdg-v360__c"><span class="bdg-v360__im"><img alt="" decoding="async" draggable="false"></span><span class="bdg-v360__bk"></span>' + (ic ? ic.outerHTML : V360_ICON) + '</span><span class="bdg-v360__q"></span></button>';
    root.querySelector('.bdg-v360__t').textContent = title || '';
    const img = root.querySelector('img'); img.addEventListener('error', () => root.querySelector('.bdg-v360').classList.add('no-img')); if (thumb) img.src = thumb;
    const kit = [...document.styleSheets].some((sh) => { try { return /video360|badung-ui/.test(sh.href || ''); } catch (e) { return false; } });
    if (!kit) root.classList.add('no-kit');
    if (document.querySelector('.bdg-hs.in-air')) root.classList.add('in-air');   // panorama drone: diperkecil seperti runtime   // tur tanpa gaya ikon Video 360: titik biru sederhana
    return root;
  }
  /* Jakarta: hotspot 3D pemutar tidak bisa dipakai (pemutar tur Jakarta menyembunyikan yang di depan kamera), jadi kartu digambar di lapisan
     editor sendiri dengan rumus yang sama persis dengan video360.js Jakarta (place(): perspektif + rotasi kamera + rotasi hotspot + DIST3D 700). */
  const JK_D3 = 700;
  const jkDir = (pan, tilt) => { const a = pan * Math.PI / 180, t = tilt * Math.PI / 180; return [-Math.sin(a) * Math.cos(t), Math.sin(t), Math.cos(a) * Math.cos(t)]; };
  let jkLayer = null, jkRaf = 0, jkKey = '';
  function jkEnsure() {
    if (jkLayer && jkLayer.isConnected) return jkLayer;
    const hs = document.getElementById('smt-pinlayer') || document.getElementById('hotspots') || document.querySelector('#container');
    if (!hs || !hs.parentNode) return null;
    jkLayer = document.createElement('div'); jkLayer.id = '__hslive_jkv360';
    jkLayer.style.cssText = 'position:absolute;left:0;top:0;width:100%;height:100%;overflow:hidden;pointer-events:none;z-index:8;font-family:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",sans-serif';
    hs.parentNode.insertBefore(jkLayer, hs.nextSibling);
    if (!jkRaf) jkRaf = requestAnimationFrame(jkPlace);
    return jkLayer;
  }
  function jkPlace() {
    jkRaf = requestAnimationFrame(jkPlace);
    const p = window.pano, list = [...v360.values()].filter((it) => it.el); if (!p || !list.length || !jkLayer) return;
    const box = document.getElementById('container') || document.body, W = box.clientWidth, H = box.clientHeight; if (!W || !H) return;
    const pan = p.getPan(), tilt = p.getTilt(), vf = p.getVFov();
    const key = pan + '|' + tilt + '|' + vf + '|' + W + '|' + H + '|' + list.map((it) => it.pan + ',' + it.tilt + ',' + (it.k || 1)).join(';');
    if (key === jkKey) return; jkKey = key;
    if (jkLayer.style.width !== W + 'px' || jkLayer.style.height !== H + 'px') { jkLayer.style.width = W + 'px'; jkLayer.style.height = H + 'px'; }   // induk (#viewport) tingginya 0: ukuran 100% memotong kartu
    const f = jkDir(pan, tilt), pr = pan * Math.PI / 180, r = [Math.cos(pr), 0, Math.sin(pr)];
    const u = [f[1] * r[2] - f[2] * r[1], f[2] * r[0] - f[0] * r[2], f[0] * r[1] - f[1] * r[0]];
    const ty = Math.tan(vf * Math.PI / 360), tx = ty * W / H;
    const d = ((H / 2) / Math.tan(vf * Math.PI / 360)).toFixed(3), roll = Number(p.getRoll && p.getRoll()) || 0;
    for (const it of list) {
      const v = jkDir(it.pan, it.tilt), z = v[0] * f[0] + v[1] * f[1] + v[2] * f[2];
      if (z < 0.08) { it.el.style.visibility = 'hidden'; continue; }
      const x = (v[0] * r[0] + v[1] * r[1] + v[2] * r[2]) / z / tx, y = (v[0] * u[0] + v[1] * u[1] + v[2] * u[2]) / z / ty;
      if (Math.abs(x) > 1.5 || Math.abs(y) > 1.6) { it.el.style.visibility = 'hidden'; continue; }
      it.el.style.visibility = it.el.dataset.hsliveHidden === '1' ? 'hidden' : '';
      it.el.style.left = (W / 2) + 'px'; it.el.style.top = (H / 2) + 'px';
      it.el.style.transform = `perspective(${d}px) translate3d(0px, 0px, ${d}px) rotateZ(${roll}deg) rotateX(${tilt}deg) rotateY(${-pan}deg) rotateY(${it.pan}deg) rotateX(${-it.tilt}deg) translate3d(0px, 0px, ${-JK_D3}px)` + ((it.k || 1) !== 1 ? ` scale(${it.k})` : '');
    }
  }
  function v360Add(key, video, title, thumb, pan, tilt, dur, size) {
    v360Style();
    const id = 'v360:' + key, hs = V360_PREFIX + key;
    const it = { source: 'v360', id: key, hs, video, label: title || video, pan: Number(pan), tilt: Number(tilt), el: null, k: Number(size) > 0 ? Number(size) : 1 };
    const L = isJk() ? jkEnsure() : null;
    if (L) {
      const node = v360Node(title, thumb, dur); node.style.cssText = 'position:absolute;left:0;top:0;width:0;height:0;pointer-events:none;transform-origin:0 0';
      L.append(node); it.el = node; jkKey = '';
      it.move = (p, t) => { it.pan = p; it.tilt = t; jkKey = ''; jkPlace(); cancelAnimationFrame(jkRaf); jkRaf = requestAnimationFrame(jkPlace); };
      it.rects = () => E._visibleRects(it.el);
    } else {
      try { P().removeHotspot(hs); } catch (e) { /* belum ada */ }
      const nd = v360Node(title, thumb, dur); if (it.k !== 1) nd.style.scale = String(it.k);   // ukuran per hotspot (size/100), di sekitar titik jangkar
      P().addHotspot(hs, pan, tilt, nd); it.node = nd;
      use3d(hs, V360_D3);   // jarak 3D runtime Badung (D3 640)
      it.move = (p, t) => { P().updateHotspot(hs, p, t); it.pan = p; it.tilt = t; };
      it.rects = () => { const d = divOf(hs); return d ? E._visibleRects(d) : []; };
    }
    v360.set(id, it); layers.set(id, it);
    return id;
  }
  function v360Remove(key) { const id = 'v360:' + key, it = v360.get(id); if (!it) return; if (it.el) it.el.remove(); else try { P().removeHotspot(it.hs); } catch (e) { /* sudah hilang */ } v360.delete(id); layers.delete(id); if (selected === id) selected = null; }
  function v360Set(list) {   // ganti semua ikon Video 360 panorama ini: [{ key, video, title, thumb, pan, tilt, hidden }]
    v360Style();   // lapisan runtime #bdg-v360 disembunyikan juga bila panorama ini (sekarang) tanpa ikon
    for (const it of [...v360.values()]) v360Remove(it.id);
    for (const s of list || []) { v360Add(s.key, s.video, s.title, s.thumb, s.pan, s.tilt, s.duration, s.size); if (s.hidden) v360Hidden(s.key, true); }
  }
  function v360Size(key, k) { const it = v360.get('v360:' + key); if (!it) return; it.k = Number(k) > 0 ? Number(k) : 1; if (it.el) { jkKey = ''; jkPlace(); } else if (it.node) it.node.style.scale = it.k === 1 ? '' : String(it.k); }
  function v360Hidden(key, on) { const it = v360.get('v360:' + key), d = it && (it.el || divOf(it.hs)); if (d) d.dataset.hsliveHidden = on ? '1' : ''; jkKey = ''; }

  window.__HSLIVE = { version: 3, start, stop, isLayer, isStarted: () => started, aimStart, aimEnd, isAiming: () => aiming, view, altHint, openScene, list, select: (id) => select(id, true), focus, setPos, setTitle, setHidden, setThumb: (id, thumb) => { const d = divOf(id); if (d) { d.dataset.hsliveEdited = '1'; setThumb(d, thumb); } }, addPreview, setAir, removePreview, viewCenter, setDist: use3d, distOf, v360Set, v360Add, v360Remove, v360Hidden, refreshLayers: collectLayers };
})();
