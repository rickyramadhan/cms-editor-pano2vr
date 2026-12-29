<?php
declare(strict_types=1);

/**
 * Memori perubahan pano.xml (penamaan + terjemahan + isian hotspot).
 *
 * pano.xml dibuat ulang tiap tur di-export dari Pano2VR, sehingga hasil kerja di CMS (nama panorama, custom node ID,
 * koordinat, judul/tujuan hotspot, dan terjemahan) bisa tertimpa. Setiap penyimpanan lewat CMS dicatat ke sini
 * (hanya nilai yang BENAR-BENAR diubah di CMS). Saat pano.xml baru terdeteksi kehilangan catatan itu, Audit menawarkan
 * "Terapkan ulang": nilai dicocokkan lewat kunci yang sama (teks sumber / ID node / ID hotspot) lalu dilengkapi lagi.
 * Terjemahan hanya mengisi yang KOSONG, tidak menimpa terjemahan yang sudah ada di pano.xml baru.
 *
 * Lokasi: <CMS>/data/pano-memory/<jalur tur relatif htdocs>/memory.json (folder data/ tidak bisa diakses web, tidak ikut git).
 */
// Catatan: fungsi di berkas ini di-hoist PHP, sehingga require harus ada SEBELUM penjaga di bawah.
require_once dirname(__DIR__) . '/language-manager.php';
defined('PANO_SIZE_MIN') || define('PANO_SIZE_MIN', 20);    // batas ukuran hotspot (persen), lihat panoHotspotSetSize; di atas penjaga karena penjaga selalu kembali (fungsi di-hoist)
defined('PANO_SIZE_MAX') || define('PANO_SIZE_MAX', 300);
if (function_exists('panoMemoryFile')) return;

function panoMemoryFile(string $tourDir): string
{
    $src = rtrim(str_replace('\\', '/', $tourDir), '/');
    $real = @realpath($src);
    if ($real !== false) $src = rtrim(str_replace('\\', '/', $real), '/');
    $htdocs = str_replace('\\', '/', dirname(dirname(__DIR__)));
    $rel = stripos($src . '/', $htdocs . '/') === 0 ? trim(substr($src, strlen($htdocs)), '/') : 'luar-htdocs/' . substr(sha1($src), 0, 10) . '-' . basename($src);
    $rel = (string) preg_replace('~[^A-Za-z0-9._/-]~', '_', $rel);
    return str_replace('\\', '/', dirname(__DIR__)) . '/data/pano-memory/' . $rel . '/memory.json';
}

function panoMemoryEmpty(): array
{
    return ['version' => 1, 'updated' => '', 'translations' => [], 'panoramas' => [], 'hotspots' => [], 'start' => [], 'webelements' => [], 'pinning' => [], 'ignored' => ''];   // webelements = posisi pin Object Info (includes/oi-restore.php); pinning = snapshot penitikan hotspot navigasi terakhir (includes/hotspot-load.php)
}

function panoMemoryLoad(string $tourDir): ?array
{
    $file = panoMemoryFile($tourDir);
    if (!is_file($file)) return null;
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? array_replace(panoMemoryEmpty(), $data) : null;
}

function panoMemoryWrite(string $tourDir, array $data): void
{
    $file = panoMemoryFile($tourDir);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder memori pano.xml gagal dibuat.');
    $guard = str_replace('\\', '/', dirname(__DIR__)) . '/data/pano-memory/.htaccess';
    if (!is_file($guard)) @file_put_contents($guard, "Require all denied\nDeny from all\n");
    $data['updated'] = date('c');
    if (file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) throw new RuntimeException('Memori pano.xml gagal disimpan.');
}

/**
 * Penanda "sudah diedit" per panorama untuk editor hotspot langsung (Audit › Hotspot › "Edit di panorama").
 * Tiap Simpan yang benar-benar mengubah hotspot mencatat waktu terakhir, jumlah simpan, dan jumlah perubahan per node,
 * supaya di daftar panorama terlihat mana yang sudah pernah disunting. Disimpan di sebelah memory.json (folder data/, tidak ikut tur).
 */
function hotspotEditsFile(string $tourDir): string
{
    return dirname(panoMemoryFile($tourDir)) . '/hotspot-edits.json';
}

/** @return array<string, array{at:string, saves:int, changes:int}> kunci = node ID huruf kecil */
function hotspotEditsLoad(string $tourDir): array
{
    $file = hotspotEditsFile($tourDir);
    if (!is_file($file)) return [];
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function hotspotEditsMark(string $tourDir, string $nodeId, int $changes): void
{
    $key = strtolower(trim($nodeId));
    if ($key === '') return;
    $data = hotspotEditsLoad($tourDir);
    $prev = is_array($data[$key] ?? null) ? $data[$key] : [];
    $data[$key] = ['at' => date('c'), 'saves' => (int) ($prev['saves'] ?? 0) + 1, 'changes' => (int) ($prev['changes'] ?? 0) + max(0, $changes)];
    $file = hotspotEditsFile($tourDir);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder catatan edit hotspot gagal dibuat.');
    $guard = str_replace('\\', '/', dirname(__DIR__)) . '/data/pano-memory/.htaccess';
    if (!is_file($guard)) @file_put_contents($guard, "Require all denied\nDeny from all\n");
    if (file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) throw new RuntimeException('Catatan edit hotspot gagal disimpan.');
}

/** Label singkat waktu edit terakhir, mis. "30 Nov 14.02" (bulan Indonesia). */
function hotspotEditsLabel(string $iso): string
{
    try { $d = (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Asia/Jakarta')); }   // php.ini XAMPP memakai Europe/Berlin: tampilkan dalam WIB
    catch (Throwable $e) { return ''; }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $d->format('j') . ' ' . $bulan[(int) $d->format('n') - 1] . ($d->format('Y') !== date('Y') ? ' ' . $d->format('Y') : '') . ' ' . $d->format('H.i');
}

/** Catat perubahan yang dibuat di CMS: ['translations'=>[sumber=>[kode=>nilai]], 'panoramas'=>[node=>[atribut=>nilai]], 'hotspots'=>['node|id'=>[field=>nilai]], 'start'=>['tour'=>[node|pan|tilt|fov=>nilai]]]. Nilai '' menghapus catatan. */
function panoMemoryRecord(string $tourDir, array $edits): void
{
    $data = panoMemoryLoad($tourDir) ?? panoMemoryEmpty();
    $touched = false;
    foreach (['translations', 'panoramas', 'hotspots', 'start'] as $section) {
        foreach ((array) ($edits[$section] ?? []) as $key => $fields) {
            if (!is_array($fields)) continue;
            foreach ($fields as $field => $value) {
                $value = (string) $value;
                if ($value === '') unset($data[$section][$key][$field]);
                else $data[$section][$key][$field] = $value;
                $touched = true;
            }
            if (isset($data[$section][$key]) && $data[$section][$key] === []) unset($data[$section][$key]);
        }
    }
    if (!$touched) return;
    $data['ignored'] = '';
    // Jika hotspot disimpan lewat CMS, perbarui snapshot penitikan terbaru agar perubahan dari CMS tidak dianggap export ulang eksternal.
    if (!empty($edits['hotspots']) && is_file(rtrim($tourDir, '/\\') . '/pano.xml')) {
        require_once __DIR__ . '/hotspot-load.php';
        if (function_exists('hlSnapshotFromFile')) {
            $snap = hlSnapshotFromFile(rtrim($tourDir, '/\\') . '/pano.xml', true);
            if ($snap['hash'] !== '') {
                $data['pinning'] = [
                    'hash' => $snap['hash'],
                    'panoramas' => $snap['panoramas'],
                    'hotspots' => $snap['hotspots'],
                    'at' => date('c'),
                    'ignoredHash' => '',
                ];
            }
        }
    }
    panoMemoryWrite($tourDir, $data);
}

/** Terjemahan di pano.xml saat ini: ['languages' => [kode...], 'map' => [sumber => [kode => nilai]]]. */
function panoMemoryTranslationState(DOMXPath $xpath): array
{
    $node = $xpath->query('//masternode/translations/json')?->item(0);
    if (!$node instanceof DOMElement) return ['languages' => [], 'map' => []];
    $data = json_decode($node->textContent, true);
    if (!is_array($data)) return ['languages' => [], 'map' => []];
    $languages = array_values(array_filter((array) ($data['languages'] ?? []), 'is_string'));
    $map = [];
    foreach ((array) ($data['translations'] ?? []) as $source => $values) {
        if (!is_array($values)) continue;
        foreach ($languages as $index => $code) $map[(string) $source][$code] = trim((string) ($values[$index] ?? ''));
    }
    return ['languages' => $languages, 'map' => $map];
}

/** Awal catatan untuk tur yang belum punya memori: terjemahan yang sudah ada di pano.xml (semuanya hasil kerja di CMS). */
function panoMemorySeed(string $tourDir, DOMDocument $dom): void
{
    if (panoMemoryLoad($tourDir) !== null) return;
    $state = panoMemoryTranslationState(new DOMXPath($dom));
    $edits = ['translations' => []];
    foreach ($state['map'] as $source => $codes) foreach ($codes as $code => $value) if ($value !== '') $edits['translations'][$source][$code] = $value;
    $data = panoMemoryEmpty();
    foreach ($edits['translations'] as $source => $codes) $data['translations'][$source] = $codes;
    panoMemoryWrite($tourDir, $data);
}

/** Teks yang dipakai sebagai sumber terjemahan: judul panorama dan judul hotspot. */
function panoMemoryUsedSources(DOMXPath $xpath): array
{
    $used = [];
    foreach ($xpath->query('//panorama/userdata/@title | //hotspot/@title') ?: [] as $attribute) {
        $text = trim((string) $attribute->nodeValue);
        if ($text !== '') $used[$text] = true;
    }
    return $used;
}

/*
 * Ukuran hotspot dalam persen (editor "Edit di panorama"). Hotspot use3D digambar pemutar sebesar 1/distance3D
 * (pano2vr_player.js: perspective + translate3d(0,0,-distance3D), atau scale(100/fov*tinggi/distance3D)), jadi ukuran diubah lewat
 * distance3D: 100% = jarak hasil export Pano2VR, 50% = jarak dua kali lipat. Persen yang dipakai disimpan di atribut cmssize
 * (diabaikan pemutar) supaya editor bisa menampilkannya lagi dan jarak dasarnya bisa dihitung balik: dasar = distance3D x cmssize / 100.
 * Export ulang dari Pano2VR = kembali 100% (tanpa cmssize); memori pano mencatat persennya untuk "Terapkan ulang".
 */
function panoHotspotCanSize(DOMElement $hotspot): bool
{
    return (float) $hotspot->getAttribute('use3D') === 1.0 && (float) $hotspot->getAttribute('distance3D') > 0;
}

function panoHotspotSize(DOMElement $hotspot): int
{
    $size = (int) $hotspot->getAttribute('cmssize');
    return $size >= PANO_SIZE_MIN && $size <= PANO_SIZE_MAX ? $size : 100;
}

/** Setel ukuran (persen) hotspot 3D; false bila hotspot bukan 3D. Ukuran 100 menghapus cmssize (sama dengan hasil export). */
function panoHotspotSetSize(DOMElement $hotspot, int $size): bool
{
    if (!panoHotspotCanSize($hotspot)) return false;
    $size = max(PANO_SIZE_MIN, min(PANO_SIZE_MAX, $size));
    $base = (float) $hotspot->getAttribute('distance3D') * panoHotspotSize($hotspot) / 100;
    $hotspot->setAttribute('distance3D', rtrim(rtrim(number_format($base * 100 / $size, 3, '.', ''), '0'), '.'));
    if ($size === 100) $hotspot->removeAttribute('cmssize');
    else $hotspot->setAttribute('cmssize', (string) $size);
    return true;
}

/** Daftar perubahan tersimpan yang belum ada di pano.xml ini. */
function panoMemoryPlan(DOMDocument $dom, array $data): array
{
    $xpath = new DOMXPath($dom);
    $plan = ['translations' => [], 'panoramas' => [], 'hotspots' => [], 'start' => []];
    $used = panoMemoryUsedSources($xpath);
    $state = panoMemoryTranslationState($xpath);
    foreach ((array) $data['translations'] as $source => $codes) {
        if (!isset($used[(string) $source])) continue;   // teks sudah tidak dipakai tur ini
        foreach ((array) $codes as $code => $value) {
            if (trim((string) $value) === '') continue;
            if (trim((string) ($state['map'][(string) $source][(string) $code] ?? '')) === '') $plan['translations'][] = ['source' => (string) $source, 'code' => (string) $code, 'value' => (string) $value];
        }
    }
    foreach ((array) $data['panoramas'] as $nodeId => $attributes) {
        $element = $xpath->query('//panorama[@id=' . panoMemoryLiteral((string) $nodeId) . ']/userdata')?->item(0);
        if (!$element instanceof DOMElement) continue;
        foreach ((array) $attributes as $attribute => $value) {
            if (!in_array($attribute, ['title', 'customnodeid', 'latitude', 'longitude', 'cmsair'], true)) continue;
            if ($element->getAttribute($attribute) !== (string) $value) $plan['panoramas'][] = ['node' => (string) $nodeId, 'field' => (string) $attribute, 'from' => $element->getAttribute($attribute), 'value' => (string) $value];
        }
    }
    foreach ((array) $data['hotspots'] as $key => $fields) {
        [$nodeId, $hotspotId] = array_pad(explode('|', (string) $key, 2), 2, '');
        $element = $xpath->query('//panorama[@id=' . panoMemoryLiteral($nodeId) . ']//hotspot[@id=' . panoMemoryLiteral($hotspotId) . ']')?->item(0);
        if (!$element instanceof DOMElement) continue;
        foreach ((array) $fields as $field => $value) {
            if ($field === 'size') {   // ukuran (persen) dari editor "Edit di panorama"; nilai mentah untuk diterapkan, 'show' untuk banner
                $want = (int) $value; $now = panoHotspotSize($element);
                if ($want >= PANO_SIZE_MIN && $want <= PANO_SIZE_MAX && $want !== $now && panoHotspotCanSize($element)) $plan['hotspots'][] = ['node' => $nodeId, 'hotspot' => $hotspotId, 'field' => 'size', 'from' => $now . '%', 'value' => (string) $want, 'show' => $want . '%'];
                continue;
            }
            if (!in_array($field, ['title', 'url', 'target', 'pan', 'tilt'], true)) continue;   // pan/tilt: posisi hasil Kalibrasi Hotspot (includes/hotspot-calibration.php)
            $differs = in_array($field, ['pan', 'tilt'], true) ? abs((float) $element->getAttribute($field) - (float) $value) > 0.0005 : $element->getAttribute($field) !== (string) $value;
            if ($differs) $plan['hotspots'][] = ['node' => $nodeId, 'hotspot' => $hotspotId, 'field' => (string) $field, 'from' => $element->getAttribute($field), 'value' => (string) $value];
        }
    }
    // panorama awal tur (tour@start + arah pandang awalnya): export ulang dari Pano2VR mengembalikannya ke pengaturan Pano2VR
    $saved = (array) (((array) ($data['start'] ?? []))['tour'] ?? []);
    $savedNode = trim((string) ($saved['node'] ?? ''));
    if ($savedNode !== '' && ($xpath->query('//panorama[@id=' . panoMemoryLiteral($savedNode) . ']')?->length ?? 0) > 0) {
        $want = ['node' => $savedNode, 'pan' => (float) ($saved['pan'] ?? 0), 'tilt' => (float) ($saved['tilt'] ?? 0), 'fov' => (float) ($saved['fov'] ?? 70)];
        $now = panoStartRead($xpath);
        $same = $now !== null && $now['node'] === $want['node'] && $now['explicit'] && abs($now['pan'] - $want['pan']) <= 0.005 && abs($now['tilt'] - $want['tilt']) <= 0.005 && abs($now['fov'] - $want['fov']) <= 0.005;
        if (!$same) $plan['start'][] = $want + ['from' => $now !== null ? panoStartLabel($now) : '', 'value' => panoStartLabel($want)];
    }
    $plan['count'] = count($plan['translations']) + count($plan['panoramas']) + count($plan['hotspots']) + count($plan['start']);
    $plan['hash'] = sha1(json_encode([$plan['translations'], $plan['panoramas'], $plan['hotspots'], $plan['start']], JSON_UNESCAPED_UNICODE));
    return $plan;
}

/** Terapkan rencana ke DOM; kembalikan jumlah perubahan. */
function panoMemoryApply(DOMDocument $dom, array $plan, string $root): int
{
    $xpath = new DOMXPath($dom);
    $applied = 0;
    if ($plan['translations'] !== []) {
        $jsonNode = $xpath->query('//masternode/translations/json')?->item(0);
        if (!$jsonNode instanceof DOMElement) $jsonNode = createTranslationBlock($dom, $xpath, $root);
        if ($jsonNode instanceof DOMElement) {
            $data = json_decode($jsonNode->textContent, true);
            $data = is_array($data) ? $data : [];
            $languages = array_values((array) ($data['languages'] ?? []));
            $translations = (array) ($data['translations'] ?? []);
            foreach ($plan['translations'] as $item) {
                $index = array_search($item['code'], $languages, true);
                if ($index === false) continue;
                $row = array_pad(array_values((array) ($translations[$item['source']] ?? [])), count($languages) + 1, '');
                if (trim((string) $row[$index]) !== '') continue;   // jangan menimpa terjemahan yang sudah ada
                $row[$index] = $item['value'];
                $translations[$item['source']] = $row;
                $applied++;
            }
            $data['translations'] = $translations === [] ? new stdClass() : $translations;
            $jsonNode->nodeValue = '';
            $jsonNode->appendChild($dom->createTextNode((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        }
    }
    foreach ($plan['panoramas'] as $item) {
        $element = $xpath->query('//panorama[@id=' . panoMemoryLiteral($item['node']) . ']/userdata')?->item(0);
        if ($element instanceof DOMElement) { $element->setAttribute($item['field'], $item['value']); $applied++; }
    }
    foreach ($plan['hotspots'] as $item) {
        $element = $xpath->query('//panorama[@id=' . panoMemoryLiteral($item['node']) . ']//hotspot[@id=' . panoMemoryLiteral($item['hotspot']) . ']')?->item(0);
        if (!$element instanceof DOMElement) continue;
        if ($item['field'] === 'size') { if (panoHotspotSetSize($element, (int) $item['value'])) $applied++; continue; }
        $element->setAttribute($item['field'], $item['value']); $applied++;
    }
    foreach ((array) ($plan['start'] ?? []) as $item) {
        if (panoStartApply($dom, $xpath, (string) $item['node'], (float) $item['pan'], (float) $item['tilt'], (float) $item['fov'])) $applied++;
    }
    return $applied;
}

function panoMemoryLiteral(string $value): string
{
    if (!str_contains($value, "'")) return "'" . $value . "'";
    if (!str_contains($value, '"')) return '"' . $value . '"';
    return "concat('" . str_replace("'", "',\"'\",'", $value) . "')";
}

/** Angka untuk pano.xml: maksimal dua desimal tanpa nol di belakang (mis. 120, 45.5, -12.25). */
function panoNumber(float $value): string
{
    $text = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    return ($text === '' || $text === '-0') ? '0' : $text;
}

function panoStartLabel(array $start): string
{
    return $start['node'] . ' · pan ' . panoNumber((float) $start['pan']) . '° · tilt ' . panoNumber((float) $start['tilt']) . '° · fov ' . panoNumber((float) $start['fov']) . '°';
}

/**
 * Panorama awal tur = atribut start pada <tour>; arah pandang awalnya = <view><start pan tilt fov> milik panorama itu.
 * explicit=false: <tour> tidak punya start, jadi panorama pertama yang dipakai (bawaan Pano2VR). found=false: node-nya tidak ada di pano.xml.
 */
function panoStartRead(DOMXPath $xpath): ?array
{
    $tour = $xpath->query('/tour')?->item(0);
    $first = $xpath->query('//panorama[@id]')?->item(0);
    if (!$tour instanceof DOMElement || !$first instanceof DOMElement) return null;
    $node = trim($tour->getAttribute('start'));
    $explicit = $node !== '';
    if (!$explicit) $node = $first->getAttribute('id');
    $panorama = $xpath->query('//panorama[@id=' . panoMemoryLiteral($node) . ']')?->item(0);
    $start = $panorama instanceof DOMElement ? $xpath->query('./view/start', $panorama)?->item(0) : null;
    $read = static fn(string $name, float $fallback): float => $start instanceof DOMElement && $start->hasAttribute($name) ? (float) $start->getAttribute($name) : $fallback;
    return ['node' => $node, 'found' => $panorama instanceof DOMElement, 'explicit' => $explicit, 'pan' => $read('pan', 0.0), 'tilt' => $read('tilt', 0.0), 'fov' => $read('fov', 70.0)];
}

/** Tulis panorama awal ke DOM: <tour start> dan <view><start pan tilt fov>. Mengembalikan true bila ada yang berubah; melempar bila panorama tidak ada. */
function panoStartApply(DOMDocument $dom, DOMXPath $xpath, string $node, float $pan, float $tilt, float $fov): bool
{
    $tour = $xpath->query('/tour')?->item(0);
    $panorama = $xpath->query('//panorama[@id=' . panoMemoryLiteral($node) . ']')?->item(0);
    if (!$tour instanceof DOMElement || !$panorama instanceof DOMElement) throw new RuntimeException('Panorama "' . $node . '" tidak ditemukan di pano.xml.');
    $view = $xpath->query('./view', $panorama)?->item(0);
    if (!$view instanceof DOMElement) throw new RuntimeException('Panorama "' . $node . '" tidak punya elemen <view> di pano.xml.');
    $pan = fmod($pan, 360.0);
    if ($pan > 180) $pan -= 360;
    if ($pan <= -180) $pan += 360;
    $tilt = max(-90.0, min(90.0, $tilt));
    $fov = max(1.0, min(179.0, $fov));
    $changed = false;
    if ($tour->getAttribute('start') !== $node) { $tour->setAttribute('start', $node); $changed = true; }
    $start = $xpath->query('./start', $view)?->item(0);
    if (!$start instanceof DOMElement) { $start = $dom->createElement('start'); $view->insertBefore($start, $view->firstChild); $changed = true; }
    foreach (['pan' => $pan, 'tilt' => $tilt, 'fov' => $fov] as $name => $value) {
        if ($start->hasAttribute($name) && abs((float) $start->getAttribute($name) - $value) <= 0.005) continue;
        $start->setAttribute($name, panoNumber($value));
        $changed = true;
    }
    return $changed;
}

function translationPayloadHasValues(array $translations): bool
{
    foreach ($translations as $values) {
        if (!is_array($values)) continue;
        foreach ($values as $value) if (trim((string) $value) !== '') return true;
    }
    return false;
}

/** Buat <translations><json> di dalam <masternode> (format sama dengan hasil Pano2VR) dan kembalikan elemen <json>-nya. */
function createTranslationBlock(DOMDocument $dom, DOMXPath $xpath, string $root): ?DOMElement
{
    $master = $xpath->query('//masternode')?->item(0);
    if (!$master instanceof DOMElement) return null;
    $registry = languageRegistry($root);
    $languages = [];
    foreach ($registry as $code => $language) if ($code !== 'id') $languages[] = (string) ($language['pano'] ?? $code);
    if ($languages === []) return null;
    $block = $dom->createElement('translations');
    $json = $dom->createElement('json');
    $json->appendChild($dom->createTextNode(json_encode(['languages' => $languages, 'projectLanguage' => (string) ($registry['id']['pano'] ?? 'id-ID'), 'translations' => new stdClass()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)));
    $block->appendChild($dom->createTextNode("\n      "));
    $block->appendChild($json);
    foreach ($registry as $code => $language) {
        $meta = $dom->createElement('projecttranslation');
        $meta->setAttribute('langcode', (string) ($language['pano'] ?? $code));
        $meta->setAttribute('langname', (string) ($language['nativeLabel'] ?? $language['label'] ?? $code));
        $block->appendChild($dom->createTextNode("\n      "));
        $block->appendChild($meta);
    }
    $block->appendChild($dom->createTextNode("\n    "));
    $master->appendChild($dom->createTextNode('  '));
    $master->appendChild($block);
    $master->appendChild($dom->createTextNode("\n  "));
    return $json;
}
