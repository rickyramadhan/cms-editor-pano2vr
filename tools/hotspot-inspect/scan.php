<?php
declare(strict_types=1);

/**
 * Pemeriksaan otomatis satu lokasi ke JSON (masukan cards.py).
 *   php tools/hotspot-inspect/scan.php <project> <lokasi> > inspect.json
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SESSION = [];
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/backup-store.php';
require_once dirname(__DIR__, 2) . '/project-manager.php';
require_once dirname(__DIR__, 2) . '/includes/hotspot-inspect.php';

[$projectId, $loc] = [$argv[1] ?? '', strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $argv[2] ?? ''))];
if ($projectId === '' || $loc === '') { fwrite(STDERR, "Pakai: php tools/hotspot-inspect/scan.php <project> <lokasi>\n"); exit(2); }
$_GET['project'] = $projectId;
$project = activeProject();
if (($project['id'] ?? '') !== $projectId) { fwrite(STDERR, "Project tidak dikenal: $projectId\n"); exit(2); }
$pano = hcFindPano((string) $project['path'], $loc);
if ($pano === null) { fwrite(STDERR, "pano.xml lokasi tidak ditemukan.\n"); exit(1); }
echo json_encode(hiInspect($pano), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
