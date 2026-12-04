<?php
declare(strict_types=1);
/*
 * review-comments.php - daftar semua komentar Review Hub untuk satu kota.
 * Halaman baca-saja: lokasi, bagian (panorama/video + titik), foto, penulis, waktu, balasan.
 * Akses memakai link rahasia ?k=<token> atau sesi CMS, sama seperti review.php.
 */
define('CMS_AUTH_PUBLIC', true);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/review-lib.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

function rvcAccess(): ?array
{
    $reg = rvRegistry();
    $k = (string) ($_GET['k'] ?? '');
    if ($k !== '' && ($l = rvLinkFor($k))) {
        $ids = in_array('*', $l['projects'], true) ? array_keys($reg) : array_values(array_intersect($l['projects'], array_keys($reg)));
        return ['mode' => 'link', 'k' => $k, 'a' => '', 'label' => $l['label'], 'projects' => array_map('strval', $ids), 'admin' => false];
    }
    $a = (string) ($_GET['a'] ?? '');
    $ak = (string) (rvConfig()['admin_key'] ?? '');
    if ($a !== '' && $ak !== '' && hash_equals($ak, $a)) return ['mode' => 'key', 'k' => '', 'a' => $a, 'label' => 'Admin', 'projects' => array_map('strval', array_keys($reg)), 'admin' => true];
    $u = cmsCurrentUser();
    if (!$u) return null;
    $ids = array_values(array_filter(array_map('strval', array_keys($reg)), static fn($id) => cmsCanAccessProject($id)));
    return ['mode' => 'user', 'k' => '', 'a' => '', 'label' => (string) ($u['name'] ?? $u['username']), 'projects' => $ids, 'admin' => ($u['role'] ?? '') === 'admin'];
}

function rvcDeny(): never
{
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Akses ditolak</title><body style="font:16px system-ui;padding:32px;max-width:480px;margin:auto"><h1>Link tidak valid</h1><p>Link review ini salah atau sudah dicabut. Minta link baru ke admin CMS.</p><p style="color:#666;font-size:14px">Admin CMS: <a href="login.php?next=review.php">masuk di sini</a>.</p>';
    exit;
}

$access = rvcAccess() ?? rvcDeny();
$reg = rvRegistry();
$cities = [];
foreach ($access['projects'] as $id) {
    if (!isset($reg[$id])) continue;
    $p = $reg[$id];
    try { $p['path'] = rvProjectPath((string) $p['path']); } catch (Throwable) { continue; }
    $cities[$id] = $p;
}
$pid = cmsCleanKey((string) ($_GET['project'] ?? ''));
if (!isset($cities[$pid])) $pid = (string) (array_key_first($cities) ?? '');
$project = $cities[$pid] ?? null;

$self = static function (array $extra = []) use ($access, $pid): string {
    $params = array_filter(['k' => $access['k'] ?? '', 'a' => $access['a'] ?? '', 'project' => $pid] + $extra, static fn($v) => $v !== '' && $v !== null);
    return 'review-comments.php?' . http_build_query($params);
};
$reviewUrl = static function (array $extra = []) use ($access, $pid): string {
    $params = array_filter(['k' => $access['k'] ?? '', 'a' => $access['a'] ?? '', 'project' => $pid] + $extra, static fn($v) => $v !== '' && $v !== null);
    return 'review.php?' . http_build_query($params);
};

$rows = [];
$authors = [];
$locOptions = [];
$totalComments = 0;
if ($project) {
    try {
        $tours = rvTours((string) $project['path']);
        $all = rvJsonRead(rvCFile($pid)) ?: [];
        foreach ($all as $slug => $list) {
            $slug = (string) $slug;
            if (!is_array($list) || !$list || !isset($tours[$slug])) continue;
            $d = rvDetail($project, $slug);
            if (!$d) continue;
            $locName = (string) ($d['name'] ?? rvHumanize($slug));
            $locOptions[$slug] = $locName;
            $preview = (string) ($d['preview'] ?? '');
            $nodes = [];
            foreach (array_merge((array) ($d['ground'] ?? []), (array) ($d['drones'] ?? [])) as $p) {
                $nodes[(string) $p['nodeId']] = ['label' => (string) ($p['name'] ?? ''), 'thumb' => (string) ($p['thumb'] ?? '')];
                if ((string) ($p['customId'] ?? '') !== '') $nodes[(string) $p['customId']] = $nodes[(string) $p['nodeId']];
            }
            $videos = [];
            foreach ((array) ($d['v360'] ?? []) as $v) {
                $item = ['label' => (string) ($v['title'] ?? $v['video']), 'thumb' => (string) ($v['thumb'] ?? '')];
                $videos[(string) $v['video']] = $item;
                $videos[basename((string) parse_url((string) ($v['play'] ?? ''), PHP_URL_PATH))] = $item;
            }
            foreach ((array) ($d['teasers'] ?? []) as $t) {
                $videos[(string) $t['name']] = ['label' => 'Video teaser ' . $t['name'], 'thumb' => $preview];
            }
            foreach ($list as $c) {
                if (!is_array($c)) continue;
                $key = (string) ($c['key'] ?? '');
                $type = 'other';
                $part = $key;
                $thumb = $preview;
                if (str_starts_with($key, 'n:')) {
                    $node = substr($key, 2);
                    $n = $nodes[$node] ?? null;
                    $type = 'pano';
                    $part = 'Panorama ' . (($n['label'] ?? '') !== '' ? $n['label'] : $node);
                    if (($n['thumb'] ?? '') !== '') $thumb = $n['thumb'];
                } elseif (str_starts_with($key, 'v:')) {
                    $file = substr($key, 2);
                    $v = $videos[$file] ?? null;
                    $type = 'video';
                    $part = 'Video ' . (($v['label'] ?? '') !== '' ? $v['label'] : $file);
                    if (($v['thumb'] ?? '') !== '') $thumb = $v['thumb'];
                } elseif ($key === 'loc') {
                    $type = 'loc'; $part = 'Catatan umum lokasi';
                } elseif ($key === 'drone') {
                    $type = 'pano'; $part = 'Drone';
                }
                $point = '';
                if (isset($c['pan'], $c['tilt'])) $point = 'pan ' . rvH((string) $c['pan']) . '°, tilt ' . rvH((string) $c['tilt']) . '°';
                elseif (isset($c['x'], $c['y'])) $point = 'titik ' . round((float) $c['x'] * 100) . '% × ' . round((float) $c['y'] * 100) . '%' . (isset($c['t']) ? ' · ' . gmdate('i:s', (int) $c['t']) : '');
                $by = trim((string) ($c['by'] ?? ''));
                if ($by !== '') $authors[$by] = true;
                $totalComments++;
                $rows[] = [
                    'slug' => $slug, 'loc' => $locName, 'key' => $key, 'type' => $type, 'part' => $part, 'thumb' => $thumb,
                    'text' => (string) ($c['text'] ?? ''), 'by' => $by, 'at' => (string) ($c['at'] ?? ''), 'point' => $point,
                    'replies' => is_array($c['replies'] ?? null) ? $c['replies'] : [],
                ];
            }
        }
    } catch (Throwable $e) {
        $rows = [];
    }
}

$fLoc = cmsCleanKey((string) ($_GET['lokasi'] ?? ''));
$fType = (string) ($_GET['jenis'] ?? '');
$fBy = trim((string) ($_GET['oleh'] ?? ''));
$fQ = trim((string) ($_GET['q'] ?? ''));
$sort = (string) ($_GET['urut'] ?? 'baru');
$shown = array_values(array_filter($rows, static function (array $r) use ($fLoc, $fType, $fBy, $fQ): bool {
    if ($fLoc !== '' && $r['slug'] !== $fLoc) return false;
    if ($fType !== '' && $r['type'] !== $fType) return false;
    if ($fBy !== '' && strcasecmp($r['by'], $fBy) !== 0) return false;
    if ($fQ !== '') {
        $hay = mb_strtolower($r['loc'] . ' ' . $r['part'] . ' ' . $r['text'] . ' ' . $r['by'] . ' ' . $r['key']);
        if (!str_contains($hay, mb_strtolower($fQ))) return false;
    }
    return true;
}));
usort($shown, static function (array $a, array $b) use ($sort): int {
    if ($sort === 'lama') return strcmp($a['at'], $b['at']);
    if ($sort === 'lokasi') return [$a['loc'], $a['at']] <=> [$b['loc'], $b['at']];
    return strcmp($b['at'], $a['at']);
});
ksort($locOptions);
$authorList = array_keys($authors);
sort($authorList, SORT_NATURAL | SORT_FLAG_CASE);

$typeLabel = ['pano' => 'Panorama', 'video' => 'Video', 'loc' => 'Catatan', 'other' => 'Lainnya'];
$v = (string) @filemtime(__DIR__ . '/assets/css/review.css');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Komentar Review - Govirtual Inspector Apps</title>
<link rel="stylesheet" href="assets/css/review.css?v=<?= rvH($v) ?>">
</head>
<body>
<header class="rv-top">
    <div class="rv-top-in">
        <a class="rv-brand" href="<?= rvH($reviewUrl()) ?>">Govirtual Inspector Apps</a>
        <nav class="rv-nav" aria-label="Menu review">
            <a href="<?= rvH($reviewUrl()) ?>">Lokasi</a>
            <a class="on" href="<?= rvH($self()) ?>">Komentar</a>
            <?php if ($access['admin'] && in_array($access['mode'], ['user', 'key'], true)): ?><a href="review.php?<?= rvH(http_build_query(array_filter(['a' => $access['a'], 'links' => 1]))) ?>">Kelola link</a><?php endif; ?>
        </nav>
        <?php if ($cities): ?>
        <select class="rv-city" aria-label="Pilih kota" onchange="location.href=this.value">
            <?php foreach ($cities as $id => $c): ?><option value="<?= rvH('review-comments.php?' . http_build_query(array_filter(['k' => $access['k'], 'a' => $access['a'], 'project' => $id]))) ?>"<?= $id === $pid ? ' selected' : '' ?>><?= rvH((string) ($c['name'] ?? $id)) ?></option><?php endforeach; ?>
        </select>
        <?php endif; ?>
    </div>
</header>
<main class="rv-main rvc-main">
<?php if (!$project): ?>
    <p class="rv-empty">Belum ada kota yang bisa dibuka dengan link ini.</p>
<?php else: ?>
    <div class="rv-head">
        <h1>Komentar <small><?= count($shown) ?> dari <?= $totalComments ?> komentar</small></h1>
        <div class="rv-chips">
            <span class="chip"><?= count($locOptions) ?> lokasi</span>
            <span class="chip"><?= count($authorList) ?> penulis</span>
        </div>
        <a class="rv-btn" href="<?= rvH($reviewUrl()) ?>">Lihat daftar lokasi</a>
    </div>
    <form class="rv-filter rvc-filter" method="get" action="review-comments.php">
        <?php foreach (['k' => $access['k'], 'a' => $access['a'], 'project' => $pid] as $name => $value): if ($value === '') continue; ?><input type="hidden" name="<?= rvH($name) ?>" value="<?= rvH((string) $value) ?>"><?php endforeach; ?>
        <input type="search" name="q" value="<?= rvH($fQ) ?>" placeholder="Cari komentar, lokasi, bagian, nama…" aria-label="Cari komentar">
        <select name="lokasi" aria-label="Filter lokasi">
            <option value="">Semua lokasi</option>
            <?php foreach ($locOptions as $slug => $name): ?><option value="<?= rvH($slug) ?>"<?= $slug === $fLoc ? ' selected' : '' ?>><?= rvH($name) ?></option><?php endforeach; ?>
        </select>
        <select name="jenis" aria-label="Filter jenis bagian">
            <option value="">Semua bagian</option>
            <?php foreach ($typeLabel as $key => $label): ?><option value="<?= rvH($key) ?>"<?= $key === $fType ? ' selected' : '' ?>><?= rvH($label) ?></option><?php endforeach; ?>
        </select>
        <select name="oleh" aria-label="Filter penulis">
            <option value="">Semua penulis</option>
            <?php foreach ($authorList as $name): ?><option value="<?= rvH($name) ?>"<?= strcasecmp($name, $fBy) === 0 ? ' selected' : '' ?>><?= rvH($name) ?></option><?php endforeach; ?>
        </select>
        <select name="urut" aria-label="Urutkan">
            <option value="baru"<?= $sort === 'baru' ? ' selected' : '' ?>>Terbaru</option>
            <option value="lama"<?= $sort === 'lama' ? ' selected' : '' ?>>Terlama</option>
            <option value="lokasi"<?= $sort === 'lokasi' ? ' selected' : '' ?>>Per lokasi</option>
        </select>
        <button type="submit" class="rv-save">Terapkan</button>
        <?php if ($fLoc !== '' || $fType !== '' || $fBy !== '' || $fQ !== '' || $sort !== 'baru'): ?><a class="rv-reset" href="<?= rvH($self()) ?>">Reset</a><?php endif; ?>
    </form>
    <?php if (!$shown): ?>
        <p class="rv-empty">Tidak ada komentar untuk filter ini.</p>
    <?php else: ?>
    <div class="rvc-list">
        <?php foreach ($shown as $r): ?>
        <article class="rvc-card">
            <a class="rvc-photo" href="<?= rvH($reviewUrl(['lokasi' => $r['slug']])) ?>" title="Buka lokasi <?= rvH($r['loc']) ?>">
                <?php if ($r['thumb'] !== ''): ?><img loading="lazy" src="<?= rvH($r['thumb']) ?>" alt=""><?php else: ?><span>tanpa foto</span><?php endif; ?>
                <b class="rvc-kind"><?= rvH($typeLabel[$r['type']] ?? 'Lainnya') ?></b>
            </a>
            <div class="rvc-body">
                <header class="rvc-head">
                    <a href="<?= rvH($reviewUrl(['lokasi' => $r['slug']])) ?>"><?= rvH($r['loc']) ?></a>
                    <span class="rvc-type"><?= rvH($typeLabel[$r['type']] ?? 'Lainnya') ?></span>
                </header>
                <p class="rvc-part"><b><?= rvH($r['part']) ?></b><?php if ($r['point'] !== ''): ?><span><?= $r['point'] ?></span><?php endif; ?></p>
                <p class="rvc-text"><?= nl2br(rvH($r['text'])) ?></p>
                <footer class="rvc-foot">
                    <span><?= rvH($r['by'] !== '' ? $r['by'] : 'Tanpa nama') ?></span>
                    <time datetime="<?= rvH($r['at']) ?>"><?= rvH(date('d M Y H:i', (int) strtotime($r['at']))) ?></time>
                </footer>
                <?php if ($r['replies']): ?>
                <details class="rvc-replies"><summary><?= count($r['replies']) ?> balasan</summary>
                    <?php foreach ($r['replies'] as $rep): ?>
                    <div class="rvc-reply"><b><?= rvH((string) ($rep['by'] ?? '')) ?></b><span><?= rvH(date('d M H:i', (int) strtotime((string) ($rep['at'] ?? '')))) ?></span><p><?= nl2br(rvH((string) ($rep['text'] ?? ''))) ?></p></div>
                    <?php endforeach; ?>
                </details>
                <?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
