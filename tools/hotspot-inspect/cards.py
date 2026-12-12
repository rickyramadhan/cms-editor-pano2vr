"""Kartu perjalanan untuk Inspeksi Penitikan (docs/inspeksi-penitikan.md).

    python tools/hotspot-inspect/cards.py <folder tur> <inspect.json> <folder keluaran> [node ...]

inspect.json = keluaran hiInspect() (includes/hotspot-inspect.php). Per panorama dibuat:
  <node>.jpg       equirect 1600x800 dengan semua hotspot ditandai (nomor, judul -> tujuan, warna = status)
  <node>-<id>.jpg  kartu tiga gambar: sebelum klik (arah hotspot) | sesudah klik (arah tiba di tujuan) | melihat balik ke asal
Arah Pano2VR: pan positif = berputar ke kiri; kompas = pannorth - pan.
"""
import json, math, os, sys
import numpy as np
from PIL import Image, ImageDraw, ImageFont

import re, glob


def dir_to_face(x, y, z):
    """Arah -> (muka, a, b), a/b dalam -1..1 (sama dengan tools/panorama-blur/pblur.py; muka 0 depan,1 kanan,2 belakang,3 kiri,4 atas,5 bawah)."""
    ax, ay, az = np.abs(x), np.abs(y), np.abs(z)
    face = np.where((az >= ax) & (az >= ay), np.where(z > 0, 0, 2), np.where(ax >= ay, np.where(x > 0, 1, 3), np.where(y > 0, 4, 5)))
    with np.errstate(divide='ignore', invalid='ignore'):
        a = np.select([face == 0, face == 1, face == 2, face == 3, face == 4], [x / z, -z / x, x / z, z / -x, x / y], x / -y)
        b = np.select([face == 0, face == 1, face == 2, face == 3, face == 4], [-y / z, -y / x, y / z, y / x, z / y], z / y)
    return face, np.nan_to_num(a), np.nan_to_num(b)


def eq_rays(xs, ys):
    lon = (np.asarray(xs) - 0.5) * 2 * np.pi; lat = (0.5 - np.asarray(ys)) * np.pi
    return np.cos(lat) * np.sin(lon), np.sin(lat), np.cos(lat) * np.cos(lon)


class Pano:
    """Muka kubus satu panorama dari tile Pano2VR (cf_%c/l_%l/c_%x/tile_%y), tanpa OpenCV."""
    def __init__(self, tour, node):
        x = open(os.path.join(tour, 'pano.xml'), encoding='utf-8').read()
        m = re.search(r'<panorama\b[^>]*id="%s".*?leveltileurl="([^"]+)"' % re.escape(node), x, re.S)
        self.tour, self.url = tour, m.group(1).split('?')[0]
        self.dirs = sorted({int(re.search(r'l_(\d+)', p).group(1)) for p in glob.glob(self.p(0, '*', 0, 0))})
        self.cache = {}

    def p(self, f, l, c, r):
        return os.path.join(self.tour, self.url.replace('%c', str(f)).replace('%l', str(l)).replace('%x', str(c)).replace('%y', str(r)))

    def face(self, f, l):
        if (f, l) not in self.cache:
            cols = len(glob.glob(os.path.join(os.path.dirname(os.path.dirname(self.p(f, l, 0, 0))), 'c_*')))
            tiles = [[Image.open(self.p(f, l, c, r)).convert('RGB') for r in range(cols)] for c in range(cols)]
            ts = tiles[0][0].size[0] if cols > 1 else None
            if cols == 1: img = tiles[0][0]
            else:   # tile bertumpuk 1 px (overlap): susun per 512
                step = tiles[0][0].size[0] - 2 if tiles[0][0].size[0] > 512 else tiles[0][0].size[0]
                step = 512
                W = step * (cols - 1) + tiles[-1][0].size[0] - (1 if cols > 1 else 0)
                img = Image.new('RGB', (W, W))
                for c in range(cols):
                    for r in range(cols):
                        t = tiles[c][r]; o = 1 if c else 0; q = 1 if r else 0
                        img.paste(t.crop((o, q, t.size[0], t.size[1])), (c * step, r * step))
            self.cache[(f, l)] = np.asarray(img)
        return self.cache[(f, l)]

    def level_for(self, need):
        for l in self.dirs:
            if self.face(0, l).shape[0] >= need: return None, l
        return None, self.dirs[-1]

    def sample(self, dx, dy, dz, _w, l):
        out = np.zeros(dx.shape + (3,), np.uint8)
        face, a, b = dir_to_face(dx, dy, dz)
        for f in range(6):
            m = face == f
            if not m.any(): continue
            F = self.face(f, l); n = F.shape[0]
            xs = np.clip(((a[m] + 1) * 0.5 * n).astype(int), 0, n - 1); ys = np.clip(((b[m] + 1) * 0.5 * n).astype(int), 0, n - 1)
            out[m] = F[ys, xs]
        return out

    def equirect(self, EW, need):
        _, l = self.level_for(need)
        X, Y = np.meshgrid((np.arange(EW) + 0.5) / EW, (np.arange(EW // 2) + 0.5) / (EW // 2))
        return self.sample(*eq_rays(X, Y), None, l)


FONT = next((f for f in ['C:/Windows/Fonts/segoeui.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'] if os.path.exists(f)), None)
font = lambda s: ImageFont.truetype(FONT, s) if FONT else ImageFont.load_default()
COL = {'error': (235, 64, 52), 'warn': (245, 166, 35), 'info': (80, 160, 255), 'ok': (60, 200, 110)}


def ray(pan, tilt):
    p, t = math.radians(pan), math.radians(tilt)
    return -math.sin(p) * math.cos(t), math.sin(t), math.cos(p) * math.cos(t)


def view(P, pan, tilt, fov=75, W=480, H=300):
    """Pandangan rectilinear ke (pan, tilt)."""
    f = 0.5 * W / math.tan(math.radians(fov) / 2)
    xs, ys = np.meshgrid(np.arange(W) - W / 2 + 0.5, H / 2 - np.arange(H) - 0.5)
    d = np.stack([xs / f, ys / f, np.ones_like(xs)], -1)
    t, p = math.radians(tilt), math.radians(pan)
    Rx = np.array([[1, 0, 0], [0, math.cos(t), math.sin(t)], [0, -math.sin(t), math.cos(t)]])
    Ry = np.array([[math.cos(p), 0, -math.sin(p)], [0, 1, 0], [math.sin(p), 0, math.cos(p)]])
    d = d @ (Ry @ Rx).T
    w, lv = P.level_for(int(W / (2 * math.tan(math.radians(fov) / 2))) + 1)
    return Image.fromarray(P.sample(d[..., 0], d[..., 1], d[..., 2], w, lv))


def project(pan, tilt, cpan, ctilt, fov, W, H):
    """Posisi layar titik (pan, tilt) pada pandangan (cpan, ctilt)."""
    x, y, z = ray(pan, tilt)
    t, p = math.radians(ctilt), math.radians(cpan)
    Ry = np.array([[math.cos(p), 0, -math.sin(p)], [0, 1, 0], [math.sin(p), 0, math.cos(p)]])
    Rx = np.array([[1, 0, 0], [0, math.cos(t), math.sin(t)], [0, -math.sin(t), math.cos(t)]])
    v = np.linalg.inv(Ry @ Rx) @ np.array([x, y, z])
    if v[2] <= 0: return None
    f = 0.5 * W / math.tan(math.radians(fov) / 2)
    return W / 2 + v[0] / v[2] * f, H / 2 - v[1] / v[2] * f


def status(h):
    lv = [i['level'] for i in h['issues']]
    return 'error' if 'error' in lv else 'warn' if 'warn' in lv else 'info' if 'info' in lv else 'ok'


def overview(P, n, out):
    EW = 1600
    im = Image.fromarray(P.equirect(EW, 800)); d = ImageDraw.Draw(im)
    for k, h in enumerate(n['hotspots'], 1):
        x = ((-h['pan'] / 360 + 0.5) % 1) * EW; y = (0.5 - h['tilt'] / 180) * EW / 2
        c = COL[status(h)]
        d.ellipse([x - 13, y - 13, x + 13, y + 13], outline=c, width=4); d.text((x - 5, y - 11), str(k), fill=c, font=font(18))
        d.text((x + 16, y - 10), f"{h['title'] or '-'} > {h['toName']}", fill=(255, 255, 255), font=font(15), stroke_width=2, stroke_fill=(0, 0, 0))
    for c, lab in [(0, 'U')]:   # arah utara
        x = ((-n['north'] / 360 + 0.5) % 1) * EW; d.line([x, 0, x, 30], fill=(255, 255, 255), width=3); d.text((x + 4, 4), 'UTARA', fill=(255, 255, 255), font=font(16), stroke_width=2, stroke_fill=(0, 0, 0))
    d.text((10, 8), f"{n['id']}  {n['name']}", fill=(255, 255, 255), font=font(24), stroke_width=3, stroke_fill=(0, 0, 0))
    im.save(out, quality=85)


def card(tour, n, h, nodes, out):
    W, H = 480, 300
    A = Pano(tour, n['id'])
    ctilt = max(-35, min(5, h['tilt'] + 12))
    a = view(A, h['pan'], ctilt); d = ImageDraw.Draw(a)
    q = project(h['pan'], h['tilt'], h['pan'], ctilt, 75, W, H)
    if q: d.ellipse([q[0] - 16, q[1] - 16, q[0] + 16, q[1] + 16], outline=COL[status(h)], width=4)
    if 'suggest' in h and 'pan' in h['suggest']:
        q2 = project(h['suggest']['pan'], h['tilt'], h['pan'], ctilt, 75, W, H)
        if q2: d.ellipse([q2[0] - 10, q2[1] - 10, q2[0] + 10, q2[1] + 10], outline=(80, 160, 255), width=3)
    imgs = [(a, f"1 SEBELUM: {n['name']}")]
    B = nodes.get(h['to'])
    if B and not h['to'].startswith('http'):
        P = Pano(tour, h['to'])
        tg = [float(x) for x in h['target'].split('/')] if h.get('target') else None
        if tg: ap, at = tg[0], tg[1]
        elif 'bearing' in h: ap, at = (B['north'] - h['bearing']), -5
        else: ap, at = 0, -5
        imgs.append((view(P, ap, max(-30, min(10, at))), f"2 TIBA: {B['name']}"))
        back = next((x for x in B['hotspots'] if x['to'] == n['id']), None)
        if 'bearing' in h: bp = B['north'] - ((h['bearing'] + 180) % 360)
        elif back: bp = back['pan']
        else: bp = ap + 180
        b = view(P, bp, -10); db = ImageDraw.Draw(b)
        if back:
            q = project(back['pan'], back['tilt'], bp, -10, 75, W, H)
            if q: db.ellipse([q[0] - 14, q[1] - 14, q[0] + 14, q[1] + 14], outline=(255, 255, 255), width=3)
        imgs.append((b, '3 BALIK ke asal' + ('' if back else ' (TIDAK ADA hotspot balik)')))
    sheet = Image.new('RGB', (W * len(imgs) + 8 * (len(imgs) - 1), H + 70), (20, 22, 28)); ds = ImageDraw.Draw(sheet)
    for i, (im, lab) in enumerate(imgs):
        sheet.paste(im, (i * (W + 8), 70)); ds.text((i * (W + 8) + 6, 74), lab, fill=(255, 255, 255), font=font(17), stroke_width=2, stroke_fill=(0, 0, 0))
    head = f"{n['id']} {h['id']}  \"{h['title']}\" -> {h['to']} {h['toName']}  [{h['kind']}]"
    if 'delta' in h: head += f"  selisih arah {h['delta']:+.0f} (tol {h['tol']:.0f}), {h['dist']:.0f} m"
    ds.text((8, 6), head, fill=(255, 255, 255), font=font(18))
    ds.text((8, 34), ' | '.join(f"{i['code']}: {i['msg']}" for i in h['issues'])[:190] or 'tidak ada temuan mesin', fill=COL[status(h)], font=font(15))
    sheet.save(out, quality=82)


def main():
    tour, rep, outdir = sys.argv[1:4]; only = set(sys.argv[4:])
    r = json.load(open(rep, encoding='utf-8')); os.makedirs(outdir, exist_ok=True)
    nodes = {n['id']: n for n in r['nodes']}
    for n in r['nodes']:
        if only and n['id'] not in only: continue
        overview(Pano(tour, n['id']), n, os.path.join(outdir, n['id'] + '.jpg'))
        for h in n['hotspots']:
            if h['to'] in nodes: card(tour, n, h, nodes, os.path.join(outdir, f"{n['id']}-{h['id']}.jpg"))
        print(n['id'], flush=True)


if __name__ == '__main__':
    main()
