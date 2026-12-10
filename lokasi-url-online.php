<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/lokasi-url.php';

/**
 * "Versi online" (tab URL Lokasi). POST JSON { csrf, id_lokasi }.
 * Membandingkan lokasi-database.js (Hotspot Drone + Daftar URL) dan pano.xml tur lokasi itu dengan yang dipakai server online (kunci "base").
 * Hanya membaca; tidak meng-upload apa pun. Lihat lokasiOnlineCheck() di includes/lokasi-url.php.
 */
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
    $id = lokasiCleanId($payload['id_lokasi'] ?? '');
    if ($id === '') respond(422, ['success' => false, 'message' => 'Lokasi tidak valid.']);
    $project = activeProject();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();   // pengambilan online bisa beberapa detik: jangan menahan permintaan CMS lain (Simpan dsb.)
    $assetsRoot = projectRuntimeDirectory($project);
    respond(200, ['success' => true] + lokasiOnlineCheck((string) $project['path'], $assetsRoot, $id, lokasiDbRead(lokasiDbFile($assetsRoot))));
} catch (Throwable $error) {
    respond(400, ['success' => false, 'message' => $error->getMessage()]);
}
