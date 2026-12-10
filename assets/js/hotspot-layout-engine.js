/* hotspot-layout-engine.js v2 — mesin Posisi, Ukuran, Arah Tiba (Set as View), Anti-Tabrak, & Judul Hotspot.
 *
 * Dijalankan DI DALAM jendela tur sungguhan (iframe satu-origin, dimuat setelah hotspot-calibration-engine.js).
 * Keunggulan v2:
 *   1. Membaca tile cubemap (tiles/<node>/cf_0..5/l_0/c_0/tile_0.webp) langsung ke offscreen canvas (tanpa tergantung
 *      WebGL preserveDrawingBuffer -> 100% akurat & jauh lebih cepat, tidak perlu menunggu animasi pindah scene saat scan).
 *   2. Peta koridor jalan/paving/pasir 360° penuh: mendeteksi warna referensi lantai di bawah kamera (-55°..-78°),
 *      lalu memaskan hotspot darat ke tengah jalur jalan terdekat (keluar dari tembok/semak/pagar) & mengukur lebar jalur
 *      untuk menentukan ukuran 3D ideal (70–95%).
 *   3. Anti-tabrak otomatis (jarak sudut minimal 12° antar-hotspot di panorama yang sama).
 *   4. Set as View otomatis (hotspot@target = "pan/tilt/fov") + tampilan awal (<view><start>):
 *      FoV lega seperti Pantai Kuta (126° darat / 135° drone), menghadap alur journey ke depan sehingga hotspot lanjutan
 *      langsung tampak di layar tanpa pengunjung harus memutar kamera.
 *   5. Perapian judul otomatis (opsional): hapus angka akhiran tak perlu, perbaiki typo umum, & ganti Unnamed/default.
 *
 * API: window.__HSLAY.run({ nodes, tourBase, options, onProgress, isCancelled })
 *      window.__HSLAY.show(sceneId, moves, 'before'|'after', focusMove)
 */
(function () {
  'use strict';
  if (window.__HSLAY && window.__HSLAY.version >= 2) return;
  const E = window.__HSCAL;
  if (!E) throw new Error('hotspot-layout-engine.js membutuhkan hotspot-calibration-engine.js.');

  const RAD = Math.PI / 180;
  const DEFAULT_DRONE_H = 60;
  const CAM_H = 1.65;
  const MIN_SEP = 12.5;   // derajat jarak minimal antar-hotspot di satu panorama
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const frames = (n) => new Promise((r) => { let k = n; const f = () => { if (--k <= 0) r(); else requestAnimationFrame(f); }; requestAnimationFrame(f); });
  const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
  const wrap180 = (a) => ((((a + 180) % 360) + 360) % 360) - 180;
  const round1 = (v) => Math.round(v * 10) / 10;
  const round2 = (v) => Math.round(v * 100) / 100;
  const round5 = (v) => Math.round(v / 5) * 5;

  function angSep(p1, t1, p2, t2) {
    const a1 = p1 * RAD, b1 = t1 * RAD, a2 = p2 * RAD, b2 = t2 * RAD;
    const dot = (-Math.sin(a1) * Math.cos(b1)) * (-Math.sin(a2) * Math.cos(b2))
      + Math.sin(b1) * Math.sin(b2)
      + (Math.cos(a1) * Math.cos(b1)) * (Math.cos(a2) * Math.cos(b2));
    return Math.acos(clamp(dot, -1, 1)) / RAD;
  }

  function gpsDist(a, b) {
    if (!a || !b || a.lat == null || a.lng == null || b.lat == null || b.lng == null) return null;
    if ((a.lat === 0 && a.lng === 0) || (b.lat === 0 && b.lng === 0)) return null;
    const p1 = a.lat * RAD, p2 = b.lat * RAD, dl = (b.lng - a.lng) * RAD;
    const c = Math.sin((p2 - p1) / 2) ** 2 + Math.cos(p1) * Math.cos(p2) * Math.sin(dl / 2) ** 2;
    return 12742000 * Math.asin(Math.min(1, Math.sqrt(c)));
  }

  /* ---------- 1. Baca langsung tile cubemap Pano2VR ---------- */
  function loadImage(url) {
    return new Promise((resolve) => {
      const img = new Image();
      img.onload = () => resolve(img);
      img.onerror = () => resolve(null);
      img.src = url;
    });
  }

  async function loadFaceData(tourBase, nodeId, cf) {
    const candidates = [
      `${tourBase}tiles/${nodeId}/cf_${cf}/l_0/c_0/tile_0.webp`,
      `${tourBase}tiles/${nodeId}/cf_${cf}/l_0/c_0/tile_0.jpg`,
      `${tourBase}tiles/${nodeId}/cf_${cf}/l_1/c_0/tile_0.webp`,
    ];
    for (const url of candidates) {
      const img = await loadImage(url);
      if (!img || !img.naturalWidth) continue;
      const sz = Math.min(128, img.naturalWidth);
      const c = document.createElement('canvas');
      c.width = sz; c.height = sz;
      const ctx = c.getContext('2d', { willReadFrequently: true });
      ctx.drawImage(img, 0, 0, sz, sz);
      try {
        return { sz, data: ctx.getImageData(0, 0, sz, sz).data };
      } catch (e) { return null; }
    }
    return null;
  }

  async function loadCubemap(tourBase, nodeId) {
    const faces = await Promise.all([0, 1, 2, 3, 4, 5].map((cf) => loadFaceData(tourBase, nodeId, cf)));
    return faces.every(Boolean) ? faces : null;
  }

  function sampleCubemap(faces, panDeg, tiltDeg) {
    const p = panDeg * RAD, t = tiltDeg * RAD;
    const ct = Math.cos(t), st = Math.sin(t);
    const vx = -Math.sin(p) * ct, vy = st, vz = Math.cos(p) * ct;
    const ax = Math.abs(vx), ay = Math.abs(vy), az = Math.abs(vz);
    let cf, u, v;
    if (az >= ax && az >= ay) {
      if (vz > 0) { cf = 0; u = vx / az; v = -vy / az; }
      else        { cf = 2; u = -vx / az; v = -vy / az; }
    } else if (ax >= ay && ax >= az) {
      if (vx > 0) { cf = 1; u = -vz / ax; v = -vy / ax; }
      else        { cf = 3; u = vz / ax; v = -vy / ax; }
    } else {
      if (vy > 0) { cf = 4; u = vx / ay; v = vz / ay; }
      else        { cf = 5; u = vx / ay; v = -vz / ay; }
    }
    const f = faces[cf], sz = f.sz;
    const fx = clamp(Math.floor((u * 0.5 + 0.5) * sz), 0, sz - 1);
    const fy = clamp(Math.floor((v * 0.5 + 0.5) * sz), 0, sz - 1);
    const idx = (fy * sz + fx) * 4;
    const r = f.data[idx], g = f.data[idx + 1], b = f.data[idx + 2];
    const max = Math.max(r, g, b), min = Math.min(r, g, b);
    const sat = max > 0 ? (max - min) / max : 0;
    const lum = 0.299 * r + 0.587 * g + 0.114 * b;
    return { r, g, b, sat, lum };
  }

  /* Analisis 360° penuh permukaan jalan/paving/pasir dari cubemap panorama darat.
   * Mengembalikan { isRoadGrid, corridors: [{ pan, tilt, widthDeg, score }] } atau null. */
  function analyzeGround360(faces) {
    // 1. Referensi warna permukaan di bawah kamera (tilt -54°..-76°, pan 0..360 step 6°)
    const refPx = [];
    for (let t = -54; t >= -76; t -= 4) {
      for (let p = -180; p < 180; p += 6) {
        const px = sampleCubemap(faces, p, t);
        if (px.g - px.r > 10 && px.g - px.b > 8) continue;   // tolak rumput/daun hijau
        if (px.lum < 28 || px.lum > 245 || px.sat > 0.42) continue;
        refPx.push(px);
      }
    }
    if (refPx.length < 25) return null;
    let refR = 0, refG = 0, refB = 0, refSat = 0;
    for (const x of refPx) { refR += x.r; refG += x.g; refB += x.b; refSat += x.sat; }
    refR /= refPx.length; refG /= refPx.length; refB /= refPx.length; refSat /= refPx.length;
    const refLum = 0.299 * refR + 0.587 * refG + 0.114 * refB;
    const refSum = refR + refG + refB + 1;
    const maxSat = Math.max(0.30, refSat + 0.14);

    // 2. Bangun grid 360° (pan -180..+179 step 2° -> 180 kolom; tilt -10..-26 step 2° -> 9 baris)
    const nP = 180, tilts = [-10, -12, -14, -16, -18, -20, -22, -24, -26];
    const grid = tilts.map(() => new Uint8Array(nP));
    const lumRow = tilts.map(() => new Float32Array(nP));

    for (let ti = 0; ti < tilts.length; ti++) {
      const t = tilts[ti];
      for (let pi = 0; pi < nP; pi++) {
        const p = -180 + pi * 2;
        const px = sampleCubemap(faces, p, t);
        lumRow[ti][pi] = px.lum;
        if (px.g - px.r > 9 && px.g - px.b > 7) continue;
        if (px.sat > maxSat || px.lum < 22 || px.lum > 244) continue;
        const pSum = px.r + px.g + px.b + 1;
        const cDist = Math.abs(px.r / pSum - refR / refSum) + Math.abs(px.g / pSum - refG / refSum) + Math.abs(px.b / pSum - refB / refSum);
        const lDist = Math.abs(px.lum - refLum);
        const rgbDist = Math.hypot(px.r - refR, px.g - refG, px.b - refB);
        if (cDist <= 0.088 && lDist <= 82 && rgbDist <= 118) grid[ti][pi] = 1;
      }
      // Tolak tepi tajam horizontal (tembok/tiang/pagar bertekstur kuat)
      for (let pi = 0; pi < nP; pi++) {
        if (!grid[ti][pi]) continue;
        const l = lumRow[ti][(pi - 1 + nP) % nP], r = lumRow[ti][(pi + 1) % nP];
        if (Math.abs(r - l) > 46) grid[ti][pi] = 0;
      }
    }

    // 3. Ekstrak semua koridor jalan pada setiap baris tilt (sirkular 360°)
    const corridors = [];
    for (let ti = 1; ti < tilts.length - 1; ti++) {
      // Voting 3 baris bertetangga agar tahan nat paving
      const hit = new Uint8Array(nP);
      for (let pi = 0; pi < nP; pi++) {
        hit[pi] = (grid[ti - 1][pi] + grid[ti][pi] + grid[ti + 1][pi]) >= 2 ? 1 : 0;
      }
      // Cari titik awal non-hit untuk menghindari pemotongan di batas ±180°
      let startIdx = hit.indexOf(0);
      if (startIdx < 0) {
        corridors.push({ pan: 0, tilt: tilts[ti], widthDeg: 360, full: true });
        continue;
      }
      let runStart = -1, gap = 0;
      for (let step = 0; step <= nP; step++) {
        const pi = (startIdx + step) % nP;
        const on = step < nP && hit[pi] === 1;
        if (on) {
          if (runStart < 0) runStart = step;
          gap = 0;
        } else if (runStart >= 0) {
          gap++;
          if (gap > 2 || step === nP) {
            const runEnd = step - gap;
            const len = runEnd - runStart + 1;
            const widthDeg = len * 2;
            if (widthDeg >= 8) {
              const midStep = (runStart + runEnd) / 2;
              const midPan = wrap180(-180 + ((startIdx + midStep) % nP) * 2);
              corridors.push({ pan: round1(midPan), tilt: tilts[ti], widthDeg });
            }
            runStart = -1; gap = 0;
          }
        }
      }
    }

    const isRoadAt = (pan, tilt) => {
      const pi = ((Math.round((wrap180(pan) + 180) / 2) % nP) + nP) % nP;
      let bestTi = 0, bestDt = 99;
      for (let ti = 0; ti < tilts.length; ti++) {
        const dt = Math.abs(tilts[ti] - tilt);
        if (dt < bestDt) { bestDt = dt; bestTi = ti; }
      }
      let hits = 0, tot = 0;
      for (let dt = -1; dt <= 1; dt++) for (let dp = -1; dp <= 1; dp++) {
        const ti = clamp(bestTi + dt, 0, tilts.length - 1);
        const idx = (pi + dp + nP) % nP;
        tot++; if (grid[ti][idx]) hits++;
      }
      return hits / tot;
    };

    return { corridors, isRoadAt };
  }

  function snapToRoad(ground, origPan, origTilt, baseTilt) {
    if (!ground || !ground.corridors.length) return null;
    const origScore = ground.isRoadAt(origPan, clamp(origTilt, -24, -10));
    const maxShift = origScore < 0.45 ? 58 : 30;   // bila titik lama di tembok/semak, cari jalan lebih lebar (±58°)
    let best = null;
    for (const c of ground.corridors) {
      if (c.full) {
        const score = 120 - Math.abs(c.tilt - baseTilt) * 1.5;
        if (!best || score > best.score) best = { pan: origPan, tilt: c.tilt, widthDeg: 60, score, dPan: 0 };
        continue;
      }
      const dPan = Math.abs(wrap180(c.pan - origPan));
      if (dPan > maxShift) continue;
      // Untuk jalur sangat lebar (plaza/pantai > 50°), jaga arah pan tetap dekat origPan selama masih di dalam koridor
      let candPan = c.pan;
      if (c.widthDeg > 48 && dPan < c.widthDeg * 0.42) {
        candPan = origScore >= 0.6 ? origPan : wrap180(origPan + wrap180(c.pan - origPan) * 0.45);
      }
      const actualDPan = Math.abs(wrap180(candPan - origPan));
      const score = 100 + Math.min(c.widthDeg, 45) * 0.5 - actualDPan * 0.85 - Math.abs(c.tilt - baseTilt) * 1.5;
      if (!best || score > best.score) {
        best = { pan: round1(candPan), tilt: c.tilt, widthDeg: Math.min(c.widthDeg, 90), score, dPan: actualDPan };
      }
    }
    if (!best) return null;
    const shifted = origScore < 0.55 ? best.dPan >= 2.5 : best.dPan >= 5.0;
    return { pan: shifted ? best.pan : origPan, tilt: best.tilt, widthDeg: best.widthDeg, shifted, wasOffRoad: origScore < 0.45 };
  }

  /* ---------- 2. Ukuran 3D, Tilt Geometri, & Anti-Tabrak ---------- */
  function targetSizeFor(kind, dist, widthDeg) {
    if (kind === 'dg') {
      if (dist == null) return 60;
      const slant = Math.hypot(DEFAULT_DRONE_H, dist);
      return round5(clamp(68 - (slant - 60) * 0.08, 55, 65));
    }
    if (kind === 'air') {
      if (dist == null) return 85;
      return round5(clamp(98 - (dist - 30) * 0.12, 78, 95));
    }
    let sz = 85;
    if (widthDeg != null) {
      if (widthDeg < 18) sz = 75;
      else if (widthDeg < 30) sz = 80;
      else if (widthDeg < 45) sz = 85;
      else sz = 90;
    } else if (dist != null) {
      if (dist <= 8) sz = 90;
      else if (dist <= 18) sz = 85;
      else if (dist <= 35) sz = 80;
      else sz = 75;
    }
    if (dist != null && widthDeg != null) {
      if (dist > 30) sz -= 5;
      else if (dist < 7) sz += 5;
    }
    return round5(clamp(sz, 70, 95));
  }

  function idealTiltFor(kind, dist, srcNode, dstNode) {
    if (kind === 'dg') {
      const h = (srcNode && srcNode.height) || DEFAULT_DRONE_H;
      return dist != null ? -round1(clamp(Math.atan2(h, Math.max(dist, 1)) / RAD, 6, 75)) : -40;
    }
    if (kind === 'air') {
      const hDst = (dstNode && dstNode.height) || DEFAULT_DRONE_H;
      if (srcNode && srcNode.air) {
        if (dist != null && srcNode.height && dstNode && dstNode.height) {
          return round1(clamp(Math.atan2(hDst - srcNode.height, Math.max(dist, 1)) / RAD, -20, 20));
        }
        return 6;
      }
      return dist != null ? round1(clamp(Math.atan2(hDst, Math.max(dist, 1)) / RAD, 14, 34)) : 22;
    }
    if (dist != null && dist >= 2 && dist <= 120) {
      return -round1(clamp(Math.atan2(CAM_H, dist) / RAD + 5, 12, 22));
    }
    return -16;
  }

  /* Pisahkan pasangan hotspot yang jarak sudutnya < MIN_SEP (12.5°) pada satu panorama */
  function decluster(items) {
    let fixed = 0;
    for (let pass = 0; pass < 8; pass++) {
      let movedAny = false;
      for (let i = 0; i < items.length; i++) {
        for (let j = i + 1; j < items.length; j++) {
          const a = items[i], b = items[j];
          const sep = angSep(a.to.pan, a.to.tilt, b.to.pan, b.to.tilt);
          if (sep >= MIN_SEP) continue;
          const dp = wrap180(b.to.pan - a.to.pan);
          const dt = b.to.tilt - a.to.tilt;
          const need = (MIN_SEP - sep) * 0.58 + 1.0;
          const dirP = Math.abs(dp) >= 0.5 ? Math.sign(dp) : (i % 2 === 0 ? 1 : -1);
          const pushP = need * 0.85;
          const pushT = need * 0.45;
          const tiltLim = (k) => k === 'land' ? [-26, -9] : (k === 'dg' ? [-75, -5] : [-20, 38]);
          const [aLo, aHi] = tiltLim(a.kind), [bLo, bHi] = tiltLim(b.kind);
          a.to.pan = round1(wrap180(a.to.pan - dirP * pushP));
          b.to.pan = round1(wrap180(b.to.pan + dirP * pushP));
          if (Math.abs(dt) < 6) {
            a.to.tilt = round1(clamp(a.to.tilt - pushT, aLo, aHi));
            b.to.tilt = round1(clamp(b.to.tilt + pushT, bLo, bHi));
          }
          if (!a.reason.includes('Dipisahkan agar tidak bertumpuk')) a.reason.push('Dipisahkan agar tidak bertumpuk');
          if (!b.reason.includes('Dipisahkan agar tidak bertumpuk')) b.reason.push('Dipisahkan agar tidak bertumpuk');
          movedAny = true; fixed++;
        }
      }
      if (!movedAny) break;
    }
    return fixed;
  }

  /* ---------- 3. Perapian Judul Hotspot (typo, angka, Unnamed) ---------- */
  const TYPO_FIXES = [
    [/\bPhala\b/gi, 'Pala'],
    [/\bInfomasi\b/gi, 'Informasi'],
    [/\bRizhophora\b/gi, 'Rhizophora'],
    [/\bKoriagung\b/gi, 'Kori Agung'],
    [/\bWantilantajen\b/gi, 'Wantilan Tajen'],
    [/\bPer\s+Tengah\s+An\b/gi, 'Pertengahan'],
    [/\bGet\s+Ball\s+Field\b/gi, 'Lapangan Gateball'],
    [/\bJatahyu\b/gi, 'Jatayu'],
    [/\bTrek\s+Ing\b/gi, 'Trekking'],
  ];

  function cleanHotspotTitle(raw, dstNode) {
    let s = String(raw || '').trim().replace(/\s+/g, ' ');
    const isJunk = !s || /^(unnamed|default|point\s*\d+|node\s*\d+|titik\s*\d*|hotspot)$/i.test(s);
    if (isJunk && dstNode && dstNode.title && !/^(unnamed|default|node\s*\d+)$/i.test(dstNode.title.trim())) {
      s = dstNode.title.trim();
    }
    if (!s) return raw;
    for (const [rx, rep] of TYPO_FIXES) s = s.replace(rx, rep);
    // Hapus angka akhiran (kecuali nomor lantai seperti "Lantai 1/2/3")
    if (!/\bLantai\s+\d+$/i.test(s)) {
      s = s.replace(/\s+\d+$/, '').trim();
    }
    // Ubah awalan "Drone ..." -> "Panorama Udara ..." agar lebih rapi
    s = s.replace(/^Drone\s+/i, 'Panorama Udara ').trim();
    return s || raw;
  }

  /* ---------- 4. Set as View (Arah Tiba & Start View FoV Lega) ---------- */
  function pickBestPan(items, halfWin, preferPan) {
    if (!items.length) return 0;
    if (items.length === 1) return round1(wrap180(items[0].pan));
    let bestPan = items[0].pan, bestScore = -1e9;
    for (let deg = -180; deg < 180; deg += 2) {
      let score = 0;
      const kinds = new Set();
      for (const it of items) {
        const d = Math.abs(wrap180(it.pan - deg));
        if (d <= halfWin) {
          score += it.w * (2.0 - 0.35 * (d / halfWin));
          kinds.add(it.kind);
        }
      }
      if (kinds.size >= 2) score += 0.35;
      if (preferPan != null) score += 0.45 * Math.cos(wrap180(deg - preferPan) * RAD);
      if (score > bestScore) { bestScore = score; bestPan = deg; }
    }
    let sS = 0, cS = 0, wS = 0;
    for (const it of items) {
      if (Math.abs(wrap180(it.pan - bestPan)) <= halfWin) {
        sS += it.w * Math.sin(it.pan * RAD);
        cS += it.w * Math.cos(it.pan * RAD);
        wS += it.w;
      }
    }
    if (wS > 0 && Math.hypot(sS, cS) > 0.01) {
      const meanPan = wrap180(Math.atan2(sS, cS) / RAD);
      const ok = items.every((it) => Math.abs(wrap180(it.pan - bestPan)) > halfWin || Math.abs(wrap180(it.pan - meanPan)) <= halfWin + 2);
      if (ok) bestPan = meanPan;
    }
    return round1(wrap180(bestPan));
  }

  function computeArrivalView(dstAir, dstHotspots, srcId) {
    const fov = dstAir ? 135.0 : 126.0;
    if (!dstHotspots.length) return { pan: 0.0, tilt: dstAir ? -12.0 : -2.0, fov };

    let back = null;
    const fwdLand = [], fwdAir = [];
    for (const h of dstHotspots) {
      if (srcId != null && h.to === srcId) { back = h; continue; }
      if (h.kind === 'land') fwdLand.push(h);
      else if (h.kind === 'air') fwdAir.push(h);
    }

    if (dstAir) {
      const weighted = dstHotspots.map((h) => ({
        pan: h.pan, tilt: h.tilt, kind: h.kind,
        w: (srcId != null && h.to === srcId) ? 0.9 : (h.kind === 'dg' ? 1.35 : 1.15),
      }));
      const prefer = back ? wrap180(back.pan + 180) : null;
      const pan = pickBestPan(weighted, 44, prefer);
      let visT = dstHotspots.filter((h) => Math.abs(wrap180(h.pan - pan)) <= 48).map((h) => h.tilt);
      if (!visT.length) visT = dstHotspots.map((h) => h.tilt);
      visT.sort((a, b) => a - b);
      const medT = visT[Math.floor(visT.length / 2)], maxT = Math.max(...visT);
      let tilt = clamp(medT * 0.45, -18, -8);
      if (maxT - tilt < -34) tilt = clamp(maxT + 30, -40, -8);
      return { pan, tilt: round1(tilt), fov };
    }

    const preferFwd = back ? wrap180(back.pan + 180) : null;
    if (fwdLand.length) {
      const weighted = [
        ...fwdLand.map((h) => ({ pan: h.pan, tilt: h.tilt, kind: 'land', w: 1.5 })),
        ...fwdAir.map((h) => ({ pan: h.pan, tilt: h.tilt, kind: 'air', w: 0.45 })),
      ];
      let pan = pickBestPan(weighted, 36, preferFwd);
      let closest = fwdLand[0], minD = 180;
      for (const h of fwdLand) {
        const d = Math.abs(wrap180(h.pan - pan));
        if (d < minD) { minD = d; closest = h; }
      }
      if (minD > 38) pan = round1(wrap180(closest.pan));
      const visT = fwdLand.filter((h) => Math.abs(wrap180(h.pan - pan)) <= 42).map((h) => h.tilt);
      const avgT = visT.length ? visT.reduce((a, b) => a + b, 0) / visT.length : -16;
      const maxT = visT.length ? Math.max(...visT) : -16;
      let tilt = avgT < -21 ? -4.5 : -2.0;
      if (maxT - tilt < -28) tilt = clamp(maxT + 26, -35, -2);
      return { pan, tilt: round1(tilt), fov };
    }

    if (fwdAir.length && back) {
      if (Math.abs(wrap180(fwdAir[0].pan - back.pan)) <= 74) {
        return { pan: round1(wrap180(back.pan + wrap180(fwdAir[0].pan - back.pan) * 0.5)), tilt: 0.0, fov };
      }
      return { pan: round1(wrap180(back.pan + clamp(wrap180(0 - back.pan), -30, 30))), tilt: -2.0, fov };
    }

    if (back) {
      return { pan: round1(wrap180(back.pan + clamp(wrap180(0 - back.pan), -32, 32))), tilt: -2.0, fov };
    }

    const weighted = dstHotspots.map((h) => ({ pan: h.pan, tilt: h.tilt, kind: h.kind, w: 1.0 }));
    return { pan: pickBestPan(weighted, 36, null), tilt: 0.0, fov };
  }

  /* ---------- 5. Pratinjau live di iframe tur ---------- */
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

  function applyLive(id, pan, tilt, baseDist, sizePct) {
    const P = window.pano;
    if (baseDist && sizePct) {
      try {
        const h = internalHotspot(id);
        if (h && h.j.ggUse3d) {
          // UI Badung (shell.html › sync3d) menggambar semua hotspot dengan dasar FOV 12 (window.BDG_HS3D.dist), bukan jarak export, jadi pratinjau ikut dasar itu
          const base = (window.BDG_HS3D && Number(window.BDG_HS3D.dist)) || baseDist;
          const d = Math.round((base * 100 / sizePct) * 1000) / 1000;
          h.j.gg3dDistance = d; h.distance3D = d;
        }
      } catch (e) { /* lanjut */ }
    }
    try { P.updateHotspot(id, pan, tilt); } catch (e) { /* lanjut */ }
  }

  /* ---------- 6. Jalankan Analisis Lengkap 1 Lokasi ---------- */
  async function run(opt) {
    opt = opt || {};
    const nodes = opt.nodes || {};
    const tourBase = opt.tourBase || '';
    const cfg = { pos: true, size: true, views: true, titles: true, ...(opt.options || {}) };
    const report = opt.onProgress || (() => {});
    const cancelled = opt.isCancelled || (() => false);
    await E.prepare();

    const sceneList = window.SmartKit.scenes.list();
    const sceneNameMap = new Map(sceneList.map((s) => [s.id, s.name || s.id]));
    const nodeIds = Object.keys(nodes).length ? Object.keys(nodes) : sceneList.map((s) => s.id);
    const out = {
      scenes: [], moves: [], startViews: [],
      stats: { scenes: nodeIds.length, items: 0, moved: 0, roadSnapped: 0, resized: 0, viewsFixed: 0, titlesFixed: 0, declustered: 0 },
    };

    // Tahap 1: Analisis posisi, ukuran 3D, anti-tabrak, & judul per panorama (langsung dari cubemap tile — cepat & bebas frame hitam!)
    const plannedByNode = new Map();   // nodeId -> [{ id, to, kind, pan, tilt, ... }]
    const allHotspotItems = [];

    for (let i = 0; i < nodeIds.length; i++) {
      if (cancelled()) { out.cancelled = true; break; }
      const nid = nodeIds[i];
      const srcNode = nodes[nid];
      if (!srcNode) continue;
      const scName = srcNode.title || sceneNameMap.get(nid) || nid;
      report(i, nodeIds.length, scName);

      // Muat cubemap hanya untuk panorama darat yang punya hotspot darat (bila opsi pos/size aktif)
      const links = (srcNode.links || []).filter((l) => !/video|box_ui_location/i.test(l.skin || ''));
      const hasLandLink = !srcNode.air && links.some((l) => {
        const dst = nodes[l.to];
        return l.skin !== 'drone_icon_project' && !(dst && dst.air);
      });
      let ground = null;
      if ((cfg.pos || cfg.size) && hasLandLink && tourBase) {
        const faces = await loadCubemap(tourBase, nid);
        if (faces) ground = analyzeGround360(faces);
      }

      const sceneItems = [];
      for (const lk of links) {
        const dstNode = nodes[lk.to] || null;
        const isAirDst = lk.skin === 'drone_icon_project' || !!(dstNode && dstNode.air);
        const kind = isAirDst ? 'air' : (srcNode.air ? 'dg' : 'land');
        const origPan = round2(wrap180(Number(lk.pan || 0)));
        const origTilt = round2(Number(lk.tilt || 0));
        const origSize = Number(lk.size || 100);
        const canSize = !!(lk.canSize && lk.baseDist > 0);
        const baseDist = Number(lk.baseDist || 0);
        const origTarget = String(lk.target || '').trim();
        const origTitle = String(lk.title || '').trim();
        const dist = gpsDist(srcNode, dstNode);

        let newPan = origPan;
        let newTilt = origTilt;
        let newSize = origSize;
        let newTitle = origTitle;
        let widthDeg = null;
        const reasons = [];

        if (cfg.pos) {
          const baseTilt = idealTiltFor(kind, dist, srcNode, dstNode);
          if (kind === 'land') {
            const road = snapToRoad(ground, origPan, origTilt, baseTilt);
            if (road) {
              widthDeg = road.widthDeg;
              if (road.shifted) {
                newPan = road.pan;
                const dp = Math.round(wrap180(newPan - origPan));
                reasons.push((road.wasOffRoad ? 'Dipindahkan ke tengah jalan' : 'Dirapikan ke jalur jalan') + ` (${dp > 0 ? '+' : ''}${dp}°)`);
                out.stats.roadSnapped++;
              }
              newTilt = Math.abs(road.tilt - origTilt) >= 2 ? road.tilt : origTilt;
              if (newTilt !== origTilt) reasons.push('Tilt disesuaikan ke permukaan jalan');
            } else if (Math.abs(baseTilt - origTilt) >= 2.5) {
              newTilt = baseTilt;
              reasons.push('Tilt disesuaikan ke jalur darat');
            }
          } else {
            if (Math.abs(baseTilt - origTilt) >= 3) {
              newTilt = baseTilt;
              reasons.push(kind === 'dg' ? 'Tilt disesuaikan dengan tinggi drone' : 'Tilt disesuaikan ke langit terbuka');
            }
          }
        }

        if (cfg.size && canSize) {
          const want = targetSizeFor(kind, dist, widthDeg);
          if (Math.abs(want - origSize) >= 5) {
            newSize = want;
            reasons.push(`Ukuran ${origSize}% → ${newSize}%` + (widthDeg != null ? ` (jalur ~${widthDeg}°)` : ''));
            out.stats.resized++;
          }
        }

        if (cfg.titles) {
          const cleaned = cleanHotspotTitle(origTitle, dstNode);
          if (cleaned && cleaned !== origTitle) {
            newTitle = cleaned;
            reasons.push(`Judul "${origTitle}" → "${newTitle}"`);
            out.stats.titlesFixed++;
          }
        }

        sceneItems.push({
          key: 'h:' + lk.id,
          source: 'hotspot',
          scene: nid,
          sceneName: scName,
          id: lk.id,
          targetNode: lk.to,
          kind,
          label: newTitle || origTitle || lk.id,
          baseDist,
          canSize,
          from: { pan: origPan, tilt: origTilt, size: origSize, target: origTarget, title: origTitle },
          to: { pan: newPan, tilt: newTilt, size: newSize, target: origTarget, title: newTitle },
          reason: reasons,
        });
      }

      if (cfg.pos && sceneItems.length > 1) {
        out.stats.declustered += decluster(sceneItems);
      }

      plannedByNode.set(nid, sceneItems);
      allHotspotItems.push(...sceneItems);
      out.stats.items += sceneItems.length;
    }

    // Tahap 2: Hitung Set as View (hotspot@target) & <view><start> FoV lega menggunakan posisi BARU semua node!
    if (!out.cancelled && cfg.views) {
      for (const nid of nodeIds) {
        const nd = nodes[nid];
        if (!nd) continue;
        const dstItems = (plannedByNode.get(nid) || []).map((it) => ({ to: it.targetNode, kind: it.kind, pan: it.to.pan, tilt: it.to.tilt }));
        const sv = computeArrivalView(!!nd.air, dstItems, null);
        const origStart = nd.start || { pan: 0, tilt: 0, fov: 100 };
        const fovDiff = Math.abs(sv.fov - Number(origStart.fov || 100));
        const panDiff = Math.abs(wrap180(sv.pan - Number(origStart.pan || 0)));
        const tiltDiff = Math.abs(sv.tilt - Number(origStart.tilt || 0));
        if (fovDiff >= 4 || panDiff >= 8 || tiltDiff >= 4) {
          out.startViews.push({
            source: 'startview',
            scene: nid,
            sceneName: nd.title || sceneNameMap.get(nid) || nid,
            id: 'start',
            kind: 'view',
            label: 'Tampilan awal panorama',
            from: { pan: Number(origStart.pan || 0), tilt: Number(origStart.tilt || 0), fov: Number(origStart.fov || 100) },
            to: { pan: sv.pan, tilt: sv.tilt, fov: sv.fov },
            reason: [`Tampilan awal FoV ${Math.round(origStart.fov || 100)}° → ${sv.fov}° (langsung tampak hotspot)`],
          });
          out.stats.viewsFixed++;
        }
      }

      for (const item of allHotspotItems) {
        const dstNode = nodes[item.targetNode];
        if (!dstNode) continue;
        const dstItems = (plannedByNode.get(item.targetNode) || []).map((it) => ({ to: it.targetNode, kind: it.kind, pan: it.to.pan, tilt: it.to.tilt }));
        const av = computeArrivalView(!!dstNode.air, dstItems, item.scene);
        const targetStr = `${av.pan.toFixed(1)}/${av.tilt.toFixed(1)}/${av.fov.toFixed(1)}`;
        if (item.from.target !== targetStr) {
          item.to.target = targetStr;
          item.reason.push(`Set as View ${av.pan.toFixed(0)}°/${av.tilt.toFixed(0)}° · FoV ${av.fov.toFixed(0)}°`);
          out.stats.viewsFixed++;
        }
      }
    }

    // Kumpulkan hanya item yang benar-benar berubah
    for (const nid of nodeIds) {
      const scItems = plannedByNode.get(nid) || [];
      const changed = scItems.filter((it) => {
        const posC = Math.abs(wrap180(it.to.pan - it.from.pan)) >= 0.5 || Math.abs(it.to.tilt - it.from.tilt) >= 0.5;
        const szC = it.canSize && it.to.size !== it.from.size;
        const tgC = cfg.views && it.to.target !== it.from.target;
        const ttC = cfg.titles && it.to.title !== it.from.title;
        return posC || szC || tgC || ttC;
      });
      if (changed.length) {
        out.scenes.push({ id: nid, name: (nodes[nid] && nodes[nid].title) || sceneNameMap.get(nid) || nid, count: scItems.length, moves: changed });
        out.moves.push(...changed);
        out.stats.moved += changed.length;
      }
    }

    report(nodeIds.length, nodeIds.length, 'selesai');
    return out;
  }

  async function show(sceneId, moves, mode, focusItem) {
    E._blockNav();
    try { if (window.pano.stopAutorotate) window.pano.stopAutorotate(); } catch (e) { /* lanjut */ }
    window.SmartKit.scenes.go(sceneId);
    await sleep(2000);
    let focus = null;
    for (const m of moves || []) {
      if (m.scene !== sceneId || m.source !== 'hotspot') continue;
      const p = mode === 'before' ? m.from : m.to;
      applyLive(m.id, p.pan, p.tilt, m.canSize ? m.baseDist : 0, m.canSize ? p.size : 0);
      if (focusItem && focusItem.id === m.id) focus = p;
      else if (!focus) focus = p;
    }
    if (focus) {
      window.pano.setPan(focus.pan);
      window.pano.setTilt(focus.tilt);
      if (window.pano.setFov) window.pano.setFov(mode === 'after' ? 126 : 100);
      await frames(4);
    }
    return !!focus;
  }

  window.__HSLAY = { version: 2, run, show };
})();
