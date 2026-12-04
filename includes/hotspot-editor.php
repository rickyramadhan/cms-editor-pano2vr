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

/** Tujuan hotspot: kosong, "{id-panorama}", atau alamat web http(s). */
function heUrl(mixed $value): string
{
    $url = trim((string) $value);
    if ($url === '' || preg_match('/^\{[A-Za-z0-9_-]{1,100}\}$/D', $url)) return $url;
    if (preg_match('#^https?://[^\s<>"\']{1,500}$#i', $url)) return $url;
    throw new RuntimeException('Tujuan hotspot tidak valid: ' . mb_substr($url, 0, 60) . ' (pakai {id panorama} atau alamat https://…).');
}

function heSize(mixed $value, string $label): int
{
    if (!is_numeric($value) || (int) round((float) $value) < PANO_SIZE_MIN || (int) round((float) $value) > PANO_SIZE_MAX) throw new RuntimeException($label . ' harus ' . PANO_SIZE_MIN . '–' . PANO_SIZE_MAX . '%.');
    return (int) round((float) $value);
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
    return null;
}

/**
 * Format hotspot proyek (skin Badung): menuju panorama drone = skin drone_icon_project, menuju panorama darat = hotspot_darat_project
 * (dari panorama drone pun tetap skin darat; tur menggambarnya sebagai "drone ke darat"). Skin tur mengenali panorama drone dari tujuan
 * hotspot drone_icon_project, jadi skin drone yang menuju panorama darat membuat panorama darat itu ikut dianggap drone (gaya semua
 * hotspotnya salah), dan skin darat yang menuju panorama drone tampil sebagai hotspot darat. Dua kesalahan itu ditolak di sini.
 * Mengembalikan ['air' => [url-id => true], 'ground' => [url-id => true]]; kunci = isi {…} di url (node ID atau Custom Node ID).
 */
function heSceneKinds(DOMXPath $xpath): array
{
    $air = []; $ids = [];
    foreach ($xpath->query('//panorama') ?: [] as $pano) {
        if (!$pano instanceof DOMElement) continue;
        $user = $xpath->query('./userdata', $pano)?->item(0);
        $keys = array_filter([$pano->getAttribute('id'), $user instanceof DOMElement ? trim($user->getAttribute('customnodeid')) : '']);
        foreach ($keys as $key) $ids[$key] = $keys;
        if ($user instanceof DOMElement && preg_match('/^\s*(drone|udara)\b/iu', $user->getAttribute('title'))) foreach ($keys as $key) $air[$key] = true;
    }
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
    if ($skin === 'hotspot_darat_project' && isset($kinds['air'][$t])) throw new RuntimeException($label . ': panorama tujuan ' . $t . ' adalah panorama drone, jadi jenisnya harus "Drone" (skin drone_icon_project). Tidak ada yang diubah.');
    if ($skin === 'drone_icon_project' && !isset($kinds['air'][$t]) && isset($kinds['ground'][$t])) throw new RuntimeException($label . ': panorama tujuan ' . $t . ' adalah panorama darat, jadi jenisnya harus "Hotspot darat" atau "Drone ke darat" (skin hotspot_darat_project). Tidak ada yang diubah.');
}

/** Terapkan operasi ke satu panorama. Mengembalikan ['updated' => n, 'deleted' => n, 'added' => [id baru...], 'changed' => bool]. */
function heApply(string $projectRoot, string $locationId, array $in): array
{
    $nodeId = heId($in['nodeId'] ?? '', 'Panorama');
    $updates = array_slice((array) ($in['update'] ?? []), 0, 300);
    $deletes = array_slice((array) ($in['delete'] ?? []), 0, 300);
    $adds = array_slice((array) ($in['add'] ?? []), 0, 100);
    if ($updates === [] && $deletes === [] && $adds === []) throw new RuntimeException('Tidak ada perubahan untuk disimpan.');

    $panoFile = hcFindPano($projectRoot, $locationId);
    if ($panoFile === null) throw new RuntimeException('pano.xml lokasi tidak ditemukan.');
    $tourDir = dirname($panoFile);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
    $xpath = new DOMXPath($dom);
    $pano = $xpath->query('//panorama[@id=' . hcLiteral($nodeId) . ']')?->item(0);
    if (!$pano instanceof DOMElement) throw new RuntimeException('Panorama ' . $nodeId . ' tidak ditemukan di pano.xml.');
    $container = $xpath->query('./hotspots', $pano)?->item(0);
    $find = static fn(string $id): ?DOMElement => ($container instanceof DOMElement && ($el = $xpath->query('./hotspot[@id=' . hcLiteral($id) . ']', $container)?->item(0)) instanceof DOMElement) ? $el : null;

    // ---- validasi semua dulu (tidak ada yang ditulis sebelum semuanya lolos)
    $plan = ['update' => [], 'delete' => [], 'add' => []];
    $touched = [];
    $kinds = heSceneKinds($xpath);   // format skin vs jenis panorama tujuan (heCheckFormat)
    foreach ($updates as $i => $u) {
        if (!is_array($u)) throw new RuntimeException('Perubahan hotspot #' . ($i + 1) . ' tidak valid.');
        $id = heId($u['id'] ?? '', 'ID hotspot');
        if ($find($id) === null) throw new RuntimeException('Hotspot ' . $id . ' tidak ditemukan di ' . $nodeId . ' (mungkin tur sudah di-export ulang). Tidak ada yang diubah.');
        $fields = [];
        if (array_key_exists('title', $u)) $fields['title'] = heTitle($u['title']);
        if (array_key_exists('url', $u)) { $fields['url'] = heUrl($u['url']); heCheckFormat($kinds, $find($id)->getAttribute('skinid'), $fields['url'], 'Hotspot ' . $id); }
        if (array_key_exists('pan', $u)) $fields['pan'] = heAngle($u['pan'], 'Pan hotspot ' . $id, 3600);
        if (array_key_exists('tilt', $u)) $fields['tilt'] = heAngle($u['tilt'], 'Tilt hotspot ' . $id, 90);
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
            'keepTarget' => !empty($a['keepTarget']), 'size' => array_key_exists('size', $a) ? heSize($a['size'], 'Ukuran hotspot baru') : 100];   // hasil Salin-Tempel: arah tiba (target) hotspot asal ikut, bila tujuannya sama
        if ($row['title'] === '') throw new RuntimeException('Hotspot baru #' . ($i + 1) . ' belum diberi judul.');
        heCheckFormat($kinds, $skin, $row['url'], 'Hotspot baru "' . $row['title'] . '"');
        $row['template'] = heTemplate($xpath, $pano, $skin, $row['fromNode'], $row['fromId']);
        if (!$row['template'] instanceof DOMElement) throw new RuntimeException('Belum ada hotspot contoh berjenis "' . $skin . '" di tur ini, jadi hotspot baru tidak bisa dibuat dari editor. Buat satu lewat Pano2VR dulu.');
        $plan['add'][] = $row;
    }
    if ($plan['update'] === [] && $plan['delete'] === [] && $plan['add'] === []) return ['updated' => 0, 'deleted' => 0, 'added' => [], 'changed' => false];

    // pastikan ada wadah <hotspots> bila perlu menambah
    if ($plan['add'] !== [] && !$container instanceof DOMElement) {
        $source = $xpath->query('//panorama/hotspots')?->item(0);
        if (!$source instanceof DOMElement) throw new RuntimeException('Tur ini belum punya blok hotspot sama sekali.');
        $container = $source->cloneNode(false);
        foreach ($xpath->query('./*[not(self::hotspot)]', $source) as $child) $container->appendChild($child->cloneNode(true));
        $pano->appendChild($container);
    }

    // ---- terapkan ke DOM
    $memory = [];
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
        $new->setAttribute('pan', hcFmt($row['pan']));
        $new->setAttribute('tilt', hcFmt($row['tilt']));
        // 3D distort selalu aktif untuk skin hotspot proyek (skin.js: ggUse3d = use3D), supaya hotspot menempel ke panorama seperti hotspot lain di tur
        if (in_array($row['skin'], ['drone_icon_project', 'hotspot_darat_project'], true)) {
            $new->setAttribute('use3D', '1');
            if ((float) $new->getAttribute('distance3D') <= 0) $new->setAttribute('distance3D', $row['skin'] === 'drone_icon_project' ? '571.503' : '475.718');
        }
        // ukuran: contoh yang sudah diubah ukurannya dinormalkan dulu ke jarak dasarnya (cmssize contoh tidak ikut), lalu persen hotspot baru diterapkan
        if (panoHotspotCanSize($new)) panoHotspotSetSize($new, $row['size']);
        else $new->removeAttribute('cmssize');
        // hotspot baru memakai arah bawaan panorama tujuan (bisa diatur lewat kartu Audit); hasil Tempel dari hotspot yang tujuannya sama membawa arah tibanya
        if (!($row['keepTarget'] && trim($row['template']->getAttribute('url')) === $row['url'])) $new->removeAttribute('target');
        $indent = ($last instanceof DOMElement && $last->previousSibling instanceof DOMText && trim($last->previousSibling->nodeValue ?? '') === '') ? $last->previousSibling->nodeValue : "\n      ";
        $anchor = $last instanceof DOMElement ? $last->nextSibling : null;
        $container->insertBefore($dom->createTextNode((string) $indent), $anchor);
        $container->insertBefore($new, $anchor);
        $added[] = $newId;
    }

    // ---- tulis: cadangan dulu, lalu pano.xml
    $backupDirectory = cmsBackupEnsure($tourDir, 'media');
    if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0775, true) && !is_dir($backupDirectory)) throw new RuntimeException('Folder cadangan pano.xml gagal dibuat.');
    if (!copy($panoFile, $backupDirectory . '/pano-before-hotspot-editor-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
    $xml = $dom->saveXML();
    if ($xml === false || file_put_contents($panoFile, $xml, LOCK_EX) === false) throw new RuntimeException('pano.xml gagal disimpan.');
    try { if ($memory !== []) panoMemoryRecord($tourDir, ['hotspots' => $memory]); }   // judul/tujuan/posisi hotspot yang sudah ada, supaya bisa dipulihkan setelah export ulang
    catch (Throwable) { /* memori hanya cadangan pemulihan; gagal mencatat tidak membatalkan simpan */ }
    return ['updated' => count($plan['update']), 'deleted' => count($plan['delete']), 'added' => $added, 'changed' => true];
}
