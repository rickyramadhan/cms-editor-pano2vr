<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
require_once __DIR__ . '/includes/backup-store.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/language-manager.php';
require_once __DIR__ . '/includes/hotspot-calibration.php';   // hcFindPano
require_once __DIR__ . '/includes/hotspot-load.php';

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * Tombol "Load Hotspot" & notifikasi penitikan baru:
 * POST JSON: csrf, id_lokasi, mode = scan | apply (keys) | ignore (terima penitikan baru & sembunyikan notifikasi).
 */
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
    $payload = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || !hash_equals((string) ($_SESSION['cms_csrf'] ?? ''), (string) ($payload['csrf'] ?? ''))) respond(403, ['success' => false, 'message' => 'Sesi formulir tidak valid.']);
    $locationId = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) ($payload['id_lokasi'] ?? '')));
    if ($locationId === '') respond(422, ['success' => false, 'message' => 'Lokasi tidak valid.']);
    $mode = (string) ($payload['mode'] ?? 'scan');
    if (!in_array($mode, ['scan', 'apply', 'ignore'], true)) respond(422, ['success' => false, 'message' => 'Mode tidak dikenal.']);
    $project = activeProject();
    $panoFile = hcFindPano((string) $project['path'], $locationId);
    if ($panoFile === null) respond(404, ['success' => false, 'message' => 'pano.xml lokasi tidak ditemukan.']);
    $tourDir = dirname($panoFile);
    $packDir = null;
    try {
        if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
        require_once __DIR__ . '/smart-hub.php';
        $st = shSettings($project);
        $cand = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $locationId;
        if (is_dir($cand)) $packDir = $cand;
    } catch (Throwable) { $packDir = null; }

    if ($mode === 'scan') respond(200, ['success' => true] + hlScanTour($tourDir, $packDir));
    if ($mode === 'ignore') {
        $res = hlIgnorePinning($tourDir);
        cmsAudit('hotspot.pinning.ignore', ['lokasi' => $locationId, 'hash' => $res['hash']]);
        respond(200, ['success' => true, 'message' => 'Penitikan baru diterima. Notifikasi disembunyikan sampai ada perubahan penitikan lagi.', 'result' => $res]);
    }

    $result = hlApply($panoFile, is_array($payload['keys'] ?? null) ? array_values($payload['keys']) : []);
    $setupNote = '';
    try {   // template dengan setup.json (mis. badung): naikkan ?ts= di index.html supaya pengunjung tidak memakai pano.xml lama dari cache
        require_once __DIR__ . '/skin-templates.php';
        $templateId = projectSkinTemplateId(activeProject(), skinTemplateList());
        $setup = $templateId !== '' ? skinTemplateSetup($templateId) : null;
        if ($setup !== null) { skinRunSetup($setup, dirname($panoFile)); $setupNote = ' Cache tur diperbarui otomatis.'; }
    } catch (Throwable $setupError) {
        $setupNote = ' (Cache tur belum diperbarui: ' . $setupError->getMessage() . ')';
    }
    cmsAudit('hotspot.load', ['lokasi' => $locationId, 'diterapkan' => $result['applied'], 'cadangan' => $result['backup']]);
    respond(200, ['success' => true, 'message' => $result['applied'] . ' hotspot dimuat kembali ke posisi tersimpan.' . $setupNote . ' Cadangan: ' . $result['backup'] . '.', 'result' => $result]);
} catch (Throwable $error) {
    respond(400, ['success' => false, 'message' => $error->getMessage()]);
}
