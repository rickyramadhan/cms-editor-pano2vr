"""Daftar berkas satu lokasi yang BEDA dengan server, lalu salin ke folder kerja (nama berkas sama) siap diunggah.

Pakai: python tools/deploy/diff-live.py <slug> <folder-kerja> [wilayah] [host]
Keluaran: baris "<folder-tujuan-di-server>|<jalur-salinan>" per berkas yang beda atau belum ada di server.
Cakupan: <slug>/index.html, <slug>/pano.xml, assets/audio/<slug>/{cerita,jegeg}/*, smart-kit/packs/<wilayah>/<slug>/* (tanpa img/).
Folder kerja harus di folder yang bisa dibaca sesi (alat unggah Chrome menolak jalur lain). Berkas titik (.pinning.json) dilewati.
"""
import hashlib, os, shutil, sys, urllib.request
from concurrent.futures import ThreadPoolExecutor
slug, work = sys.argv[1], sys.argv[2]
region = sys.argv[3] if len(sys.argv) > 3 else 'badung'
host = sys.argv[4] if len(sys.argv) > 4 else f'https://{region}.govirtual.id'
root = f'C:/xampp/htdocs/{region}'; kit = f'C:/xampp/htdocs/smart-kit/packs/{region}/{slug}'
items = []  # (url-path, local path, server folder)
for f in ('index.html', 'pano.xml'):
    items.append((f'{slug}/{f}', f'{root}/{slug}/{f}', f'/{slug}'))
for sub in ('cerita', 'jegeg'):
    d = f'{root}/assets/audio/{slug}/{sub}'
    if os.path.isdir(d):
        for f in sorted(os.listdir(d)):
            if not f.startswith('.'): items.append((f'assets/audio/{slug}/{sub}/{f}', f'{d}/{f}', f'/assets/audio/{slug}/{sub}'))
if os.path.isdir(kit):
    for f in sorted(os.listdir(kit)):
        p = f'{kit}/{f}'
        if os.path.isfile(p) and not f.startswith('.'):
            items.append((f'smart-kit/packs/{region}/{slug}/{f}', p, f'/smart-kit/packs/{region}/{slug}'))
def same(it):
    try:
        d = urllib.request.urlopen(urllib.request.Request(f'{host}/{it[0]}', headers={'User-Agent': 'diff-live'}), timeout=25).read()
        return hashlib.md5(d).digest() == hashlib.md5(open(it[1], 'rb').read()).digest()
    except Exception:
        return False
with ThreadPoolExecutor(8) as ex: ok = list(ex.map(same, items))
shutil.rmtree(work, ignore_errors=True)
n = 0
for it, s in zip(items, ok):
    if s: continue
    dst = f'{work}/{it[2].strip("/").replace("/", "__")}/{os.path.basename(it[1])}'
    os.makedirs(os.path.dirname(dst), exist_ok=True); shutil.copy(it[1], dst)
    print(f'{it[2]}|{dst}'); n += 1
print(f'# {n} beda dari {len(items)}', file=sys.stderr)
