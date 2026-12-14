<?php
declare(strict_types=1);

/**
 * Antrekan suara RTX untuk kalimat maskot pendamping (Smart Kit companion.js, mis. Jegeg Ayu di Badung).
 * Sumber: jegeg.json paket lokasi = { "scenes": { "<node>": "kalimat sambutan" }, "lines": [ "kalimat tetap", ... ] }.
 * Nama klip = kunci isi kalimat (FNV-1a 32-bit atas unit UTF-16 + "-" + panjang), dihitung sama persis dengan vkey() di companion.js,
 * sehingga kalimat apa pun yang diucapkan maskot otomatis menemukan klipnya.
 *
 *   php tools/vo-rtx/enqueue-jegeg.php badung kawasan-luar-pura-uluwatu [--dry] [--force] [--pack=<jegeg.json>] [--lang=en]
 * --lang=en: suara Inggris. Teks = terjemahan "en" tiap kalimat dari i18n.json di folder paket yang sama (yang diucapkan maskot saat bahasa Inggris aktif,
 * jadi kuncinya hash teks Inggris itu). Kunci Inggris digabung ke index.json yang sudah ada. Suara Jegeg hanya id dan en.
 * Hasil: <wilayah>/assets/audio/<lokasi>/jegeg/<kunci>.mp3 + jegeg/index.json (daftar kunci yang klipnya ada atau sedang dibuat).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SESSION = [];
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/project-manager.php';
require_once dirname(__DIR__, 2) . '/includes/voice-rtx.php';

/** sama dengan vkey() di smart-kit/companion.js */
function jegegKey(string $text): string
{
    $x = trim((string) preg_replace('/\s+/u', ' ', $text));
    $units = $x === '' ? [] : array_values(unpack('v*', mb_convert_encoding($x, 'UTF-16LE', 'UTF-8')));
    $h = 0x811c9dc5;
    foreach ($units as $u) { $h ^= $u; $h = ($h * 0x01000193) & 0xffffffff; }
    return sprintf('%08x-%d', $h, count($units));
}

$args = array_slice($argv, 1);
$opt = static function (string $name, string $default = '') use ($args): string {
    foreach ($args as $a) if (str_starts_with($a, '--' . $name . '=')) return substr($a, strlen($name) + 3);
    return $default;
};
if (in_array('--selftest', $args, true)) { echo jegegKey('Hai, aku Jegeg Ayu! Mau kubantu apa?'), "\n"; exit(0); }
$pos = array_values(array_filter($args, static fn($a) => $a !== '' && $a[0] !== '-'));
[$projectId, $locationId] = [$pos[0] ?? '', preg_replace('/[^a-z0-9_-]/', '', strtolower($pos[1] ?? ''))];
if ($projectId === '' || $locationId === '') { fwrite(STDERR, "Pakai: php tools/vo-rtx/enqueue-jegeg.php <project> <lokasi> [--dry] [--force]\n"); exit(2); }
$_GET['project'] = $projectId;
$project = activeProject();
if (($project['id'] ?? '') !== $projectId) { fwrite(STDERR, "Project tidak dikenal: $projectId\n"); exit(2); }

$base = activeProjectAssetBaseRoot();
$packPath = $opt('pack', dirname($base) . "/smart-kit/packs/$projectId/$locationId/jegeg.json");
if (!is_file($packPath)) { fwrite(STDERR, "jegeg.json tidak ditemukan: $packPath\n"); exit(1); }
$pack = json_decode((string) file_get_contents($packPath), true, 64, JSON_THROW_ON_ERROR);
$lang = (string) ($pack['lang'] ?? 'id');
$texts = array_values(array_unique(array_filter(array_map('trim', array_merge(array_values($pack['scenes'] ?? []), $pack['lines'] ?? [])))));
$wantLang = $opt('lang', '');
$missingEn = 0;
if ($wantLang === 'en') {
    $i18nPath = dirname($packPath) . '/i18n.json';
    $en = is_file($i18nPath) ? (json_decode((string) file_get_contents($i18nPath), true)['en'] ?? []) : [];
    $norm = static fn(string $t): string => trim((string) preg_replace('/\s+/u', ' ', $t));
    $enByNorm = [];
    foreach ($en as $k => $v) $enByNorm[$norm((string) $k)] = trim((string) $v);
    $mapped = [];
    foreach ($texts as $t) { $v = $enByNorm[$norm($t)] ?? ''; if ($v === '') { $missingEn++; continue; } $mapped[] = $v; }
    $texts = array_values(array_unique($mapped));
    $lang = 'en';
}
$dry = in_array('--dry', $args, true);
$force = in_array('--force', $args, true);
if (!$dry) { [$ok, $why] = vrAvailability(); if (!$ok) { fwrite(STDERR, "RTX tidak tersedia: $why\n"); exit(1); } }

$dir = "$base/audio/$locationId/jegeg";
$keys = [];
$count = 0;
foreach ($texts as $text) {
    $key = jegegKey($text);
    $keys[] = $key;
    if (is_file("$dir/$key.mp3") && !$force) continue;
    if ($dry) { echo "antre?  $key.mp3  $text\n"; $count++; continue; }
    $job = vrEnqueue($projectId, $base, $locationId, $lang, $key, $text, 3, 'jegeg');
    echo (!empty($job['duplicate']) ? 'sudah   ' : 'antre   ') . "$key.mp3\n";
    $count++;
}
if (!$dry) {
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    // index.json: semua kunci kalimat paket ini (companion.js hanya mencoba klip yang terdaftar; klip yang belum selesai gagal dimuat dengan diam)
    if ($wantLang === 'en' && is_file("$dir/index.json")) $keys = array_merge((array) json_decode((string) file_get_contents("$dir/index.json"), true), $keys);
    file_put_contents("$dir/index.json", json_encode(array_values(array_unique($keys)), JSON_UNESCAPED_SLASHES) . "\n");
    if ($count) echo vrEnsureWorker() ? "worker RTX dijalankan\n" : "worker RTX sudah berjalan\n";
}
echo count($texts) . " kalimat, $count pekerjaan" . ($missingEn ? ", $missingEn tanpa terjemahan en" : '') . "\n";
