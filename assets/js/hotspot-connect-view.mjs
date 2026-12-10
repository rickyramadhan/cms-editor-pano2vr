// Peta koneksi di kepala "Audit pano.xml": titik = panorama, garis = hotspot yang SUDAH ada di pano.xml (tanpa usulan).
// Langsung terlihat apakah hasil penitikan sudah saling terhubung (jalur bersambung = satu komponen terhubung kuat, Tarjan);
// panorama yang terpisah dari jalur utama berwarna jingga, yang belum punya hotspot keluar berlubang. Klik titik untuk rute
// (Dijkstra) seperti peta Auto Hotspot Connect. Plan & map diimpor dengan ?v yang sama dengan hotspot-connect.mjs (satu instans).
import {DRONE_NAME, journey, journeyEdges, panoramaLabel} from './hotspot-connect-plan.mjs?v=11';
import {routeMap} from './hotspot-connect-map.mjs?v=6';

const get = id => document.getElementById(id);
const open = get('acViewOpen'), dialog = get('acViewMapDialog'), stateEl = get('acState');
const smooth = () => matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';

// "Lihat di daftar": buka kartu panorama itu di Editor pano.xml (Panorama & Hotspot), lepas filter yang menyembunyikannya.
function showInList(id) {
    document.querySelector('[data-pano-editor-tab="main"]')?.click();
    const group = [...document.querySelectorAll('.pano-hotspot-group[data-hotspot-group]')].find(g => g.dataset.hotspotGroup === id);
    if (!group) return;
    if (!group.offsetParent) {
        document.querySelector('button[data-pano-kind="all"]')?.click();
        document.querySelector('[data-hotspot-filter="all"]')?.click();
        const search = get('hotspotSearch');
        if (search?.value) { search.value = ''; search.dispatchEvent(new Event('input', {bubbles: true})); }
    }
    group.open = true;
    group.scrollIntoView({block: 'center', behavior: smooth()});
    group.classList.remove('ac-flash'); void group.offsetWidth; group.classList.add('ac-flash');
}

function summary(nodes, edges, route, name) {
    const total = nodes.length;
    if (route.groups <= 1) return {ok: true, text: 'Penitikan sudah bersambung: semua ' + total + ' panorama bisa saling dicapai lewat hotspot yang ada.'};
    const listOf = ids => ids.slice(0, 3).map(name).join(', ') + (ids.length > 3 ? ' +' + (ids.length - 3) : '');
    const noOut = nodes.filter(n => !edges.get(n.id)?.size).map(n => n.id);
    const split = [...new Set([...route.closed, ...route.unreached])].filter(g => g !== route.main)
        .map(g => [...g].filter(id => !noOut.includes(id))).filter(ids => ids.length);
    let text = 'Penitikan belum bersambung: ' + route.groups + ' kelompok terpisah dari ' + total + ' panorama.';
    if (noOut.length) text += ' Tanpa hotspot keluar: ' + listOf(noOut) + '.';
    if (split.length) text += ' Terpisah dari jalur utama: ' + split.map(listOf).join(' · ') + '.';
    return {ok: false, text: text + ' Sambungkan lewat Auto Hotspot Connect atau Edit di panorama.'};
}

async function load(state, map) {
    const small = open.querySelector('small');
    small.textContent = 'Memeriksa hotspot…';
    try {
        const response = await fetch('hotspot-connect.php', {method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action: 'scan', project: state.project, location: state.location, csrf: state.csrf})});
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'pano.xml tidak dapat dibaca.');
        const nodes = data.nodes || [];
        if (!nodes.length) { small.textContent = 'Tidak ada panorama'; return; }
        const metadata = new Map((state.panoramas || []).map(n => [n.nodeId, n]));
        for (const n of nodes) {
            n.air = !!n.air || !!metadata.get(n.id)?.air || DRONE_NAME.test(n.file || '');
            n.sceneName = state.names?.[n.id];
            n.label = panoramaLabel(n);
        }
        const labels = new Map(nodes.map(n => [n.id, n.label || n.id])), name = id => labels.get(id) || id;
        const edges = journeyEdges(nodes), route = journey(nodes, edges), {ok, text} = summary(nodes, edges, route, name);
        map.update({nodes, edges, kinds: new Map(), route, ok, text, label: name});
        open.title = text;
    } catch (error) {
        small.textContent = 'Gagal memeriksa';
        open.title = error.message;
    }
}

if (open && dialog && stateEl) {
    const state = JSON.parse(stateEl.textContent);
    const map = routeMap({open, dialog, onShowRow: showInList, basemap: true});
    (window.requestIdleCallback || (fn => setTimeout(fn, 200)))(() => load(state, map));
}
