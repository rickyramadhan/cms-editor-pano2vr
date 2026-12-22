<?php
declare(strict_types=1);
define('CMS_AUTH_PUBLIC', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/project-manager.php';
require_once dirname(__DIR__) . '/includes/content-manifest.php';

$id = $argv[1] ?? 'badung';
$projects = projectRegistry();
if (!isset($projects[$id])) { fwrite(STDERR, "project tidak ada: $id\n"); exit(1); }
$t0 = microtime(true);
$m = cmManifest($projects[$id]);
$byCat = [];
$bySlug = [];
$ids = [];
$dupes = [];
foreach ($m['items'] as $i) {
    $byCat[$i['category']] = ($byCat[$i['category']] ?? 0) + 1;
    $bySlug[$i['slug']] = ($bySlug[$i['slug']] ?? 0) + 1;
    if (isset($ids[$i['id']])) $dupes[$i['id']] = ($dupes[$i['id']] ?? 1) + 1;
    $ids[$i['id']] = true;
}
ksort($byCat);
$empty = count(array_filter($m['items'], static fn($i) => trim($i['text']) === ''));
printf("project=%s items=%d unik=%d duplikat=%d kosong=%d lokasi=%d versi=%s waktu=%.1fs\n",
    $id, count($m['items']), count($ids), count($dupes), $empty, count($m['locations']), $m['version'], microtime(true) - $t0);
foreach ($byCat as $c => $n) printf("  %-16s %6d\n", $c, $n);
if ($dupes) { echo "DUPLIKAT:\n"; foreach (array_slice($dupes, 0, 5, true) as $k => $n) echo "  $k x$n\n"; }
$m2 = cmManifest($projects[$id]);
printf("versi ulang=%s stabil=%s\n", $m2['version'], $m2['version'] === $m['version'] ? 'ya' : 'TIDAK');
