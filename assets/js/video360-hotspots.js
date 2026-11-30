/* video360-hotspots.js — tab CMS "Video 360" › Hotspot di Panorama.
 * Ikon video 360 (tampilan sama dengan runtime Smart Kit badung-ui js/video360-spots.js) dipasang dan digeser di panorama tur,
 * lalu disimpan ke <project>/assets/360/hotspots.json lewat video360-hotspots-save.php (includes/video360-hotspots.php).
 * Panorama: pano2vr_player.js milik tur dimuat langsung di halaman (pola sama dengan tab URL Lokasi), satu tur per muat halaman;
 * ganti lokasi = muat ulang halaman (?lokasi=&v3node=). Sudut disimpan dalam konvensi hotspot Pano2VR (pan positif = ke kiri). */
(() => {
    'use strict';
    const stateEl = document.getElementById('v3hState'), root = document.getElementById('v3h');
    if (!stateEl || !root) return;
    const S0 = JSON.parse(stateEl.textContent);
    const $ = (selector, scope = root) => scope.querySelector(selector);
    const $$ = (selector, scope = root) => [...scope.querySelectorAll(selector)];
    const el = (tag, cls, text) => { const node = document.createElement(tag); if (cls) node.className = cls; if (text != null) node.textContent = text; return node; };
    const toast = (message, kind = 'success') => { try { (window.cmsToast?.[kind] || window.cmsToast)?.(message); } catch (e) { /* toast opsional */ } };
    const asMap = (value) => JSON.parse(JSON.stringify(value && typeof value === 'object' && !Array.isArray(value) ? value : {}));   // PHP mengirim peta kosong sebagai []
    const LANGS = [['id', 'Indonesia'], ['en', 'English'], ['zh', '中文'], ['ar', 'العربية']];
    const normPan = (value) => Math.round((((value + 180) % 360 + 360) % 360 - 180) * 100) / 100;
    const clampTilt = (value) => Math.round(Math.max(-90, Math.min(90, value)) * 100) / 100;
    const fmtTime = (s) => { s = Math.round(Number(s) || 0); return s > 0 ? Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') : ''; };
    const humanize = (id) => String(id).replace(/[-_]+/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

    const data = { videos: asMap(S0.data?.videos), spots: asMap(S0.data?.spots) };
    Object.keys(data.spots).forEach((k) => { if (!Array.isArray(data.spots[k])) delete data.spots[k]; });
    const videos = new Map((S0.videos || []).map((v) => [v.id, v]));
    const tours = S0.tours || [], tourById = new Map(tours.map((t) => [t.id, t]));
    const LOKASI = S0.mode === 'lokasi';   // tab Video › sub-tab Video 360: lokasi tetap = lokasi CMS yang dibuka
    const tour = tourById.get(S0.selected) || tours[0];
    if (!tour) return;
    const nodeIds = new Set((tour.nodes || []).map((n) => n.id));
    const nodeName = (t, id) => { const n = (t?.nodes || []).find((x) => x.id === id); return n ? (n.name || n.id) : id; };
    const saveButton = $('#v3hSave'), saveLabel = $('.oi-save-label', saveButton), hint = $('#v3hHint');
    let saved = JSON.stringify(data), dirty = false, sel = -1, node = '', thumbBust = {};

    const mine = () => data.spots[tour.id] || [];   // hanya baca; menulis lewat (data.spots[tour.id] ||= [])
    const hereIdx = () => mine().map((s, i) => (s.node === node ? i : -1)).filter((i) => i >= 0);
    const meta = (id) => data.videos[id] || null;
    const titleOf = (id, lang = 'id') => String(meta(id)?.title?.[lang] || (lang === 'id' ? humanize(id) : '')).trim();
    const durOf = (id) => videos.get(id)?.duration || meta(id)?.duration || 0;
    const thumbOf = (id) => {
        const name = meta(id)?.thumb || videos.get(id)?.thumb || 'thumb.webp';
        return S0.thumbBase + encodeURIComponent(id) + '/' + name + (thumbBust[id] ? (name.includes('?') ? '&' : '?') + 'b=' + thumbBust[id] : '');
    };

    function setDirty() {
        // spot kosong dibuang supaya perbandingan "ada perubahan" jujur
        Object.keys(data.spots).forEach((k) => { if (!data.spots[k].length) delete data.spots[k]; });
        dirty = JSON.stringify(data) !== saved;
        saveButton.disabled = !dirty; saveButton.classList.toggle('is-dirty', dirty); saveButton.classList.remove('is-saving'); saveLabel.textContent = 'Simpan';
    }
    window.addEventListener('beforeunload', (event) => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    const leave = (url) => { if (dirty && !window.confirm('Perubahan hotspot Video 360 belum disimpan. Tinggalkan tanpa menyimpan?')) return false; dirty = false; location.href = url; return true; };
    const tourUrl = (tourId, nodeId) => {
        const u = new URL(location.href); u.searchParams.set('tab', LOKASI ? 'video' : 'video360'); u.searchParams.set('lokasi', tourId);
        if (LOKASI) u.searchParams.set('v3sub', '360');
        if (nodeId) u.searchParams.set('v3node', nodeId); else u.searchParams.delete('v3node'); u.hash = 'v3h'; return u.href;
    };

    /* ---------- penanda (DOM sama dengan runtime) ---------- */
    const ICON = '<svg class="bdg-v360__ic" viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
        + '<g class="bdg-v360__orb"><path d="M32 4a28 28 0 1 1-24.25 14" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round"/><path d="M3.2 12.6l4.6 5.6 6.2-3.9" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></g>'
        + '<circle cx="32" cy="32" r="20" fill="#fff"/><path d="M27.5 23.5v17l13.5-8.5z" fill="#1a5cff"/></svg>';
    function fillMarker(box, s) {
        $('.bdg-v360__t', box).textContent = titleOf(s.video);
        $('.bdg-v360__k', box).textContent = 'Video 360°';
        const d = $('.bdg-v360__d', box); d.textContent = fmtTime(durOf(s.video)); d.hidden = !d.textContent;
        const img = $('img', box); const src = thumbOf(s.video); if (img.dataset.src !== src) { img.dataset.src = src; box.classList.remove('no-img'); img.src = src; }
        box.classList.toggle('is-missing', !videos.has(s.video));
    }
    function buildMarker(s, i) {
        const wrap = el('div', 'v3h-hs-root' + (i === sel ? ' is-selected' : '')); wrap.dataset.i = String(i);
        const box = el('div', 'bdg-v360'); box.setAttribute('role', 'button'); box.tabIndex = 0; box.setAttribute('aria-label', 'Hotspot ' + titleOf(s.video) + ' — seret untuk memindahkan');
        box.innerHTML = '<span class="bdg-v360__hd"><b class="bdg-v360__t"></b><small><span class="bdg-v360__k"></span><span class="bdg-v360__d"></span></small></span>'
            + '<span class="bdg-v360__c"><span class="bdg-v360__im"><img alt="" draggable="false"></span><span class="bdg-v360__bk"></span>' + ICON + '</span><span class="bdg-v360__q"></span>';
        $('img', box).addEventListener('error', () => box.classList.add('no-img'));
        fillMarker(box, s);
        box.addEventListener('pointerdown', (event) => beginDrag(event, i));
        box.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); choose(i, true); } });
        wrap.append(box); return wrap;
    }
    const refreshMarkers = () => $$('.v3h-hs-root').forEach((w) => { const s = mine()[+w.dataset.i]; if (s) fillMarker($('.bdg-v360', w), s); });

    /* ---------- panorama ---------- */
    const host = $('#v3hPano'), loading = $('#v3hLoading'), empty = $('#v3hEmpty');
    let player = null, ready = false, dragging = false;
    const showEmpty = (message) => { loading.hidden = true; host.hidden = true; empty.hidden = false; empty.textContent = message; hint.hidden = true; $('.v3h-cross').hidden = true; };
    function renderMarkers() {
        if (!player || !ready || dragging) return;
        try { player.removeHotspots(); } catch (e) { /* belum ada */ }
        for (const i of hereIdx()) { const s = mine()[i]; player.addHotspot('v3h_' + i, s.pan, s.tilt, buildMarker(s, i)); }
    }
    function beginDrag(event, i) {
        if (event.button !== 0 || !ready || dragging) return;
        event.preventDefault(); event.stopPropagation(); choose(i, false);
        const rect = host.getBoundingClientRect(), first = player.getPositionAngles(event.clientX - rect.left, event.clientY - rect.top), s = mine()[i];
        const startPan = s.pan, tiltOffset = s.tilt - Number(first.tilt), x0 = event.clientX, y0 = event.clientY;
        let moved = false;
        dragging = true; player.stopAutorotate?.(); player.setLocked(true);
        const move = (ev) => {
            ev.preventDefault();
            if (!moved && Math.abs(ev.clientX - x0) + Math.abs(ev.clientY - y0) < 4) return;   // klik biasa = pilih saja
            moved = true;
            const area = host.getBoundingClientRect(), angle = player.getPositionAngles(ev.clientX - area.left, ev.clientY - area.top);
            s.pan = normPan(startPan - normPan(Number(angle.pan) - Number(first.pan)));   // pan getPositionAngles terbalik terhadap pan hotspot
            s.tilt = clampTilt(Number(angle.tilt) + tiltOffset);
            player.updateHotspot('v3h_' + i, s.pan, s.tilt);
            hint.textContent = titleOf(s.video) + ' · Pan ' + s.pan.toFixed(1) + '° · Tilt ' + s.tilt.toFixed(1) + '°';
        };
        const end = () => {
            window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', end); window.removeEventListener('pointercancel', end);
            dragging = false; player.setLocked(false);
            if (moved) { setDirty(); renderList(); hint.textContent = 'Posisi ' + titleOf(s.video) + ' diperbarui. Tekan Simpan untuk menerapkannya di tur.'; }
        };
        window.addEventListener('pointermove', move, { passive: false }); window.addEventListener('pointerup', end); window.addEventListener('pointercancel', end);
    }
    function viewSpot(s) { if (!player || !s) return; try { player.setPan(s.pan); player.setTilt(clampTilt(s.tilt + 10)); player.setFov(90); } catch (e) { /* tampilan bawaan */ } }
    function goNode(nodeId, focusIdx) {
        if (!nodeIds.has(nodeId)) return;
        const after = () => { const first = focusIdx ?? hereIdx()[0]; sel = first ?? -1; renderMarkers(); renderList(); if (first != null) viewSpot(mine()[first]); };
        if (node === nodeId && !pendingNode) { after(); return; }
        node = nodeId; nodeSelect.value = nodeId; sel = -1;
        pendingAfter = after; pendingNode = nodeId;
        if (!ready) return;   // pemutar belum siap: dibuka begitu siap
        try { player.openNext('{' + nodeId + '}'); } catch (e) { toast('Panorama ' + nodeId + ' tidak dapat dibuka.', 'error'); }
    }
    let pendingAfter = null, pendingNode = '';
    async function startPlayer() {
        const base = new URL(tour.base, document.baseURI);
        try {
            if (!window.pano2vrPlayer) await new Promise((resolve, reject) => { const script = document.createElement('script'); script.src = new URL('pano2vr_player.js', base).href; script.onload = resolve; script.onerror = () => reject(new Error('pano2vr_player.js tidak dapat dimuat.')); document.head.appendChild(script); });
            const response = await fetch(new URL('pano.xml?v=' + Date.now(), base), { cache: 'no-store' }); if (!response.ok) throw new Error('pano.xml tidak dapat dibaca.');
            const xml = new DOMParser().parseFromString(await response.text(), 'application/xml'); if (xml.querySelector('parsererror')) throw new Error('pano.xml tidak valid.');
            if (!xml.querySelector('panorama[id="' + node + '"]')) throw new Error('Panorama ' + node + ' tidak ada di pano.xml.');
            xml.documentElement.setAttribute('start', node);
            xml.querySelectorAll('hotspots,media,animation,autorotate').forEach((n) => n.remove());
            xml.querySelectorAll('input[leveltileurl],input[previewurl]').forEach((input) => ['leveltileurl', 'previewurl'].forEach((attribute) => { const value = input.getAttribute(attribute); if (value) input.setAttribute(attribute, new URL(value.replace(/^\.\//, ''), base).href); }));
            xml.querySelectorAll('control').forEach((control) => { control.setAttribute('lockedmouse', '0'); control.setAttribute('lockedwheel', '0'); control.setAttribute('lockedkeyboard', '0'); });
            player = new window.pano2vrPlayer('v3hPano'); player.readConfigString(new XMLSerializer().serializeToString(xml));
            player.addListener?.('changenode', () => {
                const cur = String(player.getCurrentNode?.() || '');
                if (pendingNode) {   // menunggu panorama tujuan: event panorama lain (mis. panorama awal yang baru selesai dimuat) diabaikan
                    if (cur !== pendingNode) return;
                    pendingNode = ''; const fn = pendingAfter; pendingAfter = null; window.setTimeout(() => fn?.(), 120); return;
                }
                window.setTimeout(() => { renderMarkers(); renderList(); }, 120);
            });
            window.setTimeout(() => {
                ready = true; loading.hidden = true;
                if (pendingNode) {   // panorama dipilih sebelum pemutar siap
                    if (pendingNode !== String(player.getCurrentNode?.() || '')) { try { player.openNext('{' + pendingNode + '}'); } catch (e) { /* tetap di panorama awal */ } return; }
                    pendingNode = ''; const fn = pendingAfter; pendingAfter = null; fn?.(); return;
                }
                const first = hereIdx()[0]; sel = first ?? -1; renderMarkers(); renderList(); if (first != null) viewSpot(mine()[first]);
            }, 450);
        } catch (error) { showEmpty('Panorama tidak dapat ditampilkan: ' + error.message); }
    }

    /* ---------- pilih lokasi & panorama ---------- */
    const tourSelect = $('#v3hTour'), nodeSelect = $('#v3hNode');
    tourSelect.addEventListener('change', () => { if (!leave(tourUrl(tourSelect.value, ''))) tourSelect.value = tour.id; });
    nodeSelect.addEventListener('change', () => goNode(nodeSelect.value));

    /* ---------- daftar kanan: hotspot di panorama ini ---------- */
    const list = $('#v3hList');
    const videoOptions = (current) => {
        const ids = [...videos.keys()]; if (current && !videos.has(current)) ids.unshift(current);
        return ids.map((id) => { const v = videos.get(id), o = el('option', null, (titleOf(id) || id) + (v ? (v.ready ? '' : ' (belum di-encode)') : ' (folder hilang)')); o.value = id; o.disabled = !v || !v.ready; if (id === current) { o.selected = true; o.disabled = false; } return o; });
    };
    /* daftar kanan: SEMUA video 360 di lokasi ini, dikelompokkan per panorama (panorama yang dibuka paling atas).
       Kartu di panorama lain: klik = buka panorama itu lalu pilih videonya; geser posisinya di panorama setelah terbuka. */
    const nodeThumb = (id) => (tour.nodes || []).find((n) => n.id === id)?.thumb || '';
    function renderList() {
        list.replaceChildren();
        const all = mine();
        $('#v3hHereTitle').textContent = (LOKASI ? 'Video 360 di lokasi ini' : 'Video 360 di ' + tour.name) + (all.length ? ' (' + all.length + ')' : '');
        const badge = document.getElementById('vtCount360'); if (badge) badge.textContent = String(all.length);   // angka di sub-tab tab Video
        if (!all.length) list.append(el('p', 'v3h-none', 'Belum ada video 360 di lokasi ini. Pilih panorama, arahkan ke tempat video direkam, pilih video di atas, lalu tekan Tambah.'));
        else if (!hereIdx().length) list.append(el('p', 'v3h-none v3h-none-here', 'Panorama “' + nodeName(tour, node) + '” belum punya video 360. Klik video di bawah untuk membuka panoramanya.'));
        const order = (tour.nodes || []).map((n) => n.id), groups = new Map();
        all.forEach((s, i) => { if (!groups.has(s.node)) groups.set(s.node, []); groups.get(s.node).push(i); });
        const rank = (id) => (id === node ? -1 : (order.indexOf(id) + 1 || 1e6));
        for (const nodeId of [...groups.keys()].sort((a, b) => rank(a) - rank(b))) {
            const grp = el('section', 'v3h-grp' + (nodeId === node ? ' is-here' : ''));
            const gh = el('button', 'v3h-grp-head'); gh.type = 'button'; gh.dataset.node = nodeId; gh.title = nodeId === node ? 'Panorama yang sedang dibuka' : 'Buka panorama ini';
            const th = nodeThumb(nodeId); if (th) { const gi = el('img'); gi.alt = ''; gi.src = th; gi.addEventListener('error', () => gi.remove()); gh.append(gi); }
            const gt = el('span'); gt.append(el('b', null, nodeName(tour, nodeId)), el('small', null, (nodeId === node ? 'Sedang dibuka' : 'Buka panorama') + ' · ' + groups.get(nodeId).length + ' video'));
            gh.append(gt); grp.append(gh);
            for (const i of groups.get(nodeId)) grp.append(buildCard(i));
            list.append(grp);
        }
        renderDetail(); renderAll(); fillAdd();
    }
    function buildCard(i) {
            const s = mine()[i], on = i === sel && s.node === node, missing = !videos.has(s.video);
            const card = el('article', 'v3h-card' + (on ? ' is-selected' : '') + (missing ? ' is-missing' : '')); card.dataset.i = String(i);
            const head = el('header'); const im = el('img'); im.alt = ''; im.src = thumbOf(s.video); im.addEventListener('error', () => im.classList.add('no-img'));
            const tt = el('div'); tt.append(el('strong', null, titleOf(s.video)), el('small', null, s.video + (fmtTime(durOf(s.video)) ? ' · ' + fmtTime(durOf(s.video)) : '')));
            head.append(im, tt); card.append(head);
            // posisi + Fokus/Hapus di bawah judul
            const foot = el('div', 'v3h-foot'); foot.append(el('span', 'v3h-pos', 'Pan ' + s.pan.toFixed(1) + '° · Tilt ' + s.tilt.toFixed(1) + '°'));
            const acts = el('span', 'v3h-actions'); const fo = el('button', 'v3h-text', 'Fokus'); fo.type = 'button'; fo.dataset.act = 'focus'; const del = el('button', 'v3h-text is-danger', 'Hapus'); del.type = 'button'; del.dataset.act = 'del';
            acts.append(fo, del); foot.append(acts); card.append(foot);
            if (missing) card.append(el('p', 'v3h-miss', 'Folder video “' + s.video + '” tidak ada di assets/360/videos. Ganti videonya atau hapus hotspot ini sebelum Simpan.'));
            return card;
    }
    /* panel "Atur video ini" di bawah daftar: daftar tetap ringkas (semua video terlihat), pengaturan video terpilih di sini */
    const detail = $('#v3hDetail');
    function renderDetail() {
        if (!detail) return;
        detail.replaceChildren();
        const s = mine()[sel]; if (!s || s.node !== node) return;
        const i = sel, missing = !videos.has(s.video);
        const card = el('section', 'v3h-card v3h-detail is-selected' + (missing ? ' is-missing' : '')); card.dataset.i = String(i);
        card.append(el('h4', 'v3h-detail-title', 'Atur video: ' + titleOf(s.video)));
        {
                const vl = el('label', 'v3h-field'); vl.append(el('span', null, 'Video')); const vs = el('select'); vs.dataset.f = 'video'; vs.append(...videoOptions(s.video)); vl.append(vs); card.append(vl);
                const fs = el('fieldset', 'v3h-titles'); fs.append(el('legend', null, 'Judul video (dipakai semua hotspot video ini)'));
                LANGS.forEach(([code, label]) => { const l = el('label'); l.append(el('span', null, label)); const inp = el('input'); inp.type = 'text'; inp.maxLength = 140; inp.dataset.lang = code; inp.value = titleOf(s.video, code); if (code === 'ar') inp.dir = 'rtl'; inp.placeholder = code === 'id' ? humanize(s.video) : 'Kosong = pakai judul Indonesia'; l.append(inp); fs.append(l); });
                card.append(fs);
                // tutup perekam di titik bawah video (pemutar assets/360/player membaca videos.<id>.nadir)
                const nz = el('div', 'v3h-nadir'); const nv = meta(s.video)?.nadir; const cur = Number.isFinite(+nv) && nv !== '' && nv != null ? +nv : 25;
                const nl = el('label'); nl.append(el('span', null, 'Tutup perekam di bawah video'));
                const rg = el('input'); rg.type = 'range'; rg.min = '0'; rg.max = '60'; rg.step = '1'; rg.value = String(cur); rg.dataset.f = 'nadir'; rg.disabled = missing; nl.append(rg);
                const out = el('output', 'v3h-nadir-val', cur ? cur + '°' + (nv == null ? ' (bawaan)' : '') : 'Tanpa tutup');
                const pv = el('button', 'v3h-text', 'Pratinjau video'); pv.type = 'button'; pv.dataset.act = 'preview'; pv.disabled = missing || !videos.get(s.video)?.ready;
                nz.append(nl, out, pv, el('small', null, 'Lingkaran di titik bawah video menutupi perekam atau tripod. Geser sampai orangnya tidak terlihat saat menunduk di pratinjau. 0 = tanpa tutup.'));
                card.append(nz);
                const th = el('div', 'v3h-thumb'); const big = el('img'); big.alt = 'Thumbnail ' + titleOf(s.video); big.src = thumbOf(s.video); big.addEventListener('error', () => big.classList.add('no-img'));
                const tb = el('div'); const up = el('button', 'v3h-text', 'Ganti thumbnail'); up.type = 'button'; up.dataset.act = 'thumb'; up.disabled = missing;
                const file = el('input'); file.type = 'file'; file.accept = 'image/png,image/jpeg,image/webp'; file.hidden = true; file.dataset.f = 'thumbfile';
                tb.append(up, el('small', null, 'Dipotong 16:10 dan diperkecil ke 640×400.'), file); th.append(big, tb); card.append(th);
        }
        detail.append(card);
    }
    function choose(i, focus) {
        const s = mine()[i]; if (!s) return;
        if (s.node !== node) { goNode(s.node, i); return; }   // video di panorama lain: buka panoramanya dulu (lalu terpilih & diarahkan ke ikonnya)
        sel = i;
        $$('.v3h-hs-root').forEach((w) => w.classList.toggle('is-selected', +w.dataset.i === i));
        renderList();
        if (focus) viewSpot(mine()[i]);
        $('.v3h-card.is-selected', list)?.scrollIntoView({ block: 'nearest' });
    }
    const side = $('.v3h-side');   // kartu daftar & panel "Atur video ini" memakai pendengar yang sama (data-i = indeks hotspot)
    side.addEventListener('click', async (event) => {
        const gh = event.target.closest('.v3h-grp-head'); if (gh) { goNode(gh.dataset.node); return; }
        const card = event.target.closest('.v3h-card'); if (!card) return;
        const i = +card.dataset.i, s = mine()[i];
        const button = event.target.closest('button[data-act]');
        if (!button) { if (!card.classList.contains('v3h-detail') && !event.target.closest('input,select,label,fieldset')) choose(i, false); return; }
        if (button.dataset.act === 'focus') { choose(i, true); return; }
        if (button.dataset.act === 'del') {
            if (!window.confirm('Hapus hotspot “' + titleOf(s.video) + '” dari panorama ini? Perubahan berlaku setelah Simpan.')) return;
            mine().splice(i, 1); sel = -1; setDirty(); renderMarkers(); renderList(); return;
        }
        if (button.dataset.act === 'thumb') $('input[data-f="thumbfile"]', card).click();
        if (button.dataset.act === 'preview') {   // pemutar asli dengan besar tutup yang sedang diatur (?nadir=), belum perlu Simpan
            const nv = meta(s.video)?.nadir, u = new URL(S0.thumbBase + '../player/index.html', document.baseURI);
            u.searchParams.set('video', s.video); u.searchParams.set('autoplay', '1'); u.searchParams.set('nadir', String(Number.isFinite(+nv) && nv != null ? +nv : 25));
            window.open(u.href, '_blank', 'noopener');
        }
    });
    side.addEventListener('change', async (event) => {
        const card = event.target.closest('.v3h-card'); if (!card) return; const s = mine()[+card.dataset.i];
        if (event.target.dataset.f === 'video') { s.video = event.target.value; ensureMeta(s.video); setDirty(); renderMarkers(); renderList(); return; }
        if (event.target.dataset.f === 'thumbfile' && event.target.files?.[0]) await uploadThumb(s.video, event.target.files[0]);
    });
    side.addEventListener('input', (event) => {
        const rg = event.target.closest('input[data-f="nadir"]');
        if (rg) {
            const s = mine()[+rg.closest('.v3h-card').dataset.i], v = Math.max(0, Math.min(60, parseInt(rg.value, 10) || 0));
            ensureMeta(s.video).nadir = v; setDirty();
            const out = $('.v3h-nadir-val', rg.closest('.v3h-card')); if (out) out.textContent = v ? v + '°' : 'Tanpa tutup';
            return;
        }
        const inp = event.target.closest('input[data-lang]'); if (!inp) return;
        const s = mine()[+inp.closest('.v3h-card').dataset.i], m = ensureMeta(s.video), v = inp.value.replace(/\s+/g, ' ');
        m.title = m.title || {};
        if (v.trim()) m.title[inp.dataset.lang] = v.trim(); else delete m.title[inp.dataset.lang];
        setDirty(); refreshMarkers();
        if (inp.dataset.lang === 'id') {
            const strong = $('.v3h-card.is-selected header strong', list); if (strong) strong.textContent = titleOf(s.video);
            const head = $('.v3h-detail-title', detail); if (head) head.textContent = 'Atur video: ' + titleOf(s.video);
        }
        renderAll();
    });
    function ensureMeta(id) { if (!data.videos[id]) data.videos[id] = { title: { id: humanize(id) } }; if (!data.videos[id].title) data.videos[id].title = { id: humanize(id) }; return data.videos[id]; }

    /* ---------- tambah ---------- */
    const addVideo = $('#v3hAddVideo');
    let addTouched = false;
    addVideo.addEventListener('change', () => { addTouched = true; });
    function fillAdd() {   // dipanggil tiap daftar digambar ulang: pilihan pengguna dipertahankan
        const prev = addVideo.value;
        addVideo.replaceChildren();
        const ready = [...videos.values()].filter((v) => v.ready);
        if (!ready.length) { const o = el('option', null, 'Belum ada video siap putar'); o.value = ''; addVideo.append(o); addVideo.disabled = true; return; }
        const here = new Set(hereIdx().map((i) => mine()[i].video));
        ready.forEach((v) => { const o = el('option', null, titleOf(v.id) + (here.has(v.id) ? ' (sudah ada di sini)' : '')); o.value = v.id; addVideo.append(o); });
        const fresh = ready.find((v) => !here.has(v.id));
        addVideo.value = addTouched && ready.some((v) => v.id === prev) ? prev : (fresh || ready[0]).id;
    }
    $('#v3hAdd').addEventListener('submit', (event) => {
        event.preventDefault();
        if (!ready || !player) return toast('Panorama belum siap.', 'warn');
        const id = addVideo.value; if (!id) return toast('Pilih video dulu.', 'warn');
        let pan = normPan(Number(player.getPan()) || 0), tilt = clampTilt(Number(player.getTilt()) || 0);   // tepat di tanda + (titik gagang; kartu di atasnya)
        // jangan menumpuk tepat di atas hotspot lain di panorama ini
        for (let k = 0; k < 8 && hereIdx().some((i) => Math.abs(normPan(mine()[i].pan - pan)) < 6 && Math.abs(mine()[i].tilt - tilt) < 6); k++) pan = normPan(pan - 9);
        (data.spots[tour.id] = data.spots[tour.id] || []).push({ node, video: id, pan, tilt });
        ensureMeta(id); sel = mine().length - 1; setDirty(); renderMarkers(); renderList(); fillAdd();
        hint.textContent = titleOf(id) + ' ditambahkan. Seret ikonnya ke tempat video direkam, lalu tekan Simpan.';
        $('.v3h-card.is-selected', list)?.scrollIntoView({ block: 'nearest' });
    });

    /* ---------- semua hotspot (semua lokasi) ---------- */
    function renderAll() {
        const box = $('#v3hAll'); if (!box) return;   // mode lokasi: tanpa daftar lintas lokasi
        box.replaceChildren(); let total = 0;
        const ids = Object.keys(data.spots).sort((a, b) => (tourById.get(a)?.name || a).localeCompare(tourById.get(b)?.name || b));
        for (const tid of ids) {
            const t = tourById.get(tid), items = data.spots[tid] || []; if (!items.length) continue; total += items.length;
            const group = el('div', 'v3h-all-group' + (tid === tour.id ? ' is-current' : '')); group.append(el('strong', null, t?.name || tid));
            items.forEach((s, i) => {
                const b = el('button', 'v3h-all-row' + (tid === tour.id && s.node === node ? ' is-here' : '')); b.type = 'button'; b.dataset.tour = tid; b.dataset.node = s.node; b.dataset.i = String(i);
                b.append(el('span', null, nodeName(t, s.node)), el('small', null, titleOf(s.video)));
                group.append(b);
            });
            box.append(group);
        }
        if (!total) box.append(el('p', 'v3h-none', 'Belum ada hotspot Video 360 di tur mana pun.'));
        $('#v3hAllCount').textContent = String(total);
    }
    $('#v3hAll')?.addEventListener('click', (event) => {
        const b = event.target.closest('.v3h-all-row'); if (!b) return;
        if (b.dataset.tour !== tour.id) { leave(tourUrl(b.dataset.tour, b.dataset.node)); return; }
        const i = +b.dataset.i;
        if (b.dataset.node === node) { choose(i, true); return; }
        goNode(b.dataset.node, i);
    });

    /* ---------- thumbnail: dipotong 16:10, 640x400, WebP bila peramban mendukung ---------- */
    async function uploadThumb(id, file) {
        if (!/^image\/(png|jpeg|webp)$/.test(file.type)) return toast('Pilih gambar PNG, JPG, atau WebP.', 'error');
        try {
            const bmp = await createImageBitmap(file);
            if (bmp.width < 160 || bmp.height < 100) throw new Error('Gambar terlalu kecil (min. 160×100).');
            const W = 640, H = 400, c = document.createElement('canvas'); c.width = W; c.height = H;
            const k = Math.max(W / bmp.width, H / bmp.height), sw = W / k, sh = H / k;
            c.getContext('2d').drawImage(bmp, (bmp.width - sw) / 2, (bmp.height - sh) / 2, sw, sh, 0, 0, W, H);
            let image = c.toDataURL('image/webp', 0.84); if (!image.startsWith('data:image/webp')) image = c.toDataURL('image/jpeg', 0.86);
            const result = await post({ action: 'thumb', video: id, image });
            ensureMeta(id).thumb = result.thumb; thumbBust[id] = Date.now();
            const v = videos.get(id); if (v) v.thumb = String(result.thumb).split('?')[0];
            setDirty(); renderMarkers(); renderList(); toast(result.message || 'Thumbnail diganti.');
        } catch (error) { toast(error.message || 'Thumbnail gagal diunggah.', 'error'); }
    }

    /* ---------- simpan ---------- */
    async function post(body) {
        const response = await fetch(S0.saveUrl || 'video360-hotspots-save.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: S0.csrf, ...body }) });
        let result = null; try { result = await response.json(); } catch (e) { /* bukan JSON */ }
        if (!response.ok || !result?.success) throw new Error(result?.message || ('Gagal (HTTP ' + response.status + ').'));
        return result;
    }
    async function save() {
        if (!dirty || saveButton.classList.contains('is-saving')) return;
        const missing = Object.entries(data.spots).flatMap(([t, l]) => l.filter((s) => !videos.has(s.video)).map((s) => (tourById.get(t)?.name || t) + ' › ' + nodeName(tourById.get(t), s.node)));
        if (missing.length) return toast('Ada hotspot dengan video yang tidak ada: ' + missing.join(', ') + '. Ganti videonya atau hapus dulu.', 'error');
        saveButton.classList.add('is-saving'); saveButton.disabled = true; saveLabel.textContent = 'Menyimpan…';
        try {
            const result = await post({ action: 'save', data });
            data.videos = asMap(result.data?.videos); data.spots = asMap(result.data?.spots);
            saved = JSON.stringify(data); setDirty(); renderMarkers(); renderList(); toast(result.message || 'Tersimpan.');
        } catch (error) { saveButton.classList.remove('is-saving'); saveButton.disabled = false; saveLabel.textContent = 'Simpan'; toast(error.message, 'error'); }
    }
    saveButton.addEventListener('click', save);
    document.addEventListener('keydown', (event) => { if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 's' && root.isConnected) { event.preventDefault(); save(); } });

    /* ---------- mulai ---------- */
    const firstSpotNode = mine().find((s) => nodeIds.has(s.node))?.node;
    node = nodeIds.has(S0.node) ? S0.node : (firstSpotNode || (nodeIds.has(tour.start) ? tour.start : (tour.nodes?.[0]?.id || '')));
    nodeSelect.value = node;
    fillAdd(); renderList();
    // player baru dibuat saat panelnya terlihat (sub-tab Video 360 di tab Video awalnya tersembunyi: pemutar di wadah 0 px tidak bisa diukur)
    let started = false;
    const visible = () => host.clientWidth > 0 && host.clientHeight > 0;
    const startWhenVisible = () => { if (started || !visible()) return; started = true; if (!node) showEmpty('Tur ini tidak punya panorama.'); else startPlayer(); };
    document.addEventListener('v3h:show', () => { requestAnimationFrame(() => { startWhenVisible(); window.dispatchEvent(new Event('resize')); }); });   // tampil lagi: pemutar menyesuaikan ukuran
    if (window.ResizeObserver) new ResizeObserver(startWhenVisible).observe(host);
    startWhenVisible();
    window.__v3h = { data, get node() { return node; }, get sel() { return sel; }, get dirty() { return dirty; }, goNode, save, player: () => player };
})();
