<?php
declare(strict_types=1);

/**
 * Antrekan Voice Over RTX untuk banyak lokasi sekaligus dari baris perintah (teks = welcomeText di global-database.js).
 *
 *   php tools/vo-rtx/enqueue.php badung                    → semua lokasi, bahasa id + en
 *   php tools/vo-rtx/enqueue.php badung --lang=id          → hanya Indonesia
 *   php tools/vo-rtx/enqueue.php badung --only=pantai-kuta,pantai-legian
 *   php tools/vo-rtx/enqueue.php badung --dry              → tampilkan saja, tidak mengantre
 *   --no-start   hanya mengantre; worker dijalankan CMS saat tab Voice Over dibuka (status menjalankan worker bila ada antrean)
 * Kemajuan terlihat live di CMS tab Voice Over tiap lokasi, atau di data/vo-rtx/worker.log.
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
$projectId = '';
foreach ($args as $a) if ($a !== '' && $a[0] !== '-') { $projectId = $a; break; }
if ($projectId === '') { fwrite(STDERR, "Pakai: php tools/vo-rtx/enqueue.php <project> [--lang=id,en] [--only=lokasi,...] [--dry]\n"); exit(2); }
$_GET['project'] = $projectId;
$project = activeProject();
if (($project['id'] ?? '') !== $projectId) { fwrite(STDERR, "Project tidak dikenal: $projectId\n"); exit(2); }

$langs = array_values(array_filter(explode(',', $opt('lang', 'id,en'))));
$only = array_values(array_filter(explode(',', $opt('only'))));
$dry = in_array('--dry', $args, true);
$registry = json_decode((string) file_get_contents(activeProjectAssetsRoot() . '/languages.json'), true, 32, JSON_THROW_ON_ERROR);
$content = (string) file_get_contents(activeProjectAssetsRoot() . '/global-database.js');
if (!preg_match('/window\.GLOBAL_DATABASE\s*=\s*(\{.*?\});/s', $content, $m)) { fwrite(STDERR, "global-database.js tidak terbaca\n"); exit(1); }
$database = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
[$ok, $why] = vrAvailability();
if (!$ok) { fwrite(STDERR, "RTX tidak tersedia: $why\n"); exit(1); }

$count = 0;
foreach ($database as $id => $location) {
    if ($only && !in_array($id, $only, true)) continue;
    foreach ($langs as $lang) {
        $code = (string) ($registry[$lang]['audio'] ?? '');
        $text = trim((string) ($location['bahasa'][$lang]['welcomeText'] ?? ''));
        if ($code === '' || $text === '') { echo "lewati  $id $lang (teks kosong)\n"; continue; }
        if ($dry) { echo "antre?  $id $code.mp3 (" . mb_strlen($text) . " karakter)\n"; $count++; continue; }
        $job = vrEnqueue($projectId, activeProjectAssetBaseRoot(), $id, $lang, $code, $text);
        echo (!empty($job['duplicate']) ? 'sudah   ' : 'antre   ') . "$id $code.mp3 → {$job['id']}\n";
        $count++;
    }
}
if (!$dry && $count && !in_array('--no-start', $args, true)) echo vrEnsureWorker() ? "worker RTX dijalankan\n" : "worker RTX sudah berjalan\n";
echo "$count pekerjaan\n";
