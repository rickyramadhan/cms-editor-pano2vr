// Peta jalur Auto Hotspot Connect: titik = panorama pada posisi GPS-nya, garis = hotspot (yang sudah ada, usulan
// dicentang, penghubung jalur). Klik titik untuk rute terpendek mengikuti arah hotspot (Dijkstra, walkRoutes).
// Modul plan harus diimpor dengan URL yang sama persis dengan hotspot-connect.mjs supaya satu instans.
// basemap: true = latar peta asli (Leaflet, hotspot-connect-geo.mjs) dengan pilihan Satelit / Peta / Skema (SVG di bawah).
import {gpsDistance, pathTo, walkRoutes} from './hotspot-connect-plan.mjs?v=11';
import {BASES, geoView, loadLeaflet} from './hotspot-connect-geo.mjs?v=1';

const NS = 'http://www.w3.org/2000/svg';
const W = 1000, H = 640;   // satuan peta besar
const FAR = 3000;          // m dari titik tengah: lebih jauh dari ini dianggap GPS salah, ditaruh di baris "Tanpa GPS"

function make(tag, attrs, parent, text) {
    const el = document.createElementNS(NS, tag);
    for (const [k, v] of Object.entries(attrs || {})) el.setAttribute(k, v);
    if (text) el.textContent = text;
    parent?.append(el);
    return el;
}
function html(tag, text, className) {
    const el = document.createElement(tag);
    if (text) el.textContent = text;
    if (className) el.className = className;
    return el;
}
function coords(n) {
    const lat = Number(n.lat), lng = Number(n.lng);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180 || (lat === 0 && lng === 0)) return null;
    return [lat, lng];
}
const meters = m => m >= 1000 ? (m / 1000).toFixed(1).replace('.', ',') + ' km' : Math.round(m) + ' m';
const MODE_KEY = 'cmsHotspotMapBase';
const MODES = {...Object.fromEntries(Object.entries(BASES).map(([k, b]) => [k, b.name])), skema: 'Skema'};

// Koordinat asli untuk peta Leaflet: tanpa GPS atau lebih dari FAR m dari titik tengah = "posisi tidak diketahui".
function geoLayout(nodes) {
    const pts = [], loose = [], pos = new Map();
    for (const n of nodes) { const c = coords(n); if (c) pts.push({n, c}); else loose.push(n); }
    if (pts.length) {
        const mid = values => values.sort((a, b) => a - b)[values.length >> 1];
        const lat0 = mid(pts.map(p => p.c[0])), lng0 = mid(pts.map(p => p.c[1])), kx = 111320 * Math.cos(lat0 * Math.PI / 180);
        for (const p of pts) {
            if (Math.hypot((p.c[1] - lng0) * kx, (lat0 - p.c[0]) * 110540) > FAR) loose.push(p.n);
            else pos.set(p.n.id, p.c);
        }
    }
    return {pos, loose};
}

/**
 * Posisi tiap panorama di kotak w x h (utara di atas, skala sama ke dua arah). sep = jarak minimal antartitik, supaya
 * titik yang berimpit (dua drone 1 m) tetap bisa diklik. strip = panorama tanpa GPS dijajarkan di bawah.
 */
function layout(nodes, w, h, pad, sep, strip) {
    const pos = new Map(), loose = [];
    let pts = [], power = 1;
    for (const n of nodes) { const c = coords(n); if (c) pts.push({n, c}); else loose.push(n); }
    if (pts.length) {
        const mid = values => values.sort((a, b) => a - b)[values.length >> 1];
        const lat0 = mid(pts.map(p => p.c[0])), lng0 = mid(pts.map(p => p.c[1]));
        const kx = 111320 * Math.cos(lat0 * Math.PI / 180), ky = 110540;
        for (const p of pts) { p.x = (p.c[1] - lng0) * kx; p.y = (lat0 - p.c[0]) * ky; }
        for (const p of pts) if (Math.hypot(p.x, p.y) > FAR) loose.push(p.n);
        pts = pts.filter(p => Math.hypot(p.x, p.y) <= FAR);
        // Beberapa titik jauh (drone 600 m) membuat kelompok darat yang rapat jadi satu gumpalan. Jarak dari titik tengah
        // diringkas (r^k, arah tetap benar) sampai titik terjauh paling banyak 12x jarak antartetangga yang umum.
        const nearest = pts.map(p => Math.min(...pts.filter(q => q !== p).map(q => Math.hypot(q.x - p.x, q.y - p.y))));
        const spacing = Math.max(3, mid(nearest.filter(Number.isFinite)) || 3);
        const reach = Math.max(0, ...pts.map(p => Math.hypot(p.x, p.y)));
        if (pts.length > 2 && reach / spacing > 12) {
            power = Math.max(0.3, Math.log(12) / Math.log(reach / spacing));
            for (const p of pts) {
                const r = Math.hypot(p.x, p.y);
                if (r > 0) { const k = Math.pow(r, power) / r; p.x *= k; p.y *= k; }
            }
        }
    }
    const band = strip && loose.length ? 64 : 0, inner = h - band;
    if (pts.length) {
        const xs = pts.map(p => p.x), ys = pts.map(p => p.y);
        const minX = Math.min(...xs), maxX = Math.max(...xs), minY = Math.min(...ys), maxY = Math.max(...ys);
        const s = Math.min((w - 2 * pad) / Math.max(maxX - minX, 30), (inner - 2 * pad) / Math.max(maxY - minY, 30));
        const cx = (minX + maxX) / 2, cy = (minY + maxY) / 2;
        for (const p of pts) { p.X = w / 2 + (p.x - cx) * s; p.Y = inner / 2 + (p.y - cy) * s; }
        for (let round = 0; round < 40; round++) {
            let moved = false;
            for (let i = 0; i < pts.length; i++) for (let j = i + 1; j < pts.length; j++) {
                const a = pts[i], b = pts[j];
                let dx = b.X - a.X, dy = b.Y - a.Y, d = Math.hypot(dx, dy);
                if (d >= sep) continue;
                if (d < 0.01) { dx = Math.cos(i * 2.4 + j); dy = Math.sin(i * 2.4 + j); d = 1; }
                const push = (sep - d) / 2 / d;
                a.X -= dx * push; a.Y -= dy * push; b.X += dx * push; b.Y += dy * push; moved = true;
            }
            if (!moved) break;
        }
        for (const p of pts) pos.set(p.n.id, {x: p.X, y: p.Y, gps: true});
    }
    if (band) loose.forEach((n, i) => pos.set(n.id, {x: pad + (w - 2 * pad) * (i + 0.5) / loose.length, y: h - band / 2 + 8, gps: false}));
    return {pos, band: band ? h - band : null, condensed: power < 0.98};
}

/**
 * open = tombol peta kecil di kepala dialog, dialog = pop-up peta besar, onShowRow(id) = gulir ke baris panorama di daftar.
 * update({nodes, edges, kinds, route, ok, text, label}) dipanggil tiap centang berubah; update(null) saat memindai ulang.
 */
export function routeMap({open, dialog, onShowRow, basemap = false}) {
    const svg = dialog.querySelector('.ac-map-svg'), stage = dialog.querySelector('.ac-map-stage'), tip = dialog.querySelector('.ac-map-tip');
    const fromSel = dialog.querySelector('[data-map-from]'), toSel = dialog.querySelector('[data-map-to]');
    const info = dialog.querySelector('.ac-map-info'), statusEl = dialog.querySelector('.ac-map-status'), scaleNote = dialog.querySelector('.ac-map-scale');
    let data = null, nodes = new Map(), big = null, view = null, start = null, target = null, walk = null, longest = null, drag = null;
    const label = id => data.label(id);

    // Latar peta asli: Leaflet dimuat saat menganggur, peta dibuat saat pertama kali dibuka.
    let mode = 'skema', geo = null, geoLoading = null, geoFailed = false, geoPos = {pos: new Map(), loose: []};
    const switcher = html('div', '', 'ac-map-base');
    if (basemap) {
        try { mode = localStorage.getItem(MODE_KEY); } catch (e) { mode = null; }
        if (!MODES[mode]) mode = 'sat';
        switcher.setAttribute('role', 'group'); switcher.setAttribute('aria-label', 'Latar peta');
        for (const [key, name] of Object.entries(MODES)) {
            const b = html('button', name);
            b.type = 'button'; b.dataset.mapBase = key;
            b.onclick = () => {
                const was = useGeo();
                mode = key;
                try { localStorage.setItem(MODE_KEY, key); } catch (e) {}
                paintSwitch();
                if (data && dialog.open) refresh(null, {fit: !was});
            };
            switcher.append(b);
        }
        stage.append(switcher);
        (window.requestIdleCallback || setTimeout)(() => loadLeaflet().catch(() => {}));
    }
    const geoReady = () => basemap && !geoFailed && geoPos.pos.size >= 2;
    const useGeo = () => mode !== 'skema' && geoReady();
    function paintSwitch() {
        const ready = geoReady(), shown = useGeo() ? mode : 'skema';
        for (const b of switcher.children) {
            const off = b.dataset.mapBase !== 'skema' && !ready;
            b.disabled = off;
            b.title = off ? (geoFailed ? 'Peta tidak bisa dimuat' : 'Butuh GPS minimal 2 panorama') : '';
            b.setAttribute('aria-pressed', b.dataset.mapBase === shown ? 'true' : 'false');
        }
    }
    function ensureGeo() {
        return geoLoading ||= loadLeaflet()
            .then(L => { geo = geoView(L, stage, {onSelect: (id, key) => select(id, key)}); })
            .catch(() => { geoFailed = true; paintSwitch(); });
    }

    // Satu garis per pasangan panorama; arah dicatat supaya hotspot satu arah diberi panah.
    function pairs() {
        const out = new Map();
        for (const [a, targets] of data.edges) for (const b of targets) {
            const [x, y] = a < b ? [a, b] : [b, a], key = x + '|' + y;
            const p = out.get(key) || {a: x, b: y, ab: false, ba: false, kind: 'old'};
            if (a === x) p.ab = true; else p.ba = true;
            const kind = data.kinds.get(a + '>' + b) || 'old';
            if (kind === 'journey' || (kind === 'new' && p.kind === 'old')) p.kind = kind;
            out.set(key, p);
        }
        return [...out.values()];
    }
    const stateOf = id => !data.edges.get(id)?.size ? 'empty' : data.route.main && !data.route.main.has(id) ? 'split' : 'ok';

    function drawThumb() {
        const thumb = open.querySelector('svg'), small = open.querySelector('small');
        thumb.replaceChildren();
        open.disabled = !data;
        if (!data) { delete open.dataset.ok; small.textContent = 'Menunggu pemeriksaan'; return; }
        open.dataset.ok = data.ok ? 'yes' : 'no';
        small.textContent = data.ok ? data.nodes.length + ' titik · bersambung' : data.route.groups + ' kelompok terpisah';
        const {pos} = layout(data.nodes, 120, 40, 5, 3, false);
        if (!pos.size) { make('text', {x: 60, y: 24, 'text-anchor': 'middle', class: 'ac-thumb-none'}, thumb, 'tanpa GPS'); return; }
        for (const p of pairs()) {
            const a = pos.get(p.a), b = pos.get(p.b);
            if (a && b) make('line', {x1: a.x, y1: a.y, x2: b.x, y2: b.y, 'data-kind': p.kind}, thumb);
        }
        for (const n of data.nodes) {
            const p = pos.get(n.id);
            if (p) make('circle', {cx: p.x, cy: p.y, r: n.air ? 2.1 : 1.6, 'data-state': stateOf(n.id)}, thumb);
        }
    }

    // viewBox mengikuti rasio kotak peta (tanpa ruang kosong), jadi 1 satuan = clientWidth / view.w piksel.
    // Setelah tata letak ada, dipaskan ke sebaran titiknya (bukan kotak 1000 x 640) supaya ruang peta terpakai.
    function fit() {
        const aspect = (stage.clientHeight || H) / (stage.clientWidth || W);
        let box = {x: 0, y: 0, w: W, h: H};
        if (big?.pos.size) {
            const xs = [...big.pos.values()].map(p => p.x), ys = [...big.pos.values()].map(p => p.y);
            if (big.band !== null) ys.push(big.band);
            const minX = Math.min(...xs), maxX = Math.max(...xs), minY = Math.min(...ys), maxY = Math.max(...ys);
            const padX = Math.max(40, (maxX - minX) * 0.08), padY = Math.max(40, (maxY - minY) * 0.08);
            box = {x: minX - padX, y: minY - padY, w: maxX - minX + 2 * padX, h: maxY - minY + 2 * padY};
        }
        const w = Math.max(box.w, box.h / aspect), h = w * aspect;
        view = {x: box.x + (box.w - w) / 2, y: box.y + (box.h - h) / 2, w, h};
    }
    const setView = () => svg.setAttribute('viewBox', [view.x, view.y, view.w, view.h].join(' '));
    function zoom(factor, fx = 0.5, fy = 0.5) {
        const w = Math.min(Math.max(view.w * factor, W / 30), W * 3), k = w / view.w;
        const mx = view.x + view.w * fx, my = view.y + view.h * fy;
        view = {x: mx - (mx - view.x) * k, y: my - (my - view.y) * k, w, h: view.h * k};
        draw();
    }
    function arrow(parent, from, to, size, gap, cls, kind, dim) {
        const dx = to.x - from.x, dy = to.y - from.y, len = Math.hypot(dx, dy);
        if (len < gap + size * 1.5) return;
        const ux = dx / len, uy = dy / len, tx = to.x - ux * gap, ty = to.y - uy * gap, bx = tx - ux * size, by = ty - uy * size, half = size * 0.55;
        const el = make('path', {d: `M${tx} ${ty}L${bx - uy * half} ${by + ux * half}L${bx + uy * half} ${by - ux * half}Z`, class: cls}, parent);
        if (kind) el.dataset.kind = kind;
        if (dim) el.dataset.dim = '';
    }

    function draw(opts = {}) {
        if (!data) return;
        const g = useGeo();
        stage.dataset.base = g ? mode : 'skema';
        scaleNote.hidden = g || !big?.condensed;
        if (g && !geo) { ensureGeo().then(() => draw({...opts, fit: true})); return; }
        geo?.show(g);
        if (g) {
            const steps = start && target && walk?.dist.has(target) ? pathTo(walk.prev, target) : [];
            geo.render({base: mode, nodes: data.nodes, pos: geoPos.pos, loose: geoPos.loose, pairs: pairs(), steps, start, target,
                stateOf, unreached: id => !!walk && !walk.dist.has(id), label, tip: tipText}, opts);
            return;
        }
        drawSvg();
    }
    function drawSvg() {
        if (!data || !view || !big) return;
        const ppu = (stage.clientWidth || W) / view.w, u = px => px / ppu;   // ukuran tetap di layar walau diperbesar
        setView();
        svg.replaceChildren();
        const {pos, band} = big;
        if (band !== null) {
            make('line', {x1: 0, x2: W, y1: band, y2: band, class: 'ac-map-band'}, svg);
            make('text', {x: view.x + u(12), y: band + u(16), 'font-size': u(11), class: 'ac-map-band-text'}, svg, 'Tanpa GPS (atau GPS lebih dari 3 km): posisi tidak diketahui');
        }
        const steps = start && target && walk?.dist.has(target) ? pathTo(walk.prev, target) : [];
        const onRoute = new Set(steps.flatMap(s => [s.from + '|' + s.to, s.to + '|' + s.from]));
        const routeNodes = new Set(steps.flatMap(s => [s.from, s.to]));
        const edges = make('g', {}, svg), route = make('g', {}, svg), dots = make('g', {}, svg), labels = make('g', {}, svg);
        for (const p of pairs()) {
            const a = pos.get(p.a), b = pos.get(p.b);
            if (!a || !b) continue;
            const dim = steps.length > 0 && !onRoute.has(p.a + '|' + p.b);
            const line = make('line', {x1: a.x, y1: a.y, x2: b.x, y2: b.y, class: 'ac-map-edge', 'data-kind': p.kind}, edges);
            if (dim) line.dataset.dim = '';
            if (!(p.ab && p.ba)) arrow(edges, p.ab ? a : b, p.ab ? b : a, u(8), u(9), 'ac-map-arrow', p.kind, dim);
        }
        for (const s of steps) {
            const a = pos.get(s.from), b = pos.get(s.to);
            if (!a || !b) continue;
            make('line', {x1: a.x, y1: a.y, x2: b.x, y2: b.y, class: 'ac-map-route'}, route);
            arrow(route, a, b, u(11), u(12), 'ac-map-route-arrow');
        }
        for (const n of data.nodes) {
            const p = pos.get(n.id);
            if (!p) continue;
            const g = make('g', {class: 'ac-map-node', 'data-id': n.id, 'data-state': stateOf(n.id), tabindex: 0, role: 'button',
                'aria-label': label(n.id) + (n.air ? ', drone' : ', darat')}, dots);
            if (walk && !walk.dist.has(n.id)) g.dataset.unreached = '';
            if (steps.length && !routeNodes.has(n.id)) g.dataset.dim = '';
            if (n.id === start || n.id === target) make('circle', {cx: p.x, cy: p.y, r: u(12), class: 'ac-map-ring', 'data-role': n.id === start ? 'start' : 'end'}, g);
            const r = u(n.air ? 7.5 : 6);
            if (n.air) make('path', {d: `M${p.x} ${p.y - r}L${p.x + r} ${p.y}L${p.x} ${p.y + r}L${p.x - r} ${p.y}Z`, class: 'ac-map-dot'}, g);
            else make('circle', {cx: p.x, cy: p.y, r, class: 'ac-map-dot'}, g);
            make('circle', {cx: p.x, cy: p.y, r: u(13), class: 'ac-map-hit'}, g);   // area klik lebih besar dari titiknya
        }
        for (const id of [start, target]) {
            const p = id && pos.get(id);
            if (!p) continue;
            const right = p.x > view.x + view.w * 0.72;
            make('text', {x: p.x + (right ? -u(16) : u(16)), y: p.y + u(4), 'text-anchor': right ? 'end' : 'start',
                'font-size': u(12.5), 'stroke-width': u(4), class: 'ac-map-label'}, labels, label(id));
        }
    }

    function tipText(id) {
        const out = data.edges.get(id)?.size || 0;
        let into = 0;
        for (const targets of data.edges.values()) if (targets.has(id)) into++;
        return (nodes.get(id).air ? 'Drone' : 'Darat') + ' · ' + out + ' hotspot keluar · ' + into + ' masuk';
    }
    function showTip(id, event) {
        const rect = stage.getBoundingClientRect();
        tip.replaceChildren(html('strong', label(id)), html('span', tipText(id) + (big.pos.get(id)?.gps ? '' : ' · tanpa GPS')));
        tip.hidden = false;
        tip.style.left = Math.max(8, Math.min(event.clientX - rect.left + 14, rect.width - tip.offsetWidth - 8)) + 'px';
        tip.style.top = Math.max(8, event.clientY - rect.top - tip.offsetHeight - 12) + 'px';
    }
    const hideTip = () => { tip.hidden = true; };

    function select(id, focus) {
        if (!start) { start = id; if (target === id) target = null; }
        else if (id === start) start = target = null;
        else target = id;
        refresh(focus ? id : null);
    }
    function refresh(focusId, opts = {}) {
        walk = start ? walkRoutes(data.nodes, data.edges, start) : null;
        fromSel.value = start || ''; toSel.value = target || '';
        draw({reveal: true, focusId, ...opts}); renderInfo();
        if (focusId && !useGeo()) svg.querySelector('[data-id="' + CSS.escape(focusId) + '"]')?.focus();
    }
    // Rute terpendek terpanjang di tur: dari panorama mana pun, berapa langkah paling banyak untuk sampai ke panorama lain.
    function computeLongest() {
        let best = null;
        for (const n of data.nodes) {
            const w = walkRoutes(data.nodes, data.edges, n.id);
            for (const [id, hops] of w.hops) if (!best || hops > best.hops || (hops === best.hops && w.dist.get(id) > best.dist)) best = {from: n.id, to: id, hops, dist: w.dist.get(id)};
        }
        return best?.hops ? best : null;
    }
    function button(text, onclick, className) {
        const b = html('button', text, className);
        b.type = 'button'; b.onclick = onclick;
        return b;
    }
    function renderInfo() {
        info.replaceChildren();
        if (!start) {
            info.append(html('p', 'Klik titik panorama, atau pilih Dari dan Ke, untuk melihat rute terpendek mengikuti arah hotspot (algoritma Dijkstra).', 'ac-map-hint'));
            if (longest) {
                const p = html('p', '', 'ac-map-fact');
                p.append('Rute terpanjang di tur ini: ', html('strong', longest.hops + ' langkah'), ', dari ' + label(longest.from) + ' ke ' + label(longest.to) + '. ',
                    button('Tampilkan', () => { start = longest.from; target = longest.to; refresh(); }, 'ac-map-link'));
                info.append(p);
            }
            return;
        }
        const n = nodes.get(start), head = html('div', '', 'ac-map-pick'), name = html('div');
        if (n.thumb) { const img = html('img'); img.src = n.thumb; img.alt = ''; head.append(img); }
        name.append(html('strong', label(start)), html('small', (n.air ? 'Drone' : 'Darat') + ' · ' + start));
        head.append(name); info.append(head);
        const others = data.nodes.length - 1, reached = walk.dist.size - 1;
        const reach = html('p', reached === others ? 'Dari sini semua ' + others + ' panorama lain bisa dicapai.'
            : 'Dari sini hanya ' + reached + ' dari ' + others + ' panorama lain yang bisa dicapai.', 'ac-map-fact');
        reach.dataset.ok = reached === others ? 'yes' : 'no';
        info.append(reach);
        const missing = data.nodes.filter(x => !walk.dist.has(x.id));
        if (missing.length) info.append(html('p', 'Tidak bisa dicapai: ' + missing.slice(0, 6).map(x => label(x.id)).join(', ')
            + (missing.length > 6 ? ' +' + (missing.length - 6) : '') + '.', 'ac-map-warn'));
        if (!target) {
            let far = null;
            for (const [id, hops] of walk.hops) if (!far || hops > far.hops) far = {id, hops};
            if (far?.hops) info.append(html('p', 'Paling jauh: ' + label(far.id) + ', ' + far.hops + ' langkah. Klik titik lain untuk melihat rutenya.', 'ac-map-hint'));
        } else if (!walk.dist.has(target)) {
            info.append(html('p', 'Tidak ada jalan dari ' + label(start) + ' ke ' + label(target)
                + '. Centang Penghubung jalur atau tambah hotspot lewat Edit di panorama.', 'ac-map-warn'));
        } else {
            const steps = pathTo(walk.prev, target);
            const lengths = steps.map(s => gpsDistance(nodes.get(s.from), nodes.get(s.to)));
            const total = lengths.reduce((sum, m) => sum + (m ?? 0), 0);
            const p = html('p', '', 'ac-map-fact');
            p.dataset.ok = 'yes';
            p.append('Rute terpendek ke ' + label(target) + ': ', html('strong', steps.length + ' langkah'),
                lengths.every(m => m !== null) ? ' · ±' + meters(total) : '');
            const list = html('ol', '', 'ac-map-steps');
            list.append(html('li', label(start)));
            steps.forEach((s, i) => {
                const li = html('li');
                li.append(html('span', label(s.to)), html('small', lengths[i] === null ? 'tanpa GPS' : meters(lengths[i])));
                list.append(li);
            });
            info.append(p, list);
        }
        const actions = html('div', '', 'ac-map-actions');
        actions.append(button('Lihat di daftar', () => { const id = target || start; dialog.close(); onShowRow(id); }),
            button('Pilih ulang', () => { start = target = null; refresh(); }));
        info.append(actions);
    }
    function fillSelects() {
        const sorted = data.nodes.map(n => [n.id, label(n.id) + (n.air ? ' · drone' : '')])
            .sort((a, b) => a[1].localeCompare(b[1], 'id', {numeric: true}));
        fromSel.replaceChildren(new Option('Pilih panorama awal', ''), ...sorted.map(([id, text]) => new Option(text, id)));
        toSel.replaceChildren(new Option('Pilih tujuan', ''), ...sorted.map(([id, text]) => new Option(text, id)));
    }

    svg.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        drag = {x: event.clientX, y: event.clientY, vx: view.x, vy: view.y, moved: false, id: event.target.closest('[data-id]')?.dataset.id};
        svg.setPointerCapture(event.pointerId);
    });
    svg.addEventListener('pointermove', event => {
        if (!drag) {
            const node = event.target.closest?.('[data-id]');
            if (node) showTip(node.dataset.id, event); else hideTip();
            return;
        }
        const dx = event.clientX - drag.x, dy = event.clientY - drag.y;
        if (!drag.moved && Math.hypot(dx, dy) < 4) return;
        drag.moved = true; stage.dataset.dragging = ''; hideTip();
        const ppu = stage.clientWidth / view.w;
        view.x = drag.vx - dx / ppu; view.y = drag.vy - dy / ppu;
        setView();
    });
    svg.addEventListener('pointerup', () => {
        const done = drag;
        drag = null; delete stage.dataset.dragging;
        if (done && !done.moved && done.id) select(done.id);
    });
    svg.addEventListener('pointercancel', () => { drag = null; delete stage.dataset.dragging; });
    svg.addEventListener('pointerleave', hideTip);
    svg.addEventListener('wheel', event => {
        event.preventDefault();
        const rect = svg.getBoundingClientRect();
        zoom(event.deltaY < 0 ? 1 / 1.25 : 1.25, (event.clientX - rect.left) / rect.width, (event.clientY - rect.top) / rect.height);
    }, {passive: false});
    svg.addEventListener('keydown', event => {
        const node = event.target.closest?.('[data-id]');
        if (node && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); select(node.dataset.id, true); }
    });
    dialog.querySelector('[data-map-zoom=in]').onclick = () => useGeo() ? geo?.zoom(1) : zoom(1 / 1.4);
    dialog.querySelector('[data-map-zoom=out]').onclick = () => useGeo() ? geo?.zoom(-1) : zoom(1.4);
    dialog.querySelector('[data-map-fit]').onclick = () => { if (useGeo()) geo?.fit(); else { fit(); draw(); } };
    dialog.querySelector('[data-map-close]').onclick = () => dialog.close();
    fromSel.onchange = () => { start = fromSel.value || null; if (target === start) target = null; refresh(); };
    toSel.onchange = () => { target = toSel.value || null; if (target === start) target = null; refresh(); };
    new ResizeObserver(() => {
        if (!dialog.open || !view) return;
        if (useGeo()) { geo?.invalidate(); return; }
        view.h = view.w * (stage.clientHeight / Math.max(1, stage.clientWidth));
        draw();
    }).observe(stage);
    open.addEventListener('click', () => {
        if (!data) return;
        dialog.showModal();
        geoPos = basemap ? geoLayout(data.nodes) : {pos: new Map(), loose: []};
        paintSwitch();
        big = null; fit();
        big = layout(data.nodes, W, H, 40, 18 * view.w / (stage.clientWidth || W), true);   // titik minimal ±18 px terpisah di layar
        scaleNote.hidden = !big.condensed;
        if (!nodes.has(start)) start = null;
        if (!nodes.has(target)) target = null;
        statusEl.textContent = data.text; statusEl.dataset.ok = data.ok ? 'yes' : 'no';
        fillSelects(); longest = computeLongest(); hideTip(); fit(); refresh(null, {fit: true});
    });

    return {
        update(next) {
            data = next;
            nodes = new Map((next?.nodes || []).map(n => [n.id, n]));
            if (!next) { start = target = null; big = null; }
            drawThumb();
        }
    };
}
