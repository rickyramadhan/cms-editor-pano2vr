<?php
/**
 * Ganti ID lokasi (tab Data › ID lokasi).
 *
 * ID lokasi = nama folder tur = kunci data di banyak tempat (tur memakai nama foldernya di alamat untuk mencari datanya sendiri).
 * Mengganti ID hanya di global-database.js membuat data tersimpan sebagai lokasi lain yang tidak terhubung ke tur, jadi
 * locRename() memindahkan SEMUA yang dikenali CMS ke ID baru, lalu index.php menulis data lokasinya dengan ID baru.
 *
 * Urutan: periksa semua tujuan dulu (LocRenameBlocked = belum ada yang diubah) → ganti nama folder tur (gagal = berhenti) →
 * sisanya dipindah satu per satu; yang gagal dicatat sebagai peringatan dan tidak membatalkan yang lain.
 * Berkas teks yang disunting dicadangkan dulu ke data/backups/<jalur>/ganti-id-backups.
 */
declare(strict_types=1);

// Tanpa penjaga function_exists: fungsi di berkas ini di-hoist PHP, jadi penjaga semacam itu selalu kembali sebelum require di bawahnya berjalan.
require_once __DIR__ . '/backup-store.php';

final class LocRenameBlocked extends RuntimeException {}

/** Jalur relatif htdocs yang dipakai data/<jenis>/<jalur> (sama dengan cmsBackupPathFor, panoMemoryFile, hcJournalFile, pbStore). */
function locRenameRel(string $dir): string
{
    $src = rtrim(str_replace('\\', '/', $dir), '/');
    $real = @realpath($src);
    if ($real !== false) $src = rtrim(str_replace('\\', '/', $real), '/');
    $htdocs = str_replace('\\', '/', dirname(dirname(__DIR__)));
    $rel = stripos($src . '/', $htdocs . '/') === 0 ? trim(substr($src, strlen($htdocs)), '/') : 'luar-htdocs/' . substr(sha1($src), 0, 10) . '-' . basename($src);
    return (string) preg_replace('~[^A-Za-z0-9._/-]~', '_', $rel);
}

/** Folder penyimpanan CMS yang isinya mengikuti jalur folder tur (data/<jenis>/<jalur tur>). */
function locRenameStores(): array
{
    $data = str_replace('\\', '/', dirname(__DIR__)) . '/data';
    return [
        'cadangan' => cmsBackupBase(),
        'memori pano.xml' => $data . '/pano-memory',
        'jurnal Kalibrasi Hotspot' => defined('HCAL_STORE_BASE') ? rtrim(str_replace('\\', '/', (string) HCAL_STORE_BASE), '/') : $data . '/hotspot-calibration',
        'Blur privasi' => (function_exists('cmsDataDir') ? cmsDataDir() : $data) . '/panorama-blur',
    ];
}

function locRenameSame(string $a, string $b): bool
{
    $ra = @realpath($a); $rb = @realpath($b);
    return strcasecmp(str_replace('\\', '/', $ra !== false ? $ra : $a), str_replace('\\', '/', $rb !== false ? $rb : $b)) === 0;
}

/** Pindahkan folder/berkas. false bila sumber tidak ada; peringatan bila tujuan sudah ada atau gagal. */
function locRenameMove(string $from, string $to, string $label, array &$out): bool
{
    if (!file_exists($from)) return false;
    $caseOnly = file_exists($to) && locRenameSame($from, $to);
    if (file_exists($to) && !$caseOnly) { $out['warnings'][] = $label . ': tujuan sudah ada (' . $to . '), isi lama tetap di ' . $from; return false; }
    if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0775, true) && !is_dir(dirname($to))) { $out['warnings'][] = $label . ': folder tujuan gagal dibuat (' . dirname($to) . ')'; return false; }
    $ok = $caseOnly ? (@rename($from, $from . '.ganti-id') && @rename($from . '.ganti-id', $to)) : @rename($from, $to);
    if (!$ok) { $out['warnings'][] = $label . ': gagal dipindah dari ' . $from . ' (sedang dipakai program lain?)'; return false; }
    $out['done'][] = $label;
    return true;
}

/** Sunting berkas teks dengan daftar [pola regex, pengganti]; cadangan dulu. Mengembalikan jumlah penggantian. */
function locRenameEditText(string $file, array $rules, string $label, array &$out): int
{
    if (!is_file($file)) return 0;
    $text = @file_get_contents($file);
    if ($text === false) { $out['warnings'][] = $label . ': tidak dapat dibaca'; return 0; }
    $next = $text; $count = 0;
    foreach ($rules as [$pattern, $replacement]) {
        $r = preg_replace($pattern, $replacement, $next, -1, $n);
        if ($r === null) continue;
        $next = $r; $count += $n;
    }
    if ($count === 0 || $next === $text) return 0;
    try {
        $backup = cmsBackupEnsure(dirname($file), 'ganti-id');
        @copy($file, $backup . '/' . basename($file) . '-' . date('Ymd-His'));
    } catch (Throwable) { /* tanpa cadangan tetap lanjut: perubahan hanya mengganti ID */ }
    if (file_put_contents($file, $next, LOCK_EX) === false) { $out['warnings'][] = $label . ': gagal ditulis'; return 0; }
    $out['done'][] = $label;
    return $count;
}

/** Pengganti regex aman untuk ID (ID hanya huruf/angka/-/_ sehingga tidak ada karakter khusus). */
function locRenameRx(string $id): string
{
    return preg_quote($id, '~');
}

/** Pekerjaan latar yang masih berjalan untuk lokasi ini (Voice Over RTX, Blur privasi); dianggap selesai bila lebih dari 3 jam. */
function locRenameBusy(string $old, string $tourDir): ?string
{
    $data = str_replace('\\', '/', dirname(__DIR__)) . '/data';
    $fresh = static fn(array $j): bool => (float) ($j['created'] ?? 0) > microtime(true) - 3 * 3600;
    foreach (glob($data . '/vo-rtx/jobs/*.json') ?: [] as $file) {
        $j = json_decode((string) @file_get_contents($file), true);
        if (is_array($j) && ($j['location'] ?? '') === $old && in_array($j['state'] ?? '', ['queued', 'waiting', 'running', 'starting'], true) && $fresh($j)) return 'Voice Over RTX masih membuat suara untuk lokasi ini';
    }
    $blurJobs = (function_exists('cmsDataDir') ? cmsDataDir() : $data) . '/panorama-blur/jobs';
    foreach (glob($blurJobs . '/*.json') ?: [] as $file) {
        $j = json_decode((string) @file_get_contents($file), true);
        if (is_array($j) && in_array($j['state'] ?? '', ['queued', 'waiting', 'running'], true) && $fresh($j) && locRenameSame((string) ($j['tour'] ?? ''), $tourDir)) return 'Blur privasi masih berjalan di tur ini';
    }
    return null;
}

/**
 * @param array $ctx projectRoot, assetsBaseRoot, assetsRoot (assets/main-loader), project (projects.json), tourPath (relatif projectRoot, dari scanTourDirectories)
 * @return array{done: list<string>, warnings: list<string>, manual: list<string>, tourPath: string}
 * @throws LocRenameBlocked bila belum ada yang diubah (tujuan sudah ada, pekerjaan latar berjalan, folder tur terkunci)
 */
function locRename(array $ctx, string $old, string $new): array
{
    $out = ['done' => [], 'warnings' => [], 'manual' => [], 'tourPath' => (string) $ctx['tourPath']];
    if ($old === $new) return $out;
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $new)) throw new LocRenameBlocked('ID baru hanya boleh huruf, angka, - dan _.');

    $projectRoot = rtrim(str_replace('\\', '/', (string) $ctx['projectRoot']), '/');
    $assetsBase = rtrim(str_replace('\\', '/', (string) $ctx['assetsBaseRoot']), '/');
    $assetsRoot = rtrim(str_replace('\\', '/', (string) $ctx['assetsRoot']), '/');
    $project = (array) $ctx['project'];
    $tourPath = trim(str_replace('\\', '/', (string) $ctx['tourPath']), '/');
    $parentPath = str_contains($tourPath, '/') ? substr($tourPath, 0, strrpos($tourPath, '/')) . '/' : '';
    $oldTour = $projectRoot . '/' . $tourPath;
    $newTour = $projectRoot . '/' . $parentPath . $new;
    $out['tourPath'] = $parentPath . $new;

    // proyek Pano2VR sumber: <induk>/<nama folder project>-proj/<tur>/project.p2vr (pola sama dengan hotspotConnectSources)
    $projParent = dirname($oldTour);
    $oldProj = dirname($projParent) . '/' . basename($projParent) . '-proj/' . $old;
    $newProj = dirname($projParent) . '/' . basename($projParent) . '-proj/' . $new;

    $kit = null;
    try {
        if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
        require_once dirname(__DIR__) . '/smart-hub.php';
        $st = shSettings($project);
        $kit = ['source' => $st['path'], 'wil' => $st['wilayah'], 'deployed' => shDeployedKitDir($project, $st)];
    } catch (Throwable) { $kit = null; }
    $kitRoots = $kit ? array_values(array_filter([$kit['source'], $kit['deployed']])) : [];

    // ---------- periksa dulu: belum ada yang diubah bila salah satu gagal ----------
    if (!is_dir($oldTour)) throw new LocRenameBlocked('Folder tur ' . $tourPath . ' tidak ditemukan.');
    $caseOnly = strcasecmp($old, $new) === 0;
    if (!$caseOnly && file_exists($newTour)) throw new LocRenameBlocked('Folder tur "' . $parentPath . $new . '" sudah ada. Pilih ID lain.');
    if (($busy = locRenameBusy($old, $oldTour)) !== null) throw new LocRenameBlocked($busy . '. Tunggu sampai selesai, lalu simpan lagi.');
    $pairs = [['proyek Pano2VR', $oldProj, $newProj], ['Voice Over', $assetsBase . '/audio/' . $old, $assetsBase . '/audio/' . $new], ['AI Guide', $projectRoot . '/govirtual-ai/tours/' . $old, $projectRoot . '/govirtual-ai/tours/' . $new]];
    foreach ($kitRoots as $root) $pairs[] = ['paket Smart Kit', $root . '/packs/' . $kit['wil'] . '/' . $old, $root . '/packs/' . $kit['wil'] . '/' . $new];
    foreach ($pairs as [$label, $from, $to]) {
        if (!$caseOnly && file_exists($from) && file_exists($to)) throw new LocRenameBlocked($label . ' untuk ID "' . $new . '" sudah ada (' . $to . '). Pilih ID lain atau pindahkan folder itu dulu.');
    }

    // ---------- 1. folder tur (wajib berhasil) ----------
    $oldRels = ['tur' => locRenameRel($oldTour), 'audio' => locRenameRel($assetsBase . '/audio/' . $old), 'proj' => locRenameRel($oldProj)];
    $ok = $caseOnly ? (@rename($oldTour, $oldTour . '.ganti-id') && @rename($oldTour . '.ganti-id', $newTour)) : @rename($oldTour, $newTour);
    if (!$ok) throw new LocRenameBlocked('Folder tur "' . $tourPath . '" tidak bisa diganti nama, kemungkinan sedang dibuka program lain (Pano2VR, File Explorer, pemutar video). Tutup programnya lalu simpan lagi.');
    $out['done'][] = 'folder tur';
    $newRel = locRenameRel($newTour);
    $q = locRenameRx($old);

    // Sesudah folder tur berganti nama, tiap langkah berdiri sendiri: kegagalannya menjadi peringatan dan langkah lain tetap berjalan.
    $stores = locRenameStores();

    // ---------- 2. penyimpanan CMS yang mengikuti jalur tur (sebelum menyunting apa pun, karena cadangan suntingan ditulis ke jalur baru) ----------
    try {
    foreach ($stores as $label => $base) locRenameMove($base . '/' . $oldRels['tur'], $base . '/' . $newRel, $label, $out);

    // index.html tur: paket Smart Kit (?pack=<wilayah>/<id>), AI Guide (tours/<id>/, tourId)
    locRenameEditText($newTour . '/index.html', [
        ['~(pack=[A-Za-z0-9_-]+/)' . $q . '(?=[&"\'\s])~', '${1}' . $new],
        ['~(/tours/)' . $q . '(/)~', '${1}' . $new . '${2}'],
        ['~(tourId\s*:\s*["\'])' . $q . '(["\'])~', '${1}' . $new . '${2}'],
    ], 'index.html tur', $out);
    $pathPairs = [];
    foreach ($stores as $base) $pathPairs[] = [$base . '/' . $oldRels['tur'] . '/', $base . '/' . $newRel . '/'];
    $pathPairs[] = [str_replace('\\', '/', $oldTour) . '/', str_replace('\\', '/', $newTour) . '/'];
    $fixPaths = static function ($value) use (&$fixPaths, $pathPairs) {
        if (is_array($value)) { foreach ($value as $k => $v) $value[$k] = $fixPaths($v); return $value; }
        if (!is_string($value)) return $value;
        foreach ($pathPairs as [$a, $b]) {
            $value = str_ireplace([$a, str_replace('/', '\\', $a)], [$b, str_replace('/', '\\', $b)], $value);
        }
        return $value;
    };
    // jurnal Blur (jalur cadangan tile asli ada di dalamnya)
    $blurJournal = $stores['Blur privasi'] . '/' . $newRel . '/journal.json';
    if (is_file($blurJournal)) {
        $j = json_decode((string) file_get_contents($blurJournal), true);
        if (is_array($j)) {
            $fixed = $fixPaths($j);
            if ($fixed !== $j) file_put_contents($blurJournal, json_encode($fixed, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
    }
    // jurnal Kalibrasi Hotspot: lokasi ini sendiri + tujuan "lokasi terdekat" di jurnal tur lain
    $calBase = $stores['jurnal Kalibrasi Hotspot'];
    if (is_dir($calBase)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($calBase, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getFilename() !== 'last.json') continue;
            $j = json_decode((string) file_get_contents($file->getPathname()), true);
            if (!is_array($j)) continue;
            $changed = false;
            if (($j['location'] ?? '') === $old) { $j['location'] = $new; $changed = true; }
            foreach ((array) ($j['moves'] ?? []) as $i => $m) {
                if (!is_array($m) || ($m['source'] ?? '') !== 'lokasi') continue;
                if (($m['sourceSlug'] ?? '') === $old) { $j['moves'][$i]['sourceSlug'] = $new; $changed = true; }
                if (($m['id'] ?? '') === $old) { $j['moves'][$i]['id'] = $new; $changed = true; }
            }
            if ($changed) file_put_contents($file->getPathname(), json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
    }
    } catch (Throwable $e) { $out['warnings'][] = 'data CMS tur: ' . $e->getMessage(); }

    // ---------- 3. Voice Over (+ cadangan suaranya) ----------
    try {
        if (locRenameMove($assetsBase . '/audio/' . $old, $assetsBase . '/audio/' . $new, 'Voice Over', $out)) {
            $newAudioRel = locRenameRel($assetsBase . '/audio/' . $new);
            locRenameMove(cmsBackupBase() . '/' . $oldRels['audio'], cmsBackupBase() . '/' . $newAudioRel, 'cadangan Voice Over', $out);
        }
    } catch (Throwable $e) { $out['warnings'][] = 'Voice Over: ' . $e->getMessage(); }

    // ---------- 4. data bersama di assets/main-loader ----------
    $oiFile = $assetsRoot . '/oi-database.js';
    if (is_file($oiFile)) {
        try {
            $oi = cmsReadJsObject($oiFile, 'TourDatabase');
            if (array_key_exists($old, $oi)) {
                if (array_key_exists($new, $oi)) $out['warnings'][] = 'Object Informasi: ID "' . $new . '" sudah punya data, data lama tetap di "' . $old . '"';
                else {
                    $next = [];
                    foreach ($oi as $k => $v) $next[$k === $old ? $new : $k] = $v;
                    $backup = cmsBackupEnsure(dirname($oiFile), 'database');
                    @copy($oiFile, $backup . '/oi-database-before-ganti-id-' . date('Ymd-His') . '.js');
                    cmsReplaceJsObject($oiFile, 'TourDatabase', $next);
                    $out['done'][] = 'Object Informasi';
                }
            }
        } catch (Throwable $e) { $out['warnings'][] = 'Object Informasi: ' . $e->getMessage(); }
    }

    try {
        require_once __DIR__ . '/lokasi-url.php';
        $lokFile = lokasiDbFile($assetsRoot);
        if (is_file($lokFile)) {
            $db = lokasiStoreRead($projectRoot, $assetsRoot);   // Daftar URL + hotspot tiap tur dari pano.xml (folder tur sudah berganti nama)
            $locations = []; $links = []; $changed = false;
            foreach ($db['locations'] as $k => $row) {
                if ((string) $k === $old && !isset($db['locations'][$new])) {
                    $url = (string) ($row['url'] ?? '');
                    if ($url !== '') $url = (string) preg_replace('~(^|/)' . $q . '(/?)$~', '${1}' . $new . '${2}', $url);
                    $row['url'] = $url;
                    $locations[$new] = $row; $changed = true;
                } else $locations[$k] = $row;
            }
            foreach ($db['links'] as $k => $list) {
                $key = ((string) $k === $old && isset($locations[$new]) && !isset($db['links'][$new])) ? $new : $k;
                if ($key !== $k) $changed = true;
                foreach ((array) $list as $i => $link) if (is_array($link) && ($link['to'] ?? '') === $old && isset($locations[$new])) { $list[$i]['to'] = $new; $changed = true; }
                $links[$key] = $list;
            }
            if ($changed) {
                lokasiStoreWrite($projectRoot, $assetsRoot, lokasiDbNormalize(['base' => $db['base'], 'locations' => $locations, 'links' => $links]));
                $out['done'][] = 'URL Lokasi / lokasi terdekat';
            }
        }
    } catch (Throwable $e) { $out['warnings'][] = 'URL Lokasi: ' . $e->getMessage(); }

    try {
        require_once __DIR__ . '/video360-hotspots.php';
        $hsFile = v360HsFile($assetsBase);
        if (is_file($hsFile)) {
            $raw = v360HsRead($hsFile);
            if (array_key_exists($old, $raw['spots'])) {
                if (array_key_exists($new, $raw['spots'])) $out['warnings'][] = 'Hotspot Video 360: ID "' . $new . '" sudah punya hotspot, yang lama tetap di "' . $old . '"';
                else {
                    $spots = [];
                    foreach ($raw['spots'] as $k => $v) $spots[(string) $k === $old ? $new : $k] = $v;
                    $raw['spots'] = $spots;
                    v360HsWrite($hsFile, $raw);
                    $out['done'][] = 'Hotspot Video 360';
                }
            }
        }
    } catch (Throwable $e) { $out['warnings'][] = 'Hotspot Video 360: ' . $e->getMessage(); }

    // ---------- 5. penanda CMS kecil ----------
    $projectId = (string) ($project['id'] ?? '');
    $data = str_replace('\\', '/', dirname(__DIR__)) . '/data';
    try {
    $safeFile = $data . '/oi-safe.json';
    if (is_file($safeFile)) {
        $all = json_decode((string) file_get_contents($safeFile), true);
        if (is_array($all) && isset($all[$projectId][$old]) && !isset($all[$projectId][$new])) {
            $all[$projectId][$new] = $all[$projectId][$old]; unset($all[$projectId][$old]);
            file_put_contents($safeFile, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
            $out['done'][] = 'tanda Object Informasi aman';
        }
    }
    $staleFile = (function_exists('cmsDataDir') ? cmsDataDir() : $data) . '/inspector-stale.json';
    $staleProject = cmsCleanKey($projectId);
    if (is_file($staleFile)) {
        $map = json_decode((string) file_get_contents($staleFile), true);
        if (is_array($map) && isset($map[$staleProject . '/' . $old])) {
            $map[$staleProject . '/' . $new] = $map[$staleProject . '/' . $old]; unset($map[$staleProject . '/' . $old]);
            @file_put_contents($staleFile, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
    }
    } catch (Throwable $e) { $out['warnings'][] = 'penanda CMS: ' . $e->getMessage(); }

    // ---------- 6. proyek Pano2VR sumber: folder + jalur export di project.p2vr ----------
    try {
    if (locRenameMove($oldProj, $newProj, 'proyek Pano2VR', $out)) {
        locRenameMove(cmsBackupBase() . '/' . $oldRels['proj'], cmsBackupBase() . '/' . locRenameRel($newProj), 'cadangan proyek Pano2VR', $out);
        $projFolder = preg_quote(basename($projParent), '~');
        // jalur keluaran (…/<project>/<id>/index.html) dan jalur foto di dalam folder proyek (…/<project>-proj/<id>/…), termasuk jalur lama dari komputer lain
        locRenameEditText($newProj . '/project.p2vr', [
            ['~(<filename>[^<]*[/\\\\]' . $projFolder . '[/\\\\])' . $q . '(?=[/\\\\])~i', '${1}' . $new],
            ['~(<filename>[^<]*[/\\\\]' . $projFolder . '-proj[/\\\\])' . $q . '(?=[/\\\\])~i', '${1}' . $new],
        ], 'jalur export di project.p2vr', $out);
        $out['manual'][] = 'Bila project.p2vr sedang terbuka di Pano2VR, tutup lalu buka lagi dari folder ' . $newProj . ' supaya export berikutnya masuk ke folder tur baru.';
    }
    } catch (Throwable $e) { $out['warnings'][] = 'proyek Pano2VR: ' . $e->getMessage(); }

    // ---------- 7. Smart Kit: paket lokasi, daftar tur wilayah, gambar informasi (sumber + salinan deploy) ----------
    foreach ($kitRoots as $root) {
        try {
        $wilDir = $root . '/packs/' . $kit['wil'];
        $where = locRenameSame($root, (string) $kit['source']) ? 'sumber' : 'tur';
        if (locRenameMove($wilDir . '/' . $old, $wilDir . '/' . $new, 'paket Smart Kit (' . $where . ')', $out)) {
            locRenameEditText($wilDir . '/' . $new . '/content.json', [
                ['~("(?:slug|hubSlug|id_lokasi)"\s*:\s*")' . $q . '(")~', '${1}' . $new . '${2}'],
                ['~(/informasi/)' . $q . '(\.[a-z0-9]+")~i', '${1}' . $new . '${2}'],
            ], 'content.json Smart Kit (' . $where . ')', $out);
            locRenameEditText($wilDir . '/' . $new . '/pack.json', [['~("tour"\s*:\s*"[^"]*[/\\\\])' . $q . '(")~', '${1}' . $new . '${2}']], 'pack.json Smart Kit (' . $where . ')', $out);
        }
        locRenameEditText($wilDir . '/_region.json', [['~("slug"\s*:\s*")' . $q . '(")~', '${1}' . $new . '${2}']], 'destinasi _region.json (' . $where . ')', $out);
        // daftar "tours": hanya isi larik itu yang diganti (nilai yang sama di tempat lain bisa jadi id node)
        $regionFile = $wilDir . '/_region.json';
        if (is_file($regionFile)) {
            $text = (string) file_get_contents($regionFile);
            $next = (string) preg_replace_callback('~"tours"\s*:\s*\[[^\]]*\]~', static fn(array $m): string => (string) preg_replace('~"' . $q . '"~', '"' . $new . '"', $m[0]), $text);
            if ($next !== $text) {
                try { @copy($regionFile, cmsBackupEnsure(dirname($regionFile), 'ganti-id') . '/_region.json-tours-' . date('Ymd-His')); } catch (Throwable) {}
                file_put_contents($regionFile, $next, LOCK_EX);
                $out['done'][] = 'daftar tur _region.json (' . $where . ')';
            }
        }
        locRenameEditText($wilDir . '/_sync.json', [['~("pilot"\s*:\s*")' . $q . '(")~', '${1}' . $new . '${2}']], '_sync.json (' . $where . ')', $out);
        foreach (glob($root . '/frontends/*/img/informasi/' . $old . '.*') ?: [] as $img) {
            locRenameMove($img, dirname($img) . '/' . $new . '.' . pathinfo($img, PATHINFO_EXTENSION), 'gambar informasi (' . $where . ')', $out);
        }
        } catch (Throwable $e) { $out['warnings'][] = 'Smart Kit: ' . $e->getMessage(); }
    }

    // ---------- 8. AI Guide (runtime yang sudah dipublikasikan) ----------
    try {
        if (locRenameMove($projectRoot . '/govirtual-ai/tours/' . $old, $projectRoot . '/govirtual-ai/tours/' . $new, 'AI Guide', $out)) {
            locRenameEditText($projectRoot . '/govirtual-ai/tours/' . $new . '/config/tour.json', [['~("tourId"\s*:\s*")' . $q . '(")~', '${1}' . $new . '${2}']], 'tour.json AI Guide', $out);
            $out['manual'][] = 'AI Guide: publikasikan ulang lokasi ini dari AI Hub supaya data panduannya memakai ID baru.';
        }
    } catch (Throwable $e) { $out['warnings'][] = 'AI Guide: ' . $e->getMessage(); }

    // ---------- 9. projects.json (template / lokasi baru) ----------
    try {
        if (function_exists('projectRegistry') && function_exists('writeProjectRegistry') && $projectId !== '') {
            $registry = projectRegistry();
            if (isset($registry[$projectId])) {
                $changed = false;
                if (($registry[$projectId]['template_tour'] ?? '') === $old) { $registry[$projectId]['template_tour'] = $new; $changed = true; }
                if (is_array($registry[$projectId]['new_locations'] ?? null)) {
                    foreach ($registry[$projectId]['new_locations'] as $i => $v) if ((string) $v === $old) { $registry[$projectId]['new_locations'][$i] = $new; $changed = true; }
                }
                if ($changed) { writeProjectRegistry($registry); $out['done'][] = 'pengaturan project'; }
            }
        }
    } catch (Throwable $e) { $out['warnings'][] = 'pengaturan project: ' . $e->getMessage(); }

    // ---------- 10. peta wilayah (maps-*) dan daftar sinkron folder besar GitGVT ----------
    try {
        foreach (glob($projectRoot . '/maps-*/index.html') ?: [] as $mapFile) {
            locRenameEditText($mapFile, [['~(\bvt\s*:\s*[\'"])' . $q . '([\'"])~', '${1}' . $new . '${2}']], 'peta ' . basename(dirname($mapFile)), $out);
        }
        locRenameEditText($projectRoot . '/.gitignore', [['~^(/?)' . $q . '(/)~m', '${1}' . $new . '${2}']], '.gitignore (folder besar)', $out);
        locRenameEditText($projectRoot . '/.syncfolders.json', [['~(")' . $q . '(/)~', '${1}' . $new . '${2}']], '.syncfolders.json', $out);
    } catch (Throwable $e) { $out['warnings'][] = 'peta / daftar sinkron: ' . $e->getMessage(); }

    // ---------- 11. yang tidak bisa diubah CMS: dicatat untuk dicek ----------
    try {
    $webview = $projectRoot . '/webview/json/data.json';
    if (is_file($webview) && preg_match('~"alias"\s*:\s*"' . $q . '"~', (string) file_get_contents($webview))) {
        $out['manual'][] = 'Webview MyAdm masih memakai alias "' . $old . '" (webview/json/data.json); ganti di MyAdm bila halaman itu harus mengikuti ID baru.';
    }
    $others = [];
    foreach (new DirectoryIterator($projectRoot) as $entry) {
        if ($entry->isDot() || !$entry->isDir() || strcasecmp($entry->getFilename(), $new) === 0) continue;
        $pano = $entry->getPathname() . '/pano.xml';
        if (is_file($pano) && preg_match('~[/"\']' . $q . '/~', (string) @file_get_contents($pano))) $others[] = $entry->getFilename();
    }
    if ($others !== []) $out['manual'][] = 'pano.xml tur lain masih menautkan "' . $old . '/": ' . implode(', ', $others) . '.';
    } catch (Throwable) { /* hanya catatan */ }

    // ringkasan untuk pesan di CMS (daftar rinci tetap di 'done' untuk audit.log)
    $group = static fn(string $l): string => match (true) {
        str_contains($l, 'Smart Kit') || str_contains($l, '_region.json') || str_contains($l, '_sync.json') || str_starts_with($l, 'gambar informasi') => 'Smart Kit',
        str_contains($l, 'Pano2VR') || str_contains($l, 'project.p2vr') => 'proyek Pano2VR',
        str_contains($l, 'Voice Over') => 'Voice Over',
        str_contains($l, 'AI Guide') => 'AI Guide',
        in_array($l, ['cadangan', 'memori pano.xml', 'jurnal Kalibrasi Hotspot', 'Blur privasi', 'tanda Object Informasi aman'], true) => 'data CMS (cadangan, memori, jurnal)',
        str_starts_with($l, 'peta ') => 'peta wilayah',
        in_array($l, ['.gitignore (folder besar)', '.syncfolders.json'], true) => 'daftar folder besar GitGVT',
        default => $l,
    };
    $out['summary'] = array_values(array_unique(array_map($group, $out['done'])));

    return $out;
}
