<?php
declare(strict_types=1);
/*
 * includes/content-manifest.php - manifest teks tur untuk persetujuan klien.
 *
 * Satu item = satu potongan teks yang bisa disetujui/diganti. ID item stabil dan tidak
 * bergantung nomor baris, jadi web dan workbook memakai kunci yang sama.
 * Hanya membaca sumber tur; tidak menulis apa pun.
 */
require_once __DIR__ . '/review-lib.php';

const CM_CATEGORIES = [
    'pano' => 'Nama Panorama',
    'hotspot' => 'Hotspot',
    'pano-tr' => 'Terjemahan',
    'cms' => 'Sambutan',
    'oi-pin' => 'OI Pin',
    'oi-card' => 'Kartu OI',
    'ai-jegeg' => 'Jegeg Ayu',
    'ai-about' => 'Jegeg Ayu',
    'ai-highlight' => 'Jegeg Ayu',
    'ai-qa' => 'Jegeg Ayu',
    'ai-fact' => 'Jegeg Ayu',
    'ai-story' => 'Cerita Jegeg',
];

/** ID item stabil: sumber + lokasi + record + field + bahasa. */
function cmId(string $slug, string $source, string $record, string $field, string $lang): string
{
    return 'txt:' . substr(sha1($slug . '|' . $source . '|' . $record . '|' . $field . '|' . $lang), 0, 12);
}

/** Hash isi teks, dipakai untuk mendeteksi sumber yang berubah sejak ekspor. */
function cmHash(string $text): string { return substr(sha1($text), 0, 12); }

function cmItem(string $slug, string $location, string $source, string $record, string $field, string $lang, string $text, string $pano = '', string $label = ''): array
{
    return [
        'id' => cmId($slug, $source, $record, $field, $lang),
        'slug' => $slug, 'location' => $location,
        'category' => CM_CATEGORIES[$source] ?? $source,
        'source' => $source, 'record' => $record, 'field' => $field, 'lang' => $lang,
        'pano' => $pano, 'text' => $text, 'hash' => cmHash($text), 'label' => $label,
    ];
}

/** Isi pano.xml: node + hotspot + blok terjemahan. */
function cmParsePano(string $file): array
{
    $xml = (string) @file_get_contents($file);
    $nodes = [];
    preg_match_all('/<panorama\b[^>]*\bid="([^"]+)"[^>]*>(.*?)<\/panorama>/is', $xml, $m, PREG_SET_ORDER);
    foreach ($m as $p) {
        $hotspots = [];
        preg_match_all('/<hotspot\b([^>]*)\/>/i', $p[2], $hm, PREG_SET_ORDER);
        foreach ($hm as $h) {
            $a = parseXmlAttributes($h[1]);
            $hotspots[] = ['url' => trim((string) ($a['url'] ?? '')), 'target' => trim((string) ($a['target'] ?? '')), 'title' => trim(html_entity_decode((string) ($a['title'] ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8'))];
        }
        $nodes[] = ['id' => $p[1], 'hotspots' => $hotspots];
    }
    $translations = [];
    if (preg_match('/<json>(.*?)<\/json>/is', $xml, $jm)) {
        $d = json_decode(html_entity_decode($jm[1], ENT_QUOTES | ENT_XML1, 'UTF-8'), true);
        if (is_array($d['translations'] ?? null)) {
            foreach ($d['translations'] as $src => $vals) if (is_array($vals)) $translations[(string) $src] = array_values($vals);
        }
    }
    return ['nodes' => $nodes, 'translations' => $translations];
}

/** Folder paket Smart Kit satu lokasi. */
function cmSmartPackDir(array $project, string $slug): string
{
    $kit = (array) ($project['smartkit'] ?? []);
    $base = rtrim((string) ($kit['path'] ?? ''), '/\\');
    if ($base === '') $base = rtrim((string) ($project['path'] ?? ''), '/\\') . '/smart-kit';
    $wilayah = cmsCleanKey((string) ($kit['wilayah'] ?? ($project['id'] ?? '')));
    return $base . '/packs/' . $wilayah . '/' . $slug;
}

/** Isi satu berkas JSON paket Smart Kit (array kosong bila tidak ada). */
function cmSmartPackJson(array $project, string $slug, string $file): array
{
    static $cache = [];
    $f = cmSmartPackDir($project, $slug) . '/' . $file;
    if (array_key_exists($f, $cache)) return $cache[$f];
    $j = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return $cache[$f] = is_array($j) ? $j : [];
}

/** content.json Smart Kit lokasi ini (null bila tidak ada). */
function cmSmartContent(array $project, string $slug): ?array
{
    $j = cmSmartPackJson($project, $slug, 'content.json');
    return $j !== [] ? $j : null;
}

/** Kartu OI master: alias lokasi => info_objects[]. */
function cmMasterCards(array $project): array
{
    static $cache = [];
    $key = (string) ($project['id'] ?? $project['path'] ?? '');
    if (isset($cache[$key])) return $cache[$key];
    $f = rtrim((string) $project['path'], '/\\') . '/webview/json/data.json';
    $out = [];
    $j = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    foreach ((array) ($j['subdistricts'] ?? []) as $sub) {
        foreach ((array) ($sub['locations'] ?? []) as $loc) {
            $alias = cmsCleanKey(str_replace('-', '', (string) ($loc['alias'] ?? '')));
            if ($alias === '') continue;
            $out[$alias] = array_merge($out[$alias] ?? [], (array) ($loc['info_objects'] ?? []));
        }
    }
    return $cache[$key] = $out;
}

/** OI pin per lokasi dari assets/main-loader/oi-database.js. */
function cmOiPins(array $project): array
{
    static $cache = [];
    $key = (string) ($project['id'] ?? $project['path'] ?? '');
    if (isset($cache[$key])) return $cache[$key];
    foreach (['/main-loader/oi-database.js', '/oi-database.js'] as $rel) {
        $f = projectAssetsDirectory($project) . $rel;
        if (!is_file($f)) continue;
        try { return $cache[$key] = cmsReadJsObject($f, 'TourDatabase'); } catch (Throwable) { continue; }
    }
    return $cache[$key] = [];
}

/** Record unik di dalam satu sumber: data master kadang punya dua kartu dengan alias sama. */
function cmUniqueRecord(array &$used, string $base): string
{
    $key = $base; $n = 1;
    while (isset($used[$key])) $key = $base . '-' . (++$n);
    return $used[$key] = $key;
}

/** GLOBAL_DATABASE project, dibaca sekali per request. */
function cmDatabase(array $project): array
{
    static $cache = [];
    $key = (string) ($project['id'] ?? $project['path'] ?? '');
    return $cache[$key] ??= rvDatabase($project);
}

/** Item satu lokasi. */
function cmLocationItems(array $project, string $slug, array $tour, string $location): array
{
    $out = [];
    $pano = cmParsePano($tour['dir'] . '/pano.xml');
    $scene = rvSceneNames($project, $slug);
    $content = cmSmartContent($project, $slug) ?? [];
    $titles = [];
    foreach (rvPanoramas($tour) as $rp) $titles[$rp['nodeId']] = $rp['title'];

    // 1) Nama panorama: satu item per node. userdata title, cadangan SCENE_NAMES.
    foreach ($pano['nodes'] as $n) {
        $title = (string) ($titles[$n['id']] ?? '');
        $fallback = trim((string) ($scene[$n['id']] ?? ''));
        $text = rvTitleMissing($title) ? $fallback : $title;
        $out[] = cmItem($slug, $location, 'pano', $n['id'], 'title', 'id', $text, $n['id'], $fallback !== '' ? $fallback : $title);
    }

    // 2) Judul hotspot: record = hash(node + url), karena hotspot tidak punya atribut id.
    $usedHot = [];
    foreach ($pano['nodes'] as $n) {
        foreach ($n['hotspots'] as $h) {
            $rec = cmUniqueRecord($usedHot, substr(sha1($n['id'] . '|' . $h['url']), 0, 12));
            $out[] = cmItem($slug, $location, 'hotspot', $rec, 'title', 'id', $h['title'], $n['id'], $h['target'] !== '' ? $h['target'] : $h['url']);
        }
    }

    // 3) Terjemahan pano: kunci = teks sumber Indonesia, nilai = [en, zh, ar, ''].
    // Hanya terjemahan yang punya induk (nama panorama/judul hotspot) yang tampil di persetujuan.
    $trOwners = [];
    foreach ($out as $it) {
        if ($it['source'] !== 'pano' && $it['source'] !== 'hotspot') continue;
        foreach ([$it['text'], $it['label']] as $v) {
            $k = trim((string) $v);
            if ($k !== '') $trOwners[$k] = true;
        }
    }
    $langs = [0 => 'en', 1 => 'zh', 2 => 'ar'];
    foreach ($pano['translations'] as $src => $vals) {
        $key = trim((string) $src);
        if ($key === '' || !isset($trOwners[$key]) || preg_match('/^default\d*$/i', $key)) continue;
        $record = substr(sha1($src), 0, 12);
        foreach ($langs as $i => $lc) $out[] = cmItem($slug, $location, 'pano-tr', $record, $lc, $lc, (string) ($vals[$i] ?? ''), '', $src);
    }

    // 4) Sambutan CMS: nama lokasi + teks sambutan, 4 bahasa.
    $row = (array) (cmDatabase($project)[$slug]['bahasa'] ?? []);
    foreach ($row as $lc => $tr) {
        if (!is_array($tr)) continue;
        foreach (['lokasi', 'welcomeText'] as $field) {
            $out[] = cmItem($slug, $location, 'cms', (string) $lc, $field, (string) $lc, (string) ($tr[$field] ?? ''));
        }
    }

    // 5) OI pin: judul + label tombol per bahasa.
    $usedPin = [];
    foreach ((array) (cmOiPins($project)[$slug] ?? []) as $pin) {
        if (!is_array($pin)) continue;
        $base = (string) ($pin['route_key'] ?? '');
        if ($base === '') continue;
        $rec = cmUniqueRecord($usedPin, $base);
        $out[] = cmItem($slug, $location, 'oi-pin', $rec, 'title', 'id', (string) ($pin['title'] ?? ''));
        foreach ((array) ($pin['labelTeks'] ?? []) as $lc => $txt) $out[] = cmItem($slug, $location, 'oi-pin', $rec, 'label.' . $lc, (string) $lc, (string) $txt);
    }

    // 6) Kartu OI master: nama + deskripsi per bahasa.
    $usedCard = [];
    foreach (cmMasterCards($project)[cmsCleanKey(str_replace('-', '', $slug))] ?? [] as $card) {
        $base = cmsCleanKey(str_replace('-', '', (string) ($card['translations']['id']['alias'] ?? ''))) ?: (string) ($card['id'] ?? '');
        if ($base === '') continue;
        $rec = cmUniqueRecord($usedCard, $base);
        foreach ((array) ($card['translations'] ?? []) as $lc => $tr) {
            if (!is_array($tr)) continue;
            foreach (['name', 'desc'] as $field) $out[] = cmItem($slug, $location, 'oi-card', $rec, $field, (string) $lc, (string) ($tr[$field] ?? ''));
        }
    }

    // 7) Teks AI Jegeg Ayu per panorama + cerita tur Jegeg dari paket Smart Kit.
    $nodeIds = [];
    foreach ($pano['nodes'] as $n) $nodeIds[$n['id']] = true;
    $sceneNames = [];
    foreach ($out as $it) if ($it['source'] === 'pano') $sceneNames[$it['record']] = (string) $it['text'];
    $i18n = cmSmartPackJson($project, $slug, 'i18n.json');
    $aiLangs = static function (string $text) use ($i18n): array {
        $texts = [];
        if (trim($text) === '') return $texts;
        foreach (['en', 'zh', 'ar'] as $lc) {
            $tr = $i18n[$lc][$text] ?? null;
            if (is_string($tr) && trim($tr) !== '' && $tr !== $text) $texts[$lc] = trim($tr);
        }
        return $texts;
    };

    // 7a) jegeg.json: kalimat sambutan maskot per panorama + kalimat tetap.
    $jegeg = cmSmartPackJson($project, $slug, 'jegeg.json');
    foreach ((array) ($jegeg['scenes'] ?? []) as $node => $text) {
        $node = (string) $node;
        $text = is_string($text) ? trim($text) : '';
        if ($text === '' || !isset($nodeIds[$node])) continue;
        $name = (string) ($sceneNames[$node] ?? '');
        $out[] = cmItem($slug, $location, 'ai-jegeg', $node, 'jegeg', 'id', $text, $node, $name);
        foreach ($aiLangs($text) as $lc => $tr) $out[] = cmItem($slug, $location, 'ai-jegeg', $node, 'jegeg', $lc, $tr, $node, $name);
    }
    foreach ((array) ($jegeg['lines'] ?? []) as $i => $line) {
        $line = is_string($line) ? trim($line) : '';
        if ($line === '') continue;
        $rec = 'line-' . ((int) $i + 1);
        $out[] = cmItem($slug, $location, 'ai-jegeg', $rec, 'line', 'id', $line);
        foreach ($aiLangs($line) as $lc => $tr) $out[] = cmItem($slug, $location, 'ai-jegeg', $rec, 'line', $lc, $tr);
    }

    // 7b) scene-guide.json: cerita panorama, hal menarik, tanya jawab.
    $guide = (array) (cmSmartPackJson($project, $slug, 'scene-guide.json')['SCENE_GUIDE'] ?? []);
    foreach ($guide as $node => $g) {
        $node = (string) $node;
        if (!isset($nodeIds[$node]) || !is_array($g)) continue;
        $name = (string) ($sceneNames[$node] ?? ($g['name'] ?? ''));
        $about = trim((string) ($g['about'] ?? ''));
        if ($about !== '') $out[] = cmItem($slug, $location, 'ai-about', $node, 'about', 'id', $about, $node, $name);
        foreach ((array) ($g['highlights'] ?? []) as $i => $h) {
            $h = is_string($h) ? trim($h) : '';
            if ($h === '') continue;
            $out[] = cmItem($slug, $location, 'ai-highlight', $node, 'highlight.' . ((int) $i + 1), 'id', $h, $node, $name);
        }
        foreach ((array) ($g['qa'] ?? []) as $i => $qa) {
            if (!is_array($qa)) continue;
            $n = (int) $i + 1;
            $q = trim((string) ($qa['q'] ?? ''));
            $a = trim((string) ($qa['a'] ?? ''));
            if ($q !== '') $out[] = cmItem($slug, $location, 'ai-qa', $node, 'qa.' . $n . '.q', 'id', $q, $node, $name);
            if ($a !== '') $out[] = cmItem($slug, $location, 'ai-qa', $node, 'qa.' . $n . '.a', 'id', $a, $node, $name);
        }
    }

    // 7c) content.json FACTS yang terikat ke panorama yang masih ada.
    $usedFact = [];
    foreach ((array) ($content['FACTS'] ?? []) as $i => $f) {
        if (!is_array($f)) continue;
        $node = (string) ($f['scene'] ?? '');
        $text = is_string($f['text'] ?? null) ? trim((string) $f['text']) : '';
        if ($text === '' || $node === '' || !isset($nodeIds[$node])) continue;
        $base = trim((string) ($f['id'] ?? '')) ?: ('fact-' . ((int) $i + 1));
        $rec = cmUniqueRecord($usedFact, $base);
        $out[] = cmItem($slug, $location, 'ai-fact', $rec, 'fact', 'id', $text, $node, (string) ($sceneNames[$node] ?? ''));
    }

    // 7d) story.json: judul + naskah tur cerita Jegeg per pemberhentian, semua bahasa.
    foreach ((array) (cmSmartPackJson($project, $slug, 'story.json')['stops'] ?? []) as $i => $stop) {
        if (!is_array($stop)) continue;
        $node = (string) ($stop['scene'] ?? '');
        if ($node === '' || !isset($nodeIds[$node])) continue;
        $rec = $node . '#stop' . ((int) $i + 1);
        $name = (string) ($sceneNames[$node] ?? '');
        foreach (['title', 'text'] as $field) {
            foreach ((array) ($stop[$field] ?? []) as $lc => $txt) {
                $txt = is_string($txt) ? trim($txt) : '';
                if ($txt === '') continue;
                $out[] = cmItem($slug, $location, 'ai-story', $rec, $field, (string) $lc, $txt, $node, $name);
            }
        }
    }

    return $out;
}

/** Seluruh manifest satu project: ['items'=>[], 'locations'=>[slug=>[...]], 'version'=>string]. */
function cmManifest(array $project, ?array $onlySlugs = null): array
{
    $tours = rvTours((string) $project['path']);
    $db = rvDatabase($project);
    $items = [];
    $locations = [];
    foreach ($tours as $slug => $tour) {
        if ($onlySlugs !== null && !in_array($slug, $onlySlugs, true)) continue;
        $name = (string) ($db[$slug]['bahasa']['id']['lokasi'] ?? '');
        if (trim($name) === '') $name = rvHumanize($slug);
        $list = cmLocationItems($project, $slug, $tour, $name);
        $items = array_merge($items, $list);
        $locations[$slug] = ['slug' => $slug, 'name' => $name, 'total' => count($list)];
    }
    return ['version' => cmManifestVersion($items), 'items' => $items, 'locations' => $locations];
}

/** Versi manifest = hash semua id + hash teks. Berubah bila isi sumber berubah. */
function cmManifestVersion(array $items): string
{
    $parts = [];
    foreach ($items as $i) $parts[] = $i['id'] . ':' . $i['hash'];
    sort($parts);
    return substr(sha1(implode(',', $parts)), 0, 12);
}
