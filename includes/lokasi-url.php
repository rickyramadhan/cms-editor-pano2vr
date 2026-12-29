<?php
declare(strict_types=1);

/**
 * URL Lokasi + hotspot "lokasi terdekat" di panorama drone (tab CMS "URL Lokasi").
 *
 * Model data di CMS (editor, Kalibrasi, Ganti ID, pemulihan) tetap satu objek { base, locations, links }:
 *   locations: <id lokasi> => { name: judul Indonesia (sumber terjemahan Pano2VR), url: alamat tur lokasi itu }
 *   links:     <id sumber>  => [ { to: <id tujuan>, min: menit, km: teks jarak, pan, tilt, hidden } ]   (pan/tilt = posisi di panorama drone)
 * PENYIMPANAN (sejak 9 Des 2026): links tiap tur ditulis ke pano.xml tur itu (<gvnearby>, lihat bagian "PENYIMPANAN DI pano.xml"),
 * sehingga ikut saat folder tur di-deploy. <assets/main-loader>/lokasi-database.js (window.LOKASI_DATABASE) tinggal Daftar URL
 * (base + locations) + titipan links untuk lokasi yang belum punya folder tur. Baca/tulis lewat lokasiStoreRead()/lokasiStoreWrite().
 * Judul diterjemahkan lewat daftar Terjemahan pano.xml tiap tur (CMS › Audit › Terjemahan): lokasiStoreWrite() memastikan
 * judul tujuan ada di daftar itu (nilai kosong = "Belum Diisi"; terjemahan yang sudah ada tidak diubah).
 * Runtime: smart-kit/frontends/badung-ui/js/nearby-locs.js.
 * Pemulihan (tombol "Load Titik URL"): bagian PEMULIHAN di bawah + lokasi-url-restore.php.
 */

require_once __DIR__ . '/pano-memory.php';   // createTranslationBlock(), panoMemory*()

const LOKASI_DB_VAR = 'LOKASI_DATABASE';

function lokasiCleanId(mixed $value): string
{
    return strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) $value));
}

function lokasiDbFile(string $assetsRoot): string
{
    return rtrim($assetsRoot, '/\\') . '/lokasi-database.js';
}

function lokasiDbRead(string $file): array
{
    $empty = ['version' => 1, 'base' => '', 'locations' => [], 'links' => []];
    if (!is_file($file)) return $empty;
    try { $data = cmsReadJsObject($file, LOKASI_DB_VAR); } catch (Throwable) { return $empty; }
    return ['version' => 1, 'base' => is_string($data['base'] ?? null) ? $data['base'] : '', 'locations' => is_array($data['locations'] ?? null) ? $data['locations'] : [], 'links' => is_array($data['links'] ?? null) ? $data['links'] : []];
}

/** URL lokasi: alamat lengkap (host/jalur, skema opsional) atau jalur di server yang sama, mis. /kawasan-luar-pura-puncak-tedung (semua tur satu server; "//host" ditolak). */
function lokasiUrlValid(string $url): bool
{
    if (str_starts_with($url, '/')) return !str_starts_with($url, '//') && (bool) preg_match('#^/[A-Za-z0-9._~%!$&\'()*+,;=:@/-]*$#', $url);
    return (bool) preg_match('~^(https?://)?[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9-]+)+(?::\d{2,5})?(?:[/?#][^\s<>"\'\\\\]*)?$~', $url);
}

/** Rapikan + validasi kiriman dari editor; melempar RuntimeException berpesan Indonesia bila ada yang tidak valid. */
function lokasiDbNormalize(array $in): array
{
    $base = trim((string) ($in['base'] ?? ''));   // alamat server tur online, mis. https://badung.govirtual.id (untuk pratinjau video di CMS yang tidak punya filenya)
    if ($base !== '') {
        if (!preg_match('~^https?://[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9-]+)+(?::\d{2,5})?/?$~', $base)) throw new RuntimeException('Alamat server tur online tidak valid: ' . mb_substr($base, 0, 80) . ' (contoh: https://badung.govirtual.id)');
        $base = rtrim($base, '/');
    }
    $locations = [];
    foreach ((array) ($in['locations'] ?? []) as $id => $row) {
        $id = lokasiCleanId($id);
        if ($id === '' || !is_array($row)) continue;
        $name = trim(strip_tags((string) ($row['name'] ?? '')));
        $url = trim((string) ($row['url'] ?? ''));
        if ($name === '') throw new RuntimeException('Judul lokasi "' . $id . '" tidak boleh kosong.');
        if (mb_strlen($name) > 120) throw new RuntimeException('Judul "' . mb_substr($name, 0, 30) . '…" terlalu panjang (maksimal 120 karakter).');
        if ($url !== '' && !lokasiUrlValid($url)) throw new RuntimeException('URL untuk "' . $name . '" tidak valid: ' . mb_substr($url, 0, 80) . ' (contoh: /nama-lokasi)');
        $locations[$id] = ['name' => $name, 'url' => $url];
    }
    $links = [];
    foreach ((array) ($in['links'] ?? []) as $source => $list) {
        $source = lokasiCleanId($source);
        if (!isset($locations[$source]) || !is_array($list)) continue;
        $out = []; $seen = [];
        foreach ($list as $link) {
            if (!is_array($link)) continue;
            $to = lokasiCleanId($link['to'] ?? '');
            if ($to === '' || $to === $source || !isset($locations[$to]) || isset($seen[$to])) continue;
            $seen[$to] = true;
            $km = trim(strip_tags((string) ($link['km'] ?? '')));
            if ($km !== '' && !preg_match('/^[\d.,]+\s*(km|m)?$/i', $km)) throw new RuntimeException('Jarak "' . $km . '" tidak valid (contoh: 1.5 km atau 900 m).');
            $row = ['to' => $to, 'min' => max(0, min(999, (int) ($link['min'] ?? 0))), 'km' => $km];
            foreach (['pan' => [-180.0, 180.0], 'tilt' => [-90.0, 90.0]] as $field => [$low, $high]) {
                if (isset($link[$field]) && $link[$field] !== '' && is_numeric($link[$field])) $row[$field] = round(max($low, min($high, (float) $link[$field])), 2);
            }
            if (isset($link['len']) && $link['len'] !== '' && is_numeric($link['len'])) $row['len'] = max(0, min(400, (int) round((float) $link['len'])));   // panjang garis ke bawah (px); kosong = otomatis
            if (!empty($link['hidden'])) $row['hidden'] = true;
            if (isset($link['show'])) $row['show'] = (bool) $link['show'];   // pilihan "Tampil di tur" (Studio 360); tidak ada = pemilihan otomatis tur
            $out[] = $row;
        }
        $links[$source] = $out;
    }
    return ($base !== '' ? ['version' => 1, 'base' => $base] : ['version' => 1]) + ['locations' => $locations, 'links' => $links];
}

/** Tulis lokasi-database.js apa adanya (+ cadangan). $memory = data LENGKAP untuk memori pemulihan (default $data). Pakai lokasiStoreWrite() untuk menyimpan. */
function lokasiDbWrite(string $file, array $data, ?array $memory = null): void
{
    $header = "// lokasi-database.js — DIKELOLA CMS (tab \"URL Lokasi\"): Daftar URL lokasi (judul + alamat tur).\n"
        . "// Hotspot \"lokasi terdekat\" tiap tur TIDAK di sini: disimpan di pano.xml tur itu (<gvnearby>), supaya ikut saat folder tur di-deploy.\n"
        . "// base: alamat server tur online.  locations: <id lokasi> -> { name: judul (sumber terjemahan Pano2VR), url: /id-lokasi (server yang sama) atau alamat lengkap }.  links: hanya titipan untuk lokasi yang belum punya folder tur.\n";
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (is_file($file)) {
        $backup = cmsBackupEnsure(dirname($file), 'lokasi-url');
        if (!@copy($file, $backup . '/lokasi-database-' . date('Ymd-His') . '.js')) throw new RuntimeException('Cadangan lokasi-database.js gagal dibuat.');
    }
    if (file_put_contents($file, $header . 'window.' . LOKASI_DB_VAR . ' = ' . $json . ";\n", LOCK_EX) === false) throw new RuntimeException('lokasi-database.js gagal disimpan.');
    try { lokasiMemoryWrite(dirname($file), $memory ?? $data); } catch (Throwable) { /* memori hanya cadangan pemulihan; gagal mencatat tidak membatalkan simpan */ }
}

/* ====================================================================================================================
 * PENYIMPANAN DI pano.xml (9 Des 2026, permintaan user: "simpen aja dalam pano.xml, ga usah di lokasi-database.js").
 * Alasan: lokasi-database.js satu file bersama di assets/main-loader; deploy yang hanya meng-upload folder tur membuat server tetap memakai
 * posisi lama. Kini hotspot lokasi terdekat sebuah tur = elemen <gvnearby version="1"> anak langsung <tour> di pano.xml tur itu:
 *   <gvnearby version="1">
 *     <link to="<id tujuan>" name="<judul tujuan>" url="/<id tujuan>" min="3" km="450 m" pan="-12.5" tilt="4" [hidden="1"] [show="1|0"]/>
 *   </gvnearby>
 * urutan = urutan hotspot. name/url disalin dari Daftar URL saat disimpan, jadi tur tidak butuh lokasi-database.js lagi.
 * Pemutar Pano2VR mengabaikan elemen yang tidak dikenalnya; semua penulis pano.xml CMS memakai DOM load/save sehingga elemen ini ikut terjaga.
 * Pano.xml tanpa <gvnearby> (belum dipindah, atau di-export ulang dari Pano2VR) = pakai links lama di lokasi-database.js bila ada;
 * Load Titik URL mengembalikannya dari memori CMS. Runtime: smart-kit/frontends/badung-ui/js/nearby-locs.js (panoLinks).
 * ==================================================================================================================== */

const LOKASI_PANO_TAG = 'gvnearby';

/** Angka pan/tilt untuk atribut: 2 desimal tanpa nol di belakang. */
function lokasiNum(float $value): string
{
    $s = rtrim(rtrim(number_format(round($value, 2), 2, '.', ''), '0'), '.');
    return $s === '' || $s === '-0' ? '0' : $s;
}

/** Atribut <link> yang semestinya untuk daftar tautan satu tur (urutan dipertahankan). */
function lokasiPanoAttrs(array $links, array $locations): array
{
    $out = [];
    foreach ($links as $link) {
        if (!is_array($link)) continue;
        $to = lokasiCleanId($link['to'] ?? '');
        if ($to === '') continue;
        $a = ['to' => $to, 'name' => (string) ($locations[$to]['name'] ?? ''), 'url' => (string) ($locations[$to]['url'] ?? ''), 'min' => (string) (int) ($link['min'] ?? 0), 'km' => trim((string) ($link['km'] ?? ''))];
        foreach (['pan', 'tilt'] as $field) if (isset($link[$field]) && is_numeric($link[$field])) $a[$field] = lokasiNum((float) $link[$field]);
        if (isset($link['len']) && is_numeric($link['len'])) $a['len'] = (string) max(0, min(400, (int) $link['len']));
        if (!empty($link['hidden'])) $a['hidden'] = '1';
        if (isset($link['show'])) $a['show'] = $link['show'] ? '1' : '0';
        $out[] = $a;
    }
    return $out;
}

/** Elemen <gvnearby> anak langsung <tour>, atau null. */
function lokasiPanoElement(DOMDocument $dom): ?DOMElement
{
    $root = $dom->documentElement;
    if (!$root instanceof DOMElement) return null;
    foreach ($root->childNodes as $child) if ($child instanceof DOMElement && $child->tagName === LOKASI_PANO_TAG) return $child;
    return null;
}

/** Atribut tiap <link> di dalam elemen <gvnearby>; null bila elemennya tidak ada. */
function lokasiPanoElementAttrs(?DOMElement $element): ?array
{
    if ($element === null) return null;
    $out = [];
    foreach ($element->childNodes as $node) {
        if (!$node instanceof DOMElement || $node->tagName !== 'link') continue;
        $a = [];
        foreach ($node->attributes as $attr) $a[$attr->name] = $attr->value;
        $out[] = $a;
    }
    return $out;
}

/** <gvnearby> dari TEKS pano.xml tanpa mem-parse seluruh dokumen (cepat untuk puluhan tur); null bila tidak ada. */
function lokasiPanoAttrsFromText(string $xml): ?array
{
    if (!str_contains($xml, '<' . LOKASI_PANO_TAG)) return null;
    if (!preg_match('~<' . LOKASI_PANO_TAG . '\b[^>]*?(?:/>|>.*?</' . LOKASI_PANO_TAG . '>)~s', $xml, $m)) return null;
    $fragment = new DOMDocument('1.0', 'UTF-8');
    if (!@$fragment->loadXML('<?xml version="1.0" encoding="UTF-8"?>' . $m[0])) return null;
    return lokasiPanoElementAttrs($fragment->documentElement);
}

/** Tautan bentuk data (to, min, km, pan, tilt, hidden) dari atribut <link>. */
function lokasiLinksFromAttrs(array $attrs): array
{
    $links = [];
    foreach ($attrs as $a) {
        $to = lokasiCleanId($a['to'] ?? '');
        if ($to === '') continue;
        $row = ['to' => $to, 'min' => (int) ($a['min'] ?? 0), 'km' => trim((string) ($a['km'] ?? ''))];
        foreach (['pan', 'tilt'] as $field) if (isset($a[$field]) && is_numeric($a[$field])) $row[$field] = round((float) $a[$field], 2);
        if (isset($a['len']) && is_numeric($a['len'])) $row['len'] = max(0, min(400, (int) $a['len']));
        if (($a['hidden'] ?? '') === '1') $row['hidden'] = true;
        if (isset($a['show'])) $row['show'] = $a['show'] !== '0';
        $links[] = $row;
    }
    return $links;
}

/**
 * Tulis <gvnearby> ke DOM pano.xml (ganti elemen lama di tempatnya, atau tambahkan di akhir <tour>). true bila isinya berubah.
 * Pemisah baris selalu "\n": libxml mengubah CRLF berkas menjadi LF saat membaca (dan DOMDocument::save menulis LF, sama dengan
 * penyimpan pano.xml CMS lain); "\r" di node teks justru ditulis sebagai &#13;.
 */
function lokasiPanoWriteDom(DOMDocument $dom, array $want): bool
{
    $nl = "\n";
    $root = $dom->documentElement;
    if (!$root instanceof DOMElement || $root->tagName !== 'tour') throw new RuntimeException('pano.xml tidak berisi elemen <tour>.');
    $old = lokasiPanoElement($dom);
    if ($old !== null && $old->getAttribute('version') === '1' && lokasiPanoElementAttrs($old) == $want) return false;
    $element = $dom->createElement(LOKASI_PANO_TAG);
    $element->setAttribute('version', '1');
    foreach ($want as $a) {
        $element->appendChild($dom->createTextNode($nl . '    '));
        $link = $dom->createElement('link');
        foreach ($a as $key => $value) $link->setAttribute((string) $key, (string) $value);
        $element->appendChild($link);
    }
    if ($want !== []) $element->appendChild($dom->createTextNode($nl . '  '));
    if ($old !== null) $root->replaceChild($element, $old);
    else {
        $root->appendChild($dom->createTextNode('  '));
        $root->appendChild($element);
        $root->appendChild($dom->createTextNode($nl));
    }
    return true;
}

/** Tambahkan judul tujuan sebagai kunci kosong di daftar Terjemahan pano.xml (DOM); jumlah kunci baru. Terjemahan yang ada tidak disentuh. */
function lokasiDomAddKeys(DOMDocument $dom, string $projectRoot, array $names): int
{
    if ($names === []) return 0;
    $xpath = new DOMXPath($dom);
    $jsonNode = $xpath->query('//masternode/translations/json')?->item(0);
    if (!$jsonNode instanceof DOMElement) $jsonNode = createTranslationBlock($dom, $xpath, $projectRoot);
    if (!$jsonNode instanceof DOMElement) return 0;
    $payload = json_decode($jsonNode->textContent, true);
    if (!is_array($payload)) return 0;
    $width = count((array) ($payload['languages'] ?? [])) + 1;   // satu kolom per bahasa + satu kolom cadangan, sama dengan entri bawaan Pano2VR
    $existing = (array) ($payload['translations'] ?? []);
    $added = 0;
    foreach ($names as $name) {
        if (array_key_exists($name, $existing)) continue;
        $existing[$name] = array_fill(0, $width, '');
        $added++;
    }
    if ($added > 0) {
        $payload['translations'] = $existing;
        $jsonNode->nodeValue = '';
        $jsonNode->appendChild($dom->createTextNode((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }
    return $added;
}

/** Data lengkap untuk CMS: Daftar URL dari lokasi-database.js + hotspot tiap tur dari pano.xml-nya (tur tanpa <gvnearby> memakai links lama di file). */
function lokasiStoreRead(string $projectRoot, string $assetsRoot): array
{
    $db = lokasiDbRead(lokasiDbFile($assetsRoot));
    $links = [];
    foreach ((array) $db['links'] as $source => $list) if (is_array($list)) $links[lokasiCleanId($source)] = array_values($list);
    foreach (lokasiTourPanoFiles($projectRoot) as $id => $panoFile) {
        $attrs = lokasiPanoAttrsFromText((string) @file_get_contents($panoFile));
        if ($attrs === null) continue;
        $links[$id] = lokasiLinksFromAttrs($attrs);
        foreach ($attrs as $a) {   // Daftar URL hilang/diganti: judul + URL tujuan masih tersalin di pano.xml
            $to = lokasiCleanId($a['to'] ?? '');
            if ($to !== '' && !isset($db['locations'][$to]) && trim((string) ($a['name'] ?? '')) !== '') $db['locations'][$to] = ['name' => trim((string) $a['name']), 'url' => trim((string) ($a['url'] ?? ''))];
        }
    }
    $db['links'] = $links;
    return $db;
}

/**
 * Simpan data URL Lokasi (hasil lokasiDbNormalize): hotspot tiap tur ke pano.xml-nya (+ judul tujuan sebagai kunci kosong di Terjemahan),
 * Daftar URL ke lokasi-database.js. Hanya file yang isinya berubah yang ditulis, masing-masing dengan cadangan.
 * Mengembalikan ['tours' => [id...] pano.xml yang hotspotnya berubah, 'translations' => [id => kunci baru], 'file' => lokasi-database.js ditulis].
 */
function lokasiStoreWrite(string $projectRoot, string $assetsRoot, array $data): array
{
    $tours = lokasiTourPanoFiles($projectRoot);
    $locations = (array) ($data['locations'] ?? []);
    $allLinks = (array) ($data['links'] ?? []);
    $result = ['tours' => [], 'translations' => [], 'file' => false];
    foreach ($tours as $id => $panoFile) {
        $text = (string) @file_get_contents($panoFile);
        if ($text === '') continue;
        $hasLinks = array_key_exists($id, $allLinks);
        $have = lokasiPanoAttrsFromText($text);
        $want = lokasiPanoAttrs((array) ($allLinks[$id] ?? []), $locations);
        $linksChange = $have === null ? $hasLinks : $have != $want;   // lokasi dihapus dari Daftar URL = elemen dikosongkan
        $names = lokasiTourNames($data, $id);
        $needKeys = false;   // cek cepat di teks: kunci JSON "judul": di blok terjemahan; ragu = muat DOM
        foreach ($names as $name) if (!preg_match('~' . preg_quote((string) json_encode($name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '~') . '\s*:~u', $text)) { $needKeys = true; break; }
        if (!$linksChange && !$needKeys) continue;
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml ' . $id . ' tidak terbaca; tidak ada yang disimpan untuk tur itu.');
        $changed = $linksChange && lokasiPanoWriteDom($dom, $want);
        $keys = $needKeys ? lokasiDomAddKeys($dom, $projectRoot, $names) : 0;
        if (!$changed && $keys === 0) continue;
        $backup = cmsBackupEnsure(dirname($panoFile), 'media');
        if (!@copy($panoFile, $backup . '/pano-before-lokasi-url-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Cadangan pano.xml ' . $id . ' gagal dibuat.');
        if ($dom->save($panoFile) === false) throw new RuntimeException('pano.xml ' . $id . ' gagal disimpan.');
        if ($changed) $result['tours'][] = $id;
        if ($keys > 0) $result['translations'][$id] = $keys;
    }
    // lokasi-database.js: Daftar URL + titipan links untuk lokasi yang belum punya folder tur (ditulis hanya bila berubah; memori selalu data lengkap)
    $file = lokasiDbFile($assetsRoot);
    $pending = array_diff_key($allLinks, $tours);
    $base = trim((string) ($data['base'] ?? ''));
    $current = is_file($file) ? lokasiDbRead($file) : null;
    if ($current === null || $current['base'] !== $base || $current['locations'] != $locations || (array) $current['links'] != $pending) {
        lokasiDbWrite($file, ($base !== '' ? ['version' => 1, 'base' => $base] : ['version' => 1]) + ['locations' => $locations, 'links' => $pending === [] ? new stdClass() : $pending], $data);
        $result['file'] = true;
    } else {
        try { lokasiMemoryWrite($assetsRoot, $data); } catch (Throwable) { /* memori hanya cadangan pemulihan */ }
    }
    return $result;
}

/** Ringkasan hasil lokasiStoreWrite untuk pesan Simpan (Indonesia). */
function lokasiStoreMessage(array $written): string
{
    $tours = (array) ($written['tours'] ?? []);
    $parts = [];
    if ($tours !== []) {
        $list = implode(', ', array_map(static fn(string $id): string => $id . '/pano.xml', array_slice($tours, 0, 3))) . (count($tours) > 3 ? ' dan ' . (count($tours) - 3) . ' tur lain' : '');
        $parts[] = 'Hotspot ditulis ke ' . $list . '. Untuk tur online, upload folder tur ' . (count($tours) === 1 ? 'itu' : 'tersebut') . '.';
    }
    $keys = array_sum((array) ($written['translations'] ?? []));
    if ($keys > 0) $parts[] = $keys . ' judul baru masuk ke Audit › Terjemahan (' . count((array) $written['translations']) . ' tur).';
    return implode(' ', $parts);
}

/**
 * Alamat tur ONLINE sebuah lokasi (https, tanpa garis miring akhir), dipakai tab Video CMS: file video besar tidak ikut git, jadi CMS di komputer lain
 * mengambil pratinjaunya dari tur online. Urutan: (1) "base" (alamat server tur, mis. https://badung.govirtual.id) + id lokasi, karena semua tur satu server
 * dan URL lokasi cukup /id-lokasi; (2) URL lokasi itu sendiri bila berupa alamat lengkap; (3) host lain di daftar + id (data lama berisi alamat lengkap).
 */
function lokasiOnlineTourUrls(array $data, string $id): array
{
    $id = lokasiCleanId($id);
    $origin = static function (string $url): string {   // hanya skema + host (+ port); jalur dibuang
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '/')) return '';
        if (!preg_match('~^https?://~i', $url)) $url = 'https://' . $url;
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || !preg_match('~^[A-Za-z0-9.-]+$~', (string) $parts['host'])) return '';
        return strtolower((string) ($parts['scheme'] ?? 'https')) . '://' . strtolower((string) $parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    };
    $out = [];
    $add = static function (string $url) use (&$out): void { $url = rtrim($url, '/'); if ($url !== '' && !in_array($url, $out, true)) $out[] = $url; };
    if ($id === '') return [];
    $base = $origin((string) ($data['base'] ?? ''));
    if ($base !== '') $add($base . '/' . rawurlencode($id));
    $own = trim((string) ($data['locations'][$id]['url'] ?? ''));
    if ($own !== '' && !str_starts_with($own, '/') && $origin($own) !== '') $add((preg_match('~^https?://~i', $own) ? '' : 'https://') . $own);
    foreach ((array) ($data['locations'] ?? []) as $row) {
        $host = $origin((string) ($row['url'] ?? ''));
        if ($host !== '') { $add($host . '/' . rawurlencode($id)); break; }
    }
    return $out;
}

/** Folder tur yang punya pano.xml + skin.js: id (nama folder huruf kecil) => jalur pano.xml. */
function lokasiTourPanoFiles(string $projectRoot): array
{
    $found = [];
    foreach (new DirectoryIterator($projectRoot) as $entry) {
        if (!$entry->isDir() || $entry->isDot()) continue;
        $pano = $entry->getPathname() . '/pano.xml';
        if (!is_file($pano) || !is_file($entry->getPathname() . '/skin.js')) continue;
        $found[lokasiCleanId($entry->getFilename())] = $pano;
    }
    return $found;
}

/** Judul (Indonesia) tujuan hotspot sebuah lokasi sumber, tanpa duplikat, urut sesuai daftar. */
function lokasiTourNames(array $data, string $id): array
{
    $names = [];
    foreach ((array) ($data['links'][$id] ?? []) as $link) {
        $name = trim((string) ($data['locations'][$link['to'] ?? '']['name'] ?? ''));
        if ($name !== '') $names[$name] = true;
    }
    return array_keys($names);
}

/** Naikkan ?ts= di index.html agar pengunjung tidak memakai pano.xml lama dari cache (sama dengan save-pano.php); gagal tidak fatal. */
function lokasiBustTourCache(string $panoFile): void
{
    try {
        require_once __DIR__ . '/../skin-templates.php';
        $templateId = projectSkinTemplateId(activeProject(), skinTemplateList());
        $setup = $templateId !== '' ? skinTemplateSetup($templateId) : null;
        if ($setup !== null) skinRunSetup($setup, dirname($panoFile));
    } catch (Throwable) { /* gagal memperbarui cache tidak membatalkan simpan */ }
}

/**
 * Judul tujuan sebuah tur di daftar Terjemahan pano.xml (kunci = judul Indonesia). MENAMBAH kunci yang belum ada (nilai kosong) dan,
 * bila $restoreValues, mengisi nilai KOSONG dari memori pano.xml CMS (terjemahan yang dulu diisi di Audit); terjemahan yang sudah terisi tidak disentuh.
 * Mengembalikan ['keys' => jumlah kunci baru, 'values' => jumlah nilai dipulihkan].
 */
function lokasiTourTranslations(string $projectRoot, string $id, array $data, bool $restoreValues = false): array
{
    $result = ['keys' => 0, 'values' => 0];
    $panoFile = lokasiTourPanoFiles($projectRoot)[$id] ?? null;
    $names = lokasiTourNames($data, $id);
    if ($panoFile === null || $names === []) return $result;
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    $dom->formatOutput = false;
    if (!@$dom->load($panoFile)) return $result;
    $result['keys'] = lokasiDomAddKeys($dom, $projectRoot, $names);
    if ($restoreValues) {
        $plan = ['translations' => lokasiTranslationPlan($dom, $panoFile, $names), 'panoramas' => [], 'hotspots' => [], 'start' => []];
        if ($plan['translations'] !== []) $result['values'] = panoMemoryApply($dom, $plan, $projectRoot);
    }
    if ($result['keys'] === 0 && $result['values'] === 0) return $result;
    $backup = cmsBackupEnsure(dirname($panoFile), 'media');
    if (!@copy($panoFile, $backup . '/pano-before-lokasi-url-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Cadangan pano.xml ' . $id . ' gagal dibuat.');
    if ($dom->save($panoFile) === false) throw new RuntimeException('pano.xml ' . $id . ' gagal disimpan.');
    lokasiBustTourCache($panoFile);
    return $result;
}

/** Terjemahan dari memori pano.xml CMS yang masih KOSONG di pano.xml ini, hanya untuk judul yang diminta (format rencana panoMemoryApply). */
function lokasiTranslationPlan(DOMDocument $dom, string $panoFile, array $names): array
{
    $memory = panoMemoryLoad(dirname($panoFile));
    if ($memory === null) return [];
    $state = panoMemoryTranslationState(new DOMXPath($dom));
    $plan = [];
    foreach ($names as $name) {
        foreach ((array) ($memory['translations'][$name] ?? []) as $code => $value) {
            $value = trim((string) $value);
            if ($value === '' || trim((string) ($state['map'][$name][$code] ?? '')) !== '') continue;
            if ($state['languages'] !== [] && !in_array((string) $code, $state['languages'], true)) continue;
            $plan[] = ['source' => (string) $name, 'code' => (string) $code, 'value' => $value];
        }
    }
    return $plan;
}

/* ====================================================================================================================
 * PEMULIHAN ("Load Titik URL"): data titik/URL, pemuat tur, dan judul di Terjemahan bisa hilang (file assets diganti, main-loader.js
 * ditimpa, atau pano.xml di-export ulang dari Pano2VR). Sejak 9 Des 2026 posisi titik tersimpan DI pano.xml (<gvnearby>), jadi export ulang
 * Pano2VR menghapusnya bersama judul di Terjemahan. Sumber pemulihan data: memori CMS (salinan terakhir yang baik, ditulis tiap Simpan), lalu cadangan.
 * ==================================================================================================================== */

function lokasiMemoryBase(): string
{
    return defined('LOKASI_MEMORY_BASE') ? rtrim((string) LOKASI_MEMORY_BASE, '/\\') : str_replace('\\', '/', dirname(__DIR__)) . '/data/lokasi-url';
}

function lokasiMemoryFile(string $assetsRoot): string
{
    $src = rtrim(str_replace('\\', '/', $assetsRoot), '/');
    $real = @realpath($src);
    if ($real !== false) $src = rtrim(str_replace('\\', '/', $real), '/');
    $htdocs = str_replace('\\', '/', dirname(dirname(__DIR__)));
    $rel = stripos($src . '/', $htdocs . '/') === 0 ? trim(substr($src, strlen($htdocs)), '/') : 'luar-htdocs/' . substr(sha1($src), 0, 10) . '-' . basename($src);
    return lokasiMemoryBase() . '/' . (string) preg_replace('~[^A-Za-z0-9._/-]~', '_', $rel) . '/memory.json';
}

function lokasiDbCounts(array $data): array
{
    return [count((array) ($data['locations'] ?? [])), array_sum(array_map('count', array_filter((array) ($data['links'] ?? []), 'is_array')))];
}

/** Salinan terakhir yang baik: ['updated' => iso, 'data' => {locations, links}] atau null. */
function lokasiMemoryLoad(string $assetsRoot): ?array
{
    $file = lokasiMemoryFile($assetsRoot);
    if (!is_file($file)) return null;
    $raw = json_decode((string) file_get_contents($file), true);
    if (!is_array($raw) || !is_array($raw['data'] ?? null)) return null;
    try { $data = lokasiDbNormalize($raw['data']); } catch (Throwable) { return null; }
    return lokasiDbCounts($data)[0] > 0 ? ['updated' => (string) ($raw['updated'] ?? ''), 'data' => $data] : null;
}

function lokasiMemoryWrite(string $assetsRoot, array $data): void
{
    $file = lokasiMemoryFile($assetsRoot);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder memori URL Lokasi gagal dibuat.');
    $guard = lokasiMemoryBase() . '/.htaccess';
    if (!is_file($guard)) @file_put_contents($guard, "Require all denied\nDeny from all\n");
    if (file_put_contents($file, json_encode(['version' => 1, 'updated' => date('c'), 'data' => $data], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) throw new RuntimeException('Memori URL Lokasi gagal disimpan.');
}

/** Ingat keadaan file saat tab dibuka, tetapi tidak pernah menimpa salinan baik dengan file yang lebih kecil (rusak/diganti). */
function lokasiMemorySync(string $assetsRoot, array $fileData): void
{
    [$locations, $links] = lokasiDbCounts($fileData);
    if ($locations === 0) return;
    $memory = lokasiMemoryLoad($assetsRoot);
    if ($memory !== null) {
        [$memoryLocations, $memoryLinks] = lokasiDbCounts($memory['data']);
        if ($locations < $memoryLocations || $links < $memoryLinks || $memory['data'] == $fileData) return;
    }
    lokasiMemoryWrite($assetsRoot, $fileData);
}

/** Cadangan lokasi-database.js terbaru yang masih terbaca (dibuat tiap Simpan: keadaan SEBELUM simpan). */
function lokasiBackupLatest(string $assetsRoot): ?array
{
    $files = glob(cmsBackupPathFor($assetsRoot, 'lokasi-url') . '/lokasi-database-*.js') ?: [];
    rsort($files);
    foreach (array_slice($files, 0, 40) as $file) {
        try { $data = lokasiDbNormalize(cmsReadJsObject($file, LOKASI_DB_VAR)); } catch (Throwable) { continue; }
        if (lokasiDbCounts($data)[0] > 0) return ['updated' => date('c', (int) filemtime($file)), 'data' => $data];
    }
    return null;
}

/** Yang ada di $reference tetapi tidak ada di $current: ['locations' => [id...], 'links' => [[sumber, tujuan]...]]. */
function lokasiGaps(array $current, array $reference): array
{
    $gaps = ['locations' => [], 'links' => []];
    foreach ((array) $reference['locations'] as $id => $_row) if (!isset($current['locations'][$id])) $gaps['locations'][] = (string) $id;
    foreach ((array) $reference['links'] as $source => $list) {
        $have = [];
        foreach ((array) ($current['links'][$source] ?? []) as $link) $have[(string) ($link['to'] ?? '')] = true;
        foreach ((array) $list as $link) if (!isset($have[(string) $link['to']])) $gaps['links'][] = [(string) $source, (string) $link['to']];
    }
    return $gaps;
}

/** Tambahkan celah dari $reference ke $current (hanya yang hilang; isi yang sudah ada tidak diubah). */
function lokasiApplyGaps(array $current, array $reference, array $gaps): array
{
    $current['locations'] = (array) ($current['locations'] ?? []);
    $current['links'] = (array) ($current['links'] ?? []);
    if (trim((string) ($current['base'] ?? '')) === '' && trim((string) ($reference['base'] ?? '')) !== '') $current['base'] = (string) $reference['base'];
    foreach ($gaps['locations'] as $id) $current['locations'][$id] = $reference['locations'][$id];
    foreach ($gaps['links'] as [$source, $to]) {
        foreach ((array) $reference['links'][$source] as $link) if ($link['to'] === $to) { $current['links'][$source][] = $link; break; }
    }
    return $current;
}

function lokasiLoaderFile(string $assetsRoot): string
{
    return rtrim($assetsRoot, '/\\') . '/main-loader.js';
}

/** main-loader.js dengan lokasi-database.js terpasang di daftar DATA dan daftar scripts; null bila pola kodenya tidak dikenali. */
function lokasiLoaderPatched(string $source): ?string
{
    $patched = (string) preg_replace("/(var DATA = \\[(?:(?!lokasi-database\\.js)[^\\]])*'oi-database\\.js',\\s*)('oi-config\\.js')/", "\$1'lokasi-database.js', \$2", $source, 1);
    $patched = (string) preg_replace("/('oi-database\\.js',(\\r?\\n)([ \\t]*))(?!'lokasi-database\\.js')('oi-config\\.js')/", "\$1'lokasi-database.js',\$2\$3\$4", $patched, 1);
    return substr_count($patched, 'lokasi-database.js') >= 2 ? $patched : null;
}

/** ok | missing (bisa dipasang otomatis) | manual (pola tidak dikenali) | absent (tidak ada main-loader.js). */
function lokasiLoaderStatus(string $assetsRoot): string
{
    $file = lokasiLoaderFile($assetsRoot);
    if (!is_file($file)) return 'absent';
    $source = (string) file_get_contents($file);
    if (substr_count($source, 'lokasi-database.js') >= 2) return 'ok';
    return lokasiLoaderPatched($source) !== null ? 'missing' : 'manual';
}

function lokasiLoaderRepair(string $assetsRoot): bool
{
    $file = lokasiLoaderFile($assetsRoot);
    if (!is_file($file)) return false;
    $source = (string) file_get_contents($file);
    $patched = lokasiLoaderPatched($source);
    if ($patched === null || $patched === $source) return false;
    $backup = cmsBackupEnsure($assetsRoot, 'lokasi-url');
    if (!@copy($file, $backup . '/main-loader-' . date('Ymd-His') . '.js')) throw new RuntimeException('Cadangan main-loader.js gagal dibuat.');
    if (file_put_contents($file, $patched, LOCK_EX) === false) throw new RuntimeException('main-loader.js gagal diperbarui.');
    return true;
}

/** Pemeriksaan pemulihan untuk SATU lokasi (data global + pemuat + judul di pano.xml lokasi itu). */
function lokasiRestoreScan(string $projectRoot, string $assetsRoot, string $id, array $current): array
{
    $current = ['locations' => (array) ($current['locations'] ?? []), 'links' => (array) ($current['links'] ?? [])];
    $memory = lokasiMemoryLoad($assetsRoot);
    $source = $memory !== null ? ['label' => 'Memori CMS', 'updated' => $memory['updated'], 'data' => $memory['data']] : null;
    if ($source === null && ($backup = lokasiBackupLatest($assetsRoot)) !== null) $source = ['label' => 'Cadangan lokasi-database.js', 'updated' => $backup['updated'], 'data' => $backup['data']];
    $gaps = $source !== null ? lokasiGaps($current, $source['data']) : ['locations' => [], 'links' => []];
    [$locations, $links] = lokasiDbCounts($current);
    $dataState = $gaps['locations'] === [] && $gaps['links'] === [] ? ($locations > 0 ? 'ok' : 'empty') : 'gap';   // empty = belum ada data sama sekali (project belum memakai fitur ini), bukan kehilangan
    $loader = lokasiLoaderStatus($assetsRoot);
    // judul di Terjemahan pano.xml lokasi ini (memakai data setelah celah diisi, supaya judul yang akan kembali ikut dihitung)
    $after = $source !== null && $dataState === 'gap' ? lokasiApplyGaps($current, $source['data'], $gaps) : $current;
    $names = lokasiTourNames($after, $id);
    $tr = ['local' => false, 'names' => count($names), 'missingKeys' => 0, 'restorableValues' => 0];
    $panoFile = lokasiTourPanoFiles($projectRoot)[$id] ?? null;
    if ($panoFile !== null && $names !== []) {
        $tr['local'] = true;
        $dom = new DOMDocument('1.0', 'UTF-8');
        if (@$dom->load($panoFile)) {
            $state = panoMemoryTranslationState(new DOMXPath($dom));
            foreach ($names as $name) if (!isset($state['map'][$name])) $tr['missingKeys']++;
            $tr['restorableValues'] = count(lokasiTranslationPlan($dom, $panoFile, $names));
        }
    }
    $missing = count($gaps['locations']) + count($gaps['links']) + ($loader === 'missing' && $dataState !== 'empty' ? 1 : 0) + $tr['missingKeys'] + $tr['restorableValues'];   // tanpa data, pemuat dipasang otomatis saat Simpan pertama
    return [
        'summary' => ['missing' => $missing, 'unrestorable' => ($loader === 'manual' && $dataState !== 'empty' ? 1 : 0)],
        'data' => ['state' => $dataState, 'locations' => $locations, 'links' => $links, 'lostLocations' => count($gaps['locations']), 'lostLinks' => count($gaps['links']), 'source' => $source['label'] ?? null, 'when' => $source['updated'] ?? ''],
        'loader' => ['state' => $loader],
        'translations' => $tr,
    ];
}

/** Terapkan pemulihan untuk SATU lokasi. Mengembalikan ['done' => jumlah per bagian, 'data' => data terbaru, 'scan' => pemeriksaan ulang]. */
function lokasiRestoreApply(string $projectRoot, string $assetsRoot, string $id, array $current): array
{
    $base = trim((string) ($current['base'] ?? ''));
    $current = ['base' => $base, 'locations' => (array) ($current['locations'] ?? []), 'links' => (array) ($current['links'] ?? [])];
    $scan = lokasiRestoreScan($projectRoot, $assetsRoot, $id, $current);
    $done = ['locations' => 0, 'links' => 0, 'loader' => false, 'keys' => 0, 'values' => 0];
    if ($scan['data']['state'] === 'gap') {
        $memory = lokasiMemoryLoad($assetsRoot);
        $reference = $memory['data'] ?? (lokasiBackupLatest($assetsRoot)['data'] ?? null);
        if ($reference !== null) {
            $gaps = lokasiGaps($current, $reference);
            $current = lokasiDbNormalize(lokasiApplyGaps($current, $reference, $gaps));
            lokasiStoreWrite($projectRoot, $assetsRoot, $current);   // titik kembali ke pano.xml tur masing-masing
            $done['locations'] = count($gaps['locations']);
            $done['links'] = count($gaps['links']);
        }
    }
    if ($scan['loader']['state'] === 'missing') $done['loader'] = lokasiLoaderRepair($assetsRoot);
    $tr = lokasiTourTranslations($projectRoot, $id, $current, true);
    $done['keys'] = $tr['keys'];
    $done['values'] = $tr['values'];
    return ['done' => $done, 'data' => $current, 'scan' => lokasiRestoreScan($projectRoot, $assetsRoot, $id, $current)];
}


/* ---------- VERSI ONLINE (tab URL Lokasi): apakah server tur sudah memakai data yang disimpan di komputer ini ----------
   Kasus 9 Des 2026: server memakai lokasi-database.js simpanan 8 Des 20:03 karena deploy hanya meng-upload folder tur; karena itu hotspot
   kini disimpan di pano.xml tur. Pemeriksaan ini hanya membaca: pano.xml tur dari "base" (hotspot <gvnearby> + isi file) dan nearby-locs.js
   di server (versi lama belum membaca pano.xml), lalu membandingkan ISINYA (bukan tanggal file: upload lewat ZIP menyimpan jam lokal sebagai GMT). */

/** Jalur file relatif terhadap folder project (garis miring /), mis. assets/main-loader/lokasi-database.js. */
function lokasiRelPath(string $projectRoot, string $file): string
{
    $root = rtrim(str_replace('\\', '/', $projectRoot), '/') . '/';
    $path = str_replace('\\', '/', $file);
    return str_starts_with(strtolower($path), strtolower($root)) ? substr($path, strlen($root)) : basename($path);
}

/** GET tanpa cache: ['code' => status HTTP, 'body' => isi, 'error' => pesan bila gagal]. */
function lokasiHttpGet(string $url, int $timeout = 12): array
{
    if (!preg_match('~^https?://~i', $url) || !function_exists('curl_init')) return ['code' => 0, 'body' => '', 'error' => 'Alamat server tidak bisa dipakai.'];
    $ch = curl_init($url . (str_contains($url, '?') ? '&' : '?') . '_cms=' . time());
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'GovirtualTourCMS-LokasiUrl/1.0',
        CURLOPT_HTTPHEADER => ['Cache-Control: no-cache', 'Pragma: no-cache'],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    if ($body === false) return ['code' => 0, 'body' => '', 'error' => $error !== '' ? $error : 'Server tidak menjawab.'];
    return ['code' => $code, 'body' => (string) $body, 'error' => $code === 200 ? '' : 'HTTP ' . $code];
}

/**
 * Bandingkan tur lokasi $id di server online dengan yang lokal (sejak 9 Des 2026 hotspot ada di pano.xml tur, <gvnearby>).
 * pano.status: same | old | missing (404) | error | nobase (alamat server kosong) | none (tur tanpa pano.xml lokal).
 * pano.here = hotspot lokasi ini {local, online (null = pano.xml online belum berisi <gvnearby>), diff}; pano.nearby = same | old.
 * runtime.status: same (nearby-locs.js di server sudah membaca pano.xml) | old (versi lama: hanya lokasi-database.js) | missing | error | none.
 */
function lokasiOnlineCheck(string $projectRoot, string $assetsRoot, string $id, array $local): array
{
    $id = lokasiCleanId($id);
    $panoFile = $id !== '' ? (lokasiTourPanoFiles($projectRoot)[$id] ?? null) : null;
    $panoPath = $panoFile !== null ? lokasiRelPath($projectRoot, $panoFile) : '';
    $runtimeRel = 'smart-kit/frontends/badung-ui/js/nearby-locs.js';
    $hasRuntime = is_file($projectRoot . '/' . $runtimeRel);
    $base = rtrim(trim((string) ($local['base'] ?? '')), '/');
    $localText = $panoFile !== null ? (string) @file_get_contents($panoFile) : '';
    $localAttrs = lokasiPanoAttrsFromText($localText) ?? [];
    $out = [
        'base' => $base,
        'checkedAt' => date('c'),
        'pano' => ['path' => $panoPath, 'url' => '', 'status' => $panoFile === null ? 'none' : 'nobase', 'error' => '', 'here' => ['local' => count($localAttrs), 'online' => null, 'diff' => 0], 'nearby' => 'old'],
        'runtime' => ['path' => $hasRuntime ? dirname($runtimeRel, 2) . '/' : '', 'url' => '', 'status' => $hasRuntime ? 'nobase' : 'none', 'error' => ''],
    ];
    if (!preg_match('~^https?://[A-Za-z0-9.-]+(?::\d{2,5})?$~', $base)) return $out;
    $urlOf = static fn(string $rel): string => $base . '/' . implode('/', array_map('rawurlencode', explode('/', $rel)));

    if ($panoFile !== null) {
        $out['pano']['url'] = $urlOf($panoPath);
        $got = lokasiHttpGet($out['pano']['url'], 20);
        if ($got['code'] === 404) $out['pano']['status'] = 'missing';
        elseif ($got['error'] !== '') { $out['pano']['status'] = 'error'; $out['pano']['error'] = $got['error']; }
        else {
            $norm = static fn(string $s): string => trim(str_replace("\r\n", "\n", $s));
            $out['pano']['status'] = $norm($localText) === $norm($got['body']) ? 'same' : 'old';
            $online = lokasiPanoAttrsFromText($got['body']);
            $diff = 0;
            for ($i = 0, $n = max(count($localAttrs), count($online ?? [])); $i < $n; $i++) if (($localAttrs[$i] ?? null) != ($online[$i] ?? null)) $diff++;
            $out['pano']['here'] = ['local' => count($localAttrs), 'online' => $online === null ? null : count($online), 'diff' => $diff];
            $out['pano']['nearby'] = $online !== null && $diff === 0 ? 'same' : 'old';
        }
    }
    if ($hasRuntime) {   // pembaca di server: versi lama nearby-locs.js hanya membaca lokasi-database.js, jadi hotspot di pano.xml diabaikan
        $out['runtime']['url'] = $urlOf($runtimeRel);
        $got = lokasiHttpGet($out['runtime']['url']);
        if ($got['code'] === 404) $out['runtime']['status'] = 'missing';
        elseif ($got['error'] !== '') { $out['runtime']['status'] = 'error'; $out['runtime']['error'] = $got['error']; }
        else $out['runtime']['status'] = str_contains($got['body'], LOKASI_PANO_TAG) ? 'same' : 'old';
    }
    return $out;
}
