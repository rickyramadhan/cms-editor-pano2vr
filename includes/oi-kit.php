<?php
declare(strict_types=1);

/**
 * Object Informasi dari pin Smart Kit (packs/<wilayah>/<lokasi>/pins.js, pin jenis "info").
 *
 * Sebagian project (mis. Karawang) memasang Objek Info sebagai pin Smart Kit berkartu teks, bukan WebElement pano.xml +
 * assets/oi-database.js. Dulu CMS hanya mengenal WebElement, sehingga lokasi seperti itu selalu tercatat "Object Informasi belum ada".
 * Berkas ini (hanya membaca, tidak menulis apa pun):
 *  - menemukan paket Smart Kit yang BENAR-BENAR dimuat tur (index.html: <script src="…/boot.js?pack=<wilayah>/<lokasi>">);
 *  - menilai tiap pin info: panorama ada di pano.xml, posisi, judul & isi bahasa Indonesia, terjemahan tiap bahasa CMS
 *    (pins.json › "i18n": { en: { title, desc }, … }), dan apakah pin info dinyalakan (REGION.features.infoPin);
 *  - mencocokkannya dengan daftar acuan data/oi-acuan/<project>.json (salinan spreadsheet): mana yang sudah ada di tur dan mana yang belum.
 * Dipakai status kelengkapan lokasi (index.php), Dashboard/Inventaris, dan Daftar Konten di tab Object Informasi.
 * Hanya berlaku untuk project yang punya data/oi-acuan/<project>.json (saat ini Karawang); project lain tidak berubah.
 */

/** Paket Smart Kit yang dimuat tur: ['kit','wilayah','slug','dir'] atau null bila tur tidak memakai Smart Kit (atau alamatnya bukan relatif). */
function oiKitPack(string $tourDir): ?array
{
    static $cache = [];
    $index = $tourDir . '/index.html';
    $key = $tourDir . '|' . (string) @filemtime($index);
    if (array_key_exists($key, $cache)) return $cache[$key];
    $html = (string) @file_get_contents($index);
    $pack = null;
    if ($html !== '' && preg_match_all('~<script\b[^>]*\bsrc\s*=\s*["\']([^"\']*?)boot\.js\?([^"\']*)["\']~i', $html, $all, PREG_SET_ORDER)) {
        foreach ($all as $m) {
            parse_str(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $query);
            if (!preg_match('~^([A-Za-z0-9_-]+)/([A-Za-z0-9_-]+)$~', (string) ($query['pack'] ?? ''), $p)) continue;
            $base = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($base === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//|/)~i', $base)) continue;   // hanya alamat relatif terhadap folder tur yang bisa dipetakan ke disk
            $kit = realpath($tourDir . '/' . $base);
            if ($kit === false || !is_file($kit . '/boot.js')) continue;
            $kit = rtrim(str_replace('\\', '/', $kit), '/');
            $pack = ['kit' => $kit, 'wilayah' => $p[1], 'slug' => $p[2], 'dir' => $kit . '/packs/' . $p[1] . '/' . $p[2]];
            break;
        }
    }
    return $cache[$key] = $pack;
}

/** Nilai JSON setelah "window.<NAMA> =" di berkas hasil build Smart Kit (pins.js, scenes.js). */
function oiKitJsValue(string $file, string $name): mixed
{
    if (!is_file($file)) return null;
    $text = (string) file_get_contents($file);
    $at = strpos($text, $name);
    $eq = $at === false ? false : strpos($text, '=', $at);
    if ($eq === false) return null;
    return json_decode(rtrim(trim(substr($text, $eq + 1)), ';'), true);
}

/** Berkas yang memengaruhi hasil penilaian (untuk kunci cache status lokasi). */
function oiKitSignature(string $tourDir, string $projectId): string
{
    $pack = oiKitPack($tourDir);
    $files = [$tourDir . '/index.html', __FILE__, oiKitAcuanFile($projectId)];
    if ($pack !== null) array_push($files, $pack['dir'] . '/pins.js', $pack['dir'] . '/pins.json', $pack['dir'] . '/content.json', $pack['dir'] . '/scenes.js', dirname($pack['dir']) . '/_region.json');
    $sig = [];
    foreach ($files as $f) { clearstatcache(false, $f); $st = @stat($f); $sig[] = $st ? $st['mtime'] . ':' . $st['size'] : '-'; }
    return implode(',', $sig);
}

/** Pin info dinyalakan? Sama dengan Smart Kit content.js: features lokasi (content.json) menimpa features wilayah (_region.json). */
function oiKitInfoPinOn(array $pack): bool
{
    $read = static function (string $f): array { $j = json_decode((string) @file_get_contents($f), true); return is_array($j) ? $j : []; };
    $local = $read($pack['dir'] . '/content.json')['REGION']['features'] ?? [];
    $region = $read(dirname($pack['dir']) . '/_region.json')['REGION']['features'] ?? [];
    $flag = is_array($local) && array_key_exists('infoPin', $local) ? $local['infoPin'] : (is_array($region) ? ($region['infoPin'] ?? null) : null);
    return $flag !== false;
}

/** Pin info yang dimuat tur: pins.js hasil build (yang benar-benar dibaca tur), atau pins.json bila pins.js belum ada. */
function oiKitPins(array $pack): array
{
    $list = oiKitJsValue($pack['dir'] . '/pins.js', 'SMART_PINS');
    if (!is_array($list) && is_file($pack['dir'] . '/pins.json')) $list = json_decode((string) file_get_contents($pack['dir'] . '/pins.json'), true);
    $out = [];
    foreach (is_array($list) ? $list : [] as $pin) {
        if (is_array($pin) && ($pin['type'] ?? '') === 'info' && empty($pin['hidden'])) $out[] = $pin;
    }
    return $out;
}

/** Nama panorama dari scenes.js paket (nama versi Smart Kit), [nodeId => nama]. */
function oiKitSceneNames(array $pack): array
{
    $scenes = oiKitJsValue($pack['dir'] . '/scenes.js', 'SMART_SCENES');
    $names = [];
    foreach ((array) ($scenes['byId'] ?? []) as $id => $scene) if (is_array($scene) && trim((string) ($scene['name'] ?? '')) !== '') $names[strtolower((string) $id)] = trim((string) $scene['name']);
    return $names;
}

function oiKitAcuanFile(string $projectId): string
{
    return dirname(__DIR__) . '/data/oi-acuan/' . (preg_replace('/[^a-z0-9_-]+/i', '_', $projectId) ?: '_') . '.json';
}

/**
 * Daftar acuan satu project (salinan spreadsheet Objek Informasi): ['sumber','url','diambil','lokasi' => [id => [ {judul, informasi, panorama, kelompok} ]]].
 * null bila project tidak punya acuan.
 */
function oiKitAcuan(string $projectId): ?array
{
    static $cache = [];
    if (array_key_exists($projectId, $cache)) return $cache[$projectId];
    $raw = json_decode((string) @file_get_contents(oiKitAcuanFile($projectId)), true);
    if (!is_array($raw) || !is_array($raw['lokasi'] ?? null)) return $cache[$projectId] = null;
    $lokasi = [];
    foreach ($raw['lokasi'] as $id => $rows) {
        foreach (is_array($rows) ? $rows : [] as $row) {
            $judul = is_array($row) ? trim((string) ($row['judul'] ?? '')) : '';
            if ($judul !== '') $lokasi[(string) $id][] = ['judul' => $judul, 'informasi' => trim((string) ($row['informasi'] ?? '')), 'panorama' => trim((string) ($row['panorama'] ?? '')), 'kelompok' => trim((string) ($row['kelompok'] ?? ''))];
        }
    }
    return $cache[$projectId] = ['sumber' => (string) ($raw['sumber'] ?? ''), 'url' => (string) ($raw['url'] ?? ''), 'diambil' => (string) ($raw['diambil'] ?? ''), 'lokasi' => $lokasi];
}

/** Kunci pencocokan judul: huruf kecil, hanya huruf & angka ("Moh. Hatta" = "Moh Hatta", "–" = "-"). */
function oiKitMatchKey(string $text): string
{
    return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($text))) ?? '';
}

/** Kode bahasa CMS → kunci terjemahan di pin (zh-CN/cn → zh). */
function oiKitLangKey(string $code): string
{
    $c = strtolower(explode('-', str_replace('_', '-', trim($code)))[0]);
    return $c === 'cn' ? 'zh' : $c;
}

/**
 * Penilaian Object Informasi pin Smart Kit satu lokasi, dalam bentuk yang sama dengan oiKontenReport (Daftar Konten).
 * null bila tur tidak memakai Smart Kit dan lokasi tidak punya acuan (tidak ada yang bisa dinilai di sini).
 *
 * Status item: lengkap | sebagian (terjemahan kurang) | kosong (tidak tampil benar di tur) | belum (ada di spreadsheet, belum ada di tur).
 *
 * @param array<int,array<string,mixed>> $panoramas hasil readPanoramaNodes (nodeId, value, title)
 * @param array<string,string>           $languages kode => label (cmsLanguages)
 */
function oiKitReport(string $tourDir, string $locationId, array $panoramas, array $languages, ?array $acuan): ?array
{
    // Hanya project yang punya daftar acuan (data/oi-acuan/<project>.json) yang Object Informasinya dinilai dari pin Smart Kit.
    // Project lain (Badung, Jakarta, …) tetap memakai penilaian WebElement + oi-database.js seperti sebelumnya.
    if ($acuan === null) return null;
    $pack = oiKitPack($tourDir);
    $sheet = $acuan['lokasi'][$locationId] ?? null;
    if ($pack === null && $sheet === null) return null;

    $on = $pack !== null && oiKitInfoPinOn($pack);
    // pin info sengaja dimatikan dan tidak ada acuan (mis. Badung: Objek Info = WebElement, pin Smart Kit hanya sumber posisi): bukan urusan berkas ini
    // pin info Smart Kit dimatikan (features.infoPin=false, mis. Karawang sejak 16 Des 2026): Objek Info = WebElement seperti Badung.
    // Editor biasa dipakai (pin lama jadi sumber posisi untuk Load Objek Info); lokasi tidak dikunci ke mode pin Smart Kit walau ada daftar acuan.
    if (!$on) return null;
    $pins = $pack !== null ? oiKitPins($pack) : [];
    $sceneNames = $pack !== null ? oiKitSceneNames($pack) : [];
    $nodes = [];
    foreach ($panoramas as $p) {
        $label = trim((string) ($p['name'] ?? $p['title'] ?? ''));
        foreach ([(string) ($p['nodeId'] ?? ''), (string) ($p['value'] ?? '')] as $k) if ($k !== '') $nodes[strtolower($k)] = ['node' => (string) ($p['value'] ?? $k), 'pano' => (string) ($p['nodeId'] ?? $k), 'label' => $label];
    }
    $sheetByKey = [];
    foreach ((array) $sheet as $i => $row) $sheetByKey[oiKitMatchKey($row['judul'])] = $i;
    $matchedSheet = [];
    $packLabel = $pack !== null ? 'packs/' . $pack['wilayah'] . '/' . $pack['slug'] . '/pins.json' : '';

    $idCode = 'id';
    foreach (array_keys($languages) as $code) if (oiKitLangKey((string) $code) === 'id') { $idCode = (string) $code; break; }

    $items = [];
    $summary = ['total' => 0, 'aktif' => 0, 'nonaktif' => 0, 'lengkap' => 0, 'sebagian' => 0, 'kosong' => 0, 'belum' => 0];
    foreach ($pins as $pin) {
        $id = (string) ($pin['id'] ?? '');
        $sceneKey = strtolower(trim((string) ($pin['scene'] ?? ''), '{} '));
        $node = $nodes[$sceneKey] ?? null;
        $posOk = is_numeric($pin['pan'] ?? null) && is_numeric($pin['tilt'] ?? null);
        $texts = [];
        $langs = [];
        $missing = [];
        foreach (array_keys($languages) as $code) {
            $k = oiKitLangKey((string) $code);
            $tr = $k === 'id' ? $pin : (is_array($pin['i18n'][$k] ?? null) ? $pin['i18n'][$k] : []);
            $title = trim((string) ($tr['title'] ?? ''));
            $desc = trim((string) ($tr['desc'] ?? ''));
            $ok = $title !== '' && $desc !== '';
            $langs[$code] = $ok;
            if ($ok) $texts[$code] = ['title' => $title, 'desc' => $desc];
            elseif ($k !== 'id') $missing[] = strtoupper((string) $code);
        }
        $title = trim((string) ($pin['title'] ?? ''));
        $sheetIndex = $sheetByKey[oiKitMatchKey($title)] ?? null;
        if ($sheetIndex !== null) $matchedSheet[$sheetIndex] = true;

        $notes = [];
        if (!$on) $notes[] = 'Pin info dimatikan (REGION.features.infoPin = false): tidak tampil di tur';
        if ($sceneKey === '') $notes[] = 'Panorama pin belum diisi';
        elseif ($node === null) $notes[] = 'Panorama ' . $sceneKey . ' tidak ada di pano.xml tur ini';
        if (!$posOk) $notes[] = 'Posisi pin (pan/tilt) belum diisi';
        if (!isset($texts[$idCode])) $notes[] = 'Judul atau isi bahasa Indonesia kosong';
        if ($missing !== []) $notes[] = 'Terjemahan belum ada: ' . implode(', ', $missing) . ' (tur memakai teks Indonesia)';
        if ($sheet !== null && $sheetIndex === null) $notes[] = 'Tidak ada di spreadsheet acuan';
        elseif ($sheetIndex !== null) {
            $row = $sheet[$sheetIndex];
            if ($row['informasi'] !== '' && oiKitMatchKey($row['informasi']) !== oiKitMatchKey((string) ($pin['desc'] ?? ''))) $notes[] = 'Isi berbeda dengan kolom INFORMASI di spreadsheet';
        }

        $broken = !$on || $node === null || !$posOk || !isset($texts[$idCode]);
        $status = $broken ? 'kosong' : ($missing !== [] ? 'sebagian' : 'lengkap');
        $summary['total']++;
        $summary['aktif']++;
        $summary[$status]++;
        $scene = $node !== null ? ($sceneNames[$sceneKey] ?? ($node['label'] !== '' ? $node['label'] : $node['node'])) : ($sceneKey !== '' ? $sceneKey : '');
        $items[] = [
            'idx' => count($items),
            'source' => 'kit',
            'route_key' => $id,
            'title' => $title,
            'active' => true,
            'status' => $status,
            'infoId' => '',
            'pageUrl' => '',
            'target' => $id,
            'scene' => $scene,
            'langs' => $langs,
            'texts' => $texts,
            'photo' => ['set' => false, 'exists' => false, 'url' => ''],
            'notes' => $notes,
            'sheet' => $sheet === null ? null : $sheetIndex !== null,
            'pos' => $node !== null && $posOk ? ['node' => $node['node'], 'pano' => $node['pano'], 'pan' => (float) $pin['pan'], 'tilt' => (float) $pin['tilt']] : null,
            'checks' => ['tampil' => $on, 'panorama' => $node !== null, 'posisi' => $posOk],
            'packFile' => $packLabel,
        ];
    }

    // baris spreadsheet yang belum punya pin di tur
    foreach ((array) $sheet as $i => $row) {
        if (isset($matchedSheet[$i])) continue;
        $summary['total']++;
        $summary['belum']++;
        $items[] = [
            'idx' => 1000 + $i,
            'source' => 'acuan',
            'route_key' => 'acuan-' . ($i + 1),
            'title' => $row['judul'],
            'active' => true,
            'status' => 'belum',
            'infoId' => '',
            'pageUrl' => '',
            'target' => '',
            'scene' => $row['panorama'] !== '' ? 'Spreadsheet: ' . $row['panorama'] : '',
            'langs' => [],
            'texts' => $row['informasi'] !== '' ? [$idCode => ['title' => $row['judul'], 'desc' => $row['informasi']]] : [],
            'photo' => ['set' => false, 'exists' => false, 'url' => ''],
            'notes' => ['Ada di spreadsheet, belum ada di tur' . ($pack === null ? ' (tur ini belum memuat Smart Kit)' : ' (belum ada pin di ' . $packLabel . ')')],
            'sheet' => true,
            'pos' => null,
            'checks' => ['tampil' => false, 'panorama' => false, 'posisi' => false],
            'packFile' => $packLabel,
        ];
    }

    $rank = ['belum' => 0, 'kosong' => 1, 'sebagian' => 2, 'lengkap' => 3];
    $order = array_flip(array_map(static fn(array $r): string => oiKitMatchKey($r['judul']), (array) $sheet));
    usort($items, static function (array $a, array $b) use ($rank, $order): int {
        // perlu perhatian dulu, lalu urutan spreadsheet, lalu urutan pin di pins.js
        return [$rank[$a['status']] ?? 9, $order[oiKitMatchKey($a['title'])] ?? 999, $a['idx']] <=> [$rank[$b['status']] ?? 9, $order[oiKitMatchKey($b['title'])] ?? 999, $b['idx']];
    });

    $sheetTotal = $sheet === null ? null : count($sheet);
    return [
        'items' => $items,
        'summary' => $summary,
        'pack' => $pack,
        'packFile' => $packLabel,
        'infoPinOn' => $on,
        'pins' => count($pins),
        'acuan' => $sheet === null ? null : [
            'total' => $sheetTotal,
            'ada' => count($matchedSheet),
            'belum' => $sheetTotal - count($matchedSheet),
            'luar' => count(array_filter($items, static fn(array $it): bool => $it['source'] === 'kit' && $it['sheet'] === false)),
            'sumber' => (string) ($acuan['sumber'] ?? ''),
            'url' => (string) ($acuan['url'] ?? ''),
            'diambil' => (string) ($acuan['diambil'] ?? ''),
        ],
    ];
}

/**
 * Nilai Object Informasi untuk status kelengkapan lokasi (analyzeTourCompletion), dipakai bila lokasi tidak punya WebElement.
 * null = tidak ada Object Informasi sama sekali (lokasi ditandai "belum ada").
 * @return ?array{score:int,missing:array<int,string>,count:int}
 */
function oiKitCompletion(string $tourDir, string $locationId, array $panoramas, array $languages, ?array $acuan): ?array
{
    $report = oiKitReport($tourDir, $locationId, $panoramas, $languages, $acuan);
    if ($report === null || $report['items'] === []) return null;
    if ($report['pins'] === 0 && ($report['acuan']['total'] ?? 0) === 0) return null;
    $langCount = max(1, count($languages));
    $unitsPerItem = 3 + $langCount;   // tampil di tur (infoPin), panorama ada, posisi, + tiap bahasa (judul & isi)
    $done = 0;
    $total = 0;
    $belum = 0; $kurang = 0; $rusak = 0;
    foreach ($report['items'] as $item) {
        $total += $unitsPerItem;
        if ($item['source'] === 'acuan') { $belum++; continue; }
        $done += count(array_filter($item['checks'])) + count(array_filter($item['langs']));
        if ($item['status'] === 'sebagian') $kurang++;
        if ($item['status'] === 'kosong') $rusak++;
    }
    $missing = [];
    if ($belum > 0) $missing[] = $belum . ' Object Informasi dari spreadsheet belum ada di tur';
    if ($rusak > 0) $missing[] = $rusak . ' Object Informasi tidak tampil benar di tur (panorama/posisi/teks Indonesia, atau pin info dimatikan)';
    if ($kurang > 0) $missing[] = $kurang . ' Object Informasi belum lengkap terjemahannya';
    $score = $total > 0 ? (int) floor(($done / $total) * 100) : 0;
    if ($missing === []) $score = 100;
    elseif ($score >= 100) $score = 99;
    return ['score' => $score, 'missing' => $missing, 'count' => $report['pins']];
}

/** Baris Inventaris/Dashboard untuk pin info Smart Kit satu lokasi (bentuk sama dengan baris record oi-database). */
function oiKitInventoryRows(string $tourDir, string $locationId, array $panoramas, string $tourUrl, string $tourName, ?array $acuan): array
{
    $report = oiKitReport($tourDir, $locationId, $panoramas, ['id' => 'Indonesia'], $acuan);
    $rows = [];
    foreach ((array) ($report['items'] ?? []) as $index => $item) {
        if ($item['source'] !== 'kit') continue;
        $rows[] = [
            'url' => $tourUrl,
            'pos' => $item['pos'],
            'tour' => $locationId,
            'tour_name' => $tourName,
            'no' => $index + 1,
            'infoID' => '',
            'nodeID' => (string) ($item['pos']['node'] ?? ''),
            'targetID' => $item['target'],
            'title' => $item['title'],
            'active' => (bool) $report['infoPinOn'],
            'source' => 'kit',
        ];
    }
    return $rows;
}

/** Gabungkan laporan pin Smart Kit ke laporan Daftar Konten record oi-database. */
function oiKitMergeKonten(array $konten, ?array $kit): array
{
    if ($kit === null) return $konten;
    $konten['items'] = array_merge($kit['items'], $konten['items']);
    foreach ($kit['summary'] as $k => $v) $konten['summary'][$k] = (int) ($konten['summary'][$k] ?? 0) + (int) $v;
    $konten['kit'] = $kit;
    return $konten;
}
