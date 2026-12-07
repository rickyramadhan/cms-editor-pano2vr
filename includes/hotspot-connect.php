<?php
declare(strict_types=1);

require_once __DIR__ . '/hotspot-editor.php';
require_once __DIR__ . '/backup-store.php';

/** Satu snapshot untuk graf, penamaan, pemilihan skin, dan validasi saat menyimpan.
 *  $sources = hotspotConnectSources(): nama file foto asli. File berawalan drone-/udara- dianggap panorama drone, walau judulnya kosong
 *  dan belum ada ikon drone yang menujunya (mis. Pantai Nyang Nyang), supaya drone dan darat bisa dibedakan. */
function hotspotConnectGraph(DOMDocument $dom, string $skinFile, array $sources = []): array
{
    $xpath = new DOMXPath($dom);
    $kinds = heSceneKinds($xpath);
    foreach ($sources as $id => $source) {
        if (!hotspotConnectIsDroneFile((string) $source['name'])) continue;
        $kinds['air'][$id] = true;
        unset($kinds['ground'][$id]);
    }
    $nodes = $aliases = $existing = $skinCounts = [];
    foreach ($xpath->query('//panorama[@id]') as $pano) {
        $id = $pano->getAttribute('id');
        $user = $xpath->query('./userdata', $pano)->item(0);
        $view = $xpath->query('./view', $pano)->item(0);
        $alias = trim($user?->getAttribute('customnodeid') ?? '');
        $aliases[$id] = $id;
        if ($alias !== '') $aliases[$alias] = $id;
        $air = isset($kinds['air'][$id]) || ($alias !== '' && isset($kinds['air'][$alias]));
        $lat = $user?->getAttribute('latitude');
        $lng = $user?->getAttribute('longitude');
        $gpsFrom = 'pano';
        if ((float) $lat == 0 && (float) $lng == 0) {   // pano.xml tanpa GPS (mis. Pantai Petitenget): pakai GPS EXIF foto aslinya
            $photo = hotspotConnectPhotoGps($sources[$id]['path'] ?? null);
            if ($photo !== null) { [$lat, $lng] = $photo; $gpsFrom = 'photo'; } else $gpsFrom = '';
        }
        $nodes[$id] = ['id' => $id, 'alias' => $alias, 'title' => $user?->getAttribute('title'),
            'lat' => $lat, 'lng' => $lng, 'gpsFrom' => $gpsFrom,
            'north' => $view?->hasAttribute('pannorth') ? $view->getAttribute('pannorth') : $user?->getAttribute('heading'),
            'air' => $air, 'file' => (string) ($sources[$id]['name'] ?? ''),
            'height' => $air ? hotspotConnectDroneHeight($sources[$id]['path'] ?? null) : null, 'links' => []];
    }
    foreach ($xpath->query('//panorama/hotspots/hotspot') as $spot) {
        $from = $spot->parentNode->parentNode->getAttribute('id');
        if (!preg_match('/^\{([^}]+)\}$/D', trim($spot->getAttribute('url')), $m)) continue;
        $to = $aliases[$m[1]] ?? null;
        if ($to === null || $from === $to) continue;
        $id = $spot->getAttribute('id');
        $skin = $spot->getAttribute('skinid');
        $nodes[$from]['links'][] = ['id' => $id, 'to' => $to, 'title' => $spot->getAttribute('title'),
            'pan' => (float) $spot->getAttribute('pan'), 'tilt' => (float) $spot->getAttribute('tilt')];
        $existing[$from][$to] = true;
        if (preg_match('/^[a-z0-9_-]{1,80}$/iD', $skin) && !preg_match('/video|box_ui_location/i', $skin)) {
            $skinCounts[$skin] = 1 + ($skinCounts[$skin] ?? 0);
        }
    }
    arsort($skinCounts);
    $skins = array_keys($skinCounts);
    // Tur kosong dapat memakai template navigasi yang memang didaftarkan oleh skin hasil export.
    $skinSource = (string) @file_get_contents($skinFile);
    foreach (['hotspot_darat_project', 'drone_icon_project', 'ht_node'] as $skin) {
        if (!in_array($skin, $skins, true) && preg_match('/[\'"]' . $skin . '[\'"]/', $skinSource)) $skins[] = $skin;
    }
    return compact('nodes', 'existing', 'skins', 'kinds');
}

function hotspotConnectIsDroneFile(string $name): bool
{
    return preg_match('/^(drone|udara)(?:[-_\s]|\d|$)/i', $name) === 1;
}

/** Foto panorama asli per node (dari project.p2vr di folder <project>-proj/<tur>/): ['name' => nama file tanpa folder/ekstensi, 'path' => jalur file bila ada]. Kosong bila proyek Pano2VR tidak ada. */
function hotspotConnectSources(string $tourFile): array
{
    $tour = dirname($tourFile);
    $projects = dirname($tour);
    $projectDir = dirname($projects) . '/' . basename($projects) . '-proj/' . basename($tour);
    $xml = is_file($projectDir . '/project.p2vr') ? (string) @file_get_contents($projectDir . '/project.p2vr') : '';
    $sources = [];
    if ($xml !== '' && preg_match_all('~<panorama>(.*?)</panorama>~s', $xml, $blocks)) {
        foreach ($blocks[1] as $block) {
            if (!preg_match('~<id>(node\d+)</id>~', $block, $id) || !preg_match('~<filename>([^<]+)</filename>~', $block, $file)) continue;
            $rel = str_replace('\\', '/', html_entity_decode($file[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
            $base = pathinfo($rel, PATHINFO_FILENAME);
            if ($base === '') continue;
            $path = preg_match('~^([a-z]:)?/~i', $rel) ? $rel : $projectDir . '/' . $rel;
            $sources[$id[1]] = ['name' => $base, 'path' => is_file($path) ? $path : null];
        }
    }
    return $sources;
}

/** @return array<string,string> node => nama file foto asli */
function hotspotConnectSourceNames(string $tourFile): array
{
    return array_map(static fn(array $s): string => $s['name'], hotspotConnectSources($tourFile));
}

/** Tinggi drone (m) dari data DJI di awal file foto (XMP drone-dji:RelativeAltitude = tinggi di atas titik lepas landas). Null bila tidak ada. */
function hotspotConnectDroneHeight(?string $path): ?float
{
    if ($path === null || !is_file($path)) return null;
    $head = (string) @file_get_contents($path, false, null, 0, 262144);
    if (!preg_match('/RelativeAltitude="\s*([-+]?\d+(?:\.\d+)?)"/', $head, $m)) return null;
    $height = abs((float) $m[1]);
    return $height >= 1 && $height <= 1000 ? round($height, 1) : null;
}

/** GPS [lat, lng] dari EXIF foto asli. Null bila tidak ada, 0,0, atau ekstensi exif tidak aktif. */
function hotspotConnectPhotoGps(?string $path): ?array
{
    if ($path === null || !is_file($path) || !function_exists('exif_read_data')) return null;
    $gps = (@exif_read_data($path, 'GPS', true) ?: [])['GPS'] ?? [];
    if (!isset($gps['GPSLatitude'], $gps['GPSLongitude'])) return null;
    $degrees = static function ($parts): ?float {
        if (!is_array($parts) || count($parts) < 3) return null;
        $value = 0.0;
        foreach (array_slice(array_values($parts), 0, 3) as $i => $part) {
            [$num, $den] = array_pad(explode('/', (string) $part, 2), 2, '1');
            if (!is_numeric($num) || !is_numeric($den) || (float) $den == 0) return null;
            $value += ((float) $num / (float) $den) / (60 ** $i);
        }
        return $value;
    };
    $lat = $degrees($gps['GPSLatitude']);
    $lng = $degrees($gps['GPSLongitude']);
    if ($lat === null || $lng === null || ($lat == 0 && $lng == 0) || $lat > 90 || $lng > 180) return null;
    if (strtoupper((string) ($gps['GPSLatitudeRef'] ?? 'N')) === 'S') $lat = -$lat;
    if (strtoupper((string) ($gps['GPSLongitudeRef'] ?? 'E')) === 'W') $lng = -$lng;
    return [round($lat, 7), round($lng, 7)];
}

/** Batasi perubahan ke tautan internal baru dan judul kosong yang ditinjau operator. */
function hotspotConnectPrepare(DOMDocument $dom, array $graph, array $groups, callable $progress): array
{
    $nodes = $graph['nodes'];
    $existing = $graph['existing'];
    $memory = $counts = [];
    foreach ($groups as $group) {
        $from = heId($group['from'] ?? '', 'Panorama');
        if (!isset($nodes[$from]) || isset($counts[$from])) throw new RuntimeException('Grup panorama tidak valid.');
        $links = array_column($nodes[$from]['links'], null, 'id');
        $in = ['nodeId' => $from, 'add' => [], 'update' => []];
        foreach ($group['items'] ?? [] as $item) {
            $to = (string) ($item['to'] ?? '');
            $title = heTitle($item['title'] ?? '');
            if (!isset($nodes[$to]) || $to === $from || $title === '') throw new RuntimeException('Tujuan atau judul hotspot tidak valid.');
            if (isset($item['id'])) {
                $id = heId($item['id'], 'Hotspot');
                $link = $links[$id] ?? null;
                if (!$link || $link['to'] !== $to || trim($link['title']) !== '') throw new RuntimeException('Judul atau tujuan hotspot sudah berubah. Periksa ulang.');
                $in['update'][] = compact('id', 'title');
                unset($links[$id]);
            } else {
                if (isset($existing[$from][$to])) throw new RuntimeException('Koneksi sudah tersedia. Periksa ulang.');
                $existing[$from][$to] = true;
                $skin = (string) ($item['skin'] ?? '');
                if (!in_array($skin, $graph['skins'], true)) throw new RuntimeException('Skin navigasi tidak tersedia.');
                $add = ['title' => $title, 'url' => '{' . $to . '}', 'skinid' => $skin, 'pan' => $item['pan'] ?? null, 'tilt' => $item['tilt'] ?? null];
                if (isset($item['size'])) $add['size'] = $item['size'];   // drone ke darat: kartu diperkecil (heSize memvalidasi)
                $in['add'][] = $add;
            }
        }
        $result = heEditNode($dom, $in, $memory, $graph['skins'], $graph['kinds']);
        $counts[$from] = count($result['added']) + $result['updated'];
        $progress($from);
    }
    if (!$counts) throw new RuntimeException('Pilih setidaknya satu perubahan.');
    return compact('counts', 'memory');
}

function hotspotConnectCommit(string $file, string $original, DOMDocument $dom): void
{
    $directory = cmsBackupEnsure(dirname($file), 'media');
    $lock = fopen($directory . '/hotspot-connect.lock', 'c');
    if (!$lock) throw new RuntimeException('Kunci penyimpanan tidak tersedia.');
    $tmp = null;
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Gagal mengunci penyimpanan.');
        if (file_get_contents($file) !== $original) throw new RuntimeException('pano.xml berubah. Muat ulang dan periksa kembali.');
        $backup = $directory . '/pano-before-auto-hotspot-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.xml';
        if (file_put_contents($backup, $original) !== strlen($original)) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
        $tmp = tempnam(dirname($file), '.auto-hs-');
        $xml = $dom->saveXML();
        if (!$tmp || $xml === false || file_put_contents($tmp, $xml) !== strlen($xml)) throw new RuntimeException('Gagal menyiapkan pano.xml.');
        if (PHP_OS_FAMILY !== 'Windows' && !chmod($tmp, fileperms($file) & 0777)) throw new RuntimeException('Gagal mempertahankan izin pano.xml.');
        if (!rename($tmp, $file)) throw new RuntimeException('Gagal mengganti pano.xml.');
        heEnsureHotspotMedia(dirname($file), $dom);   // media/hotspot.png / drone.png untuk customimage hotspot baru (kunci 3D distort)
    } finally {
        if ($tmp && is_file($tmp)) unlink($tmp);
        fclose($lock);
    }
}
