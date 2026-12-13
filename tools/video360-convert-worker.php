<?php
declare(strict_types=1);
/* video360-convert-worker.php — worker CLI (latar belakang) untuk includes/video360-converter.php.
 * php video360-convert-worker.php <statusFile> <videoDir> <ffmpegDir|-> */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/video360-converter.php';
@set_time_limit(0);

[, $statusFile, $videoDir, $ffDir] = array_pad($argv, 4, '');
$st = json_decode((string) @file_get_contents($statusFile), true);
if (!is_array($st)) $st = [];
$st = array_merge([
    'state' => 'running',
    'pct' => 1,
    'message' => 'Memulai konversi…',
    'started' => time(),
    'updated' => time(),
    'error' => '',
], $st);

$save = static function () use (&$st, $statusFile): void {
    $st['updated'] = time();
    @file_put_contents($statusFile, json_encode($st, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
};
$save();

try {
    if (!is_dir($videoDir)) throw new RuntimeException('Folder video 360 tidak ditemukan.');
    $bin = voFfmpeg($ffDir === '-' ? '' : $ffDir);
    if (!$bin) throw new RuntimeException('FFmpeg tidak ditemukan di server.');
    $last = 0;
    $res = v360ConvertToMp4($bin, $videoDir, static function (array $x) use (&$st, $save, &$last): void {
        if (isset($x['pct'])) $st['pct'] = (int) $x['pct'];
        if (isset($x['msg'])) $st['message'] = (string) $x['msg'];
        if (time() !== $last) {
            $last = time();
            $save();
        }
    });
    $st['state'] = 'done';
    $st['pct'] = 100;
    $st['result'] = $res;
    $st['message'] = 'Selesai: video.mp4 (' . round(($res['size'] ?? 0) / 1048576, 1) . ' MB, ' . ($res['width'] ?? 2160) . '×' . ($res['height'] ?? 1080) . ').';
} catch (Throwable $e) {
    $st['state'] = 'error';
    $st['error'] = $e->getMessage();
    $st['message'] = $e->getMessage();
}
$save();
