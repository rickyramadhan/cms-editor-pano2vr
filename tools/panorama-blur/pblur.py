"""Panorama Kalibrasi › Blur privasi (tab CMS). Mesin di balik panorama-blur.php.

Deteksi memakai panorama-checker (D:/website/panorama-checker: YuNet wajah, RT-DETRv2 orang & kendaraan,
Grounding DINO plat nomor & papan reklame, OCR). Modulnya diimpor dari folder checker, modelnya tidak disalin.

Bedanya dengan checker: tur Pano2VR tidak menyimpan gambar equirectangular, hanya tile kubus multi-resolusi
(leveltileurl di pano.xml, mis. tiles/<node>/cf_%c/l_%l/c_%x/tile_%y.webp). Karena itu:
  pindai    tile dirakit jadi equirect (level ±1875 px per muka) -> detectors.detect -> area (sudut pandang + kotak)
  terapkan  tiap area di-blur di ruang sudut pandangnya (mosaik + gaussian, sama dengan checker/blur.py), lalu
            diproyeksikan balik ke SEMUA level tile + strip pratinjau cf_6. Hanya tile yang tersentuh ditulis ulang;
            tile aslinya dicadangkan dulu (urungkan = salin balik).
Muka kubus Pano2VR: 0 depan, 1 kanan, 2 belakang, 3 kiri, 4 atas, 5 bawah. Folder l_0 = level TERKECIL
(urutan <level> di pano.xml terbalik); tiap tile punya bingkai overlap piksel di keempat sisinya.

Koordinat equirect: x 0..1 (0,5 = muka depan, makin besar = makin ke kanan), y 0..1 (atas ke bawah).
Area disimpan sebagai sudut pandang [yaw, pitch, fov] + kotak [u0, v0, u1, v1] (format penanda checker).

Perintah:
  job  <job.json>                                pekerjaan latar: scan / apply / undo; kemajuan ditulis ke job.json
  pano <tour> <node> <out.jpg> [lebar]           pratinjau equirect tanpa AI
  add  <tour> <store> <node> <x0> <y0> <x1> <y1> area manual dari kotak di pratinjau datar; mencetak JSON area
"""
import hashlib
import json
import math
import os
import re
import shutil
import sys
import time
import traceback
import xml.etree.ElementTree as ET

import cv2
import numpy as np
from PIL import Image

Image.MAX_IMAGE_PIXELS = None
cv2.setNumThreads(max(1, min(4, (os.cpu_count() or 4) // 2)))

DET_FACE = 1875          # lebar muka yang dipakai merakit equirect untuk deteksi
DET_MAX_EQ = 8192        # sama dengan max_width checker
PREVIEW_W = 4096         # pratinjau datar di CMS
CROP_W, CROP_H = 560, 420
HEAD_PART = 0.22         # bagian atas kotak orang = kepala (cadangan wajah yang tak terdeteksi), sama dengan checker
MARGIN_AUTO, MARGIN_MANUAL = 0.15, 0.04
PATCH_MAX = 3000         # sisi terpanjang potongan blur (piksel); area raksasa dikerjakan di resolusi lebih rendah
LOW_SCORE = 0.5          # reklame/objek lain di bawah keyakinan ini mulai TIDAK dicentang (sering salah: pintu, dinding); wajah & plat selalu dicentang
BILLBOARD = [{"label": "Papan reklame", "prompt": "billboard"}, {"label": "Spanduk iklan", "prompt": "banner"}]
TYPE_LABEL = {"face": "Wajah", "plate": "Plat nomor", "billboard": "Papan reklame", "head": "Kepala orang",
              "text": "Tulisan / logo", "object": "Objek", "manual": "Area manual"}


# ---------------------------------------------------------------- berkas

def write_json(path, data):
    tmp = path + '.%d.tmp' % os.getpid()
    with open(tmp, 'w', encoding='utf-8') as fh:
        json.dump(data, fh, ensure_ascii=False, indent=1)
    for _ in range(60):          # PHP bisa sedang membaca berkas yang sama (Windows menolak replace sesaat)
        try:
            os.replace(tmp, path)
            return
        except PermissionError:
            time.sleep(0.05)
    os.remove(tmp)
    raise RuntimeError('Gagal menulis ' + path)


def read_json(path, default=None):
    for _ in range(6):
        try:
            with open(path, encoding='utf-8') as fh:
                return json.load(fh)
        except FileNotFoundError:
            return default
        except (OSError, ValueError):
            time.sleep(0.05)
    return default


def save_jpeg(rgb, path, quality=86):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    tmp = path + '.tmp.jpg'
    Image.fromarray(rgb).save(tmp, 'JPEG', quality=quality)
    for _ in range(60):
        try:
            os.replace(tmp, path)
            return
        except PermissionError:
            time.sleep(0.05)


# ---------------------------------------------------------------- geometri

def rot(yaw_deg, pitch_deg):
    """Kamera -> dunia, sama dengan views._rot checker (x kanan, y atas, z depan; pitch positif = ke atas)."""
    y, p = math.radians(yaw_deg), math.radians(pitch_deg)
    cy, sy, cp, sp = math.cos(y), math.sin(y), math.cos(p), math.sin(p)
    ry = np.array([[cy, 0, sy], [0, 1, 0], [-sy, 0, cy]])
    rx = np.array([[1, 0, 0], [0, cp, sp], [0, -sp, cp]])
    return ry @ rx


def view_rays(R, tx, ty, us, vs):
    """Arah dunia untuk titik sudut pandang (u, v dalam 0..1, v ke bawah). tx/ty = tan setengah fov."""
    cx = (2 * us - 1) * tx
    cy = (1 - 2 * vs) * ty
    return (R[0, 0] * cx + R[0, 1] * cy + R[0, 2],
            R[1, 0] * cx + R[1, 1] * cy + R[1, 2],
            R[2, 0] * cx + R[2, 1] * cy + R[2, 2])


def project(R, t, dx, dy, dz):
    """Arah dunia -> (u, v, di_depan) pada sudut pandang dengan rotasi R dan tan setengah fov t."""
    cx = dx * R[0, 0] + dy * R[1, 0] + dz * R[2, 0]
    cy = dx * R[0, 1] + dy * R[1, 1] + dz * R[2, 1]
    cz = dx * R[0, 2] + dy * R[1, 2] + dz * R[2, 2]
    front = cz > 1e-6
    cz = np.where(front, cz, 1.0)
    return (cx / cz / t + 1) / 2, (1 - cy / cz / t) / 2, front


def eq_rays(xs, ys):
    lon = (np.asarray(xs) - 0.5) * 2 * np.pi
    lat = (0.5 - np.asarray(ys)) * np.pi
    return np.cos(lat) * np.sin(lon), np.sin(lat), np.cos(lat) * np.cos(lon)


def to_eq(dx, dy, dz):
    lon = np.arctan2(dx, dz)
    lat = np.arctan2(dy, np.hypot(dx, dz))
    return lon / (2 * np.pi) + 0.5, 0.5 - lat / np.pi


def dir_to_face(x, y, z):
    """Arah -> (muka, a, b) dengan a, b dalam -1..1 (a ke kanan, b ke bawah pada gambar muka)."""
    ax, ay, az = np.abs(x), np.abs(y), np.abs(z)
    face = np.where((az >= ax) & (az >= ay), np.where(z > 0, 0, 2),
                    np.where(ax >= ay, np.where(x > 0, 1, 3), np.where(y > 0, 4, 5)))
    with np.errstate(divide='ignore', invalid='ignore'):
        a = np.select([face == 0, face == 1, face == 2, face == 3, face == 4],
                      [x / z, -z / x, x / z, z / -x, x / y], x / -y)
        b = np.select([face == 0, face == 1, face == 2, face == 3, face == 4],
                      [-y / z, -y / x, y / z, y / x, z / y], z / y)
    return face, np.nan_to_num(a), np.nan_to_num(b)


def face_to_dir(f, a, b):
    one = np.ones_like(a)
    return [(a, -b, one), (one, -b, -a), (-a, -b, -one), (-one, -b, a), (a, one, b), (a, -one, -b)][f]


# ---------------------------------------------------------------- tile Pano2VR

class Pano:
    """Satu panorama tur: daftar level, jalur tile, baca/tulis potongan muka dari tile."""

    def __init__(self, tour, node):
        self.tour, self.node = tour, node
        root = ET.parse(os.path.join(tour, 'pano.xml')).getroot()
        el = next((p for p in root.iter('panorama') if p.get('id') == node), None)
        if el is None:
            raise RuntimeError('Panorama %s tidak ada di pano.xml.' % node)
        inp = el.find('input')
        url = (inp.get('leveltileurl') or '') if inp is not None else ''
        if not all(k in url for k in ('%c', '%l', '%x', '%y')):
            raise RuntimeError('Panorama %s tidak memakai tile kubus multi-resolusi (leveltileurl).' % node)
        self.url = url.split('?')[0]
        self.ts = int(inp.get('leveltilesize') or 512)
        self.ov = int(inp.get('overlap') or 0)
        widths = [int(l.get('width')) for l in inp.findall('level')]
        if not widths:
            raise RuntimeError('Panorama %s tidak punya daftar level.' % node)
        n = len(widths)

        def fits(order):
            return all(os.path.exists(self.path(0, d, self.ncols(w) - 1, 0)) and not os.path.exists(self.path(0, d, self.ncols(w), 0))
                       for w, d in order)
        rev = [(w, n - 1 - i) for i, w in enumerate(widths)]
        fwd = [(w, i) for i, w in enumerate(widths)]
        order = rev if fits(rev) else fwd if fits(fwd) else None
        if order is None:
            raise RuntimeError('Susunan tile panorama %s tidak dikenali (tile hilang?).' % node)
        self.levels = sorted(order)                 # [(lebar muka, indeks folder l_)] dari terkecil
        self.top = self.levels[-1][0]
        self.strip = None
        sp = self.path(6, 0, 0, 0)
        if os.path.exists(sp):
            with Image.open(sp) as im:
                if im.height == im.width * 6:
                    self.strip = (sp, im.width)
        self._cache = {}

    def ncols(self, w):
        return -(-w // self.ts)

    def path(self, face, d, c, r):
        rel = self.url.replace('%c', str(face)).replace('%l', str(d)).replace('%x', str(c)).replace('%y', str(r))
        return os.path.join(self.tour, rel.replace('/', os.sep))

    def level_for(self, need):
        """Level terkecil yang lebar mukanya >= need (atau yang terbesar)."""
        for w, d in self.levels:
            if w >= need:
                return w, d
        return self.levels[-1]

    def canvas(self, face, w, d):
        key = (face, w, d)
        if key not in self._cache:
            self._cache[key] = FaceCanvas(self, face, w, d)
        return self._cache[key]

    def drop_cache(self):
        self._cache = {}

    def sample(self, dx, dy, dz, w, d):
        """Warna panorama ke arah tertentu (array 2D) dari tile level (w, d)."""
        out = np.zeros(dx.shape + (3,), np.uint8)
        face, a, b = dir_to_face(dx, dy, dz)
        fx = (a + 1) * 0.5 * w - 0.5
        fy = (b + 1) * 0.5 * w - 0.5
        lo, hi = -self.ov, w + self.ov
        for f in range(6):
            m = face == f
            if not m.any():
                continue
            xs, ys = fx[m], fy[m]
            X0 = max(lo, int(math.floor(xs.min())) - 1); X1 = min(hi, int(math.ceil(xs.max())) + 2)
            Y0 = max(lo, int(math.floor(ys.min())) - 1); Y1 = min(hi, int(math.ceil(ys.max())) + 2)
            img = self.canvas(f, w, d).read(X0, Y0, X1, Y1)
            mx = np.where(m, fx - X0, -9).astype(np.float32)
            my = np.where(m, fy - Y0, -9).astype(np.float32)
            val = cv2.remap(img, mx, my, cv2.INTER_LINEAR, borderMode=cv2.BORDER_REPLICATE)
            out[m] = val[m]
        return out

    def equirect(self, EW, face_need):
        w, d = self.level_for(face_need)
        EH = EW // 2
        out = np.empty((EH, EW, 3), np.uint8)
        xs = (np.arange(EW) + 0.5) / EW
        for r0 in range(0, EH, 384):
            r1 = min(EH, r0 + 384)
            X, Y = np.meshgrid(xs, (np.arange(r0, r1) + 0.5) / EH)
            out[r0:r1] = self.sample(*eq_rays(X, Y), w, d)
        return out


def encode(arr, path):
    ext = os.path.splitext(path)[1].lower()
    tmp = path + '.pblur.tmp'
    im = Image.fromarray(arr)
    if ext == '.webp':
        im.save(tmp, 'WEBP', quality=90, method=4)
    elif ext == '.png':
        im.save(tmp, 'PNG')
    else:
        im.save(tmp, 'JPEG', quality=90)
    for _ in range(60):
        try:
            os.replace(tmp, path)
            return
        except PermissionError:
            time.sleep(0.05)
    raise RuntimeError('Tile sedang dipakai program lain: ' + path)


class FaceCanvas:
    """Tile satu muka pada satu level, dimuat seperlunya. read/write memakai koordinat piksel muka
    (boleh -overlap .. lebar+overlap). Tile yang ditulis ditandai dan disimpan sekali di akhir."""

    def __init__(self, pano, face, w, d):
        self.p, self.f, self.w, self.d = pano, face, w, d
        self.n = pano.ncols(w)
        self.tiles, self.dirty = {}, set()

    def rect(self, c, r):
        ts, ov, w = self.p.ts, self.p.ov, self.w
        return c * ts - ov, r * ts - ov, min(w, (c + 1) * ts) + ov, min(w, (r + 1) * ts) + ov

    def tile(self, c, r):
        if (c, r) not in self.tiles:
            path = self.p.path(self.f, self.d, c, r)
            with Image.open(path) as im:
                self.tiles[(c, r)] = np.array(im.convert('RGB'))
        return self.tiles[(c, r)]

    def touching(self, X0, Y0, X1, Y1):
        for c in range(self.n):
            for r in range(self.n):
                x0, y0, x1, y1 = self.rect(c, r)
                if x0 < X1 and X0 < x1 and y0 < Y1 and Y0 < y1:
                    yield c, r, (x0, y0, x1, y1)

    def read(self, X0, Y0, X1, Y1):
        out = np.zeros((Y1 - Y0, X1 - X0, 3), np.uint8)
        for c, r, (x0, y0, x1, y1) in self.touching(X0, Y0, X1, Y1):
            t = self.tile(c, r)
            a0, b0, a1, b1 = max(x0, X0), max(y0, Y0), min(x1, X1), min(y1, Y1)
            out[b0 - Y0:b1 - Y0, a0 - X0:a1 - X0] = t[b0 - y0:b1 - y0, a0 - x0:a1 - x0]
        return out

    def write(self, X0, Y0, img):
        X1, Y1 = X0 + img.shape[1], Y0 + img.shape[0]
        for c, r, (x0, y0, x1, y1) in self.touching(X0, Y0, X1, Y1):
            t = self.tile(c, r)
            a0, b0, a1, b1 = max(x0, X0), max(y0, Y0), min(x1, X1), min(y1, Y1)
            src = img[b0 - Y0:b1 - Y0, a0 - X0:a1 - X0]
            dst = t[b0 - y0:b1 - y0, a0 - x0:a1 - x0]
            if not np.array_equal(src, dst):
                t[b0 - y0:b1 - y0, a0 - x0:a1 - x0] = src
                self.dirty.add((c, r))

    def save(self, before_write):
        done = []
        for c, r in sorted(self.dirty):
            path = self.p.path(self.f, self.d, c, r)
            before_write(path)
            encode(self.tiles[(c, r)], path)
            done.append(path)
        self.dirty.clear()
        return done


class StripCanvas:
    """Strip pratinjau cf_6 (6 muka bertumpuk vertikal, tanpa overlap) dengan antarmuka seperti FaceCanvas."""

    def __init__(self, path, w):
        self.path, self.w = path, w
        with Image.open(path) as im:
            self.img = np.array(im.convert('RGB'))
        self.changed = False

    def read(self, f, X0, Y0, X1, Y1):
        return self.img[f * self.w + Y0:f * self.w + Y1, X0:X1].copy()

    def write(self, f, X0, Y0, img):
        dst = self.img[f * self.w + Y0:f * self.w + Y0 + img.shape[0], X0:X0 + img.shape[1]]
        if not np.array_equal(dst, img):
            dst[:] = img
            self.changed = True


# ---------------------------------------------------------------- area & blur

def region_id(node, view, box):
    key = '%s|%s|%s' % (node, ','.join('%.3f' % v for v in view), ','.join('%.4f' % v for v in box))
    return 'r' + hashlib.sha1(key.encode()).hexdigest()[:9]


def mask_box(region):
    u0, v0, u1, v1 = region['box']
    m = float(region.get('margin', MARGIN_AUTO))
    du, dv = (u1 - u0) * m, (v1 - v0) * m
    return u0 - du, v0 - dv, u1 + du, v1 + dv


def region_poly(region, n=12):
    """Garis tepi area (yang akan di-blur) di equirect, x tidak dipotong di sambungan (bisa < 0 atau > 1)."""
    yaw, pitch, fov = region['view']
    R, t = rot(yaw, pitch), math.tan(math.radians(fov) / 2)
    u0, v0, u1, v1 = mask_box(region)
    s = np.linspace(0, 1, n)
    us = np.concatenate([u0 + (u1 - u0) * s, np.full(n, u1), u1 - (u1 - u0) * s, np.full(n, u0)])
    vs = np.concatenate([np.full(n, v0), v0 + (v1 - v0) * s, np.full(n, v1), v1 - (v1 - v0) * s])
    x, y = to_eq(*view_rays(R, t, t, us, vs))
    cx, _ = to_eq(*view_rays(R, t, t, np.array([(u0 + u1) / 2]), np.array([(v0 + v1) / 2])))
    x = cx[0] + ((x - cx[0] + 0.5) % 1.0 - 0.5)
    return [[round(float(a), 5), round(float(b), 5)] for a, b in zip(x, y)]


class Patch:
    """Blur satu area, dihitung sekali di ruang sudut pandangnya pada kerapatan level teratas,
    lalu ditempel ke gambar apa pun (tile, pratinjau) lewat arah sinar tiap pikselnya."""

    def __init__(self, pano, region, ratio=1.0):
        """ratio < 1: cukup kerapatan sekian x level teratas (pratinjau kecil); tampilan blur tetap sama karena
        mosaik dan sigma mengikuti ukuran area, bukan jumlah piksel."""
        yaw, pitch, fov = region['view']
        self.R = rot(yaw, pitch)
        self.t = math.tan(math.radians(fov) / 2)
        bu0, bv0, bu1, bv1 = mask_box(region)
        S = pano.top * self.t                       # piksel sudut pandang yang setara kerapatan level teratas
        size = max(bu1 - bu0, bv1 - bv0) * S
        sigma = max(4.0, size * 0.2)
        pad = sigma * 2
        k = min(1.0, ratio, PATCH_MAX / (size + 2 * pad))  # area raksasa / pratinjau: kerjakan di resolusi lebih rendah
        S, size, sigma, pad = S * k, size * k, max(2.0, sigma * k), pad * k
        self.k, self.S = k, S
        self.X0 = int(math.floor(bu0 * S - pad)); X1 = int(math.ceil(bu1 * S + pad))
        self.Y0 = int(math.floor(bv0 * S - pad)); Y1 = int(math.ceil(bv1 * S + pad))
        cw, ch = X1 - self.X0, Y1 - self.Y0
        us = (self.X0 + np.arange(cw) + 0.5) / S
        vs = (self.Y0 + np.arange(ch) + 0.5) / S
        U, V = np.meshgrid(us, vs)
        w, d = pano.level_for(pano.top * k)
        crop = pano.sample(*view_rays(self.R, self.t, self.t, U, V), w, d).astype(np.float32)
        mask = ((U >= bu0) & (U <= bu1) & (V >= bv0) & (V <= bv1)).astype(np.float32)
        block = max(2, int(size) // 10)             # mosaik dulu supaya detail benar-benar hilang, lalu dihaluskan
        small = cv2.resize(crop, (max(1, cw // block), max(1, ch // block)), interpolation=cv2.INTER_AREA)
        mosaic = cv2.resize(small, (cw, ch), interpolation=cv2.INTER_NEAREST)
        self.blur = cv2.GaussianBlur(mosaic, (0, 0), sigma * 0.5)
        self.alpha = np.clip(cv2.GaussianBlur(mask, (0, 0), max(1.0, sigma * 0.15)) * 1.5, 0, 1)
        self.bounds = (self.X0, self.Y0, X1, Y1)
        self._levels = {}

    def at(self, ratio):
        """(blur, alpha, skala) untuk gambar yang kerapatannya ratio x level teratas."""
        sc = min(1.0, ratio / self.k)
        key = round(sc, 4)
        if key not in self._levels:
            if sc >= 0.999:
                self._levels[key] = (self.blur, self.alpha, 1.0)
            else:
                h, w = self.alpha.shape
                size = (max(1, int(round(w * sc))), max(1, int(round(h * sc))))
                self._levels[key] = (cv2.resize(self.blur, size, interpolation=cv2.INTER_AREA),
                                     cv2.resize(self.alpha, size, interpolation=cv2.INTER_AREA), sc)
        return self._levels[key]

    def apply(self, img, dx, dy, dz, ratio):
        """Tempel blur ke img (uint8, diubah langsung). Mengembalikan True bila ada piksel yang berubah."""
        u, v, front = project(self.R, self.t, dx, dy, dz)
        blur, alpha, sc = self.at(ratio)
        mx = np.where(front, (u * self.S - self.X0) * sc - 0.5, -1e5).astype(np.float32)
        my = np.where(front, (v * self.S - self.Y0) * sc - 0.5, -1e5).astype(np.float32)
        a = cv2.remap(alpha, mx, my, cv2.INTER_LINEAR, borderMode=cv2.BORDER_CONSTANT, borderValue=0)
        if float(a.max()) <= 0.004:
            return False
        b = cv2.remap(blur, mx, my, cv2.INTER_LINEAR, borderMode=cv2.BORDER_REPLICATE)
        a = a[..., None]
        img[:] = np.clip(img.astype(np.float32) * (1 - a) + b * a + 0.5, 0, 255).astype(np.uint8)
        return True

    def face_cover(self, grid=256):
        """Bagian tiap muka kubus yang mungkin tersentuh: {muka: (a0, b0, a1, b1)} dalam 0..1."""
        X0, Y0, X1, Y1 = self.bounds
        g = (np.arange(grid) + 0.5) / grid
        A, B = np.meshgrid(g * 2 - 1, g * 2 - 1)
        out = {}
        for f in range(6):
            u, v, front = project(self.R, self.t, *face_to_dir(f, A, B))
            p, q = u * self.S, v * self.S
            hit = front & (p >= X0) & (p <= X1) & (q >= Y0) & (q <= Y1)
            if not hit.any():
                continue
            rows, cols = np.nonzero(hit)
            out[f] = (max(0.0, (cols.min() - 2) / grid), max(0.0, (rows.min() - 2) / grid),
                      min(1.0, (cols.max() + 3) / grid), min(1.0, (rows.max() + 3) / grid))
        return out


def face_rays(f, w, X0, Y0, X1, Y1):
    A, B = np.meshgrid((np.arange(X0, X1) + 0.5) / w * 2 - 1, (np.arange(Y0, Y1) + 0.5) / w * 2 - 1)
    return face_to_dir(f, A, B)


def crop_view(region):
    """Sudut pandang pratinjau sebelum/sesudah: menghadap pusat area, lebar ±3x area."""
    yaw, pitch, fov = region['view']
    R, t = rot(yaw, pitch), math.tan(math.radians(fov) / 2)
    u0, v0, u1, v1 = mask_box(region)
    uc, vc = (u0 + u1) / 2, (v0 + v1) / 2
    us = np.array([uc, u0, u1, uc, uc])
    vs = np.array([vc, vc, vc, v0, v1])
    dx, dy, dz = view_rays(R, t, t, us, vs)
    d = np.stack([dx, dy, dz], -1)
    d /= np.linalg.norm(d, axis=1, keepdims=True)
    angle = lambda i, j: math.degrees(math.acos(max(-1.0, min(1.0, float(d[i] @ d[j])))))
    cyaw = math.degrees(math.atan2(d[0, 0], d[0, 2]))
    cpitch = math.degrees(math.asin(max(-1.0, min(1.0, float(d[0, 1])))))
    span = max(angle(1, 2), angle(3, 4) * CROP_W / CROP_H)   # lebar sudut area, dalam ukuran mendatar
    return cyaw, cpitch, max(14.0, min(100.0, span * 3.0))


def make_crops(pano, region, out_dir):
    """Dua JPEG kecil untuk banding Sebelum/Sesudah satu area. Blur dihitung pada kerapatan pratinjau saja
    (jauh lebih cepat untuk area besar daripada kerapatan tile teratas)."""
    yaw, pitch, fov = crop_view(region)
    R = rot(yaw, pitch)
    tx = math.tan(math.radians(fov) / 2)
    ty = tx * CROP_H / CROP_W
    U, V = np.meshgrid((np.arange(CROP_W) + 0.5) / CROP_W, (np.arange(CROP_H) + 0.5) / CROP_H)
    rays = view_rays(R, tx, ty, U, V)
    need = CROP_W / tx                                      # lebar muka yang kerapatannya setara pratinjau ini
    w, d = pano.level_for(need)
    img = pano.sample(*rays, w, d)
    save_jpeg(img, os.path.join(out_dir, region['id'] + '-a.jpg'))
    ratio = min(1.0, need / pano.top)
    Patch(pano, region, ratio).apply(img, *rays, ratio)
    save_jpeg(img, os.path.join(out_dir, region['id'] + '-b.jpg'))


# ---------------------------------------------------------------- data per panorama

def node_file(store, node):
    return os.path.join(store, 'nodes', node + '.json')


def img_dir(store, node):
    return os.path.join(store, 'img', node)


def read_node(store, node):
    data = read_json(node_file(store, node), None)
    return data if isinstance(data, dict) else {'node': node, 'regions': []}


def write_node(store, node, data):
    os.makedirs(os.path.join(store, 'nodes'), exist_ok=True)
    data['node'] = node
    write_json(node_file(store, node), data)


def save_preview(pano, store, node, eq=None):
    if eq is None:
        eq = pano.equirect(PREVIEW_W, PREVIEW_W / 4)
    elif eq.shape[1] != PREVIEW_W:
        eq = cv2.resize(eq, (PREVIEW_W, PREVIEW_W // 2), interpolation=cv2.INTER_AREA)
    save_jpeg(eq, os.path.join(img_dir(store, node), 'pano.jpg'), 84)


def manual_region(node, rect):
    """Kotak di pratinjau datar (fraksi equirect; x1 boleh > 1 bila melewati sambungan) -> area sudut pandang."""
    x0, y0, x1, y1 = rect
    if x1 < x0:
        x1 += 1
    y0, y1 = max(0.0, min(y0, y1)), min(1.0, max(y0, y1))
    cx, cy = (x0 + x1) / 2, (y0 + y1) / 2
    yaw, pitch = (cx - 0.5) * 360, (0.5 - cy) * 180
    s = np.linspace(0, 1, 24)
    xs = np.concatenate([x0 + (x1 - x0) * s, np.full(24, x1), x0 + (x1 - x0) * s, np.full(24, x0), [cx]])
    ys = np.concatenate([np.full(24, y0), y0 + (y1 - y0) * s, np.full(24, y1), y0 + (y1 - y0) * s, [cy]])
    rays = eq_rays(xs % 1.0, ys)
    for fov in (90.0, 120.0, 150.0, 170.0):
        R, t = rot(yaw, pitch), math.tan(math.radians(fov) / 2)
        u, v, front = project(R, t, *rays)
        if front.all() and u.min() > -0.2 and u.max() < 1.2 and v.min() > -0.2 and v.max() < 1.2:
            break
    box = [float(np.clip(u.min(), 0, 1)), float(np.clip(v.min(), 0, 1)), float(np.clip(u.max(), 0, 1)), float(np.clip(v.max(), 0, 1))]
    view = [round(yaw, 3), round(pitch, 3), fov]
    box = [round(b, 5) for b in box]
    r = {'id': region_id(node, view, box), 'type': 'manual', 'label': TYPE_LABEL['manual'], 'score': None,
         'view': view, 'box': box, 'margin': MARGIN_MANUAL, 'on': True, 'manual': True, 'applied': False}
    r['poly'] = region_poly(r)
    return r


def markers_to_regions(node, markers, objects):
    billboard = {o['label'] for o in BILLBOARD}
    out = []
    for m in markers:
        if 'view' not in m or 'box' not in m:
            continue
        t, label, box = m['type'], m.get('label', ''), list(m['box'])
        if t == 'face':
            typ, label = 'face', TYPE_LABEL['face']
        elif t == 'plate':
            typ, label = 'plate', TYPE_LABEL['plate']
        elif t == 'person':
            typ, label = 'head', TYPE_LABEL['head']
            box = [box[0], box[1], box[2], box[1] + (box[3] - box[1]) * HEAD_PART]
        elif t == 'object':
            typ = 'billboard' if label in billboard else 'object'
        elif t == 'brand':
            typ = 'text'
            label = ('Tulisan "%s"' % m['text']) if m.get('text') else (label or TYPE_LABEL['text'])
        else:
            continue                                         # kendaraan, kualitas: bukan area blur
        view = [round(float(v), 3) for v in m['view']]
        box = [round(float(b), 5) for b in box]
        score = m.get('score')
        low = typ in ('billboard', 'object') and score is not None and float(score) < LOW_SCORE
        r = {'id': region_id(node, view, box), 'type': typ, 'label': label, 'score': score,
             'view': view, 'box': box, 'margin': MARGIN_AUTO, 'on': not low, 'manual': False, 'applied': False}
        if low:
            r['low'] = True
        r['poly'] = region_poly(r)
        out.append(r)
    return out


# ---------------------------------------------------------------- pekerjaan latar

class Job:
    def __init__(self, path):
        self.path = path
        self.data = read_json(path, None)
        if not isinstance(self.data, dict):
            raise RuntimeError('Berkas pekerjaan tidak terbaca: ' + path)
        self._last = 0
        self._stage = None

    def __getitem__(self, k):
        return self.data[k]

    def get(self, k, d=None):
        return self.data.get(k, d)

    def update(self, force=False, **kw):
        self.data.update(kw)
        now = time.time()
        # Tahap baru selalu ditulis: tanpa ini, tahap tepat sebelum langkah berat bisa tertahan pembatas 0,4 dtk dan layar menampilkan tahap lama.
        if force or now - self._last > 0.4 or self.data.get('stage') != self._stage:
            self.data['beat'] = now
            write_json(self.path, self.data)
            self._last = now
            self._stage = self.data.get('stage')

    def cancelled(self):
        return os.path.exists(self.path[:-5] + '.cancel')


class Cancelled(Exception):
    pass


def acquire_lock(job, lock_path):
    fh = open(lock_path, 'a+')
    first = True
    while True:
        try:
            import msvcrt
            msvcrt.locking(fh.fileno(), msvcrt.LK_NBLCK, 1)
            return fh
        except ImportError:
            import fcntl
            try:
                fcntl.flock(fh, fcntl.LOCK_EX | fcntl.LOCK_NB)
                return fh
            except OSError:
                pass
        except OSError:
            pass
        if first:
            job.update(True, state='waiting', stage='Menunggu proses blur lain selesai')
            first = False
        if job.cancelled():
            raise Cancelled()
        time.sleep(1.5)


def load_checker(job):
    checker = job['checker']
    if not os.path.isdir(checker):
        raise RuntimeError('Folder panorama-checker tidak ditemukan: ' + checker)
    # Dipaksa (bukan setdefault): komputer ini punya HF_HOME global untuk OmniVoice (D:/AI Support/huggingface) yang tidak berisi model checker.
    os.environ['HF_HOME'] = os.path.join(checker, 'models', 'hf')
    os.environ.setdefault('HF_HUB_DISABLE_SYMLINKS_WARNING', '1')
    os.environ.setdefault('HF_HUB_OFFLINE', '1')
    os.environ.setdefault('TRANSFORMERS_VERBOSITY', 'error')
    sys.path.insert(0, checker)
    import config as ck_config
    import detectors
    return detectors, ck_config.load()


DETECT_STEPS = [('Memotong', 0.04, 'Memotong sudut pandang'), ('orang & kendaraan', 0.12, 'Mencari orang & kendaraan'),
                ('plat nomor', 0.32, 'Mencari plat nomor'), ('objek', 0.42, 'Mencari papan reklame'),
                ('OCR', 0.80, 'Membaca tulisan'), ('wajah', 0.92, 'Mencari wajah')]


def run_scan(job):
    tour, store = job['tour'], job['store']
    nodes, titles = job['nodes'], job.get('titles') or {}
    cats = job.get('cats') or {}
    objects = [o for o in (job.get('objects') or []) if o.get('prompt')]
    job.update(True, state='running', stage='Memuat model AI (sekali per pemindaian)', pct=1, started=time.time())
    detectors, cfg = load_checker(job)
    st = detectors.status()
    job.update(True, gpu='%s (%s)' % (st.get('device_name', '?'), st.get('device', '?')))
    detectors.warmup()
    if job.cancelled():
        raise Cancelled()
    objs = (BILLBOARD if cats.get('billboard') else []) + objects
    checks = {'faces': bool(cats.get('face')), 'plates': bool(cats.get('plate')), 'people': bool(cats.get('head')),
              'objects': bool(objs), 'brands': bool(cats.get('text'))}
    summary = dict(job.get('summary') or {})
    n = len(nodes)
    for i, node in enumerate(nodes):
        base = i / n
        name = titles.get(node) or node

        def prog(frac, stage):
            job.update(stage=stage, pct=round(100 * (base + frac / n), 1), cur={'i': i + 1, 'n': n, 'node': node, 'title': name})
        prog(0.0, 'Merakit panorama dari tile')
        pano = Pano(tour, node)
        eq = pano.equirect(min(DET_MAX_EQ, 4 * pano.level_for(DET_FACE)[0]), DET_FACE)
        if job.cancelled():
            raise Cancelled()

        def det_progress(msg):
            frac, label = 0.1, msg
            for key, f, lab in DETECT_STEPS:
                if key in msg:
                    frac, label = f, lab
                    mm = re.search(r'sudut (\d+)/(\d+)', msg)
                    if mm and key == 'objek':
                        frac += 0.36 * int(mm.group(1)) / max(1, int(mm.group(2)))
                        label = '%s (sudut %s dari %s)' % (lab, mm.group(1), mm.group(2))
            prog(0.08 + 0.72 * frac, label)
        markers, warns = detectors.detect(eq, checks, cfg, objs, det_progress, job.cancelled)
        if job.cancelled():
            raise Cancelled()
        prog(0.82, 'Menyiapkan pratinjau sebelum & sesudah')
        found = markers_to_regions(node, markers, objs)
        old = read_node(store, node)
        keep = [r for r in old.get('regions', []) if r.get('manual') or r.get('applied')]
        prev_on = {r['id']: r.get('on', True) for r in old.get('regions', [])}
        kept_ids = {r['id'] for r in keep}
        regions = keep + [dict(r, on=prev_on.get(r['id'], r['on'])) for r in found if r['id'] not in kept_ids]   # area baru: bawaan dari markers_to_regions (keyakinan rendah = tidak dicentang)
        save_preview(pano, store, node, eq)
        out_dir = img_dir(store, node)
        for k, r in enumerate(regions):
            if job.cancelled():
                raise Cancelled()                            # hasil panorama ini dibuang; potongan yang sudah dibuat hanya cache
            if not os.path.exists(os.path.join(out_dir, r['id'] + '-a.jpg')):
                make_crops(pano, r, out_dir)
            prog(0.84 + 0.15 * (k + 1) / max(1, len(regions)), 'Menyiapkan pratinjau sebelum & sesudah')
        write_node(store, node, {'scannedAt': time.time(), 'cats': cats, 'warnings': warns, 'regions': regions,
                                 'applied': old.get('applied', [])})
        counts = {}
        for r in found:
            counts[r['type']] = counts.get(r['type'], 0) + 1
        summary[node] = {'found': len(found), 'counts': counts, 'warnings': warns}
        pano.drop_cache()
        job.update(True, summary=summary, done=list(summary.keys()))
    job.update(True, state='done', stage='Pemindaian selesai', pct=100, finished=time.time())


def backup_copy(tour, backup, path, saved):
    rel = os.path.relpath(path, tour)
    if rel in saved:
        return
    dst = os.path.join(backup, rel)
    os.makedirs(os.path.dirname(dst), exist_ok=True)
    shutil.copy2(path, dst)
    saved.add(rel)


def bump_tile_url(tour, nodes, stamp, backup, saved):
    """leveltileurl="...?pb=<stamp>" untuk panorama yang tile-nya berubah, supaya browser/CDN mengambil tile baru."""
    path = os.path.join(tour, 'pano.xml')
    with open(path, 'rb') as fh:
        raw = fh.read()
    text = raw.decode('utf-8')
    changed = False
    for node in nodes:
        pat = re.compile(r'(<panorama\b[^>]*\bid="%s"[^>]*>.*?<input\b[^>]*\bleveltileurl=")([^"?]*)(?:\?[^"]*)?(")' % re.escape(node), re.S)
        text, k = pat.subn(lambda m: m.group(1) + m.group(2) + '?pb=' + stamp + m.group(3), text, count=1)
        changed = changed or k > 0
    if changed:
        backup_copy(tour, backup, path, saved)
        tmp = path + '.pblur.tmp'
        with open(tmp, 'wb') as fh:
            fh.write(text.encode('utf-8'))
        os.replace(tmp, path)


def blur_node(pano, patches, before_write, progress):
    """Tempel semua patch ke setiap level tile + strip. Mengembalikan daftar berkas yang ditulis."""
    covers = [p.face_cover() for p in patches]
    faces = sorted({f for c in covers for f in c})
    levels = list(pano.levels)
    total = max(1, len(levels) * len(faces)) + (1 if pano.strip else 0)
    step, written = 0, []
    for w, d in levels:
        ratio = w / pano.top
        for f in faces:
            fc = FaceCanvas(pano, f, w, d)
            lo, hi = -pano.ov, w + pano.ov
            for p, cov in zip(patches, covers):
                if f not in cov:
                    continue
                a0, b0, a1, b1 = cov[f]
                X0, Y0 = max(lo, int(math.floor(a0 * w)) - 2), max(lo, int(math.floor(b0 * w)) - 2)
                X1, Y1 = min(hi, int(math.ceil(a1 * w)) + 2), min(hi, int(math.ceil(b1 * w)) + 2)
                if X1 <= X0 or Y1 <= Y0:
                    continue
                img = fc.read(X0, Y0, X1, Y1)
                if p.apply(img, *face_rays(f, w, X0, Y0, X1, Y1), ratio):
                    fc.write(X0, Y0, img)
            written += fc.save(before_write)
            step += 1
            progress(step / total, 'Mem-blur tile level %d px' % w)
    if pano.strip:
        sp, w = pano.strip
        sc = StripCanvas(sp, w)
        for f in faces:
            for p, cov in zip(patches, covers):
                if f not in cov:
                    continue
                img = sc.read(f, 0, 0, w, w)
                if p.apply(img, *face_rays(f, w, 0, 0, w, w), w / pano.top):
                    sc.write(f, 0, 0, img)
        if sc.changed:
            before_write(sp)
            encode(sc.img, sp)
            written.append(sp)
        progress(1.0, 'Memperbarui strip pratinjau')
    return written


def run_apply(job):
    tour, store = job['tour'], job['store']
    stamp = time.strftime('%Y%m%d-%H%M%S')
    backup = os.path.join(job['backupRoot'], stamp)
    saved = set()
    titles = job.get('titles') or {}
    plan = []
    for node in job['nodes']:
        data = read_node(store, node)
        todo = [r for r in data.get('regions', []) if r.get('on', True) and not r.get('applied')]
        if todo:
            plan.append((node, data, todo))
    if not plan:
        job.update(True, state='done', stage='Tidak ada area baru untuk di-blur', pct=100, finished=time.time(), result={'regions': 0, 'files': 0})
        return
    job.update(True, state='running', stage='Menyiapkan blur', pct=1, started=time.time())
    entry = {'id': stamp, 'time': time.strftime('%Y-%m-%dT%H:%M:%S'), 'backup': backup, 'nodes': {}}
    n = len(plan)
    total_regions = 0
    try:
        for i, (node, data, todo) in enumerate(plan):
            name = titles.get(node) or node

            def prog(frac, stage):
                job.update(stage=stage, pct=round(100 * (i + frac) / n, 1), cur={'i': i + 1, 'n': n, 'node': node, 'title': name})
            prog(0.0, 'Menghitung blur %d area' % len(todo))
            pano = Pano(tour, node)
            patches = [Patch(pano, r) for r in todo]
            if job.cancelled():
                raise Cancelled()
            ids = [r['id'] for r in todo]
            entry['nodes'][node] = ids                      # dicatat sebelum menulis: tile yang sempat berubah tetap bisa diurungkan
            blur_node(pano, patches, lambda p: backup_copy(tour, backup, p, saved),
                      lambda f, s: prog(0.05 + 0.85 * f, s))
            prev = os.path.join(img_dir(store, node), 'pano.jpg')
            orig = os.path.join(img_dir(store, node), 'pano-orig.jpg')
            if os.path.exists(prev) and not os.path.exists(orig):
                shutil.copy2(prev, orig)
            prog(0.92, 'Memperbarui pratinjau panorama')
            pano.drop_cache()
            save_preview(Pano(tour, node), store, node)
            now = time.time()
            for r in data['regions']:
                if r['id'] in ids:
                    r['applied'], r['appliedAt'] = True, now
            data.setdefault('applied', []).append(stamp)
            write_node(store, node, data)
            total_regions += len(ids)
            if job.cancelled() and i < n - 1:
                raise Cancelled()
    finally:
        if saved:                                            # juga saat gagal/dihentikan di tengah: tile yang sempat berubah tetap bisa diurungkan
            bump_tile_url(tour, list(entry['nodes']), stamp, backup, saved)
            entry['backedUp'] = sorted(saved)
            journal = read_json(os.path.join(store, 'journal.json'), []) or []
            journal.append(entry)
            write_json(os.path.join(store, 'journal.json'), journal)
    job.update(True, state='done', stage='Blur diterapkan', pct=100, finished=time.time(),
               result={'regions': total_regions, 'files': len(saved), 'nodes': list(entry['nodes'])})


def run_undo(job):
    tour, store = job['tour'], job['store']
    journal = read_json(os.path.join(store, 'journal.json'), []) or []
    if not journal:
        raise RuntimeError('Belum ada blur yang bisa diurungkan.')
    entry = journal[-1]
    job.update(True, state='running', stage='Mengembalikan tile asli', pct=2, started=time.time())
    files = entry.get('backedUp') or []
    missing = [f for f in files if not os.path.exists(os.path.join(entry['backup'], f))]
    if missing:
        raise RuntimeError('Cadangan tile tidak lengkap (%d berkas hilang), tidak ada yang dikembalikan.' % len(missing))
    for k, rel in enumerate(files):
        if rel.replace('\\', '/') == 'pano.xml':
            continue                                         # pano.xml tidak dikembalikan: hanya tanda cache-nya yang dinaikkan lagi
        dst = os.path.join(tour, rel)
        tmp = dst + '.pblur.tmp'
        shutil.copy2(os.path.join(entry['backup'], rel), tmp)
        os.replace(tmp, dst)
        if k % 10 == 0:
            job.update(stage='Mengembalikan tile asli (%d dari %d)' % (k + 1, len(files)), pct=round(2 + 78 * (k + 1) / max(1, len(files)), 1))
    stamp = time.strftime('%Y%m%d-%H%M%S')
    nodes = list(entry.get('nodes', {}))
    bump_tile_url(tour, nodes, stamp, os.path.join(job['backupRoot'], stamp + '-urungkan'), set())
    for i, node in enumerate(nodes):
        job.update(stage='Memperbarui pratinjau panorama', pct=round(80 + 19 * (i + 1) / max(1, len(nodes)), 1))
        data = read_node(store, node)
        ids = set(entry['nodes'][node])
        for r in data.get('regions', []):
            if r['id'] in ids:
                r['applied'] = False
                r.pop('appliedAt', None)
        data['applied'] = [s for s in data.get('applied', []) if s != entry['id']]
        write_node(store, node, data)
        save_preview(Pano(tour, node), store, node)
    journal.pop()
    write_json(os.path.join(store, 'journal.json'), journal)
    job.update(True, state='done', stage='Blur diurungkan', pct=100, finished=time.time(),
               result={'regions': sum(len(v) for v in entry['nodes'].values()), 'files': len(files), 'nodes': nodes})


def cmd_job(path):
    job = Job(path)
    lock = None
    try:
        lock = acquire_lock(job, os.path.join(os.path.dirname(os.path.dirname(path)), 'worker.lock'))
        job.update(True, state='running', pid=os.getpid())
        {'scan': run_scan, 'apply': run_apply, 'undo': run_undo}[job['kind']](job)
    except Cancelled:
        job.update(True, state='cancelled', stage='Dihentikan', finished=time.time())
    except Exception as e:
        traceback.print_exc()
        job.update(True, state='failed', stage='Gagal', error='%s: %s' % (type(e).__name__, e), finished=time.time())
    finally:
        if lock:
            lock.close()


def main(argv):
    if len(argv) >= 2 and argv[0] == 'job':
        cmd_job(argv[1])
    elif len(argv) >= 4 and argv[0] == 'pano':
        width = int(argv[4]) if len(argv) > 4 else PREVIEW_W
        pano = Pano(argv[1], argv[2])
        eq = pano.equirect(width, width / 4)
        save_jpeg(eq, argv[3], 84)
        print(json.dumps({'ok': True}))
    elif len(argv) >= 8 and argv[0] == 'add':
        tour, store, node = argv[1], argv[2], argv[3]
        r = manual_region(node, [float(v) for v in argv[4:8]])
        pano = Pano(tour, node)
        make_crops(pano, r, img_dir(store, node))
        print(json.dumps(r))
    else:
        print(__doc__)
        return 2
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
