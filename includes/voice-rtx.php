<?php
declare(strict_types=1);

/**
 * Voice Over RTX: antrean pekerjaan OmniVoice di GPU lokal (lihat tools/vo-rtx/vo_rtx_worker.py).
 *
 * Folder kerja: <data>/vo-rtx/ (data/ tidak ikut git dan diblokir dari web)
 *   jobs/<id>.json     satu pekerjaan (dibuat di sini "queued", diisi kemajuannya oleh worker)
 *   jobs/<id>.cancel   permintaan batal
 *   worker.json        detak worker (pid, heartbeat, gpu, pekerjaan aktif)
 *   runtime.json       jalur yang dipakai worker (ditulis ulang setiap worker dijalankan)
 *   config.json        opsional, menimpa jalur bawaan: python, hf_home, voice_wav, voice_txt, idle_exit
 *   suara-narator.wav/.txt  referensi kloning suara (sama dengan Map Explorer Badung/Kotabaru)
 * Catatan sumber tiap audio: <assets>/audio/<lokasi>/vo-info.json → {"ID": {"engine":"rtx", ...}, "EN": {...}}
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/backup-store.php';   // selalu dimuat lewat require_once (penjaga function_exists di sini akan ikut melewatkan baris ini)

function vrDir(): string
{
    $dir = cmsDataDir() . '/vo-rtx';
    if (!is_dir($dir . '/jobs') && !mkdir($dir . '/jobs', 0775, true) && !is_dir($dir . '/jobs')) throw new RuntimeException('Folder antrean RTX gagal dibuat.');
    return $dir;
}

/**
 * Jalur mesin RTX di komputer ini. data/vo-rtx/config.json ditulis oleh tools/vo-rtx/setup-rtx.ps1 (tidak ikut git,
 * jadi tiap laptop punya pengaturannya sendiri). Tanpa config, dicoba lokasi pemasangan bawaan setup.
 */
function vrConfig(): array
{
    $dir = vrDir();
    $user = is_file($dir . '/config.json') ? (json_decode(ltrim((string) file_get_contents($dir . '/config.json'), "\xEF\xBB\xBF"), true) ?: []) : [];
    $python = (string) ($user['python'] ?? '');
    $hf = (string) ($user['hf_home'] ?? '');
    if ($python === '') {
        foreach (['D:/AI Support/vo-rtx', (string) getenv('LOCALAPPDATA') . '/vo-rtx'] as $base) {   // lokasi bawaan setup-rtx.ps1
            if (is_file($base . '/venv/Scripts/python.exe')) { $python = $base . '/venv/Scripts/python.exe'; $hf = $hf ?: $base . '/huggingface'; break; }
        }
    }
    return [
        'python' => str_replace('\\', '/', $python),
        'hf_home' => str_replace('\\', '/', $hf ?: (string) (getenv('HF_HOME') ?: '')),
        'voice_wav' => (string) ($user['voice_wav'] ?? $dir . '/suara-narator.wav'),
        'voice_txt' => (string) ($user['voice_txt'] ?? $dir . '/suara-narator.txt'),
        'idle_exit' => (int) ($user['idle_exit'] ?? 180),
        'codec_on_gpu' => !empty($user['codec_on_gpu']),   // true: codec audio tetap di GPU (lebih cepat, butuh sisa VRAM ±1 GB)
        'worker' => str_replace('\\', '/', dirname(__DIR__)) . '/tools/vo-rtx/vo_rtx_worker.py',
        'setup' => str_replace('\\', '/', dirname(__DIR__)) . '/tools/vo-rtx/setup-rtx.bat',
    ];
}

/** [bisa dipakai?, alasan bila tidak] — dicek tanpa menjalankan GPU. */
function vrAvailability(): array
{
    if (PHP_OS_FAMILY !== 'Windows') return [false, 'RTX hanya tersedia di komputer Windows dengan GPU NVIDIA.'];
    $c = vrConfig();
    $setup = ' Pasang sekali lewat tombol "Pasang mesin RTX" atau jalankan tools/vo-rtx/setup-rtx.bat.';
    if ($c['python'] === '' || !is_file($c['python'])) return [false, 'Mesin RTX belum dipasang di komputer ini.' . $setup];
    if (!is_file($c['worker'])) return [false, 'Skrip worker RTX (tools/vo-rtx/vo_rtx_worker.py) tidak ditemukan.'];
    if (!is_file($c['voice_wav']) || !is_file($c['voice_txt'])) return [false, 'Suara narator belum dipasang (data/vo-rtx/suara-narator.wav + .txt).' . $setup];
    if ($c['hf_home'] === '' || !is_dir($c['hf_home'] . '/hub/models--k2-fsa--OmniVoice')) return [false, 'Model OmniVoice belum diunduh.' . $setup];
    return [true, ''];
}

/** Tombol "Pasang mesin RTX" hanya bila CMS dibuka dari komputer server itu sendiri (jendela pemasang muncul di layarnya). */
function vrCanLaunchSetup(): bool
{
    return PHP_OS_FAMILY === 'Windows' && in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true) && is_file(vrConfig()['setup']);
}

function vrLaunchSetup(): void
{
    if (!vrCanLaunchSetup()) throw new RuntimeException('Pemasang hanya bisa dijalankan dari komputer server lokal. Jalankan tools/vo-rtx/setup-rtx.bat langsung di komputer itu.');
    $h = popen('cmd.exe /c start "Pasang mesin RTX" "' . str_replace('/', '\\', vrConfig()['setup']) . '"', 'r');
    if ($h === false) throw new RuntimeException('Windows gagal membuka pemasang RTX.');
    pclose($h);
}

function vrWriteJson(string $path, array $data): void
{
    $tmp = $path . '.' . getmypid() . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    for ($i = 0; $i < 40; $i++) { if (@rename($tmp, $path)) return; usleep(50000); }
    @unlink($tmp);
    throw new RuntimeException('Berkas antrean RTX gagal ditulis.');
}

function vrReadJson(string $path): ?array
{
    for ($i = 0; $i < 5; $i++) {
        $raw = @file_get_contents($path);
        if ($raw !== false) { $j = json_decode($raw, true); if (is_array($j)) return $j; }
        usleep(40000);
    }
    return null;
}

function vrWorker(): array
{
    $w = vrReadJson(vrDir() . '/worker.json') ?? [];
    $w['alive'] = ($w['state'] ?? '') !== 'stopped' && (microtime(true) - (float) ($w['heartbeat'] ?? 0)) < 12;
    return $w;
}

/** Pekerjaan untuk tampilan: jalur absolut disembunyikan, pekerjaan yang ditinggal worker mati ditandai gagal. */
function vrPublicJob(array $job, ?array $worker = null): array
{
    $worker ??= vrWorker();
    if (in_array($job['state'] ?? '', ['running'], true) && !$worker['alive']) {
        $job['state'] = 'failed'; $job['stage'] = 'Gagal'; $job['error'] = 'Proses RTX berhenti sebelum selesai. Coba lagi.';
    }
    unset($job['target'], $job['backupDir'], $job['text'], $job['pid']);
    return $job;
}

function vrJobs(?callable $filter = null): array
{
    $out = [];
    foreach (glob(vrDir() . '/jobs/*.json') ?: [] as $file) {
        $j = vrReadJson($file);
        if ($j && (!$filter || $filter($j))) $out[] = $j;
    }
    usort($out, static fn($a, $b) => ($a['created'] ?? 0) <=> ($b['created'] ?? 0));
    return $out;
}

function vrPrune(): void
{
    foreach (glob(vrDir() . '/jobs/*.json') ?: [] as $file) {
        $j = vrReadJson($file);
        if ($j && in_array($j['state'] ?? '', ['done', 'failed', 'cancelled'], true) && (time() - (float) ($j['finishedAt'] ?? $j['created'] ?? 0)) > 7 * 86400) @unlink($file);
    }
    foreach (glob(vrDir() . '/jobs/*.tmp') ?: [] as $file) if (time() - (int) @filemtime($file) > 600) @unlink($file);
}

/**
 * Tambah satu pekerjaan ke antrean. $project = array project CMS (path, assets_dir, id).
 * Bila lokasi+bahasa yang sama masih menunggu, teksnya diganti (tidak dobel). Bila sedang berjalan, pekerjaan itu yang dikembalikan.
 */
function vrEnqueue(string $projectId, string $assetBaseRoot, string $locationId, string $language, string $audioCode, string $text, int $tries = 3, string $sub = ''): array
{
    $text = trim($text);
    if ($text === '') throw new RuntimeException('Teks masih kosong.');
    if (mb_strlen($text) > 5000) throw new RuntimeException('Teks terlalu panjang untuk RTX (maksimal 5.000 karakter).');
    // $sub: subfolder di audio/<lokasi>/ (mis. 'cerita' untuk tur cerita); $audioCode = nama file dan kunci vo-info.json di folder itu
    if (!preg_match('/^[A-Za-z0-9-]+$/', $audioCode) || !preg_match('/^[a-z0-9-]*$/', $sub)) throw new RuntimeException('Nama file audio tidak valid.');
    if ($sub !== '') $locationId .= '/' . $sub;
    $assetBaseRoot = rtrim(str_replace('\\', '/', $assetBaseRoot), '/');
    $target = $assetBaseRoot . '/audio/' . $locationId . '/' . $audioCode . '.mp3';
    foreach (vrJobs(static fn($j) => ($j['target'] ?? '') === $target && in_array($j['state'] ?? '', ['queued', 'running'], true)) as $j) {
        if (($j['state'] ?? '') === 'running') return $j + ['duplicate' => true];
        $j['text'] = $text; $j['tries'] = $tries;
        vrWriteJson(vrDir() . '/jobs/' . $j['id'] . '.json', $j);
        return $j + ['duplicate' => true];
    }
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $job = [
        'id' => $id, 'created' => microtime(true), 'state' => 'queued', 'stage' => 'Menunggu antrean GPU', 'pct' => 0,
        'project' => $projectId, 'location' => $locationId, 'language' => $language, 'audioCode' => $audioCode,
        'file' => basename($assetBaseRoot) . '/audio/' . $locationId . '/' . $audioCode . '.mp3',
        'target' => $target, 'backupDir' => cmsBackupPathFor($assetBaseRoot . '/audio/' . $locationId, 'voice'),
        'text' => $text, 'tries' => $tries, 'user' => $_SESSION['cms_user'] ?? (PHP_SAPI === 'cli' ? 'cli' : null),
    ];
    vrWriteJson(vrDir() . '/jobs/' . $id . '.json', $job);
    return $job;
}

/** Jalankan worker bila belum hidup. Worker sendiri memakai kunci, jadi panggilan ganda aman. */
function vrEnsureWorker(): bool
{
    $w = vrWorker();
    if ($w['alive']) return false;
    [$ok, $why] = vrAvailability();
    if (!$ok) throw new RuntimeException($why);
    $c = vrConfig(); $dir = vrDir();
    vrWriteJson($dir . '/runtime.json', ['hf_home' => $c['hf_home'], 'voice_wav' => $c['voice_wav'], 'voice_txt' => $c['voice_txt'], 'idle_exit' => $c['idle_exit'], 'codec_on_gpu' => $c['codec_on_gpu']]);
    $win = static fn(string $p): string => '"' . str_replace('/', '\\', $p) . '"';
    $cmd = 'start "" /B ' . $win($c['python']) . ' ' . $win($c['worker']) . ' ' . $win($dir) . ' >> ' . $win($dir . '/worker.log') . ' 2>&1';
    $h = popen($cmd, 'r');
    if ($h === false) throw new RuntimeException('Windows gagal menjalankan worker RTX.');
    pclose($h);
    return true;
}

function vrCancel(string $id): array
{
    $id = preg_replace('/[^0-9a-z-]/', '', $id);
    $file = vrDir() . '/jobs/' . $id . '.json';
    $job = $id !== '' ? vrReadJson($file) : null;
    if (!$job) throw new RuntimeException('Pekerjaan RTX tidak ditemukan.');
    if (($job['state'] ?? '') === 'queued') {
        $job['state'] = 'cancelled'; $job['stage'] = 'Dibatalkan'; $job['finishedAt'] = microtime(true);
        vrWriteJson($file, $job);
    } elseif (($job['state'] ?? '') === 'running') {
        @file_put_contents(vrDir() . '/jobs/' . $id . '.cancel', '1');
        if (!vrWorker()['alive']) { $job['state'] = 'cancelled'; $job['stage'] = 'Dibatalkan'; vrWriteJson($file, $job); }
    }
    return $job;
}

/** Catatan sumber audio per kode file (ID/EN/CN/AR) di folder audio lokasi. */
function vrReadMeta(string $assetBaseRoot, string $locationId): array
{
    $f = rtrim($assetBaseRoot, '/') . '/audio/' . $locationId . '/vo-info.json';
    return is_file($f) ? (vrReadJson($f) ?? []) : [];
}

function vrWriteMetaEntry(string $assetBaseRoot, string $locationId, string $audioCode, array $entry): void
{
    $f = rtrim($assetBaseRoot, '/') . '/audio/' . $locationId . '/vo-info.json';
    $meta = is_file($f) ? (vrReadJson($f) ?? []) : [];
    $meta[$audioCode] = $entry;
    vrWriteJson($f, $meta);
}
