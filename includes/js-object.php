<?php
declare(strict_types=1);

/**
 * Cari literal JSON di `window.<variable> = {...};` atau `[...]` tanpa regex `.*?`.
 * Regex lazy dengan flag /s kehabisan pcre.backtrack_limit pada file besar
 * (oi-database.js > ~1 MB), sehingga file yang formatnya benar dianggap "tidak dikenali".
 * Hasil sama dengan pola lama: dari `{`/`[` pertama sampai penutup pertama yang diikuti `;`.
 *
 * @return array{start:int,end:int,json:string}|null  start = posisi "window.", end = posisi setelah ";"
 */
function cmsLocateJsObject(string $content, string $variable): ?array
{
    if (!preg_match('/window\.' . preg_quote($variable, '/') . '\s*=\s*([\{\[])/', $content, $m, PREG_OFFSET_CAPTURE)) return null;
    $start = $m[0][1];
    $open = $m[1][1];
    $close = $m[1][0] === '{' ? '}' : ']';
    if (!preg_match('/' . preg_quote($close, '/') . '\s*;/', $content, $e, PREG_OFFSET_CAPTURE, $open + 1)) return null;
    $jsonEnd = $e[0][1] + 1;
    return [
        'start' => $start,
        'end' => $e[0][1] + strlen($e[0][0]),
        'json' => substr($content, $open, $jsonEnd - $open),
    ];
}

/** Ganti `window.<variable> = ...;` dengan nilai baru (string JSON); null bila pola tidak ditemukan. */
function cmsReplaceJsAssignment(string $content, string $variable, string $json): ?string
{
    $loc = cmsLocateJsObject($content, $variable);
    if ($loc === null) return null;
    return substr($content, 0, $loc['start']) . 'window.' . $variable . ' = ' . $json . ';' . substr($content, $loc['end']);
}
