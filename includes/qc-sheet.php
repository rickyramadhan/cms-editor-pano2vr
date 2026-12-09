<?php
declare(strict_types=1);

/**
 * Spreadsheet QC: tanggal export Pano2VR tiap lokasi (kolom "Generate Pano2VR" Smart Hub) dikirim ke Google Spreadsheet produksi (9 Des 2026).
 *
 * Jalur: CMS → Apps Script Web App (tools/qc-sheet-webapp.gs, dipasang di spreadsheet itu) → kolom UPDATE baris yang NAMA LOKASI = ID lokasi.
 * Pola sama dengan Review Hub (includes/review-lib.php › rvSheetCall). Konfigurasi + rahasia di data/smart-hub/<project>/qc-sheet.json
 * (folder data/ tidak ikut git). Yang terkirim dicatat per lokasi (`sent`), jadi hanya tanggal yang berubah yang dikirim:
 * otomatis saat tab Smart Hub dibuka/dimuat ulang (klien memanggil op qc_sheet_sync bila ada yang tertunda), tombol "Kirim semua",
 * atau baris perintah: php tools/qc-sheet-sync.php <project> [--all].
 */

require_once __DIR__ . '/smart-hub-guard.php';   // shgExportAt()

function qcSheetFile(array $project): string
{
    $id = preg_replace('~[^a-z0-9_-]~i', '', (string) ($project['id'] ?? '')) ?: 'project';
    return cmsDataDir() . '/smart-hub/' . $id . '/qc-sheet.json';
}

function qcSheetRead(array $project): array
{
    $file = qcSheetFile($project);
    $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    $data = is_array($data) ? $data : [];
    return [
        'url' => (string) ($data['url'] ?? ''), 'secret' => (string) ($data['secret'] ?? ''),
        'sheetUrl' => (string) ($data['sheetUrl'] ?? ''), 'gid' => (int) ($data['gid'] ?? 0), 'sheet' => (string) ($data['sheet'] ?? 'Lokasi Update QC'),
        'sent' => is_array($data['sent'] ?? null) ? $data['sent'] : [], 'last' => is_array($data['last'] ?? null) ? $data['last'] : null,
    ];
}

function qcSheetWrite(array $project, array $data): void
{
    $file = qcSheetFile($project);
    if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0775, true) && !is_dir(dirname($file))) throw new RuntimeException('Folder data Smart Hub gagal dibuat.');
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($file, $json, LOCK_EX) === false) throw new RuntimeException('Pengaturan spreadsheet QC gagal disimpan.');
}

/** Rahasia bersama CMS ↔ Apps Script; dibuat sekali bila belum ada. */
function qcSheetEnsureSecret(array $project): array
{
    $cfg = qcSheetRead($project);
    if ($cfg['secret'] === '') { $cfg['secret'] = bin2hex(random_bytes(18)); qcSheetWrite($project, $cfg); }
    return $cfg;
}

/** Simpan alamat Web App (…/exec) dan link tab spreadsheet (untuk gid + tombol Buka spreadsheet). */
function qcSheetSave(array $project, array $in): array
{
    $cfg = qcSheetEnsureSecret($project);
    $url = trim((string) ($in['url'] ?? ''));
    if ($url !== '' && !preg_match('~^https://script\.google\.com/macros/s/[A-Za-z0-9_-]{20,}/exec$~', $url)) throw new RuntimeException('URL aplikasi web harus berbentuk https://script.google.com/macros/s/…/exec (Terapkan › Kelola deployment di Apps Script).');
    $sheetUrl = trim((string) ($in['sheetUrl'] ?? $cfg['sheetUrl']));
    if ($sheetUrl !== '' && !preg_match('~^https://docs\.google\.com/spreadsheets/d/[A-Za-z0-9_-]+~', $sheetUrl)) throw new RuntimeException('Link spreadsheet harus berbentuk https://docs.google.com/spreadsheets/d/…');
    if ($url !== $cfg['url']) $cfg['sent'] = [];   // spreadsheet/deployment lain: kirim ulang semua
    $cfg['url'] = $url;
    $cfg['sheetUrl'] = $sheetUrl;
    $cfg['gid'] = preg_match('~[#?&]gid=(\d+)~', $sheetUrl, $m) ? (int) $m[1] : 0;
    qcSheetWrite($project, $cfg);
    return $cfg;
}

/** Kode Apps Script siap tempel: SECRET dan gid tab sudah diisi. */
function qcSheetScript(array $project): string
{
    $cfg = qcSheetEnsureSecret($project);
    $code = (string) file_get_contents(dirname(__DIR__) . '/tools/qc-sheet-webapp.gs');
    $code = str_replace("const SECRET = 'GANTI_DENGAN_RAHASIA_DARI_CMS';", "const SECRET = '" . $cfg['secret'] . "';", $code);
    if ($cfg['gid'] > 0) $code = preg_replace('~const SHEET_GID = 0;~', 'const SHEET_GID = ' . $cfg['gid'] . ';', $code, 1) ?? $code;
    return $code;
}

/** Tanggal export Pano2VR per lokasi: [id => ISO] (lokasi tanpa gginfo.json dilewati). */
function qcSheetDates(array $tours): array
{
    $out = [];
    foreach ($tours as $id => $tour) { $at = shgExportAt((string) $tour['dir']); if ($at !== '') $out[(string) $id] = $at; }
    return $out;
}

/** Ringkasan untuk tabel Smart Hub (tanpa rahasia). */
function qcSheetPublic(array $project, array $tours): array
{
    $cfg = qcSheetRead($project);
    $pending = 0;
    if ($cfg['url'] !== '') foreach (qcSheetDates($tours) as $id => $at) if (($cfg['sent'][$id] ?? '') !== $at) $pending++;
    return ['configured' => $cfg['url'] !== '', 'url' => $cfg['url'], 'sheetUrl' => $cfg['sheetUrl'], 'sheet' => $cfg['sheet'], 'pending' => $pending, 'last' => $cfg['last'], 'hasSecret' => $cfg['secret'] !== ''];
}

function qcSheetPost(string $url, array $payload): array
{
    $json = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $raw = false; $err = ''; $code = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,   // Apps Script selalu 302 ke script.googleusercontent.com
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40,
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $json, 'timeout' => 40, 'follow_location' => 1, 'max_redirects' => 5, 'ignore_errors' => true]]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) $err = 'koneksi gagal';
    }
    if ($raw === false) throw new RuntimeException('Spreadsheet tidak bisa dihubungi: ' . $err);
    $res = json_decode((string) $raw, true);
    if (!is_array($res)) {
        $hint = stripos((string) $raw, '<html') !== false ? ' Pastikan deployment Apps Script "Yang memiliki akses: Siapa saja" dan URL berakhiran /exec.' : '';
        throw new RuntimeException('Jawaban spreadsheet tidak dikenali' . ($code ? ' (HTTP ' . $code . ')' : '') . '.' . $hint);
    }
    if (empty($res['ok'])) throw new RuntimeException('Spreadsheet menolak: ' . (string) ($res['error'] ?? 'tanpa keterangan'));
    return $res;
}

/**
 * Kirim tanggal yang belum terkirim (atau semua bila $all) ke spreadsheet. Mengembalikan ringkasan; kegagalan dicatat di `last` lalu dilempar.
 * @return array{sent:int, updated:int, unchanged:int, missing:string[], sheet:string}
 */
function qcSheetSync(array $project, array $tours, bool $all = false): array
{
    $cfg = qcSheetRead($project);
    if ($cfg['url'] === '' || $cfg['secret'] === '') throw new RuntimeException('Spreadsheet QC belum disambungkan.');
    $dates = qcSheetDates($tours);
    $rows = [];
    foreach ($dates as $id => $at) if ($all || ($cfg['sent'][$id] ?? '') !== $at) $rows[] = ['id' => $id, 'export' => $at];
    if ($rows === []) return ['sent' => 0, 'updated' => 0, 'unchanged' => 0, 'missing' => [], 'sheet' => (string) ($cfg['last']['sheet'] ?? $cfg['sheet'])];
    try {
        $res = qcSheetPost($cfg['url'], ['secret' => $cfg['secret'], 'action' => 'pano2vr-dates', 'rows' => $rows]);
    } catch (Throwable $e) {
        $cfg['last'] = ['at' => gmdate('Y-m-d\TH:i:s\Z'), 'ok' => false, 'error' => $e->getMessage()];
        try { qcSheetWrite($project, $cfg); } catch (Throwable) {}
        throw $e;
    }
    $missing = array_values(array_map('strval', (array) ($res['missing'] ?? [])));
    $missingSet = array_flip(array_map('strtolower', $missing));
    foreach ($rows as $row) if (!isset($missingSet[strtolower($row['id'])])) $cfg['sent'][$row['id']] = $row['export'];   // lokasi yang belum ada di tab dicoba lagi lain kali
    $out = ['sent' => count($rows), 'updated' => (int) ($res['updated'] ?? 0), 'unchanged' => (int) ($res['unchanged'] ?? 0), 'missing' => $missing, 'sheet' => (string) ($res['sheet'] ?? $cfg['sheet'])];
    $cfg['sheet'] = $out['sheet'];
    $cfg['last'] = ['at' => gmdate('Y-m-d\TH:i:s\Z'), 'ok' => true] + $out;
    qcSheetWrite($project, $cfg);
    return $out;
}

function qcSheetMessage(array $r): string
{
    if ($r['sent'] === 0) return 'Semua tanggal export sudah ada di spreadsheet.';
    return $r['updated'] . ' tanggal diperbarui di tab "' . $r['sheet'] . '"' . ($r['unchanged'] ? ', ' . $r['unchanged'] . ' sudah sama' : '')
        . ($r['missing'] ? '. Tidak ada di kolom NAMA LOKASI: ' . implode(', ', $r['missing']) . ' (tambahkan barisnya bila perlu)' : '') . '.';
}
