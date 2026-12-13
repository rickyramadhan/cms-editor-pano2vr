"""Tambahkan "lines" (kalimat tetap maskot) ke jegeg.json sebuah lokasi, lalu siap diantre RTX (enqueue-jegeg.php).

Pakai:  python tools/vo-rtx/jegeg-lines.py <wilayah> <slug> [Nama Maskot]
Contoh: python tools/vo-rtx/jegeg-lines.py badung pantai-kuta "Jegeg Ayu"

"lines" = semua kalimat tetap yang diucapkan companion.js (say('...')), kalimat sambutan, dan "Sampai! Ini <nama scene>."
untuk tiap scene di scenes.js. Kunci klip dihitung enqueue-jegeg.php sama persis dengan companion.js, jadi daftar ini
harus dibuat ulang bila companion.js atau nama scene berubah. Aman dijalankan berulang (hasilnya diurutkan).
Lokasi repo smart-kit: variabel lingkungan SMART_KIT (bawaan C:/xampp/htdocs/smart-kit).
"""
import json, os, re, sys

if len(sys.argv) < 3:
    sys.exit(__doc__)
region, slug = sys.argv[1], sys.argv[2]
name = sys.argv[3] if len(sys.argv) > 3 else 'Jegeg Ayu'
SK = os.environ.get('SMART_KIT', 'C:/xampp/htdocs/smart-kit')
pack = f'{SK}/packs/{region}/{slug}/jegeg.json'
d = json.load(open(pack, encoding='utf8'))
src = open(f'{SK}/companion.js', encoding='utf8').read()
lines = set(m for m in re.findall(r"say\('((?:[^'\\]|\\.)*)'", src) if len(m) > 12)
lines |= set(m for m in re.findall(r"say\(`([^`$]*)`", src) if len(m) > 12)
lines |= {f'Hai, aku {name}! Mau kubantu apa?', f'Halo, aku {name}! Aku temani kamu menjelajah. Panggil aku kapan saja kalau butuh bantuan.'}
sc = open(f'{SK}/packs/{region}/{slug}/scenes.js', encoding='utf8').read()
sc = json.loads(sc[sc.index('{'):sc.rstrip().rstrip(';').rindex('}') + 1])
for s in sc['byId'].values():
    lines.add(f"Sampai! Ini {s['name']}. Kita berhasil!")
d['lines'] = sorted(lines)
json.dump(d, open(pack, 'w', encoding='utf8'), ensure_ascii=False, indent=2)
print(len(d.get('scenes', {})), 'scene,', len(d['lines']), 'kalimat tetap')
