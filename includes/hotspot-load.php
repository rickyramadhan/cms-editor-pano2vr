<?php
declare(strict_types=1);

/**
 * Load Hotspot: panggil kembali POSISI hotspot (pan/tilt) yang pernah diatur lewat CMS setelah pano.xml tertimpa export ulang Pano2VR.
 *
 * Posisi hotspot hanya hidup di pano.xml (<hotspot pan tilt>), jadi export ulang mengembalikannya ke posisi Pano2VR. Setiap kali CMS menggeser
 * hotspot (Kalibrasi Hotspot, "Edit di panorama", editor Object Informasi), posisi baru dicatat ke memori pano.xml
 * (data/pano-memory/.../memory.json › hotspots['node|idHotspot'] = pan, tilt, ref; ref = tujuan hotspot saat dicatat). Berkas ini membandingkan
 * catatan itu dengan pano.xml SEKARANG dan memuat kembali yang berbeda. Tidak ada posisi yang dikarang: yang tidak tercatat tidak disentuh.
 *
 * Pencocokan: kunci 'node|id' (Pano2VR menjaga id nodeNN dan PointNN saat export ulang). Dua pengaman:
 *   - id sama tetapi tujuan (url) berbeda dari saat dicatat (hotspot dihapus lalu dibuat lagi dengan id yang sama) → diberi peringatan, tidak dicentang;
 *   - id tidak ada lagi tetapi tujuan tercatat cocok dengan tepat SATU hotspot lain di panorama itu tanpa catatan sendiri → dipasangkan lewat tujuan.
 * Yang tidak punya pasangan dihitung sebagai "yatim" (hotspot dihapus atau id berubah) dan hanya dilaporkan.
 */
require_once __DIR__ . '/pano-memory.php';
require_once __DIR__ . '/pano-cache.php';
require_once __DIR__ . '/backup-store.php';
if (function_exists('hlScan')) return;

/** Selisih sudut terkecil dalam derajat (359.9 dan -0.1 dianggap sama arah). */
function hlAngleDiff(float $a, float $b): float
{
    $d = fmod(abs($a - $b), 360.0);
    return $d > 180.0 ? 360.0 - $d : $d;
}

/** Angka pan/tilt untuk pano.xml: tiga desimal (sama dengan Kalibrasi Hotspot dan editor langsung). */
function hlFmt(float $value): string
{
    return number_format($value, 3, '.', '');
}

function hlNumber(mixed $value, float $limit): ?float
{
    if (!is_numeric($value) || !is_finite((float) $value) || abs((float) $value) > $limit) return null;
    return (float) $value;
}

/**
 * Apakah sebuah <hotspot> termasuk PENITIKAN navigasi antar-panorama.
 * Video 360, Object Info (<webelement>/ht_info), dan URL Konten (box_ui_location/http/javascript/..) DIKECUALIKAN agar tidak memicu deteksi penitikan baru.
 */
function hlIsPinningHotspot(string $skin, string $url): bool
{
    $skin = trim($skin);
    $url = trim($url);
    if ($skin !== '' && preg_match('/video|360_video|box_ui_location|ht_url|ht_info|webelement/i', $skin)) return false;
    if ($url !== '' && preg_match('/^(?:https?:|javascript:|\.\.\/|\/)/i', $url)) return false;
    return true;
}

/** Hotspot penitikan navigasi dan nama panorama di satu dokumen pano.xml: ['panoramas' => [node => nama], 'hotspots' => ['node|id' => [node, id, title, url, pan, tilt, skin]]]. */
function hlRead(DOMDocument $dom): array
{
    $xpath = new DOMXPath($dom);
    $panoramas = []; $hotspots = [];
    foreach ($xpath->query('//panorama[@id]') ?: [] as $panorama) {
        if (!$panorama instanceof DOMElement) continue;
        $node = $panorama->getAttribute('id');
        $userdata = $xpath->query('./userdata', $panorama)?->item(0);
        $title = $userdata instanceof DOMElement ? trim($userdata->getAttribute('title')) : '';
        $panoramas[$node] = ($title !== '' && !preg_match('/^default\d*$/i', $title)) ? $title : $node;
        foreach ($xpath->query('.//hotspot[@id]', $panorama) ?: [] as $hotspot) {
            if (!$hotspot instanceof DOMElement) continue;
            $id = $hotspot->getAttribute('id');
            $url = trim($hotspot->getAttribute('url'));
            $skin = trim($hotspot->getAttribute('skinid'));
            if (!hlIsPinningHotspot($skin, $url)) continue;
            $hotspots[$node . '|' . $id] = ['node' => $node, 'id' => $id, 'title' => trim($hotspot->getAttribute('title')) ?: $id, 'url' => $url, 'pan' => (float) $hotspot->getAttribute('pan'), 'tilt' => (float) $hotspot->getAttribute('tilt'), 'skin' => $skin];
        }
    }
    return ['panoramas' => $panoramas, 'hotspots' => $hotspots];
}

/** Atribut XML ringan dari potongan tag untuk pemindaian cepat lintas puluhan tur. */
function hlParseAttrs(string $attrText): array
{
    $out = [];
    if (preg_match_all('/([a-zA-Z0-9_:-]+)="([^"]*)"/', $attrText, $m, PREG_SET_ORDER)) {
        foreach ($m as $pair) $out[strtolower($pair[1])] = html_entity_decode($pair[2], ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
    return $out;
}

/**
 * Asal penitikan satu hotspot navigasi, dibaca dari atribut <hotspot> pano.xml (urutan atribut seperti di berkas):
 *  'ai'   = ditulis generator AI langsung (urutan atribut baku: skinid, id, title, url, pan, tilt) atau posisinya ditata AI/skrip
 *           (pan DAN tilt bilangan bulat, mis. pan="-8.000" tilt="-16.000");
 *  'p2vr' = bawaan export Pano2VR: urutan atribut acak khas Pano2VR dan sudut desimal hasil klik di editor (mis. pan="-242.137").
 * Hotspot Pano2VR yang digeser manual lewat editor CMS (kelipatan 0,01°) tetap terbaca 'p2vr'.
 */
function hlHotspotOrigin(array $attrs): string
{
    if (array_slice(array_keys($attrs), 0, 6) === ['skinid', 'id', 'title', 'url', 'pan', 'tilt']) return 'ai';
    $whole = static fn(mixed $v): bool => (bool) preg_match('/^-?\d+(?:\.0+)?$/', trim((string) $v));
    return isset($attrs['pan'], $attrs['tilt']) && $whole($attrs['pan']) && $whole($attrs['tilt']) ? 'ai' : 'p2vr';
}

/**
 * Ringkasan asal penitikan sebuah snapshot (hlSnapshotFromXml): jumlah hotspot AI / Pano2VR dan jenisnya
 * ('ai' semua AI, 'p2vr' semua Pano2VR, 'mix' campuran, 'none' belum ada hotspot navigasi). $keys = batasi ke hotspot tertentu (mis. yang berubah).
 *
 * @return array{ai:int, p2vr:int, total:int, kind:string}
 */
function hlOriginSummary(array $snap, ?array $keys = null): array
{
    $origin = is_array($snap['origin'] ?? null) ? $snap['origin'] : [];
    if ($keys !== null) $origin = array_intersect_key($origin, array_fill_keys($keys, true));
    $counts = array_count_values(array_values($origin));
    $ai = (int) ($counts['ai'] ?? 0);
    $p2vr = (int) ($counts['p2vr'] ?? 0);
    $total = $ai + $p2vr;
    return ['ai' => $ai, 'p2vr' => $p2vr, 'total' => $total, 'kind' => $total === 0 ? 'none' : ($p2vr === 0 ? 'ai' : ($ai === 0 ? 'p2vr' : 'mix'))];
}

/** Kunci hotspot ('node|id') di $now yang baru atau berubah tujuan/posisinya dibanding snapshot $old. */
function hlChangedKeys(array $old, array $now): array
{
    $oldH = is_array($old['hotspots'] ?? null) ? $old['hotspots'] : [];
    $out = [];
    foreach ((array) ($now['hotspots'] ?? []) as $k => $cur) {
        $prev = $oldH[$k] ?? null;
        if (!is_array($prev)
            || trim((string) ($prev['url'] ?? '')) !== trim((string) ($cur['url'] ?? ''))
            || hlAngleDiff((float) ($prev['pan'] ?? 0), (float) ($cur['pan'] ?? 0)) > 0.15
            || abs((float) ($prev['tilt'] ?? 0) - (float) ($cur['tilt'] ?? 0)) > 0.15) $out[] = (string) $k;
    }
    return $out;
}

/**
 * Snapshot deterministik KHUSUS penitikan hotspot navigasi + daftar panorama dari teks pano.xml.
 * Perubahan Video 360, Object Info (<webelement>), URL Konten (box_ui_location/http), maupun judul/terjemahan TIDAK mengubah hash ini.
 * 'origin' (asal penitikan per hotspot, lihat hlHotspotOrigin) hanya informasi tampilan: tidak ikut hash dan tidak disimpan ke memori.
 *
 * @return array{hash:string, panoramas:string[], hotspots:array<string, array{url:string, pan:float, tilt:float, skin:string}>, origin:array<string, string>}
 */
function hlSnapshotFromXml(string $xml): array
{
    $panoramas = [];
    $hotspots = [];
    $origin = [];
    if (preg_match_all('/<panorama\b((?:[^>"]|"[^"]*")*)>(.*?)<\/panorama>/is', $xml, $nodes, PREG_SET_ORDER)) {
        foreach ($nodes as $node) {
            $pa = hlParseAttrs($node[1]);
            $nid = trim((string) ($pa['id'] ?? ''));
            if ($nid === '') continue;
            $panoramas[] = $nid;
            if (preg_match_all('/<hotspot\b((?:[^>"]|"[^"]*")*)\/?>/i', $node[2], $spots)) {
                foreach ($spots[1] as $attrText) {
                    $ha = hlParseAttrs($attrText);
                    $hid = trim((string) ($ha['id'] ?? ''));
                    if ($hid === '') continue;
                    $url = trim((string) ($ha['url'] ?? ''));
                    $skin = trim((string) ($ha['skinid'] ?? ''));
                    if (!hlIsPinningHotspot($skin, $url)) continue;
                    $hotspots[$nid . '|' . $hid] = [
                        'url' => $url,
                        'pan' => round((float) ($ha['pan'] ?? 0), 2),
                        'tilt' => round((float) ($ha['tilt'] ?? 0), 2),
                        'skin' => $skin,
                    ];
                    $origin[$nid . '|' . $hid] = hlHotspotOrigin($ha);
                }
            }
        }
    }
    sort($panoramas, SORT_NATURAL);
    ksort($hotspots, SORT_NATURAL);
    $hash = $panoramas === [] && $hotspots === [] ? '' : sha1((string) json_encode(['p' => $panoramas, 'h' => $hotspots], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return ['hash' => $hash, 'panoramas' => $panoramas, 'hotspots' => $hotspots, 'origin' => $origin];
}

/** Baca snapshot penitikan dari berkas pano.xml (di-cache per request berdasarkan jalur + mtime; $fresh=true memaksa baca ulang). */
function hlSnapshotFromFile(string $panoFile, bool $fresh = false): array
{
    static $cache = [];
    $norm = str_replace('\\', '/', $panoFile);
    if ($fresh) {
        clearstatcache(true, $norm);
        foreach (array_keys($cache) as $k) if (str_starts_with($k, $norm . '|')) unset($cache[$k]);
    }
    $mtime = @filemtime($norm);
    $size = @filesize($norm);
    $ck = $norm . '|' . ($mtime ?: 0) . '|' . ($size ?: 0);
    if (!$fresh && isset($cache[$ck])) return $cache[$ck];
    if (!is_file($norm)) return ['hash' => '', 'panoramas' => [], 'hotspots' => []];
    $read = static function () use ($norm): array { $xml = @file_get_contents($norm); return is_string($xml) ? hlSnapshotFromXml($xml) : ['hash' => '', 'panoramas' => [], 'hotspots' => []]; };
    // cache berkas per pano.xml (mtime+ukuran): sidebar memeriksa export baru di SEMUA tur tiap halaman; $fresh = selalu urai ulang
    return $cache[$ck] = $fresh ? $read() : panoCached($norm, 'pinsnap', '', __FILE__, $read);
}

/** Bandingkan dua snapshot penitikan (lama vs sekarang). */
function hlCompareSnapshots(array $old, array $now): array
{
    $oldP = array_fill_keys(array_map('strval', (array) ($old['panoramas'] ?? [])), true);
    $nowP = array_fill_keys(array_map('strval', (array) ($now['panoramas'] ?? [])), true);
    $addedNodes = count(array_diff_key($nowP, $oldP));
    $removedNodes = count(array_diff_key($oldP, $nowP));

    $oldH = is_array($old['hotspots'] ?? null) ? $old['hotspots'] : [];
    $nowH = is_array($now['hotspots'] ?? null) ? $now['hotspots'] : [];
    $addedHs = 0; $removedHs = 0; $movedHs = 0; $relinkedHs = 0;
    foreach ($nowH as $k => $cur) {
        if (!isset($oldH[$k]) || !is_array($oldH[$k])) { $addedHs++; continue; }
        $prev = $oldH[$k];
        if (trim((string) ($prev['url'] ?? '')) !== trim((string) ($cur['url'] ?? ''))) $relinkedHs++;
        if (hlAngleDiff((float) ($prev['pan'] ?? 0), (float) ($cur['pan'] ?? 0)) > 0.15 || abs((float) ($prev['tilt'] ?? 0) - (float) ($cur['tilt'] ?? 0)) > 0.15) $movedHs++;
    }
    foreach ($oldH as $k => $_) if (!isset($nowH[$k])) $removedHs++;
    return [
        'addedNodes' => $addedNodes,
        'removedNodes' => $removedNodes,
        'addedHotspots' => $addedHs,
        'removedHotspots' => $removedHs,
        'movedHotspots' => $movedHs,
        'relinkedHotspots' => $relinkedHs,
    ];
}

/** Ringkas perubahan penitikan menjadi label Indonesia singkat. */
function hlFormatChangeSummary(array $d): string
{
    $parts = [];
    if (($d['addedNodes'] ?? 0) > 0) $parts[] = $d['addedNodes'] . ' panorama baru';
    if (($d['removedNodes'] ?? 0) > 0) $parts[] = $d['removedNodes'] . ' panorama dihapus';
    if (($d['addedHotspots'] ?? 0) > 0) $parts[] = $d['addedHotspots'] . ' hotspot baru';
    if (($d['removedHotspots'] ?? 0) > 0) $parts[] = $d['removedHotspots'] . ' hotspot dihapus';
    if (($d['relinkedHotspots'] ?? 0) > 0) $parts[] = $d['relinkedHotspots'] . ' tujuan berubah';
    $moved = max((int) ($d['movedHotspots'] ?? 0), (int) ($d['differ'] ?? 0));
    if ($moved > 0) $parts[] = $moved . ' posisi berubah';
    if (($d['orphans'] ?? 0) > 0 && ($d['removedHotspots'] ?? 0) === 0) $parts[] = $d['orphans'] . ' titik lama tidak ditemukan';
    return implode(' · ', $parts);
}

/**
 * Bandingkan snapshot penitikan pano.xml saat ini dengan paket Smart Kit (scenes.js / .pinning.json).
 * Hanya memeriksa daftar scene dan link navigasi (to, pan, tilt); Video, Object Info, dan URL konten diabaikan.
 */
function hlCompareWithSmartPack(array $nowSnap, string $packDir): array
{
    $empty = ['changed' => false, 'ignored' => false, 'hash' => $nowSnap['hash'], 'xmlScenes' => count($nowSnap['panoramas']), 'packScenes' => 0, 'addedScenes' => 0, 'removedScenes' => 0, 'addedLinks' => 0, 'removedLinks' => 0, 'movedLinks' => 0, 'summary' => ''];
    $scenesFile = rtrim($packDir, '/\\') . '/scenes.js';
    if ($nowSnap['hash'] === '' || !is_file($scenesFile)) return $empty;

    $metaFile = rtrim($packDir, '/\\') . '/.pinning.json';
    $meta = is_file($metaFile) ? json_decode((string) @file_get_contents($metaFile), true) : null;
    $meta = is_array($meta) ? $meta : [];
    if (($meta['ignoredHash'] ?? '') !== '' && $meta['ignoredHash'] === $nowSnap['hash']) {
        $empty['ignored'] = true;
        $empty['packScenes'] = count((array) ($meta['panoramas'] ?? $nowSnap['panoramas']));
        return $empty;
    }

    // Jika .pinning.json sudah ada (dibuat saat bangun paket), bandingkan langsung ke snapshot itu (paling akurat & cepat).
    if (!empty($meta['hash']) && is_array($meta['hotspots'] ?? null)) {
        if ($meta['hash'] === $nowSnap['hash']) {
            $empty['packScenes'] = count((array) ($meta['panoramas'] ?? []));
            return $empty;
        }
        $diff = hlCompareSnapshots($meta, $nowSnap);
        $total = $diff['addedNodes'] + $diff['removedNodes'] + $diff['addedHotspots'] + $diff['removedHotspots'] + $diff['movedHotspots'] + $diff['relinkedHotspots'];
        $summary = hlFormatChangeSummary($diff);
        return [
            'changed' => $total > 0,
            'ignored' => false,
            'hash' => $nowSnap['hash'],
            'xmlScenes' => count($nowSnap['panoramas']),
            'packScenes' => count((array) ($meta['panoramas'] ?? [])),
            'addedScenes' => $diff['addedNodes'],
            'removedScenes' => $diff['removedNodes'],
            'addedLinks' => $diff['addedHotspots'],
            'removedLinks' => $diff['removedHotspots'],
            'movedLinks' => $diff['movedHotspots'] + $diff['relinkedHotspots'],
            'summary' => $summary !== '' ? $summary : 'Penitikan berubah',
        ];
    }

    // Cadangan untuk paket lama yang dibangun sebelum .pinning.json ada: baca order + byId[node].links dari scenes.js.
    $raw = (string) @file_get_contents($scenesFile);
    if (!preg_match('~window\.SMART_SCENES\s*=\s*(\{.*\})\s*;?\s*$~s', $raw, $m)) return $empty;
    $sc = json_decode($m[1], true);
    if (!is_array($sc)) return $empty;

    $scNodes = array_fill_keys(array_map('strval', (array) ($sc['order'] ?? [])), true);
    $xmlNodes = array_fill_keys($nowSnap['panoramas'], true);
    $addedScenes = count(array_diff_key($xmlNodes, $scNodes));
    $removedScenes = count(array_diff_key($scNodes, $xmlNodes));

    // Kelompokkan link navigasi per node dari pano.xml (hanya url "{node}" seperti build-pack.py).
    $xmlByNode = [];
    foreach ($nowSnap['hotspots'] as $k => $h) {
        [$nid] = explode('|', (string) $k, 2);
        if (!preg_match('/^\{([^}]+)\}$/', (string) $h['url'], $tm)) continue;
        $xmlByNode[$nid][] = ['to' => $tm[1], 'pan' => (float) $h['pan'], 'tilt' => (float) $h['tilt']];
    }
    $addedLinks = 0; $removedLinks = 0; $movedLinks = 0;
    $byId = is_array($sc['byId'] ?? null) ? $sc['byId'] : [];
    foreach ($xmlNodes as $nid => $_) {
        if (!isset($scNodes[$nid])) { $addedLinks += count($xmlByNode[$nid] ?? []); continue; }
        $scLinks = [];
        foreach ((array) ($byId[$nid]['links'] ?? []) as $lk) {
            if (!is_array($lk)) continue;
            $scLinks[] = ['to' => (string) ($lk['to'] ?? ''), 'pan' => (float) ($lk['pan'] ?? 0), 'tilt' => (float) ($lk['tilt'] ?? 0)];
        }
        $xl = $xmlByNode[$nid] ?? [];
        // Pasangkan berdasarkan tujuan `to` (berurutan bila ada lebih dari satu ke tujuan sama)
        $usedSc = [];
        foreach ($xl as $xItem) {
            $bestIdx = null; $bestDist = 9999.0;
            foreach ($scLinks as $si => $sItem) {
                if (isset($usedSc[$si]) || $sItem['to'] !== $xItem['to']) continue;
                $dist = hlAngleDiff($xItem['pan'], $sItem['pan']) + abs($xItem['tilt'] - $sItem['tilt']);
                if ($dist < $bestDist) { $bestDist = $dist; $bestIdx = $si; }
            }
            if ($bestIdx === null) { $addedLinks++; continue; }
            $usedSc[$bestIdx] = true;
            if (hlAngleDiff($xItem['pan'], $scLinks[$bestIdx]['pan']) > 0.15 || abs($xItem['tilt'] - $scLinks[$bestIdx]['tilt']) > 0.15) $movedLinks++;
        }
        $removedLinks += max(0, count($scLinks) - count($usedSc));
    }
    $total = $addedScenes + $removedScenes + $addedLinks + $removedLinks + $movedLinks;
    $summary = hlFormatChangeSummary([
        'addedNodes' => $addedScenes, 'removedNodes' => $removedScenes,
        'addedHotspots' => $addedLinks, 'removedHotspots' => $removedLinks,
        'movedHotspots' => $movedLinks,
    ]);
    return [
        'changed' => $total > 0,
        'ignored' => false,
        'hash' => $nowSnap['hash'],
        'xmlScenes' => count($nowSnap['panoramas']),
        'packScenes' => count($scNodes),
        'addedScenes' => $addedScenes,
        'removedScenes' => $removedScenes,
        'addedLinks' => $addedLinks,
        'removedLinks' => $removedLinks,
        'movedLinks' => $movedLinks,
        'summary' => $summary !== '' ? $summary : 'Penitikan berubah',
    ];
}

/** Simpan metadata snapshot penitikan milik paket Smart Kit (dipanggil setelah Bangun Paket atau saat Abaikan di Smart Hub). */
function hlWriteSmartPackPinning(string $packDir, array $snap, string $ignoredHash = ''): void
{
    if (!is_dir($packDir) || $snap['hash'] === '') return;
    $payload = [
        'hash' => $snap['hash'],
        'panoramas' => $snap['panoramas'],
        'hotspots' => $snap['hotspots'],
        'at' => date('c'),
        'ignoredHash' => $ignoredHash,
    ];
    @file_put_contents(rtrim($packDir, '/\\') . '/.pinning.json', json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

/**
 * Deteksi penitikan hotspot baru di CMS untuk satu tur (bisa dipanggil cepat di sidebar/dashboard maupun detail di halaman lokasi).
 * Hanya mendeteksi perubahan penitikan hotspot navigasi & daftar panorama; Video, Object Info, dan URL Konten diabaikan.
 */
function hlDetectPinningChange(string $tourDir, ?array $memory = null, ?string $packDir = null): array
{
    $panoFile = rtrim($tourDir, '/\\') . '/pano.xml';
    $now = hlSnapshotFromFile($panoFile);
    $memory = $memory ?? (panoMemoryLoad($tourDir) ?? panoMemoryEmpty());
    $pinMem = is_array($memory['pinning'] ?? null) ? $memory['pinning'] : [];
    $base = [
        'hasChange' => false, 'ignored' => false, 'hash' => $now['hash'],
        'canRestoreOld' => false, 'differ' => 0, 'restorable' => 0, 'warn' => 0, 'orphans' => 0,
        'addedNodes' => 0, 'removedNodes' => 0, 'addedHotspots' => 0, 'removedHotspots' => 0, 'movedHotspots' => 0, 'relinkedHotspots' => 0,
        'totalChanges' => 0, 'summaryText' => '', 'updated' => (string) ($memory['updated'] ?? ''),
        // asal penitikan seluruh tur (AI vs bawaan Pano2VR) + asal hotspot yang berubah (null = tidak diketahui per hotspot); untuk chip daftar Lokasi
        'origin' => hlOriginSummary($now), 'changeOrigin' => null,
    ];
    $changedKeys = [];
    if ($now['hash'] === '') return $base;

    // Jika pengguna sudah memilih "Abaikan / Pakai penitikan baru" untuk hash persis ini, sembunyikan notifikasi sampai pano.xml berubah lagi.
    if (($pinMem['ignoredHash'] ?? '') !== '' && $pinMem['ignoredHash'] === $now['hash']) {
        $base['ignored'] = true;
        return $base;
    }

    // 1. Cek perbedaan dengan posisi hotspot lama yang pernah dicatat CMS (memory.json › hotspots)
    $entries = hlMemoryEntries($memory);
    $differ = 0; $warn = 0; $orphans = 0;
    if ($entries !== []) {
        $nowH = $now['hotspots'];
        $nowNodes = array_fill_keys($now['panoramas'], true);
        $claimed = [];
        foreach ($entries as $key => $entry) {
            $target = isset($nowH[$key]) ? $key : null;
            $match = 'id';
            if ($target === null) {
                [$node] = explode('|', $key, 2);
                $cands = [];
                if ($entry['ref'] !== '' && isset($nowNodes[$node])) {
                    foreach ($nowH as $hk => $hv) {
                        [$hn] = explode('|', (string) $hk, 2);
                        if ($hn === $node && $hv['url'] === $entry['ref'] && !isset($entries[$hk]) && !isset($claimed[$hk])) $cands[] = (string) $hk;
                    }
                }
                if (count($cands) !== 1) { $orphans++; continue; }
                $target = $cands[0]; $match = 'tujuan'; $claimed[$target] = true;
            }
            $cur = $nowH[$target];
            $toPan = $entry['pan'] ?? $cur['pan']; $toTilt = $entry['tilt'] ?? $cur['tilt'];
            if (hlAngleDiff((float) $cur['pan'], (float) $toPan) <= 0.05 && abs((float) $cur['tilt'] - (float) $toTilt) <= 0.05) continue;
            $differ++;
            $changedKeys[] = $target;
            if ($match === 'id' && $entry['ref'] !== '' && $cur['url'] !== $entry['ref']) $warn++;
        }
    }

    // 2. Cek perbedaan struktur penitikan dibanding snapshot baseline terakhir di memory.json › pinning
    $diff = ['addedNodes' => 0, 'removedNodes' => 0, 'addedHotspots' => 0, 'removedHotspots' => 0, 'movedHotspots' => 0, 'relinkedHotspots' => 0];
    if (!empty($pinMem['hash']) && $pinMem['hash'] !== $now['hash'] && is_array($pinMem['hotspots'] ?? null)) {
        $diff = hlCompareSnapshots($pinMem, $now);
        $changedKeys = array_merge($changedKeys, hlChangedKeys($pinMem, $now));
    } elseif (empty($pinMem['hash']) && $packDir !== null && is_file(rtrim($packDir, '/\\') . '/scenes.js')) {
        // Tur lama yang belum pernah punya snapshot pinning di memory.json: deteksi bila jumlah/daftar scene atau link di pano.xml sudah berubah dari paket lama.
        $sp = hlCompareWithSmartPack($now, $packDir);
        if ($sp['changed'] && ($sp['addedScenes'] > 0 || $sp['removedScenes'] > 0 || $sp['addedLinks'] > 0 || $sp['removedLinks'] > 0)) {
            $diff['addedNodes'] = $sp['addedScenes'];
            $diff['removedNodes'] = $sp['removedScenes'];
            $diff['addedHotspots'] = $sp['addedLinks'];
            $diff['removedHotspots'] = $sp['removedLinks'];
            $diff['movedHotspots'] = $sp['movedLinks'];
        }
    }

    $structTotal = $diff['addedNodes'] + $diff['removedNodes'] + $diff['addedHotspots'] + $diff['removedHotspots'] + $diff['movedHotspots'] + $diff['relinkedHotspots'];
    $hasChange = $differ > 0 || $orphans > 0 || $structTotal > 0;
    $info = array_merge($base, $diff);
    $info['hasChange'] = $hasChange;
    $info['canRestoreOld'] = $differ > 0;
    $info['differ'] = $differ;
    $info['restorable'] = max(0, $differ - $warn);
    $info['warn'] = $warn;
    $info['orphans'] = $orphans;
    $info['totalChanges'] = $structTotal > 0 ? max($structTotal, $differ) : ($differ + $orphans);
    $info['summaryText'] = $hasChange ? hlFormatChangeSummary($info) : '';
    if ($hasChange && $changedKeys !== []) $info['changeOrigin'] = hlOriginSummary($now, array_values(array_unique($changedKeys)));
    return $info;
}

/**
 * Chip asal penitikan untuk kartu daftar Lokasi (views/app.php), dari hasil hlDetectPinningChange.
 * Mengembalikan ['origin' => chip asal seluruh tur, 'change' => label & catatan asal penitikan baru (null bila tidak ada perubahan)].
 * kind: ai | p2vr | mix | none.
 */
function hlOriginChips(?array $pin): array
{
    $o = is_array($pin['origin'] ?? null) ? $pin['origin'] : null;
    if ($o === null) return ['origin' => null, 'change' => null];
    $count = static fn(array $s): string => $s['ai'] . ' hotspot oleh AI, ' . $s['p2vr'] . ' bawaan Pano2VR';
    $rule = ' AI = ditulis generator AI atau sudut bulat hasil penataan otomatis; Pano2VR = posisi hasil klik di editor Pano2VR.';
    $origin = match ($o['kind']) {
        'ai' => ['kind' => 'ai', 'label' => 'Penitikan AI', 'tip' => 'Penitikan AI: semua ' . $o['total'] . ' hotspot navigasi ditempatkan AI.' . $rule],
        'p2vr' => ['kind' => 'p2vr', 'label' => 'Penitikan Pano2VR', 'tip' => 'Penitikan bawaan Pano2VR: semua ' . $o['total'] . ' hotspot navigasi dari hasil export Pano2VR.' . $rule],
        'mix' => ['kind' => 'mix', 'label' => 'Penitikan AI ' . $o['ai'] . '/' . $o['total'], 'tip' => 'Penitikan campuran: ' . $count($o) . '.' . $rule],
        default => ['kind' => 'none', 'label' => 'Belum ada penitikan', 'tip' => 'pano.xml belum punya hotspot navigasi antar-panorama.'],
    };
    $change = null;
    if (!empty($pin['hasChange'])) {
        $c = is_array($pin['changeOrigin'] ?? null) ? $pin['changeOrigin'] : null;
        $kind = $c !== null && $c['total'] > 0 ? $c['kind'] : '';
        $note = $kind !== '' ? ' Asal hotspot yang berubah: ' . $count($c) . '.' : '';
        if ($kind === '' && in_array($o['kind'], ['ai', 'p2vr'], true)) {   // perubahan tidak terlacak per hotspot (mis. dibanding paket Smart Kit lama), tapi seluruh tur sejenis
            $kind = $o['kind'];
            $note = ' Seluruh ' . $o['total'] . ' hotspot navigasi tur ini ' . ($kind === 'ai' ? 'ditempatkan AI' : 'bawaan Pano2VR') . '.';
        }
        $change = [
            'kind' => $kind,
            'label' => 'Penitikan baru' . (['ai' => ' · AI', 'p2vr' => ' · Pano2VR', 'mix' => ' · campuran'][$kind] ?? ''),
            'note' => $note,
        ];
    }
    return ['origin' => $origin, 'change' => $change];
}

/**
 * Abaikan notifikasi penitikan baru untuk pano.xml saat ini (terima penitikan baru sebagai baseline CMS).
 * Notifikasi akan muncul lagi otomatis bila pano.xml mengalami perubahan penitikan lagi di kemudian hari.
 */
function hlIgnorePinning(string $tourDir): array
{
    $panoFile = rtrim($tourDir, '/\\') . '/pano.xml';
    $snap = hlSnapshotFromFile($panoFile, true);
    if ($snap['hash'] === '') throw new RuntimeException('pano.xml tidak dapat dibaca.');
    $memory = panoMemoryLoad($tourDir) ?? panoMemoryEmpty();
    $memory['pinning'] = [
        'hash' => $snap['hash'],
        'panoramas' => $snap['panoramas'],
        'hotspots' => $snap['hotspots'],
        'at' => date('c'),
        'ignoredHash' => $snap['hash'],
    ];
    panoMemoryWrite($tourDir, $memory);
    return ['hash' => $snap['hash'], 'panoramas' => count($snap['panoramas']), 'hotspots' => count($snap['hotspots'])];
}

/** Pastikan snapshot penitikan di memory.json tersinkron dengan pano.xml saat ini (dipanggil setelah Apply). */
function hlSyncPinningBaseline(string $tourDir): void
{
    $panoFile = rtrim($tourDir, '/\\') . '/pano.xml';
    $snap = hlSnapshotFromFile($panoFile, true);
    if ($snap['hash'] === '') return;
    $memory = panoMemoryLoad($tourDir) ?? panoMemoryEmpty();
    $memory['pinning'] = [
        'hash' => $snap['hash'],
        'panoramas' => $snap['panoramas'],
        'hotspots' => $snap['hotspots'],
        'at' => date('c'),
        'ignoredHash' => '',
    ];
    panoMemoryWrite($tourDir, $memory);
}

/** Catatan posisi di memori: ['node|id' => ['pan' => ?float, 'tilt' => ?float, 'ref' => string]]; entri tanpa pan maupun tilt dilewati. Tahan terhadap 'hotspots' berupa [] (tur tanpa catatan). */
function hlMemoryEntries(array $memory): array
{
    $store = $memory['hotspots'] ?? [];
    if (!is_array($store)) return [];
    $out = [];
    foreach ($store as $key => $fields) {
        if (!is_array($fields) || !str_contains((string) $key, '|')) continue;
        $pan = hlNumber($fields['pan'] ?? null, 3600); $tilt = hlNumber($fields['tilt'] ?? null, 90);
        if ($pan === null && $tilt === null) continue;
        $out[(string) $key] = ['pan' => $pan, 'tilt' => $tilt, 'ref' => trim((string) ($fields['ref'] ?? ''))];
    }
    return $out;
}

/** Catat posisi hotspot yang baru digeser lewat CMS: $rows = ['node|id' => ['pan' => float, 'tilt' => float, 'ref' => url hotspot saat ini]]. */
function hlRemember(string $tourDir, array $rows): void
{
    $edits = [];
    foreach ($rows as $key => $row) {
        if (!is_array($row) || !isset($row['pan'], $row['tilt'])) continue;
        $edits[(string) $key] = ['pan' => hlFmt((float) $row['pan']), 'tilt' => hlFmt((float) $row['tilt']), 'ref' => trim((string) ($row['ref'] ?? ''))];
    }
    if ($edits !== []) panoMemoryRecord($tourDir, ['hotspots' => $edits]);
}

/** Tujuan (url) tiap hotspot di sebuah dokumen pano.xml berupa teks: ['node|id' => url]. */
function hlUrlMap(string $xml): array
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    if (!@$dom->loadXML($xml)) return [];
    $out = [];
    foreach (hlRead($dom)['hotspots'] as $key => $hotspot) $out[$key] = $hotspot['url'];
    return $out;
}

/**
 * Bandingkan catatan memori dengan pano.xml.
 *
 * @return array{summary: array<string,int>, items: array[], orphans: string[]}
 *   items: hotspot yang posisinya berbeda dari catatan: key (kunci memori), node, panorama, id (hotspot SEKARANG), title, url, skin, from {pan,tilt}, to {pan,tilt},
 *          match ('id' | 'tujuan'), warn (teks peringatan atau '')
 */
function hlScan(DOMDocument $dom, array $memory): array
{
    $read = hlRead($dom);
    $entries = hlMemoryEntries($memory);
    $claimed = [];   // kunci hotspot SEKARANG yang sudah dipasangkan lewat tujuan
    $items = []; $orphans = []; $same = 0;

    foreach ($entries as $key => $entry) {
        $target = isset($read['hotspots'][$key]) ? $key : null;
        $match = 'id';
        if ($target === null) {   // id tidak ada lagi: cari lewat tujuan yang dicatat, hanya bila hasilnya tak ambigu
            [$node] = explode('|', $key, 2);
            $candidates = [];
            if ($entry['ref'] !== '' && isset($read['panoramas'][$node])) {
                foreach ($read['hotspots'] as $hotKey => $hotspot) if ($hotspot['node'] === $node && $hotspot['url'] === $entry['ref'] && !isset($entries[$hotKey]) && !isset($claimed[$hotKey])) $candidates[] = $hotKey;
            }
            if (count($candidates) !== 1) { $orphans[] = $key; continue; }
            $target = $candidates[0]; $match = 'tujuan'; $claimed[$target] = true;
        }
        $hotspot = $read['hotspots'][$target];
        $toPan = $entry['pan'] ?? $hotspot['pan']; $toTilt = $entry['tilt'] ?? $hotspot['tilt'];
        if (hlAngleDiff($hotspot['pan'], $toPan) <= 0.0005 && abs($hotspot['tilt'] - $toTilt) <= 0.0005) { $same++; continue; }
        $warn = '';
        if ($match === 'id' && $entry['ref'] !== '' && $hotspot['url'] !== $entry['ref']) $warn = 'Tujuan hotspot ini sekarang ' . ($hotspot['url'] !== '' ? $hotspot['url'] : '(kosong)') . ', berbeda dari saat posisinya dicatat (' . $entry['ref'] . '). Mungkin ini hotspot lain dengan id yang sama.';
        $items[] = ['key' => $key, 'node' => $hotspot['node'], 'panorama' => $read['panoramas'][$hotspot['node']] ?? $hotspot['node'], 'id' => $hotspot['id'], 'title' => $hotspot['title'], 'url' => $hotspot['url'], 'skin' => $hotspot['skin'],
            'from' => ['pan' => $hotspot['pan'], 'tilt' => $hotspot['tilt']], 'to' => ['pan' => $toPan, 'tilt' => $toTilt], 'match' => $match, 'warn' => $warn];
    }
    usort($items, static fn(array $a, array $b): int => strnatcasecmp($a['node'] . '|' . $a['id'], $b['node'] . '|' . $b['id']));
    $warned = count(array_filter($items, static fn(array $item): bool => $item['warn'] !== ''));
    return ['summary' => ['hotspots' => count($read['hotspots']), 'remembered' => count($entries), 'same' => $same, 'differ' => count($items), 'restorable' => count($items) - $warned, 'warn' => $warned, 'orphans' => count($orphans)], 'items' => $items, 'orphans' => array_slice($orphans, 0, 12)];
}

/** Pindai satu tur: pano.xml + memorinya. Tidak menulis apa pun. Tambahan 'updated' + 'pinning' (deteksi penitikan baru). */
function hlScanTour(string $tourDir, ?string $packDir = null): array
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    if (!@$dom->load($tourDir . '/pano.xml')) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
    $memory = panoMemoryLoad($tourDir) ?? panoMemoryEmpty();
    return hlScan($dom, $memory) + ['updated' => (string) ($memory['updated'] ?? ''), 'pinning' => hlDetectPinningChange($tourDir, $memory, $packDir)];
}

/**
 * Muat kembali posisi hotspot terpilih ke pano.xml. $keys = kunci memori ('node|id') dari hasil pindai. Pindai diulang di server (posisi tidak dipercaya dari klien).
 * pano.xml dicadangkan dulu (data/backups, jenis "media"). Hotspot yang dipasangkan lewat tujuan juga dipindahkan catatannya ke id barunya.
 *
 * @return array{applied: int, keys: string[], backup: string, rebound: int}
 */
function hlApply(string $panoFile, array $keys): array
{
    $tourDir = dirname($panoFile);
    $keys = array_values(array_unique(array_map('strval', array_slice($keys, 0, 1000))));
    if ($keys === []) throw new RuntimeException('Pilih hotspot yang akan dimuat.');
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
    $memory = panoMemoryLoad($tourDir);
    if ($memory === null) throw new RuntimeException('Belum ada posisi hotspot tersimpan untuk lokasi ini.');
    $scan = hlScan($dom, $memory);
    $chosen = array_values(array_filter($scan['items'], static fn(array $item): bool => in_array($item['key'], $keys, true)));
    if ($chosen === []) throw new RuntimeException('Hotspot yang dipilih sudah sesuai dengan catatan, tidak ada yang perlu dimuat.');

    $xpath = new DOMXPath($dom);
    $rebound = 0;
    foreach ($chosen as $item) {
        $element = $xpath->query('//panorama[@id=' . panoMemoryLiteral($item['node']) . ']//hotspot[@id=' . panoMemoryLiteral($item['id']) . ']')?->item(0);
        if (!$element instanceof DOMElement) throw new RuntimeException('Hotspot ' . $item['node'] . '/' . $item['id'] . ' tidak ditemukan di pano.xml. Tidak ada yang diubah.');
        $element->setAttribute('pan', hlFmt((float) $item['to']['pan']));
        $element->setAttribute('tilt', hlFmt((float) $item['to']['tilt']));
    }
    $backupDirectory = cmsBackupEnsure($tourDir, 'media');
    if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0775, true) && !is_dir($backupDirectory)) throw new RuntimeException('Folder cadangan pano.xml gagal dibuat.');
    $backupName = 'pano-before-hotspot-load-' . date('Ymd-His') . '.xml';
    if (!copy($panoFile, $backupDirectory . '/' . $backupName)) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
    $xml = $dom->saveXML();
    if ($xml === false || file_put_contents($panoFile, $xml, LOCK_EX) === false) throw new RuntimeException('pano.xml gagal disimpan.');

    try {   // catatan yang dipasangkan lewat tujuan pindah ke id barunya, dan snapshot penitikan disinkronkan dengan pano.xml baru
        $moved = false;
        foreach ($chosen as $item) {
            $newKey = $item['node'] . '|' . $item['id'];
            if ($item['match'] !== 'tujuan' || $newKey === $item['key'] || !isset($memory['hotspots'][$item['key']])) continue;
            $memory['hotspots'][$newKey] = $memory['hotspots'][$item['key']];
            unset($memory['hotspots'][$item['key']]);
            $rebound++; $moved = true;
        }
        $snap = hlSnapshotFromXml($xml);
        if ($snap['hash'] !== '') {
            $memory['pinning'] = ['hash' => $snap['hash'], 'panoramas' => $snap['panoramas'], 'hotspots' => $snap['hotspots'], 'at' => date('c'), 'ignoredHash' => ''];
            $moved = true;
        }
        if ($moved) panoMemoryWrite($tourDir, $memory);
    } catch (Throwable) { /* hanya merapikan catatan; pano.xml sudah tersimpan */ }
    return ['applied' => count($chosen), 'keys' => array_map(static fn(array $item): string => $item['key'], $chosen), 'backup' => $backupName, 'rebound' => $rebound];
}
