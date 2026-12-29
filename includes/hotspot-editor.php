<?php
declare(strict_types=1);

/**
 * Edit Hotspot langsung (tombol "Edit di panorama" di Audit › Hotspot): menyimpan perubahan dari editor visual
 * (assets/js/hotspot-live-editor.js + assets/js/hotspot-live-agent.js, berjalan di dalam tur sungguhan dengan HUD Smart Kit asli).
 *
 * Satu panorama per panggilan. Operasi (semua opsional):
 *   update : [ { id, title?, url?, pan?, tilt?, size? } ]   ubah hotspot yang sudah ada (judul, tujuan "{node}" atau URL, posisi, ukuran %)
 *   delete : [ id, ... ]                              hapus hotspot
 *   add    : [ { title, url, pan, tilt, skinid, size?, copyFromNode?, copyFromId? } ]   hotspot baru = salinan atribut sebuah hotspot contoh
 *            berjenis (skinid) yang sama (gambar, jarak 3D ikut), dengan id baru PointNN, judul/tujuan/posisi baru, tanpa "target" (arah tiba)
 * Ukuran (size) = persen terhadap ukuran export Pano2VR, lewat distance3D + atribut cmssize (lihat panoHotspotSetSize di pano-memory.php);
 * hanya untuk hotspot 3D (use3D=1).
 * Semua sasaran divalidasi dulu: satu yang tidak valid / tidak ditemukan = tidak ada yang ditulis. pano.xml dicadangkan dulu
 * (data/backups, jenis "media"). Perubahan pada hotspot yang sudah ada (judul/tujuan/posisi) dicatat ke memori pano.xml supaya bisa
 * dipulihkan bila tur di-export ulang dari Pano2VR; hotspot BARU dan penghapusan tidak ikut dipulihkan otomatis.
 */

require_once __DIR__ . '/hotspot-calibration.php';   // hcFindPano, hcLiteral, hcFmt, hcSame
require_once __DIR__ . '/pano-memory.php';

function heId(mixed $value, string $label): string
{
    $value = trim((string) $value);
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $value)) throw new RuntimeException($label . ' tidak valid.');
    return $value;
}

function heTitle(mixed $value): string
{
    $text = trim(strip_tags((string) $value));
    $text = (string) (preg_replace('/\s+/u', ' ', $text) ?? $text);
    if (mb_strlen($text) > 120) throw new RuntimeException('Judul hotspot terlalu panjang (maksimal 120 karakter).');
    return $text;
}

/** Tujuan hotspot "lokasi lain" di server yang sama: ../<id lokasi>/ dengan node tujuan opsional (#node atau #node,pan,tilt,fov seperti parseParams index.html Pano2VR). */
const HE_LOC_URL_RE = '#^\.\./([a-z0-9][a-z0-9_-]{0,99})/(?:\#([A-Za-z0-9_-]{1,100})((?:,-?\d{1,4}(?:\.\d{1,3})?){3,4})?)?$#D';

/** Tujuan hotspot: kosong, "{id-panorama}", alamat web http(s), atau lokasi lain ../<id lokasi>/#<node>. */
function heUrl(mixed $value): string
{
    $url = trim((string) $value);
    if ($url === '' || preg_match('/^\{[A-Za-z0-9_-]{1,100}\}$/D', $url)) return $url;
    if (preg_match('#^https?://[^\s<>"\']{1,500}$#i', $url)) return $url;
    if (preg_match(HE_LOC_URL_RE, $url)) return $url;
    throw new RuntimeException('Tujuan hotspot tidak valid: ' . mb_substr($url, 0, 60) . ' (pakai {id panorama}, alamat https://…, atau lokasi lain ../id-lokasi/#node).');
}

/** Hotspot "lokasi lain" (skin box_ui_location…): bila tujuannya ../<id>/#<node>, lokasi dan node itu harus ada di proyek. */
function heCheckLocationTarget(string $projectRoot, string $url, string $label): void
{
    if (!preg_match(HE_LOC_URL_RE, $url, $m)) return;
    $panoFile = hcFindPano($projectRoot, $m[1]);
    if ($panoFile === null) throw new RuntimeException($label . ': lokasi tujuan "' . $m[1] . '" tidak ditemukan di proyek ini. Tidak ada yang diubah.');
    if (($m[2] ?? '') !== '' && !isset(heLocationNodes($projectRoot, $m[1])[$m[2]])) throw new RuntimeException($label . ': panorama ' . $m[2] . ' tidak ada di lokasi "' . $m[1] . '". Tidak ada yang diubah.');
}

/**
 * Foto hotspot "lokasi lain" (skin.js hanya menggambar foto bulat bila hotspot punya customimage): thumbnail Smart Kit panorama tujuan,
 * smart-kit/packs/<wilayah>/<id>/img/scenes/<node>.webp; tanpa #node = panorama awal lokasi itu (scenes.js › start). Jalur relatif dari folder tur
 * (../smart-kit/…), sama seperti url ../<id>/. '' bila url bukan ../<id>/ atau thumbnailnya belum dibuat (Smart Hub › Bangun paket).
 */
function heLocationThumb(string $projectRoot, string $url): string
{
    if (!preg_match(HE_LOC_URL_RE, $url, $m)) return '';
    $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
    foreach (glob($root . '/smart-kit/packs/*/' . $m[1] . '/scenes.js') ?: [] as $scenesFile) {
        $node = $m[2] ?? '';
        if ($node === '') $node = preg_match('/"start"\s*:\s*"([A-Za-z0-9_-]+)"/', (string) @file_get_contents($scenesFile), $st) ? $st[1] : '';
        $thumb = dirname(str_replace('\\', '/', $scenesFile)) . '/img/scenes/' . $node . '.webp';
        if ($node !== '' && is_file($thumb)) return '..' . substr($thumb, strlen($root));
    }
    return '';
}

/** Hotspot lokasi lain tanpa foto, atau dengan foto otomatis (thumbnail paket) dari tujuan lama: foto = thumbnail tujuan sekarang. Foto pilihan sendiri (media/…) tidak diubah. */
function heApplyLocationThumb(DOMElement $hotspot, string $projectRoot): void
{
    if ($projectRoot === '' || !str_starts_with(strtolower($hotspot->getAttribute('skinid')), 'box_ui_location')) return;
    $current = trim($hotspot->getAttribute('customimage'));
    if ($current !== '' && !str_starts_with($current, '../smart-kit/packs/')) return;
    $thumb = heLocationThumb($projectRoot, trim($hotspot->getAttribute('url')));
    if ($thumb === '' || $thumb === $current) return;
    $hotspot->setAttribute('customimage', $thumb);
    foreach (['customimagewidth', 'customimageheight'] as $size) if ((int) $hotspot->getAttribute($size) <= 0) $hotspot->setAttribute($size, '250');
}

/**
 * Panorama sebuah lokasi untuk pemilih "Lokasi lain" di editor: [node => nama]. Nama = nama Smart Kit yang tampil di HUD (content.json › SCENE_NAMES,
 * lalu smart-kit/packs/<wilayah>/<id>/scenes.js), lalu judul pano.xml; judul kosong/"defaultN" dilewati; terakhir id node itu sendiri.
 */
function heLocationNodes(string $projectRoot, string $locationId): array
{
    $panoFile = hcFindPano($projectRoot, $locationId);
    if ($panoFile === null) return [];
    $xml = (string) @file_get_contents($panoFile);
    $smart = [];
    foreach (glob(rtrim($projectRoot, '/\\') . '/smart-kit/packs/*/' . $locationId . '/scenes.js') ?: [] as $scenesFile) {
        $js = (string) @file_get_contents($scenesFile);
        $data = preg_match('/=\s*(\{.*\})\s*;?\s*$/s', $js, $mm) ? json_decode($mm[1], true) : null;
        foreach ((array) ($data['byId'] ?? []) as $id => $scene) if (is_array($scene) && trim((string) ($scene['name'] ?? '')) !== '') $smart[(string) $id] = trim((string) $scene['name']);
        $content = json_decode((string) @file_get_contents(dirname($scenesFile) . '/content.json'), true);   // SCENE_NAMES (Isi Konten) menimpa nama scenes.js, seperti di HUD
        foreach ((array) ($content['SCENE_NAMES'] ?? []) as $id => $name) if (is_string($name) && trim($name) !== '') $smart[(string) $id] = trim($name);
        break;
    }
    $nodes = [];
    preg_match_all('#<panorama\b[^>]*\bid="([^"]+)"[^>]*>.*?<userdata\b([^>]*)>#s', $xml, $all, PREG_SET_ORDER);
    foreach ($all as [, $id, $attrs]) {
        $title = preg_match('/\btitle="([^"]*)"/', $attrs, $t) ? trim(html_entity_decode($t[1], ENT_QUOTES | ENT_XML1, 'UTF-8')) : '';
        $name = '';
        foreach ([$smart[$id] ?? '', $title] as $candidate) if ($candidate !== '' && $candidate !== $id && !preg_match('/^default\w*$/i', $candidate)) { $name = $candidate; break; }
        $nodes[$id] = $name !== '' ? $name : $id;
    }
    return $nodes;
}

function heSize(mixed $value, string $label): int
{
    if (!is_numeric($value) || (int) round((float) $value) < PANO_SIZE_MIN || (int) round((float) $value) > PANO_SIZE_MAX) throw new RuntimeException($label . ' harus ' . PANO_SIZE_MIN . '–' . PANO_SIZE_MAX . '%.');
    return (int) round((float) $value);
}

/** Arah tiba (atribut target, dipakai openNext saat hotspot diklik): "pan/tilt/fov" atau kosong (= arah bawaan panorama tujuan). */
function heTarget(mixed $value, string $label): string
{
    $text = trim((string) ($value ?? ''));
    if ($text === '') return '';
    if (!preg_match('~^(-?\d+(?:\.\d+)?)/(-?\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$~D', $text, $m)) throw new RuntimeException($label . ' harus berbentuk pan/tilt/fov, mis. 35/-1/90.');
    [$pan, $tilt, $fov] = [(float) $m[1], (float) $m[2], (float) $m[3]];
    if (abs($pan) > 3600 || abs($tilt) > 90 || $fov < 1 || $fov > 180) throw new RuntimeException($label . ' di luar batas (tilt -90..90, fov 1..180).');
    $pan = fmod($pan, 360.0); if ($pan > 180) $pan -= 360; elseif ($pan <= -180) $pan += 360;
    return number_format($pan, 2, '.', '') . '/' . number_format($tilt, 2, '.', '') . '/' . number_format($fov, 2, '.', '');
}

function heAngle(mixed $value, string $label, float $limit): float
{
    if (!is_numeric($value) || !is_finite((float) $value) || abs((float) $value) > $limit) throw new RuntimeException($label . ' tidak valid.');
    return (float) $value;
}

/** Hotspot contoh untuk membuat yang baru: pilihan klien (bila jenisnya cocok), lalu panorama ini, lalu tur mana pun dengan skinid yang sama. */
function heTemplate(DOMXPath $xpath, DOMElement $pano, string $skin, string $fromNode, string $fromId): ?DOMElement
{
    if ($fromNode !== '' && $fromId !== '') {
        $hit = $xpath->query('//panorama[@id=' . hcLiteral($fromNode) . ']/hotspots/hotspot[@id=' . hcLiteral($fromId) . ']')?->item(0);
        if ($hit instanceof DOMElement && $hit->getAttribute('skinid') === $skin) return $hit;
    }
    foreach (['./hotspots/hotspot[@skinid=' . hcLiteral($skin) . ']', '//hotspot[@skinid=' . hcLiteral($skin) . ']'] as $query) {
        $hit = $xpath->query($query, $query[0] === '.' ? $pano : null)?->item(0);
        if ($hit instanceof DOMElement) return $hit;
    }
    // hotspot "lokasi lain" pertama di tur ini: kerangka polos (tanpa gambar/3D), skin.js tur yang menggambarnya
    if (str_starts_with(strtolower($skin), 'box_ui_location')) {
        $skeleton = $pano->ownerDocument->createElement('hotspot');
        foreach (['skinid' => $skin, 'description' => ''] as $name => $value) $skeleton->setAttribute($name, $value);
        return $skeleton;
    }
    return null;
}

/** Jalur customimage yang boleh dipakai/disalin: berkas di folder media tur. */
const HE_MEDIA_PATTERN = '~^media/[A-Za-z0-9._-]{1,80}\.(?:png|jpe?g|webp|gif|svg)$~iD';

/**
 * 3D distort hanya menyala bila hotspot punya customimage: skin.js hasil Pano2VR memasang `me.ggUse3d = hotspot.use3D` di DALAM
 * `if (hotspot.customimage)`, jadi hotspot use3D="1" tanpa customimage tampil datar menghadap kamera (hotspot buatan CMS dulu begitu).
 * Gambarnya sendiri disembunyikan skin (ht_node_custom_image: visibility hidden); atribut ini hanya kunci agar 3D aktif.
 * Mengambil gambar dari hotspot sejenis di tur yang sudah punya, atau bawaan Pano2VR (media/hotspot.png, media/drone.png, 100x100).
 * Mengembalikan true bila atribut ditambahkan.
 */
function heEnsureCustomImage(DOMXPath $xpath, DOMElement $hotspot): bool
{
    if ($hotspot->getAttribute('use3D') !== '1' || trim($hotspot->getAttribute('customimage')) !== '') return false;
    $skin = $hotspot->getAttribute('skinid');
    $peer = null;
    foreach ($xpath->query('//hotspot[@skinid=' . hcLiteral($skin) . '][@customimage!=""]') ?: [] as $candidate) {
        if ($candidate instanceof DOMElement && preg_match(HE_MEDIA_PATTERN, $candidate->getAttribute('customimage'))) { $peer = $candidate; break; }
    }
    $image = $peer?->getAttribute('customimage') ?: (stripos($skin, 'drone') !== false ? 'media/drone.png' : 'media/hotspot.png');
    $size = static fn(string $name): string => ($peer && (float) $peer->getAttribute($name) > 0) ? $peer->getAttribute($name) : '100';
    $hotspot->setAttribute('customimage', $image);
    $hotspot->setAttribute('customimagewidth', $size('customimagewidth'));
    $hotspot->setAttribute('customimageheight', $size('customimageheight'));
    return true;
}

/**
 * Pastikan berkas customimage yang dirujuk hotspot ada di folder tur (hotspot buatan CMS di tur yang belum pernah punya hotspot sejenis
 * merujuk media/hotspot.png atau media/drone.png yang tidak ikut ter-export). Disalin dari assets/hotspot-media CMS. Mengembalikan berkas yang disalin.
 */
function heEnsureHotspotMedia(string $tourDir, DOMDocument $dom): array
{
    $copied = [];
    $names = [];
    foreach ((new DOMXPath($dom))->query('//hotspot[@customimage!=""]') ?: [] as $hotspot) {
        $name = trim($hotspot instanceof DOMElement ? $hotspot->getAttribute('customimage') : '');
        if (preg_match(HE_MEDIA_PATTERN, $name)) $names[$name] = true;
    }
    foreach (array_keys($names) as $name) {
        $target = rtrim($tourDir, '/\\') . '/' . $name;
        $source = dirname(__DIR__) . '/assets/hotspot-media/' . basename($name);
        if (is_file($target) || !is_file($source)) continue;
        if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) continue;
        if (@copy($source, $target)) $copied[] = $name;
    }
    return $copied;
}

/**
 * Thumbnail hotspot navigasi (skin ht_node: images/ht_node_thumb_{1,10,11,12}_<node>_<PointXX>.webp = cuplikan panorama tujuan).
 * Pano2VR membuatnya saat publish; hotspot baru dari editor tidak punya, jadi gambarnya rusak. Di sini: salin dari hotspot lain bertujuan
 * sama di tur ini, atau buat dari tile panorama tujuan (cf_0). Hanya untuk skin yang memang memakai thumbnail. Mengembalikan daftar file dibuat.
 */
function heEnsureHotspotThumbs(string $tourDir, DOMDocument $dom): array
{
    $images = rtrim($tourDir, '/\\') . '/images';
    if (!is_dir($images)) return [];
    $variants = [1, 10, 11, 12];
    $xpath = new DOMXPath($dom);
    $rows = []; $skinsWithThumb = []; $byUrl = [];
    foreach ($xpath->query('//panorama') ?: [] as $pano) {
        if (!$pano instanceof DOMElement) continue;
        $node = $pano->getAttribute('id');
        foreach ($xpath->query('./hotspots/hotspot', $pano) ?: [] as $hs) {
            if (!$hs instanceof DOMElement || preg_match('/^\{([^}]+)\}$/', trim($hs->getAttribute('url')), $m) !== 1) continue;
            $rows[] = [$node, $hs->getAttribute('id'), $hs->getAttribute('skinid'), $m[1]];
            $file = $images . '/ht_node_thumb_1_' . $node . '_' . $hs->getAttribute('id') . '.webp';
            if (is_file($file)) { $skinsWithThumb[$hs->getAttribute('skinid')] = true; $byUrl[$m[1]] ??= $file; }
        }
    }
    $made = [];
    foreach ($rows as [$node, $id, $skin, $target]) {
        if (!isset($skinsWithThumb[$skin])) continue;
        $missing = array_filter($variants, static fn(int $v): bool => !is_file($images . '/ht_node_thumb_' . $v . '_' . $node . '_' . $id . '.webp'));
        if ($missing === []) continue;
        $source = $byUrl[$target] ?? null;
        if ($source === null) {
            $source = heBuildThumbFromTiles($tourDir, $target, $images . '/ht_node_thumb_1_' . $node . '_' . $id . '.webp');
            if ($source === null) continue;
            $byUrl[$target] = $source;
        }
        foreach ($missing as $v) {
            $dest = $images . '/ht_node_thumb_' . $v . '_' . $node . '_' . $id . '.webp';
            if (@copy($source, $dest)) $made[] = basename($dest);
        }
    }
    return $made;
}

/** Cuplikan 500x276 dari tile terkecil sisi depan (cf_0) panorama tujuan; null bila tidak bisa dibuat. */
function heBuildThumbFromTiles(string $tourDir, string $target, string $dest): ?string
{
    if (!function_exists('imagecreatefromwebp') || !function_exists('imagewebp')) return null;
    $tile = rtrim($tourDir, '/\\') . '/tiles/' . $target . '/cf_0/l_0/c_0/tile_0.webp';
    if (!is_file($tile)) return null;
    $src = @imagecreatefromwebp($tile);
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src);
    $ratio = 500 / 276;
    $cw = $w; $ch = (int) round($w / $ratio);
    if ($ch > $h) { $ch = $h; $cw = (int) round($h * $ratio); }
    $out = imagecreatetruecolor(500, 276);
    imagecopyresampled($out, $src, 0, 0, intdiv($w - $cw, 2), intdiv($h - $ch, 2), 500, 276, $cw, $ch);
    $ok = imagewebp($out, $dest, 80);
    return $ok && is_file($dest) ? $dest : null;
}

/** Judul panorama udara, aturan sama dengan tur (shell.html › AIR): "Drone", "Drone 2", "drone1", "drone_pantai", "Udara Timur". */
function heIsAirTitle(string $title): bool
{
    return preg_match('/^\s*(drone|udara)(?![a-z])/iu', $title) === 1;
}

/**
 * Tandai / lepas tanda panorama drone: <userdata cmsair="1">. Dipakai untuk panorama drone yang tidak bisa dikenali dari judulnya (mis. "default1")
 * dan belum dituju hotspot drone. Pemutar Pano2VR mengabaikan atribut ini; tur Badung membacanya (shell.html › isAirScene). true = ada yang berubah.
 */
function heMarkAir(DOMDocument $dom, string $nodeId, bool $on): bool
{
    $user = (new DOMXPath($dom))->query('//panorama[@id=' . hcLiteral($nodeId) . ']/userdata')?->item(0);
    if (!$user instanceof DOMElement) throw new RuntimeException('Panorama ' . $nodeId . ' tidak punya data panorama di pano.xml, jadi tidak bisa ditandai sebagai drone.');
    if (($user->getAttribute('cmsair') === '1') === $on) return false;
    if ($on) $user->setAttribute('cmsair', '1'); else $user->removeAttribute('cmsair');
    return true;
}

/**
 * Format hotspot proyek (skin Badung): menuju panorama drone = skin drone_icon_project, menuju panorama darat = hotspot_darat_project
 * (dari panorama drone pun tetap skin darat; tur menggambarnya sebagai "drone ke darat"). Skin tur mengenali panorama drone dari tujuan
 * hotspot drone_icon_project, jadi skin drone yang menuju panorama darat membuat panorama darat itu ikut dianggap drone (gaya semua
 * hotspotnya salah), dan skin darat yang menuju panorama drone tampil sebagai hotspot darat. Dua kesalahan itu ditolak di sini.
 * Mengembalikan ['air' => [url-id => true], 'ground' => [url-id => true]]; kunci = isi {…} di url (node ID atau Custom Node ID).
 */
function heSceneKinds(DOMXPath $xpath, array $airRefs = []): array
{
    $air = []; $ids = [];
    foreach ($xpath->query('//panorama') ?: [] as $pano) {
        if (!$pano instanceof DOMElement) continue;
        $user = $xpath->query('./userdata', $pano)?->item(0);
        $keys = array_filter([$pano->getAttribute('id'), $user instanceof DOMElement ? trim($user->getAttribute('customnodeid')) : '']);
        foreach ($keys as $key) $ids[$key] = $keys;
        if ($user instanceof DOMElement && (heIsAirTitle($user->getAttribute('title')) || $user->getAttribute('cmsair') === '1')) foreach ($keys as $key) $air[$key] = true;
    }
    foreach ($airRefs as $ref) foreach ($ids[$ref] ?? [$ref] as $key) $air[$key] = true;   // node drone di tab Data + scene bernama Drone/Udara di Smart Kit
    $target = static fn(DOMElement $h): string => preg_match('/^\{([^}]+)\}$/', trim($h->getAttribute('url')), $m) ? $m[1] : '';
    foreach ($xpath->query('//hotspot[@skinid="drone_icon_project"]') ?: [] as $h) if ($h instanceof DOMElement && ($t = $target($h)) !== '') foreach ($ids[$t] ?? [$t] as $key) $air[$key] = true;
    $ground = [];   // pasti darat = dituju hotspot darat dari panorama yang BUKAN drone
    foreach ($xpath->query('//panorama[not(@id="")]/hotspots/hotspot[@skinid="hotspot_darat_project"]') ?: [] as $h) {
        if (!$h instanceof DOMElement || ($t = $target($h)) === '' || isset($air[$t])) continue;
        $src = $h->parentNode?->parentNode; if ($src instanceof DOMElement && isset($air[$src->getAttribute('id')])) continue;
        foreach ($ids[$t] ?? [$t] as $key) $ground[$key] = true;
    }
    return ['air' => $air, 'ground' => $ground];
}

function heCheckFormat(array $kinds, string $skin, string $url, string $label): void
{
    if (!preg_match('/^\{([^}]+)\}$/', $url, $m)) return;
    $t = $m[1];
    if ($skin === 'door_icon_project' && isset($kinds['air'][$t])) throw new RuntimeException($label . ': panorama tujuan ' . $t . ' adalah panorama drone, jadi tidak bisa memakai jenis "Pintu". Pilih "Drone". Tidak ada yang diubah.');
    if ($skin === 'hotspot_darat_project' && isset($kinds['air'][$t])) throw new RuntimeException($label . ': panorama tujuan ' . $t . ' adalah panorama drone, jadi jenisnya harus "Drone" (skin drone_icon_project). Tidak ada yang diubah.');
    if ($skin === 'drone_icon_project' && !isset($kinds['air'][$t]) && isset($kinds['ground'][$t])) throw new RuntimeException($label . ': panorama tujuan ' . $t . ' adalah panorama darat, jadi jenisnya harus "Hotspot darat" atau "Drone ke darat" (skin hotspot_darat_project). Tidak ada yang diubah.');
}

/** Terapkan operasi ke satu panorama. Mengembalikan ['updated' => n, 'deleted' => n, 'added' => [id baru...], 'changed' => bool]. */
function heApply(string $projectRoot, string $locationId, array $in, array $airRefs = []): array
{
    $panoFile = hcFindPano($projectRoot, $locationId);
    if ($panoFile === null) throw new RuntimeException('pano.xml lokasi tidak ditemukan.');
    $tourDir = dirname($panoFile);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
    foreach (['update' => 300, 'delete' => 300, 'add' => 100] as $field => $limit) {
        $in[$field] = array_slice((array) ($in[$field] ?? []), 0, $limit);
    }
    $availableSkins = [];
    $skinJsPath = $tourDir . '/skin.js';
    if (is_file($skinJsPath)) {
        $skinJs = (string) @file_get_contents($skinJsPath);
        foreach (['hotspot_darat_project', 'drone_icon_project', 'door_icon_project'] as $candidateSkin) {
            if (str_contains($skinJs, 'SkinHotspotClass_' . $candidateSkin)) $availableSkins[] = $candidateSkin;
        }
    }
    $memory = [];
    // tanda panorama drone dipasang dulu, supaya jenis hotspot yang ikut disimpan diperiksa dengan golongan panorama yang baru
    $airNode = array_key_exists('air', $in) ? heId($in['nodeId'] ?? '', 'Panorama') : '';
    $airChanged = $airNode !== '' && heMarkAir($dom, $airNode, (bool) $in['air']);
    $result = $airChanged && $in['update'] === [] && $in['delete'] === [] && $in['add'] === []
        ? ['updated' => 0, 'deleted' => 0, 'added' => [], 'changed' => false]
        : heEditNode($dom, $in, $memory, $availableSkins, heSceneKinds(new DOMXPath($dom), $airRefs), $projectRoot);
    if ($airChanged) { $result['changed'] = true; $result['air'] = (bool) $in['air']; }
    if (!$result['changed']) return $result;
    $backupDirectory = cmsBackupEnsure($tourDir, 'media');
    if (!copy($panoFile, $backupDirectory . '/pano-before-hotspot-editor-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
    $xml = $dom->saveXML();
    if ($xml === false || file_put_contents($panoFile, $xml, LOCK_EX) === false) throw new RuntimeException('pano.xml gagal disimpan.');
    heEnsureHotspotMedia($tourDir, $dom);
    try { heEnsureHotspotThumbs($tourDir, $dom); } catch (Throwable) { /* thumbnail opsional: simpan hotspot tetap berhasil */ }
    try {
        $edits = array_filter(['hotspots' => $memory, 'panoramas' => $airChanged ? [$airNode => ['cmsair' => $in['air'] ? '1' : '']] : []]);
        if ($edits !== []) panoMemoryRecord($tourDir, $edits);
    }
    catch (Throwable) { /* memori hanya cadangan pemulihan */ }
    return $result;
}

/** Siapkan perubahan di memori. Pemanggil menentukan kapan seluruh dokumen disimpan. */
function heEditNode(DOMDocument $dom, array $in, array &$memory, array $availableSkins = [], ?array $kinds = null, string $projectRoot = ''): array
{
    $nodeId = heId($in['nodeId'] ?? '', 'Panorama');
    $updates = (array) ($in['update'] ?? []);
    $deletes = (array) ($in['delete'] ?? []);
    $adds = (array) ($in['add'] ?? []);
    if ($updates === [] && $deletes === [] && $adds === []) throw new RuntimeException('Tidak ada perubahan untuk disimpan.');
    $xpath = new DOMXPath($dom);
    $pano = $xpath->query('//panorama[@id=' . hcLiteral($nodeId) . ']')?->item(0);
    if (!$pano instanceof DOMElement) throw new RuntimeException('Panorama ' . $nodeId . ' tidak ditemukan di pano.xml.');
    $container = $xpath->query('./hotspots', $pano)?->item(0);
    $find = static fn(string $id): ?DOMElement => ($container instanceof DOMElement && ($el = $xpath->query('./hotspot[@id=' . hcLiteral($id) . ']', $container)?->item(0)) instanceof DOMElement) ? $el : null;

    // ---- validasi semua dulu (tidak ada yang ditulis sebelum semuanya lolos)
    $plan = ['update' => [], 'delete' => [], 'add' => []];
    $touched = [];
    $kinds ??= heSceneKinds($xpath);
    foreach ($updates as $i => $u) {
        if (!is_array($u)) throw new RuntimeException('Perubahan hotspot #' . ($i + 1) . ' tidak valid.');
        $id = heId($u['id'] ?? '', 'ID hotspot');
        if ($find($id) === null) throw new RuntimeException('Hotspot ' . $id . ' tidak ditemukan di ' . $nodeId . ' (mungkin tur sudah di-export ulang). Tidak ada yang diubah.');
        $fields = [];
        if (array_key_exists('title', $u)) $fields['title'] = heTitle($u['title']);
        if (array_key_exists('url', $u)) { $fields['url'] = heUrl($u['url']); heCheckFormat($kinds, $find($id)->getAttribute('skinid'), $fields['url'], 'Hotspot ' . $id); if ($projectRoot !== '') heCheckLocationTarget($projectRoot, $fields['url'], 'Hotspot ' . $id); }
        if (array_key_exists('pan', $u)) $fields['pan'] = heAngle($u['pan'], 'Pan hotspot ' . $id, 3600);
        if (array_key_exists('tilt', $u)) $fields['tilt'] = heAngle($u['tilt'], 'Tilt hotspot ' . $id, 90);
        if (array_key_exists('target', $u)) $fields['target'] = heTarget($u['target'], 'Arah tiba hotspot ' . $id);
        if (array_key_exists('size', $u)) {
            $fields['size'] = heSize($u['size'], 'Ukuran hotspot ' . $id);
            if (!panoHotspotCanSize($find($id))) throw new RuntimeException('Hotspot ' . $id . ' bukan hotspot 3D (use3D), jadi ukurannya diatur skin dan tidak bisa diubah dari sini. Tidak ada yang diubah.');
        }
        if ($fields !== []) { $plan['update'][$id] = $fields; $touched[$id] = true; }
    }
    foreach ($deletes as $id) {
        $id = heId($id, 'ID hotspot');
        if ($find($id) === null) throw new RuntimeException('Hotspot ' . $id . ' tidak ditemukan di ' . $nodeId . '. Tidak ada yang diubah.');
        $plan['delete'][$id] = true;
    }
    foreach (array_keys($plan['delete']) as $id) unset($plan['update'][$id]);   // dihapus = perubahan lain pada hotspot itu tidak berarti
    foreach ($adds as $i => $a) {
        if (!is_array($a)) throw new RuntimeException('Hotspot baru #' . ($i + 1) . ' tidak valid.');
        $skin = trim((string) ($a['skinid'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $skin)) throw new RuntimeException('Jenis hotspot baru #' . ($i + 1) . ' tidak valid.');
        $row = ['skin' => $skin, 'title' => heTitle($a['title'] ?? ''), 'url' => heUrl($a['url'] ?? ''), 'pan' => heAngle($a['pan'] ?? null, 'Pan hotspot baru', 3600), 'tilt' => heAngle($a['tilt'] ?? null, 'Tilt hotspot baru', 90),
            'fromNode' => preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', (string) ($a['copyFromNode'] ?? '')) ? (string) $a['copyFromNode'] : '', 'fromId' => preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', (string) ($a['copyFromId'] ?? '')) ? (string) $a['copyFromId'] : '',
            'keepTarget' => !empty($a['keepTarget']), 'size' => array_key_exists('size', $a) ? heSize($a['size'], 'Ukuran hotspot baru') : 100,
            'target' => array_key_exists('target', $a) ? heTarget($a['target'], 'Arah tiba hotspot baru') : ''];   // hasil Salin-Tempel: arah tiba (target) hotspot asal ikut, bila tujuannya sama
        if ($row['title'] === '') throw new RuntimeException('Hotspot baru #' . ($i + 1) . ' belum diberi judul.');
        heCheckFormat($kinds, $skin, $row['url'], 'Hotspot baru "' . $row['title'] . '"');
        if ($projectRoot !== '') heCheckLocationTarget($projectRoot, $row['url'], 'Hotspot baru "' . $row['title'] . '"');
        $row['template'] = heTemplate($xpath, $pano, $skin, $row['fromNode'], $row['fromId']);
        if (!$row['template'] && in_array($skin, $availableSkins, true)) {
            $row['template'] = $dom->createElement('hotspot');
            $row['template']->setAttribute('skinid', $skin);
        }
        if (!$row['template'] instanceof DOMElement) throw new RuntimeException('Belum ada hotspot contoh berjenis "' . $skin . '" di tur ini, jadi hotspot baru tidak bisa dibuat dari editor. Buat satu lewat Pano2VR dulu.');
        $plan['add'][] = $row;
    }
    if ($plan['update'] === [] && $plan['delete'] === [] && $plan['add'] === []) return ['updated' => 0, 'deleted' => 0, 'added' => [], 'changed' => false];

    // pastikan ada wadah <hotspots> bila perlu menambah
    if ($plan['add'] !== [] && !$container instanceof DOMElement) {
        $source = $xpath->query('//panorama/hotspots')?->item(0);
        $container = $dom->createElement('hotspots');
        if ($source instanceof DOMElement) {
            $container = $source->cloneNode(false);
            foreach ($xpath->query('./*[not(self::hotspot)]', $source) as $child) $container->appendChild($child->cloneNode(true));
        }
        $pano->appendChild($container);
    }

    // ---- terapkan ke DOM
    foreach ($plan['update'] as $id => $fields) {
        $el = $find($id);
        foreach ($fields as $name => $value) {
            if ($name === 'size') {   // ukuran: distance3D + cmssize; memori mencatat persennya ('' = kembali 100% = sama dengan export, catatan dihapus)
                if (panoHotspotSize($el) === $value) continue;
                panoHotspotSetSize($el, $value);
                $memory[$nodeId . '|' . $id]['size'] = $value === 100 ? '' : (string) $value;
                continue;
            }
            $text = in_array($name, ['pan', 'tilt'], true) ? hcFmt((float) $value) : (string) $value;
            if (in_array($name, ['pan', 'tilt'], true) ? hcSame((float) $el->getAttribute($name), (float) $value) : $el->getAttribute($name) === $text) continue;
            $el->setAttribute($name, $text);
            $memory[$nodeId . '|' . $id][$name] = $text;   // teks kosong = hapus catatan memori untuk field itu (aturan panoMemoryRecord)
        }
        if (array_key_exists('url', $fields)) heApplyLocationThumb($el, $projectRoot);
        if (isset($memory[$nodeId . '|' . $id]['pan']) || isset($memory[$nodeId . '|' . $id]['tilt'])) $memory[$nodeId . '|' . $id]['ref'] = trim($el->getAttribute('url'));   // tujuan saat posisi dicatat (pengaman tombol Load Hotspot)
    }
    foreach (array_keys($plan['delete']) as $id) {
        $el = $find($id);
        $previous = $el->previousSibling;
        if ($previous instanceof DOMText && trim($previous->nodeValue ?? '') === '') $previous->parentNode?->removeChild($previous);
        $el->parentNode?->removeChild($el);
    }
    $added = [];
    foreach ($plan['add'] as $row) {
        $used = []; $last = null;
        foreach ($xpath->query('./hotspot', $container) as $existing) { $used[strtolower($existing->getAttribute('id'))] = true; $last = $existing; }
        $n = 1; while (isset($used[strtolower(sprintf('Point%02d', $n))])) $n++;
        $newId = sprintf('Point%02d', $n);
        $new = $row['template']->cloneNode(false);
        $new->setAttribute('id', $newId);
        $new->setAttribute('title', $row['title']);
        $new->setAttribute('url', $row['url']);
        if (str_starts_with(strtolower($row['skin']), 'box_ui_location') && $row['url'] !== trim($row['template']->getAttribute('url'))) $new->removeAttribute('customimage');   // foto contoh lokasi lain = foto tujuan lain
        heApplyLocationThumb($new, $projectRoot);
        $new->setAttribute('pan', hcFmt($row['pan']));
        $new->setAttribute('tilt', hcFmt($row['tilt']));
        // 3D distort selalu aktif untuk hotspot navigasi baru (skin.js: ggUse3d = use3D), supaya menempel ke panorama seperti hotspot lain di tur.
        // Skin proyek memakai jarak dasarnya; skin lain (mis. ht_node dari Auto Hotspot Connect) memakai jarak hotspot sejenis di tur, atau 475.718 bila belum ada.
        if (!preg_match('/video|box_ui_location/i', (string) $row['skin'])) {
            $new->setAttribute('use3D', '1');
            if ((float) $new->getAttribute('distance3D') <= 0) {
                $base = 0.0;
                foreach ($xpath->query('//hotspot[@skinid=' . hcLiteral((string) $row['skin']) . '][@use3D="1"]') as $peer) {
                    $d = (float) $peer->getAttribute('distance3D');
                    if ($d > 0) { $base = $d; break; }
                }
                $new->setAttribute('distance3D', $base > 0 ? (string) $base : ($row['skin'] === 'drone_icon_project' ? '571.503' : '475.718'));
            }
            heEnsureCustomImage($xpath, $new);   // tanpa customimage skin mengabaikan use3D (hotspot datar)
        }
        // ukuran: contoh yang sudah diubah ukurannya dinormalkan dulu ke jarak dasarnya (cmssize contoh tidak ikut), lalu persen hotspot baru diterapkan
        if (panoHotspotCanSize($new)) panoHotspotSetSize($new, $row['size']);
        else $new->removeAttribute('cmssize');
        // hotspot baru memakai arah bawaan panorama tujuan (bisa diatur lewat kartu Audit); hasil Tempel dari hotspot yang tujuannya sama membawa arah tibanya
        if (!($row['keepTarget'] && trim($row['template']->getAttribute('url')) === $row['url'])) $new->removeAttribute('target');
        if ($row['target'] !== '') $new->setAttribute('target', $row['target']);   // arah tiba yang diatur di editor langsung
        $indent = ($last instanceof DOMElement && $last->previousSibling instanceof DOMText && trim($last->previousSibling->nodeValue ?? '') === '') ? $last->previousSibling->nodeValue : "\n      ";
        $anchor = $last instanceof DOMElement ? $last->nextSibling : null;
        $container->insertBefore($dom->createTextNode((string) $indent), $anchor);
        $container->insertBefore($new, $anchor);
        $added[] = $newId;
    }

    return ['updated' => count($plan['update']), 'deleted' => count($plan['delete']), 'added' => $added, 'changed' => true];
}
