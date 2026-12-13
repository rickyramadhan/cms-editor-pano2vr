<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/video360-converter.php';

function v360ConvReply(int $code, array $payload): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $id = strtolower(trim((string) ($method === 'POST' ? ($_POST['video_id'] ?? '') : ($_GET['video_id'] ?? ''))));
    if (!preg_match('/^[a-z0-9](?:[a-z0-9_-]{0,62}[a-z0-9])?$/', $id)) {
        v360ConvReply(422, ['success' => false, 'message' => 'ID video tidak valid.']);
    }

    $videoDir = activeProjectAssetBaseRoot() . '/360/videos/' . $id;
    $dataDir = __DIR__ . '/data';
    $ffDir = (string) (cmsSettings()['ffmpeg_dir'] ?? '');

    if ($method === 'GET') {
        $sf = v360ConvertStatusFile($dataDir, $videoDir);
        $st = v360ConvertReadStatus($sf);
        $fmt = v360DetectFormat($videoDir);
        v360ConvReply(200, [
            'success' => true,
            'video_id' => $id,
            'job' => $st ?: ['state' => 'idle', 'pct' => 0, 'message' => ''],
            'format' => $fmt,
        ]);
    }

    if ($method !== 'POST') {
        v360ConvReply(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
    }
    if (!hash_equals((string) ($_SESSION['cms_csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        v360ConvReply(403, ['success' => false, 'message' => 'Sesi CMS tidak valid.']);
    }

    $queued = v360ConvertQueue($dataDir, $ffDir, $videoDir, $id);
    if (!$queued['queued']) {
        v360ConvReply(400, ['success' => false, 'message' => $queued['reason']]);
    }
    v360ConvReply(200, [
        'success' => true,
        'video_id' => $id,
        'state' => 'running',
        'message' => 'Konversi MP4 H.264 High (single-file) dimulai di latar belakang…',
    ]);
} catch (Throwable $e) {
    v360ConvReply(500, ['success' => false, 'message' => $e->getMessage()]);
}
