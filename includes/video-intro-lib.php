<?php
declare(strict_types=1);

/**
 * Helper metadata & sinkronisasi folder sumber untuk Video Intro (mobile & desktop).
 * Menyimpan catatan per-tur di video/.video-meta.json agar CMS selalu menampilkan
 * tanggal update, ukuran file, nama file sumber, serta cek update terbaru dari folder sumber.
 */

const VIDEO_INTRO_TZ = 'Asia/Jakarta';
const VIDEO_META_FILENAME = '.video-meta.json';

function viFormatDate(int $timestamp): string
{
    if ($timestamp <= 0) return '';
    static $months = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $dt = (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone(VIDEO_INTRO_TZ));
    $m = $months[(int) $dt->format('n')] ?? $dt->format('M');
    return $dt->format('j') . ' ' . $m . ' ' . $dt->format('Y') . ', ' . $dt->format('H:i') . ' WIB';
}

function viFormatDateIso(int $timestamp): string
{
    if ($timestamp <= 0) return '';
    return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone(VIDEO_INTRO_TZ))->format('c');
}

function viFormatSize(int $bytes): string
{
    if ($bytes <= 0) return '0 B';
    if ($bytes >= 1048576) {
        $mb = $bytes / 1048576;
        return number_format($mb, $mb >= 100 ? 0 : 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    return $bytes . ' B';
}

function viMetaPath(string $tourDir): string
{
    return rtrim(str_replace('\\', '/', $tourDir), '/') . '/video/' . VIDEO_META_FILENAME;
}

function viReadMeta(string $tourDir): array
{
    $file = viMetaPath($tourDir);
    if (!is_file($file)) return [];
    $data = json_decode((string) @file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function viWriteMeta(string $tourDir, string $type, array $entry): array
{
    $videoDir = rtrim(str_replace('\\', '/', $tourDir), '/') . '/video';
    if (!is_dir($videoDir)) @mkdir($videoDir, 0775, true);
    $meta = viReadMeta($tourDir);
    $meta[$type] = $entry;
    @file_put_contents(
        $videoDir . '/' . VIDEO_META_FILENAME,
        json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
        LOCK_EX
    );
    return $entry;
}

function viProjectSourceDir(array $project, string $type): string
{
    $sources = is_array($project['video_sources'] ?? null) ? $project['video_sources'] : [];
    $dir = trim((string) ($sources[$type] ?? ''));
    return $dir !== '' ? rtrim(str_replace('\\', '/', $dir), '/') : '';
}

function viNormalizeName(string $value): string
{
    $s = strtolower($value);
    $s = (string) preg_replace('/\.(mp4|webm|m4v)$/i', '', $s);
    $s = (string) preg_replace('/[_\-\s]*(final\s*delivery|final|rev\d*|v\d+|desktop|mobile)$/i', '', $s);
    $s = (string) preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim($s);
}

/** Alias khusus penamaan file sumber -> id lokasi (agar 100% akurat meski judul file berbeda). */
function viLocationAliases(): array
{
    return [
        'wisata-agro-plaga' => ['agrowisata plaga', 'wisata agro plaga'],
        'air-terjun-goa-gong-sulangai' => ['air terjun goa gong', 'goa gong sulangai'],
        'air-terjun-nungnung' => ['air terjun nungnung'],
        'alas-pala-sangeh' => ['alasphala sangeh', 'alas pala sangeh'],
        'bumi-perkemahan-blahkiuh' => ['bumi perkemahan blakiuh', 'bumi perkemahan blahkiuh'],
        'desa-wisata-baha' => ['desa wisata baha'],
        'taman-rekreasi-hutan-bakau-tanjung-benoa' => ['hutan bakau tanjung benoa', 'taman rekreasi hutan bakau'],
        'itdc-nusa-dua' => ['itdc', 'itdc nusa dua'],
        'kawasan-jembatan-tukad-bangkung' => ['jembatan tukad bangkung', 'tukad bangkung'],
        'junglegold-chocolate-factory' => ['jungle gold factory', 'junglegold chocolate factory'],
        'kawasan-luar-pura-taman-ayun' => ['kawasan luar pura taman ayun', 'pura taman ayun'],
        'kawasan-luar-pura-uluwatu' => ['kawasan uluwatu', 'kawasan luar pura uluwatu'],
        'klinik-sadha-jiwa' => ['klinik sadha jiwa'],
        'monumen-tragedi-kemanusiaan' => ['monumen tragedi kemanusiaan'],
        'pancoran-solas-taman-mumbul' => ['pancoran solas sangeh', 'pancoran solas taman mumbul'],
        'pancoran-solas-taman-beji-paluh' => ['pancoran solas taman beji paluh', 'taman beji paluh'],
        'pantai-batu-pageh' => ['pantai batu pageh'],
        'pantai-berawa' => ['pantai berawa'],
        'pantai-canggu' => ['pantai canggu'],
        'pantai-cemagi' => ['pantai cemagi'],
        'pantai-geger-sawangan' => ['pantai geger sawangan'],
        'pantai-jimbaran' => ['pantai jimbaran'],
        'pantai-kedonganan' => ['pantai kedonganan'],
        'pantai-kelan' => ['pantai kelan'],
        'pantai-kuta' => ['pantai kuta'],
        'pantai-labuan-sait' => ['pantai labuan', 'pantai labuan sait'],
        'pantai-legian' => ['pantai legian'],
        'pantai-melasti' => ['pantai melasti'],
        'pantai-munggu' => ['pantai munggu'],
        'pantai-nusa-dua' => ['pantai nusa dua'],
        'pantai-nyang-nyang' => ['pantai nyang nyang'],
        'pantai-padang-padang' => ['pantai padang padang'],
        'pantai-pandawa' => ['pantai pandawa'],
        'pantai-petitenget' => ['pantai petitenget'],
        'pantai-seminyak' => ['pantai seminyak'],
        'pantai-seseh' => ['pantai seseh'],
        'pantai-suluban' => ['pantai suluban'],
        'pantai-samuh' => ['pantai sumuh', 'pantai samuh'],
        'pantai-tanjung-benoa' => ['pantai tanjung benoa'],
        'paralayang-gunung-payung' => ['paralayang gunung payung'],
        'perumda-pasar-dan-pasar-beringkit' => ['pasar beringkit', 'perumda pasar dan pasar beringkit'],
        'puja-mandala' => ['puja mandala'],
        'kawasan-pura-kereban-langit' => ['pura kereban langit', 'kawasan pura kereban langit'],
        'kawasan-luar-pura-puncak-tedung' => ['pura puncak tedung', 'kawasan luar pura puncak tedung'],
        'pusat-pemerintahan-kabupaten-badung' => ['puspem', 'pusat pemerintahan kabupaten badung'],
        'bali-swing' => ['real bali swing', 'bali swing'],
        'rest-area-belok-sidan' => ['rest area belok sidan'],
        'royal-sporthorse-bali' => ['royal sport horse', 'royal sporthorse bali'],
        'kecak-stage' => ['tari kecak uluwatu', 'kecak stage'],
        'water-blow-peninsula-nusa-dua' => ['water blow', 'water blow peninsula nusa dua'],
    ];
}

/** Cari file video (.mp4 / .webm) yang cocok untuk $locationId di folder sumber. */
function viMatchSourceFile(string $sourceDir, string $locationId): ?array
{
    if ($sourceDir === '' || !is_dir($sourceDir)) return null;
    $entries = @scandir($sourceDir);
    if (!is_array($entries)) return null;

    $aliases = viLocationAliases();
    $targets = array_values(array_unique(array_filter(array_map(
        'viNormalizeName',
        array_merge([$locationId], $aliases[$locationId] ?? [])
    ))));

    $best = null;
    $bestScore = 0;
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') continue;
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'webm'], true)) continue;
        $full = $sourceDir . '/' . $name;
        if (!is_file($full)) continue;
        $norm = viNormalizeName($name);
        if ($norm === '') continue;

        $score = 0;
        foreach ($targets as $t) {
            if ($norm === $t) { $score = max($score, 100); break; }
            if (str_replace(' ', '', $norm) === str_replace(' ', '', $t)) { $score = max($score, 95); continue; }
            if (str_contains($norm, $t) || str_contains($t, $norm)) {
                $ratio = min(strlen($norm), strlen($t)) / max(1, max(strlen($norm), strlen($t)));
                if ($ratio >= 0.6) $score = max($score, (int) round(70 + $ratio * 20));
            }
        }
        if ($score <= 0) continue;

        $mtime = (int) @filemtime($full);
        if ($score > $bestScore || ($score === $bestScore && $mtime > ($best['mtime'] ?? 0))) {
            $bestScore = $score;
            $size = (int) @filesize($full);
            $best = [
                'path' => $full,
                'name' => $name,
                'ext' => $ext,
                'size' => $size,
                'size_label' => viFormatSize($size),
                'mtime' => $mtime,
                'updated_at' => viFormatDateIso($mtime),
                'updated_label' => viFormatDate($mtime),
                'score' => $score,
            ];
        }
    }
    return $best;
}

/** Baca status video lokal + bandingkan dengan folder sumber (bila tersedia). */
function viCardStatus(string $tourDir, string $type, string $locationId, string $sourceDir = ''): array
{
    $videoDir = rtrim(str_replace('\\', '/', $tourDir), '/') . '/video';
    $metaAll = viReadMeta($tourDir);
    $meta = is_array($metaAll[$type] ?? null) ? $metaAll[$type] : [];

    // Prioritas WebM lalu MP4 (sama seperti tur & refreshVideoStatus)
    $localFile = '';
    $ext = '';
    foreach (['webm', 'mp4'] as $candidate) {
        $p = $videoDir . '/' . $type . '.' . $candidate;
        if (is_file($p)) { $localFile = $p; $ext = $candidate; break; }
    }

    $exists = $localFile !== '';
    $size = $exists ? (int) @filesize($localFile) : 0;
    $mtime = $exists ? (int) @filemtime($localFile) : 0;
    $metaTs = (int) ($meta['timestamp'] ?? 0);
    // Jika file diubah di luar CMS (mtime lebih baru > 2 dtk dari catatan meta), pakai mtime aktual
    $effectiveTs = $mtime > 0 ? ($metaTs > 0 && abs($mtime - $metaTs) <= 2 ? $metaTs : $mtime) : $metaTs;
    $metaMatchesFile = $exists && ($meta['file'] ?? '') === ($type . '.' . $ext) && (int) ($meta['size'] ?? -1) === $size;

    $sourceAvailable = $sourceDir !== '' && is_dir($sourceDir);
    $sourceMatch = $sourceAvailable ? viMatchSourceFile($sourceDir, $locationId) : null;
    $hasUpdate = false;
    $updateReason = '';
    if ($sourceMatch !== null) {
        if (!$exists) {
            $hasUpdate = true;
            $updateReason = 'Video tersedia di folder sumber';
        } elseif ($metaMatchesFile && isset($meta['source_mtime'], $meta['source_size'])) {
            $srcMtimeChanged = $sourceMatch['mtime'] > (int) $meta['source_mtime'] + 2;
            $srcSizeChanged = $sourceMatch['size'] !== (int) $meta['source_size'];
            if ($srcMtimeChanged || $srcSizeChanged) {
                $hasUpdate = true;
                $updateReason = 'Ada versi lebih baru di folder sumber';
            } else {
                $updateReason = 'Sudah versi terbaru';
            }
        } else {
            if ($sourceMatch['size'] !== $size || $sourceMatch['mtime'] > $mtime + 2) {
                $hasUpdate = true;
                $updateReason = 'Ada versi lebih baru di folder sumber';
            } else {
                $updateReason = 'Sudah versi terbaru';
            }
        }
    }

    return [
        'type' => $type,
        'exists' => $exists,
        'file' => $exists ? ('video/' . $type . '.' . $ext) : ('video/' . $type . '.webm / .mp4'),
        'ext' => $ext,
        'size' => $size,
        'size_label' => $exists ? viFormatSize($size) : '',
        'mtime' => $effectiveTs,
        'updated_at' => $effectiveTs > 0 ? viFormatDateIso($effectiveTs) : '',
        'updated_label' => $effectiveTs > 0 ? viFormatDate($effectiveTs) : '',
        'source_name' => $metaMatchesFile ? (string) ($meta['source_name'] ?? '') : '',
        'note' => $metaMatchesFile ? (string) ($meta['note'] ?? '') : '',
        'uploaded_by' => $metaMatchesFile ? (string) ($meta['uploaded_by'] ?? '') : '',
        'source' => [
            'dir_configured' => $sourceDir !== '',
            'dir_available' => $sourceAvailable,
            'found' => $sourceMatch !== null,
            'name' => $sourceMatch['name'] ?? '',
            'ext' => $sourceMatch['ext'] ?? '',
            'size' => $sourceMatch['size'] ?? 0,
            'size_label' => $sourceMatch['size_label'] ?? '',
            'mtime' => $sourceMatch['mtime'] ?? 0,
            'updated_label' => $sourceMatch['updated_label'] ?? '',
            'has_update' => $hasUpdate,
            'reason' => $updateReason,
        ],
    ];
}

/** Salin video dari folder sumber ke folder tur, set tanggal sekarang, dan tulis .video-meta.json. */
function viPullFromSource(string $tourDir, string $type, array $sourceMatch, string $uploadedBy = '', string $notePrefix = 'Diperbarui dari folder sumber'): array
{
    $videoDir = rtrim(str_replace('\\', '/', $tourDir), '/') . '/video';
    if (!is_dir($videoDir) && !mkdir($videoDir, 0775, true) && !is_dir($videoDir)) {
        throw new RuntimeException('Folder video gagal dibuat.');
    }
    $ext = $sourceMatch['ext'] === 'webm' ? 'webm' : 'mp4';
    $destination = $videoDir . '/' . $type . '.' . $ext;
    $tmp = $videoDir . '/.' . $type . '.tmp.' . bin2hex(random_bytes(4));

    if (!@copy($sourceMatch['path'], $tmp)) {
        @unlink($tmp);
        throw new RuntimeException('Gagal menyalin ' . $sourceMatch['name'] . ' dari folder sumber.');
    }
    if (!@rename($tmp, $destination)) {
        // Fallback di Windows jika rename menimpa file yang sedang dikunci singkat
        if (is_file($destination)) @unlink($destination);
        if (!@rename($tmp, $destination)) {
            @unlink($tmp);
            throw new RuntimeException('Gagal menyimpan ' . basename($destination) . '.');
        }
    }
    $otherFile = $videoDir . '/' . $type . '.' . ($ext === 'webm' ? 'mp4' : 'webm');
    if (is_file($otherFile)) @unlink($otherFile);

    $now = time();
    @touch($destination, $now);
    clearstatcache(true, $destination);
    $finalSize = (int) @filesize($destination);

    $entry = [
        'file' => $type . '.' . $ext,
        'ext' => $ext,
        'size' => $finalSize,
        'size_label' => viFormatSize($finalSize),
        'timestamp' => $now,
        'updated_at' => viFormatDateIso($now),
        'updated_label' => viFormatDate($now),
        'source_name' => (string) $sourceMatch['name'],
        'source_mtime' => (int) $sourceMatch['mtime'],
        'source_size' => (int) $sourceMatch['size'],
        'note' => $notePrefix . ' · ' . $sourceMatch['name'],
        'uploaded_by' => $uploadedBy,
    ];
    viWriteMeta($tourDir, $type, $entry);
    return $entry;
}
