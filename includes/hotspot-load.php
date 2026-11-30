<?php
declare(strict_types=1);

/**
 * Load Hotspot: panggil kembali POSISI hotspot (pan/tilt) yang pernah diatur lewat CMS setelah pano.xml tertimpa export ulang Pano2VR.
 *
 * Posisi hotspot hanya hidup di pano.xml (<hotspot pan tilt>), jadi export ulang mengembalikannya ke posisi Pano2VR. Setiap kali CMS menggeser
 * hotspot (Kalibrasi Hotspot, "Edit di panorama", editor Object Informasi), posisi baru dicatat ke memori pano.xml
 * (data/pano-memory/.../memory.json › hotspots['node|idHotspot'] = pan, tilt, ref; ref = tujuan hotspot saat dicatat). Berkas ini membandingkan
 * catatan itu dengan pano.xml SEKARANG dan memuat kembali yang berbeda. Tidak ada posisi yang dikarang: yang tidak tercatat tidak disentuh.
 *
 * Pencocokan: kunci 'node|id' (Pano2VR menjaga id nodeNN dan PointNN saat export ulang). Dua pengaman:
 *   - id sama tetapi tujuan (url) berbeda dari saat dicatat (hotspot dihapus lalu dibuat lagi dengan id yang sama) → diberi peringatan, tidak dicentang;
 *   - id tidak ada lagi tetapi tujuan tercatat cocok dengan tepat SATU hotspot lain di panorama itu tanpa catatan sendiri → dipasangkan lewat tujuan.
 * Yang tidak punya pasangan dihitung sebagai "yatim" (hotspot dihapus atau id berubah) dan hanya dilaporkan.
 */
require_once __DIR__ . '/pano-memory.php';
require_once __DIR__ . '/backup-store.php';
if (function_exists('hlScan')) return;

/** Selisih sudut terkecil dalam derajat (359.9 dan -0.1 dianggap sama arah). */
function hlAngleDiff(float $a, float $b): float
{
    $d = fmod(abs($a - $b), 360.0);
    return $d > 180.0 ? 360.0 - $d : $d;
}

/** Angka pan/tilt untuk pano.xml: tiga desimal (sama dengan Kalibrasi Hotspot dan editor langsung). */
function hlFmt(float $value): string
{
    return number_format($value, 3, '.', '');
}

function hlNumber(mixed $value, float $limit): ?float
{
    if (!is_numeric($value) || !is_finite((float) $value) || abs((float) $value) > $limit) return null;
    return (float) $value;
}

/** Hotspot dan nama panorama di satu dokumen pano.xml: ['panoramas' => [node => nama], 'hotspots' => ['node|id' => [node, id, title, url, pan, tilt, skin]]]. */
function hlRead(DOMDocument $dom): array
{
    $xpath = new DOMXPath($dom);
    $panoramas = []; $hotspots = [];
    foreach ($xpath->query('//panorama[@id]') ?: [] as $panorama) {
        if (!$panorama instanceof DOMElement) continue;
        $node = $panorama->getAttribute('id');
        $userdata = $xpath->query('./userdata', $panorama)?->item(0);
        $title = $userdata instanceof DOMElement ? trim($userdata->getAttribute('title')) : '';
        $panoramas[$node] = ($title !== '' && !preg_match('/^default\d*$/i', $title)) ? $title : $node;
        foreach ($xpath->query('.//hotspot[@id]', $panorama) ?: [] as $hotspot) {
            if (!$hotspot instanceof DOMElement) continue;
            $id = $hotspot->getAttribute('id');
            $hotspots[$node . '|' . $id] = ['node' => $node, 'id' => $id, 'title' => trim($hotspot->getAttribute('title')) ?: $id, 'url' => trim($hotspot->getAttribute('url')), 'pan' => (float) $hotspot->getAttribute('pan'), 'tilt' => (float) $hotspot->getAttribute('tilt'), 'skin' => trim($hotspot->getAttribute('skinid'))];
        }
    }
    return ['panoramas' => $panoramas, 'hotspots' => $hotspots];
}

/** Catatan posisi di memori: ['node|id' => ['pan' => ?float, 'tilt' => ?float, 'ref' => string]]; entri tanpa pan maupun tilt dilewati. Tahan terhadap 'hotspots' berupa [] (tur tanpa catatan). */
function hlMemoryEntries(array $memory): array
{
    $store = $memory['hotspots'] ?? [];
    if (!is_array($store)) return [];
    $out = [];
    foreach ($store as $key => $fields) {
        if (!is_array($fields) || !str_contains((string) $key, '|')) continue;
        $pan = hlNumber($fields['pan'] ?? null, 3600); $tilt = hlNumber($fields['tilt'] ?? null, 90);
        if ($pan === null && $tilt === null) continue;
        $out[(string) $key] = ['pan' => $pan, 'tilt' => $tilt, 'ref' => trim((string) ($fields['ref'] ?? ''))];
    }
    return $out;
}

/** Catat posisi hotspot yang baru digeser lewat CMS: $rows = ['node|id' => ['pan' => float, 'tilt' => float, 'ref' => url hotspot saat ini]]. */
function hlRemember(string $tourDir, array $rows): void
{
    $edits = [];
    foreach ($rows as $key => $row) {
        if (!is_array($row) || !isset($row['pan'], $row['tilt'])) continue;
        $edits[(string) $key] = ['pan' => hlFmt((float) $row['pan']), 'tilt' => hlFmt((float) $row['tilt']), 'ref' => trim((string) ($row['ref'] ?? ''))];
    }
    if ($edits !== []) panoMemoryRecord($tourDir, ['hotspots' => $edits]);
}

/** Tujuan (url) tiap hotspot di sebuah dokumen pano.xml berupa teks: ['node|id' => url]. */
function hlUrlMap(string $xml): array
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    if (!@$dom->loadXML($xml)) return [];
    $out = [];
    foreach (hlRead($dom)['hotspots'] as $key => $hotspot) $out[$key] = $hotspot['url'];
    return $out;
}

/**
 * Bandingkan catatan memori dengan pano.xml.
 *
 * @return array{summary: array<string,int>, items: array[], orphans: string[]}
 *   items: hotspot yang posisinya berbeda dari catatan: key (kunci memori), node, panorama, id (hotspot SEKARANG), title, url, skin, from {pan,tilt}, to {pan,tilt},
 *          match ('id' | 'tujuan'), warn (teks peringatan atau '')
 */
function hlScan(DOMDocument $dom, array $memory): array
{
    $read = hlRead($dom);
    $entries = hlMemoryEntries($memory);
    $claimed = [];   // kunci hotspot SEKARANG yang sudah dipasangkan lewat tujuan
    $items = []; $orphans = []; $same = 0;

    foreach ($entries as $key => $entry) {
        $target = isset($read['hotspots'][$key]) ? $key : null;
        $match = 'id';
        if ($target === null) {   // id tidak ada lagi: cari lewat tujuan yang dicatat, hanya bila hasilnya tak ambigu
            [$node] = explode('|', $key, 2);
            $candidates = [];
            if ($entry['ref'] !== '' && isset($read['panoramas'][$node])) {
                foreach ($read['hotspots'] as $hotKey => $hotspot) if ($hotspot['node'] === $node && $hotspot['url'] === $entry['ref'] && !isset($entries[$hotKey]) && !isset($claimed[$hotKey])) $candidates[] = $hotKey;
            }
            if (count($candidates) !== 1) { $orphans[] = $key; continue; }
            $target = $candidates[0]; $match = 'tujuan'; $claimed[$target] = true;
        }
        $hotspot = $read['hotspots'][$target];
        $toPan = $entry['pan'] ?? $hotspot['pan']; $toTilt = $entry['tilt'] ?? $hotspot['tilt'];
        if (hlAngleDiff($hotspot['pan'], $toPan) <= 0.0005 && abs($hotspot['tilt'] - $toTilt) <= 0.0005) { $same++; continue; }
        $warn = '';
        if ($match === 'id' && $entry['ref'] !== '' && $hotspot['url'] !== $entry['ref']) $warn = 'Tujuan hotspot ini sekarang ' . ($hotspot['url'] !== '' ? $hotspot['url'] : '(kosong)') . ', berbeda dari saat posisinya dicatat (' . $entry['ref'] . '). Mungkin ini hotspot lain dengan id yang sama.';
        $items[] = ['key' => $key, 'node' => $hotspot['node'], 'panorama' => $read['panoramas'][$hotspot['node']] ?? $hotspot['node'], 'id' => $hotspot['id'], 'title' => $hotspot['title'], 'url' => $hotspot['url'], 'skin' => $hotspot['skin'],
            'from' => ['pan' => $hotspot['pan'], 'tilt' => $hotspot['tilt']], 'to' => ['pan' => $toPan, 'tilt' => $toTilt], 'match' => $match, 'warn' => $warn];
    }
    usort($items, static fn(array $a, array $b): int => strnatcasecmp($a['node'] . '|' . $a['id'], $b['node'] . '|' . $b['id']));
    $warned = count(array_filter($items, static fn(array $item): bool => $item['warn'] !== ''));
    return ['summary' => ['hotspots' => count($read['hotspots']), 'remembered' => count($entries), 'same' => $same, 'differ' => count($items), 'restorable' => count($items) - $warned, 'warn' => $warned, 'orphans' => count($orphans)], 'items' => $items, 'orphans' => array_slice($orphans, 0, 12)];
}

/** Pindai satu tur: pano.xml + memorinya. Tidak menulis apa pun. Tambahan 'updated' = kapan memori terakhir diperbarui. */
function hlScanTour(string $tourDir): array
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    if (!@$dom->load($tourDir . '/pano.xml')) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
    $memory = panoMemoryLoad($tourDir) ?? panoMemoryEmpty();
    return hlScan($dom, $memory) + ['updated' => (string) ($memory['updated'] ?? '')];
}

/**
 * Muat kembali posisi hotspot terpilih ke pano.xml. $keys = kunci memori ('node|id') dari hasil pindai. Pindai diulang di server (posisi tidak dipercaya dari klien).
 * pano.xml dicadangkan dulu (data/backups, jenis "media"). Hotspot yang dipasangkan lewat tujuan juga dipindahkan catatannya ke id barunya.
 *
 * @return array{applied: int, keys: string[], backup: string, rebound: int}
 */
function hlApply(string $panoFile, array $keys): array
{
    $tourDir = dirname($panoFile);
    $keys = array_values(array_unique(array_map('strval', array_slice($keys, 0, 1000))));
    if ($keys === []) throw new RuntimeException('Pilih hotspot yang akan dimuat.');
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
    $memory = panoMemoryLoad($tourDir);
    if ($memory === null) throw new RuntimeException('Belum ada posisi hotspot tersimpan untuk lokasi ini.');
    $scan = hlScan($dom, $memory);
    $chosen = array_values(array_filter($scan['items'], static fn(array $item): bool => in_array($item['key'], $keys, true)));
    if ($chosen === []) throw new RuntimeException('Hotspot yang dipilih sudah sesuai dengan catatan, tidak ada yang perlu dimuat.');

    $xpath = new DOMXPath($dom);
    $rebound = 0;
    foreach ($chosen as $item) {
        $element = $xpath->query('//panorama[@id=' . panoMemoryLiteral($item['node']) . ']//hotspot[@id=' . panoMemoryLiteral($item['id']) . ']')?->item(0);
        if (!$element instanceof DOMElement) throw new RuntimeException('Hotspot ' . $item['node'] . '/' . $item['id'] . ' tidak ditemukan di pano.xml. Tidak ada yang diubah.');
        $element->setAttribute('pan', hlFmt((float) $item['to']['pan']));
        $element->setAttribute('tilt', hlFmt((float) $item['to']['tilt']));
    }
    $backupDirectory = cmsBackupEnsure($tourDir, 'media');
    if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0775, true) && !is_dir($backupDirectory)) throw new RuntimeException('Folder cadangan pano.xml gagal dibuat.');
    $backupName = 'pano-before-hotspot-load-' . date('Ymd-His') . '.xml';
    if (!copy($panoFile, $backupDirectory . '/' . $backupName)) throw new RuntimeException('Cadangan pano.xml gagal dibuat.');
    $xml = $dom->saveXML();
    if ($xml === false || file_put_contents($panoFile, $xml, LOCK_EX) === false) throw new RuntimeException('pano.xml gagal disimpan.');

    try {   // catatan yang dipasangkan lewat tujuan pindah ke id barunya, supaya pindaian berikutnya mengenalinya lewat id
        $moved = false;
        foreach ($chosen as $item) {
            $newKey = $item['node'] . '|' . $item['id'];
            if ($item['match'] !== 'tujuan' || $newKey === $item['key'] || !isset($memory['hotspots'][$item['key']])) continue;
            $memory['hotspots'][$newKey] = $memory['hotspots'][$item['key']];
            unset($memory['hotspots'][$item['key']]);
            $rebound++; $moved = true;
        }
        if ($moved) panoMemoryWrite($tourDir, $memory);
    } catch (Throwable) { /* hanya merapikan catatan; pano.xml sudah tersimpan */ }
    return ['applied' => count($chosen), 'keys' => array_map(static fn(array $item): string => $item['key'], $chosen), 'backup' => $backupName, 'rebound' => $rebound];
}
