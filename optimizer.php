<?php
declare(strict_types=1);
/*
 * optimizer.php — backend menu "Optimasi Loading": menjalankan mesin optimasi virtual tour (optimize-tour.js / optimize-video.js)
 * dari CMS, tanpa .bat. Mesin tetap Node.js; CMS memanggilnya lewat tools/optimizer-bridge.js sebagai pekerjaan latar belakang
 * (kemajuan ditulis ke berkas job, GUI memantau tiap detik). Semua operasi tulis khusus ADMIN karena mengubah index.html/skin.js tur.
 *
 * Mesin dicari berurutan: pengaturan CMS (optimizer.engine) → tools/optimizer/ (salinan di CMS) → akar project aktif → <htdocs>/semarang.
 * Pengaturan mesin (jalur Node, folder FFmpeg, folder mesin) bersifat per-mesin: disimpan di cms-settings.json.
 *
 * ops: state | start | job | cancel | settings | install_engine
 */
define('SMART_HUB_INCLUDE_ONLY', true);
require_once __DIR__ . '/smart-hub.php';   // memuat gerbang login, project aktif, dan shTours()
require_once __DIR__ . '/includes/video-optimizer.php';

const OPT_ACTIONS = ['check', 'optimize', 'restore', 'video'];

function optSettings(): array
{
    $f = PROJECT_SETTINGS_FILE;
    $s = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
    return array_merge(['node' => '', 'ffmpeg_dir' => '', 'engine' => ''], (array) ($s['optimizer'] ?? []));
}

function optSaveSettings(array $in): array
{
    $f = PROJECT_SETTINGS_FILE;
    $all = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
    $norm = static fn(string $p): string => rtrim(str_replace('\\', '/', trim($p)), '/');
    $node = trim((string) ($in['node'] ?? ''));
    if ($node !== '' && (!is_file($node) || !preg_match('~(^|[\\\\/])node(\.exe)?$~i', $node))) throw new RuntimeException('Jalur Node.js tidak valid (harus menunjuk ke berkas node/node.exe).');
    $ff = $norm((string) ($in['ffmpeg_dir'] ?? ''));
    if ($ff !== '' && !is_file($ff . '/ffmpeg.exe') && !is_file($ff . '/ffmpeg')) throw new RuntimeException('Folder FFmpeg tidak berisi ffmpeg(.exe).');
    $eng = $norm((string) ($in['engine'] ?? ''));
    if ($eng !== '' && !is_file($eng . '/optimize-tour.js')) throw new RuntimeException('Folder mesin tidak berisi optimize-tour.js.');
    $all['optimizer'] = ['node' => $node, 'ffmpeg_dir' => $ff, 'engine' => $eng];
    if (file_put_contents($f, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX) === false) throw new RuntimeException('cms-settings.json tidak dapat ditulis.');
    return optSettings();
}

function optNode(array $set): array
{
    $cands = [];
    if ($set['node'] !== '') $cands[] = $set['node'];
    $cands[] = 'node';
    foreach (['C:/Program Files/nodejs/node.exe', 'C:/Program Files (x86)/nodejs/node.exe', '/usr/bin/node', '/usr/local/bin/node'] as $p) $cands[] = $p;
    foreach ($cands as $c) {
        if ($c !== 'node' && !is_file($c)) continue;
        $proc = @proc_open([$c, '-v'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) continue;
        $v = trim((string) stream_get_contents($pipes[1])); fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($proc) === 0 && preg_match('/^v(\d+)\./', $v, $m) && (int) $m[1] >= 14) return ['path' => $c, 'version' => $v];
    }
    return ['path' => '', 'version' => ''];
}

function optEngine(array $set, string $projectRoot): array
{
    $cands = [];
    if ($set['engine'] !== '') $cands[] = ['dir' => $set['engine'], 'source' => 'pengaturan'];
    $cands[] = ['dir' => str_replace('\\', '/', __DIR__) . '/tools/optimizer', 'source' => 'salinan di CMS'];
    $cands[] = ['dir' => $projectRoot, 'source' => 'akar project'];
    $cands[] = ['dir' => rtrim(cmsBaseDirectory(), '/') . '/semarang', 'source' => 'folder semarang'];
    foreach ($cands as $c) if (is_file($c['dir'] . '/optimize-tour.js')) return ['dir' => rtrim(str_replace('\\', '/', $c['dir']), '/'), 'source' => $c['source'], 'video' => is_file($c['dir'] . '/optimize-video.js')];
    return ['dir' => '', 'source' => '', 'video' => false];
}

function optJobsDir(): string
{
    $d = cmsDataDir() . '/optimizer-jobs';
    if (!is_dir($d) && !mkdir($d, 0770, true) && !is_dir($d)) throw new RuntimeException('Folder pekerjaan tidak dapat dibuat: ' . $d);
    foreach (glob($d . '/*.json') ?: [] as $old) if (@filemtime($old) < time() - 3 * 86400) @unlink($old);
    return $d;
}

function optBridge(): string { return str_replace('\\', '/', __DIR__) . '/tools/optimizer-bridge.js'; }

function optReadJob(string $id): ?array
{
    if (!preg_match('/^[a-f0-9]{16}$/', $id)) throw new RuntimeException('ID pekerjaan tidak valid.');
    $f = optJobsDir() . '/' . $id . '.job.json';
    if (!is_file($f)) return null;
    for ($i = 0; $i < 3; $i++) { $j = json_decode((string) file_get_contents($f), true); if (is_array($j)) break; usleep(80000); }
    if (!is_array($j ?? null)) return ['state' => 'running', 'lines' => [], 'results' => [], 'total' => 0, 'done' => 0];
    if ($j['state'] === 'running' && (time() - (int) ($j['updated'] / 1000)) > 45) { $j['state'] = 'error'; $j['error'] = 'Proses berhenti tiba-tiba (tidak ada denyut > 45 detik).'; }
    return $j;
}

function optRunningJob(string $base): ?string
{
    foreach (glob(optJobsDir() . '/*.req.json') ?: [] as $rf) {
        $r = json_decode((string) file_get_contents($rf), true); if (!is_array($r) || ($r['base'] ?? '') !== $base) continue;
        $id = basename($rf, '.req.json'); $j = optReadJob($id);
        if ($j && $j['state'] === 'running') return $id;
    }
    return null;
}

/** Jalankan bridge sinkron (untuk daftar tur): kembalikan JSON hasilnya. */
function optBridgeSync(string $node, array $req): array
{
    $rf = optJobsDir() . '/' . bin2hex(random_bytes(8)) . '.list.json';
    file_put_contents($rf, json_encode($req, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    try {
        $proc = proc_open([$node, optBridge(), 'list', $rf], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Node.js tidak dapat dijalankan.');
        stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
        $out = ''; $err = ''; $t0 = time();
        while (true) {
            $out .= (string) stream_get_contents($pipes[1]); $err .= (string) stream_get_contents($pipes[2]);
            $st = proc_get_status($proc); if (!$st['running']) { $out .= (string) stream_get_contents($pipes[1]); break; }
            if (time() - $t0 > 120) { proc_terminate($proc); throw new RuntimeException('Pembacaan daftar tur melebihi 120 detik.'); }
            usleep(60000);
        }
        fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
    } finally { @unlink($rf); }
    $j = json_decode($out, true);
    if (!is_array($j)) throw new RuntimeException('Jawaban mesin tidak terbaca. ' . trim(mb_substr($err ?: $out, 0, 300)));
    return $j;
}

function optSpawn(string $node, string $reqFile, string $jobFile, string $logFile): void
{
    $args = ['job', $reqFile, $jobFile];
    if (PHP_OS_FAMILY === 'Windows') {
        $cmd = 'start "" /B "' . str_replace('/', '\\', $node) . '" "' . str_replace('/', '\\', optBridge()) . '" ' . implode(' ', array_map(static fn($a) => '"' . str_replace('/', '\\', $a) . '"', $args)) . ' > "' . str_replace('/', '\\', $logFile) . '" 2>&1';
        pclose(popen($cmd, 'r'));
    } else {
        $cmd = 'nohup ' . escapeshellarg($node) . ' ' . escapeshellarg(optBridge()) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' > ' . escapeshellarg($logFile) . ' 2>&1 &';
        exec($cmd);
    }
}

/* ==================== FAST-LOAD & INSTANT-PANO (NATIF PHP) ==================== */

function fastInspectShared(string $root): array
{
    $items = [];
    $items[] = ['key' => 'sw', 'label' => 'Service Worker (sw.js)', 'ok' => is_file($root . '/sw.js'), 'applicable' => true];

    $mlDir = $root . '/assets/main-loader';
    $mlFile = $mlDir . '/main-loader.js';
    $items[] = ['key' => 'prefetch', 'label' => 'Tile Prefetcher (pano-prefetch.js)', 'ok' => is_file($mlDir . '/pano-prefetch.js'), 'applicable' => is_dir($mlDir)];
    if (is_file($mlFile)) {
        $ml = (string) @file_get_contents($mlFile);
        $items[] = ['key' => 'main_loader', 'label' => 'main-loader.js (cache + prefetch)', 'ok' => str_contains($ml, 'pano-prefetch.js') && !str_contains($ml, 'String(Date.now())'), 'applicable' => true];
    }
    $tsHtml = $root . '/assets/template-skin/template-skin.html';
    if (is_file($tsHtml)) {
        $items[] = ['key' => 'template_skin', 'label' => 'Video intro preload="metadata"', 'ok' => str_contains((string) @file_get_contents($tsHtml), 'preload="metadata"'), 'applicable' => true];
    }
    $smartCss = $root . '/smart-kit/smart.css';
    if (is_file($smartCss)) {
        $items[] = ['key' => 'fps144', 'label' => 'Smart-Kit 144Hz Pan (no blur lag)', 'ok' => str_contains((string) @file_get_contents($smartCss), 'body.smt-panning'), 'applicable' => true];
    }
    $oiJs = $root . '/assets/main-loader/oi-config.js';
    if (is_file($oiJs)) {
        $items[] = ['key' => 'oi_fast', 'label' => 'Popup Objek Info Cepat', 'ok' => str_contains((string) @file_get_contents($oiJs), 'prefetchOi'), 'applicable' => true];
    }
    $guideJs = $root . '/govirtual-ai/frontend/guide.js';
    if (is_file($guideJs)) {
        $items[] = ['key' => 'guide', 'label' => 'guide.js (tanpa 404 catalog)', 'ok' => str_contains((string) @file_get_contents($guideJs), 'if (!_cfg.catalogPath)'), 'applicable' => true];
    }
    $fontCss = $root . '/smart-kit/fonts/jakarta.css';
    if (is_file($fontCss)) {
        $items[] = ['key' => 'woff2', 'label' => 'Font Smart-Kit WOFF2', 'ok' => is_file($root . '/smart-kit/fonts/plus-jakarta-sans-400-800.woff2') && str_contains((string) @file_get_contents($fontCss), 'plus-jakarta-sans-400-800.woff2'), 'applicable' => true];
    }
    return $items;
}

function fastApplyShared(string $root): array
{
    $tplDir = str_replace('\\', '/', __DIR__) . '/tools/fastload';
    $notes = [];
    if (is_file($tplDir . '/sw.js') && @copy($tplDir . '/sw.js', $root . '/sw.js')) {
        $notes[] = 'sw.js terpasang';
    }
    $mlDir = $root . '/assets/main-loader';
    if (is_dir($mlDir) && is_file($tplDir . '/pano-prefetch.js') && @copy($tplDir . '/pano-prefetch.js', $mlDir . '/pano-prefetch.js')) {
        $notes[] = 'pano-prefetch.js terpasang';
    }
    $mlFile = $mlDir . '/main-loader.js';
    if (is_file($mlFile)) {
        $ml = (string) file_get_contents($mlFile);
        $orig = $ml;
        $ml = str_replace('String(Date.now())', "'20261210'", $ml);
        if (!str_contains($ml, 'pano-prefetch.js')) {
            $ml = preg_replace("/('oi-config\.js')/", "$1,\n    'pano-prefetch.js?v=20261210-3'", $ml, 1) ?? $ml;
        } else {
            $ml = preg_replace("/pano-prefetch\.js(\?v=[^'\"]*)?/", 'pano-prefetch.js?v=20261210-3', $ml) ?? $ml;
        }
        if ($ml !== $orig) { file_put_contents($mlFile, $ml, LOCK_EX); $notes[] = 'main-loader.js diperbarui'; }
    }
    $tsHtml = $root . '/assets/template-skin/template-skin.html';
    if (is_file($tsHtml)) {
        $h = (string) file_get_contents($tsHtml);
        $orig = $h;
        $h = str_replace(['preload="auto"', 'preload="none"'], 'preload="metadata"', $h);
        if ($h !== $orig) { file_put_contents($tsHtml, $h, LOCK_EX); $notes[] = 'template-skin.html preload="metadata"'; }
    }
    $guideJs = $root . '/govirtual-ai/frontend/guide.js';
    if (is_file($guideJs)) {
        $g = (string) file_get_contents($guideJs);
        if (!str_contains($g, 'if (!_cfg.catalogPath)') && str_contains($g, "data/semarang-destinations.json")) {
            $g2 = str_replace(
                "return fetch(basePath + 'data/semarang-destinations.json')",
                "if (!_cfg.catalogPath) return Promise.resolve(null);\n    return fetch(basePath + _cfg.catalogPath)",
                $g
            );
            if ($g2 !== $g) { file_put_contents($guideJs, $g2, LOCK_EX); $notes[] = 'guide.js 404 diperbaiki'; }
        }
    }
    $fontCss = $root . '/smart-kit/fonts/jakarta.css';
    $srcWoff = str_replace('\\', '/', __DIR__) . '/tools/dsd/fonts/plus-jakarta-sans-400-800.woff2';
    if (is_file($fontCss) && is_file($srcWoff)) {
        @copy($srcWoff, $root . '/smart-kit/fonts/plus-jakarta-sans-400-800.woff2');
        $css = "@font-face { font-family: 'Plus Jakarta Sans'; font-style: normal; font-weight: 400 800; font-display: swap; src: url('plus-jakarta-sans-400-800.woff2') format('woff2'); }\n"
             . "@font-face { font-family: 'Plus Jakarta Sans'; font-style: italic; font-weight: 500; font-display: swap; src: url('pjs-500i.ttf') format('truetype'); }\n"
             . "@font-face { font-family: 'Plus Jakarta Sans'; font-style: italic; font-weight: 600; font-display: swap; src: url('pjs-600i.ttf') format('truetype'); }\n";
        file_put_contents($fontCss, $css, LOCK_EX);
        $notes[] = 'font WOFF2 terpasang';
    }
    return $notes;
}

function fastInspectTour(string $dir): array
{
    $html = is_file($dir . '/index.html') ? (string) @file_get_contents($dir . '/index.html') : '';
    $xml = is_file($dir . '/pano.xml') ? (string) @file_get_contents($dir . '/pano.xml') : '';
    $preload = (bool) preg_match('/rel="preload"[^>]*href="pano\.xml\?ts=/i', $html);
    $noLoadWait = !preg_match('/window\.addEventListener\(\s*["\']load["\']\s*,\s*function\s*\(\s*\)\s*\{\s*pano\.readConfigUrlAsync/s', $html);
    $noDateNow = !preg_match('/pano\.xml\?ts=["\']\s*\+\s*Date\.now\(\)/', $html);
    $instantXml = $noLoadWait && $noDateNow && (bool) preg_match('/pano\.readConfigUrlAsync\(/', $html);
    $smoothTransition = $xml === '' || (
        str_contains($xml, 'delay="previewtrack"')
        && !preg_match('/<level\b(?=[^>]*\bpreload="1")(?=[^>]*\bwidth="(?:8\d\d|9\d\d|10\d\d)")[^>]*>/i', $xml)
        && !preg_match('/levelbias="0\.400"/', $xml)
    );

    $loaderOk = true;
    if (str_contains($html, 'main-loader/main-loader.js') && !preg_match('/main-loader\/main-loader\.js\?v=/', $html)) $loaderOk = false;
    if (str_contains($html, 'template-skin-loader.js') && preg_match('/template-skin-loader\.js\?v=([0-9]+)/', $html, $m) && (int) $m[1] < 10) $loaderOk = false;

    $playerPath = $dir . '/pano2vr_player.js';
    $playerOk = !is_file($playerPath) || str_contains((string) @file_get_contents($playerPath), '__p2vrVram2');

    $score = ($preload ? 1 : 0) + ($instantXml ? 1 : 0) + ($smoothTransition ? 1 : 0) + ($loaderOk ? 1 : 0) + ($playerOk ? 1 : 0);
    $status = $score === 5 ? 'sudah' : ($preload || ($noLoadWait && $noDateNow) || $playerOk ? 'sebagian' : 'belum');

    $vidBytes = 0;
    foreach (['/video/desktop.mp4', '/media/desktop.mp4'] as $vp) {
        if (is_file($dir . $vp)) { $vidBytes = (int) @filesize($dir . $vp); break; }
    }
    return [
        'name' => basename($dir),
        'status' => $status,
        'checks' => ['preload' => $preload, 'instantXml' => $instantXml, 'fastBlend' => $smoothTransition, 'loaderOk' => $loaderOk, 'player' => $playerOk],
        'videoMb' => $vidBytes > 0 ? round($vidBytes / 1048576, 1) : 0,
    ];
}

function fastApplyTour(string $dir, string $root): array
{
    $htmlPath = $dir . '/index.html';
    $xmlPath = $dir . '/pano.xml';
    if (!is_file($htmlPath) || !is_file($xmlPath)) {
        return ['name' => basename($dir), 'status' => 'GAGAL', 'notes' => ['index.html atau pano.xml tidak ditemukan']];
    }
    $notes = [];
    $html = (string) file_get_contents($htmlPath);
    $origHtml = $html;

    $ts = '20261210';
    if (preg_match('/setQueryParameter\(["\']ts=([0-9a-zA-Z_]+)["\']\)/', $html, $m) || preg_match('/pano2vr_player\.js\?ts=([0-9a-zA-Z_]+)/', $html, $m)) {
        $ts = $m[1];
    }
    $optTs = $ts . '-opt2';
    $html = preg_replace('/pano2vr_player\.js(\?ts=[^"\']*)?/', 'pano2vr_player.js?ts=' . $optTs, $html, 1) ?? $html;
    if (!preg_match('/rel="preload"[^>]*href="pano\.xml/i', $html)) {
        $tag = "\t\t<link rel=\"preload\" as=\"fetch\" href=\"pano.xml?ts={$optTs}\" crossorigin=\"anonymous\">";
        $html = preg_replace('/<\/head>/i', $tag . "\n\t</head>", $html, 1) ?? $html;
        $notes[] = 'preload pano.xml';
    } else {
        $html = preg_replace('/(rel="preload"[^>]*href="pano\.xml\?ts=)[^"]+(")/i', '${1}' . $optTs . '${2}', $html, 1) ?? $html;
    }
    $html = preg_replace('/template-skin-loader\.js(\?v=[^"\']*)?/', 'template-skin-loader.js?v=11', $html) ?? $html;
    $html = preg_replace('/main-loader\/main-loader\.js(\?v=[^"\']*)?/', 'main-loader/main-loader.js?v=20261210-2', $html) ?? $html;

    $loadRe = '/window\.addEventListener\(\s*["\']load["\']\s*,\s*function\s*\(\s*\)\s*\{\s*pano\.readConfigUrlAsync\(\s*["\']pano\.xml(?:\?ts=["\']\s*\+\s*Date\.now\(\)|[^"\']*["\'])\s*\)\s*;?\s*\}\s*\)\s*;?/s';
    if (preg_match($loadRe, $html)) {
        $html = preg_replace($loadRe, 'pano.readConfigUrlAsync("pano.xml?ts=' . $optTs . '");', $html) ?? $html;
        $notes[] = 'instant pano.xml (tanpa window.load)';
    } elseif (preg_match($callRe = '/pano\.readConfigUrlAsync\(\s*["\']pano\.xml(?:\?ts=["\']\s*\+\s*Date\.now\(\)|[^"\']*["\'])\s*(?:\)+(?=\s*;)|\))/', $html)) {
        // Telan seluruh argumen termasuk `+ Date.now()` (kurung Date.now() dulu membuat `[^)]*\)` berhenti terlalu cepat
        // dan menyisakan `"));` = SyntaxError, tur macet di "Loading..."), sekaligus rapikan kurung tutup berlebih sisa run lama.
        $html = preg_replace($callRe, 'pano.readConfigUrlAsync("pano.xml?ts=' . $optTs . '")', $html) ?? $html;
        $notes[] = 'cache-bust -opt2 pano.xml';
    } elseif (false && preg_match('/pano\.readConfigUrlAsync\(\s*["\']pano\.xml\?ts=["\']\s*\+\s*Date\.now\(\)\s*\)/', $html)) {
        $html = preg_replace('/pano\.readConfigUrlAsync\(\s*["\']pano\.xml\?ts=["\']\s*\+\s*Date\.now\(\)\s*\)/', 'pano.readConfigUrlAsync("pano.xml?ts=' . $ts . '")', $html) ?? $html;
        $notes[] = 'cacheable pano.xml';
    }
    // Bila tur tidak memakai main-loader.js, tetap pasang pano-prefetch.js bila tersedia di project
    if (!str_contains($html, 'main-loader/main-loader.js') && !str_contains($html, 'pano-prefetch.js') && is_file($root . '/assets/main-loader/pano-prefetch.js')) {
        $html = preg_replace('/<\/body>/i', "\t\t<script defer src=\"../assets/main-loader/pano-prefetch.js?v=20261210\"></script>\n\t</body>", $html, 1) ?? $html;
        $notes[] = 'pasang pano-prefetch.js';
    }
    if ($html !== $origHtml) file_put_contents($htmlPath, $html, LOCK_EX);

    $xml = (string) file_get_contents($xmlPath);
    $origXml = $xml;
    // Tahan panorama lama sampai base cube WebGL (l_0) siap, lalu crossdissolve cepat 0.25s; jaga l_1 preload="0" & levelbias 0.200 agar 144Hz bebas hitch
    $xml = preg_replace('/delay="none"/', 'delay="previewtrack"', $xml) ?? $xml;
    $xml = preg_replace('/blendtime="0\.(?:2|35|40*2?)"/', 'blendtime="0.25"', $xml) ?? $xml;
    $xml = preg_replace('/levelbias="0\.400"/', 'levelbias="0.200"', $xml) ?? $xml;
    $xml = preg_replace('/levelbiashidpi="1\.000"/', 'levelbiashidpi="0.700"', $xml) ?? $xml;
    $xml = preg_replace_callback('/<level\b[^>]*\bwidth="(?:8\d\d|9\d\d|10\d\d)"[^>]*>/i', static function (array $m): string {
        return str_replace(['preload="1"', 'predecode="1"'], ['preload="0"', 'predecode="0"'], $m[0]);
    }, $xml) ?? $xml;
    if ($xml !== $origXml) {
        file_put_contents($xmlPath, $xml, LOCK_EX);
        $notes[] = 'smooth 144Hz (delay=previewtrack, 0.25s, levelbias=0.200)';
    }
    // Isi otomatis thumbnail hotspot (images/ht_node_thumb_1_*.webp) yang hilang agar 0x 404 pada lokasi baru
    $imgDir = $dir . '/images';
    if (!is_dir($imgDir)) @mkdir($imgDir, 0775, true);
    $filledThumbs = 0;
    if (preg_match_all('/<panorama\b[^>]*\bid="([^"]+)"[^>]*>([\s\S]*?)<\/panorama>/', $xml, $pms, PREG_SET_ORDER)) {
        $slug = basename($dir);
        foreach ($pms as $pm) {
            $nodeId = $pm[1];
            if (!preg_match_all('/<hotspot\b([^>]*)>/', $pm[2], $hms)) continue;
            foreach ($hms[1] as $attrs) {
                if (!preg_match('/\bid="([^"]+)"/', $attrs, $im) || !preg_match('/\burl="\{([^}]+)\}"/', $attrs, $um)) continue;
                $outThumb = $imgDir . '/ht_node_thumb_1_' . $nodeId . '_' . $im[1] . '.webp';
                if (is_file($outThumb)) continue;
                $targetNode = $um[1];
                foreach ([
                    $root . '/smart-kit/packs/' . basename($root) . '/' . $slug . '/img/scenes/' . $targetNode . '.webp',
                    $dir . '/tiles/' . $targetNode . '/cf_0/l_0/c_0/tile_0.webp',
                    $dir . '/tiles/' . $nodeId . '/cf_0/l_0/c_0/tile_0.webp',
                ] as $cand) {
                    if (is_file($cand) && @copy($cand, $outThumb)) { $filledThumbs++; break; }
                }
            }
        }
    }
    if ($filledThumbs > 0) $notes[] = "+{$filledThumbs} thumb hotspot (anti-404)";

    // Patch pano2vr_player.js (VRAM LRU pool 420/180 + 144Hz 1:1 drag + zero-reflow pi() + pan-aware Ks())
    $playerPath = $dir . '/pano2vr_player.js';
    if (is_file($playerPath)) {
        $ps = (string) file_get_contents($playerPath);
        if (!str_contains($ps, '__p2vrVram2') && str_contains($ps, 'this.Dn=5;this.pe=0;this.Gr=50;')) {
            $origPs = $ps;
            $ps = str_replace('this.Dn=5;this.pe=0;this.Gr=50;', 'this.Dn=8;this.pe=0;this.Gr=180;', $ps);
            $ps = str_replace(
                'ck(a,b,e){let f=this.D,h=this.o;f.Xt++;a.M=new Image;a.Wm++;a.Ve=1<<a.Wm;a.M.onload=this.Sv(a);a.M.onerror=this.Hr(a);a.M.onabort=this.Hr(a);a.M.crossOrigin=h.crossOrigin;a.M.setAttribute("src",e);b.cache&&h.md.push(a.M);f.Xi++}',
                'ck(a,b,e){let f=this.D,h=this.o,g=h.O;a._u=e;if(g&&g.__p2vrVram2){let c=g.__p2vrVram2.get(e);if(c){g.__p2vrVram2.delete(e);g.__p2vrVram2.set(e,c);a.Eb=c;a.loaded=!0;a.Wm=0;a.Ve=0;h.Ma=!0;h.Eh=!0;h.update(2);return}}f.Xt++;a.M=new Image;a.Wm++;a.Ve=1<<a.Wm;a.M.onload=this.Sv(a);a.M.onerror=this.Hr(a);a.M.onabort=this.Hr(a);a.M.crossOrigin=h.crossOrigin;a.M.setAttribute("src",e);b.cache&&h.md.push(a.M);f.Xi++}',
                $ps
            );
            $jsNew = 'Js(a){function b(){if(!f)return;let m=f.__p2vrVram2||(f.__p2vrVram2=new Map),lim=window.innerWidth<800?180:420;if(a._u&&m.has(a._u)){a.Eb=m.get(a._u);m.delete(a._u);m.set(a._u,a.Eb);return}a.Eb=f.createTexture();e.o.de++;f.pixelStorei(f.UNPACK_FLIP_Y_WEBGL,1);f.bindTexture(f.TEXTURE_2D,a.Eb);try{f.texImage2D(f.TEXTURE_2D,0,f.RGBA,f.RGBA,f.UNSIGNED_BYTE,a.M)}catch(h){f.texImage2D(f.TEXTURE_2D,0,f.RGBA,1,1,0,f.RGBA,f.UNSIGNED_BYTE,new Uint8Array([128,128,128,250]))}if(a._u){m.set(a._u,a.Eb);while(m.size>lim){let k=m.keys().next().value,t=m.get(k);m.delete(k);try{f.deleteTexture(t);e.o.de--}catch(h){}}}a.M=null}let e=this;e.o.Ma=!0;e.o.Eh=!0;a.loaded=!0;a.Wm=0;a.Ve=0;let f=e.o.O;this.Eo();null!=a.M&&a.M.complete&&("decode"in a.M?a.M.decode().then(()=>{a.M&&b();e.o.update(2)}):b());e.o.update(2)}';
            $ps = preg_replace(
                '/Js\(a\)\{function b\(\)\{a\.Eb=f\.createTexture\(\);e\.o\.de\+\+;f\.pixelStorei\(f\.UNPACK_FLIP_Y_WEBGL,1\);f\.bindTexture\(f\.TEXTURE_2D,a\.Eb\);try\{f\.texImage2D\(f\.TEXTURE_2D,0,f\.RGBA,f\.RGBA,f\.UNSIGNED_BYTE,a\.M\)\}catch\(h\)\{f\.texImage2D\(f\.TEXTURE_2D,0,f\.RGBA,1,1,0,f\.RGBA,f\.UNSIGNED_BYTE,new Uint8Array\(\[128,128,128,250\]\)\)\}\}let e=\r?\nthis;e\.o\.Ma=!0;e\.o\.Eh=!0;a\.loaded=!0;a\.Wm=0;a\.Ve=0;let f=e\.o\.O;this\.Eo\(\);null!=a\.M&&a\.M\.complete&&\("decode"in a\.M\?a\.M\.decode\(\)\.then\(\(\)=>\{a\.M&&\(a\.vb=document\.createElement\("canvas"\),a\.vb\.width=a\.M\.width,a\.vb\.height=a\.M\.height,a\.Yd=a\.vb\.getContext\("2d"\),a\.Yd&&a\.Yd\.drawImage\(a\.M,0,0\),b\(\),a\.Yd&&\(delete a\.Yd,a\.Yd=null\)\)\}\):b\(\)\);e\.o\.update\(2\)\}/',
                str_replace(['\\', '$'], ['\\\\', '\\$'], $jsNew),
                $ps,
                1
            ) ?? $ps;
            $ps = str_replace(
                'Ks(){let a=2;for(;0<this.Jl.length&&0<a;){let b=this.Jl.shift();this.Js(b);a--}}',
                'Ks(){let a=document.body&&document.body.classList.contains("smt-panning")?1:3;for(;0<this.Jl.length&&0<a;){let b=this.Jl.shift();this.Js(b);a--}}',
                $ps
            );
            $ps = str_replace(
                'e.Eb&&(f.deleteTexture(e.Eb),a.de--,e.Eb=0)',
                'e.Eb&&(!(f.__p2vrVram2&&e._u&&f.__p2vrVram2.has(e._u))&&(f.deleteTexture(e.Eb),a.de--),e.Eb=0)',
                $ps
            );
            $ps = str_replace(
                'this.H.width!=this.ia.offsetWidth||this.H.height!=this.ia.offsetHeight)&&(this.H.width=this.ia.offsetWidth,this.H.height=this.ia.offsetHeight)',
                '0===this.Tl%20&&(this.H.width!=this.ia.offsetWidth||this.H.height!=this.ia.offsetHeight))&&(this.H.width=this.ia.offsetWidth,this.H.height=this.ia.offsetHeight)',
                $ps
            );
            $quNew = 'Qu(){var a=this.D;let b=this.qa,n=performance.now(),dt=this._qT?Math.min(33,Math.max(1,n-this._qT))/16.6667:1;this._qT=n;let kd=1-Math.pow(.32,dt),kz=1-Math.pow(.58,dt);this.U.Sj()&&(this.K.pc?(b.ma.x=kd*(this.oa.na.x-b.na.x),b.ma.y=kd*(this.oa.na.y-b.na.y),b.na.x+=b.ma.x,b.na.y+=b.ma.y):(b.ma.x=.1*-this.oa.ma.x*this.K.sensitivity/8*dt,b.ma.y=.1*-this.oa.ma.y*this.K.sensitivity/8*dt),this.Zr(b.ma.x,b.ma.y),this.update());b.fov.active&&(this.K.re&&b.fov.center.enabled?this.no(kz*(b.fov.nc-a.fov.m),b.fov.center):this.vh(kz*(b.fov.nc-a.fov.m)),.001>Math.abs(b.fov.nc-a.fov.m)/a.fov.m&&(b.fov.active=!1),this.update());!b.enabled||0==b.ma.x&&0==b.ma.y||this.U.Sj()||(a=Math.pow(.93*(1-b.cn),dt),b.ma.x*=a,b.ma.y*=a,this.I.Nj=!0,.003>b.ma.x*b.ma.x+b.ma.y*b.ma.y?(b.ma.x=0,b.ma.y=0):(this.Zr(b.ma.x,b.ma.y),this.update()))}';
            $ps = preg_replace(
                '/Qu\(\)\{var a=this\.D;let b=this\.qa;this\.U\.Sj\(\)&&\(this\.K\.pc\?\(b\.ma\.x=\.4\*\(this\.oa\.na\.x-b\.na\.x\),b\.ma\.y=\.4\*\(this\.oa\.na\.y-b\.na\.y\),b\.na\.x\+=b\.ma\.x,b\.na\.y\+=b\.ma\.y\):\(b\.ma\.x=\.1\*-this\.oa\.ma\.x\*this\.K\.sensitivity\/8,b\.ma\.y=\r?\n\.1\*-this\.oa\.ma\.y\*this\.K\.sensitivity\/8\),this\.Zr\(b\.ma\.x,b\.ma\.y\),this\.update\(\)\);b\.fov\.active&&\(this\.K\.re&&b\.fov\.center\.enabled\?this\.no\(\.4\*\(b\.fov\.nc-a\.fov\.m\),b\.fov\.center\):this\.vh\(\.4\*\(b\.fov\.nc-a\.fov\.m\)\),\.001>Math\.abs\(b\.fov\.nc-a\.fov\.m\)\/a\.fov\.m&&\(b\.fov\.active=!1\),this\.update\(\)\);!b\.enabled\|\|0==b\.ma\.x&&0==b\.ma\.y\|\|this\.U\.Sj\(\)\|\|\(a=\.9\*\(1-b\.cn\),b\.ma\.x\*=a,b\.ma\.y\*=a,this\.I\.Nj=!0,\.01>b\.ma\.x\*b\.ma\.x\+b\.ma\.y\*b\.ma\.y\?\(b\.ma\.x=0,b\.ma\.y=0\):\(this\.Zr\(b\.ma\.x,b\.ma\.y\),this\.update\(\)\)\)\}/',
                str_replace(['\\', '$'], ['\\\\', '\\$'], $quNew),
                $ps,
                1
            ) ?? $ps;
            if ($ps !== $origPs && str_contains($ps, '__p2vrVram2')) {
                file_put_contents($playerPath, $ps, LOCK_EX);
                $notes[] = 'pano2vr_player.js (VRAM pool + 144Hz 1:1)';
            }
        }
    }
    return ['name' => basename($dir), 'status' => $notes ? 'OK' : 'SUDAH', 'notes' => $notes ?: ['Sudah teroptimasi']];
}

function fastCompressVideo(string $dir, array $bin, string $projectRoot = ''): array
{
    $mp4 = $dir . '/video/desktop.mp4';
    $rootNorm = $projectRoot !== '' ? rtrim(str_replace('\\', '/', $projectRoot), '/') : dirname($dir);
    $backupRoot = dirname($rootNorm) . '/_' . basename($rootNorm) . '-video-originals';
    $origDir = $backupRoot . '/' . basename($dir);
    $origPath = $origDir . '/desktop.mp4';
    // Dukung migrasi backup lama dari video/_original bila ada
    $legacyOrig = $dir . '/video/_original/desktop.mp4';
    if (is_file($legacyOrig) && !is_file($origPath)) {
        if (!is_dir($origDir)) @mkdir($origDir, 0775, true);
        @rename($legacyOrig, $origPath);
        @rmdir($dir . '/video/_original');
    }
    $src = is_file($origPath) ? $origPath : $mp4;
    if (!is_file($src)) return ['name' => basename($dir), 'status' => 'TIDAK ADA', 'message' => 'video/desktop.mp4 tidak ada'];
    $before = (int) filesize($mp4);
    $probe = voProbe($bin, $src);
    $tmp = $dir . '/video/desktop.tmp.mp4';
    @unlink($tmp);
    // Tajam 1080p, pertahankan fps asli bila <=30, H.264 CRF 26 + maxrate 3.5 Mbps + faststart (~12-20 MB per 45 dtk)
    $vf = "scale='if(gt(ih,1080),-2,trunc(iw/2)*2)':'if(gt(ih,1080),1080,trunc(ih/2)*2)'" . ($probe['fps'] > 31 ? ',fps=30' : '');
    $cmd = [
        $bin['ffmpeg'], '-hide_banner', '-nostats', '-loglevel', 'error', '-y',
        '-i', $src,
        '-vf', $vf,
        '-c:v', 'libx264', '-profile:v', 'high', '-crf', '26', '-maxrate', '3500k', '-bufsize', '7000k', '-preset', 'medium', '-pix_fmt', 'yuv420p',
        '-c:a', 'aac', '-b:a', '128k',
        '-movflags', '+faststart',
        $tmp
    ];
    [$code, , $err] = voRun($cmd, null, 1800);
    if ($code !== 0 || !is_file($tmp) || (int) filesize($tmp) < 10000) {
        @unlink($tmp);
        return ['name' => basename($dir), 'status' => 'GAGAL', 'message' => trim($err) ?: 'FFmpeg gagal'];
    }
    $after = (int) filesize($tmp);
    if ($after >= $before) {
        @unlink($tmp);
        return ['name' => basename($dir), 'status' => 'TETAP', 'before' => $before, 'after' => $before, 'message' => 'Ukuran sudah optimal'];
    }
    if (!is_dir($origDir)) @mkdir($origDir, 0775, true);
    if (!is_file($origPath)) @copy($mp4, $origPath);
    if (!@rename($tmp, $mp4)) {
        @copy($tmp, $mp4);
        @unlink($tmp);
    }
    // Ekstrak frame pertama video sebagai video/poster.webp untuk latar layar pilihan suara yang seamless
    $poster = $dir . '/video/poster.webp';
    voRun([$bin['ffmpeg'], '-hide_banner', '-nostats', '-loglevel', 'error', '-y', '-i', $mp4, '-frames:v', '1', '-q:v', '82', $poster], null, 60);
    return ['name' => basename($dir), 'status' => 'OK', 'before' => (int) filesize($origPath), 'after' => $after,
        'message' => round(filesize($origPath) / 1048576, 1) . ' MB → ' . round($after / 1048576, 1) . ' MB'];
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') cmsJsonResponse(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
    $payload = cmsJsonPayload();
    cmsAssertCsrf((string) ($payload['csrf'] ?? ''));
    if (function_exists('set_time_limit')) @set_time_limit(180);
    $project = activeProject();
    $root = rtrim(str_replace('\\', '/', (string) $project['path']), '/');
    $set = optSettings();
    $op = (string) ($payload['op'] ?? 'state');
    $isAdmin = cmsIsAdmin();

    if ($op === 'fast_state') {
        $tours = array_values(array_map(static fn($t) => fastInspectTour($t['dir']), shTours($root)));
        usort($tours, static fn($a, $b) => strcmp($a['name'], $b['name']));
        cmsJsonResponse([
            'success' => true,
            'project' => ['id' => $project['id'], 'name' => $project['name'] ?? $project['id'], 'path' => $root],
            'isAdmin' => $isAdmin,
            'ffmpeg' => voFfmpeg($set['ffmpeg_dir']) !== null,
            'shared' => fastInspectShared($root),
            'tours' => $tours,
        ]);
    }
    if ($op === 'state') {
        $node = optNode($set); $eng = optEngine($set, $root);
        $out = ['success' => true, 'project' => ['id' => $project['id'], 'name' => $project['name'] ?? $project['id'], 'path' => $root], 'isAdmin' => $isAdmin,
            'node' => $node, 'engine' => $eng, 'ffmpeg' => false, 'tours' => [], 'running' => optRunningJob($root), 'settings' => $isAdmin ? $set : null, 'problem' => ''];
        if ($node['path'] === '') $out['problem'] = 'Node.js tidak ditemukan di server ini. Pasang Node.js (nodejs.org) atau isi jalur Node di Pengaturan mesin.';
        elseif ($eng['dir'] === '') $out['problem'] = 'Mesin optimasi (optimize-tour.js) tidak ditemukan. Isi folder mesin di Pengaturan, atau letakkan di akar project / folder semarang.';
        else {
            $dirs = array_values(array_map(static fn($t) => $t['dir'], shTours($root)));
            $r = optBridgeSync($node['path'], ['engine' => $eng['dir'], 'base' => $root, 'dirs' => $dirs, 'ffmpegDir' => $set['ffmpeg_dir']]);
            if (empty($r['ok'])) $out['problem'] = (string) ($r['error'] ?? 'Mesin gagal dibaca.');
            else { $out['tours'] = $r['tours']; $out['ffmpeg'] = (bool) $r['ffmpeg']; }
        }
        cmsJsonResponse($out);
    }
    if ($op === 'job') {
        $id = (string) ($payload['id'] ?? ''); $j = optReadJob($id);
        if (!$j) throw new RuntimeException('Pekerjaan tidak ditemukan.');
        $since = max(0, (int) ($payload['since'] ?? 0));
        $lines = array_slice((array) ($j['lines'] ?? []), $since);
        cmsJsonResponse(['success' => true, 'state' => $j['state'], 'action' => $j['action'] ?? '', 'total' => (int) ($j['total'] ?? 0), 'done' => (int) ($j['done'] ?? 0), 'current' => (string) ($j['current'] ?? ''),
            'lines' => $lines, 'next' => $since + count($lines), 'results' => $j['state'] === 'running' ? [] : (array) ($j['results'] ?? []), 'error' => (string) ($j['error'] ?? '')]);
    }

    cmsRequireAdmin('Optimasi loading (mengubah index.html dan skin.js tur)');
    switch ($op) {
        case 'fast_video':
            if (function_exists('set_time_limit')) @set_time_limit(0);
            $bin = voFfmpeg($set['ffmpeg_dir']);
            if (!$bin) throw new RuntimeException('FFmpeg tidak ditemukan. Pasang di C:/ffmpeg/bin atau isi Folder FFmpeg di Pengaturan mesin.');
            $targets = [];
            foreach ((array) ($payload['dirs'] ?? []) as $name) {
                $name = trim(str_replace('\\', '/', (string) $name), '/');
                if ($name === '' || preg_match('~(^|/)\.\.?(/|$)~', $name) || preg_match('/[\x00-\x1F:*?"<>|]/', $name)) throw new RuntimeException('Nama folder tidak valid: ' . $name);
                $real = realpath($root . '/' . $name);
                if ($real === false || !is_dir($real) || !str_starts_with(strtolower(str_replace('\\', '/', $real)) . '/', strtolower($root) . '/')) throw new RuntimeException('Folder di luar project: ' . $name);
                $targets[] = str_replace('\\', '/', $real);
            }
            if (!$targets) throw new RuntimeException('Pilih minimal satu lokasi.');
            $results = [];
            foreach ($targets as $d) $results[] = fastCompressVideo($d, $bin, $root);
            $ok = array_values(array_filter($results, static fn($r) => $r['status'] === 'OK'));
            cmsAudit('optimasi.fast_video', ['project' => $project['id'], 'jumlah' => count($results), 'berhasil' => count($ok)]);
            $summary = count($ok) === 1 ? $ok[0]['name'] . ': ' . $ok[0]['message'] : count($ok) . '/' . count($results) . ' video dikompres';
            cmsJsonResponse(['success' => true, 'results' => $results, 'message' => $summary]);
        case 'fast_apply':
            $includeShared = ($payload['includeShared'] ?? true) !== false;
            $sharedNotes = $includeShared ? fastApplyShared($root) : [];
            $allTodo = !empty($payload['allTodo']);
            $targets = [];
            if ($allTodo) {
                foreach (shTours($root) as $t) {
                    $st = fastInspectTour($t['dir']);
                    if ($st['status'] !== 'sudah') $targets[] = $t['dir'];
                }
            } else {
                foreach ((array) ($payload['dirs'] ?? []) as $name) {
                    $name = trim(str_replace('\\', '/', (string) $name), '/');
                    if ($name === '' || preg_match('~(^|/)\.\.?(/|$)~', $name) || preg_match('/[\x00-\x1F:*?"<>|]/', $name)) throw new RuntimeException('Nama folder tidak valid: ' . $name);
                    $real = realpath($root . '/' . $name);
                    if ($real === false || !is_dir($real) || !str_starts_with(strtolower(str_replace('\\', '/', $real)) . '/', strtolower($root) . '/')) throw new RuntimeException('Folder di luar project: ' . $name);
                    $targets[] = str_replace('\\', '/', $real);
                }
            }
            $results = [];
            foreach ($targets as $d) $results[] = fastApplyTour($d, $root);
            $okCnt = count(array_filter($results, static fn($r) => $r['status'] === 'OK'));
            cmsAudit('optimasi.fast_apply', ['project' => $project['id'], 'jumlah' => count($results), 'berhasil' => $okCnt]);
            cmsJsonResponse([
                'success' => true,
                'sharedNotes' => $sharedNotes,
                'results' => $results,
                'message' => ($okCnt > 0 ? "{$okCnt} lokasi dioptimasi" : 'Semua lokasi target sudah teroptimasi') . ($sharedNotes ? ' · Aset bersama: ' . implode(', ', $sharedNotes) : ''),
            ]);
        case 'settings':
            $s = optSaveSettings((array) ($payload['settings'] ?? []));
            cmsAudit('optimasi.pengaturan');
            cmsJsonResponse(['success' => true, 'message' => 'Pengaturan mesin disimpan.', 'settings' => $s]);
        case 'install_engine':
            $eng = optEngine($set, $root); if ($eng['dir'] === '') throw new RuntimeException('Mesin tidak ditemukan untuk disalin.');
            $dst = __DIR__ . '/tools/optimizer'; if (!is_dir($dst) && !mkdir($dst, 0775, true) && !is_dir($dst)) throw new RuntimeException('Folder tools/optimizer tidak dapat dibuat.');
            $n = 0; foreach (['optimize-tour.js', 'optimize-video.js'] as $f) if (is_file($eng['dir'] . '/' . $f)) { if (!copy($eng['dir'] . '/' . $f, $dst . '/' . $f)) throw new RuntimeException('Gagal menyalin ' . $f); $n++; }
            cmsAudit('optimasi.pasang-mesin', ['dari' => $eng['dir']]);
            cmsJsonResponse(['success' => true, 'message' => $n . ' berkas mesin disalin ke tools/optimizer (CMS kini mandiri dari folder sumber).']);
        case 'start':
            $action = (string) ($payload['action'] ?? ''); if (!in_array($action, OPT_ACTIONS, true)) throw new RuntimeException('Aksi tidak dikenal.');
            $node = optNode($set); if ($node['path'] === '') throw new RuntimeException('Node.js tidak ditemukan.');
            $eng = optEngine($set, $root); if ($eng['dir'] === '') throw new RuntimeException('Mesin optimasi tidak ditemukan.');
            if ($action === 'video' && !$eng['video']) throw new RuntimeException('optimize-video.js tidak ada di folder mesin.');
            if ($running = optRunningJob($root)) throw new RuntimeException('Masih ada pekerjaan berjalan untuk project ini (ID ' . $running . '). Tunggu atau hentikan dulu.');
            // folder dikirim sebagai nama relatif terhadap akar project; divalidasi ulang oleh PHP dan bridge
            $dirs = [];
            foreach ((array) ($payload['dirs'] ?? []) as $name) {
                $name = trim(str_replace('\\', '/', (string) $name), '/');
                if ($name === '' || preg_match('~(^|/)\.\.?(/|$)~', $name) || preg_match('/[\x00-\x1F:*?"<>|]/', $name)) throw new RuntimeException('Nama folder tidak valid: ' . $name);
                $abs = $root . '/' . $name; $real = realpath($abs);
                if ($real === false || !is_dir($real) || !str_starts_with(strtolower(str_replace('\\', '/', $real)) . '/', strtolower($root) . '/')) throw new RuntimeException('Folder di luar project: ' . $name);
                $dirs[] = str_replace('\\', '/', $real);
            }
            if (!$dirs) throw new RuntimeException('Pilih minimal satu lokasi.');
            if (count($dirs) > 300) throw new RuntimeException('Maksimal 300 lokasi per pekerjaan.');
            $opts = (array) ($payload['opts'] ?? []);
            $id = bin2hex(random_bytes(8)); $jd = optJobsDir();
            $req = ['id' => $id, 'engine' => $eng['dir'], 'base' => $root, 'dirs' => $dirs, 'action' => $action, 'opts' => ['sw' => ($opts['sw'] ?? true) !== false, 'autoSkip' => ($opts['autoSkip'] ?? true) !== false], 'ffmpegDir' => $set['ffmpeg_dir']];
            file_put_contents($jd . '/' . $id . '.req.json', json_encode($req, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            file_put_contents($jd . '/' . $id . '.job.json', json_encode(['id' => $id, 'state' => 'running', 'action' => $action, 'total' => count($dirs), 'done' => 0, 'lines' => [], 'results' => [], 'updated' => (int) (microtime(true) * 1000)]));
            optSpawn($node['path'], $jd . '/' . $id . '.req.json', $jd . '/' . $id . '.job.json', $jd . '/' . $id . '.log');
            cmsAudit('optimasi.mulai', ['aksi' => $action, 'project' => $project['id'], 'jumlah' => count($dirs)]);
            cmsJsonResponse(['success' => true, 'id' => $id, 'total' => count($dirs)]);
        case 'cancel':
            $id = (string) ($payload['id'] ?? ''); $j = optReadJob($id);
            if (!$j || $j['state'] !== 'running') throw new RuntimeException('Tidak ada pekerjaan berjalan dengan ID itu.');
            $pid = (int) ($j['pid'] ?? 0);
            if ($pid > 0) {
                if (PHP_OS_FAMILY === 'Windows') { $p = proc_open(['taskkill', '/PID', (string) $pid, '/T', '/F'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp); if (is_resource($p)) { stream_get_contents($pp[1]); proc_close($p); } }
                else { @exec('kill -TERM ' . $pid); }
            }
            // hapus sisa berkas sementara ffmpeg (*.tmp.webm/mp4) yang dibuat sejak pekerjaan dimulai; video asli tidak disentuh
            $rq = json_decode((string) @file_get_contents(optJobsDir() . '/' . $id . '.req.json'), true); $cleaned = 0;
            if (($j['action'] ?? '') === 'video' && is_array($rq)) foreach ((array) ($rq['dirs'] ?? []) as $d) {
                foreach (['', '/media', '/videos', '/video'] as $sub) foreach (glob($d . $sub . '/*.tmp.{webm,mp4}', GLOB_BRACE) ?: [] as $tmp) if (is_file($tmp) && @filemtime($tmp) >= (int) (($j['started'] ?? 0) / 1000) - 5 && @unlink($tmp)) $cleaned++;
            }
            if ($cleaned) $j['lines'][] = 'Berkas sementara dibersihkan: ' . $cleaned;
            $f = optJobsDir() . '/' . $id . '.job.json'; $j['state'] = 'cancelled'; $j['lines'][] = 'Dihentikan oleh admin.'; $j['finished'] = (int) (microtime(true) * 1000); $j['updated'] = $j['finished'];
            file_put_contents($f, json_encode($j, JSON_UNESCAPED_UNICODE));
            cmsAudit('optimasi.batal', ['id' => $id]);
            cmsJsonResponse(['success' => true, 'message' => 'Pekerjaan dihentikan' . ($cleaned ? ' (sisa berkas sementara dibersihkan)' : '') . '. Lokasi yang sedang diproses mungkin setengah selesai: cek status lalu "Kembalikan" bila perlu.']);
        default: throw new RuntimeException('Operasi tidak dikenal: ' . $op);
    }
} catch (Throwable $e) {
    cmsJsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
}
