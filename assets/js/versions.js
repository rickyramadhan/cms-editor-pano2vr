(() => {
    const bootEl = document.getElementById('vmBoot');
    if (!bootEl) return;
    const boot = JSON.parse(bootEl.textContent || '{}');
    const csrf = boot.csrf || '';

    const el = {
        tabs: document.getElementById('vmRegionTabs'),
        heroStats: document.getElementById('vmHeroStats'),
        urlForm: document.getElementById('vmUrlForm'),
        urlInput: document.getElementById('vmDeployUrl'),
        openOnline: document.getElementById('vmOpenOnline'),
        refreshBtn: document.getElementById('vmRefreshBtn'),
        stampBtn: document.getElementById('vmStampBtn'),
        stampAllBtn: document.getElementById('vmStampAllBtn'),
        staleBanner: document.getElementById('vmStaleBanner'),
        summary: document.getElementById('vmSummaryStrip'),
        grid: document.getElementById('vmComponentGrid'),
        search: document.getElementById('vmLocSearch'),
        filter: document.getElementById('vmLocFilter'),
        rows: document.getElementById('vmLocRows'),
        toast: document.getElementById('vmToast'),
    };

    let reports = {};
    let currentRegion = boot.activeProject || 'badung';

    const COMP_META = [
        { key: 'smart-kit', title: 'Smart Kit', sub: 'smart-kit/version.json · DEPLOY-INFO.txt' },
        { key: 'govirtual-ai', title: 'GoVirtual AI', sub: 'govirtual-ai/version.json' },
        { key: 'assets', title: 'Assets & Skin', sub: 'assets/version.json' },
        { key: 'locations', title: 'Locations (Semua Tur)', sub: 'version.json → locations' },
    ];

    const STATUS_LABELS = {
        sync: 'Sinkron',
        outdated: 'Lokal beda / perlu upload',
        missing_online: 'Belum ada online',
        missing_local: 'Tidak ada lokal',
        online_only: 'Hanya di online',
        no_manifest: 'Online belum ada version.json',
    };

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const fmtDate = (iso) => {
        if (!iso) return '—';
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) return iso;
        return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    };

    const toast = (msg, isErr = false) => {
        if (window.cmsToast) {
            window.cmsToast(msg, isErr ? 'error' : 'success');
            return;
        }
        el.toast.textContent = msg;
        el.toast.hidden = false;
        clearTimeout(el.toast._t);
        el.toast._t = setTimeout(() => { el.toast.hidden = true; }, 3500);
    };

    const regionHealth = (rep) => {
        if (!rep) return 'warn';
        const vals = Object.values(rep.comparison || {}).map((c) => c.status);
        if (vals.every((s) => s === 'sync')) return 'sync';
        if (vals.some((s) => s === 'outdated' || s === 'missing_online')) return 'outdated';
        return 'warn';
    };

    const renderTabs = () => {
        const ids = Object.keys(reports);
        if (!ids.includes(currentRegion) && ids.length) currentRegion = ids[0];
        el.tabs.innerHTML = ids.map((id) => {
            const rep = reports[id];
            const h = regionHealth(rep);
            return `<button type="button" class="vm-tab ${id === currentRegion ? 'active' : ''}" data-region="${esc(id)}" role="tab" aria-selected="${id === currentRegion}">
                <span class="vm-dot ${h}"></span>
                <span>${esc(rep.project.name || id)}</span>
                <small style="opacity:.75;font-weight:500">${esc(rep.local.commit || rep.local.hash || '')}</small>
            </button>`;
        }).join('');
    };

    const renderCurrent = () => {
        const rep = reports[currentRegion];
        if (!rep) return;

        const { local, online, comparison, project, location_counts: lc } = rep;
        el.urlInput.value = project.deploy_url || '';
        if (project.deploy_url) {
            el.openOnline.href = project.deploy_url;
            el.openOnline.hidden = false;
        } else {
            el.openOnline.hidden = true;
        }

        el.staleBanner.hidden = !local.manifest_stale;

        const syncedComps = Object.values(comparison).filter((c) => c.status === 'sync').length;
        el.heroStats.innerHTML = `
            <span class="op-pill">${syncedComps}/4 komponen sinkron</span>
            <span class="op-pill">${local.components.locations.count || 0} lokasi lokal</span>
        `;

        const onlineSummary = !online || !online.configured
            ? '<b>Online:</b> URL belum diatur'
            : (online.has_manifest
                ? `<b>Online:</b> <code>${esc(online.version || online.hash)}</code> (${esc(fmtDate(online.generated_at))})`
                : (online.reachable
                    ? '<b>Online:</b> Server aktif, <code>version.json</code> belum diunggah'
                    : '<b>Online:</b> Tidak dapat dijangkau'));

        el.summary.innerHTML = `
            <div><b>Wilayah:</b> ${esc(project.name)}</div>
            <div><b>Versi Lokal:</b> <code>${esc(local.version)}</code>${local.commit ? ` (git <code>${esc(local.commit)}</code>)` : ''}</div>
            <div>${onlineSummary}</div>
            <div><b>Cek:</b> ${esc(fmtDate(online?.checked_at || local.generated_at))}</div>
        `;

        el.grid.innerHTML = COMP_META.map((m) => {
            const l = local.components[m.key] || {};
            const o = online?.components?.[m.key] || null;
            const cmp = comparison[m.key] || { status: 'no_manifest', label: '—' };
            const oVer = o?.version || o?.commit || 'Belum terdeteksi';
            const oDetail = o?.source ? `via ${o.source}` : (o?.updated_at ? fmtDate(o.updated_at) : (online?.configured ? 'Upload version.json' : 'Set URL online'));
            return `<article class="vm-comp">
                <div class="vm-comp-h">
                    <strong>${esc(m.title)}</strong>
                    <span class="vm-badge ${esc(cmp.status)}">${esc(cmp.label)}</span>
                </div>
                <div class="vm-kv">
                    <span>Lokal</span><code>${esc(l.version || '—')}</code>
                    <span>Online</span><code>${esc(oVer)}</code>
                </div>
                <div class="vm-meta">${esc(l.detail || '')} · Online: ${esc(oDetail)}</div>
            </article>`;
        }).join('');

        renderLocations();
    };

    const renderLocations = () => {
        const rep = reports[currentRegion];
        if (!rep) return;
        const q = (el.search.value || '').trim().toLowerCase();
        const f = el.filter.value || 'all';
        const list = (rep.locations || []).filter((row) => {
            if (q && !row.slug.toLowerCase().includes(q)) return false;
            if (f !== 'all' && row.status !== f) return false;
            return true;
        });

        if (!list.length) {
            el.rows.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:20px;color:#64748b">Tidak ada lokasi yang cocok dengan filter.</td></tr>';
            return;
        }

        el.rows.innerHTML = list.map((row) => {
            const l = row.local;
            const o = row.online;
            const lVer = l ? `<code>${esc(l.version)}</code><div class="vm-meta">${esc(fmtDate(l.updated_at))}</div>` : '—';
            const oVer = o ? `<code>${esc(o.version)}</code><div class="vm-meta">${esc(fmtDate(o.updated_at))}</div>` : '<span class="vm-meta">—</span>';
            const d = row.diff;
            const dTxt = d ? `${d.same} sama` + (d.changed_count ? ` · <b style="color:#b45309">${d.changed_count} beda isi</b>` : '') + (d.local_only_count ? ` · <b style="color:#b91c1c">${d.local_only_count} belum di server</b>` : '') + (d.online_only_count ? ` · ${d.online_only_count} hanya di server` : '') : '';
            const dList = d && (d.changed_count || d.local_only_count || d.online_only_count)
                ? `<details style="margin-top:4px"><summary style="cursor:pointer;font-size:12px">Lihat berkas</summary><div class="vm-meta" style="max-height:180px;overflow:auto;font-family:monospace;white-space:pre">${esc([...d.changed.map((x) => '≠ ' + x), ...d.local_only.map((x) => '+ ' + x), ...d.online_only.map((x) => '- ' + x)].join('\n'))}</div></details>` : '';
            return `<tr data-slug="${esc(row.slug)}">
                <td><strong>${esc(row.slug)}</strong>${d ? `<div class="vm-meta">${dTxt}</div>${dList}` : ''}</td>
                <td>${l ? esc(l.nodes) : '—'}</td>
                <td>${lVer}</td>
                <td class="vm-online-cell">${oVer}</td>
                <td><span class="vm-badge ${esc(row.status)}">${esc(STATUS_LABELS[row.status] || row.status)}</span></td>
                <td><button type="button" class="translate vm-probe-btn" data-slug="${esc(row.slug)}" style="padding:4px 8px;font-size:12px">Cek HEAD</button></td>
            </tr>`;
        }).join('');
    };

    const setBusy = (busy) => {
        el.refreshBtn.disabled = busy;
        el.stampBtn.disabled = busy;
        el.stampAllBtn.disabled = busy;
    };

    const loadAll = async () => {
        setBusy(true);
        el.summary.textContent = 'Memindai lokal & mengecek server online…';
        try {
            const res = await fetch('version-monitor.php?action=check_all', { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Gagal memuat versi.');
            reports = data.reports || {};
            renderTabs();
            renderCurrent();
        } catch (err) {
            toast(err.message || 'Gagal memuat versi.', true);
            el.summary.textContent = 'Gagal memuat data versi: ' + (err.message || '');
        } finally {
            setBusy(false);
        }
    };

    const postAction = async (body) => {
        const res = await fetch('version-monitor.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf, ...body }),
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Aksi gagal.');
        return data;
    };

    el.tabs.addEventListener('click', (e) => {
        const btn = e.target.closest('.vm-tab');
        if (!btn) return;
        currentRegion = btn.dataset.region;
        renderTabs();
        renderCurrent();
    });

    el.refreshBtn.addEventListener('click', loadAll);

    el.stampBtn.addEventListener('click', async () => {
        setBusy(true);
        try {
            const data = await postAction({ action: 'stamp', project: currentRegion });
            reports[currentRegion] = data.report;
            renderTabs();
            renderCurrent();
            toast(`version.json ${currentRegion} diperbarui (${(data.written || []).join(', ')})`);
        } catch (err) {
            toast(err.message, true);
        } finally {
            setBusy(false);
        }
    });

    el.stampAllBtn.addEventListener('click', async () => {
        setBusy(true);
        try {
            const data = await postAction({ action: 'stamp_all' });
            Object.assign(reports, data.reports || {});
            renderTabs();
            renderCurrent();
            toast('version.json Badung & Jakarta berhasil di-stamp!');
        } catch (err) {
            toast(err.message, true);
        } finally {
            setBusy(false);
        }
    });

    el.urlForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        setBusy(true);
        try {
            const data = await postAction({ action: 'save_url', project: currentRegion, deploy_url: el.urlInput.value });
            reports[currentRegion] = data.report;
            renderTabs();
            renderCurrent();
            toast('URL online disimpan & dicek ulang.');
        } catch (err) {
            toast(err.message, true);
        } finally {
            setBusy(false);
        }
    });

    el.search.addEventListener('input', renderLocations);
    el.filter.addEventListener('change', renderLocations);

    el.rows.addEventListener('click', async (e) => {
        const btn = e.target.closest('.vm-probe-btn');
        if (!btn) return;
        const slug = btn.dataset.slug;
        const tr = btn.closest('tr');
        const cell = tr?.querySelector('.vm-online-cell');
        btn.disabled = true;
        btn.textContent = '…';
        try {
            const res = await fetch(`version-monitor.php?action=probe_location&project=${encodeURIComponent(currentRegion)}&slug=${encodeURIComponent(slug)}`, { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Gagal cek.');
            const p = data.probe;
            if (cell) {
                cell.innerHTML = p.online_exists
                    ? `<span class="vm-badge sync">HTTP ${p.status}</span><div class="vm-meta">LM: ${esc(fmtDate(p.last_modified))}</div>`
                    : `<span class="vm-badge missing_online">HTTP ${p.status || 'ERR'}</span><div class="vm-meta">${esc(p.error || 'Tidak ditemukan')}</div>`;
            }
        } catch (err) {
            toast(err.message, true);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Cek HEAD';
        }
    });

    loadAll();
})();
