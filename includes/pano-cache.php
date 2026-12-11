<?php
declare(strict_types=1);

/**
 * Cache hasil urai pano.xml (dan berkas sumber lain) di data/cache/pano/.
 *
 * Banyak halaman CMS (sidebar, Dashboard, Inventaris, Video 360) mengurai pano.xml SEMUA tur pada tiap permintaan;
 * itu yang membuat pindah halaman terasa lambat. Hasil urai di sini disimpan per berkas + jenis, dengan kunci:
 * mtime + ukuran berkas sumber, tanda tambahan dari pemanggil ($extra, mis. mtime folder thumbnail) dan versi kode
 * pemanggil ($codeFile). Berkas berubah = kunci berubah = diurai ulang, jadi hasilnya selalu sama dengan tanpa cache.
 */
function panoCached(string $sourceFile, string $kind, string $extra, string $codeFile, callable $compute): mixed
{
    static $memo = [];
    $norm = str_replace('\\', '/', $sourceFile);
    clearstatcache(true, $norm);
    $st = @stat($norm);
    $key = md5(($st ? $st['mtime'] . ':' . $st['size'] : '-') . '|' . $extra . '|' . (string) @filemtime($codeFile) . '|' . (string) @filemtime(__FILE__));
    $id = $kind . '|' . strtolower($norm);
    if (isset($memo[$id]) && $memo[$id][0] === $key) return $memo[$id][1];
    $dir = dirname(__DIR__) . '/data/cache/pano';
    $file = $dir . '/' . preg_replace('/[^a-z0-9_-]+/i', '_', $kind) . '-' . md5(strtolower($norm)) . '.json';
    $row = @file_get_contents($file);
    if ($row !== false) {
        $row = json_decode($row, true);
        if (is_array($row) && ($row['key'] ?? '') === $key && array_key_exists('data', $row)) { $memo[$id] = [$key, $row['data']]; return $row['data']; }
    }
    $data = $compute();
    $memo[$id] = [$key, $data];
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $tmp = $file . '.' . getmypid() . '.tmp';
    $json = json_encode(['key' => $key, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    if ($json !== false && @file_put_contents($tmp, $json) !== false && !@rename($tmp, $file)) @unlink($tmp);
    return $data;
}

/** Tanda folder (mtime) untuk kunci $extra: menangkap berkas yang ditambah/dihapus langsung di dalamnya. */
function panoCacheDirSig(string ...$dirs): string
{
    $out = [];
    foreach ($dirs as $d) { clearstatcache(true, $d); $out[] = (string) @filemtime($d); }
    return implode(',', $out);
}
