import assert from 'node:assert/strict';
import {connectPlan, dijkstra, fileTitle, journey, journeyEdges, panoramaLabel, pathTo, photoSignature, titleCase, walkRoutes} from '../assets/js/hotspot-connect-plan.mjs';

const scene = (id, lat, lng, extra = {}) => ({id, lat, lng, north: 0, links: [], ...extra});
const tour = [
    scene('a', 0, 10, {links: [{id: 'Point01', to: 'b', title: ''}]}),
    scene('b', 0, 10.0001, {title: 'default1', sceneName: 'Jalan pantai'}),
    scene('c', 0, 10.0002, {title: 'Gerbang'}),
    scene('d', 0, 10.1, {links: [{id: 'Point09', to: 'b', title: 'Jalur lama'}]})
];
const skins = ['hotspot_darat_project'];
const plan = connectPlan(tour, skins, 80);
assert.deepEqual(plan.get('a').items.map(i => [i.id, i.title]), [['Point01', 'Jalan Pantai']]); // huruf besar di awal kata
assert.deepEqual(plan.get('c').items.map(i => [i.to, i.checked]), [['b', true], ['a', false]]); // a = terdekat, tidak dicentang
assert.equal(plan.get('c').items[1].distance, 22);
assert.equal(plan.get('c').items[0].pan, 90); // Tujuan di barat.
assert.deepEqual(plan.get('b').items.map(i => i.to).sort(), ['a', 'c', 'd']);
assert.deepEqual(plan.get('d').items, []);

for (const node of tour) for (const item of plan.get(node.id).items.filter(i => i.checked)) {   // seperti default dialog
    if (item.id) node.links.find(link => link.id === item.id).title = item.title;
    else node.links.push({id: 'new-' + item.to, to: item.to, title: item.title});
}
assert.ok([...connectPlan(tour, skins, 80).values()].every(row => !row.items.length));
assert.equal(photoSignature(new Uint8ClampedArray(192)), null);
const photo = [24, 75, 123, 50, 160, 204];
const pair = [scene('e', '', '', {photo}), scene('f', 0, 0, {photo})];
assert.equal(connectPlan(pair, skins, 80).get('e').items[0].checked, false);
assert.deepEqual(connectPlan(pair, [], 80).get('f').items, []);
assert.deepEqual(connectPlan([scene('e', 1, 1, {photo}), scene('f', 1, 2, {photo})], skins, 80).get('e').items, []);
assert.equal(connectPlan([scene('e', 1, 1, {photo}), scene('f', 1, 1, {photo})], skins, 80).get('e').items[0].checked, false);
assert.equal(fileTitle('purauluwatu-aksesloketkepura'), 'Akses Loket Ke Pura');
assert.equal(fileTitle('kuta-areaparkir&amp;pintumasuk'), 'Area Parkir Dan Pintu Masuk');
assert.equal(fileTitle('Drone_kawasanluaruluwatu_7'), 'Drone Kawasan Luar Uluwatu 7');
assert.equal(fileTitle('kuta-'), '');
assert.equal(titleCase('pura  luhur GWK'), 'Pura Luhur GWK');
assert.equal(panoramaLabel({id: 'node9', title: 'default', file: 'kuta-hardrockcafe'}), 'Hard Rock Cafe');
assert.equal(connectPlan([scene('g', 0, 10, {file: 'kuta-gerbangkuta', links: [{id: 'Point01', to: 'h', title: ''}]}), scene('h', 0, 10.0001, {file: 'kuta-patungdewabaruna'})], skins, 80)
    .get('g').items[0].title, 'Patung Dewa Baruna');
// Di luar batas jarak: penghubung jalur (dicentang) agar bersambung, sisanya "Terdekat" tanpa centang; > 1 km tidak dicentang.
const farNodes = [scene('x', 0, 10), scene('y', 0, 10.00135), scene('z', 0, 10.0027), scene('w', 0, 10.018)];
const far = connectPlan(farNodes, skins, 80);
assert.deepEqual(far.get('x').items.map(i => [i.to, i.distance, i.checked, i.reason]),
    [['y', 150, true, 'Penghubung jalur · di luar batas 80 m'], ['z', 300, false, 'Terdekat · di luar batas 80 m']]);
assert.deepEqual(far.get('w').items.map(i => [i.to, i.checked]), [['z', false]]);
assert.equal(journey(farNodes.slice(0, 3), journeyEdges(farNodes.slice(0, 3), n => far.get(n.id).items)).groups, 1);
// Kasus user: 4 panorama saling terhubung tetapi tidak ada jalan ke panorama lain -> penghubung dua arah ke kelompok terdekat.
const all4 = (id, lat, lng, ids) => scene(id, lat, lng, {links: ids.filter(t => t !== id).map(t => ({id: 'P' + t, to: t, title: t}))});
const loop = ['a', 'b', 'c', 'd'], pair2 = ['e', 'f'];
const loopNodes = [...loop.map((id, i) => all4(id, 0, 10 + i * 0.0001, loop)), ...pair2.map((id, i) => all4(id, 0, 10.003 + i * 0.0001, pair2))];
const loopPlan = connectPlan(loopNodes, skins, 80);
const bridges = loopNodes.flatMap(n => loopPlan.get(n.id).items.filter(i => i.checked).map(i => n.id + '>' + i.to));
assert.deepEqual(bridges.sort(), ['d>e', 'e>d']);
assert.equal(journey(loopNodes, journeyEdges(loopNodes, n => loopPlan.get(n.id).items)).groups, 1);
// Dijkstra: rute lewat kelompok tengah (112 m + 144 m) lebih pendek daripada lompatan langsung 300 m ke jalur utama.
const at = (id, x, y, ids = []) => scene(id, y / 111195, 10 + x / 111195, {links: ids.filter(t => t !== id).map(t => ({id: 'P' + t, to: t, title: t}))});
const H = ['h1', 'h2'], M = ['m1', 'm2', 'm3'];
const viaNodes = [at('g', 0, 0), at('h1', 100, 50, H), at('h2', 220, 120, H), at('m1', 300, 0, M), at('m2', 360, 0, M), at('m3', 420, 0, M)];
const viaPlan = connectPlan(viaNodes, skins, 80);
const viaChecked = viaNodes.flatMap(n => viaPlan.get(n.id).items.filter(i => i.checked).map(i => n.id + '>' + i.to));
assert.deepEqual(viaChecked.sort(), ['g>h1', 'h1>g', 'h2>m1', 'm1>h2']);
assert.match(viaPlan.get('g').items.find(i => i.to === 'h1').reason, /rute terpendek 2 langkah/);
assert.equal(journey(viaNodes, journeyEdges(viaNodes, n => viaPlan.get(n.id).items)).groups, 1);
const dj = dijkstra(['a'], id => ({a: [['b', 5], ['c', 20]], b: [['c', 5]], c: []})[id]);
assert.deepEqual([dj.dist.get('c'), pathTo(dj.prev, 'c').map(s => s.to)], [10, ['b', 'c']]);
// walkRoutes: dua rute sama panjang (GPS segaris) -> yang langkahnya lebih sedikit.
const line = [at('p', 0, 0), at('q', 100, 0), at('r', 200, 0)];
const walk = walkRoutes(line, new Map([['p', new Set(['q', 'r'])], ['q', new Set(['r'])], ['r', new Set()]]), 'p');
assert.deepEqual([walk.hops.get('r'), Math.round(walk.dist.get('r'))], [1, 201]);
// journey(): kelompok tanpa jalan keluar dan kelompok yang tak bisa dimasuki.
const j = journey([{id: 'a'}, {id: 'b'}, {id: 'c'}], new Map([['a', new Set(['b'])], ['b', new Set(['a'])], ['c', new Set(['a'])]]));
assert.deepEqual([j.groups, j.closed.map(g => [...g].sort()), j.unreached.map(g => [...g])], [2, [['a', 'b']], [['c']]]);
assert.deepEqual([...j.main].sort(), ['a', 'b']); // kelompok terbesar = jalur utama
// Panorama yang sudah punya hotspot keluar tidak diberi daftar terdekat.
assert.deepEqual(connectPlan([scene('x', 0, 10, {links: [{id: 'P1', to: 'y', title: 'Y'}]}), scene('y', 0, 10.00135, {links: [{id: 'P1', to: 'x', title: 'X'}]}), scene('z', 0, 10.0014)], skins, 80).get('x').items, []);
assert.equal(titleCase('umkm itdc'), 'UMKM ITDC');
assert.equal(panoramaLabel({id: 'node119', sceneName: 'Titik panorama 10', file: 'kawasanpetitenget-umkm1'}), 'UMKM 1');
assert.equal(panoramaLabel({id: 'node110', sceneName: 'Sekitar Sekitar Titik panorama 2', file: 'paralayang-pinggirlapangan'}), 'Pinggir Lapangan');
assert.equal(panoramaLabel({id: 'node167', sceneName: 'Sekitar Sekitar Sekitar Akses Kecak'}), 'Sekitar Akses Kecak');
assert.equal(panoramaLabel({id: 'n1', sceneName: 'Pulau Kura Kura'}), 'Pulau Kura Kura');
console.log('Lulus: judul dari nama file, huruf besar awal kata, jalan balik, jembatan GPS, arah pan, radius, saran foto, skin kosong, panorama terdekat di luar batas, jalur bersambung, rute terpendek Dijkstra, nama scene bawaan, dan pemindaian ulang.');
