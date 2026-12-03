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
      viewer.hidden = false; document.body.style.overflow = 'hidden';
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
    const close = () => { body.textContent = ''; frame = null; viewer.hidden = true; document.body.style.overflow = ''; };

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
        const ok = (!q || a.dataset.name.includes(q)) && (f === 'all' || (f === 'flag' && a.dataset.flag === '1') || (f === 'fix' && a.dataset.state === 'fix') || (f === 'todo' && a.dataset.state === 'todo'));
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
