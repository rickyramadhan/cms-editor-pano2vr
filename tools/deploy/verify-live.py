# Bandingkan berkas lokal dengan yang tampil di server (audio + smart-kit per lokasi). Pakai: python tools/deploy/verify-live.py [slug ...]
# Lihat docs/deploy-gv-deployer.md. Mengubah H/B/K bila wilayah selain Badung.
import os, sys, hashlib, urllib.request, concurrent.futures as cf
B='C:/xampp/htdocs/badung'; K='C:/xampp/htdocs/smart-kit'; H='https://badung.govirtual.id'
SL=sys.argv[1:] or "kawasan-luar-pura-uluwatu kecak-stage pantai-kuta pantai-melasti pantai-pandawa water-blow-peninsula-nusa-dua pantai-jimbaran pantai-nusa-dua pantai-suluban alas-pala-sangeh".split()   # argumen = slug lokasi yang diperiksa
jobs=[]  # (kategori, path lokal, url)
for s in SL:
    for sub in ('cerita','jegeg'):
        d=f'{B}/assets/audio/{s}/{sub}'
        for f in os.listdir(d): jobs.append(('audio', f'{d}/{f}', f'{H}/assets/audio/{s}/{sub}/{f}'))
    d=f'{B}/assets/audio/{s}'
    for f in os.listdir(d):
        if os.path.isfile(f'{d}/{f}'): jobs.append(('audio', f'{d}/{f}', f'{H}/assets/audio/{s}/{f}'))
    # paket smart-kit lokasi (sumber: repo smart-kit; semua berkas kecuali gambar)
    d=f'{K}/packs/badung/{s}'
    for r,_,fs in os.walk(d):
        for f in fs:
            if f.startswith('.') or f.lower().endswith(('.jpg','.jpeg','.png','.webp','.mp4')): continue   # berkas titik (.pinning.json) = alat lokal, tidak dideploy
            p=os.path.join(r,f).replace('\\','/'); jobs.append(('smartkit', p, f'{H}/smart-kit/'+p[len(K)+1:]))
# kode inti smart-kit (js/css/json di akar dan frontends/badung-ui)
for f in os.listdir(K):
    if f.endswith('.js') and os.path.isfile(f'{K}/{f}'): jobs.append(('smartkit', f'{K}/{f}', f'{H}/smart-kit/{f}'))
for r,_,fs in os.walk(f'{K}/frontends/badung-ui'):
    for f in fs:
        if f.lower().endswith(('.js','.html','.css','.json')):
            p=os.path.join(r,f).replace('\\','/'); jobs.append(('smartkit', p, f'{H}/smart-kit/'+p[len(K)+1:]))
for r,_,fs in os.walk(f'{K}/css'):
    for f in fs:
        p=os.path.join(r,f).replace('\\','/'); jobs.append(('smartkit', p, f'{H}/smart-kit/'+p[len(K)+1:]))
def one(j):
    cat,p,u=j
    for t in range(3):
        try:
            req=urllib.request.Request(u+('?x=%d'%os.getpid()), headers={'Cache-Control':'no-cache'})
            data=urllib.request.urlopen(req,timeout=40).read()
            loc=open(p,'rb').read()
            return (cat,p,u,'OK' if data==loc else 'BEDA (%d vs %d byte)'%(len(loc),len(data)))
        except urllib.error.HTTPError as e: return (cat,p,u,'HTTP %d'%e.code)
        except Exception as e: err=str(e)
    return (cat,p,u,'ERR '+err)
with cf.ThreadPoolExecutor(6) as ex: res=list(ex.map(one,jobs))
from collections import Counter
print(Counter((c,s.split(' ')[0]) for c,_,_,s in res))
for c,p,u,s in res:
    if s!='OK': print(s,u)
