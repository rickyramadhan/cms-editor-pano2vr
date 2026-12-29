<?php
declare(strict_types=1);

/**
 * Subtitle video teaser (SRT) per lokasi dan bahasa. Berkas ini SAMA di cms-editor-pano2vr/includes dan badung/portal/includes.
 *
 *   assets/subtitle/<slug>/<bahasa>.srt   isi subtitle
 *   assets/subtitle/index.json            daftar lokasi & bahasa yang ada; dibaca assets/template-skin/teaser-subtitle.js di tur
 *
 * index.json selalu disusun ulang dari berkas yang ada di folder, jadi tidak bisa berbeda dengan isinya.
 */

const TS_LANGS = [
    'id' => ['Indonesia', '🇮🇩'], 'en' => ['Inggris', '🇬🇧'], 'zh' => ['Mandarin', '🇨🇳'],
    'ar' => ['Arab', '🇸🇦'], 'ru' => ['Rusia', '🇷🇺'], 'ja' => ['Jepang', '🇯🇵'],
];
const TS_MAX_BYTES = 524288;

function tsDir(string $assetsDir): string { return rtrim(str_replace('\\', '/', $assetsDir), '/') . '/subtitle'; }

/** Tur project ini bisa menampilkan subtitle? (pemutarnya ada di template skin bersama) */
function tsSupported(string $assetsDir): bool { return is_file(rtrim(str_replace('\\', '/', $assetsDir), '/') . '/template-skin/teaser-subtitle.js'); }

function tsFile(string $assetsDir, string $slug, string $lang): string
{
    if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug)) throw new RuntimeException('ID lokasi tidak valid.');
    if (!isset(TS_LANGS[$lang])) throw new RuntimeException('Bahasa subtitle tidak dikenali.');
    return tsDir($assetsDir) . '/' . $slug . '/' . $lang . '.srt';
}

function tsToUtf8(string $raw): string
{
    if (str_starts_with($raw, "\xFF\xFE")) $raw = (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
    elseif (str_starts_with($raw, "\xFE\xFF")) $raw = (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
    elseif (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    return $raw;
}

/** SRT (atau WebVTT) → [[mulai ms, selesai ms, teks], …], urut waktu. Melempar pesan yang jelas bila isinya bukan subtitle. */
function tsParse(string $raw): array
{
    $raw = str_replace(["\r\n", "\r"], "\n", tsToUtf8($raw));
    $time = '(?:(\d{1,2}):)?(\d{1,2}):(\d{2})[,.](\d{1,3})';
    $cues = [];
    foreach (preg_split('/\n[ \t]*\n+/', $raw) ?: [] as $block) {
        $lines = explode("\n", $block);
        foreach ($lines as $i => $line) {
            if (!preg_match('/' . $time . '\s*-->\s*' . $time . '/', $line, $m)) continue;
            $ms = static fn(string $h, string $n, string $s, string $f): int => ((int) $h * 3600 + (int) $n * 60 + (int) $s) * 1000 + (int) str_pad($f, 3, '0');
            $from = $ms($m[1], $m[2], $m[3], $m[4]);
            $to = $ms($m[5], $m[6], $m[7], $m[8]);
            $text = implode("\n", array_slice($lines, $i + 1));
            $text = (string) preg_replace('/<[^>]*>|\{\\\\[^}]*\}/', '', $text);
            $text = trim((string) preg_replace('/[^\P{C}\n\x{200C}-\x{200F}]/u', '', $text));
            if ($text === '') break;   // baris waktu tanpa teks: dilewati
            if ($to <= $from) throw new RuntimeException('Waktu subtitle terbalik di "' . trim($line) . '": waktu selesai harus sesudah waktu mulai.');
            $cues[] = [$from, $to, $text];
            break;
        }
    }
    if ($cues === []) throw new RuntimeException('Berkas ini bukan SRT yang benar: tidak ada baris waktu seperti "00:00:01,000 --> 00:00:03,000" yang diikuti teks.');
    usort($cues, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
    for ($i = 1, $n = count($cues); $i < $n; $i++) {   // dua baris tidak tampil bersamaan
        if ($cues[$i - 1][1] > $cues[$i][0] && $cues[$i][0] > $cues[$i - 1][0]) $cues[$i - 1][1] = $cues[$i][0];
    }
    return $cues;
}

function tsFormat(array $cues): string
{
    $stamp = static fn(int $ms): string => sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    $out = [];
    foreach (array_values($cues) as $i => [$from, $to, $text]) $out[] = ($i + 1) . "\n" . $stamp($from) . ' --> ' . $stamp($to) . "\n" . $text . "\n";
    return implode("\n", $out);
}

/** Susun ulang index.json dari isi folder: {"<slug>": {"v": "<penanda isi>", "langs": {"id": <jumlah baris>, …}}}. */
function tsReindex(string $assetsDir): array
{
    $dir = tsDir($assetsDir);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder subtitle gagal dibuat.');
    $index = [];
    foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
        $langs = []; $hash = '';
        foreach (array_keys(TS_LANGS) as $lang) {
            $file = $folder . '/' . $lang . '.srt';
            if (!is_file($file)) continue;
            $raw = (string) file_get_contents($file);
            $langs[$lang] = preg_match_all('/-->/', $raw);
            $hash .= $lang . md5($raw);
        }
        if ($langs !== []) $index[basename($folder)] = ['v' => substr(md5($hash), 0, 8), 'langs' => $langs];
    }
    ksort($index);
    $json = json_encode($index === [] ? new stdClass() : $index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($dir . '/index.json', $json, LOCK_EX) === false) throw new RuntimeException('Daftar subtitle gagal disimpan. Periksa izin folder assets/subtitle.');
    return $index;
}

/** Daftar untuk CMS (saringan "Ada subtitle"): {slug: [bahasa, …]}. */
function tsInstalled(string $assetsDir): array
{
    $file = tsDir($assetsDir) . '/index.json';
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    return array_map(static fn(array $row): array => array_keys((array) ($row['langs'] ?? [])), array_filter(is_array($data) ? $data : [], 'is_array'));
}

function tsLocation(string $assetsDir, string $slug): array
{
    $rows = [];
    foreach (TS_LANGS as $lang => [$label, $flag]) {
        $file = tsFile($assetsDir, $slug, $lang);
        $has = is_file($file);
        $at = $has ? (int) filemtime($file) : 0;
        $srt = $has ? (string) file_get_contents($file) : '';
        $rows[] = ['lang' => $lang, 'label' => $label, 'flag' => $flag, 'installed' => $has, 'count' => (int) preg_match_all('/-->/', $srt), 'srt' => $srt,
            'updated' => $has ? (new DateTimeImmutable('@' . $at))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : ''];
    }
    return $rows;
}

/** Versi lama selalu dicadangkan sebelum diganti atau dihapus. */
function tsBackup(string $file, string $slug, string $lang, string $backupDir): void
{
    if (!is_file($file)) return;
    if (!@copy($file, rtrim($backupDir, '/') . '/' . $slug . '.' . $lang . '.' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.srt')) throw new RuntimeException('Cadangan subtitle lama gagal dibuat, jadi tidak ada yang diubah.');
}

/**
 * Satu pintu untuk kedua CMS. $op: list | download | save | delete. Pemeriksaan login, CSRF, dan hak akses lokasi dilakukan pemanggil.
 * @param callable(): string $backupDir folder cadangan CMS (dibuat saat dipakai)
 */
function tsHandle(string $op, string $assetsDir, string $slug, array $in, array $files, callable $backupDir): array
{
    $lang = strtolower(trim((string) ($in['lang'] ?? '')));
    if ($op === 'list') return ['success' => true, 'rows' => tsLocation($assetsDir, $slug)];
    $file = tsFile($assetsDir, $slug, $lang);
    $label = TS_LANGS[$lang][0];

    if ($op === 'download') {
        if (!is_file($file)) throw new RuntimeException('Subtitle ' . $label . ' belum terpasang di lokasi ini.');
        header('Content-Type: application/x-subrip; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $slug . '.' . $lang . '.srt"');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: no-store');
        readfile($file);
        exit;
    }
    if ($op === 'save') {
        if (isset($files['srt']) && ($files['srt']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($files['srt']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $files['srt']['tmp_name'])) throw new RuntimeException('Berkas SRT gagal diunggah.');
            if ((int) $files['srt']['size'] > TS_MAX_BYTES) throw new RuntimeException('Berkas SRT terlalu besar (maksimal 512 KB).');
            $raw = (string) file_get_contents((string) $files['srt']['tmp_name']);
        } else {
            $raw = (string) ($in['text'] ?? '');
            if (strlen($raw) > TS_MAX_BYTES) throw new RuntimeException('Teks subtitle terlalu panjang.');
        }
        $cues = tsParse($raw);
        $replaced = is_file($file);
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0775, true) && !is_dir(dirname($file))) throw new RuntimeException('Folder subtitle gagal dibuat.');
        if ($replaced) tsBackup($file, $slug, $lang, $backupDir());
        if (file_put_contents($file, tsFormat($cues), LOCK_EX) === false) throw new RuntimeException('Subtitle gagal disimpan. Periksa izin folder assets/subtitle.');
        clearstatcache(true, $file);
        tsReindex($assetsDir);
        return ['success' => true, 'message' => 'Subtitle ' . $label . ($replaced ? ' diganti' : ' dipasang') . ' (' . count($cues) . ' baris).', 'rows' => tsLocation($assetsDir, $slug)];
    }
    if ($op === 'delete') {
        if (!is_file($file)) throw new RuntimeException('Subtitle ' . $label . ' memang belum terpasang.');
        tsBackup($file, $slug, $lang, $backupDir());
        if (!@unlink($file)) throw new RuntimeException('Subtitle gagal dihapus.');
        @rmdir(dirname($file));   // hanya berhasil bila folder sudah kosong
        tsReindex($assetsDir);
        return ['success' => true, 'message' => 'Subtitle ' . $label . ' dihapus. Cadangannya tersimpan di CMS.', 'rows' => tsLocation($assetsDir, $slug)];
    }
    throw new RuntimeException('Perintah subtitle tidak dikenali.');
}
