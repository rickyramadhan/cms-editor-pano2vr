<?php
declare(strict_types=1);

/**
 * Inspeksi Penitikan (Panorama Kalibrasi › Inspeksi penitikan): memeriksa apakah hotspot antar panorama membuat pengunjung "berjalan dari ruang ke ruang".
 * Rencana & ambang: docs/inspeksi-penitikan.md.
 *
 * Hanya membaca pano.xml (lewat hotspotConnectGraph) + nama panorama; tidak menulis tur. Perbaikan disimpan lewat heApply (hotspot-editor.php).
 * Catatan inspektur (penilaian visual) per lokasi: <CMS_DATA_DIR>/hotspot-inspect/<project>/<lokasi>.json
 *   { "hotspots": { "<node>|<id>": { verdict: ok|ubah|hapus, note, fix: {pan,tilt,title,url}, checked: bool } }, "adds": [ { node, to, pan, tilt, title, note } ] }
 *
 * Arah: kompas hotspot = pannorth − pan (diverifikasi pada 103 hotspot darat Uluwatu).
 */
require_once __DIR__ . '/hotspot-calibration.php';   // hcFindPano, hcLiteral
require_once __DIR__ . '/hotspot-editor.php';        // heSceneKinds (dipakai hotspotConnectGraph)
require_once __DIR__ . '/hotspot-connect.php';

const HI_GENERIC = ['', 'hotspot', 'point', 'darat', 'jalan', 'lanjut', 'next', 'go', 'masuk', 'keluar', 'unnamed', 'default', 'title'];
const HI_MAX_LAND = 5;        // hotspot darat per panorama
const HI_MIN_SEP = 20.0;      // jarak sudut minimal antar hotspot di bawah horizon (13 Des: 15° sudah terlihat bertumpuk di layar; satu tujuan saja yang dipakai)
const HI_FAR = 120.0;         // meter: hotspot darat sejauh ini patut dicurigai melompati ruang
const HI_GPS_ERR = 6.0;       // meter: galat GPS kira-kira

function hiWrap(float $deg): float { $d = fmod($deg + 180.0, 360.0); if ($d < 0) $d += 360.0; return $d - 180.0; }

/** [jarak meter, bearing derajat 0..360] dari a ke b. */
function hiGeo(array $a, array $b): array
{
    $p1 = deg2rad((float) $a['lat']); $p2 = deg2rad((float) $b['lat']); $dl = deg2rad((float) $b['lng'] - (float) $a['lng']);
    $x = sin($dl) * cos($p2); $y = cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl);
    $brg = fmod(rad2deg(atan2($x, $y)) + 360.0, 360.0);
    $h = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
    return [2 * 6371000 * asin(min(1.0, sqrt($h))), $brg];
}

function hiHasGps(array $n): bool { return abs((float) $n['lat']) > 0.0001 && abs((float) $n['lng']) > 0.0001; }

/** Nama panorama: judul userdata yang layak, lalu identitas AI wilayah (govirtual-ai/tours/<lokasi>/data/scene-identity.json), lalu label hotspot terbanyak. */
function hiNames(string $tourDir, array $nodes): array
{
    $ident = [];
    foreach ([$tourDir . '/govirtual-ai/data/scene-identity.json', dirname($tourDir) . '/govirtual-ai/tours/' . basename($tourDir) . '/data/scene-identity.json'] as $p) {
        if (!is_file($p)) continue;
        $j = json_decode((string) file_get_contents($p), true);
        foreach ((array) ($j['scenes'] ?? []) as $id => $s) if (empty($ident[$id]) && !empty($s['displayName'])) $ident[$id] = (string) $s['displayName'];
    }
    $bad = static fn(string $t): bool => $t === '' || in_array(strtolower(trim($t)), HI_GENERIC, true) || (bool) preg_match('/dcim|camera\d|^(img|dji|dsc|gopr|pano|vid)[_\- ]?\d|\.(jpe?g?|png)$|^node\d+$|^default[a-z]?\d*$/i', trim($t));
    $votes = [];
    foreach ($nodes as $n) foreach ($n['links'] as $l) if (!$bad((string) $l['title'])) $votes[$l['to']][(string) $l['title']] = 1 + ($votes[$l['to']][(string) $l['title']] ?? 0);
    $out = [];
    foreach ($nodes as $id => $n) {
        $t = trim((string) ($n['title'] ?? ''));
        if ($bad($t)) $t = trim($ident[$id] ?? '');
        if ($bad($t) && !empty($votes[$id])) { arsort($votes[$id]); $t = (string) array_key_first($votes[$id]); }
        $out[$id] = $bad($t) ? $id : html_entity_decode($t, ENT_QUOTES, 'UTF-8');
    }
    return $out;
}

/** Kata bermakna (untuk membandingkan judul hotspot dengan nama tujuan). */
function hiWords(string $s): array
{
    $stop = ['dan', 'di', 'ke', 'dari', 'yang', 'the', 'area', 'jalan', 'jalur', 'dengan', 'samping', 'tepi', 'depan', 'menuju'];
    $w = preg_split('/[^a-z0-9]+/', strtolower($s)) ?: [];
    return array_values(array_filter($w, static fn($x) => strlen($x) >= 3 && !in_array($x, $stop, true)));
}

function hiReviewPath(string $projectId, string $locationId): string
{
    return cmsDataDir() . '/hotspot-inspect/' . preg_replace('/[^a-z0-9_-]/i', '', $projectId) . '/' . preg_replace('/[^a-z0-9_-]/i', '', $locationId) . '.json';
}

function hiReviewRead(string $projectId, string $locationId): array
{
    $p = hiReviewPath($projectId, $locationId);
    $j = is_file($p) ? json_decode((string) file_get_contents($p), true) : null;
    return is_array($j) ? $j + ['hotspots' => [], 'adds' => []] : ['hotspots' => [], 'adds' => []];
}

function hiReviewWrite(string $projectId, string $locationId, array $data): void
{
    $p = hiReviewPath($projectId, $locationId);
    if (!is_dir(dirname($p))) mkdir(dirname($p), 0775, true);
    $data['updated'] = date('c');
    if (file_put_contents($p, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX) === false) throw new RuntimeException('Catatan inspeksi gagal disimpan.');
}

/**
 * Jalankan semua pemeriksaan geometri/teks untuk satu tur.
 * Hasil: ['nodes' => [...], 'stats' => [...]]; tiap hotspot punya issues [{code, level: error|warn|info, msg}] dan suggest (usulan perbaikan).
 */
function hiInspect(string $panoFile): array
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    if (!@$dom->load($panoFile, LIBXML_NONET)) throw new RuntimeException('pano.xml tidak dapat dibaca.');
    $tourDir = dirname($panoFile);
    $graph = hotspotConnectGraph($dom, $tourDir . '/skin.js', hotspotConnectSources($panoFile));
    $nodes = $graph['nodes'];
    $names = hiNames($tourDir, $nodes);
    $xp = new DOMXPath($dom);
    $raw = [];   // atribut lengkap hotspot (skin, target, ukuran)
    foreach ($xp->query('//panorama[@id]/hotspots/hotspot[@id]') ?: [] as $h) {
        if (!$h instanceof DOMElement) continue;
        $raw[$h->parentNode->parentNode->getAttribute('id') . '|' . $h->getAttribute('id')] = ['skin' => $h->getAttribute('skinid'), 'target' => $h->getAttribute('target'), 'size' => (int) ($h->getAttribute('cmssize') ?: 100), 'url' => $h->getAttribute('url')];
    }
    $ground = static fn(string $id): bool => isset($nodes[$id]) && !$nodes[$id]['air'];
    $out = [];
    $count = ['error' => 0, 'warn' => 0, 'info' => 0, 'hotspots' => 0, 'clean' => 0];
    foreach ($nodes as $id => $n) {
        $north = (float) ($n['north'] ?? 0);
        $hs = [];
        $resid = [];
        foreach ($n['links'] as $l) {
            $to = (string) $l['to'];
            $r = $raw[$id . '|' . $l['id']] ?? ['skin' => '', 'target' => '', 'size' => 100, 'url' => ''];
            $land = !$n['air'] && $ground($to);
            $kind = $n['air'] ? ($ground($to) ? 'dg' : 'air') : ($land ? 'land' : 'air');
            $item = ['id' => $l['id'], 'to' => $to, 'toName' => $names[$to] ?? $to, 'title' => (string) $l['title'], 'skin' => $r['skin'], 'kind' => $kind,
                'pan' => (float) $l['pan'], 'tilt' => (float) $l['tilt'], 'target' => $r['target'], 'size' => $r['size'], 'issues' => [], 'suggest' => []];
            $heading = fmod(fmod($north - (float) $l['pan'], 360.0) + 360.0, 360.0);
            $item['heading'] = round($heading, 1);
            if (hiHasGps($n) && isset($nodes[$to]) && hiHasGps($nodes[$to])) {
                [$dist, $brg] = hiGeo($n, $nodes[$to]);
                $delta = hiWrap($heading - $brg);
                $tol = max(25.0, rad2deg(atan(HI_GPS_ERR / max(1.0, $dist))));
                $item += ['dist' => round($dist, 1), 'bearing' => round($brg, 1), 'delta' => round($delta, 1), 'tol' => round($tol, 1)];
                if ($kind !== 'air' && $dist >= 3) {
                    if ($dist >= 8) $resid[] = $delta;
                    if (abs($delta) > $tol) {
                        $lvl = abs($delta) > 2 * $tol ? 'error' : 'warn';
                        $item['issues'][] = ['code' => 'arah', 'level' => $lvl, 'msg' => sprintf('Mengarah %d° dari arah GPS ke %s (toleransi %d°, jarak %d m).', round($delta), $names[$to] ?? $to, round($tol), round($dist))];
                        $item['suggest']['pan'] = round(hiWrap($north - $brg), 2);
                    }
                }
                if ($land && $dist > HI_FAR) $item['issues'][] = ['code' => 'jauh', 'level' => 'warn', 'msg' => sprintf('Melompat %d m. Hotspot darat sejauh ini biasanya melewati panorama di antaranya.', round($dist))];
                if ($land) {   // panorama lain lebih dekat ke arah yang sama, dan terhubung ke tujuan: hotspot ini melompati ruang
                    foreach ($nodes as $cid => $c) {
                        if ($cid === $id || $cid === $to || $c['air'] || !hiHasGps($c) || empty($graph['existing'][$cid][$to])) continue;
                        [$cd, $cb] = hiGeo($n, $c);
                        if ($cd < $dist * 0.7 && abs(hiWrap($cb - $brg)) < 20) { $item['issues'][] = ['code' => 'lompat', 'level' => 'warn', 'msg' => sprintf('Melewati %s (%d m, arah sama) yang juga tersambung ke tujuan.', $names[$cid] ?? $cid, round($cd))]; break; }
                    }
                }
            }
            if ($land && empty($graph['existing'][$to][$id])) {
                $item['issues'][] = ['code' => 'balik', 'level' => 'error', 'msg' => sprintf('Tidak ada jalan balik dari %s ke sini.', $names[$to] ?? $to)];
                $back = ['node' => $to, 'to' => $id, 'title' => $names[$id] ?? $id, 'tilt' => -12.0];
                if (hiHasGps($n) && hiHasGps($nodes[$to])) { [, $bb] = hiGeo($nodes[$to], $n); $back['pan'] = round(hiWrap((float) ($nodes[$to]['north'] ?? 0) - $bb), 2); }
                $item['suggest']['back'] = $back;
            }
            hiCheckArrival($item, $n, $nodes[$to] ?? null, $kind);
            $t = trim($item['title']);
            if ($kind !== 'air') {
                if (in_array(strtolower($t), HI_GENERIC, true)) { $item['issues'][] = ['code' => 'judul', 'level' => 'warn', 'msg' => 'Judul kosong atau generik.']; $item['suggest']['title'] = $names[$to] ?? $to; }
                elseif (($names[$to] ?? $to) !== $to && array_intersect(hiWords($t), hiWords($names[$to])) === []) { $item['issues'][] = ['code' => 'judul', 'level' => 'info', 'msg' => sprintf('Judul "%s" tidak menyebut tujuan "%s".', $t, $names[$to])]; $item['suggest']['title'] = $names[$to]; }
            }
            if ($land && (float) $l['tilt'] > 5) $item['issues'][] = ['code' => 'langit', 'level' => 'warn', 'msg' => sprintf('Hotspot darat di atas horizon (tilt %+.0f°). Seharusnya di permukaan jalan.', $l['tilt'])];
            $hs[] = $item;
        }
        // judul sama untuk tujuan berbeda
        $byTitle = [];
        foreach ($hs as $i => $h) if ($h['kind'] !== 'air' && trim($h['title']) !== '') $byTitle[strtolower(trim($h['title']))][$h['to']][] = $i;
        foreach ($byTitle as $title => $targets) if (count($targets) > 1) foreach ($targets as $idx) foreach ($idx as $i) {
            $hs[$i]['issues'][] = ['code' => 'judul', 'level' => 'warn', 'msg' => sprintf('Judul "%s" dipakai untuk %d tujuan berbeda.', $hs[$i]['title'], count($targets))];
            $hs[$i]['suggest']['title'] ??= $names[$hs[$i]['to']] ?? $hs[$i]['to'];
        }
        // menumpuk: dua hotspot di bawah horizon terlalu dekat
        for ($i = 0; $i < count($hs); $i++) for ($j = $i + 1; $j < count($hs); $j++) {
            if ($hs[$i]['kind'] === 'air' || $hs[$j]['kind'] === 'air') continue;
            $sep = hypot(hiWrap($hs[$i]['pan'] - $hs[$j]['pan']), $hs[$i]['tilt'] - $hs[$j]['tilt']);
            if ($sep < HI_MIN_SEP) foreach ([$i, $j] as $k) $hs[$k]['issues'][] = ['code' => 'ramai', 'level' => 'warn', 'msg' => sprintf('Hanya %d° dari hotspot "%s".', round($sep), $hs[$k === $i ? $j : $i]['title'])];
        }
        $nodeIssues = [];
        $landN = count(array_filter($hs, static fn($h) => $h['kind'] === 'land'));
        if ($landN > HI_MAX_LAND) $nodeIssues[] = ['code' => 'ramai', 'level' => 'warn', 'msg' => sprintf('%d hotspot darat (ideal 2–4, maks %d).', $landN, HI_MAX_LAND)];
        if (!$n['air'] && $landN === 0) $nodeIssues[] = ['code' => 'buntu', 'level' => 'error', 'msg' => 'Tidak ada hotspot darat keluar dari panorama ini.'];
        if (count($resid) >= 2) {   // semua meleset searah: utara panorama yang salah
            sort($resid);
            $med = $resid[intdiv(count($resid), 2)];
            $same = count(array_filter($resid, static fn($r) => ($r > 0) === ($med > 0) && abs($r - $med) < 25)) === count($resid);
            if (abs($med) > 25 && $same) $nodeIssues[] = ['code' => 'utara', 'level' => 'warn', 'msg' => sprintf('Semua hotspot meleset ±%d° searah: kemungkinan arah utara (pannorth) panorama ini yang salah, bukan hotspotnya.', round($med)), 'north' => round($north - $med, 1)];
        }
        foreach ($hs as $h) { $count['hotspots']++; if ($h['issues'] === []) $count['clean']++; foreach ($h['issues'] as $is) $count[$is['level']]++; }
        foreach ($nodeIssues as $is) $count[$is['level']]++;
        $out[] = ['id' => $id, 'name' => $names[$id] ?? $id, 'air' => (bool) $n['air'], 'lat' => (float) $n['lat'], 'lng' => (float) $n['lng'], 'north' => $north, 'issues' => $nodeIssues, 'hotspots' => $hs];
    }
    $start = $dom->documentElement instanceof DOMElement ? (string) $dom->documentElement->getAttribute('start') : '';
    hiCheckAccess($out, $nodes, $graph['existing'], $names, $start, $count);
    $adds = hiSuggestAdds($nodes, $graph['existing'], $names, $out);
    $nearby = hiCheckNearby($dom, $tourDir, $nodes, $start);
    foreach ($nearby as $nb) foreach ($nb['issues'] as $is) $count[$is['level']]++;
    $count['score'] = $count['hotspots'] ? (int) round(100 * $count['clean'] / $count['hotspots']) : 100;
    return ['nodes' => $out, 'stats' => $count, 'adds' => $adds, 'nearby' => $nearby, 'revision' => hash_file('sha256', $panoFile)];
}

/**
 * Pandangan tiba (atribut target="pan/tilt/fov" hotspot): setelah diklik, pengunjung harus melihat ke arah yang masuk akal.
 *  - darat→darat: menghadap arah langkah (kompas dari asal ke tujuan), tilt ±0, jadi jalan di depan tetap terlihat;
 *  - darat→drone: menunduk ke tempat asal (pengunjung paham di mana tadi berdiri), tilt −atan(tinggi/jarak) dibatasi −15..−45;
 *  - drone→darat: menghadap arah datangnya drone (menjauhi titik drone), tilt ±0.
 * Kosong = memakai pandangan awal panorama tujuan (sering menghadap laut/langit): ditandai info dengan usulan.
 */
function hiCheckArrival(array &$item, array $from, ?array $to, string $kind): void
{
    if ($to === null || !hiHasGps($from) || !hiHasGps($to)) return;
    [$dist, $brg] = hiGeo($from, $to);
    if ($dist < 3) return;
    $north = (float) ($to['north'] ?? 0);
    if ($kind === 'air') {   // menuju drone: lihat ke bawah, ke tempat asal
        [, $back] = hiGeo($to, $from);
        $want = ['pan' => hiWrap($north - $back), 'tilt' => -min(45.0, max(15.0, rad2deg(atan(60.0 / max(1.0, $dist))))), 'fov' => 90.0];
    } else {                 // darat / drone→darat: menghadap arah perjalanan
        $want = ['pan' => hiWrap($north - $brg), 'tilt' => 0.0, 'fov' => 90.0];
    }
    $want = array_map(static fn($v) => round($v, 1), $want);
    $cur = array_map('floatval', array_pad(explode('/', (string) $item['target']), 3, ''));
    $has = trim((string) $item['target']) !== '' && count(explode('/', (string) $item['target'])) >= 2;
    $item['arrival'] = $want;
    if (!$has) {
        $item['issues'][] = ['code' => 'tiba', 'level' => 'info', 'msg' => sprintf('Belum ada pandangan tiba: pengunjung melihat pandangan awal panorama tujuan. Usulan: pan %.0f°, tilt %.0f°.', $want['pan'], $want['tilt'])];
    } else {
        $dp = abs(hiWrap($cur[0] - $want['pan'])); $dt = abs($cur[1] - $want['tilt']);
        if ($dp > 50 || ($kind !== 'air' && ($cur[1] > 25 || $cur[1] < -40)) || ($kind === 'air' && $cur[1] > -5)) {
            $item['issues'][] = ['code' => 'tiba', 'level' => 'warn', 'msg' => sprintf('Pandangan tiba (pan %.0f°, tilt %.0f°) melenceng %d° dari %s. Usulan: pan %.0f°, tilt %.0f°.', $cur[0], $cur[1], round($dp), $kind === 'air' ? 'tempat asal' : 'arah perjalanan', $want['pan'], $want['tilt'])];
        } else return;
    }
    $item['suggest']['target'] = sprintf('%s/%s/%s', $want['pan'], $want['tilt'], $want['fov']);
}

/**
 * Judul akses (Masuk / Keluar / Exit / Pintu Masuk) harus cocok dengan arah jalan sebenarnya.
 * Patokan: jumlah langkah (hotspot darat) dari pintu masuk fisik (panorama parkir/loket/gerbang; cadangan: panorama awal tur). "Keluar" harus mendekat ke awal, "Masuk" harus menjauh.
 */
function hiCheckAccess(array &$out, array $nodes, array $existing, array $names, string $start, array &$count): void
{
    if ($start === '' || !isset($nodes[$start])) return;
    // titik masuk fisik: panorama darat bernama parkir / loket / tiket / drop off / gerbang selamat datang / pintu masuk;
    // tanpa itu: panorama awal tur, atau (bila awal = drone) panorama darat yang dituju drone awal
    $seeds = array_keys(array_filter($names, static fn($nm, $id) => isset($nodes[$id]) && !$nodes[$id]['air'] && preg_match('/parkir|parking|loket|tiket|ticket|drop ?off|gerbang selamat datang|pintu masuk|entrance/i', (string) $nm), ARRAY_FILTER_USE_BOTH));
    if (!$seeds) $seeds = !$nodes[$start]['air'] ? [$start] : array_values(array_filter(array_map(static fn($l) => (string) $l['to'], $nodes[$start]['links']), static fn($t) => isset($nodes[$t]) && !$nodes[$t]['air']));
    $hop = []; $q = [];
    foreach ($seeds as $s) { $hop[$s] = 0; $q[] = $s; }
    while ($q) { $c = array_shift($q); foreach (array_keys($existing[$c] ?? []) as $t) if (isset($nodes[$t]) && !$nodes[$t]['air'] && !isset($hop[$t])) { $hop[$t] = $hop[$c] + 1; $q[] = $t; } }
    foreach ($out as &$n) {
        if ($n['air'] || !isset($hop[$n['id']])) continue;
        foreach ($n['hotspots'] as &$h) {
            if ($h['kind'] !== 'land' || !isset($hop[$h['to']])) continue;
            $t = strtolower($h['title']);
            $exit = (bool) preg_match('/\b(keluar|exit|go out|pulang)\b/', $t);
            $enter = !$exit && (bool) preg_match('/^\s*((akses|pintu|jalan)\s+)?masuk\s*$|\bentrance\b|\benter\b/', $t);   // "Masuk Pura" = masuk ke tempat itu, bukan pintu masuk kawasan
            if (($exit || $enter) && array_intersect(hiWords($t), hiWords((string) ($names[$h['to']] ?? ''))) !== []) continue;   // judul = nama tempat tujuan (mis. "Pintu Masuk" → "Selasar Pintu Masuk")
            $d = $hop[$h['to']] - $hop[$n['id']];
            $bad = ($exit && $d > 0) ? sprintf('Judul "%s" menyebut keluar, padahal %s lebih jauh dari pintu masuk/parkir (%d → %d langkah).', $h['title'], $names[$h['to']] ?? $h['to'], $hop[$n['id']], $hop[$h['to']])
                : (($enter && $d < 0) ? sprintf('Judul "%s" menyebut masuk, padahal %s justru kembali ke arah pintu masuk/parkir (%d → %d langkah).', $h['title'], $names[$h['to']] ?? $h['to'], $hop[$n['id']], $hop[$h['to']]) : '');
            if ($bad === '') continue;
            if ($h['issues'] === []) $count['clean']--;
            $h['issues'][] = ['code' => 'akses', 'level' => 'warn', 'msg' => $bad . ' Pastikan dari gambar: ada gerbang/papan Exit? Bila tidak, pakai nama tempat tujuan.'];
            $h['suggest']['title'] ??= $names[$h['to']] ?? $h['to'];
            $count['warn']++;
        }
        unset($h);
    }
    unset($n);
}

/**
 * Usulan MENAMBAH hotspot (selalu perlu konfirmasi visual sebelum diterapkan):
 *  - balik: hotspot darat tanpa jalan balik (dari issue 'balik');
 *  - drone: panorama udara dengan < 2 hotspot ke darat → panorama darat terdekat yang belum dituju (30–400 m, arah terpisah ≥ 25°), tilt dari tinggi terbang;
 *  - yatim: panorama darat yang tidak dituju hotspot mana pun → dari panorama darat terdekat (≤ 60 m).
 * Tiap usulan: {node, to, pan, tilt, title, kind, why}.
 */
function hiSuggestAdds(array $nodes, array $existing, array $names, array $out): array
{
    $adds = []; $seen = [];
    $push = static function (array $a) use (&$adds, &$seen, $existing, $nodes): void {
        $k = $a['node'] . '>' . $a['to'];
        if (isset($seen[$k]) || !empty($existing[$a['node']][$a['to']])) return;
        // hotspot darat baru tidak boleh berdekatan dengan hotspot yang sudah ada (bertumpuk di layar): lebih baik tidak ditambah
        if (empty($nodes[$a['node']]['air'])) foreach ($nodes[$a['node']]['links'] ?? [] as $l) if (hypot(hiWrap((float) $a['pan'] - (float) $l['pan']), (float) $a['tilt'] - (float) $l['tilt']) < HI_MIN_SEP) return;
        $seen[$k] = 1; $adds[] = $a;
    };
    foreach ($out as $n) foreach ($n['hotspots'] as $h) if (!empty($h['suggest']['back']['pan']) || isset($h['suggest']['back']['pan'])) {
        $b = $h['suggest']['back'];
        $push(['node' => $b['node'], 'to' => $b['to'], 'pan' => $b['pan'], 'tilt' => $b['tilt'], 'title' => $b['title'], 'kind' => 'balik', 'why' => sprintf('Jalan balik untuk %s|%s.', $n['id'], $h['id'])]);
    }
    $incoming = [];
    foreach ($existing as $from => $tos) foreach (array_keys($tos) as $t) $incoming[$t] = true;
    foreach ($nodes as $id => $n) {
        if (!$n['air'] || !hiHasGps($n)) continue;
        $dg = []; $alt = [];
        foreach ($n['links'] as $l) {
            $t = (string) $l['to'];
            if (!isset($nodes[$t]) || $nodes[$t]['air']) continue;
            $dg[] = $l;
            if (hiHasGps($nodes[$t]) && (float) $l['tilt'] < -3) { [$d] = hiGeo($n, $nodes[$t]); if ($d > 20) $alt[] = $d * tan(deg2rad(-(float) $l['tilt'])); }
        }
        if (count($dg) >= 2) continue;
        sort($alt); $h = $alt ? $alt[intdiv(count($alt), 2)] : 60.0;   // tinggi terbang (m), dari hotspot ke darat yang sudah ada
        $used = array_map(static fn($l) => hiWrap((float) ($n['north'] ?? 0) - (float) $l['pan']), $dg);   // kompas hotspot yang sudah ada
        $cand = [];
        foreach ($nodes as $cid => $c) {
            if ($c['air'] || !hiHasGps($c)) continue;
            [$d, $b] = hiGeo($n, $c);
            if ($d >= 30 && $d <= 400) $cand[] = [$d, $b, $cid];
        }
        usort($cand, static fn($a, $b) => $a[0] <=> $b[0]);
        foreach ($cand as [$d, $b, $cid]) {
            if (count($dg) >= 2) break;
            foreach ($used as $u) if (abs(hiWrap($u - $b)) < 25) continue 2;
            $used[] = $b; $dg[] = ['to' => $cid];
            $push(['node' => $id, 'to' => $cid, 'pan' => round(hiWrap((float) ($n['north'] ?? 0) - $b), 2), 'tilt' => round(-rad2deg(atan($h / $d)), 1), 'title' => $names[$cid] ?? $cid, 'kind' => 'drone',
                'why' => sprintf('Drone ini hanya punya %d jalan turun; %s %d m di bawah (tinggi terbang ±%d m). Cek gambar: titik harus tepat di atas tempat itu.', count($dg) - 1, $names[$cid] ?? $cid, round($d), round($h))]);
        }
    }
    foreach ($nodes as $id => $n) {
        if ($n['air'] || isset($incoming[$id]) || !hiHasGps($n)) continue;
        $best = null;
        foreach ($nodes as $cid => $c) { if ($cid === $id || $c['air'] || !hiHasGps($c)) continue; [$d, $b] = hiGeo($c, $n); if ($d <= 60 && ($best === null || $d < $best[0])) $best = [$d, $b, $cid]; }
        if ($best === null) continue;
        [$d, $b, $cid] = $best;
        $push(['node' => $cid, 'to' => $id, 'pan' => round(hiWrap((float) ($nodes[$cid]['north'] ?? 0) - $b), 2), 'tilt' => -12.0, 'title' => $names[$id] ?? $id, 'kind' => 'yatim',
            'why' => sprintf('%s tidak dituju hotspot mana pun; %s paling dekat (%d m). Bila panorama ini duplikat, lebih baik dihapus dari tur.', $names[$id] ?? $id, $names[$cid] ?? $cid, round($d))]);
    }
    return $adds;
}

/**
 * Hotspot "lokasi terdekat" (<gvnearby> di pano.xml) dicek terhadap GPS tur tujuan (folder saudara ../<to>/pano.xml, rata-rata GPS panoramanya).
 * Panorama drone = GLOBAL_DATABASE[<lokasi>].drone (assets/main-loader/global-database.js), cadangan: panorama awal bila udara.
 * Hasil per link: {to, name, pan, tilt, hidden, km, gpsKm, gpsPan, delta, issues, suggest{pan|hidden}}.
 */
function hiCheckNearby(DOMDocument $dom, string $tourDir, array $nodes, string $start): array
{
    $el = null;
    foreach ($dom->documentElement?->childNodes ?? [] as $c) if ($c instanceof DOMElement && $c->tagName === 'gvnearby') $el = $c;
    if (!$el) return [];
    $drone = '';
    $gd = dirname($tourDir) . '/assets/main-loader/global-database.js';
    if (is_file($gd) && preg_match('/"' . preg_quote(basename($tourDir), '/') . '"\s*:\s*\{[^}]*?"drone"\s*:\s*"([^"]+)"/s', (string) file_get_contents($gd), $m)) $drone = $m[1];
    if (!isset($nodes[$drone]) && isset($nodes[$start]) && $nodes[$start]['air']) $drone = $start;
    if (!isset($nodes[$drone]) || !hiHasGps($nodes[$drone])) return [];
    $d0 = $nodes[$drone];
    $res = [];
    foreach ($el->childNodes as $l) {
        if (!$l instanceof DOMElement || $l->tagName !== 'link') continue;
        $to = $l->getAttribute('to');
        $r = ['to' => $to, 'name' => $l->getAttribute('name'), 'drone' => $drone, 'pan' => $l->getAttribute('pan') === '' ? null : (float) $l->getAttribute('pan'), 'tilt' => $l->getAttribute('tilt') === '' ? null : (float) $l->getAttribute('tilt'),
            'hidden' => $l->getAttribute('hidden') === '1', 'km' => $l->getAttribute('km'), 'issues' => [], 'suggest' => []];
        $pano = dirname($tourDir) . '/' . preg_replace('/[^a-z0-9_-]/i', '', $to) . '/pano.xml';
        $pts = [];
        if (is_file($pano) && preg_match_all('/<panorama\b.*?<\/panorama>/s', (string) file_get_contents($pano), $pm)) foreach ($pm[0] as $b) {
            if (preg_match('/\blatitude="(-?[\d.]+)"/', $b, $la) && preg_match('/\blongitude="(-?[\d.]+)"/', $b, $lo) && abs((float) $la[1]) > 0.001) $pts[] = [(float) $la[1], (float) $lo[1]];
        }
        if (!$pts) { $r['issues'][] = ['code' => 'lokasi', 'level' => 'info', 'msg' => 'Tur tujuan tidak punya GPS: arah tidak bisa dicek.']; $res[] = $r; continue; }
        $c = ['lat' => array_sum(array_column($pts, 0)) / count($pts), 'lng' => array_sum(array_column($pts, 1)) / count($pts)];
        [$dist, $brg] = hiGeo($d0, $c);
        $want = round(hiWrap((float) ($d0['north'] ?? 0) - $brg), 1);
        $r += ['gpsKm' => round($dist / 1000, 2), 'gpsPan' => $want];
        if ($r['hidden']) { $res[] = $r; continue; }
        if ($dist > 6000) { $r['issues'][] = ['code' => 'lokasi', 'level' => 'warn', 'msg' => sprintf('%s %.1f km dari drone: tidak terlihat di panorama, sebaiknya disembunyikan.', $r['name'], $dist / 1000)]; $r['suggest']['hidden'] = true; }
        elseif ($r['pan'] === null) { $r['issues'][] = ['code' => 'lokasi', 'level' => 'error', 'msg' => sprintf('Belum ada posisi; tersebar otomatis (bisa jatuh di tempat yang salah). Arah GPS: pan %.1f°.', $want)]; $r['suggest']['pan'] = $want; }
        else {
            $r['delta'] = round(hiWrap($r['pan'] - $want), 1);
            if (abs($r['delta']) > 15) { $r['issues'][] = ['code' => 'lokasi', 'level' => abs($r['delta']) > 40 ? 'error' : 'warn', 'msg' => sprintf('Meleset %d° dari arah GPS ke %s (%.1f km). Pan seharusnya ±%.1f°.', round($r['delta']), $r['name'], $dist / 1000, $want)]; $r['suggest']['pan'] = $want; }
        }
        if ($r['tilt'] !== null && $r['tilt'] > 2 && !$r['hidden']) $r['issues'][] = ['code' => 'lokasi', 'level' => 'warn', 'msg' => sprintf('Tilt %+.1f° (di langit). Taruh di daratan/garis pantai tempat itu.', $r['tilt'])];
        $res[] = $r;
    }
    return $res;
}

/** Self-check kecil untuk rumus sudut/jarak: php -r 'require "includes/hotspot-inspect.php"; hiSelfTest();' */
function hiSelfTest(): void
{
    [$d, $b] = hiGeo(['lat' => 0, 'lng' => 0], ['lat' => 0, 'lng' => 0.001]);
    assert(abs($b - 90) < 0.01 && abs($d - 111.2) < 0.5);
    [, $b] = hiGeo(['lat' => 0, 'lng' => 0], ['lat' => 0.001, 'lng' => 0]);
    assert(abs($b) < 0.01);
    assert(hiWrap(350) === -10.0 && hiWrap(-190) === 170.0);
    echo "ok\n";
}
