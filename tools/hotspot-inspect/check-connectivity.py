"""Periksa keterhubungan jalur hotspot tiap lokasi (untuk fitur Arahkan, yang memakai jalur terpendek pada graf hotspot).
Pakai: python tools/hotspot-inspect/check-connectivity.py <wilayah> [slug ...] [--json out.json]
Lokasi sehat = semua panorama saling terjangkau lewat hotspot (satu komponen terhubung kuat). Laporan per lokasi:
  utama     komponen terhubung kuat terbesar (yang memuat node awal bila ikut)
  terpisah  komponen lain (node di sana tidak bisa dicapai dari utama, atau tidak bisa kembali ke utama)
  usulan    pasangan node terdekat menurut GPS untuk menyambung: ke_terpisah (utama -> terpisah) dan ke_utama (terpisah -> utama), jarak meter
Keluar kode 1 bila ada lokasi yang belum terhubung penuh."""
import sys, os, json, glob, math, xml.etree.ElementTree as ET
argv = sys.argv[1:]
JS = argv[argv.index('--json') + 1] if '--json' in argv else None
args = [a for a in argv if not a.startswith('--') and a != JS]
reg = args[0]; only = set(args[1:])

def scc(nodes, adj):
    idx = {}; low = {}; st = []; on = set(); out = []; c = [0]
    sys.setrecursionlimit(10000)
    def go(v):
        idx[v] = low[v] = c[0]; c[0] += 1; st.append(v); on.add(v)
        for w in adj[v]:
            if w not in idx: go(w); low[v] = min(low[v], low[w])
            elif w in on: low[v] = min(low[v], idx[w])
        if low[v] == idx[v]:
            comp = []
            while True:
                w = st.pop(); on.discard(w); comp.append(w)
                if w == v: break
            out.append(comp)
    for v in nodes:
        if v not in idx: go(v)
    return out

def dist(a, b):
    la1, lo1, la2, lo2 = map(math.radians, (a[0], a[1], b[0], b[1]))
    h = math.sin((la2 - la1) / 2) ** 2 + math.cos(la1) * math.cos(la2) * math.sin((lo2 - lo1) / 2) ** 2
    return 12742000 * math.asin(math.sqrt(h))

out = {}; bad = 0
for d in sorted(glob.glob(f"C:/xampp/htdocs/{reg}/*/pano.xml")):
    slug = os.path.basename(os.path.dirname(d))
    if only and slug not in only: continue
    try: r = ET.parse(d).getroot()
    except Exception as e: out[slug] = {'error': str(e)}; bad += 1; continue
    pos = {}; adj = {}; missing = []
    for p in r.iter('panorama'):
        i = p.get('id'); adj[i] = set()
        u = p.find('userdata')
        try: pos[i] = (float(u.get('latitude')), float(u.get('longitude'))) if u is not None else None
        except (TypeError, ValueError): pos[i] = None
    for p in r.iter('panorama'):
        for h in p.iter('hotspot'):
            u = (h.get('url') or '').strip()
            if u.startswith('{') and u.endswith('}'):
                t = u[1:-1]
                if t in adj: adj[p.get('id')].add(t)
                else: missing.append([p.get('id'), h.get('id'), t])
    nodes = list(adj)
    comps = sorted(scc(nodes, adj), key=len, reverse=True)
    main = comps[0]; rest = comps[1:]
    tp = r.find('.//tour'); start = (tp.get('start') if tp is not None else None) or nodes[0]
    res = {'nodes': len(nodes), 'start': start, 'start_di_utama': start in main, 'utama': len(main),
           'terpisah': [sorted(c) for c in rest], 'hotspot_ke_node_hilang': missing, 'usulan': []}
    ms = set(main)
    for c in rest:
        best_a = best_b = None
        for a in main:
            for b in c:
                if pos.get(a) and pos.get(b):
                    m = dist(pos[a], pos[b])
                    if best_a is None or m < best_a[2]: best_a = (a, b, m)
        if best_a: res['usulan'].append({'komponen': sorted(c), 'ke_terpisah': {'dari': best_a[0], 'ke': best_a[1], 'meter': round(best_a[2])}, 'ke_utama': {'dari': best_a[1], 'ke': best_a[0], 'meter': round(best_a[2])}})
        else: res['usulan'].append({'komponen': sorted(c), 'catatan': 'tanpa GPS, tentukan dari gambar'})
    if rest or missing: bad += 1
    out[slug] = res
for s, v in out.items():
    if 'error' in v: print(f"GALAT    {s} {v['error']}"); continue
    flag = 'MASALAH' if (v['terpisah'] or v['hotspot_ke_node_hilang']) else 'ok'
    print(f"{flag:8} {s:42} node {v['nodes']:3} utama {v['utama']:3} terpisah {sum(map(len, v['terpisah'])):3} ({len(v['terpisah'])} bagian) hilang {len(v['hotspot_ke_node_hilang'])}")
if JS: json.dump(out, open(JS, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('lokasi belum terhubung penuh:', bad)
sys.exit(1 if bad else 0)
