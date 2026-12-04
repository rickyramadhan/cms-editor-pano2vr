<?php
declare(strict_types=1);

/**
 * Isi endpoint Blur privasi (panorama-blur.php). Dipisah dari endpoint supaya alur yang sama bisa diuji pada salinan tur
 * tanpa menyentuh tur asli: pemanggil memberi cara menemukan folder tur dan langkah sesudah tile berubah.
 *
 * GET  ?img=1&lokasi=<id>&node=<node>&f=pano|orig|<area>-a|<area>-b   gambar pratinjau (pano dibuat bila belum ada)
 * POST JSON {csrf, action, id_lokasi, ...}:
 *   state                                        area semua panorama + pekerjaan aktif + urungkan
 *   scan    {nodes, cats:{face,plate,billboard,head,text}, objects:[{label,prompt}], titles}
 *   apply   {nodes, titles}                      blur area yang dicentang (belum di-blur) ke tile
 *   undo                                         kembalikan tile dari "Terapkan" terakhir
 *   status  {job, have}                          kemajuan + data panorama yang sudah selesai
 *   cancel  {job}
 *   toggle  {node, ids, on}                      centang / hilangkan centang area
 *   add     {node, rect:[x0,y0,x1,y1]}           area manual dari kotak di pratinjau datar (fraksi equirect)
 *   remove  {node, id}                           hapus area (yang belum di-blur)
 */
require_once __DIR__ . '/panorama-blur.php';

/** Daftar node yang benar-benar ada di pano.xml tur (kiriman CMS disaring dengan ini). */
function pbTourNodes(string $tourDir): array
{
    $xml = (string) @file_get_contents($tourDir . '/pano.xml');
    preg_match_all('/<panorama\b[^>]*\bid="([^"]+)"/i', $xml, $m);
    return array_values(array_unique($m[1] ?? []));
}

function pbPickNodes(string $tourDir, $requested): array
{
    $all = pbTourNodes($tourDir);
    $want = array_values(array_filter(array_map(static fn($n) => pbNodeId((string) $n), (array) $requested)));
    $nodes = $want === [] ? $all : array_values(array_intersect($want, $all));
    if ($nodes === []) throw new RuntimeException('Tidak ada panorama yang dipilih.');
    return $nodes;
}

function pbTitles($titles, array $nodes): array
{
    $out = [];
    foreach ($nodes as $n) {
        $t = trim((string) (((array) $titles)[$n] ?? ''));
        if ($t !== '') $out[$n] = mb_substr($t, 0, 80);
    }
    return $out;
}

/**
 * @param callable(string): ?string $findTour    id lokasi -> folder tur (null = tidak ada)
 * @param callable(string): string  $afterTiles  dipanggil SEKALI setelah Terapkan/Urungkan selesai (mis. naikkan ?ts= index.html); mengembalikan catatan
 */
function pbServe(callable $findTour, callable $afterTiles): never
{
    $resolve = static function (string $locationId) use ($findTour): array {
        $locationId = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $locationId));
        if ($locationId === '') throw new RuntimeException('Lokasi tidak valid.');
        $tour = $findTour($locationId);
        if ($tour === null) throw new RuntimeException('Tur lokal lokasi ini tidak ditemukan.');
        return [$locationId, $tour, pbStore($tour)];
    };
    try {
        // ---------------- gambar
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['img'])) {
            [, $tour, $store] = $resolve((string) ($_GET['lokasi'] ?? ''));
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $node = pbNodeId((string) ($_GET['node'] ?? ''));
            $f = (string) ($_GET['f'] ?? 'pano');
            $f = $f === 'orig' ? 'pano-orig' : $f;
            if ($node === '' || !in_array($node, pbTourNodes($tour), true) || !preg_match('/^(pano|pano-orig|r[0-9a-f]{9}-[ab])$/', $f)) { http_response_code(404); exit; }
            $file = $store . '/img/' . $node . '/' . $f . '.jpg';
            if ($f === 'pano' && !is_file($file)) {
                @mkdir(dirname($file), 0775, true);
                pbRunSync(['pano', $tour, $node, $file], 120);
            }
            if (!is_file($file)) { http_response_code(404); exit; }
            header('Content-Type: image/jpeg');
            header('Cache-Control: private, max-age=' . (isset($_GET['v']) ? '86400' : '0'));
            header('Content-Length: ' . filesize($file));
            readfile($file);
            exit;
        }

        header('Content-Type: application/json; charset=utf-8');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') cmsJsonResponse(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
        $input = cmsJsonPayload();
        cmsAssertCsrf((string) ($input['csrf'] ?? ''), 'Sesi CMS tidak valid. Muat ulang halaman.');
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();   // pemantauan kemajuan berjalan sambil request lain tetap bisa lewat
        [$locationId, $tour, $store] = $resolve((string) ($input['id_lokasi'] ?? ''));
        $action = (string) ($input['action'] ?? 'state');

        if ($action === 'state') {
            [$ok, $why] = pbAvailability();
            $nodes = [];
            foreach (pbTourNodes($tour) as $n) $nodes[$n] = pbNodeView($store, $n);
            $job = pbActiveJob($store) ?? pbRecentJob($store);
            cmsJsonResponse(['success' => true, 'available' => $ok, 'reason' => $why, 'nodes' => $nodes, 'job' => pbPublicJob($job), 'undo' => pbUndoSummary($store)]);
        }

        if ($action === 'scan') {
            $nodes = pbPickNodes($tour, $input['nodes'] ?? []);
            $cats = [];
            foreach (PB_CATS as $c) $cats[$c] = !empty(((array) ($input['cats'] ?? []))[$c]);
            $objects = [];
            foreach (array_slice((array) ($input['objects'] ?? []), 0, 12) as $o) {
                $label = trim(mb_substr((string) (((array) $o)['label'] ?? ''), 0, 40));
                $prompt = strtolower(trim((string) preg_replace('/[^a-z0-9 \-]/i', '', (string) (((array) $o)['prompt'] ?? ''))));
                if ($label !== '' && $prompt !== '') $objects[] = ['label' => $label, 'prompt' => mb_substr($prompt, 0, 40)];
            }
            if (!array_filter($cats) && $objects === []) throw new RuntimeException('Pilih minimal satu jenis yang dicari.');
            $job = pbStartJob('scan', $tour, ['nodes' => $nodes, 'cats' => $cats, 'objects' => $objects, 'titles' => pbTitles($input['titles'] ?? [], $nodes)]);
            cmsAudit('panorama.blur.pindai', ['lokasi' => $locationId, 'panorama' => count($nodes)]);
            cmsJsonResponse(['success' => true, 'message' => 'Pemindaian dimulai.', 'job' => pbPublicJob($job)]);
        }

        if ($action === 'apply') {
            $nodes = pbPickNodes($tour, $input['nodes'] ?? []);
            $todo = 0;
            foreach ($nodes as $n) foreach ((array) (pbReadNode($store, $n)['regions'] ?? []) as $r) if (!empty($r['on']) && empty($r['applied'])) $todo++;
            if ($todo === 0) throw new RuntimeException('Tidak ada area tercentang yang belum di-blur.');
            $job = pbStartJob('apply', $tour, ['nodes' => $nodes, 'titles' => pbTitles($input['titles'] ?? [], $nodes)]);
            cmsJsonResponse(['success' => true, 'message' => 'Blur sedang diterapkan.', 'job' => pbPublicJob($job)]);
        }

        if ($action === 'undo') {
            if (pbUndoSummary($store) === null) throw new RuntimeException('Belum ada blur yang bisa diurungkan.');
            $job = pbStartJob('undo', $tour, ['titles' => pbTitles($input['titles'] ?? [], pbTourNodes($tour))]);
            cmsJsonResponse(['success' => true, 'message' => 'Mengembalikan tile asli.', 'job' => pbPublicJob($job)]);
        }

        if ($action === 'status') {
            $job = pbJob((string) ($input['job'] ?? ''));
            if (!$job || ($job['store'] ?? '') !== $store) throw new RuntimeException('Proses tidak ditemukan.');
            if (($job['state'] ?? '') === 'done' && in_array($job['kind'] ?? '', ['apply', 'undo'], true) && empty($job['post'])) {
                $job['post'] = true;
                $job['postNote'] = $afterTiles($tour);
                try { pbWriteJson(pbJobFile((string) $job['id']), $job); } catch (Throwable) { /* dicoba lagi di status berikutnya */ }
                cmsAudit('panorama.blur.' . $job['kind'], ['lokasi' => $locationId, 'hasil' => $job['result'] ?? null]);
            }
            $finished = !in_array($job['state'] ?? '', ['queued', 'waiting', 'running'], true);
            $changed = (array) ($job['done'] ?? []);
            if ($finished && ($job['kind'] ?? '') !== 'scan') $changed = array_merge($changed, pbTourNodes($tour));
            $changed = array_values(array_diff(array_unique(array_map('strval', $changed)), array_map('strval', (array) ($input['have'] ?? []))));
            $nodes = [];
            foreach ($changed as $n) $nodes[$n] = pbNodeView($store, $n);
            cmsJsonResponse(['success' => true, 'job' => pbPublicJob($job) + ['postNote' => (string) ($job['postNote'] ?? '')], 'nodes' => $nodes, 'undo' => pbUndoSummary($store)]);
        }

        if ($action === 'cancel') {
            $job = pbCancel((string) ($input['job'] ?? ''));
            cmsJsonResponse(['success' => true, 'message' => 'Permintaan berhenti dikirim.', 'job' => pbPublicJob($job)]);
        }

        $node = pbNodeId((string) ($input['node'] ?? ''));
        if (!in_array($node, pbTourNodes($tour), true)) throw new RuntimeException('Panorama tidak ditemukan di tur ini.');
        $busy = pbActiveJob($store);
        if ($busy && in_array($busy['kind'] ?? '', ['apply', 'undo'], true)) throw new RuntimeException('Tunggu sampai proses blur selesai.');

        if ($action === 'toggle') {
            $ids = array_map('strval', (array) ($input['ids'] ?? []));
            $data = pbReadNode($store, $node);
            foreach ($data['regions'] as &$r) if (in_array($r['id'], $ids, true) && empty($r['applied'])) $r['on'] = !empty($input['on']);
            unset($r);
            pbWriteNode($store, $node, $data);
            cmsJsonResponse(['success' => true, 'node' => pbNodeView($store, $node)]);
        }

        if ($action === 'add') {
            $rect = array_map('floatval', array_slice((array) ($input['rect'] ?? []), 0, 4));
            if (count($rect) !== 4) throw new RuntimeException('Kotak area tidak valid.');
            [$x0, $y0, $x1, $y1] = $rect;
            if ($x1 < $x0) [$x0, $x1] = [$x1, $x0];
            if ($y1 < $y0) [$y0, $y1] = [$y1, $y0];
            if ($x1 - $x0 < 0.0015 || $y1 - $y0 < 0.003) throw new RuntimeException('Kotak terlalu kecil. Seret lebih lebar.');
            if ($x1 - $x0 > 0.45 || $y1 - $y0 > 0.8) throw new RuntimeException('Kotak terlalu besar. Tandai bagian yang perlu di-blur saja.');
            @mkdir($store . '/img/' . $node, 0775, true);
            $out = pbRunSync(['add', $tour, $store, $node, (string) $x0, (string) $y0, (string) $x1, (string) $y1], 90);
            $lines = array_values(array_filter(array_map('trim', explode("\n", $out))));
            $region = json_decode((string) end($lines), true);
            if (!is_array($region) || empty($region['id'])) throw new RuntimeException('Area gagal dibuat.');
            $data = pbReadNode($store, $node);
            $data['regions'] = array_values(array_filter((array) ($data['regions'] ?? []), static fn($r) => ($r['id'] ?? '') !== $region['id']));
            $data['regions'][] = $region;
            pbWriteNode($store, $node, $data);
            cmsJsonResponse(['success' => true, 'id' => $region['id'], 'node' => pbNodeView($store, $node)]);
        }

        if ($action === 'remove') {
            $id = (string) ($input['id'] ?? '');
            $data = pbReadNode($store, $node);
            $before = count((array) ($data['regions'] ?? []));
            $data['regions'] = array_values(array_filter((array) ($data['regions'] ?? []), static fn($r) => ($r['id'] ?? '') !== $id || !empty($r['applied'])));
            if (count($data['regions']) === $before) throw new RuntimeException('Area yang sudah di-blur tidak bisa dihapus. Pakai Urungkan blur.');
            pbWriteNode($store, $node, $data);
            if (preg_match('/^r[0-9a-f]{9}$/', $id)) { @unlink($store . '/img/' . $node . '/' . $id . '-a.jpg'); @unlink($store . '/img/' . $node . '/' . $id . '-b.jpg'); }
            cmsJsonResponse(['success' => true, 'node' => pbNodeView($store, $node)]);
        }

        cmsJsonResponse(['success' => false, 'message' => 'Aksi tidak dikenal.'], 422);
    } catch (Throwable $error) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        cmsJsonResponse(['success' => false, 'message' => $error->getMessage()], 400);
    }
}
