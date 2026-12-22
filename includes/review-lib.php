<?php
declare(strict_types=1);
/*
 * includes/review-lib.php — data untuk halaman Review (review.php): daftar lokasi per kota (project), isi tiap lokasi
 * (panorama darat, drone, Video 360, video teaser), temuan otomatis, dan catatan review yang disimpan di
 * <CMS_DATA_DIR>/reviews/<project>.json. Hanya membaca folder tur; tidak mengubah file tur.
 */
if (!function_exists('cmsDataDir')) require_once __DIR__ . '/bootstrap.php';   // Portal punya auth/bootstrap sendiri
if (!function_exists('parseXmlAttributes')) require_once __DIR__ . '/pano-audit.php';

const RV_ITEM_PATTERN = '/^(loc|teaser|drone|pano:[A-Za-z0-9_-]{1,80}|v360:[A-Za-z0-9_.@-]{1,120}|txt:[a-f0-9]{12})$/';

function rvH(mixed $v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

/** Semua tur (folder berisi pano.xml) di dalam folder project: [slug => ['id','path','dir']]. */
function rvTours(string $root): array
{
    $skip = ['assets', 'cms', '.git', 'tiles', 'images', 'video', 'audio', '3rdparty', 'media', 'smart-kit', 'govirtual-ai', 'webview', 'myadm', 'docker'];
    $out = []; $queue = [[$root, '', 0]];
    while ($queue) {
        [$dir, $rel, $depth] = array_shift($queue);
        if ($rel !== '' && is_file($dir . '/pano.xml')) {
            $id = cmsCleanKey(basename($dir));
            if ($id !== '') $out[$id] = ['id' => $id, 'path' => $rel, 'dir' => str_replace('\\', '/', $dir)];
            continue;
        }
        if ($depth >= 4) continue;
        foreach (new DirectoryIterator($dir) as $c) {
            $n = strtolower($c->getFilename());
            if ($c->isDot() || !$c->isDir() || $n[0] === '.' || in_array($n, $skip, true) || preg_match('/^assets(?:-\d+|-old(?:-\d+)?)?$/', $n)) continue;
            $queue[] = [$c->getPathname(), ltrim($rel . '/' . $c->getFilename(), '/'), $depth + 1];
        }
    }
    ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $out;
}

/** Konfigurasi deploy khusus Review (review-config.php di folder CMS): project, path server, base_url, kunci admin. Tanpa file ini dipakai projects.json CMS. */
function rvConfig(): array
{
    static $c;
    if ($c === null) {
        $f = dirname(__DIR__) . '/review-config.php'; $c = is_file($f) ? (array) (include $f) : [];
        if (($c['data_dir'] ?? '') !== '' && !getenv('CMS_DATA_DIR')) putenv('CMS_DATA_DIR=' . $c['data_dir']);   // folder data di luar web root bila bisa
    }
    return $c;
}

/** Daftar project: dari review-config.php bila ada, kalau tidak dari projects.json CMS. */
function rvRegistry(): array
{
    $cfg = (array) (rvConfig()['projects'] ?? []);
    if (!$cfg) return projectRegistry();
    $out = [];
    foreach ($cfg as $id => $p) $out[(string) $id] = ['id' => (string) $id, 'name' => (string) ($p['name'] ?? $id), 'path' => (string) ($p['path'] ?? ''), 'assets_dir' => (string) ($p['assets_dir'] ?? 'assets'), 'base_url' => rtrim((string) ($p['base_url'] ?? ''), '/')];
    return $out;
}

/** Path folder project yang valid di server ini (melempar RuntimeException bila tidak ada). */
function rvProjectPath(string $path): string
{
    if (!empty(rvConfig()['projects'])) {   // mode deploy: path absolut apa adanya, tanpa batas folder CMS
        $real = realpath($path);
        if ($real === false || !is_dir($real)) throw new RuntimeException('Folder project tidak ditemukan: ' . $path);
        return str_replace('\\', '/', $real);
    }
    return normalizeProjectPath($path);
}

/** URL sebuah path di dalam project: absolut bila project punya base_url (tur di subdomain lain), kalau tidak relatif dari folder CMS (satu server, mis. /cms/ dan /badung/). */
function rvUrl(string $absPath): string
{
    static $roots;
    if ($roots === null) {
        $roots = [];
        foreach (rvRegistry() as $p) {
            $r = ($p['base_url'] ?? '') !== '' ? realpath((string) $p['path']) : false;
            if ($r !== false) $roots[rtrim(str_replace('\\', '/', $r), '/')] = (string) $p['base_url'];
        }
    }
    $a = str_replace('\\', '/', $absPath);
    foreach ($roots as $root => $base) {
        if ($a === $root || str_starts_with($a, $root . '/')) return $base . implode('/', array_map('rawurlencode', explode('/', substr($a, strlen($root)))));
    }
    $from = explode('/', trim(str_replace('\\', '/', dirname(__DIR__)), '/'));
    $to = explode('/', trim(str_replace('\\', '/', $absPath), '/'));
    while ($from && $to && strcasecmp((string) $from[0], (string) $to[0]) === 0) { array_shift($from); array_shift($to); }
    return str_repeat('../', count($from)) . implode('/', array_map('rawurlencode', $to));
}

/** Codec video MP4: h264 | hevc | av1 | vp9 | unknown. Berjalan di atas struktur box, hanya membaca moov (tidak memuat seluruh file). */
function rvVideoCodec(string $file): string
{
    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'webm') return 'webm';
    $f = @fopen($file, 'rb');
    if (!$f) return 'unknown';
    $size = (int) filesize($file); $pos = 0;
    while ($pos < $size) {
        fseek($f, $pos);
        $h = (string) fread($f, 16);
        if (strlen($h) < 8) break;
        $len = (int) unpack('N', substr($h, 0, 4))[1]; $type = substr($h, 4, 4); $hs = 8;
        if ($len === 1) { if (strlen($h) < 16) break; $len = (int) unpack('J', substr($h, 8, 8))[1]; $hs = 16; }
        elseif ($len === 0) $len = $size - $pos;
        if ($len < 8) break;
        if ($type === 'moov') {
            fseek($f, $pos + $hs);
            $d = (string) fread($f, min($len - $hs, 4194304));
            fclose($f);
            foreach (['avc1' => 'h264', 'hvc1' => 'hevc', 'hev1' => 'hevc', 'av01' => 'av1', 'vp09' => 'vp9'] as $tag => $codec) if (strpos($d, $tag) !== false) return $codec;
            return 'unknown';
        }
        $pos += $len;
    }
    fclose($f);
    return 'unknown';
}

/** Video teaser tur: video/*.mp4|webm|m4v → [{name,url,size,codec}]. */
function rvTeasers(array $tour): array
{
    $out = [];
    foreach (['mp4', 'webm', 'm4v'] as $ext) foreach (glob($tour['dir'] . '/video/*.' . $ext) ?: [] as $file) {
        $out[] = ['name' => basename($file), 'url' => rvUrl($file), 'size' => (int) filesize($file), 'codec' => rvVideoCodec($file)];
    }
    return $out;
}

/**
 * Thumbnail = panorama itu sendiri: sisi depan kubus (cf_0, arah awal pan 0) pada level terkecil (l_0, satu tile utuh).
 * JANGAN memakai images/ht_node_thumb_*_<node>_*: itu thumbnail hotspot (gambar panorama TUJUAN), bukan panorama node ini.
 * Level lebih besar dari l_0 berisi banyak tile, tile_0 hanya satu potongan, jadi tidak dipakai.
 */
function rvThumb(array $tour, string $nodeId): string
{
    $dir = $tour['dir'];
    foreach (['jpg', 'jpeg', 'webp', 'png'] as $ext) if (is_file("$dir/images/category_thumbnail_$nodeId.$ext")) return rvUrl("$dir/images/category_thumbnail_$nodeId.$ext");
    foreach (['webp', 'jpg', 'png'] as $ext) if (is_file("$dir/tiles/$nodeId/cf_0/l_0/c_0/tile_0.$ext")) return rvUrl("$dir/tiles/$nodeId/cf_0/l_0/c_0/tile_0.$ext");
    return '';
}

/** Panorama di pano.xml: [{nodeId, customId, title, lat, lng}]. */
function rvPanoramas(array $tour): array
{
    $xml = (string) @file_get_contents($tour['dir'] . '/pano.xml');
    preg_match_all('/<userdata\s+([^>]*\bnodeid="[^"]+"[^>]*)\/>/i', $xml, $m);
    $out = [];
    foreach ($m[1] ?? [] as $text) {
        $a = parseXmlAttributes($text);
        $id = trim((string) ($a['nodeid'] ?? ''));
        if ($id === '') continue;
        $out[] = ['nodeId' => $id, 'customId' => trim((string) ($a['customnodeid'] ?? '')), 'title' => trim(html_entity_decode((string) ($a['title'] ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8')), 'alt' => (float) ($a['altitude'] ?? 0), 'lat' => (string) ($a['latitude'] ?? ''), 'lng' => (string) ($a['longitude'] ?? '')];
    }
    return $out;
}

/** Panorama drone: node drone di database, ATAU altitude > 0 di userdata (-3048 = tak terisi), ATAU judul diawali Drone/Udara atau memuat "panorama udara"/"dari udara". */
function rvIsDrone(array $p): bool
{
    return $p['alt'] > 0 || (bool) preg_match('/^(drone|udara)|panorama udara|dari udara/i', $p['title']);
}

function rvTitleMissing(string $t): bool { return $t === '' || (bool) preg_match('/^(default|node|pano)\d*$/i', $t); }

/** Data lokasi dari assets/global-database.js (nama, has_drone, drone). */
function rvDatabase(array $project): array
{
    $file = projectAssetsDirectory($project) . '/global-database.js';
    if (!is_file($file)) $file = projectAssetsDirectory($project) . '/main-loader/global-database.js';
    return is_file($file) ? cmsReadJsObject($file, 'GLOBAL_DATABASE') : [];
}

/** Nama scene Smart Kit: cadangan nama panorama bila judul pano.xml kosong/placeholder (cek content.json, scene-guide.json, lalu scenes.js). */
function rvSceneNames(array $project, string $slug): array
{
    $kit = (array) ($project['smartkit'] ?? []);
    $wilayah = cmsCleanKey((string) ($kit['wilayah'] ?? ($project['id'] ?? '')));
    $bases = array_filter([
        rtrim((string) ($kit['path'] ?? ''), '/\\'),
        rtrim((string) ($project['path'] ?? ''), '/\\') . '/smart-kit',
    ]);
    $out = [];
    foreach ($bases as $path) {
        $dir = $path . '/packs/' . $wilayah . '/' . $slug;
        if (!is_dir($dir)) continue;
        if (is_file($dir . '/content.json')) {
            $j = json_decode((string) @file_get_contents($dir . '/content.json'), true);
            if (is_array($j['SCENE_NAMES'] ?? null)) {
                foreach ($j['SCENE_NAMES'] as $k => $v) if (trim((string) $v) !== '' && !isset($out[$k])) $out[(string) $k] = trim((string) $v);
            }
        }
        if (is_file($dir . '/scene-guide.json')) {
            $j = json_decode((string) @file_get_contents($dir . '/scene-guide.json'), true);
            if (is_array($j['SCENE_GUIDE'] ?? null)) {
                foreach ($j['SCENE_GUIDE'] as $k => $v) {
                    $nm = trim((string) ($v['name'] ?? ''));
                    if ($nm !== '' && !rvTitleMissing($nm) && !isset($out[$k])) $out[(string) $k] = $nm;
                }
            }
        }
        if (is_file($dir . '/scenes.js')) {
            $raw = (string) @file_get_contents($dir . '/scenes.js');
            if (preg_match('/window\.SMART_SCENES\s*=\s*(\{.*\})\s*;?/s', $raw, $m)) {
                $j = json_decode($m[1], true);
                if (is_array($j['byId'] ?? null)) {
                    foreach ($j['byId'] as $k => $v) {
                        $nm = trim((string) ($v['name'] ?? ''));
                        if ($nm !== '' && !rvTitleMissing($nm) && !isset($out[$k])) $out[(string) $k] = $nm;
                    }
                }
            }
        }
        if ($out) break;
    }
    return $out;
}

function rvHumanize(string $slug): string { return ucwords(str_replace(['-', '_'], ' ', $slug)); }

/** Daftar slug lokasi baru per kota dari new-locations.json (untuk filter Lokasi Baru / Lokasi Lama di review.php). */
function rvNewLocations(string $projectId): array
{
    $f = dirname(__DIR__) . '/new-locations.json';
    if (!is_file($f)) return [];
    $j = json_decode((string) @file_get_contents($f), true);
    $list = $j[cmsCleanKey($projectId)] ?? [];
    return is_array($list) ? array_values(array_filter(array_map('strval', $list))) : [];
}

/** Hotspot Video 360 lokasi ini dari assets/360/hotspots.json: [{node, video, title, thumb}]. */
function rvVideo360(array $project, string $slug): array
{
    $dir = projectAssetsDirectory($project) . '/360';
    $j = json_decode((string) @file_get_contents($dir . '/hotspots.json'), true);
    $out = [];
    foreach ((array) ($j['spots'][$slug] ?? []) as $s) {
        $vid = (string) ($s['video'] ?? '');
        if ($vid === '') continue;
        $info = (array) ($j['videos'][$vid] ?? []);
        $thumb = (string) ($info['thumb'] ?? 'thumb.webp');
        $title = (string) (is_array($info['title'] ?? null) ? ($info['title']['id'] ?? reset($info['title']) ?: '') : ($info['title'] ?? ''));
        $out[] = ['node' => (string) ($s['node'] ?? ''), 'video' => $vid, 'title' => $title !== '' ? $title : $vid, 'duration' => (int) ($info['duration'] ?? 0),
                  'play' => is_dir("$dir/player") ? rvUrl("$dir/player/index.html") . '?video=' . rawurlencode($vid) . '&autoplay=1' : '', 'thumb' => is_file("$dir/videos/$vid/$thumb") ? rvUrl("$dir/videos/$vid/$thumb") : '', 'exists' => is_dir("$dir/videos/$vid")];
    }
    return $out;
}

/** ---- Link rahasia untuk pemeriksa (tanpa login CMS) ----
 * <CMS_DATA_DIR>/review-links.json: {links:[{token,label,projects:["*"]|[id...],created}]}. Hanya admin CMS yang membuat/mencabut.
 * shortcut: token disimpan apa adanya (admin perlu melihat ulang link), data/ diblokir dari web; hash token bila server dibagi pihak lain. */
const RV_GUARD = "<?php http_response_code(404); exit; ?>\n";   // berkas data berakhiran .php: bila diminta lewat web, PHP langsung berhenti (server tanpa .htaccess, mis. Caddy)

function rvJsonRead(string $file): ?array
{
    $s = @file_get_contents($file);
    if ($s === false) return null;
    if (str_starts_with($s, '<?php') && ($p = strpos($s, '?>')) !== false) $s = preg_replace('/^\r?\n/', '', substr($s, $p + 2));   // buang baris penjaga (LF atau CRLF)
    $d = json_decode($s, true);
    return is_array($d) ? $d : null;
}

function rvJsonWrite(string $file, array $data): void
{
    $json = RV_GUARD . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (file_put_contents($file . '.tmp', $json, LOCK_EX) === false || !rename($file . '.tmp', $file)) throw new RuntimeException('Data gagal disimpan.');
}

function rvLinksFile(): string { return cmsDataDir() . '/review-links.json.php'; }

function rvLinks(): array
{
    $d = rvJsonRead(rvLinksFile()) ?? rvJsonRead(dirname(__DIR__) . '/data/review-links.json.php') ?? json_decode((string) @file_get_contents(cmsDataDir() . '/review-links.json'), true);   // berkas bawaan paket jadi benih bila folder data baru kosong   // nama lama = cadangan baca
    return is_array($d['links'] ?? null) ? array_values($d['links']) : [];
}

function rvLinksWrite(array $links): void
{
    rvJsonWrite(rvLinksFile(), ['links' => array_values($links)]);
}

function rvLinkFor(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
    foreach (rvLinks() as $l) if (hash_equals((string) ($l['token'] ?? ''), $token)) return ['label' => (string) ($l['label'] ?? 'Pemeriksa'), 'projects' => (array) ($l['projects'] ?? [])];
    return null;
}

function rvLinkCreate(string $label, array $projects): string
{
    $label = trim(mb_substr($label, 0, 60)) ?: 'Pemeriksa';
    $projects = array_values(array_filter(array_unique(array_map(static fn($p) => $p === '*' ? '*' : cmsCleanKey((string) $p), $projects)), static fn($p) => $p !== ''));
    if (!$projects) throw new RuntimeException('Pilih minimal satu kota.');
    $token = bin2hex(random_bytes(16));
    $links = rvLinks();
    $links[] = ['token' => $token, 'label' => $label, 'projects' => $projects, 'created' => date(DATE_ATOM)];
    rvLinksWrite($links);
    return $token;
}

function rvLinkRevoke(string $token): void
{
    rvLinksWrite(array_filter(rvLinks(), static fn($l) => !hash_equals((string) ($l['token'] ?? ''), $token)));
}

/** ---- Backend opsional Google Sheets (Apps Script Web App) agar komentar & catatan jalan tanpa izin tulis folder data/ ---- */
function rvSheetUrl(): string
{
    $u = trim((string) (rvConfig()['sheet_url'] ?? ''));
    if ($u === '') $u = trim((string) (getenv('REVIEW_SHEET_URL') ?: ''));
    return $u;
}

function rvSheetSecret(): string
{
    $s = (string) (rvConfig()['sheet_secret'] ?? '');
    if ($s === '') $s = (string) (getenv('REVIEW_SHEET_SECRET') ?: '');
    return $s;
}

function &rvSheetCache(): array
{
    static $cache = [];
    return $cache;
}

function rvSheetCall(array $payload): array
{
    $url = rvSheetUrl();
    if ($url === '') throw new RuntimeException('URL Google Sheets Web App belum diatur.');
    $payload['secret'] = rvSheetSecret();
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) throw new RuntimeException('Gagal menyusun data ke Google Sheets.');

    $raw = false;
    $err = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,   // Google Apps Script selalu 302 redirect ke script.googleusercontent.com
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) $err = curl_error($ch);
        unset($ch);   // curl_close() deprecated di PHP 8.5 (no-op sejak PHP 8.0)
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => $json,
                'timeout' => 15,
                'follow_location' => 1,
                'max_redirects' => 5,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) $err = 'Koneksi HTTP gagal.';
    }

    if ($raw === false || trim((string) $raw) === '') {
        throw new RuntimeException('Gagal terhubung ke Google Sheets' . ($err !== '' ? ': ' . $err : '.'));
    }
    $res = json_decode((string) $raw, true);
    if (!is_array($res)) throw new RuntimeException('Respon Google Sheets tidak valid (pastikan Web App di-deploy dengan akses Anyone).');
    if (empty($res['ok'])) throw new RuntimeException((string) ($res['error'] ?? 'Penyimpanan Google Sheets gagal.'));
    return $res;
}

/** ---- Catatan review ---- */
function rvStoreFile(string $projectId, bool $create = false): string
{
    $dir = cmsDataDir() . '/reviews';   // membaca tidak boleh membuat folder: data belum bisa ditulis = daftar tetap tampil, hanya simpan yang gagal
    if ($create && !is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) throw new RuntimeException('Folder data tidak bisa ditulis server. Beri izin tulis ke ' . cmsDataDir() . ' (lihat ?diag=1).');
    return $dir . '/' . cmsCleanKey($projectId) . '.json.php';
}

function rvLoad(string $projectId): array
{
    if (rvSheetUrl() !== '') {
        $cache = &rvSheetCache();
        $ck = 'rev:' . $projectId;
        if (!array_key_exists($ck, $cache)) {
            $res = rvSheetCall(['action' => 'reviews-load', 'project' => $projectId]);
            $cache[$ck] = is_array($res['locations'] ?? null) ? $res['locations'] : [];
        }
        return $cache[$ck];
    }
    $d = rvJsonRead(rvStoreFile($projectId)) ?? json_decode((string) @file_get_contents(dirname(rvStoreFile($projectId)) . '/' . cmsCleanKey($projectId) . '.json'), true);
    return is_array($d['locations'] ?? null) ? $d['locations'] : [];
}

/**
 * Simpan satu item review (status ''|ok|fix|hapus|na + catatan). Status kosong + catatan kosong = hapus.
 * $extra dipakai persetujuan konten: text (usulan), source, field, lang, hash. Tidak mengubah item lama.
 * shortcut: backend Google Sheets hanya menyimpan status/catatan, jadi teks usulan hilang di mode itu.
 *          Halaman persetujuan konten menolak mode Sheets; naikkan versi tools/review-sheets-webapp.gs bila perlu.
 */
function rvSave(string $projectId, string $slug, string $item, string $label, string $status, string $note, string $by, array $extra = []): ?array
{
    if (!preg_match(RV_ITEM_PATTERN, $item)) throw new RuntimeException('Item review tidak valid.');
    if (!in_array($status, ['', 'ok', 'fix', 'hapus', 'na'], true)) throw new RuntimeException('Status review tidak valid.');
    $note = trim(mb_substr($note, 0, 1000));
    if (rvSheetUrl() !== '') {
        $res = rvSheetCall([
            'action' => 'reviews-save', 'project' => $projectId, 'slug' => $slug, 'item' => $item,
            'label' => mb_substr($label, 0, 200), 'status' => $status, 'note' => $note, 'by' => $by, 'at' => date(DATE_ATOM),
        ]);
        $cache = &rvSheetCache();
        unset($cache['rev:' . $projectId]);
        return is_array($res['entry'] ?? null) ? $res['entry'] : null;
    }
    $file = rvStoreFile($projectId, true);
    $h = @fopen($file, 'c+');
    if (!$h || !flock($h, LOCK_EX)) throw new RuntimeException('Data review tidak dapat dikunci.');
    try {
        $raw = (string) stream_get_contents($h);
        if (str_starts_with($raw, '<?php') && ($nl = strpos($raw, "\n")) !== false) $raw = substr($raw, $nl + 1);
        $all = json_decode($raw, true);
        if (!is_array($all)) $all = rvJsonRead(dirname($file) . '/' . cmsCleanKey($projectId) . '.json');   // migrasi dari nama lama
        $all = is_array($all) ? $all : ['locations' => []];
        $entry = null;
        if ($status === '' && $note === '') unset($all['locations'][$slug][$item]);
        else $entry = $all['locations'][$slug][$item] = ['status' => $status, 'note' => $note, 'label' => mb_substr($label, 0, 200), 'by' => $by, 'at' => date(DATE_ATOM)] + $extra;
        if (empty($all['locations'][$slug])) unset($all['locations'][$slug]);
        ftruncate($h, 0); rewind($h);
        fwrite($h, RV_GUARD . json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($h);
    } finally { flock($h, LOCK_UN); fclose($h); }
    return $entry;
}

function rvCounts(array $items): array
{
    $c = ['ok' => 0, 'fix' => 0, 'hapus' => 0, 'na' => 0];
    foreach ($items as $i) {
        $s = (string) ($i['status'] ?? '');
        if (isset($c[$s])) $c[$s]++;
    }
    return $c;
}

/** Ringkasan murah per lokasi untuk daftar kota. */
function rvList(array $project): array
{
    $tours = rvTours((string) $project['path']);
    $db = rvDatabase($project);
    $notes = rvLoad((string) $project['id']);
    $rows = [];
    foreach ($tours as $slug => $tour) {
        $xml = (string) @file_get_contents($tour['dir'] . '/pano.xml');
        $teasers = rvTeasers($tour);
        $flags = [];
        if (!$teasers) $flags[] = 'Tanpa video teaser';
        foreach ($teasers as $t) if ($t['codec'] === 'hevc') { $flags[] = 'Video HEVC (blank hitam)'; break; }
        $rec = (array) ($db[$slug] ?? []);
        if (($rec['has_drone'] ?? false) === true && trim((string) ($rec['drone'] ?? '')) === '') $flags[] = 'Drone belum diatur';
        $hasD = ($rec['has_drone'] ?? false) === true; $ref = trim((string) ($rec['drone'] ?? '')); $nd = 0;
        foreach (rvPanoramas($tour) as $p) if (($ref !== '' && ($p['nodeId'] === $ref || $p['customId'] === $ref)) || ($hasD && rvIsDrone($p))) $nd++;
        $rows[] = ['slug' => $slug, 'nDrone' => $nd, 'nTeaser' => count($teasers), 'name' => (string) ($rec['bahasa']['id']['lokasi'] ?? rvHumanize($slug)), 'panoramas' => substr_count($xml, '<panorama '),
                   'drone' => ($rec['has_drone'] ?? false) === true, 'v360' => count(rvVideo360($project, $slug)), 'flags' => $flags,
                   'counts' => rvCounts($notes[$slug] ?? []), 'preview' => is_file($tour['dir'] . '/preview.jpg') ? rvUrl($tour['dir'] . '/preview.jpg') : '',
                   'url' => rvUrl($tour['dir']) . '/'];
    }
    return $rows;
}

/** Isi lengkap satu lokasi + temuan otomatis. */
function rvDetail(array $project, string $slug): ?array
{
    $tours = rvTours((string) $project['path']);
    if (!isset($tours[$slug])) return null;
    $tour = $tours[$slug];
    $db = (array) (rvDatabase($project)[$slug] ?? []);
    $root = str_replace('\\', '/', (string) $project['path']);
    $teasers = rvTeasers($tour);
    $pans = rvPanoramas($tour);
    $droneRef = trim((string) ($db['drone'] ?? ''));
    $hasDrone = ($db['has_drone'] ?? false) === true;
    $drones = []; $ground = [];
    $scene = rvSceneNames($project, $slug);
    foreach ($pans as $p) {
        $p['thumb'] = rvThumb($tour, $p['nodeId']);
        $p['name'] = !rvTitleMissing($p['title']) ? $p['title'] : trim((string) ($scene[$p['nodeId']] ?? $scene[$p['customId']] ?? ''));
        $isRef = $droneRef !== '' && ($p['nodeId'] === $droneRef || $p['customId'] === $droneRef);
        $p['isRef'] = $isRef;
        if ($isRef || ($hasDrone && rvIsDrone($p))) $drones[] = $p; else $ground[] = $p;
    }
    $checks = [];
    $add = static function (string $level, string $text) use (&$checks): void { $checks[] = ['level' => $level, 'text' => $text]; };
    if (!$pans) $add('error', 'pano.xml tidak memuat panorama.');
    $noTitle = count(array_filter($ground, static fn($p) => $p['name'] === ''));
    if ($noTitle) $add('warn', $noTitle . ' panorama belum punya nama (judul pano.xml / nama scene).');
    if (!$teasers) $add('error', 'Video teaser awal tidak ada di folder video/.');
    foreach ($teasers as $t) {
        if ($t['codec'] === 'hevc') $add('error', $t['name'] . ' memakai HEVC (H.265): blank hitam di banyak browser. Konversi ke H.264.');
        elseif ($t['codec'] === 'unknown') $add('warn', $t['name'] . ': codec tidak terbaca.');
        if ($t['size'] > 200 * 1048576) $add('warn', $t['name'] . ' berukuran ' . round($t['size'] / 1048576) . ' MB (berat untuk HP).');
    }
    if ($hasDrone && $droneRef === '') $add('error', 'Status drone aktif tetapi node drone belum diisi.');
    elseif ($hasDrone && !array_filter($drones, static fn($p) => $p['isRef'])) $add('error', 'Node drone "' . $droneRef . '" tidak ada di pano.xml.');
    $v360 = rvVideo360($project, $slug);
    foreach ($v360 as $v) if (!$v['exists']) $add('error', 'Video 360 "' . $v['video'] . '" terdaftar tetapi foldernya tidak ada.');
    try {
        $audit = auditTour($root, ['path' => $tour['path']]);
        foreach (array_slice($audit['issues'], 0, 8) as $i) $add($i['level'] === 'error' ? 'error' : 'warn', $i['message']);
        if (count($audit['issues']) > 8) $add('warn', '… dan ' . (count($audit['issues']) - 8) . ' temuan audit lain (lihat tab Audit di CMS).');
    } catch (Throwable $e) { $add('warn', 'Audit pano.xml gagal: ' . $e->getMessage()); }
    return ['slug' => $slug, 'name' => (string) ($db['bahasa']['id']['lokasi'] ?? rvHumanize($slug)), 'tour' => $tour, 'url' => rvUrl($tour['dir']) . '/',
            'preview' => is_file($tour['dir'] . '/preview.jpg') ? rvUrl($tour['dir'] . '/preview.jpg') : '', 'teasers' => $teasers, 'ground' => $ground, 'drones' => $drones, 'droneRef' => $droneRef, 'hasDrone' => $hasDrone, 'v360' => $v360, 'checks' => $checks];
}

/** ---- Komentar bertitik (viewer): siapa pun dengan link boleh menulis (pakai nama), hanya penulisnya yang boleh menghapus ----
 * Penulis dikenali lewat rahasia acak di browser-nya (localStorage); server hanya menyimpan hash-nya.
 * shortcut: tanpa login, jadi ganti browser / hapus data browser = komentar lama tidak bisa dihapus lagi oleh penulisnya. */
const RV_KEY_PATTERN = '/^[A-Za-z0-9:_.@-]{1,120}$/';

function rvCFile(string $projectId, bool $create = false): string
{
    $f = rvStoreFile($projectId, $create);
    return substr($f, 0, -strlen('.json.php')) . '.komentar.json.php';
}

function rvCLoadAll(string $projectId): array
{
    if (rvSheetUrl() !== '') {
        $res = rvSheetCall(['action' => 'comments-load', 'project' => $projectId]);
        return is_array($res['comments'] ?? null) ? $res['comments'] : [];
    }
    return rvJsonRead(rvCFile($projectId)) ?: [];
}

function rvCLoad(string $projectId, string $slug): array
{
    if (rvSheetUrl() !== '') {
        $res = rvSheetCall(['action' => 'comments-load', 'project' => $projectId, 'slug' => $slug]);
        return is_array($res['comments'] ?? null) ? array_values($res['comments']) : [];
    }
    $d = rvJsonRead(rvCFile($projectId));
    return is_array($d[$slug] ?? null) ? array_values($d[$slug]) : [];
}

/** Baca-ubah-tulis berkunci untuk komentar satu lokasi. $fn menerima daftar komentar (by reference) dan mengembalikan hasil. */
function rvCMutate(string $projectId, string $slug, callable $fn): mixed
{
    $file = rvCFile($projectId, true);
    $h = @fopen($file, 'c+');
    if (!$h || !flock($h, LOCK_EX)) throw new RuntimeException('Data komentar tidak dapat dikunci.');
    try {
        $raw = (string) stream_get_contents($h);
        if (str_starts_with($raw, '<?php') && ($nl = strpos($raw, "\n")) !== false) $raw = substr($raw, $nl + 1);
        $all = json_decode($raw, true);
        $all = is_array($all) ? $all : [];
        $list = is_array($all[$slug] ?? null) ? array_values($all[$slug]) : [];
        $res = $fn($list);
        if ($list) $all[$slug] = array_values($list); else unset($all[$slug]);
        ftruncate($h, 0); rewind($h);
        fwrite($h, RV_GUARD . json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($h);
        return $res;
    } finally { flock($h, LOCK_UN); fclose($h); }
}

function rvCText(string $s): string
{
    $s = trim(mb_substr(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u', '', $s) ?? '', 0, 1000));
    if ($s === '') throw new RuntimeException('Isi komentar masih kosong.');
    return $s;
}

function rvCSec(string $sec): string
{
    if (!preg_match('/^[a-f0-9]{32,64}$/', $sec)) throw new RuntimeException('Penanda browser tidak valid. Muat ulang halaman.');
    return hash('sha256', $sec);
}

/** Bentuk publik: hash rahasia dibuang, `mine` = milik pemanggil. */
function rvCPublic(array $list, string $sec): array
{
    $me = preg_match('/^[a-f0-9]{32,64}$/', $sec) ? hash('sha256', $sec) : '';
    $pub = static function (array $c) use ($me): array { $own = $me !== '' && hash_equals((string) ($c['sec'] ?? ''), $me); unset($c['sec']); $c['mine'] = $own; return $c; };
    return array_map(static function ($c) use ($pub) { $c = $pub($c); $c['replies'] = array_map($pub, (array) ($c['replies'] ?? [])); return $c; }, $list);
}

function rvCAdd(string $projectId, string $slug, array $in, string $by, string $sec): array
{
    $key = (string) ($in['key'] ?? '');
    if (!preg_match(RV_KEY_PATTERN, $key)) throw new RuntimeException('Item komentar tidak valid.');
    $text = rvCText((string) ($in['text'] ?? ''));
    $c = ['id' => bin2hex(random_bytes(6)), 'key' => $key, 'text' => $text, 'by' => $by, 'at' => date(DATE_ATOM), 'sec' => rvCSec($sec), 'replies' => []];
    // titik: panorama = pan/tilt (derajat), video = x/y (0..1) + detik
    if (isset($in['pan'], $in['tilt'])) { $c['pan'] = round(max(-360.0, min(360.0, (float) $in['pan'])), 2); $c['tilt'] = round(max(-90.0, min(90.0, (float) $in['tilt'])), 2); }
    elseif (isset($in['x'], $in['y'])) { $c['x'] = round(max(0.0, min(1.0, (float) $in['x'])), 4); $c['y'] = round(max(0.0, min(1.0, (float) $in['y'])), 4); $c['t'] = round(max(0.0, min(86400.0, (float) ($in['t'] ?? 0))), 1); }
    else throw new RuntimeException('Titik komentar tidak valid.');
    if (rvSheetUrl() !== '') {
        rvSheetCall(['action' => 'comments-add', 'project' => $projectId, 'slug' => $slug, 'comment' => $c]);
    } else {
        rvCMutate($projectId, $slug, static function (array &$list) use ($c): void {
            if (count($list) >= 500) throw new RuntimeException('Komentar di lokasi ini sudah penuh.');
            $list[] = $c;
        });
    }
    unset($c['sec']); $c['mine'] = true;
    return $c;
}

function rvCReply(string $projectId, string $slug, string $id, string $text, string $by, string $sec): array
{
    $r = ['id' => bin2hex(random_bytes(6)), 'text' => rvCText($text), 'by' => $by, 'at' => date(DATE_ATOM), 'sec' => rvCSec($sec)];
    if (rvSheetUrl() !== '') {
        rvSheetCall(['action' => 'comments-reply', 'project' => $projectId, 'slug' => $slug, 'parent_id' => $id, 'reply' => $r]);
    } else {
        rvCMutate($projectId, $slug, static function (array &$list) use ($id, $r): void {
            foreach ($list as &$c) if (($c['id'] ?? '') === $id) {
                if (count((array) ($c['replies'] ?? [])) >= 100) throw new RuntimeException('Balasan sudah penuh.');
                $c['replies'][] = $r; return;
            }
            throw new RuntimeException('Komentar tidak ditemukan.');
        });
    }
    unset($r['sec']); $r['mine'] = true;
    return $r;
}

/** Hapus komentar (atau satu balasan) milik sendiri. Menghapus komentar induk ikut menghapus balasannya, jadi hanya boleh bila belum ada balasan orang lain. */
function rvCDelete(string $projectId, string $slug, string $id, string $sec): void
{
    $me = rvCSec($sec);
    if (rvSheetUrl() !== '') {
        rvSheetCall(['action' => 'comments-del', 'project' => $projectId, 'slug' => $slug, 'id' => $id, 'sec' => $me]);
        return;
    }
    rvCMutate($projectId, $slug, static function (array &$list) use ($id, $me): void {
        foreach ($list as $i => &$c) {
            if (($c['id'] ?? '') === $id) {
                if (!hash_equals((string) ($c['sec'] ?? ''), $me)) throw new RuntimeException('Hanya penulis yang bisa menghapus komentarnya.');
                foreach ((array) ($c['replies'] ?? []) as $r) if (!hash_equals((string) ($r['sec'] ?? ''), $me)) throw new RuntimeException('Sudah ada balasan orang lain, komentar ini tidak bisa dihapus.');
                array_splice($list, $i, 1); return;
            }
            foreach ((array) ($c['replies'] ?? []) as $j => $r) if (($r['id'] ?? '') === $id) {
                if (!hash_equals((string) ($r['sec'] ?? ''), $me)) throw new RuntimeException('Hanya penulis yang bisa menghapus balasannya.');
                array_splice($c['replies'], $j, 1); return;
            }
        }
        throw new RuntimeException('Komentar tidak ditemukan.');
    });
}
