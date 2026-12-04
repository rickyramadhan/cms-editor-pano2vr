<?php
declare(strict_types=1);
/*
 * dsd-export.php — backend menu "Export DSD" (paket Pasflix/pesawat: statis, tanpa PHP, tanpa internet, lebih ringan).
 * Mesin: tools/dsd/build-dsd.php, dijalankan per lokasi oleh tools/dsd/run-job.php sebagai pekerjaan latar belakang.
 * Keluaran: folder TERPISAH di sebelah project: <akar project>-dsd (mis. htdocs/badung -> htdocs/badung-dsd). Sumber tidak diubah.
 * ops: state | start | job | cancel (start/cancel khusus admin)
 */
define('SMART_HUB_INCLUDE_ONLY', true);
require_once __DIR__ . '/smart-hub.php';

function dsdJobsDir(): string
{
    $d = cmsDataDir() . '/dsd-jobs';
    if (!is_dir($d) && !mkdir($d, 0770, true) && !is_dir($d)) throw new RuntimeException('Folder pekerjaan tidak dapat dibuat: ' . $d);
    foreach (glob($d . '/*.json') ?: [] as $old) if (@filemtime($old) < time() - 3 * 86400) @unlink($old);
    return $d;
}

function dsdPhp(): string
{
    $ini = (string) php_ini_loaded_file();
    $c = [$ini !== '' ? dirname($ini) . '/php.exe' : '', PHP_BINDIR . '/php.exe', PHP_BINDIR . '/php', dirname(PHP_BINARY, 3) . '/php/php.exe', dirname(PHP_BINARY) . '/php.exe', dirname(PHP_BINARY) . '/php', dirname(PHP_BINARY, 2) . '/php/php.exe', '/usr/bin/php', '/usr/local/bin/php'];
    foreach ($c as $p) if ($p !== '' && is_file($p) && !preg_match('~(httpd|apache|php-fpm|php-cgi)~i', basename($p))) return str_replace('\\', '/', $p);
    return '';
}

function dsdReadJob(string $id): ?array
{
    if (!preg_match('/^[a-f0-9]{16}$/', $id)) throw new RuntimeException('ID pekerjaan tidak valid.');
    $f = dsdJobsDir() . '/' . $id . '.job.json';
    if (!is_file($f)) return null;
    for ($i = 0; $i < 3; $i++) { $j = json_decode((string) file_get_contents($f), true); if (is_array($j)) break; usleep(80000); }
    if (!is_array($j ?? null)) return ['state' => 'running', 'lines' => [], 'results' => [], 'total' => 0, 'done' => 0, 'updated' => (int) (microtime(true) * 1000)];
    if ($j['state'] === 'running' && (time() - (int) ($j['updated'] / 1000)) > 180) { $j['state'] = 'error'; $j['error'] = 'Proses berhenti tiba-tiba (tidak ada denyut > 3 menit).'; }
    return $j;
}

function dsdRunning(): ?string
{
    foreach (glob(dsdJobsDir() . '/*.job.json') ?: [] as $f) {
        $id = basename($f, '.job.json');
        if (preg_match('/^[a-f0-9]{16}$/', $id) && ($j = dsdReadJob($id)) && $j['state'] === 'running') return $id;
    }
    return null;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') cmsJsonResponse(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
    $payload = cmsJsonPayload();
    cmsAssertCsrf((string) ($payload['csrf'] ?? ''));
    $project = activeProject();
    $root = rtrim(str_replace('\\', '/', (string) $project['path']), '/');
    $out = $root . '-dsd';
    $op = (string) ($payload['op'] ?? 'state');
    $builder = str_replace('\\', '/', __DIR__) . '/tools/dsd/build-dsd.php';

    if ($op === 'state') {
        $tours = [];
        foreach (shTours($root) as $id => $t) {
            if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $id) || $t['path'] !== $id) continue;   // build-dsd hanya untuk tur setingkat akar project
            $info = $out . '/' . $id . '/DSD-INFO.txt';
            $tours[] = ['id' => $id, 'built' => is_file($info), 'builtAt' => is_file($info) ? date('Y-m-d H:i', (int) filemtime($info)) : ''];
        }
        $problem = !is_file($builder) ? 'tools/dsd/build-dsd.php tidak ditemukan.' : (dsdPhp() === '' ? 'PHP CLI (php.exe) tidak ditemukan di server ini.' : '');
        cmsJsonResponse(['success' => true, 'project' => ['id' => $project['id'], 'name' => $project['name'] ?? $project['id']], 'isAdmin' => cmsIsAdmin(), 'out' => $out, 'tours' => $tours, 'running' => dsdRunning(), 'problem' => $problem]);
    }
    if ($op === 'job') {
        $j = dsdReadJob((string) ($payload['id'] ?? ''));
        if (!$j) throw new RuntimeException('Pekerjaan tidak ditemukan.');
        $since = max(0, (int) ($payload['since'] ?? 0));
        $lines = array_slice((array) ($j['lines'] ?? []), $since);
        cmsJsonResponse(['success' => true, 'state' => $j['state'], 'total' => (int) ($j['total'] ?? 0), 'done' => (int) ($j['done'] ?? 0), 'current' => (string) ($j['current'] ?? ''),
            'lines' => $lines, 'next' => $since + count($lines), 'results' => (array) ($j['results'] ?? []), 'error' => (string) ($j['error'] ?? '')]);
    }

    cmsRequireAdmin('Export DSD (menulis folder ' . basename($out) . ')');
    if ($op === 'start') {
        $php = dsdPhp(); if ($php === '' || !is_file($builder)) throw new RuntimeException('Mesin DSD atau PHP CLI tidak ditemukan.');
        if ($running = dsdRunning()) throw new RuntimeException('Masih ada pekerjaan berjalan (ID ' . $running . ').');
        $known = array_keys(shTours($root)); $slugs = [];
        foreach ((array) ($payload['slugs'] ?? []) as $s) { $s = (string) $s; if (!in_array($s, $known, true) || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $s)) throw new RuntimeException('Lokasi tidak valid: ' . $s); $slugs[] = $s; }
        if (!$slugs) throw new RuntimeException('Pilih minimal satu lokasi.');
        $o = (array) ($payload['opts'] ?? []);
        $maxLevel = in_array((int) ($o['maxLevel'] ?? 1875), [1875, 3750], true) ? (int) $o['maxLevel'] : 1875;
        $maxVideo = in_array((int) ($o['maxVideo'] ?? 1440), [1080, 1440, 2160, 9999], true) ? (int) $o['maxVideo'] : 1440;
        $id = bin2hex(random_bytes(8)); $jd = dsdJobsDir();
        file_put_contents("$jd/$id.req.json", json_encode(['php' => $php, 'builder' => $builder, 'src' => $root, 'out' => $out, 'slugs' => $slugs, 'maxLevel' => $maxLevel, 'maxVideo' => $maxVideo], JSON_UNESCAPED_SLASHES));
        file_put_contents("$jd/$id.job.json", json_encode(['id' => $id, 'state' => 'running', 'total' => count($slugs), 'done' => 0, 'lines' => [], 'results' => [], 'updated' => (int) (microtime(true) * 1000)]));
        $runner = str_replace('\\', '/', __DIR__) . '/tools/dsd/run-job.php';
        if (PHP_OS_FAMILY === 'Windows') {
            $w = static fn(string $p): string => '"' . str_replace('/', '\\', $p) . '"';
            pclose(popen('start "" /B ' . $w($php) . ' ' . $w($runner) . ' ' . $w("$jd/$id.req.json") . ' ' . $w("$jd/$id.job.json") . ' > ' . $w("$jd/$id.log") . ' 2>&1', 'r'));
        } else {
            exec('nohup ' . escapeshellarg($php) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg("$jd/$id.req.json") . ' ' . escapeshellarg("$jd/$id.job.json") . ' > ' . escapeshellarg("$jd/$id.log") . ' 2>&1 &');
        }
        cmsAudit('dsd.mulai', ['project' => $project['id'], 'jumlah' => count($slugs)]);
        cmsJsonResponse(['success' => true, 'id' => $id, 'total' => count($slugs)]);
    }
    if ($op === 'cancel') {
        $id = (string) ($payload['id'] ?? ''); $j = dsdReadJob($id);
        if (!$j || $j['state'] !== 'running') throw new RuntimeException('Tidak ada pekerjaan berjalan dengan ID itu.');
        if (($pid = (int) ($j['pid'] ?? 0)) > 0) {
            if (PHP_OS_FAMILY === 'Windows') { $p = proc_open(['taskkill', '/PID', (string) $pid, '/T', '/F'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp); if (is_resource($p)) { stream_get_contents($pp[1]); proc_close($p); } }
            else @exec('kill -TERM ' . $pid);
        }
        $j['state'] = 'cancelled'; $j['lines'][] = 'Dihentikan oleh admin.'; $j['updated'] = (int) (microtime(true) * 1000);
        file_put_contents(dsdJobsDir() . "/$id.job.json", json_encode($j, JSON_UNESCAPED_UNICODE));
        cmsAudit('dsd.batal', ['id' => $id]);
        cmsJsonResponse(['success' => true, 'message' => 'Dihentikan. Lokasi yang sedang diproses mungkin setengah jadi: jalankan ulang (build selalu membangun ulang).']);
    }
    throw new RuntimeException('Operasi tidak dikenal: ' . $op);
} catch (Throwable $e) {
    cmsJsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
}
