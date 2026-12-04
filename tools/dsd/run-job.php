<?php
declare(strict_types=1);
/** run-job.php <req.json> <job.json> — jalankan build-dsd.php untuk tiap lokasi (latar belakang), tulis kemajuan ke job.json. Dipanggil dsd-export.php. */
set_time_limit(0);
$req = json_decode((string) file_get_contents($argv[1] ?? ''), true);
$jobFile = (string) ($argv[2] ?? '');
if (!is_array($req) || $jobFile === '') exit(2);
$job = json_decode((string) @file_get_contents($jobFile), true) ?: [];
$save = static function () use (&$job, $jobFile): void {
    $job['updated'] = (int) (microtime(true) * 1000);
    file_put_contents($jobFile, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
};
$job['pid'] = getmypid(); $job['started'] = (int) (microtime(true) * 1000); $job['lines'] = []; $job['results'] = []; $job['done'] = 0; $save();
foreach ($req['slugs'] as $slug) {
    $job['current'] = $slug; $job['lines'][] = "== $slug"; $save();
    $cmd = [$req['php'], $req['builder'], $slug, '--src', $req['src'], '--out', $req['out'], '--max-level', (string) $req['maxLevel'], '--max-video', (string) $req['maxVideo']];
    // keluaran ke berkas lalu dibaca bertahap: pipe tidak bisa non-blocking di Windows (log baru muncul setelah selesai)
    $lf = $jobFile . '.out'; file_put_contents($lf, '');
    $p = proc_open($cmd, [1 => ['file', $lf, 'a'], 2 => ['redirect', 1]], $pipes);
    if (!is_resource($p)) { $job['results'][] = ['slug' => $slug, 'ok' => false, 'msg' => 'PHP tidak dapat dijalankan']; $job['done']++; $save(); continue; }
    $pos = 0; $tail = []; $last = 0;
    $drain = static function () use ($lf, &$pos, &$tail, &$job): void {
        clearstatcache(true, $lf); $sz = (int) filesize($lf); if ($sz <= $pos) return;
        $h = fopen($lf, 'rb'); fseek($h, $pos); $chunk = (string) fread($h, $sz - $pos); fclose($h);
        $nl = strrpos($chunk, "
"); if ($nl === false) return;
        $pos += $nl + 1;
        foreach (explode("
", substr($chunk, 0, $nl)) as $ln) { $ln = rtrim($ln); if ($ln !== '') { $tail[] = $ln; $job['lines'][] = $ln; } }
    };
    while (true) {
        $alive = proc_get_status($p)['running'];
        $drain();
        if (time() - $last >= 1 || !$alive) { $save(); $last = time(); }
        if (!$alive) break;
        usleep(250000);
    }
    $drain();
    $code = proc_close($p);
    $total = ''; foreach ($tail as $t) if (str_starts_with($t, 'TOTAL')) $total = $t;
    $job['results'][] = ['slug' => $slug, 'ok' => $code === 0, 'msg' => $code === 0 ? ($total ?: 'selesai') : 'gagal (kode ' . $code . '): ' . end($tail)];
    $job['done']++; $save();
}
$job['state'] = 'done'; $job['finished'] = (int) (microtime(true) * 1000); $job['current'] = ''; $save();
