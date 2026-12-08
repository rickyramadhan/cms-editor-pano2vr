<?php
declare(strict_types=1);
/*
 * Kamus konten Smart Kit per lokasi (packs/<wilayah>/<slug>/i18n.json) untuk tab Terjemahan CMS.
 *
 * Format i18n.json: { "en": { "<teks Indonesia persis>": "<terjemahan>" }, "zh": {…}, "ar": {…} }.
 * Penerjemah tampilan Smart Kit (frontends/<fe>/js/i18n.js) mencocokkan teks yang tampil dengan kunci ini, jadi
 * kunci = teks sumber apa adanya dari content.json + scenes.js. Daftar teks sumber di sini SAMA dengan
 * smart-kit/tools/i18n-pack.mjs › packStrings (tanpa --guide): ubah keduanya bersamaan.
 */
require_once __DIR__ . '/backup-store.php';

const SK_I18N_SKIP_KEYS = ['id', 'src', 'img', 'image', 'images', 'thumb', 'scene', 'scenes', 'pin', 'ref', 'icon', 'color', 'c', 'cat', 'url', 'href', 'checked', 'at',
    'status', 'provisional', 'verified', 'sources', '_sumber', 'i18n', 'jakartaRuntime', 'audioId', 'slug', 'hero', 'aerial', 'gate', 'center', 'lat', 'lng', 'qr', 'quiz', 'ok',
    'node', 'zone', 'hiddenCategories', 'type', 'n', 'HIDDEN_SCENES', 'infoImage', 'wa', 'email', 'phone', 'tel', 'web', 'website', 'maps', 'gmaps', 'credit', 'license',
    'author', 'photo', 'video', 'audio', 'curation', 'links', 'stops_ref', 'key', 'mode', 'kind', 'nameConfidence', '_catatan', 'version'];
// \s dan trim() JavaScript juga mencakup spasi Unicode (NBSP, spasi tipis, …); PCRE tanpa UCP tidak, jadi didaftar sendiri
const SK_I18N_WS = '\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

function skI18nNorm(string $s): string
{
    return (string) preg_replace('/^[' . SK_I18N_WS . ']+|[' . SK_I18N_WS . ']+$/u', '', (string) preg_replace('/[' . SK_I18N_WS . ']+/u', ' ', $s));
}

function skI18nIsText(string $t): bool
{
    return preg_match('/\p{L}{2,}/u', $t) === 1
        && preg_match('~^(https?:|\~|/|\.\.?/|node\d+$|#[0-9a-f]{3,8}$|[\w.-]+@[\w.-]+$)~i', $t) !== 1
        && preg_match('/^[\w-]+\.(webp|jpe?g|png|svg|mp3|mp4|json|js)$/i', $t) !== 1;
}

/** Teks sumber paket: semua string tampil di content.json + nama/short/label tautan di scenes.js (urutan kemunculan). */
function skI18nPackStrings(string $packDir): array
{
    static $skip = null; $skip ??= array_flip(SK_I18N_SKIP_KEYS);
    $out = [];
    $add = static function (string $s) use (&$out): void { $t = skI18nNorm($s); if ($t !== '' && skI18nIsText($t)) $out[$t] = true; };
    $walk = static function (mixed $v, string $key) use (&$walk, $add, $skip): void {
        if (isset($skip[$key])) return;
        if (is_string($v)) { $add($v); return; }
        if (!is_array($v)) return;
        $list = array_is_list($v);
        foreach ($v as $k => $x) $walk($x, $list ? '' : (string) $k);
    };
    $contentFile = $packDir . '/content.json';
    if (is_file($contentFile)) { $c = json_decode((string) file_get_contents($contentFile), true); if (is_array($c)) $walk($c, ''); }
    $scenesFile = $packDir . '/scenes.js';
    if (is_file($scenesFile)) {
        $js = (string) file_get_contents($scenesFile);
        $a = strpos($js, '{'); $b = strrpos($js, '}');
        $data = ($a !== false && $b !== false) ? json_decode(substr($js, $a, $b - $a + 1), true) : null;   // dibuat build-pack.py: isinya JSON murni
        foreach ((array) (is_array($data) ? ($data['byId'] ?? []) : []) as $scene) {
            if (!is_array($scene)) continue;
            if (is_string($scene['name'] ?? null) && $scene['name'] !== '') $add($scene['name']);
            if (is_string($scene['short'] ?? null) && $scene['short'] !== '') $add($scene['short']);
            foreach ((array) ($scene['links'] ?? []) as $link) if (is_array($link) && is_string($link['label'] ?? null) && $link['label'] !== '') $add($link['label']);
        }
    }
    return array_map('strval', array_keys($out));
}

/** Folder paket lokasi wilayah ini yang sudah punya content.json: slug => folder. */
function skI18nPacks(array $kitSettings): array
{
    $base = rtrim((string) $kitSettings['path'], '/\\') . '/packs/' . $kitSettings['wilayah'];
    $out = [];
    if ($kitSettings['wilayah'] === '' || !is_dir($base)) return $out;
    foreach (scandir($base) ?: [] as $name) {
        if ($name === '' || $name[0] === '_' || $name[0] === '.' || !preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $name)) continue;
        if (is_file($base . '/' . $name . '/content.json')) $out[strtolower($name)] = $base . '/' . $name;
    }
    ksort($out, SORT_NATURAL);
    return $out;
}

function skI18nRead(string $packDir): array
{
    $file = $packDir . '/i18n.json';
    if (!is_file($file)) return [];
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

/**
 * Tulis i18n.json dengan bentuk yang sama seperti berkas lama (indentasi 1 spasi seperti JSON.stringify(…, null, 1),
 * urutan kunci tetap, jenis baris baru & baris kosong di akhir mengikuti berkas lama) supaya diff git tetap kecil.
 * Cadangan berkas lama ke folder pusat CMS. Salinan deploy (mis. badung/smart-kit/packs/…) ikut disamakan bila paket itu ada di sana.
 */
function skI18nWrite(string $packDir, array $dict, ?string $deployedKitDir, string $wilayah): void
{
    $file = $packDir . '/i18n.json';
    $old = is_file($file) ? (string) file_get_contents($file) : null;
    foreach ($dict as $lang => $map) if (!is_array($map)) unset($dict[$lang]);
    $json = json_encode($dict, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR);
    $json = (string) preg_replace_callback('/^(?: {4})+/m', static fn(array $m): string => str_repeat(' ', intdiv(strlen($m[0]), 4)), $json);
    $crlf = $old === null ? true : str_contains($old, "\r\n");
    $trail = $old !== null && preg_match('/\R$/', $old) === 1;
    if ($crlf) $json = str_replace("\n", "\r\n", $json);
    if ($trail) $json .= $crlf ? "\r\n" : "\n";
    if ($old === $json) return;
    if ($old !== null) {
        $backup = cmsBackupEnsure($packDir, 'language') . '/' . date('Ymd-His') . '-translation-center-i18n.json';
        if (!copy($file, $backup)) throw new RuntimeException('Cadangan i18n.json gagal dibuat untuk ' . basename($packDir));
    }
    if (file_put_contents($file, $json, LOCK_EX) === false) throw new RuntimeException('Gagal menyimpan i18n.json ' . basename($packDir));
    if ($deployedKitDir !== null) {
        $copyDir = rtrim($deployedKitDir, '/') . '/packs/' . $wilayah . '/' . basename($packDir);
        if (is_dir($copyDir)) {   // lokasi yang belum ada di salinan deploy tidak dibuatkan paket setengah jadi
            $copyFile = $copyDir . '/i18n.json';
            if (is_file($copyFile) && hash_file('sha1', $copyFile) !== sha1($json)) @copy($copyFile, cmsBackupEnsure($copyDir, 'language') . '/' . date('Ymd-His') . '-translation-center-i18n.json');
            if (!is_file($copyFile) || hash_file('sha1', $copyFile) !== sha1($json)) if (!@copy($file, $copyFile)) throw new RuntimeException('Tersimpan, tetapi gagal menyalin i18n.json ke salinan tur ' . basename($packDir) . '.');
        }
    }
}
