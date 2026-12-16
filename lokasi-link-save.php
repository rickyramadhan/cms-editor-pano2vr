<?php
/**
 * Simpan hotspot "lokasi terdekat" SATU lokasi dari Panorama Editor › Editor Panorama.
 * POST JSON { csrf, slug, links: [{ to, min, km, pan, tilt, len?, hidden? }] }  (len = panjang garis ke bawah kartu, px).
 * Hanya daftar links[slug] yang diganti; Daftar URL (lokasi, judul, alamat) dan hotspot lokasi lain dibaca ulang dari penyimpanan saat ini,
 * jadi tidak menimpa perubahan dari sub-tab URL Lokasi. Penulisan sama dengan lokasi-url-save.php (lokasiStoreWrite: pano.xml <gvnearby> + cadangan).
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
require_once __DIR__ . '/includes/backup-store.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/language-manager.php';        // languageRegistry() untuk blok terjemahan baru
require_once __DIR__ . '/includes/pano-memory.php';    // createTranslationBlock()
require_once __DIR__ . '/includes/lokasi-url.php';

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
    $payload = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || !hash_equals((string) ($_SESSION['cms_csrf'] ?? ''), (string) ($payload['csrf'] ?? ''))) respond(403, ['success' => false, 'message' => 'Sesi formulir tidak valid.']);
    $slug = lokasiCleanId($payload['slug'] ?? '');
    if ($slug === '') respond(422, ['success' => false, 'message' => 'Lokasi tidak valid.']);
    $links = $payload['links'] ?? null;
    if (!is_array($links) || count($links) > 40) respond(422, ['success' => false, 'message' => 'Daftar lokasi terdekat tidak valid (maks. 40).']);
    $project = activeProject();
    $projectRoot = (string) $project['path'];
    $assetsRoot = projectRuntimeDirectory($project);
    $db = lokasiStoreRead($projectRoot, $assetsRoot);
    if (!isset($db['locations'][$slug])) respond(422, ['success' => false, 'message' => 'Lokasi ini belum ada di Daftar URL Lokasi. Tambahkan dulu di sub-tab URL Lokasi.']);
    $db['links'][$slug] = array_values($links);
    $data = lokasiDbNormalize($db);
    $written = lokasiStoreWrite($projectRoot, $assetsRoot, $data);
    if (function_exists('cmsAudit')) cmsAudit('lokasi.nearby', ['lokasi' => $slug, 'count' => count($data['links'][$slug] ?? [])]);
    $detail = lokasiStoreMessage($written);
    respond(200, [
        'success' => true,
        'message' => count($data['links'][$slug] ?? []) . ' lokasi terdekat disimpan.' . ($detail !== '' ? ' ' . $detail : ''),
        'links' => array_values($data['links'][$slug] ?? []),
    ]);
} catch (Throwable $error) {
    respond(400, ['success' => false, 'message' => $error->getMessage()]);
}
