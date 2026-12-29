<?php
declare(strict_types=1);
/* Objek 3D: data per panorama ditulis bersama runtime ke <tur>/obj3d.js; index.html tur memuatnya. */
require_once __DIR__ . '/backup-store.php';

const OBJ3D_RUNTIME = __DIR__ . '/../assets/js/obj3d-runtime.js';

function obj3dNumber(mixed $v, float $min, float $max): float
{
    if (!is_int($v) && !is_float($v)) throw new RuntimeException('Angka objek tidak valid.');
    return round(max($min, min($max, (float) $v)), 2);
}

function obj3dText(mixed $v, int $max): string
{
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8') || mb_strlen($v) > $max) throw new RuntimeException('Teks objek tidak valid atau terlalu panjang.');
    return $v;
}

function obj3dId(mixed $v): string
{
    if (!is_string($v) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $v)) throw new RuntimeException('ID tidak valid.');
    return $v;
}

/** Teks per bahasa: {id: "...", en: "..."}; yang kosong dibuang. */
function obj3dTexts(mixed $v, int $max): object
{
    $out = [];
    foreach (is_array($v) ? $v : [] as $lang => $text) {
        if (!preg_match('/^[a-z]{2,3}$/', (string) $lang)) throw new RuntimeException('Kode bahasa tidak valid.');
        $text = trim(obj3dText($text, $max));
        if ($text !== '') $out[$lang] = $text;
    }
    return (object) $out;
}

function obj3dPoint(mixed $v): array
{
    if (!is_array($v)) throw new RuntimeException('Titik garis tidak valid.');
    return [obj3dNumber($v[0] ?? null, -360, 360), obj3dNumber($v[1] ?? null, -90, 90)];
}

/** Garis ukur: tombol di panorama yang membuka panah beserta angkanya. */
function obj3dMeasure(array $m): array
{
    $lines = [];
    foreach ((array) ($m['lines'] ?? []) as $l) {
        $points = array_map('obj3dPoint', array_values((array) ($l['points'] ?? [])));
        if (count($points) < 2 || count($points) > 80) throw new RuntimeException('Garis ukur harus punya 2 sampai 80 titik.');
        $color = (string) ($l['color'] ?? '#ffffff');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) throw new RuntimeException('Warna tidak valid.');
        $lines[] = [
            'id' => obj3dId($l['id'] ?? null), 'name' => obj3dTexts($l['name'] ?? [], 80),
            'value' => isset($l['value']) ? obj3dNumber($l['value'], 0, 10000000) : null,
            'unit' => in_array($l['unit'] ?? '', ['kilometer', 'centimeter'], true) ? $l['unit'] : 'meter',
            'color' => $color, 'width' => obj3dNumber($l['width'] ?? 6, 2, 16),
            'heads' => in_array($l['heads'] ?? '', ['end', 'none'], true) ? $l['heads'] : 'both',
            'points' => $points, 'label' => isset($l['label']) ? obj3dPoint($l['label']) : null,
        ];
    }
    if (count($lines) > 12) throw new RuntimeException('Maksimal 12 garis per tombol.');
    $view = isset($m['view']) ? ['pan' => obj3dNumber($m['view']['pan'] ?? null, -360, 360), 'tilt' => obj3dNumber($m['view']['tilt'] ?? null, -90, 90), 'fov' => obj3dNumber($m['view']['fov'] ?? null, 5, 170)] : null;
    return [
        'id' => obj3dId($m['id'] ?? null), 'pan' => obj3dNumber($m['pan'] ?? null, -360, 360), 'tilt' => obj3dNumber($m['tilt'] ?? null, -90, 90),
        'title' => obj3dTexts($m['title'] ?? [], 80), 'view' => $view, 'follow' => (bool) ($m['follow'] ?? true), 'clean' => (bool) ($m['clean'] ?? true),
        'time' => obj3dNumber($m['time'] ?? 6, 2, 15), 'shift' => obj3dNumber($m['shift'] ?? 0, -30, 30), 'lines' => $lines,
    ];
}

/** Hanya bidang yang dikenal yang disimpan; data ini dijalankan di browser pengunjung. */
function obj3dClean(array $in): array
{
    $nodes = [];
    foreach ((array) ($in['nodes'] ?? []) as $node => $scene) {
        $objects = [];
        foreach ((array) ($scene['objects'] ?? []) as $o) {
            $type = ($o['type'] ?? '') === 'image' ? 'image' : 'text';
            $item = [
                'id' => obj3dId($o['id'] ?? null), 'type' => $type,
                'pan' => obj3dNumber($o['pan'] ?? null, -360, 360), 'tilt' => obj3dNumber($o['tilt'] ?? null, -90, 90),
                'size' => obj3dNumber($o['size'] ?? 20, 2, 120), 'turn' => obj3dNumber($o['turn'] ?? 0, -90, 90),
                'lay' => obj3dNumber($o['lay'] ?? 0, -180, 180), 'roll' => obj3dNumber($o['roll'] ?? 0, -180, 180),
            ];
            if ($type === 'image') {
                $src = (string) ($o['src'] ?? '');
                if (!preg_match('~^media/obj3d/[a-z0-9_-]+\.(png|jpg|gif|webp)$~', $src)) throw new RuntimeException('Alamat gambar tidak valid.');
                $item['src'] = $src;
            } else {
                $item['text'] = obj3dText($o['text'] ?? '', 500);
                foreach (['color', 'bg'] as $k) {
                    $c = (string) ($o[$k] ?? '');
                    if ($c !== '' && !preg_match('/^#[0-9a-fA-F]{6}([0-9a-fA-F]{2})?$/', $c)) throw new RuntimeException('Warna tidak valid.');
                    $item[$k] = $c;
                }
            }
            $kind = (string) ($o['action']['type'] ?? 'none');
            $value = obj3dText($o['action']['value'] ?? '', 1000);
            if ($kind === 'url' && !preg_match('~^https?://~i', $value)) throw new RuntimeException('Tautan harus diawali http:// atau https://');
            if ($kind === 'node') obj3dId($value);
            $item['action'] = in_array($kind, ['url', 'node', 'popup'], true) ? ['type' => $kind, 'value' => $value] : ['type' => 'none', 'value' => ''];
            $objects[] = $item;
        }
        if (count($objects) > 100) throw new RuntimeException('Maksimal 100 objek per panorama.');
        $spots = [];
        foreach ((array) ($scene['spots'] ?? []) as $id => $s) {
            $spot = ['turn' => obj3dNumber($s['turn'] ?? 0, -90, 90), 'lay' => obj3dNumber($s['lay'] ?? 0, -180, 180), 'roll' => obj3dNumber($s['roll'] ?? 0, -180, 180)];
            if (array_filter($spot)) $spots[obj3dId((string) $id)] = $spot;
        }
        $measures = array_map(fn($m) => obj3dMeasure((array) $m), array_values((array) ($scene['measures'] ?? [])));
        if (count($measures) > 12) throw new RuntimeException('Maksimal 12 tombol garis ukur per panorama.');
        if ($objects || $spots || $measures) $nodes[obj3dId((string) $node)] = ['objects' => $objects, 'spots' => (object) $spots] + ($measures ? ['measures' => $measures] : []);
    }
    return ['nodes' => (object) $nodes];
}

function obj3dRead(string $tourDir): array
{
    $first = strtok((string) @file_get_contents($tourDir . '/obj3d.js'), "\n");
    $json = preg_match('/^window\.__OBJ3D_DATA=(.*);\r?$/', (string) $first, $m) ? json_decode($m[1], true) : null;
    return is_array($json) ? $json : ['nodes' => []];
}

function obj3dBackup(string $tourDir, string $file): void
{
    if (!is_file("$tourDir/$file")) return;
    $dir = cmsBackupEnsure($tourDir, 'history');
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder cadangan gagal dibuat.');
    if (!copy("$tourDir/$file", $dir . '/' . date('Ymd-His') . '-' . $file)) throw new RuntimeException('Cadangan ' . $file . ' gagal.');
}

function obj3dWrite(string $tourDir, array $data): void
{
    $html = (string) @file_get_contents("$tourDir/index.html");
    if (stripos($html, '</body>') === false) throw new RuntimeException('index.html tur tidak ditemukan atau tidak punya </body>.');
    // JSON_HEX_TAG: teks "</script>" tidak boleh keluar dari data.
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    obj3dBackup($tourDir, 'obj3d.js');
    if (file_put_contents("$tourDir/obj3d.js", "window.__OBJ3D_DATA=$json;\n" . file_get_contents(OBJ3D_RUNTIME), LOCK_EX) === false) throw new RuntimeException('obj3d.js gagal ditulis.');
    $tag = '<script src="obj3d.js?v=' . time() . '" data-obj3d></script>';
    $next = preg_replace('~<script src="obj3d\.js\?v=\d+" data-obj3d></script>~', $tag, $html, 1, $found);
    if (!$found) $next = substr_replace($html, $tag . "\n", strripos($html, '</body>'), 0);
    obj3dBackup($tourDir, 'index.html');
    if (file_put_contents("$tourDir/index.html", $next, LOCK_EX) === false) throw new RuntimeException('index.html gagal ditulis.');
}

/** Simpan gambar unggahan ke <tur>/media/obj3d/ dan kembalikan jalur relatifnya. */
function obj3dUpload(string $tourDir, string $tmp): string
{
    if (filesize($tmp) > 8 * 1024 * 1024) throw new RuntimeException('Gambar maksimal 8 MB.');
    $info = @getimagesize($tmp);
    $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if ($ext === null) throw new RuntimeException('Berkas harus gambar PNG, JPG, GIF, atau WebP.');
    $dir = "$tourDir/media/obj3d";
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder media/obj3d gagal dibuat.');
    $rel = 'media/obj3d/' . substr(sha1_file($tmp), 0, 16) . '.' . $ext;
    if (!is_file("$tourDir/$rel") && !copy($tmp, "$tourDir/$rel")) throw new RuntimeException('Gambar gagal disimpan.');
    return $rel;
}
