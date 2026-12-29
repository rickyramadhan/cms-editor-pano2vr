const rad = Math.PI / 180;
const number = value => value == null || String(value).trim() === '' ? NaN : Number(value);
const norm = angle => ((angle + 540) % 360 + 360) % 360 - 180;

function coordinates(node) {
    const lat = number(node.lat), lng = number(node.lng);
    if (!(Math.abs(lat) <= 90 && Math.abs(lng) <= 180) || (lat === 0 && lng === 0)) return null;
    return [lat * rad, lng * rad];
}

function geography(a, b) {
    const p = coordinates(a), q = coordinates(b);
    if (!p || !q) return null;
    const delta = q[1] - p[1];
    const chord = Math.sin((q[0] - p[0]) / 2) ** 2 + Math.cos(p[0]) * Math.cos(q[0]) * Math.sin(delta / 2) ** 2;
    const distance = 12742000 * Math.asin(Math.min(1, Math.sqrt(chord)));
    const y = Math.sin(delta) * Math.cos(q[0]);
    const x = Math.cos(p[0]) * Math.sin(q[0]) - Math.sin(p[0]) * Math.cos(q[0]) * Math.cos(delta);
    return {distance, bearing: Math.atan2(y, x) / rad};
}

// Hanya pembanding tampilan kasar: warna per petak dari thumbnail, tanpa pengenalan objek.
export function photoSignature(pixels) {
    const rgb = [], light = [];
    for (let i = 0; i < pixels.length; i += 4) {
        rgb.push(pixels[i], pixels[i + 1], pixels[i + 2]);
        light.push((pixels[i] + pixels[i + 1] + pixels[i + 2]) / 3);
    }
    return Math.max(...light) - Math.min(...light) >= 25 ? rgb : null;
}

function difference(a, b) {
    if (!a.photo || !b.photo) return null;
    return a.photo.reduce((sum, v, i) => sum + Math.abs(v - b.photo[i]), 0) / (255 * a.photo.length);
}

function usefulTitle(value, id) {
    // "Sekitar Sekitar Sekitar Akses Kecak": Smart Hub mengulang "Sekitar" (sampai 12 kali); ditulis sekali. Kata ulang lain (Kura Kura) dibiarkan.
    const s = String(value ?? '').trim().replace(/\s+/g, ' ').replace(/\b(sekitar)(?: sekitar\b)+/gi, '$1');
    // "Titik panorama 10", "Sekitar Sekitar Titik panorama 2" = nama scene bawaan Smart Hub, tidak menjelaskan tempatnya: nama file foto lebih berguna.
    if (/\btitik\s+panorama\b/i.test(s)) return '';
    return s !== id && !/^(?:default\s*\d*|(?:panorama\s+)?node\d+|panorama(?:\s*\d+)?|kembali|back|next|lanjut|hotspot|keluar)$/i.test(s) ? s : '';
}


const WORDS = `akses area pura puri pantai tebing loket parkir parkiran keluar masuk patung jalan jalur tangga toilet gerbang pintu dan ke di dari atas bawah kiri kanan depan belakang tengah ujung utara selatan timur barat view viewpoint drop off dropoff pertunjukan panggung tribun kolam taman kebun bukit gunung air terjun sungai danau jembatan lorong gang lapangan plaza halaman candi bale balai warung kafe cafe cafe restoran resto hotel villa kantor pos jaga bagian lokasi titik awal akhir spot foto swing ayunan rumah pohon sarang ayam nest bed couple adrenalin blue lagoon hard rock hungry white monkey gwk kecak tracking naik turun luar dalam samping lama baru besar kecil utama puncak kaki lereng karang batu pasir laut tepi pesisir dermaga perahu kapal bandara terminal pasar toko galeri museum monumen tugu gapura penyeberangan sunset sunrise beach cliff temple gate entrance exit parking ticket office stage steps walk path bridge garden pool bar club mall skate kuta nusa dua uluwatu suluban padang canggu seminyak legian jimbaran pandawa melasti bali sawangan geger kelan berawa munggu tanah lot hanuman wisata desa dewa baruna papan nama selamat datang pengunjung umum khusus tamu pura tirta mandala jurit kerajaan pemerintahan tempat pelayanan penyimpanan parasut paralayang payung garuda jatayu jatahyu tourism informasi infomasi info jadi alas pala phala sangeh agro plaga executive room pengolahan laklak klinik sada sadha jiwa pratama get ball field inhouse house facilities hike pusat trek dekat setelah melanting koordinat meeting ticketing pucak sari budaya tropical sensation pertigaan reception waiting pemandian perkemahan bumi security check pedestrian antara sign signage mancur shelter kebencanaan arjuna sebelah surfing school bupati badung kerja wakil rapat gedung lobby kamar mandi tidur ruang konseling pengaduan spoelhoek sterilisasi tindakan dokter sembahyang hutan bakau tanjung benoa rizhophora apiculata education centre center cempaka bakung anggrek dahlia ratna kamboja`.split(/\s+/);
const SMALL_ACRONYM = /^[A-Z0-9]{2,}$/;
const ACRONYMS = new Set(['umkm', 'gwk', 'itdc', 'atm']);   // dari nama file huruf kecil

export function titleCase(text) {
    return String(text ?? '').replace(/\s+/g, ' ').trim().split(' ')
        .map(w => SMALL_ACRONYM.test(w) || ACRONYMS.has(w.toLowerCase()) ? w.toUpperCase() : w.charAt(0).toUpperCase() + w.slice(1).toLowerCase())
        .join(' ');
}

function segment(token, vocab) {
    const n = token.length, best = Array(n + 1).fill(Infinity), back = Array(n + 1).fill(0);
    best[0] = 0;
    for (let i = 1; i <= n; i++) {
        for (let j = 0; j < i; j++) {
            const part = token.slice(j, i);
            // Kata dikenal yang pendek lebih mahal: "di"/"ke"/"in" memisah bila sisanya juga kata ("ke pura"),
            // tetapi tidak memecah kata asing ("pinggir" bukan "p in ggir"). Potongan tak dikenal: 3 + panjangnya.
            const cost = best[j] + (vocab.has(part) ? (part.length >= 4 ? 1 : part.length === 3 ? 3 : 4) : 3 + part.length);
            if (cost < best[i]) { best[i] = cost; back[i] = j; }
        }
    }
    const out = [];
    for (let i = n; i > 0; i = back[i]) out.unshift(token.slice(back[i], i));
    return out;
}

// "purauluwatu-aksesloketkepura" -> "Akses Loket Ke Pura": awalan nama tur dibuang, kata yang menyatu dipisah memakai kosakata tur.
export function fileTitle(stem, extra = []) {
    const vocab = new Set([...WORDS, ...extra]);
    let parts = String(stem ?? '').replace(/&amp;/g, '&').replace(/\s*&\s*/g, '-dan-').split(/[-_\s]+/);
    const isDrone = /^(drone|udara)$/i.test(parts[0] || '');
    if (parts.length > 1 && !isDrone) parts.shift();
    parts = parts.filter(Boolean);
    const words = [];
    for (const part of parts) {
        if (part === '&') { words.push('dan'); continue; }
        for (const piece of part.toLowerCase().split(/(\d+)/).filter(Boolean)) {
            if (/^\d+$/.test(piece)) words.push(piece);   // angka dipertahankan: membedakan panorama sejenis (Drone ... 7, Drone ... 8)
            else words.push(...segment(piece.replace(/[^a-z]/g, ''), vocab).filter(Boolean));
        }
    }
    return titleCase(words.join(' '));
}

// Nama panorama untuk dibaca operator: nama scene Smart Hub, judul panorama, lalu nama file foto aslinya.
export function panoramaLabel(n) {
    return usefulTitle(n.sceneName, n.id) || titleCase(usefulTitle(n.title, n.id)) || fileTitle(n.file);
}

export const DRONE_NAME = /^(drone|udara)(?:[-_\s]|\d|$)/i;
const DEFAULT_DRONE_HEIGHT = 60;   // m, bila foto drone tidak menyimpan RelativeAltitude
const AIR_CARD_SIZE = 100;         // % kartu drone ke darat (ukuran tampilan udara sudah diatur seragam di badung-theme.css .in-air + shell.html)
const MAX_PER_DRONE = 8;           // usulan drone ke darat per panorama drone
const MIN_GAP = 8;                 // derajat: usulan baru tidak menumpuk dengan hotspot lain di panorama drone itu
const NEARBY = 3;                  // panorama tanpa hotspot: tampilkan 3 panorama darat terdekat
const NEARBY_MAX = 1000;           // m, juga di luar batas jarak; lebih jauh dari ini bukan tetangga di lokasi yang sama
const JOURNEY_MAX = 1000;          // m: penghubung jalur yang lebih jauh tetap diusulkan tetapi tidak dicentang (GPS mungkin salah)
const JOURNEY_LIMIT = 5000;        // m: lebih jauh dari ini bukan lokasi yang sama, tidak diusulkan

const kindOf = (a, b) => (a.air ? 'air' : 'ground') + '-' + (b.air ? 'air' : 'ground');
const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));
function gap(p1, t1, p2, t2) {
    return Math.hypot(Math.abs(norm(p1 - p2)) * Math.cos(rad * (t1 + t2) / 2), t1 - t2);
}

/**
 * limits: {ground, air} meter. ground = darat ke darat; air = sambungan yang melibatkan drone (drone ke darat, drone ke drone).
 * Angka tunggal (versi lama) dipakai untuk darat, drone minimal 250 m.
 * Hasil: Map node -> {items, notes}; hasil.notes = catatan untuk seluruh tur.
 */
export function connectPlan(nodes, skins, limits) {
    const range = typeof limits === 'number' ? {ground: limits, air: Math.max(limits, 250)} : {ground: 80, air: 250, ...limits};
    for (const n of nodes) n.air = !!n.air || DRONE_NAME.test(n.file ?? '') || /^\s*(drone|udara)(?![a-z])/i.test(n.title ?? '');
    const byId = new Map(nodes.map(n => [n.id, n]));
    const parent = new Map(nodes.map(n => [n.id, n.id]));
    function root(id) {
        while (parent.get(id) !== id) {
            parent.set(id, parent.get(parent.get(id)));
            id = parent.get(id);
        }
        return id;
    }
    const union = (a, b) => parent.set(root(a), root(b));
    const votes = new Map(nodes.map(n => [n.id, new Map()]));
    const output = new Map(nodes.map(n => [n.id, {items: [], notes: []}]));
    output.notes = [];
    const known = new Map(nodes.map(n => [n.id, new Set()]));
    for (const n of nodes) for (const link of n.links) {
        if (!byId.has(link.to) || n.id === link.to) continue;
        known.get(n.id).add(link.to);
        union(n.id, link.to);
        const label = usefulTitle(link.title, link.to), labels = votes.get(link.to);
        if (label) labels.set(label, (labels.get(label) || 0) + 1);
    }
    const vocab = new Set(WORDS);
    for (const n of nodes) for (const text of [n.title, n.sceneName, ...n.links.map(l => l.title)])
        for (const w of String(text ?? '').toLowerCase().split(/[^a-z]+/)) if (w.length > 1) vocab.add(w);
    const titles = new Map(nodes.map(n => {
        const frequent = [...votes.get(n.id)].sort((a, b) => b[1] - a[1])[0]?.[0];
        const label = usefulTitle(n.title, n.id) || fileTitle(n.file, vocab) || usefulTitle(n.sceneName, n.id) || frequent
            || usefulTitle(n.alias, n.id).replace(/[-_]+/g, ' ') || 'Panorama ' + n.id;
        return [n.id, titleCase([...label].slice(0, 120).join(''))];
    }));
    const generic = skins.find(s => s !== 'drone_icon_project' && s !== 'hotspot_darat_project');
    function skinFor(n) {
        const preferred = n.air ? 'drone_icon_project' : 'hotspot_darat_project';
        return skins.includes(preferred) ? preferred : generic;
    }
    // Koreksi utara per panorama: hotspot yang sudah digeser tangan menunjukkan arah sebenarnya. Dipakai hanya bila
    // minimal dua hotspot (tujuan >= 15 m) sepakat dalam 10 derajat, supaya satu hotspot yang salah tidak menggeser semua usulan.
    const correction = new Map();
    for (const n of nodes) {
        const north = number(n.north);
        if (!Number.isFinite(north)) continue;
        const offsets = [];
        for (const link of n.links) {
            const target = byId.get(link.to), geo = target && geography(n, target);
            if (!geo || geo.distance < 15 || !Number.isFinite(link.pan)) continue;
            offsets.push(norm(link.pan - norm(north - geo.bearing)));
        }
        if (offsets.length < 2) continue;
        const mean = Math.atan2(offsets.reduce((s, o) => s + Math.sin(o * rad), 0), offsets.reduce((s, o) => s + Math.cos(o * rad), 0)) / rad;
        if (Math.abs(mean) >= 2 && offsets.every(o => Math.abs(norm(o - mean)) <= 10)) correction.set(n.id, mean);
    }
    // Arah dari a ke b. Tilt drone ke darat = sudut turun dari tinggi drone; darat ke drone = sudut naik.
    function aim(a, b) {
        const geo = geography(a, b), north = number(a.north);
        const oriented = geo?.distance >= 3 && Number.isFinite(north);   // < 3 m: arah GPS hanya derau, posisi diatur operator
        const pan = oriented ? Math.round(norm(north - geo.bearing + (correction.get(a.id) || 0)) * 100) / 100 : 0;
        const kind = kindOf(a, b);
        let tilt = b.air ? 15 : -12;
        if (kind === 'air-ground') {
            const h = number(a.height) || DEFAULT_DRONE_HEIGHT;
            tilt = geo ? -clamp(Math.atan2(h, Math.max(geo.distance, 1)) / rad, 3, 85) : -45;
        } else if (kind === 'ground-air') {
            const h = number(b.height) || DEFAULT_DRONE_HEIGHT;
            tilt = geo ? clamp(Math.atan2(h, Math.max(geo.distance, 1)) / rad, 8, 60) : 15;
        }
        return {geo, oriented, pan, tilt: Math.round(tilt * 100) / 100, kind};
    }
    function suggest(a, b, reason, checked) {
        if (known.get(a.id).has(b.id)) return null;
        const result = output.get(a.id), skin = skinFor(b);
        if (!skin) {
            result.notes.push('Ke ' + b.id + ' perlu template hotspot navigasi di skin tur.');
            return null;
        }
        const {geo, oriented, pan, tilt, kind} = aim(a, b);
        const item = {to: b.id, title: titles.get(b.id), skin, kind, pan, tilt, checked,
            reason: reason + (oriented ? '' : ' · atur posisi di panorama')};
        if (geo) item.distance = Math.round(geo.distance);   // m, ditampilkan di setiap usulan
        if (kind === 'air-ground') item.size = AIR_CARD_SIZE;
        result.items.push(item);
        known.get(a.id).add(b.id);
        return item;
    }
    for (const n of nodes) for (const link of n.links) {
        const target = byId.get(link.to);
        if (!target || target === n) continue;
        if (!String(link.title ?? '').trim()) output.get(n.id).items.push({
            id: link.id, to: target.id, title: titles.get(target.id), kind: kindOf(n, target), reason: 'Judul hotspot ' + link.id + ' masih kosong', checked: true
        });
        if (!target.air && n.air) continue;   // darat ke drone: satu ikon naik per panorama darat, dipilih di bawah
        suggest(target, n, 'Jalan balik dari ' + titles.get(n.id), true);
    }
    // Panorama darat yang dituju drone tetapi belum punya jalan naik: satu ikon ke drone terdekat (bukan semua drone, agar tidak menumpuk).
    for (const b of nodes) {
        if (b.air || b.links.some(l => byId.get(l.to)?.air)) continue;
        const drones = nodes.filter(a => a.air && a.links.some(l => l.to === b.id));
        if (!drones.length) continue;
        const nearest = drones.map(a => ({a, d: geography(b, a)?.distance ?? Infinity})).sort((x, y) => x.d - y.d)[0].a;
        suggest(b, nearest, 'Naik ke drone · jalan balik dari ' + titles.get(nearest.id), true);
    }
    // Drone ke darat: tiap panorama drone diberi kartu ke panorama darat terdekat dalam jangkauan drone,
    // tanpa menumpuk dengan hotspot yang sudah ada di panorama drone itu.
    for (const a of nodes) {
        if (!a.air) continue;
        const taken = a.links.filter(l => Number.isFinite(l.pan) && Number.isFinite(l.tilt)).map(l => [l.pan, l.tilt]);
        for (const item of output.get(a.id).items) if (item.pan !== undefined) taken.push([item.pan, item.tilt]);
        const near = nodes.filter(b => !b.air && !known.get(a.id).has(b.id))
            .map(b => ({b, ...aim(a, b)}))
            .filter(x => x.oriented && x.geo.distance <= range.air)
            .sort((x, y) => x.geo.distance - y.geo.distance);
        let added = 0;
        for (const {b, geo, pan, tilt} of near) {
            if (added >= MAX_PER_DRONE) break;
            if (taken.some(([p, t]) => gap(p, t, pan, tilt) < MIN_GAP)) continue;
            const height = number(a.height);
            const item = suggest(a, b, height ? 'Tinggi drone ' + Math.round(height) + ' m' : 'Tilt perkiraan', true);   // jarak tampil di item.distance
            if (!item) continue;
            // Tidak digabung ke satu kelompok: kartu drone hanya satu arah, panorama darat tetap butuh jalan sendiri ke panorama darat lain.
            taken.push([pan, tilt]); added++;
        }
    }
    // Pilih jembatan terpendek antar-komponen saja. Foto dapat membedakan kandidat dalam rentang beberapa meter.
    const candidates = [];
    for (let i = 0; i < nodes.length; i++) for (let j = i + 1; j < nodes.length; j++) {
        const a = nodes[i], b = nodes[j];
        if (root(a.id) === root(b.id)) continue;
        const limit = a.air || b.air ? range.air : range.ground;
        const geo = geography(a, b);
        if (geo && geo.distance > limit) continue;
        const diff = difference(a, b);
        const distinctGps = geo && geo.distance >= 1;
        if (!distinctGps && (diff === null || diff > 0.075)) continue;
        const score = distinctGps ? geo.distance + 5 * (diff ?? 0.5) : limit + 6 + diff;
        candidates.push({a, b, geo, diff, distinctGps, score});
    }
    for (const {a, b, geo, diff, distinctGps} of candidates.sort((x, y) => x.score - y.score)) {
        if (root(a.id) === root(b.id)) continue;
        if (!skinFor(a) || !skinFor(b)) {
            for (const n of [a,b]) output.get(n.id).notes.push('Template navigasi untuk sambungan dua arah belum tersedia.');
            continue;
        }
        const reason = distinctGps ? 'Jarak GPS' + (diff !== null ? ' · foto dibandingkan' : '')
            : 'Foto mirip · ' + (geo ? 'titik GPS berimpit' : 'GPS tidak lengkap') + ', periksa jalurnya';
        suggest(a, b, reason, !!distinctGps);
        suggest(b, a, reason, !!distinctGps);
        union(a.id, b.id);
    }
    // Jalur bersambung (konsep journey): hotspot itu satu arah, jadi dicek per arah (komponen terhubung kuat). Kelompok yang
    // hanya berputar di dalam (tanpa jalan keluar) atau tak bisa dimasuki dari luar disambung dua arah ke jalur utama
    // (kelompok terbesar) lewat rute terpendek Dijkstra, juga bila di luar batas jarak. Satu kelompok per putaran lalu dihitung
    // ulang, supaya penghubungnya sesedikit mungkin.
    const edgesNow = () => journeyEdges(nodes, n => output.get(n.id).items);
    // Graf antarkelompok: bobot satu langkah = jarak GPS pasangan panorama terdekat dari dua kelompok (+40 m bila drone ke
    // darat, utamakan sesama darat / sesama drone). Berjalan di dalam kelompok gratis karena sudah saling tersambung, jadi
    // Dijkstra bisa memilih lewat kelompok lain bila totalnya lebih pendek daripada satu lompatan jauh.
    function groupSteps(compOf) {
        const best = new Map();
        for (let i = 0; i < nodes.length; i++) for (let j = i + 1; j < nodes.length; j++) {
            const a = nodes[i], b = nodes[j], x = compOf.get(a.id), y = compOf.get(b.id);
            if (x === y) continue;
            const geo = geography(a, b);
            if (!geo || geo.distance < 1 || geo.distance > JOURNEY_LIMIT) continue;
            const score = geo.distance + (a.air !== b.air ? 40 : 0);
            for (const [from, to, key] of [[a, b, x + '>' + y], [b, a, y + '>' + x]]) {
                if (!best.has(key) || score < best.get(key).score) best.set(key, {from, to, geo, score});
            }
        }
        const steps = new Map();
        for (const [key, step] of best) {
            const [x, y] = key.split('>').map(Number);
            if (!steps.has(x)) steps.set(x, []);
            steps.get(x).push([y, step.score, step]);
        }
        return steps;
    }
    // Pastikan a -> b ada: hotspot lama dibiarkan, usulan yang belum dicentang dicentang, selain itu usulan baru.
    function ensure(a, b, reason, checked) {
        if (a.links.some(l => l.to === b.id)) return;
        const existing = output.get(a.id).items.find(i => i.to === b.id && !i.id);
        if (existing) { if (checked && !existing.checked) Object.assign(existing, {checked: true, reason, journey: true}); return; }
        const item = suggest(a, b, reason, checked);
        if (item) item.journey = true;
    }
    const gaveUp = new Set();
    for (let round = 0; round < nodes.length * 2; round++) {
        const state = journey(nodes, edgesNow());
        if (state.groups <= 1) break;
        const group = [...state.closed, ...state.unreached].filter(g => g !== state.main).sort((x, y) => x.size - y.size)
            .find(g => ![...g].some(id => gaveUp.has(id)));
        if (!group) break;
        const compOf = new Map();
        state.list.forEach((g, i) => { for (const id of g) compOf.set(id, i); });
        const start = state.list.indexOf(group), goal = state.list.indexOf(state.main), steps = groupSteps(compOf);
        const found = dijkstra([start], x => steps.get(x) || [], x => x === goal);
        if (!found.dist.has(goal)) { for (const id of group) gaveUp.add(id); continue; }   // tanpa GPS atau > 5 km: operator yang menyambung
        const route = pathTo(found.prev, goal).map(s => s.data);
        let far = false;
        for (const {from, to, geo} of route) {
            const limit = from.air || to.air ? range.air : range.ground, ok = geo.distance <= JOURNEY_MAX;
            const reason = 'Penghubung jalur' + (route.length > 1 ? ' · rute terpendek ' + route.length + ' langkah' : '')
                + (geo.distance > limit ? ' · di luar batas ' + limit + ' m' : '') + (ok ? '' : ' · jauh, periksa GPS');
            ensure(from, to, reason, ok);
            ensure(to, from, reason, ok);
            if (!ok) far = true;
        }
        if (far) for (const id of group) gaveUp.add(id);   // terlalu jauh: diusulkan tanpa centang, operator yang memutuskan
    }
    // Panorama yang belum punya hotspot keluar: tampilkan panorama darat terdekat beserta jaraknya, juga yang di luar
    // batas jarak, tanpa dicentang. Operator mencentang yang memang dekat, jadi tidak ada panorama yang tertinggal tanpa hotspot.
    for (const a of nodes) {
        if (a.links.some(l => byId.has(l.to) && l.to !== a.id)) continue;
        const limit = a.air ? range.air : range.ground;
        const near = nodes.filter(b => b !== a && !b.air)
            .map(b => ({b, geo: geography(a, b)}))
            .filter(x => x.geo && x.geo.distance >= 1 && x.geo.distance <= NEARBY_MAX)
            .sort((x, y) => x.geo.distance - y.geo.distance)
            .slice(0, NEARBY);
        for (const {b, geo} of near) {
            if (known.get(a.id).has(b.id)) continue;   // sudah diusulkan aturan lain
            const item = suggest(a, b, 'Terdekat' + (geo.distance > limit ? ' · di luar batas ' + limit + ' m' : ''), false);
            if (item) item.nearby = true;
        }
    }
    const left = journey(nodes, edgesNow());
    if (left.groups > 1) output.notes.push('Jalur belum bisa disambung otomatis: masih ' + left.groups
        + ' kelompok terpisah (GPS tidak ada atau lebih dari 1 km). Centang penghubung yang benar atau hubungkan lewat Edit di panorama.');
    return output;
}

/**
 * Dijkstra: jarak terpendek dari sources ke setiap simpul. neighbors(id) -> [[id tujuan, bobot >= 0, data], ...].
 * stop(id) opsional: berhenti begitu simpul itu dipastikan (rute ke sana sudah terpendek).
 * Hasil {dist: Map id -> total bobot, prev: Map id -> {from, data}}. Graf di sini kecil (<= ratusan simpul), jadi
 * simpul berikutnya dicari linear, tanpa antrean prioritas.
 */
export function dijkstra(sources, neighbors, stop) {
    const dist = new Map(), prev = new Map(), done = new Set();
    for (const s of sources) dist.set(s, 0);
    for (;;) {
        let u, best = Infinity;
        for (const [id, d] of dist) if (!done.has(id) && d < best) { best = d; u = id; }
        if (best === Infinity) break;
        done.add(u);
        if (stop?.(u)) break;
        for (const [v, w, data] of neighbors(u)) {
            if (done.has(v)) continue;
            if (best + w < (dist.get(v) ?? Infinity)) { dist.set(v, best + w); prev.set(v, {from: u, data}); }
        }
    }
    return {dist, prev};
}

/** Langkah dari sumber Dijkstra ke `to`: [{from, to, data}, ...] berurutan; [] bila `to` adalah sumbernya. */
export function pathTo(prev, to) {
    const steps = [];
    for (let at = to; prev.has(at); at = prev.get(at).from) steps.unshift({from: prev.get(at).from, to: at, data: prev.get(at).data});
    return steps;
}

/**
 * Rute jalan kaki terpendek (Dijkstra) dari satu panorama mengikuti arah hotspot. Bobot = jarak GPS + 1 m per langkah
 * (panorama tanpa GPS dihitung 50 m), jadi dari dua rute sama panjang dipilih yang langkahnya lebih sedikit.
 * Hasil {dist, prev, hops: Map id -> jumlah langkah}.
 */
export function walkRoutes(nodes, edges, from) {
    const byId = new Map(nodes.map(n => [n.id, n]));
    const weight = (a, b) => (geography(byId.get(a), byId.get(b))?.distance ?? 50) + 1;
    const result = dijkstra([from], id => [...(edges.get(id) || [])].map(to => [to, weight(id, to)]));
    result.hops = new Map([...result.dist.keys()].map(id => [id, pathTo(result.prev, id).length]));
    return result;
}

/** Jarak GPS (m) antara dua panorama; null bila salah satunya tanpa GPS. */
export function gpsDistance(a, b) {
    return a && b ? geography(a, b)?.distance ?? null : null;
}

/** Tautan satu arah: hotspot yang sudah ada + usulan baru yang dicentang. itemsOf(node) -> usulan untuk panorama itu. */
export function journeyEdges(nodes, itemsOf = () => []) {
    const ids = new Set(nodes.map(n => n.id)), edges = new Map(nodes.map(n => [n.id, new Set()]));
    for (const n of nodes) {
        for (const l of n.links) if (ids.has(l.to) && l.to !== n.id) edges.get(n.id).add(l.to);
        for (const it of itemsOf(n)) if (it.checked && !it.id && ids.has(it.to) && it.to !== n.id) edges.get(n.id).add(it.to);
    }
    return edges;
}

/**
 * Kelompok yang saling terhubung per arah (komponen terhubung kuat, Tarjan). Bila lebih dari satu kelompok:
 * closed = kelompok tanpa jalan keluar ke kelompok lain (pengunjung berputar di situ saja),
 * unreached = kelompok yang tidak bisa dimasuki dari kelompok lain. Satu kelompok = jalur bersambung.
 */
export function journey(nodes, edges) {
    const index = new Map(), low = new Map(), onStack = new Set(), stack = [], comp = new Map(), groups = [];
    let counter = 0;
    function visit(v) {
        index.set(v, counter); low.set(v, counter); counter++;
        stack.push(v); onStack.add(v);
        for (const w of edges.get(v) || []) {
            if (!index.has(w)) { visit(w); low.set(v, Math.min(low.get(v), low.get(w))); }
            else if (onStack.has(w)) low.set(v, Math.min(low.get(v), index.get(w)));
        }
        if (low.get(v) === index.get(v)) {
            const group = new Set();
            let w;
            do { w = stack.pop(); onStack.delete(w); group.add(w); comp.set(w, groups.length); } while (w !== v);
            groups.push(group);
        }
    }
    for (const n of nodes) if (!index.has(n.id)) visit(n.id);
    const main = groups.reduce((best, g) => (g.size > best.size ? g : best), groups[0] || new Set());
    if (groups.length <= 1) return {groups: groups.length, list: groups, main, closed: [], unreached: []};
    const out = groups.map(() => false), into = groups.map(() => false);
    for (const [v, targets] of edges) for (const w of targets) {
        if (comp.get(v) === comp.get(w)) continue;
        out[comp.get(v)] = true; into[comp.get(w)] = true;
    }
    return {groups: groups.length, list: groups, main, closed: groups.filter((_, i) => !out[i]), unreached: groups.filter((_, i) => !into[i])};
}
