/* dsd.js — menu "Export DSD" CMS. Memanggil dsd-export.php; pekerjaan berjalan di latar belakang dan dipantau tiap detik. */
(() => {
  'use strict';
  const CSRF = JSON.parse(document.getElementById('dsdBoot').textContent).csrf;
  const $ = (id) => document.getElementById(id);
  const toast = (m, bad) => { if (window.cmsToast) return window.cmsToast(m, bad ? 'error' : undefined); const t = $('dsdToast'); t.textContent = m; t.hidden = false; setTimeout(() => { t.hidden = true; }, 4000); };
  const api = async (body) => {
    const r = await fetch('api.php?action=dsd-export', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: CSRF, ...body }) });
    const j = await r.json().catch(() => ({ success: false, message: 'Jawaban server tidak terbaca.' }));
    if (!j.success) throw new Error(j.message || 'Gagal.');
    return j;
  };
  let S = { tours: [], isAdmin: false }, sel = new Set(), jobId = '', timer = 0, since = 0, t0 = 0, lastLine = 0, clock = 0;
  const mmss = (s) => String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  const rows = () => { const q = $('dsdSearch').value.trim().toLowerCase(); return S.tours.filter((t) => !q || t.id.includes(q)); };
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  function draw() {
    const list = rows();
    $('dsdRows').innerHTML = list.map((t) => `<tr><td><input type="checkbox" data-id="${esc(t.id)}" ${sel.has(t.id) ? 'checked' : ''} ${S.isAdmin && !jobId ? '' : 'disabled'}></td><td>${esc(t.id)}</td><td>${t.built ? 'Sudah dibuat · ' + esc(t.builtAt) : '—'}</td></tr>`).join('') || '<tr><td colspan="3">Tidak ada lokasi.</td></tr>';
    $('dsdSum').textContent = sel.size + ' dipilih';
    $('dsdRun').disabled = !S.isAdmin || !sel.size || !!jobId;
    $('dsdAllBox').checked = list.length > 0 && list.every((t) => sel.has(t.id));
  }
  async function load() {
    try {
      S = await api({ op: 'state' });
      $('dsdOut').textContent = S.out;
      $('dsdEnv').innerHTML = `<span class="op-pill">${S.tours.length} lokasi</span><span class="op-pill">${S.tours.filter((t) => t.built).length} sudah DSD</span>`;
      if (S.problem) { $('dsdProblem').hidden = false; $('dsdProblem').textContent = S.problem; return; }
      $('dsdMain').hidden = false; $('dsdAdminNote').hidden = S.isAdmin;
      draw();
      if (S.running) follow(S.running);
    } catch (e) { $('dsdProblem').hidden = false; $('dsdProblem').textContent = e.message; }
  }
  function follow(id) {
    jobId = id; since = 0; t0 = Date.now(); lastLine = Date.now(); clearInterval(clock);
    clock = setInterval(() => { if (!jobId) return; const idle = Math.round((Date.now() - lastLine) / 1000); $('dsdJobSub').textContent = $('dsdJobSub').dataset.base + ' · berjalan ' + mmss(Math.round((Date.now() - t0) / 1000)) + (idle > 20 ? ' · belum ada log baru ' + idle + ' dtk (masih proses menyalin berkas besar)' : ' · aktif'); }, 1000); $('dsdLog').textContent = ''; $('dsdResults').innerHTML = ''; $('dsdJob').hidden = false; $('dsdCancel').hidden = !S.isAdmin; draw();
    clearInterval(timer);
    const tick = async () => {
      try {
        const j = await api({ op: 'job', id, since });
        since = j.next; if (j.lines.length) { lastLine = Date.now(); const l = $('dsdLog'); l.textContent += j.lines.join('\n') + '\n'; l.scrollTop = l.scrollHeight; }
        $('dsdJobTitle').textContent = j.state === 'running' ? 'Membuat paket DSD…' : j.state === 'done' ? 'Selesai' : j.state === 'cancelled' ? 'Dihentikan' : 'Gagal';
        $('dsdJobSub').dataset.base = j.done + ' / ' + j.total + ' lokasi' + (j.current ? ' · ' + j.current : '');
        $('dsdBar').style.width = (j.total ? Math.round(j.done / j.total * 100) : 0) + '%';
        $('dsdResults').innerHTML = j.results.map((r) => `<div>${r.ok ? '✅' : '❌'} <b>${esc(r.slug)}</b> — ${esc(r.msg)}</div>`).join('') + (j.error ? `<div>❌ ${esc(j.error)}</div>` : '');
        if (j.state !== 'running') { clearInterval(timer); clearInterval(clock); $('dsdJobSub').textContent = $('dsdJobSub').dataset.base + ' · total ' + mmss(Math.round((Date.now() - t0) / 1000)); jobId = ''; $('dsdCancel').hidden = true; load(); }
      } catch (e) { clearInterval(timer); jobId = ''; toast(e.message, true); draw(); }
    };
    timer = setInterval(tick, 1000); tick();
  }
  $('dsdRows').addEventListener('change', (e) => { const id = e.target.dataset.id; if (!id) return; e.target.checked ? sel.add(id) : sel.delete(id); draw(); });
  $('dsdAllBox').addEventListener('change', (e) => { rows().forEach((t) => (e.target.checked ? sel.add(t.id) : sel.delete(t.id))); draw(); });
  $('dsdSearch').addEventListener('input', draw);
  $('dsdSelAll').addEventListener('click', () => { rows().forEach((t) => sel.add(t.id)); draw(); });
  $('dsdSelTodo').addEventListener('click', () => { sel.clear(); rows().filter((t) => !t.built).forEach((t) => sel.add(t.id)); draw(); });
  $('dsdSelNone').addEventListener('click', () => { sel.clear(); draw(); });
  $('dsdRun').addEventListener('click', async () => {
    const slugs = [...sel];
    if (window.cuteConfirm && !(await window.cuteConfirm({ icon: '📦', title: 'Buat DSD ' + slugs.length + ' lokasi?', message: 'Hasil ditulis ke ' + S.out + ' (menimpa DSD lama lokasi yang sama). Bisa memakan beberapa menit per lokasi.' }))) return;
    try { const j = await api({ op: 'start', slugs, opts: { maxLevel: +$('dsdLevel').value, maxVideo: +$('dsdVideo').value } }); follow(j.id); } catch (e) { toast(e.message, true); }
  });
  $('dsdCancel').addEventListener('click', async () => { try { toast((await api({ op: 'cancel', id: jobId })).message); } catch (e) { toast(e.message, true); } });
  load();
})();
