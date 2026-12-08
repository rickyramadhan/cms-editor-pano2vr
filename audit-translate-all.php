<?php
declare(strict_types=1);

/**
 * Tombol "Terjemahkan semua" di kepala daftar Lokasi.
 * GET: untuk setiap lokasi, baris tab Audit › Terjemahan (pano.xml) yang masih kosong, dihitung dengan auditTour() yang sama
 * dengan tab Audit, plus terjemahan yang sudah ada untuk teks yang sama (kamus Smart Kit lokasi itu, pano.xml lokasi lain,
 * kamus Smart Kit lokasi lain) supaya nama yang sama diterjemahkan seragam dan tidak perlu memanggil penerjemah mesin.
 * Hanya membaca: penerjemahan mesin berjalan di browser (cmsTranslateRemote) dan simpan lewat save-pano.php, sama seperti
 * tombol "Terjemahkan Semua" + "Simpan pano.xml" di tab Audit (cadangan, catatan pano-memory, cache tur ikut).
 */
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/language-manager.php';
require_once __DIR__ . '/includes/pano-audit.php';
require_once __DIR__ . '/includes/smartkit-i18n.php';
if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
require_once __DIR__ . '/smart-hub.php';   // shTours / shSettings
header('Content-Type: application/json; charset=utf-8');

function atRespond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') atRespond(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
    $root = activeProjectRoot();
    $registry = languageRegistry($root);
    $database = [];
    $databaseFile = activeProjectAssetsRoot() . '/global-database.js';
    if (is_file($databaseFile)) $database = languageReadJs($databaseFile, 'GLOBAL_DATABASE');

    // Kode bahasa pano.xml (en-US, zh-CN, zh, ar) → kode registry CMS (en, zh, ar); kunci bersama untuk kamus.
    $languageKey = static function (string $code) use ($registry): string {
        foreach ($registry as $key => $language) {
            if (strcasecmp((string) $key, $code) === 0 || strcasecmp((string) ($language['pano'] ?? ''), $code) === 0) return (string) $key;
        }
        return strtolower($code);
    };
    // Bahasa blok terjemahan baru (tur tanpa <json>): sama dengan createTranslationBlock() di save-pano.php.
    $defaultLanguages = [];
    foreach ($registry as $code => $language) if ($code !== 'id') $defaultLanguages[] = (string) ($language['pano'] ?? $code);

    $audits = [];
    foreach (shTours($root) as $tour) {
        $directory = (string) $tour['dir'];
        if (!is_file($directory . '/skin.js') || !is_file($directory . '/pano.xml')) continue;
        $id = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', basename($directory)));
        if ($id === '') continue;
        $audits[$id] = auditTour($root, ['path' => (string) $tour['path']]);
    }

    // Terjemahan yang sudah ada di pano.xml semua lokasi: sumber (dinormalisasi) → bahasa → nilai → jumlah pemakaian.
    $panoKnown = [];
    foreach ($audits as $audit) {
        foreach ($audit['translations'] as $row) {
            $source = skI18nNorm((string) $row['source']);
            foreach ($audit['languages'] as $index => $code) {
                $value = trim((string) ($row['values'][$index] ?? ''));
                if ($value === '') continue;
                $key = $languageKey((string) $code);
                $panoKnown[$source][$key][$value] = ($panoKnown[$source][$key][$value] ?? 0) + 1;
            }
        }
    }
    // Kamus konten Smart Kit per lokasi (packs/<wilayah>/<slug>/i18n.json, kunci = kode registry: en/zh/ar).
    // Salinan terbit (mis. badung/smart-kit) ikut dibaca sesudah sumber: mengisi yang tidak ada / tidak terbaca di sumber.
    $packKnown = []; $packAny = [];
    $project = activeProject(); $kit = shSettings($project); $kitFolders = [];
    if (is_file($kit['path'] . '/boot.js')) $kitFolders[] = $kit;
    $deployedKit = $kitFolders !== [] ? shDeployedKitDir($project, $kit) : null;
    if ($deployedKit !== null) $kitFolders[] = ['path' => $deployedKit, 'wilayah' => $kit['wilayah']];
    foreach ($kitFolders as $kitFolder) {
        foreach (skI18nPacks($kitFolder) as $slug => $packDirectory) {
            foreach (skI18nRead($packDirectory) as $key => $map) {
                if (!is_array($map)) continue;
                foreach ($map as $source => $value) {
                    if (!is_string($value) || trim($value) === '') continue;
                    $normalized = skI18nNorm((string) $source);
                    $packKnown[$slug][(string) $key][$normalized] ??= trim($value);
                    $packAny[(string) $key][$normalized] ??= trim($value);
                }
            }
        }
    }
    $known = static function (string $location, string $source, string $key) use ($packKnown, $panoKnown, $packAny): string {
        $normalized = skI18nNorm($source);
        if (isset($packKnown[$location][$key][$normalized])) return $packKnown[$location][$key][$normalized];
        if (!empty($panoKnown[$normalized][$key])) { $values = $panoKnown[$normalized][$key]; arsort($values); return (string) array_key_first($values); }
        return $packAny[$key][$normalized] ?? '';
    };

    $locations = []; $fields = 0; $fromKnown = 0;
    foreach ($audits as $id => $audit) {
        $languages = $audit['languages'] !== [] ? $audit['languages'] : (($audit['translationUsed'] ?? true) === false ? $defaultLanguages : []);
        if ($languages === []) continue;   // blok terjemahan rusak: tampil sebagai galat di tab Audit, tidak disentuh di sini
        $display = $audit['languages'] !== [] ? $audit['displayLanguageIndexes'] : array_keys($languages);
        $rows = []; $missing = 0;
        foreach ($audit['translations'] as $row) {
            $values = array_map(static fn(mixed $value): string => (string) $value, array_slice(array_pad(array_values((array) $row['values']), count($languages), ''), 0, count($languages)));
            $displayMissing = count(array_filter($display, static fn(int $index): bool => trim($values[$index] ?? '') === ''));
            if ($displayMissing === 0) continue;
            $missing += $displayMissing;
            $todo = [];
            // Seperti tombol ✦ di Audit: semua kolom bahasa yang kosong di baris ini diisi (termasuk kolom zh tersembunyi).
            foreach ($languages as $index => $code) {
                if (trim($values[$index]) !== '') continue;
                $key = $languageKey((string) $code);
                $value = $known($id, (string) $row['source'], $key);
                if ($value !== '') $fromKnown++;
                $todo[] = ['i' => $index, 'target' => (string) ($registry[$key]['translate'] ?? $code), 'known' => $value];
                $fields++;
            }
            $rows[] = ['source' => (string) $row['source'], 'values' => $values, 'todo' => $todo];
        }
        if ($rows === []) continue;
        $label = trim((string) ($database[$id]['bahasa']['id']['lokasi'] ?? '')) ?: $id;
        $locations[] = ['id' => $id, 'label' => $label, 'missing' => $missing, 'rows' => $rows];
    }
    usort($locations, static fn(array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
    atRespond(200, ['success' => true, 'tours' => count($audits), 'fields' => $fields, 'known' => $fromKnown, 'locations' => $locations]);
} catch (Throwable $error) {
    atRespond(500, ['success' => false, 'message' => $error->getMessage()]);
}
