<?php
declare(strict_types=1);

/**
 * Voice Over lewat RTX (OmniVoice di GPU komputer server). Antrean + kemajuan live; lihat includes/voice-rtx.php.
 * POST JSON {csrf, action}:
 *   enqueue  {id_lokasi, language, text}  → {job}
 *   status   {id_lokasi} atau {ids:[...]}   → {jobs, worker, meta}
 *   cancel   {id}
 */
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/voice-rtx.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') cmsJsonResponse(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
    $input = cmsJsonPayload();
    cmsAssertCsrf((string) ($input['csrf'] ?? ''), 'Sesi CMS tidak valid. Muat ulang halaman.');
    $project = activeProject();
    session_write_close();   // pemantauan kemajuan berjalan sambil request lain (mis. ElevenLabs) tetap bisa lewat
    $assetBaseRoot = activeProjectAssetBaseRoot();
    $locationId = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', trim((string) ($input['id_lokasi'] ?? ''))));
    $action = (string) ($input['action'] ?? 'status');

    if ($action === 'enqueue') {
        $language = (string) ($input['language'] ?? '');
        $registry = json_decode((string) file_get_contents(activeProjectAssetsRoot() . '/languages.json'), true, 32, JSON_THROW_ON_ERROR);
        $audioCode = (string) ($registry[$language]['audio'] ?? '');
        if ($locationId === '' || $audioCode === '') cmsJsonResponse(['success' => false, 'message' => 'Data lokasi atau bahasa tidak valid.'], 422);
        if (!in_array($language, ['id', 'en', 'zh', 'ar', 'ru', 'ja'], true)) cmsJsonResponse(['success' => false, 'message' => 'Bahasa ini belum didukung RTX (OmniVoice). Pakai ElevenLabs.'], 422);
        $databaseContent = (string) file_get_contents(activeProjectAssetsRoot() . '/global-database.js');
        if (!preg_match('/window\.GLOBAL_DATABASE\s*=\s*(\{.*?\});/s', $databaseContent, $m)) cmsJsonResponse(['success' => false, 'message' => 'Database lokasi tidak dapat dibaca.'], 500);
        $database = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        if (!isset($database[$locationId])) cmsJsonResponse(['success' => false, 'message' => 'Lokasi tidak ditemukan dalam database.'], 404);
        [$ok, $why] = vrAvailability();
        if (!$ok) cmsJsonResponse(['success' => false, 'message' => $why], 503);
        vrPrune();
        $job = vrEnqueue((string) ($project['id'] ?? ''), $assetBaseRoot, $locationId, $language, $audioCode, (string) ($input['text'] ?? ''));
        $started = vrEnsureWorker();
        cmsAudit('voice.rtx.antre', ['lokasi' => $locationId, 'bahasa' => $language, 'job' => $job['id']]);
        cmsJsonResponse(['success' => true, 'message' => !empty($job['duplicate']) ? 'Audio ini sudah ada di antrean RTX.' : 'Masuk antrean RTX.', 'job' => vrPublicJob($job), 'workerStarted' => $started]);
    }

    if ($action === 'install') {
        cmsRequireAdmin('Memasang mesin RTX');
        vrLaunchSetup();
        cmsAudit('voice.rtx.pasang', []);
        cmsJsonResponse(['success' => true, 'message' => 'Jendela pemasang RTX dibuka di komputer ini. Ikuti langkahnya; setelah selesai, muat ulang halaman ini.']);
    }

    if ($action === 'cancel') {
        $job = vrCancel((string) ($input['id'] ?? ''));
        cmsJsonResponse(['success' => true, 'message' => 'Permintaan batal dikirim.', 'job' => vrPublicJob($job)]);
    }

    // status: pekerjaan lokasi ini (aktif + selesai 1 jam terakhir) atau id tertentu, plus antrean di depannya
    $ids = array_values(array_filter(array_map(static fn($v) => preg_replace('/[^0-9a-z-]/', '', (string) $v), (array) ($input['ids'] ?? []))));
    $worker = vrWorker();
    $all = vrJobs();
    $queue = array_values(array_filter($all, static fn($j) => in_array($j['state'] ?? '', ['queued', 'running'], true)));
    if (!$worker['alive'] && array_filter($queue, static fn($j) => ($j['state'] ?? '') === 'queued')) {
        try { vrEnsureWorker(); } catch (Throwable $e) { /* mesin belum siap: antrean tetap menunggu */ }   // worker mati sementara antrean masih ada: jalankan lagi
    }
    $position = [];
    foreach ($queue as $i => $j) $position[$j['id']] = $i;
    $jobs = array_values(array_filter($all, static function ($j) use ($ids, $locationId, $project) {
        if ($ids) return in_array($j['id'] ?? '', $ids, true);
        if (($j['project'] ?? '') !== ($project['id'] ?? '') || ($j['location'] ?? '') !== $locationId) return false;
        return in_array($j['state'] ?? '', ['queued', 'running'], true) || (microtime(true) - (float) ($j['finishedAt'] ?? 0)) < 3600;
    }));
    $jobs = array_map(static fn($j) => vrPublicJob($j, $worker) + ['ahead' => $position[$j['id']] ?? null], $jobs);
    [$ok, $why] = vrAvailability();
    cmsJsonResponse([
        'success' => true, 'jobs' => $jobs,
        'worker' => ['alive' => $worker['alive'], 'state' => $worker['state'] ?? 'stopped', 'gpu' => $worker['gpu'] ?? '', 'queue' => count($queue)],
        'available' => $ok, 'reason' => $why,
        'meta' => $locationId !== '' ? vrReadMeta($assetBaseRoot, $locationId) : new stdClass(),
    ]);
} catch (Throwable $error) {
    cmsJsonResponse(['success' => false, 'message' => $error->getMessage()], 500);
}
