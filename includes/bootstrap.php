<?php
declare(strict_types=1);

/**
 * Shared CMS runtime bootstrap.
 *
 * Keep this file dependency-free so page controllers and legacy endpoint
 * wrappers can load it before their feature-specific services.
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    // Cookie sesi CMS: tidak terbaca JavaScript, tidak dikirim lintas situs, hanya HTTPS bila diakses lewat HTTPS.
    $cmsHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('GVCMSSESS');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $cmsHttps, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    session_start();
}
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/js-object.php';

function cmsEnsureCsrfToken(): string
{
    if (empty($_SESSION['cms_csrf'])) {
        $_SESSION['cms_csrf'] = bin2hex(random_bytes(24));
    }

    return (string) $_SESSION['cms_csrf'];
}

function cmsAssertCsrf(string $token, string $message = 'Sesi formulir tidak valid. Muat ulang halaman.'): void
{
    $expected = (string) ($_SESSION['cms_csrf'] ?? '');
    if ($expected === '' || !hash_equals($expected, $token)) {
        throw new RuntimeException($message);
    }
}

function cmsJsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function cmsJsonPayload(): array
{
    $payload = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload)) {
        throw new RuntimeException('Payload JSON tidak valid.');
    }

    return $payload;
}

function cmsCleanKey(string $value): string
{
    return strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', trim($value)));
}

function cmsEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function cmsJsObjectSpan(string $content, string $variable): ?array
{
    if (!preg_match('/window\.' . preg_quote($variable, '/') . '\s*=\s*/', $content, $m, PREG_OFFSET_CAPTURE)) {
        return null;
    }
    $stmtStart = (int) $m[0][1];
    $valStart = $stmtStart + strlen($m[0][0]);
    $open = $content[$valStart] ?? '';
    if ($open !== '{' && $open !== '[') return null;
    $close = $open === '{' ? '}' : ']';
    $len = strlen($content);
    $depth = 0; $inStr = false; $esc = false;
    for ($i = $valStart; $i < $len; $i++) {
        $ch = $content[$i];
        if ($inStr) {
            if ($esc) $esc = false;
            elseif ($ch === '\\') $esc = true;
            elseif ($ch === '"') $inStr = false;
            continue;
        }
        if ($ch === '"') { $inStr = true; continue; }
        if ($ch === $open) $depth++;
        elseif ($ch === $close && --$depth === 0) {
            $end = $i + 1;
            $stmtEnd = $end;
            while ($stmtEnd < $len && ctype_space($content[$stmtEnd])) $stmtEnd++;
            if (($content[$stmtEnd] ?? '') === ';') $stmtEnd++;
            return [$stmtStart, $stmtEnd, $valStart, $end];
        }
    }
    return null;
}

function cmsReadJsObject(string $file, string $variable): array
{
    $content = @file_get_contents($file);
    if ($content === false) {
        throw new RuntimeException('Asset project belum lengkap: ' . basename($file) . ' tidak ditemukan. Kembali ke pemilih project lalu buka project ini lagi untuk memasang asset bawaan.');
    }

    $loc = cmsLocateJsObject($content, $variable);
    if ($loc === null) {
        throw new RuntimeException('Format ' . basename($file) . ' tidak dikenali.');
    }

    $data = json_decode($loc['json'], true, 512, JSON_THROW_ON_ERROR);
    return is_array($data) ? $data : [];
}

function cmsReplaceJsObject(string $file, string $variable, array $data): void
{
    $content = file_get_contents($file);
    if ($content === false) {
        throw new RuntimeException('Tidak dapat membaca ' . basename($file));
    }

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $updated = cmsReplaceJsAssignment($content, $variable, $json);

    if ($updated === null) {
        throw new RuntimeException('Gagal memperbarui ' . basename($file));
    }
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $replacement = 'window.' . $variable . ' = ' . $json . ';';
    $updated = substr($content, 0, $span[0]) . $replacement . substr($content, $span[1]);
    if (file_put_contents($file, $updated, LOCK_EX) === false) {
        throw new RuntimeException('Gagal menyimpan ' . basename($file) . '. Periksa izin folder assets.');
    }
}
