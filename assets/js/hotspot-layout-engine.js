/* hotspot-layout-engine.js — mesin Posisi & Ukuran Hotspot.
 *
 * Dijalankan DI DALAM jendela tur sungguhan (iframe satu-origin, dimuat setelah hotspot-calibration-engine.js).
 * Memperbaiki tiga hal untuk semua hotspot navigasi di setiap panorama:
 *   1. Posisi pan & tilt hotspot darat: membaca piksel panorama di sekitar hotspot, mendeteksi permukaan jalan/paving
 *      (membedakannya dari tembok, semak, atau langit), lalu menggeser titik pijak ke tengah jalan dan sudut tilt ideal.
 *   2. Tilt drone -> darat & antar-drone: dihitung dari jarak GPS dan tinggi drone (RelativeAltitude DJI).
 *   3. Ukuran 3D (size %, distance3D): disesuaikan dengan lebar jalur jalan yang terdeteksi dan jarak GPS,
 *      supaya hotspot di jalan setapak sempit tidak kebesaran dan di area luas tetap proporsional.
 *
 * API: window.__HSLAY.run({ nodes, onProgress, isCancelled }) -> { scenes, moves, stats }
 *      window.__HSLAY.show(sceneId, moves, 'before'|'after') -> pratinjau di tur (posisi + ukuran 3D)
 */
(function () {
  'use strict';
  if (window.__HSLAY && window.__HSLAY.version >= 1) return;
  const E = window.__HSCAL;
  if (!E) throw new Error('hotspot-layout-engine.js membutuhkan hotspot-calibration-engine.js.');

  const RAD = Math.PI / 180;
  const DEFAULT_DRONE_H = 60;
  const CAM_H = 1.65;
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const frames = (n) => new Promise((r) => { let k = n; const f = () => { if (--k <= 0) r(); else requestAnimationFrame(f); }; requestAnimationFrame(f); });
  const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
  const normPan = (p) => { p = ((p + 180) % 360 + 360) % 360 - 180; return Math.round(p * 100) / 100; };
  const wrap180 = (d) => ((((d + 180) % 360) + 360) % 360) - 180;
  const round5 = (v) => Math.round(v / 5) * 5;

  function gpsDist(a, b) {
    if (!a || !b || a.lat == null || a.lng == null || b.lat == null || b.lng == null) return null;
    if ((a.lat === 0 && a.lng === 0) || (b.lat === 0 && b.lng === 0)) return null;
    const p1 = a.lat * RAD, p2 = b.lat * RAD, dl = (b.lng - a.lng) * RAD;
    const c = Math.sin((p2 - p1) / 2) ** 2 + Math.cos(p1) * Math.cos(p2) * Math.sin(dl / 2) ** 2;
    return 12742000 * Math.asin(Math.min(1, Math.sqrt(c)));
  }

  function internalHotspot(id) {
    const p = window.pano;
    for (const k of Object.keys(p)) {
      const v = p[k];
      if (!Array.isArray(v) || !v.length) continue;
      const h = v.find((x) => x && x.id === id && x.type === 'point' && x.j && x.j.__div);
      if (h) return h;
    }
    return null;
  }

  function setHotspot3dSize(id, baseDist, sizePct) {
    if (!baseDist || !sizePct) return;
    try {
      const h = internalHotspot(id);
      if (!h || !h.j.ggUse3d) return;
      const d = Math.round((baseDist * 100 / sizePct) * 1000) / 1000;
      h.j.gg3dDistance = d;
      h.distance3D = d;
    } catch (e) { /* lanjut */ }
  }

  function applyLive(id, pan, tilt, baseDist, sizePct) {
    const P = window.pano;
    if (baseDist && sizePct) setHotspot3dSize(id, baseDist, sizePct);
    P.updateHotspot(id, pan, tilt);
  }

  /* Tangkap gambar panorama dari kanvas WebGL Pano2VR tanpa hotspot di atasnya.
   * Mengembalikan { w, h, data, rect } atau null bila kanvas WebGL tidak mengizinkan pembacaan. */
  async function captureView(pan, tilt, vfov) {
    const P = window.pano;
    const cont = document.getElementById('container') || document.body;
    const glCanvas = cont.querySelector('canvas');
    if (!glCanvas) return null;

    // Sembunyikan hotspot sebentar agar tidak ikut terbaca sebagai tembok/halangan
    const hidden = [];
    document.querySelectorAll('.ggskin_hotspot, .hotspot-wrapper, #bdg-locs, .bdg-loc-root').forEach((n) => {
      if (n.style.visibility !== 'hidden') { hidden.push([n, n.style.visibility]); n.style.visibility = 'hidden'; }
    });

    try {
      P.setPan(pan);
      P.setTilt(tilt);
      P.setVFov(vfov);
      await frames(3);
      // Pancing render ulang tepat sebelum membaca kanvas (mengatasi preserveDrawingBuffer:false)
      P.setPan(pan + 0.002);
      await new Promise((r) => requestAnimationFrame(() => r()));

      const cw = 240, ch = 135;
      const off = document.createElement('canvas');
      off.width = cw; off.height = ch;
      const ctx = off.getContext('2d', { willReadFrequently: true });
      ctx.drawImage(glCanvas, 0, 0, cw, ch);
      const img = ctx.getImageData(0, 0, cw, ch);
      const d = img.data;
      let sum = 0, sum2 = 0, n = cw * ch;
      for (let i = 0; i < d.length; i += 16) {
        const lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
        sum += lum; sum2 += lum * lum;
      }
      const samples = n / 4, mean = sum / samples, variance = sum2 / samples - mean * mean;
      if (mean < 3 || variance < 12) return null;   // kanvas kosong / hitam
      return { w: cw, h: ch, data: d, rect: cont.getBoundingClientRect() };
    } catch (e) {
      return null;
    } finally {
      for (const [n, prev] of hidden) n.style.visibility = prev;
    }
  }

  /* Deteksi permukaan jalan/paving dari tangkapan panorama di sekitar hotspot darat.
   * Mengembalikan { pan, tilt, widthDeg, shifted } atau null bila jalan tidak terdeteksi jelas. */
  function detectWalkway(cap, origPan, baseTilt) {
    const { w, h, data, rect } = cap;
    const px = (x, y) => {
      const i = (y * w + x) * 4;
      const r = data[i], g = data[i + 1], b = data[i + 2];
      const max = Math.max(r, g, b), min = Math.min(r, g, b);
      const sat = max > 0 ? (max - min) / max : 0;
      const lum = 0.299 * r + 0.587 * g + 0.114 * b;
      return { r, g, b, sat, lum };
    };

    // 1. Ambil warna referensi lantai/jalan dari area bawah-tengah (tempat kamera berdiri)
    const refPixels = [];
    const y0 = Math.floor(h * 0.78), y1 = Math.floor(h * 0.94);
    const x0 = Math.floor(w * 0.30), x1 = Math.floor(w * 0.70);
    for (let y = y0; y <= y1; y++) {
      for (let x = x0; x <= x1; x++) {
        const p = px(x, y);
        const isGreen = (p.g - p.r > 10 && p.g - p.b > 8);
        if (isGreen || p.lum < 25 || p.lum > 245 || p.sat > 0.42) continue;
        refPixels.push(p);
      }
    }
    if (refPixels.length < 30) return null;

    let refR = 0, refG = 0, refB = 0, refSat = 0;
    for (const p of refPixels) { refR += p.r; refG += p.g; refB += p.b; refSat += p.sat; }
    refR /= refPixels.length; refG /= refPixels.length; refB /= refPixels.length; refSat /= refPixels.length;

    // 2. Peta skor "permukaan jalan" di area bawah horizon (y: 52%..85%, x: 12%..88%)
    const isRoad = new Uint8Array(w * h);
    const scanY0 = Math.floor(h * 0.52), scanY1 = Math.floor(h * 0.85);
    const scanX0 = Math.floor(w * 0.12), scanX1 = Math.floor(w * 0.88);
    const maxSat = Math.max(0.30, refSat + 0.14);

    for (let y = scanY0; y <= scanY1; y++) {
      for (let x = scanX0; x <= scanX1; x++) {
        const p = px(x, y);
        // Tolak dedaunan hijau, langit terlalu terang, bayangan pekat, dan warna jenuh (atap/bunga)
        if (p.g - p.r > 9 && p.g - p.b > 7) continue;
        if (p.sat > maxSat || p.lum < 22 || p.lum > 242) continue;
        // Jarak warna (lebih toleran pada kecerahan karena bayangan pohon di atas paving)
        const dr = p.r - refR, dg = p.g - refG, db = p.b - refB;
        const lumDiff = Math.abs(p.lum - (0.299 * refR + 0.587 * refG + 0.114 * refB));
        // Bandingkan kromatisitas (warna relatif tanpa kecerahan)
        const pSum = p.r + p.g + p.b + 1, rSum = refR + refG + refB + 1;
        const cDist = Math.abs(p.r / pSum - refR / rSum) + Math.abs(p.g / pSum - refG / rSum) + Math.abs(p.b / pSum - refB / rSum);
        if (cDist > 0.085 || lumDiff > 78) continue;
        // Gradien lokal: tembok bertekstur tajam/semak punya tepi vertikal kuat
        const left = px(x - 1, y), right = px(x + 1, y);
        const hEdge = Math.abs(right.lum - left.lum);
        if (hEdge > 42) continue;
        const rgbDist = Math.hypot(dr, dg, db);
        if (rgbDist < 115) isRoad[y * w + x] = 1;
      }
    }

    // 3. Evaluasi tiap baris untuk mencari koridor jalan terbersih dekat tengah layar
    const P = window.pano;
    const screenAngle = (cx, cy) => {
      const sx = (cx / w) * rect.width;
      const sy = (cy / h) * rect.height;
      return P.getPositionAngles(sx, sy);
    };

    let best = null;
    for (let y = scanY0 + 2; y <= scanY1 - 2; y += 2) {
      // Cari rentang horizontal kontinu (dengan toleransi celah 2 piksel untuk nat paving)
      let runs = [], runStart = -1, gap = 0;
      for (let x = scanX0; x <= scanX1; x++) {
        // Rata-rata 3 baris agar tidak terpengaruh garis nat paving tipis
        const hit = (isRoad[(y - 1) * w + x] + isRoad[y * w + x] + isRoad[(y + 1) * w + x]) >= 2;
        if (hit) {
          if (runStart < 0) runStart = x;
          gap = 0;
        } else if (runStart >= 0) {
          gap++;
          if (gap > 3) {
            const end = x - gap;
            if (end - runStart >= Math.floor(w * 0.08)) runs.push({ l: runStart, r: end, cx: (runStart + end) / 2, len: end - runStart });
            runStart = -1; gap = 0;
          }
        }
      }
      if (runStart >= 0) {
        const end = scanX1 - gap;
        if (end - runStart >= Math.floor(w * 0.08)) runs.push({ l: runStart, r: end, cx: (runStart + end) / 2, len: end - runStart });
      }
      if (!runs.length) continue;

      const rowAng = screenAngle(w * 0.5, y);
      const rowTilt = Number(rowAng.tilt);
      if (!Number.isFinite(rowTilt) || rowTilt > -8 || rowTilt < -28) continue;

      for (const run of runs) {
        const angC = screenAngle(run.cx, y);
        const angL = screenAngle(run.l, y);
        const angR = screenAngle(run.r, y);
        const candPan = normPan(Number(angC.pan));
        const dPan = Math.abs(wrap180(candPan - origPan));
        if (dPan > 22) continue;   // jangan melompat terlalu jauh dari arah GPS/awal
        const widthDeg = Math.abs(wrap180(Number(angR.pan) - Number(angL.pan)));
        if (widthDeg < 7) continue;

        // Skor: dekat dengan baseTilt, dekat dengan origPan, dan lebar koridor cukup solid
        const tiltPen = Math.abs(rowTilt - baseTilt) * 1.4;
        const panPen = dPan * 0.9;
        const widthBonus = Math.min(widthDeg, 45) * 0.45;
        const score = 100 + widthBonus - tiltPen - panPen;
        if (!best || score > best.score) {
          best = { pan: candPan, tilt: Math.round(rowTilt * 100) / 100, widthDeg: Math.round(widthDeg), score, dPan };
        }
      }
    }

    if (!best) return null;
    // Cek apakah posisi asli sebenarnya sudah di atas jalan (hindari geser tipis yang tidak perlu)
    const origOnRoad = (() => {
      const cx = Math.floor(w * 0.5);
      // estimasi y dari origTilt tidak selalu sama dengan baseTilt; cek sekitar tengah bawah
      let hits = 0, total = 0;
      for (let dy = -3; dy <= 3; dy++) for (let dx = -4; dx <= 4; dx++) {
        const yy = clamp(Math.floor(h * 0.65) + dy, 0, h - 1), xx = clamp(cx + dx, 0, w - 1);
        total++; if (isRoad[yy * w + xx]) hits++;
      }
      return hits / total > 0.65;
    })();

    const finalPan = (!origOnRoad || best.dPan >= 4) ? best.pan : origPan;
    return { pan: finalPan, tilt: best.tilt, widthDeg: best.widthDeg, shifted: Math.abs(wrap180(finalPan - origPan)) >= 2.5 };
  }

  function targetSizeFor(kind, dist, widthDeg) {
    if (kind === 'dg') {
      if (dist == null) return 60;
      const slant = Math.hypot(DEFAULT_DRONE_H, dist);
      return round5(clamp(70 - (slant - 60) * 0.08, 55, 68));
    }
    if (kind === 'air') {
      if (dist == null) return 85;
      return round5(clamp(100 - (dist - 30) * 0.12, 75, 100));
    }
    // land (darat -> darat): gabungkan lebar jalur jalan & jarak GPS
    let sz = 85;
    if (widthDeg != null) {
      if (widthDeg < 20) sz = 70;
      else if (widthDeg < 32) sz = 80;
      else if (widthDeg < 45) sz = 88;
      else sz = 95;
    } else if (dist != null) {
      if (dist <= 8) sz = 95;
      else if (dist <= 18) sz = 85;
      else if (dist <= 35) sz = 75;
      else sz = 70;
    }
    if (dist != null && widthDeg != null) {
      if (dist > 28) sz -= 5;
      else if (dist < 7) sz += 5;
    }
    return round5(clamp(sz, 65, 100));
  }

  function idealTiltFor(kind, dist, srcNode, dstNode) {
    if (kind === 'dg') {
      const h = (srcNode && srcNode.height) || DEFAULT_DRONE_H;
      return dist != null ? -Math.round(clamp(Math.atan2(h, Math.max(dist, 1)) / RAD, 4, 82) * 100) / 100 : -45;
    }
    if (kind === 'air') {
      const hDst = (dstNode && dstNode.height) || DEFAULT_DRONE_H;
      if (srcNode && srcNode.air) {
        const hSrc = srcNode.height || DEFAULT_DRONE_H;
        if (dist != null && srcNode.height && dstNode && dstNode.height) {
          return Math.round(clamp(Math.atan2(hDst - hSrc, Math.max(dist, 1)) / RAD, -35, 35) * 100) / 100;
        }
        return 8;
      }
      return dist != null ? Math.round(clamp(Math.atan2(hDst, Math.max(dist, 1)) / RAD, 10, 55) * 100) / 100 : 18;
    }
    // land -> land: tinggi mata kamera ~1.65 m + offset +5° agar titik pijak tepat di atas permukaan jalan
    if (dist != null && dist >= 2 && dist <= 120) {
      return -Math.round(clamp(Math.atan2(CAM_H, dist) / RAD + 5, 10, 25) * 100) / 100;
    }
    return -16;
  }

  async function run(opt) {
    opt = opt || {};
    const nodes = opt.nodes || {};
    const report = opt.onProgress || (() => {});
    const cancelled = opt.isCancelled || (() => false);
    await E.prepare();

    const all = window.SmartKit.scenes.list();
    const out = { scenes: [], moves: [], stats: { scenes: all.length, items: 0, moved: 0, roadSnapped: 0, resized: 0 } };

    for (let i = 0; i < all.length; i++) {
      if (cancelled()) { out.cancelled = true; break; }
      const sc = all[i];
      report(i, all.length, sc.name || sc.id);
      window.SmartKit.scenes.go(sc.id);
      await sleep(2200);
      if (window.SmartKit.scenes.cur() !== sc.id) await sleep(1400);

      const srcNode = nodes[sc.id] || null;
      const linkMap = new Map(((srcNode && srcNode.links) || []).map((l) => [l.id, l]));
      const P = window.pano;
      const hsIds = P.getPointHotspotIds().filter((id) => !String(id).startsWith('bdg_loc_'));
      const rec = { id: sc.id, name: sc.name || sc.id, count: hsIds.length, moves: [] };

      for (const id of hsIds) {
        if (cancelled()) { out.cancelled = true; break; }
        const h = P.getHotspot(id);
        if (!h || !h.div) continue;
        const lk = linkMap.get(id) || null;
        const dstNode = lk && lk.to ? nodes[lk.to] : null;
        const tag = h.div.querySelector(':scope > .bdg-hs');
        const kind = tag ? (tag.classList.contains('t-air') ? 'air' : (tag.classList.contains('t-dg') ? 'dg' : 'land')) : (dstNode && dstNode.air ? 'air' : (srcNode && srcNode.air ? 'dg' : 'land'));
        const origPan = normPan(Number(h.pan));
        const origTilt = Math.round(Number(h.tilt) * 100) / 100;
        const origSize = lk ? Number(lk.size || 100) : 100;
        const canSize = !!(lk && lk.canSize && lk.baseDist > 0);
        const baseDist = lk ? Number(lk.baseDist || 0) : 0;
        const label = String(h.title || (tag && tag.querySelector('.bl') && tag.querySelector('.bl').textContent) || id).trim();
        const dist = gpsDist(srcNode, dstNode);

        let newPan = origPan;
        let newTilt = idealTiltFor(kind, dist, srcNode, dstNode);
        let widthDeg = null;
        const reasons = [];

        if (kind === 'land') {
          const cap = await captureView(origPan, -16, 72);
          if (cap) {
            const road = detectWalkway(cap, origPan, newTilt);
            if (road) {
              widthDeg = road.widthDeg;
              if (road.shifted) {
                newPan = road.pan;
                reasons.push('Dipaskan ke tengah jalan (' + (wrap180(newPan - origPan) > 0 ? '+' : '') + Math.round(wrap180(newPan - origPan)) + '°)');
                out.stats.roadSnapped++;
              }
              newTilt = road.tilt;
            }
          }
          // Jangan ubah tilt jika perbedaannya kecil (< 2°)
          if (Math.abs(newTilt - origTilt) < 2) newTilt = origTilt;
          else reasons.push('Tilt disesuaikan ke permukaan jalan');
        } else {
          if (Math.abs(newTilt - origTilt) < 2.5) newTilt = origTilt;
          else reasons.push(kind === 'dg' ? 'Tilt disesuaikan dengan tinggi drone' : 'Tilt disesuaikan ke arah drone');
        }

        let newSize = origSize;
        if (canSize) {
          const want = targetSizeFor(kind, dist, widthDeg);
          if (Math.abs(want - origSize) >= 5) {
            newSize = want;
            reasons.push('Ukuran ' + origSize + '% → ' + newSize + '%' + (widthDeg != null ? ' (lebar jalur ~' + widthDeg + '°)' : (dist != null ? ' (jarak ' + Math.round(dist) + ' m)' : '')));
            out.stats.resized++;
          }
        }

        const posChanged = Math.abs(wrap180(newPan - origPan)) >= 0.5 || Math.abs(newTilt - origTilt) >= 0.5;
        const sizeChanged = canSize && newSize !== origSize;
        if (posChanged || sizeChanged) {
          applyLive(id, newPan, newTilt, baseDist, canSize ? newSize : 0);
          const mv = {
            key: 'h:' + id,
            source: 'hotspot',
            scene: sc.id,
            sceneName: sc.name || sc.id,
            id,
            kind,
            label,
            baseDist,
            canSize,
            from: { pan: origPan, tilt: origTilt, size: origSize },
            to: { pan: newPan, tilt: newTilt, size: newSize },
            reason: reasons.length ? reasons : ['Penyesuaian posisi & ukuran'],
          };
          rec.moves.push(mv);
          out.moves.push(mv);
          out.stats.moved++;
        }
      }
      out.stats.items += rec.count;
      out.scenes.push(rec);
    }

    report(all.length, all.length, 'selesai');
    return out;
  }

  async function show(sceneId, moves, mode) {
    E._blockNav();
    try { if (window.pano.stopAutorotate) window.pano.stopAutorotate(); } catch (e) { /* lanjut */ }
    window.SmartKit.scenes.go(sceneId);
    await sleep(2200);
    let focus = null;
    for (const m of moves || []) {
      if (m.scene !== sceneId) continue;
      const p = mode === 'before' ? m.from : m.to;
      applyLive(m.id, p.pan, p.tilt, m.canSize ? m.baseDist : 0, m.canSize ? p.size : 0);
      if (!focus) focus = p;
    }
    if (focus) {
      window.pano.setPan(focus.pan);
      window.pano.setTilt(focus.tilt);
      await frames(4);
    }
    return !!focus;
  }

  window.__HSLAY = { version: 1, run, show };
})();
