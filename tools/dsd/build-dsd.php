<?php
declare(strict_types=1);
/**
 * build-dsd.php — export "DSD" (Pasflix / pesawat) satu lokasi: statis, tanpa PHP, tanpa internet, lebih ringan.
 *
 * Pakai:  C:/xampp/php/php.exe tools/dsd/build-dsd.php <slug> [--src C:/xampp/htdocs/badung] [--out C:/xampp/htdocs/badung-dsd]
 *                                                          [--max-level 1875] [--max-video 1440] [--dry]
 *
 *  - Sumber = folder wilayah yang dipakai versi online (tur + assets + smart-kit + govirtual-ai). TIDAK PERNAH diubah.
 *  - Keluaran = folder terpisah (default <src>-dsd), tata letak sama dengan versi online (path relatif ../assets, ../smart-kit, ../govirtual-ai tetap benar).
 *  - Yang dibuang/dimatikan: PHP & api, level tiles tertinggi (> --max-level px), rendisi video 360 di atas --max-video, cadangan/_original,
 *    cuaca/berita (online), Kata Kreator, tur lain. AI Guide diganti mesin offline (govirtual-ai/frontend/offline-ai.js).
 *  - Yang TIDAK diubah: video teaser, audio, 4 bahasa, Kirana, semua konten Smart Kit.
 * Idempotent: folder keluaran lokasi + bagian bersama dibangun ulang tiap jalan.
 */
$argvv = array_slice($argv, 1);
$opt = ['src' => 'C:/xampp/htdocs/badung', 'out' => '', 'max-level' => 1875, 'max-video' => 1440, 'dry' => false];
$slug = '';
for ($i = 0; $i < count($argvv); $i++) {
    $a = $argvv[$i];
    if ($a === '--dry') $opt['dry'] = true;
    elseif (str_starts_with($a, '--') && isset($argvv[$i + 1])) $opt[substr($a, 2)] = $argvv[++$i];
    elseif ($slug === '') $slug = $a;
}
if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) { fwrite(STDERR, "Pakai: php build-dsd.php <slug> [--src ..] [--out ..]\n"); exit(2); }
$SRC = rtrim(str_replace('\\', '/', (string) $opt['src']), '/');
$OUT = rtrim(str_replace('\\', '/', (string) ($opt['out'] ?: $SRC . '-dsd')), '/');
$MAXW = (int) $opt['max-level']; $MAXV = (int) $opt['max-video']; $DRY = (bool) $opt['dry'];
$REGION = basename($SRC);
if (!is_dir("$SRC/$slug")) { fwrite(STDERR, "Tur tidak ada: $SRC/$slug\n"); exit(2); }
if (realpath($OUT) !== false && realpath($OUT) === realpath($SRC)) { fwrite(STDERR, "Folder keluaran tidak boleh sama dengan sumber.\n"); exit(2); }
if (str_starts_with(strtolower($OUT) . '/', strtolower($SRC) . '/')) { fwrite(STDERR, "Folder keluaran tidak boleh di dalam folder sumber.\n"); exit(2); }

$stat = ['files' => 0, 'bytes' => 0]; $notes = []; $T0 = microtime(true);
function say(string $m): void { global $T0; fwrite(STDOUT, sprintf('[%3ds] %s', (int) (microtime(true) - $T0), $m) . "
"); fflush(STDOUT); }
function relPath(string $fromDir, string $to): string { $f = explode('/', trim($fromDir, '/')); $t = explode('/', trim($to, '/')); while ($f && $t && strcasecmp($f[0], $t[0]) === 0) { array_shift($f); array_shift($t); } return str_repeat('../', count($f)) . implode('/', $t); }
function rrmdir(string $d): void { if (!is_dir($d)) return; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); } @rmdir($d); }
function put(string $to, string $data): void { global $DRY, $stat; $stat['files']++; $stat['bytes'] += strlen($data); if ($DRY) return; @mkdir(dirname($to), 0777, true); file_put_contents($to, $data); }
function cp(string $from, string $to): void { global $DRY, $stat; $stat['files']++; $stat['bytes'] += (int) filesize($from); if ($stat['files'] % 500 === 0) say('  ... ' . $stat['files'] . ' berkas, ' . number_format($stat['bytes'] / 1048576, 0) . ' MB'); if ($DRY) return; @mkdir(dirname($to), 0777, true); copy($from, $to); }
/** salin pohon; $skip(relPath, isDir): true = lewati */
function copyTree(string $from, string $to, callable $skip, string $rel = ''): void
{
    if (!is_dir($from)) return;
    foreach (scandir($from) as $n) {
        if ($n === '.' || $n === '..') continue;
        $p = "$from/$n"; $r = ltrim("$rel/$n", '/');
        $isDir = is_dir($p);
        if ($skip($r, $isDir)) continue;
        $isDir ? copyTree($p, "$to/$n", $skip, $r) : cp($p, "$to/$n");
    }
}
$junk = static fn(string $r): bool => (bool) preg_match('#(^|/)(\.[^/]*backup[^/]*|\.history|[^/]*backup[^/]*|_original|_cadangan|_contoh|node_modules|\.git)(/|$)|\.(bak|orig|old|tmp|log)$|\.pre-opt\.bak$#i', $r);

say('1/8 membaca pano.xml, membuang level tile terbesar');
// ---------- 1. tur: pano.xml (buang level tertinggi) ----------
$xml = (string) file_get_contents("$SRC/$slug/pano.xml");
$keep = []; $droppedLevels = 0;
$xml = preg_replace_callback('#(<panorama\s+id="([^"]+)"[^>]*>\s*)(<input\b[^>]*>)(.*?)(</input>)#s', static function ($m) use (&$keep, &$droppedLevels, $MAXW) {
    [, $pre, $id, $open, $body, $close] = $m;
    preg_match_all('#<level\b[^>]*width="(\d+)"[^>]*/>#', $body, $lv, PREG_SET_ORDER);
    if (!$lv) { $keep[$id] = null; return $m[0]; }
    $widths = array_map(static fn($x) => (int) $x[1], $lv);
    $kept = array_values(array_filter($widths, static fn($w) => $w <= $MAXW));
    if (!$kept) $kept = [min($widths)];
    $droppedLevels += count($widths) - count($kept);
    $body = preg_replace_callback('#\s*<level\b[^>]*width="(\d+)"[^>]*/>#', static fn($x) => in_array((int) $x[1], $kept, true) ? $x[0] : '', $body);
    $top = max($kept);
    $open = preg_replace('#\bwidth="\d+"#', 'width="' . $top . '"', $open, 1);
    $open = preg_replace('#\bheight="\d+"#', 'height="' . $top . '"', $open, 1);
    $keep[$id] = count($kept);
    return $pre . $open . $body . $close;
}, $xml);
if ($xml === null) { fwrite(STDERR, "pano.xml gagal diproses.\n"); exit(1); }
$xml = (string) preg_replace('#[ \t]*<gvnearby\b[^>]*?(?:/>|>.*?</gvnearby>)\r?\n?#s', '', $xml);   // hotspot "lokasi terdekat" (CMS URL Lokasi, sejak 9 Des 2026 di pano.xml): tur tujuan tidak ikut paket

say('2/8 membersihkan keluaran lama');
// ---------- 2. bersihkan keluaran lokasi + bagian bersama ----------
$shared = ['assets', 'smart-kit', 'govirtual-ai'];
// bagian bersama (assets, smart-kit, govirtual-ai) TIDAK dihapus: ditimpa, supaya lokasi DSD lain tetap utuh dan paket selalu bisa dipakai selama build
if (!$DRY) { rrmdir("$OUT/$slug"); @mkdir($OUT, 0777, true); }

say('3/8 menyalin tur (tiles, media, video)');
// ---------- 3. tur: salin ----------
$tourSkip = static function (string $r, bool $isDir) use ($junk, $keep): bool {
    if ($junk($r)) return true;
    if ($r === 'pano.xml' || $r === 'video/.optimized.json') return true;
    if (!$isDir && preg_match('#^(sw\.js)$#', $r)) return true;
    if (preg_match('#^tiles/([^/]+)/cf_\d+/l_(\d+)(/|$)#', $r, $m) && isset($keep[$m[1]]) && $keep[$m[1]] !== null && (int) $m[2] >= $keep[$m[1]]) return true;
    return false;
};
copyTree("$SRC/$slug", "$OUT/$slug", $tourSkip);
put("$OUT/$slug/pano.xml", $xml);

// index.html: mesin offline dimuat paling awal (mencegat tour-chat/ai-status, memblokir host online)
$idx = (string) file_get_contents("$OUT/$slug/index.html");
$tag = '<script src="../govirtual-ai/frontend/offline-ai.js"></script><script src="../govirtual-ai/tours/' . $slug . '/data/offline-ai-data.js"></script>';
if ($DRY) $idx = (string) file_get_contents("$SRC/$slug/index.html");
$idx = preg_replace('#[ 	]*<link[^>]+govirtual-ai/frontend/guide\.css[^>]*>\s*#i', '', $idx);        // AI Guide lengkap tidak ikut DSD
$idx = preg_replace('#[ 	]*<script[^>]+govirtual-ai/frontend/guide\.js[^>]*></script>\s*#i', '', $idx);
$tag .= '<link rel="stylesheet" href="../assets/dsd-lite/dsd-lite.css"><script src="../assets/dsd-lite/dsd-lite.js" defer></script>';
if (!str_contains($idx, 'offline-ai.js')) {
    $p = stripos($idx, '<script');
    $idx = $p === false ? $idx . $tag : substr($idx, 0, $p) . $tag . "\n" . substr($idx, $p);
}
put("$OUT/$slug/index.html", $idx);

say('4/8 menyalin assets bersama, audio, video 360');
// ---------- 4. assets bersama ----------
copyTree("$SRC/assets/main-loader", "$OUT/assets/main-loader", static fn($r, $d) => $junk($r));
copyTree("$SRC/assets/template-skin", "$OUT/assets/template-skin", static fn($r, $d) => $junk($r));
if (is_dir("$SRC/assets/subtitle/$slug")) { copyTree("$SRC/assets/subtitle/$slug", "$OUT/assets/subtitle/$slug", static fn($r, $d) => $junk($r)); cp("$SRC/assets/subtitle/index.json", "$OUT/assets/subtitle/index.json"); }   // subtitle video teaser
copyTree("$SRC/assets/360/player", "$OUT/assets/360/player", static fn($r, $d) => $junk($r));
// offline: font online diganti font lokal; "lokasi terdekat" (hotspot ke tur lain) dimatikan karena tur lain tidak ikut paket
if (!$DRY) {
    $fontDir = __DIR__ . '/fonts'; $haveFonts = is_file("$fontDir/dsd-fonts.css");
    if ($haveFonts) { copyTree($fontDir, "$OUT/assets/dsd-fonts", static fn($r, $d) => false); }
    else $notes[] = 'font Google (Poppins, Open Sans, Cinzel, Playfair) belum dibundel: tools/dsd/fonts/dsd-fonts.css + woff2 belum ada; di pesawat tampil font sistem';
    $ld = "$OUT/assets/main-loader/lokasi-database.js"; $lt = (string) @file_get_contents($ld);
    if ($lt !== '' && preg_match('#^(.*?window\.LOKASI_DATABASE\s*=\s*)(\{.*\})\s*;\s*$#s', $lt, $m) && is_array($j = json_decode($m[2], true))) { $j['links'] = new stdClass(); file_put_contents($ld, $m[1] . json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n"); }
    else $notes[] = 'lokasi-database.js tidak terbaca: hotspot lokasi terdekat belum dimatikan';
}
// audio sambutan lokasi + musik latar
if (is_file("$SRC/assets/audio/background.mp3")) cp("$SRC/assets/audio/background.mp3", "$OUT/assets/audio/background.mp3");
copyTree("$SRC/assets/audio/$slug", "$OUT/assets/audio/$slug", static fn($r, $d) => $junk($r));
// video 360: hanya yang dipakai lokasi ini, rendisi <= max-video
$hs = json_decode((string) @file_get_contents("$SRC/assets/360/hotspots.json"), true) ?: [];
$myVideos = array_values(array_unique(array_map(static fn($s) => (string) ($s['video'] ?? ''), (array) ($hs['spots'][$slug] ?? []))));
$hsOut = $hs; $hsOut['spots'] = isset($hs['spots'][$slug]) ? [$slug => $hs['spots'][$slug]] : new stdClass();
$hsOut['videos'] = array_intersect_key((array) ($hs['videos'] ?? []), array_flip($myVideos));
put("$OUT/assets/360/hotspots.json", json_encode($hsOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$droppedRend = [];
foreach ($myVideos as $v) {
    if ($v === '' || !is_dir("$SRC/assets/360/videos/$v")) continue;
    copyTree("$SRC/assets/360/videos/$v", "$OUT/assets/360/videos/$v", static function ($r, $isDir) use ($junk, $MAXV, $v, &$droppedRend) {
        if ($junk($r)) return true;
        if ($isDir && preg_match('#^(\d+)p$#', $r, $m) && (int) $m[1] > $MAXV) { $droppedRend[] = "$v/$r"; return true; }
        return $r === 'master.m3u8';
    });
    $mm = (string) file_get_contents("$SRC/assets/360/videos/$v/master.m3u8");
    $lines = preg_split('/\R/', $mm); $o = [];
    for ($i = 0; $i < count($lines); $i++) {
        if (str_starts_with($lines[$i], '#EXT-X-STREAM-INF') && isset($lines[$i + 1]) && preg_match('#^(\d+)p/#', $lines[$i + 1], $m) && (int) $m[1] > $MAXV) { $i++; continue; }
        $o[] = $lines[$i];
    }
    put("$OUT/assets/360/videos/$v/master.m3u8", implode("\n", $o));
}

say('5/8 menyalin Smart Kit');
// ---------- 5. smart-kit: runtime + pack lokasi ----------
$kitSkip = static function (string $r, bool $isDir) use ($junk, $REGION, $slug): bool {
    if ($junk($r)) return true;
    if (!$isDir && preg_match('#^frontends/[^/]+/img/informasi/(.+)$#', $r, $m) && $m[1] !== $slug . '.webp') return true;   // foto lokasi lain (kartu destinasi) tidak dipakai
    if (preg_match('#^(studio|api|tools|cache|docs|deploy|frontends/(?!badung-ui)[^/]+|mascots/(?!kirana)[^/]+|packs/[^/]+/(?!_region\.json$|_hub\.json$|img$|img/(brand|menu)(/|$))[^/]+)(/|$)#', $r)) return true;
    if (!$isDir && preg_match('#^(DEPLOY-INFO\.txt|.*\.php|.*\.md)$#', $r)) return true;
    return false;
};
copyTree("$SRC/smart-kit", "$OUT/smart-kit", $kitSkip);
copyTree("$SRC/smart-kit/packs/$REGION/$slug", "$OUT/smart-kit/packs/$REGION/$slug", static fn($r, $d) => $junk($r) || (bool) preg_match('#^img/creator(/|$)#', $r));
// pack: matikan fitur online di _region.json + buang Kata Kreator dari content.json
$rf = "$SRC/smart-kit/packs/$REGION/_region.json";
$reg = json_decode((string) file_get_contents($rf), true);
if (is_array($reg)) {
    $R = &$reg['REGION'];
    $builtTours = [$slug]; foreach (scandir($OUT) as $dn) if ($dn[0] !== '.' && $dn !== $slug && is_file("$OUT/$dn/index.html") && is_file("$OUT/$dn/pano.xml")) $builtTours[] = $dn;
    sort($builtTours);
    $R['tours'] = $builtTours;
    $R['live'] = ['source' => '', 'hide' => ['crowd', 'sim']];
    $R['features'] = array_merge((array) ($R['features'] ?? []), ['live' => false, 'news' => false, 'reel' => false, 'creators' => false]);
    $R['dsd'] = ['offline' => true, 'built' => date('Y-m-d')];
    unset($R['analytics']);
    unset($R);
    if (isset($reg['DESTINATIONS']) && is_array($reg['DESTINATIONS'])) {
        if (isset($reg['DESTINATIONS']['items']) && is_array($reg['DESTINATIONS']['items'])) {
            $reg['DESTINATIONS']['items'] = array_values(array_filter($reg['DESTINATIONS']['items'], static fn($d) => in_array($d['slug'] ?? '', $builtTours, true)));
            foreach ($reg['DESTINATIONS']['items'] as $i => &$di) $di['n'] = $i + 1;   // nomor urut ulang; kartu "di sini" dicocokkan lewat slug
            unset($di);
            if (!$reg['DESTINATIONS']['items']) unset($reg['DESTINATIONS']);
        }
    }
    put("$OUT/smart-kit/packs/$REGION/_region.json", json_encode($reg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
$cf = "$SRC/smart-kit/packs/$REGION/$slug/content.json";
$ct = json_decode((string) file_get_contents($cf), true);
if (is_array($ct)) { unset($ct['CREATORS']); put("$OUT/smart-kit/packs/$REGION/$slug/content.json", json_encode($ct, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }

say('6/8 menyalin AI Guide + membuat data offline');
// ---------- 6. AI Guide: front-end + data lokasi + mesin offline ----------
copyTree("$SRC/govirtual-ai/frontend", "$OUT/govirtual-ai/frontend", static fn($r, $d) => $junk($r) || $r === 'assets/avatar-cepet.png');   // 12 MB, tidak dirujuk kode
copyTree("$SRC/govirtual-ai/tours/$slug", "$OUT/govirtual-ai/tours/$slug", static fn($r, $d) => $junk($r));
$here = __DIR__ . '/offline';
foreach (['offline-ai.js'] as $f) if (is_file("$here/$f")) cp("$here/$f", "$OUT/govirtual-ai/frontend/$f"); else $notes[] = "BELUM ADA tools/dsd/offline/$f (mesin AI offline)";
// bundel data AI (satu berkas) dari data lokasi + scene-guide pack
$d = "$SRC/govirtual-ai/tours/$slug/data";
$bundle = [];
foreach (['curated-answers', 'curated-qa', 'knowledge', 'scene-identity', 'recommended-questions', 'visitor-tips', 'nearby', 'public-services', 'flow', 'city-knowledge', 'city-instructions'] as $n) {
    $j = json_decode((string) @file_get_contents("$d/$n.json"), true); if ($j !== null) $bundle[$n] = $j;
}
$sg = json_decode((string) @file_get_contents("$SRC/smart-kit/packs/$REGION/$slug/scene-guide.json"), true); if ($sg) $bundle['scene-guide'] = $sg;
put("$OUT/govirtual-ai/tours/$slug/data/offline-ai-data.js", 'window.GV_OFFLINE_DATA = ' . json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n");

say('7/8 webview (Objek Info, Destinasi) dan font lokal');
// ---------- 7. laporan ----------
// ---------- webview (Objek Info + popup Destinasi): hanya lokasi yang ikut paket ----------
if (!$DRY && is_dir("$SRC/webview")) {
    $W = "$SRC/webview"; $WO = "$OUT/webview";
    $tours = [];
    foreach (scandir($OUT) as $dn) if ($dn[0] !== '.' && is_file("$OUT/$dn/index.html") && is_file("$OUT/$dn/pano.xml")) $tours[] = $dn;
    $wd = json_decode((string) file_get_contents("$W/json/data.json"), true);
    if (is_array($wd)) {
        $assets = [];
        $wd['subdistricts'] = array_values(array_filter(array_map(static function ($sd) use ($tours) {
            $sd['locations'] = array_values(array_filter((array) ($sd['locations'] ?? []), static fn($l) => in_array($l['alias'] ?? '', $tours, true)));
            return $sd;
        }, (array) $wd['subdistricts']), static fn($sd) => $sd['locations']));
        array_walk_recursive($wd, static function ($v) use (&$assets) { if (is_string($v) && preg_match('#^assets/[^?]+\.(webp|png|jpe?g|svg|mp3|gif)$#i', $v)) $assets[$v] = 1; });
        put("$WO/json/data.json", json_encode($wd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach (array_keys($assets) as $a) if (is_file("$W/$a")) cp("$W/$a", "$WO/$a"); else $notes[] = "webview: berkas data tidak ada: $a";
    } else $notes[] = 'webview/json/data.json tidak terbaca';
    copyTree("$W/assets/geo", "$WO/assets/geo", static fn($r, $d) => false);
    put("$WO/tours.json", json_encode(['tours' => $tours]));
    foreach (['objinfo.html', 'kategori.html'] as $f) {
        $h = (string) @file_get_contents("$W/$f"); if ($h === '') continue;
        $h = str_replace('fetch("tours.php"', 'fetch("tours.json"', $h);
        $h = preg_replace('#var LEAFLET = "https://[^"]+";#', 'var LEAFLET = "../smart-kit/lib/leaflet/";', $h);
        $h = str_replace(['"leaflet.min.css"', '"leaflet.min.js"'], ['"leaflet.css"', '"leaflet.js"'], $h);
        $h = preg_replace('#"https://server\.arcgisonline\.com/[^"]+"#', '"data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA="', $h);
        put("$WO/$f", $h);
    }
    // Objek Info: tanpa rewrite server, alamat jadi objinfo.html?info=<id>
    $oc = "$OUT/assets/main-loader/oi-config.js"; $ot = (string) @file_get_contents($oc);
    if ($ot !== '') {
        $ot = str_replace("OI_WEBVIEW: '../webview/objinfo/'", "OI_WEBVIEW: '../webview/objinfo.html?info='", $ot);
        $ot = str_replace("+ '?embed=1&lang='", "+ (this.OI_WEBVIEW.indexOf('?') >= 0 ? '&' : '?') + 'embed=1&lang='", $ot);
        file_put_contents($oc, $ot);
    }
}
// ---------- DSD: tanpa tanya-jawab, tanpa News/CCTV, tanpa tautan Maps ----------
if (!$DRY) {
    foreach (['dsd-lite.js', 'dsd-lite.css'] as $f) if (is_file(__DIR__ . "/offline/$f")) cp(__DIR__ . "/offline/$f", "$OUT/assets/dsd-lite/$f"); else $notes[] = "BELUM ADA tools/dsd/offline/$f";
    $patch = static function (string $rel, array $pairs) use ($OUT, &$notes): void {
        $f = "$OUT/$rel"; $t = (string) @file_get_contents($f); if ($t === '') return;
        foreach ($pairs as [$from, $to]) { if (str_contains($t, $from)) $t = str_replace($from, $to, $t); else $notes[] = "patch DSD tidak cocok di $rel: " . substr($from, 0, 50); }
        file_put_contents($f, $t);
    };
    $patch('smart-kit/frontends/badung-ui/pages/menu.html', [[".filter(([id]) => CCTV_ON || id !== 'cctv')", ".filter(([id]) => id !== 'cctv' && id !== 'news')"]]);
    $patch('smart-kit/frontends/badung-ui/pages/menu.html', [["a.href = s.u; a.target = '_blank'; a.rel = 'noopener'; a.style.animationDelay", "a.href = '#'; a.onclick = (ev) => { ev.preventDefault(); (window.__dsdNote || window.top.__dsdNote || window.parent.__dsdNote)(); }; a.style.animationDelay"]]);
    $patch('smart-kit/frontends/badung-ui/shell.html', [
        ["</head>", "<style>/* DSD: tanpa cuaca, tanggal tetap */#wxb .tmp,#wxb .wi,#wxb .wt b,#wxb .div{display:none!important}#wxb{pointer-events:none;cursor:default}</style></head>"],
        ["$('#wxb').onclick = () => SmartKit.open('live', { tab: 'now' });", "/* DSD: cuaca dimatikan */"],
        ["const pull = () => BW.load().catch(() => {});", "const pull = () => {};"],
    ]);
    $patch('smart-kit/frontends/badung-ui/pages/guide.html', [
        ["const u = maps(r);", "const u = '';"],
    ]);
    $patch('smart-kit/m-guide.js', [["S.track('guide.go', { id: s.id }); window.open(u, '_blank', 'noopener');", "S.track('guide.go', { id: s.id });   // DSD: offline, tanpa tautan keluar"]]);
}
// ---------- font Google -> font lokal (semua html/css keluaran) ----------
if (!$DRY && !empty($haveFonts) && is_file("$OUT/smart-kit/fonts/gf.css")) file_put_contents("$OUT/smart-kit/fonts/gf.css", '@import url("../../assets/dsd-fonts/dsd-fonts.css");' . "
");
if (!$DRY && !empty($haveFonts)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($OUT, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $fi) {
        $fp = str_replace(chr(92), '/', $fi->getPathname());
        if (!preg_match('#\.(html|css)$#i', $fp) || preg_match('#/(tiles|video|360/videos|dsd-fonts)/#', $fp)) continue;
        $c = (string) file_get_contents($fp); $o = $c;
        if (!preg_match('#fonts\.(googleapis|gstatic)\.com#', $c)) continue;
        $depth = substr_count(substr($fp, strlen($OUT) + 1), '/');
        $href = str_repeat('../', $depth) . 'assets/dsd-fonts/dsd-fonts.css';
        $c = preg_replace('#[ \t]*<link[^>]+fonts\.(googleapis|gstatic)\.com[^>]*>\s*#i', '', $c);
        $c = preg_replace('#^\s*@import\s+url\([\'"]?https?://fonts\.googleapis\.com[^\r\n]*\r?\n?#mi', '', $c);
        if (str_ends_with(strtolower($fp), '.css')) $c = '@import url("' . relPath(dirname($fp), "$OUT/assets/dsd-fonts/dsd-fonts.css") . '");' . "
" . $c;
        else $c = preg_replace('#</head>#i', '<link rel="stylesheet" href="' . $href . '"></head>', $c, 1);
        if ($c !== $o) file_put_contents($fp, $c);
    }
}
say('8/8 menulis laporan');
$report = [];
$dirSize = static function (string $d): array { $n = 0; $b = 0; if (is_dir($d)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) { $n++; $b += $f->getSize(); } return [$n, $b]; };
$php = []; $hosts = [];
if (!$DRY && is_dir($OUT)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($OUT, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (!$f->isFile()) continue; $p = str_replace('\\', '/', $f->getPathname());
        if (preg_match('/\.php$/i', $p)) $php[] = $p;
        if (preg_match('/\.(js|css|html)$/i', $p) && $f->getSize() < 3000000 && !str_contains($p, '/tiles/') && !str_contains($p, '/vendor/') && !str_contains($p, 'three.module') && !str_contains($p, 'leaflet')) {
            $t = (string) file_get_contents($p);
            if (preg_match_all('#https?://([a-z0-9.-]+\.[a-z]{2,})#i', $t, $mm)) foreach ($mm[1] as $h) { $h = strtolower($h); if (!preg_match('/(w3\.org|xmlns|schema\.org|example\.com|localhost)$/', $h)) $hosts[$h][$p] = true; }
        }
    }
}
$mb = static fn(int $b): string => number_format($b / 1048576, 1) . ' MB';
$lines = ["DSD export: $slug", 'sumber: ' . $SRC, 'keluaran: ' . $OUT, 'dibuat: ' . date('Y-m-d H:i'), ''];
foreach (array_merge([$slug], ['assets', 'smart-kit', 'govirtual-ai']) as $d2) { [$n, $b] = $dirSize("$OUT/$d2"); $lines[] = sprintf('%-14s %6d berkas  %s', $d2, $n, $mb($b)); }
[$tn, $tb] = $dirSize($OUT); $lines[] = sprintf('%-14s %6d berkas  %s', 'TOTAL', $tn, $mb($tb));
$lines[] = ''; $lines[] = "level tiles dibuang: $droppedLevels (maks $MAXW px)"; $lines[] = 'rendisi video 360 dibuang: ' . ($droppedRend ? implode(', ', $droppedRend) : '-') . " (maks {$MAXV}p)";
$lines[] = 'berkas PHP di keluaran: ' . count($php) . ($php ? ' <-- ' . implode(', ', array_slice($php, 0, 5)) : '');
$lines[] = 'host eksternal yang masih disebut kode (online-only, harus tidak dipakai):';
ksort($hosts); foreach ($hosts as $h => $fs) $lines[] = sprintf('  %-34s %d berkas', $h, count($fs));
foreach ($notes as $n) $lines[] = 'CATATAN: ' . $n;
$txt = implode("\n", $lines) . "\n";
if (!$DRY) file_put_contents("$OUT/$slug/DSD-INFO.txt", $txt);
echo $txt;
