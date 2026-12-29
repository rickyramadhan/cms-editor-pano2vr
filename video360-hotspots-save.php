<?php
/** Simpan hotspot Video 360 (tab Video 360 › Hotspot di Panorama). POST JSON { csrf, action: save|thumb, data | video+image }. Lihat includes/video360-hotspots.php. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
require_once __DIR__ . '/includes/backup-store.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/video360-hotspots.php';

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
    $payload = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || !hash_equals((string) ($_SESSION['cms_csrf'] ?? ''), (string) ($payload['csrf'] ?? ''))) respond(403, ['success' => false, 'message' => 'Sesi formulir tidak valid. Muat ulang halaman.']);
    $project = activeProject();
    $assets = projectAssetsDirectory($project);
    $action = (string) ($payload['action'] ?? 'save');

    if ($action === 'thumb') {
        $video = (string) ($payload['video'] ?? '');
        $thumb = v360SaveThumb($assets, $video, (string) ($payload['image'] ?? ''));
        if (function_exists('cmsAudit')) cmsAudit('video360.thumbnail', ['video' => $video]);
        respond(200, ['success' => true, 'message' => 'Thumbnail ' . $video . ' diganti. Tekan Simpan agar tur memakai thumbnail baru.', 'thumb' => $thumb]);
    }

    if ($action !== 'save') respond(422, ['success' => false, 'message' => 'Aksi tidak dikenal.']);
    $raw = is_array($payload['data'] ?? null) ? $payload['data'] : [];
    if (!isset($raw['list'])) $raw['list'] = v360HsRead(v360HsFile($assets))['list'];   // daftar kanan atas tidak diedit di sini: pertahankan yang sudah tersimpan
    $projectRoot = (string) $project['path'];
    foreach (array_keys((array) ($raw['spots'] ?? [])) as $tour) {
        if (!v360TourExists($projectRoot, (string) $tour)) respond(422, ['success' => false, 'message' => 'Tur "' . $tour . '" tidak ditemukan di project ini.']);
    }
    $data = v360Normalize($raw, v360Videos($assets));
    v360HsWrite(v360HsFile($assets), $data);
    if (function_exists('cmsAudit')) cmsAudit('video360.hotspot', ['count' => $data['count']]);
    respond(200, ['success' => true, 'message' => $data['count'] . ' hotspot Video 360 disimpan. Muat ulang tur (Ctrl+F5) untuk melihatnya.', 'data' => ['videos' => (object) $data['videos'], 'spots' => (object) $data['spots']]]);
} catch (Throwable $error) {
    respond(400, ['success' => false, 'message' => $error->getMessage()]);
}
