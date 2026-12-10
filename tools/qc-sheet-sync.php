<?php
declare(strict_types=1);

/**
 * Kirim tanggal export Pano2VR ke spreadsheet QC dari baris perintah (bisa dijadwalkan di Task Scheduler).
 *
 *   php tools/qc-sheet-sync.php badung          → hanya tanggal yang berubah sejak kiriman terakhir
 *   php tools/qc-sheet-sync.php badung --all    → kirim ulang semua lokasi
 *   php tools/qc-sheet-sync.php badung --dry    → tampilkan saja, tidak mengirim
 * Spreadsheet disambungkan di CMS: Smart Hub › Lokasi & Paket › Spreadsheet QC (lihat includes/qc-sheet.php).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SESSION = [];
$args = array_slice($argv, 1);
$projectId = '';
foreach ($args as $a) if ($a !== '' && $a[0] !== '-') { $projectId = $a; break; }
if ($projectId === '') { fwrite(STDERR, "Pakai: php tools/qc-sheet-sync.php <project> [--all] [--dry]\n"); exit(2); }

define('SMART_HUB_INCLUDE_ONLY', true);
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/project-manager.php';
require_once dirname(__DIR__) . '/smart-hub.php';
require_once dirname(__DIR__) . '/includes/qc-sheet.php';

$_GET['project'] = $projectId;
$project = activeProject();
if (($project['id'] ?? '') !== $projectId) { fwrite(STDERR, "Project tidak dikenal: $projectId\n"); exit(2); }
$tours = shTours((string) $project['path']);
$cfg = qcSheetRead($project);
$all = in_array('--all', $args, true);

if (in_array('--dry', $args, true)) {
    foreach (qcSheetDates($tours) as $id => $at) {
        $state = ($cfg['sent'][$id] ?? '') === $at ? 'sudah terkirim' : 'AKAN DIKIRIM';
        if ($all || $state !== 'sudah terkirim') echo str_pad($id, 44), $at, '  ', $state, "\n";
    }
    echo $cfg['url'] === '' ? "Spreadsheet QC belum disambungkan.\n" : '';
    exit(0);
}
try {
    echo qcSheetMessage(qcSheetSync($project, $tours, $all)), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
