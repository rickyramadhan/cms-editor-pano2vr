<?php
declare(strict_types=1);

/**
 * Version Detector untuk project Virtual Tour (Badung, Jakarta, dll.).
 * Membandingkan versi lokal vs online per komponen:
 *   - smart-kit
 *   - govirtual-ai
 *   - assets
 *   - locations (ringkasan + per lokasi)
 */

function vmGitInfo(string $dir): array
{
    if (!is_dir($dir . '/.git')) {
        return ['commit' => '', 'date' => ''];
    }
    $cmd = ['git', '-C', $dir, 'log', '-n', '1', '--format=%h|%cI'];
    $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        return ['commit' => '', 'date' => ''];
    }
    $out = trim((string) stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    if ($out === '' || !str_contains($out, '|')) {
        return ['commit' => '', 'date' => ''];
    }
    [$commit, $date] = explode('|', $out, 2);
    return ['commit' => trim($commit), 'date' => trim($date)];
}

function vmParseDeployInfo(string $text): array
{
    $info = ['region' => '', 'frontend' => '', 'commit' => '', 'built_at' => ''];
    if ($text === '' || (!str_contains($text, 'commit:') && !str_contains($text, 'smart-kit untuk daerah:'))) {
        return $info;
    }
    foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
        if (preg_match('/^smart-kit untuk daerah:\s*(.+)$/i', trim($line), $m)) $info['region'] = trim($m[1]);
        elseif (preg_match('/^front-end:\s*(.+)$/i', trim($line), $m)) $info['frontend'] = trim($m[1]);
        elseif (preg_match('/^commit:\s*([0-9a-f]{6,40})$/i', trim($line), $m)) $info['commit'] = trim($m[1]);
        elseif (preg_match('/^dibuat:\s*(.+)$/i', trim($line), $m)) $info['built_at'] = trim($m[1]);
    }
    return $info;
}

function vmFormatVersion(int $mtime, string $tag): string
{
    $date = $mtime > 0 ? date('Y.m.d', $mtime) : date('Y.m.d');
    $cleanTag = $tag !== '' ? $tag : '00000000';
    return 'v' . $date . '-' . $cleanTag;
}

function vmHashTree(string $baseDir, array $extensions, array $skipDirs, int $maxBytes = 3145728): array
{
    if (!is_dir($baseDir)) {
        return ['exists' => false, 'hash' => '', 'files' => 0, 'mtime' => 0, 'updated_at' => ''];
    }
    $extMap = array_fill_keys(array_map('strtolower', $extensions), true);
    $skipMap = array_fill_keys(array_map('strtolower', $skipDirs), true);
    $baseLen = strlen(rtrim(str_replace('\\', '/', $baseDir), '/')) + 1;
    $entries = [];
    $maxMtime = 0;

    $dirIter = new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS);
    $filterIter = new RecursiveCallbackFilterIterator($dirIter, static function (SplFileInfo $current) use ($skipMap): bool {
        $name = $current->getFilename();
        if ($name === '' || $name[0] === '.') return false;
        if ($current->isDir()) {
            return !isset($skipMap[strtolower($name)]);
        }
        return true;
    });
    $iter = new RecursiveIteratorIterator($filterIter, RecursiveIteratorIterator::LEAVES_ONLY);

    foreach ($iter as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile()) continue;
        $ext = strtolower($file->getExtension());
        if (!isset($extMap[$ext])) continue;
        $size = $file->getSize();
        if ($size === false || $size > $maxBytes) continue;
        $full = str_replace('\\', '/', $file->getPathname());
        $rel = substr($full, $baseLen);
        if (strtolower($rel) === 'version.json') continue; // jangan hitung diri sendiri agar stabil saat di-stamp
        $mtime = (int) $file->getMTime();
        if ($mtime > $maxMtime) $maxMtime = $mtime;
        $entries[$rel] = $size . ':' . @sha1_file($full);
    }

    ksort($entries);
    $ctx = hash_init('sha1');
    foreach ($entries as $rel => $sig) {
        hash_update($ctx, $rel . '=' . $sig . "\n");
    }
    $hash = substr(hash_final($ctx), 0, 8);
    return [
        'exists' => true,
        'hash' => $hash,
        'files' => count($entries),
        'mtime' => $maxMtime,
        'updated_at' => $maxMtime > 0 ? date('c', $maxMtime) : '',
    ];
}

function vmScanSmartKit(string $projectRoot, array $project): array
{
    $dir = $projectRoot . '/smart-kit';
    if (!is_dir($dir)) {
        return ['exists' => false, 'version' => '', 'hash' => '', 'commit' => '', 'updated_at' => '', 'count' => 0, 'detail' => 'Folder smart-kit tidak ada'];
    }
    $deployFile = $dir . '/DEPLOY-INFO.txt';
    $deployInfo = is_file($deployFile) ? vmParseDeployInfo((string) @file_get_contents($deployFile)) : ['region' => '', 'frontend' => '', 'commit' => '', 'built_at' => ''];
    $tree = vmHashTree($dir, ['js', 'css', 'json', 'php', 'html'], ['cache', 'tools', 'docs', 'deploy', 'dist', 'node_modules', 'test-artifacts', '_backup', '_preview', 'graphify-out', 'studio']);

    $region = $deployInfo['region'] !== '' ? $deployInfo['region'] : (string) ($project['smartkit']['wilayah'] ?? ($project['id'] ?? ''));
    $packsDir = $dir . '/packs/' . $region;
    $packCount = 0;
    if ($region !== '' && is_dir($packsDir)) {
        foreach (scandir($packsDir) ?: [] as $entry) {
            if ($entry[0] === '.' || $entry[0] === '_') continue;
            if (is_dir($packsDir . '/' . $entry)) $packCount++;
        }
    }

    $mtime = $tree['mtime'];
    if ($deployInfo['built_at'] !== '' && ($ts = strtotime($deployInfo['built_at'])) !== false) {
        $mtime = max($mtime, $ts);
    }
    $tag = $deployInfo['commit'] !== '' ? $deployInfo['commit'] : $tree['hash'];
    return [
        'exists' => true,
        'version' => vmFormatVersion($mtime, $tag),
        'hash' => $tree['hash'],
        'commit' => $deployInfo['commit'],
        'region' => $region,
        'frontend' => $deployInfo['frontend'],
        'built_at' => $deployInfo['built_at'],
        'updated_at' => $mtime > 0 ? date('c', $mtime) : '',
        'files' => $tree['files'],
        'count' => $packCount,
        'detail' => ($packCount > 0 ? $packCount . ' pack' : $tree['files'] . ' file') . ($deployInfo['commit'] !== '' ? ' · commit ' . $deployInfo['commit'] : ''),
    ];
}

function vmScanGovirtualAi(string $projectRoot): array
{
    $dir = $projectRoot . '/govirtual-ai';
    if (!is_dir($dir)) {
        return ['exists' => false, 'version' => '', 'hash' => '', 'commit' => '', 'updated_at' => '', 'count' => 0, 'detail' => 'Folder govirtual-ai tidak ada'];
    }
    $tree = vmHashTree($dir, ['php', 'js', 'css', 'json', 'html', 'txt'], ['cache', 'node_modules', 'vendor']);
    $toursDir = $dir . '/tours';
    $tourCount = 0;
    if (is_dir($toursDir)) {
        foreach (scandir($toursDir) ?: [] as $entry) {
            if ($entry[0] === '.' || $entry === 'cache') continue;
            if (is_dir($toursDir . '/' . $entry)) $tourCount++;
        }
    }
    return [
        'exists' => true,
        'version' => vmFormatVersion($tree['mtime'], $tree['hash']),
        'hash' => $tree['hash'],
        'commit' => '',
        'updated_at' => $tree['updated_at'],
        'files' => $tree['files'],
        'count' => $tourCount,
        'detail' => $tourCount . ' tur AI · ' . $tree['files'] . ' file',
    ];
}

function vmScanAssets(string $projectRoot, array $project): array
{
    $assetsDirName = trim((string) ($project['assets_dir'] ?? 'assets'), '/\\');
    if ($assetsDirName === '') $assetsDirName = 'assets';
    $dir = $projectRoot . '/' . $assetsDirName;
    if (!is_dir($dir)) {
        return ['exists' => false, 'version' => '', 'hash' => '', 'commit' => '', 'updated_at' => '', 'count' => 0, 'detail' => 'Folder ' . $assetsDirName . ' tidak ada'];
    }
    $tree = vmHashTree($dir, ['js', 'css', 'html', 'json', 'php', 'svg'], ['360', 'video', 'videos', 'audio', 'images', 'img', 'media', 'fonts', 'vendor', 'node_modules', '_original']);
    return [
        'exists' => true,
        'version' => vmFormatVersion($tree['mtime'], $tree['hash']),
        'hash' => $tree['hash'],
        'commit' => '',
        'updated_at' => $tree['updated_at'],
        'files' => $tree['files'],
        'count' => $tree['files'],
        'detail' => $tree['files'] . ' file kode/skin/DB',
    ];
}

/** Berkas teks dibandingkan tanpa beda akhir baris (CRLF/LF) dan spasi akhir. */
function vmIsText(string $name): bool { return (bool) preg_match('/\.(html|xml|js|json|css|txt|svg)$/i', $name); }
function vmNorm(string $s): string { return rtrim(str_replace("\r\n", "\n", $s)); }
function vmSig(string $abs): string
{
    if (!vmIsText($abs)) return (int) @filesize($abs) . ':' . (string) @md5_file($abs);
    $n = vmNorm((string) @file_get_contents($abs));
    return strlen($n) . ':' . md5($n);
}

/** Berkas milik satu lokasi: halaman tur, audio, dan pack smart-kit. rel => "ukuran:md5". Dotfile dan cadangan dilewati. */
function vmLocationFiles(string $projectRoot, string $assetsDir, string $region, string $slug): array
{
    $out = [];
    $skip = static fn(string $name): bool => $name === '' || $name[0] === '.' || (bool) preg_match('/backup|_original|\.bak$|\.tmp|\.part\d*$/i', $name);
    $add = static function (string $abs, string $rel) use (&$out): void {
        $out[$rel] = vmSig($abs);
    };
    foreach (['index.html', 'pano.xml', 'skin.js'] as $fn) {
        if (is_file("$projectRoot/$slug/$fn")) $add("$projectRoot/$slug/$fn", "$slug/$fn");
    }
    if (is_file("$projectRoot/$slug/pano2vr_player.js")) {
        // player besar dan jarang berubah: cukup ukuran
        $out["$slug/pano2vr_player.js"] = (int) @filesize("$projectRoot/$slug/pano2vr_player.js") . ':';
    }
    foreach ([["$assetsDir/audio/$slug", "$assetsDir/audio/$slug"], ["smart-kit/packs/$region/$slug", "smart-kit/packs/$region/$slug"]] as [$relDir, $prefix]) {
        $base = "$projectRoot/$relDir";
        if (!is_dir($base)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            static fn(SplFileInfo $f): bool => !$skip($f->getFilename())
        ));
        foreach ($it as $f) {
            if (!$f->isFile()) continue;
            $rel = $prefix . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            $add($f->getPathname(), $rel);
        }
    }
    ksort($out);
    return $out;
}

function vmScanLocations(string $projectRoot, string $region = '', string $assetsDir = 'assets'): array
{
    $tours = [];
    if (is_dir($projectRoot)) {
        foreach (scandir($projectRoot) ?: [] as $entry) {
            if ($entry === '' || $entry[0] === '.') continue;
            $dir = $projectRoot . '/' . $entry;
            if (!is_dir($dir)) continue;
            if (is_file($dir . '/pano.xml') && is_file($dir . '/index.html')) {
                $tours[$entry] = true;
            }
        }
    }
    ksort($tours);
    $locations = [];
    $allFiles = [];
    $ctx = hash_init('sha1');
    $maxMtime = 0;

    foreach ($tours as $slug => $_) {
        $dir = $projectRoot . '/' . $slug;
        $locMtime = 0;
        $nodes = 0;
        foreach (['index.html', 'pano.xml', 'skin.js', 'pano2vr_player.js'] as $fn) {
            $fp = $dir . '/' . $fn;
            if (!is_file($fp)) continue;
            $mt = (int) @filemtime($fp);
            if ($mt > $locMtime) $locMtime = $mt;
            if ($fn === 'pano.xml') {
                $xml = (string) @file_get_contents($fp);
                $nodes = substr_count($xml, '<panorama ');
                if ($nodes === 0 && str_contains($xml, '<tour')) $nodes = substr_count($xml, '<panorama>');
            }
        }
        $files = vmLocationFiles($projectRoot, $assetsDir, $region, $slug);
        $sig = [];
        foreach ($files as $rel => $v) {
            $sig[] = $rel . '=' . $v;
            $mt = (int) @filemtime($projectRoot . '/' . $rel);
            if ($mt > $locMtime) $locMtime = $mt;
        }
        $locHash = substr(sha1(implode('|', $sig)), 0, 8);
        if ($locMtime > $maxMtime) $maxMtime = $locMtime;
        $allFiles[$slug] = $files;
        $locations[$slug] = [
            'version' => vmFormatVersion($locMtime, $locHash),
            'hash' => $locHash,
            'updated_at' => $locMtime > 0 ? date('c', $locMtime) : '',
            'nodes' => $nodes,
            'files' => count($files),
        ];
        hash_update($ctx, $slug . '=' . $locHash . "\n");
    }

    $summaryHash = substr(hash_final($ctx), 0, 8);
    return [
        'summary' => [
            'exists' => count($locations) > 0,
            'version' => vmFormatVersion($maxMtime, $summaryHash),
            'hash' => $summaryHash,
            'commit' => '',
            'updated_at' => $maxMtime > 0 ? date('c', $maxMtime) : '',
            'count' => count($locations),
            'detail' => count($locations) . ' lokasi tur · ' . array_sum(array_map('count', $allFiles)) . ' berkas (halaman, audio, pack)',
        ],
        'items' => $locations,
        'files' => $allFiles,
    ];
}

function vmReadLocalManifest(string $projectRoot): ?array
{
    $file = $projectRoot . '/version.json';
    if (!is_file($file)) return null;
    $raw = @file_get_contents($file);
    if ($raw === false) return null;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function vmScanLocal(array $project): array
{
    $projectRoot = rtrim(str_replace('\\', '/', (string) ($project['path'] ?? '')), '/');
    $git = vmGitInfo($projectRoot);
    $smartKit = vmScanSmartKit($projectRoot, $project);
    $govirtualAi = vmScanGovirtualAi($projectRoot);
    $assets = vmScanAssets($projectRoot, $project);
    $assetsDirName = trim((string) ($project['assets_dir'] ?? 'assets'), '/\\');
    if ($assetsDirName === '') $assetsDirName = 'assets';
    $locData = vmScanLocations($projectRoot, (string) ($project['id'] ?? ''), $assetsDirName);

    $combinedHash = substr(sha1(
        ($smartKit['hash'] ?? '') . '|' .
        ($govirtualAi['hash'] ?? '') . '|' .
        ($assets['hash'] ?? '') . '|' .
        ($locData['summary']['hash'] ?? '')
    ), 0, 8);

    $maxMtime = max(
        (int) strtotime((string) ($smartKit['updated_at'] ?? '')) ?: 0,
        (int) strtotime((string) ($govirtualAi['updated_at'] ?? '')) ?: 0,
        (int) strtotime((string) ($assets['updated_at'] ?? '')) ?: 0,
        (int) strtotime((string) ($locData['summary']['updated_at'] ?? '')) ?: 0
    );

    $manifest = vmReadLocalManifest($projectRoot);
    $manifestStale = false;
    if ($manifest === null) {
        $manifestStale = true;
    } else {
        $manifestStale = (
            (string) ($manifest['hash'] ?? '') !== $combinedHash ||
            (string) ($manifest['components']['smart-kit']['hash'] ?? '') !== (string) $smartKit['hash'] ||
            (string) ($manifest['components']['govirtual-ai']['hash'] ?? '') !== (string) $govirtualAi['hash'] ||
            (string) ($manifest['components']['assets']['hash'] ?? '') !== (string) $assets['hash'] ||
            (string) ($manifest['components']['locations']['hash'] ?? '') !== (string) $locData['summary']['hash']
        );
    }

    return [
        'region' => (string) ($project['id'] ?? ''),
        'name' => (string) ($project['name'] ?? ''),
        'version' => vmFormatVersion($maxMtime, $git['commit'] !== '' ? $git['commit'] . '-' . $combinedHash : $combinedHash),
        'hash' => $combinedHash,
        'commit' => $git['commit'],
        'commit_date' => $git['date'],
        'generated_at' => date('c'),
        'manifest_exists' => $manifest !== null,
        'manifest_stale' => $manifestStale,
        'manifest_generated_at' => (string) ($manifest['generated_at'] ?? ''),
        'components' => [
            'smart-kit' => $smartKit,
            'govirtual-ai' => $govirtualAi,
            'assets' => $assets,
            'locations' => $locData['summary'],
        ],
        'locations' => $locData['items'],
        'location_files' => $locData['files'],
    ];
}

function vmWriteJsonAtomic(string $path, array $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    if ($json === false) {
        throw new RuntimeException('Gagal menyusun JSON versi.');
    }
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $json) === false) {
        throw new RuntimeException('Gagal menulis ' . basename($path));
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        if (@file_put_contents($path, $json) === false) {
            throw new RuntimeException('Gagal menyimpan ' . basename($path));
        }
    }
}

function vmWriteManifests(array $project): array
{
    $projectRoot = rtrim(str_replace('\\', '/', (string) ($project['path'] ?? '')), '/');
    if ($projectRoot === '' || !is_dir($projectRoot)) {
        throw new RuntimeException('Folder project tidak ditemukan.');
    }
    $local = vmScanLocal($project);
    $now = date('c');

    // Payload publik: tanpa path lokal atau data sensitif
    $publicRoot = [
        'schema' => 1,
        'region' => $local['region'],
        'name' => $local['name'],
        'version' => $local['version'],
        'hash' => $local['hash'],
        'commit' => $local['commit'],
        'generated_at' => $now,
        'components' => $local['components'],
        'locations' => $local['locations'],
    ];

    $written = [];
    vmWriteJsonAtomic($projectRoot . '/version.json', $publicRoot);
    $written[] = 'version.json';
    vmWriteJsonAtomic($projectRoot . '/version-files.json', [
        'schema' => 1,
        'region' => $local['region'],
        'generated_at' => $now,
        'locations' => $local['location_files'],
    ]);
    $written[] = 'version-files.json';

    $assetsDirName = trim((string) ($project['assets_dir'] ?? 'assets'), '/\\');
    if ($assetsDirName === '') $assetsDirName = 'assets';

    $subMap = [
        'smart-kit' => $projectRoot . '/smart-kit',
        'govirtual-ai' => $projectRoot . '/govirtual-ai',
        'assets' => $projectRoot . '/' . $assetsDirName,
    ];
    foreach ($subMap as $comp => $dir) {
        if (!is_dir($dir)) continue;
        $compPayload = array_merge([
            'schema' => 1,
            'region' => $local['region'],
            'component' => $comp,
            'generated_at' => $now,
        ], $local['components'][$comp]);
        vmWriteJsonAtomic($dir . '/version.json', $compPayload);
        $written[] = ($comp === 'assets' ? $assetsDirName : $comp) . '/version.json';
    }

    $local['manifest_exists'] = true;
    $local['manifest_stale'] = false;
    $local['manifest_generated_at'] = $now;
    return ['local' => $local, 'written' => $written];
}

function vmMultiGet(array $urls, int $timeoutSec = 8): array
{
    $mh = curl_multi_init();
    $handles = [];
    $started = [];
    $buster = '_vc=' . time();

    foreach ($urls as $key => $url) {
        $sep = str_contains($url, '?') ? '&' : '?';
        $ch = curl_init($url . $sep . $buster);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_USERAGENT => 'GovirtualTourCMS-VersionMonitor/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['Cache-Control: no-cache', 'Pragma: no-cache'],
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = $ch;
        $started[$key] = microtime(true);
    }

    $active = null;
    do {
        $mrc = curl_multi_exec($mh, $active);
        if ($active) {
            curl_multi_select($mh, 0.2);
        }
    } while ($active && $mrc === CURLM_OK);

    $results = [];
    foreach ($handles as $key => $ch) {
        $body = (string) curl_multi_getcontent($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $err = curl_error($ch);
        $ms = (int) round((microtime(true) - $started[$key]) * 1000);
        curl_multi_remove_handle($mh, $ch);
        unset($ch);
        $results[$key] = [
            'url' => $urls[$key],
            'status' => $status,
            'content_type' => $ctype,
            'latency_ms' => $ms,
            'error' => $err,
            'body' => $body,
        ];
    }
    curl_multi_close($mh);
    return $results;
}

function vmDecodeJsonResponse(array $res): ?array
{
    if (($res['status'] ?? 0) < 200 || ($res['status'] ?? 0) >= 300) return null;
    $body = trim((string) ($res['body'] ?? ''));
    if ($body === '' || $body[0] !== '{') return null; // tolak HTML redirect / soft-404
    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

function vmFetchOnline(array $project): array
{
    $deployUrl = rtrim(trim((string) ($project['deploy_url'] ?? '')), '/');
    if ($deployUrl === '' || !preg_match('#^https?://#i', $deployUrl)) {
        return [
            'configured' => false,
            'deploy_url' => $deployUrl,
            'reachable' => false,
            'has_manifest' => false,
            'checked_at' => date('c'),
            'version' => '',
            'hash' => '',
            'commit' => '',
            'components' => [],
            'locations' => [],
            'errors' => ['URL online (deploy_url) belum diatur.'],
        ];
    }

    $assetsDirName = trim((string) ($project['assets_dir'] ?? 'assets'), '/\\');
    if ($assetsDirName === '') $assetsDirName = 'assets';

    $urls = [
        'root' => $deployUrl . '/version.json',
        'files' => $deployUrl . '/version-files.json',
        'smart-kit' => $deployUrl . '/smart-kit/version.json',
        'smart-kit-txt' => $deployUrl . '/smart-kit/DEPLOY-INFO.txt',
        'govirtual-ai' => $deployUrl . '/govirtual-ai/version.json',
        'assets' => $deployUrl . '/' . $assetsDirName . '/version.json',
    ];
    $raw = vmMultiGet($urls);

    $rootJson = vmDecodeJsonResponse($raw['root']);
    $filesJson = vmDecodeJsonResponse($raw['files']);
    $skJson = vmDecodeJsonResponse($raw['smart-kit']);
    $aiJson = vmDecodeJsonResponse($raw['govirtual-ai']);
    $asJson = vmDecodeJsonResponse($raw['assets']);

    // Fallback smart-kit/DEPLOY-INFO.txt (langsung deteksi smart-kit live walau version.json belum diunggah)
    $skTxt = [];
    if ($skJson === null && ($raw['smart-kit-txt']['status'] ?? 0) >= 200 && ($raw['smart-kit-txt']['status'] ?? 0) < 300) {
        $parsed = vmParseDeployInfo((string) ($raw['smart-kit-txt']['body'] ?? ''));
        if ($parsed['commit'] !== '' || $parsed['region'] !== '') {
            $ts = $parsed['built_at'] !== '' ? (int) strtotime($parsed['built_at']) : 0;
            $skTxt = [
                'exists' => true,
                'source' => 'DEPLOY-INFO.txt',
                'version' => vmFormatVersion($ts, $parsed['commit']),
                'hash' => '',
                'commit' => $parsed['commit'],
                'region' => $parsed['region'],
                'frontend' => $parsed['frontend'],
                'built_at' => $parsed['built_at'],
                'updated_at' => $ts > 0 ? date('c', $ts) : '',
                'detail' => 'Dari DEPLOY-INFO.txt · commit ' . $parsed['commit'],
            ];
        }
    }

    $components = [
        // Prioritas file di dalam folder komponen sendiri agar push root version.json tidak menutupi folder gitignored (mis. smart-kit) yang berbeda
        'smart-kit' => $skJson ?? ($skTxt !== [] ? $skTxt : ($rootJson['components']['smart-kit'] ?? null)),
        'govirtual-ai' => $aiJson ?? ($rootJson['components']['govirtual-ai'] ?? null),
        'assets' => $asJson ?? ($rootJson['components']['assets'] ?? null),
        'locations' => $rootJson['components']['locations'] ?? null,
    ];

    $anyHttp = false;
    $errors = [];
    foreach ($raw as $k => $r) {
        if (($r['status'] ?? 0) > 0) $anyHttp = true;
        elseif (($r['error'] ?? '') !== '') $errors[] = $k . ': ' . $r['error'];
    }

    return [
        'configured' => true,
        'deploy_url' => $deployUrl,
        'reachable' => $anyHttp,
        'has_manifest' => $rootJson !== null,
        'checked_at' => date('c'),
        'version' => (string) ($rootJson['version'] ?? ''),
        'hash' => (string) ($rootJson['hash'] ?? ''),
        'commit' => (string) ($rootJson['commit'] ?? ''),
        'generated_at' => (string) ($rootJson['generated_at'] ?? ''),
        'components' => $components,
        'locations' => is_array($rootJson['locations'] ?? null) ? $rootJson['locations'] : [],
        'location_files' => is_array($filesJson['locations'] ?? null) ? $filesJson['locations'] : null,
        'probes' => array_map(static fn(array $r): array => [
            'url' => $r['url'],
            'status' => $r['status'],
            'latency_ms' => $r['latency_ms'],
            'error' => $r['error'],
        ], $raw),
        'errors' => $errors,
    ];
}

function vmCompareComponent(?array $local, ?array $online, string $key): array
{
    $lVer = (string) ($local['version'] ?? '');
    $lHash = (string) ($local['hash'] ?? '');
    $lCommit = (string) ($local['commit'] ?? '');
    $oVer = (string) ($online['version'] ?? '');
    $oHash = (string) ($online['hash'] ?? '');
    $oCommit = (string) ($online['commit'] ?? '');

    if ($local === null || empty($local['exists'])) {
        return ['status' => 'missing_local', 'label' => 'Tidak ada di lokal'];
    }
    if ($online === null || ($oVer === '' && $oHash === '' && $oCommit === '')) {
        return ['status' => 'no_manifest', 'label' => 'Online belum punya version.json'];
    }
    if ($key === 'smart-kit' && $oHash === '' && $oCommit !== '' && $lCommit !== '') {
        return $lCommit === $oCommit
            ? ['status' => 'sync', 'label' => 'Sama (commit ' . $lCommit . ')']
            : ['status' => 'outdated', 'label' => 'Beda commit (' . $oCommit . ' → ' . $lCommit . ')'];
    }
    if ($lHash !== '' && $oHash !== '') {
        return $lHash === $oHash
            ? ['status' => 'sync', 'label' => 'Sinkron']
            : ['status' => 'outdated', 'label' => 'Lokal beda / perlu upload'];
    }
    return $lVer === $oVer
        ? ['status' => 'sync', 'label' => 'Sinkron']
        : ['status' => 'outdated', 'label' => 'Beda versi'];
}

/** Bandingkan dua peta rel => "ukuran:md5". Daftar dipotong 300 nama agar respons tidak membengkak. */
function vmDiffFiles(array $local, array $other): array
{
    $changed = $localOnly = $otherOnly = [];
    $same = 0;
    foreach ($local as $rel => $v) {
        if (!array_key_exists($rel, $other)) $localOnly[] = $rel;
        elseif ($other[$rel] === $v) $same++;
        else $changed[] = $rel;
    }
    foreach ($other as $rel => $_) if (!array_key_exists($rel, $local)) $otherOnly[] = $rel;
    return [
        'same' => $same,
        'changed_count' => count($changed), 'local_only_count' => count($localOnly), 'online_only_count' => count($otherOnly),
        'changed' => array_slice($changed, 0, 300), 'local_only' => array_slice($localOnly, 0, 300), 'online_only' => array_slice($otherOnly, 0, 300),
    ];
}

/**
 * Bukti sebenarnya: unduh dari server dan bandingkan dengan berkas lokal (bukan hanya klaim version.json).
 * Berkas <= 3 MB dibandingkan md5 isi; yang lebih besar (dan player) hanya ukuran lewat HEAD.
 */
function vmVerifyLive(array $project, array $slugs, int $parallel = 16): array
{
    $root = rtrim(str_replace('\\', '/', (string) ($project['path'] ?? '')), '/');
    $base = rtrim((string) ($project['deploy_url'] ?? ''), '/');
    if ($base === '') throw new RuntimeException('URL online belum diatur.');
    $assetsDir = trim((string) ($project['assets_dir'] ?? 'assets'), '/\\') ?: 'assets';
    $jobs = [];
    foreach ($slugs as $slug) {
        foreach (vmLocationFiles($root, $assetsDir, (string) $project['id'], $slug) as $rel => $v) {
            $jobs[] = [$slug, $rel, $v];
        }
    }
    $res = [];
    foreach ($slugs as $s) $res[$s] = ['same' => 0, 'changed' => [], 'missing' => []];
    for ($i = 0, $n = count($jobs); $i < $n; $i += $parallel) {
        $mh = curl_multi_init(); $hs = [];
        foreach (array_slice($jobs, $i, $parallel, true) as $k => [$slug, $rel, $v]) {
            [$size, $md5] = array_pad(explode(':', $v, 2), 2, '');
            $head = $md5 === '' || (int) $size > 3145728 || !vmIsText($rel) && (int) $size > 3145728;
            $ch = curl_init($base . '/' . implode('/', array_map('rawurlencode', explode('/', $rel))) . '?_vc=' . time());
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_NOBODY => $head, CURLOPT_HTTPHEADER => ['Cache-Control: no-cache']]);
            curl_multi_add_handle($mh, $ch);
            $hs[$k] = [$ch, $head];
        }
        do { curl_multi_exec($mh, $act); if ($act) curl_multi_select($mh, 0.2); } while ($act);
        foreach ($hs as $k => [$ch, $head]) {
            [$slug, $rel, $v] = $jobs[$k];
            [$size, $md5] = array_pad(explode(':', $v, 2), 2, '');
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $body = $head ? '' : (string) curl_multi_getcontent($ch);
            if (!$head && vmIsText($rel)) $body = vmNorm($body);
            $len = $head ? (int) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD) : strlen($body);
            if ($code < 200 || $code >= 300) $res[$slug]['missing'][] = $rel;
            elseif ($head ? $len !== (int) $size : md5($body) !== $md5) $res[$slug]['changed'][] = $rel;
            else $res[$slug]['same']++;
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);
    }
    return $res;
}

function vmBuildReport(array $project, bool $withOnline = true): array
{
    $local = vmScanLocal($project);
    $online = $withOnline ? vmFetchOnline($project) : null;

    $compDiff = [];
    foreach (['smart-kit', 'govirtual-ai', 'assets', 'locations'] as $key) {
        $compDiff[$key] = vmCompareComponent(
            $local['components'][$key] ?? null,
            $online !== null ? ($online['components'][$key] ?? null) : null,
            $key
        );
    }

    // Bandingkan tiap lokasi
    $allSlugs = array_unique(array_merge(
        array_keys($local['locations']),
        $online !== null ? array_keys($online['locations']) : []
    ));
    sort($allSlugs);

    $locRows = [];
    $counts = ['sync' => 0, 'outdated' => 0, 'missing_online' => 0, 'online_only' => 0, 'no_manifest' => 0];
    $onlineHasLocMap = $online !== null && ($online['has_manifest'] || count($online['locations']) > 0);

    foreach ($allSlugs as $slug) {
        $l = $local['locations'][$slug] ?? null;
        $o = $online !== null ? ($online['locations'][$slug] ?? null) : null;
        if ($l !== null && $o !== null) {
            $status = ((string) ($l['hash'] ?? '') === (string) ($o['hash'] ?? '')) ? 'sync' : 'outdated';
        } elseif ($l !== null && !$onlineHasLocMap) {
            $status = 'no_manifest';
        } elseif ($l !== null) {
            $status = 'missing_online';
        } else {
            $status = 'online_only';
        }
        $counts[$status]++;
        $diff = null;
        $lf = $local['location_files'][$slug] ?? null;
        $of = $online !== null && is_array($online['location_files'] ?? null) ? ($online['location_files'][$slug] ?? null) : null;
        if (is_array($lf) && is_array($of)) $diff = vmDiffFiles($lf, $of);
        elseif (is_array($lf) && $online !== null && is_array($online['location_files'] ?? null)) $diff = vmDiffFiles($lf, []);
        $locRows[] = [
            'slug' => $slug,
            'local' => $l,
            'online' => $o,
            'status' => $status,
            'diff' => $diff,
        ];
    }

    return [
        'project' => [
            'id' => (string) ($project['id'] ?? ''),
            'name' => (string) ($project['name'] ?? ''),
            'deploy_url' => (string) ($project['deploy_url'] ?? ''),
        ],
        'local' => $local,
        'online' => $online,
        'comparison' => $compDiff,
        'locations' => $locRows,
        'location_counts' => $counts,
    ];
}

function vmProbeSingleLocation(array $project, string $slug): array
{
    $deployUrl = rtrim(trim((string) ($project['deploy_url'] ?? '')), '/');
    if ($deployUrl === '' || !preg_match('#^https?://#i', $deployUrl)) {
        throw new RuntimeException('URL online belum diatur.');
    }
    if (!preg_match('/^[a-z0-9_-]+$/i', $slug)) {
        throw new RuntimeException('Slug lokasi tidak valid.');
    }
    $url = $deployUrl . '/' . rawurlencode($slug) . '/pano.xml';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_USERAGENT => 'GovirtualTourCMS-VersionMonitor/1.0',
        CURLOPT_FILETIME => true,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $filetime = (int) curl_getinfo($ch, CURLINFO_FILETIME);
    $size = (int) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    $err = curl_error($ch);
    unset($ch);

    return [
        'slug' => $slug,
        'url' => $url,
        'status' => $status,
        'online_exists' => $status >= 200 && $status < 300,
        'last_modified' => $filetime > 0 ? date('c', $filetime) : '',
        'size' => $size >= 0 ? $size : null,
        'error' => $err,
    ];
}

function vmUpdateDeployUrl(string $projectId, string $deployUrl): string
{
    $clean = rtrim(trim($deployUrl), '/');
    if ($clean !== '' && !preg_match('#^https?://[^\s]+$#i', $clean)) {
        throw new RuntimeException('URL online harus diawali http:// atau https://');
    }
    $registry = projectRegistry();
    if (!isset($registry[$projectId])) {
        throw new RuntimeException('Project tidak ditemukan.');
    }
    $registry[$projectId]['deploy_url'] = $clean;
    writeProjectRegistry($registry);
    return $clean;
}
