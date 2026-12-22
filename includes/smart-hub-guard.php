<?php
declare(strict_types=1);

/**
 * Smart Hub: tanggal export Pano2VR per lokasi + penjaga konten CMS pada "Update Skin + Smart Kit" (9 Des 2026).
 *
 * Export ulang dari Pano2VR menimpa index.html, skin.js dan pano.xml tur. Yang ikut hilang: pemuat skin (video intro), pemuat data
 * main-loader.js (VO, Objek Info, Daftar URL), pin Objek Info (<webelement> di pano.xml) dan hotspot lokasi terdekat (<gvnearby>).
 *  - Tanggal export dibaca dari gginfo.json › creationdate (ditulis Pano2VR tiap export; CMS tidak pernah mengubah berkas itu).
 *  - Update terakhir dicatat di data/smart-hub/<project>/updates.json saat Update Skin + Smart Kit selesai; sebelum ada catatan,
 *    dari log audit (event smartkit.update_skin_kit).
 *  - Langkah "Jaga konten" (shgProtect) hanya MENAMBAH yang hilang, tidak pernah menghapus, selalu dengan cadangan, lalu melaporkan validasinya.
 *    Satu pengecualian: wilayah tanpa musik latar (_region.json › REGION.features.bgMusic === false) membuang suara latar Pano2VR
 *    (<sound id="background">) yang dibawa lagi oleh export ulang (shgProtectBgMusic).
 *    Pin Objek Info hanya dipulihkan otomatis dari memori CMS bila lolos validasi (panorama sama); sisanya ditandai "perlu validasi".
 */

/* ------------------------------ tanggal export Pano2VR vs Update Skin + Smart Kit ------------------------------ */

/** Waktu export Pano2VR terakhir (ISO 8601) dari gginfo.json tur, '' bila tidak ada. */
function shgExportAt(string $tourDir): string
{
    $file = rtrim(str_replace('\\', '/', $tourDir), '/') . '/gginfo.json';
    if (!is_file($file)) return '';
    $info = json_decode((string) @file_get_contents($file), true);
    $at = is_array($info) ? trim((string) ($info['creationdate'] ?? '')) : '';
    $time = $at !== '' ? strtotime($at) : false;
    return $time !== false ? gmdate('Y-m-d\TH:i:s\Z', $time) : '';
}

function shgUpdatesFile(array $project): string
{
    $id = preg_replace('~[^a-z0-9_-]~i', '', (string) ($project['id'] ?? '')) ?: 'project';
    return cmsDataDir() . '/smart-hub/' . $id . '/updates.json';
}

/** Riwayat Update Skin + Smart Kit yang berhasil per lokasi dari log audit (cadangan sebelum updates.json ada). [id => ISO] */
function shgAuditUpdates(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    $file = cmsDataDir() . '/audit.log.php';
    $handle = is_file($file) ? @fopen($file, 'rb') : false;
    if ($handle === false) return $cache;
    while (($line = fgets($handle)) !== false) {
        if (!str_contains($line, 'smartkit.update_skin_kit')) continue;
        $event = json_decode(trim($line), true);
        if (!is_array($event) || ($event['event'] ?? '') !== 'smartkit.update_skin_kit') continue;
        $time = strtotime((string) ($event['t'] ?? ''));
        if ($time === false) continue;
        $failed = array_map('strval', (array) ($event['gagal'] ?? []));
        foreach ((array) ($event['lokasi'] ?? []) as $id) {
            $id = (string) $id;
            if ($id === '' || in_array($id, $failed, true)) continue;
            if (!isset($cache[$id]) || $time > strtotime($cache[$id])) $cache[$id] = gmdate('Y-m-d\TH:i:s\Z', $time);
        }
    }
    fclose($handle);
    return $cache;
}

/** Catatan per lokasi: ['at' => update terakhir, 'export' => export yang dilihat saat itu, 'guard' => hasil Jaga konten terakhir]. */
function shgUpdatesRead(array $project): array
{
    $file = shgUpdatesFile($project);
    $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    $rows = is_array($data['locations'] ?? null) ? $data['locations'] : [];
    foreach (shgAuditUpdates() as $id => $at) {
        $known = (string) ($rows[$id]['at'] ?? '');
        if ($known === '' || strtotime($at) > strtotime($known)) $rows[$id] = ['at' => $at, 'source' => 'audit'] + (is_array($rows[$id] ?? null) ? $rows[$id] : []);
    }
    return $rows;
}

function shgUpdatesWrite(array $project, callable $change): void
{
    $file = shgUpdatesFile($project);
    if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0775, true) && !is_dir(dirname($file))) throw new RuntimeException('Folder catatan Smart Hub gagal dibuat.');
    $handle = fopen($file, 'c+');
    if ($handle === false) throw new RuntimeException('Catatan Smart Hub gagal dibuka.');
    try {
        flock($handle, LOCK_EX);
        $data = json_decode((string) stream_get_contents($handle), true);
        $data = is_array($data) ? $data : [];
        $rows = is_array($data['locations'] ?? null) ? $data['locations'] : [];
        $rows = $change($rows);
        ksort($rows, SORT_NATURAL);
        $json = json_encode(['version' => 1, 'updated' => date('c'), 'locations' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        ftruncate($handle, 0); rewind($handle); fwrite($handle, (string) $json); fflush($handle);
    } finally {
        flock($handle, LOCK_UN); fclose($handle);
    }
}

/** Dipanggil saat Update Skin + Smart Kit selesai untuk lokasi yang berhasil: simpan waktu + export Pano2VR yang sudah ditangani. */
function shgUpdatesRecord(array $project, array $ids, array $tours): void
{
    if ($ids === []) return;
    shgUpdatesWrite($project, static function (array $rows) use ($ids, $tours): array {
        foreach ($ids as $id) {
            if (!isset($tours[$id])) continue;
            $row = is_array($rows[$id] ?? null) ? $rows[$id] : [];
            $rows[$id] = ['at' => gmdate('Y-m-d\TH:i:s\Z'), 'export' => shgExportAt((string) $tours[$id]['dir'])] + array_intersect_key($row, ['guard' => true]);
        }
        return $rows;
    });
}

/** Status kolom "Generate Pano2VR" untuk satu lokasi. stale = export lebih baru dari Update Skin + Smart Kit terakhir (wajib update). */
function shgExportState(string $id, string $tourDir, array $updates): array
{
    $export = shgExportAt($tourDir);
    $row = is_array($updates[$id] ?? null) ? $updates[$id] : [];
    $updated = (string) ($row['at'] ?? '');
    $stale = $export !== '' && ($updated === '' || strtotime($export) > strtotime($updated));
    $guard = is_array($row['guard'] ?? null) ? $row['guard'] : [];
    // peringatan Jaga konten hanya berlaku untuk export yang sama (export baru = perlu dijalankan ulang)
    $warn = !$stale && $guard !== [] && (string) ($guard['export'] ?? '') === $export ? array_values(array_map('strval', (array) ($guard['warn'] ?? []))) : [];
    return ['export' => $export, 'updated' => $updated, 'stale' => $stale, 'never' => $updated === '', 'warn' => $warn];
}

/* ------------------------------ Jaga konten ------------------------------ */

/** Panorama di pano.xml: [{nodeId, customNodeId, value, title, lat, lon}] (bentuk yang dipakai oiRestoreScan). */
function shgPanoramas(string $xml): array
{
    $out = [];
    if (!preg_match_all('/<userdata\s+([^>]*\bnodeid="[^"]+"[^>]*)\/>/i', $xml, $matches)) return $out;
    foreach ($matches[1] as $text) {
        $a = oiRestoreAttributes($text);
        $node = trim((string) ($a['nodeid'] ?? ''));
        if ($node === '') continue;
        $custom = trim((string) ($a['customnodeid'] ?? ''));
        $out[] = ['nodeId' => $node, 'customNodeId' => $custom, 'value' => $custom !== '' ? $custom : $node, 'title' => trim((string) ($a['title'] ?? '')),
            'lat' => trim((string) ($a['latitude'] ?? '')), 'lon' => trim((string) ($a['longitude'] ?? ''))];
    }
    return $out;
}

/** Tambahkan pin Objek Info ke pano.xml (atribut sama dengan editor Object Info). Hanya menambah; pin yang sudah ada tidak disentuh. */
function shgAddWebElements(string $panoFile, array $elements): int
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml tidak terbaca.');
    $xpath = new DOMXPath($dom);
    $added = 0;
    foreach ($elements as $item) {
        $panoId = (string) $item['panoNodeId']; $target = (string) $item['targetID'];
        $panorama = null;
        foreach ($xpath->query('/tour/panorama') ?: [] as $p) if ($p instanceof DOMElement && strcasecmp($p->getAttribute('id'), $panoId) === 0) { $panorama = $p; break; }
        if ($panorama === null) continue;
        $media = $xpath->query('./media', $panorama)?->item(0);
        if (!$media instanceof DOMElement) { $media = $dom->createElement('media'); $panorama->appendChild($media); }
        $exists = false;
        foreach ($xpath->query('./webelement', $media) ?: [] as $w) if ($w instanceof DOMElement && strcasecmp($w->getAttribute('id'), $target) === 0) { $exists = true; break; }
        if ($exists) continue;
        $web = $dom->createElement('webelement');
        $attrs = ['popoutscaling' => '100', 'hidepinned' => '0', 'height' => (string) $item['height'], 'id' => $target, 'clickmode' => '0', 'rotx' => '0.000',
            'code' => '<div id="' . $target . '" style="width: 100%; height: 100%;"></div>', 'pan' => number_format((float) $item['pan'], 3, '.', ''), 'rotz' => '0.000',
            'popbackmode' => '0', 'permeable' => '1', 'handcursor' => '0', 'tilt' => number_format((float) $item['tilt'], 3, '.', ''), 'stretch' => '1.000',
            'fov' => number_format((float) $item['fov'], 3, '.', ''), 'width' => (string) $item['width'], 'roty' => '0.000'];
        foreach ($attrs as $name => $value) $web->setAttribute($name, $value);
        $media->appendChild($web);
        $added++;
    }
    if ($added === 0) return 0;
    $backup = cmsBackupEnsure(dirname($panoFile), 'media') . '/pano-before-smarthub-guard-' . date('Ymd-His') . '.xml';
    if (!@copy($panoFile, $backup)) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
    $xml = $dom->saveXML();
    if ($xml === false || file_put_contents($panoFile, $xml, LOCK_EX) === false) throw new RuntimeException('pano.xml gagal disimpan.');
    return $added;
}

/** Video intro + pemuat data (VO): pastikan pemuat template skin dan main-loader.js ada di index.html. */
function shgProtectLoaders(array $project, string $id, array $tour, array &$warn): array
{
    $lines = [];
    $index = $tour['dir'] . '/index.html';
    $html = is_file($index) ? (string) file_get_contents($index) : '';
    if ($html === '') { $warn[] = 'index.html tidak ada'; return ['② Video intro & VO: index.html tidak ditemukan.']; }
    $fixed = [];
    require_once dirname(__DIR__) . '/skin-templates.php';
    $templateId = projectSkinTemplateId($project, skinTemplateList());
    if ($templateId !== '') {
        $template = skinTemplateGet($templateId);
        $missing = skinMissingLoaders($html, (array) ($template['loaders'] ?? []));
        if ($missing !== []) {   // langkah Skin gagal/dilewati: pasang pemuat template (video intro, main-loader) tanpa mengganti skin.js
            [$updated] = skinFixIndex($html, $template);
            if ($updated !== $html) {
                shBackup($tour['dir'], 'index.html');
                if (file_put_contents($index, $updated, LOCK_EX) === false) throw new RuntimeException('index.html gagal ditulis.');
                $html = $updated; $fixed[] = 'pemuat template skin';
            }
        }
    }
    // main-loader.js: tag harus menunjuk berkas yang ada (export Pano2VR Badung menulis ../assets/main-loader.js yang tidak ada)
    $mainSources = static fn(string $h): array => preg_match_all('~<script[^>]+src=["\']([^"\'?]*main-loader\.js)(?:\?[^"\']*)?["\']~i', $h, $m) ? $m[1] : [];
    $mainOk = static function (array $sources) use ($tour): bool {
        foreach ($sources as $src) if (preg_match('~^(?:[a-z]+:)?//|^/~i', $src) || is_file($tour['dir'] . '/' . $src)) return true;   // alamat absolut: tidak bisa dicek di disk
        return false;
    };
    if ($mainSources($html) === []) {
        shInstallSharedRuntime($project, $tour);
        $html = (string) file_get_contents($index); $fixed[] = 'main-loader.js';
    }
    $hasSkinLoader = (bool) preg_match('~template-skin-loader\.js~i', $html);
    $hasMain = $mainOk($mainSources($html));
    $fixNote = $fixed !== [] ? ' (' . implode(' + ', $fixed) . ' dipasang kembali)' : '';

    // video intro: file di folder tur (template-skin: video/desktop.mp4|webm, video/mobile.*)
    $videos = [];
    foreach (['desktop.mp4', 'desktop.webm', 'mobile.mp4', 'mobile.webm'] as $name) if (is_file($tour['dir'] . '/video/' . $name)) $videos[] = $name;
    if (!$hasSkinLoader && $templateId !== '') { $warn[] = 'pemuat video intro tidak terpasang'; $lines[] = '② Video intro: pemuat template skin TIDAK terpasang di index.html.'; }
    elseif ($videos === []) $lines[] = '② Video intro: ' . ($hasSkinLoader ? 'pemuat terpasang' : 'tanpa template skin') . ', tetapi tidak ada file video/desktop.* di folder tur lokal (tak terhapus oleh Smart Hub; cek di server bila file besar tidak ikut git)' . $fixNote . '.';
    else $lines[] = '② Video intro: aman, ' . implode(', ', $videos) . ($hasSkinLoader ? ' + pemuat terpasang' : '') . $fixNote . '.';

    // VO: assets/audio/<lokasi>/<ID|EN|CN|AR>.mp3, diputar lewat main-loader (global-config.js)
    $audioDir = rtrim((string) $project['path'], '/\\') . '/' . basename(projectAssetsDirectory($project)) . '/audio/' . $id;
    $langs = [];
    foreach (['ID', 'EN', 'CN', 'AR'] as $code) if (is_file($audioDir . '/' . $code . '.mp3')) $langs[] = $code;
    if (!$hasMain) { $warn[] = 'main-loader.js tidak terpasang (VO tidak diputar)'; $lines[] = '② VO: main-loader.js TIDAK terpasang dengan benar (' . (implode(', ', $mainSources($html)) ?: 'tidak ada tag') . '), VO tidak akan diputar.'; }
    else $lines[] = '② VO: ' . ($langs !== [] ? 'aman, ' . implode(', ', $langs) : 'belum ada file VO untuk lokasi ini') . ' (main-loader.js terpasang).';
    return $lines;
}

/** Objek Info: pin yang hilang dari pano.xml dipulihkan dari memori CMS bila tervalidasi; sisanya dilaporkan untuk divalidasi manual. */
function shgProtectObjectInfo(array $project, array $st, string $id, array $tour, array &$warn): string
{
    $assetsRoot = projectRuntimeDirectory($project);
    $database = is_file($assetsRoot . '/oi-database.js') ? cmsReadJsObject($assetsRoot . '/oi-database.js', 'TourDatabase') : [];
    $records = array_values(array_filter((array) ($database[$id] ?? []), 'is_array'));
    if ($records === []) return '② Objek Info: tidak ada record untuk lokasi ini.';
    $panoFile = $tour['dir'] . '/pano.xml';
    $xml = (string) file_get_contents($panoFile);
    $panoramas = shgPanoramas($xml);
    $elements = oiRestoreParseElements($xml);
    $pinsFile = static fn(): string => is_file($f = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $id . '/pins.js') ? $f : '';
    $scan = oiRestoreScan($tour['dir'], $records, array_values($elements), $panoramas, $pinsFile);
    $sum = $scan['summary'];
    if ($sum['pins'] === 0) return '② Objek Info: tidak ada record aktif ber-pin.';

    // validasi pemulihan otomatis: hanya dari memori CMS dan panorama masih sama (GPS sama bila tercatat, node sudah ada sebelum export ulang).
    // ID pin (Element01, …) boleh sama di panorama berbeda; pin yang sudah ada di panorama itu tidak masuk daftar hilang (oiRestoreScan).
    $byNode = []; foreach ($panoramas as $p) { $byNode[strtolower($p['nodeId'])] = $p; $byNode[strtolower($p['value'])] = $p; }
    $memoryPanos = (array) ((panoMemoryLoad($tour['dir']) ?? [])['panoramas'] ?? []);
    $meta = json_decode((string) @file_get_contents($st['path'] . '/packs/' . $st['wilayah'] . '/' . $id . '/.pinning.json'), true);
    $known = is_array($meta['panoramas'] ?? null) && $meta['panoramas'] !== [] ? array_map('strtolower', array_map('strval', $meta['panoramas'])) : null;
    $restore = []; $manual = [];
    foreach ($scan['items'] as $item) {
        $label = $item['title'] . ' {' . $item['nodeID'] . '}';
        if ($item['element'] === null) { $manual[] = $label . ': ' . $item['reason']; continue; }
        if ($item['source'] !== 'memori') { $manual[] = $label . ': posisi hanya ada di ' . $item['sourceLabel'] . ', pulihkan lewat Load Objek Info'; continue; }
        $pano = $byNode[strtolower((string) $item['element']['panoNodeId'])] ?? null;
        $mem = is_array($memoryPanos[$item['element']['panoNodeId']] ?? null) ? $memoryPanos[$item['element']['panoNodeId']] : [];
        if ($pano !== null && ($mem['latitude'] ?? '') !== '' && $pano['lat'] !== '' && (abs((float) $mem['latitude'] - (float) $pano['lat']) > 0.0003 || abs((float) ($mem['longitude'] ?? 0) - (float) $pano['lon']) > 0.0003)) {
            $manual[] = $label . ': GPS panorama berbeda dari saat pin disimpan (nomor node bergeser?)'; continue;
        }
        if ($known !== null && !in_array(strtolower((string) $item['element']['panoNodeId']), $known, true)) { $manual[] = $label . ': panorama ini baru setelah export ulang'; continue; }
        $restore[] = $item['element'];
    }
    $added = $restore !== [] ? shgAddWebElements($panoFile, $restore) : 0;
    $now = oiRestoreParseElements((string) file_get_contents($panoFile));
    if ($now !== []) oiRestoreMemorySync($tour['dir'], array_values($now));   // ingat pin yang ada sekarang untuk export ulang berikutnya
    $present = $sum['present'] + $added;
    $line = '② Objek Info: ' . $present . ' dari ' . $sum['pins'] . ' pin ada di pano.xml' . ($added ? ' (' . $added . ' dipulihkan dari memori CMS, tervalidasi)' : '') . '.';
    if ($manual !== []) {
        $warn[] = count($manual) . ' pin Objek Info perlu validasi';
        $line .= ' PERLU VALIDASI ' . count($manual) . ' pin (tab Object Informasi › Load Objek Info): ' . implode('; ', array_slice($manual, 0, 4)) . (count($manual) > 4 ? '; …' : '') . '.';
    }
    return $line;
}

/** URL Lokasi: hotspot lokasi terdekat (<gvnearby> di pano.xml) + judul Terjemahan dipulihkan dari memori CMS bila hilang. */
function shgProtectNearby(array $project, string $id, array &$warn): string
{
    $projectRoot = (string) $project['path'];
    $assetsRoot = projectRuntimeDirectory($project);
    if (!is_file(lokasiDbFile($assetsRoot)) && lokasiMemoryLoad($assetsRoot) === null) return '② URL Lokasi: project ini belum memakai URL Lokasi.';
    $current = lokasiStoreRead($projectRoot, $assetsRoot);
    $haveBefore = count((array) ($current['links'][$id] ?? []));
    $scan = lokasiRestoreScan($projectRoot, $assetsRoot, $id, $current);
    $done = null;
    if (($scan['summary']['missing'] ?? 0) > 0) $done = lokasiRestoreApply($projectRoot, $assetsRoot, $id, $current)['done'];
    if (($scan['loader']['state'] ?? '') === 'manual') $warn[] = 'pemuat lokasi-database.js perlu dicek manual';
    $have = count((array) (lokasiStoreRead($projectRoot, $assetsRoot)['links'][$id] ?? []));
    $parts = [];
    if ($done !== null) {
        $mine = max(0, $have - $haveBefore); $others = max(0, $done['links'] - $mine);   // pemulihan mengisi semua celah, juga tur lain yang ikut di-export ulang
        if ($mine) $parts[] = $mine . ' hotspot dipulihkan dari memori CMS';
        if ($others) $parts[] = $others . ' hotspot lokasi lain ikut dipulihkan';
        if ($done['locations']) $parts[] = $done['locations'] . ' data lokasi dipulihkan';
        if ($done['keys'] || $done['values']) $parts[] = ($done['keys'] + $done['values']) . ' judul terjemahan dipulihkan';
        if ($done['loader']) $parts[] = 'pemuat dipasang kembali';
    }
    return '② URL Lokasi: ' . ($have > 0 ? $have . ' hotspot lokasi terdekat ada di pano.xml' : 'lokasi ini tidak punya hotspot lokasi terdekat') . ($parts ? ' (' . implode(', ', $parts) . ')' : '') . '.';
}

/**
 * Musik latar: wilayah yang menyatakan tanpa musik latar (Smart Kit packs/<wilayah>/_region.json › REGION.features.bgMusic === false)
 * membuang suara latar Pano2VR dari pano.xml: elemen <sound> ber-id "background" atau ber-url skin_snd_background.* yang dibawa lagi
 * oleh export ulang dari proyek .p2vr. Suara VO per bahasa (ID/EN/ZH/AR) tidak disentuh. Wilayah tanpa tanda ini tidak diproses.
 * Satu-satunya bagian Jaga konten yang MENGHAPUS: hanya elemen itu, teks pano.xml lain dibiarkan apa adanya, selalu dengan cadangan.
 */
function shgBgMusicOff(array $st): bool
{
    $file = rtrim((string) ($st['path'] ?? ''), '/') . '/packs/' . (string) ($st['wilayah'] ?? '') . '/_region.json';
    if (($st['wilayah'] ?? '') === '' || !is_file($file)) return false;
    $region = json_decode((string) @file_get_contents($file), true);
    return is_array($region) && (($region['REGION']['features']['bgMusic'] ?? null) === false);
}

/** Buang elemen suara latar dari teks pano.xml. Mengembalikan [teks baru, jumlah dibuang]. */
function shgStripBgMusic(string $xml): array
{
    $removed = 0;
    $out = preg_replace_callback('~[ \t]*<sound\b((?:[^>"]|"[^"]*")*)/>[ \t]*(?:\r?\n)?~', static function (array $m) use (&$removed): string {
        preg_match_all('~([\w:-]+)="([^"]*)"~', $m[1], $a, PREG_SET_ORDER);
        $attr = []; foreach ($a as $x) $attr[strtolower($x[1])] = $x[2];
        $bg = strcasecmp($attr['id'] ?? '', 'background') === 0 || preg_match('~(^|/)skin_snd_background\.[a-z0-9]+$~i', $attr['url'] ?? '');
        if (!$bg) return $m[0];
        $removed++;
        return '';
    }, $xml);
    if (!is_string($out)) throw new RuntimeException('pano.xml gagal dibaca (pola suara).');
    return [$out, $removed];
}

function shgProtectBgMusic(array $st, array $tour, array &$warn): string
{
    if (!shgBgMusicOff($st)) return '';
    $file = rtrim(str_replace('\\', '/', (string) $tour['dir']), '/') . '/pano.xml';
    if (!is_file($file)) return '② Musik latar: pano.xml tidak ada.';
    $xml = (string) file_get_contents($file);
    [$clean, $removed] = shgStripBgMusic($xml);
    if ($removed === 0) return '② Musik latar: tidak ada (wilayah ini tanpa musik latar).';
    $doc = new DOMDocument();
    if (!@$doc->loadXML($clean)) throw new RuntimeException('hasil pembersihan bukan XML valid; pano.xml tidak diubah.');
    $backup = cmsBackupEnsure(dirname($file), 'media') . '/pano-before-smarthub-bgmusic-' . date('Ymd-His') . '.xml';
    if (!@copy($file, $backup)) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
    if (file_put_contents($file, $clean, LOCK_EX) === false) throw new RuntimeException('pano.xml gagal disimpan.');
    return '② Musik latar: ' . $removed . ' suara latar dari export Pano2VR dihapus dari pano.xml (wilayah ini tanpa musik latar).';
}

/**
 * Langkah "Jaga konten" Update Skin + Smart Kit (setelah Skin, sebelum paket dibangun agar paket membaca pano.xml yang sudah lengkap).
 * Tiap bagian berdiri sendiri: gagal di satu bagian dilaporkan, bagian lain tetap jalan.
 */
function shgProtect(array $project, array $st, string $id, array $tour): array
{
    require_once __DIR__ . '/backup-store.php';
    require_once dirname(__DIR__) . '/language-manager.php';
    require_once __DIR__ . '/pano-memory.php';
    require_once __DIR__ . '/oi-restore.php';
    require_once __DIR__ . '/lokasi-url.php';
    $warn = []; $lines = []; $failed = false;
    $parts = [
        'Video intro & VO' => static fn(array &$w): array => shgProtectLoaders($project, $id, $tour, $w),
        'Objek Info' => static fn(array &$w): array => [shgProtectObjectInfo($project, $st, $id, $tour, $w)],
        'URL Lokasi' => static fn(array &$w): array => [shgProtectNearby($project, $id, $w)],
        'Musik latar' => static fn(array &$w): array => array_filter([shgProtectBgMusic($st, $tour, $w)], static fn(string $l): bool => $l !== ''),
    ];
    foreach ($parts as $name => $run) {
        try { array_push($lines, ...$run($warn)); }
        catch (Throwable $e) { $failed = true; $warn[] = $name . ' gagal dicek'; $lines[] = '② ' . $name . ' GAGAL dicek: ' . $e->getMessage(); }
    }
    try {
        $export = shgExportAt((string) $tour['dir']);
        shgUpdatesWrite($project, static function (array $rows) use ($id, $warn, $export): array {
            $rows[$id] = (is_array($rows[$id] ?? null) ? $rows[$id] : []);
            $rows[$id]['guard'] = ['at' => gmdate('Y-m-d\TH:i:s\Z'), 'export' => $export, 'warn' => $warn];
            return $rows;
        });
    } catch (Throwable) { /* catatan hanya untuk tampilan tabel */ }
    return ['ok' => !$failed, 'state' => $failed ? 'fail' : ($warn ? 'warn' : 'ok'), 'message' => implode("\n", $lines), 'warn' => $warn];
}
