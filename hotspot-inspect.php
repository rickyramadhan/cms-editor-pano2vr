<?php
/**
 * Endpoint menu "AI Hotspot" (Inspeksi Penitikan, docs/inspeksi-penitikan.md).
 *   GET  ?lokasi=<id>                                   hasil pemeriksaan mesin + catatan inspektur
 *   POST { csrf, lokasi, action: "review", key: "<node>|<id>", review: { verdict, note, checked, fix } }   simpan / hapus (review null) catatan satu hotspot
 * Perbaikan hotspot tidak lewat sini: halaman memanggil hotspot-editor-save.php (heApply: validasi + cadangan pano.xml + memori posisi).
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/hotspot-inspect.php';

try {
    $project = activeProject();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $loc = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) ($_GET['lokasi'] ?? '')));
        $pano = $loc !== '' ? hcFindPano((string) $project['path'], $loc) : null;
        if ($pano === null) cmsJsonResponse(['message' => 'Tur lokasi tidak ditemukan.'], 404);
        cmsJsonResponse(['success' => true] + hiInspect($pano) + ['review' => hiReviewRead((string) $project['id'], $loc)]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') cmsJsonResponse(['message' => 'Metode tidak diizinkan.'], 405);
    $in = cmsJsonPayload();
    cmsAssertCsrf((string) ($in['csrf'] ?? ''));
    $loc = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) ($in['lokasi'] ?? '')));
    if ($loc === '' || hcFindPano((string) $project['path'], $loc) === null) cmsJsonResponse(['message' => 'Lokasi tidak valid.'], 422);
    if (($in['action'] ?? '') !== 'review') cmsJsonResponse(['message' => 'Aksi tidak dikenal.'], 422);
    $key = (string) ($in['key'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_-]{1,64}\|[A-Za-z0-9_-]{1,64}$/D', $key)) cmsJsonResponse(['message' => 'Kunci hotspot tidak valid.'], 422);
    $data = hiReviewRead((string) $project['id'], $loc);
    $r = $in['review'] ?? null;
    if ($r === null) unset($data['hotspots'][$key]);
    else {
        $prev = (array) ($data['hotspots'][$key] ?? []);
        $verdict = in_array($r['verdict'] ?? '', ['ok', 'ubah', 'hapus'], true) ? $r['verdict'] : ($prev['verdict'] ?? 'ok');
        $data['hotspots'][$key] = ['verdict' => $verdict, 'note' => mb_substr(trim((string) ($r['note'] ?? $prev['note'] ?? '')), 0, 600),
            'checked' => (bool) ($r['checked'] ?? $prev['checked'] ?? false), 'by' => (string) ($_SESSION['cms_user'] ?? 'cms'), 'at' => date('c')]
            + (isset($prev['fix']) ? ['fix' => $prev['fix']] : []) + (isset($prev['before']) ? ['before' => $prev['before']] : []);
    }
    hiReviewWrite((string) $project['id'], $loc, $data);
    cmsJsonResponse(['success' => true, 'review' => $data['hotspots'][$key] ?? null]);
} catch (Throwable $error) {
    cmsJsonResponse(['message' => $error->getMessage()], 400);
}
