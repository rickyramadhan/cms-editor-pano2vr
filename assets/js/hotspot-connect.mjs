import {DRONE_NAME, connectPlan, journey, journeyEdges, panoramaLabel, photoSignature} from './hotspot-connect-plan.mjs?v=11';
import {routeMap} from './hotspot-connect-map.mjs?v=6';

const get = id => document.getElementById(id);
const dialog = get('acDialog'), status = get('acStatus'), progress = get('acProgress');
const list = get('acList'), radius = get('acRadius'), radiusAir = get('acRadiusAir'), scanButton = get('acScan');
const apply = get('acApply'), all = get('acAll'), close = dialog.querySelector('[data-ac-close]');
const state = JSON.parse(get('acState').textContent);
const metadata = new Map(state.panoramas.map(n => [n.nodeId, n]));
const rows = new Map();
let snapshot, phase = 'idle', scanId = 0, choices = [], groupBoxes = {}, scanned = [], journeyNote = null;
const map = routeMap({open: get('acMapOpen'), dialog: get('acMapDialog'), onShowRow: showRow, basemap: true});
const KIND = {'air-ground': 'Drone → darat', 'ground-air': 'Darat → drone', 'air-air': 'Drone → drone', 'ground-ground': 'Darat → darat'};

function element(tag, text, className) {
    const el = document.createElement(tag);
    if (text) el.textContent = text;
    if (className) el.className = className;
    return el;
}
function setPhase(next) {
    phase = next;
    scanButton.disabled = radius.disabled = radiusAir.disabled = ['scanning', 'saving', 'saved'].includes(next);
    close.disabled = next === 'saving';
    close.textContent = next === 'saved' ? 'Kembali ke editor' : 'Tutup';
    refreshSelection();
}
function refreshSelection() {
    const selected = choices.filter(c => c.check.checked).length;
    all.disabled = phase !== 'review' || !choices.length;
    all.checked = selected > 0 && selected === choices.length;
    all.indeterminate = selected > 0 && selected < choices.length;
    apply.disabled = phase !== 'review' || !selected || radius.valueAsNumber !== snapshot?.ground || radiusAir.valueAsNumber !== snapshot?.air;
    apply.textContent = selected ? 'Simpan ' + selected + ' perubahan' : 'Simpan pilihan ke pano.xml';
    if (phase === 'review') markEmpty();
}
// Diperiksa ulang tiap centang berubah, dengan hotspot lama + usulan yang dicentang:
// panorama tanpa hotspot keluar, kelompok yang berputar di dalam saja (buntu), dan kelompok yang tak bisa dimasuki.
function markEmpty() {
    const edges = journeyEdges(scanned, n => choices.filter(c => c.from === n.id).map(c => ({to: c.item.to, id: c.item.id, checked: c.check.checked})));
    const route = journey(scanned, edges), closed = new Set(), unreached = new Set();
    // Kelompok terbesar dianggap jalur utama: yang ditandai hanya panorama yang terpisah darinya.
    for (const g of route.closed) if (g !== route.main) for (const id of g) closed.add(id);
    for (const g of route.unreached) if (g !== route.main) for (const id of g) unreached.add(id);
    let empty = 0;
    for (const [id, entry] of rows) {
        if (!entry.node) continue;
        const none = !edges.get(id)?.size;
        const message = none ? 'Belum ada hotspot · centang minimal satu'
            : closed.has(id) ? 'Buntu · tidak ada jalan kembali ke jalur utama'
            : unreached.has(id) ? 'Belum bisa dicapai dari jalur utama' : '';
        entry.none = none;
        entry.row.classList.toggle('is-empty', !!message);
        entry.note.classList.toggle('is-empty', !!message);
        entry.note.textContent = message || entry.base;
        if (none) empty++;
    }
    const groups = [...new Set([...route.closed, ...route.unreached])].filter(g => g !== route.main);
    const name = id => rows.get(id)?.node?.label || id, ok = route.groups <= 1;
    const text = ok ? 'Jalur bersambung: semua ' + scanned.length + ' panorama bisa saling dicapai.'
        : 'Jalur belum bersambung: ' + route.groups + ' kelompok terpisah. Terpisah dari jalur utama: '
            + groups.map(g => { const ids = [...g]; return ids.slice(0, 2).map(name).join(', ') + (ids.length > 2 ? ' +' + (ids.length - 2) : ''); }).join(' · ')
            + '. Centang Penghubung jalur atau Terdekat, atau tambah lewat Edit di panorama.';
    if (journeyNote) { journeyNote.dataset.ok = ok ? 'yes' : 'no'; journeyNote.textContent = text; }
    // Peta jalur: garis hijau = usulan dicentang, putus-putus = penghubung jalur, abu-abu = hotspot yang sudah ada.
    const kinds = new Map();
    for (const c of choices) if (c.check.checked && !c.item.id) kinds.set(c.from + '>' + c.item.to, c.item.journey ? 'journey' : 'new');
    map.update({nodes: scanned, edges, kinds, route, ok, text, label: name});
    return {empty, groups: route.groups};
}
// Panorama tanpa hotspot keluar ("Belum ada hotspot · centang minimal satu") ditaruh paling atas agar langsung terlihat.
// Dijalankan sekali setelah pemeriksaan selesai supaya baris tidak meloncat saat pengguna mencentang.
function prioritizeEmptyRows() {
    const hasEmpty = {air: false, ground: false};
    for (const [kind, group] of Object.entries(groupBoxes)) {
        const emptyRows = [];
        for (const entry of rows.values()) {
            if (entry.node && (entry.node.air ? 'air' : 'ground') === kind && entry.none) emptyRows.push(entry.row);
        }
        if (!emptyRows.length) continue;
        hasEmpty[kind] = true;
        group.box.firstElementChild?.after(...emptyRows);
    }
    if (hasEmpty.ground && !hasEmpty.air && groupBoxes.air?.box && groupBoxes.ground?.box) {
        list.insertBefore(groupBoxes.ground.box, groupBoxes.air.box);
    }
}
// Dari peta: tutup peta, gulir ke baris panorama itu dan sorot sebentar.
function showRow(id) {
    const row = rows.get(id)?.row;
    if (!row) return;
    row.scrollIntoView({block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
    row.classList.remove('is-flash'); void row.offsetWidth; row.classList.add('is-flash');
}
async function request(action, extra = {}) {
    const response = await fetch('hotspot-connect.php', {method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action, project: state.project, location: state.location, csrf: state.csrf, ...extra})});
    if (!response.ok) throw new Error((await response.json()).message || 'Permintaan gagal.');
    return response;
}
const frame = () => new Promise(resolve => requestAnimationFrame(resolve));
async function signature(url) {
    if (!url || new URL(url, location.href).origin !== location.origin) return null;
    return new Promise(resolve => {
        const img = new Image();
        const finish = value => { clearTimeout(timer); img.onload = img.onerror = null; resolve(value); };
        const timer = setTimeout(() => finish(null), 3500);
        img.onerror = () => finish(null);
        img.onload = () => {
            try {
                const canvas = document.createElement('canvas');
                canvas.width = 8; canvas.height = 6;
                const ctx = canvas.getContext('2d', {willReadFrequently: true});
                ctx.drawImage(img, 0, 0, 8, 6);
                finish(photoSignature(ctx.getImageData(0, 0, 8, 6).data));
            } catch { finish(null); }
        };
        img.src = url;
    });
}
function thumbnail(url) {
    if (!url) return element('span', '', 'ac-thumb-empty');
    const img = element('img'); img.src = url; img.alt = ''; img.loading = 'lazy';
    img.onerror = () => img.replaceWith(element('span', '', 'ac-thumb-empty'));
    return img;
}
// Wadah per jenis: panorama drone di atas (usulan drone ke darat), panorama darat di bawah.
function addGroup(kind, title, hint) {
    const box = element('section', '', 'ac-group'), head = element('header', '', 'ac-group-head'), count = element('span', '', 'ac-group-count');
    box.dataset.kind = kind;
    head.append(element('h4', title), count, element('p', hint));
    box.append(head); list.append(box);
    return {box, count, total: 0};
}
function addRow(node) {
    const row = element('section', '', 'ac-row'), heading = element('div', '', 'ac-heading'), name = element('div', '', 'ac-name');
    name.append(element('strong', node.label || node.id));
    const gps = node.gpsFrom === 'photo' ? ' · GPS dari foto asli' : node.gpsFrom === '' ? ' · tanpa GPS' : '';
    if (node.label || gps) name.append(element('small', node.id + gps));
    const note = element('small', 'Menunggu', 'ac-note');
    heading.append(thumbnail(node.thumb), name, note); row.append(heading);
    const group = groupBoxes[node.air ? 'air' : 'ground'];
    group.box.append(row); group.total++;
    rows.set(node.id, {row, note, base: 'Menunggu'});
}
function showPlan(nodes, plan) {
    const byId = new Map(nodes.map(n => [n.id, n])), suggested = {air: 0, ground: 0};
    for (const message of plan.notes || []) list.prepend(element('p', message, 'ac-msg'));
    journeyNote = element('p', '', 'ac-journey'); list.prepend(journeyNote);   // diisi markEmpty, berubah tiap centang
    for (const node of nodes) {
        const entry = rows.get(node.id), {row, note} = entry, {items, notes} = plan.get(node.id);
        entry.node = node;
        entry.base = note.textContent = items.length ? items.length + ' usulan' : node.links.length ? 'Sudah tersambung' : 'Tanpa koneksi keluar';
        note.classList.toggle('has-items', items.length > 0);
        row.classList.toggle('is-quiet', !items.length && !notes.length);
        suggested[node.air ? 'air' : 'ground'] += items.length;
        const box = element('div', '', 'ac-choices');
        for (const item of items) {
            const target = byId.get(item.to), targetName = target?.label || item.to;
            const line = element('div', '', 'ac-choice'), pick = element('label', '', 'ac-pick'), check = element('input');
            check.type = 'checkbox'; check.checked = item.checked; check.onchange = refreshSelection;
            const text = element('span', '', 'ac-dest');
            const detail = element('small'), kind = element('span', KIND[item.kind] || '', 'ac-kind');
            kind.dataset.kind = item.kind || '';
            detail.append(kind);
            if (item.distance !== undefined) {   // jarak GPS yang tertangkap; jingga bila di luar batas jarak
                const meters = element('span', item.distance + ' m', 'ac-dist');
                if (/di luar batas/.test(item.reason)) meters.dataset.far = '';
                detail.append(meters);
            }
            detail.append(item.to + ' · ' + item.reason + (item.size ? ' · ukuran ' + item.size + '%' : ''));
            text.append(element('strong', 'Ke ' + targetName), detail);
            pick.append(check, thumbnail(metadata.get(item.to)?.thumb), text);
            const title = element('input', '', 'ac-title'); title.type = 'text'; title.maxLength = 120; title.value = item.title;
            title.placeholder = 'Judul hotspot';
            title.setAttribute('aria-label', 'Judul hotspot dari ' + (node.label || node.id) + ' ke ' + targetName);
            line.append(pick, title); box.append(line);
            choices.push({from: node.id, item, check, title});
        }
        if (items.length) row.append(box);
        for (const message of new Set(notes)) row.append(element('p', message, 'ac-msg'));
    }
    for (const [kind, group] of Object.entries(groupBoxes)) {
        group.count.textContent = group.total + ' panorama' + (suggested[kind] ? ' · ' + suggested[kind] + ' usulan' : '');
        group.box.hidden = !group.total;
    }
}
async function scan() {
    if (!radius.reportValidity() || !radiusAir.reportValidity()) return;
    const current = ++scanId, limits = {ground: radius.valueAsNumber, air: radiusAir.valueAsNumber};
    snapshot = null; choices = []; scanned = []; journeyNote = null; rows.clear(); list.replaceChildren(); map.update(null);
    groupBoxes = {
        air: addGroup('air', 'Panorama drone', 'Kartu ke panorama darat di bawah drone dan ikon ke drone lain. Tilt dihitung dari tinggi drone, periksa posisinya di panorama.'),
        ground: addGroup('ground', 'Panorama darat', 'Hotspot antarpanorama darat dan satu ikon naik ke drone terdekat.')
    };
    setPhase('scanning'); status.textContent = 'Membaca panorama dan hotspot…'; progress.removeAttribute('value');
    try {
        const data = await (await request('scan')).json();
        if (current !== scanId) return;
        const nodes = data.nodes;
        scanned = nodes;
        snapshot = {revision: data.revision, ...limits};
        for (const n of nodes) {
            const meta = metadata.get(n.id);
            n.thumb = meta?.thumb; n.air = !!n.air || !!meta?.air || DRONE_NAME.test(n.file || '');
            n.sceneName = state.names[n.id]; n.label = panoramaLabel(n); addRow(n);
        }
        progress.max = Math.max(1, nodes.length); progress.value = 0;
        // Baca foto dalam kelompok kecil agar progres terlihat dan server lokal tidak dibanjiri permintaan.
        for (let i = 0; i < nodes.length; i += 4) {
            const group = nodes.slice(i, i + 4);
            status.textContent = 'Memeriksa GPS dan foto · ' + i + '/' + nodes.length + ' panorama';
            for (const n of group) rows.get(n.id).note.textContent = 'Memeriksa foto…';
            await Promise.all(group.map(async n => {
                n.photo = await signature(n.thumb);
                if (current !== scanId) return;
                rows.get(n.id).note.textContent = n.photo ? 'Foto diperiksa' : 'Diperiksa tanpa foto';
                progress.value++;
            }));
            if (current !== scanId) return;
            await frame();
            if (current !== scanId) return;
        }
        status.textContent = 'Mencocokkan jalur antarpanorama…'; await frame();
        if (current !== scanId) return;
        showPlan(nodes, connectPlan(nodes, data.skins, limits));
        const drones = nodes.filter(n => n.air).length, kinds = {};
        for (const c of choices) kinds[c.item.kind] = (kinds[c.item.kind] || 0) + 1;
        const summary = Object.keys(KIND).filter(k => kinds[k]).map(k => kinds[k] + ' ' + KIND[k].toLowerCase()).join(', ');
        setPhase('review');
        const {empty, groups} = markEmpty(), fromPhoto = nodes.filter(n => n.gpsFrom === 'photo').length;
        prioritizeEmptyRows();
        status.textContent = nodes.length + ' panorama diperiksa (' + drones + ' drone, ' + (nodes.length - drones) + ' darat). '
            + (fromPhoto ? 'GPS ' + fromPhoto + ' panorama diambil dari foto aslinya. ' : '')
            + (choices.length ? 'Usulan: ' + summary + '. Periksa arah, pilihan, dan judul sebelum menyimpan.' : 'Tidak ada usulan perubahan.')
            + (empty ? ' ' + empty + ' panorama belum punya hotspot: centang usulan terdekatnya.' : '')
            + (groups > 1 ? ' Jalur belum bersambung (' + groups + ' kelompok).' : '');
    } catch (error) {
        if (current === scanId) { status.textContent = error.message; setPhase('error'); progress.value = 0; }
    }
}
async function save() {
    if (phase !== 'review' || apply.disabled) return;
    const groups = new Map();
    for (const {from, item, check, title} of choices) {
        if (!check.checked) continue;
        if (!title.value.trim()) { status.textContent = 'Isi judul hotspot yang dipilih.'; title.focus(); return; }
        if (!groups.has(from)) groups.set(from, []);
        groups.get(from).push({id: item.id, to: item.to, skin: item.skin, pan: item.pan, tilt: item.tilt, size: item.size, title: title.value.trim()});
    }
    setPhase('saving');
    for (const c of choices) c.check.disabled = c.title.disabled = true;
    for (const id of groups.keys()) rows.get(id).note.textContent = 'Menunggu penyimpanan';
    progress.max = groups.size; progress.value = 0; status.textContent = 'Menyiapkan hotspot pilihan…';
    try {
        const response = await request('save', {revision: snapshot.revision, groups: Array.from(groups, ([from, items]) => ({from, items}))});
        const reader = response.body.getReader(), decoder = new TextDecoder();
        let buffer = '', saved = 0;
        while (true) {
            const {done, value} = await reader.read();
            buffer += decoder.decode(value, {stream: !done});
            const lines = buffer.split('\n'); buffer = lines.pop();
            for (const line of lines.filter(Boolean)) {
                const event = JSON.parse(line);
                if (event.error) throw new Error(event.error);
                if (event.prepared) {
                    rows.get(event.prepared).note.textContent = 'Siap ditulis'; progress.value++;
                    status.textContent = progress.value + '/' + groups.size + ' panorama disiapkan untuk pano.xml';
                }
                if (event.saved) saved = event.saved;
            }
            if (done) break;
        }
        if (!saved) throw new Error('Konfirmasi simpan belum diterima. Periksa ulang kondisi tur.');
        for (const id of groups.keys()) rows.get(id).note.textContent = 'Tersimpan';
        status.textContent = saved + ' perubahan tersimpan. Buka Edit di panorama untuk memeriksa posisi.'; setPhase('saved');
    } catch (error) {
        for (const id of groups.keys()) rows.get(id).note.textContent = 'Perlu diperiksa ulang';
        status.textContent = error.message + ' Klik Periksa ulang untuk membaca hasil terbaru.'; setPhase('error');
    }
}
all.onchange = () => { for (const c of choices) c.check.checked = all.checked; refreshSelection(); };
radius.oninput = radiusAir.oninput = () => { refreshSelection(); status.textContent = 'Klik Periksa ulang untuk memakai jarak baru.'; };
dialog.addEventListener('cancel', e => { if (phase === 'saving') e.preventDefault(); });
dialog.addEventListener('close', () => { ++scanId; if (phase === 'saved') location.reload(); });
close.onclick = () => dialog.close();
scanButton.onclick = scan; apply.onclick = save;
if (get('autoHotspotConnect')) get('autoHotspotConnect').onclick = () => {   // tab Terjemahan tidak punya tombol ini
    if (window.cmsPanoEditorDirty) { window.cmsToast?.('Simpan perubahan editor pano.xml sebelum memeriksa koneksi.', 'info'); return; }
    dialog.showModal(); scan();
};
