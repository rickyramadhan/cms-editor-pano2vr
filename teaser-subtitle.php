<?php
declare(strict_types=1);

/** Subtitle video teaser (tab Video › Subtitle): daftar, unduh, pasang/ganti, hapus SRT. Logika: includes/teaser-subtitle.php. */
require_once __DIR__ . '/includes/bootstrap.php';
ini_set('display_errors', '0');
require_once __DIR__ . '/project-manager.php';   // sekaligus gerbang login
require_once __DIR__ . '/includes/backup-store.php';
require_once __DIR__ . '/includes/teaser-subtitle.php';

try {
    $op = (string) ($_GET['op'] ?? 'list');
    $slug = cmsCleanKey((string) ($_GET['id_lokasi'] ?? ''));
    $root = rtrim(str_replace('\\', '/', activeProjectRoot()), '/');
    if ($slug === '' || !is_file($root . '/' . $slug . '/pano.xml')) throw new RuntimeException('Folder tur lokasi ini tidak ditemukan.');
    $in = $_GET;
    if (in_array($op, ['save', 'delete'], true)) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') cmsJsonResponse(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
        cmsAssertCsrf((string) ($_POST['csrf'] ?? ''));
        $in = $_POST;
    }
    $assets = activeProjectAssetBaseRoot();
    $result = tsHandle($op, $assets, $slug, $in, $_FILES, static fn(): string => cmsBackupEnsure(tsDir($assets), 'subtitle'));
    if (in_array($op, ['save', 'delete'], true)) cmsAudit('subtitle.' . $op, ['project' => activeProject()['id'], 'lokasi' => $slug, 'bahasa' => (string) ($in['lang'] ?? '')]);
    cmsJsonResponse($result);
} catch (Throwable $e) {
    cmsJsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
}
