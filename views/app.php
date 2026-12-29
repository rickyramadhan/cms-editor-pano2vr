<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CMS Virtual Tour — Govirtual</title>
    <script>try { if (localStorage.getItem('cmsRailWide') === '1') document.documentElement.classList.add('rail-wide'); } catch (_) {}</script>
    <!-- Halaman editor dibuka saat diklik; prerender saat hover ikut menjalankan player 360 dan request PHP di latar. -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/cms-components.css?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/cms-components.css')) ?>">
    <link rel="stylesheet" href="assets/css/smart-hub.css?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/smart-hub.css')) ?>">
    <link rel="stylesheet" href="assets/css/inspector.css?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/inspector.css')) ?>">
    <link rel="stylesheet" href="assets/css/ai-hub.css?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/ai-hub.css')) ?>">
    <link rel="stylesheet" href="assets/css/cms-redesign.css?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/cms-redesign.css')) ?>">
    <link rel="stylesheet" href="assets/css/cms-refine.css?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/cms-refine.css')) ?>">
    <link rel="stylesheet" href="assets/css/cms-toast.css?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/cms-toast.css')) ?>">
    <script src="assets/js/cms-toast.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/cms-toast.js')) ?>"></script>
    <script src="assets/js/pano-thumb-select.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/pano-thumb-select.js')) ?>" defer></script>
    <script src="assets/js/oi-load.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/oi-load.js')) ?>"></script>
    <script src="assets/js/hotspot-load.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/hotspot-load.js')) ?>"></script>
    <script src="assets/js/oi-konten.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/oi-konten.js')) ?>" defer></script>
    <script>
    // Pratinjau tur di CMS: lewati pilihan suara, video pembuka, dan teks sambutan (tur dibuka tanpa suara).
    // Dijalankan dari CMS juga (bukan hanya ?cms_preview di tur) supaya tetap jalan walau skrip tur masih versi lama di cache.
    window.cmsSkipTourIntro = frame => {
        if (!frame || frame.dataset.skipIntro) return; frame.dataset.skipIntro = '1';
        frame.addEventListener('load', () => {
            let tries = 0;
            const iv = setInterval(() => {
                let w; try { w = frame.contentWindow; w.document; } catch (_) { return clearInterval(iv); }
                if (!w || ++tries > 100) return clearInterval(iv);
                try {
                    w.isUserManuallyMuted = true; w.pano?.mute?.('_all');
                    const ob = w.JakartaOnboarding; if (ob && ob.getState() !== 'ready') ob.finish();
                    if (w.TemplateSkin?.finish && w.TemplateSkin.getState?.() !== 'ready' && w.pano?.getCurrentNode?.()) w.TemplateSkin.finish();
                    w.document.getElementById('jakarta-skin-boot-cover')?.remove();
                    w.document.getElementById('jakartaBackgroundMusic')?.pause();
                    if (ob && ob.getState() === 'ready' && w.pano?.getCurrentNode?.() && tries > 20) clearInterval(iv);
                } catch (_) {}
            }, 150);
        });
    };
    </script>
    <script>document.addEventListener('click', (event) => { const b = event.target.closest?.('[data-oi-note]'); if (!b) return; event.preventDefault(); window.cmsToast?.(b.dataset.oiNote, 'info'); });</script>
    <script src="assets/vendor/lucide.min.js" defer></script>
    <script defer>document.addEventListener('DOMContentLoaded',()=>window.lucide?.createIcons());</script>
</head>
<body class="cms-app-body">
<div class="cms-app-frame">
    <aside class="cms-navigation" id="cmsNavigation" aria-label="Navigasi utama">
        <div class="cms-brand"><span class="cms-brand-mark" aria-hidden="true">G</span><div><strong>Govirtual</strong><small>Tour Manager</small></div><button type="button" id="closeCmsNavigation" aria-label="Tutup menu"><i data-lucide="x" aria-hidden="true"></i></button></div>
        <nav class="main-tabs">
            <?php if ($cmsRuntimeReady): ?><a class="<?= $activeTab === 'dashboard' ? 'active' : '' ?>" href="?tab=dashboard"><span aria-hidden="true"><i data-lucide="layout-dashboard"></i></span>Dashboard</a><?php endif; ?>
            <span class="cms-nav-label">Workspace</span>
            <a class="<?= $activeTab === 'smart' ? 'active' : '' ?>" href="?tab=smart"><span aria-hidden="true"><i data-lucide="blocks"></i></span>Smart Hub</a>
            <a class="<?= $activeTab === 'aihub' ? 'active' : '' ?>" href="?tab=aihub"><span aria-hidden="true"><i data-lucide="bot"></i></span>AI Guide Hub</a>
            <a class="<?= $activeTab === 'inspector' ? 'active' : '' ?>" href="?tab=inspector"><span aria-hidden="true"><i data-lucide="scan-search"></i></span>Inspector</a>
            <?php if ($cmsRuntimeReady): ?><a class="<?= $activeTab === 'aihotspot' ? 'active' : '' ?>" href="?tab=aihotspot&lokasi=<?= e($selectedId) ?>"><span aria-hidden="true"><i data-lucide="route"></i></span>AI Hotspot</a><?php endif; ?>
            <a class="<?= $activeTab === 'versions' ? 'active' : '' ?>" href="?tab=versions"><span aria-hidden="true"><i data-lucide="git-compare-arrows"></i></span>Versi &amp; Deploy</a>
            <?php if ($cmsRuntimeReady): ?><a class="<?= in_array($activeTab, ['lokasi', 'voice', 'video', 'audit', 'object', 'urlloc', 'kalibrasi', 'skin'], true) ? 'active' : '' ?>" href="?tab=lokasi&lokasi=<?= e($selectedId) ?>"><span aria-hidden="true"><i data-lucide="settings-2"></i></span>Configuration</a><?php endif; ?>
            <span class="cms-nav-label">Media &amp; Tools</span>
            <?php if ($cmsRuntimeReady): ?><a class="<?= in_array($activeTab, ['languages', 'translations'], true) ? 'active' : '' ?>" href="?tab=languages"><span aria-hidden="true"><i data-lucide="languages"></i></span>Bahasa &amp; Terjemahan</a><?php endif; ?>
            <?php if ($cmsRuntimeReady): ?><a class="<?= $activeTab === 'video360' ? 'active' : '' ?>" href="?tab=video360"><span aria-hidden="true"><i data-lucide="circle-play"></i></span>Video 360</a><?php endif; ?>
            <?php if ($cmsRuntimeReady): ?><a class="<?= $activeTab === 'inventaris' ? 'active' : '' ?>" href="?tab=inventaris"><span aria-hidden="true"><i data-lucide="list-checks"></i></span>Inventaris OI & Video 360</a><?php endif; ?>
            <a class="<?= $activeTab === 'loading' ? 'active' : '' ?>" href="?tab=loading"><span aria-hidden="true"><i data-lucide="gauge"></i></span>Optimasi Loading</a>
            <?php if ($cmsRuntimeReady): ?><a class="<?= $activeTab === 'dsd' ? 'active' : '' ?>" href="?tab=dsd"><span aria-hidden="true"><i data-lucide="plane"></i></span>Export DSD</a><?php endif; ?>
            <?php if ($cmsRuntimeReady): ?><a class="<?= $activeTab === 'custom' ? 'active' : '' ?>" href="?tab=custom"><span aria-hidden="true"><i data-lucide="code-2"></i></span>Custom CSS</a><?php endif; ?>
        </nav>
        <?php $cmsMe = cmsCurrentUser(); ?><div class="cms-userbox"><span><i data-lucide="circle-user-round" aria-hidden="true"></i> <?= e($cmsMe['name'] ?? $cmsMe['username'] ?? '') ?></span><small><?= e(CMS_ROLES[$cmsMe['role'] ?? ''] ?? '') ?></small><a href="users.php"><?= cmsIsAdmin() ? 'Pengguna' : 'Akun saya' ?></a><a href="review.php?project=<?= e($activeProject['id']) ?>">Review</a><a href="review-comments.php?project=<?= e($activeProject['id']) ?>">Komentar Review</a><a href="logout.php">Keluar</a></div><div class="cms-navigation-footer"><small>Project aktif</small><strong><?= e($activeProject['name']) ?></strong><span><?= e($projectRoot) ?></span><a href="projects.php"><i data-lucide="repeat-2" aria-hidden="true"></i> Ganti project</a></div>
    </aside>
    <div class="cms-navigation-scrim" id="cmsNavigationScrim" hidden></div>
    <main class="shell">
    <?php $tabLabels = ['dashboard'=>'Dashboard','languages'=>'Manajemen Bahasa','translations'=>'Translation Center','lokasi'=>'Data Lokasi','voice'=>'Voice Over','video'=>'Video','audit'=>($locTab === 'terjemahan' ? 'Terjemahan' : 'Panorama Editor'),'object'=>'Object Informasi','urlloc'=>'URL Lokasi','video360'=>'Video 360','inventaris'=>'Inventaris OI & Video 360','custom'=>'Custom CSS','skin'=>'Template Skin','smart'=>'Smart Hub','aihub'=>'AI Guide Hub','inspector'=>'Inspector','loading'=>'Optimasi Loading','dsd'=>'Export DSD','versions'=>'Versi & Deploy','aihotspot'=>'AI Hotspot']; $pageLabel = $tabLabels[$activeTab] ?? 'Data Lokasi'; ?>
    <header class="topbar">
        <button type="button" class="cms-menu-button" id="openCmsNavigation" aria-controls="cmsNavigation" aria-expanded="false" aria-label="Buka menu"><i data-lucide="menu" aria-hidden="true"></i></button>
        <div class="cms-page-heading"><nav class="cms-breadcrumbs" aria-label="Breadcrumb"><a href="?tab=dashboard">CMS Virtual Tour</a><span>/</span><span aria-current="page"><?= e($pageLabel) ?></span></nav><h1><?= e($pageLabel) ?></h1><small><?= e($activeProject['name']) ?></small></div>
        <div class="topbar-actions"><?php if ($skinTemplateId !== ''): ?><a class="preview" href="<?= e(projectUrl($skinTemplateId . '/')) ?>" target="_blank" rel="noopener"><span aria-hidden="true"><i data-lucide="external-link"></i></span>Pratinjau Tur</a><?php endif; ?><a class="cms-create-action" href="?tab=lokasi&lokasi=baru"><span aria-hidden="true"><i data-lucide="plus"></i></span>Buat Baru</a></div>
    </header>

    <?php if ($message !== ''): ?><div class="alert success" data-cms-flash="success"><?= e($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert error" data-cms-flash="error"><?= e($error) ?></div><?php endif; ?>

    <?php if (!in_array($activeTab, ['dashboard', 'languages', 'translations', 'custom', 'video360', 'inventaris', 'smart', 'aihub', 'inspector', 'loading', 'dsd', 'versions'], true)): ?>
    <?php require_once dirname(__DIR__) . '/includes/teaser-subtitle.php';   // subtitle video teaser: saringan di daftar lokasi + tab Video › Subtitle
    $subtitleAssets = activeProjectAssetBaseRoot(); $subtitleSupported = tsSupported($subtitleAssets); $subtitleInstalled = $subtitleSupported ? tsInstalled($subtitleAssets) : []; ?>
    <div class="layout">
        <aside class="sidebar card">
            <div class="sidebar-title"><div><h2>Lokasi</h2><small><?= count($detectedTours) ?> tur<span class="sidebar-count-extra"> terdeteksi</span></small></div><span class="sidebar-title-actions"><button type="button" class="bulk-translate-open" id="bulkTranslateOpen" aria-label="Terjemahkan semua lokasi" title="Terjemahkan terjemahan Audit yang kosong di semua lokasi, lalu simpan pano.xml"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 8 6 6"/><path d="m4 14 6-6 2-3"/><path d="M2 5h12"/><path d="M7 2h1"/><path d="m22 22-5-10-5 10"/><path d="M14 18h6"/></svg><span>Terjemahkan</span></button><button type="button" class="rail-toggle" id="railToggle" aria-pressed="false" aria-label="Lebarkan daftar lokasi" title="Lebarkan daftar lokasi"><svg class="rt-expand" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 4h5v5"/><path d="m20 4-6 6"/><path d="M9 20H4v-5"/><path d="m4 20 6-6"/></svg><svg class="rt-shrink" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 9h-5V4"/><path d="m15 9 6-6"/><path d="M4 15h5v5"/><path d="m9 15-6 6"/></svg></button><a href="?tab=lokasi&lokasi=baru" class="add">＋ Baru</a></span></div>
            <div class="sidebar-tools">
                <?php if (!empty($newLocationIds)): $scopeQs = static fn(string $scope): string => '?' . http_build_query(array_merge($_GET, ['scope' => $scope])); ?><div class="loc-scope" role="group" aria-label="Lingkup lokasi" style="display:inline-flex;gap:2px;padding:2px;border-radius:999px;background:rgba(127,127,127,.15);font-size:12px"><a href="<?= e($scopeQs('semua')) ?>" style="padding:3px 10px;border-radius:999px;text-decoration:none;<?= $locationScope === 'semua' ? 'background:#6d3fc7;color:#fff' : 'color:inherit' ?>">Semua</a><a href="<?= e($scopeQs('baru')) ?>" style="padding:3px 10px;border-radius:999px;text-decoration:none;<?= $locationScope === 'baru' ? 'background:#6d3fc7;color:#fff' : 'color:inherit' ?>">Baru (<?= count($newLocationIds) ?>)</a></div><?php endif; ?>
                <input type="search" id="locationSearch" placeholder="Cari lokasi…" aria-label="Cari lokasi">
                <?php if ($sidebarTourStatus !== []): ?>
                <div class="sidebar-sort">
                    <select id="locationSort" aria-label="Urutkan lokasi">
                        <option value="default">Urutan bawaan</option>
                        <option value="score-asc">Persen terendah</option>
                        <option value="score-desc">Persen tertinggi</option>
                        <option value="name">Nama A–Z</option>
                    </select>
                    <select id="locationFilter" aria-label="Saring lokasi">
                        <option value="all">Semua lokasi</option>
                        <option value="complete">Sudah lengkap</option>
                        <option value="incomplete">Belum lengkap</option>
                        <option value="video">Video belum lengkap</option>
                        <?php if ($subtitleSupported): ?><option value="subtitle">Ada subtitle teaser</option>
                        <option value="subtitle-none">Belum ada subtitle teaser</option><?php endif; ?>
                        <option value="audio">Audio belum lengkap</option>
                        <option value="welcome">Welcome text belum lengkap</option>
                        <option value="translations">Terjemahan belum lengkap</option>
                        <option value="suspect">Terjemahan mencurigakan</option>
                        <option value="links">Link hotspot kosong</option>
                        <option value="objects">Object Informasi belum lengkap</option>
                        <option value="pinning">Export baru (wajib update)</option>
                        <option value="origin-ai">Penitikan AI (semua/sebagian)</option>
                        <option value="origin-p2vr">Penitikan bawaan Pano2VR</option>
                        <option value="origin-none">Belum ada penitikan</option>
                        <option value="unsaved">Belum disimpan</option>
                    </select>
                </div>
                <?php endif; ?>
            </div>
            <nav class="sidebar-location-list" id="sidebarLocationList">
                <?php foreach ($sidebarLocations as $id => $item): $isUnsaved = isset($detectedTours[$id]) && !isset($database[$id]); $tourStatus = $sidebarTourStatus[$id] ?? null; $isComplete = $tourStatus !== null && $tourStatus['score'] === 100; $locationName = $item['bahasa']['id']['lokasi'] ?? humanizeLocationId($id);
                    // data untuk urut/saring di sidebar (cms-shell.js); skor komponen null = komponen tidak berlaku
                    $statusAttrs = '';
                    if ($tourStatus !== null) {
                        $suspects = translationSuspects($database[$id] ?? []);
                        $statusAttrs .= ' data-score="' . (int) $tourStatus['score'] . '" data-suspect="' . count($suspects) . '"';
                        foreach (['video', 'audio', 'welcome', 'translations', 'links', 'objects'] as $part) {
                            $value = $tourStatus['scores'][$part] ?? null;
                            if ($value !== null) $statusAttrs .= ' data-' . $part . '="' . (int) $value . '"';
                        }
                        // Object Informasi tanpa pin/objek aktif (skor null) ditandai "belum ada" oleh chip kartu (locationTopicStatus): filter "Object Informasi belum lengkap"
                        // harus ikut menyaringnya, jadi dituliskan sebagai 0 (kosong). Komponen lain yang null memang "tidak berlaku" dan tetap tidak ditulis.
                        if (($tourStatus['scores']['objects'] ?? null) === null) $statusAttrs .= ' data-objects="0" data-objects-empty="1"';
                        $issues = array_merge($tourStatus['missing'], $suspects);
                        $statusAttrs .= ' data-issues="' . e(implode("\n", $issues)) . '"';
                    }
                    if ($isUnsaved) $statusAttrs .= ' data-unsaved="1"';
                    if ($subtitleSupported) $statusAttrs .= ' data-subtitle="' . count($subtitleInstalled[$id] ?? []) . '"';
                    $pinInfo = $sidebarPinningStatus[$id] ?? null;
                    $hasPinningNew = is_array($pinInfo) && !empty($pinInfo['hasChange']);
                    if ($hasPinningNew) $statusAttrs .= ' data-pinning="1"';
                    $originChips = hlOriginChips(is_array($pinInfo) ? $pinInfo : null);   // asal penitikan: AI vs bawaan Pano2VR (includes/hotspot-load.php)
                    $originChip = $originChips['origin'];
                    if ($originChip !== null) $statusAttrs .= ' data-origin="' . e($originChip['kind']) . '"';
                    $topicStatus = array_filter(locationTopicStatus($tourStatus, oiSafeIs((string) $id)), static fn(array $topic): bool => in_array($topic['state'], ['miss', 'idle'], true)); // topik yang belum lengkap (+ penanda netral "Drone nonaktif") ?>
                    <a class="location <?= $id === $selectedId ? 'active' : '' ?> <?= $isUnsaved ? 'unsaved' : '' ?> <?= $isComplete ? 'complete' : '' ?>" data-location-category="<?= e(tourCategory($id)) ?>" data-location-search="<?= e(strtolower($locationName . ' ' . $id)) ?>"<?= $statusAttrs ?> href="?tab=<?= e($activeTab) ?>&lokasi=<?= e($id) ?>">
                        <span class="location-title"><strong><?= e($locationName) ?></strong><?php foreach (($tourStatus['hints'] ?? []) as $hintText): ?><i class="hint-info" data-tip="<?= e((string) $hintText) ?>" data-state="hint">i</i><?php endforeach; ?><?php if ($isUnsaved): ?><i>Belum disimpan</i><?php elseif ($isComplete): ?><i class="complete-badge" title="Semua komponen lengkap">✓ Lengkap</i><?php elseif ($tourStatus !== null): ?><i class="progress-badge" title="<?= e(implode("\n", $issues ?? [])) ?>"><?= e($tourStatus['score']) ?>%</i><?php endif; ?></span>
                        <?php if ($topicStatus !== [] || $hasPinningNew || $originChip !== null): $topicShort =['data' => 'Data', 'voice' => 'Voice Over', 'video' => 'Video', 'audit' => 'Audit', 'object' => 'Object Info', 'drone' => 'Drone']; ?><span class="loc-meta" aria-label="Topik yang belum lengkap"><?php if ($hasPinningNew): ?><span class="loc-chip seg-pinning" data-pinning-chip="<?= e($id) ?>" data-change-origin="<?= e($originChips['change']['kind'] ?? '') ?>" data-tip="<?= e('Penitikan hotspot baru di pano.xml: ' . ($pinInfo['summaryText'] !== '' ? $pinInfo['summaryText'] : 'ada perubahan penitikan') . ' (Video, Object Info & URL Konten tetap aman).' . ($originChips['change']['note'] ?? '')) ?>" data-href="?tab=audit&amp;lokasi=<?= e($id) ?>" role="link" tabindex="0"><i></i><?= e($originChips['change']['label'] ?? 'Penitikan baru') ?></span><?php endif; ?><?php if ($originChip !== null): // asal penitikan seluruh tur; disembunyikan CSS selama chip "Penitikan baru" ada, muncul lagi bila chip itu dihapus (Abaikan) ?><span class="loc-chip seg-origin is-<?= e($originChip['kind']) ?>" data-origin-chip="<?= e($id) ?>" data-tip="<?= e($originChip['tip']) ?>" data-href="?tab=audit&amp;lokasi=<?= e($id) ?>" role="link" tabindex="0"><i></i><?= e($originChip['label']) ?></span><?php endif; ?><?php $chipTabs = ['data' => 'lokasi', 'voice' => 'voice', 'video' => 'video', 'audit' => 'audit', 'object' => 'object', 'drone' => 'lokasi']; foreach ($topicStatus as $topicKey => $topic):
                            // klik label = langsung ke tab topik itu (Voice Over & Object Informasi hanya bila data lokasinya sudah ada)
                            $chipHref = (!in_array($topicKey, ['voice', 'object'], true) || isset($database[$id])) ? '?tab=' . $chipTabs[$topicKey] . '&lokasi=' . $id : ''; ?><span class="loc-chip seg-<?= e($topicKey) ?> lv-<?= e($topic['level'] ?? 'partial') ?>" data-tip="<?= e($topic['tip']) ?>" data-state="<?= e($topic['state']) ?>"<?= $chipHref !== '' ? ' data-href="' . e($chipHref) . '" role="link" tabindex="0"' : '' ?>><i></i><?= e($topicShort[$topicKey] ?? $topic['label']) ?></span><?php endforeach; ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <div class="sidebar-empty" id="sidebarLocationEmpty" hidden>Tidak ada lokasi yang cocok.</div>
            </nav>
        </aside>
        <script src="assets/js/cms-shell.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/cms-shell.js')) ?>"></script>
        <?php $selectedTopics = locationTopicStatus($sidebarTourStatus[$selectedId] ?? null, oiSafeIs((string) $selectedId)); $tabTopic = static function (string $key) use ($selectedTopics): string { $topic = $selectedTopics[$key] ?? null; return $topic === null ? '' : ' data-topic="' . e($key) . '" data-state="' . e($topic['state']) . '" data-level="' . e((string) ($topic['level'] ?? '')) . '" data-tip="' . e($topic['tip']) . '" data-tip-pos="bottom"'; };
        $tabFlag = static function (string $key) use ($selectedTopics): string {
            if (($selectedTopics[$key]['level'] ?? '') === 'empty') return '<b class="tab-flag" aria-hidden="true">!</b>';
            if ($key === 'data' && ($selectedTopics['drone']['state'] ?? '') === 'miss') return '<b class="tab-flag" aria-hidden="true" title="' . e((string) ($selectedTopics['drone']['tip'] ?? 'Drone belum diatur')) . '">!</b>';
            if (($selectedTopics[$key]['hint'] ?? '') !== '') return '<b class="tab-flag is-info" aria-hidden="true">i</b>';
            return '';
        }; ?>
        <div class="location-workspace">
            <?php if ($activeTab !== 'aihotspot'): ?>
            <div class="location-toolbar">
            <nav class="location-tabs" aria-label="Bagian pengelolaan lokasi">
                <a<?= $tabTopic('data') ?> class="<?= $activeTab === 'lokasi' ? 'active' : '' ?>" href="?tab=lokasi&amp;lokasi=<?= e($selectedId) ?>" <?= $activeTab === 'lokasi' ? 'aria-current="page"' : '' ?>><i data-lucide="file-text" aria-hidden="true"></i><span><small>Konten</small>Data</span><?= $tabFlag('data') ?></a>
                <a<?= $tabTopic('voice') ?> class="<?= $activeTab === 'voice' ? 'active' : '' ?> <?= isset($database[$selectedId]) ? '' : 'disabled' ?>" href="?tab=voice&amp;lokasi=<?= e($selectedId) ?>" <?= $activeTab === 'voice' ? 'aria-current="page"' : '' ?>><i data-lucide="audio-lines" aria-hidden="true"></i><span><small>Media</small>Voice Over</span><?= $tabFlag('voice') ?></a>
                <a<?= $tabTopic('video') ?> class="<?= $activeTab === 'video' ? 'active' : '' ?> <?= isset($detectedTours[$selectedId]) ? '' : 'disabled' ?>" href="?tab=video&amp;lokasi=<?= e($selectedId) ?>" <?= $activeTab === 'video' ? 'aria-current="page"' : '' ?>><i data-lucide="video" aria-hidden="true"></i><span><small>Media</small>Video</span><?= $tabFlag('video') ?></a>
                <a<?= $tabTopic('audit') ?> class="<?= $locTab === 'panorama' ? 'active' : '' ?> <?= isset($detectedTours[$selectedId]) ? '' : 'disabled' ?>" href="?tab=panorama&amp;lokasi=<?= e($selectedId) ?>" <?= $locTab === 'panorama' ? 'aria-current="page"' : '' ?> title="Editor Panorama (tur asli), daftar panorama &amp; hotspot pano.xml, dan URL Lokasi"><i data-lucide="rotate-3d" aria-hidden="true"></i><span><small>Panorama</small>Panorama Editor</span><?= $tabFlag('audit') ?></a>
                <a class="<?= $locTab === 'terjemahan' ? 'active' : '' ?> <?= isset($detectedTours[$selectedId]) ? '' : 'disabled' ?>" href="?tab=terjemahan&amp;lokasi=<?= e($selectedId) ?>" <?= $locTab === 'terjemahan' ? 'aria-current="page"' : '' ?>><i data-lucide="languages" aria-hidden="true"></i><span><small>Konten</small>Terjemahan</span></a>
                <a<?= $tabTopic('object') ?> class="<?= $activeTab === 'object' ? 'active' : '' ?> <?= isset($database[$selectedId]) ? '' : 'disabled' ?>" href="?tab=object&amp;lokasi=<?= e($selectedId) ?>" <?= $activeTab === 'object' ? 'aria-current="page"' : '' ?>><i data-lucide="scan-search" aria-hidden="true"></i><span><small>Konten</small>Object Informasi</span><?= $tabFlag('object') ?></a>
                <a class="<?= $activeTab === 'kalibrasi' ? 'active' : '' ?> <?= isset($detectedTours[$selectedId]) ? '' : 'disabled' ?>" href="?tab=kalibrasi&amp;lokasi=<?= e($selectedId) ?>" <?= $activeTab === 'kalibrasi' ? 'aria-current="page"' : '' ?>><i data-lucide="crosshair" aria-hidden="true"></i><span><small>Panorama</small>Kalibrasi</span></a>
                <a class="location-tab-project <?= $activeTab === 'skin' ? 'active' : '' ?>" href="?tab=skin&amp;lokasi=<?= e($selectedId) ?>" <?= $activeTab === 'skin' ? 'aria-current="page"' : '' ?>><i data-lucide="panel-top" aria-hidden="true"></i><span><small>Project</small>Template Skin</span></a>
            </nav>
            <?php if ($selectedId !== 'baru' && isset($detectedTours[$selectedId])): ?><a class="location-local-tour" href="<?= e(projectUrl(trim($detectedTours[$selectedId]['path'], '/') . '/')) ?>" target="_blank" rel="noopener"><i data-lucide="external-link" aria-hidden="true"></i><span>Kunjungi tur lokal</span></a><?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (is_array($selectedPinningInfo ?? null) && !empty($selectedPinningInfo['hasChange'])): ?>
            <div class="memory-banner is-pinning pin-banner" id="hsPinningBanner" role="status">
                <div class="pin-banner-main">
                    <span class="pin-banner-icon" aria-hidden="true"><i data-lucide="triangle-alert"></i></span>
                    <div class="pin-banner-text">
                        <strong>Ada export baru dari Pano2VR</strong>
                        <p>Perbarui <b>Smart Hub</b>, lalu jalankan <b>Optimasi Loading</b> agar skin dan pemutar tur kembali sesuai. Video 360, Objek Info, dan URL Lokasi tetap aman.</p>
                        <?php $pinParts = array_values(array_filter(array_map('trim', explode(' · ', (string) $selectedPinningInfo['summaryText'])))); if ($pinParts !== []): ?><ul class="pin-banner-chips" aria-label="Yang berubah"><?php foreach ($pinParts as $pinPart): ?><li><?= e($pinPart) ?></li><?php endforeach; ?></ul><?php endif; ?>
                    </div>
                </div>
                <div class="pin-banner-actions">
                    <a class="pin-btn is-primary" href="?tab=smart"><i data-lucide="refresh-cw" aria-hidden="true"></i>Update Smart Hub</a>
                    <a class="pin-btn" href="?tab=loading"><i data-lucide="zap" aria-hidden="true"></i>Optimasi Loading</a>
                    <?php if (!empty($selectedPinningInfo['canRestoreOld'])): ?>
                        <?php if ($activeTab === 'audit'): ?>
                            <button type="button" class="pin-btn" id="hsPinningOpenLoad"><i data-lucide="history" aria-hidden="true"></i>Pulihkan posisi lama (<?= (int) $selectedPinningInfo['differ'] ?>)</button>
                        <?php else: ?>
                            <a class="pin-btn" href="?tab=audit&amp;lokasi=<?= e($selectedId) ?>&amp;open=hsload"><i data-lucide="history" aria-hidden="true"></i>Pulihkan posisi lama (<?= (int) $selectedPinningInfo['differ'] ?>)</a>
                        <?php endif; ?>
                    <?php endif; ?>
                    <button type="button" class="pin-btn is-ghost" id="hsPinningIgnore" title="Tandai sudah dicek; banner ini tidak muncul lagi sampai ada export baru">Abaikan</button>
                </div>
            </div>
            <script>
            (() => {
                const banner = document.getElementById('hsPinningBanner'); if (!banner) return;
                document.getElementById('hsPinningOpenLoad')?.addEventListener('click', () => document.getElementById('hsLoadBtn')?.click());
                document.getElementById('hsPinningIgnore')?.addEventListener('click', async () => {
                    const btns = banner.querySelectorAll('button, a'); btns.forEach(b => { b.disabled = true; });
                    try {
                        const res = await fetch('hotspot-load.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf: <?= json_encode($_SESSION['cms_csrf']) ?>, id_lokasi: <?= json_encode($selectedId) ?>, mode: 'ignore' }) });
                        const data = await res.json();
                        if (!res.ok || !data.success) throw new Error(data.message || 'Gagal mengabaikan.');
                        banner.classList.add('is-done');
                        banner.querySelector('.pin-banner-text strong').textContent = '\u2713 ' + data.message;
                        document.querySelector('[data-pinning-chip=' + JSON.stringify(<?= json_encode($selectedId) ?>) + ']')?.remove();
                        document.querySelectorAll('#hsLoadBtn .oi-load-count').forEach(el => { el.hidden = true; el.textContent = ''; });
                        document.getElementById('hsLoadBtn')?.classList.remove('has-missing');
                        setTimeout(() => banner.remove(), 900);
                    } catch (err) {
                        window.cmsToast?.('Gagal: ' + err.message, 'error');
                        btns.forEach(b => { b.disabled = false; });
                    }
                });
            })();
            </script>
            <?php endif; ?>
    <?php endif; ?>

    <?php if (in_array($activeTab, ['languages', 'translations'], true)): ?>
        <nav class="language-section-tabs" aria-label="Menu bahasa dan terjemahan">
            <a class="<?= $activeTab === 'languages' ? 'active' : '' ?>" href="?tab=languages">Manajemen Bahasa</a>
            <a class="<?= $activeTab === 'translations' ? 'active' : '' ?>" href="?tab=translations">Translation Center</a>
        </nav>
    <?php endif; ?>

    <?php if ($activeTab === 'dashboard'): ?>
        <?php $completeTours = count(array_filter($dashboardTours, static fn(array $tour): bool => $tour['data_complete'])); $builtTours = count(array_filter($dashboardTours, static fn(array $tour): bool => $tour['bundle_built'])); $implementedTours = count(array_filter($dashboardTours, static fn(array $tour): bool => $tour['implemented'])); $totalPanorama = array_sum(array_map(static fn(array $tour): int => (int) ($tour['panoramas'] ?? 0), $dashboardTours)); $builtPanorama = array_sum(array_map(static fn(array $tour): int => $tour['bundle_built'] ? (int) ($tour['panoramas'] ?? 0) : 0, $dashboardTours)); ?>
        <section class="dashboard" aria-labelledby="dashboardTitle">
            <div class="dashboard-intro"><div><span class="eyebrow">OVERVIEW</span><h2 id="dashboardTitle">Dashboard Produksi</h2><p>Pantau kesiapan konten dan kelola seluruh lokasi virtual tour dari satu tempat.</p><?php if (!empty($newLocationIds)): $scopeQs = static fn(string $scope): string => '?' . http_build_query(array_merge($_GET, ['scope' => $scope])); ?><div class="loc-scope" role="group" aria-label="Lingkup lokasi" style="display:inline-flex;gap:2px;padding:2px;border-radius:999px;background:rgba(127,127,127,.15);font-size:12px"><a href="<?= e($scopeQs('semua')) ?>" style="padding:3px 10px;border-radius:999px;text-decoration:none;<?= $locationScope === 'semua' ? 'background:#6d3fc7;color:#fff' : 'color:inherit' ?>">Semua</a><a href="<?= e($scopeQs('baru')) ?>" style="padding:3px 10px;border-radius:999px;text-decoration:none;<?= $locationScope === 'baru' ? 'background:#6d3fc7;color:#fff' : 'color:inherit' ?>">Baru (<?= count($newLocationIds) ?>)</a></div><?php endif; ?></div><a href="?tab=lokasi&lokasi=baru"><span aria-hidden="true">＋</span> Buat Lokasi Baru</a></div>
            <?php
            $unoptList = [];
            foreach ($dashboardTours as $dt) {
                $tp = rtrim(str_replace('\\', '/', (string) ($dt['path'] ?? '')), '/');
                if ($tp === '' || !is_file($tp . '/index.html') || !is_file($tp . '/pano.xml')) continue;
                $h = (string) @file_get_contents($tp . '/index.html');
                $x = (string) @file_get_contents($tp . '/pano.xml');
                $p = is_file($tp . '/pano2vr_player.js') ? (string) @file_get_contents($tp . '/pano2vr_player.js') : '__p2vrVram2';
                $miss = [];
                if (!str_contains($p, '__p2vrVram2')) $miss[] = 'pano2vr_player.js';
                if (!preg_match('/rel="preload"[^>]*href="pano\.xml\?ts=/i', $h) || preg_match('/pano\.xml\?ts=["\']\s*\+\s*Date\.now\(\)/', $h)) $miss[] = 'index.html';
                if (!str_contains($x, 'delay="previewtrack"') || preg_match('/levelbias="0\.400"/', $x)) $miss[] = 'pano.xml';
                if ($miss) $unoptList[] = ['name' => (string) ($dt['name'] ?? $dt['id']), 'miss' => $miss];
            }
            if ($unoptList):
                $sampleNames = array_map(static fn(array $u): string => $u['name'] . ' (' . implode(', ', $u['miss']) . ')', array_slice($unoptList, 0, 5));
                $moreCount = count($unoptList) - count($sampleNames);
            ?>
            <div class="card" role="alert" style="margin:0 0 16px;padding:14px 18px;border:1px solid #f59e0b;background:rgba(245,158,11,.10);display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap">
                <div style="min-width:0;flex:1">
                    <strong style="color:#b45309;display:block;margin-bottom:4px">⚠ <?= count($unoptList) ?> lokasi belum dioptimasi / tertimpa hasil export Pano2VR</strong>
                    <div style="font-size:13px;opacity:.9;line-height:1.45">Perlu dioptimasi ulang agar VRAM pool, 144Hz smooth drag, dan preload tetap aktif: <?= e(implode(' · ', $sampleNames)) ?><?= $moreCount > 0 ? ' · +' . $moreCount . ' lokasi lainnya' : '' ?>.</div>
                </div>
                <a href="?tab=loading" style="flex:none;padding:9px 16px;border-radius:10px;background:#d97706;color:#fff;font-weight:700;font-size:13px;text-decoration:none;white-space:nowrap">⚡ Optimasi Sekarang</a>
            </div>
            <?php endif; ?>
            <div class="dashboard-summary">
                <article class="card"><i aria-hidden="true"><span data-lucide="map-pin"></span></i><div><span>Total lokasi</span><strong><?= count($dashboardTours) ?></strong><small>Folder tur terdeteksi</small></div></article>
                <article class="card"><i aria-hidden="true"><span data-lucide="image"></span></i><div><span>Total panorama</span><strong><?= $totalPanorama ?></strong><small><?= $builtPanorama ?> panorama sudah dibangun</small></div></article>
                <?php $oiOffNote = 'Tidak aktif: tidak dipakai di tur, hanya data pendukung untuk AI Guide Node.'; $oiActiveTotal = count(array_filter($inventoryObjects ?? [], static fn(array $r): bool => !empty($r['active']))); $oiOffTotal = count($inventoryObjects ?? []) - $oiActiveTotal; ?>
                <article class="card"><i aria-hidden="true"><span data-lucide="info"></span></i><div><span>Object Informasi <em class="oi-sub">aktif</em></span><strong><?= $oiActiveTotal ?></strong><?php if ($oiOffTotal > 0): ?><small class="oi-off-line"><b><?= $oiOffTotal ?></b> tidak aktif<button type="button" class="oi-info" data-oi-note="<?= e($oiOffNote) ?>" title="<?= e($oiOffNote) ?>" aria-label="Info: <?= e($oiOffNote) ?>"><span data-lucide="info"></span></button></small><?php endif; ?><small><a href="?tab=inventaris">Lihat daftar</a></small></div></article>
                <article class="card"><i aria-hidden="true"><span data-lucide="circle-play"></span></i><div><span>Video 360<?php if ($video360Split !== null): ?> <em class="oi-sub"><?= $locationScope === 'baru' ? count($newLocationIds) . ' lokasi baru' : 'semua lokasi' ?></em><?php endif; ?></span><strong><?= count($inventoryVideos ?? []) ?></strong><?php if ($video360Split !== null): ?><small class="v360-split"><span<?= $locationScope === 'semua' ? ' class="on"' : '' ?>>Semua <b><?= $video360Split['semua'] ?></b></span><span<?= $locationScope === 'baru' ? ' class="on"' : '' ?>><?= count($newLocationIds) ?> lokasi baru <b><?= $video360Split['baru'] ?></b></span><span>Lokasi lama <b><?= $video360Split['lama'] ?></b></span></small><?php endif; ?><small><a href="?tab=inventaris&jenis=video360">Lihat daftar</a></small></div></article>
                <article class="card"><i aria-hidden="true"><span data-lucide="package-check"></span></i><div><span>Panorama dibangun</span><strong><?= $builtPanorama ?></strong><small><?= $builtTours ?> lokasi bundle · <?= $implementedTours ?> implementasi</small></div></article>
                <article class="card"><i aria-hidden="true"><span data-lucide="circle-check"></span></i><div><span>Data lengkap</span><strong><?= $completeTours ?></strong><small>Profil Smart Kit lengkap</small></div></article>
            </div>
            <section class="card dashboard-list">
                <div class="dashboard-heading"><div><h2>Daftar Produksi Virtual Tour</h2><p>Status dan kategori bersumber dari paket Smart Kit setiap lokasi.</p></div><div class="dashboard-controls"><label><span>Cari lokasi</span><input type="search" id="dashboardSearch" placeholder="Nama, ID, atau kategori…"></label><label><span>Status data</span><select id="dashboardFilter"><option value="all">Semua status</option><option value="incomplete">Belum lengkap</option><option value="complete">Data lengkap</option><option value="pinning">Export baru (wajib update)</option></select></label></div></div>
                <?php $dashboardCategories = []; foreach ($dashboardTours as $item) { $dashboardCategories[$item['category']] = $item['category_label']; } asort($dashboardCategories, SORT_NATURAL | SORT_FLAG_CASE); ?>
                <nav class="dashboard-category-tabs" aria-label="Kategori lokasi Smart Kit">
                    <button type="button" class="active" data-dashboard-category="all" aria-pressed="true">Semua <span><?= count($dashboardTours) ?></span></button>
                    <?php foreach ($dashboardCategories as $category => $label): $categoryCount = count(array_filter($dashboardTours, static fn(array $item): bool => $item['category'] === $category)); ?>
                        <button type="button" data-dashboard-category="<?= e($category) ?>" aria-pressed="false"><?= e($label) ?> <span><?= $categoryCount ?></span></button>
                    <?php endforeach; ?>
                </nav>
                <div class="bulk-toolbar"><label><input type="checkbox" id="bulkSelectVisible"> Pilih yang tampil</label><strong id="bulkSelectedCount">0 lokasi dipilih</strong><div><button type="button" class="bulk-production-button" id="runBulkProduction">▶ Bulk Production</button><button type="button" id="openBulkEdit">✎ Bulk Edit</button><button type="button" data-bulk-action="translate">✦ Auto Translate</button><button type="button" data-bulk-action="voice">♫ Generate Voice</button><button type="button" data-bulk-action="health">♡ Health Check</button><button type="button" class="audit-all" id="openAuditAll">Audit Semua</button></div></div>
                <div class="bulk-progress" id="bulkProgress" data-cms-toast hidden></div>
                <div class="bulk-production-results" id="bulkProductionResults" hidden aria-live="polite"></div>
                <div class="dashboard-table-wrap"><table class="dashboard-table"><thead><tr><th class="select-column"></th><th>Lokasi</th><th>Kategori Smart Kit</th><th>Panorama</th><th>OI</th><th>Video 360</th><th>Kelengkapan data</th><th>Bundle</th><th>Implementasi</th><th>URL Local</th><th>URL Deploy</th><th class="dashboard-actions-column">Aksi</th></tr></thead><tbody id="tourStatusList">
                    <?php foreach ($dashboardTours as $tour): ?><tr class="tour-status-card" data-href="?tab=lokasi&lokasi=<?= e($tour['id']) ?>" title="Buka halaman <?= e($tour['name']) ?>" data-location-id="<?= e($tour['id']) ?>" data-dashboard-category-row="<?= e($tour['category']) ?>" data-dashboard-name="<?= e($tour['search_text']) ?>" data-dashboard-score="<?= $tour['score'] ?>" data-dashboard-pinning="<?= !empty($tour['pinning_changed']) ? '1' : '0' ?>">
                        <td class="select-column"><input type="checkbox" class="bulk-location" value="<?= e($tour['id']) ?>" aria-label="Pilih <?= e($tour['name']) ?>"></td><td><a class="dashboard-tour-link" href="?tab=lokasi&lokasi=<?= e($tour['id']) ?>"><strong><?= e($tour['name']) ?></strong><small><?= e($tour['id']) ?></small><?php if (!empty($tour['pinning_changed'])): ?><span class="pinning-pill" title="<?= e('Export baru Pano2VR — wajib update Smart Hub & Optimasi Loading (' . ($tour['pinning_summary'] ?: 'pano.xml berubah') . ')') ?>">Export baru · Wajib update</span><?php endif; ?></a></td><td><span class="smartkit-category"><?= e($tour['category_label']) ?></span></td><td><b class="dashboard-count"><?= (int) ($tour['panoramas'] ?? 0) ?></b></td><td><b class="dashboard-count"><?= (int) ($tour['oi_count'] ?? 0) ?></b><?php if ((int) ($tour['oi_off_count'] ?? 0) > 0): ?><small class="oi-off-inline" title="<?= e('Tidak aktif: tidak dipakai di tur, hanya data pendukung untuk AI Guide Node.') ?>">+<?= (int) $tour['oi_off_count'] ?> tidak aktif</small><?php endif; ?></td><td><b class="dashboard-count"><?= (int) ($tour['video360_count'] ?? 0) ?></b></td><td><span class="table-progress"><i style="--progress:<?= $tour['score'] ?>%"></i><b><?= $tour['score'] ?>%</b></span></td>
                        <td><span class="readiness-indicator <?= $tour['bundle_built'] ? 'is-ready' : 'is-pending' ?>" title="<?= $tour['bundle_built'] ? 'Bundle Smart Kit sudah dibuat' : 'Bundle Smart Kit belum dibuat' ?>"><i data-lucide="<?= $tour['bundle_built'] ? 'check' : 'minus' ?>" aria-hidden="true"></i></span></td><td><span class="readiness-indicator <?= $tour['implemented'] ? 'is-ready' : 'is-pending' ?>" title="<?= $tour['implemented'] ? 'Smart Kit sudah diterapkan' : 'Smart Kit belum diterapkan' ?>"><i data-lucide="<?= $tour['implemented'] ? 'check' : 'minus' ?>" aria-hidden="true"></i></span></td>
                        <td><div class="dashboard-preview-links"><button type="button" data-tour-preview="<?= e($tour['local_url']) ?>" data-preview-title="<?= e($tour['name']) ?> · Local">Preview</button></div></td><td><div class="dashboard-preview-links"><button type="button" data-tour-preview="<?= e($tour['deploy_url']) ?>" data-preview-title="<?= e($tour['name']) ?> · Deploy">Preview</button></div></td><td class="dashboard-actions-column"><div class="dashboard-row-actions"><button type="button" data-open-location="<?= e($tour['path']) ?>" title="Buka folder di File Explorer"><i data-lucide="folder-open" aria-hidden="true"></i></button><button type="button" data-zip-location="<?= e($tour['id']) ?>" data-zip-path="<?= e($tour['path']) ?>" data-zip-score="<?= e($tour['score']) ?>" title="ZIP semua isi lokasi"><span>ZIP</span></button><a class="dashboard-manage" href="?tab=lokasi&lokasi=<?= e($tour['id']) ?>">Kelola</a></div></td>
                    </tr><?php endforeach; ?>
                    <tr id="dashboardEmpty" hidden><td colspan="12" class="dashboard-empty">Tidak ada lokasi pada kategori atau filter ini.</td></tr>
                </tbody></table></div>
            </section>
            <div class="tour-preview-modal" id="tourPreviewModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="tourPreviewTitle">
                <div class="tour-preview-backdrop" data-close-tour-preview></div>
                <div class="tour-preview-dialog" id="tourPreviewDialog">
                    <div class="tour-preview-heading"><div><strong id="tourPreviewTitle">Preview Virtual Tour</strong><small id="tourPreviewDevice">Laptop HD · viewport 1366 × 768 px</small></div><div class="tour-preview-heading-actions"><div class="tour-device-switch" role="group" aria-label="Ukuran preview"><button type="button" data-tour-device="desktop-fhd">Desktop FHD</button><button type="button" class="active" data-tour-device="laptop-hd">Laptop HD</button><button type="button" data-tour-device="desktop-small">Desktop 1280</button><button type="button" data-tour-device="iphone">iPhone</button><button type="button" data-tour-device="android">Android</button><button type="button" data-tour-device="mobile-small">HP Kecil</button></div><a id="tourPreviewExternal" href="#" target="_blank" rel="noopener">Buka tab baru ↗</a><button type="button" class="tour-preview-close" data-close-tour-preview aria-label="Tutup preview">×</button></div></div>
                    <div class="tour-preview-canvas" id="tourPreviewCanvas"><div class="tour-device-mockup" id="tourDeviceMockup"><iframe id="tourPreviewFrame" title="Preview Virtual Tour" allow="fullscreen; autoplay" allowfullscreen></iframe></div></div>
                </div>
            </div>
            <div class="bulk-edit-modal" id="bulkEditModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="bulkEditTitle">
                <div class="bulk-edit-backdrop" data-close-bulk-edit></div><div class="bulk-edit-dialog"><header><div><strong id="bulkEditTitle">Bulk Edit Lokasi</strong><small id="bulkEditSelection">0 lokasi dipilih</small></div><button type="button" data-close-bulk-edit aria-label="Tutup">×</button></header>
                    <p class="bulk-edit-notice">Setiap field default-nya <b>Jangan ubah</b>. Nilai lama dan seluruh data bahasa tetap dipertahankan.</p>
                    <div class="bulk-edit-fields">
                        <input type="hidden" id="bulkCategoryMode" value="keep"><input type="hidden" id="bulkCategoryValue" value="uncategorized">
                        <label><span>Status has_drone</span><select id="bulkDroneStatusMode"><option value="keep">Jangan ubah</option><option value="set_true">Aktifkan</option><option value="set_false">Nonaktifkan</option></select></label>
                        <label><span>Node drone</span><select id="bulkDroneNodeMode"><option value="keep">Jangan ubah</option><option value="set">Ganti node menjadi…</option><option value="clear">Kosongkan node secara eksplisit</option></select><input id="bulkDroneNodeValue" maxlength="200" placeholder="Node ID / Custom Node ID" disabled><small>Node hanya dapat dikosongkan melalui pilihan “Kosongkan” agar tidak terhapus tanpa sengaja.</small></label>
                    </div>
                    <div class="bulk-edit-error" id="bulkEditError" hidden></div><div class="bulk-edit-results" id="bulkEditResults" hidden></div>
                    <footer><button type="button" data-close-bulk-edit>Batal</button><button type="button" class="save" id="applyBulkEdit">Terapkan perubahan</button></footer>
                </div>
            </div>
            <div class="audit-all-modal" id="auditAllModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="auditAllTitle">
                <div class="audit-all-backdrop" data-close-audit-all></div><div class="audit-all-dialog"><header><div><strong id="auditAllTitle">Audit Semua Lokasi</strong><small>Ringkasan komponen yang masih perlu dilengkapi</small></div><button type="button" data-close-audit-all>×</button></header><div class="audit-all-controls"><input type="search" id="auditAllSearch" placeholder="Cari lokasi atau masalah…"><select id="auditAllFilter"><option value="all">Semua lokasi</option><option value="incomplete">Hanya bermasalah</option><option value="complete">Sudah lengkap</option></select></div><div class="audit-all-list" id="auditAllList"></div></div>
            </div>
            <div class="asset-detail-modal" id="assetDetailModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="assetDetailTitle">
                <div class="asset-detail-backdrop" data-close-asset-detail></div>
                <div class="asset-detail-dialog">
                    <div class="asset-detail-heading"><div><strong id="assetDetailTitle">Ukuran Aset</strong><small id="assetDetailSubtitle"></small></div><button type="button" data-close-asset-detail aria-label="Tutup detail aset">×</button></div>
                    <div class="asset-total-card"><span>Total ukuran tour</span><strong id="assetDetailTotal">0 MB</strong></div>
                    <div class="asset-detail-content"><h3>Aset yang disarankan untuk dioptimasi</h3><div id="assetDetailList"></div></div>
                </div>
            </div>
            <div class="health-detail-modal" id="healthDetailModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="healthDetailTitle">
                <div class="health-detail-backdrop" data-close-health-detail></div>
                <div class="health-detail-dialog">
                    <div class="health-detail-heading"><div><strong id="healthDetailTitle">Health Check Deploy</strong><small id="healthDetailSubtitle"></small></div><button type="button" data-close-health-detail aria-label="Tutup hasil health check">×</button></div>
                    <div id="healthDetailSummary" class="health-detail-summary"></div>
                    <div id="healthDetailList" class="health-detail-list"></div>
                </div>
            </div>
            <script>
            (() => {
                const root = document.currentScript.closest('.dashboard');
                const search = root.querySelector('#dashboardSearch');
                const status = root.querySelector('#dashboardFilter');
                const tabs = [...root.querySelectorAll('[data-dashboard-category]')];
                const rows = [...root.querySelectorAll('.tour-status-card')];
                const empty = root.querySelector('#dashboardEmpty');
                let category = 'all';
                const apply = () => {
                    const query = search.value.trim().toLocaleLowerCase('id');
                    let visible = 0;
                    rows.forEach(row => {
                        const score = Number(row.dataset.dashboardScore || 0);
                        const matchesCategory = category === 'all' || row.dataset.dashboardCategoryRow === category;
                        const matchesStatus = status.value === 'all' || (status.value === 'pinning' ? row.dataset.dashboardPinning === '1' : (status.value === 'complete' ? score === 100 : score < 100));
                        const matchesSearch = !query || (row.dataset.dashboardName || '').includes(query);
                        const show = matchesCategory && matchesStatus && matchesSearch;
                        row.hidden = !show;
                        row.style.display = show ? '' : 'none';
                        if (show) visible++;
                    });
                    empty.hidden = visible > 0;
                    empty.style.display = visible > 0 ? 'none' : '';
                };
                tabs.forEach(tab => tab.addEventListener('click', () => {
                    category = tab.dataset.dashboardCategory;
                    tabs.forEach(item => {
                        const active = item === tab;
                        item.classList.toggle('active', active);
                        item.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                    apply();
                }));
                search.addEventListener('input', apply);
                status.addEventListener('change', apply);
                // klik baris = buka halaman lokasi; kontrol di dalam baris tetap berfungsi sendiri
                rows.forEach(row => row.addEventListener('click', (event) => {
                    if (event.target.closest('input,button,a,select,label')) return;
                    if (row.dataset.href) window.location.href = row.dataset.href;
                }));
            })();
            </script>
        </section>
    <?php elseif ($activeTab === 'translations'): ?>
        <section class="translation-center" id="translationCenter">
            <section class="card section translation-center-hero"><div class="section-heading"><div><span class="step">TR</span><div><h2>Translation Center</h2><p>Kelola data CMS, seluruh pano.xml, data terjemahan generated skin.js, dan kamus konten Smart Kit per lokasi.</p></div></div><div class="translation-summary"><strong id="translationCompletion">…</strong><span id="translationCount">Memuat data</span></div></div>
                <nav class="translation-language-tabs" id="translationLanguageTabs"><?php foreach ($languageRegistry as $code => $language): ?><button type="button" data-language="<?= e($code) ?>" class="<?= $code === array_key_first($languageRegistry) ? 'active' : '' ?>"><span><?= e($language['flag'] ?? '🌐') ?></span><?= e($language['label']) ?><small data-language-badge>…</small></button><?php endforeach; ?></nav>
            </section>
            <section class="card translation-center-body">
                <div class="translation-toolbar"><input type="search" id="translationSearch" placeholder="Cari lokasi, teks sumber, atau terjemahan…"><select id="translationLocation"><option value="all">Semua lokasi</option><?php foreach ($sidebarLocations as $id => $location): ?><option value="<?= e($id) ?>"><?= e($location['bahasa']['id']['lokasi'] ?? humanizeLocationId($id)) ?></option><?php endforeach; ?></select><select id="translationSource"><option value="all">Semua sumber</option><option value="database">CMS location data</option><option value="pano">pano.xml</option><option value="skin">skin.js generated</option><option value="smartkit">Smart Kit (konten lokasi)</option></select><label class="translation-missing-toggle"><input type="checkbox" id="translationMissingOnly"> Hanya yang kosong</label></div>
                <div class="translation-source-counts" id="translationSourceCounts"></div>
                <div class="translation-list-head"><label><input type="checkbox" id="translationSelectAll"> Pilih yang tampil</label><span id="translationVisibleCount"></span></div>
                <div class="translation-center-list" id="translationCenterList"><div class="translation-center-loading">Memindai seluruh data terjemahan…</div></div>
                <div class="translation-pagination"><button type="button" id="translationPrevious">← Sebelumnya</button><span id="translationPage"></span><button type="button" id="translationNext">Berikutnya →</button></div>
            </section>
            <div class="translation-save-bar"><span id="translationProgress" data-cms-toast>Centang field yang ingin disimpan.</span><div class="translation-save-actions"><button type="button" class="translation-auto-fill" id="autoTranslateVisible" title="Isi terjemahan mesin untuk field kosong yang sedang tampil, lalu centang; periksa dulu sebelum menyimpan">Terjemahkan otomatis yang kosong</button><button type="button" class="save" id="saveTranslations">Simpan Terpilih</button></div></div>
        </section>
    <?php elseif ($activeTab === 'lokasi'): ?>
        <?php // Folder tur yang belum tercatat di global-database.js: isian form hanya nilai bawaan, jadi tombol Simpan tetap aktif untuk mendaftarkannya. ?>
        <form method="post" class="editor location-editor"<?= isset($database[$selectedId]) ? '' : ' data-new-record' ?>>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>">
            <input type="hidden" name="original_id" value="<?= e($selectedId === 'baru' ? '' : $selectedId) ?>">

            <section class="card section loc-data">
                <div class="section-heading"><div><span class="step">01</span><h2>Data lokasi</h2></div><p>Disimpan ke global-database.js</p></div>
                <div class="grid two">
                    <div class="loc-sub loc-id">
                        <div class="loc-sub-head"><div><strong>ID lokasi</strong><small>Nama unik lokasi (huruf, angka, - dan _). Dipakai sebagai nama folder dan alamat tur.</small></div></div>
                        <label class="loc-id-field"><span class="sr-only">ID lokasi</span><input required name="id_lokasi" pattern="[A-Za-z0-9_-]+" value="<?= e((string) ($selected['id_lokasi'] ?? $selectedId)) ?>" placeholder="contoh: monumennasional"<?= isset($detectedTours[$selectedId]) ? ' data-tour-folder="' . e($selectedId) . '"' : '' ?>></label>
                        <?php if (isset($detectedTours[$selectedId])): ?>
                            <p class="loc-id-warning" id="locIdWarning" role="status" hidden>Saat disimpan, ID diganti dari <code><?= e($selectedId) ?></code> ke <code data-new-id></code>. Folder tur, proyek Pano2VR, Voice Over, Object Informasi, URL Lokasi, Smart Kit, dan data CMS lain ikut dipindah, dan alamat tur berubah menjadi <code>/<span data-new-id></span>/</code>. Tutup dulu Pano2VR atau program lain yang membuka folder tur ini.</p>
                            <script>
                            (() => {
                                const input = document.querySelector('[name="id_lokasi"][data-tour-folder]'), note = document.getElementById('locIdWarning');
                                const check = () => { const v = input.value.trim(); note.hidden = v === input.dataset.tourFolder; note.querySelectorAll('[data-new-id]').forEach(el => { el.textContent = v; }); };
                                input.addEventListener('input', check); input.form?.addEventListener('reset', () => requestAnimationFrame(check)); check();
                            })();
                            </script>
                        <?php endif; ?>
                    </div>
                    <?php
                        $dronePanoramaMap = [];
                        foreach ($selectedPanoramas as $dronePanorama) $dronePanoramaMap[(string) $dronePanorama['value']] = ['title' => (string) ($dronePanorama['title'] !== '' ? $dronePanorama['title'] : $dronePanorama['nodeId']), 'node' => (string) $dronePanorama['nodeId'], 'thumb' => (string) $dronePanorama['thumbnail']];
                        $droneOn = !empty($selected['has_drone']);
                        $droneHotspotTotal = isset($detectedTours[$selectedId]) ? tourDroneHotspotCount($projectRoot, $detectedTours[$selectedId]) : 0;
                    ?>
                    <div class="loc-sub drone-block<?= $droneOn ? '' : ' is-off' ?>" id="droneBlock" data-hotspots="<?= (int) $droneHotspotTotal ?>" data-panoramas="<?= e(json_encode($dronePanoramaMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                        <div class="drone-head loc-sub-head">
                            <div><strong>Drone</strong><small>Panorama udara yang dibuka saat ikon drone ditekan di tur, beserta arah pandang awalnya. Saat Anda menyimpan, arah ini ikut diterapkan ke hotspot drone di tur.</small></div>
                            <div class="drone-head-side"><span class="drone-status" id="droneStatus" role="status" hidden></span>
                            <label class="drone-switch"><span class="drone-switch-text" id="droneSwitchText"><?= $droneOn ? 'Aktif' : 'Nonaktif' ?></span><span class="toggle-control"><input type="checkbox" name="has_drone" value="1" aria-label="Aktifkan fitur drone" <?= $droneOn ? 'checked' : '' ?>><i aria-hidden="true"></i></span></label></div>
                        </div>
                        <p class="drone-notice" id="droneNotice" hidden></p>
                        <div class="drone-body">
                            <button type="button" class="drone-thumb" id="droneThumb" aria-label="Lihat pratinjau panorama drone" title="Klik untuk pratinjau" disabled><img alt="" hidden><span class="drone-thumb-zoom" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg></span><span class="drone-thumb-empty"><svg viewBox="0 0 24 24"><path d="M8 8l8 8M16 8l-8 8"/><circle cx="6" cy="6" r="2.6"/><circle cx="18" cy="6" r="2.6"/><circle cx="6" cy="18" r="2.6"/><circle cx="18" cy="18" r="2.6"/><rect x="9.5" y="9.5" width="5" height="5" rx="1.4"/></svg></span></button>
                            <div class="drone-info">
                                <b id="droneTitle">Belum ada panorama drone</b>
                                <div class="drone-node"><span>Node</span><input id="droneInput" name="drone" value="<?= e((string) ($selected['drone'] ?? '')) ?>" placeholder="Node ID / Custom Node ID" aria-label="Node ID atau Custom Node ID panorama drone"></div>
                                <div class="drone-chips" id="droneChips"></div>
                            </div>
                            <div class="drone-actions">
                                <button type="button" class="drone-btn" id="openPanoramaPicker" onclick="const modal=document.getElementById('panoramaModal');if(modal){modal.classList.add('open');modal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="14" rx="2"/><path d="m3 15 5-5 4 4 3-3 6 6"/></svg>Ganti panorama</button>
                                <button type="button" class="drone-btn is-primary" id="droneSetView"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 3v4M12 17v4M3 12h4M17 12h4"/></svg>Atur arah pandang</button>
                            </div>
                        </div>
                        <input type="hidden" id="dronePan" name="drone_pan" value="<?= e($selected['drone_pan'] ?? 0) ?>"><input type="hidden" id="droneTilt" name="drone_tilt" value="<?= e($selected['drone_tilt'] ?? 0) ?>"><input type="hidden" id="droneFov" name="drone_fov" value="<?= e($selected['drone_fov'] ?? 70) ?>">
                        <small id="droneViewSummary" hidden>Target view: pan <?= e($selected['drone_pan'] ?? 0) ?>° · tilt <?= e($selected['drone_tilt'] ?? 0) ?>° · FoV <?= e($selected['drone_fov'] ?? 70) ?>°</small>
                        <script>
                        (() => {
                            const block = document.getElementById('droneBlock'); if (!block) return;
                            const map = JSON.parse(block.dataset.panoramas || '{}'), input = document.getElementById('droneInput'), toggle = block.querySelector('input[name="has_drone"]');
                            const statusPill = document.getElementById('droneStatus'), notice = document.getElementById('droneNotice'), hotspotTotal = Number(block.dataset.hotspots || 0);
                            const title = document.getElementById('droneTitle'), image = block.querySelector('.drone-thumb img'), chips = document.getElementById('droneChips'), switchText = document.getElementById('droneSwitchText'), setView = document.getElementById('droneSetView');
                            const thumbButton = document.getElementById('droneThumb'), num = id => Number(document.getElementById(id)?.value || 0);
                            // klik gambar = pratinjau besar (hanya melihat, tidak mengubah apa pun)
                            const lightbox = (() => {
                                let box = document.getElementById('cmsLightbox');
                                if (!box) {
                                    box = document.createElement('div'); box.id = 'cmsLightbox'; box.className = 'cms-lightbox'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-hidden', 'true');
                                    box.innerHTML = '<figure><button type="button" class="cms-lightbox-close" aria-label="Tutup pratinjau">\u00d7</button><img alt=""><figcaption></figcaption></figure>';
                                    document.body.append(box);
                                    const close = () => { box.classList.remove('open'); box.setAttribute('aria-hidden', 'true'); };
                                    box.addEventListener('click', event => { if (event.target === box || event.target.closest('.cms-lightbox-close')) close(); });
                                    document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
                                }
                                return box;
                            })();
                            thumbButton.addEventListener('click', () => {
                                const value = input.value.trim(), panorama = map[value]; if (!panorama || !panorama.thumb) return;
                                lightbox.querySelector('img').src = panorama.thumb; lightbox.querySelector('img').alt = panorama.title;
                                lightbox.querySelector('figcaption').innerHTML = '<b></b><span></span>';
                                lightbox.querySelector('figcaption b').textContent = panorama.title;
                                lightbox.querySelector('figcaption span').textContent = 'Node ' + panorama.node + ' \u00b7 Pan ' + num('dronePan').toFixed(1) + '\u00b0 \u00b7 Tilt ' + num('droneTilt').toFixed(1) + '\u00b0 \u00b7 FoV ' + num('droneFov').toFixed(1) + '\u00b0';
                                lightbox.classList.add('open'); lightbox.setAttribute('aria-hidden', 'false');
                            });
                            const sync = () => {
                                const value = input.value.trim(), panorama = map[value];
                                block.classList.toggle('is-empty', value === ''); block.classList.toggle('is-off', !toggle.checked); switchText.textContent = toggle.checked ? 'Aktif' : 'Nonaktif';
                                title.textContent = panorama ? panorama.title : (value === '' ? 'Belum ada panorama drone' : 'Panorama tidak ada di daftar tur');
                                if (panorama && panorama.thumb) { image.src = panorama.thumb; image.hidden = false; } else { image.hidden = true; image.removeAttribute('src'); }
                                chips.innerHTML = value === '' ? '' : '<span><i>Pan</i>' + num('dronePan').toFixed(1) + '\u00b0</span><span><i>Tilt</i>' + num('droneTilt').toFixed(1) + '\u00b0</span><span><i>FoV</i>' + num('droneFov').toFixed(1) + '\u00b0</span>';
                                setView.disabled = value === '' || !map[value];
                                thumbButton.disabled = !(panorama && panorama.thumb);
                                // Status pengaturan drone (sama dengan penilaian di daftar Lokasi): beri tahu bila belum beres
                                const viewIsDefault = Math.abs(num('dronePan')) < .005 && Math.abs(num('droneTilt')) < .005 && [70, 100].includes(Math.round(num('droneFov')));
                                let state = 'ok', label = 'Siap dipakai', message = '';
                                if (!toggle.checked && hotspotTotal === 0) { state = 'idle'; label = 'Belum diatur'; message = 'Lokasi ini belum memakai drone. Nyalakan toggle Aktif bila tur punya panorama udara, lalu pilih panorama dan arah pandangnya.'; }
                                else if (value === '') { state = 'empty'; label = 'Belum diatur'; message = (hotspotTotal ? 'Tur ini punya ' + hotspotTotal + ' hotspot drone, tetapi panorama drone belum dipilih. ' : '') + 'Klik \u201cGanti panorama\u201d lalu \u201cAtur arah pandang\u201d.'; }
                                else if (!panorama) { state = 'empty'; label = 'Panorama tidak ditemukan'; message = 'Node \u201c' + value + '\u201d tidak ada di tur ini. Pilih ulang lewat \u201cGanti panorama\u201d.'; }
                                else if (!toggle.checked) { state = 'warn'; label = 'Belum diaktifkan'; message = 'Panorama drone sudah dipilih, tetapi tombol Aktif masih mati sehingga tur belum memakainya.'; }
                                else if (viewIsDefault) { state = 'warn'; label = 'Arah pandang belum diatur'; message = 'Klik \u201cAtur arah pandang\u201d agar drone terbuka menghadap area yang tepat.'; }
                                block.dataset.status = state;
                                statusPill.hidden = false; statusPill.className = 'drone-status is-' + state; statusPill.textContent = label;
                                notice.hidden = message === ''; notice.textContent = message; notice.className = 'drone-notice is-' + state;
                            };
                            input.addEventListener('input', sync); toggle.addEventListener('change', sync);
                            // "Atur arah pandang": buka pemilih lalu langsung masuk ke mode atur arah untuk panorama yang sudah dipilih
                            setView.addEventListener('click', () => {
                                openPanoramaPicker();
                                const option = Array.from(document.querySelectorAll('.panorama-option')).find(item => item.dataset.nodeValue === input.value.trim());
                                if (option) option.click();
                            });
                            sync();
                        })();
                        </script>
                    </div>
                    <?php
                        $tourStart = isset($detectedTours[$selectedId]) ? readTourStart($projectRoot, $detectedTours[$selectedId]) : null;
                        $startPanoramaMap = [];
                        foreach ($selectedPanoramas as $startPanorama) $startPanoramaMap[(string) $startPanorama['nodeId']] = ['title' => (string) ($startPanorama['title'] !== '' ? $startPanorama['title'] : $startPanorama['nodeId']), 'value' => (string) $startPanorama['value'], 'thumb' => (string) $startPanorama['thumbnail']];
                    ?>
                    <?php if ($tourStart !== null && $selectedPanoramas !== []): ?>
                    <div class="loc-sub drone-block start-block" id="startBlock" data-explicit="<?= $tourStart['explicit'] ? '1' : '0' ?>" data-panoramas="<?= e(json_encode($startPanoramaMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                        <div class="drone-head loc-sub-head">
                            <div><strong>Panorama awal</strong><small>Panorama yang pertama terbuka saat tur dimulai, beserta arah pandangnya. Terdeteksi dari pano.xml; pilihan baru ditulis ke pano.xml saat Anda menyimpan data lokasi.</small></div>
                            <div class="drone-head-side"><span class="drone-status" id="startStatus" role="status" hidden></span></div>
                        </div>
                        <p class="drone-notice" id="startNotice" hidden></p>
                        <div class="drone-body">
                            <button type="button" class="drone-thumb" id="startThumb" aria-label="Lihat pratinjau panorama awal" title="Klik untuk pratinjau" disabled><img alt="" hidden><span class="drone-thumb-zoom" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg></span><span class="drone-thumb-empty"><svg viewBox="0 0 24 24"><path d="M5 21V4"/><path d="M5 4h12l-2.5 4L17 12H5"/></svg></span></button>
                            <div class="drone-info">
                                <b id="startTitle">Belum ada panorama awal</b>
                                <div class="drone-node"><span>Node</span><input id="startInput" value="" readonly aria-label="Node panorama awal tur" tabindex="-1"></div>
                                <div class="drone-chips" id="startChips"></div>
                            </div>
                            <div class="drone-actions">
                                <button type="button" class="drone-btn" id="startPick"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="14" rx="2"/><path d="m3 15 5-5 4 4 3-3 6 6"/></svg>Ganti panorama</button>
                                <button type="button" class="drone-btn is-primary" id="startSetView"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 3v4M12 17v4M3 12h4M17 12h4"/></svg>Atur arah pandang</button>
                            </div>
                        </div>
                        <input type="hidden" id="startNode" name="start_node" value="<?= e($tourStart['node']) ?>"><input type="hidden" id="startPan" name="start_pan" value="<?= e(panoNumber((float) $tourStart['pan'])) ?>"><input type="hidden" id="startTilt" name="start_tilt" value="<?= e(panoNumber((float) $tourStart['tilt'])) ?>"><input type="hidden" id="startFov" name="start_fov" value="<?= e(panoNumber((float) $tourStart['fov'])) ?>"><input type="hidden" id="startDirty" name="start_dirty" value="0">
                        <script>
                        (() => {
                            const block = document.getElementById('startBlock'); if (!block) return;
                            const map = JSON.parse(block.dataset.panoramas || '{}'), explicit = block.dataset.explicit === '1';
                            const field = id => document.getElementById(id), num = id => Number(field(id)?.value || 0);
                            const node = field('startNode'), dirty = field('startDirty'), input = field('startInput'), title = field('startTitle'), chips = field('startChips');
                            const image = block.querySelector('.drone-thumb img'), thumbButton = field('startThumb'), statusPill = field('startStatus'), notice = field('startNotice'), setView = field('startSetView');
                            // klik gambar = pratinjau besar (memakai lightbox yang sama dengan blok Drone)
                            thumbButton.addEventListener('click', () => {
                                const panorama = map[node.value.trim()], box = document.getElementById('cmsLightbox'); if (!panorama || !panorama.thumb || !box) return;
                                box.querySelector('img').src = panorama.thumb; box.querySelector('img').alt = panorama.title;
                                box.querySelector('figcaption').innerHTML = '<b></b><span></span>';
                                box.querySelector('figcaption b').textContent = panorama.title;
                                box.querySelector('figcaption span').textContent = 'Node ' + node.value.trim() + ' \u00b7 Pan ' + num('startPan').toFixed(1) + '\u00b0 \u00b7 Tilt ' + num('startTilt').toFixed(1) + '\u00b0 \u00b7 FoV ' + num('startFov').toFixed(1) + '\u00b0';
                                box.classList.add('open'); box.setAttribute('aria-hidden', 'false');
                            });
                            const render = () => {
                                const id = node.value.trim(), panorama = map[id];
                                block.classList.toggle('is-empty', id === '');
                                title.textContent = panorama ? panorama.title : (id === '' ? 'Belum ada panorama awal' : 'Panorama tidak ada di daftar tur');
                                input.value = panorama ? panorama.value : id;
                                if (panorama && panorama.thumb) { image.src = panorama.thumb; image.hidden = false; } else { image.hidden = true; image.removeAttribute('src'); }
                                chips.innerHTML = id === '' ? '' : '<span><i>Pan</i>' + num('startPan').toFixed(1) + '\u00b0</span><span><i>Tilt</i>' + num('startTilt').toFixed(1) + '\u00b0</span><span><i>FoV</i>' + num('startFov').toFixed(1) + '\u00b0</span>';
                                setView.disabled = !panorama; thumbButton.disabled = !(panorama && panorama.thumb);
                                let state = 'ok', label = 'Terdeteksi', message = '';
                                if (!panorama) { state = 'empty'; label = id === '' ? 'Belum diatur' : 'Panorama tidak ditemukan'; message = id === '' ? 'Pilih panorama awal lewat \u201cGanti panorama\u201d.' : 'Node \u201c' + id + '\u201d tidak ada di tur ini. Pilih ulang lewat \u201cGanti panorama\u201d.'; }
                                else if (dirty.value === '1') { state = 'warn'; label = 'Belum disimpan'; message = 'Panorama awal diubah ke \u201c' + panorama.title + '\u201d. Tekan \u201cSimpan data lokasi\u201d agar tur memakainya.'; }
                                else if (!explicit) { state = 'warn'; label = 'Bawaan'; message = 'pano.xml belum menentukan panorama awal, jadi tur membuka panorama pertama. Atur di sini bila ingin panorama dan arah yang lain.'; }
                                block.dataset.status = state;
                                statusPill.hidden = false; statusPill.className = 'drone-status is-' + state; statusPill.textContent = label;
                                notice.hidden = message === ''; notice.textContent = message; notice.className = 'drone-notice is-' + state;
                            };
                            node.addEventListener('input', render);
                            field('startPick').addEventListener('click', () => openPanoramaPicker('start'));
                            // "Atur arah pandang": buka pemilih lalu langsung masuk ke mode atur arah untuk panorama awal yang sedang dipilih
                            setView.addEventListener('click', () => {
                                openPanoramaPicker('start');
                                const option = Array.from(document.querySelectorAll('.panorama-option')).find(item => item.dataset.nodeId === node.value.trim());
                                if (option) option.click();
                            });
                            render();
                        })();
                        </script>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if ($selectedPanoramas !== []): ?>
                    <div class="panorama-modal" id="panoramaModal" aria-hidden="true">
                      <div class="panorama-backdrop" data-close-panorama></div>
                      <div class="panorama-dialog" role="dialog" aria-modal="true" aria-labelledby="panoramaTitle">
                        <div class="panorama-heading"><div><strong id="panoramaTitle">Pilih panorama drone</strong><small>Custom node ID diprioritaskan; jika kosong akan memakai node ID.</small></div><div class="panorama-actions"><span><?= count($selectedPanoramas) ?> panorama</span><button type="button" data-close-panorama aria-label="Tutup">×</button></div></div>
                        <div class="panorama-grid" id="panoramaGrid">
                            <?php foreach ($selectedPanoramas as $panorama): $isSelected = (string) ($selected['drone'] ?? '') === $panorama['value']; ?>
                                <button type="button" class="panorama-option <?= $isSelected ? 'selected' : '' ?>" data-node-value="<?= e($panorama['value']) ?>" data-node-id="<?= e($panorama['nodeId']) ?>">
                                    <span class="panorama-image">
                                        <?php if ($panorama['thumbnail'] !== ''): ?><img src="<?= e($panorama['thumbnail']) ?>" alt="<?= e($panorama['nodeId']) ?>" loading="lazy"><?php else: ?><em>Tanpa thumbnail</em><?php endif; ?>
                                    </span>
                                    <span class="panorama-info">
                                        <strong><?= e($panorama['title'] !== '' ? $panorama['title'] : $panorama['nodeId']) ?></strong>
                                        <small>Node: <?= e($panorama['nodeId']) ?></small>
                                        <?php if ($panorama['customNodeId'] !== ''): ?><small class="custom-id">Custom: <?= e($panorama['customNodeId']) ?></small><?php endif; ?>
                                    </span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <div class="drone-view-picker" id="droneViewPicker" hidden>
                            <div class="drone-view-stage"><iframe id="droneViewFrame" title="Atur target view panorama drone" allow="fullscreen"></iframe><span class="drone-crosshair" aria-hidden="true"><i></i><b></b></span><div class="drone-view-loading" id="droneViewLoading">Memuat panorama…</div></div>
                            <div class="drone-view-toolbar"><button type="button" class="translate" id="droneViewBack">← Ganti panorama</button><span id="droneLiveView">Pan 0° · Tilt 0° · FoV 70°</span><button type="button" class="save" id="saveDroneView">Gunakan Arah Ini</button></div>
                        </div>
                      </div>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card section loc-lang">
                <div class="section-heading"><div><span class="step">02</span><h2>Bahasa</h2></div><button type="button" class="translate" id="autoTranslate">✦ Auto Translate dari Indonesia</button></div>
                <div class="tabs" role="tablist">
                    <?php $first = true; foreach (cmsLanguages() as $code => $label): ?>
                        <button type="button" class="tab <?= $first ? 'active' : '' ?>" data-tab="<?= e($code) ?>"><?= e($label) ?></button>
                    <?php $first = false; endforeach; ?>
                </div>
                <?php $first = true; foreach (cmsLanguages() as $code => $label): $lang = $selected['bahasa'][$code] ?? []; ?>
                    <div class="language-panel <?= $first ? 'active' : '' ?>" data-panel="<?= e($code) ?>">
                        <label><span>Nama lokasi — <?= e($label) ?></span><input name="lokasi[<?= e($code) ?>]" value="<?= e($lang['lokasi'] ?? '') ?>"></label>
                        <label><span>Welcome text — <?= e($label) ?></span><textarea name="welcomeText[<?= e($code) ?>]" rows="3"><?= e($lang['welcomeText'] ?? '') ?></textarea></label>
                    </div>
                <?php $first = false; endforeach; ?>
            </section>

            <section class="card section loc-preview">
                <div class="welcome-preview" id="welcomePreview">
                    <div class="welcome-preview-head"><strong>Pratinjau di tur</strong><small>Kartu sambutan persis seperti di virtual tour (mengikuti skin wilayah ini), tanpa bendera bahasa. Ikut berubah saat Anda mengetik atau berpindah bahasa.</small></div>
                    <div class="welcome-preview-stage" id="welcomePreviewStage"><iframe id="welcomePreviewFrame" title="Pratinjau welcome text" src="api.php?action=welcome-preview&amp;id_lokasi=<?= e(rawurlencode($selectedId)) ?>"></iframe></div>
                </div>
                <script>
                (() => {
                    const frame = document.getElementById('welcomePreviewFrame'), stage = document.getElementById('welcomePreviewStage'); if (!frame) return;
                    let last = '';
                    // iframe dirender selebar layar desktop (1100px) lalu diperkecil agar tampilannya persis seperti di tur, tetapi muat di kolom ini
                    const fit = () => stage.style.setProperty('--s', (stage.clientWidth / 1100).toFixed(4));
                    new ResizeObserver(fit).observe(stage); fit();
                    const activeCode = () => document.querySelector('.tabs .tab.active')?.dataset.tab || 'id';
                    const push = (force = false) => {
                        const code = activeCode(), text = document.querySelector('[name="welcomeText[' + code + ']"]')?.value || '', name = document.querySelector('[name="lokasi[' + code + ']"]')?.value || '';
                        const key = code + '' + name + '' + text; if (!force && key === last) return; last = key;
                        frame.contentWindow?.postMessage({type: 'welcome-preview', lang: code, text, name}, location.origin);
                    };
                    window.addEventListener('message', event => { if (event.origin === location.origin && event.data?.type === 'welcome-preview-ready') push(true); });
                    frame.addEventListener('load', () => push(true));
                    document.addEventListener('input', event => { if (event.target.matches('[name^="welcomeText["],[name^="lokasi["]')) push(); });
                    document.querySelectorAll('.tabs .tab').forEach(button => button.addEventListener('click', () => setTimeout(push, 0)));
                    setInterval(push, 1000);   // menangkap perubahan non-ketik (mis. Auto Translate)
                })();
                </script>
            </section>

            <div class="actions">
                <a class="ah-btn ah-btn--ghost" href="?tab=aihub" title="Sinkronkan nama &amp; teks sambutan ke AI Guide Hub setelah disimpan">Hubungkan ke AI Guide Hub</a>
                <button class="save" name="action" value="save_location">Simpan data lokasi</button>
            </div>
        </form>
    <?php elseif ($activeTab === 'languages'): ?>
        <section class="language-manager">
            <div class="language-manager-controls card section">
              <section class="language-registry-section">
                <div class="section-heading"><div><span class="step">LG</span><h2>Manajemen Bahasa</h2></div><span class="language-count"><?= count($languageRegistry) ?> bahasa aktif</span></div>
                <div class="language-registry-list">
                    <?php foreach ($languageRegistry as $code => $language): ?>
                        <article class="language-registry-item"><span class="language-flag" aria-hidden="true"><?= e($language['flag'] ?? '🌐') ?></span><div><strong><?= e($language['label']) ?></strong><small><?= e($code) ?> · Pano <?= e($language['pano']) ?> · Audio <?= e($language['audio']) ?>.mp3</small></div><div class="language-card-actions"><span class="language-direction"><?= strtoupper(e($language['direction'])) ?></span><?php if ($code !== 'id'): ?><form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>"><input type="hidden" name="action" value="remove_language"><input type="hidden" name="language_code" value="<?= e($code) ?>"><button type="submit" class="language-remove" title="Hapus <?= e($language['label']) ?>" data-cute-confirm data-confirm-icon="<?= e($language['flag'] ?? '🌐') ?>" data-confirm-title="Yakin mau dihapus?" data-confirm-message="Bahasa <?= e($language['label']) ?> akan dihapus dari semua lokasi dan virtual tour. Backup tetap dibuat otomatis." data-confirm-action="Ya, hapus">Hapus</button></form><?php else: ?><span class="language-required">Sumber</span><?php endif; ?></div></article>
                    <?php endforeach; ?>
                </div>
              </section>
              <form method="post" class="language-add-form" id="languageAddForm">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>">
                <input type="hidden" name="action" value="add_language">
                <div class="section-heading"><div><span class="step">＋</span><h2>Tambah Bahasa</h2></div></div>
                <label class="language-preset-field"><span>Pilih bahasa yang ingin ditambahkan</span><select id="languagePreset" required>
                    <option value="">— Pilih bahasa —</option>
                    <?php foreach ([
                        ['ko','Korean','한국어','ko-KR','ko','ko','KR','ltr','🇰🇷'], ['fr','French','Français','fr-FR','fr','fr','FR','ltr','🇫🇷'], ['de','German','Deutsch','de-DE','de','de','DE','ltr','🇩🇪'],
                        ['es','Spanish','Español','es-ES','es','es','ES','ltr','🇪🇸'], ['pt','Portuguese','Português','pt-BR','pt','pt','PT','ltr','🇧🇷'], ['it','Italian','Italiano','it-IT','it','it','IT','ltr','🇮🇹'],
                        ['nl','Dutch','Nederlands','nl-NL','nl','nl','NL','ltr','🇳🇱'], ['ru','Russian','Русский','ru-RU','ru','ru','RU','ltr','🇷🇺'], ['hi','Hindi','हिन्दी','hi-IN','hi','hi','HI','ltr','🇮🇳'],
                        ['th','Thai','ไทย','th-TH','th','th','TH','ltr','🇹🇭'], ['vi','Vietnamese','Tiếng Việt','vi-VN','vi','vi','VI','ltr','🇻🇳'], ['tr','Turkish','Türkçe','tr-TR','tr','tr','TR','ltr','🇹🇷'],
                        ['ms','Malay','Bahasa Melayu','ms-MY','ms','ms','MY','ltr','🇲🇾'], ['he','Hebrew','עברית','he-IL','he','he','HE','ltr','🇮🇱'], ['fa','Persian','فارسی','fa-IR','fa','fa','FA','ltr','🇮🇷']
                    ] as $preset): if (isset($languageRegistry[$preset[0]])) continue; ?>
                        <option value="<?= e($preset[0]) ?>" data-language='<?= e(json_encode($preset, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>'><?= e($preset[2]) ?> — <?= e($preset[1]) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <input type="hidden" name="language_label"><input type="hidden" name="native_label"><input type="hidden" name="language_flag"><input type="hidden" name="language_code"><input type="hidden" name="pano_code"><input type="hidden" name="translate_code"><input type="hidden" name="webview_code"><input type="hidden" name="audio_code"><input type="hidden" name="direction" value="ltr">
                <div class="language-add-progress" id="languageAddProgress" hidden aria-live="polite">
                    <div><strong id="languageProgressTitle">Menyiapkan bahasa…</strong><span id="languageProgressPercent">0%</span></div>
                    <progress id="languageProgressBar" max="100" value="0"></progress>
                    <small id="languageProgressDetail">Jangan tutup halaman selama proses berlangsung.</small>
                </div>
                <div class="actions"><button class="save" type="submit">Tambah Bahasa</button></div>
              </form>
            </div>
            <section class="card section language-preview-card">
                <div class="section-heading"><div><span class="step">👁</span><div><h2>Preview Pemilih Bahasa</h2><p>Tampilan yang digunakan pada iframe Pano2VR.</p></div></div><a href="<?= e(projectUrl($assetsDirectoryName . '/' . ($runtimeDirectoryName === $assetsDirectoryName ? '' : $runtimeDirectoryName . '/') . 'bahasa.html')) ?>" target="_blank" rel="noopener">Buka penuh ↗</a></div>
                <div class="language-preview-frame"><iframe src="<?= e(projectUrl($assetsDirectoryName . '/' . ($runtimeDirectoryName === $assetsDirectoryName ? '' : $runtimeDirectoryName . '/') . 'bahasa.html')) ?>" title="Preview pemilih bahasa"></iframe></div>
            </section>
        </section>
    <?php elseif ($activeTab === 'config'): ?>
        <form method="post" class="editor global-editor">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>">
            <section class="config-hero card">
                <div class="config-hero-icon">🔗</div><div><span class="eyebrow">PUSAT TAUTAN</span><h2>Konfigurasi Global</h2><p>Satu alamat dasar untuk seluruh menu webview pada project aktif.</p></div>
                <span class="config-file-badge">assets/global-config.js</span>
            </section>
            <section class="card section config-base-section">
                <div class="section-heading"><div><span class="step">01</span><div><h2>Alamat Webview Utama</h2><p>Domain dan folder utama tempat halaman PHP berada.</p></div></div><span class="config-status-dot"><i></i> Global</span></div>
                <label class="config-base-field"><span>Base URL</span><div class="config-url-input"><span>🌐</span><input id="globalBaseUrl" type="url" required name="base_url" value="<?= e($config['base_url'] ?? '') ?>" placeholder="https://webview.example.id/jakarta"><button type="button" id="testGlobalBaseUrl">Buka ↗</button></div><small>Gunakan HTTPS dan jangan tambahkan garis miring di bagian akhir.</small></label>
            </section>
            <section class="card section config-links-section">
                <div class="section-heading"><div><span class="step">02</span><div><h2>Endpoint Menu</h2><p>Atur halaman dan parameter untuk setiap tombol pada skin.</p></div></div><div class="config-heading-actions"><span class="config-endpoint-count" id="configEndpointCount"><?= count($config['links'] ?? []) ?> endpoint</span><button type="button" class="translate" id="openEndpointCreator">＋ Tambah endpoint</button></div></div>
                <div class="config-link-grid" id="configLinkGrid">
                    <?php $linkMeta = ['link_menu'=>['Menu Utama','Navigasi utama webview'],'link_layanan'=>['Layanan','Daftar layanan lokasi'],'link_kategori'=>['Kategori','Kategori destinasi dan konten'],'link_informasi'=>['Informasi','Informasi detail lokasi'],'link_jelajah'=>['Jelajah','Konten eksplorasi destinasi']]; foreach (($config['links'] ?? []) as $name => $link): $defaultMeta = $linkMeta[$name] ?? [humanizeLocationId($name), 'Endpoint webview custom']; $meta = [$link['label'] ?? $defaultMeta[0], $defaultMeta[1]]; ?>
                        <article class="config-link-card" data-config-link data-config-name="<?= e($name) ?>">
                            <input type="hidden" name="links[<?= e($name) ?>][label]" value="<?= e($meta[0]) ?>">
                            <header><span class="config-link-icon">🔗</span><div><strong><?= e($meta[0]) ?></strong><small><?= e($meta[1]) ?></small></div><code><?= e($name) ?></code><div class="config-card-tools"><button type="button" class="config-link-edit" data-edit-config-link aria-label="Edit <?= e($meta[0]) ?>">✎</button><button type="button" class="config-link-delete" data-delete-config-link aria-label="Hapus <?= e($meta[0]) ?>">×</button></div></header>
                            <div class="config-link-fields"><label><span>Halaman</span><div><input required data-config-page name="links[<?= e($name) ?>][page]" value="<?= e($link['page'] ?? '') ?>"><small>.php</small></div></label><label><span>Parameter lokasi</span><div><small>?</small><input required data-config-param name="links[<?= e($name) ?>][param]" value="<?= e($link['param'] ?? '') ?>"><small>=id_lokasi</small></div></label></div>
                            <div class="config-link-preview"><span>Preview URL</span><code data-config-preview></code><div><button type="button" data-copy-config-url>Salin</button><button type="button" data-preview-config-url>Preview</button><a href="#" data-open-config-url target="_blank" rel="noopener">Buka ↗</a></div></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
            <div class="endpoint-preview-modal" id="endpointPreviewModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="endpointPreviewTitle">
                <div class="endpoint-preview-backdrop" data-close-endpoint-preview></div>
                <div class="endpoint-preview-dialog">
                    <header><div><strong id="endpointPreviewTitle">Preview Endpoint</strong><small id="endpointPreviewUrl"></small></div><button type="button" data-close-endpoint-preview aria-label="Tutup preview">×</button></header>
                    <iframe id="endpointPreviewFrame" title="Preview Endpoint Menu"></iframe>
                </div>
            </div>
            <div class="config-save-bar"><span>Perubahan berlaku untuk seluruh virtual tour</span><button class="save" name="action" value="save_config">Simpan perubahan</button></div>
        </form>
    <?php elseif ($activeTab === 'loading'): ?>
        <?php require __DIR__ . '/optimizer.php'; ?>
    <?php elseif ($activeTab === 'dsd'): ?>
        <?php require __DIR__ . '/dsd.php'; ?>
    <?php elseif ($activeTab === 'versions'): ?>
        <?php require __DIR__ . '/versions.php'; ?>
    <?php elseif ($activeTab === 'smart'): ?>
        <?php if ($smartHubState !== null) require __DIR__ . '/smart.php'; ?>
    <?php elseif ($activeTab === 'aihub'): ?>
        <?php if ($aiHubState !== null) require __DIR__ . '/aihub.php'; ?>
    <?php elseif ($activeTab === 'aihotspot'): require __DIR__ . '/hotspot-inspect-pane.php'; ?>
    <?php elseif ($activeTab === 'inspector'): ?>
        <?php if ($inspectorState !== null) require __DIR__ . '/inspector.php'; ?>
    <?php elseif ($activeTab === 'custom'): ?>
        <form method="post" class="editor custom-css-editor">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>">
            <section class="card section">
                <div class="section-heading custom-css-heading">
                    <div><span class="step">CSS</span><div><h2>Custom CSS</h2><p>Edit stylesheet khusus tampilan Virtual Tour.</p></div></div>
                    <code>assets/custom.css</code>
                </div>
                <label class="code-editor-label">
                    <span>Isi stylesheet</span>
                    <textarea name="custom_css" class="code-editor" spellcheck="false" autocapitalize="off" autocomplete="off" aria-label="Isi assets/custom.css"><?= e($customCss) ?></textarea>
                </label>
            </section>
            <div class="actions"><button class="save" name="action" value="save_custom_css">Simpan Custom CSS</button></div>
        </form>
    <?php elseif ($activeTab === 'skin'): ?>
        <?php
        $activeSkinTemplate = $skinTemplates[$activeSkinTemplateId] ?? null;
        $skinPreviewUrl = $activeSkinTemplate['preview'] ?? '';
        if ($skinPreviewUrl === '' && $activeSkinTemplate) foreach ($skinStatuses as $previewId => $previewStatus) if ($previewStatus['skinMatches']) { $skinPreviewUrl = projectUrl($detectedTours[$previewId]['path'] . '/'); break; }
        ?>
        <form method="post" class="editor skin-sync-editor" data-action-form>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>">
            <section class="card section">
                <div class="section-heading"><div><span class="step">SK</span><div><h2>Template Skin</h2><p>Pilih template dari folder <code>skin-templates/</code> di CMS, lalu terapkan ke lokasi project ini.</p></div></div><span class="skin-template-badge"><?= $activeSkinTemplate ? 'Aktif: ' . e($activeSkinTemplate['name']) : 'Belum ada template dipilih' ?></span></div>
                <?php if ($skinTemplates === []): ?>
                    <div class="skin-notice"><strong>Belum ada template</strong><span>Buat folder di <code>cms-virtual-tour/skin-templates/&lt;nama&gt;/</code> berisi <code>skin.js</code> (dan <code>pano2vr_player.js</code>). Panduan: <code>skin-templates/README.md</code>.</span></div>
                <?php else: ?>
                    <div class="skin-sync-list">
                        <?php foreach ($skinTemplates as $template): ?>
                            <label class="skin-sync-item <?= $template['id'] === $activeSkinTemplateId ? 'synced' : '' ?>">
                                <input type="radio" name="skin_template" value="<?= e($template['id']) ?>" <?= $template['id'] === $activeSkinTemplateId ? 'checked' : '' ?>>
                                <span><strong><?= e($template['name']) ?></strong><small><?= e($template['description'] !== '' ? $template['description'] : 'skin-templates/' . $template['id']) ?></small><small><?= e(($template['ggsk'] !== '' ? $template['ggsk'] . ' · ' : '') . ($template['generated'] !== '' ? substr($template['generated'], 0, 10) . ' · ' : '') . 'skin.js tersimpan') ?></small></span>
                                <?php if ($template['id'] === $activeSkinTemplateId): ?><em>Aktif</em><?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="actions"><button class="translate" name="action" value="select_skin_template">Simpan pilihan template</button></div>
                <?php endif; ?>
            </section>
            <?php if ($activeSkinTemplate): ?>
            <section class="card section">
                <div class="section-heading"><div><span class="step">02</span><div><h2>Terapkan ke Lokasi</h2><p>Centang lokasi yang akan memakai template <?= e($activeSkinTemplate['name']) ?>.</p></div></div></div>
                <?php if ($skinPreviewUrl !== ''): ?>
                <div class="skin-preview">
                    <div class="skin-preview-heading">
                        <div><strong>Preview Template <?= e($activeSkinTemplate['name']) ?></strong><small><?= e($skinPreviewUrl) ?></small></div>
                        <div class="skin-preview-actions"><button type="button" id="loadSkinPreview">Lihat preview</button><a href="<?= e($skinPreviewUrl) ?>" target="_blank" rel="noopener">Buka penuh ↗</a></div>
                    </div>
                    <p>Preview dibuka sebagai popup agar posisi halaman CMS tetap terkunci.</p>
                </div>
                <div class="skin-preview-modal" id="skinPreviewModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="skinPreviewTitle" data-preview-url="<?= e($skinPreviewUrl) ?>">
                    <div class="skin-preview-backdrop" data-close-skin-preview></div>
                    <div class="skin-preview-dialog">
                        <div class="skin-preview-modal-heading"><div><strong id="skinPreviewTitle">Preview Template <?= e($activeSkinTemplate['name']) ?></strong><small>skin-templates/<?= e($activeSkinTemplate['id']) ?></small></div><button type="button" data-close-skin-preview aria-label="Tutup preview">×</button></div>
                        <iframe id="skinPreviewFrame" title="Preview Template <?= e($activeSkinTemplate['name']) ?>" allow="fullscreen; autoplay" allowfullscreen></iframe>
                    </div>
                </div>
                <?php endif; ?>
                <div class="skin-sync-toolbar"><label><input type="checkbox" id="selectAllSkins"> Pilih semua lokasi</label><span><?= count(array_filter($skinStatuses, static fn(array $s): bool => $s['same'])) ?> / <?= count($skinStatuses) ?> lokasi sudah memakai template ini</span></div>
                <div class="skin-sync-list">
                    <?php foreach ($skinStatuses as $tourId => $status): ?>
                        <label class="skin-sync-item <?= $status['same'] ? 'synced' : 'outdated' ?>">
                            <input type="checkbox" name="skin_targets[]" value="<?= e($tourId) ?>" <?= $status['same'] ? '' : 'checked' ?>>
                            <span><strong><?= e(humanizeLocationId($tourId)) ?></strong><small><?= e(($status['skinMatches'] ? 'Sudah memakai ' . $activeSkinTemplate['name'] : ($status['currentTemplate'] !== '' ? 'Memakai template ' . $status['currentTemplate'] : 'Skin lain / versi lama')) . (empty($status['loaderReady']) ? ' · index.html belum sesuai template (pemuat / tag lama)' : '')) ?></small></span>
                            <em><?= $status['same'] ? 'Sesuai' : 'Perlu' ?></em>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="skin-notice"><strong>Yang diganti</strong><span>Hanya <code>skin.js</code> tersimpan yang diterapkan ke lokasi tercentang. Skin lama dicadangkan ke <code>.skin-backups</code> dan dikembalikan otomatis bila penyalinan gagal. Player, panorama, peta, tiles, video, aset, dan data lokasi tidak disentuh.</span></div>
            </section>
            <div class="actions"><button class="save" name="action" value="sync_skin" data-cute-confirm data-confirm-icon="✨" data-confirm-title="Terapkan template <?= e($activeSkinTemplate['name']) ?>?" data-confirm-message="skin.js lokasi tercentang akan diganti dengan template <?= e($activeSkinTemplate['name']) ?>. File lama dicadangkan otomatis." data-confirm-action="Terapkan">Terapkan Template ke Lokasi Terpilih</button><button type="button" class="save skin-combo" id="updateSkinKit" title="Terapkan template skin DAN Smart Kit (bangun paket + terapkan + salin ke smart-kit proyek) ke lokasi tercentang, sekaligus"><i data-lucide="refresh-cw" aria-hidden="true"></i>Update Skin + Smart Kit (satu klik)</button></div>
            <div class="skin-notice skin-combo-result" id="updateSkinKitResult" hidden role="status"></div>
            <script>
            (() => {
                const button = document.getElementById('updateSkinKit'), box = document.getElementById('updateSkinKitResult'); if (!button || !box) return;
                const csrf = <?= json_encode($_SESSION['cms_csrf']) ?>, label = button.innerHTML;
                const text = (tag, content, cls) => { const node = document.createElement(tag); if (cls) node.className = cls; node.textContent = content; return node; };
                button.addEventListener('click', async () => {
                    const ids = Array.from(document.querySelectorAll('input[name="skin_targets[]"]:checked')).map(input => input.value);
                    if (!ids.length) { box.hidden = false; box.replaceChildren(text('strong', 'Centang minimal satu lokasi.')); return; }
                    if (!confirm('Update skin + Smart Kit untuk ' + ids.length + ' lokasi?\nskin.js diganti dengan template project, paket Smart Kit dibangun dan diterapkan, lalu hasilnya disalin ke smart-kit di folder proyek. index.html dicadangkan otomatis.')) return;
                    button.disabled = true; button.textContent = 'Memproses ' + ids.length + ' lokasi…'; box.hidden = false; box.replaceChildren(text('strong', 'Sedang memperbarui… jangan tutup halaman ini.'));
                    try {
                        const response = await fetch('api.php?action=smart-hub', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({csrf, op: 'update_skin_kit', locations: ids})});
                        let data; try { data = await response.json(); } catch (error) { throw new Error('Respons server tidak valid (' + response.status + ').'); }
                        if (!data.success && !data.results) throw new Error(data.message || 'Gagal.');
                        const list = document.createElement('ul'); list.className = 'sh-results';
                        (data.results || []).forEach(result => {
                            const item = document.createElement('li'); item.className = result.ok ? 'is-ok' : 'is-bad'; item.append(text('b', result.id), text('pre', result.message)); list.append(item);
                            if (result.steps && result.steps.skin === 'ok') {   // status baris di daftar lokasi ikut berubah
                                const row = document.querySelector('input[name="skin_targets[]"][value="' + CSS.escape(result.id) + '"]')?.closest('.skin-sync-item');
                                if (row) { row.classList.remove('outdated'); row.classList.add('synced'); const badge = row.querySelector('em'); if (badge) badge.textContent = 'Sesuai'; }
                            }
                        });
                        box.replaceChildren(text('strong', data.message), list);
                    } catch (error) { box.replaceChildren(text('strong', 'Gagal: ' + error.message)); }
                    finally { button.disabled = false; button.innerHTML = label; window.lucide?.createIcons?.(); }
                });
            })();
            </script>
            <?php endif; ?>
        </form>
        <form method="post" id="projectTemplateForm"><input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>"><input type="hidden" name="project_action" value="set_template"></form>
    <?php elseif ($activeTab === 'object'): ?>
        <?php $oiStudio = isset($detectedTours[$selectedId]) && $selectedPanoramas !== [];
            // Object Informasi berupa pin Smart Kit (mis. Karawang) dinilai dari pins.js + spreadsheet acuan; hanya untuk lokasi tanpa record oi-database (WebElement)
            $oiKit = isset($detectedTours[$selectedId]) && empty($oiDatabase[$selectedId] ?? []) ? oiKitReport($projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $detectedTours[$selectedId]['path']), (string) $selectedId, $selectedPanoramas, cmsLanguages(), oiKitAcuan((string) ($activeProject['id'] ?? ''))) : null;
            $oiKitMode = $oiKit !== null; ?>
        <section class="card section object-editor<?= $oiStudio ? ' oi-studio' : '' ?><?= $oiKitMode ? ' oi-kit-mode' : '' ?>">
            <div class="section-heading"><div><span class="step">OI</span><h2>Object Informasi</h2><?php if ($oiKitMode): ?><span class="oi-kit-pill" title="Pin info Smart Kit di <?= e($oiKit['packFile']) ?>"><?= (int) $oiKit['pins'] ?> pin Smart Kit<?php if ($oiKit['acuan'] !== null): ?> · <?= (int) $oiKit['acuan']['ada'] ?>/<?= (int) $oiKit['acuan']['total'] ?> spreadsheet<?php endif; ?></span><?php endif; ?><?php if ($oiStudio): ?><div class="oi-stats" id="objectCount" aria-live="polite"></div><?php endif; ?></div><div class="object-head-actions"><label class="oi-safe-toggle" id="oiSafeToggle" title="Tandai jika Object Informasi lokasi ini sudah dicek dan aman. Tanda merah di tab dan daftar Lokasi hilang."><span class="toggle-control"><input type="checkbox" id="oiSafeInput" aria-label="Tandai Object Informasi aman"<?= oiSafeIs((string) $selectedId) ? ' checked' : '' ?>><i aria-hidden="true"></i></span><span class="oi-safe-label">OI aman</span></label><?php if ($oiStudio): ?><button type="button" class="oi-load-btn" id="oiLoadBtn" title="Muat pin Objek Info yang hilang dari pano.xml (mis. setelah tur di-export ulang dari Pano2VR). Posisinya diambil dari memori CMS, cadangan pano.xml, atau pin Smart Kit."><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v10"/><path d="m7.5 10 4.5 4.5 4.5-4.5"/><path d="M5 19h14"/></svg><span class="oi-load-label">Load Objek Info</span><b class="oi-load-count" hidden></b></button><?php endif; ?><button type="button" class="save object-save" id="saveObjects" title="Simpan semua perubahan (Ctrl+S). Perubahan juga disimpan otomatis saat berpindah object."><span class="oi-save-label">Simpan</span><kbd>Ctrl+S</kbd></button></div></div>
            <?php
            require_once __DIR__ . '/../includes/oi-konten.php';
            $oiLangs = cmsLanguages();
            $oiKonten = oiKitMergeKonten(oiKontenReport(is_array($oiDatabase[$selectedId] ?? null) ? $oiDatabase[$selectedId] : [], $selectedPanoramas, $oiLangs, $projectRoot . '/webview'), $oiKit);
            ?>
            <div class="oi-subtabs" role="tablist" aria-label="Bagian Object Informasi">
                <button type="button" role="tab" id="oiTabEditor" class="is-on" aria-selected="true" aria-controls="oiPaneEditor" data-oi-pane="editor">Editor</button>
                <button type="button" role="tab" id="oiTabKonten" aria-selected="false" aria-controls="oiPaneKonten" data-oi-pane="konten">Daftar Konten<b><?= (int) $oiKonten['summary']['total'] ?></b></button>
            </div>
            <div id="oiPaneEditor" role="tabpanel" aria-labelledby="oiTabEditor">
            <?php if ($oiKitMode): ?>
            <div class="skin-notice oi-kit-notice"><strong>Object Informasi lokasi ini memakai pin Smart Kit</strong><span><?= (int) $oiKit['pins'] ?> pin info di <code><?= e($oiKit['packFile'] !== '' ? $oiKit['packFile'] : 'pins.json') ?></code> (kartu teks, terjemahan di tiap pin), bukan WebElement. Validasi mana yang sudah ada dan belum ada di <button type="button" class="oi-kit-link" data-oi-goto="konten">Daftar Konten</button>. Editor di bawah hanya untuk Objek Info WebElement; jangan dipakai di lokasi ini supaya tidak dobel.</span></div>
            <?php endif; ?>
            <?php if ($oiStudio): ?>
            <div class="object-panorama-editor">
                <div class="object-panorama-toolbar">
                    <div><strong>Editor Panorama</strong><small>Pilih object di kiri, geser panorama, lalu tarik pin WebElement untuk mengubah posisinya.</small>
                        <div class="oi-legend" aria-label="Keterangan ikon pin"><span class="oi-legend-item"><i class="pin-info"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="7.8" r=".6" fill="currentColor"/></svg></i>Objek Info</span><span class="oi-legend-item"><i class="pin-land"><svg viewBox="0 0 24 24"><path d="M12 3l7 17-7-4-7 4z" fill="currentColor" fill-opacity=".28"/></svg></i>Hotspot</span><span class="oi-legend-item"><i class="pin-drone"><svg viewBox="0 0 24 24"><path d="M8 8l8 8M16 8l-8 8"/><circle cx="6" cy="6" r="2.6"/><circle cx="18" cy="6" r="2.6"/><circle cx="6" cy="18" r="2.6"/><circle cx="18" cy="18" r="2.6"/><rect x="9.5" y="9.5" width="5" height="5" rx="1.4"/></svg></i>Drone</span></div></div>
                    <label><span>Panorama</span><select id="objectPanoramaNode" data-pano-thumbs><?php foreach ($selectedPanoramas as $panorama): $panoLabel = (string) (($panorama['name'] ?? '') !== '' ? $panorama['name'] : $panorama['value']); ?><option value="<?= e($panorama['nodeId']) ?>" data-public-node="<?= e($panorama['value']) ?>" data-thumb="<?= e((string) ($panorama['thumbnail'] ?? '')) ?>" data-sub="<?= e($panorama['nodeId']) ?>"><?= e($panoLabel) ?></option><?php endforeach; ?></select></label>
                    <div class="oi-history" role="group" aria-label="Riwayat perubahan"><button type="button" class="translate" id="oiUndo" disabled title="Tidak ada yang bisa diurungkan"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg><span>Urungkan</span></button><button type="button" class="translate" id="oiRedo" disabled title="Tidak ada yang bisa diulang"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/></svg><span>Ulangi</span></button></div>
                    <button type="button" class="translate" id="addWebElement" title="Tambah pin Objek Info di tengah pandangan panorama"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg><span>Objek Info</span></button>
                    <button type="button" class="oi-preview-btn" id="previewInTour" title="Buka tur sungguhan langsung di panorama ini, lengkap dengan skin dan Object Info, menghadap objek yang dipilih"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><span>Pratinjau di tur</span></button>
                </div>
                <div class="oi-stage-wrap<?= empty($oiDatabase[$selectedId] ?? []) ? ' oi-empty' : '' ?>" id="oiStageWrap">
                    <div class="object-panorama-stage" id="objectPanoramaStage"><div id="objectPanoramaHost"></div><div class="object-panorama-loading" id="objectPanoramaLoading">Memuat panorama editor…</div></div>
                    <div class="oi-overlay">
                        <aside class="object-list-panel"><input id="objectSearch" type="search" placeholder="Cari object…"><button type="button" class="oi-dupe-toggle" id="objectDupeToggle" aria-pressed="false" hidden title="Tampilkan hanya Object Info yang memakai hotspot (pin) yang sama, dikelompokkan per pin, untuk divalidasi"><span class="sw" aria-hidden="true"></span><span>Hotspot sama</span><b>0</b></button><div id="objectList"></div></aside>
                        <button type="button" class="oi-collapse oi-collapse-left" data-oi-collapse="left" aria-label="Sembunyikan daftar object" title="Sembunyikan / tampilkan daftar">‹</button>
                        <button type="button" class="oi-collapse oi-collapse-right" data-oi-collapse="right" aria-label="Sembunyikan form object" title="Sembunyikan / tampilkan form">›</button>
                        <div id="objectForm" class="object-form"><div class="object-empty">Pilih atau tambahkan object informasi.</div></div>
                        <div class="voice-progress oi-toast" id="objectProgress" data-cms-toast="only" role="status" aria-live="polite">Data tersimpan ke assets/oi-database.js.</div>
                    </div>
                </div>
                <div class="object-panorama-status"><span id="objectPanoramaStatus">Tarik pin untuk memindahkan WebElement.</span><span><?= count($selectedWebElements) ?> WebElement terdeteksi · Perubahan pano.xml baru diterapkan saat tombol <b>Simpan</b> ditekan.</span></div>
            </div>
            <?php else: ?>
            <div class="skin-notice"><strong>WebElement pano.xml</strong><span><?= count($selectedWebElements) ?> elemen terdeteksi. OI hanya dinilai jika lokasi memiliki WebElement. Data memakai <code>assets/oi-database.js</code> dan <code>assets/oi-config.js</code>.</span></div>
            <div class="object-layout"><aside class="object-list-panel"><input id="objectSearch" type="search" placeholder="Cari object…"><div id="objectCount"></div><button type="button" class="oi-dupe-toggle" id="objectDupeToggle" aria-pressed="false" hidden title="Tampilkan hanya Object Info yang memakai hotspot (pin) yang sama, dikelompokkan per pin, untuk divalidasi"><span class="sw" aria-hidden="true"></span><span>Hotspot sama</span><b>0</b></button><div id="objectList"></div></aside><div id="objectForm" class="object-form"><div class="object-empty">Pilih atau tambahkan object informasi.</div></div></div>
            <div class="voice-progress" id="objectProgress" data-cms-toast="only">Data tersimpan ke assets/oi-database.js.</div>
            <?php endif; ?>
            </div>
            <?php require __DIR__ . '/oi-konten-pane.php'; ?>
        </section>
    <?php elseif ($activeTab === 'voice'): ?>
        <section class="card section voice-editor">
            <div class="section-heading"><div><span class="step">VO</span><h2>Generate Voice Over</h2></div><p>Hasil otomatis disimpan ke assets/audio/{id_lokasi}/</p></div>
            <?php if (!$voiceRtxState['available']): ?><div class="vo-rtx-setup" role="note"><b>RTX</b><span><?= e($voiceRtxState['reason'] ?: 'Mesin RTX belum siap di komputer ini.') ?> Tombol ElevenLabs VO tetap bisa dipakai.</span><?php if (!empty($voiceRtxState['canInstall'])): ?><button type="button" class="vo-engine is-rtx" id="voiceRtxInstall">Pasang mesin RTX</button><?php endif; ?></div><?php endif; ?>
            <select id="voiceLocation" hidden><option value="<?= e($selectedId) ?>" selected><?= e($selectedId) ?></option></select>
            <div id="voiceLanguages" class="voice-languages"></div>
            <div class="voice-progress" id="voiceProgress" data-cms-toast>Siap membuat audio.</div>
            <div class="actions vo-all-actions"><span>Buat semua bahasa sekaligus:</span><button type="button" class="vo-engine is-eleven" data-generate-all="elevenlabs">Semua via ElevenLabs</button><button type="button" class="vo-engine is-rtx" data-generate-all="rtx"<?= $voiceRtxState["available"] ? "" : " disabled title=\"" . e($voiceRtxState["reason"]) . "\"" ?>>Semua via RTX</button></div>
        </section>
    <?php elseif ($activeTab === 'video'):
        // tiga sub-tab: Video Intro (video pembuka mobile/desktop), Subtitle Teaser (SRT per bahasa), dan Video 360 (ikon video 360 di panorama lokasi ini, bisa digeser)
        $vtCount = is_array($video360HotspotState ?? null) && isset($video360HotspotState['data']) ? count((array) ($video360HotspotState['data']['spots']->{$selectedId} ?? [])) + count((array) ($video360HotspotState['lists'][$selectedId] ?? [])) : 0; ?>
        <div class="oi-subtabs vt-subtabs" role="tablist" aria-label="Jenis video">
            <button type="button" role="tab" id="vtTabIntro" class="is-on" aria-selected="true" aria-controls="vtPaneIntro" data-vt-pane="intro">Video Intro</button>
            <?php if ($subtitleSupported): ?><button type="button" role="tab" id="vtTabSubtitle" aria-selected="false" aria-controls="vtPaneSubtitle" data-vt-pane="subtitle">Subtitle Teaser<b data-tsa-count><?= count($subtitleInstalled[$selectedId] ?? []) ?></b></button><?php endif; ?>
            <button type="button" role="tab" id="vtTab360" aria-selected="false" aria-controls="vtPane360" data-vt-pane="360"<?= $video360HotspotState === null ? ' disabled' : '' ?>>Video 360<b id="vtCount360"><?= $vtCount ?></b></button>
        </div>
        <div class="vt-pane" id="vtPane360" role="tabpanel" aria-labelledby="vtTab360" hidden><?php require __DIR__ . '/video360-hotspot-pane.php'; ?></div>
        <script>
        (() => {   // sub-tab tab Video: ?v3sub=360 (dipakai saat pindah panorama/lokasi dari editor) > pilihan terakhir > Video Intro
            const tabs = [...document.querySelectorAll('[data-vt-pane]')];
            const show = (key, remember) => {
                const intro = document.getElementById('vtPaneIntro'), p360 = document.getElementById('vtPane360'), sub = document.getElementById('vtPaneSubtitle');   // panel intro ada di bawah skrip ini: dicari saat dipakai
                if ((key === '360' && document.getElementById('vtTab360').disabled) || (key === 'subtitle' && !sub)) key = 'intro';
                if (sub) { sub.hidden = key !== 'subtitle'; if (sub.hidden) sub.querySelector('video')?.pause(); }
                tabs.forEach((b) => { const on = b.dataset.vtPane === key; b.classList.toggle('is-on', on); b.setAttribute('aria-selected', String(on)); });
                if (intro) intro.hidden = key !== 'intro'; p360.hidden = key !== '360';
                if (remember) { try { localStorage.setItem('cmsVideoSub', key); } catch (e) {} }
                if (key === '360') document.dispatchEvent(new CustomEvent('v3h:show'));
                const u = new URL(location.href); if (key !== '360') u.searchParams.delete('v3node'); if (key !== 'intro') u.searchParams.set('v3sub', key); else { u.searchParams.delete('v3sub'); u.searchParams.delete('v3node'); } history.replaceState(history.state, '', u);
            };
            tabs.forEach((b) => b.addEventListener('click', () => show(b.dataset.vtPane, true)));
            let first = new URL(location.href).searchParams.get('v3sub') || '';
            if (!first) { try { first = localStorage.getItem('cmsVideoSub') || ''; } catch (e) {} }
            document.addEventListener('DOMContentLoaded', () => show(['360', 'subtitle'].includes(first) ? first : 'intro', false));
        })();
        </script>
        <?php if ($subtitleSupported):
            $tsTour = trim((string) ($detectedTours[$selectedId]['path'] ?? $selectedId), '/'); $tsVideo = '';
            foreach (['desktop.webm', 'desktop.mp4', 'mobile.webm', 'mobile.mp4'] as $tsName) { if (is_file(activeProjectRoot() . '/' . $tsTour . '/video/' . $tsName)) { $tsVideo = projectUrl($tsTour . '/video/' . $tsName); break; } }
            $tsMtime = static fn(string $f): string => (string) @filemtime($f); ?>
        <section class="card section vt-pane" id="vtPaneSubtitle" role="tabpanel" aria-labelledby="vtTabSubtitle" hidden>
            <div class="section-heading"><div><span class="step">ST</span><h2>Subtitle Video Teaser</h2></div><p>Satu berkas SRT per bahasa. Di virtual tour, subtitle mengikuti bahasa pilihan pengunjung; bahasa yang belum ada memakai Inggris, lalu Indonesia.</p></div>
            <link rel="stylesheet" href="assets/css/teaser-subtitle.css?v=<?= e($tsMtime(dirname(__DIR__) . '/assets/css/teaser-subtitle.css')) ?>">
            <div class="tsa" data-tsa="<?= e(json_encode(['endpoint' => 'teaser-subtitle.php?id_lokasi=' . rawurlencode($selectedId), 'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''), 'canEdit' => true, 'video' => $tsVideo, 'player' => projectUrl('assets/template-skin/teaser-subtitle.js') . '?v=' . $tsMtime($subtitleAssets . '/template-skin/teaser-subtitle.js'), 'ui' => 'id'], JSON_UNESCAPED_SLASHES)) ?>"></div>
            <script src="assets/js/teaser-subtitle-admin.js?v=<?= e($tsMtime(dirname(__DIR__) . '/assets/js/teaser-subtitle-admin.js')) ?>"></script>
        </section>
        <?php endif; ?>
        <section class="card section video-editor" id="vtPaneIntro" role="tabpanel" aria-labelledby="vtTabIntro">
            <div class="section-heading"><div><span class="step">VD</span><h2>Video Mobile & Desktop</h2></div><p>Upload baru akan menimpa video lama. Jika video mobile kosong, tur memakai video desktop dan memotongnya otomatis agar memenuhi layar ponsel.</p></div>
            <select id="videoLocation" hidden><option value="<?= e($selectedId) ?>" data-path="<?= e($detectedTours[$selectedId]['path'] ?? '') ?>" data-online="<?= e(json_encode($videoOnlineBases, JSON_UNESCAPED_SLASHES)) ?>" selected><?= e($selectedId) ?></option></select>
            <div class="video-grid">
                <article class="video-card">
                    <div class="video-card-head">
                        <div>
                            <strong>Mobile</strong>
                            <small id="mobileFileName">video/mobile.webm / .mp4</small>
                            <small class="video-meta-info" id="mobileMeta" hidden></small>
                        </div>
                        <div class="video-card-head-actions">
                            <button type="button" class="video-load-btn" id="mobileLoadBtn" data-video-load="mobile" title="Muat ulang video &amp; cek update terbaru">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                                <span>Load</span>
                            </button>
                            <span id="mobileStatus" class="media-status">Memeriksa…</span>
                        </div>
                    </div>
                    <div class="video-card-note is-update" id="mobileUpdateBanner" hidden><b>!</b><div class="video-update-body"><span class="video-update-text"></span><button type="button" class="video-pull-btn" data-video-pull="mobile">Ambil &amp; Simpan</button></div></div>
                    <p class="video-card-note is-online" id="mobileOnline" hidden><b>↗</b><span></span></p>
                    <p class="video-card-note" id="mobileNote" hidden><b>i</b>Versi mobile belum ada. Tur memakai video desktop yang dipotong otomatis agar memenuhi layar ponsel; unggah video mobile bila ingin hasil yang pas.</p>
                    <video id="mobilePreview" controls playsinline></video>
                    <label class="upload-box"><span>Pilih video mobile (WebM/MP4)</span><input type="file" id="mobileFile" accept="video/webm,video/mp4,.webm,.mp4"></label>
                </article>
                <article class="video-card">
                    <div class="video-card-head">
                        <div>
                            <strong>Desktop</strong>
                            <small id="desktopFileName">video/desktop.webm / .mp4</small>
                            <small class="video-meta-info" id="desktopMeta" hidden></small>
                        </div>
                        <div class="video-card-head-actions">
                            <button type="button" class="video-load-btn" id="desktopLoadBtn" data-video-load="desktop" title="Muat ulang video &amp; cek update terbaru">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                                <span>Load</span>
                            </button>
                            <span id="desktopStatus" class="media-status">Memeriksa…</span>
                        </div>
                    </div>
                    <div class="video-card-note is-update" id="desktopUpdateBanner" hidden><b>!</b><div class="video-update-body"><span class="video-update-text"></span><button type="button" class="video-pull-btn" data-video-pull="desktop">Ambil &amp; Simpan</button></div></div>
                    <p class="video-card-note is-online" id="desktopOnline" hidden><b>↗</b><span></span></p>
                    <video id="desktopPreview" controls playsinline></video>
                    <label class="upload-box"><span>Pilih video desktop (WebM/MP4)</span><input type="file" id="desktopFile" accept="video/webm,video/mp4,.webm,.mp4"></label>
                </article>
            </div>
            <div class="voice-progress" id="videoProgress" data-cms-toast>Pilih satu atau dua video (WebM atau MP4) untuk diunggah.</div>
            <div class="video-upload-bar" id="videoUploadBar" role="progressbar" aria-label="Progres upload video" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" hidden><span></span></div>
            <div class="actions"><button type="button" class="translate" id="cancelVideoUpload" hidden>Batalkan upload</button><button type="button" class="save" id="uploadVideo">Upload & Timpa Video</button></div>
        </section>
    <?php elseif ($activeTab === 'urlloc'): require __DIR__ . '/lokasi-url-pane.php'; ?>
    <?php elseif ($activeTab === 'kalibrasi'): require __DIR__ . '/panorama-calibration-pane.php'; ?>
    <?php elseif ($activeTab === 'inventaris'): $jenis = ($_GET['jenis'] ?? '') === 'video360' ? 'video360' : 'oi';
        $oiOffNote = 'Tidak aktif: tidak dipakai di tur, hanya data pendukung untuk AI Guide Node.';
        $oiActiveTotal = count(array_filter($inventoryObjects, static fn(array $r): bool => !empty($r['active']))); $oiOffTotal = count($inventoryObjects) - $oiActiveTotal;
        $oiStatus = in_array($_GET['status'] ?? '', ['aktif', 'nonaktif'], true) ? (string) $_GET['status'] : '';
        $oiRows = $oiStatus === '' ? $inventoryObjects : array_values(array_filter($inventoryObjects, static fn(array $r): bool => !empty($r['active']) === ($oiStatus === 'aktif')));
        $invTours = []; foreach ($oiRows as $row) { $invTours[$row['tour']] ??= ['name' => $row['tour_name'], 'n' => 0]; $invTours[$row['tour']]['n']++; }
        $invTour = isset($invTours[$_GET['lokasi'] ?? '']) ? (string) $_GET['lokasi'] : (string) (array_key_first($invTours) ?? '');
        $invLoc = $invTour !== '' ? '&lokasi=' . rawurlencode($invTour) : ''; ?>
        <section class="card section inventaris-editor">
            <div class="section-heading"><div><span class="step">IV</span><div><h2>Inventaris OI & Video 360</h2><p>Daftar semua Object Informasi dan Video 360 per lokasi. Video 360 diambil dari tab Video 360 (<code>assets/360/hotspots.json</code>: hotspot di panorama dan daftar kanan atas) dan dari video di <code>pano.xml</code>.</p></div></div><div class="config-heading-actions"><span><?= $oiActiveTotal ?> OI aktif · <?= $oiOffTotal ?> tidak aktif · <?= count($inventoryVideos) ?> video</span></div></div>
            <nav class="language-section-tabs" aria-label="Jenis inventaris">
                <a class="<?= $jenis === 'oi' ? 'active' : '' ?>" href="?tab=inventaris&jenis=oi">Object Informasi <span><?= $oiActiveTotal ?></span></a>
                <a class="<?= $jenis === 'video360' ? 'active' : '' ?>" href="?tab=inventaris&jenis=video360">Video 360 <span><?= count($inventoryVideos) ?></span></a>
            </nav>
            <?php if ($jenis === 'oi'): ?>
            <nav class="oi-status-filter" aria-label="Status Object Informasi">
                <a class="<?= $oiStatus === '' ? 'active' : '' ?>" href="?tab=inventaris&jenis=oi<?= e($invLoc) ?>">Semua <span><?= count($inventoryObjects) ?></span></a>
                <a class="<?= $oiStatus === 'aktif' ? 'active' : '' ?>" href="?tab=inventaris&jenis=oi&status=aktif<?= e($invLoc) ?>">Aktif <span><?= $oiActiveTotal ?></span></a>
                <a class="<?= $oiStatus === 'nonaktif' ? 'active' : '' ?>" href="?tab=inventaris&jenis=oi&status=nonaktif<?= e($invLoc) ?>">Tidak aktif <span><?= $oiOffTotal ?></span></a>
                <button type="button" class="oi-info" data-oi-note="<?= e($oiOffNote) ?>" title="<?= e($oiOffNote) ?>" aria-label="Info: <?= e($oiOffNote) ?>"><span data-lucide="info"></span></button>
            </nav>
            <div class="inv-layout">
                <aside class="inv-side">
                    <label class="inv-loc"><span>Lokasi</span><select id="invLokasi"><?php foreach ($invTours as $tourId => $tourInfo): ?><option value="<?= e($tourId) ?>"<?= $tourId === $invTour ? ' selected' : '' ?>><?= e($tourInfo['name']) ?> (<?= (int) $tourInfo['n'] ?>)</option><?php endforeach; ?></select></label>
                    <div class="inv-list" id="invList" aria-label="Object Informasi">
                        <?php foreach ($oiRows as $row): ?>
                        <button type="button" class="inv-item<?= empty($row['active']) ? ' is-off' : '' ?><?= empty($row['pos']) ? ' no-pos' : '' ?>" data-tour="<?= e($row['tour']) ?>"<?= $row['tour'] !== $invTour ? ' hidden' : '' ?> data-inv="<?= e(json_encode(['url' => $row['url'], 'pos' => $row['pos'], 'node' => str_replace(['{', '}'], '', $row['nodeID']), 'tour' => $row['tour_name'], 'title' => $row['title'], 'target' => $row['targetID']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"><span class="inv-item__no"><?= (int) $row['no'] ?></span><span class="inv-item__body"><b><?= e($row['title'] !== '' ? $row['title'] : '(tanpa judul)') ?></b><small><?= e($row['targetID']) ?> · <?= e($row['nodeID']) ?><?= empty($row['pos']) ? ' · posisi tidak ditemukan' : '' ?></small></span><?php if (empty($row['active'])): ?><span class="oi-badge is-off">Tidak aktif</span><?php endif; ?></button>
                        <?php endforeach; ?>
                        <?php if ($oiRows === []): ?><div class="dashboard-empty"><?= $inventoryObjects === [] ? 'Belum ada Object Informasi.' : 'Tidak ada Object Informasi dengan status ini.' ?></div><?php endif; ?>
                    </div>
                </aside>
                <div class="inv-preview" id="invPreview">
                    <header><div><strong data-inv-title>Pratinjau Object Informasi</strong><small data-inv-note>Pilih Object Informasi di daftar kiri untuk melihat posisinya di panorama.</small></div><a href="#" target="_blank" rel="noopener" data-inv-newtab hidden>Buka di tab baru ↗</a></header>
                    <div class="inv-preview-stage"><iframe title="Pratinjau panorama Object Informasi" allow="autoplay; fullscreen; gyroscope; accelerometer; magnetometer" allowfullscreen></iframe><span class="inv-preview-cross" aria-hidden="true"></span><div class="inv-preview-empty" data-inv-empty>Pilih Object Informasi di daftar kiri</div></div>
                </div>
            </div>
            <script>
            // Pratinjau Inventaris: daftar OI per lokasi di kiri, panorama di kanan menghadap WebElement OI yang dipilih.
            // Tur yang sama dipindah langsung lewat API Pano2VR di iframe (tanpa muat ulang); tur lain dimuat ulang.
            (() => {
                const box = document.getElementById('invPreview'), list = document.getElementById('invList'), loc = document.getElementById('invLokasi'); if (!box || !list) return;
                const frame = box.querySelector('iframe'), title = box.querySelector('[data-inv-title]'), note = box.querySelector('[data-inv-note]');
                const newtab = box.querySelector('[data-inv-newtab]'), empty = box.querySelector('[data-inv-empty]');
                let loadedUrl = '', active = null;
                const FOV = 60;
                window.cmsSkipTourIntro?.(frame);
                const hrefFor = d => { const u = new URL(d.url, document.baseURI); u.search = '?cms_preview=' + Date.now(); u.hash = '#' + [d.pos ? d.pos.node : d.node].concat(d.pos ? [Number(d.pos.pan).toFixed(2), Number(d.pos.tilt).toFixed(2), FOV] : []).join(','); return u.href; };
                const playerOf = () => { try { const p = frame.contentWindow && frame.contentWindow.pano; return p && typeof p.getCurrentNode === 'function' ? p : null; } catch (_) { return null; } };
                const aim = d => {
                    const p = playerOf(); if (!p || !d.pos) return false;
                    const target = String(d.pos.pano).replace(/[{}]/g, '');
                    if (String(p.getCurrentNode()).replace(/[{}]/g, '') === target) { p.moveTo(d.pos.pan, d.pos.tilt, FOV, 1.5); return true; }
                    let done = false;   // Pano2VR tidak selalu punya removeListener: tandai sekali pakai
                    const once = () => { if (done) return; done = true; setTimeout(() => p.setPanTiltFov(d.pos.pan, d.pos.tilt, FOV), 50); };
                    p.addListener('changenode', once); p.openNext('{' + target + '}'); return true;
                };
                const show = item => {
                    let d; try { d = JSON.parse(item.dataset.inv); } catch (_) { return; }
                    active?.classList.remove('is-selected'); active?.removeAttribute('aria-current'); active = item; item.classList.add('is-selected'); item.setAttribute('aria-current', 'true');
                    title.textContent = d.title + ' · ' + d.tour;
                    note.textContent = d.pos ? d.target + ' di ' + d.pos.node + ' · tanda + di tengah = titik OI' : d.target + ' tidak ditemukan di pano.xml node ' + d.node + ', panorama dibuka tanpa arah.';
                    note.classList.toggle('is-warn', !d.pos);
                    const href = hrefFor(d); newtab.href = href; newtab.hidden = false; empty.hidden = true;
                    if (d.url === loadedUrl && aim(d)) return;
                    loadedUrl = d.url; frame.src = href;
                };
                // Ganti lokasi: tampilkan OI lokasi itu, langsung pratinjau OI pertama, dan simpan di alamat (filter status ikut membawa lokasi).
                const pickLocation = id => {
                    let first = null;
                    list.querySelectorAll('.inv-item').forEach(item => { const on = item.dataset.tour === id; item.hidden = !on; if (on && !first) first = item; });
                    list.scrollTop = 0;
                    const url = new URL(location.href); url.searchParams.set('lokasi', id); history.replaceState(null, '', url);
                    document.querySelectorAll('.oi-status-filter a').forEach(a => { const u = new URL(a.href); u.searchParams.set('lokasi', id); a.href = u.href; });
                    if (first) show(first);
                };
                loc?.addEventListener('change', () => pickLocation(loc.value));
                list.addEventListener('click', e => { const item = e.target.closest('.inv-item'); if (item) show(item); });
                list.addEventListener('keydown', e => {
                    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
                    const items = [...list.querySelectorAll('.inv-item:not([hidden])')], i = items.indexOf(document.activeElement); if (i < 0) return;
                    const next = items[i + (e.key === 'ArrowDown' ? 1 : -1)]; if (next) { e.preventDefault(); next.focus(); show(next); }
                });
                if (loc) pickLocation(loc.value);
            })();
            </script>
            <?php else: ?>
            <?php // Video 360 dikelompokkan per lokasi: satu kartu per lokasi, isinya video beserta panorama tempatnya dipasang.
            $invGroups = []; foreach ($inventoryVideos as $row) $invGroups[$row['tour']][] = $row;
            // project dengan lokasi baru: lokasi baru dikumpulkan di atas dengan judul sendiri, lokasi lama di bawahnya
            $invBlocks = $video360Split === null ? ['' => $invGroups] : array_filter([
                count($newLocationIds) . ' Lokasi Baru' => array_filter($invGroups, static fn($t): bool => in_array((string) $t, $newLocationIds, true), ARRAY_FILTER_USE_KEY),
                'Lokasi Lama' => array_filter($invGroups, static fn($t): bool => !in_array((string) $t, $newLocationIds, true), ARRAY_FILTER_USE_KEY),
            ]); ?>
            <?php if ($video360Split !== null): $v360Qs = static fn(string $scope): string => '?' . http_build_query(array_merge($_GET, ['scope' => $scope])); ?>
            <nav class="v360-scope" aria-label="Lingkup Video 360">
                <a class="<?= $locationScope === 'semua' ? 'active' : '' ?>" href="<?= e($v360Qs('semua')) ?>"<?= $locationScope === 'semua' ? ' aria-current="true"' : '' ?>><strong><?= $video360Split['semua'] ?></strong><span>Semua lokasi<small><?= $video360Split['lokasi_baru'] + $video360Split['lokasi_lama'] ?> lokasi punya video</small></span></a>
                <a class="is-baru <?= $locationScope === 'baru' ? 'active' : '' ?>" href="<?= e($v360Qs('baru')) ?>"<?= $locationScope === 'baru' ? ' aria-current="true"' : '' ?>><strong><?= $video360Split['baru'] ?></strong><span><?= count($newLocationIds) ?> lokasi baru<small><?= $video360Split['lokasi_baru'] ?> lokasi punya video</small></span></a>
            </nav>
            <?php endif; ?>
            <?php if ($invGroups === []): ?>
            <p class="inv360-empty">Belum ada Video 360. Pasang hotspotnya di <a href="?tab=video360">tab Video 360</a>.</p>
            <?php else: ?>
            <?php foreach ($invBlocks as $invBlockName => $invBlockGroups): ?>
            <?php if ($invBlockName !== ''): ?><h3 class="v360-block"><?= e($invBlockName) ?> <span><?= array_sum(array_map('count', $invBlockGroups)) ?> video di <?= count($invBlockGroups) ?> lokasi</span></h3><?php endif; ?>
            <div class="inv360">
                <?php foreach ($invBlockGroups as $invTourId => $invRows): $invHasSpots = (bool) array_filter($invRows, static fn(array $r): bool => ($r['source'] ?? '') === 'hotspot'); ?>
                <section class="inv360-loc" aria-labelledby="inv360-<?= e($invTourId) ?>">
                    <header>
                        <div><h3 id="inv360-<?= e($invTourId) ?>"><a href="?tab=lokasi&amp;lokasi=<?= e($invTourId) ?>"><?= e($invRows[0]['tour_name']) ?></a></h3><small><?= e($invTourId) ?> · <?= count($invRows) ?> video</small></div>
                        <?php if ($invHasSpots): ?><a class="inv360-manage" href="?tab=video360&amp;lokasi=<?= e($invTourId) ?>">Atur hotspot</a><?php endif; ?>
                    </header>
                    <ul>
                        <?php foreach ($invRows as $row): $invSec = (int) ($row['duration'] ?? 0); $invPano = trim((string) ($row['pano_name'] ?? '')); ?>
                        <li>
                            <span class="inv360-thumb"><?php if (($row['thumb'] ?? '') !== ''): ?><img src="<?= e($row['thumb']) ?>" alt="" loading="lazy"><?php endif; ?><?php if ($invSec > 0): ?><b><?= intdiv($invSec, 60) ?>:<?= str_pad((string) ($invSec % 60), 2, '0', STR_PAD_LEFT) ?></b><?php endif; ?></span>
                            <div class="inv360-meta">
                                <strong><?= e(($row['title'] ?? '') !== '' ? $row['title'] : $row['video']) ?></strong>
                                <?php if (($row['source'] ?? '') === 'daftar'): ?><small>Dibuka lewat tombol Video 360 di kanan atas tur</small><?php else: ?><small>Panorama <?= $invPano !== '' ? e($invPano) . ' · ' : '' ?><code><?= e($row['node']) ?></code></small><?php endif; ?>
                                <small><?= e($row['video']) ?> · <?= ['hotspot' => 'hotspot Video 360', 'daftar' => 'daftar kanan atas'][$row['source'] ?? ''] ?? 'video di pano.xml' ?></small>
                            </div>
                            <?php if (empty($row['exists'])): ?><span class="inv360-miss">Berkas video tidak ditemukan</span><?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php elseif ($activeTab === 'video360'): ?>
        <section class="card section video360-editor">
            <div class="section-heading"><div><span class="step">360</span><div><h2>Folder Video 360</h2><p>Setiap item merupakan folder tersendiri di assets/360/videos. Mendukung single-file MP4 H.264 (aman iPhone &amp; Web) dan HLS.</p></div></div><div class="config-heading-actions"><span><?= count($video360Items) ?> folder</span><button type="button" class="translate" id="launchVideo360Encoder">⚙ Buka Encoder GUI</button></div></div>
            <form id="video360UploadForm" class="video360-upload-form">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['cms_csrf']) ?>">
                <label><span>Nama Folder / ID Video</span><input name="video_id" id="video360Id" required pattern="[a-z0-9](?:[a-z0-9_-]{0,62}[a-z0-9])?" placeholder="contoh: pantai-pandawa-tepi-pantai (boleh ID lama untuk timpa sumber)"></label>
                <label class="upload-box"><span>Upload Video Sumber</span><small>MP4, WebM, MOV, atau MKV. File masuk ke folder ID di atas.</small><input type="file" name="files[]" id="video360Files" accept="video/*,.mp4,.webm,.mov,.mkv" required></label>
                <label style="display:flex;align-items:center;gap:8px;grid-column:1/-1;cursor:pointer;font-size:.92rem;"><input type="checkbox" name="auto_convert" id="video360AutoConvert" value="1" checked style="width:auto;margin:0;"><span>Konversi otomatis ke <strong>MP4 Multi-Kualitas</strong> (<?= implode(', ', array_map(static fn(string $q): string => '<code>' . e($q) . '</code>', v360TierLabels($video360Root . '/x'))) ?> + <code>faststart</code>, Auto = 720p, aman iPhone/Safari &amp; Web)</span></label>
                <div class="voice-progress" id="video360Progress" data-cms-toast>Tambahkan folder baru (atau masukkan ID yang sudah ada) beserta video sumber. Centang konversi otomatis untuk langsung membuat single-file MP4.</div>
                <div class="actions"><button type="submit" class="save">＋ Upload &amp; Proses Video 360</button></div>
            </form>
            <?php // project dengan lokasi baru: folder dikelompokkan (lokasi baru, lokasi lama, belum dipasang); project lain satu daftar seperti biasa
            $v360Blocks = ['' => $video360Items];
            if ($video360Split !== null) {
                $v360Blocks = [count($newLocationIds) . ' Lokasi Baru' => [], 'Lokasi Lama' => [], 'Belum dipasang di tur' => []];
                $v360BlockKeys = array_keys($v360Blocks);
                foreach ($video360Items as $videoId => $item) $v360Blocks[$v360BlockKeys[!isset($video360Owner[$videoId]) ? 2 : ($video360Owner[$videoId]['baru'] ? 0 : 1)]][$videoId] = $item;
                if ($locationScope === 'baru') $v360Blocks = array_slice($v360Blocks, 0, 1, true);
                $v360Blocks = array_filter($v360Blocks);
            } ?>
            <?php if ($video360Split !== null): $v360Qs = static fn(string $scope): string => '?' . http_build_query(array_merge($_GET, ['scope' => $scope])); ?>
            <nav class="v360-scope" aria-label="Lingkup Video 360">
                <a class="<?= $locationScope === 'semua' ? 'active' : '' ?>" href="<?= e($v360Qs('semua')) ?>"<?= $locationScope === 'semua' ? ' aria-current="true"' : '' ?>><strong><?= $video360Split['semua'] ?></strong><span>Semua lokasi<small><?= $video360Split['lokasi_baru'] + $video360Split['lokasi_lama'] ?> lokasi punya video</small></span></a>
                <a class="is-baru <?= $locationScope === 'baru' ? 'active' : '' ?>" href="<?= e($v360Qs('baru')) ?>"<?= $locationScope === 'baru' ? ' aria-current="true"' : '' ?>><strong><?= $video360Split['baru'] ?></strong><span><?= count($newLocationIds) ?> lokasi baru<small><?= $video360Split['lokasi_baru'] ?> lokasi punya video</small></span></a>
            </nav>
            <?php endif; ?>
            <?php foreach ($v360Blocks as $v360BlockName => $v360BlockItems): ?>
            <?php if ($v360BlockName !== ''): ?><h3 class="v360-block"><?= e($v360BlockName) ?> <span><?= count($v360BlockItems) ?> video</span></h3><?php endif; ?>
            <div class="video360-list">
                <?php foreach ($v360BlockItems as $videoId => $item):
                    $v360OwnerNames = array_map(static fn(string $t): string => trim((string) ($database[$t]['bahasa']['id']['lokasi'] ?? '')) ?: humanizeLocationId($t), $video360Owner[$videoId]['tours'] ?? []);
                    $jobRunning = is_array($item['job'] ?? null) && ($item['job']['state'] ?? '') === 'running';
                    $jobPct = $jobRunning ? (int) ($item['job']['pct'] ?? 0) : 0;
                    $sizeMb = ($item['bytes'] ?? 0) > 0 ? round($item['bytes'] / 1048576, 1) . ' MB' : '';
                    $mode = (string) ($item['mode'] ?? 'none');
                    if ($jobRunning) {
                        $statusText = 'Mengonversi MP4… ' . $jobPct . '%';
                        $statusClass = 'pending';
                    } elseif ($mode === 'mp4-multi') {
                        $lbls = !empty($item['labels']) ? implode('/', $item['labels']) : '720p–8K';
                        $statusText = 'Siap · MP4 (' . $lbls . ')';
                        $statusClass = 'ready';
                    } elseif ($mode === 'mp4') {
                        $statusText = 'Siap · MP4 Single' . ($sizeMb !== '' ? ' (' . $sizeMb . ')' : '');
                        $statusClass = 'ready';
                    } elseif ($mode === 'webm') {
                        $statusText = 'Siap · WebM VP9' . ($sizeMb !== '' ? ' (' . $sizeMb . ')' : '');
                        $statusClass = 'ready';
                    } elseif ($mode === 'hls') {
                        $statusText = 'Siap · HLS Multi-Res';
                        $statusClass = 'ready';
                    } else {
                        $statusText = 'Video sumber · siap convert';
                        $statusClass = 'pending';
                    }
                ?>
                <article class="card video360-item" data-video360-id="<?= e($videoId) ?>"<?= $jobRunning ? ' data-video360-running="1"' : '' ?>>
                    <div><strong><?= e($videoId) ?></strong><small><?= $v360OwnerNames !== [] ? e(implode(', ', $v360OwnerNames)) . ' · ' : '' ?>assets/360/videos/<?= e($videoId) ?>/</small></div>
                    <span class="media-status <?= $statusClass ?>" data-video360-status><?= e($statusText) ?></span>
                    <div class="actions"><button type="button" class="translate" data-video360-preview="<?= e($videoId) ?>" <?= $item['ready'] ? '' : 'disabled' ?>>▶ Preview</button><?php if (!empty($item['hasSource'])): ?><button type="button" data-video360-convert="<?= e($videoId) ?>" <?= $jobRunning ? 'disabled' : '' ?>><?= $mode === 'mp4' ? '↻ Re-convert MP4' : '⚡ Convert MP4' ?></button><?php endif; ?><button type="button" data-video360-copy="<?= e($item['code']) ?>">⧉ Salin JS</button><button type="button" data-video360-edit="<?= e($videoId) ?>">✎ Edit ID</button><button type="button" class="danger" data-video360-delete="<?= e($videoId) ?>">Hapus</button></div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </section>
        <?php require __DIR__ . '/video360-hotspot-pane.php'; ?>
    <?php elseif ($activeTab === 'optimizer'): ?>
        <section class="card section optimizer-editor">
            <div class="section-heading"><div><span class="step">OP</span><div><h2>Media Optimizer</h2><p>Konversi JPG/PNG menjadi WebP, resize, kompres, dan backup otomatis.</p></div></div><button type="button" class="translate" id="scanOptimizer">↻ Scan Ulang</button></div>
            <div class="optimizer-notice"><strong>Aman untuk aset tur</strong><span>Folder tiles dan library tidak diproses. File asli disimpan ke <code>.media-backups</code>, kemudian referensi pada XML, JS, HTML, JSON, dan CSS diperbarui otomatis.</span></div>
            <div class="optimizer-controls"><label><span>Lebar maksimum</span><select id="optimizerMaxWidth"><option value="1280">1280 px</option><option value="1920" selected>1920 px</option><option value="2560">2560 px</option><option value="4096">4096 px</option></select></label><label><span>Kualitas WebP</span><select id="optimizerQuality"><option value="70">70 — kecil</option><option value="82" selected>82 — rekomendasi</option><option value="90">90 — tinggi</option></select></label><div><strong id="optimizerSummary">Memindai gambar…</strong><small>Gambar rekomendasi akan dipilih otomatis.</small></div></div>
            <div class="optimizer-list-head"><label><input type="checkbox" id="optimizerSelectAll"> Pilih semua</label><span id="optimizerSelected">0 gambar dipilih</span></div>
            <div class="optimizer-list" id="optimizerList"><div class="optimizer-loading">Memindai aset gambar…</div></div>
            <div class="voice-progress" id="optimizerProgress" data-cms-toast>Siap memindai dan mengoptimasi gambar.</div>
            <div class="actions"><button type="button" class="save" id="runOptimizer">Optimasi Gambar Terpilih</button></div>
        </section>
    <?php else: ?>
        <section class="card section audit-editor" data-view="<?= e($auditView) ?>" data-mode="<?= $auditView === 'translation' ? 'translation' : 'panorama' ?>">
            <div class="section-heading"><div><span class="step"><?= $auditView === 'translation' ? 'TR' : 'PE' ?></span><h2><?= $auditView === 'translation' ? 'Terjemahan pano.xml' : 'Panorama Editor' ?></h2><?php if ($auditView !== 'translation' && !empty($auditResult['stats']['panoramas'])): ?><button type="button" class="translate" id="autoHotspotConnect">Auto Hotspot Connect</button><button type="button" class="ac-map-open ac-view-open" id="acViewOpen" disabled aria-haspopup="dialog" title="Peta koneksi hotspot yang sudah ada"><svg viewBox="0 0 120 40" aria-hidden="true"></svg><span><strong>Peta koneksi</strong><small>Memeriksa hotspot…</small></span></button><?php endif; ?></div><p><?= $auditView === 'translation' ? 'Judul panorama dan hotspot tur ini dalam semua bahasa. Kolom yang belum diterjemahkan langsung ditandai.' : 'Sunting semua yang ada di panorama tur ini: hotspot, Objek Info, Video 360, dan lokasi terdekat langsung di tur asli, daftar pano.xml, serta URL Lokasi.' ?> <a href="?tab=inspector&amp;lokasi=<?= e($selectedId) ?>">Inspeksi lengkap di tab Inspector</a></p></div>
            <?php if (!empty($auditResult['stats']['panoramas'])) require __DIR__ . '/hotspot-connect.php'; ?>
            <?php
                // Tur tanpa blok terjemahan Pano2VR: tampilkan kolom bahasa dari registry CMS (en/zh/ar). Blok dibuat otomatis saat disimpan.
                if ($auditResult !== null && ($auditResult['translationUsed'] ?? true) === false) {
                    $virtualLanguages = [];
                    foreach ($languageRegistry as $registryCode => $registryLanguage) if ($registryCode !== 'id') $virtualLanguages[] = (string) ($registryLanguage['pano'] ?? $registryCode);
                    if ($virtualLanguages !== []) {
                        $auditResult['languages'] = $virtualLanguages;
                        $auditResult['displayLanguageIndexes'] = array_keys($virtualLanguages);
                        foreach ($auditResult['translations'] as &$virtualRow) { $virtualRow['values'] = array_fill(0, count($virtualLanguages), ''); $virtualRow['missingCount'] = count($virtualLanguages); }
                        unset($virtualRow);
                        $auditResult['stats']['warnings'] = count($auditResult['translations']) * count($virtualLanguages);
                    }
                }
                if ($auditResult !== null): $stats = $auditResult['stats'];
                    // Memori perubahan: bila pano.xml (mis. hasil export ulang) kehilangan penamaan/terjemahan yang pernah disimpan lewat CMS, tawarkan menerapkannya lagi.
                    $memoryPlan = null;
                    try {
                        $memoryTourDir = $projectRoot . '/' . $detectedTours[$auditId]['path'];
                        $memoryDom = new DOMDocument('1.0', 'UTF-8');
                        if (@$memoryDom->load($memoryTourDir . '/pano.xml')) {
                            panoMemorySeed($memoryTourDir, $memoryDom);
                            $memoryData = panoMemoryLoad($memoryTourDir);
                            $memoryPlan = $memoryData !== null ? panoMemoryPlan($memoryDom, $memoryData) : null;
                            if ($memoryPlan !== null && ($memoryPlan['count'] === 0 || $memoryPlan['hash'] === ($memoryData['ignored'] ?? ''))) $memoryPlan = null;
                        }
                    } catch (Throwable $memoryError) { $memoryPlan = null; }
                    // Load Hotspot: hotspot yang posisinya berbeda dari catatan memori + deteksi penitikan baru (lencana + pemberitahuan di tombol "Load Hotspot")
                    $hotspotLoadInitial = null;
                    try {
                        if (isset($memoryDom, $memoryData) && $memoryData !== null) {
                            $hlPin = $selectedPinningInfo ?? hlDetectPinningChange($memoryTourDir, $memoryData, $selectedPackDir ?? null);
                            $hotspotLoadInitial = ['summary' => hlScan($memoryDom, $memoryData)['summary'], 'pinning' => $hlPin];
                        }
                    } catch (Throwable $hotspotLoadError) { $hotspotLoadInitial = null; }
                ?>
                <?php if ($memoryPlan !== null):
                    $memoryRows = [];
                    foreach ($memoryPlan['translations'] as $item) $memoryRows[] = ['Terjemahan', $item['source'] . ' · ' . $item['code'], '', $item['value']];
                    foreach ($memoryPlan['panoramas'] as $item) $memoryRows[] = ['Panorama', $item['node'] . ' · ' . $item['field'], $item['from'], $item['value']];
                    foreach ($memoryPlan['hotspots'] as $item) $memoryRows[] = ['Hotspot', $item['node'] . '/' . $item['hotspot'] . ' · ' . ($item['field'] === 'size' ? 'ukuran' : $item['field']), $item['from'], $item['show'] ?? $item['value']];
                    foreach ((array) ($memoryPlan['start'] ?? []) as $item) $memoryRows[] = ['Panorama awal', 'Start tur', $item['from'], $item['value']];
                ?>
                <div class="memory-banner" id="panoMemoryBanner" role="status">
                    <div class="memory-banner-head">
                        <span class="memory-icon" aria-hidden="true">&#8635;</span>
                        <div><strong><?= e((string) $memoryPlan['count']) ?> perubahan tersimpan belum ada di pano.xml</strong><small>Biasanya terjadi setelah tur di-export ulang dari Pano2VR. Terjemahan hanya mengisi yang <b>kosong</b>, tidak menimpa terjemahan yang sudah ada.</small></div>
                        <div class="memory-actions"><button type="button" class="save" id="panoMemoryApply">Terapkan ulang (<?= e((string) $memoryPlan['count']) ?>)</button><button type="button" class="pe-link" id="panoMemoryIgnore">Abaikan</button></div>
                    </div>
                    <details><summary>Lihat rincian</summary><ul>
                        <?php foreach (array_slice($memoryRows, 0, 60) as [$kind, $label, $from, $to]): ?><li><b><?= e($kind) ?></b><span><?= e($label) ?></span><em><?= $from !== '' ? e($from) . ' → ' : '' ?><?= e($to) ?></em></li><?php endforeach; ?>
                        <?php if (count($memoryRows) > 60): ?><li><span>…dan <?= count($memoryRows) - 60 ?> lainnya</span></li><?php endif; ?>
                    </ul></details>
                </div>
                <script>
                (() => {
                    const call = async mode => {
                        if (window.cmsPanoEditorDirty) { cmsToast('Simpan dulu perubahan yang sedang diedit di editor pano.xml, lalu coba lagi.'); return; }
                        const buttons = document.querySelectorAll('#panoMemoryBanner button'); buttons.forEach(button => { button.disabled = true; });
                        try {
                            const response = await fetch('api.php?action=pano-memory', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({csrf:<?= json_encode($_SESSION['cms_csrf']) ?>, id_lokasi:<?= json_encode($auditId) ?>, mode})});
                            const result = await response.json();
                            if (!response.ok || !result.success) throw new Error(result.message || 'Gagal.');
                            const banner = document.getElementById('panoMemoryBanner'); banner.classList.add('is-done'); banner.querySelector('.memory-banner-head strong').textContent = '\u2713 ' + result.message;
                            setTimeout(() => location.reload(), mode === 'apply' ? 900 : 300);
                        } catch (error) { cmsToast('Gagal: ' + error.message); buttons.forEach(button => { button.disabled = false; }); }
                    };
                    document.getElementById('panoMemoryApply')?.addEventListener('click', () => call('apply'));
                    document.getElementById('panoMemoryIgnore')?.addEventListener('click', () => call('ignore'));
                })();
                </script>
                <?php endif; ?>
                <div class="audit-summary"><div><strong><?= e($stats['panoramas']) ?></strong><span>Panorama</span></div><div><strong><?= e($stats['hotspots']) ?></strong><span>Hotspot</span></div><?php $auditErrors = array_values(array_filter($auditResult['issues'], static fn(array $issue): bool => ($issue['level'] ?? '') === 'error')); $linkIssueCount = count(array_filter($auditErrors, static fn(array $issue): bool => ($issue['type'] ?? '') === 'Link kosong')); ?><div class="audit-error"><strong><?= e($linkIssueCount) ?></strong><span>Link belum diisi</span></div><div class="audit-warning"><strong><?= e($stats['warnings']) ?></strong><span>Terjemahan kosong</span></div></div>
                <?php if ($auditErrors !== []):
                    $panoramaTitleByNode = []; foreach ($selectedPanoramas as $panoramaItem) $panoramaTitleByNode[strtolower((string) $panoramaItem['nodeId'])] = (string) ($panoramaItem['title'] !== '' ? $panoramaItem['title'] : $panoramaItem['nodeId']);
                ?>
                <div class="audit-issues" role="alert">
                    <div class="audit-issues-head"><strong><?= count($auditErrors) ?> masalah perlu diperbaiki</strong><span>Klik “Lihat” untuk langsung ke lokasinya.</span></div>
                    <ul>
                    <?php foreach ($auditErrors as $issue):
                        $isLink = ($issue['type'] ?? '') === 'Link kosong';
                        [$issueNode, $issueHotspot] = array_pad(array_map('trim', explode('/', (string) ($issue['location'] ?? ''), 2)), 2, '');
                        $issueTitle = $panoramaTitleByNode[strtolower($issueNode)] ?? '';
                    ?>
                        <li>
                            <span class="audit-issue-type <?= $isLink ? 'is-link' : 'is-other' ?>"><?= e((string) ($issue['type'] ?? 'Masalah')) ?></span>
                            <span class="audit-issue-text">
                                <?php if ($isLink): ?><strong><?= e($issueTitle !== '' ? $issueTitle : $issueNode) ?></strong><small><?= e($issueNode) ?> · hotspot <?= e($issueHotspot) ?></small><?php else: ?><strong><?= e((string) ($issue['location'] ?? '')) ?></strong><?php endif; ?>
                                <em><?= e((string) ($issue['message'] ?? '')) ?></em>
                            </span>
                            <?php if ($isLink): ?><button type="button" class="pe-link" data-audit-jump="hotspot" data-node="<?= e($issueNode) ?>" data-hotspot="<?= e($issueHotspot) ?>">Lihat</button>
                            <?php elseif (($issue['type'] ?? '') === 'Terjemahan'): ?><button type="button" class="pe-link" data-audit-jump="translation">Lihat</button><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                </div>
                <script>
                document.addEventListener('click', event => {
                    const button = event.target.closest('[data-audit-jump]'); if (!button) return;
                    const flash = element => { element.classList.add('audit-flash'); setTimeout(() => element.classList.remove('audit-flash'), 2400); };
                    if (button.dataset.auditJump === 'translation') {
                        const tPanel = document.querySelector('[data-pano-editor-panel="translation"]');
                        if (!tPanel || !tPanel.classList.contains('active')) { location.href = '?tab=terjemahan&lokasi=' + encodeURIComponent(<?= json_encode($selectedId) ?>); return; }   // Terjemahan = tab sendiri
                        const panel = tPanel; panel?.scrollIntoView({behavior:'smooth', block:'start'}); if (panel) flash(panel);
                        return;
                    }
                    if (!document.querySelector('[data-pano-editor-tab="main"]')) { location.href = '?tab=panorama&view=list&lokasi=' + encodeURIComponent(<?= json_encode($selectedId) ?>); return; }   // dari tab Terjemahan: daftar hotspot ada di Panorama Editor
                    document.querySelector('[data-pano-editor-tab="main"]')?.click();
                    const group = Array.from(document.querySelectorAll('[data-hotspot-group]')).find(item => item.dataset.hotspotGroup === button.dataset.node);
                    if (!group) return;
                    group.open = true;
                    const card = Array.from(group.querySelectorAll('.pano-edit-card')).find(item => item.dataset.hotspotId === button.dataset.hotspot);
                    const target = card || group;
                    setTimeout(() => { target.scrollIntoView({behavior:'smooth', block:'center'}); flash(target); }, 60);
                });
                </script>
                <?php endif; ?>
                <div class="pano-editor-actions"><strong>Editor pano.xml</strong><span>Field yang belum lengkap langsung ditandai. Backup otomatis dibuat setiap kali menyimpan · <kbd>Ctrl</kbd>+<kbd>S</kbd> untuk simpan.</span><button type="button" class="oi-load-btn hs-load-btn" id="hsLoadBtn" title="Muat kembali posisi hotspot yang pernah Anda atur lewat CMS (Kalibrasi Hotspot, Edit di panorama, editor Object Informasi) bila tur di-export ulang dari Pano2VR dan posisinya kembali ke bawaan."><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v10"/><path d="m7.5 10 4.5 4.5 4.5-4.5"/><path d="M5 19h14"/></svg><span class="oi-load-label">Load Hotspot</span><b class="oi-load-count" hidden></b></button><button type="button" class="save" id="savePanoEditor" disabled>Simpan pano.xml</button></div>
                <script>
                // "Load Hotspot": panggil kembali posisi hotspot yang pernah diatur lewat CMS setelah pano.xml tertimpa export ulang (memori pano.xml; ditulis langsung ke pano.xml dengan cadangan).
                window.HsLoad?.init({
                    button: document.getElementById('hsLoadBtn'), url: 'hotspot-load.php', csrf: <?= json_encode($_SESSION['cms_csrf']) ?>, locationId: <?= json_encode($auditId) ?>,
                    initial: <?= json_encode($hotspotLoadInitial ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
                    toast: (message, kind) => window.cmsToast?.(message, kind), isDirty: () => window.cmsPanoEditorDirty === true,
                });
                </script>
                <?php $peTab = static fn(string $v): string => $auditView === $v ? 'active' : ''; ?><?php if ($auditView !== 'translation'): ?><nav class="pano-editor-tabs"><?php if ($hotspotLiveState !== null): ?><button type="button" class="<?= $peTab('live') ?>" data-pano-editor-tab="live" title="Pratinjau tur asli: hotspot, Objek Info, Video 360, dan lokasi terdekat dalam satu editor">Editor Panorama <span>tur asli</span></button><?php endif; ?><button type="button" class="<?= $peTab('list') ?>" data-pano-editor-tab="main">Daftar Panorama &amp; Hotspot <span><?= count($selectedPanoramas) ?> panorama</span><span data-tab-hotspot-count><?= count($auditResult['hotspots']) ?> hotspot</span></button><?php if ($lokasiUrlState !== null): ?><button type="button" class="<?= $peTab('url') ?>" data-pano-editor-tab="url">URL Lokasi <span><?= count(array_filter((array) ($lokasiUrlState['db']['links'][$selectedId] ?? []), static fn($l): bool => is_array($l) && isset($lokasiUrlState['db']['locations'][$l['to'] ?? '']))) ?></span></button><?php endif; ?></nav><?php endif; ?>
                <?php $needsTarget = static fn(array $hotspot): bool => trim((string) ($hotspot['url'] ?? '')) === '' && !str_contains(strtolower((string) ($hotspot['skinId'] ?? '')), '360_video_experience'); ?>
                <?php $missingHotspotCount = count(array_filter($auditResult['hotspots'], $needsTarget)); ?>
                <?php $originCount = array_count_values(array_filter(array_map(static fn(array $hotspot): string => (string) ($hotspot['origin'] ?? ''), $auditResult['hotspots']))); ?>
                <?php $hotspotsByNode = []; foreach ($auditResult['hotspots'] as $hotspotItem) $hotspotsByNode[strtolower((string) $hotspotItem['nodeId'])][] = $hotspotItem; ?><?php $hotspotEdits = []; try { if (isset($memoryTourDir)) $hotspotEdits = hotspotEditsLoad($memoryTourDir); } catch (Throwable $hotspotEditsError) { $hotspotEdits = []; } ?>
                <?php if ($hotspotLiveState !== null && $auditView !== 'translation'): ?><section class="pano-editor-panel<?= $auditView === 'live' ? ' active' : '' ?>" data-pano-editor-panel="live"><?php require __DIR__ . '/panorama-editor-pane.php'; ?></section><?php endif; ?>
                <?php if ($lokasiUrlState !== null): ?><section class="pano-editor-panel<?= $auditView === 'url' ? ' active' : '' ?>" data-pano-editor-panel="url"><?php $lkuListOnly = true; require __DIR__ . '/lokasi-url-pane.php'; ?></section><?php endif; ?>
                <section class="pano-editor-panel<?= $auditView === 'list' || ($auditView === 'live' && $hotspotLiveState === null) || ($auditView === 'url' && $lokasiUrlState === null) ? ' active' : '' ?>" data-pano-editor-panel="main">
                    <?php /* tab Darat / Drone: memisahkan panorama darat dan panorama udara (drone) beserta jumlahnya; $auditAirNodes dari index.php */
                    $kindCount = ['all' => [0, 0], 'ground' => [0, 0], 'air' => [0, 0]];
                    foreach ($selectedPanoramas as $kindPanorama) {
                        $kindKey = isset($auditAirNodes[strtolower((string) $kindPanorama['nodeId'])]) ? 'air' : 'ground';
                        $kindHotspots = count($hotspotsByNode[strtolower((string) $kindPanorama['nodeId'])] ?? []);
                        foreach (['all', $kindKey] as $kindBucket) { $kindCount[$kindBucket][0]++; $kindCount[$kindBucket][1] += $kindHotspots; }
                    } ?>
                    <div class="pe-kind-tabs" role="group" aria-label="Jenis panorama">
                        <?php foreach (['all' => 'Semua', 'ground' => 'Darat', 'air' => 'Drone'] as $kindKey => $kindLabel): [$kindPanos, $kindSpots] = $kindCount[$kindKey]; ?>
                        <button type="button" class="<?= $kindKey === 'all' ? 'active' : '' ?>" data-pano-kind="<?= $kindKey ?>" aria-pressed="<?= $kindKey === 'all' ? 'true' : 'false' ?>" <?= $kindPanos === 0 ? 'disabled' : '' ?> title="<?= e($kindPanos === 0 ? 'Lokasi ini tidak punya panorama ' . strtolower($kindLabel) : $kindPanos . ' panorama' . ($kindKey === 'all' ? '' : ' ' . strtolower($kindLabel)) . ', ' . $kindSpots . ' hotspot') ?>"><?= e($kindLabel) ?> <b><?= $kindPanos ?></b><small>panorama</small></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="pe-toolbar">
                        <input type="search" class="pe-search" id="hotspotSearch" placeholder="Cari panorama, hotspot, atau node ID…" aria-label="Cari panorama atau hotspot">
                        <div class="pe-chips"><button type="button" class="active" data-hotspot-filter="all">Semua</button><button type="button" data-hotspot-filter="missing">Belum ada tujuan <b data-missing-count><?= e($missingHotspotCount) ?></b></button><button type="button" data-hotspot-filter="untitled">Belum ada judul</button><button type="button" data-hotspot-filter="nogeo">Belum ada koordinat</button><button type="button" data-hotspot-filter="ai" title="Hotspot yang ditempatkan generator AI atau skrip (urutan atribut baku / sudut bulat di pano.xml)"><i class="pe-origin-dot is-ai" aria-hidden="true"></i>Penitikan AI <b class="pe-n"><?= e((string) ($originCount['ai'] ?? 0)) ?></b></button><button type="button" data-hotspot-filter="p2vr" title="Hotspot bawaan export Pano2VR (posisi diklik di editor Pano2VR)"><i class="pe-origin-dot is-p2vr" aria-hidden="true"></i>Penitikan Pano2VR <b class="pe-n"><?= e((string) ($originCount['p2vr'] ?? 0)) ?></b></button></div>
                        <div class="pe-toolbar-end"><button type="button" class="pe-link" data-hotspot-expand="1">Buka semua</button><button type="button" class="pe-link" data-hotspot-expand="0">Tutup semua</button></div>
                    </div>
                    <div class="pano-hotspot-groups" id="panoHotspotEditor">
                    <?php foreach ($selectedPanoramas as $sourcePanorama): $sourceHotspots = $hotspotsByNode[strtolower((string) $sourcePanorama['nodeId'])] ?? []; $groupMissing = count(array_filter($sourceHotspots, static fn(array $hotspot): bool => trim((string) ($hotspot['url'] ?? '')) === '' && !str_contains(strtolower((string) ($hotspot['skinId'] ?? '')), '360_video_experience'))); ?>
                    <?php $panoramaDomId = 'pe-cid-' . preg_replace('/[^a-z0-9_-]/i', '', (string) $sourcePanorama['nodeId']); ?>
                    <?php $groupAir = isset($auditAirNodes[strtolower((string) $sourcePanorama['nodeId'])]); ?>
                    <details class="pano-hotspot-group" data-hotspot-group="<?= e($sourcePanorama['nodeId']) ?>" data-pano-kind="<?= $groupAir ? 'air' : 'ground' ?>">
                        <summary>
                            <span class="pano-group-thumb" data-preview-node="<?= e($sourcePanorama['nodeId']) ?>" title="Klik untuk preview 360°"><?php if ($sourcePanorama['thumbnail'] !== ''): ?><img src="<?= e($sourcePanorama['thumbnail']) ?>" alt="" loading="lazy"><?php else: ?><i>360°</i><?php endif; ?><?php if ($groupAir): ?><em class="pe-thumb-kind" title="Panorama drone (udara)">Drone</em><?php endif; ?></span>
                            <span class="pe-group-text"><strong data-group-title><?= e($sourcePanorama['title'] !== '' ? $sourcePanorama['title'] : 'Panorama ' . $sourcePanorama['nodeId']) ?></strong><?php $groupKey = strtolower((string) $sourcePanorama['nodeId']); $groupIsStart = ($auditDefaults['start'] ?? '') === $groupKey; $groupIsDrone = ($auditDefaults['drone'] ?? '') === $groupKey; ?><?php if ($groupIsStart || $groupIsDrone): ?><span class="pe-idline"><?php endif; ?><small data-group-ids><?= e($sourcePanorama['nodeId']) ?><?= $sourcePanorama['customNodeId'] !== '' ? ' · ' . e($sourcePanorama['customNodeId']) : '' ?></small><?php if ($groupIsStart || $groupIsDrone): ?><?php if ($groupIsStart): ?><b class="pe-default is-start" title="Panorama yang pertama terbuka saat tur dimulai (tab Data › Panorama awal)">Panorama awal</b><?php endif; ?><?php if ($groupIsDrone): ?><b class="pe-default is-drone<?= !empty($auditDefaults['droneOn']) ? '' : ' is-off' ?>" title="<?= e('Panorama yang dibuka saat ikon drone ditekan di tur (tab Data › Drone)' . (!empty($auditDefaults['droneOn']) ? '' : '. Fitur drone sedang nonaktif, jadi belum dipakai tur')) ?>">Default drone<?= !empty($auditDefaults['droneOn']) ? '' : ' · nonaktif' ?></b><?php endif; ?></span><?php endif; ?></span>
                            <span class="pe-group-meta"><?php if ($hotspotLiveState !== null): ?><button type="button" class="pe-live-btn" data-hotspot-live="<?= e($sourcePanorama['nodeId']) ?>" title="Buka panorama ini dengan HUD asli Smart Kit untuk menggeser, menambah, menghapus, dan mengganti nama hotspot">Edit di panorama</button><?php endif; ?><?php $hsEdit = $hotspotEdits[strtolower((string) $sourcePanorama['nodeId'])] ?? null; if (is_array($hsEdit)): ?><b class="pe-done" title="Hotspot panorama ini sudah disimpan lewat Edit di panorama <?= e((string) (int) ($hsEdit['saves'] ?? 1)) ?> kali (<?= e((string) (int) ($hsEdit['changes'] ?? 0)) ?> perubahan). Terakhir: <?= e(hotspotEditsLabel((string) ($hsEdit['at'] ?? ''))) ?>">&#10003; Sudah diedit · <?= e(hotspotEditsLabel((string) ($hsEdit['at'] ?? ''))) ?></b><?php endif; ?><b class="pe-count"><?= count($sourceHotspots) ?> hotspot</b><?php $groupAi = count(array_filter($sourceHotspots, static fn(array $hotspot): bool => ($hotspot['origin'] ?? '') === 'ai')); $groupP2vr = count(array_filter($sourceHotspots, static fn(array $hotspot): bool => ($hotspot['origin'] ?? '') === 'p2vr')); $groupOriginTotal = $groupAi + $groupP2vr; ?><?php if ($groupOriginTotal > 0): $groupOrigin = $groupP2vr === 0 ? 'ai' : ($groupAi === 0 ? 'p2vr' : 'mix'); ?><b class="pe-origin is-<?= $groupOrigin ?>" title="<?= e(['ai' => 'Semua ' . $groupOriginTotal . ' hotspot panorama ini ditempatkan AI (generator AI / skrip).', 'p2vr' => 'Semua ' . $groupOriginTotal . ' hotspot panorama ini bawaan export Pano2VR.', 'mix' => $groupAi . ' dari ' . $groupOriginTotal . ' hotspot ditempatkan AI, sisanya bawaan Pano2VR.'][$groupOrigin]) ?>"><i aria-hidden="true"></i><?= e(['ai' => 'AI', 'p2vr' => 'Pano2VR', 'mix' => 'AI ' . $groupAi . '/' . $groupOriginTotal][$groupOrigin]) ?></b><?php endif; ?><b class="pe-warn" data-group-missing <?= $groupMissing === 0 ? 'hidden' : '' ?>><?= $groupMissing ?> belum ada tujuan</b><b class="pe-warn" data-group-untitled <?= $sourcePanorama['title'] !== '' ? 'hidden' : '' ?>>belum ada judul</b><b class="pe-warn" data-group-nogeo <?= $sourcePanorama['latitude'] !== '' && $sourcePanorama['longitude'] !== '' ? 'hidden' : '' ?>>belum ada koordinat</b></span>
                            <span class="pe-chevron" aria-hidden="true"></span>
                        </summary>
                        <section class="pe-pano-data" data-panorama-node-id="<?= e($sourcePanorama['nodeId']) ?>">
                            <header><strong>Data panorama</strong><span class="pe-dirty-badge">Diubah</span></header>
                            <div class="pe-pano-body">
                                <label class="pe-field"><span>Judul panorama</span><input data-panorama-field="title" value="<?= e($sourcePanorama['title']) ?>" placeholder="Belum ada judul"></label>
                                <div class="pe-id-row">
                                    <div class="pe-field pe-node"><span>Node ID</span><code title="Dibuat oleh Pano2VR, tidak dapat diubah"><?= e($sourcePanorama['nodeId']) ?></code></div>
                                    <div class="pe-field pe-custom"><label for="<?= e($panoramaDomId) ?>"><span>Custom Node ID <em>opsional</em></span></label><div class="pe-input-action"><input id="<?= e($panoramaDomId) ?>" data-panorama-field="customNodeId" value="<?= e($sourcePanorama['customNodeId']) ?>" placeholder="opsional, mis. pintu-masuk" autocomplete="off" spellcheck="false" maxlength="100"><button type="button" data-custom-from-title title="Isi otomatis dari judul panorama">Dari judul</button></div><small class="pe-hint" data-custom-id-hint></small></div>
                                </div>
                                <div class="pe-geo">
                                    <label class="pe-field"><span>Latitude</span><input type="number" step="any" min="-90" max="90" data-panorama-field="latitude" value="<?= e($sourcePanorama['latitude']) ?>" placeholder="-6.175392"></label>
                                    <label class="pe-field"><span>Longitude</span><input type="number" step="any" min="-180" max="180" data-panorama-field="longitude" value="<?= e($sourcePanorama['longitude']) ?>" placeholder="106.827153"></label>
                                    <div class="panorama-geo-actions"><button type="button" data-set-panorama-geo title="Pakai lokasi saya"><span aria-hidden="true">⌖</span><span class="pe-btn-label">Pakai lokasi saya</span></button><a data-open-panorama-map href="<?= $sourcePanorama['latitude'] !== '' && $sourcePanorama['longitude'] !== '' ? 'https://www.openstreetmap.org/?mlat=' . rawurlencode($sourcePanorama['latitude']) . '&mlon=' . rawurlencode($sourcePanorama['longitude']) . '#map=17/' . rawurlencode($sourcePanorama['latitude']) . '/' . rawurlencode($sourcePanorama['longitude']) : '#' ?>" target="_blank" rel="noopener" <?= $sourcePanorama['latitude'] === '' || $sourcePanorama['longitude'] === '' ? 'hidden' : '' ?> title="Buka peta"><span class="pe-btn-label">Buka peta </span><span aria-hidden="true">↗</span></a></div>
                                </div>
                            </div>
                        </section>
                        <h5 class="pe-sub">Hotspot <b data-sub-count><?= count($sourceHotspots) ?></b></h5>
                        <div class="pano-editor-grid">
                        <?php if ($sourceHotspots === []): ?><div class="pano-group-empty">Panorama ini belum memiliki hotspot.</div><?php endif; ?>
                        <?php foreach ($sourceHotspots as $hotspot):
                            // Jenis tujuan mengikuti skin hotspot:
                            //  - box_ui_location_* (kotak lokasi/kategori) → URL destinasi
                            //  - 360_video_experience_* → video 360 (window.GV360.open)
                            //  - selain itu (hotspot darat, pintu, drone, keluar 360, node) → panorama
                            $skinKey = strtolower((string) $hotspot['skinId']);
                            $hsKind = str_contains($skinKey, '360_video_experience') ? 'video360' : (str_starts_with($skinKey, 'box_ui_location') ? 'url' : 'pano');
                            if ($hsKind === 'pano' && $skinKey === '' && stripos($hotspot['title'], 'est') !== false) $hsKind = 'url';
                            $isEst = $hsKind === 'url';
                            $targetNodeId = trim((string) $hotspot['url'], '{}'); $targetPanorama = null; foreach ($selectedPanoramas as $candidatePanorama) if (strcasecmp($candidatePanorama['nodeId'], $targetNodeId) === 0 || ($candidatePanorama['customNodeId'] !== '' && strcasecmp($candidatePanorama['customNodeId'], $targetNodeId) === 0)) { $targetPanorama = $candidatePanorama; break; }
                            $isPanoTarget = $hotspot['url'] === '' || $targetPanorama !== null;
                            $cardNeedsTarget = $hotspot['url'] === '' && $hsKind !== 'video360';
                            $kindLabel = ['pano' => 'Ke panorama', 'url' => 'Ke URL', 'video360' => 'Video 360'][$hsKind]; ?>
                            <article class="pano-edit-card <?= $cardNeedsTarget ? 'needs-attention' : '' ?> <?= $isEst ? 'est-hotspot' : '' ?>" data-node-id="<?= e($hotspot['nodeId']) ?>" data-hotspot-id="<?= e($hotspot['id']) ?>" data-hs-kind="<?= e($hsKind) ?>" data-hs-origin="<?= e((string) ($hotspot['origin'] ?? '')) ?>">
                                <header><div><strong data-hs-heading><?= e($hotspot['title'] !== '' ? $hotspot['title'] : $hotspot['id']) ?></strong><small title="Skin: <?= e($hotspot['skinId']) ?>">ID <?= e($hotspot['id']) ?> · <?= e($kindLabel) ?><?php $hsOrigin = (string) ($hotspot['origin'] ?? ''); if ($hsOrigin === 'ai' || $hsOrigin === 'p2vr'): ?> · <span class="pe-origin-tag is-<?= $hsOrigin ?>" title="<?= $hsOrigin === 'ai' ? 'Ditempatkan AI (generator AI / skrip menulis pano.xml langsung)' : 'Bawaan export Pano2VR (posisi diklik di editor Pano2VR)' ?>"><i aria-hidden="true"></i><?= $hsOrigin === 'ai' ? 'AI' : 'Pano2VR' ?></span><?php endif; ?></small></div><span class="pe-status" data-hs-status <?= $cardNeedsTarget ? '' : 'hidden' ?>>Belum ada tujuan</span><span class="pe-dirty-badge">Diubah</span><span class="pe-delete-badge">Akan dihapus</span><button type="button" class="pe-hs-delete" data-hs-delete title="Hapus hotspot ini dari pano.xml" aria-label="Hapus hotspot <?= e($hotspot['id']) ?>">Hapus</button><button type="button" class="pe-hs-restore" data-hs-restore>Batal hapus</button></header>
                                <input type="hidden" data-pano-field="deleted" value="">
                                <label class="pe-field"><span>Judul hotspot</span><input data-pano-field="title" value="<?= e($hotspot['title']) ?>" placeholder="mis. Menuju area parkir"></label>
                                <?php if ($hsKind === 'url'): $estUrls = array_map(static fn(string $slug): string => 'https://jakarta.govirtual.id/' . $slug, EST_DESTINATIONS); ?>
                                <label class="pe-field"><span>URL tujuan (destinasi)</span><select data-pano-field="url" data-est-url><option value="">— Pilih destinasi —</option><?php if ($hotspot['url'] !== '' && !in_array($hotspot['url'], $estUrls, true)): ?><option value="<?= e($hotspot['url']) ?>" selected><?= e($hotspot['url']) ?></option><?php endif; ?><?php foreach (EST_DESTINATIONS as $slug): $url = 'https://jakarta.govirtual.id/' . $slug; ?><option value="<?= e($url) ?>" <?= $hotspot['url'] === $url ? 'selected' : '' ?>><?= e(mb_convert_case(str_replace('-', ' ', $slug), MB_CASE_TITLE, 'UTF-8')) ?></option><?php endforeach; ?></select></label>
                                <?php elseif ($hsKind === 'video360'): $videoUrls = array_column($video360Items, 'code'); ?>
                                <label class="pe-field"><span>Video 360 tujuan</span><select data-pano-field="url" data-video360-url><option value="">— Pilih video 360 —</option><?php if ($hotspot['url'] !== '' && !in_array($hotspot['url'], $videoUrls, true)): ?><option value="<?= e($hotspot['url']) ?>" selected>Lainnya: <?= e($hotspot['url']) ?></option><?php endif; ?><?php foreach ($video360Items as $videoId => $videoItem): ?><option value="<?= e($videoItem['code']) ?>" <?= $hotspot['url'] === $videoItem['code'] ? 'selected' : '' ?>><?= e($videoId) ?><?= $videoItem['ready'] ? '' : ' (belum di-encode)' ?></option><?php endforeach; ?></select><small class="pe-hint"><?= $video360Items === [] ? 'Belum ada video 360. Tambahkan dulu di tab 360 Video.' : 'Daftar diambil dari tab 360 Video.' ?></small></label>
                                <?php else: ?>
                                <div class="pe-field pe-target" data-hs-target>
                                    <div class="pe-target-head"><span>Panorama tujuan</span><div class="pe-seg" role="group" aria-label="Jenis tujuan" <?= $isPanoTarget ? 'hidden' : '' ?> title="Tujuan lama bukan panorama; pilih Panorama untuk memperbaikinya"><button type="button" data-hs-mode="pano" class="<?= $isPanoTarget ? 'active' : '' ?>" aria-pressed="<?= $isPanoTarget ? 'true' : 'false' ?>">Panorama</button><button type="button" data-hs-mode="url" class="<?= $isPanoTarget ? '' : 'active' ?>" aria-pressed="<?= $isPanoTarget ? 'false' : 'true' ?>">URL</button></div></div>
                                    <input type="hidden" data-pano-field="url" value="<?= e($hotspot['url']) ?>">
                                    <div class="pe-target-pano" data-hs-pane="pano" <?= $isPanoTarget ? '' : 'hidden' ?>>
                                        <button type="button" class="pe-target-btn" data-hs-open-picker aria-haspopup="dialog"><span class="pe-target-thumb" data-hs-thumb><?php if ($targetPanorama && $targetPanorama['thumbnail'] !== ''): ?><img src="<?= e($targetPanorama['thumbnail']) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><i><?= $targetPanorama ? '360°' : '＋' ?></i><?php endif; ?></span><span class="pe-target-label"><strong data-hs-target-title><?= e($targetPanorama ? ($targetPanorama['title'] !== '' ? $targetPanorama['title'] : 'Panorama ' . $targetPanorama['nodeId']) : 'Pilih panorama tujuan') ?></strong><small data-hs-target-node><?= e($targetPanorama ? $targetPanorama['nodeId'] : 'Klik untuk memilih dari daftar') ?></small></span><span class="pe-target-change"><?= $targetPanorama ? 'Ganti' : 'Pilih' ?></span></button>
                                        <input type="hidden" data-hs-target-select value="<?= e($targetPanorama['nodeId'] ?? '') ?>">
                                    </div>
                                    <div class="pe-target-url" data-hs-pane="url" <?= $isPanoTarget ? 'hidden' : '' ?>><input data-hs-url value="<?= e($isPanoTarget ? '' : $hotspot['url']) ?>" placeholder="https://… atau {nodeID}" spellcheck="false"></div>
                                </div>
                                <?php endif; ?>
                                <?php if ($hsKind === 'pano'): ?>
                                <label class="pe-field"><span>Arah pandang saat tiba <em>opsional</em></span><div class="pe-input-action"><input data-pano-field="target" value="<?= e($hotspot['target']) ?>" placeholder="pan/tilt/fov, mis. 35/-1/90" spellcheck="false"><button type="button" data-hs-aim title="Atur arah dengan menggeser panorama tujuan">Atur arah</button></div><small class="pe-hint">Kosongkan untuk memakai arah bawaan panorama tujuan. Klik Atur arah untuk memilih pan/tilt/fov dengan menggeser.</small></label>
                                <?php else: ?>
                                <input type="hidden" data-pano-field="target" value="<?= e($hotspot['target']) ?>">
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                        </div>
                    </details>
                    <?php endforeach; ?>
                    <div class="pe-empty" data-hotspot-empty hidden>Tidak ada panorama atau hotspot yang cocok.</div>
                    </div>
                    <?php if ($hotspotLiveState !== null): ?>
                    <script type="application/json" id="hlState"><?= json_encode($hotspotLiveState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                    <script src="assets/js/hotspot-live-editor.js?v=<?= e((string) @filemtime(__DIR__ . '/../assets/js/hotspot-live-editor.js')) ?>" defer></script>
                    <?php endif; ?>
                </section>
                <section class="pano-editor-panel<?= $auditView === 'translation' ? ' active' : '' ?>" data-pano-editor-panel="translation"><div class="pano-filter"><button type="button" class="active" data-translation-filter="all">Semua Terjemahan</button><button type="button" data-translation-filter="missing">Belum Diisi (<?= e($stats['warnings']) ?>)</button><button type="button" class="translate-all" id="translateAllPano" data-state="idle" title="Terjemahkan semua teks yang masih kosong ke bahasa lain"><span class="ta-fill" aria-hidden="true"></span><span class="ta-spinner" aria-hidden="true"></span><span class="ta-star" aria-hidden="true">✦</span><span class="ta-label">Terjemahkan Semua</span></button></div><div class="translation-editor" id="panoTranslationEditor">
                    <?php foreach ($auditResult['translations'] as $translation): $translationMissing = (int) ($translation['missingCount'] ?? 0); ?><article class="translation-row <?= $translationMissing > 0 ? 'needs-translation' : '' ?>" data-source="<?= e($translation['source']) ?>"><div class="translation-source"><strong><?= e($translation['source']) ?></strong><button type="button" class="translation-auto" data-translate-pano title="Auto Translate Kosong" aria-label="Auto Translate Kosong">✦</button></div><?php if ($translationMissing > 0): ?><span class="translation-warning">! <?= $translationMissing ?> bahasa kosong</span><?php endif; ?><div class="translation-fields"><?php foreach ($auditResult['languages'] as $index => $language): $translationValue = (string) ($translation['values'][$index] ?? ''); $isDisplayedLanguage = in_array($index, $auditResult['displayLanguageIndexes'], true); $languageLabel = match (strtolower($language)) { 'en', 'en-us' => 'English', 'zh', 'zh-cn' => 'Mandarin', 'ar', 'ar-sa' => 'Arab', default => $language }; ?><?php if (!$isDisplayedLanguage): ?><textarea hidden data-translation-index="<?= $index ?>"><?= e($translationValue) ?></textarea><?php else: ?><label class="translation-field <?= trim($translationValue) === '' ? 'empty-translation' : '' ?>"><span><?= e($languageLabel) ?></span><textarea rows="1" data-translation-index="<?= $index ?>"><?= e($translationValue) ?></textarea></label><?php endif; ?><?php endforeach; ?></div></article><?php endforeach; ?>
                </div></section>
                <div class="pe-savebar" id="panoSaveBar" role="status" aria-live="polite"><span class="pe-savebar-dot" aria-hidden="true"></span><span id="panoEditorProgress">Tidak ada perubahan</span><button type="button" class="pe-ghost" id="panoDiscard">Batalkan</button><button type="button" class="save" id="panoSaveBottom" disabled>Simpan pano.xml</button></div>
                <div class="pe-picker" id="panoTargetPicker" hidden role="dialog" aria-modal="true" aria-labelledby="panoTargetPickerTitle">
                    <div class="pe-picker-backdrop" data-picker-close></div>
                    <div class="pe-picker-dialog">
                        <header><div><strong id="panoTargetPickerTitle">Pilih panorama tujuan</strong><small id="panoTargetPickerFor"></small></div><button type="button" class="pe-picker-x" data-picker-close aria-label="Tutup">×</button></header>
                        <div class="pe-picker-tools"><input type="search" class="pe-search" id="panoTargetPickerSearch" placeholder="Cari judul, node ID, atau custom ID…" aria-label="Cari panorama tujuan"></div>
                        <div class="pe-picker-grid" id="panoTargetPickerGrid">
                            <?php foreach ($selectedPanoramas as $pickerPanorama): $pickerTitle = $pickerPanorama['title'] !== '' ? $pickerPanorama['title'] : 'Panorama ' . $pickerPanorama['nodeId']; ?>
                            <button type="button" class="pe-picker-item" data-pick-node="<?= e($pickerPanorama['nodeId']) ?>">
                                <span class="pe-picker-thumb"><?php if ($pickerPanorama['thumbnail'] !== ''): ?><img src="<?= e($pickerPanorama['thumbnail']) ?>" alt="" loading="lazy"><?php else: ?><i>360°</i><?php endif; ?><em class="pe-picker-tag" data-picker-tag hidden></em></span>
                                <span class="pe-picker-meta"><strong data-picker-title><?= e($pickerTitle) ?></strong><small data-picker-ids><?= e($pickerPanorama['nodeId']) ?><?= $pickerPanorama['customNodeId'] !== '' ? ' · ' . e($pickerPanorama['customNodeId']) : '' ?></small></span>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <div class="pe-empty" data-picker-empty hidden>Tidak ada panorama yang cocok.</div>
                        <footer><button type="button" class="pe-link" data-pick-node="">Kosongkan tujuan</button><span>Klik thumbnail untuk memilih · <kbd>Esc</kbd> untuk menutup</span></footer>
                    </div>
                </div>
                <div class="pe-preview" id="panoPreview" hidden role="dialog" aria-modal="true" aria-labelledby="panoPreviewTitle">
                    <div class="pe-picker-backdrop" data-preview-close></div>
                    <div class="pe-preview-dialog">
                        <header>
                            <div class="pe-preview-heading"><strong id="panoPreviewTitle"></strong><small id="panoPreviewMeta"></small></div>
                            <span class="pe-preview-count" id="panoPreviewCount"></span>
                            <a class="pe-preview-open" id="panoPreviewOpen" href="#" target="_blank" rel="noopener">Buka di tur ↗</a>
                            <button type="button" class="pe-picker-x" data-preview-close aria-label="Tutup preview">×</button>
                        </header>
                        <div class="pe-preview-stage">
                            <img id="panoPreviewImage" alt="">
                            <iframe id="panoPreviewFrame" title="Preview 360° panorama" allow="fullscreen; gyroscope; accelerometer"></iframe>
                            <span class="pe-preview-status" id="panoPreviewStatus">Memuat 360°…</span>
                            <button type="button" class="pe-preview-nav is-prev" data-preview-step="-1" aria-label="Panorama sebelumnya">‹</button>
                            <button type="button" class="pe-preview-nav is-next" data-preview-step="1" aria-label="Panorama berikutnya">›</button>
                            <span class="pe-preview-hint">Seret untuk melihat sekeliling · <kbd>←</kbd> <kbd>→</kbd> pindah panorama</span>
                        </div>
                        <footer>
                            <label><span>Judul panorama</span><input id="panoPreviewTitleInput" placeholder="Beri judul agar mudah dikenali" autocomplete="off"></label>
                            <button type="button" class="pe-preview-hotspots" id="panoPreviewHotspots">Lihat hotspot →</button>
                            <div class="pe-preview-aim" id="panoAimBar" hidden>
                                <span class="pe-preview-aim-live" id="panoAimLive">Geser panorama untuk menentukan arah.</span>
                                <?php if ($tourSetup !== null): ?>
                                <button type="button" class="pe-preview-hotspots" id="panoAimSetup" title="Simpan arah langsung ke pano.xml, lalu <?= e(mb_strtolower($tourSetup['title'])) ?>">Simpan arah</button>
                                <?php else: ?>
                                <button type="button" class="pe-preview-hotspots" id="panoAimSave">Simpan arah</button>
                                <?php endif; ?>
                                <button type="button" class="pe-preview-hotspots" id="panoAimCancel">Batal</button>
                            </div>
                        </footer>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if (!in_array($activeTab, ['dashboard', 'languages', 'translations', 'custom', 'video360', 'inventaris', 'smart', 'aihub', 'inspector', 'loading', 'dsd', 'versions'], true)): ?>
        </div>
    </div>
    <?php endif; ?>
    </main>
</div>
<div class="category-create-modal" id="categoryCreateModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="categoryCreateTitle">
    <div class="category-create-backdrop" data-close-category-create></div>
    <div class="category-create-dialog"><span class="category-create-icon">✦</span><h2 id="categoryCreateTitle">Tambah kategori baru</h2><p>Kategori hanya akan tersedia pada project aktif.</p><label><span>Nama kategori</span><input id="newLocationCategory" placeholder="Contoh: Wisata Alam" maxlength="60"></label><div class="category-create-error" id="categoryCreateError" hidden></div><div class="category-create-actions"><button type="button" data-close-category-create>Batal</button><button type="button" class="save" id="saveLocationCategory">Tambah kategori</button></div></div>
</div>
<div class="bulk-translate-modal" id="bulkTranslateModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="bulkTranslateTitle">
    <div class="bulk-translate-backdrop" data-close-bulk-translate></div>
    <div class="bulk-translate-dialog">
        <div class="bulk-translate-head"><h2 id="bulkTranslateTitle">Terjemahkan semua lokasi</h2><button type="button" class="bulk-translate-x" data-close-bulk-translate aria-label="Tutup">×</button></div>
        <p class="bulk-translate-lead">Mengisi terjemahan yang kosong di Audit › Terjemahan (judul panorama dan hotspot) di semua lokasi, lalu menyimpan pano.xml masing-masing seperti tombol Simpan di Audit. Cadangan dibuat otomatis.</p>
        <div class="bulk-translate-summary" id="bulkTranslateSummary" aria-live="polite">Memeriksa lokasi…</div>
        <div class="bulk-translate-bar" id="bulkTranslateBar" hidden><span></span></div>
        <ol class="bulk-translate-list" id="bulkTranslateList" hidden></ol>
        <div class="bulk-translate-actions"><button type="button" data-close-bulk-translate>Tutup</button><button type="button" class="save" id="bulkTranslateStart" disabled>Terjemahkan &amp; simpan</button></div>
    </div>
</div>
<div class="unsaved-modal" id="unsavedModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="unsavedModalTitle">
    <div class="unsaved-modal-backdrop" data-unsaved-stay></div>
    <div class="unsaved-modal-dialog">
        <span class="unsaved-modal-icon">!</span>
        <div><h2 id="unsavedModalTitle">Perubahan belum disimpan</h2><p>Perubahan yang sudah dibuat akan hilang jika Anda meninggalkan halaman ini.</p></div>
        <div class="unsaved-modal-actions"><button type="button" data-unsaved-stay>Tetap di halaman</button><button type="button" class="leave" data-unsaved-leave>Tinggalkan halaman</button></div>
    </div>
</div>
<div class="endpoint-modal" id="endpointCreatorModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="endpointCreatorTitle">
    <div class="endpoint-modal-backdrop" data-close-endpoint-creator></div>
    <div class="endpoint-modal-dialog">
        <header><div><span>＋</span><div><h2 id="endpointCreatorTitle">Tambah Endpoint</h2><p>Buat koneksi webview baru tanpa mengedit file konfigurasi.</p></div></div><button type="button" data-close-endpoint-creator>×</button></header>
        <div class="endpoint-creator-grid">
            <label><span>Nama tampilan</span><input id="newEndpointLabel" placeholder="Contoh: Tiket Online"></label>
            <label><span>Nama variabel</span><input id="newEndpointName" placeholder="link_tiket"></label>
            <label><span>Halaman PHP</span><input id="newEndpointPage" placeholder="tiket"></label>
            <label><span>Parameter lokasi</span><input id="newEndpointParam" placeholder="lokasi"></label>
        </div>
        <div class="endpoint-modal-error" id="endpointCreatorError" hidden></div>
        <div class="endpoint-modal-actions"><button type="button" data-close-endpoint-creator>Batal</button><button type="button" class="save" id="createEndpoint">Tambah endpoint</button></div>
    </div>
</div>
<div class="cute-confirm-modal" id="cuteConfirmModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="cuteConfirmTitle">
    <div class="cute-confirm-backdrop" data-cute-confirm-cancel></div>
    <div class="cute-confirm-dialog">
        <span class="cute-confirm-spark one">✦</span><span class="cute-confirm-spark two">✧</span>
        <div class="cute-confirm-icon" id="cuteConfirmIcon">✨</div>
        <h2 id="cuteConfirmTitle">Lanjutkan proses?</h2>
        <p id="cuteConfirmMessage">Pastikan pilihanmu sudah benar sebelum melanjutkan.</p>
        <div class="cute-confirm-actions"><button type="button" data-cute-confirm-cancel>Gajadi deh</button><button type="button" class="confirm" id="cuteConfirmAccept">Ya, lanjutkan</button></div>
    </div>
</div>
<?php if ($activeTab === 'custom'): ?><script src="custom-css-editor.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/custom-css-editor.js')) ?>"></script><?php endif; ?>
<?php require __DIR__ . '/app-data.php'; ?>
<script src="assets/js/cms-app.js?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/cms-app.js')) ?>"></script>
</body>
</html>
