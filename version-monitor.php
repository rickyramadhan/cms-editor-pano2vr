<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/version-lib.php';

try {
    $registry = projectRegistry();
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($method === 'GET') {
        $action = (string) ($_GET['action'] ?? 'check');
        $projectId = strtolower(trim((string) ($_GET['project'] ?? '')));
        $withOnline = ((string) ($_GET['online'] ?? '1')) !== '0';

        if ($action === 'check_all') {
            $targets = [];
            foreach (['badung', 'jakarta'] as $id) {
                if (isset($registry[$id])) $targets[$id] = vmBuildReport($registry[$id], $withOnline);
            }
            $active = activeProject();
            if (!isset($targets[$active['id']])) {
                $targets[$active['id']] = vmBuildReport($active, $withOnline);
            }
            echo json_encode([
                'success' => true,
                'active_project' => (string) $active['id'],
                'projects' => array_values(array_map(static fn(array $p): array => [
                    'id' => (string) $p['id'],
                    'name' => (string) $p['name'],
                    'deploy_url' => (string) ($p['deploy_url'] ?? ''),
                ], $registry)),
                'reports' => $targets,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $project = ($projectId !== '' && isset($registry[$projectId])) ? $registry[$projectId] : activeProject();
        if ($action === 'probe_location') {
            $slug = strtolower(trim((string) ($_GET['slug'] ?? '')));
            echo json_encode([
                'success' => true,
                'probe' => vmProbeSingleLocation($project, $slug),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'success' => true,
            'report' => vmBuildReport($project, $withOnline),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST') {
        $payload = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        if (!hash_equals((string) ($_SESSION['cms_csrf'] ?? ''), (string) ($payload['csrf'] ?? ''))) {
            throw new RuntimeException('Sesi tidak valid. Muat ulang halaman.');
        }
        $action = (string) ($payload['action'] ?? '');
        $projectId = strtolower(trim((string) ($payload['project'] ?? '')));
        $project = ($projectId !== '' && isset($registry[$projectId])) ? $registry[$projectId] : activeProject();

        if ($action === 'stamp') {
            $res = vmWriteManifests($project);
            $report = vmBuildReport($project, true);
            echo json_encode([
                'success' => true,
                'written' => $res['written'],
                'report' => $report,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'stamp_all') {
            $writtenAll = [];
            $reports = [];
            foreach (['badung', 'jakarta'] as $id) {
                if (!isset($registry[$id])) continue;
                $res = vmWriteManifests($registry[$id]);
                $writtenAll[$id] = $res['written'];
                $reports[$id] = vmBuildReport($registry[$id], true);
            }
            echo json_encode([
                'success' => true,
                'written' => $writtenAll,
                'reports' => $reports,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'save_url') {
            $cleanUrl = vmUpdateDeployUrl((string) $project['id'], (string) ($payload['deploy_url'] ?? ''));
            $project['deploy_url'] = $cleanUrl;
            echo json_encode([
                'success' => true,
                'deploy_url' => $cleanUrl,
                'report' => vmBuildReport($project, true),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        throw new RuntimeException('Aksi tidak dikenali.');
    }

    throw new RuntimeException('Metode tidak didukung.');
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
