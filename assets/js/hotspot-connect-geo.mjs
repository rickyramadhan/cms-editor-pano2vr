// Peta asli (Leaflet 1.9, salinan dari smart-kit/lib/leaflet di assets/vendor/leaflet) untuk peta jalur Auto Hotspot
// Connect dan Peta koneksi. Dipakai oleh hotspot-connect-map.mjs; skema SVG di sana tetap dipakai bila GPS kurang.
// Titik = panorama di koordinat GPS-nya. Titik yang bertumpuk di layar digeser sedikit (tampilan saja, dihitung ulang
// tiap zoom) supaya tetap bisa diklik; makin diperbesar makin dekat ke posisi sebenarnya.
const VENDOR = new URL('../vendor/leaflet/', import.meta.url);
const SEP = 18;   // px: jarak minimal antartitik di layar = lebar bidang klik penanda (tidak saling menutupi)

// Sama dengan pages/nearby.html Smart Kit Badung (Esri World Imagery + nama tempat, OpenStreetMap), tile asli s/d z19.
// Citra Esri tidak sama tajamnya di semua tempat (Goa Gong hanya s/d z18; Puspem/Uluwatu/Canggu z19). Tanpa
// blankTile=false Esri mengirim gambar abu-abu "Map data not yet available"; dengan itu tile yang tidak ada = 404 (kosong),
// dan zoom asli tertinggi dicek sekali per lokasi (probe) lalu sisanya diperbesar dari situ.
const IMAGERY = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}?blankTile=false';
export const BASES = {
    sat: {name: 'Satelit', layers: [
        {url: IMAGERY, attribution: 'Citra © Esri, Maxar, Earthstar Geographics', probe: true},
        {url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', attribution: ''}]},
    osm: {name: 'Peta', layers: [{url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '© kontributor <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'}]}
};
const nativeZooms = new Map();   // "lat,lng" dibulatkan ±1 km -> zoom asli tertinggi citra di sana
function imageryZoom(lat, lng) {
    const key = lat.toFixed(2) + ',' + lng.toFixed(2);
    if (!nativeZooms.has(key)) nativeZooms.set(key, (async () => {
        for (const z of [19, 18, 17, 16]) {
            const n = 2 ** z, r = lat * Math.PI / 180;
            const x = Math.floor((lng + 180) / 360 * n), y = Math.floor((1 - Math.log(Math.tan(r) + 1 / Math.cos(r)) / Math.PI) / 2 * n);
            const ok = await new Promise(done => {
                const img = new Image();
                img.onload = () => done(true); img.onerror = () => done(false);
                img.src = IMAGERY.replace('{z}', z).replace('{y}', y).replace('{x}', x);
            });
            if (ok) return z;
        }
        return 15;
    })());
    return nativeZooms.get(key);
}

let loading = null;
export function loadLeaflet() {
    if (window.L?.map) return Promise.resolve(window.L);
    return loading ||= new Promise((resolve, reject) => {
        const css = document.createElement('link');
        css.rel = 'stylesheet'; css.href = new URL('leaflet.css', VENDOR).href;
        const js = document.createElement('script');
        js.src = new URL('leaflet.js', VENDOR).href;
        js.onload = () => window.L?.map ? resolve(window.L) : reject(new Error('Leaflet tidak lengkap'));
        js.onerror = () => { loading = null; reject(new Error('Leaflet gagal dimuat')); };
        document.head.append(css, js);
    });
}

function el(tag, text, className) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
}

/** host = .ac-map-stage; onSelect(id, byKeyboard) dipanggil saat titik atau chip "tanpa posisi" diklik. */
export function geoView(L, host, {onSelect}) {
    const wrap = el('div', '', 'ac-geo'), box = el('div', '', 'ac-geo-map'), loose = el('div', '', 'ac-geo-loose');
    wrap.append(box, loose);
    host.prepend(wrap);
    const map = L.map(box, {zoomControl: false, zoomSnap: 0.25, zoomDelta: 0.5, wheelPxPerZoomLevel: 90, minZoom: 3, maxZoom: 21});
    map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');
    L.control.scale({imperial: false, position: 'bottomright', maxWidth: 120}).addTo(map);
    for (const [name, z] of [['acEdges', 410], ['acRoute', 420], ['acArrows', 430]]) map.createPane(name).style.zIndex = z;
    const layer = L.layerGroup().addTo(map), markers = new Map();
    let scene = null, baseKey = null, tiles = [];

    function setBase(key) {
        if (key === baseKey || !BASES[key]) return;
        tiles.forEach(t => map.removeLayer(t));
        tiles = BASES[key].layers.map(({url, attribution, probe}, i) => {
            const t = L.tileLayer(url, {maxZoom: 21, maxNativeZoom: 19, zIndex: i + 1, attribution}).addTo(map);
            t.acProbe = probe;
            return t;
        });
        baseKey = key;
        tuneImagery();
    }
    // zoom asli citra untuk lokasi yang sedang dibuka (lihat imageryZoom)
    function tuneImagery() {
        const t = tiles.find(x => x.acProbe), b = scene && bounds([...scene.pos.keys()]);
        if (!t || !b) return;
        const c = b.getCenter();
        imageryZoom(c.lat, c.lng).then(z => {
            if (!tiles.includes(t) || t.options.maxNativeZoom === z) return;
            t.options.maxNativeZoom = z;
            t.redraw();
        });
    }

    // Dorong titik yang lebih dekat dari SEP px saling menjauh (sama dengan skema SVG).
    function repel(pts) {
        for (let round = 0; round < 40; round++) {
            let moved = false;
            for (let i = 0; i < pts.length; i++) for (let j = i + 1; j < pts.length; j++) {
                const a = pts[i].p, b = pts[j].p;
                let dx = b.x - a.x, dy = b.y - a.y, d = Math.hypot(dx, dy);
                if (d >= SEP) continue;
                if (d < 0.01) { dx = Math.cos(i * 2.4 + j); dy = Math.sin(i * 2.4 + j); d = 1; }
                const push = (SEP - d) / 2 / d;
                a.x -= dx * push; a.y -= dy * push; b.x += dx * push; b.y += dy * push; moved = true;
            }
            if (!moved) break;
        }
    }

    function arrow(a, b, cls, size, gap, ll) {
        const dx = b.x - a.x, dy = b.y - a.y, len = Math.hypot(dx, dy);
        if (len < gap + size * 2.2) return;
        const t = gap + size / 2, at = ll(L.point(b.x - dx / len * t, b.y - dy / len * t));
        const icon = L.divIcon({className: 'ac-geo-arrow ' + cls, html: `<i style="rotate:${Math.atan2(dy, dx)}rad"></i>`, iconSize: [size, size], iconAnchor: [size / 2, size / 2]});
        L.marker(at, {icon, interactive: false, keyboard: false, pane: 'acArrows'}).addTo(layer);
    }

    function draw(focusId) {
        // fokus keyboard dipertahankan walau penanda digambar ulang (tiap zoom)
        focusId ||= [...markers].find(([, m]) => m.getElement() === document.activeElement)?.[0];
        layer.clearLayers(); markers.clear();
        if (!scene) return;
        const z = map.getZoom(), pts = [];
        for (const [id, c] of scene.pos) pts.push({id, p: map.project(c, z)});
        repel(pts);
        const px = new Map(pts.map(t => [t.id, t.p])), ll = p => map.unproject(p, z);
        const {steps} = scene;
        const onRoute = new Set(steps.flatMap(s => [s.from + '|' + s.to, s.to + '|' + s.from]));
        const routeNodes = new Set(steps.flatMap(s => [s.from, s.to]));
        for (const e of scene.pairs) {
            const a = px.get(e.a), b = px.get(e.b);
            if (!a || !b) continue;
            const cls = ' k-' + e.kind + (steps.length && !onRoute.has(e.a + '|' + e.b) ? ' is-dim' : '');
            const line = [ll(a), ll(b)];
            L.polyline(line, {pane: 'acEdges', interactive: false, className: 'ac-geo-casing' + cls}).addTo(layer);
            L.polyline(line, {pane: 'acEdges', interactive: false, className: 'ac-geo-edge' + cls}).addTo(layer);
            if (!(e.ab && e.ba)) arrow(e.ab ? a : b, e.ab ? b : a, cls, 11, 9, ll);
        }
        for (const s of steps) {
            const a = px.get(s.from), b = px.get(s.to);
            if (!a || !b) continue;
            L.polyline([ll(a), ll(b)], {pane: 'acRoute', interactive: false, className: 'ac-geo-route-casing'}).addTo(layer);
            L.polyline([ll(a), ll(b)], {pane: 'acRoute', interactive: false, className: 'ac-geo-route'}).addTo(layer);
            arrow(a, b, ' is-route', 15, 12, ll);
        }
        for (const n of scene.nodes) {
            const p = px.get(n.id);
            if (!p) continue;
            const role = n.id === scene.start ? ' is-start' : n.id === scene.target ? ' is-end' : '';
            const cls = 'ac-geo-node s-' + scene.stateOf(n.id) + (n.air ? ' is-air' : '') + role
                + (scene.unreached(n.id) ? ' is-unreached' : '') + (steps.length && !routeNodes.has(n.id) ? ' is-dim' : '');
            const icon = L.divIcon({className: cls, html: '<span class="ac-geo-dot"></span>', iconSize: [SEP, SEP], iconAnchor: [SEP / 2, SEP / 2]});
            const m = L.marker(ll(p), {icon, keyboard: true, riseOnHover: true, zIndexOffset: role ? 1000 : n.air ? 100 : 0});
            m.on('click', () => onSelect(n.id, false));
            if (role) m.bindTooltip(scene.label(n.id), {permanent: true, direction: 'right', offset: [16, 0], className: 'ac-geo-label'});
            else {
                const tip = el('div');
                tip.append(el('strong', scene.label(n.id)), el('span', scene.tip(n.id)));
                m.bindTooltip(tip, {direction: 'top', offset: [0, -12], className: 'ac-geo-tip', opacity: 1});
            }
            m.addTo(layer);
            const icon$ = m.getElement();
            icon$?.setAttribute('aria-label', scene.label(n.id) + (n.air ? ', drone' : ', darat'));
            // Leaflet 1.9 tidak menjadikan Enter pada penanda sebagai klik
            icon$?.addEventListener('keydown', event => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault(); event.stopPropagation(); onSelect(n.id, true);
            });
            markers.set(n.id, m);
        }
        // Panorama tanpa GPS (atau GPS > 3 km dari yang lain) tidak bisa ditaruh di peta: dijajarkan sebagai tombol.
        loose.replaceChildren();
        loose.hidden = !scene.loose.length;
        if (scene.loose.length) {
            loose.append(el('strong', 'Posisi GPS tidak diketahui (' + scene.loose.length + ')'));
            for (const n of scene.loose) {
                const b = el('button', '', 'ac-geo-chip s-' + scene.stateOf(n.id) + (n.air ? ' is-air' : ''));
                b.type = 'button';
                b.append(el('i'), el('span', scene.label(n.id)));
                if (n.id === scene.start || n.id === scene.target) b.setAttribute('aria-pressed', 'true');
                b.title = scene.tip(n.id);
                b.onclick = () => onSelect(n.id, false);
                loose.append(b);
            }
        }
        if (focusId) markers.get(focusId)?.getElement()?.focus();
    }
    map.on('zoomend', () => draw());

    function bounds(ids) {
        const list = ids.map(id => scene.pos.get(id)).filter(Boolean);
        return list.length ? L.latLngBounds(list) : null;
    }
    function fit(animate = true) {
        const b = scene && bounds([...scene.pos.keys()]);
        if (b) map.fitBounds(b, {padding: [56, 56], maxZoom: 19, animate});
    }
    // Rute / titik terpilih di luar layar: geser (dan perkecil bila perlu) tanpa memperbesar.
    function reveal() {
        const ids = scene.steps.length ? [...new Set(scene.steps.flatMap(s => [s.from, s.to]))] : [scene.start, scene.target].filter(Boolean);
        const b = bounds(ids);
        if (!b || map.getBounds().pad(-0.04).contains(b)) return;
        if (ids.length === 1) map.panTo(b.getCenter());
        else map.flyToBounds(b, {padding: [70, 70], maxZoom: map.getZoom(), duration: 0.6});
    }

    return {
        render(next, {fit: refit = false, reveal: show = false, focusId = null} = {}) {
            scene = next;
            setBase(next.base);
            if (refit) { map.invalidateSize(); fit(false); tuneImagery(); }
            draw(focusId);
            if (show && !refit) reveal();
        },
        show(on) { wrap.hidden = !on; if (on) map.invalidateSize(); },
        invalidate() { map.invalidateSize(); },
        fit() { fit(true); },
        zoom(step) { step > 0 ? map.zoomIn(1) : map.zoomOut(1); }
    };
}
