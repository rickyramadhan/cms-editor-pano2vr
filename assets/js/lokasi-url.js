/* lokasi-url.js — tab CMS "URL Lokasi": daftar URL tur tiap lokasi + hotspot "lokasi terdekat" yang bisa digeser di panorama drone.
 * Data: hotspot tiap tur di pano.xml tur itu (<gvnearby>), Daftar URL di assets/main-loader/lokasi-database.js; keduanya disimpan lewat
 * lokasi-url-save.php (lokasiStoreWrite). Runtime: smart-kit/frontends/badung-ui/js/nearby-locs.js
 * (rumus posisi awal defaultPos HARUS sama dengan berkas itu). Judul tujuan ikut masuk ke Audit › Terjemahan (pano.xml). */
(() => {
    'use strict';
    const stateEl = document.getElementById('lkuState'), root = document.getElementById('lku');
    if (!stateEl || !root) return;
    const S0 = JSON.parse(stateEl.textContent);
    const $ = (selector, scope = root) => scope.querySelector(selector);
    const $$ = (selector, scope = root) => [...scope.querySelectorAll(selector)];
    const el = (tag, cls, text) => { const node = document.createElement(tag); if (cls) node.className = cls; if (text != null) node.textContent = text; return node; };
    const toast = (message, kind = 'success') => { try { (window.cmsToast?.[kind] || window.cmsToast)?.(message); } catch (e) { /* toast opsional */ } };

    // PHP mengirim peta kosong sebagai [] (bukan {}); array kosong menelan properti yang ditambahkan lalu hilang saat JSON.stringify, jadi selalu dijadikan objek
    const asMap = (value) => JSON.parse(JSON.stringify(value && typeof value === 'object' && !Array.isArray(value) ? value : {}));
    const db = { locations: asMap(S0.db?.locations), links: asMap(S0.db?.links), base: String(S0.db?.base || '') };
    const tours = new Set((S0.tours || []).map(String)), selected = String(S0.selected || ''), drone = S0.drone || {};
    const baseUrl = S0.tourBase ? new URL(S0.tourBase, document.baseURI) : null;
    const saveButton = $('#lkuSave'), saveLabel = $('.oi-save-label', saveButton);
    const LIST_ONLY = root.dataset.listOnly === '1';   // Panorama Editor › URL Lokasi: tanpa pratinjau drone; hotspot lokasi terdekat milik Editor Panorama (tidak dikirim saat Simpan)
    let saved = JSON.stringify(db), dirty = false, selLink = 0, rescanBadge = () => {};
    let tourHs = [], selTour = '', skinOk = false, showTour = true;   // hotspot tur (pano.xml) di panorama drone; lihat blok "hotspot tur" di bawah

    /* ---------- posisi awal (sama dengan nearby-locs.js) ---------- */
    const DEF_SPREAD = 42, DEF_TILT = -12;
    const normPan = (value) => Math.round((((value + 180) % 360 + 360) % 360 - 180) * 100) / 100;
    const defaultPos = (i, n, base) => ({ pan: normPan((Number(base) || 0) + (i - (n - 1) / 2) * DEF_SPREAD), tilt: DEF_TILT });
    const myLinks = () => db.links[selected] || [];   // hanya membaca: tidak boleh membuat entri kosong (itu membuat Simpan menyala tanpa perubahan)
    const posOf = (i) => { const l = myLinks()[i]; return Number.isFinite(+l.pan) && Number.isFinite(+l.tilt) && l.pan != null && l.tilt != null ? { pan: +l.pan, tilt: +l.tilt, custom: true } : { ...defaultPos(i, myLinks().length, drone.pan), custom: false }; };
    const nameOf = (id) => db.locations[id]?.name || (id === selected ? String(S0.selectedName || '') : '') || id;
    const fresh = new Set();   // id lokasi yang baru ditambahkan di sesi ini dan belum disimpan (id-nya masih boleh mengikuti judul/URL)
    const slug = (text) => String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    const fmtDist = (km) => String(km || '').trim();

    function setDirty() {
        dirty = JSON.stringify(db) !== saved || tourDirty();   // + hotspot tur yang digeser (ditulis ke pano.xml)
        saveButton.disabled = !dirty;
        saveButton.classList.toggle('is-dirty', dirty);   // titik kuning di tombol, sama dengan tombol Simpan di tab Object Informasi
        saveLabel.textContent = 'Simpan';
        saveButton.classList.remove('is-saving');
    }
    window.addEventListener('beforeunload', (event) => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });

    /* ---------- sub-tab ---------- */
    $$('[data-lku-pane]').forEach((button) => button.addEventListener('click', () => {
        const pane = button.dataset.lkuPane;
        $$('[data-lku-pane]').forEach((b) => { const on = b === button; b.classList.toggle('is-on', on); b.setAttribute('aria-selected', String(on)); });
        $('#lkuPaneHs').hidden = pane !== 'hs'; $('#lkuPaneUrl').hidden = pane !== 'url';
        if (pane === 'hs') window.dispatchEvent(new Event('resize'));
    }));

    /* ---------- terjemahan pano.xml tur ini (hanya baca; ditulis server saat Simpan) ---------- */
    let panoXml = null, trLangs = [], trMap = {};
    function readTranslations() {
        trLangs = []; trMap = {};
        const node = panoXml?.querySelector('masternode > translations > json'); if (!node) return;
        try { const d = JSON.parse(node.textContent); trLangs = (d.languages || []).map((code) => String(code).split('-')[0].toUpperCase()); trMap = d.translations || {}; } catch (e) { /* tanpa terjemahan */ }
    }
    const trChips = (name) => {
        const box = el('div', 'lku-tr'); box.append(el('span', 'lku-tr-label', 'Terjemahan'));
        const row = trMap[name];
        (trLangs.length ? trLangs : ['EN', 'ZH', 'AR']).forEach((code, index) => { const ok = !!(row && String(row[index] || '').trim()); const chip = el('span', 'lku-chip ' + (ok ? 'is-ok' : 'is-miss'), code); chip.title = ok ? code + ': ' + row[index] : code + ': belum diisi'; box.append(chip); });
        if (!row) box.append(el('span', 'lku-tr-new', 'masuk daftar saat Simpan'));
        return box;
    };

    /* ---------- daftar hotspot di sisi kanan ---------- */
    const linksBox = $('#lkuLinks');
    function renderLinks() {
        linksBox.replaceChildren();
        const list = myLinks();
        $('#lkuSideTitle').textContent = 'Hotspot di ' + nameOf(selected);
        if (!list.length) { linksBox.append(el('p', 'lku-none', 'Belum ada hotspot untuk lokasi ini. Isi nama, URL, menit, dan jarak di atas lalu tekan Tambah; posisinya bisa digeser di panorama drone.')); return; }
        list.forEach((lk, i) => {
            const pos = posOf(i), card = el('article', 'lku-link' + (i === selLink ? ' is-selected' : '') + (lk.hidden ? ' is-hidden' : '')); card.dataset.i = String(i);
            const head = el('header'); head.append(el('span', 'lku-badge', String(i + 1)), el('strong', null, nameOf(lk.to)));
            const eye = el('button', 'lku-icon'); eye.type = 'button'; eye.dataset.act = 'hide'; eye.title = lk.hidden ? 'Hotspot disembunyikan di tur — klik untuk menampilkan' : 'Sembunyikan hotspot ini di tur'; eye.setAttribute('aria-pressed', String(!!lk.hidden)); eye.textContent = lk.hidden ? 'Tampilkan' : 'Sembunyikan';
            head.append(eye); card.append(head);
            const fields = el('div', 'lku-fields');
            const mk = (label, field, attrs) => { const wrap = el('label'); wrap.append(el('span', null, label)); const input = el('input'); input.dataset.f = field; Object.assign(input, attrs); wrap.append(input); return wrap; };
            fields.append(mk('Menit', 'min', { type: 'number', min: '0', max: '999', value: String(lk.min ?? 0) }), mk('Jarak', 'km', { type: 'text', value: fmtDist(lk.km), placeholder: '1.5 km' }));
            card.append(fields, trChips(nameOf(lk.to)));
            const foot = el('div', 'lku-foot'); foot.append(el('span', 'lku-pos', (pos.custom ? '' : 'Otomatis · ') + 'Pan ' + pos.pan.toFixed(1) + '° · Tilt ' + pos.tilt.toFixed(1) + '°'));
            const reset = el('button', 'lku-text'); reset.type = 'button'; reset.dataset.act = 'reset'; reset.textContent = 'Atur ulang posisi'; reset.disabled = !pos.custom; const del = el('button', 'lku-text is-danger'); del.type = 'button'; del.dataset.act = 'del'; del.textContent = 'Hapus'; del.title = 'Hapus hotspot ini'; const acts = el('span', 'lku-actions'); acts.append(reset, del); foot.append(acts); card.append(foot);
            card.addEventListener('click', (event) => { if (event.target.closest('button,input')) return; choose(i); });
            linksBox.append(card);
        });
    }
    linksBox.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-act]'); if (!button) return;
        const i = +button.closest('.lku-link').dataset.i, lk = myLinks()[i];
        if (button.dataset.act === 'hide') { if (lk.hidden) delete lk.hidden; else lk.hidden = true; }
        if (button.dataset.act === 'reset') { delete lk.pan; delete lk.tilt; }
        if (button.dataset.act === 'del') {
            if (!window.confirm('Hapus hotspot ke “' + nameOf(lk.to) + '” dari lokasi ini? Perubahan berlaku setelah Simpan.')) return;
            myLinks().splice(i, 1); selLink = Math.max(0, Math.min(selLink, myLinks().length - 1)); fillAddSelect();
        }
        setDirty(); renderLinks(); renderMarkers();
    });
    linksBox.addEventListener('input', (event) => {
        const input = event.target.closest('input[data-f]'); if (!input) return;
        const lk = myLinks()[+input.closest('.lku-link').dataset.i];
        if (input.dataset.f === 'min') lk.min = Math.max(0, Math.min(999, parseInt(input.value, 10) || 0)); else lk.km = input.value;
        setDirty(); refreshMarkerText();
    });
    function choose(i) { selLink = i; $$('.lku-link', linksBox).forEach((card) => card.classList.toggle('is-selected', +card.dataset.i === i)); $$('.lku-hs-root').forEach((node) => node.classList.toggle('is-selected', +node.dataset.i === i)); }

    /* ---------- tambah hotspot ke lokasi yang sedang dibuka: nama + URL + menit + jarak ---------- */
    const addForm = $('#lkuAdd'), addName = $('#lkuAddName'), addUrl = $('#lkuAddUrl'), addMin = $('#lkuAddMin'), addKm = $('#lkuAddKm'), addNote = $('#lkuAddNote'), addNames = $('#lkuAddNames');
    const KM_RE = /^[\d.,]+\s*(km|m)?$/i, URL_RE = /^(\/(?!\/)[A-Za-z0-9._~%!$&'()*+,;=:@\/-]*|(https?:\/\/)?[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9-]+)+(?::\d{2,5})?(?:[/?#]\S*)?)$/i;   // /id-lokasi (server yang sama) atau alamat lengkap
    const findByName = (text) => { const key = String(text || '').trim().toLowerCase(); return key ? (Object.keys(db.locations).find((id) => String(db.locations[id].name || '').trim().toLowerCase() === key) || '') : ''; };
    function syncAddFields() {   // nama yang sudah ada di Daftar URL: URL ikut terisi (dikunci); nama baru: URL diisi di sini
        const id = findByName(addName.value), loc = id ? db.locations[id] : null;
        addUrl.placeholder = '/nama-lokasi';
        if (loc && String(loc.url || '').trim()) { addUrl.value = loc.url; addUrl.disabled = true; addNote.textContent = 'Lokasi ini sudah ada di Daftar URL. URL-nya diubah di tab Daftar URL.'; return; }
        if (addUrl.disabled) addUrl.value = '';
        addUrl.disabled = false;
        addNote.textContent = loc ? 'URL lokasi ini di Daftar URL masih kosong. Isi di sini.' : (addName.value.trim() ? 'Lokasi baru: otomatis ditambahkan ke Daftar URL.' : '');
    }
    function fillAddSelect() {   // saran nama: lokasi di Daftar URL yang belum jadi tujuan dan bukan lokasi ini
        const used = new Set(myLinks().map((l) => l.to)); used.add(selected);
        addNames.replaceChildren(...Object.entries(db.locations).filter(([id]) => !used.has(id)).map(([id, loc]) => { const option = document.createElement('option'); option.value = loc.name || id; return option; }));
        syncAddFields();
    }
    addName.addEventListener('input', syncAddFields);
    addForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const name = addName.value.trim(), km = addKm.value.trim(), url = addUrl.value.trim();
        const fail = (message, field, kind = 'error') => { toast(message, kind); field.focus(); };
        if (!name) return fail('Isi nama lokasi tujuan dulu.', addName, 'warn');
        let to = findByName(name);
        if (to === selected) return fail('Tidak bisa menambah hotspot ke lokasi ini sendiri.', addName);
        if (to && myLinks().some((l) => l.to === to)) return fail('Sudah ada hotspot ke “' + nameOf(to) + '”.', addName);
        const needUrl = !to || !String(db.locations[to].url || '').trim();
        if (needUrl && !url) return fail('Isi URL lokasi tujuan.', addUrl, 'warn');
        if (needUrl && !URL_RE.test(url)) return fail('URL tidak valid. Contoh: /nama-lokasi', addUrl);
        if (km && !KM_RE.test(km)) return fail('Jarak tidak valid. Contoh: 1.5 km atau 900 m.', addKm);
        let created = false;
        if (!to) {
            to = deriveId({ name, url });
            if (!to) return fail('ID lokasi tidak bisa dibuat dari nama dan URL itu. Pakai huruf atau angka.', addName);
            if (to === selected) return fail('URL itu mengarah ke lokasi ini sendiri.', addUrl);
            if (to in db.locations) return fail('ID “' + to + '” sudah dipakai oleh “' + nameOf(to) + '”. Ketik nama persis itu, atau ubah ujung URL.', addUrl);
            db.locations[to] = { name, url }; fresh.add(to); created = true;
        } else if (needUrl) db.locations[to].url = url;   // lokasi lama yang URL-nya masih kosong
        if (!(selected in db.locations)) {   // lokasi sumber harus ada di daftar agar hotspotnya bisa disimpan
            db.locations[selected] = { name: String(S0.selectedName || selected), url: '' };
            toast('Lokasi ini otomatis ditambahkan ke Daftar URL. Isi URL-nya di tab Daftar URL supaya hotspot dari lokasi lain bisa menuju ke sini.', 'info');
            created = true;
        }
        (db.links[selected] = db.links[selected] || []).push({ to, min: Math.max(0, Math.min(999, parseInt(addMin.value, 10) || 0)), km });
        selLink = myLinks().length - 1; addName.value = ''; addUrl.value = ''; addUrl.disabled = false; addMin.value = ''; addKm.value = '';
        setDirty(); fillAddSelect(); renderLinks(); renderMarkers(); if (created || needUrl) renderRows();
        hint.textContent = nameOf(to) + ' ditambahkan. Seret di panorama untuk mengatur posisinya, lalu tekan Simpan.';
        $('.lku-link.is-selected', linksBox)?.scrollIntoView({ block: 'nearest' });
    });

    /* ---------- panorama drone + penanda yang bisa digeser ---------- */
    const stage = $('#lkuStage'), host = $('#lkuPano'), loading = $('#lkuLoading'), empty = $('#lkuEmpty'), hint = $('#lkuHint');
    let player = null, ready = false, dragging = false, locD = 0;   // locD = jarak 3D kartu lokasi = jarak fokus pada pandangan awal drone (sama dengan nearby-locs.js › measure3d)
    const showEmpty = (message) => { loading.hidden = true; host.hidden = true; empty.hidden = false; empty.textContent = message; hint.hidden = true; };
    const markerText = (lk) => [Number(lk.min) > 0 ? 'est. ' + lk.min + ' mnt' : '', fmtDist(lk.km)].filter(Boolean).join(' | ');   // sama dengan runtime: yang belum diisi tidak ditampilkan
    function buildMarker(lk, i) {
        const wrap = el('div', 'lku-hs-root' + (lk.hidden ? ' is-off' : '') + (i === selLink ? ' is-selected' : '')); wrap.dataset.i = String(i);
        const a = el('div', 'bdg-loc'); a.setAttribute('role', 'button'); a.tabIndex = 0;
        a.innerHTML = '<span class="bdg-loc__box"><span class="bdg-loc__t"><b></b><small></small></span><span class="bdg-loc__ph"><img alt="" draggable="false"></span></span><span class="bdg-loc__ln"></span><span class="bdg-loc__dot"></span>';
        $('b', a).textContent = nameOf(lk.to); $('small', a).textContent = markerText(lk);
        const img = $('img', a); img.addEventListener('error', () => a.classList.add('no-img')); if (baseUrl) img.src = new URL('../' + encodeURIComponent(lk.to) + '/preview.jpg', baseUrl).href;
        const badge = el('span', 'lku-pin-no', String(i + 1)); a.append(badge);
        a.addEventListener('pointerdown', (event) => beginDrag(event, i));
        wrap.append(a); return wrap;
    }
    function refreshMarkerText() { $$('.lku-hs-root').forEach((node) => { const lk = myLinks()[+node.dataset.i]; if (lk) $('small', node).textContent = markerText(lk); }); }
    function renderMarkers() {
        if (!player || !ready || dragging) return;
        player.removeHotspots();
        myLinks().forEach((lk, i) => { const p = posOf(i); player.addHotspot('lku_' + i, p.pan, p.tilt, buildMarker(lk, i)); if (locD > 0) use3d('lku_' + i, locD); });   // 3D menempel seperti di tur
        // hotspot tur ditambahkan SESUDAH penanda lokasi: pemutar menyisipkan hotspot baru paling depan di DOM (= paling bawah), jadi penanda lokasi tetap di atasnya.
        // Di scene udara, jarak 3D hotspot tur juga memakai locD (sama dengan shell.html › syncAir3d) agar ukuran pratinjau CMS sama persis dengan tur.
        if (showTour) tourHs.forEach((h) => { player.addHotspot('lkt_' + h.id, h.pan, h.tilt, buildTourMarker(h)); if (locD > 0) use3d('lkt_' + h.id, locD); else if (h.d3 > 0) use3d('lkt_' + h.id, h.d3); });
    }
    $$('[data-lku-vp]').forEach((btn) => btn.addEventListener('click', () => {
        const mob = btn.dataset.lkuVp === 'mobile';
        stage.classList.toggle('is-mobile', mob);
        $$('[data-lku-vp]').forEach((b) => { const on = b === btn; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', String(on)); });
        window.dispatchEvent(new Event('resize'));
        if (player && ready) {
            setTimeout(() => {
                try { player.updateSize?.(); locD = Number(player.getCurrentPerspective?.()) || locD; } catch (e) {}
                renderMarkers();
            }, 240);
        }
    }));

    /* ---------- hotspot tur (pano.xml) di panorama drone ini: tampil seperti di tur, bisa digeser, disimpan ke pano.xml ----------
       Tampilan = aturan .bdg-hs dari badung-theme.css milik project (diambil dari berkasnya, bukan salinan) dengan kelas yang sama seperti shell.html › tagHS:
       t-air = menuju panorama drone, t-dg = ke panorama darat, in-air = hotspot di panorama drone. 3D distort sama dengan tur (use3D/distance3D pano.xml).
       Simpan mengirim posisi yang berubah ke hotspot-editor-save.php (sama dengan editor Audit: cadangan + memori pano.xml). */
    const tourBox = $('#lkuTour'), tourList = $('#lkuTourList');
    const themeHref = (() => { const link = document.querySelector('link[href*="badung-ui/css/badung-nearby.css"]'); return link ? link.href.replace(/badung-nearby\.css(\?.*)?$/, 'badung-theme.css') : ''; })();
    const krCssHref = root.dataset.lkuKrCss ? new URL(root.dataset.lkuKrCss, location.href).href : '';
    const krAdjHref = root.dataset.lkuKrAdj ? new URL(root.dataset.lkuKrAdj, location.href).href : '';
    let skinKind = '';   // 'badung' | 'karawang' | ''
    const KR_CHEV = '<svg class="vt-ud__chev" viewBox="0 0 30 18" aria-hidden="true"><path d="M3 4 15 15 27 4"/></svg>';
    async function loadSkinCss() {   // hanya aturan hotspot (.bdg-hs Badung atau .vt-ha/.vt-ud/.vt-gd Karawang) + animasinya; aturan HUD lain tidak boleh masuk ke halaman CMS
        if (!('replaceSync' in CSSStyleSheet.prototype)) return false;
        const rebase = (css, base) => css.replace(/url\((["']?)([^"')]+)\1\)/g, (match, quote, url) => (/^(data:|https?:|\/)/i.test(url) ? match : 'url("' + new URL(url, base).href + '")'));
        if (themeHref) {
            try {
                const response = await fetch(themeHref, { cache: 'no-cache' }); if (!response.ok) return false;
                const sheet = new CSSStyleSheet(); sheet.replaceSync(await response.text());
                const keep = (rule) => {
                    if (rule instanceof CSSStyleRule) return /\.bdg-hs\b/.test(rule.selectorText) && !/\b(html|body)\b|\.smt-|\[data-/.test(rule.selectorText) ? rule.cssText : '';
                    if (rule instanceof CSSKeyframesRule) return /^bdg-(hs-|gpulse|chev|radar|beat)/.test(rule.name) ? rule.cssText : '';
                    if (rule instanceof CSSMediaRule) { const inner = [...rule.cssRules].map(keep).filter(Boolean).join('\n'); return inner ? '@media ' + rule.conditionText + ' {\n' + inner + '\n}' : ''; }
                    return '';
                };
                const css = rebase([...sheet.cssRules].map(keep).filter(Boolean).join('\n'), themeHref);
                if (!css) return false;
                let style = document.getElementById('lkuSkinCss'); if (!style) { style = document.createElement('style'); style.id = 'lkuSkinCss'; document.head.append(style); }
                style.textContent = css; skinKind = 'badung'; return true;
            } catch (e) { return false; }
        }
        if (krCssHref) {
            try {
                const parts = [];
                const r1 = await fetch(krCssHref, { cache: 'no-cache' }); if (!r1.ok) return false;
                const s1 = new CSSStyleSheet(); s1.replaceSync(await r1.text());
                const keepKr = (rule) => {
                    if (rule instanceof CSSStyleRule) return /\.(vt-hs|vt-ha|vt-ud|vt-gd|kb-hs)\b/.test(rule.selectorText) && !/\b(html|body)\b|\.smt-|\[data-(intro|rail|hsd|hsl|hsu|theme|kh|kt|k4|k3c)/.test(rule.selectorText) ? rule.cssText : '';
                    if (rule instanceof CSSKeyframesRule) return /^vt-(ha|ud|gd)-/.test(rule.name) ? rule.cssText : '';
                    if (rule instanceof CSSMediaRule) { const inner = [...rule.cssRules].map(keepKr).filter(Boolean).join('\n'); return inner ? '@media ' + rule.conditionText + ' {\n' + inner + '\n}' : ''; }
                    return '';
                };
                parts.push(rebase([...s1.cssRules].map(keepKr).filter(Boolean).join('\n'), krCssHref));
                if (krAdjHref) {
                    const r2 = await fetch(krAdjHref, { cache: 'no-cache' });
                    if (r2.ok) {
                        const s2 = new CSSStyleSheet(); s2.replaceSync(await r2.text());
                        const keepAdj = (rule) => {
                            if (rule instanceof CSSStyleRule) return /\.kb-hs\b/.test(rule.selectorText) && !/\.kb-moving/.test(rule.selectorText) ? rule.cssText.replace(/html\[data-smt-frontend="karawang-ui"\]\s*/g, '.lku-tour-root ') : '';
                            if (rule instanceof CSSKeyframesRule) return /^vt-(ha|ud|gd)-/.test(rule.name) ? rule.cssText : '';
                            if (rule instanceof CSSMediaRule) { const inner = [...rule.cssRules].map(keepAdj).filter(Boolean).join('\n'); return inner ? '@media ' + rule.conditionText + ' {\n' + inner + '\n}' : ''; }
                            return '';
                        };
                        parts.push(rebase([...s2.cssRules].map(keepAdj).filter(Boolean).join('\n'), krAdjHref));
                    }
                }
                const css = parts.filter(Boolean).join('\n');
                if (!css) return false;
                let style = document.getElementById('lkuSkinCss'); if (!style) { style = document.createElement('style'); style.id = 'lkuSkinCss'; document.head.append(style); }
                style.textContent = css; skinKind = 'karawang'; return true;
            } catch (e) { return false; }
        }
        return false;
    }
    function readTourHotspots() {
        const keep = new Map(tourHs.map((h) => [h.id, h])); tourHs = [];
        const pano = panoXml && drone.node ? panoXml.querySelector('panorama[id="' + CSS.escape(drone.node) + '"]') : null; if (!pano) return;
        const byRef = {}, air = new Set([drone.node]);
        panoXml.querySelectorAll('panorama').forEach((p) => { const ud = p.querySelector(':scope > userdata'), custom = (ud?.getAttribute('customnodeid') || '').trim(); byRef[p.id] = p; if (custom) byRef[custom] = p; if (/^\s*(drone|udara)(?![a-z])/i.test(ud?.getAttribute('title') || '') || ud?.getAttribute('cmsair') === '1') air.add(p.id); });
        const target = (h) => { const m = /^\{(.+)\}$/.exec((h.getAttribute('url') || '').trim()); return m && byRef[m[1]] ? byRef[m[1]] : null; };
        panoXml.querySelectorAll('hotspot[skinid="drone_icon_project"]').forEach((h) => { const t = target(h); if (t) air.add(t.id); });
        const thumbOf = (p) => { const tpl = p?.querySelector(':scope > input')?.getAttribute('leveltileurl'); return tpl && baseUrl ? new URL(tpl.replace('%c', '0').replace('%l', '0').replace('%x', '0').replace('%y', '0'), baseUrl).href : ''; };   // tile tingkat 0 sisi depan = foto mini (sama dengan index.php)
        pano.querySelectorAll(':scope > hotspots > hotspot').forEach((h) => {
            const id = h.getAttribute('id') || '', t = target(h); if (!id || !t) return;   // hanya hotspot pindah panorama (punya tujuan {node})
            const skin = h.getAttribute('skinid') || '', pan = Number(h.getAttribute('pan')) || 0, tilt = Number(h.getAttribute('tilt')) || 0, prev = keep.get(id);
            tourHs.push({ id, skin, kind: air.has(t.id) ? 'air' : 'dg', label: (h.getAttribute('title') || '').trim() || (t.querySelector(':scope > userdata')?.getAttribute('title') || t.id), toName: t.querySelector(':scope > userdata')?.getAttribute('title') || t.id,
                thumb: thumbOf(t), d3: h.getAttribute('use3D') === '1' ? Number(h.getAttribute('distance3D')) || 0 : 0, pan0: pan, tilt0: tilt, pan: prev && moved(prev) ? prev.pan : pan, tilt: prev && moved(prev) ? prev.tilt : tilt });
        });
    }
    function moved(h) { return Math.abs(normPan(h.pan - h.pan0)) > 0.005 || Math.abs(h.tilt - h.tilt0) > 0.005; }   // deklarasi fungsi (ter-hoist): setDirty bisa dipanggil sebelum blok ini dievaluasi
    function tourDirty() { return tourHs.some(moved); }
    const TOUR_KIND = { air: 'Drone', dg: 'Drone ke darat' };
    function buildTourMarker(h) {
        const wrap = el('div', 'lku-tour-root' + (h.id === selTour ? ' is-selected' : '') + (moved(h) ? ' is-moved' : '')); wrap.dataset.hid = h.id;
        if (skinOk && skinKind === 'badung' && /^(drone_icon_project|hotspot_darat_project)$/.test(h.skin)) {
            const b = el('div', 'bdg-hs in-air ' + (h.kind === 'air' ? 't-air' : 't-dg'));
            b.innerHTML = '<span class="bl"></span><span class="bn"></span><span class="bc"><i class="bi"></i><i class="bk"></i><i class="bt"></i><i class="tt"></i></span><span class="bq"></span><i class="bp"></i>';   // kerangka sama dengan shell.html › tagHS
            b.style.setProperty('--drone', 'url("' + new URL('../img/drone.png', themeHref).href + '")');
            $('.bl', b).textContent = h.label; if (h.thumb) $('.bi', b).style.backgroundImage = 'url("' + h.thumb + '")';
            wrap.append(b);
        } else if (skinOk && skinKind === 'karawang' && /^(drone_icon_project|hotspot_darat_project)$/.test(h.skin)) {
            const isAir = h.kind === 'air';
            const b = el('div', 'kb-hs kb-hs--' + (isAir ? 'ha' : 'ud') + ' vt-hs vt-hs--' + (isAir ? 'air' : 'ud'));
            if (isAir) {
                const nm = /^drone\b/i.test(h.label) ? h.label : 'Drone ' + h.label;
                b.innerHTML = '<span class="vt-hs__btn vt-ha vt-ha--b"><span class="vt-ha__orb"><span class="vt-ha__track"></span><span class="vt-ha__ph"></span><span class="vt-ha__badge"><i class="vt-ha__fly"></i></span></span><b class="vt-ha__name"></b></span>';
                $('.vt-ha__name', b).textContent = nm;
                if (h.thumb) $('.vt-ha__ph', b).style.backgroundImage = 'url("' + h.thumb + '")';
            } else {
                b.innerHTML = '<span class="vt-hs__btn vt-ud"><b class="vt-ud__name"></b><span class="vt-ud__card"><span class="vt-ud__ph"></span><i class="vt-ud__k"></i><i class="vt-ud__k"></i><i class="vt-ud__k"></i><i class="vt-ud__k"></i></span><span class="vt-ud__dn"><span class="vt-ud__rail"></span>' + KR_CHEV + KR_CHEV + KR_CHEV + '<span class="vt-ud__ring"></span></span></span>';
                $('.vt-ud__name', b).textContent = h.label;
                if (h.thumb) $('.vt-ud__ph', b).style.backgroundImage = 'url("' + h.thumb + '")';
            }
            wrap.append(b);
        } else wrap.append(el('span', 'lku-tour-pill', h.label));   // project tanpa skin Badung/Karawang: label sederhana
        wrap.title = TOUR_KIND[h.kind] + ' · ' + h.label + ' → ' + h.toName;
        wrap.addEventListener('pointerdown', (event) => beginTourDrag(event, h));
        return wrap;
    }
    /* objek hotspot internal pemutar (nama properti diperkecil): dicari dari bentuknya. addHotspot() tidak menyetel 3D, jadi disetel di sini seperti skin.js (ggUse3d = use3D) */
    function use3d(hid, dist) {
        try {
            for (const key of Object.keys(player)) { const list = player[key]; if (!Array.isArray(list) || !list.length) continue; const h = list.find((x) => x && x.id === hid && x.type === 'point' && x.j && x.j.__div); if (h) { h.j.ggUse3d = true; h.j.gg3dDistance = dist; return true; } }
        } catch (e) { /* tetap tampil datar */ }
        return false;
    }
    function chooseTour(id) {
        selTour = id;
        $$('.lku-tour-root').forEach((node) => node.classList.toggle('is-selected', node.dataset.hid === id));
        $$('.lku-tour-item', tourList).forEach((node) => node.classList.toggle('is-selected', node.dataset.hid === id));
    }
    function renderTourList() {
        tourBox.hidden = !tourHs.length; if (!tourHs.length) return;
        $('#lkuTourCount').textContent = String(tourHs.length) + (tourDirty() ? ' · ' + tourHs.filter(moved).length + ' digeser' : '');
        tourList.replaceChildren(...tourHs.map((h) => {
            const item = el('div', 'lku-tour-item' + (h.id === selTour ? ' is-selected' : '') + (moved(h) ? ' is-moved' : '')); item.dataset.hid = h.id;
            item.append(el('span', 'lku-tour-kind k-' + h.kind, TOUR_KIND[h.kind]), el('b', null, h.label), el('span', 'lku-pos', 'Pan ' + normPan(h.pan).toFixed(1) + '° · Tilt ' + h.tilt.toFixed(1) + '°'));
            if (moved(h)) { const reset = el('button', 'lku-text', 'Kembalikan'); reset.type = 'button'; reset.dataset.tourReset = h.id; reset.title = 'Kembalikan ke posisi di pano.xml'; item.append(reset); }
            return item;
        }));
    }
    tourList.addEventListener('click', (event) => {
        const reset = event.target.closest('[data-tour-reset]'), item = event.target.closest('.lku-tour-item'); if (!item) return;
        const h = tourHs.find((x) => x.id === item.dataset.hid); if (!h) return;
        if (reset) { h.pan = h.pan0; h.tilt = h.tilt0; if (player && ready) player.updateHotspot('lkt_' + h.id, h.pan, h.tilt); setDirty(); renderTourList(); renderMarkers(); return; }
        chooseTour(h.id);
        if (player && ready && showTour) { try { player.moveTo ? player.moveTo(h.pan, h.tilt, player.getFov(), 1.2) : (player.setPan(h.pan), player.setTilt(h.tilt)); } catch (e) { /* abaikan */ } }   // arahkan kamera ke hotspot itu
    });
    $('#lkuTourShow').addEventListener('change', (event) => { showTour = event.target.checked; renderMarkers(); });
    function beginTourDrag(event, h) {
        if (event.button !== 0 || !ready || dragging) return;
        event.preventDefault(); event.stopPropagation(); chooseTour(h.id);
        const rect = host.getBoundingClientRect(), first = player.getPositionAngles(event.clientX - rect.left, event.clientY - rect.top);
        const startPan = h.pan, tiltOffset = h.tilt - Number(first.tilt); let didMove = false;
        dragging = true; player.stopAutorotate?.(); player.setLocked(true);
        const move = (ev) => {
            ev.preventDefault(); didMove = true;
            const area = host.getBoundingClientRect(), angle = player.getPositionAngles(ev.clientX - area.left, ev.clientY - area.top);
            h.pan = normPan(startPan - normPan(Number(angle.pan) - Number(first.pan)));   // konvensi pan sama dengan penanda lokasi (pan pemutar terbalik)
            h.tilt = Math.round(Math.max(-90, Math.min(90, Number(angle.tilt) + tiltOffset)) * 100) / 100;
            player.updateHotspot('lkt_' + h.id, h.pan, h.tilt);
            hint.textContent = h.label + ' (hotspot tur) · Pan ' + h.pan.toFixed(1) + '° · Tilt ' + h.tilt.toFixed(1) + '°';
        };
        const end = () => {
            window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', end); window.removeEventListener('pointercancel', end);
            dragging = false; player.setLocked(false); setDirty(); renderTourList();
            $$('.lku-tour-root').forEach((node) => { const x = tourHs.find((t) => t.id === node.dataset.hid); if (x) node.classList.toggle('is-moved', moved(x)); });
            if (didMove) hint.textContent = 'Posisi hotspot tur "' + h.label + '" diperbarui. Tekan Simpan untuk menuliskannya ke pano.xml.';
        };
        window.addEventListener('pointermove', move, { passive: false }); window.addEventListener('pointerup', end); window.addEventListener('pointercancel', end);
    }
    function beginDrag(event, i) {
        if (event.button !== 0 || !ready || dragging) return;
        event.preventDefault(); event.stopPropagation(); choose(i);
        const rect = host.getBoundingClientRect(), first = player.getPositionAngles(event.clientX - rect.left, event.clientY - rect.top), p0 = posOf(i), lk = myLinks()[i];
        const startPan = p0.pan, tiltOffset = p0.tilt - Number(first.tilt);
        dragging = true; player.stopAutorotate?.(); player.setLocked(true);
        const move = (ev) => {
            ev.preventDefault();
            const area = host.getBoundingClientRect(), angle = player.getPositionAngles(ev.clientX - area.left, ev.clientY - area.top);
            lk.pan = normPan(startPan - normPan(Number(angle.pan) - Number(first.pan)));   // pan pemutar ini terbalik (pan naik = isi panorama bergeser ke kanan)
            lk.tilt = Math.round(Math.max(-90, Math.min(90, Number(angle.tilt) + tiltOffset)) * 100) / 100;
            player.updateHotspot('lku_' + i, lk.pan, lk.tilt);
            hint.textContent = nameOf(lk.to) + ' · Pan ' + lk.pan.toFixed(1) + '° · Tilt ' + lk.tilt.toFixed(1) + '°';
        };
        const end = () => {
            window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', end); window.removeEventListener('pointercancel', end);
            dragging = false; player.setLocked(false); setDirty(); renderLinks();
            hint.textContent = 'Posisi ' + nameOf(lk.to) + ' diperbarui. Tekan Simpan untuk menerapkannya di tur.';
        };
        window.addEventListener('pointermove', move, { passive: false }); window.addEventListener('pointerup', end); window.addEventListener('pointercancel', end);
    }
    async function startPlayer() {
        if (!baseUrl) return showEmpty('Lokasi “' + nameOf(selected) + '” belum punya tur di folder project ini, jadi panorama drone tidak bisa ditampilkan. Daftar hotspot di samping tetap bisa diatur.');
        if (!drone.node) return showEmpty('Lokasi ini belum punya node panorama drone. Atur node drone di tab Data, lalu kembali ke sini.');
        if (!myLinks().length) hint.textContent = 'Belum ada hotspot. Tambahkan lewat panel di kanan, lalu seret di panorama ini untuk mengatur posisinya.';
        try {
            if (!window.pano2vrPlayer) await new Promise((resolve, reject) => { const script = document.createElement('script'); script.src = new URL('pano2vr_player.js', baseUrl).href; script.onload = resolve; script.onerror = () => reject(new Error('pano2vr_player.js tidak dapat dimuat.')); document.head.appendChild(script); });
            const response = await fetch(new URL('pano.xml?v=' + Date.now(), baseUrl), { cache: 'no-store' }); if (!response.ok) throw new Error('pano.xml tidak dapat dibaca.');
            panoXml = new DOMParser().parseFromString(await response.text(), 'application/xml'); if (panoXml.querySelector('parsererror')) throw new Error('pano.xml tidak valid.');
            readTranslations(); renderLinks();
            if (!panoXml.querySelector('panorama[id="' + drone.node + '"]')) throw new Error('Node drone ' + drone.node + ' tidak ada di pano.xml.');
            readTourHotspots(); skinOk = await loadSkinCss(); renderTourList();   // hotspot tur ikut tampil (gaya skin asli bila project memakai badung-ui)
            const config = panoXml.cloneNode(true); config.documentElement.setAttribute('start', drone.node);
            config.querySelectorAll('hotspots,media,animation,autorotate').forEach((node) => node.remove());
            config.querySelectorAll('input[leveltileurl],input[previewurl]').forEach((input) => ['leveltileurl', 'previewurl'].forEach((attribute) => { const value = input.getAttribute(attribute); if (value) input.setAttribute(attribute, new URL(value.replace(/^\.\//, ''), baseUrl).href); }));
            config.querySelectorAll('control').forEach((control) => { control.setAttribute('lockedmouse', '0'); control.setAttribute('lockedwheel', '0'); control.setAttribute('lockedkeyboard', '0'); });
            player = new window.pano2vrPlayer('lkuPano'); player.readConfigString(new XMLSerializer().serializeToString(config));
            window.setTimeout(() => {
                try { player.setPan(Number(drone.pan) || 0); player.setTilt(Number(drone.tilt) || 0); if (Number(drone.fov) > 0) player.setFov(Number(drone.fov)); } catch (e) { /* tampilan awal bawaan */ }
                try { locD = Number(player.getCurrentPerspective?.()) || 0; } catch (e) { locD = 0; }   // diukur di pandangan awal drone, sebelum digeser/di-zoom
                ready = true; loading.hidden = true; renderMarkers();
            }, 450);
        } catch (error) { showEmpty('Panorama drone tidak dapat ditampilkan: ' + error.message); }
    }

    /* ---------- Daftar URL ---------- */
    const rowsBox = $('#lkuRows'), search = $('#lkuSearch'); let filter = 'all';
    const lastSegment = (url) => String(url || '').replace(/[?#].*$/, '').replace(/\/+$/, '').split('/').pop().toLowerCase();
    const checkOf = (id, loc) => { const issues = []; if (!String(loc.url || '').trim()) issues.push('URL kosong: hotspot menuju lokasi ini tidak muncul di tur'); else if (lastSegment(loc.url) !== id) issues.push('Ujung alamat (' + lastSegment(loc.url) + ') berbeda dari ID lokasi / nama folder tur (' + id + ')'); return issues; };
    function renderRows() {
        rowsBox.replaceChildren(); const needle = search.value.trim().toLowerCase(); let n = 0;
        // Panorama Editor › URL Lokasi: hanya lokasi terdekat milik lokasi yang dibuka (tujuan hotspotnya, urut seperti hotspot) + lokasi baru yang belum disimpan
        const near = LIST_ONLY ? myLinks().map((l) => l.to) : null;
        const entries = near ? [...near.filter((id) => id in db.locations).map((id) => [id, db.locations[id]]), ...Object.entries(db.locations).filter(([id]) => fresh.has(id) && !near.includes(id))] : Object.entries(db.locations);
        for (const [id, loc] of entries) {
            n++; const issues = checkOf(id, loc), local = tours.has(id);
            if (filter === 'local' && !local) continue; if (filter === 'check' && !issues.length) continue;
            if (needle && !(loc.name + ' ' + loc.url + ' ' + id).toLowerCase().includes(needle)) continue;
            const row = el('div', 'lku-row' + (id === selected ? ' is-current' : '')); row.dataset.id = id;
            row.append(el('span', 'lku-no', String(n)));
            const mk = (label, field, value, attrs) => { const wrap = el('label'); wrap.append(el('span', null, label)); const input = el('input'); input.dataset.f = field; input.value = value; Object.assign(input, attrs); wrap.append(input); return wrap; };
            row.append(mk('Judul', 'name', loc.name, { maxLength: 120, placeholder: 'Judul lokasi' }), mk('URL', 'url', loc.url, { spellcheck: false, placeholder: '/nama-lokasi', inputMode: 'url' }));
            const chips = el('div', 'lku-chips'); chips.append(el('span', 'lku-chip ' + (local ? 'is-ok' : 'is-muted'), local ? 'Tur lokal' : 'Belum ada tur lokal'));
            issues.forEach((text) => { const chip = el('span', 'lku-chip is-warn', 'Perlu dicek'); chip.title = text; chips.append(chip); });
            if (id === selected) chips.append(el('span', 'lku-chip is-here', 'Lokasi dibuka'));
            if (fresh.has(id)) chips.append(el('span', 'lku-chip is-new', 'Baru'));
            const idChip = el('span', 'lku-chip is-id is-muted', id); idChip.title = 'ID lokasi (nama folder tur)'; idChip.dataset.idChip = '1'; chips.append(idChip);
            const del = el('button', 'lku-del', 'Hapus'); del.type = 'button'; del.dataset.del = id; del.title = 'Hapus lokasi ini dari daftar'; chips.append(del);
            row.append(chips); rowsBox.append(row);
        }
        const total = $('#lkuTabUrl b'); if (total) total.textContent = String(Object.keys(db.locations).length);
        const shown = document.querySelector('[data-pano-editor-tab="url"] span'); if (near && shown) shown.textContent = String(entries.length);
        if (!rowsBox.children.length) rowsBox.append(el('p', 'lku-none', near && !needle && filter === 'all' ? 'Lokasi ini belum punya hotspot lokasi terdekat. Tambahkan di sub-tab Editor Panorama.' : 'Tidak ada lokasi yang cocok.'));
    }
    rowsBox.addEventListener('input', (event) => {
        const input = event.target.closest('input[data-f]'); if (!input) return;
        const id = input.closest('.lku-row').dataset.id, loc = db.locations[id]; if (!loc) return;
        loc[input.dataset.f] = input.value;
        let rowId = id;
        if (fresh.has(id)) { const next = deriveId(loc); if (next && next !== id && !(next in db.locations)) { rekey(id, next); rowId = next; input.closest('.lku-row').dataset.id = next; const chip = $('[data-id-chip]', input.closest('.lku-row')); if (chip) chip.textContent = next;
            const rowEl = input.closest('.lku-row'); rowEl.classList.toggle('is-current', next === selected); const holder = $('.lku-chips', rowEl);
            if (next === selected && !$('.is-here', holder)) holder.insertBefore(el('span', 'lku-chip is-here', 'Lokasi dibuka'), $('.is-new', holder) || $('[data-id-chip]', holder));
            fillAddSelect(); renderLinks(); } }
        const chips = $('.lku-chips', input.closest('.lku-row')); const warn = $$('.is-warn', chips); const issues = checkOf(rowId, loc);
        warn.forEach((chip) => chip.remove());
        issues.forEach((text) => { const chip = el('span', 'lku-chip is-warn', 'Perlu dicek'); chip.title = text; chips.insertBefore(chip, $('.is-new', chips) || $('.is-here', chips) || $('[data-id-chip]', chips)); });
        setDirty(); fillAddSelect();
        if (input.dataset.f === 'name') { $('#lkuSideTitle').textContent = 'Hotspot di ' + nameOf(selected); $$('.lku-link strong', linksBox).forEach((node, i) => { node.textContent = nameOf(myLinks()[i].to); }); $$('.lku-hs-root').forEach((node) => { const lk = myLinks()[+node.dataset.i]; if (lk) $('b', node).textContent = nameOf(lk.to); }); }
    });
    const deriveId = (loc) => { const seg = String(loc.url || '').replace(/[?#].*$/, '').replace(/\/+$/, '').split('/').pop().toLowerCase(); return /^[a-z0-9_-]+$/.test(seg) && !/\./.test(seg) ? seg : slug(loc.name); };
    function rekey(oldId, newId) {   // ganti id lokasi baru (belum disimpan) beserta semua acuannya
        db.locations = Object.fromEntries(Object.entries(db.locations).map(([k, v]) => [k === oldId ? newId : k, v]));
        if (db.links[oldId]) { db.links[newId] = db.links[oldId]; delete db.links[oldId]; }
        for (const list of Object.values(db.links)) list.forEach((l) => { if (l.to === oldId) l.to = newId; });
        fresh.delete(oldId); fresh.add(newId);
    }
    $('#lkuAddLoc').addEventListener('click', () => {
        let n = 1, id = 'lokasi-baru'; while (id in db.locations) id = 'lokasi-baru-' + (++n);
        db.locations[id] = { name: '', url: '' }; fresh.add(id);
        search.value = ''; filter = 'all'; $$('[data-lku-filter]').forEach((b) => b.classList.toggle('active', b.dataset.lkuFilter === 'all'));
        renderRows(); setDirty(); fillAddSelect();
        const row = $('.lku-row[data-id="' + id + '"]'); if (row) { row.classList.add('is-flash'); row.scrollIntoView({ block: 'center' }); $('input', row)?.focus(); }
    });
    rowsBox.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-del]'); if (!button) return;
        const id = button.dataset.del, loc = db.locations[id]; if (!loc) return;
        const refs = Object.values(db.links).reduce((sum, list) => sum + list.filter((l) => l.to === id).length, 0) + (db.links[id]?.length || 0);
        if (!window.confirm('Hapus “' + (loc.name || id) + '” dari Daftar URL?' + (refs ? ' ' + refs + ' hotspot yang berkaitan ikut terhapus.' : '') + ' Perubahan berlaku setelah Simpan.')) return;
        delete db.locations[id]; delete db.links[id]; fresh.delete(id);
        for (const key of Object.keys(db.links)) db.links[key] = db.links[key].filter((l) => l.to !== id);
        selLink = Math.max(0, Math.min(selLink, myLinks().length - 1));
        setDirty(); renderRows(); fillAddSelect(); renderLinks(); renderMarkers();
    });
    const baseInput = $('#lkuBase'); baseInput.value = db.base;
    baseInput.addEventListener('input', () => { db.base = baseInput.value.trim(); setDirty(); });
    search.addEventListener('input', renderRows);
    $$('[data-lku-filter]').forEach((button) => button.addEventListener('click', () => { filter = button.dataset.lkuFilter; $$('[data-lku-filter]').forEach((b) => b.classList.toggle('active', b === button)); renderRows(); }));

    /* ---------- Versi online: apakah tur di server sudah memakai simpanan ini (lokasi-url-online.php, hanya membaca) ----------
       Sejak 9 Des 2026 hotspot lokasi terdekat disimpan di pano.xml tur (<gvnearby>), jadi cukup upload folder tur. Syaratnya pembaca di server
       (smart-kit/frontends/badung-ui: nearby-locs.js) sudah versi yang membaca pano.xml; versi lama hanya membaca lokasi-database.js. */
    const checkOnline = (() => {
        const box = $('#lkuOnline'), title = $('#lkuOnlineTitle'), msg = $('#lkuOnlineMsg'), again = $('#lkuOnlineBtn');
        if (!box || !title || !msg || !again) return () => {};
        const esc = (v) => String(v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const code = (v) => '<code>' + esc(v) + '</code>';
        const show = (state, head, html) => { box.dataset.state = state; title.textContent = head; msg.innerHTML = html; };
        let busy = false;
        async function run() {
            if (busy) return;
            busy = true; again.disabled = true;
            show('checking', 'Versi di server online', 'Memeriksa tur yang dipakai server…');
            try {
                const response = await fetch('lokasi-url-online.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: S0.csrf, id_lokasi: selected }) });
                const r = await response.json().catch(() => ({ success: false, message: 'Respons server tidak valid.' }));
                if (!response.ok || !r.success) throw new Error(r.message || 'Gagal memeriksa.');
                const p = r.pano || {}, rt = r.runtime || {}, here = p.here || {}, at = new Date(r.checkedAt);
                const time = isNaN(at) ? '' : ' (dicek ' + at.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + ')';
                const tourDir = String(p.path || '').replace(/pano\.xml$/, '');
                const oldReader = rt.status === 'old' || rt.status === 'missing';
                const rtDir = rt.path || 'smart-kit/frontends/badung-ui/';
                const rtFiles = code(rtDir + 'js/nearby-locs.js') + ' dan ' + code(rtDir + 'frontend.json');   // dua file saja: folder badung-ui lokal bisa berisi perubahan lain yang belum siap online
                const readerNote = oldReader ? ' Pembaca hotspot di server juga masih versi lama (hanya membaca lokasi-database.js): upload sekali ' + rtFiles + '; sesudah itu cukup folder tur.' : '';
                if (p.status === 'nobase') show('muted', 'Versi online belum bisa dicek', 'Isi <b>Alamat server tur online</b> di tab Daftar URL, lalu Simpan.');
                else if (p.status === 'none') show('muted', 'Versi online belum bisa dicek', 'Lokasi ini belum punya folder tur lokal.');
                else if (p.status === 'error') show('muted', 'Versi online belum bisa dicek', esc(p.error || 'Server tidak menjawab.') + '. Coba lagi nanti.');
                else if (p.status === 'missing') show('old', 'Tur ini belum ada di server', code(p.path) + ' tidak ditemukan di server. Upload folder tur ' + code(tourDir) + '.' + readerNote);
                else if (p.nearby === 'same' && !oldReader) show('same', 'Server online sudah sama', 'Hotspot Drone lokasi ini di server sama dengan yang tersimpan di ' + code(p.path) + time + '.' + (p.status === 'old' ? ' Bagian lain pano.xml (mis. hotspot tur atau terjemahan) masih beda: upload ulang folder tur bila memang sudah diubah.' : ''));
                else if (p.nearby === 'same') show('old', 'Pembaca hotspot di server masih versi lama', code(p.path) + ' di server sudah benar, tetapi tur online masih membaca posisi dari lokasi-database.js lama. Upload sekali ' + rtFiles + '; sesudah itu cukup upload folder tur.');
                else {
                    const n = Math.max(Number(here.local) || 0, Number(here.online) || 0);
                    const head = here.online === null ? code(p.path) + ' di server belum berisi hotspot lokasi terdekat.' : 'Hotspot Drone lokasi ini: ' + here.diff + ' dari ' + n + ' hotspot di server masih posisi/isi lama.';
                    show('old', 'Server online masih versi lama', head + ' Simpan di komputer ini sudah benar; hotspot tersimpan di ' + code(p.path) + '. Upload folder tur ' + code(tourDir) + ' ke server, lalu klik Cek lagi.' + readerNote);
                }
            } catch (error) { show('muted', 'Versi online belum bisa dicek', esc(error.message)); }
            busy = false; again.disabled = false;
        }
        again.addEventListener('click', run);
        return run;
    })();

    /* ---------- simpan ---------- */
    async function save() {
        if (!dirty) return;
        const dbChanged = JSON.stringify(db) !== saved, moves = tourHs.filter(moved);
        const blank = dbChanged && Object.entries(db.locations).find(([, l]) => !String(l.name || '').trim());
        if (blank) { $('#lkuTabUrl').click(); const row = $('.lku-row[data-id="' + blank[0] + '"]'); row?.classList.add('is-flash'); row?.scrollIntoView({ block: 'center' }); $('input', row)?.focus(); toast('Judul lokasi tidak boleh kosong. Isi judulnya atau hapus barisnya.', 'error'); return; }
        saveButton.disabled = true; saveButton.classList.add('is-saving'); saveLabel.textContent = 'Menyimpan…';
        const notes = [];
        try {
            if (dbChanged) {
                const response = await fetch('lokasi-url-save.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: S0.csrf, linksFromStore: LIST_ONLY, data: { base: db.base, locations: db.locations, links: db.links } }) });
                const result = await response.json().catch(() => ({ success: false, message: 'Respons server tidak valid.' }));
                if (!response.ok || !result.success) throw new Error(result.message || 'Gagal menyimpan.');
                db.locations = asMap(result.data.locations); db.links = asMap(result.data.links); db.base = String(result.data.base || ''); saved = JSON.stringify(db); fresh.clear();
                notes.push(result.message);
            }
            if (moves.length) {   // posisi hotspot tur -> pano.xml (endpoint editor hotspot Audit: validasi, cadangan, memori pano.xml untuk export ulang)
                const response = await fetch('hotspot-editor-save.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: S0.csrf, id_lokasi: selected, nodeId: drone.node, update: moves.map((h) => ({ id: h.id, pan: Math.round(h.pan * 1000) / 1000, tilt: Math.round(h.tilt * 1000) / 1000 })) }) });
                const result = await response.json().catch(() => ({ success: false, message: 'Respons server tidak valid.' }));
                if (!response.ok || !result.success) throw new Error('hotspot tur: ' + (result.message || 'gagal menyimpan.'));
                moves.forEach((h) => { h.pan0 = h.pan; h.tilt0 = h.tilt; });
                notes.push(result.message);
            }
            if (baseUrl) { try { const r = await fetch(new URL('pano.xml?v=' + Date.now(), baseUrl), { cache: 'no-store' }); panoXml = new DOMParser().parseFromString(await r.text(), 'application/xml'); readTranslations(); readTourHotspots(); } catch (e) { /* chip terjemahan tetap versi lama */ } }
            setDirty(); renderLinks(); renderRows(); renderMarkers(); renderTourList(); toast(notes.join(' ')); rescanBadge(); checkOnline();
        } catch (error) { setDirty(); renderTourList(); toast('Gagal menyimpan: ' + error.message, 'error'); }
    }
    saveButton.addEventListener('click', save);
    document.addEventListener('keydown', (event) => { if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's' && root.isConnected && root.offsetParent !== null) { event.preventDefault(); save(); } });

    /* ---------- Load Titik URL: pulihkan data titik/URL, pemuat tur, dan judul di Terjemahan yang hilang ---------- */
    (() => {
        const button = $('#lkuLoadBtn'); if (!button) return;
        const countEl = $('.oi-load-count', button), baseTitle = button.getAttribute('title') || '';
        const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const when = (iso) => { const date = new Date(iso); if (!iso || Number.isNaN(date.getTime())) return ''; try { return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(date); } catch (e) { return iso; } };
        let dialog = null, scan = S0.restore || null, ticket = 0;

        function setBadge(missing) {
            if (countEl) { countEl.hidden = !missing; countEl.textContent = missing ? String(missing) : ''; }
            button.classList.toggle('has-missing', missing > 0);
            button.setAttribute('aria-label', 'Load Titik URL' + (missing ? ', ' + missing + ' bagian perlu dipulihkan' : ''));
            button.title = missing ? missing + ' bagian titik URL perlu dipulihkan (data, pemuat tur, atau judul di Terjemahan). Klik untuk memulihkannya.' : baseTitle;
        }
        async function post(action) {
            const response = await fetch('lokasi-url-restore.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: S0.csrf, action, id_lokasi: selected }) });
            let data = null;
            try { data = await response.json(); } catch (e) { throw new Error('Jawaban server tidak terbaca (HTTP ' + response.status + ').'); }
            if (!response.ok || !data.success) throw new Error(data.message || 'Server menolak permintaan.');
            return data;
        }

        function ensureDialog() {
            if (dialog) return dialog;
            dialog = document.createElement('dialog'); dialog.className = 'oi-load-dialog'; dialog.setAttribute('aria-labelledby', 'lkuLoadTitle');
            dialog.innerHTML = '<div class="oi-load-card"><header><h3 id="lkuLoadTitle">Load Titik URL</h3><button type="button" class="oi-load-x" data-lku-close aria-label="Tutup">×</button></header><div class="oi-load-body" aria-live="polite"></div><footer></footer></div>';
            document.body.append(dialog);
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog || event.target.closest('[data-lku-close]')) dialog.close();
                else if (event.target.closest('[data-lku-retry]')) run();
                else if (event.target.closest('[data-lku-apply]')) apply();
            });
            return dialog;
        }
        const body = () => dialog.querySelector('.oi-load-body'), foot = () => dialog.querySelector('footer');
        const closeBtn = '<button type="button" class="oi-load-secondary" data-lku-close>Tutup</button>';
        const check = (kind, title, text) => '<li class="lku-chk is-' + kind + '"><i class="lku-chk-dot" aria-hidden="true"></i><div><b>' + esc(title) + '</b><span>' + text + '</span></div></li>';

        function render(sc) {
            const d = sc.data, l = sc.loader, t = sc.translations, items = [], missing = sc.summary.missing, stuck = sc.summary.unrestorable;
            const stamp = when(d.when) ? ' · ' + esc(when(d.when)) : '';
            if (d.state === 'ok') items.push(check('ok', 'Titik hotspot dan URL', d.locations + ' lokasi · ' + d.links + ' tautan lengkap.'));
            else if (d.state === 'gap') items.push(check('miss', 'Titik hotspot dan URL', 'Hilang ' + [d.lostLocations && d.lostLocations + ' lokasi', d.lostLinks && d.lostLinks + ' tautan hotspot'].filter(Boolean).join(' dan ') + '. Dikembalikan dari ' + esc(d.source) + stamp + '; yang sudah ada tidak ditimpa.'));
            else if (d.state === 'empty') items.push(check('info', 'Titik hotspot dan URL', 'Belum ada data titik URL di project ini. Tambahkan lokasi di tab Daftar URL dan hotspot di tab Hotspot Drone, lalu Simpan.'));
            else items.push(check('bad', 'Titik hotspot dan URL', 'Datanya hilang dan tidak ada memori atau cadangan untuk memulihkannya.'));
            if (l.state === 'ok') items.push(check('ok', 'Pemuat tur (main-loader.js)', 'lokasi-database.js sudah dimuat tur.'));
            else if (l.state === 'missing' && d.state === 'empty') items.push(check('info', 'Pemuat tur (main-loader.js)', 'Belum memuat lokasi-database.js. Dipasang otomatis saat Simpan pertama.'));
            else if (l.state === 'missing') items.push(check('miss', 'Pemuat tur (main-loader.js)', 'Tidak memuat lokasi-database.js (Daftar URL; dipakai tur yang pano.xml-nya belum berisi hotspot). Akan dipasang kembali (cadangan dibuat lebih dulu).'));
            else if (l.state === 'manual') items.push(check('bad', 'Pemuat tur (main-loader.js)', 'Tidak memuat lokasi-database.js dan susunan kodenya tidak dikenali. Tambahkan <code>lokasi-database.js</code> setelah <code>oi-database.js</code> secara manual.'));
            else items.push(check('bad', 'Pemuat tur (main-loader.js)', 'main-loader.js tidak ditemukan di project ini.'));
            if (!t.local) items.push(check('info', 'Judul di Audit › Terjemahan', 'Lokasi ini belum punya tur di folder project atau belum punya hotspot, jadi tidak ada judul yang perlu diperiksa.'));
            else if (!t.missingKeys && !t.restorableValues) items.push(check('ok', 'Judul di Audit › Terjemahan', t.names + ' judul tujuan sudah ada di pano.xml tur ini.'));
            else items.push(check('miss', 'Judul di Audit › Terjemahan', [t.missingKeys && t.missingKeys + ' dari ' + t.names + ' judul belum ada di pano.xml tur ini (hilang setelah export ulang atau belum pernah disimpan)', t.restorableValues && t.restorableValues + ' terjemahan dapat dikembalikan dari memori pano.xml CMS'].filter(Boolean).join('; ') + '.'));
            const lead = (!missing && d.state === 'empty') ? '<p class="oi-load-note"><b>Belum ada data.</b> Project ini belum memakai titik URL, jadi belum ada yang perlu dipulihkan.</p>'
                : missing ? '<p class="oi-load-lead"><b>' + missing + ' bagian perlu dipulihkan.</b> Biasanya terjadi setelah tur di-export ulang dari Pano2VR atau berkas assets diganti. Posisi hotspot tersimpan di pano.xml tur, jadi ikut terhapus saat export ulang; dipulihkan dari memori CMS.</p>'
                : stuck ? '<p class="oi-load-error" role="alert"><b>Ada yang tidak bisa dipulihkan otomatis.</b> Lihat keterangan merah di bawah; bagian lain sudah lengkap.</p>'
                : '<p class="oi-load-ok"><b>Semuanya lengkap.</b> Tidak ada yang perlu dipulihkan. Titik dan URL diingat otomatis setiap Anda menekan Simpan atau membuka tab ini.</p>';
            body().innerHTML = lead + '<ul class="lku-chk-list">' + items.join('') + '</ul>'
                + (stuck ? '<p class="oi-load-note">' + stuck + ' bagian tidak bisa dipulihkan otomatis (lihat keterangan merah).</p>' : '')
                + (missing && dirty ? '<p class="oi-load-note"><b>Ada perubahan yang belum disimpan.</b> Simpan dulu agar tidak tertimpa, lalu buka Load Titik URL lagi.</p>' : '')
                + (missing ? '<p class="oi-load-note">Berkas yang diubah dicadangkan lebih dulu (data/backups). Terjemahan hanya mengisi yang kosong, tidak menimpa yang sudah ada.</p>' : '');
            foot().innerHTML = closeBtn + (missing ? '<button type="button" class="oi-load-primary" data-lku-apply' + (dirty ? ' disabled' : '') + '>Pulihkan sekarang</button>' : '');
        }
        async function run() {
            const mine = ++ticket;
            body().innerHTML = '<p class="oi-load-wait"><span class="oi-load-spin" aria-hidden="true"></span>Memeriksa titik URL…</p>'; foot().innerHTML = closeBtn;
            try { const data = await post('scan'); if (mine !== ticket) return; scan = data.scan; setBadge(scan.summary.missing); render(scan); }
            catch (error) { if (mine === ticket) { body().innerHTML = '<p class="oi-load-error" role="alert"><b>Gagal memeriksa.</b> ' + esc(error.message) + '</p>'; foot().innerHTML = closeBtn + '<button type="button" class="oi-load-primary" data-lku-retry>Coba lagi</button>'; } }
        }
        async function apply() {
            if (dirty) return;
            const go = dialog.querySelector('[data-lku-apply]'); if (go) { go.disabled = true; go.textContent = 'Memulihkan…'; }
            try {
                const data = await post('apply'), d = data.done;
                db.locations = asMap(data.data.locations); db.links = asMap(data.data.links); db.base = String(data.data.base || ''); saved = JSON.stringify(db); scan = data.scan; setBadge(scan.summary.missing); setDirty();
                dialog.close(); toast(data.message, /^Tidak ada/.test(data.message) ? 'info' : 'success');
                if (d.locations || d.links) { setTimeout(() => location.reload(), 1100); return; }   // data berubah: muat ulang halaman supaya daftar, penanda, dan panorama memakai data terbaru
                if (baseUrl) { try { const r = await fetch(new URL('pano.xml?v=' + Date.now(), baseUrl), { cache: 'no-store' }); panoXml = new DOMParser().parseFromString(await r.text(), 'application/xml'); readTranslations(); } catch (e) { /* chip lama */ } }
                renderLinks(); renderRows();
            } catch (error) { toast('Gagal memulihkan: ' + error.message, 'error'); if (scan) render(scan); }
        }
        button.addEventListener('click', () => { ensureDialog(); if (!dialog.open) dialog.showModal(); run(); });
        document.addEventListener('close', (event) => { if (dialog && event.target === dialog) button.focus(); }, true);
        rescanBadge = () => post('scan').then((data) => { scan = data.scan; setBadge(scan.summary.missing); }).catch(() => {});

        if (scan && scan.summary) {   // keadaan awal dari server: lencana + satu pemberitahuan per sesi
            setBadge(scan.summary.missing);
            if (scan.summary.missing > 0) {
                let seen = false; const flag = 'lkuLoadHint:' + selected;
                try { seen = sessionStorage.getItem(flag) === '1'; sessionStorage.setItem(flag, '1'); } catch (e) { /* tanpa penyimpanan: tampilkan saja */ }
                if (!seen) toast(scan.summary.missing + ' bagian titik URL belum lengkap (data, pemuat tur, atau judul di Terjemahan). Klik Load Titik URL untuk memulihkannya.', 'warn');
            }
        }
    })();

    fillAddSelect(); renderLinks(); renderRows(); setDirty(); if (!LIST_ONLY) startPlayer(); checkOnline();
})();
