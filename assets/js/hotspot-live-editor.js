/* hotspot-live-editor.js — "Edit di panorama" (Audit › Hotspot): editor hotspot langsung di tur sungguhan dengan HUD asli Smart Kit.
 *
 * Tombol di tiap grup panorama membuka modal: kiri = tur asli (iframe 1366x768, HUD Smart Kit apa adanya) di panorama itu, kanan = daftar hotspot.
 * Di tur: klik memilih hotspot, tarik menggeser (pano.updateHotspot), hotspot baru tampil sebagai salinan HUD asli, hotspot yang dihapus disembunyikan,
 * judul diperbarui langsung. Di daftar: ubah judul, ganti panorama tujuan (bergambar), Fokus, Hapus, dan Tambah hotspot (jenis + tujuan + judul, dipasang di
 * tengah pandangan), dan Ukuran (persen, 100% = ukuran export Pano2VR; hotspot 3D tampak sebesar 1/distance3D, persen tersimpan di atribut cmssize pano.xml).
 * Perubahan hanya ditahan di sini; Simpan mengirimnya ke hotspot-editor-save.php (pano.xml + cadangan), lalu tur dimuat ulang sebagai verifikasi.
 * Agen di dalam tur: assets/js/hotspot-live-agent.js (memakai assets/js/hotspot-calibration-engine.js).
 * Kepala modal: pemilih panorama bergambar (+ tombol sebelumnya/berikutnya) untuk pindah panorama tanpa menutup pop-up; tur tidak dimuat ulang
 * (agen cukup membuka panorama lain) kecuali ada perubahan yang dibuang. Perubahan belum tersimpan -> tanya: Simpan lalu pindah / Buang / Batal.
 */
(() => {
  'use strict';
  if (window.__hlEditorLoaded) return;   // pemuatan ganda tidak boleh memasang pendengar dua kali
  window.__hlEditorLoaded = true;
  const stateEl = document.getElementById('hlState');
  if (!stateEl) return;
  const S = JSON.parse(stateEl.textContent || '{}');
  const toast = (message, kind = 'success') => { try { const pop = els.hlAddPop; if (pop && pop.open && kind !== 'success') { const m = pop.querySelector('.hl-addpop-msg'); m.textContent = message; m.hidden = false; clearTimeout(m._t); m._t = setTimeout(() => { m.hidden = true; }, 5000); return; } } catch (e) { /* popup belum ada */ } try {   // popup Tambah terbuka: peringatan tampil di dalamnya (toast CMS tertutup lapisan popup)
    (window.cmsToast?.[kind] || window.cmsToast)?.(message); } catch (e) { /* toast opsional */ } };
  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
  const num = (n) => (Math.round(Number(n) * 100) / 100).toFixed(2);
  const VIEW = { w: 1366, h: 768 };
  const SIZE_MIN = 20, SIZE_MAX = 300, SIZE_STEP = 5;   // sama dengan PANO_SIZE_MIN/MAX di includes/pano-memory.php
  const clampSize = (v) => Math.max(SIZE_MIN, Math.min(SIZE_MAX, Math.round(Number(v) || 100)));
  const distFor = (it, size) => (it.base > 0 ? it.base * 100 / size : 0);
  /* Jarak 3D pada 100%. Tur Badung (badung-ui shell.html, sync3d) menggambar SEMUA hotspot 3D dengan jarak BDG_HS3D.dist*100/cmssize
     (kotak 100 px FOV 12), bukan distance3D export Pano2VR. Dasar dari distance3D (FOV export 16/20/22) membuat pratinjau penggeser
     tidak sama dengan tur: 135% tampil seperti 226%, lalu mengecil setelah disimpan (laporan 10 Des 2026). Tur lain: jarak export. */
  const hs3dBase = (w) => { try { return Number(w && w.BDG_HS3D && w.BDG_HS3D.dist) || 0; } catch (e) { return 0; } };
  const KIND = { land: 'Hotspot darat', door: 'Pintu', dg: 'Drone ke darat', air: 'Drone', loc: 'Lokasi lain', oi: 'Objek Info', near: 'Lokasi terdekat', v360: 'Video 360' };
  /* Editor Panorama (tab ?tab=panorama): editor yang sama, tetapi menyatu di halaman (#hlInline) alih-alih pop-up, dan ikut menyunting lapisan
     Objek Info + lokasi terdekat (posisi) serta menjalankan Cek tabrakan (mesin Kalibrasi) di panorama yang sedang dibuka. */
  const HOST = document.getElementById('hlInline');
  const INLINE = !!HOST;
  const LAYER_FILTERS = [['all', 'Semua'], ['hs', 'Hotspot'], ['oi', 'Objek Info'], ['v360', 'Video 360'], ['near', 'Lokasi terdekat']];
  let layerFilter = 'all';
  /* editor terlihat: pop-up terbuka, atau (halaman) sub-tab Editor Panorama sedang aktif. Tombol pintas hanya berlaku saat terlihat. */
  const shown = () => !!modal && modal.classList.contains('open') && (!INLINE || HOST.offsetParent !== null);
  const filterOf = (it) => (it.layer ? it.kind : 'hs');
  const skinLabel = (skin) => (/drone/i.test(skin) ? 'Drone' : /door/i.test(skin) ? 'Pintu' : /darat/i.test(skin) ? 'Hotspot darat' : /360_?video/i.test(skin) ? 'Video 360' : /^box_ui_location/i.test(skin) ? 'Lokasi lain' : skin);
  const panoOf = (url) => S.panoramas.find((p) => url === '{' + p.value + '}' || url === '{' + p.nodeId + '}') || null;

  /* Format hotspot proyek (skin Badung, shell.html › tagHS): jenis TIDAK ditentukan skin saja, tetapi oleh panorama tujuan dan panorama asal.
       menuju panorama drone                   = "Drone"          skin drone_icon_project   (foto bulat + cincin radar)
       dari panorama drone ke panorama darat   = "Drone ke darat" skin hotspot_darat_project (kartu bersiku + panah turun)
       darat ke darat                          = "Hotspot darat"  skin hotspot_darat_project (bingkai berukir + garis)
       darat ke darat lewat pintu (Badung)     = "Pintu"          skin door_icon_project    (pin berisi foto tujuan + panah masuk pintu)
     Panorama drone = S.panoramas[].air (index.php, aturan sama dengan isAirScene di tur). Skin dipilih otomatis dari jenis, tujuan disaring per jenis:
     skin drone ke panorama darat membuat tur menganggap panorama darat itu panorama drone (semua hotspotnya ikut salah gaya).
     Tur tanpa kedua skin itu (mis. Jakarta) memakai pilihan skin seperti dulu. */
  const SK = S.skins || [];
  const SKIN_AIR = SK.find((s) => s.skin === 'drone_icon_project') || SK.find((s) => /drone/i.test(s.skin)) || null;
  const SKIN_GROUND = SK.find((s) => s.skin === 'hotspot_darat_project') || SK.find((s) => /darat/i.test(s.skin)) || null;
  /* "Pintu" hanya untuk tur Badung: di sana tur (css/badung-hs-pintu.css) dan agen pratinjau sama-sama menggambarnya */
  const SKIN_DOOR = S.frontend === 'badung-ui' ? SK.find((s) => s.skin === 'door_icon_project') || null : null;
  const KINDMODE = !!(SKIN_AIR && SKIN_GROUND && S.panoramas.some((p) => 'air' in p));
  const KIND_SUB = { land: 'ke panorama darat', door: 'masuk atau keluar ruangan', air: 'ke panorama drone', dg: 'dari drone ke darat', loc: 'pindah ke tur lain' };
  // jenis "Lokasi lain" (hotspot pindah tur, skin box_ui_location_kategori): di KINDMODE jadi ubin ke-3 ('loc'), selain itu pilihan di daftar Jenis
  const LOCMODE = !!S.locSkin && Array.isArray(S.locations) && S.locations.length > 0;
  /* Panorama drone yang tidak dikenali dari judulnya (mis. "default1"): "Drone ke darat" tetap bisa dipilih. Panoramanya ikut ditandai drone saat Simpan
     (<userdata cmsair="1">, dibaca tur Badung). airDraft = tanda yang belum disimpan untuk panorama yang sedang dibuka: { node, on }. */
  const CAN_MARK = S.frontend === 'badung-ui';
  let airDraft = null;
  const airOf = (p) => !!p && (airDraft && airDraft.node === p.nodeId ? airDraft.on : !!p.air);
  const isAirNode = (nodeId) => airOf(S.panoramas.find((p) => p.nodeId === nodeId));
  const kindsHere = () => [...(isAirNode(node) ? ['dg', 'air'] : ['land', ...(SKIN_DOOR ? ['door'] : []), 'air', 'dg']), ...(LOCMODE ? ['loc'] : [])];
  const targetsFor = (kind) => (kind === 'loc' ? S.locations : S.panoramas.filter((p) => p.nodeId !== node && airOf(p) === (kind === 'air')));
  const kindReady = (kind) => (kind !== 'dg' || CAN_MARK || isAirNode(node)) && targetsFor(kind).length > 0;
  const skinOfKind = (kind) => (kind === 'loc' ? S.locSkin : (kind === 'air' ? SKIN_AIR : kind === 'door' && SKIN_DOOR ? SKIN_DOOR : SKIN_GROUND).skin);
  const targetsForItem = (it) => {   // tujuan hotspot yang sudah ada: hanya panorama segolongan dengan skinnya (format tetap benar saat tujuan diganti)
    if (!KINDMODE) return S.panoramas;
    if (it.skin === SKIN_AIR.skin) return S.panoramas.filter(airOf);
    if (it.skin === SKIN_GROUND.skin || (SKIN_DOOR && it.skin === SKIN_DOOR.skin)) return S.panoramas.filter((p) => !airOf(p));
    return S.panoramas;
  };

  let modal = null, els = {}, win = null, liveWin = null, aim = null, aimRaf = 0, engineSrc = '', agentSrc = '', node = '', items = new Map(), order = [], selected = null, nextNew = 1, savedOnce = false, busy = false, seq = 0, addTitleTouched = false, addKind = 'land';
  /* hotspot tersalin (tombol Salin / Ctrl+C) untuk ditempel di panorama lain: disimpan di localStorage supaya tetap ada saat panorama lain dibuka,
     halaman dimuat ulang (setelah Simpan), atau di tab CMS lain. Hanya bisa ditempel di lokasi yang sama (tujuan {node} milik tur itu). */
  const CLIP_KEY = 'cmsHotspotClipboard';
  let clip = null;

  /* ---------- modal ---------- */
  function ensureModal() {
    if (modal) return modal;
    modal = el('div', 'hl-modal'); modal.setAttribute('role', 'dialog'); modal.setAttribute('aria-modal', 'true'); modal.setAttribute('aria-hidden', 'true');
    modal.innerHTML = '<div class="hl-card">'
      + '<header class="hl-head"><div class="hl-title"><strong id="hlTitle">Edit hotspot</strong><small id="hlSub"></small></div>'
      + '<div class="hl-pano" id="hlPano"><button type="button" class="hl-pano-step" id="hlPanoPrev"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>'
      + '<button type="button" class="hl-pano-btn" id="hlPanoBtn" aria-haspopup="listbox" aria-expanded="false" aria-controls="hlPanoPop"><span class="hl-pano-img" id="hlPanoImg"></span><span class="hl-pano-text"><strong id="hlPanoName"></strong><small id="hlPanoSub"></small></span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>'
      + '<button type="button" class="hl-pano-step" id="hlPanoNext"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>'
      + '<div class="hl-pano-pop" id="hlPanoPop" hidden><input type="search" id="hlPanoFind" placeholder="Cari nama panorama atau node…" aria-label="Cari panorama" aria-controls="hlPanoList" autocomplete="off" spellcheck="false"><div class="hl-pano-list" id="hlPanoList" role="listbox" aria-label="Panorama di tur ini"></div></div></div>'
      + '<div class="hl-actions"><span class="hl-dirty" id="hlDirty" hidden></span><span class="hl-hist"><button type="button" class="hl-btn hl-icon" id="hlUndo" disabled title="Urungkan (Ctrl+Z)" aria-label="Urungkan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg></button><button type="button" class="hl-btn hl-icon" id="hlRedo" disabled title="Ulangi (Ctrl+Y)" aria-label="Ulangi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/></svg></button></span><button type="button" class="hl-btn" id="hlObj3d" title="Tambah gambar, GIF, atau tulisan 3D, dan atur arah hotspot. Terbuka di tab baru.">Objek 3D</button><button type="button" class="hl-btn" id="hlCheck" title="Periksa hotspot, Objek Info, dan lokasi terdekat yang saling menimpa di panorama ini, lalu geser ke posisi terdekat yang bebas tabrak. Hasilnya belum tersimpan sampai Simpan ditekan.">Cek tabrakan</button><button type="button" class="hl-btn" id="hlReset" disabled>Batalkan perubahan</button><button type="button" class="hl-btn is-primary" id="hlSave" disabled title="Simpan (Ctrl+S)">Simpan</button><button type="button" class="hl-close" id="hlClose" aria-label="Tutup">×</button></div></header>'
      + '<div class="hl-body"><nav class="hl-rail" id="hlRail" aria-label="Daftar panorama"><div class="hl-rail-head"><strong>Panorama</strong><small id="hlRailCount"></small></div><input type="search" id="hlRailFind" placeholder="Cari panorama…" aria-label="Cari panorama" autocomplete="off" spellcheck="false"><div class="hl-rail-list" id="hlRailList"></div></nav><div class="hl-stage-col"><div class="hl-stage"><div class="hl-frame-wrap" id="hlWrap"><iframe id="hlFrame" title="Tur untuk edit hotspot" allow="autoplay; fullscreen" src="about:blank"></iframe></div><div class="hl-loading" id="hlLoading" hidden></div>'
      + '<div class="hl-aim" id="hlAim" role="region" aria-label="Atur arah tiba" hidden><div class="hl-aim-text"><strong id="hlAimTitle"></strong><small id="hlAimSub"></small></div>'
      + '<span class="hl-aim-val" id="hlAimVal" aria-live="off"></span><button type="button" class="hl-btn" data-aim="cancel">Batal</button><button type="button" class="hl-btn is-primary" data-aim="use">Pakai arah ini</button></div></div>'
      + '<p class="hl-hint"><b>Klik</b> memilih · <b>tarik</b> menggeser · <b>Alt+klik</b> pindah ke panorama tujuan · <kbd>Delete</kbd> menghapus · <kbd>Ctrl</kbd>+<kbd>C</kbd>/<kbd>V</kbd> salin-tempel · <kbd>Ctrl</kbd>+<kbd>S</kbd> simpan. Header dan panel tur disembunyikan selama mengedit.</p></div>'
      // Tambah hotspot di ATAS daftar (permintaan 2 Des 2026): urutan kerja = pilih jenis -> tujuan -> judul -> Tambah, lalu sunting di daftar di bawahnya
      // Tambah dipindah ke popup (permintaan 15 Des 2026): panel kanan berisi daftar hotspot; tombol "Tambah" membuka <dialog> (lapisan teratas, tetap di dalam modal agar gayanya berlaku)
      + '<aside class="hl-side"><div class="hl-side-head"><strong>Hotspot di panorama ini</strong><button type="button" class="hl-btn is-primary hl-add-open" id="hlAddOpen"><span aria-hidden="true">+</span> Tambah</button></div>'
      + '<dialog class="hl-addpop" id="hlAddPop" aria-label="Tambah ke panorama"><button type="button" class="hl-addpop-x" id="hlAddPopX" aria-label="Tutup" title="Tutup (Esc)">×</button><p class="hl-addpop-msg" role="alert" hidden></p><div class="hl-addtabs" id="hlAddTabs" role="tablist" aria-label="Tambah ke panorama" hidden><button type="button" role="tab" data-add="hs" class="is-on">Hotspot</button><button type="button" role="tab" data-add="v360">Video 360</button><button type="button" role="tab" data-add="near">Lokasi terdekat</button></div><form class="hl-add" id="hlAdd" autocomplete="off"><h4>Tambah hotspot <small>dipasang di tengah pandangan, lalu tarik ke posisinya</small></h4>'
      + '<div class="hl-clip" id="hlClip" hidden></div>'
      + '<div class="hl-kinds" id="hlAddKinds" role="radiogroup" aria-label="Jenis hotspot" hidden></div><p class="hl-airnote" id="hlAirNote" role="status" hidden></p>'
      + '<div class="hl-add-grid"><label class="hl-add-skin"><span>Jenis</span><select id="hlAddSkin"></select></label><label class="hl-add-target"><span>Panorama tujuan</span><select id="hlAddTarget" data-pano-thumbs></select></label>'
      + '<label class="hl-add-loc" style="display:none"><span>Lokasi tujuan</span><select id="hlAddLocId"></select></label><label class="hl-add-loc" style="display:none"><span>Panorama di lokasi itu</span><select id="hlAddLocNode"></select></label>'
      + '<label><span>Judul hotspot</span><input type="text" id="hlAddTitle" maxlength="120" placeholder="mis. Menuju area parkir"></label><button type="submit" class="hl-btn is-primary" id="hlAddBtn">Tambah</button></div></form>'
      + '<form class="hl-add hl-xadd" id="hlAddV3" autocomplete="off" hidden><h4>Tambah Video 360 <small>ikon video dipasang di tengah pandangan, lalu tarik ke posisinya</small></h4><div class="hl-add-grid"><label><span>Video 360</span><select id="hlV3Video"></select></label><button type="submit" class="hl-btn is-primary">Tambah</button></div></form>'
      + '<form class="hl-add hl-xadd" id="hlAddNear" autocomplete="off" hidden><h4>Tambah lokasi terdekat <small>kartu menuju tur lokasi lain, hanya di panorama drone</small></h4><p class="hl-xnote" id="hlNearNote" hidden></p><div class="hl-add-grid hl-near-grid"><label class="hl-near-to"><span>Lokasi tujuan</span><select id="hlNearTo"></select></label><label><span>Menit</span><input type="number" id="hlNearMin" min="0" max="999" placeholder="15"></label><label><span>Jarak</span><input type="text" id="hlNearKm" maxlength="12" placeholder="2.5 km"></label><button type="submit" class="hl-btn is-primary" id="hlNearBtn">Tambah</button></div></form>'
      + '</dialog><div class="hl-filter" id="hlFilter" role="group" aria-label="Saring lapisan" hidden></div>'
      + '<div class="hl-list" id="hlList" aria-label="Hotspot di panorama ini"></div></aside></div>'
      + '<div class="hl-ask" id="hlAsk" role="alertdialog" aria-modal="true" aria-labelledby="hlAskTitle" aria-describedby="hlAskText" hidden><div class="hl-ask-box"><strong id="hlAskTitle"></strong><p id="hlAskText"></p>'
      + '<div class="hl-ask-btns"><button type="button" class="hl-btn" data-ask="cancel">Batal</button><button type="button" class="hl-btn" data-ask="drop">Buang perubahan</button><button type="button" class="hl-btn is-primary" data-ask="save">Simpan lalu pindah</button></div></div></div></div>';
    if (INLINE) { modal.classList.add('is-inline'); modal.removeAttribute('aria-modal'); modal.setAttribute('role', 'region'); modal.setAttribute('aria-label', 'Editor Panorama'); HOST.append(modal); }
    else document.body.append(modal);
    for (const id of ['hlFilter', 'hlCheck', 'hlPano', 'hlPanoPrev', 'hlPanoBtn', 'hlPanoNext', 'hlPanoImg', 'hlPanoName', 'hlPanoSub', 'hlPanoPop', 'hlPanoFind', 'hlPanoList', 'hlAsk', 'hlAskTitle', 'hlAskText', 'hlAim', 'hlAimTitle', 'hlAimSub', 'hlAimVal', 'hlTitle', 'hlSub', 'hlDirty', 'hlReset', 'hlSave', 'hlClose', 'hlWrap', 'hlFrame', 'hlLoading', 'hlList', 'hlAdd', 'hlClip', 'hlAddKinds', 'hlAirNote', 'hlAddSkin', 'hlAddTarget', 'hlAddLocId', 'hlAddLocNode', 'hlAddTitle', 'hlAddBtn', 'hlAddOpen', 'hlAddPop', 'hlAddPopX']) els[id] = modal.querySelector('#' + id);
    els.hlClip.addEventListener('click', (e) => { const b = e.target.closest('button[data-clip]'); if (!b) return; e.preventDefault(); if (b.dataset.clip === 'paste') pasteClip(); else { clip = null; clipSave(); renderClip(); } });
    window.addEventListener('storage', (e) => { if (e.key === CLIP_KEY) { clipLoad(); renderClip(); } });   // disalin di tab CMS lain
    clipLoad();
    els.hlClose.addEventListener('click', close);
    if (INLINE) els.hlClose.hidden = true;
    els.hlSave.addEventListener('click', () => save());
    els.hlCheck.addEventListener('click', () => checkCollisions());
    modal.querySelector('#hlObj3d').addEventListener('click', () => window.open('objek-3d.php?id_lokasi=' + encodeURIComponent(S.location) + '&node=' + encodeURIComponent(node), '_blank'));
    els.hlFilter.addEventListener('click', (e) => { const b = e.target.closest('button[data-filter]'); if (!b) return; layerFilter = b.dataset.filter; renderList(); });
    els.hlAim.addEventListener('click', (e) => { const b = e.target.closest('button[data-aim]'); if (b && !b.disabled) endAim(b.dataset.aim === 'use'); });
    bindPanoPicker();
    els.hlReset.addEventListener('click', revertAll);
    els.hlAdd.addEventListener('submit', (e) => { e.preventDefault(); addClosing(addHotspot); });
    els.hlAddOpen.addEventListener('click', openAddPop);
    els.hlAddPopX.addEventListener('click', closeAddPop);
    els.hlAddPop.addEventListener('click', (e) => { if (e.target === els.hlAddPop) closeAddPop(); });   // klik di luar kotak (latar) menutup
    els.hlAddTitle.addEventListener('input', () => { addTitleTouched = true; });
    els.hlAddKinds.addEventListener('click', (e) => { const b = e.target.closest('.hl-kt'); if (b && !b.disabled) setAddKind(b.dataset.kind); });
    els.hlAirNote.addEventListener('click', (e) => { const b = e.target.closest('button[data-air]'); if (!b || busy || !win) return; pushUndo(); setAirDraft(b.dataset.air === 'off' ? false : null); refreshDirty(); });
    els.hlAddKinds.addEventListener('keydown', (e) => {   // radiogroup: panah kiri/kanan berpindah jenis
      if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) return; e.preventDefault();
      const bs = [...els.hlAddKinds.querySelectorAll('.hl-kt:not(:disabled)')], i = bs.findIndex((b) => b.dataset.kind === addKind);
      const n = bs[(i + (e.key === 'ArrowLeft' || e.key === 'ArrowUp' ? -1 : 1) + bs.length) % bs.length]; if (n) { setAddKind(n.dataset.kind); n.focus(); }
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && shown()) {   // Esc menutup lapisan teratas dulu: pertanyaan, lalu daftar panorama, baru modal
        e.preventDefault();
        if (!els.hlAsk.hidden) answer('cancel'); else if (addPopOpen()) closeAddPop(); else if (aim) { if (aim.ready) endAim(false); } else if (popOpen) closePop(true); else if (!INLINE) close();
        return;
      }
      if (e.key === 'Alt' && shown()) { e.preventDefault(); try { win && win.__HSLIVE && win.__HSLIVE.altHint(true); } catch (err) { /* abaikan */ } return; }
      if (aim) return;
      if (!els.hlAsk.hidden) return;
      onEditorKeys(e);
    });
    document.addEventListener('keyup', (e) => { if (e.key !== 'Alt' || !shown()) return; e.preventDefault(); try { win && win.__HSLIVE && win.__HSLIVE.altHint(false); } catch (err) { /* abaikan */ } });
    window.addEventListener('blur', () => { try { win && win.__HSLIVE && win.__HSLIVE.altHint(false); } catch (err) { /* abaikan */ } });
    const fit = () => els.hlWrap.style.setProperty('--s', String((els.hlWrap.clientWidth || 700) / VIEW.w));
    if ('ResizeObserver' in window) new ResizeObserver(fit).observe(els.hlWrap); window.addEventListener('resize', fit); fit();
    // pilihan jenis: KINDMODE = ubin bergambar (renderKinds, tiap kali panorama dibuka); selain itu daftar skin seperti dulu
    for (const s of SK) { const o = el('option', '', skinLabel(s.skin)); o.value = s.skin; els.hlAddSkin.append(o); }
    els.hlAdd.classList.toggle('is-kinds', KINDMODE);
    if (!KINDMODE) { fillTargetOptions(els.hlAddTarget, ''); els.hlAddTarget.addEventListener('change', onAddTargetChange); if (window.enhancePanoThumbSelect) window.enhancePanoThumbSelect(els.hlAddTarget); }
    if (LOCMODE) {   // jenis "Lokasi lain": tujuan = tur lain di proyek ini, boleh langsung ke panorama tertentu (../id/#node)
      if (!KINDMODE) { const o = el('option', '', 'Lokasi lain'); o.value = S.locSkin; els.hlAddSkin.append(o); }
      for (const l of [...S.locations].sort((a, b) => a.name.localeCompare(b.name, 'id'))) { const lo = el('option', '', l.name); lo.value = l.id; els.hlAddLocId.append(lo); }
      els.hlAddSkin.addEventListener('change', syncLocMode);
      els.hlAddLocId.addEventListener('change', () => { loadLocNodes(els.hlAddLocId.value); onAddTargetChange(); });
      els.hlAddLocNode.addEventListener('change', onAddTargetChange);
      syncLocMode();
    }
    if (!SK.length && !LOCMODE) els.hlAdd.hidden = true;
    els.hlAddOpen.hidden = els.hlAdd.hidden && (!els.hlAddTabs || els.hlAddTabs.hidden);
    bindXAdd();
    for (const id of ['hlUndo', 'hlRedo', 'hlRail', 'hlRailFind', 'hlRailList', 'hlRailCount']) els[id] = document.getElementById(id);
    els.hlUndo.addEventListener('click', undo); els.hlRedo.addEventListener('click', redo);
    els.hlRailFind.addEventListener('input', renderRail);
    els.hlRailList.addEventListener('click', (e) => { const r = e.target.closest('[data-node]'); if (r && r.dataset.node !== node) goto(r.dataset.node); });
    return modal;
  }

  /* ---------- jenis "Lokasi lain" (hotspot pindah tur, skin box_ui_location_kategori) ----------
     url ../<id lokasi>/ membuka panorama awal lokasi itu; ../<id lokasi>/#<node> langsung ke panorama tertentu (index.html Pano2VR membaca #node).
     Relatif, jadi sama-sama jalan di CMS lokal, server online, dan paket DSD. Hanya untuk tur yang skin.js-nya punya skin itu (S.locSkin).
     KINDMODE: ubin "Lokasi lain"; selain itu pilihan "Lokasi lain" di daftar Jenis. Foto bulatnya diisi server (heApplyLocationThumb). */
  const isLocAdd = () => LOCMODE && (KINDMODE ? addKind === 'loc' : els.hlAddSkin.value === S.locSkin);
  const locNodes = new Map();   // id lokasi -> [{id, name}] (dimuat sekali dari hotspot-editor-save.php?nodes=)
  const locUrl = () => '../' + els.hlAddLocId.value + '/' + (els.hlAddLocNode.value ? '#' + els.hlAddLocNode.value : '');
  const addUrl = () => (isLocAdd() ? locUrl() : els.hlAddTarget.value);
  function syncLocMode() {
    const on = isLocAdd();
    els.hlAdd.querySelectorAll('.hl-add-loc').forEach((l) => { l.style.display = on ? '' : 'none'; });
    const tg = els.hlAdd.querySelector('.hl-add-target'); if (tg) tg.style.display = on ? 'none' : '';
    if (on && els.hlAddLocId.value && !locNodes.has(els.hlAddLocId.value)) loadLocNodes(els.hlAddLocId.value);
    if (!addTitleTouched) els.hlAddTitle.value = '';
    onAddTargetChange();
  }
  async function loadLocNodes(id) {
    const se = els.hlAddLocNode; se.replaceChildren(el('option', '', 'Panorama awal lokasi')); se.lastChild.value = '';
    if (!id) return;
    let list = locNodes.get(id);
    if (!list) {
      se.disabled = true;
      try { const r = await fetch(S.nodesUrl + encodeURIComponent(id), { credentials: 'same-origin' }); const j = await r.json(); list = j && j.success ? j.nodes : []; if (!j.success) toast(j.message || 'Daftar panorama gagal dimuat.', 'warn'); }
      catch (e) { list = []; toast('Daftar panorama lokasi itu gagal dimuat.', 'warn'); }
      finally { se.disabled = false; }
      locNodes.set(id, list);
      if (els.hlAddLocId.value !== id) return;   // sudah ganti lokasi selama memuat
    }
    for (const n of list) { const o = el('option', '', n.name === n.id ? n.id : n.name + ' · ' + n.id); o.value = n.id; se.append(o); }
  }

  /* list = panorama yang boleh dipilih (disaring per jenis). Tujuan sekarang di luar daftar itu tetap ditampilkan dengan namanya supaya tidak berubah diam-diam. */
  function fillTargetOptions(select, current, list = S.panoramas, noBlank = false) {
    select.replaceChildren();
    const opt = (p) => { const o = el('option', '', p.name || ('Panorama ' + p.nodeId)); o.value = '{' + p.value + '}'; o.dataset.thumb = p.thumb || ''; o.dataset.sub = p.nodeId; return o; };
    if (!noBlank && (current === '' || current === undefined)) { const o = el('option', '', '— belum ada tujuan —'); o.value = ''; select.append(o); }
    let found = current === '' || current === undefined;
    for (const p of list) { const o = opt(p); select.append(o); if (o.value === current) found = true; }
    if (!found && current) { const known = panoOf(current); const o = known ? opt(known) : el('option', '', current + ' (tidak dikenal)'); o.value = current; select.prepend(o); }
    select.value = current || (select.options[0] ? select.options[0].value : '');
  }

  /* ---------- jenis hotspot baru (ubin bergambar meniru skin di tur) ---------- */
  const IS_KR = S.frontend === 'karawang-ui';
  const ILL = IS_KR ? {   // bentuk mini prototipe Karawang (?versi=2): land = kartu berornamen + tiang + titik lantai, air = foto bulat + lencana belah ketupat di kanan, dg = kartu + rel turun + cincin
    land: '<i class="fr"><i class="ph"></i></i><i class="or is-l"></i><i class="or is-r"></i><i class="ln"></i><i class="dt"></i>',
    air: '<i class="rg"><i class="ph"></i></i><i class="dr"></i>',
    dg: '<i class="fr"><i class="ph"></i></i><i class="rl"></i><i class="cv"></i><i class="rn"></i>',
    loc: '<i class="rg"><i class="ph"></i></i>',
  } : {   // bentuk mini: land = bingkai foto + garis, air = foto bulat dalam cincin + ikon drone, dg = kartu bersiku + panah turun
    land: '<i class="fr"><i class="ph"></i></i><i class="ln"></i>',
    door: '<i class="dp"><i class="ph"></i></i>',   // tur Badung: pin berisi foto tujuan + ikon pintu (css/badung-hs-pintu.css)
    air: '<i class="rg"><i class="ph"></i></i><i class="dr"></i>',
    dg: S.frontend === 'badung-ui' ? '<i class="pn"><i class="ph"></i></i><i class="pt"></i>' : '<i class="fr"><i class="ph"></i><i class="cn"></i></i><i class="cv"></i>',   // tur Badung: pin tetesan + titik di tanah (css/badung-v2.css)
    loc: '<i class="rg"><i class="ph"></i></i>',   // pil berfoto bulat (jakarta.js › jk-lh)
  };
  function renderKinds() {
    const box = els.hlAddKinds; box.replaceChildren(); box.hidden = !KINDMODE; box.classList.toggle('is-kr', IS_KR);
    if (!KINDMODE) return;
    const kinds = kindsHere();
    if (!kinds.includes(addKind) || !kindReady(addKind)) addKind = kinds.find(kindReady) || kinds[0];
    for (const k of kinds) {
      const n = targetsFor(k).length;
      const b = el('button', 'hl-kt k-' + k); b.type = 'button'; b.dataset.kind = k; b.setAttribute('role', 'radio'); b.disabled = !kindReady(k);
      const ill = el('span', 'hl-kt-ill'); ill.innerHTML = ILL[k]; ill.setAttribute('aria-hidden', 'true');
      const tx = el('span', 'hl-kt-tx'); tx.append(el('b', '', KIND[k]), el('small', '', !n ? 'belum ada panorama ' + (k === 'air' ? 'drone' : 'darat') : b.disabled ? 'buka panorama drone dulu' : KIND_SUB[k]));
      b.title = KIND[k] + ': ' + tx.lastChild.textContent;
      b.append(ill, tx); box.append(b);
    }
    setAddKind(addKind, true);
  }
  function setAddKind(kind, force) {
    if (!force && kind === addKind) return;
    addKind = kind;
    els.hlAddKinds.querySelectorAll('.hl-kt').forEach((b) => { const on = b.dataset.kind === kind; b.setAttribute('aria-checked', String(on)); b.tabIndex = on ? 0 : -1; });
    rebuildAddTarget(); renderAirNote();
  }
  /* keterangan di bawah ubin: panorama ini (akan) ditandai drone, dan cara membatalkannya */
  function renderAirNote() {
    const box = els.hlAirNote; if (!box) return;
    const p = S.panoramas.find((x) => x.nodeId === node), draft = airDraft && airDraft.node === node ? airDraft : null; let text = '', act = null;
    if (KINDMODE && CAN_MARK && p) {
      if (draft) { text = draft.on ? 'Panorama ini ditandai sebagai panorama drone setelah Anda menekan Simpan.' : 'Tanda drone panorama ini dilepas setelah Anda menekan Simpan.'; if (!draft.on) act = ['keep', 'Tidak jadi']; }
      else if (p.airMark) { text = 'Panorama ini ditandai sebagai panorama drone dari portal.'; act = ['off', 'Lepas tanda']; }
      else if (addKind === 'dg' && !p.air) text = 'Panorama ini belum dikenali sebagai panorama drone. Begitu hotspot ini ditambah dan disimpan, panoramanya ikut ditandai drone, dan semua hotspotnya memakai tampilan drone.';
    }
    box.hidden = !text; box.replaceChildren(document.createTextNode(text)); if (!text || !act) return;
    const b = el('button', 'hl-link', act[1]); b.type = 'button'; b.dataset.air = act[0]; box.append(' ', b);
  }
  /* on = true / false: tanda baru untuk panorama ini (belum disimpan); null = kembali ke keadaan tersimpan. Tur dan daftar digambar ulang menurut golongan barunya. */
  function setAirDraft(on) {
    const p = S.panoramas.find((x) => x.nodeId === node), was = airDraft && airDraft.node === node ? airDraft.on : null;
    if (on != null && p && !!p.air === !!on) on = null;
    if (was === on) return;
    airDraft = on == null ? null : { node, on: !!on };
    const air = isAirNode(node), kinds = {};
    for (const it of items.values()) { if (it.layer) continue; if (['land', 'door', 'dg'].includes(it.kind)) it.kind = air ? 'dg' : (SKIN_DOOR && it.skin === SKIN_DOOR.skin ? 'door' : 'land'); if (it.isNew) kinds[it.id] = { kind: it.kind, inAir: air }; }
    try { win.__HSLIVE.setAir(node, on, kinds); } catch (e) { /* tur sedang dimuat */ }
    renderKinds(); renderList();
  }
  /* <select data-pano-thumbs> menyalin opsinya sekali saat dipercantik, jadi saat jenis berganti dibuat select baru (tampilan kustom lama dibuang) */
  function rebuildAddTarget() {
    const old = els.hlAddTarget, root = old.previousElementSibling;
    if (root && root.classList.contains('pts')) {
      const lid = root.querySelector('.pts-btn')?.getAttribute('aria-controls'), list = lid && document.getElementById(lid);
      if (list) { const card = list.nextElementSibling; if (card && card.classList.contains('pts-preview')) card.remove(); list.remove(); }
      root.remove();
    }
    const se = el('select'); se.id = 'hlAddTarget'; se.dataset.panoThumbs = ''; se.setAttribute('aria-label', 'Panorama tujuan');
    old.replaceWith(se); els.hlAddTarget = se;
    if (addKind === 'loc') { syncLocMode(); return; }   // tujuan dipilih di Lokasi tujuan + Panorama di lokasi itu
    if (LOCMODE) syncLocMode();   // kembali dari "Lokasi lain": pemilih lokasi disembunyikan
    const list = targetsFor(addKind);
    fillTargetOptions(se, list.length ? '{' + list[0].value + '}' : '', list, true);
    se.addEventListener('change', onAddTargetChange);
    if (window.enhancePanoThumbSelect) window.enhancePanoThumbSelect(se);
    onAddTargetChange();
  }
  function onAddTargetChange() {
    if (!addTitleTouched) els.hlAddTitle.value = isLocAdd() ? ((S.locations.find((l) => l.id === els.hlAddLocId.value) || {}).name || '') : ((panoOf(els.hlAddTarget.value)?.name) || '');
    if (!KINDMODE) return;
    const pick = isLocAdd() ? null : panoOf(els.hlAddTarget.value);   // foto di ubin = panorama tujuan yang dipilih (ubin lain: tujuan pertama jenisnya)
    els.hlAddKinds.querySelectorAll('.hl-kt').forEach((b) => { const p = b.dataset.kind === addKind ? pick : targetsFor(b.dataset.kind)[0]; b.style.setProperty('--t', p && p.thumb ? 'url("' + String(p.thumb).replace(/"/g, '%22') + '")' : 'none'); });
  }

  function setLoading(text, bad, retry) {   // retry=true: tombol "Coba lagi" (pemuatan gagal) supaya overlay tidak pernah jadi jalan buntu
    els.hlLoading.hidden = !text; els.hlLoading.classList.toggle('is-bad', !!bad); els.hlLoading.replaceChildren();
    if (!text) return;
    const box = el('div', 'hl-loading-box'); box.append(el('p', '', text));
    if (retry) { const b = el('button', 'hl-btn is-primary', 'Coba lagi'); b.type = 'button'; b.addEventListener('click', () => reload()); box.append(b); }
    els.hlLoading.append(box);
  }
  /* progres: nama tahap + detik berjalan, supaya pemuatan yang lambat terlihat bekerja (bukan macet) */
  let progLabel = '', progT0 = 0, progTimer = 0;
  function progTick() { const s = Math.round((Date.now() - progT0) / 1000); setLoading(progLabel + '…' + (s >= 3 ? ' ' + s + ' dtk' : '')); }
  function progress(label) { progLabel = label; if (!progTimer) { progT0 = Date.now(); progTimer = setInterval(progTick, 1000); } progTick(); }
  function progressEnd() { clearInterval(progTimer); progTimer = 0; }
  const frameFit = () => els.hlWrap && els.hlWrap.style.setProperty('--s', String((els.hlWrap.clientWidth || 700) / VIEW.w));

  /* ---------- tur + agen ---------- */
  /* Semua tahap dijalankan dari jendela CMS (pewaktu di sini tetap hidup walau dokumen tur diganti) dan berbatas waktu:
     tidak ada lagi await tanpa batas yang bisa membuat overlay macet diam-diam. */
  const ABORT = { aborted: true }, REPLACED = { replaced: true };
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  const timeoutError = (label, ms) => Object.assign(new Error(label + ' tidak selesai dalam ' + Math.round(ms / 1000) + ' dtk'), { timeout: true });
  function guard(promise, ms, label) {   // selain batas waktu: bila dokumen tur diganti saat menunggu (tur memuat ulang sendiri), pewaktu di dokumen lama tidak akan pernah berbunyi lagi, jadi segera dibatalkan
    let t, iv;
    return Promise.race([Promise.resolve(promise), new Promise((_, rej) => { t = setTimeout(() => rej(timeoutError(label, ms)), ms); iv = setInterval(() => { try { if (win && !win.__HSLIVE) rej(REPLACED); } catch (e) { rej(REPLACED); } }, 400); })]).finally(() => { clearTimeout(t); clearInterval(iv); });
  }
  async function soft(label, ms, fn, warn) {   // tahap yang boleh gagal: dicatat, pemuatan lanjut apa adanya
    try { return await guard(fn(), ms, label); }
    catch (e) { if (e === ABORT || e === REPLACED) throw e; console.warn('[hotspot-live]', label, e); if (warn) warn.push(label + ': ' + (e && e.message || e)); return undefined; }
  }
  async function fetchText(path, ver) { const r = await fetch(path + '?v=' + (ver || ''), { cache: 'no-store' }); if (!r.ok) throw new Error(path.split('/').pop() + ' tidak dapat dimuat.'); return r.text(); }
  const tourReady = (w) => !!(w && w.pano && w.SmartKit && w.SmartKit.scenes && w.SmartKit.scenes.cur && w.SmartKit.scenes.cur());
  function diag(w) {
    try { const intro = w.TemplateSkin || w.JakartaOnboarding; return 'panorama=' + (w.SmartKit.scenes.cur() || '-') + ', intro=' + (intro && intro.getState ? intro.getState() : '-') + ', dokumen=' + w.document.readyState; }
    catch (e) { return 'keadaan tur tidak terbaca'; }
  }
  function freshFrame() {   // iframe baru tiap pemuatan: tidak ada dokumen/pendengar sisa dari pemuatan sebelumnya
    const old = els.hlFrame, f = document.createElement('iframe');
    f.id = 'hlFrame'; f.title = old.title; f.setAttribute('allow', 'autoplay; fullscreen');
    old.replaceWith(f); els.hlFrame = f; liveWin = null; return f;
  }
  /* HUD tur (header, dock, peta, maskot, sambutan "Jelajahi dengan suara?") langsung disembunyikan begitu dokumen tur ada, tidak menunggu tur siap.
     Semuanya anak <body> di luar #container (panorama + hotspot), aturan yang sama dengan hideChrome() di agen; murni CSS, jadi logika tur
     (intro, Escape sambutan di prepare()) tetap berjalan. Dipasang ulang bila tur memuat ulang dokumennya sendiri. */
  const EARLY_CSS = 'body > :not(#container):not([id^="__hcal"]):not([id^="__hslive"]) { display: none !important; }';
  function earlyHide(c) {
    try {
      const d = c.document; if (!d || !d.head || d.getElementById('__hslive_early')) return;
      const s = d.createElement('style'); s.id = '__hslive_early'; s.textContent = EARLY_CSS; d.head.append(s);
    } catch (e) { /* dokumen belum siap / beda origin: dicoba lagi di putaran berikutnya */ }
  }
  async function loadTour(alive) {
    const sources = (async () => { if (!engineSrc) engineSrc = await fetchText('assets/js/hotspot-calibration-engine.js', S.engineVer); if (!agentSrc) agentSrc = await fetchText('assets/js/hotspot-live-agent.js', S.agentVer); })();
    sources.catch(() => {});
    try { await Promise.race([fetch(S.tourBase + 'pano.xml', { cache: 'reload' }), wait(3000)]); } catch (e) { /* tetap muat tur */ }   // shell Badung: fetch('pano.xml') bisa dilayani cache lama (tanpa Cache-Control)
    alive();
    const frame = freshFrame(); frame.src = S.tourBase + '?cms_preview=' + Date.now();
    // yang ditunggu: panorama + Smart Kit sudah ada. Event load (menunggu SEMUA gambar/font/media) tidak dijadikan syarat: sumber daya yang lambat tidak boleh menahan editor.
    const T = 60000, t0 = Date.now(); let w = null, doneAt = 0;
    while (Date.now() - t0 < T) {
      alive();
      try {
        const c = frame.contentWindow;
        if (c && c.location.href !== 'about:blank') {
          earlyHide(c);
          if (tourReady(c)) { w = c; break; }
          if (c.document.readyState === 'complete') { doneAt = doneAt || Date.now(); if (!c.pano && Date.now() - doneAt > 15000) throw Object.assign(new Error('Halaman tur terbuka tetapi panoramanya tidak muncul. Periksa alamat tur: ' + S.tourBase), { fatal: true }); }
        }
      }
      catch (e) { if (e && e.fatal) throw e; if (e && e.name === 'SecurityError') throw new Error('Tur berada di alamat lain daripada CMS, jadi tidak dapat disunting dari sini.'); }
      await wait(50);   // cepat: gaya sembunyi HUD terpasang sebelum HUD sempat terlihat
    }
    if (!w) throw timeoutError('Tur', T);
    for (let i = 0; i < 80 && w.document.readyState !== 'complete'; i++) { alive(); earlyHide(w); await wait(150); }   // beri kesempatan memuat penuh (maks. 12 dtk), tetapi bukan syarat
    await guard(sources, 15000, 'Berkas editor'); alive();
    for (const src of [engineSrc, agentSrc]) { const s = w.document.createElement('script'); s.textContent = src; w.document.head.appendChild(s); }
    if (!w.__HSCAL || !w.__HSLIVE) throw new Error('Agen editor gagal dipasang di tur.');
    return w;
  }

  /* ---------- pemilih panorama di kepala modal ----------
     Urutan = darat dulu lalu drone (bila tur punya panorama drone), masing-masing menurut urutan tur; tombol sebelumnya/berikutnya mengikuti urutan itu.
     Jumlah hotspot awal dari server (Audit), diperbarui dari tur setiap panorama selesai dimuat. */
  const HAS_AIR = S.panoramas.some((p) => p.air);
  const PANOS = HAS_AIR ? [...S.panoramas.filter((p) => !p.air), ...S.panoramas.filter((p) => p.air)] : S.panoramas.slice();
  const counts = new Map(S.panoramas.map((p) => [p.nodeId, Number.isFinite(p.count) ? p.count : null]));
  const panoById = (id) => S.panoramas.find((p) => p.nodeId === id) || { nodeId: id, name: '' };
  const panoName = (p) => p.name || ('Panorama ' + p.nodeId);
  const panoSub = (p) => { const c = counts.get(p.nodeId); return p.nodeId + (HAS_AIR ? (p.air ? ' · drone' : ' · darat') : '') + (c == null ? '' : ' · ' + c + ' hotspot'); };
  let popOpen = false, popRows = [], popActive = -1, askResolve = null, saving = false;
  function thumbInto(box, p) {
    box.replaceChildren(); box.classList.toggle('is-empty', !p.thumb);
    if (!p.thumb) return;
    const img = el('img'); img.alt = ''; img.loading = 'lazy'; img.decoding = 'async';
    img.onerror = () => { img.remove(); box.classList.add('is-empty'); };
    img.src = p.thumb; box.append(img);
  }
  function renderPanoBtn() {
    renderRail();
    const p = panoById(node), i = PANOS.findIndex((x) => x.nodeId === node), prev = PANOS[i - 1], next = PANOS[i + 1];
    if (INLINE && p) { els.hlTitle.textContent = panoName(p); els.hlSub.textContent = 'Panorama ' + (i + 1) + ' dari ' + PANOS.length + ' · ' + panoSub(p); }   // halaman: judul = panorama yang sedang disunting (daftar panorama di kiri)
    thumbInto(els.hlPanoImg, p); els.hlPanoName.textContent = panoName(p); els.hlPanoSub.textContent = panoSub(p);
    els.hlPanoBtn.title = 'Ganti panorama (' + (i + 1) + ' dari ' + PANOS.length + ')';
    els.hlPanoPrev.disabled = !prev; els.hlPanoPrev.setAttribute('aria-label', prev ? 'Panorama sebelumnya: ' + panoName(prev) : 'Sudah panorama pertama'); els.hlPanoPrev.title = els.hlPanoPrev.getAttribute('aria-label');
    els.hlPanoNext.disabled = !next; els.hlPanoNext.setAttribute('aria-label', next ? 'Panorama berikutnya: ' + panoName(next) : 'Sudah panorama terakhir'); els.hlPanoNext.title = els.hlPanoNext.getAttribute('aria-label');
  }
  /* kelompok daftar panorama: yang punya Video 360 dikumpulkan di atas, sisanya darat / drone */
  function v3Count(nid) {
    try { if (!V3) return 0; } catch (e) { return 0; }   // dipanggil sebelum blok Video 360 terbaca
    let n = v3Spots().filter((sp) => sp && String(sp.node) === String(nid)).length;
    if (String(nid) === String(node)) for (const it of items.values()) if (it.kind === 'v360') { if (it.isNew && !it.deleted) n++; else if (!it.isNew && it.deleted) n--; }
    return Math.max(0, n);
  }
  function panoGroups() {
    const v = PANOS.filter((p) => v3Count(p.nodeId) > 0), rest = v.length ? PANOS.filter((p) => !v3Count(p.nodeId)) : PANOS;
    const g = HAS_AIR ? [['Darat', rest.filter((p) => !p.air)], ['Drone', rest.filter((p) => p.air)]] : [[v.length ? 'Lainnya' : '', rest]];
    return v.length ? [['Video 360', v], ...g] : g;
  }
  const panoHay = (p) => (panoName(p) + ' ' + p.nodeId + (p.air ? ' drone udara' : ' darat') + (v3Count(p.nodeId) ? ' video 360' : '')).toLowerCase();
  /* daftar panorama yang selalu tampil (kolom kiri; di layar sempit jadi baris geser di atas pratinjau) */
  function renderRail() {
    if (!els.hlRailList) return;
    const q = (els.hlRailFind.value || '').trim().toLowerCase();
    els.hlRailList.replaceChildren(); els.hlRailCount.textContent = String(PANOS.length);
    const groups = panoGroups();
    let any = false, cur = null;
    for (const [title, list] of groups) {
      const hit = list.filter((p) => !q || panoHay(p).includes(q));
      if (!hit.length) continue; any = true;
      if (title) els.hlRailList.append(el('div', 'hl-rail-group', title + ' · ' + hit.length));
      for (const p of hit) {
        const b = el('button', 'hl-rail-item' + (p.nodeId === node ? ' is-on' : '') + (counts.get(p.nodeId) === 0 ? ' is-zero' : '')); b.type = 'button'; b.dataset.node = p.nodeId; b.title = panoName(p) + ' (' + p.nodeId + ')';
        if (p.nodeId === node) { b.setAttribute('aria-current', 'true'); cur = b; }
        const img = el('span', 'hl-rail-img'); thumbInto(img, p);
        const tx = el('span', 'hl-rail-text'); tx.append(el('strong', '', panoName(p)), el('small', '', p.nodeId + (counts.get(p.nodeId) != null ? ' · ' + counts.get(p.nodeId) + ' item' : '') + (v3Count(p.nodeId) ? ' · ' + v3Count(p.nodeId) + ' video' : '')));
        b.append(img, tx); els.hlRailList.append(b);
      }
    }
    if (!any) els.hlRailList.append(el('p', 'hl-rail-none', 'Tidak ada yang cocok.'));
    if (cur && !q) { const L = els.hlRailList, top = cur.offsetTop - L.offsetTop; if (top < L.scrollTop || top + cur.offsetHeight > L.scrollTop + L.clientHeight) L.scrollTop = Math.max(0, top - 40); if (L.scrollWidth > L.clientWidth + 1) L.scrollLeft = Math.max(0, cur.offsetLeft - L.offsetLeft - 40); }
  }
  function renderPanoList() {
    const q = els.hlPanoFind.value.trim().toLowerCase();
    els.hlPanoList.replaceChildren(); popRows = [];
    const groups = panoGroups();
    for (const [title, list] of groups) {
      const hit = list.filter((p) => !q || panoHay(p).includes(q));   // "drone" menemukan panorama drone walau namanya default1
      if (!hit.length) continue;
      if (title) { const g = el('div', 'hl-pano-group', title + ' · ' + hit.length); g.setAttribute('role', 'presentation'); els.hlPanoList.append(g); }
      for (const p of hit) {
        const row = el('div', 'hl-pano-opt'); row.id = 'hlPanoOpt' + popRows.length; row.dataset.node = p.nodeId;
        row.setAttribute('role', 'option'); row.setAttribute('aria-selected', String(p.nodeId === node));
        if (counts.get(p.nodeId) === 0) row.classList.add('is-zero');
        const img = el('span', 'hl-pano-img'); thumbInto(img, p);
        const text = el('span', 'hl-pano-text'); text.append(el('strong', '', panoName(p)), el('small', '', panoSub(p)));
        row.append(img, text);
        if (p.nodeId === node) row.append(el('span', 'hl-pano-now', 'Sedang disunting'));
        els.hlPanoList.append(row); popRows.push(row);
      }
    }
    if (!popRows.length) els.hlPanoList.append(el('p', 'hl-pano-none', 'Tidak ada panorama yang cocok dengan "' + els.hlPanoFind.value.trim() + '".'));
    setPopActive(q ? 0 : Math.max(0, popRows.findIndex((r) => r.dataset.node === node)), true);
  }
  function setPopActive(i, scroll) {
    popRows.forEach((r, k) => r.classList.toggle('is-active', k === i)); popActive = popRows[i] ? i : -1;
    if (popActive < 0) { els.hlPanoFind.removeAttribute('aria-activedescendant'); return; }
    els.hlPanoFind.setAttribute('aria-activedescendant', popRows[i].id);
    if (scroll) popRows[i].scrollIntoView({ block: 'nearest' });
  }
  function openPop() {
    if (popOpen) return; popOpen = true;
    els.hlPanoPop.hidden = false; els.hlPanoBtn.setAttribute('aria-expanded', 'true');
    els.hlPanoFind.value = ''; renderPanoList(); els.hlPanoFind.focus();
  }
  function closePop(focusBtn) {
    if (!popOpen) return; popOpen = false;
    els.hlPanoPop.hidden = true; els.hlPanoBtn.setAttribute('aria-expanded', 'false');
    if (focusBtn) els.hlPanoBtn.focus();
  }
  function bindPanoPicker() {
    els.hlPanoBtn.addEventListener('click', () => (popOpen ? closePop() : openPop()));
    els.hlPanoBtn.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown') { e.preventDefault(); openPop(); } });
    els.hlPanoFind.addEventListener('input', renderPanoList);
    els.hlPanoFind.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (popRows.length) setPopActive(Math.max(0, Math.min(popRows.length - 1, popActive + (e.key === 'ArrowDown' ? 1 : -1))), true); }
      else if (e.key === 'Enter') { e.preventDefault(); const r = popRows[popActive]; if (r) { closePop(true); goto(r.dataset.node); } }
      else if (e.key === 'Tab') closePop();
    });
    els.hlPanoList.addEventListener('mousemove', (e) => { const r = e.target.closest('.hl-pano-opt'); if (r) setPopActive(popRows.indexOf(r), false); });
    els.hlPanoList.addEventListener('click', (e) => { const r = e.target.closest('.hl-pano-opt'); if (r) { closePop(true); goto(r.dataset.node); } });
    els.hlPanoList.addEventListener('mousedown', (e) => e.preventDefault());   // fokus tetap di kolom cari
    document.addEventListener('pointerdown', (e) => { if (popOpen && !els.hlPano.contains(e.target)) closePop(); }, true);
    const step = (d) => { const i = PANOS.findIndex((x) => x.nodeId === node), p = PANOS[i + d]; if (p) goto(p.nodeId); };
    els.hlPanoPrev.addEventListener('click', () => step(-1));
    els.hlPanoNext.addEventListener('click', () => step(1));
    els.hlAsk.addEventListener('click', (e) => { const b = e.target.closest('[data-ask]'); if (b) answer(b.dataset.ask); });
    els.hlAsk.addEventListener('keydown', (e) => {   // fokus tetap di dalam pertanyaan
      if (e.key !== 'Tab') return;
      const bs = [...els.hlAsk.querySelectorAll('button')], i = bs.indexOf(document.activeElement);
      e.preventDefault(); bs[(i + (e.shiftKey ? -1 : 1) + bs.length) % bs.length].focus();
    });
  }
  function ask(title, text) {
    els.hlAskTitle.textContent = title; els.hlAskText.textContent = text; els.hlAsk.hidden = false;
    els.hlAsk.querySelector('[data-ask="save"]').focus();
    return new Promise((resolve) => { askResolve = resolve; });
  }
  function answer(v) { if (!askResolve) return; const r = askResolve; askResolve = null; els.hlAsk.hidden = true; r(v); }

  function setNode(nodeId) {
    node = nodeId; closePop(); try { v3Last = -1; } catch (e) { /* belum terbaca */ }
    renderPanoBtn();
    if (INLINE) { try { const u = new URL(location.href); u.searchParams.set('node', nodeId); history.replaceState(null, '', u); } catch (e) { /* alamat opsional */ } }   // muat ulang halaman = panorama yang sama
    addKind = ''; renderKinds();   // jenis yang tersedia bergantung pada panorama ini (darat: Hotspot darat + Drone, drone: Drone ke darat + Drone); bawaan = jenis pertama
  }
  /* Pindah panorama di dalam modal. Tanpa perubahan: tur yang sedang terbuka dipakai lagi (agen membuka panorama lain, ±1-3 dtk).
     Dengan perubahan: Simpan lalu pindah (simpan, lalu tur dimuat ulang di panorama tujuan) atau Buang (tur dimuat ulang penuh supaya posisi
     yang sudah digeser di pemutar tidak ikut terbawa). */
  async function goto(nodeId) {
    if (!nodeId || nodeId === node || saving || !S.panoramas.some((p) => p.nodeId === nodeId)) return;
    const n = dirtyCount();
    if (n > 0) {
      const a = await ask(n + ' perubahan di ' + panoName(panoById(node)) + ' belum disimpan',
        'Simpan dulu sebelum pindah ke ' + panoName(panoById(nodeId)) + '? Bila dibuang, hotspot di panorama ini kembali seperti di pano.xml.');
      if (a === 'save') { await save(nodeId); return; }
      if (a !== 'drop') return;
      setNode(nodeId); await reload(); return;
    }
    setNode(nodeId); await reload({ reuse: true });
  }

  async function open(nodeId) {
    ensureModal();
    if (!INLINE) { els.hlTitle.textContent = 'Edit hotspot'; els.hlSub.textContent = (S.locationName || S.location) + ' · ' + S.panoramas.length + ' panorama'; }   // halaman: judul = nama panorama (renderPanoBtn)
    setNode(nodeId);
    modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false'); if (!INLINE) document.body.classList.add('hl-open'); frameFit();
    await reload();
  }

  /* ukuran tersimpan (atribut cmssize) tidak dibaca pemutar, jadi dibaca langsung dari pano.xml tur; tanpa cmssize = 100% */
  /* Asal penitikan satu <hotspot>, aturan sama dengan hlHotspotOrigin (includes/hotspot-load.php): 'ai' bila urutan atribut baku generator AI
     (skinid id title url pan tilt) atau pan DAN tilt bilangan bulat; selain itu 'p2vr' (export Pano2VR: urutan atribut acak, sudut desimal). */
  const AI_ATTR_ORDER = 'skinid,id,title,url,pan,tilt', WHOLE_DEG = /^-?\d+(?:\.0+)?$/;
  function originOf(h) {
    if ([...h.attributes].slice(0, 6).map((a) => a.name.toLowerCase()).join(',') === AI_ATTR_ORDER) return 'ai';
    return h.hasAttribute('pan') && h.hasAttribute('tilt') && WHOLE_DEG.test(h.getAttribute('pan').trim()) && WHOLE_DEG.test(h.getAttribute('tilt').trim()) ? 'ai' : 'p2vr';
  }
  /* pano.xml terbaru: ukuran (cmssize) dan asal penitikan tiap hotspot panorama ini */
  async function readPanoInfo(nodeId) {
    const r = await fetch(S.tourBase + 'pano.xml?v=' + Date.now(), { cache: 'no-store' });
    if (!r.ok) throw new Error('pano.xml tidak dapat dibaca');
    const doc = new DOMParser().parseFromString(await r.text(), 'application/xml'), sizes = {}, origin = {};
    const pano = [...doc.getElementsByTagName('panorama')].find((p) => p.getAttribute('id') === nodeId);
    if (pano) for (const h of pano.getElementsByTagName('hotspot')) {
      const id = h.getAttribute('id'), v = Number(h.getAttribute('cmssize'));
      if (v >= SIZE_MIN && v <= SIZE_MAX) sizes[id] = v;
      origin[id] = originOf(h);
    }
    return { sizes, origin };
  }

  async function pipeline(alive, warn, reuse) {
    let w = reuse;   // reuse = jendela tur yang sudah siap (pindah panorama): lewati muat tur + persiapan
    if (w) win = w;
    else {
      win = null; progress('Memuat tur');
      w = await loadTour(alive); alive(); win = w;
      progress('Menyiapkan tampilan tur');
      await soft('Menyiapkan tampilan tur', 40000, () => w.__HSCAL.prepare(), warn); alive();   // lambat/gagal: lanjut dengan keadaan tur sekarang
    }
    // kunci editor: klik = pilih, tarik = geser, pindah panorama lewat jalan lain dikembalikan. Tanpa ini tur berlaku seperti virtual tour biasa.
    w.__HSLIVE.start({ select: onAgentSelect, move: onAgentMove, drop: onAgentDrop, sceneLost: onSceneLost, follow: onAgentFollow });
    if (w.__HSLIVE.isStarted && !w.__HSLIVE.isStarted()) throw new Error('Kunci editor gagal dipasang di tur.');
    liveWin = w;
    try { w.addEventListener('keydown', onEditorKeys, true); } catch (e) { /* Ctrl+C/V/Delete di dalam tur opsional */ }   // fokus di tur (setelah klik hotspot): tombol pintas tetap jalan
    progress('Membuka panorama');
    let list;
    try { list = await guard(w.__HSLIVE.openScene(node), 25000, 'Membuka panorama'); }
    catch (e) {
      if (!e || !e.timeout || w.SmartKit.scenes.cur() !== node) throw e;   // lambat tetapi tur memang sudah di panorama ini: ambil daftar apa adanya
      console.warn('[hotspot-live]', e); warn.push(e.message); list = w.__HSLIVE.list();
    }
    alive();
    const info = (await soft('Membaca ukuran hotspot', 10000, () => readPanoInfo(node), warn)) || {}; alive();
    const sizes = info.sizes || {}, origins = info.origin || {};
    for (const h of list) {
      const size = sizes[h.id] || 100;   // base = jarak 3D pada 100%; 0 = bukan hotspot 3D (ukurannya diatur skin, tidak bisa diubah di sini)
      items.set(h.id, { id: h.id, kind: h.kind, skin: h.skin, layer: !!h.layer, rawId: h.rawId || '', slug: h.slug || '', origin: h.layer ? '' : (origins[h.id] || ''), isNew: false, deleted: false, base: h.d3 > 0 ? (hs3dBase(w) || h.d3 * size / 100) : 0, orig: { title: h.title, url: h.url, pan: h.pan, tilt: h.tilt, size, target: h.target || '' }, cur: { title: h.title, url: h.url, pan: h.pan, tilt: h.tilt, size, target: h.target || '' } });
      order.push(h.id);
    }
    layersLoad();   // Video 360 + data lokasi terdekat (menit/jarak) panorama ini
    for (const it of items.values()) {
      if (!(it.base > 0)) continue;
      const want = distFor(it, it.cur.size), d = w.__HSLIVE.distOf(it.id);
      if (!(d > 0) || Math.abs(d - want) > want * 0.005) w.__HSLIVE.setDist(it.id, want);
    }
    if (order.length) { progress('Mengarahkan kamera'); await soft('Mengarahkan kamera', 4000, () => w.__HSLIVE.focus(order[0])); alive(); }   // kamera ke hotspot pertama; gagal = tidak masalah
  }

  async function reload(opts = {}) {
    // pakai ulang hanya tur yang persiapannya selesai dan agennya sudah menyala. Tur yang masih "Menyiapkan tampilan tur" belum terkunci:
    // dipakai ulang, klik hotspot memindahkan panorama seperti tur biasa (laporan 10 Des 2026).
    const reuse = opts.reuse && win && win === liveWin && win.__HSLIVE ? win : null;
    if (aim) { cancelAnimationFrame(aimRaf); aim = null; modal.classList.remove('is-aiming'); els.hlAim.hidden = true; }   // tur dimuat ulang: mode atur arah selesai
    if (airDraft && win) try { win.__HSLIVE.setAir(airDraft.node, null, {}); } catch (e) { /* tur diganti */ }   // tanda drone yang dibuang: tur yang dipakai ulang kembali seperti tersimpan
    histReset(); airDraft = null; renderKinds();
    const mine = ++seq; items = new Map(); order = []; selected = null; win = null; refreshDirty(); els.hlAddTitle.value = ''; addTitleTouched = false; onAddTargetChange();
    const alive = () => { if (mine !== seq) throw ABORT; if (win && !win.__HSLIVE) throw REPLACED; };   // dokumen tur diganti (tur memuat ulang sendiri) = agen hilang
    const warn = [];
    setBusy(true); progress('Memuat tur'); renderList();
    try {
      for (let attempt = 0; ; attempt++) {
        try { items = new Map(); order = []; await pipeline(alive, warn, attempt === 0 ? reuse : null); break; }
        catch (e) { if (e === REPLACED && attempt < 2) { warn.length = 0; progress('Tur memuat ulang sendiri, memuat lagi'); continue; } throw e; }
      }
      progressEnd(); setLoading(''); renderList(); refreshDirty(); syncXAdd();
      counts.set(node, order.length); renderPanoBtn();
      if (warn.length) toast('Tur siap, tetapi ada tahap yang lambat: ' + warn.join('; '), 'info');
    } catch (e) {
      if (e === ABORT || mine !== seq) return;   // sudah diganti pemuatan yang lebih baru (mis. pindah panorama lagi): biarkan yang baru
      progressEnd();
      console.error('[hotspot-live]', e);
      const msg = (e === REPLACED ? 'Tur terus memuat ulang sendiri' : (e && e.message) || String(e)) + (win ? ' (' + diag(win) + ')' : '');
      setLoading('Gagal memuat tur: ' + msg, true, true); toast('Gagal memuat editor: ' + msg, 'error');
    }
    finally { if (mine === seq) setBusy(false); }
  }

  /* ---------- daftar hotspot ---------- */
  const changed = (it) => it.isNew || it.deleted || it.cur.title !== it.orig.title || it.cur.url !== it.orig.url || Math.abs(it.cur.pan - it.orig.pan) > 0.0005 || Math.abs(it.cur.tilt - it.orig.tilt) > 0.0005 || it.cur.size !== it.orig.size || (it.cur.target || '') !== (it.orig.target || '') || String(it.cur.video || '') !== String(it.orig.video || '') || String(it.cur.min ?? '') !== String(it.orig.min ?? '') || String(it.cur.km ?? '') !== String(it.orig.km ?? '') || String(it.cur.len ?? '') !== String(it.orig.len ?? '');
  const statusOf = (it) => (it.deleted ? ['Dihapus', 'is-del'] : it.isNew ? ['Baru', 'is-new'] : changed(it) ? ['Diubah', 'is-mod'] : ['', '']);
  function posText(it) { return 'pan ' + num(it.cur.pan) + '° · tilt ' + num(it.cur.tilt) + '°'; }

  /* kartu lapisan (Objek Info / lokasi terdekat): di sini hanya posisinya; isi + tambah/hapus tetap di tab asalnya */
  function makeLayerCard(it) {
    const a = el('article', 'hl-item is-layer' + (it.deleted ? ' is-deleted' : '') + (selected === it.id ? ' is-selected' : '')); a.dataset.id = it.id;
    const head = el('header'); head.append(el('span', 'hl-kind k-' + it.kind, KIND[it.kind]));
    const [flagText, flagCls] = statusOf(it); const flag = el('span', 'hl-flag ' + flagCls, flagText); flag.hidden = !flagText; head.append(flag);
    const focusBtn = el('button', 'hl-link', 'Fokus'); focusBtn.type = 'button'; focusBtn.dataset.act = 'focus'; focusBtn.disabled = it.deleted;
    head.append(focusBtn);
    if (!it.isNew) { const back = el('button', 'hl-link', 'Posisi awal'); back.type = 'button'; back.dataset.act = 'layer0'; back.title = 'Kembalikan ke posisi tersimpan'; back.disabled = it.deleted; head.append(back); }
    if (it.kind !== 'oi') { const del = el('button', 'hl-link hl-del', it.deleted ? 'Batal hapus' : 'Hapus'); del.type = 'button'; del.dataset.act = 'delete'; head.append(del); }
    a.append(head);
    if (it.kind === 'v360') {
      const row = el('div', 'hl-v3row'); const im = el('img'); im.alt = ''; im.loading = 'lazy'; im.src = v3Thumb(it.cur.video); im.addEventListener('error', () => im.classList.add('no-img'));
      const lab = el('label', 'hl-lfield'); lab.append(el('span', '', 'Video'));
      const se = el('select'); se.dataset.lfield = 'video'; se.disabled = it.deleted;
      for (const v of (V3 ? V3.videos : [])) { const o = el('option', '', v.title + (v.ready ? '' : ' (belum siap)')); o.value = v.id; se.append(o); }
      se.value = it.cur.video; lab.append(se); row.append(im, lab); a.append(row);
    } else a.append(el('strong', 'hl-layer-title', it.cur.title || it.rawId));
    if (it.kind === 'near') {
      const row = el('div', 'hl-near-row');
      for (const [f, label, type, ph] of [['min', 'Menit', 'number', '15'], ['km', 'Jarak', 'text', '2.5 km'], ['len', 'Garis (px)', 'number', 'otomatis']]) {   // Garis = panjang garis ke bawah kartu; kosong = otomatis (skin tur)
        const lab = el('label', 'hl-lfield'); lab.append(el('span', '', label)); const inp = el('input'); inp.type = type; inp.dataset.lfield = f; inp.placeholder = ph; inp.disabled = it.deleted;
        if (f === 'len') { inp.min = '0'; inp.max = '400'; inp.step = '2'; lab.title = 'Panjang garis dari kartu ke titik (piksel). Kosongkan untuk panjang otomatis.'; } else if (type === 'number') { inp.min = '0'; inp.max = '999'; } else inp.maxLength = 12;
        inp.value = it.cur[f] == null ? '' : String(it.cur[f]); lab.append(inp); row.append(lab);
      }
      a.append(row);
    }
    if (it.kind === 'v360') a.append(sizeRow(it));
    const meta = el('div', 'hl-meta'); meta.append(el('small', 'hl-pos', posText(it)));
    const go = it.kind === 'oi' ? ['?tab=object', 'Isi di Object Informasi ↗'] : it.kind === 'v360' ? ['?tab=video360', 'Kelola video di Video 360 ↗'] : ['?tab=panorama&view=url', 'Judul & URL di sub-tab URL Lokasi'];
    const link = el('a', 'hl-layer-link', go[1]);
    link.href = go[0] + '&lokasi=' + encodeURIComponent(S.location); if (it.kind !== 'near') { link.target = '_blank'; link.rel = 'noopener'; }
    meta.append(link); a.append(meta);
    return a;
  }
  function makeCard(it) {
    if (it.layer) return makeLayerCard(it);
    const a = el('article', 'hl-item' + (it.deleted ? ' is-deleted' : '') + (selected === it.id ? ' is-selected' : '')); a.dataset.id = it.id;
    const head = el('header'); head.append(el('span', 'hl-kind k-' + it.kind, KIND[it.kind] || skinLabel(it.skin)));
    const [flagText, flagCls] = statusOf(it); const flag = el('span', 'hl-flag ' + flagCls, flagText); flag.hidden = !flagText; head.append(flag);
    const copyBtn = el('button', 'hl-link', 'Salin'); copyBtn.type = 'button'; copyBtn.dataset.act = 'copy'; copyBtn.disabled = it.deleted; copyBtn.title = 'Salin hotspot ini untuk ditempel di panorama lain (Ctrl+C)';
    const focusBtn = el('button', 'hl-link', 'Fokus'); focusBtn.type = 'button'; focusBtn.dataset.act = 'focus'; focusBtn.disabled = it.deleted;
    const delBtn = el('button', 'hl-link is-danger', it.deleted ? 'Batal hapus' : 'Hapus'); delBtn.type = 'button'; delBtn.dataset.act = 'delete'; delBtn.title = it.deleted ? 'Kembalikan hotspot ini' : 'Hapus hotspot ini (atau pilih hotspotnya lalu tekan Delete)';
    head.append(copyBtn, focusBtn, delBtn); a.append(head);
    const meta = el('div', 'hl-meta');   // baris keterangan: asal penitikan menurut pano.xml tersimpan (kotak penuh = AI, berongga = Pano2VR; sama dengan daftar Audit) + posisi
    if (it.origin) {
      const o = el('span', 'hl-origin is-' + it.origin); o.title = it.origin === 'ai' ? 'Penitikan AI: ditempatkan generator AI / skrip' : 'Penitikan Pano2VR: bawaan export Pano2VR';
      o.append(el('i'), it.origin === 'ai' ? 'Penitikan AI' : 'Penitikan Pano2VR'); meta.append(o);
    }
    meta.append(el('small', 'hl-pos', posText(it))); a.append(meta);
    const fields = el('div', 'hl-fields');   // judul dan tujuan berdampingan supaya satu kartu pendek
    const lt = el('label'); lt.title = 'Judul hotspot'; const ti = el('input'); ti.type = 'text'; ti.maxLength = 120; ti.value = it.cur.title; ti.dataset.field = 'title'; ti.placeholder = 'Judul hotspot'; ti.setAttribute('aria-label', 'Judul hotspot'); ti.disabled = it.deleted; lt.append(ti);
    const lu = el('label'); lu.title = 'Panorama tujuan';
    if (it.cur.url === '' || it.cur.url.startsWith('{')) { const se = el('select'); se.dataset.field = 'url'; se.dataset.panoThumbs = ''; se.setAttribute('aria-label', 'Panorama tujuan'); se.disabled = it.deleted; fillTargetOptions(se, it.cur.url, targetsForItem(it)); lu.append(se); }
    else { const ui = el('input'); ui.type = 'text'; ui.value = it.cur.url; ui.dataset.field = 'url'; ui.placeholder = 'https://… atau ../id-lokasi/#node'; ui.setAttribute('aria-label', 'URL tujuan'); ui.disabled = it.deleted; lu.append(ui); }
    fields.append(lt, lu); a.append(fields);
    a.append(sizeRow(it));
    const vr = viewRow(it); if (vr) a.append(vr);
    return a;
  }
  /* Arah tiba = atribut target hotspot ("pan/tilt/fov"): arah pandang pengunjung saat tiba di panorama tujuan lewat hotspot ini.
     Kosong = arah bawaan panorama tujuan. Hanya untuk hotspot ke panorama di tur ini (bukan lokasi lain / tautan). */
  const parseTarget = (t) => { const m = /^\s*(-?[\d.]+)\/(-?[\d.]+)\/([\d.]+)\s*$/.exec(String(t || '')); return m ? { pan: Number(m[1]), tilt: Number(m[2]), fov: Number(m[3]) } : null; };
  const deg = (n) => (Math.round(Number(n) * 10) / 10).toLocaleString('id-ID') + '°';
  const normPan = (p) => { let x = Number(p) % 360; if (x > 180) x -= 360; else if (x <= -180) x += 360; return x; };
  const fmtTarget = (v) => [normPan(v.pan), v.tilt, v.fov].map((x) => Number(x).toFixed(2)).join('/');
  function viewText(t) { if (!t) return 'Bawaan panorama tujuan'; const v = parseTarget(t); return v ? 'pan ' + deg(normPan(v.pan)) + ' · tilt ' + deg(v.tilt) + ' · FOV ' + deg(v.fov) : t; }
  function viewRow(it) {
    const p = panoOf(it.cur.url); if (!p) return null;
    const row = el('div', 'hl-view'); row.append(el('span', 'hl-size-lab', 'Arah tiba'));
    const val = el('small', 'hl-view-val' + (it.cur.target ? '' : ' is-default'), viewText(it.cur.target)); val.title = 'Arah pandang saat tiba di ' + panoName(p) + ' lewat hotspot ini'; row.append(val);
    const b = el('button', 'hl-link', 'Atur arah'); b.type = 'button'; b.dataset.act = 'aim'; b.disabled = it.deleted; b.title = 'Buka ' + panoName(p) + ' seperti pengunjung tiba lewat hotspot ini, lalu geser/zoom ke arah yang diinginkan';
    const r = el('button', 'hl-link', 'Bawaan'); r.type = 'button'; r.dataset.act = 'aim0'; r.hidden = !it.cur.target; r.disabled = it.deleted; r.title = 'Pakai arah bawaan panorama tujuan';
    row.append(b, r); return row;
  }
  function refreshViewRow(it) {
    const c = cardOf(it.id); if (!c) return;
    const old = c.querySelector('.hl-view'), nr = viewRow(it);
    if (old) { if (nr) old.replaceWith(nr); else old.remove(); } else if (nr) c.append(nr);
  }
  function setUrl(it, url) {   // arah tiba milik panorama tujuan lama tidak berlaku di tujuan baru: kembali ke bawaan (atau arah asli bila tujuannya kembali)
    if (url === it.cur.url) return;
    it.cur.url = url; it.cur.target = url === it.orig.url ? (it.orig.target || '') : '';
    refreshViewRow(it);
  }
  /* Ukuran (persen): penggeser + kotak angka, ikut tampil langsung di tur. 100% = ukuran hasil export Pano2VR. */
  function sizeRow(it) {
    const row = el('div', 'hl-size');
    row.append(el('span', 'hl-size-lab', 'Ukuran'));
    if (!(it.base > 0) && it.kind !== 'v360') { row.classList.add('is-off'); row.append(el('small', '', 'diatur skin (bukan hotspot 3D)')); return row; }
    const rg = el('input'); rg.type = 'range'; rg.min = SIZE_MIN; rg.max = SIZE_MAX; rg.step = SIZE_STEP; rg.value = it.cur.size; rg.dataset.field = 'size'; rg.disabled = it.deleted; rg.setAttribute('aria-label', 'Ukuran hotspot (persen)');
    const box = el('label', 'hl-size-num'); const nm = el('input'); nm.type = 'number'; nm.min = SIZE_MIN; nm.max = SIZE_MAX; nm.step = 1; nm.value = it.cur.size; nm.dataset.field = 'size'; nm.disabled = it.deleted; nm.setAttribute('aria-label', 'Ukuran hotspot dalam persen'); box.append(nm, el('i', '', '%'));
    const reset = el('button', 'hl-link', '100%'); reset.type = 'button'; reset.dataset.act = 'size100'; reset.title = it.kind === 'v360' ? 'Kembalikan ke ukuran bawaan' : 'Kembalikan ke ukuran asli (hasil export Pano2VR)'; reset.hidden = it.cur.size === 100; reset.disabled = it.deleted;
    const step = (d, label) => { const b = el('button', 'hl-size-step', d < 0 ? '−' : '+'); b.type = 'button'; b.dataset.act = d < 0 ? 'sizeDn' : 'sizeUp'; b.disabled = it.deleted || (d < 0 ? it.cur.size <= SIZE_MIN : it.cur.size >= SIZE_MAX); b.title = label; b.setAttribute('aria-label', label); return b; };
    const top = el('div', 'hl-size-top'); top.append(row.firstChild, box, reset);
    const track = el('div', 'hl-size-track'); track.append(step(-1, 'Perkecil 10%'), rg, step(1, 'Perbesar 10%'));
    row.append(top, track); return row;
  }
  function setSize(it, value, from) {   // from = kolom yang sedang diketik (nilainya tidak ditimpa supaya kursor tidak melompat)
    it.cur.size = clampSize(value);
    try { if (it.kind === 'v360') win.__HSLIVE.v360Size(it.rawId, it.cur.size / 100); else if (it.base > 0) win.__HSLIVE.setDist(it.id, distFor(it, it.cur.size)); } catch (err) { /* tur sedang dimuat */ }
    const c = cardOf(it.id);
    if (c) {
      c.querySelectorAll('.hl-size [data-field="size"]').forEach((f) => { if (f !== from) f.value = it.cur.size; });
      const b = c.querySelector('[data-act="size100"]'); if (b) b.hidden = it.cur.size === 100;
      const dn = c.querySelector('[data-act="sizeDn"]'), up = c.querySelector('[data-act="sizeUp"]'); if (dn) dn.disabled = it.deleted || it.cur.size <= SIZE_MIN; if (up) up.disabled = it.deleted || it.cur.size >= SIZE_MAX;
    }
    patchCard(it); refreshDirty();
  }
  function renderFilter() {
    const box = els.hlFilter; if (!box) return;
    const n = { all: order.length, hs: 0, oi: 0, near: 0, v360: 0 };
    for (const id of order) n[filterOf(items.get(id))]++;
    box.replaceChildren();
    box.hidden = !(n.oi || n.near || n.v360);   // hanya hotspot: saringan tidak perlu
    if (box.hidden) { layerFilter = 'all'; return; }
    if (layerFilter !== 'all' && !n[layerFilter]) layerFilter = 'all';
    for (const [k, label] of LAYER_FILTERS) {
      if (k !== 'all' && !n[k]) continue;
      const b = el('button', 'hl-filter-btn' + (k === layerFilter ? ' is-on' : '')); b.type = 'button'; b.dataset.filter = k; b.setAttribute('aria-pressed', String(k === layerFilter));
      b.append(label + ' ', el('b', '', String(n[k]))); box.append(b);
    }
  }
  function renderList() {
    els.hlList.replaceChildren();
    renderFilter();
    if (!order.length) { els.hlList.append(el('p', 'hl-empty', els.hlLoading && !els.hlLoading.hidden ? '' : 'Panorama ini belum punya hotspot, Video 360, atau lokasi terdekat. Tambahkan lewat formulir di atas.')); return; }
    for (const id of order) { if (layerFilter !== 'all' && filterOf(items.get(id)) !== layerFilter) continue; const card = makeCard(items.get(id)); els.hlList.append(card); const se = card.querySelector('select[data-field="url"]'); if (se && window.enhancePanoThumbSelect) window.enhancePanoThumbSelect(se); }
  }
  const cardOf = (id) => els.hlList && els.hlList.querySelector('.hl-item[data-id="' + CSS.escape(id) + '"]');
  function patchCard(it) {   // perbarui penanda status + teks posisi tanpa membangun ulang (supaya kolom isian tidak kehilangan fokus)
    const c = cardOf(it.id); if (!c) return;
    const [t, cls] = statusOf(it); const f = c.querySelector('.hl-flag'); f.textContent = t; f.hidden = !t; f.className = 'hl-flag ' + cls;
    c.querySelector('.hl-pos').textContent = posText(it);
  }
  function highlight(id) {
    selected = id;
    els.hlList.querySelectorAll('.hl-item').forEach((c) => c.classList.toggle('is-selected', c.dataset.id === id));
    const c = id && cardOf(id);
    if (c) {   // gulir di dalam daftar saja (bukan halaman): di Panorama Editor daftar bisa berada di bawah pratinjau
      const L = els.hlList, top = c.getBoundingClientRect().top - L.getBoundingClientRect().top + L.scrollTop, bot = top + c.offsetHeight;
      if (L.scrollHeight > L.clientHeight + 1 && (top < L.scrollTop || bot > L.scrollTop + L.clientHeight)) L.scrollTo({ top: Math.max(0, top - 8), behavior: 'smooth' });
    }
  }

  const dirtyCount = () => { let n = airDraft && airDraft.node === node ? 1 : 0; for (const it of items.values()) { if (it.isNew && it.deleted) continue; if (changed(it)) n++; } return n; };
  function refreshDirty() {
    // tanda drone ikut hotspot "Drone ke darat" yang baru: hotspot itu dibuang = tandanya juga batal
    if (airDraft && airDraft.on && ![...items.values()].some((x) => x.isNew && !x.deleted && x.kind === 'dg')) setAirDraft(null);
    const n = dirtyCount();
    els.hlDirty.hidden = n === 0; els.hlDirty.textContent = n + ' perubahan belum disimpan';
    els.hlSave.disabled = busy || !!aim || n === 0; els.hlReset.disabled = busy || !!aim || n === 0; els.hlDirty.title = n ? 'Ctrl+S untuk menyimpan, Ctrl+Z untuk mengurungkan' : '';
    renderHist();
  }
  function setBusy(on) { busy = on; els.hlAddBtn.disabled = on; refreshDirty(); renderClip(); if (els.hlAddTabs) syncXAdd(); renderHist(); }

  /* ---------- panggilan balik dari agen (di dalam tur) ---------- */
  const onAgentSelect = (id) => highlight(id);
  let dragUndo = '';
  const onAgentMove = (id, pan, tilt) => { const it = items.get(id); if (!it) return; if (dragUndo !== id) { pushUndo(); dragUndo = id; } it.cur.pan = pan; it.cur.tilt = tilt; const c = cardOf(id); if (c) c.querySelector('.hl-pos').textContent = posText(it); };
  const onAgentDrop = (id) => { dragUndo = ''; const it = items.get(id); if (it) { patchCard(it); refreshDirty(); } };
  function thumbFor(url) { const p = panoOf(url); if (!p) return ''; try { const s = win.SmartKit.scenes.list().find((x) => x.id === p.nodeId); return (s && s.thumb) || p.thumb || ''; } catch (e) { return p.thumb || ''; } }
  function reapply() {   // agen mengembalikan tur ke panorama ini (hotspot kembali ke posisi pano.xml): pasang ulang keadaan yang sedang disunting
    try {
      if (airDraft && airDraft.node === node) win.__HSLIVE.setAir(node, airDraft.on, {});
      for (const it of items.values()) {
        if (it.kind === 'v360') continue;   // dipasang ulang v3Push di bawah
        if (it.layer) { if (!it.deleted) win.__HSLIVE.setPos(it.id, it.cur.pan, it.cur.tilt); continue; }
        if (it.isNew) { if (!it.deleted) win.__HSLIVE.addPreview(it.id, it.cur.pan, it.cur.tilt, it.cur.title, it.skin, thumbFor(it.cur.url), { kind: it.kind, inAir: isAirNode(node), dist: distFor(it, it.cur.size) }); continue; }
        win.__HSLIVE.setPos(it.id, it.cur.pan, it.cur.tilt); win.__HSLIVE.setTitle(it.id, it.cur.title); win.__HSLIVE.setHidden(it.id, it.deleted);
        if (it.base > 0) win.__HSLIVE.setDist(it.id, distFor(it, it.cur.size));
        if (it.cur.url !== it.orig.url) win.__HSLIVE.setThumb(it.id, thumbFor(it.cur.url));
      }
      v3Push();
    } catch (e) { /* tur sedang berpindah */ }
  }
  const onSceneLost = () => { if (aim) return; reapply(); toast('Tur sempat berpindah panorama; dikembalikan ke panorama yang sedang disunting.', 'info'); };
  /* Alt+klik hotspot di tur: editor pindah ke panorama tujuannya (perubahan yang belum disimpan ditanyakan dulu oleh goto) */
  function onAgentFollow(id) {
    if (aim || busy) return;
    const it = items.get(id); let url = it ? it.cur.url : '';
    if (!it) { try { url = String(win.pano.getHotspot(id).url || ''); } catch (e) { url = ''; } }
    const p = panoOf(url);
    if (!p) { toast('Hotspot ini tidak menuju panorama di tur ini, jadi Alt+klik tidak bisa membukanya.', 'info'); return; }
    if (p.nodeId === node) { toast('Hotspot ini menuju panorama yang sedang disunting.', 'info'); return; }
    goto(p.nodeId);
  }

  /* ---------- mode atur arah tiba ----------
     Tur di editor membuka panorama tujuan seperti pengunjung tiba lewat hotspot ini (arah tersimpan atau bawaan), hotspot panorama tujuan tetap
     tampil sebagai patokan. Pakai arah ini = arah kamera sekarang jadi target; lalu tur kembali ke panorama yang disunting (perubahan lain dipasang ulang). */
  async function startAim(id) {
    const it = items.get(id); if (!it || aim || busy || !win) return;
    const p = panoOf(it.cur.url); if (!p) { toast('Arah tiba hanya untuk hotspot yang menuju panorama di tur ini.', 'info'); return; }
    if (popOpen) closePop(false);
    aim = { id, node: p.nodeId, ready: false }; highlight(id);
    modal.classList.add('is-aiming'); refreshDirty();
    els.hlAimTitle.textContent = 'Arah tiba di ' + panoName(p);
    els.hlAimSub.textContent = 'Lewat hotspot "' + (it.cur.title || it.id) + '". Geser dan zoom panorama; hotspot panorama tujuan tampil sebagai patokan.';
    els.hlAimVal.textContent = 'Membuka panorama…'; els.hlAim.hidden = false;
    els.hlAim.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    try { await guard(win.__HSLIVE.aimStart(p.nodeId, it.cur.target), 15000, 'Membuka panorama tujuan'); }
    catch (e) { if (!aim) return; toast('Gagal membuka panorama tujuan: ' + (e && e.message || e), 'error'); aim.ready = true; await endAim(false); return; }
    if (!aim) return;
    aim.ready = true; els.hlAim.querySelectorAll('button').forEach((b) => { b.disabled = false; });
    const tick = () => { if (!aim) return; try { const v = win.__HSLIVE.view(); els.hlAimVal.textContent = 'pan ' + deg(normPan(v.pan)) + ' · tilt ' + deg(v.tilt) + ' · FOV ' + deg(v.fov); } catch (e) { /* tur sedang berpindah */ } aimRaf = requestAnimationFrame(tick); };
    tick(); els.hlAim.querySelector('[data-aim="use"]').focus();
  }
  async function endAim(use) {
    if (!aim || !aim.ready) return;
    const a = aim; a.ready = false; cancelAnimationFrame(aimRaf);
    els.hlAim.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    const it = items.get(a.id);
    if (use && it) { pushUndo(); try { it.cur.target = fmtTarget(win.__HSLIVE.view()); } catch (e) { /* tur hilang: arah tidak berubah */ } refreshViewRow(it); patchCard(it); }
    els.hlAimVal.textContent = 'Kembali ke ' + panoName(panoById(node)) + '…';
    let ok = true;
    try { await guard(win.__HSLIVE.aimEnd(), 15000, 'Kembali ke panorama'); reapply(); } catch (e) { ok = false; }
    if (aim !== a) return;   // modal ditutup / tur dimuat ulang sementara itu
    aim = null; modal.classList.remove('is-aiming'); els.hlAim.hidden = true; refreshDirty();
    if (!ok) { toast('Tur lambat kembali ke panorama yang disunting; dikembalikan otomatis sebentar lagi.', 'warn'); return; }   // pengawas agen mengembalikan tur + sceneLost memasang ulang perubahan
    if (use && it) toast('Arah tiba "' + (it.cur.title || it.id) + '" diatur: ' + viewText(it.cur.target) + '. Tekan Simpan untuk menuliskannya ke pano.xml.', 'info');
    const c = cardOf(a.id); const b = c && c.querySelector('[data-act="aim"]'); if (b) b.focus();
  }

  /* ---------- aksi di daftar ---------- */
  els_delegate();
  function els_delegate() {
    document.addEventListener('input', (e) => {
      const lf = e.target.closest && e.target.closest('.hl-modal .hl-item [data-lfield]');
      if (lf) { const it = items.get(lf.closest('.hl-item').dataset.id); if (it) { pushUndo('f:' + it.id + ':' + lf.dataset.lfield); layerField(it, lf.dataset.lfield, lf.value); } return; }
      const f = e.target.closest && e.target.closest('.hl-modal .hl-item [data-field]'); if (!f) return;
      const it = items.get(f.closest('.hl-item').dataset.id); if (!it) return;
      pushUndo('f:' + it.id + ':' + f.dataset.field);
      if (f.dataset.field === 'size') {   // kotak angka: nilai di luar batas saat masih diketik (mis. "1" menuju "120") belum diterapkan; dirapikan saat change
        const v = Number(f.value); if (f.type === 'number' && !(v >= SIZE_MIN && v <= SIZE_MAX)) return;
        setSize(it, v, f); return;
      }
      if (f.dataset.field === 'title') { it.cur.title = f.value; try { win.__HSLIVE.setTitle(it.id, f.value); } catch (err) { /* tur sedang dimuat */ } }
      else { setUrl(it, f.value.trim()); }
      patchCard(it); refreshDirty();
    });
    document.addEventListener('change', (e) => {
      const z = e.target.closest && e.target.closest('.hl-modal .hl-item input[type="number"][data-field="size"]');
      if (z) { const it = items.get(z.closest('.hl-item').dataset.id); if (it) setSize(it, z.value.trim() === '' || !isFinite(Number(z.value)) ? it.cur.size : z.value); return; }   // rapikan angka di luar batas; kosong = kembali ke nilai terakhir
      const f = e.target.closest && e.target.closest('.hl-modal .hl-item select[data-field="url"]'); if (!f) return;
      const it = items.get(f.closest('.hl-item').dataset.id); if (!it) return;
      pushUndo('f:' + it.id + ':url');
      setUrl(it, f.value); try { win.__HSLIVE.setThumb(it.id, thumbFor(f.value)); } catch (err) { /* abaikan */ }
      patchCard(it); refreshDirty();
    });
    document.addEventListener('click', (e) => {
      const trigger = e.target.closest && e.target.closest('[data-hotspot-live]');
      if (trigger) {
        e.preventDefault(); e.stopPropagation();
        if (INLINE && window.cmsPanoLive) {   // satu halaman: pindah ke sub-tab Editor Panorama (konfirmasi daftar belum tersimpan ada di klik tab itu)
          const lt = document.querySelector('[data-pano-editor-tab="live"]'); if (lt) lt.click();
          if (HOST.offsetParent === null) return;   // dibatalkan
          window.cmsPanoLive.show(trigger.dataset.hotspotLive); HOST.scrollIntoView({ block: 'start', behavior: 'smooth' }); return;
        }
        const auditSave = document.getElementById('savePanoEditor');   // editor Audit punya perubahan belum tersimpan → halaman dimuat ulang setelah simpan di sini, perubahan itu hilang
        if (auditSave && !auditSave.disabled && !window.confirm('Editor pano.xml di halaman ini punya perubahan yang belum disimpan, dan akan hilang bila editor langsung menyimpan (halaman dimuat ulang). Tetap buka editor langsung?')) return;
        open(trigger.dataset.hotspotLive); return;
      }
      const b = e.target.closest && e.target.closest('.hl-modal .hl-item [data-act]'); if (b) { const id = b.closest('.hl-item').dataset.id; act(b.dataset.act, id); return; }
      const card = e.target.closest && e.target.closest('.hl-modal .hl-item');
      if (card && !e.target.closest('input,select,button,.pano-thumb-select,[class*="thumb-select"]')) { highlight(card.dataset.id); try { win.__HSLIVE.select(card.dataset.id); } catch (err) { /* abaikan */ } }
    }, true);
  }
  function act(kind, id) {
    const it = items.get(id); if (!it || !win) return;
    if (it.layer && !['focus', 'layer0', 'delete'].concat(it.kind === 'v360' ? ['size100', 'sizeDn', 'sizeUp'] : []).includes(kind)) return;   // lapisan: posisi (+ hapus untuk Video 360 / lokasi terdekat)
    if (['delete', 'layer0', 'aim0', 'size100'].includes(kind)) pushUndo();
    if (kind === 'sizeDn' || kind === 'sizeUp') { pushUndo('f:' + id + ':size'); setSize(it, Math.round((it.cur.size + (kind === 'sizeUp' ? 10 : -10)) / 10) * 10); return; }
    if (it.layer && kind === 'delete') { if (it.kind !== 'oi') layerDelete(it); return; }
    if (kind === 'layer0') { it.cur.pan = it.orig.pan; it.cur.tilt = it.orig.tilt; win.__HSLIVE.setPos(id, it.orig.pan, it.orig.tilt); patchCard(it); refreshDirty(); return; }
    if (kind === 'copy') { copyItem(id); return; }
    if (kind === 'size100') { setSize(it, 100); return; }
    if (kind === 'aim') { startAim(id); return; }
    if (kind === 'aim0') { it.cur.target = ''; refreshViewRow(it); patchCard(it); refreshDirty(); return; }
    if (kind === 'focus') { highlight(id); win.__HSLIVE.select(id); win.__HSLIVE.focus(id); return; }
    if (kind === 'delete') {
      if (it.isNew) { win.__HSLIVE.removePreview(id); items.delete(id); order = order.filter((x) => x !== id); renderList(); }
      else { it.deleted = !it.deleted; win.__HSLIVE.setHidden(id, it.deleted); if (it.deleted && selected === id) { selected = null; win.__HSLIVE.select(null); } const c = cardOf(id); if (c) c.replaceWith(makeCard(it)), enhanceCard(id); }
      refreshDirty();
    }
  }
  function enhanceCard(id) { const c = cardOf(id); const se = c && c.querySelector('select[data-field="url"]'); if (se && window.enhancePanoThumbSelect) window.enhancePanoThumbSelect(se); }

  /* hotspot baru di tengah pandangan (Tambah maupun Tempel): pratinjau HUD asli + kartu "Baru" */
  function placeNew({ kind, skin, url, title, tpl, keepTarget, size = 100 }) {
    pushUndo();
    if (kind === 'dg' && !isAirNode(node)) setAirDraft(true);   // panorama ini ikut ditandai drone
    const c = win.__HSLIVE.viewCenter(), id = '__n' + (nextNew++);
    for (let k = 0; k < 12 && [...items.values()].some((x) => !x.deleted && Math.abs(x.cur.pan - c.pan) < 7 && Math.abs(x.cur.tilt - c.tilt) < 6); k++) c.pan += 9;   // jangan menumpuk di atas hotspot lain (mis. hotspot yang baru ditambahkan di titik yang sama)
    // jarak 3D dasar (100%) = contoh yang dipakai server bila ada di panorama ini, lalu hotspot sejenis di sini; selain itu jarak pratinjau agen dianggap 100%
    const ref = (tpl && tpl.node === node && items.get(tpl.id)) || [...items.values()].find((x) => !x.isNew && x.skin === skin && x.kind === kind && x.base > 0) || null;
    size = clampSize(size);
    const it = { id, kind, skin, isNew: true, deleted: false, tpl, keepTarget: !!keepTarget, base: ref ? ref.base : 0, orig: { title: '', url: '', pan: c.pan, tilt: c.tilt, size: 100, target: '' }, cur: { title, url, pan: c.pan, tilt: c.tilt, size, target: '' } };
    items.set(id, it);
    order.push(id);
    const real = win.__HSLIVE.addPreview(id, c.pan, c.tilt, title, skin, thumbFor(url), { kind, inAir: isAirNode(node), dist: distFor(it, size) });
    if (!(it.base > 0)) { const d = win.__HSLIVE.distOf(id); if (d > 0) it.base = hs3dBase(win) || d; if (it.base > 0 && (size !== 100 || Math.abs(d - it.base) > 0.5)) win.__HSLIVE.setDist(id, distFor(it, size)); }
    renderList(); highlight(id); win.__HSLIVE.select(id); refreshDirty();
    return real;
  }

  /* ---------- salin & tempel ---------- */
  function clipLoad() { try { const v = JSON.parse(localStorage.getItem(CLIP_KEY) || 'null'); clip = v && typeof v.title === 'string' ? v : null; } catch (e) { clip = null; } }
  function clipSave() { try { if (clip) localStorage.setItem(CLIP_KEY, JSON.stringify(clip)); else localStorage.removeItem(CLIP_KEY); } catch (e) { /* penyimpanan diblokir: tetap di memori halaman */ } }
  /* jenis di panorama TUJUAN TEMPEL dihitung ulang dari tujuan hotspot: ke panorama drone = Drone, ke darat = Hotspot darat / Drone ke darat (bila ditempel di panorama drone) */
  const clipKind = () => (KINDMODE ? (isAirNode((panoOf(clip.url) || {}).nodeId) ? 'air' : (isAirNode(node) ? 'dg' : (SKIN_DOOR && clip.skin === SKIN_DOOR.skin ? 'door' : 'land'))) : (/drone/i.test(clip.skin) ? 'air' : 'land'));
  function copyItem(id) {
    const it = items.get(id); if (!it || it.deleted) return;
    const from = S.panoramas.find((p) => p.nodeId === node);
    // contoh atribut untuk Simpan = hotspot asli ini (gambar, ukuran, jarak 3D, arah tiba); hotspot yang belum disimpan memakai contohnya sendiri
    clip = { location: S.location, fromNode: node, fromName: from ? from.name : node, fromId: it.isNew ? '' : it.id, title: it.cur.title, url: it.cur.url, skin: it.skin, size: it.cur.size || 100, tpl: it.isNew ? (it.tpl || {}) : { node, id: it.id }, at: Date.now() };
    clipSave(); renderClip();
    toast('Hotspot "' + (it.cur.title || it.id) + '" disalin. Buka panorama lain, lalu tekan Tempel di sini (atau Ctrl+V).', 'info');
  }
  function renderClip() {
    const box = els.hlClip; if (!box) return;
    box.replaceChildren(); box.hidden = !clip; if (!clip) return;
    const same = clip.location === S.location, tgt = panoOf(clip.url), self = !!tgt && tgt.nodeId === node;
    const tx = el('div', 'hl-clip-tx');
    tx.append(el('small', '', 'Tersalin dari ' + (same ? clip.fromName : 'lokasi lain (' + clip.location + ')')), el('b', '', clip.title || '(tanpa judul)'));
    const why = !same ? 'Hanya bisa ditempel di lokasi yang sama.' : self ? 'Tujuannya panorama ini sendiri, jadi tidak bisa ditempel di sini.' : '';
    tx.append(el('span', why ? 'is-note' : '', why || ('ke ' + (tgt ? tgt.name : (clip.url || 'tanpa tujuan')) + (KINDMODE ? ' · jadi ' + KIND[clipKind()] : ''))));
    const paste = el('button', 'hl-btn is-primary', 'Tempel di sini'); paste.type = 'button'; paste.dataset.clip = 'paste'; paste.disabled = !!why || busy || !win; paste.title = 'Tempel di tengah pandangan (Ctrl+V)';
    const forget = el('button', 'hl-clip-x', '×'); forget.type = 'button'; forget.dataset.clip = 'forget'; forget.title = 'Lupakan hotspot tersalin'; forget.setAttribute('aria-label', 'Lupakan hotspot tersalin');
    box.append(tx, paste, forget);
  }
  function pasteClip() {
    if (!clip || !win || busy) return;
    if (clip.location !== S.location) { toast('Hotspot tersalin berasal dari lokasi lain, jadi tidak bisa ditempel di sini.', 'warn'); return; }
    const tgt = panoOf(clip.url); if (tgt && tgt.nodeId === node) { toast('Tujuan hotspot tersalin adalah panorama ini sendiri.', 'warn'); return; }
    const kind = clipKind(), skin = KINDMODE ? skinOfKind(kind) : clip.skin;
    const tpl = skin === clip.skin ? clip.tpl : (SK.find((s) => s.skin === skin) || {});   // format sumber tidak sesuai jenisnya (data lama): contoh dari skin yang benar
    placeNew({ kind, skin, url: clip.url, title: clip.title, tpl, keepTarget: true, size: clip.size || 100 });
    toast('Hotspot "' + clip.title + '" ditempel di tengah pandangan' + (KINDMODE ? ' sebagai ' + KIND[kind] : '') + '. Tarik ke posisinya, lalu Simpan.', 'info');
  }
  /* Ctrl+C / Ctrl+V di modal maupun di dalam tur (iframe), selama fokus tidak di kolom isian */
  function onClipKeys(e) {
    if (!modal || !shown() || !(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey) return;
    const k = String(e.key || '').toLowerCase(); if (k !== 'c' && k !== 'v') return;
    const t = e.target; if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName || ''))) return;
    try { const sel = (t && t.ownerDocument || document).getSelection(); if (k === 'c' && sel && String(sel).trim()) return; } catch (err) { /* abaikan */ }   // teks yang sedang diblok: salin teks biasa
    if (k === 'c') { if (!selected || !items.get(selected) || items.get(selected).deleted || items.get(selected).layer) return; e.preventDefault(); copyItem(selected); }
    else if (clip) { e.preventDefault(); pasteClip(); }
  }

  /* Delete / Backspace = tombol Hapus untuk hotspot yang sedang dipilih (klik di tur atau di kartunya), selama fokus tidak di kolom isian.
     Seperti tombol Hapus: hotspot lama hanya ditandai dan baru hilang dari pano.xml setelah Simpan ("Batal hapus" mengembalikannya); hotspot baru dibuang. */
  function onDeleteKey(e) {
    if (!modal || !shown() || busy || !win || e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
    if (e.key !== 'Delete' && e.key !== 'Backspace') return;
    const t = e.target; if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName || ''))) return;
    const it = selected && items.get(selected); if (!it || it.deleted || (it.layer && it.kind === 'oi')) return;
    e.preventDefault();
    const title = it.cur.title || it.id, isNew = it.isNew;
    act('delete', it.id);
    toast(isNew ? 'Hotspot baru "' + title + '" dibuang.' : 'Hotspot "' + title + '" ditandai hapus. Terhapus dari pano.xml setelah Simpan; klik "Batal hapus" di kartunya untuk mengembalikan.', 'info');
  }
  function onEditorKeys(e) { if (onHistoryKeys(e)) return; onClipKeys(e); if (!e.defaultPrevented) onDeleteKey(e); }

  function addHotspot() {
    if (!win || busy) return;
    const url = addUrl(), title = els.hlAddTitle.value.trim();
    if (isLocAdd() && !els.hlAddLocId.value) { toast('Pilih lokasi tujuan dulu.', 'warn'); return; }
    // KINDMODE: skin mengikuti jenis (Drone = drone_icon_project, Hotspot darat / Drone ke darat = hotspot_darat_project), tujuan sudah disaring per jenis
    const kind = KINDMODE ? addKind : (/drone/i.test(els.hlAddSkin.value) ? 'air' : 'land');
    const skin = KINDMODE ? skinOfKind(kind) : els.hlAddSkin.value;
    if (KINDMODE && !isLocAdd() && !panoOf(url)) { toast('Pilih panorama tujuan dulu.', 'warn'); return; }
    if (!title) { toast('Isi judul hotspot dulu.', 'warn'); els.hlAddTitle.focus(); return; }
    // contoh atribut (gambar, ukuran, jarak 3D) = hotspot sejenis di panorama ini (jenis + skin sama, lalu skin sama); kalau belum ada, contoh dari panorama lain
    const pool = [...items.values()].filter((x) => !x.isNew && x.skin === skin), sameHere = pool.find((x) => x.kind === kind) || pool[0];
    const tpl = sameHere ? { node, id: sameHere.id } : (SK.find((s) => s.skin === skin) || {});
    const real = placeNew({ kind, skin, url, title, tpl, keepTarget: false });
    els.hlAddTitle.value = ''; addTitleTouched = false; onAddTargetChange();
    toast(real ? 'Hotspot "' + KIND[kind] + '" ditambahkan di tengah pandangan, tampil seperti di tur. Tarik untuk memindahkannya, lalu Simpan.' : 'Hotspot ditambahkan. Tampilan sementara; HUD asli muncul setelah Simpan.', 'info');
  }

  function revertAll() {
    if (!win || busy) return;
    pushUndo();
    const NL = nearLinks();
    for (const it of [...items.values()]) {
      if (it.layer) {   // Objek Info / Video 360 / lokasi terdekat
        if (it.isNew) { if (it.kind === 'near' && NL) { const lk = NL.find((l) => l.to === it.rawId); if (lk) NL.splice(NL.indexOf(lk), 1); } items.delete(it.id); order = order.filter((x) => x !== it.id); continue; }
        it.cur = { ...it.orig }; it.deleted = false;
        if (it.kind === 'near') nearSync(it);
        if (it.kind !== 'v360') try { win.__HSLIVE.setPos(it.id, it.orig.pan, it.orig.tilt); } catch (e) { /* abaikan */ }
        continue;
      }
      if (it.isNew) { try { win.__HSLIVE.removePreview(it.id); } catch (e) { /* abaikan */ } items.delete(it.id); order = order.filter((x) => x !== it.id); continue; }
      it.cur = { ...it.orig }; it.deleted = false;
      win.__HSLIVE.setPos(it.id, it.orig.pan, it.orig.tilt); win.__HSLIVE.setTitle(it.id, it.orig.title); win.__HSLIVE.setHidden(it.id, false); win.__HSLIVE.setThumb(it.id, thumbFor(it.orig.url));
      if (it.base > 0) win.__HSLIVE.setDist(it.id, distFor(it, it.orig.size));
    }
    setAirDraft(null); nearRebuild(); v3Push();
    selected = null; try { win.__HSLIVE.select(null); } catch (e) { /* abaikan */ }
    renderList(); refreshDirty(); syncXAdd(); toast('Perubahan dibatalkan.', 'info');
  }

  /* ---------- urungkan / ulangi (Ctrl+Z, Ctrl+Y / Ctrl+Shift+Z) ----------
     Sebelum tiap perubahan, keadaan semua item panorama ini disalin (posisi, judul, tujuan, ukuran, arah, hapus, item baru). Urungkan = pasang
     kembali salinan itu di daftar dan di tur. Ketikan beruntun di kolom yang sama digabung jadi satu langkah. Riwayat dikosongkan saat panorama
     dimuat ulang (pindah panorama / setelah Simpan). */
  let undoStack = [], redoStack = [], histTag = '', histT = 0;
  const cloneIt = (it) => ({ ...it, cur: { ...it.cur } });
  const snapshot = () => ({ air: airDraft && airDraft.node === node ? airDraft.on : null, order: [...order], items: [...items.values()].map(cloneIt), sel: selected });
  function histReset() { undoStack = []; redoStack = []; histTag = ''; renderHist(); }
  function renderHist() { if (!els.hlUndo) return; els.hlUndo.disabled = busy || !!aim || !undoStack.length; els.hlRedo.disabled = busy || !!aim || !redoStack.length; }
  function pushUndo(tag) {
    const now = Date.now();
    if (tag && tag === histTag && now - histT < 1500) { histT = now; return; }   // ketikan / geser beruntun = satu langkah
    histTag = tag || ''; histT = now;
    undoStack.push(snapshot()); if (undoStack.length > 80) undoStack.shift();
    redoStack = []; renderHist();
  }
  function restore(snap) {
    const keep = new Map(snap.items.map((x) => [x.id, x])), NL = nearLinks();
    setAirDraft(snap.air);
    for (const it of items.values()) {   // item yang belum ada di salinan (ditambahkan sesudahnya): buang dari tur
      if (keep.has(it.id)) continue;
      if (it.isNew && !it.layer) { try { win.__HSLIVE.removePreview(it.id); } catch (e) { /* abaikan */ } }
      if (it.kind === 'near' && it.isNew && NL) { const lk = NL.find((l) => l.to === it.rawId); if (lk) NL.splice(NL.indexOf(lk), 1); }
    }
    for (const x of snap.items) {   // item di salinan yang sudah dibuang (hotspot / lokasi terdekat baru): pasang lagi
      if (items.has(x.id)) continue;
      if (x.isNew && !x.layer) { try { win.__HSLIVE.addPreview(x.id, x.cur.pan, x.cur.tilt, x.cur.title, x.skin, thumbFor(x.cur.url), { kind: x.kind, inAir: isAirNode(node), dist: distFor(x, x.cur.size) }); } catch (e) { /* abaikan */ } }
      if (x.kind === 'near' && x.isNew && NL && !NL.some((l) => l.to === x.rawId)) { const loc = (NEAR && NEAR.locations.find((l) => l.id === x.rawId)) || {}; NL.push({ to: x.rawId, name: nearName(x.rawId), url: loc.url || '', min: x.cur.min, km: x.cur.km, pan: x.cur.pan, tilt: x.cur.tilt }); }
    }
    items = new Map(snap.items.map((x) => [x.id, cloneIt(x)])); order = [...snap.order];
    for (const it of items.values()) {
      try {
        if (it.kind === 'v360') continue;
        if (it.layer) { if (it.kind === 'near') nearSync(it); win.__HSLIVE.setPos(it.id, it.cur.pan, it.cur.tilt); continue; }
        win.__HSLIVE.setPos(it.id, it.cur.pan, it.cur.tilt); win.__HSLIVE.setTitle(it.id, it.cur.title); win.__HSLIVE.setHidden(it.id, it.deleted);
        if (it.base > 0) win.__HSLIVE.setDist(it.id, distFor(it, it.cur.size));
        win.__HSLIVE.setThumb(it.id, thumbFor(it.cur.url));
      } catch (e) { /* tur sedang berpindah */ }
    }
    nearRebuild(); v3Push();
    selected = snap.sel && items.has(snap.sel) ? snap.sel : null; try { win.__HSLIVE.select(selected); } catch (e) { /* abaikan */ }
    renderList(); refreshDirty(); syncXAdd(); if (selected) highlight(selected);
  }
  function undo() { if (busy || aim || !win || !undoStack.length) return; redoStack.push(snapshot()); restore(undoStack.pop()); histTag = ''; renderHist(); }
  function redo() { if (busy || aim || !win || !redoStack.length) return; undoStack.push(snapshot()); restore(redoStack.pop()); histTag = ''; renderHist(); }
  /* Ctrl+S simpan, Ctrl+Z urungkan, Ctrl+Y / Ctrl+Shift+Z ulangi: dari halaman CMS maupun saat fokus di dalam tur (agen meneruskan tombolnya) */
  function onHistoryKeys(e) {
    if (!modal || !shown() || !(e.ctrlKey || e.metaKey) || e.altKey) return false;
    const k = String(e.key || '').toLowerCase();
    if (k === 's') { e.preventDefault(); e.stopPropagation(); if (!els.hlSave.disabled) save(); return true; }
    const t = e.target; if (t && (t.isContentEditable || /^(INPUT|TEXTAREA)$/.test(t.tagName || ''))) return false;   // kolom teks: urungkan ketikan bawaan browser
    if (k === 'z' && !e.shiftKey) { e.preventDefault(); undo(); return true; }
    if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); redo(); return true; }
    return false;
  }

  /* ---------- Video 360 & lokasi terdekat (Panorama Editor) ----------
     Video 360: ikon dari assets/360/hotspots.json (S.v360), digambar agen sebagai hotspot 3D milik editor (v360Set), disimpan utuh ke
     video360-hotspots-save.php. Lokasi terdekat: daftar hidup runtime nearby-locs (__bdgLocs.links(), dari pano.xml <gvnearby>) di panorama drone;
     tambah/hapus/menit/jarak diterapkan ke daftar itu sebagai pratinjau, disimpan lewat lokasi-link-save.php (hanya links lokasi ini). */
  const V3 = S.v360 && Array.isArray(S.v360.videos) && S.v360.videos.length ? S.v360 : null;
  const NEAR = S.near || null;
  let nextV3 = 1, addTab = 'hs', v3Last = -1;
  const v3Meta = (vid) => (V3 && V3.videos.find((v) => v.id === vid)) || null;
  const v3Title = (vid) => (v3Meta(vid) || {}).title || vid || 'Video 360';
  const v3Thumb = (vid) => { const t = (v3Meta(vid) || {}).thumb || ''; try { return t ? new URL(t, document.baseURI).href : ''; } catch (e) { return t; } };   // alamat relatif CMS; tanpa ini tur (iframe) membacanya relatif ke foldernya sendiri
  const v3Spots = () => { const sp = V3 && V3.data && V3.data.spots; const l = sp && !Array.isArray(sp) ? sp[V3.slug] : null; return Array.isArray(l) ? l : []; };
  const nearLinks = () => { try { return win && win.__bdgLocs && win.__bdgLocs.links ? win.__bdgLocs.links() : null; } catch (e) { return null; } };
  const nearName = (to) => ((NEAR && NEAR.locations.find((l) => l.id === to)) || {}).name || to;
  const isNearNode = () => !!NEAR && NEAR.drone !== '' && String(NEAR.drone) === String(node);
  function nearRebuild() { try { if (win && win.__bdgLocs) win.__bdgLocs.rebuild(); win.__HSLIVE.refreshLayers(); } catch (e) { /* tur sedang berpindah */ } }
  function nearSync(it) {   // keadaan kartu -> daftar runtime (pratinjau): menit, jarak, terhapus
    const lk = (nearLinks() || []).find((l) => l.to === it.rawId); if (!lk) return;
    lk.min = Math.max(0, Math.min(999, parseInt(it.cur.min, 10) || 0)); lk.km = String(it.cur.km || '');
    if (it.cur.len === '' || it.cur.len == null) delete lk.len; else lk.len = it.cur.len;
    if (it.deleted) { if (lk.__url == null) lk.__url = lk.url; lk.url = ''; } else if (lk.__url != null) { lk.url = lk.__url; delete lk.__url; }
  }
  function v3Push() {   // pasang ikon Video 360 panorama ini sesuai keadaan editor
    const vc = v3Count(node); if (vc !== v3Last) { const was = v3Last; v3Last = vc; if (was !== -1 && (!was) !== (!vc)) renderRail(); }   // panorama masuk/keluar kelompok Video 360
    if (!V3 || !win || !win.__HSLIVE || !win.__HSLIVE.v360Set) return;
    const list = [...items.values()].filter((it) => it.kind === 'v360').map((it) => ({ key: it.rawId, video: it.cur.video, title: v3Title(it.cur.video), thumb: v3Thumb(it.cur.video), duration: (v3Meta(it.cur.video) || {}).duration || '', pan: it.cur.pan, tilt: it.cur.tilt, size: (it.cur.size || 100) / 100, hidden: it.deleted }));
    try { win.__HSLIVE.v360Set(list); } catch (e) { /* tur sedang berpindah */ }
  }
  function layersLoad() {   // dipanggil pipeline setelah daftar hotspot dibaca
    if (NEAR) for (const it of items.values()) {
      if (it.kind !== 'near') continue;
      const lk = (NEAR.links || []).find((l) => l.to === it.rawId) || {};
      it.orig.min = lk.min ?? 0; it.orig.km = lk.km ?? ''; it.orig.len = lk.len ?? ''; it.cur.min = it.orig.min; it.cur.km = it.orig.km; it.cur.len = it.orig.len;
    }
    if (!V3) return;
    v3Spots().forEach((sp, i) => {
      if (!sp || String(sp.node) !== String(node)) return;
      const key = 's' + i, id = 'v360:' + key, o = { title: v3Title(String(sp.video)), url: '', pan: Number(sp.pan) || 0, tilt: Number(sp.tilt) || 0, size: clampSize(Number(sp.size) || 100), target: '', video: String(sp.video) };
      items.set(id, { id, kind: 'v360', skin: '', layer: true, rawId: key, slug: V3.slug, origin: '', isNew: false, deleted: false, base: 0, orig: o, cur: { ...o } });
      order.push(id);
    });
    v3Push();
  }
  function layerField(it, field, value) {
    if (field === 'video') { it.cur.video = value; it.cur.title = v3Title(value); v3Push(); const c = cardOf(it.id); if (c) c.replaceWith(makeCard(it)); }
    else { it.cur[field] = field === 'min' ? (value === '' ? '' : Math.max(0, Math.min(999, parseInt(value, 10) || 0))) : field === 'len' ? (value === '' ? '' : Math.max(0, Math.min(400, parseInt(value, 10) || 0))) : value.trim(); nearSync(it); nearRebuild(); }
    patchCard(it); refreshDirty();
  }
  function layerDelete(it) {
    if (it.isNew) {
      if (it.kind === 'near') { const NL = nearLinks() || [], lk = NL.find((l) => l.to === it.rawId); if (lk) NL.splice(NL.indexOf(lk), 1); nearRebuild(); }
      items.delete(it.id); order = order.filter((x) => x !== it.id);
      if (it.kind === 'v360') v3Push();
      if (selected === it.id) { selected = null; try { win.__HSLIVE.select(null); } catch (e) { /* abaikan */ } }
      renderList(); refreshDirty(); syncXAdd(); return;
    }
    it.deleted = !it.deleted;
    if (it.kind === 'v360') v3Push(); else { nearSync(it); nearRebuild(); }
    if (it.deleted && selected === it.id) { selected = null; try { win.__HSLIVE.select(null); } catch (e) { /* abaikan */ } }
    const c = cardOf(it.id); if (c) c.replaceWith(makeCard(it));
    refreshDirty(); syncXAdd();
  }
  function centerFree() {   // tengah pandangan, digeser bila sudah ada sesuatu di situ
    const c = win.__HSLIVE.viewCenter();
    for (let k = 0; k < 12 && [...items.values()].some((x) => !x.deleted && Math.abs(x.cur.pan - c.pan) < 7 && Math.abs(x.cur.tilt - c.tilt) < 6); k++) c.pan += 9;
    return { pan: Math.round(normPan(c.pan) * 100) / 100, tilt: Math.round(Math.max(-90, Math.min(90, c.tilt)) * 100) / 100 };
  }
  function addV3() {
    if (!win || busy || !V3) return;
    const vid = els.hlV3Video.value; if (!vid) { toast('Pilih video 360 dulu.', 'warn'); return; }
    if (v3Spots().length + [...items.values()].filter((x) => x.kind === 'v360' && x.isNew).length >= 60) { toast('Satu tur paling banyak 60 hotspot Video 360.', 'warn'); return; }
    pushUndo();
    const c = centerFree(), key = 'n' + (nextV3++), id = 'v360:' + key;
    const o = { title: v3Title(vid), url: '', pan: c.pan, tilt: c.tilt, size: 100, target: '', video: vid };
    items.set(id, { id, kind: 'v360', skin: '', layer: true, rawId: key, slug: V3.slug, origin: '', isNew: true, deleted: false, base: 0, orig: { ...o, video: '' }, cur: o });
    order.push(id); v3Push();
    if (layerFilter !== 'all' && layerFilter !== 'v360') layerFilter = 'all';
    renderList(); highlight(id); try { win.__HSLIVE.select(id); } catch (e) { /* abaikan */ } refreshDirty();
    toast('Ikon Video 360 "' + o.title + '" dipasang di tengah pandangan. Tarik ke posisinya, lalu Simpan.', 'info');
  }
  function addNear() {
    if (!win || busy || !NEAR) return;
    const NL = nearLinks(); if (!NL || !isNearNode()) { toast('Lokasi terdekat hanya bisa ditambahkan di panorama drone tur ini.', 'warn'); return; }
    const to = els.hlNearTo.value; if (!to) { toast('Pilih lokasi tujuan dulu.', 'warn'); return; }
    if (items.has('near:' + to) || NL.some((l) => l.to === to)) { toast('Lokasi itu sudah ada di panorama ini.', 'warn'); return; }
    const loc = NEAR.locations.find((l) => l.id === to) || {};
    if (!String(loc.url || '').trim()) { toast('Lokasi "' + nearName(to) + '" belum punya URL. Isi dulu di sub-tab URL Lokasi.', 'warn'); return; }
    const km = els.hlNearKm.value.trim();
    if (km !== '' && !/^[\d.,]+\s*(km|m)?$/i.test(km)) { toast('Jarak tidak valid (contoh: 2.5 km atau 900 m).', 'warn'); els.hlNearKm.focus(); return; }
    pushUndo();
    const c = centerFree(), min = Math.max(0, Math.min(999, parseInt(els.hlNearMin.value, 10) || 0));
    NL.push({ to, name: nearName(to), url: loc.url, min, km, pan: c.pan, tilt: c.tilt });
    nearRebuild();
    const id = 'near:' + to, o = { title: nearName(to), url: '', pan: c.pan, tilt: c.tilt, size: 100, target: '', min, km, len: '' };
    items.set(id, { id, kind: 'near', skin: '', layer: true, rawId: to, slug: NEAR.slug, origin: '', isNew: true, deleted: false, base: 0, orig: { ...o }, cur: { ...o } });
    order.push(id);
    if (layerFilter !== 'all' && layerFilter !== 'near') layerFilter = 'all';
    els.hlNearMin.value = ''; els.hlNearKm.value = '';
    renderList(); highlight(id); try { win.__HSLIVE.select(id); } catch (e) { /* abaikan */ } refreshDirty(); syncXAdd();
    toast('Lokasi terdekat "' + o.title + '" dipasang di tengah pandangan. Tarik ke posisinya, lalu Simpan.', 'info');
  }
  function nearPayload() {   // null = tidak ada perubahan lokasi terdekat
    if (!NEAR || ![...items.values()].some((it) => it.kind === 'near' && changed(it) && !(it.isNew && it.deleted))) return null;
    const out = [];
    for (const l of NEAR.links || []) {
      const it = items.get('near:' + l.to);
      if (!it) { out.push(l); continue; }
      if (it.deleted) continue;
      const row = { ...l, pan: Math.round(normPan(it.cur.pan) * 100) / 100, tilt: Math.round(it.cur.tilt * 100) / 100, min: parseInt(it.cur.min, 10) || 0, km: String(it.cur.km || '') };
      if (it.cur.len === '' || it.cur.len == null) delete row.len; else row.len = it.cur.len;
      out.push(row);
    }
    for (const it of items.values()) if (it.kind === 'near' && it.isNew && !it.deleted) out.push({ to: it.rawId, pan: Math.round(normPan(it.cur.pan) * 100) / 100, tilt: Math.round(it.cur.tilt * 100) / 100, min: parseInt(it.cur.min, 10) || 0, km: String(it.cur.km || ''), ...(it.cur.len === '' || it.cur.len == null ? {} : { len: it.cur.len }) });
    return out;
  }
  function v3Payload() {   // null = tidak ada perubahan Video 360
    if (!V3 || ![...items.values()].some((it) => it.kind === 'v360' && changed(it) && !(it.isNew && it.deleted))) return null;
    const list = [];
    v3Spots().forEach((sp, i) => {
      const it = sp && String(sp.node) === String(node) ? items.get('v360:s' + i) : null;
      if (!it) { list.push(sp); return; }
      if (!it.deleted) { const o = { ...sp, video: it.cur.video, pan: Math.round(normPan(it.cur.pan) * 100) / 100, tilt: Math.round(it.cur.tilt * 100) / 100 }; if (it.cur.size !== 100) o.size = it.cur.size; else delete o.size; list.push(o); }
    });
    for (const it of items.values()) if (it.kind === 'v360' && it.isNew && !it.deleted) list.push({ node, video: it.cur.video, pan: Math.round(normPan(it.cur.pan) * 100) / 100, tilt: Math.round(it.cur.tilt * 100) / 100, ...(it.cur.size !== 100 ? { size: it.cur.size } : {}) });
    const spots = V3.data && V3.data.spots && !Array.isArray(V3.data.spots) ? { ...V3.data.spots } : {};
    spots[V3.slug] = list;
    return { videos: (V3.data && V3.data.videos) || {}, spots };
  }
  /* popup Tambah */
  const addPopOpen = () => !!(els.hlAddPop && els.hlAddPop.open);
  function openAddPop() {
    if (!els.hlAddPop || addPopOpen()) return;
    try { els.hlAddPop.showModal(); } catch (e) { els.hlAddPop.setAttribute('open', ''); }
    const f = els.hlAddPop.querySelector('.hl-add:not([hidden]) select, .hl-add:not([hidden]) input, .hl-add:not([hidden]) button'); if (f) f.focus();
  }
  function closeAddPop() { if (!addPopOpen()) return; try { els.hlAddPop.close(); } catch (e) { els.hlAddPop.removeAttribute('open'); } els.hlAddOpen.focus(); }
  function addClosing(fn) {   // tutup popup hanya bila benar-benar ada yang ditambahkan (validasi gagal: popup tetap terbuka dengan pesannya)
    const n = items.size; fn();
    if (items.size > n) closeAddPop();
  }
  function setAddTab(name) {
    addTab = name;
    els.hlAddTabs.querySelectorAll('[data-add]').forEach((b) => { const on = b.dataset.add === name; b.classList.toggle('is-on', on); b.setAttribute('aria-selected', String(on)); });
    els.hlAdd.hidden = name !== 'hs' || (!SK.length && !LOCMODE); els.hlAddV3.hidden = name !== 'v360'; els.hlAddNear.hidden = name !== 'near';
  }
  function syncXAdd() {   // tab Tambah: Video 360 bila ada video; lokasi terdekat bila tur menggambarnya (di panorama drone)
    if (!els.hlAddTabs) return;
    const hasNear = !!NEAR && !!nearLinks();
    els.hlAddTabs.querySelector('[data-add="v360"]').hidden = !V3;
    els.hlAddTabs.querySelector('[data-add="near"]').hidden = !hasNear;
    els.hlAddTabs.hidden = !V3 && !hasNear;
    if (els.hlAddOpen) els.hlAddOpen.hidden = els.hlAddTabs.hidden && !SK.length && !LOCMODE;
    if ((addTab === 'v360' && !V3) || (addTab === 'near' && !hasNear)) setAddTab('hs');
    if (hasNear) {
      const here = isNearNode(), taken = new Set([...(nearLinks() || []).map((l) => l.to)]);
      els.hlNearNote.hidden = here;
      if (!here) { const p = S.panoramas.find((x) => x.nodeId === NEAR.drone); els.hlNearNote.textContent = 'Lokasi terdekat tampil di panorama drone' + (p ? ' "' + panoName(p) + '"' : '') + '. Buka panorama itu untuk menambah atau menggeser.'; }
      els.hlNearBtn.disabled = !here || busy;
      for (const o of els.hlNearTo.options) if (o.value) { o.disabled = taken.has(o.value); }
      if (els.hlNearTo.selectedOptions[0] && els.hlNearTo.selectedOptions[0].disabled) els.hlNearTo.value = '';
    }
  }
  function bindXAdd() {
    for (const id of ['hlAddTabs', 'hlAddV3', 'hlV3Video', 'hlAddNear', 'hlNearNote', 'hlNearTo', 'hlNearMin', 'hlNearKm', 'hlNearBtn']) els[id] = document.getElementById(id);
    els.hlAddTabs.addEventListener('click', (e) => { const b = e.target.closest('[data-add]'); if (b) setAddTab(b.dataset.add); });
    els.hlAddV3.addEventListener('submit', (e) => { e.preventDefault(); addClosing(addV3); });
    els.hlAddNear.addEventListener('submit', (e) => { e.preventDefault(); addClosing(addNear); });
    if (V3) for (const v of V3.videos) { const o = el('option', '', v.title + (v.ready ? '' : ' (belum siap)')); o.value = v.id; els.hlV3Video.append(o); }
    if (NEAR) { const o0 = el('option', '', '— pilih lokasi —'); o0.value = ''; els.hlNearTo.append(o0); for (const l of NEAR.locations) { const o = el('option', '', l.name + (l.url ? '' : ' (belum ada URL)')); o.value = l.id; els.hlNearTo.append(o); } }
  }

  /* ---------- simpan ---------- */
  async function save(next) {   // next = node tujuan (Simpan lalu pindah); hasil true bila tersimpan
    if (busy) return false;
    const update = [], del = [], add = [], moves = [];
    for (const it of items.values()) {
      if (it.layer) {   // Objek Info: posisi lewat penyimpan Kalibrasi (pano.xml <webelement>, jurnal urungkan sendiri). Video 360 / lokasi terdekat: di bawah
        if (it.kind === 'oi' && (Math.abs(it.cur.pan - it.orig.pan) > 0.0005 || Math.abs(it.cur.tilt - it.orig.tilt) > 0.0005)) {
          moves.push({ source: 'webelement', scene: node, id: it.rawId, pan: it.cur.pan, tilt: it.cur.tilt, label: it.cur.title, kind: 'oi' });
        }
        continue;
      }
      if (it.isNew) {
        if (it.deleted) continue;
        if (!it.cur.title.trim()) { toast('Hotspot baru belum diberi judul.', 'warn'); highlight(it.id); return false; }
        add.push({ title: it.cur.title.trim(), url: it.cur.url, pan: it.cur.pan, tilt: it.cur.tilt, skinid: it.skin, size: it.cur.size, copyFromNode: it.tpl && it.tpl.node, copyFromId: it.tpl && it.tpl.id, keepTarget: !!it.keepTarget, target: it.cur.target || undefined });   // keepTarget: hasil Tempel membawa arah tiba hotspot asal (server memakainya hanya bila tujuannya sama)
      } else if (it.deleted) del.push(it.id);
      else {
        const f = {};
        if (it.cur.title !== it.orig.title) f.title = it.cur.title.trim();
        if (it.cur.url !== it.orig.url) f.url = it.cur.url;
        if (Math.abs(it.cur.pan - it.orig.pan) > 0.0005 || Math.abs(it.cur.tilt - it.orig.tilt) > 0.0005) { f.pan = it.cur.pan; f.tilt = it.cur.tilt; }
        if (it.cur.size !== it.orig.size) f.size = it.cur.size;
        if ((it.cur.target || '') !== (it.orig.target || '')) f.target = it.cur.target || '';
        if (Object.keys(f).length) update.push({ id: it.id, ...f });
      }
    }
    const airOut = airDraft && airDraft.node === node ? airDraft.on : null;
    const hsCount = update.length + del.length + add.length + (airOut === null ? 0 : 1);
    const nearOut = nearPayload(), v3Out = v3Payload();
    if (!hsCount && !moves.length && !nearOut && !v3Out) return false;
    setBusy(true); setLoading('Menyimpan…'); saving = true;
    const post = async (url, body) => {
      const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
      let d; try { d = await r.json(); } catch (e) { throw new Error('Respons server tidak valid.'); }
      if (!d.success) throw new Error(d.message || 'Gagal menyimpan.');
      return d;
    };
    try {
      const msgs = [];
      if (moves.length) {
        try { const d = await post('hotspot-calibration-apply.php', { csrf: S.csrf, id_lokasi: S.location, action: 'apply', journal: 'editor', moves }); msgs.push(d.message.replace(/ hotspot /, ' posisi Objek Info ')); savedOnce = true; }
        catch (e) { throw new Error('Objek Info: ' + e.message); }
      }
      if (nearOut) {   // daftar lokasi terdekat lokasi ini saja (lokasi-link-save.php membaca ulang Daftar URL, jadi tidak menimpa sub-tab URL Lokasi)
        try { const d = await post('lokasi-link-save.php', { csrf: S.csrf, slug: NEAR.slug, links: nearOut }); NEAR.links = d.links || nearOut; msgs.push(d.message); savedOnce = true; }
        catch (e) { throw new Error((savedOnce ? 'Sebagian sudah tersimpan, tetapi ' : '') + 'lokasi terdekat: ' + e.message); }
      }
      if (v3Out) {   // hotspots.json utuh (semua tur), hanya bagian tur ini yang berubah
        try { const d = await post('video360-hotspots-save.php', { csrf: S.csrf, action: 'save', data: v3Out }); if (d.data) V3.data = d.data; msgs.push(String(d.message || '').replace(/ Muat ulang tur.*$/, '')); savedOnce = true; }
        catch (e) { throw new Error((savedOnce ? 'Sebagian sudah tersimpan, tetapi ' : '') + 'Video 360: ' + e.message); }
      }
      if (hsCount) {
        try { const d = await post('hotspot-editor-save.php', { csrf: S.csrf, id_lokasi: S.location, nodeId: node, update, delete: del, add, ...(airOut === null ? {} : { air: airOut }) }); msgs.push(d.message); savedOnce = true;
          if (airOut !== null) { const p = S.panoramas.find((x) => x.nodeId === node); if (p) p.air = p.airMark = airOut; airDraft = null; } }
        catch (e) { throw new Error((savedOnce ? 'Sebagian sudah tersimpan, tetapi hotspot gagal: ' : '') + e.message); }
      }
      toast(msgs.join(' ')); saving = false;
      if (next) setNode(next);
      await reload();   // muat ulang tur dengan pano.xml baru: hotspot tampil dengan HUD asli sebagai verifikasi (atau panorama tujuan)
      return true;
    } catch (e) {
      saving = false; setLoading(''); toast('Gagal menyimpan: ' + e.message, 'error'); setBusy(false);
      if (savedOnce && /sudah tersimpan/i.test(e.message)) await reload();   // sebagian sudah tertulis: tampilkan keadaan pano.xml sekarang
      return false;
    }
  }

  /* ---------- Cek tabrakan (mesin Kalibrasi) di panorama yang sedang disunting ----------
     Mesin mengukur semua lapisan (hotspot, Objek Info, lokasi terdekat) di tur ini dan menggeser yang saling menimpa. Hasilnya dimasukkan sebagai
     perubahan biasa yang belum tersimpan: bisa ditinjau, digeser lagi, atau dibatalkan, lalu Simpan. */
  async function checkCollisions() {
    if (!win || busy || aim || !win.__HSCAL) return;
    setBusy(true); progress('Memeriksa tabrakan');
    let r = null;
    try { r = await guard(win.__HSCAL.run({ scenes: [node], onProgress: () => {} }), 180000, 'Cek tabrakan'); }
    catch (e) { progressEnd(); setLoading(''); setBusy(false); toast('Cek tabrakan gagal: ' + (e && e.message || e), 'error'); return; }
    progressEnd(); setLoading('');
    let moved = 0;
    if ((r.moves || []).length) pushUndo();
    for (const m of r.moves || []) {
      const id = m.source === 'webelement' ? 'oi:' + m.id : m.source === 'lokasi' ? 'near:' + m.id : m.id;
      const it = items.get(id); if (!it || it.deleted) continue;
      it.cur.pan = Number(m.to.pan); it.cur.tilt = Number(m.to.tilt);
      try { win.__HSLIVE.setPos(id, it.cur.pan, it.cur.tilt); } catch (e) { /* tur sedang berpindah */ }
      moved++;
    }
    renderList(); setBusy(false);
    const left = (r.failed || []).length;
    toast(moved ? moved + ' posisi digeser agar tidak saling menimpa' + (left ? '; ' + left + ' pasangan belum terpecahkan' : '') + '. Tinjau di pratinjau, lalu Simpan.' : (left ? left + ' pasangan bertabrakan belum bisa dipecahkan otomatis; geser manual.' : 'Tidak ada yang saling menimpa di panorama ini.'), moved || !left ? 'info' : 'warn');
  }

  function close() {
    if (!modal || !modal.classList.contains('open')) return;
    if (dirtyCount() > 0 && !window.confirm('Ada perubahan yang belum disimpan. Tutup dan buang perubahan itu?')) return;
    if (aim) { cancelAnimationFrame(aimRaf); aim = null; modal.classList.remove('is-aiming'); els.hlAim.hidden = true; }
    seq++; progressEnd(); try { win && win.__HSLIVE && win.__HSLIVE.stop(); } catch (e) { /* abaikan */ }
    els.hlFrame.src = 'about:blank'; win = null; liveWin = null;
    modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('hl-open');
    if (savedOnce) { savedOnce = false; window.location.reload(); }   // kartu Audit dirender server: muat ulang agar memuat hotspot terbaru
  }

  /* Editor Panorama (Audit › sub-tab "Editor Panorama", satu halaman dengan daftar pano.xml):
     tur baru dimuat saat sub-tab dibuka (?view=live / ?tab=panorama langsung terbuka), di panorama ?node= atau panorama pertama.
     "Edit di panorama" di daftar membuka sub-tab ini di panorama itu. Setelah menyimpan di sini, daftar pano.xml dimuat ulang saat dibuka lagi
     (isinya dirender server). Ctrl+S saat sub-tab ini terlihat = Simpan editor ini (bukan daftar). */
  if (INLINE && S.panoramas && S.panoramas.length) {
    let started = false;
    const liveTab = document.querySelector('[data-pano-editor-tab="live"]');
    const want = new URLSearchParams(location.search).get('node') || '';
    const firstNode = () => (S.panoramas.find((p) => p.nodeId === want || p.value === want) || PANOS[0]).nodeId;
    const setView = (live) => { try { const u = new URL(location.href); if (live) u.searchParams.set('view', 'live'); else { u.searchParams.delete('view'); u.searchParams.delete('node'); } u.searchParams.set('tab', 'panorama'); history.replaceState(null, '', u); } catch (e) { /* alamat opsional */ } };
    const listDirtyOk = () => window.cmsPanoEditorDirty !== true || window.confirm('Daftar pano.xml punya perubahan yang belum disimpan. Editor Panorama menyimpan langsung ke pano.xml, jadi simpan daftar dulu agar tidak saling menimpa. Tetap buka Editor Panorama?');
    function showLive(nodeId) {
      if (!started) { started = true; setView(true); open(nodeId || firstNode()); return; }
      setView(true); if (nodeId && nodeId !== node) goto(nodeId);
    }
    window.cmsPanoLive = { show: showLive, isDirty: () => dirtyCount() > 0 };
    if (HOST.offsetParent !== null) showLive();   // sub-tab sudah aktif dari server
    document.addEventListener('click', (e) => {
      const t = e.target.closest && e.target.closest('[data-pano-editor-tab]'); if (!t) return;
      if (t.dataset.panoEditorTab === 'live') { if (HOST.offsetParent === null && !listDirtyOk()) { e.stopImmediatePropagation(); e.preventDefault(); return; } setTimeout(() => showLive(), 0); return; }
      if (HOST.offsetParent === null) return;   // pindah antar-tab daftar
      if (dirtyCount() > 0 && !window.confirm(dirtyCount() + ' perubahan di Editor Panorama belum disimpan. Tetap pindah? Perubahannya tetap ada saat kembali ke sub-tab ini, tetapi belum tersimpan.')) { e.stopImmediatePropagation(); e.preventDefault(); return; }
      if (savedOnce && dirtyCount() === 0) {   // daftar pano.xml dirender sebelum simpan: muat ulang di sub-tab tujuan
        e.stopImmediatePropagation(); e.preventDefault();
        try { const u = new URL(location.href); u.searchParams.delete('node'); u.searchParams.set('tab', 'panorama'); u.searchParams.set('view', t.dataset.panoEditorTab === 'main' ? 'list' : t.dataset.panoEditorTab); location.href = u.toString(); } catch (err) { location.reload(); }
        return;
      }
      setView(false);
    }, true);
    window.addEventListener('keydown', (e) => {   // fase tangkap: mendahului Ctrl+S daftar pano.xml
      if (!shown() || !(e.ctrlKey || e.metaKey) || e.altKey || String(e.key || '').toLowerCase() !== 's') return;
      e.preventDefault(); e.stopImmediatePropagation(); if (!els.hlSave.disabled) save();
    }, true);
    window.addEventListener('beforeunload', (e) => { if (started && dirtyCount() > 0) { e.preventDefault(); e.returnValue = ''; } });
  }
})();
