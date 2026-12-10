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
 *      setTitle(id, text), setHidden(id, on), addPreview(tempId, pan, tilt, title, skin, thumb, { kind: 'land'|'air'|'dg', inAir, dist }), removePreview(tempId), viewCenter(), stop(),
 *      setDist(id, distance3D) (ukuran: hotspot 3D tampak sebesar 1/distance3D), distOf(id)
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

  let cb = {}, scene = '', selected = null, drag = null, selRaf = 0, watch = 0, started = false, aiming = false, aimBack = null;
  const previews = new Set();   // id hotspot pratinjau (belum ada di pano.xml)

  const ids = () => P().getPointHotspotIds().filter((id) => !String(id).startsWith('bdg_loc_'));   // hotspot "lokasi terdekat" (nearby-locs.js) bukan hotspot pano.xml: tak boleh ikut disunting/disimpan
  const divOf = (id) => { try { return P().getHotspot(id)?.div || null; } catch (e) { return null; } };
  const idFromPath = (path) => { for (const id of ids()) { const d = divOf(id); if (d && path.includes(d)) return id; } return null; };

  /* label judul pada HUD: Badung (.bl/.tt di .bdg-hs), Jakarta (.jk-hs__name/.jk-lh__title), dan elemen teks bawaan skin Pano2VR */
  function setLabel(root, text) {
    if (!root) return;
    root.querySelectorAll('.bl, .tt, .jk-hs__name, .jk-lh__title').forEach((n) => { n.textContent = text; });
    root.querySelectorAll('.ggskin_text').forEach((t) => { const d = t.ggTextDiv || t.firstElementChild; if (d) d.textContent = text; });
  }
  function setThumb(root, thumb) {
    if (!root || !thumb) return;
    root.querySelectorAll('.bi').forEach((n) => { n.style.backgroundImage = 'url("' + thumb + '")'; });
    root.querySelectorAll('.jk-hs__thumb img, .jk-lh__thumb img').forEach((n) => n.setAttribute('src', thumb));
  }

  function kindOf(div, skin) {
    const tag = div && div.querySelector(':scope > .bdg-hs');
    if (tag) return tag.classList.contains('t-air') ? 'air' : (tag.classList.contains('t-dg') ? 'dg' : 'land');
    return /drone/i.test(skin || '') ? 'air' : 'land';
  }

  function list() {
    const out = [];
    for (const id of ids()) {
      if (previews.has(id)) continue;
      const h = P().getHotspot(id); if (!h) continue;
      out.push({ id, title: String(h.title || ''), url: String(h.url || ''), target: String(h.target || ''), skin: String(h.skinid || ''), pan: Number(h.pan), tilt: Number(h.tilt), kind: kindOf(h.div, h.skinid), d3: h.use3D ? Number(h.distance3D) || 0 : 0 });
    }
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
    const d = selected ? divOf(selected) : null;
    let u = null;
    if (d) { try { const rs = E._visibleRects(d); if (rs.length) u = rs.reduce((a, r) => ({ l: Math.min(a.l, r.l), t: Math.min(a.t, r.t), r: Math.max(a.r, r.r), b: Math.max(a.b, r.b) })); } catch (e) { /* hotspot sedang dibangun ulang */ } }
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
    const h = P().getHotspot(id), first = angles(e.clientX, e.clientY);
    drag = { id, x: e.clientX, y: e.clientY, pan: Number(h.pan), tilt: Number(h.tilt), first, tiltOffset: Number(h.tilt) - Number(first.tilt), moved: false, cur: null };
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
    P().updateHotspot(drag.id, pan, tilt); syncLen(drag.id, tilt);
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
    scene = id; selected = null; previews.clear();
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
    const h = P().getHotspot(id); if (!h) return;
    P().setPan(Number(h.pan)); P().setTilt(Number(h.tilt)); await frames(3);
  }
  function setPos(id, pan, tilt) { P().updateHotspot(id, pan, tilt); syncLen(id, tilt); }
  function setTitle(id, text) { setLabel(divOf(id), text); }
  function setHidden(id, on) { const d = divOf(id); if (d) d.dataset.hsliveHidden = on ? '1' : ''; }

  /* Pratinjau hotspot baru = tampilan HUD asli. Skin Badung (shell.html › tagHS) menggambar tiap hotspot sebagai .bdg-hs dengan kelas menurut JENIS,
     bukan menurut skin: t-air = menuju panorama drone (foto bulat + cincin), t-dg = dari drone ke darat (kartu bersiku + panah turun), tanpa kelas = darat;
     in-air = hotspot berada di panorama drone (diperkecil). Jadi salinan diambil dari hotspot sejenis bila ada, lalu kelasnya disetel ke jenis yang diminta
     (opt.kind / opt.inAir dari editor) supaya bentuknya selalu benar walau panorama ini belum punya hotspot jenis itu. */
  const LEN_MIN = 26, LEN_MAX = 74;   // sama dengan shell.html: panjang garis hotspot darat menurut tilt
  const lenFor = (tilt) => (LEN_MIN + (LEN_MAX - LEN_MIN) * clamp((-Number(tilt) - 4) / 10, 0, 1)).toFixed(0) + 'px';
  const tagOf = (div) => (div && div.querySelector ? div.querySelector(':scope > .bdg-hs') : null);
  const kindClass = (div) => { const t = tagOf(div); return t ? (t.classList.contains('t-air') ? 'air' : t.classList.contains('t-dg') ? 'dg' : 'land') : null; };
  function scratchBadung() {   // panorama tanpa hotspot sama sekali: bangun kerangka .bdg-hs yang sama dengan buatan tagHS
    const r = document.createElement('div'); r.className = 'ggskin ggskin_hotspot'; r.dataset.bdgHs = '1';
    const b = document.createElement('div'); b.className = 'bdg-hs';
    b.innerHTML = '<span class="bl"></span><span class="bn"></span><span class="bc"><i class="bi"></i><i class="bk"></i><i class="bt"></i><i class="tt"></i></span><span class="bq"></span><i class="bp"></i>';
    const css = [...document.querySelectorAll('link[rel="stylesheet"][href*="badung-ui/"]')].map((l) => l.href)[0];
    if (css) b.style.setProperty('--drone', 'url("' + css.replace(/badung-ui\/.*$/, 'badung-ui/img/drone.png') + '")');
    r.append(b); return r;
  }
  function addPreview(tempId, pan, tilt, title, skin, thumb, opt) {
    const want = opt && opt.kind;
    const pool = ids().filter((id) => !previews.has(id)).map((id) => P().getHotspot(id)).filter((h) => h && h.div);
    const hit = want === 'loc' ? (pool.find((h) => String(h.skinid || '') === skin) || null)   // "Lokasi lain": hanya contoh berskin sama, selain itu titik polos (bukan tiruan hotspot darat)
      : (want && pool.find((h) => kindClass(h.div) === want)) || pool.find((h) => String(h.skinid || '') === skin && (!want || tagOf(h.div))) || pool.find((h) => tagOf(h.div)) || pool[0] || null;
    const tpl = hit ? hit.div : null;
    let node, real = !!tpl;
    if (tpl) {
      node = tpl.cloneNode(true); node.removeAttribute('id'); node.querySelectorAll('[id]').forEach((n) => n.removeAttribute('id')); node.dataset.hsliveHidden = '';
      // gaya posisi akar hotspot contoh ikut tersalin (mis. left:-1000px; visibility:hidden saat contohnya sedang di luar layar): atur ulang agar tampil tepat di titik hotspot baru
      node.style.cssText = 'position:absolute;left:0;top:0;width:1px;height:1px;visibility:visible;z-index:1;pointer-events:auto';
    }
    else if (want !== 'loc' && document.documentElement.classList.contains('bdg-ui')) { node = scratchBadung(); real = true; }
    else { node = document.createElement('div'); node.style.cssText = 'width:44px;height:44px;margin:-22px 0 0 -22px;border-radius:50%;background:#1a5cff;border:3px solid #fff;box-shadow:0 4px 12px rgba(0,0,0,.4)'; node.title = title; }
    const tag = tagOf(node);
    if (tag && want) {
      tag.classList.toggle('t-air', want === 'air'); tag.classList.toggle('t-dg', want === 'dg');
      if (opt.inAir != null) tag.classList.toggle('in-air', !!opt.inAir);
      tag.style.setProperty('--len', lenFor(tilt));
    }
    setLabel(node, title); setThumb(node, thumb);
    previews.add(tempId);
    P().addHotspot(tempId, pan, tilt, node);
    // 3D distort seperti hotspot asli: skin.js memasang ggUse3d/gg3dDistance dari use3D/distance3D pano.xml, lalu pemutar menggambar hotspot dengan
    // perspective + rotateY/rotateX + translate3d sehingga menempel ke bola panorama. pano.addHotspot() tidak pernah menyetelnya (hasilnya datar),
    // jadi disetel di objek hotspot internal pemutar. Jarak 3D = contoh sejenis (drone 571.5, darat 475.7 di proyek Badung).
    const d3 = Number(opt && opt.dist) || Number(hit && hit.use3D && hit.distance3D) || (want === 'air' ? 571.503 : want && want !== 'loc' ? 475.718 : 0);   // opt.dist: jarak dari editor (ukuran yang dipilih)
    if (d3 > 0 && (!hit || hit.use3D || !tpl)) use3d(tempId, d3);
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

  window.__HSLIVE = { version: 1, start, stop, isStarted: () => started, aimStart, aimEnd, isAiming: () => aiming, view, altHint, openScene, list, select: (id) => select(id, true), focus, setPos, setTitle, setHidden, setThumb: (id, thumb) => setThumb(divOf(id), thumb), addPreview, removePreview, viewCenter, setDist: use3d, distOf };
})();
