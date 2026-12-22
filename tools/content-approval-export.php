<?php
declare(strict_types=1);

/*
 * tools/content-approval-export.php
 * Ekspor workbook Excel persetujuan konten dari Portal (semua lokasi atau satu lokasi).
 *
 * Contoh:
 *   php tools/content-approval-export.php
 *   php tools/content-approval-export.php badung exports/approval-konten-badung.xlsx
 *   php tools/content-approval-export.php badung exports/approval-konten-pantai-kuta.xlsx pantai-kuta
 */

$portalRoot = trim((string) (getenv('PORTAL_ROOT') ?: ''));
if ($portalRoot === '') {
    $portalRoot = dirname(__DIR__, 2) . '/badung/portal';
    if (!is_file($portalRoot . '/core/bootstrap.php')) $portalRoot = dirname(__DIR__) . '/../badung/portal';
}
if (!is_file($portalRoot . '/core/bootstrap.php')) {
    fwrite(STDERR, "Portal tidak ditemukan. Set PORTAL_ROOT ke folder portal.\n");
    exit(1);
}
require_once $portalRoot . '/core/bootstrap.php';
require_once $portalRoot . '/includes/content-approval.php';
portalApprovalEnsureLib();

$project = portalApprovalProject();
$slugs = null;
$argLoc = trim((string) ($argv[3] ?? ''));
if ($argLoc !== '') $slugs = [$argLoc];
$out = trim((string) ($argv[2] ?? ''));
if ($out === '') $out = dirname(__DIR__) . '/exports/approval-konten-' . (string) $project['id'] . '-' . date('Ymd') . '.xlsx';

$manifest = cmManifest($project, $slugs);
$decisions = rvLoad((string) $project['id']);
$res = contentWorkbookWrite($out, $project, $manifest, $decisions, ['generated' => date('c')]);
echo json_encode([
    'ok' => true,
    'file' => $res['path'],
    'bytes' => $res['bytes'],
    'items' => $res['total_items'],
    'locations' => $res['total_locations'],
    'decisions' => $res['decisions'],
    'version' => $res['version'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
