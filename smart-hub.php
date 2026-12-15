<?php
declare(strict_types=1);
/*
 * smart-hub.php — backend tab "Smart Hub" (integrasi Smart Kit) untuk SEMUA wilayah/project, bukan khusus satu daerah.
 *
 *  - Satu project CMS = satu wilayah. Pengaturan Smart Kit per project disimpan di projects.json › smartkit:
 *      { wilayah, path (folder smart-kit di server), url (alamat publik smart-kit), python }
 *  - Konfigurasi Hub wilayah: <smart-kit>/packs/<wilayah>/_hub.json  (aksi tombol, menu, feed data, integrasi API, tampilan HUD)
 *  - Paket per lokasi:        <smart-kit>/packs/<wilayah>/<slug>/   (scenes.js, pins.js, content.json — dibuat "Bangun paket")
 *  - "Terapkan" menyisipkan satu tag <script type="module" src=".../boot.js?pack=wilayah/slug"> ke index.html lokasi (dengan cadangan .skin-backups).
 *
 * Dipanggil lewat api.php?action=smart-hub (POST JSON + csrf). Dapat di-include oleh index.php untuk render awal (SMART_HUB_INCLUDE_ONLY).
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/inspector-lib.php';
require_once __DIR__ . '/includes/hotspot-load.php';
require_once __DIR__ . '/includes/smart-hub-guard.php';
require_once __DIR__ . '/includes/qc-sheet.php';          // tanggal Generate Pano2VR → kolom UPDATE spreadsheet produksi (Apps Script)   // kolom Generate Pano2VR (gginfo.json) + langkah "Jaga konten" Update Skin + Smart Kit

const SH_ID_RE = '~^[a-z0-9][a-z0-9_-]{0,40}$~';

function shSettings(array $project): array
{
    $s = (array) ($project['smartkit'] ?? []);
    $wil = cmsCleanKey((string) ($s['wilayah'] ?? '')) ?: cmsCleanKey((string) preg_replace('/-output$/', '', (string) $project['id']));
    return [
        'wilayah' => $wil,
        'path' => rtrim(str_replace('\\', '/', (string) ($s['path'] ?? (cmsBaseDirectory() . '/smart-kit'))), '/'),
        'url' => rtrim((string) ($s['url'] ?? '/smart-kit'), '/') . '/',
        'python' => (string) ($s['python'] ?? 'python'),
    ];
}

function shSaveSettings(string $projectId, array $in): array
{
    $registry = projectRegistry();
    if (!isset($registry[$projectId])) throw new RuntimeException('Project tidak ditemukan.');
    $wil = cmsCleanKey((string) ($in['wilayah'] ?? ''));
    if ($wil === '') throw new RuntimeException('ID wilayah wajib diisi (huruf kecil, angka, - atau _), mis. badung, jakarta, kota-baru.');
    $path = rtrim(str_replace('\\', '/', trim((string) ($in['path'] ?? ''))), '/');
    if ($path === '' || !is_file($path . '/boot.js') || !is_file($path . '/hub-catalog.json')) throw new RuntimeException('Folder Smart Kit tidak valid (boot.js / hub-catalog.json tidak ditemukan di ' . $path . ').');
    $url = trim((string) ($in['url'] ?? ''));
    if (!preg_match('~^(https?://[^\s"\'<>]+|/[^\s"\'<>]*|\.{1,2}/[^\s"\'<>]*)$~', $url)) throw new RuntimeException('Alamat Smart Kit harus diawali /, ../ (relatif terhadap folder lokasi, mis. ../smart-kit/) atau http(s)://');
    $python = trim((string) ($in['python'] ?? 'python'));
    if (!preg_match('~^[A-Za-z0-9 _:./\\\\()-]{1,200}$~', $python)) throw new RuntimeException('Jalur Python tidak valid.');
    $registry[$projectId]['smartkit'] = ['wilayah' => $wil, 'path' => $path, 'url' => rtrim($url, '/') . '/', 'python' => $python];
    writeProjectRegistry($registry);
    return shSettings($registry[$projectId] + ['id' => $projectId]);
}

function shCatalog(array $st): array
{
    $c = json_decode((string) @file_get_contents($st['path'] . '/hub-catalog.json'), true);
    if (!is_array($c)) throw new RuntimeException('hub-catalog.json Smart Kit tidak terbaca di ' . $st['path']);
    return $c;
}

/** Nama ikon yang tersedia di Smart Kit (dibaca dari core.js agar selalu sinkron). */
function shIcons(array $st): array
{
    $core = (string) @file_get_contents($st['path'] . '/core.js');
    if (!preg_match('~const P = \{(.*?)\n\};~s', $core, $m)) return ['pin', 'info', 'grid', 'compass', 'sparkle'];
    preg_match_all('~^\s{2}([a-zA-Z0-9]+):~m', $m[1], $n);
    return array_values(array_unique($n[1]));
}

function shHubFile(array $st): string { return $st['path'] . '/packs/' . $st['wilayah'] . '/_hub.json'; }

function shReadHub(array $st): array
{
    $f = shHubFile($st);
    $h = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    $h = is_array($h) ? $h : [];
    foreach (['actions', 'menus', 'feeds', 'api', 'ui'] as $k) $h[$k] = (array) ($h[$k] ?? []);
    return $h;
}

/** Lokasi tur di project: folder berisi pano.xml (kedalaman ≤ 4), id = nama folder seperti CMS. */
function shTours(string $root): array
{
    $out = []; $queue = [[$root, '', 0]];
    while ($queue) {
        [$dir, $rel, $depth] = array_shift($queue);
        if ($rel !== '' && is_file($dir . '/pano.xml')) { $id = cmsCleanKey(basename($dir)); if ($id !== '') $out[$id] = ['id' => $id, 'path' => $rel, 'dir' => str_replace('\\', '/', $dir)]; continue; }
        if ($depth >= 4) continue;
        foreach (new DirectoryIterator($dir) as $c) {
            $n = strtolower($c->getFilename());
            if ($c->isDot() || !$c->isDir() || $n[0] === '.' || preg_match('/^assets(?:-\d+|-old(?:-\d+)?)?$/', $n) || in_array($n, ['cms', 'tiles', 'images', 'video', 'audio', '3rdparty', 'media', 'smart-kit'], true)) continue;
            $queue[] = [$c->getPathname(), ltrim($rel . '/' . $c->getFilename(), '/'), $depth + 1];
        }
    }
    ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $out;
}

function shWebUrl(string $absDir): string
{
    $base = strtolower(rtrim(cmsBaseDirectory(), '/'));
    $d = str_replace('\\', '/', $absDir);
    return str_starts_with(strtolower($d) . '/', $base . '/') ? '/' . implode('/', array_map('rawurlencode', explode('/', trim(substr($d, strlen($base)), '/')))) . '/' : '';
}

function shStatus(array $st, array $tours, ?array $updates = null): array
{
    $rows = [];
    foreach ($tours as $id => $t) {
        $packDir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $id;
        $content = is_file($packDir . '/content.json') ? json_decode((string) file_get_contents($packDir . '/content.json'), true) : null;
        $scenes = 0;
        if (is_file($packDir . '/scenes.js') && preg_match('~"order":\s*\[(.*?)\]~s', (string) file_get_contents($packDir . '/scenes.js'), $m)) $scenes = substr_count($m[1], '"') / 2;
        $html = is_file($t['dir'] . '/index.html') ? (string) file_get_contents($t['dir'] . '/index.html') : '';
        $applied = preg_match('~<script[^>]*src="([^"]*smart-kit/boot\.js[^"]*)"~i', $html, $am) ? $am[1] : '';
        $runtimeReady = (bool) preg_match('~<script[^>]+src=["\'][^"\']*main-loader\.js(?:\?[^"\']*)?["\']~i', $html)
            && (bool) preg_match('~<link[^>]+href=["\'][^"\']*custom\.css(?:\?[^"\']*)?["\']~i', $html);
        $count = static fn($k) => is_array($content[$k] ?? null) ? count($content[$k]) : 0;
        $pinning = hlCompareWithSmartPack(hlSnapshotFromFile($t['dir'] . '/pano.xml'), $packDir);
        $rows[] = [
            'id' => $id, 'path' => $t['path'], 'name' => (string) (($content['REGION']['place'] ?? '') ?: ($content['REGION']['name'] ?? shHumanize($id)))   /* nama tempat (place); name = nama wilayah untuk header HUD */, 'url' => shWebUrl($t['dir']),
            'pack' => ['exists' => $scenes > 0, 'scenes' => (int) $scenes, 'content' => is_array($content), 'hubLocal' => is_file($packDir . '/hub.json'),
                'type' => (string) ($content['REGION']['type'] ?? ''), 'counts' => ['layanan' => $count('SERVICES'), 'fakta' => $count('FACTS'), 'acara' => $count('EVENTS'), 'rute' => $count('ROUTES'), 'stempel' => $count('STAMPS'),
                    // Pengingat kurasi: layanan aktif (tidak ditolak) yang belum berlencana "Terverifikasi"
                    'belumVerif' => count(array_filter((array) ($content['SERVICES'] ?? []), static fn($s) => is_array($s) && empty($s['hidden']) && empty($s['verified'])))]],
            'pinning' => $pinning,
            'p2vr' => $updates !== null ? shgExportState($id, $t['dir'], $updates) : null,   // export Pano2VR vs Update Skin + Smart Kit terakhir (null = tidak diminta)
            'applied' => $applied !== '', 'appliedSrc' => $applied,
            'ready' => shReadiness(is_array($content) ? $content : null, (int) $scenes, is_file($packDir . '/pins.json') ? count((array) json_decode((string) file_get_contents($packDir . '/pins.json'), true)) : 0), 'runtimeReady' => $runtimeReady,
        ];
    }
    return $rows;
}

/** Kesiapan lokasi (0-100) + daftar periksa: mana yang sudah, mana yang masih perlu diisi tim konten. */
function shReadiness(?array $c, int $scenes, int $pins): array
{
    $c = $c ?: []; $type = (string) ($c['REGION']['type'] ?? '');
    $n = static fn(string $k): int => is_array($c[$k] ?? null) ? count($c[$k]) : 0;
    $facts = array_filter((array) ($c['FACTS'] ?? []), static fn($f) => !empty($f['src']));
    $needSafety = in_array($type, ['pantai', 'alam'], true);
    $chk = [
        ['w' => 15, 'ok' => !empty($c['REGION']['about']['text']) && !empty($c['REGION']['center']['lat']) && $type !== '' && $type !== 'umum', 'hint' => 'Isi deskripsi, jenis, dan koordinat lokasi'],
        ['w' => 10, 'ok' => $n('SCENE_NAMES') > 0 && empty($c['_review']), 'hint' => 'Tinjau nama scene otomatis (tab Nama scene)'],
        ['w' => 15, 'ok' => $pins >= 3, 'hint' => 'Tempatkan minimal 3 pin (tab Pin)'],
        ['w' => 20, 'ok' => count($facts) >= 5, 'hint' => 'Tambah minimal 5 fakta bersumber'],
        ['w' => 15, 'ok' => count(array_filter((array) ($c['SERVICES'] ?? []), static fn($s) => is_array($s) && empty($s['hidden']))) >= 10, 'hint' => 'Tambah minimal 10 layanan sekitar (yang ditolak PIC tidak dihitung)'],
        ['w' => 10, 'ok' => !$needSafety || $n('SAFETY') >= 1, 'hint' => 'Jenis ' . $type . ' wajib punya catatan keselamatan'],
        ['w' => 5, 'ok' => $n('STAMPS') >= 1, 'hint' => 'Minimal 1 stempel'],
        ['w' => 5, 'ok' => $n('OBJECTS') >= 1, 'hint' => 'Isi Objek Informasi'],
        ['w' => 5, 'ok' => is_array($c['CREATORS']['items'] ?? null) && count($c['CREATORS']['items']) >= 1, 'hint' => 'Kurasi video Kata Kreator'],
    ];
    $score = 0; foreach ($chk as $x) if ($x['ok']) $score += $x['w'];
    return ['score' => $score, 'todo' => array_values(array_map(static fn($x) => $x['hint'], array_filter($chk, static fn($x) => !$x['ok']))), 'scenes' => $scenes];
}

function shPinsFile(array $st, string $slug): string { return $st['path'] . '/packs/' . $st['wilayah'] . '/' . $slug . '/pins.json'; }

/** Kurasi Kata Kreator dari URL YouTube/TikTok lewat oEmbed publik (tanpa kunci API); thumbnail disimpan ke packs/.../img/creator/. */
function shCreatorFetch(array $st, string $slug, string $url): array
{
    $url = trim($url);
    if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) { $pf = 'youtube'; $ref = $m[1]; $oe = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode('https://www.youtube.com/watch?v=' . $ref); $id = 'yt-' . $ref; }
    elseif (preg_match('~^https?://(?:www\.|vm\.)?tiktok\.com/@([A-Za-z0-9._]+)/video/(\d{8,25})~i', $url, $m)) { $pf = 'tiktok'; $ref = $m[2]; $oe = 'https://www.tiktok.com/oembed?url=' . rawurlencode('https://www.tiktok.com/@' . $m[1] . '/video/' . $ref); $id = 'tt-' . $ref; }
    else throw new RuntimeException('Tautan harus video YouTube (watch/shorts/youtu.be) atau video TikTok (tiktok.com/@akun/video/ID). Instagram tidak punya oEmbed tanpa kunci; tambahkan manual.');
    $get = static function (string $u, int $max = 4000000): string {
        $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 15, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/124 Safari/537.36']);
        $b = curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
        if ($b === false || $code >= 400 || strlen($b) > $max) throw new RuntimeException('Gagal mengambil data video (HTTP ' . $code . '). Video mungkin privat atau dihapus.');
        return $b;
    };
    $j = json_decode($get($oe, 200000), true); if (!is_array($j)) throw new RuntimeException('Respons oEmbed tidak valid.');
    $item = ['id' => $id, 'platform' => $pf, 'kind' => 'video', 'ref' => $ref, 'url' => $url, 'title' => shStr($j['title'] ?? '', 160), 'creator' => $pf === 'tiktok' ? '@' . ltrim((string) ($j['author_unique_id'] ?? $m[1]), '@') : shStr($j['author_name'] ?? '', 80), 'tags' => []];
    $th = (string) ($j['thumbnail_url'] ?? '');
    if (preg_match('~^https://[a-z0-9.-]+/~i', $th) && !preg_match('~^https://[\d.]+/~', $th) && function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring($get($th));
        if ($img) {
            $w = imagesx($img); $h = imagesy($img); $tw = min(480, $w); $ths = (int) round($h * $tw / $w);
            $dst = imagecreatetruecolor($tw, $ths); imagecopyresampled($dst, $img, 0, 0, 0, 0, $tw, $ths, $w, $h);
            $dir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $slug . '/img/creator'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
            if (@imagewebp($dst, $dir . '/' . $id . '.webp', 80)) $item['thumb'] = 'img/creator/' . $id . '.webp';
        }
    }
    return $item;
}

/* ------------------------------ sinkron dari lokasi pilot ------------------------------ */
/** Kunci konten yang boleh disalin dari pilot ke lokasi lain (struktur/pengaturan, BUKAN isi khas lokasi seperti fakta atau layanan). */
const SH_SYNC_KEYS = [
    'REGION.features' => 'Fitur aktif/nonaktif', 'REGION.info' => 'Pengaturan tab Informasi', 'REGION.map' => 'Pengaturan peta & layer', 'REGION.live' => 'Pengaturan cuaca/live',
    'REGION.passport' => 'Pengaturan Paspor', 'REGION.skin' => 'Gaya menu', 'REGION.companion' => 'Maskot', 'MENU' => 'Menu & transportasi', 'FACT_CATS' => 'Kategori fakta', 'CATS' => 'Kategori layanan',
    'ETIQUETTE' => 'Etika kunjungan (umum)', 'QUIZ' => 'Kuis', 'SAFETY' => 'Keselamatan (umum)', 'WIZARD' => 'Trip Wizard',
];

function shSyncFile(array $st): string { return $st['path'] . '/packs/' . $st['wilayah'] . '/_sync.json'; }

function shSyncGet(array $st): array
{
    $f = shSyncFile($st); $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null; $d = is_array($d) ? $d : [];
    return ['pilot' => (string) ($d['pilot'] ?? ''), 'keys' => array_values(array_intersect(array_keys(SH_SYNC_KEYS), (array) ($d['keys'] ?? []))), 'available' => SH_SYNC_KEYS, 'last' => $d['last'] ?? null];
}

function shDigGet(array $a, string $path): mixed { $c = $a; foreach (explode('.', $path) as $k) { if (!is_array($c) || !array_key_exists($k, $c)) return null; $c = $c[$k]; } return $c; }
function shDigSet(array &$a, string $path, mixed $v): void { $c = &$a; foreach (explode('.', $path) as $k) { if (!isset($c[$k]) || !is_array($c[$k])) $c[$k] = $c[$k] ?? []; $c = &$c[$k]; } $c = $v; }

function shSyncRun(array $st, array $tours, string $pilot, array $keys, string $mode, array $targets, bool $refresh): array
{
    $keys = array_values(array_intersect(array_keys(SH_SYNC_KEYS), $keys));
    $base = $st['path'] . '/packs/' . $st['wilayah'] . '/';
    $src = is_file($base . $pilot . '/content.json') ? json_decode((string) file_get_contents($base . $pilot . '/content.json'), true) : null;
    if (!is_array($src)) throw new RuntimeException('Konten lokasi pilot tidak terbaca: ' . $pilot);
    $out = [];
    foreach ($targets as $id) {
        if ($id === $pilot) continue;
        try {
            $changed = [];
            $f = $base . $id . '/content.json';
            if ($keys && is_file($f)) {
                $cur = json_decode((string) file_get_contents($f), true); if (!is_array($cur)) throw new RuntimeException('content.json tidak terbaca');
                foreach ($keys as $k) {
                    $v = shDigGet($src, $k); if ($v === null) continue;
                    $has = shDigGet($cur, $k) !== null;
                    if ($has && $mode !== 'overwrite') continue;
                    if ($has && shDigGet($cur, $k) === $v) continue;
                    shDigSet($cur, $k, $v); $changed[] = $k;
                }
                if ($changed) shWriteJson($f, $cur);
            }
            $msg = $changed ? 'diubah: ' . implode(', ', $changed) : ($keys ? 'sudah sama' : 'tanpa penyalinan');
            if ($refresh && isset($tours[$id])) { $html = (string) @file_get_contents($tours[$id]['dir'] . '/index.html'); if (preg_match('~smart-kit/boot\.js~i', $html)) $msg .= '; ' . shApply($st, $tours[$id], true); }
            $out[] = ['id' => $id, 'ok' => true, 'message' => $msg];
        } catch (Throwable $e) { $out[] = ['id' => $id, 'ok' => false, 'message' => $e->getMessage()]; }
    }
    return $out;
}

function shHumanize(string $id): string { return mb_convert_case(trim((string) preg_replace('/[_-]+/', ' ', $id)), MB_CASE_TITLE, 'UTF-8'); }

/* ------------------------------ validasi Hub ------------------------------ */
function shStr(mixed $v, int $max = 200): string { $s = trim(strip_tags((string) $v)); return mb_substr($s, 0, $max); }
function shNum(mixed $v): ?float { return (is_numeric($v) && is_finite((float) $v)) ? round((float) $v, 2) : null; }
function shJsonValue(mixed $v, string $what, int $max = 4000): mixed
{
    if (is_string($v)) { $v = trim($v); if ($v === '') return []; $d = json_decode($v, true); if (!is_array($d)) throw new RuntimeException($what . ' harus JSON objek, mis. {"cat":"food"}'); $v = $d; }
    if (!is_array($v)) return [];
    if (strlen((string) json_encode($v)) > $max) throw new RuntimeException($what . ' terlalu besar.');
    return $v;
}

function shValidateHub(array $in, array $cat, array $icons): array
{
    $features = array_keys((array) ($cat['features'] ?? []));
    $types = (array) ($cat['actionTypes'] ?? []);
    $builtin = array_merge($features, ['peta', 'jali', 'sembunyikan-ui', 'tutup-semua']);
    $actions = [];
    $rawActions = (array) ($in['actions'] ?? []);
    if (count($rawActions) > 120) throw new RuntimeException('Maksimal 120 aksi.');
    foreach ($rawActions as $id => $a) {
        $id = (string) $id; $a = (array) $a;
        if (!preg_match(SH_ID_RE, $id)) throw new RuntimeException('ID aksi "' . $id . '" tidak valid (huruf kecil, angka, - atau _).');
        $type = (string) ($a['type'] ?? '');
        if (!isset($types[$type])) throw new RuntimeException('Aksi ' . $id . ': jenis "' . $type . '" tidak dikenal.');
        $o = ['type' => $type, 'label' => shStr($a['label'] ?? $id, 60)];
        $icon = (string) ($a['icon'] ?? '');
        if ($icon !== '') { if (!in_array($icon, $icons, true)) throw new RuntimeException('Aksi ' . $id . ': ikon "' . $icon . '" tidak ada.'); $o['icon'] = $icon; }
        if (!empty($a['hidden'])) $o['hidden'] = true;
        switch ($type) {
            case 'fitur':
                if (!in_array((string) ($a['feature'] ?? ''), $features, true)) throw new RuntimeException('Aksi ' . $id . ': pilih fitur.');
                $o['feature'] = (string) $a['feature']; $args = shJsonValue($a['args'] ?? [], 'Argumen aksi ' . $id, 1500); if ($args) $o['args'] = $args;
                break;
            case 'scene':
                $sc = (string) ($a['scene'] ?? ''); if (!preg_match('~^[A-Za-z0-9_.-]{1,80}$~', $sc)) throw new RuntimeException('Aksi ' . $id . ': id scene tidak valid.');
                $o['scene'] = $sc; $view = array_filter(['pan' => shNum($a['view']['pan'] ?? null), 'tilt' => shNum($a['view']['tilt'] ?? null), 'fov' => shNum($a['view']['fov'] ?? null)], static fn($x) => $x !== null);
                if ($view) $o['view'] = $view;
                break;
            case 'tautan':
                $url = trim((string) ($a['url'] ?? ''));
                if (!preg_match('~^(https?://[^\s"\'<>]+|/[^\s"\'<>]*)$~', $url)) throw new RuntimeException('Aksi ' . $id . ': URL harus diawali http(s):// atau /');
                $target = (string) ($a['target'] ?? 'popup'); if (!isset($types['tautan']['targets'][$target])) $target = 'popup';
                $o['url'] = $url; $o['target'] = $target;
                break;
            case 'video360':
                $v = (string) ($a['video'] ?? ''); if (!preg_match('~^[a-z0-9][a-z0-9_-]{0,63}$~i', $v)) throw new RuntimeException('Aksi ' . $id . ': id video 360 tidak valid.');
                $o['video'] = $v; break;
            case 'jali': if (($q = shStr($a['q'] ?? '', 200)) !== '') $o['q'] = $q; break;
            case 'bahasa': $l = (string) ($a['lang'] ?? ''); if (!preg_match('~^[a-z]{2,3}(-[A-Za-z]{2})?$~', $l)) throw new RuntimeException('Aksi ' . $id . ': kode bahasa tidak valid.'); $o['lang'] = $l; break;
            case 'ui': $op = (string) ($a['op'] ?? ''); if (!isset($types['ui']['ops'][$op])) throw new RuntimeException('Aksi ' . $id . ': pilih operasi tampilan.'); $o['op'] = $op; break;
            case 'event':
                $n = (string) ($a['name'] ?? ''); if (!preg_match('~^[a-z0-9][a-z0-9:_.-]{0,60}$~i', $n)) throw new RuntimeException('Aksi ' . $id . ': nama event tidak valid.');
                $o['name'] = $n; $d = shJsonValue($a['data'] ?? [], 'Data event ' . $id); if ($d) $o['data'] = $d; break;
            case 'peta': break;
        }
        $actions[$id] = $o;
    }
    $known = array_merge($builtin, array_keys($actions));
    $menus = [];
    foreach ((array) ($in['menus'] ?? []) as $name => $ids) {
        $name = (string) $name; if (!preg_match(SH_ID_RE, $name)) throw new RuntimeException('Nama menu "' . $name . '" tidak valid.');
        $list = [];
        foreach ((array) $ids as $aid) { $aid = (string) $aid; if (!in_array($aid, $known, true)) throw new RuntimeException('Menu ' . $name . ': aksi "' . $aid . '" tidak ada.'); if (!in_array($aid, $list, true)) $list[] = $aid; }
        if (count($list) > 12) throw new RuntimeException('Menu ' . $name . ': maksimal 12 item.');
        $menus[$name] = $list;
    }
    $sources = array_keys((array) ($cat['sources'] ?? []));
    $feeds = [];
    foreach ((array) ($in['feeds'] ?? []) as $id => $f) {
        $id = (string) $id; $f = (array) $f;
        if (!preg_match(SH_ID_RE, $id)) throw new RuntimeException('ID feed "' . $id . '" tidak valid.');
        $src = (string) ($f['source'] ?? ''); if (!in_array($src, $sources, true)) throw new RuntimeException('Feed ' . $id . ': sumber data tidak dikenal.');
        $o = ['source' => $src, 'label' => shStr($f['label'] ?? $id, 60)];
        $flt = [];
        foreach ((array) ($f['filter'] ?? []) as $k => $v) {
            if (!preg_match('~^[A-Za-z0-9_.]{1,40}$~', (string) $k)) throw new RuntimeException('Feed ' . $id . ': nama kolom saring "' . $k . '" tidak valid.');
            $vals = array_values(array_filter(array_map(static fn($x) => shStr($x, 80), is_array($v) ? $v : explode(',', (string) $v)), 'strlen'));
            if ($vals) $flt[(string) $k] = count($vals) === 1 ? $vals[0] : $vals;
        }
        if ($flt) $o['filter'] = $flt;
        if (($q = shStr($f['q'] ?? '', 80)) !== '') $o['q'] = $q;
        $sort = trim((string) ($f['sort'] ?? '')); if ($sort !== '') { if (!preg_match('~^(jarak|-?[A-Za-z0-9_.]{1,40})$~', $sort)) throw new RuntimeException('Feed ' . $id . ': urutan tidak valid.'); $o['sort'] = $sort; }
        $lim = (int) ($f['limit'] ?? 0); if ($lim < 0 || $lim > 500) throw new RuntimeException('Feed ' . $id . ': batas 0–500.'); if ($lim) $o['limit'] = $lim;
        $fields = array_values(array_filter(array_map(static fn($x) => trim((string) $x), is_array($f['fields'] ?? null) ? $f['fields'] : explode(',', (string) ($f['fields'] ?? ''))), static fn($x) => $x !== ''));
        foreach ($fields as $x) if (!preg_match('~^[A-Za-z0-9_.]{1,40}$~', $x)) throw new RuntimeException('Feed ' . $id . ': kolom "' . $x . '" tidak valid.');
        if ($fields) $o['fields'] = $fields;
        if (($f['scene'] ?? '') === 'aktif') $o['scene'] = 'aktif';
        $feeds[$id] = $o;
    }
    $origins = [];
    foreach ((array) ($in['api']['allowOrigins'] ?? []) as $o) {
        $o = rtrim(trim((string) $o), '/'); if ($o === '') continue;
        if ($o !== '*' && !preg_match('~^https?://[a-z0-9.-]+(:\d{1,5})?$~i', $o)) throw new RuntimeException('Origin "' . $o . '" tidak valid. Contoh: https://app.badungkab.go.id');
        $origins[] = strtolower($o);
    }
    $api = ['allowOrigins' => array_values(array_unique($origins)), 'bridge' => ($in['api']['bridge'] ?? true) !== false, 'rest' => ($in['api']['rest'] ?? true) !== false];
    $ui = [];
    $br = (array) ($in['ui']['brand'] ?? []);
    $brand = [];
    if (($logo = trim((string) ($br['logo'] ?? ''))) !== '') {
        if (!preg_match('#^(~/img/brand/[A-Za-z0-9._-]{1,80}(\?v=\d{1,12})?|https?://[^\s"\'<>]+)$#', $logo)) throw new RuntimeException('Alamat logo tidak valid.');
        $brand['logo'] = $logo;
    }
    if (($n = shStr($br['name'] ?? '', 90)) !== '') $brand['name'] = $n;
    if (($n = shStr($br['short'] ?? '', 40)) !== '') $brand['short'] = $n;
    if ($brand) $ui['brand'] = $brand;
    $feId = trim((string) ($in['ui']['frontend']['id'] ?? ''));
    if ($feId !== '') { if (!preg_match('~^[a-z0-9][a-z0-9_-]{1,40}$~', $feId)) throw new RuntimeException('ID paket front-end tidak valid.'); $ui['frontend'] = ['id' => $feId]; }
    $hud = (string) ($in['ui']['hud'] ?? ''); if (in_array($hud, ['orbit', 'bar', 'klasik', 'none'], true)) $ui['hud'] = $hud;
    $theme = (string) ($in['ui']['theme'] ?? ''); if (in_array($theme, ['dark', 'light'], true)) $ui['theme'] = $theme;
    return ['version' => 1, 'actions' => (object) $actions, 'menus' => (object) $menus, 'feeds' => (object) $feeds, 'api' => $api, 'ui' => (object) $ui];
}

/** Unggah logo wilayah (PNG/WebP/JPG, maks 1,5 MB, dibaca ulang sebagai gambar agar berkas palsu ditolak) → packs/<wilayah>/img/brand/logo.<ext>. */
function shSaveLogo(array $st, string $dataUrl): string
{
    $pos = strpos($dataUrl, ';base64,');   // tanpa regex: aman untuk data besar
    $mime = ($pos !== false && str_starts_with($dataUrl, 'data:image/')) ? substr($dataUrl, 11, $pos - 11) : '';
    if (!in_array($mime, ['png', 'jpeg', 'webp'], true)) throw new RuntimeException('Logo harus berformat PNG, JPG, atau WebP.');
    $bin = base64_decode(substr($dataUrl, $pos + 8), true);
    if ($bin === false || $bin === '') throw new RuntimeException('Berkas logo rusak.');
    if (strlen($bin) > 1536 * 1024) throw new RuntimeException('Logo terlalu besar (maks 1,5 MB). Perkecil dulu, mis. 512×512 px.');
    $info = @getimagesizefromstring($bin);
    $map = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) throw new RuntimeException('Berkas bukan gambar PNG/JPG/WebP yang valid.');
    if ($info[0] > 4000 || $info[1] > 4000) throw new RuntimeException('Dimensi logo terlalu besar (maks 4000 px).');
    $dir = $st['path'] . '/packs/' . $st['wilayah'] . '/img/brand';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder logo gagal dibuat.');
    foreach (glob($dir . '/logo.*') ?: [] as $old) @unlink($old);
    $name = 'logo.' . $map[$info[2]];
    if (file_put_contents($dir . '/' . $name, $bin, LOCK_EX) === false) throw new RuntimeException('Logo gagal disimpan (izin folder?).');
    return '~/img/brand/' . $name . '?v=' . time();
}

/** Unggah gambar latar Informasi per lokasi. */
function shSaveContentImage(array $st, string $location, string $dataUrl): array
{
    $pos = strpos($dataUrl, ';base64,');
    $mime = ($pos !== false && str_starts_with($dataUrl, 'data:image/')) ? substr($dataUrl, 11, $pos - 11) : '';
    if (!in_array($mime, ['png', 'jpeg', 'webp'], true)) throw new RuntimeException('Gambar harus berformat PNG, JPG, atau WebP.');
    $bin = base64_decode(substr($dataUrl, $pos + 8), true);
    if ($bin === false || $bin === '' || strlen($bin) > 5 * 1024 * 1024) throw new RuntimeException('Gambar rusak atau melebihi 5 MB.');
    $info = @getimagesizefromstring($bin); $map = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) throw new RuntimeException('Berkas bukan gambar PNG/JPG/WebP yang valid.');
    if ($info[0] > 10000 || $info[1] > 10000) throw new RuntimeException('Dimensi gambar terlalu besar (maks 10.000 px).');
    $dir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $location . '/img';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder gambar lokasi gagal dibuat.');
    foreach (glob($dir . '/info-background.*') ?: [] as $old) @unlink($old);
    $name = 'info-background.' . $map[$info[2]];
    if (file_put_contents($dir . '/' . $name, $bin, LOCK_EX) === false) throw new RuntimeException('Gambar latar info gagal disimpan.');
    return ['ref' => 'img/' . $name . '?v=' . time(), 'url' => $st['url'] . 'packs/' . $st['wilayah'] . '/' . $location . '/img/' . $name . '?v=' . time()];
}

/** Thumbnail tempat (kurasi Tourism Guide): dipotong rasio 16:10, diperkecil maks 800 px, disimpan WebP di packs/<wilayah>/<lokasi>/img/places/<id>.webp. */
function shSaveServiceThumb(array $st, string $location, string $svcId, string $dataUrl): array
{
    $svcId = (string) preg_replace('/[^A-Za-z0-9_.-]/', '', $svcId);
    if ($svcId === '' || strlen($svcId) > 60) throw new RuntimeException('ID tempat tidak valid. Simpan konten lebih dulu bila tempat baru.');
    $pos = strpos($dataUrl, ';base64,');
    $mime = ($pos !== false && str_starts_with($dataUrl, 'data:image/')) ? substr($dataUrl, 11, $pos - 11) : '';
    if (!in_array($mime, ['png', 'jpeg', 'webp'], true)) throw new RuntimeException('Gambar harus berformat PNG, JPG, atau WebP.');
    $bin = base64_decode(substr($dataUrl, $pos + 8), true);
    if ($bin === false || $bin === '' || strlen($bin) > 8 * 1024 * 1024) throw new RuntimeException('Gambar rusak atau melebihi 8 MB.');
    $info = @getimagesizefromstring($bin); $map = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) throw new RuntimeException('Berkas bukan gambar PNG/JPG/WebP yang valid.');
    if ($info[0] > 12000 || $info[1] > 12000 || $info[0] < 40 || $info[1] < 40) throw new RuntimeException('Dimensi gambar tidak wajar (40-12.000 px).');
    $dir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $location . '/img/places';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder gambar tempat gagal dibuat.');
    foreach (glob($dir . '/' . $svcId . '.*') ?: [] as $old) @unlink($old);
    $ext = $map[$info[2]]; $out = $bin;
    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $src = @imagecreatefromstring($bin);
        if ($src) {
            $w = imagesx($src); $h = imagesy($src); $tw = min(800, $w); $th = (int) round($tw * 10 / 16);
            $scale = max($tw / $w, $th / $h); $cw = (int) round($tw / $scale); $ch = (int) round($th / $scale);
            $dst = imagecreatetruecolor($tw, $th);
            imagecopyresampled($dst, $src, 0, 0, (int) max(0, ($w - $cw) / 2), (int) max(0, ($h - $ch) / 2), $tw, $th, $cw, $ch);
            ob_start(); $ok = imagewebp($dst, null, 82); $webp = (string) ob_get_clean();
            if ($ok && $webp !== '') { $out = $webp; $ext = 'webp'; }
        }
    }
    $name = $svcId . '.' . $ext; $v = time();
    if (file_put_contents($dir . '/' . $name, $out, LOCK_EX) === false) throw new RuntimeException('Thumbnail gagal disimpan (izin folder?).');
    return ['ref' => 'img/places/' . $name . '?v=' . $v, 'url' => $st['url'] . 'packs/' . $st['wilayah'] . '/' . $location . '/img/places/' . $name . '?v=' . $v];
}

function shWriteHub(array $st, array $hub): void
{
    $file = shHubFile($st);
    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder paket wilayah gagal dibuat: ' . $dir);
    if (is_file($file)) {
        $hist = $dir . '/.history'; if (!is_dir($hist)) @mkdir($hist, 0775, true);
        @copy($file, $hist . '/_hub-' . date('Ymd-His') . '.json');
        $old = glob($hist . '/_hub-*.json') ?: []; sort($old); foreach (array_slice($old, 0, max(0, count($old) - 25)) as $o) @unlink($o);
    }
    $hub['_catatan'] = 'Ditulis CMS › Smart Hub. Ubah lewat CMS agar tervalidasi.';
    $hub['updated'] = date(DATE_ATOM);
    if (file_put_contents($file, json_encode($hub, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX) === false) throw new RuntimeException('_hub.json gagal disimpan (izin folder?).');
}

/* ------------------------------ bangun paket & terapkan ------------------------------ */
function shBuildPack(array $st, array $tour): string
{
    $script = $st['path'] . '/tools/build-pack.py';
    if (!is_file($script)) throw new RuntimeException('tools/build-pack.py tidak ditemukan.');
    // -I menonaktifkan user site-packages. Pada Python Microsoft Store, Pillow
    // terpasang di user site sehingga `from PIL import Image` selalu gagal.
    // -E tetap mengabaikan variabel lingkungan Python tanpa menyembunyikan
    // dependensi yang dipasang untuk pengguna Windows yang menjalankan PHP.
    $cmd = [$st['python'], '-E', $script, '--tour', $tour['dir'], '--pack', $st['wilayah'] . '/' . $tour['id'], '--init'];
    $pj = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $tour['id'] . '/pins.json';
    if (is_file($pj)) { $cmd[] = '--pins'; $cmd[] = $pj; }   // pin hasil editor CMS dibangun ulang bersama scene
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['PYTHONIOENCODING' => 'utf-8'] + getenv());
    if (!is_resource($proc)) throw new RuntimeException('Python tidak dapat dijalankan (' . $st['python'] . '). Atur jalur Python di Pengaturan.');
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0) throw new RuntimeException('build-pack gagal (' . $code . '): ' . trim($err ?: $out));
    $packDir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $tour['id'];
    hlWriteSmartPackPinning($packDir, hlSnapshotFromFile($tour['dir'] . '/pano.xml'), '');
    return trim($out);
}

/** URL relatif dari folder tour menuju berkas runtime project (aman untuk tour bersarang). */
function shRelativeFileUrl(string $fromDirectory, string $targetFile): string
{
    $from = explode('/', trim(str_replace('\\', '/', $fromDirectory), '/'));
    $target = explode('/', trim(str_replace('\\', '/', $targetFile), '/'));
    while ($from && $target && strcasecmp($from[0], $target[0]) === 0) { array_shift($from); array_shift($target); }
    return str_repeat('../', count($from)) . implode('/', array_map('rawurlencode', $target));
}

/**
 * Pasang runtime bersama Jakarta tanpa menyentuh skin.js.
 * main-loader.js juga melakukan preload video teaser desktop/mobile. index.html
 * selalu dicadangkan sebelum perubahan agar dapat dipulihkan secara manual.
 */
function shInstallSharedRuntime(array $project, array $tour): string
{
    $runtime = projectRuntimeDirectory($project);
    $loader = $runtime . '/main-loader.js';
    $css = $runtime . '/custom.css';
    if (!is_file($loader) || !is_file($css)) throw new RuntimeException('Runtime project tidak lengkap: main-loader.js atau custom.css tidak ditemukan di ' . $runtime);
    $index = $tour['dir'] . '/index.html';
    if (!is_file($index)) throw new RuntimeException('index.html tidak ada.');
    $html = (string) file_get_contents($index);
    $loaderUrl = shRelativeFileUrl($tour['dir'], $loader);
    $cssUrl = shRelativeFileUrl($tour['dir'], $css);
    $hasLoader = str_contains($html, $loaderUrl) || (bool) preg_match('~<script[^>]+src=["\'][^"\']*main-loader\.js(?:\?[^"\']*)?["\']~i', $html);
    $hasCss = str_contains($html, $cssUrl) || (bool) preg_match('~<link[^>]+href=["\'][^"\']*custom\.css(?:\?[^"\']*)?["\']~i', $html);
    if ($hasLoader && $hasCss) return 'runtime bersama + teaser sudah terpasang';
    $tags = [];
    if (!$hasCss) $tags[] = '<link rel="stylesheet" href="' . htmlspecialchars($cssUrl, ENT_QUOTES) . '" data-smart-runtime>';
    if (!$hasLoader) $tags[] = '<script src="' . htmlspecialchars($loaderUrl, ENT_QUOTES) . '?v=' . date('YmdHis') . '" data-smart-runtime></script>';
    $insertion = "\n\t\t" . implode("\n\t\t", $tags);
    $updated = preg_replace('~(<script[^>]+src=["\']skin\.js(?:\?[^"\']*)?["\'][^>]*>\s*</script>)~i', '$1' . $insertion, $html, 1, $count);
    if ($updated === null || $count !== 1) {
        $pos = stripos($html, '</head>');
        if ($pos === false) throw new RuntimeException('Tag skin.js dan </head> tidak ditemukan; runtime tidak dipasang.');
        $updated = substr($html, 0, $pos) . $insertion . "\n\t" . substr($html, $pos);
    }
    shBackup($tour['dir'], 'index.html');
    if (file_put_contents($index, $updated, LOCK_EX) === false) throw new RuntimeException('Runtime bersama gagal ditulis ke index.html.');
    return 'runtime bersama + teaser dipasang (backup index.html dibuat)';
}

function shTag(array $st, string $slug): string
{
    return '<script type="module" src="' . htmlspecialchars($st['url'] . 'boot.js?pack=' . $st['wilayah'] . '/' . $slug . '&v=' . date('YmdHis'), ENT_QUOTES) . '" data-smart-kit></script>';
}

function shBackup(string $dir, string $file): void
{
    require_once __DIR__ . '/includes/backup-store.php';
    $b = cmsBackupEnsure($dir, 'skin');   // cadangan di folder pusat CMS, bukan di folder tur
    if (!is_dir($b) && !mkdir($b, 0775, true) && !is_dir($b)) throw new RuntimeException('Folder cadangan gagal dibuat di ' . $dir);
    if (!copy($dir . '/' . $file, $b . '/' . date('Ymd-His') . '-' . $file)) throw new RuntimeException('Cadangan ' . $file . ' gagal.');
}

function shApply(array $st, array $tour, bool $on, bool $willPublish = false): string
{
    $index = $tour['dir'] . '/index.html';
    if (!is_file($index)) throw new RuntimeException('index.html tidak ada.');
    $html = (string) file_get_contents($index);
    $re = '~[ \t]*<script\b[^>]*smart-kit/boot\.js[^>]*>\s*</script>\s*\n?~i';
    $clean = (string) preg_replace($re, '', $html);
    // Tag yang sudah terpasang menentukan ke mana tur memuat Smart Kit (mis. ../smart-kit/ = salinan deploy di folder proyek).
    // Menerapkan ulang tidak boleh memindahkannya ke alamat bawaan CMS (/smart-kit/); untuk mengganti alamat, Lepas dulu lalu Terapkan.
    if (preg_match('~<script\b[^>]*\bsrc=["\']([^"\']*smart-kit/)boot\.js~i', $html, $existingTag)) $st['url'] = $existingTag[1];
    // Folder proyek punya salinan Smart Kit (mis. badung/smart-kit hasil deploy-region): tag selalu relatif ../smart-kit/ agar folder proyek
    // tetap jalan saat di-zip/dipindah, juga untuk index.html baru dari export Pano2VR dan tag lama berjalur absolut /smart-kit/.
    // Alamat lain yang sengaja dipasang (mis. https://...) tetap dihormati. Permintaan user 9 Des 2026.
    $projectKit = dirname(str_replace('\\', '/', $tour['dir'])) . '/smart-kit';
    if (is_file($projectKit . '/boot.js') && (empty($existingTag) || $existingTag[1] === '/smart-kit/')) $st['url'] = shRelativeFileUrl($tour['dir'], $projectKit) . '/';
    if ($on) {
        if (!is_file($st['path'] . '/packs/' . $st['wilayah'] . '/' . $tour['id'] . '/scenes.js')) throw new RuntimeException('Paket belum dibangun; jalankan "Bangun paket" dulu.');
        $pos = strripos($clean, '</body>');
        $new = $pos === false ? $clean . "\n" . shTag($st, $tour['id']) . "\n" : substr($clean, 0, $pos) . "\t\t" . shTag($st, $tour['id']) . "\n\t" . substr($clean, $pos);
    } else {
        if ($clean === $html) return 'tidak ada tag Smart Kit';
        $new = $clean;
    }
    shBackup($tour['dir'], 'index.html');
    if (file_put_contents($index, $new, LOCK_EX) === false) throw new RuntimeException('index.html gagal ditulis.');
    if (!$on) return 'Smart Kit dilepas (kembali ke skin bawaan)';
    // tag relatif memuat salinan Smart Kit di folder proyek: lokasi baru belum punya paket di sana bila pemanggil tidak lanjut menyalin
    if (!$willPublish && str_starts_with($st['url'], '../') && !is_file($projectKit . '/packs/' . $st['wilayah'] . '/' . $tour['id'] . '/scenes.js'))
        return 'Smart Kit diterapkan (' . $st['url'] . '); paket lokasi ini belum ada di ' . basename(dirname($projectKit)) . '/smart-kit, jalankan deploy-' . $st['wilayah'] . '.bat agar tur memuatnya';
    return 'Smart Kit diterapkan';
}

/* ------------------------------ pratinjau data ------------------------------ */
function shPreviewFeed(array $st, string $slug, array $spec): array
{
    require_once $st['path'] . '/api/lib.php';
    $P = sk_load_pack($st['path'], $st['wilayah'] . '/' . $slug, $st['url']);
    $rows = sk_feed($P, $spec, ['limit' => min(20, (int) ($spec['limit'] ?? 20) ?: 20)]);
    return ['items' => $rows, 'count' => count($rows)];
}

function shScenes(array $st, string $slug): array
{
    $f = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $slug . '/scenes.js';
    if (!is_file($f) || !preg_match('~window\.SMART_SCENES\s*=\s*(\{.*\})\s*;?\s*$~s', (string) file_get_contents($f), $m)) return [];
    $d = json_decode($m[1], true); $out = [];
    foreach ((array) ($d['order'] ?? []) as $id) $out[] = ['id' => $id, 'name' => (string) ($d['byId'][$id]['name'] ?? $id), 'start' => $d['byId'][$id]['start'] ?? null];
    return $out;
}

/** Hotspot bawaan Pano2VR untuk panduan penempatan pin; hanya dibaca, tidak mengubah export tur. */
function shTourHotspots(string $tourDir): array
{
    $file = rtrim($tourDir, '/\\') . '/pano.xml';
    if (!is_file($file)) return [];
    $xml = (string) file_get_contents($file); $out = [];
    if (!preg_match_all('~<panorama\b((?:[^>\"]|\"[^\"]*\")*)>(.*?)</panorama>~s', $xml, $nodes, PREG_SET_ORDER)) return [];
    foreach ($nodes as $node) {
        if (!preg_match('~\bid="([^"]+)"~', $node[1], $id)) continue;
        $rows = [];
        if (preg_match_all('~<hotspot\b((?:[^>\"]|\"[^\"]*\")*)/>~s', $node[2], $spots, PREG_SET_ORDER)) foreach ($spots as $spot) {
            preg_match_all('~([\w:]+)="([^"]*)"~', $spot[1], $pairs, PREG_SET_ORDER);
            $a = []; foreach ($pairs as $pair) $a[$pair[1]] = html_entity_decode($pair[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!is_numeric($a['pan'] ?? null) || !is_numeric($a['tilt'] ?? null)) continue;
            $rows[] = ['id' => (string) ($a['id'] ?? ''), 'pan' => (float) $a['pan'], 'tilt' => (float) $a['tilt'], 'title' => (string) ($a['title'] ?? 'Hotspot tur'), 'skin' => (string) ($a['skinid'] ?? '')];
        }
        $out[$id[1]] = $rows;
    }
    return $out;
}

function shVideos(array $project): array
{
    $root = projectAssetsDirectory($project) . '/360/videos';
    $out = [];
    if (is_dir($root)) foreach (new DirectoryIterator($root) as $e) if (!$e->isDot() && $e->isDir() && is_file($e->getPathname() . '/master.m3u8')) $out[] = $e->getFilename();
    sort($out, SORT_NATURAL);
    return $out;
}

function shState(array $project): array
{
    $st = shSettings($project);
    $kitOk = is_file($st['path'] . '/boot.js') && is_file($st['path'] . '/hub-catalog.json');
    $tours = shTours((string) $project['path']);
    return [
        'project' => ['id' => $project['id'], 'name' => $project['name'] ?? $project['id'], 'path' => $project['path']],
        'settings' => $st, 'kitOk' => $kitOk, 'isAdmin' => cmsIsAdmin(),
        'catalog' => $kitOk ? shCatalog($st) : null, 'icons' => $kitOk ? shIcons($st) : [],
        'hub' => $kitOk ? shReadHub($st) : null, 'hubFile' => shHubFile($st), 'hubExists' => is_file(shHubFile($st)),
        'locations' => $kitOk ? shStatus($st, $tours, shgUpdatesRead($project)) : [], 'qcSheet' => qcSheetPublic($project, $tours), 'inspector' => ivBadges((string) $project['id'], array_keys($tours)), 'videos' => shVideos($project),
        'cmsOrigin' => ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
    ];
}

/* ------------------------------ konten lokasi & data wilayah (GUI "Isi Konten") ------------------------------ */
const SH_CONTENT_KEYS = ['OBJECTS', 'SCENE_NAMES', 'CREATORS', 'REGION', 'ZONES', 'CATS', 'SERVICES', 'GUIDE', 'FACT_CATS', 'FACTS', 'ETIQUETTE', 'QUIZ', 'SAFETY', 'ROUTES', 'STAMPS', 'REWARDS', 'COLLECTIONS', 'THEMED', 'EVENTS', 'DULU', 'SEATS', 'WIZARD', 'DESTINATIONS', 'MENU', 'REELS', 'LANDMARK', 'ZONEOF'];
const SH_REGION_KEEP = ['brandLogo', 'menuArt', 'skin', 'brand', 'destImg', 'walk', 'aiGuide', 'features', 'jelajah', 'nightPairs'];   // dikelola alat lain; tidak diterima dari GUI

/** Normalisasi preferensi Tourism Guide per lokasi. Array kosong = konfigurasi default (semua aktif). */
function shNormalizeGuide(array &$content): void
{
    $guide = $content['GUIDE'] ?? null;
    $input = is_array($guide) && is_array($guide['hiddenCategories'] ?? null) ? $guide['hiddenCategories'] : [];
    $hidden = [];
    foreach ($input as $id) {
        if (!is_string($id) && !is_int($id)) continue;
        $id = trim((string) $id);
        if (preg_match(SH_ID_RE, $id)) $hidden[$id] = true;
    }
    $hidden = array_map('strval', array_slice(array_keys($hidden), 0, 100));
    $out = [];
    if ($hidden) $out['hiddenCategories'] = $hidden;
    if (is_array($guide) && ($guide['onlyApproved'] ?? false) === true) $out['onlyApproved'] = true;   // kurasi PIC: tampilkan hanya tempat yang disetujui
    if ($out) $content['GUIDE'] = $out;
    else unset($content['GUIDE']);
}

function shJakartaDatabaseFile(array $project): string
{
    return projectRuntimeDirectory($project) . '/global-database.js';
}

function shJakartaRuntimeRecord(array $project, string $location): ?array
{
    $file = shJakartaDatabaseFile($project);
    if (!is_file($file)) return null;
    $database = cmsReadJsObject($file, 'GLOBAL_DATABASE');
    $record = $database[$location] ?? null;
    if (!is_array($record)) return null;
    return [
        'id_lokasi' => (string) ($record['id_lokasi'] ?? $location),
        'drone' => (string) ($record['drone'] ?? ''),
        'has_drone' => ($record['has_drone'] ?? false) === true,
        'drone_pan' => (float) ($record['drone_pan'] ?? 0),
        'drone_tilt' => (float) ($record['drone_tilt'] ?? 0),
        'drone_fov' => (float) ($record['drone_fov'] ?? 70),
    ];
}

function shSyncJakartaRuntime(array $project, string $location, array $runtime): void
{
    $file = shJakartaDatabaseFile($project);
    if (!is_file($file)) return;
    $database = cmsReadJsObject($file, 'GLOBAL_DATABASE');
    if (!isset($database[$location]) || !is_array($database[$location])) return;
    $database[$location]['id_lokasi'] = (string) ($runtime['id_lokasi'] ?? $location);
    $database[$location]['drone'] = trim((string) ($runtime['drone'] ?? ''));
    $database[$location]['has_drone'] = ($runtime['has_drone'] ?? false) === true;
    $database[$location]['drone_pan'] = round((float) ($runtime['drone_pan'] ?? 0), 2);
    $database[$location]['drone_tilt'] = round((float) ($runtime['drone_tilt'] ?? 0), 2);
    $database[$location]['drone_fov'] = max(1, min(179, round((float) ($runtime['drone_fov'] ?? 70), 2)));
    require_once __DIR__ . '/includes/backup-store.php';
    $backup = cmsBackupEnsure(dirname($file), 'history');   // riwayat database global di folder pusat CMS
    @copy($file, $backup . '/global-database-' . date('Ymd-His') . '.js');
    cmsReplaceJsObject($file, 'GLOBAL_DATABASE', $database);
}

/* ------------------------------ pin tertaut Object Info & salinan Smart Kit di folder proyek ------------------------------ */

/**
 * Folder smart-kit hasil deploy di dalam folder proyek (mis. badung/smart-kit). Halaman tur memuatnya lewat ../smart-kit/boot.js,
 * sedangkan CMS menulis ke folder sumber (smart-kit di samping CMS). null bila salinan itu tidak ada atau sama dengan sumber.
 */
function shDeployedKitDir(array $project, array $st): ?string
{
    $dir = rtrim(str_replace('\\', '/', (string) ($project['path'] ?? '')), '/') . '/smart-kit';
    if (!is_file($dir . '/boot.js')) return null;
    $deployed = realpath($dir); $source = realpath($st['path']);
    if ($deployed === false || ($source !== false && strcasecmp($deployed, $source) === 0)) return null;
    return str_replace('\\', '/', $deployed);
}

/**
 * Salin berkas paket lokasi yang baru ditulis CMS (mis. pins.js) ke salinan deploy supaya tur sungguhan ikut berubah.
 * - Bila folder paket sudah ada di salinan deploy: hanya berkas yang disebut di $names yang disalin (content.json suntingan tim tidak ditimpa;
 *   hanya disalin bila belum ada di tujuan dan $createIfMissing = true).
 * - Bila folder paket BELUM ada di salinan deploy dan $createIfMissing = true (dipakai "Update Skin + Smart Kit" / "Aktifkan Smart Kit" / "Terapkan"):
 *   paket lengkap disalin dari sumber (scenes, pins, content.json, i18n, gambar, serta _hub.json/_region.json bila hilang) agar VT langsung jalan sekali klik.
 * Mengembalikan jumlah berkas yang benar-benar berubah.
 */
function shPublishPackFiles(array $project, array $st, string $slug, array $names, bool $createIfMissing = false): int
{
    $dest = shDeployedKitDir($project, $st);
    if ($dest === null) return 0;
    $fromWil = $st['path'] . '/packs/' . $st['wilayah'];
    $toWil = $dest . '/packs/' . $st['wilayah'];
    $from = $fromWil . '/' . $slug;
    $to = $toWil . '/' . $slug;
    if (!is_dir($from)) return 0;
    $isNew = !is_dir($to);
    if ($isNew && !$createIfMissing) return 0;   // operasi parsial (mis. simpan pin) tidak membuat paket setengah jadi

    $collectTree = static function (string $baseDir, string $prefix = ''): array {
        if (!is_dir($baseDir)) return [];
        $out = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $entry) {
            if (!$entry->isFile()) continue;
            $rel = str_replace('\\', '/', substr($entry->getPathname(), strlen($baseDir) + 1));
            $parts = explode('/', $rel);
            $skip = false;
            foreach ($parts as $idx => $part) {
                if ($idx < count($parts) - 1 && in_array(strtolower($part), ['.history', '.git', '.skin-backups', '__pycache__'], true)) { $skip = true; break; }
            }
            if ($skip || preg_match('/\.(bak|tmp|log)$/i', $rel)) continue;
            $out[] = ($prefix !== '' ? $prefix . '/' : '') . $rel;
        }
        return $out;
    };

    $copied = 0;
    $copyOne = static function (string $src, string $dst, string $label) use (&$copied): void {
        if (!is_file($src)) return;
        if (is_file($dst) && hash_file('sha1', $src) === hash_file('sha1', $dst)) return;
        if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0775, true) && !is_dir(dirname($dst))) throw new RuntimeException('Folder ' . dirname($label) . ' gagal dibuat di salinan tur.');
        if (!@copy($src, $dst)) throw new RuntimeException('Gagal menyalin ' . $label . ' ke salinan tur (izin folder?).');
        $copied++;
    };

    if ($createIfMissing) {
        // pastikan berkas tingkat wilayah (_hub.json, _region.json, img/) ada di salinan deploy tanpa menimpa yang sudah ada
        foreach (['_hub.json', '_region.json'] as $rf) {
            if (is_file($fromWil . '/' . $rf) && !is_file($toWil . '/' . $rf)) $copyOne($fromWil . '/' . $rf, $toWil . '/' . $rf, $rf);
        }
        foreach ($collectTree($fromWil . '/img', 'img') as $rf) {
            if (!is_file($toWil . '/' . $rf)) $copyOne($fromWil . '/' . $rf, $toWil . '/' . $rf, $rf);
        }
    }

    $files = [];
    if ($isNew) {
        $files = $collectTree($from);
    } else {
        foreach ($names as $name) {
            $name = trim(str_replace('\\', '/', (string) $name), '/');
            if ($name === '' || !preg_match('~^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$~', $name) || str_contains($name, '..')) continue;
            $src = $from . '/' . $name;
            if (is_dir($src)) foreach ($collectTree($src, $name) as $rel) $files[] = $rel;
            elseif (is_file($src)) $files[] = $name;
        }
        if ($createIfMissing && is_file($from . '/content.json') && !is_file($to . '/content.json')) $files[] = 'content.json';
    }
    foreach (array_values(array_unique($files)) as $name) $copyOne($from . '/' . $name, $to . '/' . $name, $name);
    return $copied;
}

/** Titik (u,v) pada thumbnail 720x450 -> (pan,tilt) panorama. Padanan uv_to_pt() di tools/build-pack.py (satuan: lebar sisi kubus = 1). */
function shUvToPt(float $pan0, float $u, float $v): array
{
    $wrap = static fn(float $x, float $m): float => fmod(fmod($x, $m) + $m, $m);
    $cx = $wrap(-$pan0, 360) / 90.0 + 0.5;
    $xs = $wrap($cx + ($u / 720.0 - 0.5) * 1.45, 4.0);
    $face = (int) floor($xs); $local = $xs - $face - 0.5;
    $pan = -(90 * $face + rad2deg(atan2($local, 0.5)));
    $tilt = -rad2deg(atan2(($v / 450.0 - 0.5) * 0.90625, hypot(0.5, $local)));
    return [round($wrap($pan + 180, 360) - 180, 2), round($tilt, 2)];
}

/** Kebalikan shUvToPt: (pan,tilt) panorama -> (u,v) pada thumbnail 720x450, dijepit ke batas gambar. */
function shPtToUv(float $pan0, float $pan, float $tilt): array
{
    $wrap = static fn(float $x, float $m): float => fmod(fmod($x, $m) + $m, $m);
    $cx = $wrap(-$pan0, 360) / 90.0 + 0.5;
    $a = $wrap(-$pan, 360); $step = round($a / 90.0);
    $face = ((int) $step) % 4; $theta = $a - 90 * $step;
    $local = 0.5 * tan(deg2rad($theta));
    $dx = $wrap($face + 0.5 + $local - $cx, 4.0); if ($dx >= 2) $dx -= 4;
    $u = ($dx / 1.45 + 0.5) * 720.0;
    $v = (0.5 - tan(deg2rad($tilt)) * hypot(0.5, $local) / 0.90625) * 450.0;
    return [round(max(0.0, min(720.0, $u)), 1), round(max(0.0, min(450.0, $v)), 1)];
}

/** WebElement di pano.xml: 'idpanorama|idelemen' (huruf kecil; juga lewat customnodeid) => ['pano','target','pan','tilt']. */
function shTourWebElements(string $tourDir): array
{
    $file = rtrim($tourDir, '/\\') . '/pano.xml'; $out = [];
    $dom = new DOMDocument();
    if (!is_file($file) || !@$dom->load($file)) return [];
    $xp = new DOMXPath($dom);
    foreach ($xp->query('/tour/panorama') ?: [] as $pano) {
        if (!$pano instanceof DOMElement) continue;
        $pid = $pano->getAttribute('id'); $ud = $xp->query('./userdata', $pano)?->item(0);
        $custom = $ud instanceof DOMElement ? trim($ud->getAttribute('customnodeid')) : '';
        foreach ($xp->query('./media/webelement', $pano) ?: [] as $we) {
            if (!$we instanceof DOMElement) continue;
            $row = ['pano' => $pid, 'target' => $we->getAttribute('id'), 'pan' => (float) $we->getAttribute('pan'), 'tilt' => (float) $we->getAttribute('tilt')];
            foreach (array_filter([$pid, $custom]) as $key) $out[strtolower($key . '|' . $row['target'])] = $row;
        }
    }
    return $out;
}

/**
 * Pin Smart Kit yang tertaut ke Object Informasi (record oi-database dengan konten.meta.pin). Di tur, pin tertaut disembunyikan
 * (pinlayer.js) dan yang tampil adalah WebElement Object Info di pano.xml, jadi posisi sebenarnya pin itu = posisi WebElement.
 * Mengembalikan: idPin => ['pano' => idPanorama, 'target' => 'Element0N', 'pan' => ..., 'tilt' => ...].
 */
function shPinLinks(array $project, string $slug, array $tour): array
{
    $oiFile = projectRuntimeDirectory($project) . '/oi-database.js';
    if (!is_file($oiFile)) return [];
    $records = (array) (cmsReadJsObject($oiFile, 'TourDatabase')[$slug] ?? []);
    $webElements = shTourWebElements((string) ($tour['dir'] ?? ''));
    $links = [];
    foreach ($records as $record) {
        if (!is_array($record)) continue;
        $pin = (string) ($record['konten']['meta']['pin'] ?? '');
        if ($pin === '') continue;
        $node = trim((string) ($record['nodeID'] ?? ''), "{} \t"); $target = trim((string) ($record['targetID'] ?? ''));
        $element = $webElements[strtolower($node . '|' . $target)] ?? null;
        if ($element !== null) $links[$pin] = $element;
    }
    return $links;
}

/** Pindahkan WebElement di pano.xml: $moves = [['pano' => id panorama, 'target' => 'Element0N', 'pan' => ..., 'tilt' => ...], ...]. Mengembalikan jumlah yang dipindah. */
function shMoveWebElements(array $tour, array $moves): int
{
    $tourDir = rtrim((string) ($tour['dir'] ?? ''), '/\\'); $file = $tourDir . '/pano.xml';
    $dom = new DOMDocument('1.0', 'UTF-8'); $dom->preserveWhiteSpace = true;
    if (!is_file($file) || !@$dom->load($file)) throw new RuntimeException('pano.xml tidak dapat dibaca.');
    $xp = new DOMXPath($dom); $moved = 0;
    foreach ($moves as $move) {
        foreach ($xp->query('/tour/panorama') ?: [] as $pano) {
            if (!$pano instanceof DOMElement || $pano->getAttribute('id') !== (string) $move['pano']) continue;
            foreach ($xp->query('./media/webelement', $pano) ?: [] as $we) {
                if (!$we instanceof DOMElement || $we->getAttribute('id') !== (string) $move['target']) continue;
                $we->setAttribute('pan', number_format((float) $move['pan'], 3, '.', '')); $we->setAttribute('tilt', number_format((float) $move['tilt'], 3, '.', ''));
                $moved++; break 2;
            }
        }
    }
    if ($moved === 0) return 0;
    require_once __DIR__ . '/includes/backup-store.php';
    $backup = cmsBackupEnsure($tourDir, 'media');
    if (!is_dir($backup) && !mkdir($backup, 0775, true) && !is_dir($backup)) throw new RuntimeException('Folder backup pano.xml gagal dibuat.');
    if (!copy($file, $backup . '/pano-before-smart-pin-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Backup pano.xml gagal dibuat.');
    if ($dom->save($file) === false) throw new RuntimeException('Gagal menyimpan pano.xml.');
    return $moved;
}

/**
 * Satu klik untuk satu lokasi: ① terapkan template skin project (skin.js + merapikan index.html + setup), ② jaga konten CMS yang hilang
 * karena export ulang Pano2VR (video intro, VO, pin Objek Info, URL Lokasi; includes/smart-hub-guard.php), ③ bangun paket Smart Kit dan
 * terapkan, ④ salin berkas hasil bangun (scenes, pin, thumbnail) ke salinan smart-kit di folder proyek bila ada.
 * Tiap langkah berdiri sendiri: gagal di satu langkah tidak membatalkan yang lain, dan semuanya dilaporkan.
 * content.json (konten sunting tim) tidak pernah disalin ke salinan tur.
 */
/** Langkah ① "Update Skin + Smart Kit" untuk satu lokasi: terapkan template skin project. */
function shUpdateSkinStep(array $project, string $id, array $tour): array
{
    require_once __DIR__ . '/skin-templates.php';
    try {
        $templateId = projectSkinTemplateId($project, skinTemplateList());
        if ($templateId === '') return ['ok' => true, 'state' => 'skip', 'message' => '① Skin: dilewati. Template skin belum dipilih untuk project ini (pilih di tab Template Skin).'];
        $template = skinTemplateGet($templateId);
        $applied = applySkinTemplate($template, (string) $project['path'], (string) $tour['dir'], $id);
        $setup = skinTemplateSetup($templateId); $setupMessages = $setup !== null ? skinRunSetup($setup, (string) $tour['dir']) : [];
        return ['ok' => true, 'state' => 'ok', 'message' => '① Skin ' . $template['name'] . ': skin.js diterapkan' . ($applied['index'] ? ', index.html dirapikan' : '') . ($setupMessages ? ' · ' . implode('; ', $setupMessages) : '') . '.'];
    } catch (Throwable $e) { return ['ok' => false, 'state' => 'fail', 'message' => '① Skin GAGAL: ' . $e->getMessage()]; }
}

/** Langkah ② : jaga konten (sebelum paket dibangun, supaya paket membaca pano.xml yang sudah lengkap). Hanya menambah yang hilang. */
function shUpdateGuardStep(array $project, array $st, string $id, array $tour): array
{
    try { return shgProtect($project, $st, $id, $tour); }
    catch (Throwable $e) { return ['ok' => false, 'state' => 'fail', 'message' => '② Jaga konten GAGAL: ' . $e->getMessage()]; }
}

/** Langkah ③ : bangun paket Smart Kit + terapkan HUD (sama dengan "Aktifkan Smart Kit"). Langkah terlama (Python membuat thumbnail). */
function shUpdateKitStep(array $st, string $id, array $tour): array
{
    try {
        shBuildPack($st, $tour); $appliedKit = shApply($st, $tour, true, true);
        $packDir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $id;
        $content = is_file($packDir . '/content.json') ? json_decode((string) file_get_contents($packDir . '/content.json'), true) : null;
        $pinsFile = shPinsFile($st, $id);
        $readiness = shReadiness(is_array($content) ? $content : null, 0, is_file($pinsFile) ? count((array) json_decode((string) file_get_contents($pinsFile), true)) : 0);
        return ['ok' => true, 'state' => 'ok', 'message' => '③ Smart Kit: ' . $appliedKit . '. Kesiapan konten ' . $readiness['score'] . '%' . ($readiness['todo'] ? ' (masih perlu: ' . implode('; ', array_slice($readiness['todo'], 0, 3)) . ')' : '') . '.'];
    } catch (Throwable $e) { return ['ok' => false, 'state' => 'fail', 'message' => '③ Smart Kit GAGAL: ' . $e->getMessage()]; }
}

/** Langkah ④ : salin hasil build ke smart-kit di folder proyek (salinan yang dimuat tur); lokasi baru langsung dibuatkan paket lengkapnya. */
function shUpdateCopyStep(array $project, array $st, string $id): array
{
    try {
        $dest = shDeployedKitDir($project, $st);
        $hasCopy = $dest !== null;
        $isNew = $hasCopy && !is_dir($dest . '/packs/' . $st['wilayah'] . '/' . $id);
        $n = shPublishPackFiles($project, $st, $id, ['scenes.js', 'pins.js', 'pins.json', 'img/scenes'], true);
        $detail = $isNew ? 'paket baru dipasang (' . $n . ' berkas)' : ($n > 0 ? $n . ' berkas diperbarui' : 'sudah sama');
        return ['ok' => true, 'state' => $hasCopy ? 'ok' : 'skip', 'count' => $n, 'message' => $hasCopy ? '④ Salinan tur (smart-kit di folder proyek): ' . $detail . '.' : ''];
    } catch (Throwable $e) { return ['ok' => false, 'state' => 'fail', 'count' => 0, 'message' => '④ Salinan tur GAGAL: ' . $e->getMessage()]; }
}

/** Keempat langkah sekaligus untuk satu lokasi (dipakai bila klien tidak mengirim `step`). Tombol di CMS memanggil langkah satu per satu agar progresnya terlihat. */
function shUpdateSkinAndKit(array $project, array $st, string $id, array $tour): array
{
    $lines = []; $ok = true; $steps = ['skin' => 'skip', 'guard' => 'fail', 'kit' => 'fail', 'copy' => 0];
    $s = shUpdateSkinStep($project, $id, $tour); $lines[] = $s['message']; $steps['skin'] = $s['state']; if (!$s['ok']) $ok = false;
    $g = shUpdateGuardStep($project, $st, $id, $tour); $lines[] = $g['message']; $steps['guard'] = $g['state']; if (!$g['ok']) $ok = false;
    $k = shUpdateKitStep($st, $id, $tour); $lines[] = $k['message']; if (!$k['ok']) $ok = false; else $steps['kit'] = 'ok';
    if ($k['ok']) {
        $c = shUpdateCopyStep($project, $st, $id); $steps['copy'] = $c['count']; if ($c['message'] !== '') $lines[] = $c['message']; if (!$c['ok']) $ok = false;
    }
    return ['id' => $id, 'ok' => $ok, 'message' => implode("\n", $lines), 'steps' => $steps];
}

/** Satu langkah untuk satu lokasi pada proses bertahap (panel progres tab Lokasi). Kegagalan dikembalikan sebagai ok=false, bukan exception. */
function shStepRun(string $op, string $step, array $project, array $st, string $id, array $tour): array
{
    $ok = static fn(string $message = '') => ['ok' => true, 'state' => 'ok', 'message' => $message];
    switch ($op . ':' . $step) {
        case 'update_skin_kit:skin': return shUpdateSkinStep($project, $id, $tour);
        case 'update_skin_kit:guard': return shUpdateGuardStep($project, $st, $id, $tour);
        case 'update_skin_kit:kit': return shUpdateKitStep($st, $id, $tour);
        case 'update_skin_kit:copy': return shUpdateCopyStep($project, $st, $id);
    }
    try {
        switch ($op . ':' . $step) {
            case 'activate:build': shBuildPack($st, $tour); return $ok();
            case 'activate:apply':
                $published = shPublishPackFiles($project, $st, $id, ['scenes.js', 'pins.js', 'pins.json', 'img/scenes'], true);
                $a = shApply($st, $tour, true);
                $packDir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $id; $c = is_file($packDir . '/content.json') ? json_decode((string) file_get_contents($packDir . '/content.json'), true) : null;
                $pj = shPinsFile($st, $id); $r = shReadiness(is_array($c) ? $c : null, 0, is_file($pj) ? count((array) json_decode((string) file_get_contents($pj), true)) : 0);
                return $ok($a . ($published > 0 ? ' · ' . $published . ' berkas disalin ke smart-kit proyek' : '') . '. Kesiapan konten ' . $r['score'] . '%' . ($r['todo'] ? "\nMasih perlu:\n- " . implode("\n- ", $r['todo']) : ''));
            case 'build:pack': return $ok(trim(shBuildPack($st, $tour)));
            case 'build:runtime': return $ok(trim(shInstallSharedRuntime($project, $tour)));
            case 'apply:run':
                $published = is_file($st['path'] . '/packs/' . $st['wilayah'] . '/' . $id . '/scenes.js') ? shPublishPackFiles($project, $st, $id, ['scenes.js', 'pins.js', 'pins.json', 'img/scenes'], true) : 0;
                $a = shApply($st, $tour, true);
                return $ok($a . ($published > 0 ? ' (' . $published . ' berkas disalin ke smart-kit proyek)' : ''));
            case 'unapply:run': return $ok(shApply($st, $tour, false));
        }
    } catch (Throwable $e) { return ['ok' => false, 'state' => 'fail', 'message' => $e->getMessage()]; }
    throw new RuntimeException('Langkah tidak dikenal: ' . $op . '/' . $step);
}

/** Penutup proses bertahap: audit + tandai hasil Inspector basi (sama dengan yang dilakukan op saat dijalankan sekaligus). */
function shStepFinish(string $op, array $project, array $doneIds, array $failedIds): void
{
    $pid = (string) $project['id'];
    if ($op === 'update_skin_kit') {
        cmsAudit('smartkit.update_skin_kit', ['lokasi' => array_merge($doneIds, $failedIds), 'gagal' => $failedIds]);
        ivMarkStale($pid, $doneIds, 'skin + Smart Kit diperbarui');
        try { shgUpdatesRecord($project, $doneIds, shTours((string) $project['path'])); } catch (Throwable) { /* hanya untuk kolom Generate Pano2VR */ }
    } elseif ($op === 'activate') {
        cmsAudit('smartkit.aktifkan', ['lokasi' => array_merge($doneIds, $failedIds)]);
        ivMarkStale($pid, $doneIds, 'Smart Kit diaktifkan');
    } else {
        ivMarkStale($pid, $doneIds, 'Smart Kit ' . $op);
    }
}

/** Bersihkan data dari GUI: tanpa tag HTML, tanpa skema berbahaya, batas ukuran & kedalaman. */
function shClean(mixed $v, int $depth = 0): mixed
{
    if ($depth > 9) throw new RuntimeException('Struktur data terlalu dalam.');
    if (is_string($v)) {
        $v = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v);
        $v = (string) preg_replace('#</?[a-zA-Z!][^>]*>#', '', $v);
        if (preg_match('#^\s*(javascript|vbscript|data\s*:\s*text/html)#i', $v)) return '';
        return mb_substr(trim($v), 0, 4000);
    }
    if (is_array($v)) {
        if (count($v) > 3000) throw new RuntimeException('Terlalu banyak baris dalam satu daftar (maks 3000).');
        $out = []; $isList = array_is_list($v);
        foreach ($v as $k => $x) {
            if (!$isList && !preg_match('/^[A-Za-z0-9_.:\/ -]{1,90}$/u', (string) $k)) continue;
            $c = shClean($x, $depth + 1);
            if ($c === null) continue;
            if (!$isList && ($c === '' || $c === [])) continue;   // bidang kosong tidak disimpan
            if ($isList) $out[] = $c; else $out[$k] = $c;
        }
        return $out;
    }
    if (is_bool($v) || is_int($v)) return $v;
    if (is_float($v)) return is_finite($v) ? $v : null;
    return null;
}

/** Catatan (bukan galat) agar editor tahu apa yang perlu dibenahi. */
function shContentWarnings(array $c, array $sceneIds): array
{
    $w = []; $known = array_flip($sceneIds);
    $dups = static function (array $rows, string $label) use (&$w) { $seen = []; foreach ($rows as $r) { $id = (string) ($r['id'] ?? ''); if ($id === '') continue; if (isset($seen[$id])) $w[] = $label . ' memakai ID ganda: ' . $id; $seen[$id] = 1; } };
    $sc = static function ($id, string $where) use (&$w, $known, $sceneIds) { if ($id !== null && $id !== '' && $sceneIds && !isset($known[$id])) $w[] = $where . ': scene "' . $id . '" tidak ada di tur'; };
    $dups((array) ($c['SERVICES'] ?? []), 'Layanan'); $dups((array) ($c['FACTS'] ?? []), 'Fakta'); $dups((array) ($c['STAMPS'] ?? []), 'Stempel'); $dups((array) ($c['EVENTS'] ?? []), 'Acara'); $dups((array) ($c['ROUTES'] ?? []), 'Rute');
    foreach ((array) ($c['SERVICES'] ?? []) as $s) {
        $n = (string) ($s['name'] ?? ($s['id'] ?? '?'));
        if (($s['name'] ?? '') === '') $w[] = 'Layanan ' . ($s['id'] ?? '?') . ': nama usaha kosong';
        if (empty($s['scene']) && (!isset($s['lat']) || !isset($s['lng']))) $w[] = 'Layanan ' . $n . ': isi scene ATAU koordinat (lat/lng); tanpa itu layanan dibuang';
        if (isset($s['lat']) && ($s['lat'] < -90 || $s['lat'] > 90)) $w[] = 'Layanan ' . $n . ': lintang di luar rentang';
        if (isset($s['lng']) && ($s['lng'] < -180 || $s['lng'] > 180)) $w[] = 'Layanan ' . $n . ': bujur di luar rentang';
        if (!empty($s['wa']) && !preg_match('/^\d{8,15}$/', (string) $s['wa'])) $w[] = 'Layanan ' . $n . ': WhatsApp harus angka saja dengan kode negara (mis. 628123456789)';
        if (empty($s['cat'])) $w[] = 'Layanan ' . $n . ': kategori belum dipilih';
        $sc($s['scene'] ?? null, 'Layanan ' . $n);
    }
    foreach ((array) ($c['FACTS'] ?? []) as $f) { if (($f['text'] ?? '') === '') $w[] = 'Fakta ' . ($f['id'] ?? '?') . ': isi fakta kosong'; if (($f['src'] ?? '') === '') $w[] = 'Fakta ' . ($f['id'] ?? '?') . ': sumber wajib diisi'; $sc($f['scene'] ?? null, 'Fakta ' . ($f['id'] ?? '?')); }
    foreach ((array) ($c['ROUTES'] ?? []) as $r) { if (count((array) ($r['scenes'] ?? [])) < 2) $w[] = 'Rute ' . ($r['name'] ?? $r['id'] ?? '?') . ': butuh minimal 2 scene'; foreach ((array) ($r['scenes'] ?? []) as $i) $sc($i, 'Rute ' . ($r['name'] ?? '?')); }
    foreach ((array) ($c['EVENTS'] ?? []) as $e) if (!empty($e['date']) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $e['date'])) $w[] = 'Acara ' . ($e['title'] ?? '?') . ': tanggal harus YYYY-MM-DD';
    foreach ((array) ($c['STAMPS'] ?? []) as $s) foreach ((array) ($s['scenes'] ?? []) as $i) $sc($i, 'Stempel ' . ($s['name'] ?? '?'));
    foreach ((array) ($c['QUIZ'] ?? []) as $q) if (count((array) ($q['a'] ?? [])) < 2) $w[] = 'Kuis "' . mb_substr((string) ($q['q'] ?? '?'), 0, 30) . '": minimal 2 pilihan jawaban';
    if (empty($c['REGION']['about']['text'])) $w[] = 'Profil: deskripsi (about.text) kosong, tab Tentang tidak terisi';
    if (empty($c['REGION']['center']['lat'])) $w[] = 'Profil: koordinat lokasi belum diisi (peta, jarak, dan matahari tidak akurat)';
    return array_slice($w, 0, 80);
}

function shBackupJson(string $file): void
{
    if (!is_file($file)) return;
    $hist = dirname($file) . '/.history'; if (!is_dir($hist)) @mkdir($hist, 0775, true);
    @copy($file, $hist . '/' . basename($file, '.json') . '-' . date('Ymd-His') . '.json');
    $old = glob($hist . '/' . basename($file, '.json') . '-*.json') ?: []; sort($old);
    foreach (array_slice($old, 0, max(0, count($old) - 25)) as $o) @unlink($o);
}

function shWriteJson(string $file, array $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (strlen($json) > 3 * 1024 * 1024) throw new RuntimeException('Data terlalu besar (maks 3 MB).');
    $dir = dirname($file); if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder paket tidak dapat dibuat.');
    shBackupJson($file);
    if (file_put_contents($file . '.tmp', $json . "\n", LOCK_EX) === false || !rename($file . '.tmp', $file)) throw new RuntimeException('Gagal menulis ' . basename($file) . ' (izin folder?).');
}

function shContentGet(array $st, array $tour): array
{
    $dir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $tour['id'];
    $scenes = shScenes($st, $tour['id']);
    $thumbs = [];
    $f = $dir . '/scenes.js';
    if (is_file($f) && preg_match('~window\.SMART_SCENES\s*=\s*(\{.*\})\s*;?\s*$~s', (string) file_get_contents($f), $m)) {
        $d = json_decode($m[1], true);
        foreach ((array) ($d['byId'] ?? []) as $id => $sc) $thumbs[$id] = $st['url'] . 'packs/' . $st['wilayah'] . '/' . $tour['id'] . '/' . ltrim((string) ($sc['thumb'] ?? ''), '/');
    }
    foreach ($scenes as &$s) $s['thumb'] = $thumbs[$s['id']] ?? '';
    unset($s);
    if (is_file($dir . '/data.js') && !is_file($dir . '/content.json')) throw new RuntimeException('Lokasi ini memakai format lama (data.js) yang tidak dapat disunting di GUI. Migrasikan ke content.json lebih dulu.');
    $content = is_file($dir . '/content.json') ? json_decode((string) file_get_contents($dir . '/content.json'), true) : null;
    $content = is_array($content) ? $content : ['REGION' => ['slug' => $tour['id']]];
    $runtime = shJakartaRuntimeRecord(activeProject(), $tour['id']);
    if ($runtime !== null) $content['REGION']['jakartaRuntime'] = $runtime;
    return ['content' => $content, 'scenes' => $scenes, 'hasPack' => $scenes !== [], 'warnings' => shContentWarnings($content, array_column($scenes, 'id'))];
}

/* ------------------------------ pengendali JSON ------------------------------ */
if (!defined('SMART_HUB_INCLUDE_ONLY')) {
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') cmsJsonResponse(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
        $payload = cmsJsonPayload();
        cmsAssertCsrf((string) ($payload['csrf'] ?? ''));
        if (function_exists('set_time_limit')) @set_time_limit(900);
        $project = activeProject();
        $op = (string) ($payload['op'] ?? 'state');
        if ($op === 'state') cmsJsonResponse(['success' => true, 'state' => shState($project)]);
        if (in_array($op, ['save_settings', 'apply', 'unapply', 'upload_logo', 'activate', 'update_skin_kit'], true)) cmsRequireAdmin('Pengaturan Smart Kit, logo, Terapkan, dan Lepas');
        if ($op === 'save_settings') { shSaveSettings((string) $project['id'], (array) ($payload['settings'] ?? [])); cmsJsonResponse(['success' => true, 'message' => 'Pengaturan Smart Kit project disimpan.', 'state' => shState(activeProject())]); }
        if (str_starts_with($op, 'qc_sheet_')) {   // Spreadsheet QC (includes/qc-sheet.php): tanggal Generate Pano2VR → kolom UPDATE spreadsheet produksi
            if ($op !== 'qc_sheet_sync') cmsRequireAdmin('Sambungan spreadsheet QC');
            $qcTours = shTours((string) $project['path']);
            if ($op === 'qc_sheet_script') cmsJsonResponse(['success' => true, 'code' => qcSheetScript($project)]);
            if ($op === 'qc_sheet_save') qcSheetSave($project, (array) ($payload['qc'] ?? []));
            if ($op !== 'qc_sheet_save' && $op !== 'qc_sheet_sync') throw new RuntimeException('Aksi spreadsheet tidak dikenal.');
            $qcPrefix = $op === 'qc_sheet_save' ? 'Sambungan spreadsheet QC disimpan. ' : '';
            if (qcSheetRead($project)['url'] === '') cmsJsonResponse(['success' => true, 'ok' => true, 'message' => $qcPrefix . 'Isi URL aplikasi web untuk mulai mengirim.', 'qcSheet' => qcSheetPublic($project, $qcTours)]);
            try { $qcResult = qcSheetSync($project, $qcTours, $op === 'qc_sheet_save' || !empty($payload['all'])); }
            catch (Throwable $e) { cmsJsonResponse(['success' => true, 'ok' => false, 'message' => $qcPrefix . 'Pengiriman ke spreadsheet gagal: ' . $e->getMessage(), 'qcSheet' => qcSheetPublic($project, $qcTours)]); }
            cmsJsonResponse(['success' => true, 'ok' => true, 'message' => $qcPrefix . qcSheetMessage($qcResult), 'result' => $qcResult, 'qcSheet' => qcSheetPublic($project, $qcTours)]);
        }
        $st = shSettings($project);
        if (!is_file($st['path'] . '/hub-catalog.json')) throw new RuntimeException('Smart Kit belum terhubung: atur folder Smart Kit di Pengaturan.');
        $tours = shTours((string) $project['path']);
        $pick = static function (array $ids) use ($tours): array { $out = []; foreach ($ids as $id) { $id = cmsCleanKey((string) $id); if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan: ' . $id); $out[$id] = $tours[$id]; } if (!$out) throw new RuntimeException('Pilih minimal satu lokasi.'); return $out; };
        /* Proses bertahap (panel progres di tab Lokasi): satu langkah untuk satu lokasi per permintaan; `step=finish` menutup proses.
           Kegagalan langkah dilaporkan lewat `ok:false` (HTTP 200) agar klien lanjut ke lokasi berikutnya. Tanpa `step`, op berjalan seperti semula (semua langkah sekaligus). */
        $stepOps = ['update_skin_kit' => ['skin', 'guard', 'kit', 'copy'], 'activate' => ['build', 'apply'], 'build' => ['pack', 'runtime'], 'apply' => ['run'], 'unapply' => ['run']];
        $step = (string) ($payload['step'] ?? '');
        if ($step !== '' && isset($stepOps[$op])) {
            if ($step === 'finish') {
                $known = static fn(array $ids): array => array_values(array_filter(array_map(static fn($x) => cmsCleanKey((string) $x), $ids), static fn($x) => isset($tours[$x])));
                shStepFinish($op, $project, $known((array) ($payload['done'] ?? [])), $known((array) ($payload['failed'] ?? [])));
                cmsJsonResponse(['success' => true, 'state' => shState($project)]);
            }
            if (!in_array($step, $stepOps[$op], true)) throw new RuntimeException('Langkah tidak dikenal: ' . $step);
            $one = array_slice(array_values((array) ($payload['locations'] ?? [])), 0, 1);
            if (!$one) throw new RuntimeException('Pilih satu lokasi.');
            $oneId = (string) array_key_first($pick($one));
            cmsJsonResponse(['success' => true, 'id' => $oneId, 'step' => $step] + shStepRun($op, $step, $project, $st, $oneId, $tours[$oneId]));
        }
        switch ($op) {
            case 'save_hub':
                $in = (array) ($payload['hub'] ?? []);
                if (!cmsIsAdmin()) { $cur = shReadHub($st); $in['api'] = $cur['api']; $in['ui'] = $cur['ui']; }   // origin API & gaya HUD hanya diubah admin
                $hub = shValidateHub($in, shCatalog($st), shIcons($st));
                $fid = (string) (((array) $hub['ui'])['frontend']['id'] ?? '');
                if ($fid !== '' && !is_file($st['path'] . '/frontends/' . $fid . '/frontend.json')) throw new RuntimeException('Paket front-end "' . $fid . '" tidak ada di smart-kit/frontends. Unggah dulu atau pilih paket lain.');
                shWriteHub($st, $hub);
                cmsJsonResponse(['success' => true, 'message' => 'Smart Hub wilayah ' . $st['wilayah'] . ' disimpan. Berlaku untuk semua lokasi saat halaman tur dimuat ulang.', 'hub' => shReadHub($st)]);
            case 'upload_logo':
                $ref = shSaveLogo($st, (string) ($payload['data'] ?? ''));
                cmsJsonResponse(['success' => true, 'message' => 'Logo diunggah. Tekan "Simpan Smart Hub" agar dipakai di tur.', 'logo' => $ref, 'url' => $st['url'] . 'packs/' . $st['wilayah'] . '/' . substr($ref, 2)]);
            case 'content_get':
                $id = cmsCleanKey((string) ($payload['location'] ?? ''));
                if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan.');
                cmsJsonResponse(['success' => true] + shContentGet($st, $tours[$id]));
            case 'content_upload_image':
                $id = cmsCleanKey((string) ($payload['location'] ?? ''));
                if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan.');
                $image = shSaveContentImage($st, $id, (string) ($payload['data'] ?? ''));
                cmsAudit('konten.gambar', ['pack' => $st['wilayah'] . '/' . $id]);
                cmsJsonResponse(['success' => true, 'message' => 'Gambar latar info berhasil diunggah.'] + $image);
            case 'svc_upload_thumb':
                $id = cmsCleanKey((string) ($payload['location'] ?? ''));
                if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan.');
                $image = shSaveServiceThumb($st, $id, (string) ($payload['id'] ?? ''), (string) ($payload['data'] ?? ''));
                cmsAudit('layanan.thumbnail', ['pack' => $st['wilayah'] . '/' . $id, 'id' => (string) ($payload['id'] ?? '')]);
                cmsJsonResponse(['success' => true, 'message' => 'Thumbnail tempat diunggah. Tekan "Simpan konten" agar dipakai di Tourism Guide.'] + $image);
            case 'content_save':
                $id = cmsCleanKey((string) ($payload['location'] ?? ''));
                if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan.');
                $raw = $payload['content'] ?? null;
                if (!is_array($raw)) throw new RuntimeException('Data konten tidak valid.');
                $clean = [];
                foreach ($raw as $k => $v) if (in_array($k, SH_CONTENT_KEYS, true)) $clean[$k] = shClean($v);
                shNormalizeGuide($clean);
                $file = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $id . '/content.json';
                $cur = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
                foreach (SH_REGION_KEEP as $k) if (isset($cur['REGION'][$k])) $clean['REGION'][$k] = $cur['REGION'][$k];
                foreach ($cur as $k => $v) if (!in_array($k, SH_CONTENT_KEYS, true)) $clean[$k] = $v;
                if (isset($clean['SCENE_NAMES'])) unset($clean['_review']); elseif (isset($cur['_review'])) $clean['_review'] = $cur['_review'];
                $clean['REGION']['slug'] = $clean['REGION']['slug'] ?? $id;
                $runtime = (array) ($clean['REGION']['jakartaRuntime'] ?? []);
                if (($runtime['has_drone'] ?? false) === true && trim((string) ($runtime['drone'] ?? '')) !== '') $clean['REGION']['aerial'] = trim((string) $runtime['drone']);
                else unset($clean['REGION']['aerial']);
                shWriteJson($file, $clean);
                if ($runtime) shSyncJakartaRuntime($project, $id, $runtime);
                ivMarkStale((string) $project['id'], [$id], 'konten diubah');
                cmsAudit('konten.simpan', ['pack' => $st['wilayah'] . '/' . $id]);
                // teks baru di konten belum punya terjemahan di i18n.json paket → tampil bahasa Indonesia di tur berbahasa lain; beri tahu jumlahnya
                $untranslated = 0;
                try {
                    require_once __DIR__ . '/includes/smartkit-i18n.php'; require_once __DIR__ . '/language-manager.php';
                    $packDir = dirname($file); $dict = skI18nRead($packDir); $langs = array_values(array_filter(array_keys(languageRegistry((string) $project['path'])), static fn($c) => $c !== 'id'));
                    if ($langs) foreach (skI18nPackStrings($packDir) as $text) foreach ($langs as $lc) if (trim((string) ($dict[$lc][$text] ?? '')) === '') { $untranslated++; break; }
                } catch (Throwable) { $untranslated = 0; }
                cmsJsonResponse(['success' => true, 'message' => 'Konten ' . $id . ' disimpan.' . ($untranslated ? ' ' . $untranslated . ' teks belum diterjemahkan: buka Terjemahan › sumber Smart Kit › Hanya yang kosong.' : ''), 'untranslated' => $untranslated, 'content' => $clean, 'warnings' => shContentWarnings($clean, array_column(shScenes($st, $id), 'id'))]);
            case 'region_get':
                $f = $st['path'] . '/packs/' . $st['wilayah'] . '/_region.json';
                $r = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
                cmsJsonResponse(['success' => true, 'region' => $r, 'exists' => is_file($f)]);
            case 'region_save':
                $raw = $payload['region'] ?? null;
                if (!is_array($raw)) throw new RuntimeException('Data wilayah tidak valid.');
                $f = $st['path'] . '/packs/' . $st['wilayah'] . '/_region.json';
                $cur = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
                $clean = [];
                foreach ($raw as $k => $v) if (in_array($k, SH_CONTENT_KEYS, true)) $clean[$k] = shClean($v);
                foreach (SH_REGION_KEEP as $k) if (isset($cur['REGION'][$k])) $clean['REGION'][$k] = $cur['REGION'][$k];
                foreach ($cur as $k => $v) if (!in_array($k, SH_CONTENT_KEYS, true)) $clean[$k] = $v;
                shWriteJson($f, $clean);
                cmsAudit('wilayah.simpan', ['wilayah' => $st['wilayah']]);
                cmsJsonResponse(['success' => true, 'message' => 'Data wilayah ' . $st['wilayah'] . ' disimpan.', 'region' => $clean]);
            case 'scenes':
                cmsJsonResponse(['success' => true, 'scenes' => shScenes($st, cmsCleanKey((string) ($payload['location'] ?? '')))]);
            case 'preview_feed':
                $slug = cmsCleanKey((string) ($payload['location'] ?? ''));
                $spec = (array) ($payload['feed'] ?? []);
                $clean = shValidateHub(['feeds' => ['pratinjau' => $spec]], shCatalog($st), shIcons($st));
                cmsJsonResponse(['success' => true] + shPreviewFeed($st, $slug, (array) ((array) $clean['feeds'])['pratinjau']));
            case 'sync_get':
                cmsJsonResponse(['success' => true, 'sync' => shSyncGet($st)]);
            case 'sync_run':
                cmsRequireAdmin('Sinkronisasi dari lokasi pilot');
                $pilot = cmsCleanKey((string) ($payload['pilot'] ?? '')); if (!isset($tours[$pilot])) throw new RuntimeException('Pilih lokasi pilot yang valid.');
                $keys = array_map('strval', (array) ($payload['keys'] ?? [])); $mode = ($payload['mode'] ?? 'fill') === 'overwrite' ? 'overwrite' : 'fill';
                $targets = !empty($payload['locations']) ? array_keys($pick((array) $payload['locations'])) : array_keys($tours);
                $results = shSyncRun($st, $tours, $pilot, $keys, $mode, $targets, !empty($payload['refresh']));
                shWriteJson(shSyncFile($st), ['pilot' => $pilot, 'keys' => array_values(array_intersect(array_keys(SH_SYNC_KEYS), $keys)), 'last' => ['at' => date(DATE_ATOM), 'mode' => $mode, 'refresh' => !empty($payload['refresh'])]]);
                cmsAudit('smartkit.sinkron', ['pilot' => $pilot, 'kunci' => $keys, 'mode' => $mode]);
                ivMarkStale((string) $project['id'], array_column(array_filter($results, static fn($r) => $r['ok']), 'id'), 'sinkron dari pilot');
                $okN = count(array_filter($results, static fn($r) => $r['ok']));
                cmsJsonResponse(['success' => $okN > 0 || !$results, 'message' => 'Sinkron dari ' . $pilot . ': ' . $okN . ' dari ' . count($results) . ' lokasi.', 'results' => $results, 'state' => shState($project), 'sync' => shSyncGet($st)]);
            case 'creator_fetch':
                $id = cmsCleanKey((string) ($payload['location'] ?? '')); if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan.');
                cmsJsonResponse(['success' => true, 'item' => shCreatorFetch($st, $id, (string) ($payload['url'] ?? ''))]);
            case 'pins_get':
                $id = cmsCleanKey((string) ($payload['location'] ?? '')); if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan.');
                $f = shPinsFile($st, $id); $pins = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
                $sc = shContentGet($st, $tours[$id])['scenes']; $ids = array_column($sc, 'id');
                $hotspots = shTourHotspots((string) $tours[$id]['dir']);
                foreach ($sc as &$scene) $scene['hotspots'] = $hotspots[$scene['id']] ?? [];
                unset($scene);
                $orphans = array_values(array_map(static fn($p) => (string) ($p['id'] ?? '?'), array_filter($pins, static fn($p) => !in_array($p['scene'] ?? '', $ids, true))));
                // pin tertaut Object Info: yang tampil di tur adalah WebElement di pano.xml, jadi editor menampilkan posisi WebElement itu
                try {
                    $links = shPinLinks($project, $id, $tours[$id]); $startPan = [];
                    foreach ($sc as $scene) $startPan[(string) $scene['id']] = (float) ($scene['start']['pan'] ?? 0);
                    foreach ($pins as &$pin) {
                        $link = is_array($pin) ? ($links[(string) ($pin['id'] ?? '')] ?? null) : null;
                        if ($link === null || $link['pano'] !== (string) ($pin['scene'] ?? '')) continue;
                        [$pin['u'], $pin['v']] = shPtToUv($startPan[$link['pano']] ?? 0.0, $link['pan'], $link['tilt']);
                        $pin['linked'] = $link['target'];
                    }
                    unset($pin);
                } catch (Throwable) { /* tampilan posisi asli pin saja; tidak fatal */ }
                cmsJsonResponse(['success' => true, 'pins' => $pins, 'scenes' => $sc, 'orphans' => $orphans]);
            case 'pins_save':
                $id = cmsCleanKey((string) ($payload['location'] ?? '')); if (!isset($tours[$id])) throw new RuntimeException('Lokasi tidak ditemukan.');
                $ids = array_column(shScenes($st, $id), 'id'); $out = []; $seen = [];
                foreach ((array) ($payload['pins'] ?? []) as $p) {
                    $p = (array) shClean($p); $pid = (string) ($p['id'] ?? ''); unset($p['linked']);
                    if (!preg_match('~^[A-Za-z0-9_-]{1,60}$~', $pid) || isset($seen[$pid])) throw new RuntimeException('ID pin tidak valid atau ganda: ' . $pid);
                    if (!in_array($p['scene'] ?? '', $ids, true)) throw new RuntimeException('Pin ' . $pid . ': scene tidak ada di tur.');
                    if (!in_array($p['type'] ?? '', ['info', 'fact', 'safety', 'service', 'photo', 'stamp', 'run', 'etiquette', 'seat', 'landmark', 'reel'], true)) throw new RuntimeException('Pin ' . $pid . ': jenis tidak dikenal.');
                    $p['u'] = max(0, min(720, (float) ($p['u'] ?? 360))); $p['v'] = max(0, min(450, (float) ($p['v'] ?? 225)));
                    if (($p['title'] ?? '') === '') throw new RuntimeException('Pin ' . $pid . ': judul wajib diisi.');
                    $seen[$pid] = 1; $out[] = $p;
                }
                // pin tertaut Object Info yang digeser di editor: pindahkan juga WebElement-nya di pano.xml (itulah yang tampil di tur)
                $moves = [];
                try {
                    $links = shPinLinks($project, $id, $tours[$id]); $startPan = [];
                    foreach (shScenes($st, $id) as $scene) $startPan[(string) $scene['id']] = (float) ($scene['start']['pan'] ?? 0);
                    foreach ($out as $p) {
                        $link = $links[(string) $p['id']] ?? null;
                        if ($link === null || $link['pano'] !== (string) $p['scene']) continue;
                        $pan0 = $startPan[$link['pano']] ?? 0.0; [$u0, $v0] = shPtToUv($pan0, $link['pan'], $link['tilt']);
                        if (abs((float) $p['u'] - $u0) <= 0.75 && abs((float) $p['v'] - $v0) <= 0.75) continue;   // tidak digeser (selisih pembulatan saja)
                        [$pan, $tilt] = shUvToPt($pan0, (float) $p['u'], (float) $p['v']);
                        $moves[] = ['pano' => $link['pano'], 'target' => $link['target'], 'pan' => $pan, 'tilt' => $tilt];
                    }
                } catch (Throwable) { $moves = []; }
                shWriteJson(shPinsFile($st, $id), $out);
                $msg = shBuildPack($st, $tours[$id]);
                $movedElements = $moves ? shMoveWebElements($tours[$id], $moves) : 0;
                $published = shPublishPackFiles($project, $st, $id, ['pins.json', 'pins.js']);
                ivMarkStale((string) $project['id'], [$id], 'pin diubah');
                cmsAudit('pin.simpan', ['pack' => $st['wilayah'] . '/' . $id, 'jumlah' => count($out), 'webelement' => $movedElements, 'salinan' => $published]);
                cmsJsonResponse(['success' => true, 'message' => count($out) . ' pin disimpan dan dibangun ke pins.js.'
                    . ($movedElements > 0 ? ' ' . $movedElements . ' pin Object Info juga dipindahkan di pano.xml (WebElement).' : '')
                    . ($published > 0 ? ' Disalin ke smart-kit proyek (' . $published . ' berkas) agar tur ikut berubah.' : ''), 'log' => $msg, 'pins' => $out]);
            case 'activate':
                $results = [];
                foreach ($pick((array) ($payload['locations'] ?? [])) as $id => $t) {
                    try {
                        shBuildPack($st, $t);
                        $published = shPublishPackFiles($project, $st, (string) $id, ['scenes.js', 'pins.js', 'pins.json', 'img/scenes'], true);
                        $a = shApply($st, $t, true);
                        $packDir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $id; $c = is_file($packDir . '/content.json') ? json_decode((string) file_get_contents($packDir . '/content.json'), true) : null;
                        $pj = shPinsFile($st, $id); $r = shReadiness(is_array($c) ? $c : null, 0, is_file($pj) ? count((array) json_decode((string) file_get_contents($pj), true)) : 0);
                        $results[] = ['id' => $id, 'ok' => true, 'message' => $a . ($published > 0 ? ' · ' . $published . ' berkas disalin ke smart-kit proyek' : '') . '. Kesiapan konten ' . $r['score'] . '%' . ($r['todo'] ? "\nMasih perlu:\n- " . implode("\n- ", $r['todo']) : '')];
                    } catch (Throwable $e) { $results[] = ['id' => $id, 'ok' => false, 'message' => $e->getMessage()]; }
                }
                cmsAudit('smartkit.aktifkan', ['lokasi' => array_column($results, 'id')]);
                ivMarkStale((string) $project['id'], array_column(array_filter($results, static fn($r) => $r['ok']), 'id'), 'Smart Kit diaktifkan');
                $okN = count(array_filter($results, static fn($r) => $r['ok']));
                cmsJsonResponse(['success' => $okN > 0, 'message' => $okN . ' dari ' . count($results) . ' lokasi diaktifkan.', 'results' => $results, 'state' => shState($project)]);
            case 'update_skin_kit':
                $results = [];
                foreach ($pick((array) ($payload['locations'] ?? [])) as $id => $t) $results[] = shUpdateSkinAndKit($project, $st, (string) $id, $t);
                cmsAudit('smartkit.update_skin_kit', ['lokasi' => array_column($results, 'id'), 'gagal' => array_column(array_filter($results, static fn($r) => !$r['ok']), 'id')]);
                ivMarkStale((string) $project['id'], array_column(array_filter($results, static fn($r) => $r['ok']), 'id'), 'skin + Smart Kit diperbarui');
                try { shgUpdatesRecord($project, array_column(array_filter($results, static fn($r) => $r['ok']), 'id'), $tours); } catch (Throwable) { /* hanya untuk kolom Generate Pano2VR */ }
                $okN = count(array_filter($results, static fn($r) => $r['ok']));
                cmsJsonResponse(['success' => $okN > 0, 'message' => $okN . ' dari ' . count($results) . ' lokasi diperbarui (skin + Smart Kit).', 'results' => $results, 'state' => shState($project)]);
            case 'pinning_ignore':
                $picked = $pick((array) ($payload['locations'] ?? []));
                $ignoredCount = 0;
                foreach ($picked as $id => $t) {
                    $packDir = $st['path'] . '/packs/' . $st['wilayah'] . '/' . $id;
                    if (!is_dir($packDir)) continue;
                    $snap = hlSnapshotFromFile($t['dir'] . '/pano.xml');
                    if ($snap['hash'] === '') continue;
                    hlWriteSmartPackPinning($packDir, $snap, $snap['hash']);
                    $ignoredCount++;
                }
                cmsAudit('smartkit.pinning.ignore', ['lokasi' => array_keys($picked), 'jumlah' => $ignoredCount]);
                cmsJsonResponse(['success' => true, 'message' => $ignoredCount . ' lokasi: notifikasi penitikan baru diabaikan sampai ada perubahan penitikan lagi.', 'state' => shState($project)]);
            case 'build':
            case 'apply':
            case 'unapply':
                $results = [];
                foreach ($pick((array) ($payload['locations'] ?? [])) as $id => $t) {
                    try {
                        if ($op === 'build') {
                            $buildMessage = shBuildPack($st, $t);
                            $runtimeMessage = shInstallSharedRuntime($project, $t);
                            $msg = trim($buildMessage . ($buildMessage !== '' ? ' · ' : '') . $runtimeMessage);
                        } else {
                            $published = ($op === 'apply' && is_file($st['path'] . '/packs/' . $st['wilayah'] . '/' . $id . '/scenes.js')) ? shPublishPackFiles($project, $st, (string) $id, ['scenes.js', 'pins.js', 'pins.json', 'img/scenes'], true) : 0;
                            $msg = shApply($st, $t, $op === 'apply') . ($published > 0 ? ' (' . $published . ' berkas disalin ke smart-kit proyek)' : '');
                        }
                        $results[] = ['id' => $id, 'ok' => true, 'message' => $msg];
                    } catch (Throwable $e) { $results[] = ['id' => $id, 'ok' => false, 'message' => $e->getMessage()]; }
                }
                ivMarkStale((string) $project['id'], array_column(array_filter($results, static fn($r) => $r['ok']), 'id'), 'Smart Kit ' . $op);
                $okN = count(array_filter($results, static fn($r) => $r['ok']));
                cmsJsonResponse(['success' => $okN > 0, 'message' => $okN . ' dari ' . count($results) . ' lokasi berhasil.', 'results' => $results, 'state' => shState($project)]);
            default:
                throw new RuntimeException('Operasi tidak dikenal: ' . $op);
        }
    } catch (Throwable $e) {
        cmsJsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
}
