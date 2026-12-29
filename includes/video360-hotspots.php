<?php
/**
 * Hotspot Video 360 di panorama tur (tab CMS "Video 360" › Hotspot di Panorama).
 *
 * Data: <project>/assets/360/hotspots.json, dibaca runtime Smart Kit badung-ui (frontends/badung-ui/js/video360-spots.js).
 *   videos.<id video> = { duration: detik (dihitung dari playlist HLS), title: { id, en, zh, ar }, thumb?: "thumb.webp?v=..." }
 *   list.<folder tur>  = [ id video, ... ]   video yang hanya muncul di daftar tombol Video 360 kanan atas, tanpa ikon di panorama (Jakarta, 12 lokasi baru)
 *   spots.<folder tur> = [ { node, video, pan, tilt, size? } ]   (size: persen, bawaan 100)   (sudut Pano2VR: pan positif = ke kiri)
 * Sengaja di luar pano.xml: hotspot tidak hilang saat tur di-export ulang dari Pano2VR.
 * Video = folder <project>/assets/360/videos/<id>/ berisi master.m3u8 (HLS) dan thumbnail thumb.<ext>.
 */
declare(strict_types=1);

const V360_ID_RE = '/^[a-z0-9](?:[a-z0-9_-]{0,62}[a-z0-9])?$/i';
const V360_NODE_RE = '/^[A-Za-z0-9_-]{1,64}$/';
const V360_TOUR_RE = '/^[A-Za-z0-9][A-Za-z0-9_.-]{0,95}$/';
const V360_THUMB_RE = '/^thumb\.(webp|jpg|jpeg|png)(\?v=\d{1,12})?$/';
const V360_LANGS = ['id', 'en', 'zh', 'ar', 'ru', 'ja'];
const V360_NOTE = 'Hotspot Video 360 di panorama tur. DIKELOLA CMS (tab Video 360 › Hotspot di Panorama). Digambar front-end Smart Kit badung-ui (frontends/badung-ui/js/video360-spots.js), BUKAN di pano.xml, jadi tidak hilang saat export ulang Pano2VR. spots.<folder tur>[] = { node: id panorama, video: id folder di assets/360/videos, pan/tilt: sudut Pano2VR (pan positif = ke kiri) tempat titik hotspot, size: ukuran dalam persen (opsional, bawaan 100) }. videos.<id> = { duration: detik, title: judul per bahasa (id/en/zh/ar), thumb: berkas thumbnail di folder video (bawaan thumb.webp), nadir: besar tutup bulat di titik bawah video untuk menutupi perekam, derajat dari nadir (0 = tanpa tutup, tidak diisi = 25) }. Diputar lewat window.GV360 (assets/360/player).';

function v360HsFile(string $assetsBaseRoot): string { return rtrim($assetsBaseRoot, '/\\') . '/360/hotspots.json'; }
function v360VideosRoot(string $assetsBaseRoot): string { return rtrim($assetsBaseRoot, '/\\') . '/360/videos'; }

/** Isi hotspots.json apa adanya (array kosong bila belum ada / rusak). */
function v360HsRead(string $file): array
{
    if (!is_file($file)) return ['videos' => [], 'spots' => [], 'list' => []];
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) return ['videos' => [], 'spots' => [], 'list' => []];
    return ['videos' => is_array($data['videos'] ?? null) ? $data['videos'] : [], 'spots' => is_array($data['spots'] ?? null) ? $data['spots'] : [], 'list' => is_array($data['list'] ?? null) ? $data['list'] : []];
}

require_once __DIR__ . '/video360-converter.php';

/** Durasi video (detik, dibulatkan): .meta.json → playlist HLS → ffprobe single-file; 0 bila tidak terbaca. */
function v360Duration(string $videoDir): int
{
    $meta = v360ReadMeta($videoDir);
    if (isset($meta['duration']) && (int) $meta['duration'] > 0) return (int) $meta['duration'];

    $master = $videoDir . '/master.m3u8';
    if (is_file($master)) {
        $variant = '';
        foreach (preg_split('/\r?\n/', (string) file_get_contents($master)) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && $line[0] !== '#') { $variant = $line; break; }
        }
        if ($variant !== '' && !str_contains($variant, '..') && !preg_match('~^[a-z]+:~i', $variant)) {
            $playlist = $videoDir . '/' . $variant;
            if (is_file($playlist)) {
                preg_match_all('/#EXTINF:\s*([\d.]+)/', (string) file_get_contents($playlist), $m);
                $sum = (int) round(array_sum(array_map('floatval', $m[1] ?? [])));
                if ($sum > 0) return $sum;
            }
        }
    }

    foreach (['video.webm', 'video.mp4'] as $single) {
        $f = $videoDir . '/' . $single;
        if (is_file($f)) {
            $bin = voFfmpeg();
            if ($bin) {
                try {
                    $p = voProbe($bin, $f);
                    if (($p['dur'] ?? 0) > 0) return (int) round((float) $p['dur']);
                } catch (Throwable) {}
            }
            break;
        }
    }
    return 0;
}

/** Folder video yang ada: id => { ready, mode, duration, thumb (nama berkas atau '') }. */
function v360Videos(string $assetsBaseRoot): array
{
    $root = v360VideosRoot($assetsBaseRoot);
    $out = [];
    if (!is_dir($root)) return $out;
    foreach (new DirectoryIterator($root) as $entry) {
        if ($entry->isDot() || !$entry->isDir()) continue;
        $id = $entry->getFilename();
        if (!preg_match(V360_ID_RE, $id)) continue;
        $dir = $entry->getPathname();
        $thumb = '';
        foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) if (is_file($dir . '/thumb.' . $ext)) { $thumb = 'thumb.' . $ext; break; }
        $fmt = v360DetectFormat($dir);
        $out[$id] = ['ready' => $fmt['ready'], 'mode' => $fmt['mode'], 'duration' => v360Duration($dir), 'thumb' => $thumb, 'thumbTime' => $thumb !== '' ? (int) filemtime($dir . '/' . $thumb) : 0];
    }
    uksort($out, 'strnatcasecmp');
    return $out;
}

function v360Clean(mixed $text, int $max): string
{
    $text = trim(strip_tags(str_replace(["\r", "\n", "\t"], ' ', (string) $text)));
    $text = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $text);
    $text = (string) preg_replace('/\s{2,}/u', ' ', $text);
    return mb_substr($text, 0, $max);
}

function v360Humanize(string $id): string { return ucwords(str_replace(['-', '_'], ' ', $id)); }

/**
 * Validasi + rapikan data dari editor. $videos = v360Videos() (folder yang benar-benar ada).
 * $tours = daftar folder tur yang dikenal (kosong = tidak diperiksa). Melempar RuntimeException dengan pesan yang bisa ditampilkan.
 */
function v360Normalize(array $raw, array $videos, array $tours = []): array
{
    $tourSet = array_flip(array_map('strval', $tours));
    $spots = [];
    $total = 0;
    foreach ((array) ($raw['spots'] ?? []) as $tour => $list) {
        $tour = (string) $tour;
        if (!preg_match(V360_TOUR_RE, $tour)) throw new RuntimeException('Nama folder tur tidak valid: ' . $tour);
        if ($tourSet !== [] && !isset($tourSet[$tour])) throw new RuntimeException('Tur "' . $tour . '" tidak ada di project ini.');
        if (!is_array($list)) continue;
        $clean = [];
        $seen = [];
        foreach ($list as $i => $s) {
            if (!is_array($s)) continue;
            $node = (string) ($s['node'] ?? ''); $video = (string) ($s['video'] ?? '');
            if (!preg_match(V360_NODE_RE, $node)) throw new RuntimeException('Panorama hotspot ke-' . ($i + 1) . ' di ' . $tour . ' tidak valid.');
            if (!preg_match(V360_ID_RE, $video) || !isset($videos[$video])) throw new RuntimeException('Video "' . $video . '" (hotspot di ' . $tour . ' › ' . $node . ') tidak ada di assets/360/videos.');
            $pan = $s['pan'] ?? null; $tilt = $s['tilt'] ?? null;
            if (!is_numeric($pan) || !is_numeric($tilt)) throw new RuntimeException('Posisi hotspot ' . $video . ' di ' . $tour . ' › ' . $node . ' tidak valid.');
            $pan = fmod((float) $pan + 180.0, 360.0); if ($pan < 0) $pan += 360.0; $pan = round($pan - 180.0, 2);
            $tilt = round(max(-90.0, min(90.0, (float) $tilt)), 2);
            $key = $node . '|' . $video . '|' . $pan . '|' . $tilt;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $row = ['node' => $node, 'video' => $video, 'pan' => $pan, 'tilt' => $tilt];
            $size = isset($s['size']) && is_numeric($s['size']) ? (int) round(max(20.0, min(300.0, (float) $s['size']))) : 100;   // ukuran kartu/ikon dalam persen (Panorama Editor); 100 = bawaan, tidak ditulis
            if ($size !== 100) $row['size'] = $size;
            $clean[] = $row;
        }
        if (count($clean) > 60) throw new RuntimeException('Terlalu banyak hotspot di ' . $tour . ' (maks. 60).');
        if ($clean !== []) { $spots[$tour] = $clean; $total += count($clean); }
    }
    ksort($spots, SORT_NATURAL | SORT_FLAG_CASE);

    $lists = [];   // video daftar kanan atas (tanpa ikon di panorama): urutan dipertahankan, folder yang sudah tidak ada dilewati
    foreach ((array) ($raw['list'] ?? []) as $tour => $ids) {
        $tour = (string) $tour;
        if (!preg_match(V360_TOUR_RE, $tour) || !is_array($ids)) continue;
        $keep = array_values(array_unique(array_filter(array_map('strval', array_filter($ids, 'is_scalar')), static fn(string $v): bool => (bool) preg_match(V360_ID_RE, $v) && isset($videos[$v]))));
        if ($keep !== []) $lists[$tour] = array_slice($keep, 0, 60);
    }
    ksort($lists, SORT_NATURAL | SORT_FLAG_CASE);

    $metaIn = (array) ($raw['videos'] ?? []);
    $meta = [];
    foreach ($videos as $id => $info) {
        $in = is_array($metaIn[$id] ?? null) ? $metaIn[$id] : [];
        $used = false;
        foreach ($spots as $list) foreach ($list as $s) if ($s['video'] === $id) { $used = true; break 2; }
        if (!$used) foreach ($lists as $ids) if (in_array((string) $id, $ids, true)) { $used = true; break; }
        if (!$used && $in === []) continue;   // video tanpa hotspot dan tanpa judul tidak perlu dicatat
        $title = [];
        foreach (V360_LANGS as $lang) { $t = v360Clean(($in['title'] ?? [])[$lang] ?? '', 140); if ($t !== '') $title[$lang] = $t; }
        if (($title['id'] ?? '') === '') $title = ['id' => v360Humanize($id)] + $title;
        $row = ['duration' => (int) $info['duration'] > 0 ? (int) $info['duration'] : max(0, min(36000, (int) ($in['duration'] ?? 0))), 'title' => $title];
        // tutup bulat di titik bawah video (menutupi perekam): derajat dari nadir, 0 = tanpa tutup; tidak diisi = bawaan pemutar (25)
        if (isset($in['nadir']) && is_numeric($in['nadir'])) $row['nadir'] = (int) max(0, min(60, round((float) $in['nadir'])));
        // batas arah pandang (pemutar Badung): arc = lebar busur, front = arah tengahnya; tidak ada kolomnya di editor, jadi cukup dipertahankan
        if (isset($in['arc']) && is_numeric($in['arc'])) $row['arc'] = 0 + $in['arc'];
        if (isset($in['front']) && is_numeric($in['front'])) $row['front'] = 0 + $in['front'];
        $thumb = (string) ($in['thumb'] ?? '');
        if ($thumb !== '' && preg_match(V360_THUMB_RE, $thumb) && $info['thumb'] !== '' && strtok($thumb, '?') === $info['thumb']) $row['thumb'] = $thumb;
        elseif ($info['thumb'] !== '' && $info['thumb'] !== 'thumb.webp') $row['thumb'] = $info['thumb'] . '?v=' . $info['thumbTime'];   // runtime bawaan membaca thumb.webp
        $meta[$id] = $row;
    }
    return ['videos' => $meta, 'spots' => $spots, 'list' => $lists, 'count' => $total];
}

/** Tulis hotspots.json (cadangan isi lama di folder cadangan pusat CMS, lalu tulis atomik). */
function v360HsWrite(string $file, array $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder assets/360 tidak ada dan gagal dibuat.');
    if (is_file($file)) {
        $backup = cmsBackupEnsure($dir, 'video360-hotspots');
        if (!@copy($file, $backup . '/hotspots-' . date('Ymd-His') . '.json')) throw new RuntimeException('Cadangan hotspots.json gagal dibuat.');
        $old = glob($backup . '/hotspots-*.json') ?: [];
        sort($old);
        foreach (array_slice($old, 0, max(0, count($old) - 40)) as $f) @unlink($f);
    }
    $out = ['_catatan' => V360_NOTE, 'version' => 1, 'videos' => (object) $data['videos'], 'spots' => (object) $data['spots']];
    if (!empty($data['list'])) $out['list'] = (object) $data['list'];
    $json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $json, LOCK_EX) === false) throw new RuntimeException('hotspots.json gagal ditulis (izin folder?).');
    if (!@rename($tmp, $file)) { @unlink($file); if (!@rename($tmp, $file)) { @unlink($tmp); throw new RuntimeException('hotspots.json gagal diganti.'); } }
}

/** Simpan thumbnail kiriman editor (data URL PNG/JPEG/WebP, sudah dipotong 16:10 di peramban) sebagai thumb.<ext>. Mengembalikan nilai "thumb" untuk hotspots.json. */
function v360SaveThumb(string $assetsBaseRoot, string $video, string $dataUrl): string
{
    if (!preg_match(V360_ID_RE, $video)) throw new RuntimeException('ID video tidak valid.');
    $dir = v360VideosRoot($assetsBaseRoot) . '/' . $video;
    if (!is_dir($dir)) throw new RuntimeException('Folder video tidak ditemukan.');
    if (!preg_match('~^data:image/(png|jpeg|webp);base64,~', $dataUrl, $m)) throw new RuntimeException('Thumbnail harus PNG, JPG, atau WebP.');
    $bin = base64_decode(substr($dataUrl, strlen($m[0])), true);
    if ($bin === false || $bin === '' || strlen($bin) > 3 * 1024 * 1024) throw new RuntimeException('Thumbnail rusak atau melebihi 3 MB.');
    $info = @getimagesizefromstring($bin);
    $map = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) throw new RuntimeException('Berkas bukan gambar PNG/JPG/WebP yang valid.');
    if ($info[0] < 160 || $info[1] < 100 || $info[0] > 4000 || $info[1] > 4000) throw new RuntimeException('Ukuran thumbnail tidak wajar (160-4000 px).');
    $name = 'thumb.' . $map[$info[2]];
    $tmp = $dir . '/.' . $name . '.tmp';
    if (file_put_contents($tmp, $bin, LOCK_EX) === false) throw new RuntimeException('Thumbnail gagal disimpan (izin folder?).');
    foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) if ('thumb.' . $ext !== $name && is_file($dir . '/thumb.' . $ext)) @unlink($dir . '/thumb.' . $ext);
    if (!@rename($tmp, $dir . '/' . $name)) { @unlink($dir . '/' . $name); if (!@rename($tmp, $dir . '/' . $name)) { @unlink($tmp); throw new RuntimeException('Thumbnail gagal diganti.'); } }
    return $name . '?v=' . time();
}

/** Video diganti nama di tab Video 360: ikutkan semua acuan di hotspots.json. Mengembalikan jumlah hotspot yang ikut berubah. */
function v360RenameVideo(string $assetsBaseRoot, string $old, string $new): int
{
    $file = v360HsFile($assetsBaseRoot);
    if (!is_file($file)) return 0;
    $raw = v360HsRead($file);
    $n = 0;
    foreach ($raw['spots'] as $tour => &$list) if (is_array($list)) foreach ($list as &$s) if (is_array($s) && ($s['video'] ?? '') === $old) { $s['video'] = $new; $n++; }
    unset($list, $s);
    foreach ($raw['list'] as &$ids) if (is_array($ids)) foreach ($ids as &$v) if ($v === $old) { $v = $new; $n++; }
    unset($ids, $v);
    if (isset($raw['videos'][$old])) { $raw['videos'][$new] = $raw['videos'][$old]; unset($raw['videos'][$old]); }
    elseif ($n === 0) return 0;
    v360HsWrite($file, v360Normalize($raw, v360Videos($assetsBaseRoot)));
    return $n;
}

/** Video dihapus di tab Video 360: buang hotspot dan judulnya supaya tur tidak menampilkan hotspot yang tak bisa diputar. */
function v360RemoveVideo(string $assetsBaseRoot, string $id): int
{
    $file = v360HsFile($assetsBaseRoot);
    if (!is_file($file)) return 0;
    $raw = v360HsRead($file);
    $n = 0;
    foreach ($raw['spots'] as $tour => $list) {
        if (!is_array($list)) continue;
        $keep = array_values(array_filter($list, static fn($s) => !is_array($s) || ($s['video'] ?? '') !== $id));
        $n += count($list) - count($keep);
        $raw['spots'][$tour] = $keep;
    }
    foreach ($raw['list'] as $tour => $ids) {
        if (!is_array($ids)) continue;
        $keep = array_values(array_filter($ids, static fn($v) => $v !== $id));
        $n += count($ids) - count($keep);
        $raw['list'][$tour] = $keep;
    }
    $had = isset($raw['videos'][$id]);
    unset($raw['videos'][$id]);
    if ($n === 0 && !$had) return 0;
    v360HsWrite($file, v360Normalize($raw, v360Videos($assetsBaseRoot)));
    return $n;
}

/** Video yang bisa dibuka pengunjung per tur: daftar kanan atas (list) lalu ikon di panorama (spots); tiap video dihitung sekali per tur. */
function v360TourVideos(array $data): array
{
    $out = [];
    foreach ((array) ($data['list'] ?? []) as $tour => $ids) foreach ((array) $ids as $id) if (is_string($id) && $id !== '') $out[(string) $tour][$id] = 'daftar';
    foreach ((array) ($data['spots'] ?? []) as $tour => $spots) foreach ((array) $spots as $s) if (is_array($s) && ($s['video'] ?? '') !== '') $out[(string) $tour][(string) $s['video']] = 'hotspot';
    return $out;
}

/** Folder tur (berisi pano.xml) dengan nama $tour ada di project ini? Sama dengan pemindai CMS: maks. 5 tingkat, nama folder = id lokasi. */
function v360TourExists(string $projectRoot, string $tour): bool
{
    if (!preg_match(V360_TOUR_RE, $tour)) return false;
    $root = rtrim($projectRoot, '/\\');
    for ($depth = 0, $prefix = ''; $depth < 5; $depth++, $prefix .= '*/') {
        if (glob($root . '/' . $prefix . $tour . '/pano.xml') ?: []) return true;
    }
    return false;
}

/** Apakah front-end Smart Kit project ini menggambar hotspot Video 360 (frontend.json mendaftarkan js/video360-spots.js)? */
function v360RuntimeReady(string $projectRoot): bool
{
    foreach (glob(rtrim($projectRoot, '/\\') . '/smart-kit/frontends/*/frontend.json') ?: [] as $f) {
        $j = json_decode((string) file_get_contents($f), true);
        if (is_array($j) && in_array('js/video360-spots.js', (array) ($j['script'] ?? []), true)) return true;
    }
    return false;
}
