<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/hotspot-connect.php';

function hcSendProgress(array $event): void
{
    echo json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
    if (ob_get_level()) @ob_flush();
    flush();
}

$stream = false;
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') cmsJsonResponse(['message' => 'Gunakan POST.'], 405);
    $in = cmsJsonPayload();
    cmsAssertCsrf((string) ($in['csrf'] ?? ''));
    $project = activeProject();
    if (($in['project'] ?? '') !== $project['id']) throw new RuntimeException('Project aktif berubah. Muat ulang halaman.');
    $file = hcFindPano($project['path'], (string) ($in['location'] ?? ''));
    if (!$file) throw new RuntimeException('Tur tidak ditemukan.');
    $original = file_get_contents($file);
    $dom = new DOMDocument();
    if (!$original || !@$dom->loadXML($original, LIBXML_NONET)) throw new RuntimeException('pano.xml tidak dapat dibaca.');
    $revision = hash('sha256', $original);
    $graph = hotspotConnectGraph($dom, dirname($file) . '/skin.js', hotspotConnectSources($file));
    if (($in['action'] ?? '') === 'scan') cmsJsonResponse(['nodes' => array_values($graph['nodes']), 'skins' => $graph['skins'], 'revision' => $revision]);
    if (($in['action'] ?? '') !== 'save' || !is_array($in['groups'] ?? null)) throw new RuntimeException('Permintaan tidak valid.');
    if ($revision !== ($in['revision'] ?? '')) cmsJsonResponse(['message' => 'pano.xml berubah sejak diperiksa. Tutup dan periksa ulang.'], 409);
    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Accel-Buffering: no');
    $stream = true;
    $result = hotspotConnectPrepare($dom, $graph, $in['groups'], static fn(string $from) => hcSendProgress(['prepared' => $from]));
    hotspotConnectCommit($file, $original, $dom);
    try {
        if ($result['memory']) panoMemoryRecord(dirname($file), ['hotspots' => $result['memory']]);
        foreach ($result['counts'] as $id => $count) hotspotEditsMark(dirname($file), $id, $count);
    } catch (Throwable) { /* Catatan editor bersifat opsional. */ }
    lokasiBustTourCache($file);
    hcSendProgress(['saved' => array_sum($result['counts'])]);
} catch (Throwable $error) {
    if ($stream) hcSendProgress(['error' => $error->getMessage()]);
    else cmsJsonResponse(['message' => $error->getMessage()], 400);
}
