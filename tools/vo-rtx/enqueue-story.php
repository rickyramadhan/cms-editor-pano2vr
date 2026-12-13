<?php
declare(strict_types=1);

/**
 * Antrekan suara RTX untuk tur cerita (Smart Kit story.js): satu klip per pemberhentian per bahasa, suara narator yang sama dengan welcome text.
 *
 *   php tools/vo-rtx/enqueue-story.php badung kawasan-luar-pura-uluwatu            → id,en,zh,ar
 *   php tools/vo-rtx/enqueue-story.php badung kawasan-luar-pura-uluwatu --lang=id --dry
 *   --story=<path>  story.json lain (bawaan: <wilayah>/smart-kit/packs/<wilayah>/<lokasi>/story.json)
 *   --force         buat ulang walau naskahnya tidak berubah
 * Hasil: <wilayah>/assets/audio/<lokasi>/cerita/<ID|EN|CN|AR>-<nn>.mp3 + cerita/vo-info.json.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SESSION = [];
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/project-manager.php';
require_once dirname(__DIR__, 2) . '/includes/voice-rtx.php';

$args = array_slice($argv, 1);
$opt = static function (string $name, string $default = '') use ($args): string {
    foreach ($args as $a) if (str_starts_with($a, '--' . $name . '=')) return substr($a, strlen($name) + 3);
    return $default;
};
$pos = array_values(array_filter($args, static fn($a) => $a !== '' && $a[0] !== '-'));
[$projectId, $locationId] = [$pos[0] ?? '', preg_replace('/[^a-z0-9_-]/', '', strtolower($pos[1] ?? ''))];
if ($projectId === '' || $locationId === '') { fwrite(STDERR, "Pakai: php tools/vo-rtx/enqueue-story.php <project> <lokasi> [--lang=id,en,zh,ar] [--dry] [--force]\n"); exit(2); }
$_GET['project'] = $projectId;
$project = activeProject();
if (($project['id'] ?? '') !== $projectId) { fwrite(STDERR, "Project tidak dikenal: $projectId\n"); exit(2); }

$base = activeProjectAssetBaseRoot();
$storyPath = $opt('story', dirname($base) . "/smart-kit/packs/$projectId/$locationId/story.json");
if (!is_file($storyPath)) { fwrite(STDERR, "story.json tidak ditemukan: $storyPath\n"); exit(1); }
$story = json_decode((string) file_get_contents($storyPath), true, 64, JSON_THROW_ON_ERROR);
$registry = json_decode((string) file_get_contents(activeProjectAssetsRoot() . '/languages.json'), true, 32, JSON_THROW_ON_ERROR);
$langs = array_values(array_filter(explode(',', $opt('lang', 'id,en,zh,ar'))));
$dry = in_array('--dry', $args, true);
$force = in_array('--force', $args, true);
if (!$dry) { [$ok, $why] = vrAvailability(); if (!$ok) { fwrite(STDERR, "RTX tidak tersedia: $why\n"); exit(1); } }

$metaPath = "$base/audio/$locationId/cerita/vo-info.json";
$meta = is_file($metaPath) ? (json_decode((string) file_get_contents($metaPath), true) ?: []) : [];
$count = 0;
foreach ($langs as $lang) {   // per bahasa: semua klip satu bahasa selesai dulu, jadi satu bahasa bisa langsung diuji
    $code = (string) ($registry[$lang]['audio'] ?? '');
    foreach ($story['stops'] ?? [] as $i => $stop) {
        $name = sprintf('%s-%02d', $code, $i + 1);
        $text = trim((string) ($stop['text'][$lang] ?? ''));
        if ($code === '' || $text === '') { echo "lewati  $name (teks kosong)\n"; continue; }
        $same = ($meta[$name]['textHash'] ?? '') === substr(sha1($text), 0, 12) && is_file("$base/audio/$locationId/cerita/$name.mp3");
        if ($same && !$force) { echo "sama    $name.mp3\n"; continue; }
        if ($dry) { echo "antre?  $name.mp3 (" . mb_strlen($text) . " karakter)\n"; $count++; continue; }
        $job = vrEnqueue($projectId, $base, $locationId, $lang, $name, $text, 3, 'cerita');
        echo (!empty($job['duplicate']) ? 'sudah   ' : 'antre   ') . "$name.mp3 → {$job['id']}\n";
        $count++;
    }
}
if (!$dry && $count) echo vrEnsureWorker() ? "worker RTX dijalankan\n" : "worker RTX sudah berjalan\n";
echo "$count pekerjaan\n";
