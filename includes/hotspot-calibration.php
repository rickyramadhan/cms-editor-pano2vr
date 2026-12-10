<?php
declare(strict_types=1);

/**
 * Kalibrasi Hotspot (tab CMS "Kalibrasi Hotspot"): menyimpan posisi baru hotspot hasil mesin ukur di sisi browser
 * (assets/js/hotspot-calibration-engine.js, dijalankan di dalam tur sungguhan) dan mengurungkannya.
 *
 * Sumber posisi tiap jenis hotspot:
 *   hotspot    -> <hotspot pan tilt> di pano.xml tur (hotspot darat, drone, drone ke darat); dicatat juga ke memori pano.xml (pano-memory.php)
 *                 supaya bisa dipulihkan bila tur di-export ulang dari Pano2VR
 *   webelement -> <webelement pan tilt> di pano.xml (Objek Info); memori "Load Objek Info" (oi-restore.php) ikut diperbarui
 *   lokasi     -> links[<lokasi sumber>][i] (hotspot lokasi terdekat): sejak 9 Des 2026 di pano.xml tur (<gvnearby>), ditulis lewat lokasiStoreWrite
 *                 (cadangan + memori "Load Titik URL")
 * pano.xml dicadangkan dulu (data/backups, jenis "media"). Nilai lama tiap perpindahan dicatat di jurnal
 * data/hotspot-calibration/<tur>/last.json, sehingga "Urungkan" mengembalikan persis angka sebelumnya tanpa menimpa perubahan lain.
 * Tidak ada yang ditulis bila ada satu perpindahan yang tidak valid / tidak ditemukan sasarannya di pano.xml.
 */

require_once __DIR__ . '/pano-memory.php';
require_once __DIR__ . '/hotspot-load.php';   // hlUrlMap: tujuan hotspot dicatat bersama posisinya
require_once __DIR__ . '/oi-restore.php';
require_once __DIR__ . '/lokasi-url.php';

const HCAL_SOURCES = ['hotspot', 'webelement', 'lokasi', 'startview'];

/** pano.xml lokasi (folder tur berisi skin.js + pano.xml yang namanya sama dengan id lokasi), sama dengan save-pano.php. */
function hcFindPano(string $projectRoot, string $locationId): ?string
{
    foreach (new DirectoryIterator($projectRoot) as $entry) {
        if (!$entry->isDir() || $entry->isDot()) continue;
        $skinFile = $entry->getPathname() . '/skin.js';
        $candidate = $entry->getPathname() . '/pano.xml';
        if (!is_file($skinFile) || !is_file($candidate)) continue;
        if (strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $entry->getFilename())) === $locationId) return $candidate;
    }
    return null;
}

function hcStoreBase(): string
{
    return defined('HCAL_STORE_BASE') ? rtrim((string) HCAL_STORE_BASE, '/\\') : str_replace('\\', '/', dirname(__DIR__)) . '/data/hotspot-calibration';
}

/** Jurnal terakhir tur ini: data/hotspot-calibration/<jalur tur relatif htdocs>/<name>.json (pola sama dengan memori URL Lokasi). */
function hcJournalFile(string $tourDir, string $name = 'last'): string
{
    $safe = preg_replace('/[^a-z0-9_-]/i', '', $name) ?: 'last';
    $src = rtrim(str_replace('\\', '/', $tourDir), '/');
    $real = @realpath($src);
    if ($real !== false) $src = rtrim(str_replace('\\', '/', $real), '/');
    $htdocs = str_replace('\\', '/', dirname(dirname(__DIR__)));
    $rel = stripos($src . '/', $htdocs . '/') === 0 ? trim(substr($src, strlen($htdocs)), '/') : 'luar-htdocs/' . substr(sha1($src), 0, 10) . '-' . basename($src);
    return hcStoreBase() . '/' . (string) preg_replace('~[^A-Za-z0-9._/-]~', '_', $rel) . '/' . $safe . '.json';
}

function hcJournalRead(string $tourDir, string $name = 'last'): ?array
{
    $file = hcJournalFile($tourDir, $name);
    if (!is_file($file)) return null;
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) && is_array($data['moves'] ?? null) && $data['moves'] !== [] ? $data : null;
}

/** Ringkasan jurnal untuk tombol "Urungkan": ['time' => iso, 'count' => n] atau null. */
function hcJournalSummary(string $tourDir, string $name = 'last'): ?array
{
    $journal = hcJournalRead($tourDir, $name);
    return $journal === null ? null : ['time' => (string) ($journal['time'] ?? ''), 'count' => count($journal['moves'])];
}

function hcJournalWrite(string $tourDir, array $journal, string $name = 'last'): void
{
    $file = hcJournalFile($tourDir, $name);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder jurnal kalibrasi gagal dibuat.');
    $guard = hcStoreBase() . '/.htaccess';
    if (!is_file($guard)) @file_put_contents($guard, "Require all denied\nDeny from all\n");
    if (file_put_contents($file, json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) throw new RuntimeException('Jurnal kalibrasi gagal disimpan.');
}

/** Rapikan + validasi kiriman dari CMS; melempar RuntimeException berpesan Indonesia bila ada yang tidak valid. */
function hcNormalizeMoves(array $in): array
{
    $out = [];
    foreach (array_slice($in, 0, 800) as $index => $m) {
        $nomor = (int) $index + 1;
        if (!is_array($m)) throw new RuntimeException('Perpindahan #' . $nomor . ' tidak valid.');
        $source = (string) ($m['source'] ?? '');
        if (!in_array($source, HCAL_SOURCES, true)) throw new RuntimeException('Jenis hotspot perpindahan #' . $nomor . ' tidak dikenal.');
        if (!isset($m['pan'], $m['tilt']) || !is_numeric($m['pan']) || !is_numeric($m['tilt'])) throw new RuntimeException('Posisi perpindahan #' . $nomor . ' bukan angka.');
        $pan = (float) $m['pan']; $tilt = (float) $m['tilt'];
        if (!is_finite($pan) || !is_finite($tilt) || abs($pan) > 3600 || $tilt < -90 || $tilt > 90) throw new RuntimeException('Posisi perpindahan #' . $nomor . ' di luar batas.');
        $row = ['source' => $source, 'pan' => $pan, 'tilt' => $tilt, 'label' => mb_substr(trim(strip_tags((string) ($m['label'] ?? ''))), 0, 120), 'kind' => preg_replace('/[^a-z]/', '', strtolower((string) ($m['kind'] ?? '')))];
        if ($source === 'hotspot' && isset($m['size']) && $m['size'] !== null && $m['size'] !== '') {
            if (!is_numeric($m['size'])) throw new RuntimeException('Ukuran hotspot perpindahan #' . $nomor . ' bukan angka.');
            $sz = (int) round((float) $m['size']);
            if ($sz < PANO_SIZE_MIN || $sz > PANO_SIZE_MAX) throw new RuntimeException('Ukuran hotspot perpindahan #' . $nomor . ' harus ' . PANO_SIZE_MIN . '–' . PANO_SIZE_MAX . '%.');
            $row['size'] = $sz;
        }
        if ($source === 'hotspot' && array_key_exists('target', $m)) {
            $tg = trim((string) ($m['target'] ?? ''));
            if ($tg !== '' && !preg_match('/^-?\d+(?:\.\d+)?\/-?\d+(?:\.\d+)?\/\d+(?:\.\d+)?$/D', $tg)) {
                throw new RuntimeException('Target arah tiba perpindahan #' . $nomor . ' tidak valid.');
            }
            $row['target'] = $tg;
        }
        if ($source === 'hotspot' && array_key_exists('title', $m)) {
            $tt = trim(strip_tags((string) ($m['title'] ?? '')));
            $tt = (string) (preg_replace('/\s+/u', ' ', $tt) ?? $tt);
            if ($tt === '' || mb_strlen($tt) > 120) throw new RuntimeException('Judul hotspot perpindahan #' . $nomor . ' tidak valid.');
            $row['title'] = $tt;
        }
        if ($source === 'startview') {
            if (!isset($m['fov']) || !is_numeric($m['fov'])) throw new RuntimeException('FoV tampilan awal #' . $nomor . ' bukan angka.');
            $fov = (float) $m['fov'];
            if (!is_finite($fov) || $fov < 30 || $fov > 160) throw new RuntimeException('FoV tampilan awal #' . $nomor . ' di luar batas (30–160).');
            $row['fov'] = round($fov, 1);
        }
        if (!empty($m['clear'])) $row['clear'] = true;   // hanya dipakai urungkan: hapus pan/tilt (posisi bawaan) bila sebelumnya tidak tersimpan
        if ($source === 'lokasi') {
            $row['sourceSlug'] = lokasiCleanId($m['sourceSlug'] ?? '');
            $row['id'] = lokasiCleanId($m['id'] ?? '');
            if ($row['sourceSlug'] === '' || $row['id'] === '') throw new RuntimeException('Lokasi perpindahan #' . $nomor . ' tidak valid.');
        } else {
            $row['scene'] = trim((string) ($m['scene'] ?? ''));
            $row['id'] = trim((string) ($m['id'] ?? ''));
            foreach (['scene', 'id'] as $field) if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $row[$field])) throw new RuntimeException('Node atau ID hotspot perpindahan #' . $nomor . ' tidak valid.');
        }
        $out[] = $row;
    }
    if ($out === []) throw new RuntimeException('Tidak ada perubahan untuk diterapkan.');
    return $out;
}

function hcLiteral(string $value): string
{
    if (!str_contains($value, "'")) return "'" . $value . "'";
    if (!str_contains($value, '"')) return '"' . $value . '"';
    return "concat('" . str_replace("'", "',\"'\",'", $value) . "')";
}

function hcFmt(float $value): string
{
    return number_format($value, 3, '.', '');
}

function hcSame(float $a, float $b): bool
{
    return abs($a - $b) <= 0.0005;
}

/**
 * Terapkan perpindahan. $recordJournal=false dipakai urungkan. Mengembalikan ['applied' => n, 'missing' => [...], 'journal' => [...]].
 * Semua sasaran diperiksa dulu; bila ada yang tidak ditemukan, tidak ada yang ditulis (melempar RuntimeException).
 */
function hcApply(string $projectRoot, string $assetsRoot, string $locationId, array $moves, bool $recordJournal = true, string $journalName = 'last'): array
{
    $moves = hcNormalizeMoves($moves);
    $panoFile = hcFindPano($projectRoot, $locationId);
    if ($panoFile === null) throw new RuntimeException('pano.xml lokasi tidak ditemukan.');
    $tourDir = dirname($panoFile);
    $panoMoves = array_values(array_filter($moves, static fn(array $m): bool => $m['source'] !== 'lokasi'));
    $lokasiMoves = array_values(array_filter($moves, static fn(array $m): bool => $m['source'] === 'lokasi'));
    $journal = []; $missing = [];

    // ---- siapkan perubahan pano.xml di DOM (belum disimpan)
    $dom = null; $xmlBefore = '';
    if ($panoMoves !== []) {
        $xmlBefore = (string) file_get_contents($panoFile);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = true;
        if (!@$dom->loadXML($xmlBefore)) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
        $xpath = new DOMXPath($dom);
        foreach ($panoMoves as $m) {
            if ($m['source'] === 'startview') {
                $view = $xpath->query('//panorama[@id=' . hcLiteral($m['scene']) . ']/view')?->item(0);
                $st = $view instanceof DOMElement ? $xpath->query('./start', $view)?->item(0) : null;
                if (!$st instanceof DOMElement) { $missing[] = $m['scene'] . '/start'; continue; }
                $fromPan = (float) $st->getAttribute('pan');
                $fromTilt = (float) $st->getAttribute('tilt');
                $fromFov = (float) $st->getAttribute('fov');
                if (hcSame($fromPan, $m['pan']) && hcSame($fromTilt, $m['tilt']) && hcSame($fromFov, $m['fov'])) continue;
                $st->setAttribute('pan', number_format($m['pan'], 1, '.', ''));
                $st->setAttribute('tilt', number_format($m['tilt'], 1, '.', ''));
                $st->setAttribute('fov', number_format($m['fov'], 1, '.', ''));
                $mx = $xpath->query('./max', $view)?->item(0);
                if ($mx instanceof DOMElement && (float) $mx->getAttribute('fov') < max(140.0, $m['fov'])) {
                    $mx->setAttribute('fov', (string) max(140, (int) ceil($m['fov'])));
                }
                $journal[] = ['source' => 'startview', 'scene' => $m['scene'], 'id' => 'start', 'label' => $m['label'], 'kind' => 'view', 'from' => ['pan' => $fromPan, 'tilt' => $fromTilt, 'fov' => $fromFov], 'to' => ['pan' => $m['pan'], 'tilt' => $m['tilt'], 'fov' => $m['fov']]];
                continue;
            }
            $tag = $m['source'] === 'hotspot' ? 'hotspot' : 'webelement';
            $element = $xpath->query('//panorama[@id=' . hcLiteral($m['scene']) . ']//' . $tag . '[@id=' . hcLiteral($m['id']) . ']')?->item(0);
            if (!$element instanceof DOMElement) { $missing[] = $m['scene'] . '/' . $m['id']; continue; }
            $fromPan = (float) $element->getAttribute('pan'); $fromTilt = (float) $element->getAttribute('tilt');
            $wantSize = ($m['source'] === 'hotspot' && isset($m['size']) && panoHotspotCanSize($element)) ? (int) $m['size'] : null;
            $fromSize = $wantSize !== null ? panoHotspotSize($element) : null;
            $hasTarget = $m['source'] === 'hotspot' && array_key_exists('target', $m);
            $fromTarget = $hasTarget ? trim($element->getAttribute('target')) : null;
            $hasTitle = $m['source'] === 'hotspot' && array_key_exists('title', $m);
            $fromTitle = $hasTitle ? $element->getAttribute('title') : null;

            $posChanged = !hcSame($fromPan, $m['pan']) || !hcSame($fromTilt, $m['tilt']);
            $sizeChanged = $wantSize !== null && $fromSize !== $wantSize;
            $targetChanged = $hasTarget && $fromTarget !== $m['target'];
            $titleChanged = $hasTitle && $fromTitle !== $m['title'];
            if (!$posChanged && !$sizeChanged && !$targetChanged && !$titleChanged) continue;   // tidak berubah

            if ($posChanged) {
                $element->setAttribute('pan', hcFmt($m['pan']));
                $element->setAttribute('tilt', hcFmt($m['tilt']));
            }
            if ($sizeChanged) panoHotspotSetSize($element, $wantSize);
            if ($targetChanged) {
                if ($m['target'] === '') $element->removeAttribute('target');
                else $element->setAttribute('target', $m['target']);
            }
            if ($titleChanged) $element->setAttribute('title', $m['title']);

            $entry = ['source' => $m['source'], 'scene' => $m['scene'], 'id' => $m['id'], 'label' => $m['label'], 'kind' => $m['kind'], 'from' => ['pan' => $fromPan, 'tilt' => $fromTilt], 'to' => ['pan' => $m['pan'], 'tilt' => $m['tilt']]];
            if ($sizeChanged) { $entry['from']['size'] = $fromSize; $entry['to']['size'] = $wantSize; }
            if ($targetChanged) { $entry['from']['target'] = $fromTarget; $entry['to']['target'] = $m['target']; }
            if ($titleChanged) { $entry['from']['title'] = $fromTitle; $entry['to']['title'] = $m['title']; }
            $journal[] = $entry;
        }
    }

    // ---- siapkan perubahan hotspot lokasi terdekat (divalidasi penuh sebelum apa pun ditulis)
    $newDb = null;
    if ($lokasiMoves !== []) {
        $db = lokasiStoreRead($projectRoot, $assetsRoot);
        foreach ($lokasiMoves as $m) {
            $found = false;
            foreach ((array) ($db['links'][$m['sourceSlug']] ?? []) as $k => $link) {
                if (!is_array($link) || ($link['to'] ?? '') !== $m['id']) continue;
                $found = true;
                $had = isset($link['pan'], $link['tilt']) && is_numeric($link['pan']) && is_numeric($link['tilt']);
                $fromPan = $had ? (float) $link['pan'] : null; $fromTilt = $had ? (float) $link['tilt'] : null;
                if (!empty($m['clear'])) { unset($db['links'][$m['sourceSlug']][$k]['pan'], $db['links'][$m['sourceSlug']][$k]['tilt']); $toPan = null; $toTilt = null; }
                else {
                    $toPan = hcWrapPan((float) $m['pan']); $toTilt = round((float) $m['tilt'], 2);
                    if ($had && hcSame($fromPan, $toPan) && hcSame($fromTilt, $toTilt)) break;
                    $db['links'][$m['sourceSlug']][$k]['pan'] = $toPan; $db['links'][$m['sourceSlug']][$k]['tilt'] = $toTilt;
                }
                $journal[] = ['source' => 'lokasi', 'sourceSlug' => $m['sourceSlug'], 'id' => $m['id'], 'label' => $m['label'], 'kind' => $m['kind'], 'from' => $had ? ['pan' => $fromPan, 'tilt' => $fromTilt] : null, 'to' => $toPan === null ? null : ['pan' => $toPan, 'tilt' => $toTilt]];
                break;
            }
            if (!$found) $missing[] = $m['sourceSlug'] . ' → ' . $m['id'];
        }
        $newDb = lokasiDbNormalize($db);
    }
    if ($missing !== []) throw new RuntimeException('Hotspot tidak ditemukan di data tur (mungkin tur sudah di-export ulang): ' . implode(', ', array_slice($missing, 0, 6)) . (count($missing) > 6 ? ' dan ' . (count($missing) - 6) . ' lainnya' : '') . '. Tidak ada yang diubah; jalankan kalibrasi lagi.');
    if ($journal === []) return ['applied' => 0, 'missing' => [], 'journal' => []];

    // ---- tulis: pano.xml (dengan cadangan), lalu hotspot lokasi terdekat (lokasiStoreWrite memuat ulang pano.xml dari disk: cadangan + memori sendiri)
    if ($dom instanceof DOMDocument && array_filter($journal, static fn(array $j): bool => $j['source'] !== 'lokasi') !== []) {
        $backupDirectory = cmsBackupEnsure($tourDir, 'media');
        if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0775, true) && !is_dir($backupDirectory)) throw new RuntimeException('Folder cadangan pano.xml gagal dibuat.');
        if (!copy($panoFile, $backupDirectory . '/pano-before-calibration-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
        $xml = $dom->saveXML();
        if ($xml === false || file_put_contents($panoFile, $xml, LOCK_EX) === false) throw new RuntimeException('pano.xml gagal disimpan.');
        try { hcRemember($tourDir, $xmlBefore, $xml, $journal); } catch (Throwable) { /* memori hanya cadangan pemulihan; gagal mencatat tidak membatalkan simpan */ }
    }
    if ($newDb !== null && array_filter($journal, static fn(array $j): bool => $j['source'] === 'lokasi') !== []) lokasiStoreWrite($projectRoot, $assetsRoot, $newDb);

    if ($recordJournal) hcJournalWrite($tourDir, ['version' => 1, 'time' => date('c'), 'location' => $locationId, 'moves' => $journal], $journalName);
    else { $file = hcJournalFile($tourDir, $journalName); if (is_file($file)) @unlink($file); }
    return ['applied' => count($journal), 'missing' => [], 'journal' => $journal];
}

function hcWrapPan(float $pan): float
{
    $wrapped = fmod(fmod($pan + 180.0, 360.0) + 360.0, 360.0) - 180.0;
    return round($wrapped, 2);
}

/** Catat ke memori pano.xml (hotspot pan/tilt) dan memori Load Objek Info (posisi pin), agar sisa export ulang bisa dipulihkan. */
function hcRemember(string $tourDir, string $xmlBefore, string $xmlAfter, array $journal): void
{
    $edits = [];
    $urls = array_filter($journal, static fn(array $j): bool => $j['source'] === 'hotspot') !== [] ? hlUrlMap($xmlAfter) : [];   // ref = tujuan hotspot saat posisi dicatat (pengaman tombol Load Hotspot)
    foreach ($journal as $j) if ($j['source'] === 'hotspot') {
        $key = $j['scene'] . '|' . $j['id'];
        $edits[$key] = ['pan' => hcFmt((float) $j['to']['pan']), 'tilt' => hcFmt((float) $j['to']['tilt']), 'ref' => (string) ($urls[$key] ?? '')];
        if (isset($j['to']['size'])) $edits[$key]['size'] = ((int) $j['to']['size']) === 100 ? '' : (string) ((int) $j['to']['size']);
        if (array_key_exists('target', $j['to'])) $edits[$key]['target'] = (string) $j['to']['target'];
        if (array_key_exists('title', $j['to'])) $edits[$key]['title'] = (string) $j['to']['title'];
    }
    if ($edits !== []) panoMemoryRecord($tourDir, ['hotspots' => $edits]);
    if (array_filter($journal, static fn(array $j): bool => $j['source'] === 'webelement') === []) return;
    $public = [];
    if (preg_match_all('/<panorama\b[^>]*\bid="([^"]+)"[^>]*>(.*?)<\/panorama>/is', $xmlAfter, $panoramas, PREG_SET_ORDER)) {
        foreach ($panoramas as $panorama) {
            $value = $panorama[1];
            if (preg_match('/<userdata\s+([^>]*)\/>/i', $panorama[2], $userdata)) { $a = oiRestoreAttributes($userdata[1]); $value = trim((string) ($a['customnodeid'] ?? '')) ?: (trim((string) ($a['nodeid'] ?? '')) ?: $panorama[1]); }
            $public[strtolower($panorama[1])] = $value;
        }
    }
    oiRestoreMemoryRemember($tourDir, array_keys(oiRestoreParseElements($xmlBefore)), array_values(oiRestoreParseElements($xmlAfter)), $public);
}

/** Urungkan kalibrasi terakhir: kembalikan angka lama dari jurnal. */
function hcUndo(string $projectRoot, string $assetsRoot, string $locationId, string $journalName = 'last'): array
{
    $panoFile = hcFindPano($projectRoot, $locationId);
    if ($panoFile === null) throw new RuntimeException('pano.xml lokasi tidak ditemukan.');
    $journal = hcJournalRead(dirname($panoFile), $journalName);
    if ($journal === null) throw new RuntimeException('Belum ada kalibrasi yang bisa diurungkan untuk lokasi ini.');
    $back = [];
    foreach ($journal['moves'] as $j) {
        $row = ['source' => $j['source'], 'label' => $j['label'] ?? '', 'kind' => $j['kind'] ?? '', 'id' => $j['id']];
        if ($j['source'] === 'lokasi') $row['sourceSlug'] = $j['sourceSlug'];
        else $row['scene'] = $j['scene'];
        if (is_array($j['from'] ?? null)) {
            $row['pan'] = $j['from']['pan'];
            $row['tilt'] = $j['from']['tilt'];
            if (isset($j['from']['size'])) $row['size'] = (int) $j['from']['size'];
            if (isset($j['from']['fov'])) $row['fov'] = (float) $j['from']['fov'];
            if (array_key_exists('target', $j['from'])) $row['target'] = (string) $j['from']['target'];
            if (array_key_exists('title', $j['from'])) $row['title'] = (string) $j['from']['title'];
        } else {
            $row['pan'] = 0; $row['tilt'] = 0; $row['clear'] = true;
        }
        $back[] = $row;
    }
    return hcApply($projectRoot, $assetsRoot, $locationId, $back, false, $journalName);
}
