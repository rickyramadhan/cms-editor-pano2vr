<?php
declare(strict_types=1);

/**
 * Terapkan keputusan inspektur (catatan menu AI Hotspot) ke pano.xml satu lokasi: satu cadangan, satu kali simpan.
 *
 *   php tools/hotspot-inspect/apply.php <project> <lokasi> [--dry]
 *
 * Sumber: <CMS_DATA_DIR>/hotspot-inspect/<project>/<lokasi>.json (hotspots[key] verdict ubah/hapus + fix, adds[]).
 * Yang sudah "checked" dilewati. Pandangan tiba (target) usulan mesin ikut diterapkan (matikan dengan --no-target). Validasi & penulisan sama dengan editor hotspot (heEditNode); posisi/judul tercatat di memori pano.xml.
 * Setelah berhasil, catatan yang diterapkan ditandai checked + applied (waktu).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SESSION = [];
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/backup-store.php';
require_once dirname(__DIR__, 2) . '/project-manager.php';
require_once dirname(__DIR__, 2) . '/includes/pano-memory.php';
require_once dirname(__DIR__, 2) . '/includes/hotspot-inspect.php';

$args = array_slice($argv, 1);
$pos = array_values(array_filter($args, static fn($a) => $a !== '' && $a[0] !== '-'));
[$projectId, $loc] = [$pos[0] ?? '', strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $pos[1] ?? ''))];
if ($projectId === '' || $loc === '') { fwrite(STDERR, "Pakai: php tools/hotspot-inspect/apply.php <project> <lokasi> [--dry]\n"); exit(2); }
$dry = in_array('--dry', $args, true);
$_GET['project'] = $projectId;
$project = activeProject();
if (($project['id'] ?? '') !== $projectId) { fwrite(STDERR, "Project tidak dikenal: $projectId\n"); exit(2); }
$panoFile = hcFindPano((string) $project['path'], $loc);
if ($panoFile === null) { fwrite(STDERR, "pano.xml lokasi tidak ditemukan.\n"); exit(1); }
$review = hiReviewRead($projectId, $loc);

$ops = [];   // node => [update, delete, add]
$applied = [];
foreach ($review['hotspots'] as $key => $r) {
    if (!empty($r['checked']) || !in_array($r['verdict'] ?? '', ['ubah', 'hapus'], true)) continue;
    [$node, $id] = explode('|', $key, 2);
    $ops[$node] ??= ['update' => [], 'delete' => [], 'add' => []];
    if ($r['verdict'] === 'hapus') { $ops[$node]['delete'][] = $id; $applied[] = $key; continue; }
    $u = ['id' => $id];
    foreach (['pan', 'tilt', 'title', 'url', 'target'] as $f) if (isset($r['fix'][$f]) && $r['fix'][$f] !== '') $u[$f] = $r['fix'][$f];
    if (count($u) > 1) { $ops[$node]['update'][] = $u; $applied[] = $key; }
}
// pandangan tiba (target) dari mesin, untuk hotspot yang belum punya / melenceng; dilewati bila panorama tujuan diduga salah arah utara
$targets = 0;
if (!in_array('--no-target', $args, true)) {
    $ins = hiInspect($panoFile);
    $badNorth = [];
    foreach ($ins['nodes'] as $n) foreach ($n['issues'] as $is) if ($is['code'] === 'utara') $badNorth[$n['id']] = true;
    foreach ($ins['nodes'] as $n) {
        if (isset($badNorth[$n['id']])) continue;
        foreach ($n['hotspots'] as $h) {
            $t = $h['suggest']['target'] ?? '';
            if ($t === '' || isset($badNorth[$h['to']]) || ($review['hotspots'][$n['id'] . '|' . $h['id']]['verdict'] ?? '') === 'hapus' || isset($review['hotspots'][$n['id'] . '|' . $h['id']]['fix']['url'])) continue;   // tujuan diganti: arah tiba lama tidak berlaku
            $ops[$n['id']] ??= ['update' => [], 'delete' => [], 'add' => []];
            $found = false;
            foreach ($ops[$n['id']]['update'] as &$u) if ($u['id'] === $h['id']) { $u['target'] ??= $t; $found = true; }
            unset($u);
            if (!$found) $ops[$n['id']]['update'][] = ['id' => $h['id'], 'target' => $t];
            $targets++;
        }
    }
}
$dom = new DOMDocument('1.0', 'UTF-8');
$dom->preserveWhiteSpace = true;
if (!@$dom->load($panoFile)) { fwrite(STDERR, "pano.xml tidak valid.\n"); exit(1); }
$xp = new DOMXPath($dom);
foreach ($review['adds'] as $i => $a) {
    if (!empty($a['done'])) continue;
    $exists = $xp->query('//panorama[@id=' . hcLiteral((string) $a['node']) . ']/hotspots/hotspot[@url=' . hcLiteral('{' . $a['to'] . '}') . ']')->length > 0;
    if ($exists) { $review['adds'][$i]['done'] = 'sudah ada'; continue; }
    $skin = (string) ($a['skinid'] ?? 'hotspot_darat_project');   // drone_icon_project untuk jalan naik darat -> drone
    $tpl = $xp->query('//panorama[@id=' . hcLiteral((string) $a['node']) . ']/hotspots/hotspot[@skinid=' . hcLiteral($skin) . ']')->item(0);
    $ops[$a['node']] ??= ['update' => [], 'delete' => [], 'add' => []];
    $ops[$a['node']]['add'][] = ['skinid' => $skin, 'title' => $a['title'], 'url' => '{' . $a['to'] . '}', 'pan' => $a['pan'], 'tilt' => $a['tilt'] ?? -12]
        + (isset($a['target']) ? ['target' => $a['target']] : [])
        + ($tpl instanceof DOMElement ? ['copyFromNode' => $a['node'], 'copyFromId' => $tpl->getAttribute('id')] : []);
    $review['adds'][$i]['done'] = date('c');
}

$memory = [];
$tot = ['updated' => 0, 'deleted' => 0, 'added' => 0];
foreach ($ops as $node => $o) {
    $o = array_filter($o);
    if ($o === []) continue;
    $res = heEditNode($dom, ['nodeId' => $node] + $o, $memory, [], null, (string) $project['path']);
    $tot['updated'] += $res['updated']; $tot['deleted'] += $res['deleted']; $tot['added'] += count($res['added']);
    printf("%-8s %d ubah, %d hapus, %d tambah%s\n", $node, $res['updated'], $res['deleted'], count($res['added']), $res['added'] ? ' (' . implode(',', $res['added']) . ')' : '');
}
if ($dry) { echo "--dry: tidak ada yang disimpan. Total ", json_encode($tot + ['target' => $targets]), "\n"; exit(0); }
$tourDir = dirname($panoFile);
$backup = cmsBackupEnsure($tourDir, 'media') . '/pano-before-ai-hotspot-' . date('Ymd-His') . '.xml';
if (!copy($panoFile, $backup)) { fwrite(STDERR, "Cadangan gagal dibuat.\n"); exit(1); }
if (file_put_contents($panoFile, $dom->saveXML(), LOCK_EX) === false) { fwrite(STDERR, "pano.xml gagal disimpan.\n"); exit(1); }
heEnsureHotspotMedia($tourDir, $dom);
try { heEnsureHotspotThumbs($tourDir, $dom); } catch (Throwable) { /* thumbnail opsional */ }
if ($memory !== []) panoMemoryRecord($tourDir, ['hotspots' => $memory]);
foreach (array_keys($ops) as $node) { try { hotspotEditsMark($tourDir, $node, 1); } catch (Throwable) { /* penanda opsional */ } }
foreach ($applied as $key) { $review['hotspots'][$key]['checked'] = true; $review['hotspots'][$key]['applied'] = date('c'); }
hiReviewWrite($projectId, $loc, $review);
echo "Tersimpan. Cadangan: $backup\nTotal ", json_encode($tot + ['target' => $targets]), "\n";
