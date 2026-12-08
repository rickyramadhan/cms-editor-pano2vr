/* Review Hub (review.php): simpan komentar, filter daftar, kelola link (admin). */
(() => {
  const main = document.querySelector('.rv-main');
  if (!main) return;
  const toastEl = document.getElementById('rvToast');
  let timer;
  const toast = (msg, err) => { toastEl.textContent = msg; toastEl.className = 'rv-toast show' + (err ? ' err' : ''); clearTimeout(timer); timer = setTimeout(() => toastEl.classList.remove('show'), 2600); };
  const post = async body => {
    const r = await fetch('review.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ a: new URLSearchParams(location.search).get('a') || '', ...body }) });
    const j = await r.json().catch(() => ({ success: false, message: 'Respons tidak valid.' }));
    if (!j.success) throw new Error(j.message || 'Gagal.');
    return j;
  };

  const who = document.getElementById('rvWho');
  if (who) { try { who.value = localStorage.getItem('rvWho') || ''; } catch (e) {} who.addEventListener('change', () => { try { localStorage.setItem('rvWho', who.value.trim()); } catch (e) {} }); }

  // --- tanda status pada kartu: hijau + centang = OK, merah = perlu perbaikan ---
  const syncCard = ctl => { const card = ctl.closest('.rv-card'); if (card) card.dataset.st = ctl.dataset.st || ''; document.dispatchEvent(new CustomEvent('rv:status')); };
  document.querySelectorAll('.rv-ctl').forEach(syncCard);

  // --- komentar per item ---
  main.addEventListener('click', async ev => {
    const seg = ev.target.closest('.rv-seg button'), saveBtn = ev.target.closest('.rv-save');
    const ctl = ev.target.closest('.rv-ctl');
    if (!ctl || (!seg && !saveBtn)) return;
    if (seg) { ctl.querySelectorAll('.rv-seg button').forEach(b => b.className = ''); const s = seg.dataset.status; seg.className = 'on ' + (s || 'none'); }
    const name = (who ? who.value : '').trim();
    if (!name) { who && who.focus(); return toast('Isi nama Anda dulu (kolom di atas).', true); }
    const status = (ctl.querySelector('.rv-seg .on') || {}).dataset?.status || '';
    try {
      const j = await post({ action: 'save', k: main.dataset.k || '', project: main.dataset.project, lokasi: main.dataset.lokasi, item: ctl.dataset.item, label: ctl.dataset.label, status, note: ctl.querySelector('textarea').value, by: name });
      ctl.querySelector('.rv-meta').textContent = j.entry ? name + ' · baru saja' : '';
      ctl.dataset.st = status; syncCard(ctl);
      toast('Tersimpan');
    } catch (e) { toast(e.message, true); }
  });

  // --- viewer: "daerah › lokasi", nama item, filter jenis, daftar kartu di kiri (bisa disembunyikan); pindah node tanpa muat ulang ---
  const viewer = document.getElementById('rvViewer');
  if (viewer) {
    const $ = id => document.getElementById(id);
    const body = $('rvVBody'), panel = $('rvVPanel'), vt = $('rvVTitle'), vp = $('rvVPath'), vo = $('rvVOpen'), vl = $('rvVList'), vf = $('rvVFilter');
    const KIND = { darat: 'Darat', drone: 'Drone', v360: 'Video 360', teaser: 'Video teaser' };
    const kindOf = h => /^Video teaser/.test(h) ? 'teaser' : /^Drone/.test(h) ? 'drone' : /^Video 360/.test(h) ? 'v360' : 'darat';
    // item = tiap thumbnail panorama (darat/drone/video 360) + video teaser, urut seperti di halaman
    const items = [...document.querySelectorAll('a.rv-thumb, .rv-card video')].map(el => {
      const card = el.closest('.rv-card'), type = kindOf(el.closest('section')?.querySelector('h2')?.textContent || '');
      if (el.tagName === 'VIDEO') {
        const badge = card.querySelector('.rv-info .badge')?.textContent || '';
        return { type, video: el.getAttribute('src'), full: el.getAttribute('src'), poster: el.getAttribute('poster') || '', name: (card.querySelector('.rv-info b')?.textContent || 'Video teaser') + (badge ? ' (' + badge + ')' : ''), img: el.getAttribute('poster') || '' };
      }
      const view = el.dataset.play || el.dataset.view || el.href;   // video 360: buka pemutar HLS-nya, bukan panorama
      return { type, a: el, view, play: !!el.dataset.play, full: el.href, node: new URL(view, location.href).searchParams.get('n') || '', name: card?.querySelector('.rv-info b')?.textContent || '', img: el.querySelector('img')?.getAttribute('src') || '' };
    });
    let idx = -1, frame = null, filter = 'all';
    const markCards = () => { items.forEach((it, i) => { const st = (it.a || document.querySelector('.rv-card video[src="' + it.video + '"]'))?.closest('.rv-card')?.dataset.st || ''; const c = panel.children[i]; if (c) c.dataset.st = st; }); };
    document.addEventListener('rv:status', markCards);
    const wide = () => matchMedia('(min-width: 760px)').matches;
    const matches = it => filter === 'all' || it.type === filter;
    const visible = () => items.map((it, i) => i).filter(i => matches(items[i]));
    const setPanel = open => { viewer.classList.toggle('list-open', open); vl.setAttribute('aria-expanded', String(open)); try { localStorage.setItem('rvList', open ? '1' : '0'); } catch (e) {} };

    items.forEach((it, i) => {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'rv-vcard'; b.dataset.i = i;
      const im = it.img ? Object.assign(document.createElement('img'), { src: it.img, alt: '', loading: 'lazy' }) : Object.assign(document.createElement('span'), { textContent: it.type === 'teaser' ? '▶' : '' });
      const t = document.createElement('span'); t.className = 'rv-vname'; t.textContent = it.name;
      if (it.type !== 'darat') { const k = document.createElement('em'); k.textContent = KIND[it.type]; t.appendChild(k); }
      b.append(im, t); panel.appendChild(b);
    });
    [['all', 'Semua'], ['darat', 'Darat'], ['drone', 'Drone'], ['v360', 'Video 360'], ['teaser', 'Video teaser']].forEach(([key, label]) => {
      const n = key === 'all' ? items.length : items.filter(it => it.type === key).length;
      const b = document.createElement('button'); b.type = 'button'; b.dataset.f = key; b.disabled = n === 0; b.textContent = label + ' ' + n; b.setAttribute('role', 'tab'); vf.appendChild(b);
    });
    const applyFilter = () => {
      vf.querySelectorAll('button').forEach(b => { const on = b.dataset.f === filter; b.classList.toggle('on', on); b.setAttribute('aria-selected', String(on)); });
      panel.querySelectorAll('.rv-vcard').forEach((c, i) => { c.hidden = !matches(items[i]); });
    };

    const show = i => {
      if (!items.length) return;
      idx = (i + items.length) % items.length;
      const it = items[idx];
      vp.textContent = [main.dataset.region, main.dataset.name].filter(Boolean).join(' › ');
      const vis = visible();
      vt.textContent = it.name + '  ·  ' + (vis.indexOf(idx) + 1) + '/' + vis.length;
      vo.href = it.play ? it.view : it.full; vo.hidden = !!it.video;
      panel.querySelectorAll('.rv-vcard').forEach((c, k) => { c.classList.toggle('on', k === idx); if (k === idx) c.scrollIntoView({ block: 'nearest' }); });
      body.classList.remove('swap'); void body.offsetWidth; body.classList.add('swap');   // animasi pergantian item
      if (viewer.hidden) { let open; try { open = localStorage.getItem('rvList'); } catch (e) {} setPanel(open === null || open === undefined ? wide() : open === '1' && wide()); }
      viewer.hidden = false; document.body.style.overflow = 'hidden'; load(); setTimeout(onShow, 0);
      if (it.video) {   // video teaser: diputar di panggung, bukan di pemutar panorama
        body.textContent = ''; frame = null;
        const v = Object.assign(document.createElement('video'), { src: it.video, poster: it.poster, controls: true, autoplay: true, playsInline: true });
        body.appendChild(v); v.play && v.play().catch(() => {});
        return;
      }
      const w = frame && frame.contentWindow;
      if (!it.play && w && w.pano && w.pano.getCurrentNode && it.node) { try { w.pano.openNext('{' + it.node + '}'); return; } catch (e) {} }   // pemutar siap: pindah node tanpa muat ulang
      if (!frame) {
        body.textContent = '';
        frame = document.createElement('iframe');
        frame.allow = 'fullscreen; autoplay; accelerometer; gyroscope; xr-spatial-tracking'; frame.allowFullscreen = true; frame.title = 'Pratinjau panorama';
        body.appendChild(frame);
      }
      frame.src = it.view;
    };
    const step = d => { const vis = visible(); if (!vis.length) return; const p = vis.indexOf(idx); show(vis[p < 0 ? (d > 0 ? 0 : vis.length - 1) : (p + d + vis.length) % vis.length]); };
    const close = () => { setCom(false); closePop(); body.textContent = ''; frame = null; viewer.hidden = true; document.body.style.overflow = ''; };


    // --- komentar bertitik (seperti komentar Google Slides): klik titik di panorama/video, tulis nama + komentar; hanya penulis yang bisa menghapus ---
    const layer = $('rvVPins'), comBtn = $('rvVCom'), comN = $('rvVComN'), capBtn = $('rvVCap');
    let comments = [], comOn = false, openId = null, draft = null, loaded = false;
    const sec = (() => { let v = ''; try { v = localStorage.getItem('rvSec') || ''; } catch (e) {} if (!/^[a-f0-9]{32}$/.test(v)) { v = [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join(''); try { localStorage.setItem('rvSec', v); } catch (e) {} } return v; })();
    const keyOf = it => it.video ? 'v:' + it.video.split('/').pop().replace(/[^A-Za-z0-9_.@-]/g, '_').slice(0, 100) : (!it.play && it.node ? 'n:' + it.node : '');
    const cur = () => items[idx] || {};
    const here = () => comments.filter(c => c.key === keyOf(cur()));
    const rad = Math.PI / 180;
    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };
    const ago = iso => { const m = Math.round((Date.now() - new Date(iso)) / 60000); return m < 1 ? 'baru saja' : m < 60 ? m + ' mnt lalu' : m < 1440 ? Math.round(m / 60) + ' jam lalu' : new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }); };
    const cpost = (action, extra) => post({ action, k: main.dataset.k || '', project: main.dataset.project, lokasi: main.dataset.lokasi, sec, by: (who ? who.value : '').trim(), ...extra });

    // proyeksi pan/tilt <-> piksel pemutar (Pano2VR: pan CCW positif, pan 0 = +z, kanan = +x; rectilinear = proyeksi 4, selain itu stereografik)
    const cam = () => {
      const w = frame && frame.contentWindow, p = w && w.pano, it = cur();
      if (!p || !p.getPan || !it.node || (p.getCurrentNode && String(p.getCurrentNode()).replace(/[{}]/g, '') !== it.node)) return null;
      const W = layer.clientWidth, H = layer.clientHeight, v = p.getVFov(), rect = p.getProjection() === 4;
      return { p, W, H, pan: p.getPan() * rad, tilt: p.getTilt() * rad, rect, f: rect ? (H / 2) / Math.tan(v * rad / 2) : (H / 4) / Math.tan(v * rad / 4) };
    };
    const toScreen = (c, pan, tilt) => {
      const a = pan * rad, b = tilt * rad, x = -Math.sin(a) * Math.cos(b), y = Math.sin(b), z = Math.cos(a) * Math.cos(b);
      const x1 = x * Math.cos(c.pan) + z * Math.sin(c.pan), z1 = -x * Math.sin(c.pan) + z * Math.cos(c.pan);
      const y2 = y * Math.cos(c.tilt) - z1 * Math.sin(c.tilt), z2 = y * Math.sin(c.tilt) + z1 * Math.cos(c.tilt);
      if (c.rect) return z2 > 0.05 ? [c.W / 2 + c.f * x1 / z2, c.H / 2 - c.f * y2 / z2] : null;
      const al = Math.acos(Math.max(-1, Math.min(1, z2))), s = Math.hypot(x1, y2) || 1, r = 2 * c.f * Math.tan(al / 2);
      return al < 3 ? [c.W / 2 + r * x1 / s, c.H / 2 - r * y2 / s] : null;
    };
    const toPanTilt = (c, sx, sy) => {
      let x1, y2, z2;
      if (c.rect) { x1 = (sx - c.W / 2) / c.f; y2 = -(sy - c.H / 2) / c.f; z2 = 1; }
      else { const dx = sx - c.W / 2, dy = -(sy - c.H / 2), r = Math.hypot(dx, dy), al = 2 * Math.atan(r / (2 * c.f)); x1 = r ? Math.sin(al) * dx / r : 0; y2 = r ? Math.sin(al) * dy / r : 0; z2 = Math.cos(al); }
      const n = Math.hypot(x1, y2, z2); x1 /= n; y2 /= n; z2 /= n;
      const y = y2 * Math.cos(c.tilt) + z2 * Math.sin(c.tilt), z1 = -y2 * Math.sin(c.tilt) + z2 * Math.cos(c.tilt);
      const x = x1 * Math.cos(c.pan) - z1 * Math.sin(c.pan), z = x1 * Math.sin(c.pan) + z1 * Math.cos(c.pan);
      return [Math.atan2(-x, z) / rad, Math.asin(Math.max(-1, Math.min(1, y))) / rad];
    };
    // area video yang benar-benar berisi gambar (object-fit: contain)
    const vidRect = () => { const v = body.querySelector('video'); if (!v) return null; const W = layer.clientWidth, H = layer.clientHeight, r = (v.videoWidth || 16) / (v.videoHeight || 9); let w = W, h = W / r; if (h > H) { h = H; w = H * r; } return { x: (W - w) / 2, y: (H - h) / 2, w, h, v }; };
    const place = c => {   // titik layar sebuah komentar (atau null bila di luar pandangan)
      if (c.pan !== undefined) { const k = cam(); return k && toScreen(k, c.pan, c.tilt); }
      const r = vidRect(); return r && [r.x + c.x * r.w, r.y + c.y * r.h];
    };

    const pop = el('div', 'rv-cpop'); pop.hidden = true; layer.appendChild(pop);
    const nameField = () => { const i = el('input', 'rv-cname'); i.placeholder = 'Nama Anda'; i.maxLength = 60; i.value = who ? who.value : ''; i.addEventListener('input', () => { if (who) { who.value = i.value; try { localStorage.setItem('rvWho', i.value.trim()); } catch (e) {} } }); return i; };
    const closePop = () => { pop.hidden = true; pop.textContent = ''; openId = null; draft = null; render(); };
    const xBtn = () => { const x = el('button', 'rv-cx', '✕'); x.type = 'button'; x.setAttribute('aria-label', 'Tutup'); x.addEventListener('click', closePop); return x; };
    const msgBox = (m, onDel) => { const d = el('div', 'rv-cmsg'), h = el('div', 'rv-chead'); h.append(el('b', '', m.by), el('small', '', ago(m.at))); if (m.mine) { const x = el('button', 'rv-cdel', 'Hapus'); x.type = 'button'; x.addEventListener('click', onDel); h.append(x); } d.append(h, el('p', '', m.text)); return d; };
    const form = (ph, label, onSend) => {
      const f = el('div', 'rv-cform'), n = nameField(), t = el('textarea'); t.rows = 2; t.maxLength = 1000; t.placeholder = ph;
      const row = el('div', 'rv-crow'), ok = el('button', 'rv-csend', label), no = el('button', 'rv-ccancel', 'Batal'); ok.type = no.type = 'button';
      no.addEventListener('click', closePop);
      ok.addEventListener('click', async () => { if (!n.value.trim()) { toast('Isi nama Anda dulu.', true); return n.focus(); } if (!t.value.trim()) return t.focus(); ok.disabled = true; try { await onSend(t.value.trim()); } catch (e) { toast(e.message, true); ok.disabled = false; } });
      row.append(no, ok); f.append(n, t, row); setTimeout(() => (n.value.trim() ? t : n).focus(), 30); return f;
    };
    const refreshCount = () => { const n = here().length; comN.textContent = n || ''; panel.querySelectorAll('.rv-vcard').forEach((c, i) => { const k = keyOf(items[i]), m = k ? comments.filter(x => x.key === k).length : 0; c.dataset.c = m || ''; }); };
    const openThread = c => {
      pop.textContent = ''; pop.hidden = false; openId = c.id; draft = null;
      const del = async id => { if (!confirm('Hapus komentar ini?')) return; try { await cpost('c-del', { id }); comments = comments.map(k => ({ ...k, replies: (k.replies || []).filter(r => r.id !== id) })).filter(k => k.id !== id); closePop(); refreshCount(); } catch (e) { toast(e.message, true); } };
      pop.append(xBtn(), msgBox(c, () => del(c.id)));
      (c.replies || []).forEach(r => pop.append(msgBox(r, () => del(r.id))));
      pop.append(form('Balas…', 'Balas', async text => { const j = await cpost('c-reply', { id: c.id, text }); (c.replies = c.replies || []).push(j.reply); openThread(c); }));
      if (c.t !== undefined && c.x !== undefined) { const r = vidRect(); if (r) r.v.currentTime = c.t; }
      sig = ''; render();
    };
    const openDraft = pt => {
      draft = pt; openId = null; pop.textContent = ''; pop.hidden = false;
      pop.append(xBtn(), el('div', 'rv-chint', 'Komentar baru'), form('Tulis komentar…', 'Kirim', async text => {
        const j = await cpost('c-add', { key: keyOf(cur()), text, ...(pt.pan !== undefined ? { pan: pt.pan, tilt: pt.tilt } : { x: pt.x, y: pt.y, t: pt.t }) });
        comments.push(j.comment); draft = null; refreshCount(); openThread(j.comment);
      }));
      sig = ''; render();
    };

    // gambar ulang titik tiap frame (panorama bergerak terus); DOM hanya disentuh bila posisi berubah
    let sig = '';
    const render = () => {
      const list = here(), pts = list.map(c => ({ c, p: place(c) }));
      if (draft) pts.push({ c: null, p: place(draft) });
      const s = JSON.stringify([pts.map(o => o.p && o.p.map(Math.round)), openId, !!draft, list.length, layer.clientWidth, pop.hidden]);
      if (s === sig) return; sig = s;
      layer.querySelectorAll('.rv-pin').forEach(e => e.remove());
      pts.forEach((o, i) => {
        if (!o.p) return;
        const b = el('button', 'rv-pin' + (o.c ? '' : ' draft') + (o.c && o.c.id === openId ? ' on' : ''), o.c ? String(i + 1) : '+');
        b.type = 'button'; b.style.left = o.p[0] + 'px'; b.style.top = o.p[1] + 'px';
        if (o.c) { b.title = o.c.by + ': ' + o.c.text.slice(0, 60); b.addEventListener('click', ev => { ev.stopPropagation(); openThread(o.c); }); }
        layer.insertBefore(b, pop);
      });
      const act = pts.find(o => o.c ? o.c.id === openId : !!draft);
      if (!pop.hidden && act && act.p) { const pw = pop.offsetWidth, ph = pop.offsetHeight, W = layer.clientWidth, H = layer.clientHeight; pop.style.left = Math.max(8, Math.min(W - pw - 8, act.p[0] + 18 + pw > W - 8 ? act.p[0] - 18 - pw : act.p[0] + 18)) + 'px'; pop.style.top = Math.max(8, Math.min(H - ph - 8, act.p[1] - 18)) + 'px'; }
    };
    const loop = () => { if (!viewer.hidden) render(); requestAnimationFrame(loop); };

    const setCom = on => {
      comOn = on && !!keyOf(cur()); comBtn.setAttribute('aria-pressed', String(comOn)); viewer.classList.toggle('com', comOn);
      if (comOn) { const v = body.querySelector('video'); v && v.pause(); toast('Klik di panorama untuk menaruh komentar. Geser untuk memutar.'); } else if (draft) closePop();
    };
    comBtn.addEventListener('click', () => setCom(!comOn));
    // di mode komentar, lapisan menangkap gestur: geser = putar panorama, klik = taruh titik
    let g = null;
    layer.addEventListener('pointerdown', e => { if (!comOn || e.target !== layer) return; const k = cam(); g = { x: e.clientX, y: e.clientY, k, pan: k ? k.p.getPan() : 0, tilt: k ? k.p.getTilt() : 0, moved: false }; layer.setPointerCapture(e.pointerId); });
    layer.addEventListener('pointermove', e => {
      if (!g) return; const dx = e.clientX - g.x, dy = e.clientY - g.y;
      if (Math.hypot(dx, dy) > 5) g.moved = true;
      if (g.moved && g.k) { const dpp = g.k.p.getVFov() / g.k.H; g.k.p.setPanTilt(g.pan + dx * dpp, Math.max(-89, Math.min(89, g.tilt + dy * dpp))); }
    });
    layer.addEventListener('pointerup', e => {
      if (!g) return; const o = g; g = null; if (o.moved) return;
      const r = layer.getBoundingClientRect(), sx = e.clientX - r.left, sy = e.clientY - r.top;
      if (!pop.hidden) { closePop(); return; }
      if (cur().video) { const v = vidRect(); if (!v || sx < v.x || sy < v.y || sx > v.x + v.w || sy > v.y + v.h) return; openDraft({ x: (sx - v.x) / v.w, y: (sy - v.y) / v.h, t: v.v.currentTime || 0 }); return; }
      const k = cam(); if (!k) return toast('Panorama belum siap.', true);
      const [pan, tilt] = toPanTilt(k, sx, sy); openDraft({ pan: Math.round(pan * 100) / 100, tilt: Math.round(tilt * 100) / 100 });
    });
    layer.addEventListener('wheel', e => { if (!comOn) return; const k = cam(); if (!k) return; e.preventDefault(); k.p.setFov(Math.max(30, Math.min(120, k.p.getFov() * (e.deltaY > 0 ? 1.08 : 0.92)))); }, { passive: false });
    // --- capture 1 klik: salin nilai Pan (Yaw) / Tilt / FoV + unduh PNG panorama beserta bar info nilai ---
    if (capBtn) {
      const stampAndDownload = (src, sx, sy, sw, sh, info) => {
        const barH = 54, w = Math.max(1, Math.round(sw)), h = Math.max(1, Math.round(sh));
        const cv = document.createElement('canvas'); cv.width = w; cv.height = h + barH;
        const ctx = cv.getContext('2d');
        ctx.drawImage(src, sx, sy, sw, sh, 0, 0, w, h);
        ctx.fillStyle = '#0f172a'; ctx.fillRect(0, h, w, barH);
        ctx.fillStyle = '#f8fafc'; ctx.font = '600 15px system-ui, -apple-system, sans-serif';
        ctx.fillText(`${info.loc} · ${info.scene} (${info.node})`, 14, h + 22);
        ctx.fillStyle = '#93c5fd'; ctx.font = '500 13px ui-monospace, Consolas, monospace';
        ctx.fillText(`Pan (Yaw): ${info.pan}°  |  Tilt: ${info.tilt}°  |  FoV: ${info.fov}°  |  Proj: ${info.proj}`, 14, h + 43);
        const url = cv.toDataURL('image/png');
        const a = document.createElement('a');
        a.href = url; a.download = `${info.slug}_${info.node}_pan${info.pan}_tilt${info.tilt}_fov${info.fov}.png`;
        document.body.appendChild(a); a.click(); a.remove();
      };
      const captureTabFallback = async info => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) throw new Error('Browser tidak mendukung tangkap layar.');
        const stream = await navigator.mediaDevices.getDisplayMedia({ video: { preferCurrentTab: true }, audio: false });
        try {
          const v = document.createElement('video'); v.srcObject = stream; v.muted = true;
          await new Promise(r => { v.onloadedmetadata = r; }); await v.play();
          await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));
          const rect = body.getBoundingClientRect();
          const scaleX = v.videoWidth / window.innerWidth, scaleY = v.videoHeight / window.innerHeight;
          stampAndDownload(v, rect.left * scaleX, rect.top * scaleY, rect.width * scaleX, rect.height * scaleY, info);
        } finally { stream.getTracks().forEach(t => t.stop()); }
      };
      capBtn.addEventListener('click', async () => {
        const w = frame && frame.contentWindow, p = w && w.pano, it = cur();
        if (!p || !p.getPan || !it.node) return toast('Panorama belum siap.', true);
        const fmt = n => Number(n || 0).toFixed(2);
        const info = {
          slug: main.dataset.lokasi || 'lokasi',
          loc: main.dataset.name || main.dataset.lokasi || '',
          scene: it.name || it.node,
          node: (p.getCurrentNode ? String(p.getCurrentNode()).replace(/[{}]/g, '') : '') || it.node,
          pan: fmt(p.getPan()),
          tilt: fmt(p.getTilt()),
          fov: fmt(p.getFov ? p.getFov() : 100),
          proj: p.getProjection ? p.getProjection() : 4,
        };
        const clip = [
          `Lokasi: ${info.loc} (${info.slug})`,
          `Panorama: ${info.scene} (${info.node})`,
          `Pan (Yaw): ${info.pan} | Tilt: ${info.tilt} | FoV: ${info.fov} | Projection: ${info.proj}`,
          `<start pan="${info.pan}" tilt="${info.tilt}" fov="${info.fov}" projection="${info.proj}"/>`,
        ].join('\n');
        let copied = false;
        try { if (navigator.clipboard) { await navigator.clipboard.writeText(clip); copied = true; } } catch (e) {}
        capBtn.disabled = true;
        try {
          const cvs = w.document && [...w.document.querySelectorAll('canvas')].sort((a, b) => (b.width * b.height) - (a.width * a.height))[0];
          if (!cvs || !cvs.width) throw new Error('no-canvas');
          try {
            stampAndDownload(cvs, 0, 0, cvs.width, cvs.height, info);
          } catch (secErr) {
            await captureTabFallback(info);   // cadangan bila tile lintas domain tanpa CORS
          }
          toast(`Tercapture! Pan ${info.pan}° · Tilt ${info.tilt}° · FoV ${info.fov}°` + (copied ? ' (gambar diunduh & nilai disalin)' : ' (gambar diunduh)'));
        } catch (e) {
          toast(copied ? `Nilai disalin (Pan ${info.pan}°, Tilt ${info.tilt}°, FoV ${info.fov}°), gambar gagal: ${e.message}` : `Capture gagal: ${e.message}`, true);
        } finally { capBtn.disabled = false; }
      });
    }

    const onShow = () => {   // dipanggil tiap pindah item
      closePop(); sig = ''; comBtn.hidden = !keyOf(cur()); if (comBtn.hidden) setCom(false);
      if (capBtn) capBtn.hidden = !(!cur().video && !cur().play && cur().node);
      refreshCount(); if (comOn) { const v = body.querySelector('video'); v && v.pause(); }
    };
    const load = async () => { if (loaded) return; loaded = true; try { comments = (await cpost('c-list', {})).comments || []; } catch (e) { loaded = false; } refreshCount(); render(); };
    requestAnimationFrame(loop);
    applyFilter(); markCards();
    document.addEventListener('click', e => {
      const a = e.target.closest('a.rv-thumb');
      if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;   // klik biasa = viewer; Ctrl/Cmd/tengah = tab baru
      e.preventDefault(); filter = 'all'; applyFilter(); show(items.findIndex(it => it.a === a));
    });
    vf.addEventListener('click', e => { const b = e.target.closest('button'); if (!b || b.disabled) return; filter = b.dataset.f; applyFilter(); const first = visible()[0]; if (first !== undefined) show(first); });
    panel.addEventListener('click', e => { const c = e.target.closest('.rv-vcard'); if (!c) return; show(Number(c.dataset.i)); if (!wide()) setPanel(false); });
    vl.addEventListener('click', () => setPanel(!viewer.classList.contains('list-open')));
    $('rvVClose').addEventListener('click', close);
    $('rvPrev').addEventListener('click', () => step(-1));
    $('rvNext').addEventListener('click', () => step(1));
    document.addEventListener('keydown', e => { if (viewer.hidden) return; if (e.key === 'Escape') close(); else if (e.key === 'ArrowLeft') step(-1); else if (e.key === 'ArrowRight') step(1); });
  }

  // --- tab bagian di halaman lokasi (Semua / Temuan / Darat / Drone / Video 360 / Video teaser / Catatan) ---
  const dtabs = document.getElementById('rvDTabs');
  if (dtabs) {
    const secs = [...document.querySelectorAll('section[data-sec]')];
    const pick = t => {
      dtabs.querySelectorAll('button').forEach(b => { const on = b.dataset.t === t; b.classList.toggle('on', on); b.setAttribute('aria-selected', String(on)); });
      secs.forEach(s => { s.hidden = t !== 'all' && s.dataset.sec !== t; });
      try { history.replaceState(null, '', location.pathname + location.search + (t === 'all' ? '' : '#' + t)); } catch (e) {}
    };
    dtabs.addEventListener('click', e => { const b = e.target.closest('button'); if (b) pick(b.dataset.t); });
    const h = location.hash.slice(1); pick(secs.some(s => s.dataset.sec === h) ? h : 'all');
  }

  // --- indeks urutan untuk animasi berurutan (--i) ---
  const stagger = c => { let i = 0; [...c].forEach(e => { if (!e.hidden) e.style.setProperty('--i', i++); }); };
  document.querySelectorAll('section[data-sec]').forEach(s => stagger(s.querySelectorAll('.rv-card, .rv-checks li')));
  document.querySelectorAll('.rv-checks, .rv-grid').forEach(g => stagger(g.children));
  stagger(document.querySelectorAll('#rvList .rv-loc'));

  // --- filter daftar lokasi ---
  const list = document.getElementById('rvList');
  if (list) {
    const search = document.getElementById('rvSearch'), tabs = document.getElementById('rvTabs');
    let f = 'all';
    const apply = () => {
      const q = (search.value || '').toLowerCase().trim();
      list.querySelectorAll('.rv-loc').forEach(a => {
        const ok = (!q || a.dataset.name.includes(q)) && (f === 'all' || (f === 'new' && a.dataset.batch === 'new') || (f === 'old' && a.dataset.batch === 'old') || (f === 'flag' && a.dataset.flag === '1') || (f === 'fix' && a.dataset.state === 'fix') || (f === 'todo' && a.dataset.state === 'todo'));
        a.hidden = !ok;
      });
      stagger(list.querySelectorAll('.rv-loc'));
      list.querySelectorAll('.rv-loc:not([hidden])').forEach(e => { e.style.animation = 'none'; void e.offsetWidth; e.style.animation = ''; });   // putar ulang animasi tiap filter berubah
    };
    search.addEventListener('input', apply);
    tabs.addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; f = b.dataset.f; tabs.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); apply(); });
  }

  // --- kelola link (admin) ---
  if (main.dataset.admin) {
    const csrf = main.dataset.csrf;
    document.getElementById('rvLinkForm')?.addEventListener('submit', async e => {
      e.preventDefault();
      const f = e.target;
      try { await post({ action: 'link-create', csrf, label: f.label.value, projects: [...f.querySelectorAll('[name=projects]:checked')].map(i => i.value) }); location.reload(); }
      catch (err) { toast(err.message, true); }
    });
    main.addEventListener('click', async e => {
      const copy = e.target.closest('[data-copy]'), del = e.target.closest('[data-revoke]');
      if (copy) { try { await navigator.clipboard.writeText(copy.dataset.copy); toast('Link disalin'); } catch (err) { copy.closest('.rv-card').querySelector('.rv-url').select(); toast('Tekan Ctrl+C untuk menyalin'); } }
      if (del && confirm('Cabut link ini? Orang yang memegangnya langsung kehilangan akses.')) { try { await post({ action: 'link-revoke', csrf, token: del.dataset.revoke }); location.reload(); } catch (err) { toast(err.message, true); } }
    });
  }
})();
