<?php
declare(strict_types=1);
/*
 * video360-converter.php — Konversi Video 360 ke paket MP4 multi-kualitas:
 *   - 720p  (video_720p.mp4) : 1440x720, H.264 High, default Auto (720p)
 *   - 1080p (video.mp4)      : 2160x1080, H.264 High
 *   - 2K    (video_2k.mp4)   : 2880x1440, H.264 High Level 5.1 (hanya project di V360_PROJECT_TIERS, mis. Jakarta)
 *   - 4K    (video_4k.mp4)   : 3840x1920, H.264 High Level 5.1 (bila sumber >= 4K)
 *   - 8K    (video_8k.mp4)   : 7680x3840, HEVC hvc1 (bila sumber >= 8K)
 *
 * Semua berkas MP4 memakai yuv420p, bt709, AAC 128k 48kHz, dan -movflags +faststart
 * agar 100% kompatibel iPhone/iOS Safari, Android, dan Desktop tanpa HLS .ts.
 * Otomatis memakai NVIDIA GPU NVENC bila tersedia, fallback ke CPU (libx264/libx265).
 */

require_once __DIR__ . '/video-optimizer.php';

const V360_SOURCE_EXTS = ['mp4', 'mov', 'mkv', 'webm', 'm4v'];
/** Pilihan kualitas per project (nama folder project); project lain memakai V360_DEFAULT_TIERS. */
const V360_DEFAULT_TIERS = ['720p', '1080p', '4K', '8K'];
const V360_PROJECT_TIERS = ['jakarta' => ['720p', '1080p', '2K', '4K']];

/** Kualitas yang dibuat untuk folder video <project>/assets/360/videos/<id>. */
function v360TierLabels(string $videoDir): array
{
    $project = strtolower(basename(dirname(str_replace('\\', '/', rtrim($videoDir, '/\\')), 4)));
    return V360_PROJECT_TIERS[$project] ?? V360_DEFAULT_TIERS;
}

/** Deteksi apakah FFmpeg mendukung encoder NVENC tertentu. */
function v360HasNvenc(array $bin, string $encoder): bool
{
    static $cache = [];
    if (isset($cache[$encoder])) return $cache[$encoder];
    [$code] = voRun([
        $bin['ffmpeg'], '-hide_banner', '-loglevel', 'error',
        '-f', 'lavfi', '-i', 'color=c=black:s=256x256:d=0.1',
        '-c:v', $encoder, '-f', 'null', '-',
    ], null, 15);
    return $cache[$encoder] = ($code === 0);
}

/** Deteksi berkas video siap putar di folder video 360: mp4 > webm > hls > none. */
function v360DetectFormat(string $videoDir): array
{
    $qualFile = $videoDir . '/qualities.json';
    $mp4 = $videoDir . '/video.mp4';
    $mp4720 = $videoDir . '/video_720p.mp4';
    $webm = $videoDir . '/video.webm';
    $hls = $videoDir . '/master.m3u8';

    $hasQualities = is_file($qualFile) && filesize($qualFile) > 0;
    $hasMp4 = (is_file($mp4) && filesize($mp4) > 0) || (is_file($mp4720) && filesize($mp4720) > 0);
    $hasWebm = is_file($webm) && filesize($webm) > 0;
    $hasHls = is_file($hls) && filesize($hls) > 0;

    $labels = [];
    if ($hasQualities) {
        $qj = json_decode((string) @file_get_contents($qualFile), true);
        foreach ((array) ($qj['qualities'] ?? []) as $q) {
            if (is_array($q) && !empty($q['label']) && !empty($q['file']) && is_file($videoDir . '/' . $q['file'])) {
                $labels[] = (string) $q['label'];
            }
        }
    }

    $mode = 'none';
    $bytes = 0;
    if ($hasQualities && $labels !== []) {
        $mode = 'mp4-multi';
        $bytes = is_file($mp4) ? (int) filesize($mp4) : (is_file($mp4720) ? (int) filesize($mp4720) : 0);
    } elseif ($hasMp4) {
        $mode = 'mp4';
        $bytes = is_file($mp4) ? (int) filesize($mp4) : (int) filesize($mp4720);
    } elseif ($hasWebm) {
        $mode = 'webm';
        $bytes = (int) filesize($webm);
    } elseif ($hasHls) {
        $mode = 'hls';
        $bytes = (int) filesize($hls);
    }

    $source = v360FindSource($videoDir);

    return [
        'ready' => $mode !== 'none',
        'mode' => $mode,
        'labels' => $labels,
        'hasMp4' => $hasMp4,
        'hasWebm' => $hasWebm,
        'hasHls' => $hasHls,
        'bytes' => $bytes,
        'source' => $source,
        'hasSource' => $source !== '',
    ];
}

/**
 * Cari berkas video sumber di root folder video 360 (mengabaikan file hasil konversi
 * video*.mp4 dan file sementara *.tmp.*).
 */
function v360FindSource(string $videoDir): string
{
    if (!is_dir($videoDir)) return '';
    $generated = ['video.mp4', 'video_720p.mp4', 'video_1080p.mp4', 'video_2k.mp4', 'video_4k.mp4', 'video_8k.mp4', 'video.webm'];
    $candidates = [];
    $fallback = '';
    $rank = ['video_8k.mp4' => 4, 'video_4k.mp4' => 3, 'video_2k.mp4' => 2, 'video.mp4' => 1];   // tanpa berkas sumber: pakai hasil dengan resolusi tertinggi
    $best = 0;
    foreach (new DirectoryIterator($videoDir) as $entry) {
        if ($entry->isDot() || !$entry->isFile()) continue;
        $name = $entry->getFilename();
        $lower = strtolower($name);
        if (str_contains($lower, '.tmp.')) continue;
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, V360_SOURCE_EXTS, true)) continue;
        if (in_array($lower, $generated, true)) {
            if (($rank[$lower] ?? 0) > $best) { $best = $rank[$lower]; $fallback = $entry->getPathname(); }
            continue;
        }
        $candidates[] = ['path' => $entry->getPathname(), 'mtime' => $entry->getMTime(), 'size' => $entry->getSize()];
    }
    if ($candidates !== []) {
        usort($candidates, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime'] ?: $b['size'] <=> $a['size']);
        return $candidates[0]['path'];
    }
    return $fallback;
}

/** Baca metadata tersimpan (.meta.json) bila ada. */
function v360ReadMeta(string $videoDir): array
{
    $file = $videoDir . '/.meta.json';
    if (!is_file($file)) return [];
    $data = json_decode((string) @file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

/**
 * Konversi satu video 360 ke paket MP4 multi-kualitas: 720p (Auto default), 1080p, 4K, dan 8K.
 * $skipExisting = true melewati tier yang berkas MP4-nya sudah ada (berguna saat melengkapi tier).
 */
function v360ConvertToMp4(array $bin, string $videoDir, ?callable $report = null, string $sourceOverride = '', bool $skipExisting = false): array
{
    $report ??= static function (array $x): void {};
    $source = $sourceOverride !== '' ? $sourceOverride : v360FindSource($videoDir);
    if ($source === '' || !is_file($source)) {
        throw new RuntimeException('Video sumber tidak ditemukan di folder ini. Unggah video sumber (MP4/MOV/MKV/WebM) terlebih dahulu.');
    }

    $report(['pct' => 2, 'msg' => 'Membaca properti video sumber…']);
    $probe = voProbe($bin, $source);
    $srcW = max(2, (int) $probe['w']);
    $srcH = max(2, (int) $probe['h']);
    $srcFps = (float) $probe['fps'];
    $dur = (float) $probe['dur'];

    $useH264Nvenc = v360HasNvenc($bin, 'h264_nvenc');
    $useHevcNvenc = v360HasNvenc($bin, 'hevc_nvenc');

    $allTiers = [
        [
            'label' => '720p', 'file' => 'video_720p.mp4',
            'w' => 1440, 'h' => 720, 'codec' => 'h264', 'level' => '4.0',
            'cq' => '22', 'crf' => '20', 'maxrate' => '6000k', 'bufsize' => '12000k',
        ],
        [
            'label' => '1080p', 'file' => 'video.mp4',
            'w' => 2160, 'h' => 1080, 'codec' => 'h264', 'level' => '5.0',   // 2160x1080 melebihi batas ukuran bingkai level 4.2: NVENC menolaknya (Invalid Level)
            'cq' => '21', 'crf' => '20', 'maxrate' => '12000k', 'bufsize' => '24000k',
        ],
        [
            'label' => '2K', 'file' => 'video_2k.mp4',
            'w' => 2880, 'h' => 1440, 'codec' => 'h264', 'level' => '5.1',
            'cq' => '22', 'crf' => '21', 'maxrate' => '16000k', 'bufsize' => '32000k',
        ],
        [
            'label' => '4K', 'file' => 'video_4k.mp4',
            'w' => 3840, 'h' => 1920, 'codec' => 'h264', 'level' => '5.1',
            'cq' => '23', 'crf' => '22', 'maxrate' => '22000k', 'bufsize' => '44000k',
        ],
        [
            'label' => '8K', 'file' => 'video_8k.mp4',
            'w' => 7680, 'h' => 3840, 'codec' => 'hevc', 'level' => '6.1',
            'cq' => '26', 'crf' => '26', 'maxrate' => '40000k', 'bufsize' => '80000k',
        ],
    ];

    $tiers = [];
    $wanted = v360TierLabels($videoDir);
    foreach ($allTiers as $t) {
        if (!in_array($t['label'], $wanted, true)) continue;
        if ($srcW >= $t['w'] && $srcH >= $t['h']) $tiers[] = $t;
    }
    if ($tiers === []) {
        $tw = (int) (floor($srcW / 2) * 2);
        $th = (int) (floor($srcH / 2) * 2);
        $tiers[] = [
            'label' => $th . 'p', 'file' => 'video.mp4',
            'w' => $tw, 'h' => $th, 'codec' => 'h264', 'level' => '4.2',
            'cq' => '21', 'crf' => '20', 'maxrate' => '10000k', 'bufsize' => '20000k',
        ];
    }

    $progFile = $videoDir . '/.convert.progress.txt';
    $qualities = [];
    $tierCount = count($tiers);

    foreach ($tiers as $idx => $tier) {
        $outFile = $videoDir . '/' . $tier['file'];
        $basePct = 4 + (int) round(($idx / $tierCount) * 90);
        $spanPct = max(1, (int) round(90 / $tierCount));

        if ($skipExisting && is_file($outFile) && filesize($outFile) > 0) {
            $report(['pct' => $basePct + $spanPct, 'msg' => 'Melewati ' . $tier['label'] . ' (sudah ada)…']);
            $tp = voProbe($bin, $outFile);
            $sz = (int) filesize($outFile);
            $td = $tp['dur'] > 0 ? $tp['dur'] : $dur;
            $qualities[] = [
                'label' => $tier['label'],
                'height' => (int) $tp['h'],
                'width' => (int) $tp['w'],
                'file' => $tier['file'],
                'codec' => $tier['codec'],
                'size' => $sz,
                'bitrate' => $td > 0 ? (int) round(($sz * 8) / $td) : 0,
            ];
            continue;
        }

        $tmpFile = $videoDir . '/' . pathinfo($tier['file'], PATHINFO_FILENAME) . '.tmp.mp4';
        @unlink($tmpFile);
        @unlink($progFile);

        $vf = ($srcW === $tier['w'] && $srcH === $tier['h'])
            ? 'setsar=1:1'
            : ('scale=' . $tier['w'] . ':' . $tier['h'] . ':flags=lanczos,setsar=1:1,setdar=2:1');
        if ($srcFps > 30.1) $vf .= ',fps=30';

        $cmd = [
            $bin['ffmpeg'], '-hide_banner', '-nostats', '-loglevel', 'error',
            '-progress', $progFile, '-y', '-i', $source,
            '-map', '0:v:0', '-map', '0:a:0?',
            '-vf', $vf,
        ];

        if ($tier['codec'] === 'hevc') {
            if ($useHevcNvenc) {
                array_push($cmd,
                    '-c:v', 'hevc_nvenc', '-preset', 'p5', '-rc', 'vbr',
                    '-cq', $tier['cq'], '-b:v', '0',
                    '-maxrate', $tier['maxrate'], '-bufsize', $tier['bufsize'],
                    '-pix_fmt', 'yuv420p', '-tag:v', 'hvc1'
                );
            } else {
                array_push($cmd,
                    '-c:v', 'libx265', '-preset', 'fast',
                    '-crf', $tier['crf'],
                    '-maxrate', $tier['maxrate'], '-bufsize', $tier['bufsize'],
                    '-pix_fmt', 'yuv420p', '-tag:v', 'hvc1'
                );
            }
        } else {
            if ($useH264Nvenc) {
                array_push($cmd,
                    '-c:v', 'h264_nvenc', '-preset', 'p5', '-rc', 'vbr',
                    '-cq', $tier['cq'], '-b:v', '0',
                    '-profile:v', 'high', '-level:v', $tier['level'],
                    '-maxrate', $tier['maxrate'], '-bufsize', $tier['bufsize'],
                    '-pix_fmt', 'yuv420p'
                );
            } else {
                array_push($cmd,
                    '-c:v', 'libx264', '-preset', $tier['h'] >= 1920 ? 'fast' : 'medium',
                    '-profile:v', 'high', '-level:v', $tier['level'],
                    '-crf', $tier['crf'],
                    '-maxrate', $tier['maxrate'], '-bufsize', $tier['bufsize'],
                    '-pix_fmt', 'yuv420p'
                );
            }
        }

        array_push($cmd,
            '-color_range', 'tv',
            '-colorspace', 'bt709',
            '-color_primaries', 'bt709',
            '-color_trc', 'bt709',
            '-movflags', '+faststart'
        );
        if ($probe['audio']) {
            array_push($cmd, '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', '-ac', '2');
        } else {
            $cmd[] = '-an';
        }
        $cmd[] = $tmpFile;

        $report(['pct' => $basePct, 'msg' => 'Mengonversi ' . $tier['label'] . ' (' . $tier['w'] . '×' . $tier['h'] . ')…']);
        $tick = static function () use ($progFile, $dur, $report, $basePct, $spanPct, $tier): void {
            $txt = @file_get_contents($progFile);
            if ($txt !== false && $dur > 0 && preg_match_all('~out_time_ms=(\d+)~', $txt, $m) && $m[1]) {
                $sec = ((int) end($m[1])) / 1e6;
                $pct = max($basePct, min(95, (int) round($basePct + ($sec / $dur) * $spanPct)));
                $report(['pct' => $pct, 'msg' => 'Mengonversi ' . $tier['label'] . '… ' . $pct . '%']);
            }
        };
        [$code, , $err] = voRun($cmd, $tick, 4 * 3600);
        @unlink($progFile);
        if ($code !== 0 || !is_file($tmpFile) || filesize($tmpFile) === 0) {
            @unlink($tmpFile);
            throw new RuntimeException('FFmpeg gagal mengonversi ' . $tier['label'] . ': ' . trim(mb_substr($err, -400)));
        }
        if (is_file($outFile) && !@unlink($outFile)) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal menimpa ' . $tier['file'] . '.');
        }
        if (!rename($tmpFile, $outFile)) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal menyimpan ' . $tier['file'] . '.');
        }

        clearstatcache(true, $outFile);
        $tp = voProbe($bin, $outFile);
        $sz = (int) filesize($outFile);
        $td = $tp['dur'] > 0 ? $tp['dur'] : $dur;
        $qualities[] = [
            'label' => $tier['label'],
            'height' => (int) $tp['h'],
            'width' => (int) $tp['w'],
            'file' => $tier['file'],
            'codec' => $tier['codec'],
            'size' => $sz,
            'bitrate' => $td > 0 ? (int) round(($sz * 8) / $td) : 0,
        ];
    }

    // Urutkan dari resolusi tertinggi ke terendah untuk menu kualitas (8K, 4K, 1080p, 720p)
    usort($qualities, static fn(array $a, array $b): int => $b['height'] <=> $a['height']);

    $defaultAuto = '720p';
    $has720 = false;
    foreach ($qualities as $q) if ($q['label'] === '720p') { $has720 = true; break; }
    if (!$has720 && $qualities !== []) $defaultAuto = $qualities[count($qualities) - 1]['label'];

    $manifest = [
        'type' => 'mp4',
        'defaultAuto' => $defaultAuto,
        'qualities' => $qualities,
        'generated_at' => gmdate('c'),
    ];
    @file_put_contents($videoDir . '/qualities.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

    // Buat thumbnail thumb.webp otomatis bila belum ada
    $thumbCreated = false;
    $hasThumb = false;
    foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
        if (is_file($videoDir . '/thumb.' . $ext)) { $hasThumb = true; break; }
    }
    $thumbSource = is_file($videoDir . '/video.mp4') ? ($videoDir . '/video.mp4') : ($videoDir . '/' . $qualities[0]['file']);
    if (!$hasThumb && is_file($thumbSource)) {
        $report(['pct' => 97, 'msg' => 'Membuat thumbnail thumb.webp…']);
        $seekSec = $dur > 4 ? 2.0 : max(0.0, $dur * 0.25);
        $thumbTmp = $videoDir . '/thumb.tmp.webp';
        @unlink($thumbTmp);
        [$tc] = voRun([
            $bin['ffmpeg'], '-hide_banner', '-loglevel', 'error', '-y',
            '-ss', sprintf('%.2f', $seekSec), '-i', $thumbSource,
            '-frames:v', '1', '-vf', 'scale=960:-2:flags=lanczos',
            '-c:v', 'libwebp', '-quality', '82', $thumbTmp,
        ], null, 60);
        if ($tc === 0 && is_file($thumbTmp) && filesize($thumbTmp) > 0) {
            rename($thumbTmp, $videoDir . '/thumb.webp');
            $thumbCreated = true;
        } else {
            @unlink($thumbTmp);
        }
    }

    $labels = array_column($qualities, 'label');
    $primary = $qualities[0];
    $meta = [
        'format' => 'mp4-multi',
        'defaultAuto' => $defaultAuto,
        'qualities' => $labels,
        'width' => (int) $primary['width'],
        'height' => (int) $primary['height'],
        'fps' => round($srcFps, 2),
        'duration' => (int) round($dur),
        'size' => (int) $primary['size'],
        'source' => basename($source),
        'converted_at' => gmdate('c'),
    ];
    @file_put_contents($videoDir . '/.meta.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

    $report(['pct' => 100, 'msg' => 'Selesai: MP4 (' . implode(', ', $labels) . ').']);
    return array_merge($meta, ['tiers' => $qualities, 'thumb_created' => $thumbCreated]);
}

/* ---------------- Status pekerjaan latar belakang ---------------- */

function v360ConvertStatusFile(string $dataDir, string $videoDir): string
{
    $d = rtrim($dataDir, '/\\') . '/video360-convert';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d . '/' . md5(strtolower(str_replace('\\', '/', $videoDir))) . '.json';
}

function v360ConvertReadStatus(string $file): ?array
{
    if (!is_file($file)) return null;
    $j = json_decode((string) @file_get_contents($file), true);
    if (!is_array($j)) return null;
    if (($j['state'] ?? '') === 'running' && time() - (int) ($j['updated'] ?? 0) > 180) {
        $j['state'] = 'error';
        $j['error'] = 'Proses konversi berhenti tiba-tiba.';
    }
    return $j;
}

function v360ConvertQueue(string $dataDir, string $ffmpegDir, string $videoDir, string $videoId): array
{
    if (!is_dir($videoDir)) return ['queued' => false, 'reason' => 'Folder video 360 tidak ditemukan.'];
    if (v360FindSource($videoDir) === '') return ['queued' => false, 'reason' => 'Video sumber tidak ditemukan di folder ' . $videoId . '. Unggah video sumber terlebih dahulu.'];
    if (!voFfmpeg($ffmpegDir)) return ['queued' => false, 'reason' => 'FFmpeg tidak ditemukan di server. Pasang FFmpeg di C:\\ffmpeg\\bin atau PATH.'];

    $sf = v360ConvertStatusFile($dataDir, $videoDir);
    $cur = v360ConvertReadStatus($sf);
    if ($cur && ($cur['state'] ?? '') === 'running') {
        return ['queued' => false, 'reason' => 'Konversi untuk ' . $videoId . ' masih berjalan (' . (int) ($cur['pct'] ?? 0) . '%).'];
    }

    $win = PHP_OS_FAMILY === 'Windows';
    $php = rtrim(PHP_BINDIR, '/\\') . '/php' . ($win ? '.exe' : '');
    if (!is_file($php)) $php = $win ? 'php' : '/usr/bin/php';
    $worker = dirname(__DIR__) . '/tools/video360-convert-worker.php';
    $args = [$worker, $sf, $videoDir, $ffmpegDir === '' ? '-' : $ffmpegDir];

    $init = [
        'state' => 'running',
        'video_id' => $videoId,
        'pct' => 1,
        'message' => 'Menyiapkan konversi MP4 (' . implode(', ', v360TierLabels($videoDir)) . ')…',
        'started' => time(),
        'updated' => time(),
        'error' => '',
    ];
    file_put_contents($sf, json_encode($init, JSON_UNESCAPED_UNICODE), LOCK_EX);

    if ($win) {
        $q = static fn(string $a): string => '"' . str_replace('/', '\\', $a) . '"';
        $cmd = 'start "" /B ' . $q($php) . ' ' . implode(' ', array_map($q, $args)) . ' > NUL 2>&1';
        pclose(popen($cmd, 'r'));
    } else {
        exec('nohup ' . escapeshellarg($php) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' > /dev/null 2>&1 &');
    }
    return ['queued' => true, 'reason' => ''];
}
