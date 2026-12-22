<?php
declare(strict_types=1);

/*
 * includes/content-workbook.php
 * Penulis workbook XLSX murni PHP untuk persetujuan konten.
 * Membaca manifest + keputusan, tidak menulis sumber tur.
 */

function cwCol(int $n): string
{
    $s = '';
    while ($n > 0) {
        $m = ($n - 1) % 26;
        $s = chr(65 + $m) . $s;
        $n = intdiv($n - 1, 26);
    }
    return $s;
}

function cwClean(string $s): string
{
    // Buang karakter kontrol yang tidak sah di XML 1.0 (kecuali tab, LF, CR).
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s);
    return $s === null ? '' : $s;
}

function cwCell(XMLWriter $x, int $row, int $col, $value, int $style, string $type = 's'): void
{
    $x->startElement('c');
    $x->writeAttribute('r', cwCol($col) . $row);
    if ($style > 0) $x->writeAttribute('s', (string) $style);
    if ($type === 'n') {
        $x->text((string) $value);
    } elseif ($type === 'f') {
        $x->startElement('f');
        $x->text(ltrim((string) $value, '='));
        $x->endElement();
    } else {
        $value = cwClean((string) $value);
        if ($value !== '') {
            $x->writeAttribute('t', 'inlineStr');
            $x->startElement('is');
            $x->startElement('t');
            $x->writeAttribute('xml:space', 'preserve');
            $x->text($value);
            $x->endElement();
            $x->endElement();
        }
    }
    $x->endElement();
}

function cwRow(XMLWriter $x, int $row, array $cells, ?float $height = null): void
{
    $x->startElement('row');
    $x->writeAttribute('r', (string) $row);
    if ($height !== null) {
        $x->writeAttribute('ht', (string) $height);
        $x->writeAttribute('customHeight', '1');
    }
    foreach ($cells as $c) {
        cwCell($x, $row, (int) $c[0], $c[1], (int) $c[2], isset($c[3]) ? (string) $c[3] : 's');
    }
    $x->endElement();
}

function cwSheetStart(string $tmp, array $widths, ?string $freezeTopLeft = null, ?string $dimension = null): XMLWriter
{
    $x = new XMLWriter();
    $x->openUri($tmp);
    $x->startDocument('1.0', 'UTF-8', 'yes');
    $x->startElement('worksheet');
    $x->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    if ($dimension !== null && $dimension !== '') {
        $x->startElement('dimension');
        $x->writeAttribute('ref', $dimension);
        $x->endElement();
    }
    $x->startElement('sheetViews');
    $x->startElement('sheetView');
    $x->writeAttribute('workbookViewId', '0');
    if ($freezeTopLeft !== null) {
        $x->startElement('pane');
        $x->writeAttribute('ySplit', '1');
        $x->writeAttribute('topLeftCell', $freezeTopLeft);
        $x->writeAttribute('activePane', 'bottomLeft');
        $x->writeAttribute('state', 'frozen');
        $x->endElement();
        $x->startElement('selection');
        $x->writeAttribute('pane', 'bottomLeft');
        $x->writeAttribute('activeCell', $freezeTopLeft);
        $x->writeAttribute('sqref', $freezeTopLeft);
        $x->endElement();
    }
    $x->endElement();
    $x->endElement();
    $x->startElement('sheetFormatPr');
    $x->writeAttribute('defaultRowHeight', '18');
    $x->endElement();
    if ($widths !== []) {
        $x->startElement('cols');
        foreach ($widths as $i => $w) {
            if ($w <= 0) continue;
            $x->startElement('col');
            $x->writeAttribute('min', (string) ($i + 1));
            $x->writeAttribute('max', (string) ($i + 1));
            $x->writeAttribute('width', (string) $w);
            $x->writeAttribute('customWidth', '1');
            $x->endElement();
        }
        $x->endElement();
    }
    $x->startElement('sheetData');
    return $x;
}

function cwSheetEnd(XMLWriter $x, array $merges = [], ?string $autoFilter = null, array $cond = [], array $validations = []): void
{
    $x->endElement(); // sheetData
    if ($merges !== []) {
        $x->startElement('mergeCells');
        $x->writeAttribute('count', (string) count($merges));
        foreach ($merges as $ref) {
            $x->startElement('mergeCell');
            $x->writeAttribute('ref', $ref);
            $x->endElement();
        }
        $x->endElement();
    }
    if ($autoFilter !== null && $autoFilter !== '') {
        $x->startElement('autoFilter');
        $x->writeAttribute('ref', $autoFilter);
        $x->endElement();
    }
    if ($cond !== []) {
        // Satu blok conditionalFormatting per sqref.
        $byRange = [];
        foreach ($cond as $rule) $byRange[$rule['sqref']][] = $rule;
        foreach ($byRange as $sqref => $rules) {
            $x->startElement('conditionalFormatting');
            $x->writeAttribute('sqref', (string) $sqref);
            foreach ($rules as $r) {
                $x->startElement('cfRule');
                $x->writeAttribute('type', 'cellIs');
                $x->writeAttribute('dxfId', (string) $r['dxfId']);
                $x->writeAttribute('priority', (string) $r['priority']);
                $x->writeAttribute('operator', 'equal');
                $x->startElement('formula');
                $x->text('"' . $r['value'] . '"');
                $x->endElement();
                $x->endElement();
            }
            $x->endElement();
        }
    }
    if ($validations !== []) {
        $x->startElement('dataValidations');
        $x->writeAttribute('count', (string) count($validations));
        foreach ($validations as $v) {
            $x->startElement('dataValidation');
            $x->writeAttribute('type', 'list');
            $x->writeAttribute('allowBlank', '1');
            $x->writeAttribute('showInputMessage', '1');
            $x->writeAttribute('showErrorMessage', '1');
            $x->writeAttribute('errorStyle', 'stop');
            $x->writeAttribute('errorTitle', 'Status tidak valid');
            $x->writeAttribute('error', 'Pilih: setuju, ganti, hapus, tidak_berlaku');
            $x->writeAttribute('promptTitle', 'Status keputusan');
            $x->writeAttribute('prompt', 'Pilih status dari daftar atau kosongkan bila belum diputuskan.');
            $x->writeAttribute('sqref', $v['sqref']);
            $x->startElement('formula1');
            $x->text($v['list']);
            $x->endElement();
            $x->endElement();
        }
        $x->endElement();
    }
    $x->startElement('pageMargins');
    foreach (['left' => '0.4', 'right' => '0.4', 'top' => '0.5', 'bottom' => '0.5', 'header' => '0.3', 'footer' => '0.3'] as $k => $v) {
        $x->writeAttribute($k, $v);
    }
    $x->endElement();
    $x->endElement(); // worksheet
    $x->endDocument();
    $x->flush();
}

function cwStylesXml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="0.0%"/></numFmts>'
        . '<fonts count="6">'
        . '<font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="18"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="12"/><color rgb="FF0F766E"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="8">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFBEB"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0B1220"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFB45309"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="19">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' // 0 default
        . '<xf numFmtId="0" fontId="1" fillId="6" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 1 hero
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 2 section
        . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 3 header
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 4 left
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>' // 5 wrap
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>' // 6 readonly wrap
        . '<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>' // 7 editable wrap
        . '<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 8 editable center
        . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 9 number
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 10 percent
        . '<xf numFmtId="0" fontId="5" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 11 total label
        . '<xf numFmtId="3" fontId="5" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 12 total number
        . '<xf numFmtId="164" fontId="5" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 13 total percent
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>' // 14 note
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 15 center
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 16 readonly
        . '<xf numFmtId="0" fontId="3" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 17 editable header
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>' // 18 left wrap
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '<dxfs count="4">'
        . '<dxf><font><b/><color rgb="FF047857"/></font><fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/><bgColor rgb="FFD1FAE5"/></patternFill></fill></dxf>'
        . '<dxf><font><b/><color rgb="FFB45309"/></font><fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/><bgColor rgb="FFFEF3C7"/></patternFill></fill></dxf>'
        . '<dxf><font><b/><color rgb="FFB91C1C"/></font><fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/><bgColor rgb="FFFEE2E2"/></patternFill></fill></dxf>'
        . '<dxf><font><b/><color rgb="FF475569"/></font><fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor rgb="FFF1F5F9"/></patternFill></fill></dxf>'
        . '</dxfs>'
        . '</styleSheet>';
}

/**
 * Tulis workbook persetujuan konten.
 *
 * @param array $project project aktif (id, name, path, smartkit)
 * @param array $manifest hasil cmManifest()
 * @param array $decisions hasil rvLoad()
 * @param array $meta ['generated' => ISO date]
 * @return array statistik ringkas
 */
function contentWorkbookWrite(string $path, array $project, array $manifest, array $decisions, array $meta = []): array
{
    if (!class_exists('ZipArchive') || !class_exists('XMLWriter')) {
        throw new RuntimeException('Ekstensi PHP zip dan xmlwriter diperlukan untuk membuat Excel.');
    }
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder output tidak dapat dibuat: ' . $dir);
    }
    $tmpDir = sys_get_temp_dir();
    $sheetFiles = [];
    foreach ([1, 2, 3, 4] as $n) {
        $tmp = tempnam($tmpDir, 'cw_' . $n . '_');
        if ($tmp === false) throw new RuntimeException('Gagal membuat berkas sementara.');
        $sheetFiles[$n] = $tmp;
    }

    $items = (array) ($manifest['items'] ?? []);
    $locs = (array) ($manifest['locations'] ?? []);
    $version = (string) ($manifest['version'] ?? '');
    $projectName = trim((string) ($project['name'] ?? $project['id'] ?? 'Badung'));
    $projectId = (string) ($project['id'] ?? 'project');
    $generated = (string) ($meta['generated'] ?? date('c'));
    $dateLabel = date('d-m-Y H:i', strtotime($generated) ?: time());
    $statusMap = ['ok' => 'setuju', 'fix' => 'ganti', 'hapus' => 'hapus', 'na' => 'tidak_berlaku'];

    $decidedCount = 0;
    foreach ($decisions as $locDec) {
        if (!is_array($locDec)) continue;
        foreach ($locDec as $id => $entry) {
            if (isset($statusMap[(string) ($entry['status'] ?? '')])) $decidedCount++;
        }
    }

    // ---------- Sheet 1: PETUNJUK ----------
    $x = cwSheetStart($sheetFiles[1], [24, 62, 52, 18], null, 'A1:D40');
    $row = 1;
    cwRow($x, $row++, [[1, 'PERSETUJUAN KONTEN TUR - ' . mb_strtoupper($projectName), 1]], 34);
    cwRow($x, $row++, [[1, 'Lembar kerja persetujuan klien. Perubahan keputusan tidak menulis langsung ke sumber tur; admin menerapkan setelah impor.', 14]], 22);
    cwRow($x, $row++, [[1, '', 0]]);
    cwRow($x, $row++, [[1, 'INFORMASI BERKAS', 2]]);
    cwRow($x, $row++, [[1, 'Proyek', 16], [2, $projectName . ' (' . $projectId . ')', 4]]);
    cwRow($x, $row++, [[1, 'Versi manifest', 16], [2, $version, 4]]);
    cwRow($x, $row++, [[1, 'Tanggal ekspor', 16], [2, $dateLabel, 4]]);
    cwRow($x, $row++, [[1, 'Jumlah destinasi', 16], [2, (string) count($locs), 4]]);
    cwRow($x, $row++, [[1, 'Jumlah item', 16], [2, (string) count($items), 4]]);
    cwRow($x, $row++, [[1, 'Keputusan tersimpan', 16], [2, $decidedCount . ' item (dari Portal)', 4]]);
    cwRow($x, $row++, [[1, '', 0]]);
    cwRow($x, $row++, [[1, 'SHEET DALAM BERKAS INI', 2]]);
    cwRow($x, $row++, [[1, 'PETUNJUK', 16], [2, 'Cara mengisi, arti status, dan aturan pengisian.', 4]]);
    cwRow($x, $row++, [[1, 'KONTEN', 16], [2, 'Data utama: satu baris = satu item teks. Filter otomatis di baris 1.', 4]]);
    cwRow($x, $row++, [[1, 'RINGKASAN', 16], [2, 'Rekap per destinasi; angka mengikuti isi KONTEN lewat rumus.', 4]]);
    cwRow($x, $row++, [[1, 'KATEGORI', 16], [2, 'Rekap per kategori konten; angka mengikuti isi KONTEN lewat rumus.', 4]]);
    cwRow($x, $row++, [[1, '', 0]]);
    cwRow($x, $row++, [[1, 'CARA MENGISI', 2]]);
    $steps = [
        'Buka sheet KONTEN. Satu baris mewakili satu teks yang dapat disetujui, diganti, dihapus, atau ditandai tidak berlaku.',
        'Jangan mengubah kolom A-H (item_id sampai teks_saat_ini) dan kolom L-Q (sumber_hash sampai konteks). Kolom yang boleh diisi klien hanya I (status), J (teks_usulan), dan K (catatan).',
        'Pilih status di kolom I dari daftar dropdown. Biarkan kosong bila item belum diputuskan.',
        'Status "ganti" wajib disertai teks pengganti di kolom J. Tanpa teks_usulan, baris dianggap tidak valid saat impor.',
        'Catatan di kolom K opsional, maksimal 1.000 karakter.',
        'Simpan berkas setelah selesai. Jangan mengubah nama sheet atau baris header.',
        'Admin mengimpor berdasarkan item_id dan sumber_hash; nomor baris tidak dipakai. Item yang teksnya berubah sejak ekspor akan masuk daftar konflik.',
    ];
    $i = 1;
    foreach ($steps as $s) cwRow($x, $row++, [[1, (string) $i++, 15], [2, $s, 18]]);
    cwRow($x, $row++, [[1, '', 0]]);
    cwRow($x, $row++, [[1, 'ARTI STATUS', 2]]);
    cwRow($x, $row++, [[1, 'status', 3], [2, 'arti', 3], [3, 'tindakan klien', 3]], 24);
    $legend = [
        ['setuju', 'Disetujui - teks ini sudah benar.', 'Pilih bila teks saat ini dapat diterima.'],
        ['ganti', 'Minta ganti - perlu teks pengganti.', 'Wajib tulis teks_usulan di kolom J.'],
        ['hapus', 'Usul hapus - teks disarankan dihilangkan.', 'Admin memutuskan apakah dikosongkan atau tetap.'],
        ['tidak_berlaku', 'Tidak berlaku - item tidak relevan.', 'Pilih bila item tidak perlu ditampilkan.'],
        ['(kosong)', 'Belum diputuskan.', 'Belum ada keputusan dari klien.'],
    ];
    foreach ($legend as $lg) cwRow($x, $row++, [[1, $lg[0], 16], [2, $lg[1], 18], [3, $lg[2], 18]]);
    cwRow($x, $row++, [[1, '', 0]]);
    cwRow($x, $row++, [[1, 'CATATAN PENTING', 2]]);
    $notes = [
        'Terjemahan pano digabung ke kartu nama panorama/hotspot di web; di Excel setiap bahasa tetap satu baris item agar dapat diputuskan sendiri.',
        'Sumber teks AI Jegeg Ayu dan Cerita Jegeg berasal dari paket Smart Kit lokasi.',
        'Item yang sudah diputuskan di Portal ikut terisi di kolom I-K saat ekspor.',
        'Rumus COUNTIFS di sheet RINGKASAN dan KATEGORI akan menghitung ulang saat kolom I diubah di Excel.',
        'Berkas ini dibuat oleh Portal Persetujuan Konten; tidak mengubah sumber tur secara otomatis.',
    ];
    foreach ($notes as $n) cwRow($x, $row++, [[1, '-', 15], [2, $n, 18]]);
    cwSheetEnd($x, ['A1:D1', 'A2:D2']);

    // ---------- Sheet 2: KONTEN ----------
    $headers = [
        'item_id', 'lokasi', 'lokasi_nama', 'kategori', 'panorama', 'field', 'bahasa',
        'teks_saat_ini', 'status', 'teks_usulan', 'catatan', 'sumber_hash', 'versi',
        'diperbarui', 'sumber', 'record', 'konteks',
    ];
    $widths = [18, 24, 26, 18, 12, 18, 8, 62, 15, 48, 30, 14, 14, 18, 14, 18, 32];
    $x = cwSheetStart($sheetFiles[2], $widths, 'A2', 'A1:Q' . max(1, count($items) + 1));
    $x->startElement('row');
    $x->writeAttribute('r', '1');
    $x->writeAttribute('ht', '30');
    $x->writeAttribute('customHeight', '1');
    foreach ($headers as $i => $h) cwCell($x, 1, $i + 1, $h, ($i >= 8 && $i <= 10) ? 17 : 3);
    $x->endElement();
    $row = 1;
    $lastRow = 1;
    foreach ($items as $it) {
        $row++;
        $lastRow = $row;
        $slug = (string) ($it['slug'] ?? '');
        $entry = $decisions[$slug][$it['id']] ?? null;
        $entryStatus = is_array($entry) ? (string) ($entry['status'] ?? '') : '';
        $status = $statusMap[$entryStatus] ?? '';
        $prop = is_array($entry) ? (string) ($entry['text'] ?? '') : '';
        $note = is_array($entry) ? (string) ($entry['note'] ?? '') : '';
        $cells = [
            [1, (string) ($it['id'] ?? ''), 16],
            [2, $slug, 16],
            [3, (string) ($locs[$slug]['name'] ?? $slug), 16],
            [4, (string) ($it['category'] ?? ''), 16],
            [5, (string) ($it['pano'] ?? ''), 15],
            [6, (string) ($it['field'] ?? ''), 16],
            [7, (string) ($it['lang'] ?? ''), 15],
            [8, (string) ($it['text'] ?? ''), 6],
            [9, $status, 8],
            [10, $prop, 7],
            [11, $note, 7],
            [12, (string) ($it['hash'] ?? ''), 15],
            [13, $version, 15],
            [14, '', 15],
            [15, (string) ($it['source'] ?? ''), 16],
            [16, (string) ($it['record'] ?? ''), 16],
            [17, (string) ($it['label'] ?? ''), 6],
        ];
        $x->startElement('row');
        $x->writeAttribute('r', (string) $row);
        foreach ($cells as $c) cwCell($x, $row, (int) $c[0], $c[1], (int) $c[2], isset($c[3]) ? (string) $c[3] : 's');
        $x->endElement();
    }
    $cond = [];
    if ($lastRow >= 2) {
        $sq = 'I2:I' . $lastRow;
        $cond = [
            ['sqref' => $sq, 'dxfId' => 0, 'priority' => 1, 'value' => 'setuju'],
            ['sqref' => $sq, 'dxfId' => 1, 'priority' => 2, 'value' => 'ganti'],
            ['sqref' => $sq, 'dxfId' => 2, 'priority' => 3, 'value' => 'hapus'],
            ['sqref' => $sq, 'dxfId' => 3, 'priority' => 4, 'value' => 'tidak_berlaku'],
        ];
    }
    $validations = $lastRow >= 2 ? [[
        'sqref' => 'I2:I' . $lastRow,
        'list' => '"setuju,ganti,hapus,tidak_berlaku"',
    ]] : [];
    cwSheetEnd($x, [], 'A1:Q' . $lastRow, $cond, $validations);

    $kr = '$2:$B$' . max(2, $lastRow);
    $ir = '$2:$I$' . max(2, $lastRow);

    // ---------- Sheet 3: RINGKASAN ----------
    $x = cwSheetStart($sheetFiles[3], [26, 30, 14, 14, 15, 14, 15, 17, 12], null, 'A1:I' . (6 + count($locs)));
    $row = 1;
    cwRow($x, $row++, [[1, 'RINGKASAN PER DESTINASI', 1]], 28);
    cwRow($x, $row++, [[1, 'Angka mengikuti kolom status (I) di sheet KONTEN secara otomatis.', 14]], 20);
    cwRow($x, $row++, [[1, '', 0]]);
    cwRow($x, $row++, [
        [1, 'lokasi', 3], [2, 'nama_destinasi', 3], [3, 'total_item', 3], [4, 'disetujui', 3],
        [5, 'minta_ganti', 3], [6, 'usul_hapus', 3], [7, 'tidak_berlaku', 3], [8, 'belum_diputuskan', 3], [9, 'progres_%', 3],
    ], 30);
    $firstData = $row;
    foreach ($locs as $slug => $loc) {
        $r = $row++;
        cwRow($x, $r, [
            [1, (string) $slug, 16],
            [2, (string) ($loc['name'] ?? $slug), 4],
            [3, (int) ($loc['total'] ?? 0), 9, 'n'],
            [4, '=COUNTIFS(KONTEN!$B' . $kr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"setuju")', 9, 'f'],
            [5, '=COUNTIFS(KONTEN!$B' . $kr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"ganti")', 9, 'f'],
            [6, '=COUNTIFS(KONTEN!$B' . $kr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"hapus")', 9, 'f'],
            [7, '=COUNTIFS(KONTEN!$B' . $kr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"tidak_berlaku")', 9, 'f'],
            [8, '=MAX(0,C' . $r . '-SUM(D' . $r . ':G' . $r . '))', 9, 'f'],
            [9, '=IF(C' . $r . '=0,0,SUM(D' . $r . ':G' . $r . ')/C' . $r . ')', 10, 'f'],
        ]);
    }
    $lastData = $row - 1;
    if ($lastData >= $firstData) {
        $totalRow = $row++;
        cwRow($x, $totalRow, [
            [1, 'TOTAL', 11],
            [2, '', 11],
            [3, '=SUM(C' . $firstData . ':C' . $lastData . ')', 12, 'f'],
            [4, '=SUM(D' . $firstData . ':D' . $lastData . ')', 12, 'f'],
            [5, '=SUM(E' . $firstData . ':E' . $lastData . ')', 12, 'f'],
            [6, '=SUM(F' . $firstData . ':F' . $lastData . ')', 12, 'f'],
            [7, '=SUM(G' . $firstData . ':G' . $lastData . ')', 12, 'f'],
            [8, '=SUM(H' . $firstData . ':H' . $lastData . ')', 12, 'f'],
            [9, '=IF(C' . $totalRow . '=0,0,SUM(D' . $totalRow . ':G' . $totalRow . ')/C' . $totalRow . ')', 13, 'f'],
        ]);
    }
    cwSheetEnd($x, ['A1:I1', 'A2:I2']);

    // ---------- Sheet 4: KATEGORI ----------
    $cats = [];
    foreach ($items as $it) {
        $c = (string) ($it['category'] ?? '');
        if ($c !== '' && !in_array($c, $cats, true)) $cats[] = $c;
    }
    $x = cwSheetStart($sheetFiles[4], [28, 14, 14, 15, 14, 15, 17, 12], null, 'A1:H' . (5 + count($cats)));
    $row = 1;
    cwRow($x, $row++, [[1, 'RINGKASAN PER KATEGORI', 1]], 28);
    cwRow($x, $row++, [[1, 'Angka mengikuti kolom kategori (D) dan status (I) di sheet KONTEN.', 14]], 20);
    cwRow($x, $row++, [[1, '', 0]]);
    cwRow($x, $row++, [
        [1, 'kategori', 3], [2, 'total_item', 3], [3, 'disetujui', 3], [4, 'minta_ganti', 3],
        [5, 'usul_hapus', 3], [6, 'tidak_berlaku', 3], [7, 'belum_diputuskan', 3], [8, 'progres_%', 3],
    ], 30);
    $firstData = $row;
    $dr = '$2:$D$' . max(2, $lastRow);
    foreach ($cats as $cat) {
        $r = $row++;
        cwRow($x, $r, [
            [1, $cat, 4],
            [2, '=COUNTIF(KONTEN!$D' . $dr . ',$A' . $r . ')', 9, 'f'],
            [3, '=COUNTIFS(KONTEN!$D' . $dr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"setuju")', 9, 'f'],
            [4, '=COUNTIFS(KONTEN!$D' . $dr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"ganti")', 9, 'f'],
            [5, '=COUNTIFS(KONTEN!$D' . $dr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"hapus")', 9, 'f'],
            [6, '=COUNTIFS(KONTEN!$D' . $dr . ',$A' . $r . ',KONTEN!$I' . $ir . ',"tidak_berlaku")', 9, 'f'],
            [7, '=MAX(0,B' . $r . '-SUM(C' . $r . ':F' . $r . '))', 9, 'f'],
            [8, '=IF(B' . $r . '=0,0,SUM(C' . $r . ':F' . $r . ')/B' . $r . ')', 10, 'f'],
        ]);
    }
    $lastData = $row - 1;
    if ($lastData >= $firstData) {
        $totalRow = $row++;
        cwRow($x, $totalRow, [
            [1, 'TOTAL', 11],
            [2, '=SUM(B' . $firstData . ':B' . $lastData . ')', 12, 'f'],
            [3, '=SUM(C' . $firstData . ':C' . $lastData . ')', 12, 'f'],
            [4, '=SUM(D' . $firstData . ':D' . $lastData . ')', 12, 'f'],
            [5, '=SUM(E' . $firstData . ':E' . $lastData . ')', 12, 'f'],
            [6, '=SUM(F' . $firstData . ':F' . $lastData . ')', 12, 'f'],
            [7, '=SUM(G' . $firstData . ':G' . $lastData . ')', 12, 'f'],
            [8, '=IF(B' . $totalRow . '=0,0,SUM(C' . $totalRow . ':F' . $totalRow . ')/B' . $totalRow . ')', 13, 'f'],
        ]);
    }
    cwSheetEnd($x, ['A1:H1', 'A2:H2']);

    // ---------- Paket XLSX ----------
    $sheetNames = [1 => 'PETUNJUK', 2 => 'KONTEN', 3 => 'RINGKASAN', 4 => 'KATEGORI'];
    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
    foreach ($sheetNames as $n => $_) {
        $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $contentTypes .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<workbookPr/>'
        . '<bookViews><workbookView activeTab="0"/></bookViews><sheets>';
    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    foreach ($sheetNames as $n => $name) {
        $workbook .= '<sheet name="' . htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $wbRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }
    $workbook .= '</sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>';
    $wbRels .= '<Relationship Id="rId5" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';

    $iso = date('Y-m-d\TH:i:s\Z', strtotime($generated) ?: time());
    $xmlTitle = htmlspecialchars('Persetujuan Konten Tur - ' . $projectName, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $core = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . $xmlTitle . '</dc:title><dc:creator>Portal Badung</dc:creator><cp:lastModifiedBy>Portal Badung</cp:lastModifiedBy>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $iso . '</dcterms:created>'
        . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $iso . '</dcterms:modified></cp:coreProperties>';
    $app = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
        . '<Application>Badung Portal</Application></Properties>';

    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        foreach ($sheetFiles as $f) @unlink($f);
        throw new RuntimeException('Tidak dapat membuat berkas XLSX: ' . $path);
    }
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    $zip->addFromString('xl/styles.xml', cwStylesXml());
    $zip->addFromString('docProps/core.xml', $core);
    $zip->addFromString('docProps/app.xml', $app);
    foreach ($sheetFiles as $n => $f) $zip->addFile($f, 'xl/worksheets/sheet' . $n . '.xml');
    $ok = $zip->close();
    foreach ($sheetFiles as $f) @unlink($f);
    if (!$ok) throw new RuntimeException('Gagal menyimpan workbook XLSX.');

    return [
        'path' => $path,
        'total_items' => count($items),
        'total_locations' => count($locs),
        'decisions' => $decidedCount,
        'version' => $version,
        'bytes' => is_file($path) ? filesize($path) : 0,
    ];
}
