<?php
declare(strict_types=1);

/**
 * Panorama Kalibrasi › Blur privasi: wajah, plat nomor, papan reklame (dan area yang ditandai sendiri) di tile tur Pano2VR.
 * Mesin: tools/panorama-blur/pblur.py, dijalankan dengan Python + model AI milik panorama-checker (D:/website/panorama-checker),
 * jadi tidak ada model yang diunduh dua kali. Pola antrean sama dengan Voice Over RTX (includes/voice-rtx.php).
 *
 * Folder kerja: <data>/panorama-blur/ (data/ tidak ikut git dan diblokir dari web)
 *   config.json                 opsional: {"checker": "D:/website/panorama-checker", "python": ".../python.exe"}
 *   jobs/<id>.json              satu pekerjaan latar (scan / apply / undo), kemajuannya ditulis oleh worker
 *   jobs/<id>.cancel            permintaan berhenti
 *   worker.lock                 satu pekerjaan GPU/tile pada satu waktu
 *   <jalur tur relatif htdocs>/ penyimpanan per tur:
 *       nodes/<node>.json       area hasil pindai + area manual (centang, sudah di-blur atau belum)
 *       img/<node>/pano.jpg     pratinjau datar sekarang; pano-orig.jpg = sebelum blur pertama
 *       img/<node>/<area>-a.jpg / -b.jpg   potongan Sebelum / Sesudah
 *       journal.json            tumpukan "Terapkan" untuk Urungkan (tile asli ada di data/backups/<tur>/panorama-blur-backups/<waktu>/)
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/backup-store.php';

const PB_CATS = ['face', 'plate', 'billboard', 'head', 'text'];

function pbDir(): string
{
    $dir = cmsDataDir() . '/panorama-blur';
    if (!is_dir($dir . '/jobs') && !mkdir($dir . '/jobs', 0775, true) && !is_dir($dir . '/jobs')) throw new RuntimeException('Folder kerja blur gagal dibuat.');
    return $dir;
}

function pbConfig(): array
{
    $user = is_file(pbDir() . '/config.json') ? (json_decode(ltrim((string) file_get_contents(pbDir() . '/config.json'), "\xEF\xBB\xBF"), true) ?: []) : [];
    $checker = str_replace('\\', '/', rtrim((string) ($user['checker'] ?? 'D:/website/panorama-checker'), '/\\'));
    $python = str_replace('\\', '/', (string) ($user['python'] ?? ''));
    if ($python === '') $python = $checker . (PHP_OS_FAMILY === 'Windows' ? '/.venv/Scripts/python.exe' : '/.venv/bin/python');
    return ['checker' => $checker, 'python' => $python, 'script' => str_replace('\\', '/', dirname(__DIR__)) . '/tools/panorama-blur/pblur.py'];
}

/** [bisa dipakai?, alasan] — dicek tanpa menjalankan AI. */
function pbAvailability(): array
{
    $c = pbConfig();
    $how = ' Jalankan start.bat di folder panorama-checker sekali (memasang Python + model AI), atau atur jalurnya di data/panorama-blur/config.json.';
    if (!is_file($c['checker'] . '/detectors.py')) return [false, 'panorama-checker tidak ditemukan di ' . $c['checker'] . '.' . $how];
    if (!is_file($c['python'])) return [false, 'Python panorama-checker belum terpasang (' . $c['python'] . ').' . $how];
    if (!is_file($c['checker'] . '/models/face_detection_yunet_2023mar.onnx')) return [false, 'Model AI panorama-checker belum diunduh.' . $how];
    if (!is_file($c['script'])) return [false, 'Mesin blur (tools/panorama-blur/pblur.py) tidak ditemukan.'];
    return [true, ''];
}

/** Folder tur lokasi (berisi skin.js + pano.xml, nama folder = id lokasi), sama dengan hcFindPano. */
function pbTourDir(string $projectRoot, string $locationId): ?string
{
    foreach (new DirectoryIterator($projectRoot) as $entry) {
        if (!$entry->isDir() || $entry->isDot()) continue;
        if (!is_file($entry->getPathname() . '/skin.js') || !is_file($entry->getPathname() . '/pano.xml')) continue;
        if (strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $entry->getFilename())) === $locationId) return str_replace('\\', '/', $entry->getPathname());
    }
    return null;
}

/** Penyimpanan per tur: data/panorama-blur/<jalur tur relatif htdocs> (pola sama dengan jurnal Kalibrasi Hotspot). */
function pbStore(string $tourDir): string
{
    $src = rtrim(str_replace('\\', '/', $tourDir), '/');
    $real = @realpath($src);
    if ($real !== false) $src = rtrim(str_replace('\\', '/', $real), '/');
    $htdocs = str_replace('\\', '/', dirname(dirname(__DIR__)));
    $rel = stripos($src . '/', $htdocs . '/') === 0 ? trim(substr($src, strlen($htdocs)), '/') : 'luar-htdocs/' . substr(sha1($src), 0, 10) . '-' . basename($src);
    return pbDir() . '/' . (string) preg_replace('~[^A-Za-z0-9._/-]~', '_', $rel);
}

function pbReadJson(string $file, $default = null)
{
    for ($i = 0; $i < 5; $i++) {
        if (!is_file($file)) return $default;
        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $data = json_decode($raw, true);
            if ($data !== null) return $data;
        }
        usleep(60000);
    }
    return $default;
}

function pbWriteJson(string $file, array $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder data blur gagal dibuat.');
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX) === false) throw new RuntimeException('Data blur gagal disimpan.');
    for ($i = 0; $i < 40; $i++) { if (@rename($tmp, $file)) return; usleep(50000); }
    @unlink($tmp);
    throw new RuntimeException('Data blur sedang dipakai proses lain. Coba lagi.');
}

function pbNodeId(string $node): string
{
    return (string) preg_replace('/[^A-Za-z0-9_-]/', '', $node);
}

function pbReadNode(string $store, string $node): array
{
    $data = pbReadJson($store . '/nodes/' . pbNodeId($node) . '.json', null);
    return is_array($data) ? $data : ['node' => $node, 'regions' => []];
}

function pbWriteNode(string $store, string $node, array $data): void
{
    $data['node'] = $node;
    pbWriteJson($store . '/nodes/' . pbNodeId($node) . '.json', $data);
}

/** Ringkasan untuk tampilan: area (tanpa geometri yang tak dipakai CMS) + versi gambar untuk cache. */
function pbNodeView(string $store, string $node): array
{
    $data = pbReadNode($store, $node);
    $img = $store . '/img/' . pbNodeId($node);
    $regions = [];
    foreach ((array) ($data['regions'] ?? []) as $r) {
        if (!is_array($r) || !isset($r['id'])) continue;
        $regions[] = [
            'id' => (string) $r['id'], 'type' => (string) ($r['type'] ?? 'manual'), 'label' => (string) ($r['label'] ?? ''),
            'score' => isset($r['score']) ? round((float) $r['score'], 2) : null, 'poly' => $r['poly'] ?? [],
            'on' => (bool) ($r['on'] ?? true), 'manual' => (bool) ($r['manual'] ?? false), 'applied' => (bool) ($r['applied'] ?? false), 'low' => !empty($r['low']),
            'v' => (int) @filemtime($img . '/' . $r['id'] . '-b.jpg'),
        ];
    }
    return [
        'node' => $node, 'scanned' => isset($data['scannedAt']), 'scannedAt' => $data['scannedAt'] ?? null, 'regions' => $regions,
        'warnings' => array_values((array) ($data['warnings'] ?? [])),
        'pano' => (int) @filemtime($img . '/pano.jpg'), 'orig' => (int) @filemtime($img . '/pano-orig.jpg'),
    ];
}

function pbJournal(string $store): array
{
    $j = pbReadJson($store . '/journal.json', []);
    return is_array($j) ? $j : [];
}

function pbUndoSummary(string $store): ?array
{
    $j = pbJournal($store);
    if ($j === []) return null;
    $last = end($j);
    $regions = 0;
    foreach ((array) ($last['nodes'] ?? []) as $ids) $regions += count((array) $ids);
    return ['count' => count($j), 'time' => (string) ($last['time'] ?? ''), 'regions' => $regions, 'panoramas' => count((array) ($last['nodes'] ?? []))];
}

/* ---------------------------------------------------------------- pekerjaan latar */

function pbJobFile(string $id): string
{
    return pbDir() . '/jobs/' . preg_replace('/[^0-9a-z-]/', '', $id) . '.json';
}

function pbJob(string $id): ?array
{
    $job = pbReadJson(pbJobFile($id), null);
    if (!is_array($job)) return null;
    $active = in_array($job['state'] ?? '', ['queued', 'waiting', 'running'], true);
    $beat = (float) ($job['beat'] ?? $job['created'] ?? 0);
    if ($active && microtime(true) - $beat > 420) {   // worker mati tanpa sempat menulis (laptop tidur, proses dibunuh)
        $job['state'] = 'failed'; $job['stage'] = 'Gagal'; $job['error'] = 'Proses berhenti tanpa kabar (lebih dari 7 menit). Jalankan lagi.';
        try { pbWriteJson(pbJobFile($id), $job); } catch (Throwable) { /* dibaca ulang nanti */ }
    }
    return $job;
}

/** Pekerjaan yang masih berjalan untuk tur ini (paling baru), atau null. */
function pbActiveJob(string $store): ?array
{
    $files = glob(pbDir() . '/jobs/*.json') ?: [];
    rsort($files);
    foreach (array_slice($files, 0, 40) as $file) {
        $job = pbJob(basename($file, '.json'));
        if (!$job || ($job['store'] ?? '') !== $store) continue;
        if (in_array($job['state'] ?? '', ['queued', 'waiting', 'running'], true)) return $job;
    }
    return null;
}

/** Pekerjaan terakhir tur ini yang selesai < 10 menit lalu (untuk menampilkan hasilnya setelah halaman dimuat ulang). */
function pbRecentJob(string $store): ?array
{
    $files = glob(pbDir() . '/jobs/*.json') ?: [];
    rsort($files);
    foreach (array_slice($files, 0, 20) as $file) {
        $job = pbJob(basename($file, '.json'));
        if ($job && ($job['store'] ?? '') === $store) return microtime(true) - (float) ($job['finished'] ?? $job['beat'] ?? 0) < 600 ? $job : null;
    }
    return null;
}

function pbPublicJob(?array $job): ?array
{
    if ($job === null) return null;
    $keep = ['id', 'kind', 'state', 'stage', 'pct', 'cur', 'summary', 'done', 'result', 'error', 'gpu', 'created', 'started', 'finished', 'nodes'];
    $out = array_intersect_key($job, array_flip($keep));
    $out['now'] = microtime(true);
    return $out;
}

function pbPrune(): void
{
    foreach (glob(pbDir() . '/jobs/*.json') ?: [] as $file) {
        if (filemtime($file) < time() - 7 * 86400) { @unlink($file); @unlink(substr($file, 0, -5) . '.cancel'); }
    }
}

function pbLaunch(string $jobFile): void
{
    $c = pbConfig();
    $dir = pbDir();
    if (PHP_OS_FAMILY === 'Windows') {
        $win = static fn(string $p): string => '"' . str_replace('/', '\\', $p) . '"';
        $cmd = 'start "" /B ' . $win($c['python']) . ' -X utf8 ' . $win($c['script']) . ' job ' . $win($jobFile) . ' >> ' . $win($dir . '/worker.log') . ' 2>&1';
        $h = popen($cmd, 'r');
        if ($h === false) throw new RuntimeException('Windows gagal menjalankan mesin blur.');
        pclose($h);
        return;
    }
    exec('nohup ' . escapeshellarg($c['python']) . ' ' . escapeshellarg($c['script']) . ' job ' . escapeshellarg($jobFile) . ' >> ' . escapeshellarg($dir . '/worker.log') . ' 2>&1 &');
}

/** Buat pekerjaan + jalankan worker. Satu tur hanya boleh punya satu pekerjaan aktif. */
function pbStartJob(string $kind, string $tourDir, array $extra): array
{
    [$ok, $why] = pbAvailability();
    if (!$ok) throw new RuntimeException($why);
    $store = pbStore($tourDir);
    if ($active = pbActiveJob($store)) throw new RuntimeException('Masih ada proses blur yang berjalan untuk tur ini (' . ($active['stage'] ?? '') . '). Tunggu selesai atau hentikan dulu.');
    pbPrune();
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $job = $extra + [
        'id' => $id, 'kind' => $kind, 'state' => 'queued', 'stage' => 'Menyiapkan', 'pct' => 0, 'created' => microtime(true),
        'tour' => $tourDir, 'store' => $store, 'checker' => pbConfig()['checker'],
        'backupRoot' => cmsBackupEnsure($tourDir, 'panorama-blur'),
        'user' => $_SESSION['cms_user'] ?? (PHP_SAPI === 'cli' ? 'cli' : null),
    ];
    pbWriteJson(pbJobFile($id), $job);
    pbLaunch(pbJobFile($id));
    return $job;
}

function pbCancel(string $id): ?array
{
    $job = pbJob($id);
    if (!$job) throw new RuntimeException('Proses tidak ditemukan.');
    if (in_array($job['state'] ?? '', ['queued', 'waiting', 'running'], true)) @file_put_contents(substr(pbJobFile($id), 0, -5) . '.cancel', '1');
    return $job;
}

/* ---------------------------------------------------------------- perintah singkat (sinkron) */

/** Jalankan pblur.py <args> dan kembalikan stdout; melempar pesan yang bisa dibaca bila gagal. */
function pbRunSync(array $args, int $timeout = 90): string
{
    [$ok, $why] = pbAvailability();
    if (!$ok) throw new RuntimeException($why);
    $c = pbConfig();
    $cmd = array_merge([$c['python'], '-X', 'utf8', $c['script']], $args);
    $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) throw new RuntimeException('Mesin blur tidak bisa dijalankan.');
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
    $out = ''; $err = ''; $start = microtime(true);
    while (true) {
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        $st = proc_get_status($proc);
        if (!$st['running']) break;
        if (microtime(true) - $start > $timeout) { proc_terminate($proc); throw new RuntimeException('Mesin blur terlalu lama merespons.'); }
        usleep(40000);
    }
    $out .= (string) stream_get_contents($pipes[1]); $err .= (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $code = (int) $st['exitcode'];
    proc_close($proc);
    if ($code !== 0) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $err))));
        throw new RuntimeException('Mesin blur gagal: ' . (end($lines) ?: ('kode ' . $code)));
    }
    return $out;
}
