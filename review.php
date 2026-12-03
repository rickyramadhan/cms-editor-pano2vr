<?php
declare(strict_types=1);
/*
 * review.php — Review Hub: pemeriksa (atasan) melihat tiap lokasi per kota dan memberi komentar. TANPA login CMS.
 *
 *  - Akses: link rahasia ?k=<token> (dibuat/dicabut admin di review.php?links=1) ATAU sesi CMS (admin/editor, sesuai akses project).
 *  - Pemeriksa hanya bisa MELIHAT dan MENGOMENTARI (status OK / Perlu perbaikan + catatan). Tidak ada aksi CMS lain di file ini.
 *  - Satu-satunya tulis: data/reviews/<project>.json (catatan) dan, khusus admin, data/review-links.json (link).
 */
define('CMS_AUTH_PUBLIC', true);   // gerbang login CMS dilewati; izin diperiksa oleh rvAccess() di bawah
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/review-lib.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');   // token ada di URL: jangan bocor lewat Referer ke tur/situs lain
header('X-Robots-Tag: noindex, nofollow');

/** Tanda jenis konten di daftar lokasi: terang + jumlah bila ada, redup + dicoret bila belum ada. */
function rvIco(string $k, string $label, int $n): string
{
    $p = ['pano' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
          'drone' => '<circle cx="5" cy="5" r="2.5"/><circle cx="19" cy="5" r="2.5"/><circle cx="5" cy="19" r="2.5"/><circle cx="19" cy="19" r="2.5"/><rect x="9" y="9" width="6" height="6" rx="1.5"/><path d="M7 7l2 2M17 7l-2 2M7 17l2-2M17 17l-2-2"/>',
          'v360' => '<ellipse cx="12" cy="12" rx="10" ry="4"/><path d="M12 3v18M7 16l5 5 5-5"/>',
          'teaser' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9l5 3-5 3z"/>'][$k];
    return '<span class="rv-i' . ($n ? ' on' : ' off') . '" title="' . rvH($label . ($n ? ': ' . $n : ': belum ada')) . '"><svg viewBox="0 0 24 24" aria-hidden="true">' . $p . '</svg><b>' . ($n ?: '') . '</b><i class="sr">' . rvH($label . ($n ? ' ' . $n : ' belum ada')) . '</i></span>';
}

function rvAccess(?array $body): ?array
{
    $reg = rvRegistry();
    $a = (string) ($body['a'] ?? $_GET['a'] ?? '');   // kunci admin deploy (review-config.php): kelola link tanpa login CMS
    $ak = (string) (rvConfig()['admin_key'] ?? '');
    if ($a !== '' && $ak !== '' && hash_equals($ak, $a)) return ['mode' => 'key', 'k' => '', 'a' => $a, 'label' => 'Admin', 'projects' => array_map('strval', array_keys($reg)), 'admin' => true];
    $k = (string) ($body['k'] ?? $_GET['k'] ?? '');
    if ($k !== '' && ($l = rvLinkFor($k))) {
        $ids = in_array('*', $l['projects'], true) ? array_keys($reg) : array_values(array_intersect($l['projects'], array_keys($reg)));
        return ['mode' => 'link', 'k' => $k, 'label' => $l['label'], 'projects' => array_map('strval', $ids), 'admin' => false];
    }
    $u = cmsCurrentUser();
    if (!$u) return null;
    $ids = array_values(array_filter(array_map('strval', array_keys($reg)), static fn($id) => cmsCanAccessProject($id)));
    return ['mode' => 'user', 'k' => '', 'label' => (string) ($u['name'] ?? $u['username']), 'projects' => $ids, 'admin' => ($u['role'] ?? '') === 'admin'];
}

function rvDeny(): never
{
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Akses ditolak</title><body style="font:16px system-ui;padding:32px;max-width:480px;margin:auto"><h1>Link tidak valid</h1><p>Link review ini salah atau sudah dicabut. Minta link baru ke admin CMS.</p><p style="color:#666;font-size:14px">Admin CMS: <a href="login.php?next=review.php">masuk di sini</a>.</p>';
    exit;
}

// ---------- JSON API ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $body = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($body)) throw new RuntimeException('Permintaan tidak valid.');
        $access = rvAccess($body) ?? throw new RuntimeException('Akses ditolak.');
        $action = (string) ($body['action'] ?? '');
        if ($action === 'save') {
            $pid = cmsCleanKey((string) ($body['project'] ?? ''));
            $slug = cmsCleanKey((string) ($body['lokasi'] ?? ''));
            $reg = rvRegistry();
            if (!in_array($pid, $access['projects'], true) || !isset($reg[$pid])) throw new RuntimeException('Kota tidak dapat diakses.');
            $project = $reg[$pid]; $project['path'] = rvProjectPath((string) $project['path']);   // melempar RuntimeException bila folder tidak ada
            if (!isset(rvTours((string) $project['path'])[$slug])) throw new RuntimeException('Lokasi tidak ditemukan.');
            $by = trim(mb_substr(preg_replace('/[\x00-\x1f<>]/u', '', (string) ($body['by'] ?? '')) ?? '', 0, 60));
            if ($by === '') throw new RuntimeException('Isi nama Anda dulu.');
            $entry = rvSave($pid, $slug, (string) ($body['item'] ?? ''), (string) ($body['label'] ?? ''), (string) ($body['status'] ?? ''), (string) ($body['note'] ?? ''), $by);
            cmsAudit('review', ['project' => $pid, 'lokasi' => $slug, 'item' => (string) ($body['item'] ?? ''), 'via' => $access['mode'], 'oleh' => $by]);
            cmsJsonResponse(['success' => true, 'entry' => $entry]);
        }
        // Kelola link: hanya admin CMS yang login (token link tidak cukup).
        if (!(in_array($access['mode'], ['user', 'key'], true) && $access['admin'])) throw new RuntimeException('Hanya admin.');
        if (!hash_equals((string) ($_SESSION['cms_csrf'] ?? ''), (string) ($body['csrf'] ?? ''))) throw new RuntimeException('Sesi tidak valid. Muat ulang halaman.');
        if ($action === 'link-create') { rvLinkCreate((string) ($body['label'] ?? ''), (array) ($body['projects'] ?? [])); cmsAudit('review-link-buat'); cmsJsonResponse(['success' => true]); }
        if ($action === 'link-revoke') { rvLinkRevoke((string) ($body['token'] ?? '')); cmsAudit('review-link-cabut'); cmsJsonResponse(['success' => true]); }
        throw new RuntimeException('Aksi tidak dikenal.');
    } catch (Throwable $e) {
        cmsJsonResponse(['success' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan.'], $e instanceof RuntimeException ? 422 : 500);
    }
}

// ---------- Halaman ----------
$access = rvAccess(null) ?? rvDeny();
$reg = rvRegistry();
$cities = [];
foreach ($access['projects'] as $id) {
    if (!isset($reg[$id])) continue;
    $p = $reg[$id];
    try { $p['path'] = rvProjectPath((string) $p['path']); } catch (Throwable) { continue; }   // folder project tidak ada di server ini
    $cities[$id] = $p;
}
$pid = cmsCleanKey((string) ($_GET['project'] ?? ''));
if (!isset($cities[$pid])) $pid = (string) (array_key_first($cities) ?? '');
$project = $cities[$pid] ?? null;
$slug = cmsCleanKey((string) ($_GET['lokasi'] ?? ''));
$q = static fn(array $p = []): string => 'review.php?' . http_build_query(array_filter(['k' => $access['k'], 'project' => $pid] + $p, static fn($v) => $v !== '' && $v !== null));

if (isset($_GET['diag']) && $access['admin']) { rvDiag($reg); exit; }
if (isset($_GET['links']) && in_array($access['mode'], ['user', 'key'], true) && $access['admin']) { rvLinksPage($access, $reg, $q); exit; }

if ($project && ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="review-' . $pid . '-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Lokasi', 'Item', 'Status', 'Catatan', 'Oleh', 'Waktu']);
    foreach (rvLoad($pid) as $s => $items) foreach ($items as $key => $it) fputcsv($out, [$s, ($it['label'] ?? '') ?: $key, ['ok' => 'OK', 'fix' => 'Perlu perbaikan'][$it['status']] ?? '', $it['note'] ?? '', $it['by'] ?? '', $it['at'] ?? '']);
    fclose($out); exit;
}

function rvControls(string $item, string $label, array $notes): string
{
    $n = $notes[$item] ?? []; $st = (string) ($n['status'] ?? '');
    $seg = ['' => 'Belum', 'ok' => 'OK', 'fix' => 'Perlu perbaikan'];
    $h = '<div class="rv-ctl" data-st="' . rvH($st) . '" data-item="' . rvH($item) . '" data-label="' . rvH($label) . '"><div class="rv-seg" role="group" aria-label="Status review">';
    foreach ($seg as $v => $t) $h .= '<button type="button" data-status="' . $v . '"' . ($st === $v ? ' class="on ' . ($v ?: 'none') . '"' : '') . '>' . $t . '</button>';
    $h .= '</div><textarea rows="2" maxlength="1000" placeholder="Catatan: apa yang kurang atau perlu diperbaiki?">' . rvH($n['note'] ?? '') . '</textarea>';
    $h .= '<div class="rv-foot"><button type="button" class="rv-save">Simpan komentar</button><small class="rv-meta">' . (isset($n['by']) ? rvH($n['by']) . ' · ' . rvH(date('d M H:i', (int) strtotime((string) $n['at']))) : '') . '</small></div></div>';
    return $h;
}

function rvNodeLink(array $detail, string $nodeId, string $k): string { return $detail['url'] . '?cms_preview=' . time() . '#' . rawurlencode($nodeId); }
/** Pemutar panorama murni (tanpa skin/intro/HUD) untuk viewer di dalam halaman. */
function rvViewUrl(array $detail, string $nodeId): string { return 'review-viewer.html?t=' . rawurlencode($detail['url']) . '&n=' . rawurlencode($nodeId) . '&v=' . (int) @filemtime(__DIR__ . '/review-viewer.html'); }   // v: paksa muat ulang viewer bila file berubah

function rvPageStart(array $access, array $cities, string $pid, string $title, callable $q, string $slug = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    $v = (string) @filemtime(__DIR__ . '/assets/css/review.css');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . rvH($title) . ' — Govirtual Inspector Apps</title><link rel="stylesheet" href="assets/css/review.css?v=' . $v . '"></head><body>';
    echo '<header class="rv-top"><div class="rv-top-in"><a class="rv-brand" href="' . rvH($q(['lokasi' => ''])) . '">Govirtual Inspector Apps</a>';
    echo '<select class="rv-city" aria-label="Pilih kota" onchange="location.href=this.value">';
    foreach ($cities as $id => $c) echo '<option value="' . rvH('review.php?' . http_build_query(array_filter(['k' => $access['k'], 'project' => $id]))) . '"' . ($id === $pid ? ' selected' : '') . '>' . rvH($c['name'] ?? $id) . '</option>';
    echo '</select><input class="rv-who" id="rvWho" placeholder="Nama Anda" maxlength="60" aria-label="Nama Anda"></div></header><main class="rv-main" data-project="' . rvH($pid) . '" data-lokasi="' . rvH($slug) . '" data-region="' . rvH($cities[$pid]['name'] ?? $pid) . '" data-name="' . rvH($title) . '" data-k="' . rvH($access['k']) . '">';
}

function rvPageEnd(): void
{
    echo '</main><div class="rv-viewer" id="rvViewer" hidden role="dialog" aria-modal="true" aria-label="Pratinjau panorama">'
        . '<div class="rv-vbar"><button type="button" id="rvVList" aria-label="Tampilkan atau sembunyikan daftar panorama" aria-expanded="false">☰</button>'
        . '<div class="rv-vhead"><small id="rvVPath"></small><b id="rvVTitle"></b></div>'
        . '<button type="button" id="rvPrev" aria-label="Sebelumnya">‹</button><button type="button" id="rvNext" aria-label="Berikutnya">›</button>'
        . '<a id="rvVOpen" target="_blank" rel="noopener" aria-label="Buka tur lengkap di tab baru" title="Buka tur lengkap di tab baru">Tur lengkap ↗</a><button type="button" id="rvVClose" aria-label="Tutup">✕</button></div>'
        . '<div class="rv-vfilter" id="rvVFilter" role="tablist" aria-label="Filter jenis"></div><div class="rv-vstage"><aside class="rv-vlist" id="rvVPanel" aria-label="Daftar panorama"></aside><div class="rv-vbody" id="rvVBody"></div></div></div>'
        . '<div class="rv-toast" id="rvToast" role="status"></div><script src="assets/js/review.js?v=' . (string) @filemtime(__DIR__ . '/assets/js/review.js') . '"></script></body></html>';
}

if (!$project) {
    rvPageStart($access, $cities, $pid, 'Review', $q);
    echo '<p class="rv-empty">Belum ada kota yang bisa dibuka dengan link ini.</p>';
    if ($access['admin']) echo '<p><a href="review.php?links=1">Kelola link review</a></p>';
    rvPageEnd(); exit;
}

// ----- Detail satu lokasi -----
if ($slug !== '') {
    $d = rvDetail($project, $slug);
    if (!$d) { http_response_code(404); rvPageStart($access, $cities, $pid, 'Tidak ditemukan', $q); echo '<p class="rv-empty">Lokasi tidak ditemukan.</p>'; rvPageEnd(); exit; }
    $notes = rvLoad($pid)[$slug] ?? [];
    $cnt = rvCounts($notes);
    rvPageStart($access, $cities, $pid, $d['name'], $q, $slug);
    echo '<a class="rv-back" href="' . rvH($q(['lokasi' => ''])) . '">← Semua lokasi ' . rvH($project['name'] ?? $pid) . '</a>';
    echo '<div class="rv-head"><h1>' . rvH($d['name']) . '</h1><div class="rv-chips"><span class="chip ok">' . $cnt['ok'] . ' OK</span><span class="chip fix">' . $cnt['fix'] . ' perlu perbaikan</span></div>';
    echo '<a class="rv-btn" href="' . rvH($d['url']) . '" target="_blank" rel="noopener">Buka tur lengkap ↗</a></div>';

    $nc = count($d['checks']);
    echo '<div class="rv-dtabs" id="rvDTabs" role="tablist">';
    foreach ([['all', 'Semua', ''], ['temuan', 'Temuan', $nc], ['darat', 'Darat', count($d['ground'])], ['drone', 'Drone', count($d['drones'])], ['v360', 'Video 360', count($d['v360'])], ['teaser', 'Video teaser', count($d['teasers'])], ['catatan', 'Catatan', '']] as [$k, $l, $n])
        echo '<button type="button" role="tab" data-t="' . $k . '"' . ($k === 'all' ? ' class="on"' : '') . ($n === 0 ? ' data-zero="1"' : '') . '>' . rvH($l) . ($n !== '' ? ' <small>' . $n . '</small>' : '') . '</button>';
    echo '</div>';

    echo '<section data-sec="temuan"><h2>Temuan otomatis</h2>';
    if (!$d['checks']) echo '<p class="rv-good">Tidak ada temuan otomatis.</p>';
    else { echo '<ul class="rv-checks">'; foreach ($d['checks'] as $c) echo '<li class="' . rvH($c['level']) . '">' . rvH($c['text']) . '</li>'; echo '</ul>'; }
    echo '</section>';

    echo '<section data-sec="teaser"><h2>Video teaser awal</h2>';
    if (!$d['teasers']) echo '<p class="rv-empty">Tidak ada video teaser.</p>';
    foreach ($d['teasers'] as $t) {
        echo '<article class="rv-card"><video controls playsinline preload="none"' . ($d['preview'] !== '' ? ' poster="' . rvH($d['preview']) . '"' : '') . ' src="' . rvH($t['url']) . '"></video><div class="rv-info"><b>' . rvH($t['name']) . '</b><span class="badge ' . ($t['codec'] === 'hevc' ? 'bad' : 'good') . '">' . rvH(strtoupper($t['codec'])) . '</span><span>' . round($t['size'] / 1048576, 1) . ' MB</span></div>' . rvControls('teaser', 'Video teaser ' . $t['name'], $notes) . '</article>';
        break;   // satu kontrol untuk teaser; file lain tetap tampil di Temuan otomatis
    }
    echo '</section>';

    echo '<section data-sec="darat"><h2>Panorama darat <small>' . count($d['ground']) . '</small></h2><div class="rv-grid">';
    foreach ($d['ground'] as $p) {
        $name = $p['name'] !== '' ? $p['name'] : '(tanpa nama) ' . $p['nodeId'];
        echo '<article class="rv-card"><a class="rv-thumb" href="' . rvH(rvNodeLink($d, $p['nodeId'], $access['k'])) . '" data-view="' . rvH(rvViewUrl($d, $p['nodeId'])) . '" target="_blank" rel="noopener">' . ($p['thumb'] ? '<img loading="lazy" src="' . rvH($p['thumb']) . '" alt="' . rvH($name) . '">' : '<span>tanpa thumbnail</span>') . '</a>';
        echo '<div class="rv-info"><b>' . rvH($name) . '</b><span>' . rvH($p['nodeId']) . '</span></div>' . rvControls('pano:' . $p['nodeId'], 'Panorama ' . $name, $notes) . '</article>';
    }
    echo '</div></section>';

    echo '<section data-sec="drone"><h2>Drone <small>' . count($d['drones']) . '</small></h2>';
    if (!$d['drones']) echo '<p class="rv-empty">' . ($d['hasDrone'] ? 'Drone aktif tetapi node tidak ditemukan.' : 'Lokasi ini tidak memakai drone.') . '</p>' . rvControls('drone', 'Drone', $notes);
    echo '<div class="rv-grid">';
    foreach ($d['drones'] as $i => $p) {
        $name = $p['name'] !== '' ? $p['name'] : 'Drone ' . ($i + 1);
        $key = $p['isRef'] ? 'drone' : 'pano:' . $p['nodeId'];   // node drone utama tetap memakai kunci lama 'drone' (komentar lama aman)
        echo '<article class="rv-card"><a class="rv-thumb" href="' . rvH(rvNodeLink($d, $p['nodeId'], $access['k'])) . '" data-view="' . rvH(rvViewUrl($d, $p['nodeId'])) . '" target="_blank" rel="noopener">' . ($p['thumb'] ? '<img loading="lazy" src="' . rvH($p['thumb']) . '" alt="' . rvH($name) . '">' : '<span>tanpa thumbnail</span>') . '</a><div class="rv-info"><b>' . rvH($name) . '</b><span>' . rvH($p['nodeId']) . '</span></div>' . rvControls($key, 'Drone ' . $name, $notes) . '</article>';
    }
    echo '</div></section>';

    echo '<section data-sec="v360"><h2>Video 360 <small>' . count($d['v360']) . '</small></h2>';
    if (!$d['v360']) echo '<p class="rv-empty">Belum ada hotspot Video 360.</p>' . rvControls('v360:none', 'Video 360 (belum ada)', $notes);
    echo '<div class="rv-grid">';
    foreach ($d['v360'] as $v) {
        $key = 'v360:' . $v['video'] . ($v['node'] !== '' ? '@' . $v['node'] : '');
        echo '<article class="rv-card"><a class="rv-thumb" href="' . rvH(rvNodeLink($d, $v['node'], $access['k'])) . '" data-view="' . rvH(rvViewUrl($d, $v['node'])) . '"' . ($v['play'] !== '' ? ' data-play="' . rvH($v['play']) . '"' : '') . ' target="_blank" rel="noopener">' . ($v['thumb'] ? '<img loading="lazy" src="' . rvH($v['thumb']) . '" alt="' . rvH($v['title']) . '">' : '<span>tanpa thumbnail</span>') . '</a><div class="rv-info"><b>' . rvH($v['title']) . '</b><span>di ' . rvH($v['node']) . ($v['duration'] ? ' · ' . gmdate('i:s', $v['duration']) : '') . '</span></div>' . rvControls($key, 'Video 360 ' . $v['title'], $notes) . '</article>';
    }
    echo '</div></section>';

    echo '<section data-sec="catatan"><h2>Catatan umum lokasi</h2>' . rvControls('loc', 'Catatan umum', $notes) . '</section>';
    rvPageEnd(); exit;
}

// ----- Daftar lokasi satu kota -----
$rows = rvList($project);
rvPageStart($access, $cities, $pid, (string) ($project['name'] ?? $pid), $q);
$tot = ['ok' => 0, 'fix' => 0, 'flag' => 0];
foreach ($rows as $r) { $tot['ok'] += $r['counts']['ok']; $tot['fix'] += $r['counts']['fix']; $tot['flag'] += $r['flags'] ? 1 : 0; }
echo '<div class="rv-head"><h1>' . rvH($project['name'] ?? $pid) . ' <small>' . count($rows) . ' lokasi</small></h1><div class="rv-chips"><span class="chip ok">' . $tot['ok'] . ' OK</span><span class="chip fix">' . $tot['fix'] . ' perlu perbaikan</span><span class="chip warn">' . $tot['flag'] . ' lokasi bermasalah</span></div>';
echo '<a class="rv-btn" href="' . rvH($q(['export' => 'csv'])) . '">Unduh CSV</a>' . ($access['admin'] ? ' <a class="rv-btn" href="review.php?links=1">Kelola link</a>' : '') . '</div>';
echo '<div class="rv-filter"><input id="rvSearch" type="search" placeholder="Cari lokasi…" aria-label="Cari lokasi"><div class="rv-tabs" id="rvTabs"><button data-f="all" class="on">Semua</button><button data-f="flag">Bermasalah</button><button data-f="fix">Perlu perbaikan</button><button data-f="todo">Belum direview</button></div></div><div class="rv-list" id="rvList">';
foreach ($rows as $r) {
    $c = $r['counts']; $state = $c['fix'] ? 'fix' : ($c['ok'] ? 'ok' : 'todo');
    echo '<a class="rv-loc" data-name="' . rvH(strtolower($r['name'] . ' ' . $r['slug'])) . '" data-flag="' . ($r['flags'] ? 1 : 0) . '" data-state="' . $state . '" href="' . rvH($q(['lokasi' => $r['slug']])) . '">';
    echo '<span class="rv-pv">' . ($r['preview'] ? '<img loading="lazy" src="' . rvH($r['preview']) . '" alt="">' : '') . '</span><span class="rv-lb"><b>' . rvH($r['name']) . '</b><span class="rv-ico">' . rvIco('pano', 'Panorama darat', $r['panoramas'] - $r['nDrone']) . rvIco('drone', 'Drone', $r['nDrone']) . rvIco('v360', 'Video 360', $r['v360']) . rvIco('teaser', 'Video teaser', $r['nTeaser']) . '</span>';
    foreach ($r['flags'] as $f) echo '<em class="flag">' . rvH($f) . '</em>';
    echo '</span><span class="rv-st ' . $state . '">' . ($c['fix'] ? $c['fix'] . ' perbaikan' : ($c['ok'] ? $c['ok'] . ' OK' : 'Belum')) . '</span></a>';
}
echo '</div>';
rvPageEnd();

// ---------- Halaman admin: kelola link ----------
function rvLinksPage(array $access, array $reg, callable $q): void
{
    header('Content-Type: text/html; charset=utf-8');
    $base = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/\\') . '/review.php';
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Link Review</title><link rel="stylesheet" href="assets/css/review.css?v=' . (string) @filemtime(__DIR__ . '/assets/css/review.css') . '"></head><body>';
    echo '<header class="rv-top"><div class="rv-top-in"><a class="rv-brand" href="review.php">Govirtual Inspector Apps</a><span>Link untuk pemeriksa</span></div></header><main class="rv-main" data-csrf="' . rvH(cmsEnsureCsrfToken()) . '" data-admin="1">';
    echo '<div class="rv-head"><h1>Link review</h1></div><p>Siapa pun yang memegang link bisa <b>melihat dan berkomentar</b> di kota yang dipilih. Tidak bisa mengubah apa pun di CMS. Cabut link kapan saja.</p>';
    echo '<section><h2>Buat link baru</h2><form id="rvLinkForm" class="rv-card rv-form"><input name="label" placeholder="Nama pemegang, mis. Pak Budi" maxlength="60" required><div class="rv-checks2">';
    foreach ($reg as $id => $p) echo '<label><input type="checkbox" name="projects" value="' . rvH($id) . '" checked> ' . rvH($p['name'] ?? $id) . '</label>';
    echo '</div><button class="rv-save" type="submit">Buat link</button></form></section><section><h2>Link aktif</h2>';
    $links = rvLinks();
    if (!$links) echo '<p class="rv-empty">Belum ada link.</p>';
    foreach ($links as $l) {
        $url = $base . '?k=' . $l['token'];
        $names = in_array('*', (array) $l['projects'], true) ? 'Semua kota' : implode(', ', array_map(static fn($i) => (string) ($reg[$i]['name'] ?? $i), (array) $l['projects']));
        echo '<article class="rv-card"><div class="rv-info"><b>' . rvH($l['label']) . '</b><span>' . rvH($names) . '</span></div><input class="rv-url" readonly value="' . rvH($url) . '" onclick="this.select()"><div class="rv-foot"><button class="rv-save" data-copy="' . rvH($url) . '">Salin link</button><button class="rv-del" data-revoke="' . rvH($l['token']) . '">Cabut</button></div></article>';
    }
    echo '</section><p><a href="review.php">← Kembali ke review</a></p></main><div class="rv-toast" id="rvToast" role="status"></div><script src="assets/js/review.js?v=' . (string) @filemtime(__DIR__ . '/assets/js/review.js') . '"></script></body></html>';
}

// ---------- Diagnosa deploy (?diag=1, hanya admin) ----------
function rvDiag(array $reg): void
{
    header('Content-Type: text/html; charset=utf-8');
    $row = static fn(string $k, string $v, bool $ok) => '<tr><td>' . rvH($k) . '</td><td>' . ($ok ? '✅' : '❌') . ' ' . rvH($v) . '</td></tr>';
    $o = '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Diagnosa</title><body style="font:15px system-ui;max-width:760px;margin:24px auto;padding:0 16px"><h1>Diagnosa deploy</h1><table cellpadding="6" border="1" style="border-collapse:collapse;width:100%">';
    $o .= $row('PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.0', '>='));
    foreach (['mbstring', 'json', 'session'] as $e) $o .= $row('Ekstensi ' . $e, extension_loaded($e) ? 'ada' : 'TIDAK ADA', extension_loaded($e));
    try { $d = cmsDataDir(); $w = is_writable($d); $o .= $row('Folder data', $d . ($w ? ' (bisa ditulis)' : ' (TIDAK bisa ditulis)'), $w); } catch (Throwable $e) { $o .= $row('Folder data', $e->getMessage(), false); }
    $o .= $row('review-config.php', is_file(dirname(__DIR__ . '/x') . '/review-config.php') ? 'ada' : 'tidak ada (memakai projects.json)', true);
    foreach ($reg as $id => $p) {
        try { $path = rvProjectPath((string) $p['path']); $n = count(rvTours($path)); if ($n === 0) { $sub = array_slice(array_map('basename', glob($path . '/*', GLOB_ONLYDIR) ?: []), 0, 25); $o .= $row('Isi ' . $path, $sub ? implode(', ', $sub) : '(kosong / tidak terbaca)', false); } $o .= $row('Project ' . $id, $path . ' → ' . $n . ' lokasi' . (($p['base_url'] ?? '') !== '' ? ' · ' . $p['base_url'] : ''), $n > 0); }
        catch (Throwable $e) { $o .= $row('Project ' . $id, $e->getMessage(), false); }
    }
    echo $o . '</table><p><a href="review.php">← Kembali</a></p>';
}
