<?php
declare(strict_types=1);

/**
 * Stamp version.json lokal (sama dengan tombol "Stamp version.json Lokal" di tab Versions) lalu cetak ringkasan
 * perbandingan lokal vs online. Jalankan SEBELUM mengunggah, lalu unggah semua version.json yang dicetak.
 *
 *   php tools/deploy/version-stamp.php <project> [--check] [--verify [slug ...]] [--publish <folder>]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SESSION = [];
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/project-manager.php';
require_once dirname(__DIR__, 2) . '/includes/version-lib.php';

$projectId = strtolower(trim((string) ($argv[1] ?? '')));
if ($projectId === '') { fwrite(STDERR, "Pakai: php tools/deploy/version-stamp.php <project> [--check]\n"); exit(2); }
$registry = projectRegistry();
if (!isset($registry[$projectId])) { fwrite(STDERR, "Project tidak dikenal: $projectId\n"); exit(2); }
$project = $registry[$projectId];

if (!in_array('--check', $argv, true)) {
    $r = vmWriteManifests($project);
    echo "ditulis: " . implode(', ', $r['written']) . "\n";
}
$rep = vmBuildReport($project, true);
foreach (($rep['comparison'] ?? []) as $key => $c) {
    if (is_array($c) && isset($c['status'])) echo str_pad((string) $key, 14) . str_pad((string) $c['status'], 10) . ($c['label'] ?? '') . "\n";
}
$bad = 0;
foreach ($rep['locations'] ?? [] as $l) {
    $d = $l['diff'] ?? null;
    if ($l['status'] === 'sync' && (!$d || !($d['changed_count'] + $d['local_only_count'] + $d['online_only_count']))) continue;
    $bad++;
    echo "  " . str_pad($l['slug'], 44) . str_pad((string) $l['status'], 15) . ($d ? "{$d['same']} sama, {$d['changed_count']} beda isi, {$d['local_only_count']} belum di server, {$d['online_only_count']} hanya di server" : '') . "\n";
    foreach (array_slice($d['changed'] ?? [], 0, 3) as $f) echo "      ≠ $f\n";
    foreach (array_slice($d['local_only'] ?? [], 0, 3) as $f) echo "      + $f\n";
}
echo $bad . " dari " . count($rep['locations'] ?? []) . " lokasi belum sama (manifest lokal vs online)\n";

// --verify [slug ...]: bukti sebenarnya, unduh dari server dan bandingkan isi dengan berkas lokal
$vi = array_search('--verify', $argv, true);
if ($vi !== false) {
    $slugs = array_values(array_filter(array_slice($argv, $vi + 1), static fn($a) => $a !== '' && $a[0] !== '-'));
    if (!$slugs) $slugs = array_keys($rep['local']['locations']);
    $v = vmVerifyLive($project, $slugs);
    $tot = 0;
    foreach ($v as $slug => $r) {
        $n = count($r['changed']) + count($r['missing']);
        $tot += $n;
        echo ($n ? 'BEDA ' : 'sama ') . str_pad($slug, 44) . "{$r['same']} sama, " . count($r['changed']) . " beda isi, " . count($r['missing']) . " tidak ada di server\n";
        foreach (array_slice(array_merge($r['changed'], $r['missing']), 0, 5) as $f) echo "      $f\n";
    }
    echo "VERIFIKASI LANGSUNG: " . ($tot ? "$tot berkas beda atau hilang" : 'semua sama dengan server') . "\n";
}

// --publish <folder>: susun version.json (+ version-files.json) dari keadaan server yang TERVERIFIKASI, siap diunggah.
// Berkas yang belum ada atau beda di server tidak ikut dicatat, jadi tab Versions menampilkan beda yang sebenarnya.
$pi = array_search('--publish', $argv, true);
if ($pi !== false) {
    $out = rtrim(str_replace('\\', '/', (string) ($argv[$pi + 1] ?? '')), '/');
    if ($out === '' || str_starts_with($out, '--')) { fwrite(STDERR, "--publish butuh folder keluaran (di luar folder wilayah).\n"); exit(2); }
    $root = rtrim(str_replace('\\', '/', (string) $project['path']), '/');
    if (str_starts_with($out . '/', $root . '/')) { fwrite(STDERR, "Folder keluaran tidak boleh di dalam folder wilayah.\n"); exit(2); }
    $local = $rep['local'];
    $truth = vmVerifyLive($project, array_keys($local['locations']));
    $files = $locs = [];
    $ctx = hash_init('sha1');
    $gaps = 0;
    foreach ($local['location_files'] as $slug => $map) {
        $bad = array_flip(array_merge($truth[$slug]['changed'], $truth[$slug]['missing']));
        $gaps += count($bad);
        $ok = array_diff_key($map, $bad);
        $sig = [];
        foreach ($ok as $rel => $v) $sig[] = $rel . '=' . $v;
        $h = substr(sha1(implode('|', $sig)), 0, 8);
        $files[$slug] = $ok;
        $locs[$slug] = ['hash' => $h, 'version' => $local['locations'][$slug]['version'] ?? '', 'nodes' => $local['locations'][$slug]['nodes'] ?? 0, 'files' => count($ok), 'updated_at' => $local['locations'][$slug]['updated_at'] ?? ''];
        if ($h === ($local['locations'][$slug]['hash'] ?? '')) $locs[$slug] = $local['locations'][$slug];
        hash_update($ctx, $slug . '=' . $h . "\n");
    }
    $sum = $local['components']['locations'];
    $sum['hash'] = substr(hash_final($ctx), 0, 8);
    $sum['version'] = 'v' . date('Y.m.d') . '-' . $sum['hash'];
    $comps = $local['components'];
    $comps['locations'] = $sum;
    $now = date('c');
    $combined = substr(sha1(($comps['smart-kit']['hash'] ?? '') . '|' . ($comps['govirtual-ai']['hash'] ?? '') . '|' . ($comps['assets']['hash'] ?? '') . '|' . $sum['hash']), 0, 8);
    $write = static function (string $rel, array $data) use ($out): void {
        @mkdir(dirname("$out/$rel"), 0777, true);
        file_put_contents("$out/$rel", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        echo "siap diunggah: $rel\n";
    };
    $write('version.json', ['schema' => 1, 'region' => $local['region'], 'name' => $local['name'], 'version' => $local['version'], 'hash' => $combined, 'commit' => $local['commit'], 'generated_at' => $now, 'components' => $comps, 'locations' => $locs]);
    $write('version-files.json', ['schema' => 1, 'region' => $local['region'], 'generated_at' => $now, 'locations' => $files]);
    $assetsDir = trim((string) ($project['assets_dir'] ?? 'assets'), '/\\') ?: 'assets';
    foreach (['smart-kit' => 'smart-kit', 'govirtual-ai' => 'govirtual-ai', 'assets' => $assetsDir] as $c => $dir) {
        if (is_array($comps[$c] ?? null) && ($comps[$c]['exists'] ?? false)) $write("$dir/version.json", ['schema' => 1, 'region' => $local['region'], 'component' => $c, 'generated_at' => $now] + $comps[$c]);
    }
    echo "$gaps berkas lokal belum ada atau beda di server (tidak dicatat di manifest online).\n";
}
