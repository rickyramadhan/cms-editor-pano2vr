"""Periksa hasil AI Hotspot sebuah lokasi sebelum deploy.
Pakai: python tools/hotspot-inspect/verify-aih.py <wilayah> <slug>
Cek: XML terbaca (parser), tidak ada id hotspot ganda per panorama, tidak ada $fwd,
tidak ada merek di judul, hotspot darat minimal 20 derajat terpisah, maks 5 hotspot per panorama,
target hotspot ada. Keluar kode 1 bila ada masalah."""
import sys, re, collections, xml.etree.ElementTree as ET
reg, slug = sys.argv[1], sys.argv[2]
root = f"C:/xampp/htdocs/{reg}/{slug}/pano.xml"
BR = re.compile(r'gojek|grab\b|traveloka|tokopedia|shopee|indomaret|alfamart|starbucks|mcdonald|kfc|hard rock|circle k|instagram|tiktok|whatsapp|tripadvisor|google|bank ', re.I)
r = ET.parse(root).getroot()
ids = {p.get('id') for p in r.iter('panorama')}
prob = []
for p in r.iter('panorama'):
    seen = collections.Counter(); land = []
    hs = list(p.iter('hotspot'))
    if len(hs) > 5: prob.append((p.get('id'), 'lebih dari 5 hotspot', len(hs)))
    for h in hs:
        seen[h.get('id')] += 1
        t = h.get('title') or ''
        if BR.search(t): prob.append((p.get('id'), 'merek', t))
        u = h.get('url') or ''
        if '$fwd' in u or '$fwd' in (h.get('target') or ''): prob.append((p.get('id'), '$fwd', h.get('id')))
        if u.startswith('{') and u.strip('{}') not in ids: prob.append((p.get('id'), 'target tidak ada', u))
        skin = (h.get('skinid') or '') + (h.get('class') or '')
        if 'darat' in skin.lower() or 'land' in skin.lower():
            try: land.append((float(h.get('pan')), h.get('id')))
            except Exception: pass
    for k, v in seen.items():
        if v > 1: prob.append((p.get('id'), 'id ganda', k))
    for i in range(len(land)):
        for j in range(i + 1, len(land)):
            d = abs(land[i][0] - land[j][0]) % 360
            d = min(d, 360 - d)
            if d < 20: prob.append((p.get('id'), 'darat <20 derajat', land[i][1], land[j][1], round(d, 1)))
print(slug, 'panorama', len(ids), 'MASALAH' if prob else 'OK')
for x in prob[:30]: print(' ', x)
sys.exit(1 if prob else 0)
