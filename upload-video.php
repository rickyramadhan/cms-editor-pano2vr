<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/video-intro-lib.php';

// An empty POST commonly means the combined upload exceeded post_max_size.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    http_response_code(413);
    echo json_encode(['success' => false, 'message' => 'Ukuran video melebihi batas upload server. Periksa konfigurasi post_max_size dan upload_max_filesize.'], JSON_UNESCAPED_UNICODE);
    exit;
}

function videoResponse(int $status, bool $success, string $message, array $extra = []): never
{
    http_response_code($status);
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function findTourDirectory(string $root, string $targetId): ?string
{
    $queue = [];
    foreach (new DirectoryIterator($root) as $entry) {
        if ($entry->isDot() || !$entry->isDir() || in_array($entry->getFilename(), ['assets', 'cms', '.git'], true)) continue;
        $queue[] = $entry->getPathname();
        foreach (new DirectoryIterator($entry->getPathname()) as $child) {
            if (!$child->isDot() && $child->isDir()) $queue[] = $child->getPathname();
        }
    }
    foreach ($queue as $directory) {
        $skinFile = $directory . '/skin.js';
        if (!is_file($directory . '/pano.xml') || !is_file($skinFile)) continue;
        $id = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', basename($directory)));
        if ($id === $targetId) return $directory;
    }
    return null;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? 'upload'));
    $project = activeProject();

    // Cek status & update terbaru dari disk lokal + folder sumber (tidak mengubah file)
    if ($action === 'status') {
        $locationId = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', trim((string) ($_GET['id_lokasi'] ?? $_POST['id_lokasi'] ?? ''))));
        if ($locationId === '') videoResponse(422, false, 'ID lokasi tidak valid.');
        $tourDirectory = findTourDirectory(activeProjectRoot(), $locationId);
        if ($tourDirectory === null) videoResponse(404, false, 'Folder tur dengan id_lokasi tersebut tidak ditemukan.');
        $reqType = (string) ($_GET['type'] ?? $_POST['type'] ?? '');
        $types = in_array($reqType, ['mobile', 'desktop'], true) ? [$reqType] : ['mobile', 'desktop'];
        $items = [];
        foreach ($types as $t) {
            $items[$t] = viCardStatus($tourDirectory, $t, $locationId, viProjectSourceDir($project, $t));
        }
        videoResponse(200, true, 'Status video dimuat.', [
            'id_lokasi' => $locationId,
            'checked_at' => viFormatDate(time()),
            'videos' => $items,
        ]);
    }

    if ($method !== 'POST') videoResponse(405, false, 'Metode tidak diizinkan.');
    if (!hash_equals((string) ($_SESSION['cms_csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) videoResponse(403, false, 'Sesi CMS tidak valid. Muat ulang halaman.');
    $locationId = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', trim((string) ($_POST['id_lokasi'] ?? ''))));
    if ($locationId === '') videoResponse(422, false, 'ID lokasi tidak valid.');
    $tourDirectory = findTourDirectory(activeProjectRoot(), $locationId);
    if ($tourDirectory === null) videoResponse(404, false, 'Folder tur dengan id_lokasi tersebut tidak ditemukan.');
    $uploadedBy = (string) ($_SESSION['cms_user'] ?? 'admin');

    // Tarik & timpa video langsung dari folder sumber proyek (mis. Z:\...\00. DESKTOP)
    if ($action === 'pull') {
        @set_time_limit(0);
        $type = (string) ($_POST['type'] ?? 'desktop');
        if (!in_array($type, ['mobile', 'desktop'], true)) videoResponse(422, false, 'Jenis video tidak valid.');
        $sourceDir = viProjectSourceDir($project, $type);
        if ($sourceDir === '') videoResponse(422, false, 'Folder sumber video ' . $type . ' belum dikonfigurasi pada project ini.');
        if (!is_dir($sourceDir)) videoResponse(503, false, 'Folder sumber tidak dapat diakses saat ini: ' . $sourceDir);
        $match = viMatchSourceFile($sourceDir, $locationId);
        if ($match === null) videoResponse(404, false, 'File video sumber untuk lokasi ' . $locationId . ' tidak ditemukan di folder sumber.');

        $savedEntry = viPullFromSource($tourDirectory, $type, $match, $uploadedBy);
        $status = viCardStatus($tourDirectory, $type, $locationId, $sourceDir);
        videoResponse(
            200,
            true,
            $savedEntry['file'] . ' berhasil diperbarui dari ' . $savedEntry['source_name'] . ' (' . $savedEntry['size_label'] . ' · ' . $savedEntry['updated_label'] . ').',
            ['video' => $status, 'saved' => $savedEntry]
        );
    }

    // Upload manual standar (WebM / MP4)
    $uploads = [];
    foreach (['mobile', 'desktop'] as $type) {
        if (!isset($_FILES[$type]) || $_FILES[$type]['error'] === UPLOAD_ERR_NO_FILE) continue;
        if ($_FILES[$type]['error'] !== UPLOAD_ERR_OK) videoResponse(422, false, 'Upload ' . $type . ' gagal dengan kode ' . $_FILES[$type]['error'] . '.');
        $origName = (string) ($_FILES[$type]['name'] ?? '');
        $extension = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($extension, ['webm', 'mp4'], true)) videoResponse(422, false, 'Video ' . $type . ' harus berformat WebM atau MP4.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $_FILES[$type]['tmp_name']);
        $mimeFormats = ['video/webm' => 'webm', 'video/mp4' => 'mp4', 'application/mp4' => 'mp4', 'video/x-m4v' => 'mp4', 'application/octet-stream' => $extension];
        if (!isset($mimeFormats[$mime])) videoResponse(422, false, 'Isi file ' . $type . ' bukan video WebM/MP4 yang valid.');
        $extension = $mimeFormats[$mime];
        $uploads[$type] = ['tmp' => (string) $_FILES[$type]['tmp_name'], 'ext' => $extension, 'orig' => basename($origName)];
    }
    if ($uploads === []) videoResponse(422, false, 'Pilih minimal satu video WebM atau MP4.');

    $videoDirectory = $tourDirectory . '/video';
    if (!is_dir($videoDirectory) && !mkdir($videoDirectory, 0775, true) && !is_dir($videoDirectory)) videoResponse(500, false, 'Folder video gagal dibuat.');

    $saved = [];
    $savedMeta = [];
    $now = time();
    $nowLabel = viFormatDate($now);
    foreach ($uploads as $type => $upload) {
        $destination = $videoDirectory . '/' . $type . '.' . $upload['ext'];
        if (!move_uploaded_file($upload['tmp'], $destination)) videoResponse(500, false, 'Video ' . $type . ' gagal disimpan.');
        // Hapus format lain agar tur tidak memutar video lama (WebM diprioritaskan saat keduanya ada).
        $otherFile = $videoDirectory . '/' . $type . '.' . ($upload['ext'] === 'webm' ? 'mp4' : 'webm');
        if (is_file($otherFile)) @unlink($otherFile);
        @touch($destination, $now);
        clearstatcache(true, $destination);
        $size = (int) @filesize($destination);

        $sourceDir = viProjectSourceDir($project, $type);
        $sourceMatch = ($sourceDir !== '' && is_dir($sourceDir)) ? viMatchSourceFile($sourceDir, $locationId) : null;
        $entry = [
            'file' => $type . '.' . $upload['ext'],
            'ext' => $upload['ext'],
            'size' => $size,
            'size_label' => viFormatSize($size),
            'timestamp' => $now,
            'updated_at' => viFormatDateIso($now),
            'updated_label' => $nowLabel,
            'source_name' => $upload['orig'],
            'note' => 'Diunggah manual · ' . $upload['orig'],
            'uploaded_by' => $uploadedBy,
        ];
        if ($sourceMatch !== null && $sourceMatch['size'] === $size) {
            $entry['source_mtime'] = (int) $sourceMatch['mtime'];
            $entry['source_size'] = (int) $sourceMatch['size'];
        }
        viWriteMeta($tourDirectory, $type, $entry);
        $saved[] = $type . '.' . $upload['ext'] . ' (' . $entry['size_label'] . ')';
        $savedMeta[$type] = viCardStatus($tourDirectory, $type, $locationId, $sourceDir);
    }

    videoResponse(
        200,
        true,
        implode(' dan ', $saved) . ' berhasil diunggah dan menimpa file lama · Diperbarui ' . $nowLabel . '.',
        ['files' => $saved, 'updated_label' => $nowLabel, 'videos' => $savedMeta]
    );
} catch (Throwable $error) {
    videoResponse(500, false, $error->getMessage());
}
