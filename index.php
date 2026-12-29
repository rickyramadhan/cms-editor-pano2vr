<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/backup-store.php';   // cadangan di folder pusat CMS (data/backups), bukan di folder tur/wilayah

require_once __DIR__ . '/language-manager.php';
require_once __DIR__ . '/includes/pano-memory.php';   // memori perubahan pano.xml (penamaan + terjemahan)
require_once __DIR__ . '/includes/oi-konten.php';   // Daftar Konten Object Info + oiCleanInfoId (Info ID = bagian alamat webview/objinfo/<info-id>)
require_once __DIR__ . '/includes/oi-restore.php';   // Load Objek Info: pulihkan pin Object Informasi yang hilang dari pano.xml (memori, cadangan, pin Smart Kit)
require_once __DIR__ . '/includes/hotspot-load.php';   // Load Hotspot: panggil kembali posisi hotspot yang pernah digeser lewat CMS setelah export ulang Pano2VR
require_once __DIR__ . '/includes/oi-kit.php';   // Object Informasi berupa pin Smart Kit (pins.js, mis. Karawang) + cocokkan dengan spreadsheet acuan (data/oi-acuan)
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/skin-templates.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['project']) && !isset($_GET['tab'])) {
    header('Location: projects.php');
    exit;
}

cmsEnsureCsrfToken();

$projectAction = (string) ($_POST['project_action'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $projectAction !== '') {
    try {
        if (!hash_equals((string) $_SESSION['cms_csrf'], (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        cmsRequireAdmin('Pengaturan project');
        if ($projectAction === 'register') {
            $projectId = registerProject((string) ($_POST['project_name'] ?? ''), (string) ($_POST['project_path'] ?? ''));
            $_SESSION['cms_project'] = $projectId;
            $_SESSION['cms_flash'] = 'Project berhasil didaftarkan.';
        } elseif ($projectAction === 'remove') {
            removeProject((string) ($_POST['project_id'] ?? ''));
            $_SESSION['cms_flash'] = 'Project dihapus dari daftar. File project tidak dihapus.';
        } elseif ($projectAction === 'apply_assets') {
            $project = activeProject();
            $copied = applyProjectAssets((string) $project['path']);
            $_SESSION['cms_flash'] = count($copied) . ' asset template diterapkan tanpa menimpa file yang sudah ada.';
        } elseif ($projectAction === 'set_template') {
            $project = activeProject();
            updateProjectTemplate((string) $project['id'], (string) ($_POST['template_tour'] ?? ''));
            $_SESSION['cms_flash'] = 'Sumber template project berhasil diperbarui.';
        }
        header('Location: ' . strtok((string) $_SERVER['REQUEST_URI'], '?'));
        exit;
    } catch (Throwable $projectException) {
        $error = $projectException->getMessage();
    }
}

$projects = projectRegistry();
$activeProject = activeProject();
$projectRoot = (string) $activeProject['path'];
$assetsBaseRoot = projectAssetsDirectory($activeProject);
$assetsRoot = projectRuntimeDirectory($activeProject);
$assetsDirectoryName = basename($assetsBaseRoot);
$runtimeDirectoryName = basename($assetsRoot);
$projectCategories = [];

function projectUrl(string $relative = ''): string
{
    global $projectRoot;
    $from = explode('/', trim(str_replace('\\', '/', __DIR__), '/'));
    $to = explode('/', trim(str_replace('\\', '/', $projectRoot), '/'));
    while ($from !== [] && $to !== [] && strcasecmp((string) $from[0], (string) $to[0]) === 0) {
        array_shift($from);
        array_shift($to);
    }
    return str_repeat('../', count($from)) . ($to !== [] ? implode('/', array_map('rawurlencode', $to)) . '/' : '') . ltrim($relative, '/');
}

function cmsLanguages(): array
{
    global $projectRoot;
    static $languages;
    if ($languages === null) {
        $registry = languageRegistry($projectRoot);
        $languages = array_map(static fn(array $language): string => (string) $language['label'], $registry);
    }
    return $languages;
}

const EST_DESTINATIONS = [
    'museum-sejarah-jakarta-fatahillah', 'museum-wayang', 'museum-tekstil', 'museum-seni-rupa-dan-keramik', 'museum-bahari', 'monumen-nasional', 'kawasan-kota-tua', 'kawasan-candra-naya', 'kawasan-house-of-tugu', 'museum-bank-mandiri', 'museum-bank-indonesia', 'pecinan-glodok', 'gpib-koinoia', 'pasar-batu-akik', 'setu-babakan', 'pulau-pramuka', 'pulau-tidung', 'pulau-macan', 'pulau-sepa', 'pulau-onrust', 'tebet-ecopark', 'taman-langsat', 'taman-ayodia-barito', 'urban-forest-cipete', 'sedayu-golf-island', 'batavia-the-cove', 'garden-by-the-sea', 'petak-enam', 'taman-literasi', 'central-market', 'east-coast', 'pantjoran-pik', 'si-mian-fo', 'lapangan-banteng', 'pantjoran-tea-house', 'taman-benyamin-sueb'
];

$databaseFile = $assetsRoot . '/global-database.js';
$configFile = $assetsRoot . '/global-config.js';
$oiDatabaseFile = $assetsRoot . '/oi-database.js';
$customCssFile = $assetsRoot . '/custom.css';
$skinTemplateId = (string) ($activeProject['template_tour'] ?? '');
$skinTemplateDirectory = projectTemplateDirectory((string) $activeProject['id']);
$skinTemplates = skinTemplateList();
$activeSkinTemplateId = projectSkinTemplateId($activeProject, $skinTemplates);
$tourSetup = $activeSkinTemplateId !== '' ? skinTemplateSetup($activeSkinTemplateId) : null;   // tombol "Setup" di editor hotspot (skin-templates/<id>/setup.json)
$message = '';
$error = $error ?? '';

function readJsObject(string $file, string $variable): array
{
    return cmsReadJsObject($file, $variable);
}

function replaceJsObject(string $file, string $variable, array $data): void
{
    cmsReplaceJsObject($file, $variable, $data);
}

function cleanKey(string $value): string
{
    return cmsCleanKey($value);
}

function humanizeLocationId(string $id): string
{
    $name = preg_replace('/[_-]+/', ' ', $id);
    $name = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', (string) $name);
    if (!str_contains((string) $name, ' ') && preg_match('/^(pulau|museum|monumen|taman|pantai|kota|desa|kampung|masjid|gereja|gedung|rumah|pasar)(.+)$/i', (string) $name, $parts)) {
        $name = $parts[1] . ' ' . $parts[2];
    }
    return mb_convert_case(trim((string) $name), MB_CASE_TITLE, 'UTF-8');
}

function locationCategory(string $id, array $location = []): string
{
    global $activeProject;
    $saved = trim((string) ($location['category'] ?? ''));
    if ($saved !== '') return $saved;
    if (($activeProject['id'] ?? '') !== 'jakarta-output') return 'uncategorized';
    $heritage = ['museum-sejarah-jakarta-fatahillah','museum-wayang','museum-tekstil','museum-seni-rupa-dan-keramik','museum-bahari','monumen-nasional','kawasan-kota-tua','kawasan-candra-naya','kawasan-house-of-tugu','museum-bank-mandiri','museum-bank-indonesia','pecinan-glodok','gpib-koinoia','pasar-batu-akik','setu-babakan'];
    $maritim = ['pulau-pramuka','pulau-tidung','pulau-macan','pulau-sepa','pulau-onrust'];
    return in_array($id, $heritage, true) ? 'heritage' : (in_array($id, $maritim, true) ? 'maritim' : 'urban');
}

function copyDirectoryContents(string $source, string $destination): void
{
    if (!is_dir($source)) return;
    if (!is_dir($destination) && !mkdir($destination, 0775, true) && !is_dir($destination)) throw new RuntimeException('Folder dependency gagal dibuat.');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($iterator as $item) {
        $target = $destination . DIRECTORY_SEPARATOR . $iterator->getSubPathName();
        if ($item->isDir()) {
            if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) throw new RuntimeException('Folder dependency gagal dibuat.');
        } elseif (!copy($item->getPathname(), $target)) {
            throw new RuntimeException('Dependency skin gagal disalin: ' . $item->getFilename());
        }
    }
}

function ensureTourBootstrap(string $indexFile): void
{
    global $assetsDirectoryName, $runtimeDirectoryName;
    $html = file_get_contents($indexFile);
    if ($html === false) throw new RuntimeException('index.html lokasi tidak dapat dibaca.');
    $cacheVersion = (string) time();
    $html = preg_replace('/src=(["\'])(pano2vr_player\.js|skin\.js)(?:\?[^"\']*)?\1/i', 'src=$1$2?v=' . $cacheVersion . '$1', $html) ?? $html;
    $html = preg_replace(
        '/pano\.readConfigUrlAsync\((["\'])pano\.xml(?:\?[^"\']*)?\1\)/i',
        'pano.readConfigUrlAsync($1pano.xml?v=' . $cacheVersion . '$1)',
        $html
    ) ?? $html;
    if (preg_match('/pano\.setQueryParameter\s*\(/i', $html)) {
        $html = preg_replace(
            '/pano\.setQueryParameter\s*\(\s*(["\'])[^"\']*\1\s*\)\s*;?/i',
            'pano.setQueryParameter("v=' . $cacheVersion . '");',
            $html,
            1
        ) ?? $html;
    } else {
        $html = preg_replace(
            '/(pano\.startView\s*=\s*startView\s*;)/i',
            '$1' . "\n\t\t\tpano.setQueryParameter(\"v=" . $cacheVersion . "\");",
            $html,
            1,
            $queryCount
        ) ?? $html;
        if (($queryCount ?? 0) !== 1) throw new RuntimeException('Inisialisasi Pano2VR pada index.html tidak ditemukan.');
    }
    $tags = [];
    $runtimePrefix = $runtimeDirectoryName === $assetsDirectoryName ? '' : $runtimeDirectoryName . '/';
    if (!str_contains($html, '../' . $assetsDirectoryName . '/' . $runtimePrefix . 'custom.css')) $tags[] = '<link rel="stylesheet" href="../' . $assetsDirectoryName . '/' . $runtimePrefix . 'custom.css"/>';
    if (!str_contains($html, '3rdparty/leaflet/leaflet.css')) $tags[] = '<link rel="stylesheet" href="3rdparty/leaflet/leaflet.css"/>';
    if (!str_contains($html, '../' . $assetsDirectoryName . '/' . $runtimePrefix . 'main-loader.js')) $tags[] = '<script src="../' . $assetsDirectoryName . '/' . $runtimePrefix . 'main-loader.js"></script>';
    if (!str_contains($html, '3rdparty/leaflet/leaflet.js')) $tags[] = '<script src="3rdparty/leaflet/leaflet.js"></script>';
    $updated = $html;
    if ($tags !== []) {
        $insertion = "\n\t\t" . implode("\n\t\t", $tags) . "\n\t";
        $updated = preg_replace('/(<script[^>]+src=["\']skin\.js[^>]*>\s*<\/script>)/i', '$1' . $insertion, $html, 1, $count);
        if ($count !== 1 || $updated === null) throw new RuntimeException('Tag skin.js pada index.html tidak ditemukan.');
    }
    if (file_put_contents($indexFile, $updated, LOCK_EX) === false) throw new RuntimeException('index.html gagal diperbarui.');
}

function enableTourSounds(string $panoFile): void
{
    $xml = file_get_contents($panoFile);
    if ($xml === false) throw new RuntimeException('pano.xml tidak dapat dibaca.');
    $updated = preg_replace('/(<tour\b[^>]*\bhassounds=")[01](")/i', '${1}1$2', $xml, 1, $count);
    if ($count === 0) $updated = preg_replace('/<tour\b/i', '<tour hassounds="1"', $xml, 1);
    if ($updated === null || file_put_contents($panoFile, $updated, LOCK_EX) === false) throw new RuntimeException('Status audio pano.xml gagal diperbarui.');
}

function ensureTourMap(string $panoFile): void
{
    $xml = file_get_contents($panoFile);
    if ($xml === false) throw new RuntimeException('pano.xml tidak dapat dibaca untuk konfigurasi map.');
    if (preg_match('/<map\b[^>]*\bid="Map01"[^>]*\/?\s*>/i', $xml)) return;
    $map = '  <map mapurltemplate="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" mapmaxzoom="18" type="web" index="0" mapprovider="openstreetmap" mapstyle="streets" title="" googlecustomstylecode="" id="Map01"/>';
    $updated = preg_replace('/\s*<\/tour>\s*$/i', "\n" . $map . "\n</tour>\n", $xml, 1, $count);
    if ($updated === null || $count !== 1 || file_put_contents($panoFile, $updated, LOCK_EX) === false) throw new RuntimeException('Konfigurasi OpenStreetMap pada pano.xml gagal dipasang.');
}

/**
 * Daftar tur (folder berisi pano.xml + skin.js) dengan cache: penelusuran folder non-tur (smart-kit, govirtual-ai, docker, ...) sampai
 * kedalaman 5 memakan 0,4-1,6 detik tiap halaman. Cache dibuang bila folder project / folder tingkat pertamanya / folder tur yang
 * dikenal berubah (tur baru, dihapus, diganti nama), atau setelah 10 menit.
 */
function scanTourDirectories(string $root): array
{
    static $memo = [];
    if (isset($memo[$root])) return $memo[$root];
    $sig = [];
    clearstatcache();
    $sig[] = (string) @filemtime($root);
    foreach (new DirectoryIterator($root) as $entry) if (!$entry->isDot() && $entry->isDir()) $sig[] = $entry->getFilename() . ':' . $entry->getMTime();
    $file = __DIR__ . '/data/cache/tour-dirs-' . md5(strtolower(str_replace('\\', '/', $root))) . '.json';
    $row = json_decode((string) @file_get_contents($file), true);
    if (is_array($row) && ($row['sig'] ?? '') === md5(implode('|', $sig)) && (time() - (int) ($row['at'] ?? 0)) < 600 && is_array($row['tours'] ?? null)) {
        $ok = true;
        foreach ($row['tours'] as $tour) {
            $dir = $root . '/' . $tour['path'];
            if (!is_file($dir . '/pano.xml') || !is_file($dir . '/skin.js') || (string) @filemtime(dirname($dir)) !== (string) ($row['dirs'][$tour['path']] ?? '')) { $ok = false; break; }
        }
        if ($ok) return $memo[$root] = $row['tours'];
    }
    $detected = scanTourDirectoriesUncached($root);
    $dirs = [];
    foreach ($detected as $tour) $dirs[$tour['path']] = (string) @filemtime(dirname($root . '/' . $tour['path']));
    if (!is_dir(dirname($file))) @mkdir(dirname($file), 0777, true);
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode(['sig' => md5(implode('|', $sig)), 'at' => time(), 'dirs' => $dirs, 'tours' => $detected])) !== false && !@rename($tmp, $file)) @unlink($tmp);
    return $memo[$root] = $detected;
}

function scanTourDirectoriesUncached(string $root): array
{
    $detected = [];
    $queue = [];
    foreach (new DirectoryIterator($root) as $entry) {
        if ($entry->isDot() || !$entry->isDir() || in_array($entry->getFilename(), ['assets', 'cms', '.git'], true)) continue;
        $queue[] = [$entry->getPathname(), $entry->getFilename(), 1];
    }

    while ($queue !== []) {
        [$directory, $relativePath, $depth] = array_shift($queue);
        $skinFile = $directory . '/skin.js';
        if (is_file($directory . '/pano.xml') && is_file($skinFile)) {
            $id = cleanKey(basename($directory));
            if ($id !== '') $detected[$id] = ['id_lokasi' => $id, 'path' => str_replace('\\', '/', $relativePath)];
            continue;
        }
        if ($depth >= 5) continue;
        foreach (new DirectoryIterator($directory) as $child) {
            $childName = strtolower($child->getFilename());
            if ($child->isDot() || !$child->isDir() || preg_match('/^assets(?:-\d+|-old(?:-\d+)?)?$/', $childName) || in_array($childName, ['cms','.git','tiles','images','video','audio','3rdparty','.skin-backups','.media-backups'], true)) continue;
            $queue[] = [$child->getPathname(), $relativePath . '/' . $child->getFilename(), $depth + 1];
        }
    }

    ksort($detected, SORT_NATURAL | SORT_FLAG_CASE);
    return $detected;
}

require_once __DIR__ . '/includes/pano-audit.php';
require_once __DIR__ . '/includes/pano-cache.php';

function readPanoramaNodes(string $root, array $tour): array
{
    $tourPath = $root . '/' . $tour['path'];
    // cache per pano.xml; thumbnail bergantung pada isi images/ & tiles/ dan alamat project
    return panoCached($tourPath . '/pano.xml', 'nodes', panoCacheDirSig($tourPath . '/images', $tourPath . '/tiles') . '|' . $tour['path'] . '|' . projectUrl(), __FILE__,
        static fn(): array => readPanoramaNodesUncached($root, $tour));
}

function readPanoramaNodesUncached(string $root, array $tour): array
{
    $tourPath = $root . '/' . $tour['path'];
    $xml = file_get_contents($tourPath . '/pano.xml');
    if ($xml === false) return [];
    preg_match_all('/<userdata\s+([^>]*\bnodeid="[^"]+"[^>]*)\/>/i', $xml, $matches);
    $nodes = [];
    foreach ($matches[1] ?? [] as $attributeText) {
        preg_match_all('/([a-zA-Z0-9_-]+)="([^"]*)"/', $attributeText, $attributeMatches, PREG_SET_ORDER);
        $attributes = [];
        foreach ($attributeMatches as $attribute) $attributes[strtolower($attribute[1])] = html_entity_decode($attribute[2], ENT_QUOTES | ENT_XML1, 'UTF-8');
        $nodeId = trim((string) ($attributes['nodeid'] ?? ''));
        if ($nodeId === '') continue;
        $customNodeId = trim((string) ($attributes['customnodeid'] ?? ''));
        $thumbnail = '';
        foreach (['jpg', 'jpeg', 'webp', 'png'] as $extension) {
            $candidate = 'images/category_thumbnail_' . $nodeId . '.' . $extension;
            if (is_file($tourPath . '/' . $candidate)) { $thumbnail = projectUrl($tour['path'] . '/' . $candidate); break; }
        }
        if ($thumbnail === '') {
            $tilePatterns = [
                $tourPath . '/tiles/' . $nodeId . '/cf_*/l_0/c_0/tile_0.{jpg,jpeg,webp,png}',
                $tourPath . '/tiles/' . $nodeId . '/cf_*/l_1/c_0/tile_0.{jpg,jpeg,webp,png}',
            ];
            foreach ($tilePatterns as $tilePattern) {
                $tileMatches = glob($tilePattern, GLOB_BRACE) ?: [];
                if ($tileMatches === []) continue;
                sort($tileMatches, SORT_NATURAL | SORT_FLAG_CASE);
                $relativeTile = str_replace('\\', '/', substr($tileMatches[0], strlen($tourPath) + 1));
                $thumbnail = projectUrl($tour['path'] . '/' . $relativeTile);
                break;
            }
        }
        $nodes[] = [
            'nodeId' => $nodeId,
            'customNodeId' => $customNodeId,
            'value' => $customNodeId !== '' ? $customNodeId : $nodeId,
            'title' => trim((string) ($attributes['title'] ?? '')),
            'airMark' => ($attributes['cmsair'] ?? '') === '1',   // ditandai drone dari Editor Panorama (includes/hotspot-editor.php › heMarkAir)
            'latitude' => trim((string) ($attributes['latitude'] ?? '')),
            'longitude' => trim((string) ($attributes['longitude'] ?? '')),
            'thumbnail' => $thumbnail,
        ];
    }
    return $nodes;
}

function readTourWebElements(string $root, array $tour): array
{
    return panoCached($root . '/' . str_replace('/', DIRECTORY_SEPARATOR, $tour['path']) . '/pano.xml', 'webel', '', __FILE__, static fn(): array => readTourWebElementsUncached($root, $tour));
}

function readTourWebElementsUncached(string $root, array $tour): array
{
    $panoFile = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, $tour['path']) . '/pano.xml';
    $xml = file_get_contents($panoFile);
    if ($xml === false) return [];
    preg_match_all('/<panorama\b[^>]*\bid="([^"]+)"[^>]*>(.*?)<\/panorama>/is', $xml, $panoramas, PREG_SET_ORDER);
    $elements = [];
    foreach ($panoramas as $panorama) {
        $panoNodeId = $panorama[1];
        $nodeId = $panoNodeId;
        if (preg_match('/<userdata\s+([^>]*)\/>/i', $panorama[2], $userdataMatch)) {
            $userdata = parseXmlAttributes($userdataMatch[1]);
            $nodeId = trim((string) ($userdata['customnodeid'] ?? '')) ?: trim((string) ($userdata['nodeid'] ?? $nodeId));
        }
        preg_match_all('/<webelement\b([^>]*)\/>/is', $panorama[2], $webElements);
        foreach ($webElements[1] ?? [] as $attributes) {
            $values = parseXmlAttributes($attributes);
            $targetId = trim((string) ($values['id'] ?? ''));
            if ($targetId === '') continue;
            $key = strtolower($nodeId . '|' . $targetId);
            $elements[$key] = ['nodeID'=>$nodeId,'panoNodeId'=>$panoNodeId,'targetID'=>$targetId,'pan'=>(float)($values['pan']??0),'tilt'=>(float)($values['tilt']??0),'fov'=>(float)($values['fov']??21.02),'width'=>max(1,(int)($values['width']??400)),'height'=>max(1,(int)($values['height']??600))];
        }
    }
    return array_values($elements);
}

function readTourHotspotPositions(string $root, array $tour): array
{
    $file=$root.'/'.str_replace('/',DIRECTORY_SEPARATOR,$tour['path']).'/pano.xml';$xml=file_get_contents($file);if($xml===false)return [];
    preg_match_all('/<panorama\b[^>]*\bid="([^"]+)"[^>]*>(.*?)<\/panorama>/is',$xml,$panoramas,PREG_SET_ORDER);$out=[];
    foreach($panoramas as $panorama){preg_match_all('/<hotspot\s+([^>]*)\/>/i',$panorama[2],$matches);foreach($matches[1]??[] as $text){$a=parseXmlAttributes($text);$id=trim((string)($a['id']??''));if($id==='')continue;$out[]=['panoNodeId'=>$panorama[1],'id'=>$id,'title'=>trim((string)($a['title']??$id)),'pan'=>(float)($a['pan']??0),'tilt'=>(float)($a['tilt']??0),'skin'=>trim((string)($a['skinid']??'')),'url'=>trim((string)($a['url']??''))];}}
    return $out;
}

/**
 * Tulis pin WebElement dari editor Object Info ke pano.xml.
 * Pin yang sudah ada di pano.xml tetapi tidak dikirim editor TIDAK dihapus (editor lama/terbuka di tab lain atau simpan otomatis
 * tidak boleh membuang pin). Pin hanya dihapus bila disebut di $removed (["panoNodeId" => .., "targetID" => ..]) dan tidak ada di $elements.
 */
function saveTourWebElements(string $root, array $tour, array $elements, array $hotspots = [], array $removed = []): int
{
    $panoFile = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, $tour['path']) . '/pano.xml';
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml tidak valid atau tidak dapat dibaca.');
    $xpath = new DOMXPath($dom); $panoramas = [];
    $nodes = $xpath->query('/tour/panorama');
    if ($nodes === false) throw new RuntimeException('Struktur pano.xml tidak valid.');
    foreach ($nodes as $panorama) if ($panorama instanceof DOMElement) $panoramas[strtolower($panorama->getAttribute('id'))] = ['element'=>$panorama,'items'=>[]];
    foreach ($elements as $index => $item) {
        if (!is_array($item)) throw new RuntimeException('WebElement #' . ($index + 1) . ' tidak valid.');
        $panoNodeId=trim((string)($item['panoNodeId']??''));$targetId=trim((string)($item['targetID']??''));$key=strtolower($panoNodeId);
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D',$panoNodeId)||!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D',$targetId)||!isset($panoramas[$key])) throw new RuntimeException('Node atau ID WebElement #' . ($index + 1) . ' tidak valid.');
        $pan=(float)($item['pan']??0);$tilt=(float)($item['tilt']??0);$fov=(float)($item['fov']??21.02);
        if (!is_finite($pan)||!is_finite($tilt)||!is_finite($fov)||$tilt < -90||$tilt > 90||$fov <= 0||$fov >= 180) throw new RuntimeException('Posisi WebElement #' . ($index + 1) . ' tidak valid.');
        $panoramas[$key]['items'][]=['targetID'=>$targetId,'pan'=>$pan,'tilt'=>$tilt,'fov'=>$fov,'width'=>max(1,min(4000,(int)($item['width']??400))),'height'=>max(1,min(4000,(int)($item['height']??600)))];
    }
    foreach($hotspots as $index=>$item){$node=trim((string)($item['panoNodeId']??''));$id=trim((string)($item['id']??''));$pan=(float)($item['pan']??0);$tilt=(float)($item['tilt']??0);$key=strtolower($node);if(!isset($panoramas[$key])||$id===''||!is_finite($pan)||!is_finite($tilt)||$tilt < -90||$tilt > 90)throw new RuntimeException('Posisi hotspot #'.($index+1).' tidak valid.');$list=$xpath->query('./hotspots/hotspot',$panoramas[$key]['element']);$found=false;if($list!==false)foreach($list as $hotspot)if($hotspot instanceof DOMElement&&$hotspot->getAttribute('id')===$id){$hotspot->setAttribute('pan',number_format($pan,3,'.',''));$hotspot->setAttribute('tilt',number_format($tilt,3,'.',''));$found=true;break;}if(!$found)throw new RuntimeException('Hotspot '.$id.' tidak ditemukan pada '.$node.'.');}
    $removeKeys=[];
    foreach($removed as $item){if(!is_array($item))continue;$removeKeys[strtolower(trim((string)($item['panoNodeId']??'')).'|'.trim((string)($item['targetID']??'')))]=true;}
    $saved=0;
    foreach ($panoramas as $panoKey => $data) {
        $panorama=$data['element'];$media=$xpath->query('./media',$panorama)?->item(0);
        if (!$media instanceof DOMElement && $data['items']!==[]) {$media=$dom->createElement('media');$panorama->appendChild($media);}
        if (!$media instanceof DOMElement) continue;
        $sent=[];foreach($data['items'] as $item)$sent[strtolower($item['targetID'])]=true;
        // pin yang dikirim ditulis ulang (posisi baru); pin lain dibiarkan, kecuali memang diminta hapus
        foreach (iterator_to_array($media->childNodes) as $child) {
            if (!$child instanceof DOMElement||strtolower($child->tagName)!=='webelement') continue;
            $id=strtolower($child->getAttribute('id'));
            if (isset($sent[$id])||isset($removeKeys[$panoKey.'|'.$id])) $media->removeChild($child);
        }
        foreach ($data['items'] as $item) {
            $web=$dom->createElement('webelement');
            $attrs=['popoutscaling'=>'100','hidepinned'=>'0','height'=>(string)$item['height'],'id'=>$item['targetID'],'clickmode'=>'0','rotx'=>'0.000','code'=>'<div id="'.$item['targetID'].'" style="width: 100%; height: 100%;"></div>','pan'=>number_format($item['pan'],3,'.',''),'rotz'=>'0.000','popbackmode'=>'0','permeable'=>'1','handcursor'=>'0','tilt'=>number_format($item['tilt'],3,'.',''),'stretch'=>'1.000','fov'=>number_format($item['fov'],3,'.',''),'width'=>(string)$item['width'],'roty'=>'0.000'];
            foreach($attrs as $name=>$value)$web->setAttribute($name,$value);$media->appendChild($web);$saved++;
        }
    }
    $backupDirectory=cmsBackupEnsure(dirname($panoFile),'media');
    if(!is_dir($backupDirectory)&&!mkdir($backupDirectory,0775,true)&&!is_dir($backupDirectory))throw new RuntimeException('Folder backup pano.xml gagal dibuat.');
    if(!copy($panoFile,$backupDirectory.'/pano-before-object-editor-'.date('Ymd-His').'.xml'))throw new RuntimeException('Backup pano.xml gagal dibuat.');
    $xml=$dom->saveXML();if($xml===false||file_put_contents($panoFile,$xml,LOCK_EX)===false)throw new RuntimeException('WebElement gagal disimpan ke pano.xml.');
    return $saved;
}

/** Pindai pin Objek Info yang hilang dari pano.xml satu tur. $elements null = baca dari pano.xml sekarang; selain itu keadaan editor. */
function oiRestoreScanTour(string $root, array $tour, array $project, string $locationId, array $records, ?array $elements = null): array
{
    $tourDir = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']);
    $elements ??= readTourWebElements($root, $tour);
    // jalur pins.js Smart Kit baru dicari bila ada pin yang perlu dicarikan sumbernya (memuat Smart Hub cukup berat)
    $pinsFile = static function () use ($project, $locationId): string {
        try {
            if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
            require_once __DIR__ . '/smart-hub.php';
            $kit = shSettings($project);
            $candidate = rtrim((string) $kit['path'], '/\\') . '/packs/' . $kit['wilayah'] . '/' . $locationId . '/pins.js';
            return is_file($candidate) ? $candidate : '';
        } catch (Throwable) { return ''; }   // Smart Kit belum terhubung: sumber pin Smart Kit dilewati
    };
    return oiRestoreScan($tourDir, $records, $elements, readPanoramaNodes($root, $tour), $pinsFile);
}

/**
 * Status kelengkapan per topik (sesuai tab lokasi) untuk indikator berwarna di daftar Lokasi dan di bar tab.
 * state: ok = lengkap, miss = ada yang belum, na = tidak berlaku. tip = teks tooltip.
 */
function oiSafeFile(): string { return __DIR__ . '/data/oi-safe.json'; }

/** Daftar lokasi project aktif yang Object Informasinya ditandai "aman" secara manual (toggle di tab Object Informasi). */
function oiSafeIds(): array
{
    $all = is_file(oiSafeFile()) ? json_decode((string) file_get_contents(oiSafeFile()), true) : [];
    $mine = is_array($all) ? ($all[(string) (activeProject()['id'] ?? '')] ?? []) : [];
    return is_array($mine) ? $mine : [];
}

function oiSafeIs(string $locationId): bool { return isset(oiSafeIds()[$locationId]); }

function oiSafeSet(string $locationId, bool $safe): void
{
    $file = oiSafeFile();
    $all = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    if (!is_array($all)) $all = [];
    $project = (string) (activeProject()['id'] ?? '');
    if ($safe) $all[$project][$locationId] = date('c'); else unset($all[$project][$locationId]);
    if (($all[$project] ?? []) === []) unset($all[$project]);
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0775, true);
    file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function locationTopicStatus(?array $status, bool $oiSafe = false): array
{
    if ($status === null) return [];
    $topics = [
        'data' => ['Data', ['welcome'], '/welcome/i'],
        'voice' => ['Voice Over', ['audio'], '/audio/i'],
        'video' => ['Video', ['video'], '/video/i'],
        'audit' => ['Audit', ['links', 'translations'], '/terjemahan|link hotspot|panorama/i'],
        'object' => ['Object Informasi', ['objects'], '/Object Informasi/i'],
        'drone' => ['Drone', ['drone'], '/drone/i'],
    ];
    $out = [];
    foreach ($topics as $key => [$label, $parts, $pattern]) {
        if ($key === 'object' && $oiSafe) { $out[$key] = ['label' => $label, 'state' => 'ok', 'safe' => true, 'hint' => '', 'tip' => $label . ' — ditandai aman ✓ (manual)']; continue; }
        $scores = [];
        foreach ($parts as $part) { $value = $status['scores'][$part] ?? null; if ($value !== null) $scores[] = (int) $value; }
        if ($scores === [] && $key === 'drone' && ($status['drone']['state'] ?? '') === 'idle') {
            // Drone nonaktif: bukan kekurangan yang dinilai, tetapi tetap diberi penanda netral agar terlihat belum diatur
            $out[$key] = ['label' => $label, 'state' => 'idle', 'level' => 'idle', 'percent' => 0, 'tip' => (string) $status['drone']['message']];
            continue;
        }
        if ($scores === []) {
            // Object Informasi tanpa WebElement/pin di tur: ditandai "belum ada" (bukan disembunyikan) supaya jelas ada yang perlu dibuat.
            if ($key === 'object') { $out[$key] = ['label' => $label, 'state' => 'miss', 'level' => 'empty', 'percent' => 0, 'tip' => $label . ' belum ada — belum ada Objek Info aktif di tur ini']; continue; }
            $out[$key] = ['label' => $label, 'state' => 'na', 'tip' => $label . ' — tidak berlaku'];
            continue;
        }
        if (min($scores) >= 100) { $hint = (string) ($status['hints'][$key] ?? ''); $out[$key] = ['label' => $label, 'state' => 'ok', 'hint' => $hint, 'tip' => $label . ' — lengkap ✓' . ($hint !== '' ? ' · ⚠ ' . $hint : '')]; continue; }
        // pesan drone hanya untuk topik Drone (kata "panorama" di pesannya tidak boleh nyasar ke tooltip Audit)
        $messages = array_values(array_filter((array) ($status['missing'] ?? []), static fn(string $message): bool => (bool) preg_match($pattern, $message) && ($key === 'drone' || !preg_match('/drone/i', $message))));
        $percent = (int) round(array_sum($scores) / count($scores));
        // level 'empty' = belum ada yang dikerjakan sama sekali (semua komponen topik 0%), 'partial' = sebagian sudah.
        $empty = max($scores) <= 0;
        $out[$key] = ['label' => $label, 'state' => 'miss', 'level' => $empty ? 'empty' : 'partial', 'percent' => $percent,
            'tip' => $empty
                ? $label . ' belum dikerjakan sama sekali' . ($messages !== [] ? ': ' . implode('; ', $messages) : '')
                : $label . ' belum lengkap (' . $percent . '%): ' . ($messages !== [] ? implode('; ', $messages) : 'masih ada yang kosong')];
    }
    return $out;
}

/** Status kelengkapan terbaru satu lokasi + chip sidebar, dikirim ke browser agar indikator diperbarui tanpa memuat ulang halaman. */
function locationFreshStatus(string $projectRoot, string $locationId, array $tour, array $location, array $oiRecords): array
{
    $fresh = cachedTourCompletion($projectRoot, $locationId, $tour, $location, $oiRecords);
    $topics = locationTopicStatus($fresh, oiSafeIs($locationId));
    $short = ['data' => 'Data', 'voice' => 'Voice Over', 'video' => 'Video', 'audit' => 'Audit', 'object' => 'Object Info', 'drone' => 'Drone'];
    $tabsFor = ['data' => 'lokasi', 'voice' => 'voice', 'video' => 'video', 'audit' => 'audit', 'object' => 'object', 'drone' => 'lokasi'];
    $chips = [];
    foreach ($topics as $key => $topic) {
        if (!in_array($topic['state'], ['miss', 'idle'], true)) continue;
        $chips[] = ['key' => $key, 'label' => $short[$key] ?? $topic['label'], 'state' => $topic['state'], 'level' => $topic['level'] ?? 'partial', 'tip' => $topic['tip'], 'href' => '?tab=' . $tabsFor[$key] . '&lokasi=' . $locationId];
    }
    return [
        'score' => (int) $fresh['score'], 'complete' => $fresh['score'] === 100, 'hints' => array_values((array) ($fresh['hints'] ?? [])),
        'issues' => implode("
", array_merge($fresh['missing'], translationSuspects($location))),
        'chips' => $chips, 'object' => $topics['object'] ?? null, 'oiSafe' => oiSafeIs($locationId),
    ];
}

/**
 * Arah pandang drone (Data lokasi) hanya tersimpan di global-database.js, padahal di tur (skin Pano2VR / Smart Kit badung-ui)
 * masuk ke panorama drone lewat hotspot ikon drone, yang membaca atribut target="pan/tilt/fov" di pano.xml.
 * Fungsi ini menerapkan arah yang dipilih ke semua hotspot drone yang menuju panorama drone itu, supaya perubahan benar-benar terlihat di tur.
 * Mengembalikan jumlah hotspot yang diubah.
 */
function syncDroneHotspots(string $root, ?array $tour, array $record): int
{
    $droneRef = trim((string) ($record['drone'] ?? ''));
    if ($tour === null || ($record['has_drone'] ?? false) !== true || $droneRef === '') return 0;
    $tourDir = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']);
    $panoFile = $tourDir . '/pano.xml';
    if (!is_file($panoFile)) return 0;
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    $dom->formatOutput = false;
    if (!@$dom->load($panoFile)) return 0;
    $xpath = new DOMXPath($dom);
    // "drone" bisa berupa Custom Node ID (diprioritaskan) atau Node ID asli
    $nodeId = '';
    foreach ($xpath->query('//panorama') ?: [] as $panorama) {
        if (!$panorama instanceof DOMElement) continue;
        $userdata = $xpath->query('./userdata', $panorama)?->item(0);
        $custom = $userdata instanceof DOMElement ? trim($userdata->getAttribute('customnodeid')) : '';
        if ($panorama->getAttribute('id') === $droneRef || ($custom !== '' && $custom === $droneRef)) { $nodeId = $panorama->getAttribute('id'); break; }
    }
    if ($nodeId === '') return 0;
    $target = sprintf('%.2f/%.2f/%.2f', (float) ($record['drone_pan'] ?? 0), (float) ($record['drone_tilt'] ?? 0), max(1, min(179, (float) ($record['drone_fov'] ?? 70))));
    $changed = 0; $edits = ['hotspots' => []];
    foreach ($xpath->query('//hotspot[@url="{' . $nodeId . '}"]') ?: [] as $hotspot) {
        if (!$hotspot instanceof DOMElement || stripos($hotspot->getAttribute('skinid'), 'drone') === false) continue;
        if ($hotspot->getAttribute('target') === $target) continue;
        $hotspot->setAttribute('target', $target);
        $parent = $hotspot->parentNode;
        while ($parent instanceof DOMElement && $parent->nodeName !== 'panorama') $parent = $parent->parentNode;
        if ($parent instanceof DOMElement) $edits['hotspots'][$parent->getAttribute('id') . '|' . $hotspot->getAttribute('id')]['target'] = $target;
        $changed++;
    }
    if ($changed === 0) return 0;
    $backupDirectory = cmsBackupEnsure($tourDir, 'media');
    if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0775, true) && !is_dir($backupDirectory)) throw new RuntimeException('Folder backup pano.xml gagal dibuat.');
    if (!copy($panoFile, $backupDirectory . '/pano-before-drone-view-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Backup pano.xml gagal dibuat.');
    if ($dom->save($panoFile) === false) throw new RuntimeException('Gagal menyimpan pano.xml.');
    try { panoMemoryRecord($tourDir, $edits); } catch (Throwable) { /* mencatat memori tidak boleh membatalkan simpan */ }
    try {   // template dengan setup.json (mis. badung): pastikan tur memuat pano.xml terbaru
        $templateId = projectSkinTemplateId(activeProject(), skinTemplateList());
        $setup = $templateId !== '' ? skinTemplateSetup($templateId) : null;
        if ($setup !== null) skinRunSetup($setup, $tourDir);
    } catch (Throwable) { /* tidak fatal */ }
    return $changed;
}

/** Panorama awal tur yang terdeteksi dari pano.xml (lihat panoStartRead), atau null bila pano.xml tidak terbaca. */
function readTourStart(string $root, array $tour): ?array
{
    $panoFile = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']) . '/pano.xml';
    if (!is_file($panoFile)) return null;
    $dom = new DOMDocument('1.0', 'UTF-8');
    if (!@$dom->load($panoFile)) return null;
    return panoStartRead(new DOMXPath($dom));
}

/**
 * Terapkan panorama awal pilihan ke pano.xml tur: <tour start="nodeX"> + arah pandang awal panorama itu (<view><start pan tilt fov>).
 * Hanya menulis bila ada yang berubah (backup pano.xml dibuat dulu, dan perubahan dicatat di memori agar bisa diterapkan ulang
 * setelah tur di-export ulang dari Pano2VR). Mengembalikan true bila pano.xml diubah.
 *
 * @param array{node:string,pan:float,tilt:float,fov:float} $start
 */
function applyTourStart(string $root, ?array $tour, array $start): bool
{
    $node = trim((string) ($start['node'] ?? ''));
    if ($tour === null || $node === '') return false;
    $tourDir = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']);
    $panoFile = $tourDir . '/pano.xml';
    if (!is_file($panoFile)) return false;
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = true;
    $dom->formatOutput = false;
    if (!@$dom->load($panoFile)) throw new RuntimeException('pano.xml tidak valid.');
    $xpath = new DOMXPath($dom);
    if (!panoStartApply($dom, $xpath, $node, (float) ($start['pan'] ?? 0), (float) ($start['tilt'] ?? 0), (float) ($start['fov'] ?? 70))) return false;
    $backupDirectory = cmsBackupEnsure($tourDir, 'media');
    if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0775, true) && !is_dir($backupDirectory)) throw new RuntimeException('Folder backup pano.xml gagal dibuat.');
    if (!copy($panoFile, $backupDirectory . '/pano-before-start-view-' . date('Ymd-His') . '.xml')) throw new RuntimeException('Backup pano.xml gagal dibuat.');
    if ($dom->save($panoFile) === false) throw new RuntimeException('Gagal menyimpan pano.xml.');
    $now = panoStartRead(new DOMXPath($dom));
    if ($now !== null) {
        try { panoMemoryRecord($tourDir, ['start' => ['tour' => ['node' => $now['node'], 'pan' => panoNumber($now['pan']), 'tilt' => panoNumber($now['tilt']), 'fov' => panoNumber($now['fov'])]]]); } catch (Throwable) { /* mencatat memori tidak boleh membatalkan simpan */ }
    }
    try {   // template dengan setup.json (mis. badung): pastikan tur memuat pano.xml terbaru
        $templateId = projectSkinTemplateId(activeProject(), skinTemplateList());
        $setup = $templateId !== '' ? skinTemplateSetup($templateId) : null;
        if ($setup !== null) skinRunSetup($setup, $tourDir);
    } catch (Throwable) { /* tidak fatal */ }
    return true;
}

/**
 * Data CMS (global-database.js, oi-database.js, dsb.) dimuat main-loader dengan ?v=<revisi>. Bila tag pemuat di index.html tur
 * memakai ?v= tetap, browser pengunjung tetap membaca data lama dari cache setelah data disimpan di CMS (versi "bentrok").
 * Fungsi ini menaikkan ?v= itu ke waktu sekarang. Tag tanpa ?v= (mis. Badung: revisi dibuat otomatis oleh pemuat) tidak diubah.
 * Mengembalikan true bila index.html diperbarui.
 */
function bumpMainLoaderVersion(string $root, ?array $tour): bool
{
    if ($tour === null) return false;
    $index = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']) . '/index.html';
    $html = is_file($index) ? file_get_contents($index) : false;
    if ($html === false) return false;
    $updated = preg_replace('/(main-loader\.js\?v=)([^"\'&\s>]+)/', '${1}' . date('YmdHis') . '-cms', $html, -1, $count);
    if ($updated === null || $count === 0 || $updated === $html) return false;
    return file_put_contents($index, $updated, LOCK_EX) !== false;
}

/**
 * Pilih record Object Info untuk satu WebElement. Meniru tur (oi-config.js › findObjectInfo): yang dipakai adalah record AKTIF pertama
 * dengan node + target yang sama; record nonaktif dengan pin yang sama (mis. sisa duplikat) tidak menghalangi.
 * Mengembalikan [record aktif|null, adaKecocokanNonaktif, jumlahRecordCocok].
 */
function matchObjectForElement(array $objects, array $element): array
{
    $active = null; $inactive = false; $matches = 0;
    foreach ($objects as $object) {
        $objectNode = trim((string) ($object['nodeID'] ?? ''), '{} ');
        // node OI boleh ditulis sebagai customnodeid ("Restoran") maupun id panorama asli ("{node2}"), sama seperti tur (oi-config.js)
        $sameNode = strcasecmp($objectNode, (string) $element['nodeID']) === 0 || strcasecmp($objectNode, (string) ($element['panoNodeId'] ?? '')) === 0;
        if (!$sameNode || strcasecmp((string) ($object['targetID'] ?? ''), (string) $element['targetID']) !== 0) continue;
        $matches++;
        if (array_key_exists('isActive', $object) && !$object['isActive']) { $inactive = true; continue; }
        if ($active === null) $active = $object;
    }
    return [$active, $inactive, $matches];
}

/** Jumlah hotspot ikon drone (skinid memuat "drone") di pano.xml tur; penanda bahwa lokasi ini memang punya panorama udara. */
function tourDroneHotspotCount(string $root, array $tour): int
{
    static $cache = [];
    $file = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']) . '/pano.xml';
    if (!is_file($file)) return 0;
    $key = $file . '|' . filemtime($file);
    if (!isset($cache[$key])) $cache[$key] = (int) preg_match_all('/<hotspot\b[^>]*\bskinid="[^"]*drone[^"]*"/i', (string) file_get_contents($file));
    return $cache[$key];
}

/**
 * Status pengaturan drone suatu lokasi.
 * state: ok | partial | empty (score 100/50/0, ikut penilaian kelengkapan) atau idle (drone nonaktif dan tur tanpa hotspot drone:
 * score null = tidak dinilai, hanya penanda "belum diatur" di sidebar). message = apa yang belum beres.
 */
function locationDroneStatus(array $location, array $panoramas, int $droneHotspots): ?array
{
    $ref = trim((string) ($location['drone'] ?? ''));
    $on = ($location['has_drone'] ?? false) === true;
    if ($droneHotspots === 0 && !$on) return ['state' => 'idle', 'score' => null, 'message' => 'Drone belum diatur: fitur drone nonaktif. Aktifkan di tab Data bila lokasi ini punya panorama udara'];
    $pan = (float) ($location['drone_pan'] ?? 0); $tilt = (float) ($location['drone_tilt'] ?? 0); $fov = (float) ($location['drone_fov'] ?? 70);
    if ($ref === '') {
        $message = $on ? 'Drone aktif tetapi panorama drone belum dipilih' : 'Drone belum diatur: tur ini punya ' . $droneHotspots . ' hotspot drone, tetapi panorama drone belum dipilih dan fitur belum diaktifkan';
        return ['state' => 'empty', 'score' => 0, 'message' => $message];
    }
    $found = false;
    foreach ($panoramas as $panorama) {
        if (in_array($ref, [(string) ($panorama['nodeId'] ?? ''), (string) ($panorama['customNodeId'] ?? ''), (string) ($panorama['value'] ?? '')], true)) { $found = true; break; }
    }
    if (!$found) return ['state' => 'empty', 'score' => 0, 'message' => 'Panorama drone "' . $ref . '" tidak ditemukan di tur ini'];
    if (!$on) return ['state' => 'partial', 'score' => 50, 'message' => 'Drone belum diaktifkan: panorama drone sudah dipilih, tetapi tombol Aktif masih mati'];
    // 0/0 dengan FoV bawaan (70 atau 100) = arah pandang belum pernah diatur lewat "Atur arah pandang"
    if (abs($pan) < 0.005 && abs($tilt) < 0.005 && in_array((int) round($fov), [70, 100], true)) return ['state' => 'partial', 'score' => 50, 'message' => 'Arah pandang drone belum diatur (masih bawaan)'];
    return ['state' => 'ok', 'score' => 100, 'message' => ''];
}

/**
 * analyzeTourCompletion tanpa analisis aset, dengan cache berkas (data/cache/tour-status/<project>/<id>.json).
 * Sidebar menghitung status SEMUA lokasi pada tiap halaman; mengurai ulang pano.xml ±50 tur memakan beberapa detik.
 * Kunci cache memuat semua masukan analisis: pano.xml (mtime+ukuran), folder images/tiles (mtime: thumbnail), berkas audio & video,
 * data lokasi + Object Info, daftar bahasa, alamat project & deploy, serta versi kode (mtime index.php & pano-audit.php).
 * Masukan berubah = kunci berubah = dihitung ulang, jadi hasilnya selalu sama dengan tanpa cache.
 */
function cachedTourCompletion(string $root, string $id, array $tour, array $location, array $objects): array
{
    global $activeProject, $assetsBaseRoot;
    $tourDir = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']);
    $stat = static function (string $f): string { clearstatcache(false, $f); $st = @stat($f); return $st ? $st['mtime'] . ':' . $st['size'] : '-'; };
    $parts = [
        $stat($tourDir . '/pano.xml'), $stat($tourDir . '/images'), $stat($tourDir . '/tiles'), $stat($tourDir . '/video'),
        $stat($tourDir . '/video/mobile.webm'), $stat($tourDir . '/video/mobile.mp4'), $stat($tourDir . '/video/desktop.webm'), $stat($tourDir . '/video/desktop.mp4'),
        $stat($assetsBaseRoot . '/audio/' . $id), md5(json_encode([$location, $objects, cmsLanguages(), $tour, projectUrl(), (string) ($activeProject['deploy_url'] ?? '')], JSON_UNESCAPED_UNICODE) ?: ''),
        (string) @filemtime(__FILE__), (string) @filemtime(__DIR__ . '/includes/pano-audit.php'),
        oiKitSignature($tourDir, (string) ($activeProject['id'] ?? '')),   // pin info Smart Kit, _region.json/content.json, spreadsheet acuan
    ];
    foreach (['ID', 'EN', 'CN', 'AR'] as $language) $parts[] = is_file($assetsBaseRoot . '/audio/' . $id . '/' . $language . '.mp3') ? '1' : '0';
    $key = md5(implode('|', $parts));
    $dir = __DIR__ . '/data/cache/tour-status/' . preg_replace('/[^a-z0-9_-]+/i', '_', (string) ($activeProject['id'] ?? 'default'));
    $file = $dir . '/' . preg_replace('/[^a-z0-9_-]+/i', '_', $id) . '.json';
    $hit = @file_get_contents($file);
    if ($hit !== false) { $row = json_decode($hit, true); if (is_array($row) && ($row['key'] ?? '') === $key && is_array($row['data'] ?? null)) return $row['data']; }
    $data = analyzeTourCompletion($root, $id, $tour, $location, $objects, false);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode(['key' => $key, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)) !== false) { if (!@rename($tmp, $file)) @unlink($tmp); }
    return $data;
}

/**
 * Teks pencarian ringkas: semua nilai teks (daun) dari data, tanpa kunci JSON dan tanpa duplikat.
 * Dulu berupa json_encode utuh (±32 KB per baris Dashboard, kebanyakan kunci & teks berulang); hasil pencarian tetap sama untuk teks isian.
 */
function cmsSearchText(mixed ...$parts): string
{
    $seen = [];
    $walk = static function (mixed $v) use (&$walk, &$seen): void {
        if (is_array($v)) { foreach ($v as $x) $walk($x); return; }
        if (is_bool($v) || $v === null) return;
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        if ($t !== '') $seen[strtolower($t)] = true;
    };
    foreach ($parts as $p) $walk($p);
    return implode(' · ', array_keys($seen));
}

function analyzeTourCompletion(string $root, string $id, array $tour, array $location, array $objects, bool $includeAssetAnalysis = true): array
{
    global $activeProject, $assetsRoot, $assetsBaseRoot;
    $audit = auditTour($root, $tour);
    $panoramas = readPanoramaNodes($root, $tour);
    $tourDirectory = $root . '/' . str_replace('/', DIRECTORY_SEPARATOR, $tour['path']);
    $missing = [];
    $assetBytes = 0;
    $largeAssets = [];
    if ($includeAssetAnalysis && is_dir($tourDirectory)) {
        $assetIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tourDirectory, FilesystemIterator::SKIP_DOTS));
        foreach ($assetIterator as $assetFile) {
            if (!$assetFile->isFile() || str_contains(str_replace('\\', '/', $assetFile->getPathname()), '/.skin-backups/')) continue;
            $size = $assetFile->getSize();
            $assetBytes += $size;
            $extension = strtolower($assetFile->getExtension());
            $limit = in_array($extension, ['webm', 'mp4'], true) ? 25 * 1024 * 1024 : (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'mp3'], true) ? 5 * 1024 * 1024 : 10 * 1024 * 1024);
            if ($size > $limit) $largeAssets[] = ['name' => str_replace('\\', '/', substr($assetFile->getPathname(), strlen($tourDirectory) + 1)), 'bytes' => $size];
        }
        usort($largeAssets, static fn(array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
        $largeAssets = array_slice($largeAssets, 0, 5);
    }

    $panoramaScore = $panoramas === [] ? 0 : 100;
    if ($panoramaScore === 0) $missing[] = 'Panorama belum terdeteksi';

    $welcomeDone = 0;
    $welcomeTotal = count(cmsLanguages());
    $translationDone = 0;
    $translationTotal = count(cmsLanguages());
    foreach (cmsLanguages() as $code => $label) {
        if (trim((string) ($location['bahasa'][$code]['lokasi'] ?? '')) !== '') $translationDone++;
        if (trim((string) ($location['bahasa'][$code]['welcomeText'] ?? '')) !== '') $welcomeDone++;
    }
    // Hitung hanya kolom bahasa yang tampil di editor (tanpa kolom cadangan Pano2VR di ujung baris, dan tanpa duplikat zh/zh-CN),
    // sama seperti hitungan "Terjemahan kosong" di tab Audit.
    foreach ($audit['translations'] as $translation) {
        foreach ($audit['displayLanguageIndexes'] as $languageIndex) {
            $translationTotal++;
            if (trim((string) ($translation['values'][$languageIndex] ?? '')) !== '') $translationDone++;
        }
    }
    // Tur tanpa blok terjemahan Pano2VR: semua nama (panorama/hotspot) × bahasa tujuan masih belum diterjemahkan.
    if (($audit['translationUsed'] ?? true) === false) $translationTotal += count($audit['translations']) * max(0, count(cmsLanguages()) - 1);
    $welcomeScore = $welcomeTotal > 0 ? (int) round(($welcomeDone / $welcomeTotal) * 100) : 100;
    if ($welcomeScore < 100) $missing[] = ($welcomeTotal - $welcomeDone) . ' welcome text belum diisi';
    $translationScore = $translationTotal > 0 ? (int) round(($translationDone / $translationTotal) * 100) : 100;
    if ($translationScore < 100) $missing[] = ($translationTotal - $translationDone) . ' terjemahan belum diisi';

    $audioDone = 0;
    foreach (['ID', 'EN', 'CN', 'AR'] as $language) {
        if (is_file($assetsBaseRoot . '/audio/' . $id . '/' . $language . '.mp3')) $audioDone++;
    }
    $audioScore = $audioDone * 25;
    if ($audioDone < 4) $missing[] = (4 - $audioDone) . ' audio belum tersedia';

    $hasMobileVideo = is_file($tourDirectory . '/video/mobile.webm') || is_file($tourDirectory . '/video/mobile.mp4');
    $hasDesktopVideo = is_file($tourDirectory . '/video/desktop.webm') || is_file($tourDirectory . '/video/desktop.mp4');
    // Video mobile bersifat opsional: runtime memakai video desktop dengan
    // object-fit: cover bila berkas mobile belum tersedia.
    $videoScore = $hasDesktopVideo ? 100 : ($hasMobileVideo ? 50 : 0);
    if (!$hasDesktopVideo) $missing[] = 'video desktop belum tersedia';

    // Petunjuk (bukan kekurangan): video desktop ada tapi versi mobile belum -> opsional, tur memotong video desktop otomatis.
    $hints = [];
    if ($hasDesktopVideo && !$hasMobileVideo) $hints['video'] = 'Video mobile belum ada (opsional): tur memakai video desktop yang dipotong otomatis';

    $hotspotTotal = count($audit['hotspots']);
    $linkDone = max(0, $hotspotTotal - (int) $audit['stats']['errors']);
    $linkScore = $hotspotTotal > 0 ? (int) round(($linkDone / $hotspotTotal) * 100) : 100;
    if ($linkScore < 100) $missing[] = ($hotspotTotal - $linkDone) . ' link hotspot kosong';

    $webElements = readTourWebElements($root, $tour);
    $objectScore = null;
    if ($webElements !== []) {
        // Hanya object AKTIF yang dinilai (nonaktif = tidak dipakai). Info ID bersifat opsional, jadi tidak dihitung kurang.
        $objectDone = 0;
        $objectTotal = 0;
        $requiredObjectFields = ['route_key', 'nodeID', 'targetID'];
        $duplicatePins = 0;
        foreach ($webElements as $element) {
            [$matchingObject, $hasInactiveMatch, $matchCount] = matchObjectForElement($objects, $element);
            if ($matchCount > 1) $duplicatePins++;
            if ($matchingObject === null && $hasInactiveMatch) continue;   // semua record pin ini nonaktif: dilewati
            $objectTotal += count($requiredObjectFields) + count(cmsLanguages());
            if ($matchingObject === null) continue;
            foreach ($requiredObjectFields as $field) if (trim((string) ($matchingObject[$field] ?? '')) !== '') $objectDone++;
            foreach (array_keys(cmsLanguages()) as $language) if (trim((string) ($matchingObject['labelTeks'][$language] ?? '')) !== '') $objectDone++;
        }
        if ($duplicatePins > 0) $hints['object'] = $duplicatePins . ' pin punya lebih dari satu data Object Info (duplikat): tur memakai yang aktif pertama, hapus sisanya agar rapi';
        if ($objectTotal > 0) {
            $objectScore = (int) round(($objectDone / $objectTotal) * 100);
            if ($objectScore < 100) $missing[] = ($objectTotal - $objectDone) . ' field Object Informasi belum lengkap';
        }
    }

    // Object Informasi berupa pin Smart Kit (mis. Karawang: kartu teks dari pins.js), dinilai bila lokasi tidak punya WebElement:
    // tiap pin dicek panorama, posisi, teks Indonesia, terjemahan tiap bahasa, dan dicocokkan dengan spreadsheet acuan (includes/oi-kit.php).
    $kitObjects = 0;
    if ($webElements === []) {
        $kitStatus = oiKitCompletion($tourDirectory, $id, $panoramas, cmsLanguages(), oiKitAcuan((string) ($activeProject['id'] ?? '')));
        if ($kitStatus !== null) { $objectScore = $kitStatus['score']; array_push($missing, ...$kitStatus['missing']); $kitObjects = $kitStatus['count']; }
    }

    // Drone: hanya dinilai bila lokasi memang memakainya (ada hotspot drone di tur, atau fitur drone dinyalakan)
    $droneStatus = locationDroneStatus($location, $panoramas, tourDroneHotspotCount($root, $tour));
    $droneScore = $droneStatus['score'] ?? null;
    if ($droneScore !== null && $droneScore < 100) $missing[] = $droneStatus['message'];

    $scores = ['welcome' => $welcomeScore, 'translations' => $translationScore, 'audio' => $audioScore, 'video' => $videoScore, 'links' => $linkScore, 'objects' => $objectScore, 'drone' => $droneScore];
    $category = locationCategory($id, $location);
    $searchParts = [$id, (string) ($location['bahasa']['id']['lokasi'] ?? ''), $location, $objects];
    foreach ($panoramas as $panorama) $searchParts[] = implode(' ', array_map('strval', $panorama));
    foreach ($audit['hotspots'] as $hotspot) $searchParts[] = implode(' ', array_map('strval', $hotspot));
    return [
        'id' => $id,
        'name' => $location['bahasa']['id']['lokasi'] ?? humanizeLocationId($id),
        'path' => $tour['path'],
        'score' => (int) round(array_sum(array_filter($scores, static fn(mixed $score): bool => $score !== null)) / count(array_filter($scores, static fn(mixed $score): bool => $score !== null))),
        'scores' => $scores,
        'missing' => $missing,
        'hints' => $hints,
        'drone' => $droneStatus,
        'panoramas' => count($panoramas),
        'objects' => count($webElements) + $kitObjects,
        'category' => $category,
        'local_url' => projectUrl(trim($tour['path'], '/') . '/'),
        'deploy_url' => rtrim((string) ($activeProject['deploy_url'] ?? ''), '/') . '/' . $id,
        'asset_bytes' => $assetBytes,
        'large_assets' => $largeAssets,
        'search_text' => cmsSearchText($searchParts),
    ];
}

/**
 * Terjemahan yang terisi tapi kemungkinan salah (untuk filter sidebar "Terjemahan mencurigakan"):
 * - welcome text sama persis dengan versi Indonesia (belum diterjemahkan);
 * - teks Mandarin/Arab yang tidak memuat satu pun huruf Han/Arab.
 * Nama lokasi yang sama dengan Indonesia tidak dihitung: nama tempat memang sering tidak diterjemahkan.
 */
function translationSuspects(array $location): array
{
    $source = $location['bahasa']['id'] ?? [];
    $scripts = ['zh' => '/\p{Han}/u', 'cn' => '/\p{Han}/u', 'ar' => '/\p{Arabic}/u'];
    $labels = cmsLanguages();
    $found = [];
    foreach ((array) ($location['bahasa'] ?? []) as $code => $texts) {
        if ($code === 'id' || !is_array($texts)) continue;
        $label = $labels[$code] ?? strtoupper((string) $code);
        foreach (['lokasi' => 'nama lokasi', 'welcomeText' => 'welcome text'] as $field => $fieldLabel) {
            $value = trim((string) ($texts[$field] ?? ''));
            if ($value === '') continue;
            $original = trim((string) ($source[$field] ?? ''));
            if ($field === 'welcomeText' && $original !== '' && $value === $original) $found[] = $label . ': ' . $fieldLabel . ' masih sama dengan Indonesia';
            elseif (isset($scripts[$code]) && !preg_match($scripts[$code], $value)) $found[] = $label . ': ' . $fieldLabel . ' tidak memakai aksara ' . $label;
        }
    }
    return $found;
}

function tourCategory(string $id): string
{
    global $database;
    return locationCategory($id, $database[$id] ?? []);
}

/** Dashboard readiness sourced exclusively from the Smart Kit package. */
function smartKitDashboardTour(array $status, array $tour, array $settings): array
{
    global $activeProject, $projectRoot;
    $id = (string) $status['id'];
    $packDir = rtrim((string) $settings['path'], '/\\') . '/packs/' . $settings['wilayah'] . '/' . $id;
    $contentFile = $packDir . '/content.json';
    $content = is_file($contentFile) ? json_decode((string) file_get_contents($contentFile), true) : [];
    $content = is_array($content) ? $content : [];
    $packI18nFile = $packDir . '/i18n.json';
    $packI18n = is_file($packI18nFile) ? json_decode((string) file_get_contents($packI18nFile), true) : [];
    $packI18n = is_array($packI18n) ? $packI18n : [];
    $region = is_array($content['REGION'] ?? null) ? $content['REGION'] : [];
    $i18n = is_array($region['i18n'] ?? null) ? $region['i18n'] : [];

    $baseName = trim((string) ($region['name'] ?? $region['place'] ?? ''));
    $baseAbout = trim((string) ($region['about']['text'] ?? ''));
    $checks = [
        $baseName !== '',
        trim((string) ($region['type'] ?? '')) !== '',
        isset($region['center']['lat']) && is_numeric($region['center']['lat']),
        isset($region['center']['lng']) && is_numeric($region['center']['lng']),
        $baseAbout !== '',
        trim((string) ($region['hero'] ?? '')) !== '',
    ];
    foreach (array_keys(cmsLanguages()) as $code) {
        $langKey = $code === 'cn' ? 'zh' : $code;
        $dict = is_array($packI18n[$langKey] ?? null) ? $packI18n[$langKey] : [];
        // Dukung skema lama (REGION.i18n) sekaligus skema aktif Smart Kit (berkas i18n.json per lokasi).
        $hasName = trim((string) ($i18n[$code]['name'] ?? '')) !== ''
            || ($code === 'id' ? $baseName !== '' : count($dict) > 0);
        $hasWelcome = trim((string) ($i18n[$code]['welcomeText'] ?? '')) !== ''
            || ($code === 'id' ? $baseAbout !== '' : ($baseAbout !== '' && (isset($dict[$baseAbout]) || count($dict) >= 10)));
        $checks[] = $hasName;
        $checks[] = $hasWelcome;
    }
    $complete = count(array_filter($checks));
    $score = $checks === [] ? 0 : (int) round(($complete / count($checks)) * 100);
    $type = trim((string) ($region['type'] ?? '')) ?: 'umum';
    $typeLabels = ['pantai' => 'Pantai', 'pura' => 'Pura & budaya', 'alam' => 'Alam', 'atraksi' => 'Atraksi', 'umum' => 'Umum'];
    $name = trim((string) ($region['name'] ?? '')) ?: humanizeLocationId($id);
    $path = (string) ($tour['path'] ?? $status['path'] ?? $id);
    // jumlah panorama = node <userdata nodeid> di pano.xml (bukan hasil bundle), agar lokasi belum dibangun tetap terhitung
    $panoramas = 0;
    $panoFile = $projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, $path) . '/pano.xml';
    if (is_file($panoFile)) $panoramas = preg_match_all('/<userdata\s+[^>]*\bnodeid="[^"]+"/i', (string) file_get_contents($panoFile));

    return [
        'id' => $id, 'name' => $name, 'path' => $path, 'score' => $score,
        'panoramas' => $panoramas,
        'data_complete' => $score === 100, 'bundle_built' => !empty($status['pack']['exists']),
        'implemented' => !empty($status['applied']), 'category' => $type,
        'category_label' => $typeLabels[$type] ?? humanizeLocationId($type),
        'local_url' => projectUrl(trim($path, '/') . '/'),
        'deploy_url' => rtrim((string) ($activeProject['deploy_url'] ?? ''), '/') . '/' . $id,
        'search_text' => cmsSearchText($id, $name, $type, $content),
    ];
}

// Smart Hub dan Optimasi Loading tidak memerlukan database CMS: project tanpa assets CMS (mis. Semarang) tetap dapat membukanya tanpa galat.
$cmsRuntimeReady = projectAssetsValid($assetsBaseRoot);
// Project tanpa runtime CMS (assets/global-database.js) hanya dapat memakai tab yang tidak membutuhkannya; sisanya dialihkan ke AI Guide Hub.
if (!$cmsRuntimeReady && !in_array((string) ($_GET['tab'] ?? ''), ['smart', 'loading', 'aihub', 'inspector', 'versions'], true)) $_GET['tab'] = 'aihub';
$lightTab = in_array((string) ($_GET['tab'] ?? ''), ['smart', 'loading', 'aihub', 'inspector', 'versions'], true) && !$cmsRuntimeReady;
try {
    if ($lightTab) {
        $database = []; $languageRegistry = []; $config = ['base_url' => '', 'links' => []]; $oiDatabase = []; $customCss = '';
        $detectedTours = scanTourDirectories($projectRoot);
    } else {
    $database = readJsObject($databaseFile, 'GLOBAL_DATABASE');
    $languageRegistry = languageRegistry($projectRoot);
    $config = readJsObject($configFile, 'GLOBAL_LINK_CONFIG');
    $oiDatabase = readJsObject($oiDatabaseFile, 'TourDatabase');
    $customCss = file_get_contents($customCssFile);
    if ($customCss === false) throw new RuntimeException('Tidak dapat membaca custom.css.');
    $detectedTours = scanTourDirectories($projectRoot);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        $payload = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        if (!hash_equals($_SESSION['cms_csrf'], (string) ($payload['csrf'] ?? ''))) throw new RuntimeException('Sesi formulir tidak valid.');
        $locationId = cleanKey((string) ($payload['id_lokasi'] ?? ''));
        if ($locationId === '' || !isset($database[$locationId])) throw new RuntimeException('Lokasi Object Informasi tidak valid.');
        if (!is_array($payload['records'] ?? null)) throw new RuntimeException('Data Object Informasi tidak valid.');
        if (($payload['action'] ?? '') === 'oi_scan') {   // tombol "Load Objek Info": pin mana yang hilang dari pano.xml dan dari mana posisinya bisa dimuat (tidak menulis apa pun)
            if (!isset($detectedTours[$locationId])) throw new RuntimeException('Lokasi ini belum punya folder tur.');
            $scan = oiRestoreScanTour($projectRoot, $detectedTours[$locationId], $activeProject, $locationId, array_values($payload['records']), is_array($payload['webElements'] ?? null) ? array_values($payload['webElements']) : null);
            echo json_encode(['success' => true] + $scan, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        $keys = []; $cleanRecords = [];
        foreach ($payload['records'] as $index => $record) {
            $routeKey = cleanKey((string) ($record['route_key'] ?? ''));
            if ($routeKey === '' || isset($keys[$routeKey])) throw new RuntimeException('Route key object #' . ($index + 1) . ' kosong atau duplikat.');
            $keys[$routeKey] = true; $labels = [];
            foreach (cmsLanguages() as $code => $label) $labels[$code] = trim((string) ($record['labelTeks'][$code] ?? ''));
            $cleanRecord = ['route_key' => $routeKey, 'infoID' => oiCleanInfoId((string) ($record['infoID'] ?? '')), 'nodeID' => trim((string) ($record['nodeID'] ?? '')), 'targetID' => trim((string) ($record['targetID'] ?? '')), 'category' => trim((string) ($record['category'] ?? 'umum')), 'arah' => trim((string) ($record['arah'] ?? 'luruskanan')), 'versi' => '1', 'ukuran' => trim((string) ($record['ukuran'] ?? '500px')), 'labelTeks' => $labels, 'isActive' => (bool) ($record['isActive'] ?? true), 'title' => trim((string) ($record['title'] ?? ''))];
            // `dimensi` = panah ukuran (tinggi/lebar) yang digambar tur; tak ada di form CMS, jadi dibawa apa adanya agar tidak terbuang saat simpan
            if (is_array($record['dimensi'] ?? null) && $record['dimensi'] !== []) $cleanRecord['dimensi'] = $record['dimensi'];
            // `konten` = isi popup objek dari Smart Hub (per bahasa: title, sub, desc, kv[l,v]); tampil langsung tanpa iframe webview
            if (is_array($record['konten'] ?? null)) {
                $konten = [];
                foreach ($record['konten'] as $langCode => $block) {
                    if ($langCode === 'meta' && is_array($block)) {
                        $konten['meta'] = ['pin' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($block['pin'] ?? '')), 'scene' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($block['scene'] ?? '')), 'ico' => preg_replace('/[^a-z0-9_-]/i', '', (string) ($block['ico'] ?? 'info')), 'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($block['color'] ?? '')) ? (string) $block['color'] : '#1a82d8'];
                        // foto kartu (relatif terhadap assets/objek-info/); hanya karakter aman, tanpa '..'
                        if (preg_match('#^[A-Za-z0-9._/-]{1,200}$#', (string) ($block['img'] ?? '')) && !str_contains((string) $block['img'], '..')) $konten['meta']['img'] = (string) $block['img'];
                        continue;
                    }
                    if (!is_array($block) || !preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', (string) $langCode)) continue;
                    $kv = [];
                    foreach (array_slice((array) ($block['kv'] ?? []), 0, 12) as $row) if (is_array($row) && trim((string) ($row['l'] ?? '')) !== '') $kv[] = ['l' => mb_substr(trim((string) $row['l']), 0, 80), 'v' => mb_substr(trim((string) ($row['v'] ?? '')), 0, 160)];
                    $konten[$langCode] = ['title' => mb_substr(trim((string) ($block['title'] ?? '')), 0, 160), 'sub' => mb_substr(trim((string) ($block['sub'] ?? '')), 0, 240), 'desc' => mb_substr(trim((string) ($block['desc'] ?? '')), 0, 2000), 'kv' => $kv];
                    // video (autoplay di atas kartu) & audio narasi: tak ada di form CMS, dibawa apa adanya (hanya URL http(s) atau path relatif aman)
                    foreach (['video', 'audio'] as $mediaKey) { $mediaUrl = trim((string) ($block[$mediaKey] ?? '')); if ($mediaUrl !== '' && strlen($mediaUrl) <= 500 && preg_match('#^(https?://[^\s"<>]+|[A-Za-z0-9._/%-]+)$#', $mediaUrl) && !str_contains($mediaUrl, '..')) $konten[$langCode][$mediaKey] = $mediaUrl; }
                }
                if ($konten) $cleanRecord['konten'] = $konten;
            }
            $cleanRecords[] = $cleanRecord;
        }
        $webElementCount = null;
        if (array_key_exists('webElements', $payload)) {
            if (!isset($detectedTours[$locationId]) || !is_array($payload['webElements'])) throw new RuntimeException('Data editor panorama tidak valid.');
            $hotspots=is_array($payload['hotspots']??null)?$payload['hotspots']:[];
            $oiTourDir = $projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $detectedTours[$locationId]['path']);
            $oiBeforeKeys = array_keys(oiRestoreParseElements((string) @file_get_contents($oiTourDir . '/pano.xml')));   // pin di pano.xml SEBELUM simpan (untuk membedakan pin yang dihapus dari pin yang hilang karena export ulang)
            $hsBeforeByKey = [];   // posisi hotspot di pano.xml SEBELUM simpan: hanya yang benar-benar digeser di editor ini yang dicatat untuk tombol "Load Hotspot" (Audit)
            foreach (readTourHotspotPositions($projectRoot, $detectedTours[$locationId]) as $hsBefore) $hsBeforeByKey[$hsBefore['panoNodeId'] . '|' . $hsBefore['id']] = $hsBefore;
            $webElementCount = saveTourWebElements($projectRoot, $detectedTours[$locationId], $payload['webElements'], $hotspots, is_array($payload['removedWebElements'] ?? null) ? $payload['removedWebElements'] : []);
            try {   // catat posisi hotspot yang digeser, supaya bisa dimuat lagi lewat "Load Hotspot" bila pano.xml tertimpa export ulang Pano2VR
                $hsMoved = [];
                foreach ($hotspots as $hsItem) {
                    if (!is_array($hsItem)) continue;
                    $hsKey = trim((string) ($hsItem['panoNodeId'] ?? '')) . '|' . trim((string) ($hsItem['id'] ?? ''));
                    $hsOld = $hsBeforeByKey[$hsKey] ?? null;
                    if ($hsOld === null) continue;
                    $hsPan = (float) ($hsItem['pan'] ?? 0); $hsTilt = (float) ($hsItem['tilt'] ?? 0);
                    if (hlAngleDiff((float) $hsOld['pan'], $hsPan) > 0.0005 || abs((float) $hsOld['tilt'] - $hsTilt) > 0.0005) $hsMoved[$hsKey] = ['pan' => $hsPan, 'tilt' => $hsTilt, 'ref' => (string) $hsOld['url']];
                }
                if ($hsMoved !== []) hlRemember($oiTourDir, $hsMoved);
            } catch (Throwable) { /* mencatat memori tidak boleh membatalkan simpan */ }
            try {   // ingat posisi pin supaya bisa dimuat lagi lewat "Load Objek Info" bila pano.xml tertimpa export ulang Pano2VR
                $oiPublicByPano = [];
                foreach (readPanoramaNodes($projectRoot, $detectedTours[$locationId]) as $oiNode) $oiPublicByPano[strtolower((string) $oiNode['nodeId'])] = (string) $oiNode['value'];
                oiRestoreMemoryRemember($oiTourDir, $oiBeforeKeys, readTourWebElements($projectRoot, $detectedTours[$locationId]), $oiPublicByPano);   // isi pano.xml setelah simpan (pin yang dibiarkan ikut tercatat)
            } catch (Throwable) { /* mencatat memori tidak boleh membatalkan simpan */ }
        }
        $oiDatabase[$locationId] = $cleanRecords;
        replaceJsObject($oiDatabaseFile, 'TourDatabase', $oiDatabase);
        try { bumpMainLoaderVersion($projectRoot, $detectedTours[$locationId] ?? null); } catch (Throwable) { /* tidak fatal */ }
        $message = count($cleanRecords) . ' object berhasil disimpan.' . ($webElementCount !== null ? ' ' . $webElementCount . ' WebElement dan ' . count($hotspots ?? []) . ' hotspot diperbarui di pano.xml.' : '');
        // status kelengkapan terbaru lokasi ini (indikator di sidebar & tab ikut diperbarui tanpa memuat ulang halaman)
        $freshStatus = null;
        try { if (isset($detectedTours[$locationId])) $freshStatus = locationFreshStatus($projectRoot, $locationId, $detectedTours[$locationId], (array) ($database[$locationId] ?? []), $cleanRecords); } catch (Throwable) { /* indikator tetap diperbarui saat halaman dimuat ulang */ }
        echo json_encode(['success' => true, 'message' => $message, 'status' => $freshStatus], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['cms_csrf'], (string) ($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        }

        $action = (string) ($_POST['action'] ?? 'save_location');
        // tindakan yang memengaruhi seluruh lokasi / keamanan: khusus admin
        if (in_array($action, ['remove_language', 'add_language', 'update_skin_template', 'select_skin_template', 'sync_skin', 'save_custom_css', 'delete', 'save_config'], true)) cmsRequireAdmin('Tindakan "' . $action . '"');
        $originalId = cleanKey((string) ($_POST['original_id'] ?? ''));

        if ($action === 'oi_safe') {
            $locationId = cleanKey((string) ($_POST['id_lokasi'] ?? ''));
            if (!isset($detectedTours[$locationId])) throw new RuntimeException('Lokasi tidak ditemukan.');
            oiSafeSet($locationId, ($_POST['safe'] ?? '') === '1');
            $status = locationFreshStatus($projectRoot, $locationId, $detectedTours[$locationId], (array) ($database[$locationId] ?? []), (array) ($oiDatabase[$locationId] ?? []));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'message' => $status['oiSafe'] ? 'Object Informasi ditandai aman.' : 'Tanda aman dicabut.', 'status' => $status], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        if ($action === 'remove_language') {
            $code = strtolower(cleanKey((string) ($_POST['language_code'] ?? '')));
            if ($code === 'id') throw new RuntimeException('Bahasa Indonesia adalah bahasa sumber dan tidak dapat dihapus.');
            if (!isset($languageRegistry[$code])) throw new RuntimeException('Bahasa yang akan dihapus tidak ditemukan.');
            $removedLabel = (string) $languageRegistry[$code]['label'];
            $result = removeProjectLanguage($projectRoot, $code, $languageRegistry[$code]);
            unset($languageRegistry[$code]); writeLanguageRegistry($projectRoot, $languageRegistry);
            synchronizeProjectLanguages($projectRoot, $languageRegistry);
            $_SESSION['cms_flash'] = 'Bahasa ' . $removedLabel . ' dihapus dari database, ' . $result['pano'] . ' pano.xml, dan ' . $result['skin'] . ' skin.js. File audio lama tetap disimpan.';
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=languages'); exit;
        } elseif ($action === 'add_language') {
            $code = strtolower(cleanKey((string) ($_POST['language_code'] ?? '')));
            $panoCode = trim((string) ($_POST['pano_code'] ?? ''));
            $audioCode = strtoupper(cleanKey((string) ($_POST['audio_code'] ?? '')));
            if (!preg_match('/^[a-z]{2,3}$/', $code)) throw new RuntimeException('Kode internal harus 2–3 huruf kecil, misalnya ko.');
            if (!preg_match('/^[a-z]{2,3}(?:-[A-Z]{2})?$/', $panoCode)) throw new RuntimeException('Kode Pano2VR tidak valid, misalnya ko-KR.');
            if (!preg_match('/^[A-Z]{2,4}$/', $audioCode)) throw new RuntimeException('Kode audio harus 2–4 huruf, misalnya KR.');
            if (isset($languageRegistry[$code])) throw new RuntimeException('Bahasa dengan kode ' . $code . ' sudah tersedia.');
            $language = ['code' => $code, 'label' => trim((string) ($_POST['language_label'] ?? '')), 'nativeLabel' => trim((string) ($_POST['native_label'] ?? '')), 'flag' => trim((string) ($_POST['language_flag'] ?? '🌐')), 'pano' => $panoCode, 'translate' => trim((string) ($_POST['translate_code'] ?? $code)), 'webview' => trim((string) ($_POST['webview_code'] ?? $code)), 'audio' => $audioCode, 'direction' => 'ltr'];
            if ($language['label'] === '' || $language['nativeLabel'] === '') throw new RuntimeException('Nama bahasa dan nama asli wajib diisi.');
            $result = addProjectLanguage($projectRoot, $language);
            unset($language['code']); $languageRegistry[$code] = $language; writeLanguageRegistry($projectRoot, $languageRegistry);
            synchronizeProjectLanguages($projectRoot, $languageRegistry);
            $translationResult = autoTranslateProjectLanguage($projectRoot, $language);
            $_SESSION['cms_flash'] = 'Bahasa ' . $language['label'] . ' ditambahkan ke ' . $result['locations'] . ' lokasi, ' . $result['pano'] . ' pano.xml, dan ' . $result['skin'] . ' skin.js. Auto Translate mengisi ' . $translationResult['texts'] . ' teks Pano2VR.';
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=languages'); exit;
        } elseif ($action === 'update_skin_template') {
            $modularSkinDirectory = $assetsBaseRoot . '/jkt';
            if (!is_file($modularSkinDirectory . '/jakarta-skin.html') || !is_file($modularSkinDirectory . '/jakarta-skin-loader.js')) throw new RuntimeException('Paket skin modular assets/jkt tidak lengkap.');
            if (!is_dir($skinTemplateDirectory) && !mkdir($skinTemplateDirectory, 0775, true) && !is_dir($skinTemplateDirectory)) throw new RuntimeException('Folder penyimpanan template gagal dibuat.');
            file_put_contents($skinTemplateDirectory . '/updated-at.txt', date(DATE_ATOM), LOCK_EX);
            $_SESSION['cms_flash'] = 'Paket skin modular assets/jkt berhasil divalidasi sebagai template aktif.';
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=skin');
            exit;
        } elseif ($action === 'select_skin_template') {
            $templateId = (string) ($_POST['skin_template'] ?? '');
            updateProjectSkinTemplate((string) $activeProject['id'], $templateId);
            $_SESSION['cms_flash'] = 'Template skin ' . skinTemplateGet($templateId)['name'] . ' dipilih untuk project ini.';
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=skin');
            exit;
        } elseif ($action === 'sync_skin') {
            // sumber skin = folder skin-templates/<id> (lihat skin-templates/README.md), bukan lokasi tertentu
            $templateId = (string) ($_POST['skin_template'] ?? '') ?: $activeSkinTemplateId;
            if ($templateId === '') throw new RuntimeException('Pilih template skin terlebih dahulu.');
            $template = skinTemplateGet($templateId);
            $requestedTargets = array_values(array_filter(array_map('strval', (array) ($_POST['skin_targets'] ?? [])), static fn(string $id): bool => $id !== ''));
            foreach ($requestedTargets as $requestedId) if (!isset($detectedTours[$requestedId])) throw new RuntimeException('Lokasi "' . $requestedId . '" tidak ditemukan di project ini.');
            if ($requestedTargets === []) throw new RuntimeException('Centang minimal satu lokasi yang akan memakai template.');
            $targets = $requestedTargets;
            $synced = 0; $loaders = 0; $failed = [];
            foreach ($targets as $targetId) {
                $targetDirectory = $projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, $detectedTours[$targetId]['path']);
                try {
                    $applied = applySkinTemplate($template, $projectRoot, $targetDirectory, $targetId);
                    if (!empty($applied['index'])) $loaders++;
                    $synced++;
                } catch (Throwable $targetError) {
                    $failed[] = $targetId . ': ' . $targetError->getMessage();
                }
            }
            $_SESSION['cms_flash'] = $synced . ' lokasi berhasil memakai skin.js dari template ' . $template['name'] . '.' . ($loaders > 0 ? ' index.html dirapikan (pemuat dipasang / tag lama dihapus) di ' . $loaders . ' lokasi.' : '') . ' File lama telah dicadangkan ke .skin-backups.' . ($failed !== [] ? ' Gagal (' . count($failed) . '): ' . implode(' | ', $failed) : '');
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=skin');
            exit;
        } elseif ($action === 'save_custom_css') {
            $submittedCss = (string) ($_POST['custom_css'] ?? '');
            if (str_contains($submittedCss, "\0")) {
                throw new RuntimeException('Isi Custom CSS tidak valid.');
            }
            if (file_put_contents($customCssFile, $submittedCss, LOCK_EX) === false) {
                throw new RuntimeException('Custom CSS gagal disimpan. Periksa izin file assets/custom.css.');
            }
            $_SESSION['cms_flash'] = 'Custom CSS berhasil disimpan.';
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=custom');
            exit;
        } elseif ($action === 'delete') {
            if ($originalId === '' || !isset($database[$originalId])) {
                throw new RuntimeException('Lokasi yang akan dihapus tidak ditemukan.');
            }
            unset($database[$originalId]);
            replaceJsObject($databaseFile, 'GLOBAL_DATABASE', $database);
            $_SESSION['cms_flash'] = 'Lokasi berhasil dihapus.';
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=lokasi');
            exit;
        } elseif ($action === 'save_location') {
            $id = cleanKey((string) ($_POST['id_lokasi'] ?? ''));
            if ($id === '') {
                throw new RuntimeException('ID lokasi wajib diisi dengan huruf, angka, tanda hubung, atau garis bawah.');
            }
            // ID diganti: folder tur dan semua data yang memakai ID ikut dipindah (includes/location-rename.php); bila tidak bisa, data disimpan dengan ID lama
            $renameResult = null; $renameBlocked = '';
            if ($originalId !== '' && $originalId !== $id) {
                if (isset($detectedTours[$id]) && strcasecmp($id, $originalId) !== 0) $renameBlocked = 'folder tur "' . $id . '" sudah ada untuk lokasi lain';
                elseif (isset($database[$id]) && !isset($detectedTours[$originalId])) $renameBlocked = 'ID "' . $id . '" sudah dipakai lokasi lain';
                elseif (isset($detectedTours[$originalId])) {
                    require_once __DIR__ . '/includes/location-rename.php';
                    try {
                        $renameResult = locRename(['projectRoot' => $projectRoot, 'assetsBaseRoot' => $assetsBaseRoot, 'assetsRoot' => $assetsRoot, 'project' => $activeProject, 'tourPath' => (string) $detectedTours[$originalId]['path']], $originalId, $id);
                        $detectedTours = scanTourDirectories($projectRoot);
                        cmsAudit('lokasi.ganti_id', ['project' => (string) $activeProject['id'], 'dari' => $originalId, 'ke' => $id, 'dipindah' => $renameResult['done'], 'peringatan' => $renameResult['warnings']]);
                    } catch (LocRenameBlocked $renameError) { $renameBlocked = $renameError->getMessage(); }
                }
                if ($renameBlocked !== '') $id = $originalId;
                else unset($database[$originalId]);
            }

            $languageData = [];
            foreach (cmsLanguages() as $code => $label) {
                $languageData[$code] = [
                    'lokasi' => trim((string) ($_POST['lokasi'][$code] ?? '')),
                    'welcomeText' => trim((string) ($_POST['welcomeText'][$code] ?? '')),
                ];
            }

            $database[$id] = [
                'id_lokasi' => $id,
                'drone' => trim((string) ($_POST['drone'] ?? '')),
                'drone_pan' => round((float) ($_POST['drone_pan'] ?? 0), 2),
                'drone_tilt' => round((float) ($_POST['drone_tilt'] ?? 0), 2),
                'drone_fov' => max(1, min(179, round((float) ($_POST['drone_fov'] ?? 70), 2))),
                'has_drone' => isset($_POST['has_drone']) && $_POST['has_drone'] === '1',
                'bahasa' => $languageData,
            ];
            replaceJsObject($databaseFile, 'GLOBAL_DATABASE', $database);
            try { bumpMainLoaderVersion($projectRoot, $detectedTours[$id] ?? null); } catch (Throwable) { /* tidak fatal */ }
            $droneHotspots = 0; $startChanged = false; $applyErrors = [];
            try { $droneHotspots = syncDroneHotspots($projectRoot, $detectedTours[$id] ?? null, $database[$id]); } catch (Throwable $droneError) { $applyErrors[] = 'arah drone belum diterapkan ke pano.xml: ' . $droneError->getMessage(); }
            // Panorama awal ditulis ke pano.xml hanya bila pengguna memang mengubahnya lewat pemilih (start_dirty), supaya menyimpan data lain tidak menimpa pano.xml yang berubah di tempat lain.
            if (($_POST['start_dirty'] ?? '') === '1' && trim((string) ($_POST['start_node'] ?? '')) !== '') {
                try {
                    $startChanged = applyTourStart($projectRoot, $detectedTours[$id] ?? null, ['node' => trim((string) $_POST['start_node']), 'pan' => (float) ($_POST['start_pan'] ?? 0), 'tilt' => (float) ($_POST['start_tilt'] ?? 0), 'fov' => (float) ($_POST['start_fov'] ?? 70)]);
                } catch (Throwable $startError) { $applyErrors[] = 'panorama awal belum diterapkan ke pano.xml: ' . $startError->getMessage(); }
            }
            $_SESSION['cms_flash'] = $applyErrors === []
                ? 'Data lokasi berhasil disimpan.' . ($droneHotspots > 0 ? ' Arah pandang drone juga diterapkan ke ' . $droneHotspots . ' hotspot drone di pano.xml.' : '') . ($startChanged ? ' Panorama awal tur juga diperbarui di pano.xml.' : '')
                : 'Data lokasi disimpan, tetapi ' . implode('; ', $applyErrors);
            if ($renameResult !== null) {
                $_SESSION['cms_flash'] .= ' ID diganti dari "' . $originalId . '" ke "' . $id . '"; ikut dipindah: ' . implode(', ', $renameResult['summary'] ?? $renameResult['done']) . '. Alamat tur sekarang /' . $renameResult['tourPath'] . '/.'
                    . ($renameResult['warnings'] !== [] ? ' Perlu dicek: ' . implode('; ', $renameResult['warnings']) . '.' : '')
                    . ($renameResult['manual'] !== [] ? ' ' . implode(' ', $renameResult['manual']) : '');
            } elseif ($renameBlocked !== '') {
                $_SESSION['cms_flash'] .= ' ID belum diganti (' . $renameBlocked . '), jadi data disimpan dengan ID "' . $id . '".';
            }
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=lokasi&lokasi=' . rawurlencode($id));
            exit;
        } elseif ($action === 'save_config') {
            $baseUrl = filter_var(trim((string) ($_POST['base_url'] ?? '')), FILTER_VALIDATE_URL);
            if ($baseUrl === false || !in_array(parse_url($baseUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
                throw new RuntimeException('Base URL harus berupa URL HTTP/HTTPS yang valid.');
            }
            $config['base_url'] = rtrim($baseUrl, '/');

            $submittedLinks = (array) ($_POST['links'] ?? []);
            if (count($submittedLinks) > 50) throw new RuntimeException('Jumlah endpoint maksimal 50.');
            $cleanLinks = [];
            foreach ($submittedLinks as $submittedName => $link) {
                $name = cleanKey((string) $submittedName);
                $page = cleanKey((string) ($link['page'] ?? ''));
                $param = cleanKey((string) ($link['param'] ?? ''));
                $label = trim(strip_tags((string) ($link['label'] ?? humanizeLocationId($name))));
                if ($page === '' || $param === '') {
                    throw new RuntimeException('Nama halaman dan parameter link tidak boleh kosong.');
                }
                if ($name === '' || isset($cleanLinks[$name])) throw new RuntimeException('Nama variabel endpoint kosong atau duplikat.');
                $cleanLinks[$name] = ['page' => $page, 'param' => $param, 'label' => $label !== '' ? $label : humanizeLocationId($name)];
            }
            $config['links'] = $cleanLinks;

            $submittedCategories = (array) ($_POST['categories'] ?? []);
            $cleanCategories = [];
            foreach ($submittedCategories as $category) {
                $label = trim(strip_tags((string) $category));
                $slug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $label), '-'));
                if ($slug !== '' && $label !== '') $cleanCategories[$slug] = $label;
            }
            updateProjectCategories((string) $activeProject['id'], $cleanCategories);

            replaceJsObject($configFile, 'GLOBAL_LINK_CONFIG', $config);
            $_SESSION['cms_flash'] = 'Konfigurasi global berhasil disimpan.';
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?tab=config');
            exit;
        }
    }

    $message = (string) ($_SESSION['cms_flash'] ?? '');
    unset($_SESSION['cms_flash']);
} catch (Throwable $exception) {
    $error = $exception->getMessage();
    $database = $database ?? [];
    $config = $config ?? ['base_url' => '', 'links' => []];
    $languageRegistry = $languageRegistry ?? [];
    $detectedTours = $detectedTours ?? [];
    $oiDatabase = $oiDatabase ?? [];
    $customCss = $customCss ?? '';
}

// Lingkup lokasi: project yang punya lokasi baru bisa menampilkan semua lokasi atau hanya lokasi baru.
// Daftarnya dari new-locations.json (ikut di-commit, kunci = skin_template atau nama folder project) digabung dengan "new_locations" di projects.json (lokal).
// Pilihan disimpan per project di sesi (?scope=baru|semua) dan menyaring daftar Lokasi, Dashboard, dan Inventaris.
$newLocationsShared = json_decode((string) @file_get_contents(__DIR__ . '/new-locations.json'), true);
$newLocationsKey = (string) (($activeProject['skin_template'] ?? '') ?: basename(str_replace('\\', '/', (string) ($activeProject['path'] ?? ''))));
$newLocationIds = array_values(array_unique(array_filter(array_map(static fn($v) => cleanKey((string) $v), array_merge(
    is_array($newLocationsShared[$newLocationsKey] ?? null) ? $newLocationsShared[$newLocationsKey] : [],
    (array) ($activeProject['new_locations'] ?? [])
)))));
$locationScope = 'semua';
if ($newLocationIds !== []) {
    if (isset($_GET['scope']) && in_array($_GET['scope'], ['baru', 'semua'], true)) $_SESSION['cms_loc_scope'][(string) ($activeProject['id'] ?? '')] = $_GET['scope'];
    $locationScope = (string) ($_SESSION['cms_loc_scope'][(string) ($activeProject['id'] ?? '')] ?? 'semua');
    $totalToursAll = count($detectedTours);
    $allTourIds = array_map('strval', array_keys($detectedTours));   // semua lokasi sebelum disaring, untuk hitungan Video 360 "semua / lokasi baru"
    if ($locationScope === 'baru') $detectedTours = array_intersect_key($detectedTours, array_flip($newLocationIds));
}
$selectedId = cleanKey((string) ($_GET['lokasi'] ?? array_key_first($detectedTours) ?? array_key_first($database) ?? ''));
$requestedTab = (string) ($_GET['tab'] ?? 'dashboard');
$activeTab = in_array($requestedTab, ['dashboard', 'inventaris', 'translations', 'lokasi', 'languages', 'custom', 'skin', 'object', 'urlloc', 'kalibrasi', 'panorama', 'terjemahan', 'voice', 'video', 'video360', 'audit', 'smart', 'aihub', 'inspector', 'loading', 'dsd', 'versions', 'aihotspot'], true) ? $requestedTab : 'dashboard';
/* Panorama Editor (dulu Audit) dan Terjemahan = satu render Audit dengan tampilan berbeda; URL Lokasi ikut menjadi sub-tab Panorama Editor.
   $locTab = tab lokasi yang disorot di navigasi; $auditView = sub-tab yang terbuka:
     live = Editor Panorama (tur asli), list = Daftar Panorama & Hotspot (pano.xml), url = Daftar URL Lokasi, translation = Terjemahan (tab sendiri).
   ?tab=panorama -> live, ?tab=audit -> list (tautan lama: daftar/masalah/Load Hotspot), ?tab=urlloc -> url, ?tab=terjemahan -> translation. */
$locTab = $activeTab;
$auditView = '';
if (in_array($activeTab, ['audit', 'panorama', 'urlloc', 'terjemahan'], true)) {
    $auditWant = (string) ($_GET['view'] ?? '');
    $auditView = match ($activeTab) {
        'terjemahan' => 'translation',
        'urlloc' => 'url',
        default => in_array($auditWant, ['live', 'list', 'url'], true) ? $auditWant : (isset($_GET['open']) || $activeTab === 'audit' ? 'list' : 'live'),
    };
    $locTab = $activeTab === 'terjemahan' ? 'terjemahan' : 'panorama';
    $activeTab = 'audit';
}
$smartHubState = null;
if ($activeTab === 'smart') {
    // Smart Hub: integrasi Smart Kit untuk wilayah project aktif (lihat smart-hub.php)
    if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
    require_once __DIR__ . '/smart-hub.php';
    try { $smartHubState = shState($activeProject); } catch (Throwable $smartError) { $error = $smartError->getMessage(); }
}
$aiHubState = null;
if ($activeTab === 'aihub') {
    // AI Guide Hub: penghubung CMS ↔ Hub untuk wilayah project aktif (lihat ai-hub.php)
    if (!defined('AI_HUB_INCLUDE_ONLY')) define('AI_HUB_INCLUDE_ONLY', true);
    require_once __DIR__ . '/ai-hub.php';
    try { $aiHubState = ahState($activeProject); } catch (Throwable $aiHubError) { $error = $aiHubError->getMessage(); }
}
$inspectorState = null;
if ($activeTab === 'inspector') {
    // VT Inspector: skor, temuan, dan scan statis per tur untuk project aktif (lihat inspector-hub.php)
    if (!defined('INSPECTOR_HUB_INCLUDE_ONLY')) define('INSPECTOR_HUB_INCLUDE_ONLY', true);
    require_once __DIR__ . '/inspector-hub.php';
    try { $inspectorState = ivState($activeProject); } catch (Throwable $inspectorError) { $error = $inspectorError->getMessage(); }
}
$selected = $database[$selectedId] ?? [
    'id_lokasi' => $selectedId === 'baru' ? '' : $selectedId,
    'drone' => '',
    'drone_pan' => 0,
    'drone_tilt' => 0,
    'drone_fov' => 70,
    'has_drone' => false,
    'category' => 'uncategorized',
    'bahasa' => [
        'id' => ['lokasi' => $selectedId === 'baru' ? '' : humanizeLocationId($selectedId), 'welcomeText' => ''],
    ],
];
// lokasi lama di database bisa belum punya kolom drone: isi bawaan agar form & pemilih panorama drone tidak memicu "Undefined array key"
$selected += ['drone' => '', 'drone_pan' => 0, 'drone_tilt' => 0, 'drone_fov' => 70, 'has_drone' => false];
$sidebarLocations = [];
foreach ($detectedTours as $id => $tour) {
    $sidebarLocations[$id] = $database[$id] ?? [
        'id_lokasi' => $id,
        'drone' => '',
        'has_drone' => false,
        'bahasa' => ['id' => ['lokasi' => humanizeLocationId($id), 'welcomeText' => '']],
    ];
}
uksort($sidebarLocations, 'strnatcasecmp');
$selectedPanoramas = isset($detectedTours[$selectedId]) ? readPanoramaNodes($projectRoot, $detectedTours[$selectedId]) : [];
// Nama panorama untuk pilihan/pratinjau: judul di pano.xml bila bermakna; bila kosong atau placeholder Pano2VR ("default1"), pakai "Nama scene" dari Smart Kit
// (packs/<wilayah>/<lokasi>/content.json › SCENE_NAMES, diisi di Smart Hub); bila tetap kosong, tampilan jatuh ke node ID. Hasilnya di kunci 'name'.
$smartSceneNames = [];
if ($selectedPanoramas !== [] && in_array($activeTab, ['object', 'kalibrasi', 'audit', 'panorama'], true)) {
    try {
        if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
        require_once __DIR__ . '/smart-hub.php';
        $kit = shSettings($activeProject);
        $kitContentFile = $kit['path'] . '/packs/' . $kit['wilayah'] . '/' . $selectedId . '/content.json';
        $kitContent = is_file($kitContentFile) ? json_decode((string) file_get_contents($kitContentFile), true) : null;
        foreach ((array) (is_array($kitContent) ? ($kitContent['SCENE_NAMES'] ?? []) : []) as $sceneKey => $sceneName) {
            if (is_string($sceneName) && trim($sceneName) !== '') $smartSceneNames[(string) $sceneKey] = trim($sceneName);
        }
    } catch (Throwable) { /* Smart Kit belum terhubung: nama jatuh ke node ID */ }
}
foreach ($selectedPanoramas as &$namedPanorama) {
    $panoTitle = trim((string) ($namedPanorama['title'] ?? ''));
    $namedPanorama['name'] = ($panoTitle !== '' && !preg_match('/^default\d*$/i', $panoTitle)) ? $panoTitle : (string) ($smartSceneNames[(string) $namedPanorama['nodeId']] ?? '');
}
unset($namedPanorama);
$selectedWebElements = isset($detectedTours[$selectedId]) ? readTourWebElements($projectRoot, $detectedTours[$selectedId]) : [];
$selectedHotspots = isset($detectedTours[$selectedId]) ? readTourHotspotPositions($projectRoot, $detectedTours[$selectedId]) : [];
$oiRestoreInitial = null;   // pin Objek Info aktif yang hilang dari pano.xml (mis. setelah export ulang): menyalakan lencana + pemberitahuan di tombol "Load Objek Info"
if ($activeTab === 'object' && isset($detectedTours[$selectedId]) && !empty($oiDatabase[$selectedId])) {
    try { $oiRestoreInitial = oiRestoreScanTour($projectRoot, $detectedTours[$selectedId], $activeProject, $selectedId, array_values((array) $oiDatabase[$selectedId]), $selectedWebElements); } catch (Throwable) { $oiRestoreInitial = null; }
}
if ($activeTab === 'object' && isset($detectedTours[$selectedId]) && $selectedWebElements !== []) {   // ingat pin yang ada sekarang, supaya export ulang pertama pun tidak menghilangkannya
    try { oiRestoreMemorySync($projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $detectedTours[$selectedId]['path']), $selectedWebElements); } catch (Throwable) { /* mencatat memori tidak boleh mengganggu halaman */ }
}
$oiConfigContent = is_file($assetsRoot . '/oi-config.js') ? (string) file_get_contents($assetsRoot . '/oi-config.js') : '';
$oiPreviewBaseUrl = projectUrl('webview/objinfo/');   // halaman isi Objek Info: <alamat>/<info-id>?lang=id
$lokasiUrlState = null;   // Panorama Editor › URL Lokasi (dulu tab sendiri) + data lokasi terdekat untuk Editor Panorama (includes/lokasi-url.php)
if ($activeTab === 'audit' && $locTab === 'panorama') {
    require_once __DIR__ . '/includes/lokasi-url.php';
    $lokasiRecord = is_array($database[$selectedId] ?? null) ? $database[$selectedId] : [];
    $lokasiUrlState = [
        'db' => lokasiStoreRead($projectRoot, $assetsRoot),   // Daftar URL (lokasi-database.js) + hotspot tiap tur dari pano.xml-nya
        'tours' => array_values(array_map('strval', array_keys($detectedTours))),   // id lokasi yang punya tur lokal
        'selected' => $selectedId,
        'selectedName' => trim((string) ($lokasiRecord['bahasa']['id']['lokasi'] ?? '')),   // judul dari tab Data, dipakai bila lokasi ini belum ada di Daftar URL
        'tourBase' => isset($detectedTours[$selectedId]) ? projectUrl(trim((string) $detectedTours[$selectedId]['path'], '/') . '/') : '',
        'drone' => ['node' => (string) ($lokasiRecord['drone'] ?? ''), 'pan' => (float) ($lokasiRecord['drone_pan'] ?? 0), 'tilt' => (float) ($lokasiRecord['drone_tilt'] ?? 0), 'fov' => (float) ($lokasiRecord['drone_fov'] ?? 0)],
        'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''),
    ];
    try {   // tombol "Load Titik URL": periksa yang hilang, lalu ingat keadaan file sekarang sebagai salinan pemulihan (tidak pernah menimpa salinan yang lebih lengkap)
        $lokasiUrlState['restore'] = lokasiRestoreScan($projectRoot, $assetsRoot, $selectedId, $lokasiUrlState['db']);
        lokasiMemorySync($assetsRoot, $lokasiUrlState['db']);
    } catch (Throwable) { $lokasiUrlState['restore'] = null; }
}
$hiState = null;   // menu "AI Hotspot" (Inspeksi Penitikan): data diambil halaman lewat hotspot-inspect.php, di sini hanya alamat tur + csrf
if ($activeTab === 'aihotspot' && isset($detectedTours[$selectedId])) {
    $hiRecord = is_array($database[$selectedId] ?? null) ? $database[$selectedId] : [];
    $hiState = [
        'location' => $selectedId,
        'name' => trim((string) ($hiRecord['bahasa']['id']['lokasi'] ?? '')) ?: humanizeLocationId($selectedId),
        'tourBase' => projectUrl(trim((string) $detectedTours[$selectedId]['path'], '/') . '/'),
        'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''),
    ];
}
$hcalState = null;   // tab "Kalibrasi Hotspot": mesin ukur berjalan di browser (assets/js/hotspot-calibration*.js); di sini hanya alamat tur, jurnal urungkan, dan csrf (includes/hotspot-calibration.php)
if ($activeTab === 'kalibrasi' && isset($detectedTours[$selectedId])) {
    require_once __DIR__ . '/includes/hotspot-calibration.php';
    $hcalTourDir = $projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $detectedTours[$selectedId]['path']);
    $hcalRecord = is_array($database[$selectedId] ?? null) ? $database[$selectedId] : [];
    $hcalState = [
        'location' => $selectedId,
        'name' => trim((string) ($hcalRecord['bahasa']['id']['lokasi'] ?? '')) ?: humanizeLocationId($selectedId),
        'tourBase' => projectUrl(trim((string) $detectedTours[$selectedId]['path'], '/') . '/'),
        'undo' => hcJournalSummary($hcalTourDir),
        'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''),
    ];
}
// Panorama Kalibrasi punya tiga sub-tab: Hotspot bertabrakan (hcal), Blur privasi (pb), dan Posisi & ukuran hotspot (hlay).
// Pilihan terakhir diingat di sesi, supaya pindah lokasi di sidebar tetap di sub-tab yang sama.
$kalSub = 'hotspot';
if ($activeTab === 'kalibrasi') {
    $kalRequested = (string) ($_GET['kal'] ?? '');
    if (in_array($kalRequested, ['hotspot', 'blur', 'layout'], true)) $_SESSION['cms_kal_sub'] = $kalRequested;
    $kalSaved = (string) ($_SESSION['cms_kal_sub'] ?? 'hotspot');
    $kalSub = in_array($kalSaved, ['hotspot', 'blur', 'layout'], true) ? $kalSaved : 'hotspot';
}
$hlayState = null;
if ($activeTab === 'kalibrasi' && $kalSub === 'layout' && isset($detectedTours[$selectedId])) {
    require_once __DIR__ . '/includes/hotspot-connect.php';
    $hlayPano = $hcalTourDir . DIRECTORY_SEPARATOR . 'pano.xml';
    $hlaySkin = $hcalTourDir . DIRECTORY_SEPARATOR . 'skin.js';
    $hlayNodes = [];
    if (is_file($hlayPano)) {
        $hlayDom = new DOMDocument('1.0', 'UTF-8');
        if (@$hlayDom->load($hlayPano)) {
            $hlayGraph = hotspotConnectGraph($hlayDom, $hlaySkin, hotspotConnectSources($hlayPano));
            $hlayXp = new DOMXPath($hlayDom);
            $sizeMap = [];
            foreach ($hlayXp->query('//panorama[@id]/hotspots/hotspot[@id]') ?: [] as $hsEl) {
                if (!$hsEl instanceof DOMElement) continue;
                $nid = (string) $hsEl->parentNode->parentNode->getAttribute('id');
                $hid = (string) $hsEl->getAttribute('id');
                $can = panoHotspotCanSize($hsEl);
                $sz = $can ? panoHotspotSize($hsEl) : 100;
                $d3 = (float) $hsEl->getAttribute('distance3D');
                $sizeMap[$nid . '|' . $hid] = [
                    'canSize' => $can,
                    'size' => $sz,
                    'baseDist' => ($can && $d3 > 0) ? round($d3 * $sz / 100, 3) : 0,
                    'target' => trim($hsEl->getAttribute('target')),
                    'skin' => trim($hsEl->getAttribute('skinid')),
                ];
            }
            $startMap = [];
            foreach ($hlayXp->query('//panorama[@id]') ?: [] as $pEl) {
                if (!$pEl instanceof DOMElement) continue;
                $nid = (string) $pEl->getAttribute('id');
                $st = $hlayXp->query('./view/start', $pEl)?->item(0);
                if ($st instanceof DOMElement) {
                    $startMap[$nid] = [
                        'pan' => round((float) $st->getAttribute('pan'), 1),
                        'tilt' => round((float) $st->getAttribute('tilt'), 1),
                        'fov' => round((float) $st->getAttribute('fov'), 1),
                    ];
                }
            }
            foreach ($hlayGraph['nodes'] as $nid => $nd) {
                $links = [];
                foreach ($nd['links'] as $lk) {
                    $meta = $sizeMap[$nid . '|' . $lk['id']] ?? ['canSize' => false, 'size' => 100, 'baseDist' => 0, 'target' => '', 'skin' => ''];
                    $links[] = $lk + $meta;
                }
                $titleStr = (string) ($nd['title'] ?? '');
                $isAir = (bool) $nd['air'] || (bool) preg_match('/^((drone|udara)(?![a-z])|panorama\s+udara\b)/iu', $titleStr);
                $hlayNodes[$nid] = [
                    'id' => $nid,
                    'title' => $titleStr,
                    'file' => (string) ($nd['file'] ?? ''),
                    'lat' => $nd['lat'] !== '' && $nd['lat'] !== null ? (float) $nd['lat'] : null,
                    'lng' => $nd['lng'] !== '' && $nd['lng'] !== null ? (float) $nd['lng'] : null,
                    'north' => $nd['north'] !== '' && $nd['north'] !== null ? (float) $nd['north'] : null,
                    'air' => $isAir,
                    'height' => $nd['height'] !== null ? (float) $nd['height'] : null,
                    'start' => $startMap[$nid] ?? ['pan' => 0.0, 'tilt' => 0.0, 'fov' => 100.0],
                    'links' => $links,
                ];
            }
        }
    }
    $hlayState = [
        'location' => $selectedId,
        'name' => $hcalState['name'] ?? humanizeLocationId($selectedId),
        'tourBase' => $hcalState['tourBase'] ?? projectUrl(trim((string) $detectedTours[$selectedId]['path'], '/') . '/'),
        'undo' => hcJournalSummary($hcalTourDir, 'layout'),
        'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''),
        'nodes' => $hlayNodes,
    ];
}
$pbState = null;
if ($activeTab === 'kalibrasi' && $kalSub === 'blur' && isset($detectedTours[$selectedId])) {
    require_once __DIR__ . '/includes/panorama-blur.php';
    [$pbOk, $pbWhy] = pbAvailability();
    $pbState = [
        'location' => $selectedId,
        'name' => $hcalState['name'] ?? humanizeLocationId($selectedId),
        'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''),
        'available' => $pbOk,
        'reason' => $pbWhy,
        'panoramas' => array_map(static fn(array $p): array => ['node' => (string) $p['nodeId'], 'name' => (string) (($p['name'] ?? '') !== '' ? $p['name'] : ''), 'thumb' => (string) ($p['thumbnail'] ?? '')], $selectedPanoramas),
    ];
}
$videoOnlineBases = [];   // tab Video: alamat tur online (dari Daftar URL) sebagai cadangan pratinjau bila file video tidak ada di komputer ini (file besar tidak ikut git)
if ($activeTab === 'video') {
    try { require_once __DIR__ . '/includes/lokasi-url.php'; $videoOnlineBases = lokasiOnlineTourUrls(lokasiDbRead(lokasiDbFile($assetsRoot)), $selectedId); } catch (Throwable) { $videoOnlineBases = []; }
}
$auditId = $selectedId;
$auditResult = in_array($activeTab, ['audit', 'panorama'], true) && isset($detectedTours[$auditId]) ? auditTour($projectRoot, $detectedTours[$auditId]) : null;   // panorama = Editor Panorama (memakai state editor langsung di bawah)
$hotspotLiveState = null;   // Audit › Hotspot › "Edit di panorama": editor langsung di tur asli (assets/js/hotspot-live-editor.js); di sini hanya alamat tur, daftar panorama, jenis hotspot yang bisa ditambah, dan csrf
if ($auditResult !== null && $selectedPanoramas !== []) {
    $hlSkins = [];
    foreach ($auditResult['hotspots'] as $hlHotspot) {   // jenis = skin hotspot yang sudah ada; hotspot baru disalin dari satu contoh per skin
        $hlSkin = trim((string) ($hlHotspot['skinId'] ?? ''));
        $hlKey = strtolower($hlSkin);
        if ($hlSkin === '' || str_contains($hlKey, '360_video_experience') || str_starts_with($hlKey, 'box_ui_location')) continue;   // hanya hotspot ke-panorama
        if (!isset($hlSkins[$hlSkin]) || ($hlSkins[$hlSkin]['hasUrl'] === false && trim((string) $hlHotspot['url']) !== '')) $hlSkins[$hlSkin] = ['skin' => $hlSkin, 'node' => (string) $hlHotspot['nodeId'], 'id' => (string) $hlHotspot['id'], 'hasUrl' => trim((string) $hlHotspot['url']) !== ''];
    }
    /* panorama udara (drone), dengan aturan yang sama seperti skin tur (shell.html › isAirScene): tujuan hotspot ber-skin drone_icon_project,
       judul berawalan Drone/Udara, atau node drone yang dipilih di tab Data. Menentukan jenis hotspot: menuju drone = "Drone" (foto bulat),
       dari drone ke darat = "Drone ke darat" (kartu + panah turun), selainnya "Hotspot darat". */
    $hlAir = [];
    foreach ($auditResult['hotspots'] as $hlHotspot) {
        if (strtolower(trim((string) ($hlHotspot['skinId'] ?? ''))) !== 'drone_icon_project') continue;
        if (preg_match('/^\{([^}]+)\}$/', trim((string) $hlHotspot['url']), $hlMatch)) $hlAir[$hlMatch[1]] = true;
    }
    $hlFrontend = is_dir(rtrim($projectRoot, '/\\') . '/smart-kit/frontends/karawang-ui') ? 'karawang-ui'
        : (is_dir(rtrim($projectRoot, '/\\') . '/smart-kit/frontends/badung-ui') ? 'badung-ui' : '');
    $hlDroneRef = trim((string) (is_array($database[$auditId] ?? null) ? ($database[$auditId]['drone'] ?? '') : ''));
    $hlKnownAir = static fn(array $p): bool => isset($hlAir[$p['nodeId']]) || isset($hlAir[$p['value']]) || preg_match('/^\s*(drone|udara)(?![a-z])/iu', (string) $p['title']) === 1
        || ($hlDroneRef !== '' && ($hlDroneRef === $p['nodeId'] || $hlDroneRef === $p['value']))
        || ($hlFrontend === 'badung-ui' && preg_match('/^\s*(drone|udara)(?![a-z])/iu', (string) ($smartSceneNames[(string) $p['nodeId']] ?? '')) === 1);   // tur Badung mengenali drone juga dari nama scene Smart Kit ("Udara: …")
    $hlIsAir = static fn(array $p): bool => !empty($p['airMark']) || $hlKnownAir($p);
    $hlCount = [];   // jumlah hotspot per panorama untuk pemilih panorama di kepala editor (diperbarui dari tur setelah panorama dimuat)
    foreach ($auditResult['hotspots'] as $hlHotspot) { $hlKey = (string) ($hlHotspot['nodeId'] ?? ''); $hlCount[$hlKey] = ($hlCount[$hlKey] ?? 0) + 1; }
    $hlSkinJs = (string) @file_get_contents(rtrim($projectRoot, '/\\') . '/' . trim((string) $detectedTours[$auditId]['path'], '/') . '/skin.js');
    foreach (['hotspot_darat_project', 'drone_icon_project', ...($hlFrontend === 'badung-ui' ? ['door_icon_project'] : [])] as $hlBuiltinSkin) {
        if (!isset($hlSkins[$hlBuiltinSkin]) && str_contains($hlSkinJs, 'SkinHotspotClass_' . $hlBuiltinSkin)) {
            $hlSkins[$hlBuiltinSkin] = ['skin' => $hlBuiltinSkin, 'node' => '', 'id' => '', 'hasUrl' => false];
        }
    }
    $hotspotLiveState = [
        'location' => $auditId,
        'locationName' => is_array($database[$auditId] ?? null) ? trim((string) ($database[$auditId]['bahasa']['id']['lokasi'] ?? '')) : '',
        'frontend' => $hlFrontend,
        'tourBase' => projectUrl(trim((string) $detectedTours[$auditId]['path'], '/') . '/'),
        'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''),
        'engineVer' => (string) @filemtime(__DIR__ . '/assets/js/hotspot-calibration-engine.js'),
        'agentVer' => (string) @filemtime(__DIR__ . '/assets/js/hotspot-live-agent.js'),
        'panoramas' => array_map(static fn(array $p): array => ['nodeId' => $p['nodeId'], 'value' => $p['value'], 'name' => (trim((string) $p['title']) !== '' && !preg_match('/^default\d*$/i', trim((string) $p['title']))) ? trim((string) $p['title']) : (string) ($smartSceneNames[(string) $p['nodeId']] ?? ('Panorama ' . $p['nodeId'])), /* judul kosong / default1: nama scene Smart Kit */ 'thumb' => $p['thumbnail'], 'air' => $hlIsAir($p), 'airMark' => !empty($p['airMark']) && !$hlKnownAir($p), 'count' => $hlCount[(string) $p['nodeId']] ?? 0], $selectedPanoramas),
        'skins' => array_values(array_map(static fn(array $s): array => ['skin' => $s['skin'], 'node' => $s['node'], 'id' => $s['id']], $hlSkins)),
        // jenis "Lokasi lain": hotspot ke tur lain di proyek ini (../id/ atau ../id/#node), bila skin.js tur ini punya skin box_ui_location_kategori
        'locSkin' => str_contains($hlSkinJs, 'SkinHotspotClass_box_ui_location_kategori') ? 'box_ui_location_kategori' : '',
        'locations' => array_values(array_filter(array_map(static function (string $id) use ($database): array {
            $name = is_array($database[$id] ?? null) ? trim((string) ($database[$id]['bahasa']['id']['lokasi'] ?? '')) : '';
            return ['id' => $id, 'name' => $name !== '' ? $name : $id];
        }, array_map('strval', array_keys($detectedTours))), static fn(array $l): bool => $l['id'] !== $auditId && !str_contains((string) $detectedTours[$l['id']]['path'], '/'))),
        'nodesUrl' => 'hotspot-editor-save.php?nodes=',
    ];
    /* Editor Panorama: lapisan lokasi terdekat (tambah/ubah/hapus di panorama drone; disimpan lewat lokasi-link-save.php) */
    if (is_array($lokasiUrlState['db'] ?? null)) {
        $hlDb = $lokasiUrlState['db'];
        $hlRec = is_array($database[$auditId] ?? null) ? $database[$auditId] : [];
        $hotspotLiveState['near'] = [
            'slug' => $auditId,
            'drone' => (string) ($hlRec['drone'] ?? ''),
            'links' => array_values((array) ($hlDb['links'][$auditId] ?? [])),
            'locations' => array_values(array_filter(array_map(static fn($id, $loc): array => ['id' => (string) $id, 'name' => trim((string) (is_array($loc) ? ($loc['name'] ?? '') : '')) ?: (string) $id, 'url' => (string) (is_array($loc) ? ($loc['url'] ?? '') : '')], array_keys((array) $hlDb['locations']), (array) $hlDb['locations']), static fn(array $l): bool => $l['id'] !== $auditId)),
        ];
        usort($hotspotLiveState['near']['locations'], static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    }
    /* Editor Panorama: lapisan Video 360 (assets/360/hotspots.json; digambar runtime badung-ui js/video360-spots.js; disimpan lewat video360-hotspots-save.php) */
    try {
        require_once __DIR__ . '/includes/video360-hotspots.php';
        $hlV360Raw = v360HsRead(v360HsFile($assetsBaseRoot));
        $hlV360Videos = [];
        foreach (v360Videos($assetsBaseRoot) as $hlVid => $hlVInfo) {
            $hlVMeta = (array) (((array) $hlV360Raw['videos'])[$hlVid] ?? []);
            $hlVTitle = trim((string) (((array) ($hlVMeta['title'] ?? []))['id'] ?? '')) ?: v360Humanize((string) $hlVid);
            $hlVThumb = (string) ($hlVMeta['thumb'] ?? '') ?: ((string) $hlVInfo['thumb'] !== '' ? (string) $hlVInfo['thumb'] : 'thumb.webp');
            $hlV360Videos[] = ['id' => (string) $hlVid, 'title' => $hlVTitle, 'thumb' => projectUrl(basename($assetsBaseRoot) . '/360/videos/') . rawurlencode((string) $hlVid) . '/' . $hlVThumb, 'ready' => (bool) $hlVInfo['ready'], 'duration' => (($hlVDur = (int) round((float) ($hlVMeta['duration'] ?? $hlVInfo['duration'] ?? 0))) > 0 ? intdiv($hlVDur, 60) . ':' . str_pad((string) ($hlVDur % 60), 2, '0', STR_PAD_LEFT) : '')];   // m:dd seperti kartu tur
        }
        if ($hlV360Videos !== []) $hotspotLiveState['v360'] = [
            'slug' => $auditId,
            'data' => ['videos' => (object) $hlV360Raw['videos'], 'spots' => (object) $hlV360Raw['spots']],
            'videos' => $hlV360Videos,
            'runtime' => v360RuntimeReady($projectRoot),
        ];
    } catch (Throwable) { /* Video 360 opsional */ }
}
/* Audit › Panorama & Hotspot › tab Darat / Drone. Panorama drone dikenali dengan aturan yang sama seperti Auto Hotspot Connect dan skin tur:
   nama file foto asli berawalan drone/udara (project.p2vr; judul drone sering kosong), judul berawalan Drone/Udara, tujuan hotspot ber-skin
   drone_icon_project, atau node drone yang dipilih di tab Data. Kunci = node ID huruf kecil. */
$auditAirNodes = [];
if ($auditResult !== null && $selectedPanoramas !== []) {
    $airKeys = [];
    foreach ($auditResult['hotspots'] as $airHotspot) {
        if (strtolower(trim((string) ($airHotspot['skinId'] ?? ''))) === 'drone_icon_project' && preg_match('/^\{([^}]+)\}$/', trim((string) $airHotspot['url']), $airMatch)) $airKeys[strtolower($airMatch[1])] = true;
    }
    $airRef = strtolower(trim((string) (is_array($database[$auditId] ?? null) ? ($database[$auditId]['drone'] ?? '') : '')));
    if ($airRef !== '') $airKeys[$airRef] = true;
    try {
        require_once __DIR__ . '/includes/hotspot-connect.php';
        foreach (hotspotConnectSourceNames($projectRoot . '/' . trim((string) $detectedTours[$auditId]['path'], '/') . '/pano.xml') as $airNode => $airFile) {
            if (hotspotConnectIsDroneFile((string) $airFile)) $airKeys[strtolower((string) $airNode)] = true;
        }
    } catch (Throwable) {}
    foreach ($selectedPanoramas as $airPanorama) {
        $isAir = !empty($airPanorama['airMark']) || preg_match('/^\s*(drone|udara)(?![a-z])/iu', (string) $airPanorama['title']) === 1;
        foreach ([$airPanorama['nodeId'] ?? '', $airPanorama['customNodeId'] ?? '', $airPanorama['value'] ?? ''] as $airKey) {
            if ((string) $airKey !== '' && isset($airKeys[strtolower((string) $airKey)])) $isAir = true;
        }
        if ($isAir) $auditAirNodes[strtolower((string) $airPanorama['nodeId'])] = true;
    }
}
/* Penanda panorama yang dipakai sebagai default (sama dengan tab Data): "Panorama awal" = <tour start> di pano.xml (atau panorama pertama),
   "Default drone" = node drone lokasi di global-database (dibuka saat ikon drone ditekan). Kunci = node ID huruf kecil. */
$auditDefaults = ['start' => '', 'drone' => '', 'droneOn' => false];
if ($auditResult !== null && $selectedPanoramas !== []) {
    $defaultNodeOf = static function (string $ref) use ($selectedPanoramas): string {
        $ref = strtolower(trim($ref));
        if ($ref === '') return '';
        foreach ($selectedPanoramas as $defaultPanorama) {
            foreach ([$defaultPanorama['nodeId'] ?? '', $defaultPanorama['customNodeId'] ?? '', $defaultPanorama['value'] ?? ''] as $defaultKey) {
                if ((string) $defaultKey !== '' && strtolower((string) $defaultKey) === $ref) return strtolower((string) $defaultPanorama['nodeId']);
            }
        }
        return '';
    };
    try { $auditStart = readTourStart($projectRoot, $detectedTours[$auditId]); } catch (Throwable) { $auditStart = null; }
    $auditDefaults['start'] = $auditStart !== null ? $defaultNodeOf((string) $auditStart['node']) : '';
    $auditDefaults['drone'] = $defaultNodeOf((string) (is_array($database[$auditId] ?? null) ? ($database[$auditId]['drone'] ?? '') : ''));
    $auditDefaults['droneOn'] = is_array($database[$auditId] ?? null) && ($database[$auditId]['has_drone'] ?? false) === true;
}
$voiceAudioAvailability = [];
foreach ($languageRegistry as $code => $language) {
    $fileCode = $language['audio'];
    $voiceAudioAvailability[$code] = is_file($assetsBaseRoot . '/audio/' . $selectedId . '/' . $fileCode . '.mp3');
}
// Voice Over: sumber tiap audio (vo-info.json, engine rtx/elevenlabs) + apakah tombol RTX (OmniVoice di GPU server) bisa dipakai
require_once __DIR__ . '/includes/voice-rtx.php';
$voiceAudioMeta = [];
$voiceRtxState = ['available' => false, 'reason' => '', 'canInstall' => false];
if ($activeTab === 'voice') {
    try {
        $voiceAudioMeta = vrReadMeta($assetsBaseRoot, (string) $selectedId);
        [$voiceRtxOk, $voiceRtxWhy] = vrAvailability();
        $voiceRtxState = ['available' => $voiceRtxOk, 'reason' => $voiceRtxWhy, 'canInstall' => !$voiceRtxOk && vrCanLaunchSetup()];
    } catch (Throwable $e) { $voiceRtxState['reason'] = $e->getMessage(); }
}
$skinStatuses = [];
$video360Items = [];
$video360Root = $assetsBaseRoot . '/360/videos';
if (is_dir($video360Root)) {
    require_once __DIR__ . '/includes/video360-converter.php';
    foreach (new DirectoryIterator($video360Root) as $entry) {
        if ($entry->isDot() || !$entry->isDir()) continue;
        $videoId = $entry->getFilename();
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/i', $videoId)) continue;
        $dir = $entry->getPathname();
        $fmt = v360DetectFormat($dir);
        $job = v360ConvertReadStatus(v360ConvertStatusFile(__DIR__ . '/data', $dir));
        $video360Items[$videoId] = [
            'ready' => $fmt['ready'],
            'mode' => $fmt['mode'],
            'labels' => $fmt['labels'] ?? [],
            'hasWebm' => $fmt['hasWebm'],
            'hasMp4' => $fmt['hasMp4'],
            'hasHls' => $fmt['hasHls'],
            'hasSource' => $fmt['hasSource'],
            'bytes' => $fmt['bytes'],
            'job' => $job,
            'code' => 'javascript:window.GV360.open("' . $videoId . '");void(0)',
        ];
    }
}
uksort($video360Items, 'strnatcasecmp');
// Hitungan Video 360 project yang punya lokasi baru: semua, lokasi baru, dan lokasi lama. Tidak ikut tombol Semua/Baru, jadi angkanya selalu bisa dibandingkan.
$video360Split = null;
$video360Owner = [];   // id video => ['tours' => [folder tur], 'baru' => bool]
if ($newLocationIds !== [] && in_array($activeTab, ['dashboard', 'inventaris', 'video360'], true)) {
    require_once __DIR__ . '/includes/video360-hotspots.php';
    $video360Split = ['semua' => 0, 'baru' => 0, 'lama' => 0, 'lokasi_baru' => 0, 'lokasi_lama' => 0];
    foreach (v360TourVideos(v360HsRead(v360HsFile($assetsBaseRoot))) as $v360Tour => $v360Ids) {
        if (!in_array((string) $v360Tour, $allTourIds, true)) continue;
        $v360New = in_array((string) $v360Tour, $newLocationIds, true);
        $video360Split['semua'] += count($v360Ids);
        $video360Split[$v360New ? 'baru' : 'lama'] += count($v360Ids);
        $video360Split[$v360New ? 'lokasi_baru' : 'lokasi_lama']++;
        foreach (array_keys($v360Ids) as $v360Id) { $video360Owner[(string) $v360Id]['tours'][] = (string) $v360Tour; $video360Owner[(string) $v360Id]['baru'] = ($video360Owner[(string) $v360Id]['baru'] ?? false) || $v360New; }
    }
}
$video360HotspotState = null;   // tab Video 360 › Hotspot di Panorama (semua lokasi) dan tab Video › sub-tab Video 360 (lokasi yang dibuka): ikon video 360 di panorama tur (includes/video360-hotspots.php, assets/js/video360-hotspots.js)
$v360Mode = $activeTab === 'video' ? 'lokasi' : 'semua';
if (($activeTab === 'video360' || ($activeTab === 'video' && isset($detectedTours[$selectedId]))) && $detectedTours !== []) {
    require_once __DIR__ . '/includes/video360-hotspots.php';
    try {
        $v360Kit = null;   // nama scene Smart Kit (content.json › SCENE_NAMES) untuk panorama yang judulnya kosong / "default1", sama dengan tab Object
        try { if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true); require_once __DIR__ . '/smart-hub.php'; $v360Kit = shSettings($activeProject); } catch (Throwable) { $v360Kit = null; }
        $v360Tours = [];
        foreach ($detectedTours as $v360TourId => $v360Tour) {
            $v360Names = [];
            $v360Content = $v360Kit ? $v360Kit['path'] . '/packs/' . $v360Kit['wilayah'] . '/' . $v360TourId . '/content.json' : '';
            if ($v360Content !== '' && is_file($v360Content)) {
                $v360Json = json_decode((string) file_get_contents($v360Content), true);
                foreach ((array) (is_array($v360Json) ? ($v360Json['SCENE_NAMES'] ?? []) : []) as $v360Key => $v360Name) if (is_string($v360Name) && trim($v360Name) !== '') $v360Names[(string) $v360Key] = trim($v360Name);
            }
            $v360Nodes = [];
            foreach (readPanoramaNodes($projectRoot, $v360Tour) as $v360Pano) {
                $v360Title = trim((string) $v360Pano['title']);
                $v360Nodes[] = ['id' => $v360Pano['nodeId'], 'name' => ($v360Title !== '' && !preg_match('/^default\d*$/i', $v360Title)) ? $v360Title : (string) ($v360Names[$v360Pano['nodeId']] ?? ''), 'thumb' => $v360Pano['thumbnail']];
            }
            $v360Head = (string) @file_get_contents($projectRoot . '/' . $v360Tour['path'] . '/pano.xml', false, null, 0, 8192);
            $v360Tours[] = [
                'id' => (string) $v360TourId,
                'name' => trim((string) ($database[$v360TourId]['bahasa']['id']['lokasi'] ?? '')) ?: humanizeLocationId((string) $v360TourId),
                'base' => projectUrl(trim((string) $v360Tour['path'], '/') . '/'),
                'start' => preg_match('/<tour\b[^>]*\bstart="([^"]+)"/i', $v360Head, $v360Match) ? $v360Match[1] : '',
                'nodes' => $v360Nodes,
            ];
        }
        $v360Raw = v360HsRead(v360HsFile($assetsBaseRoot));
        $v360Videos = [];
        foreach (v360Videos($assetsBaseRoot) as $v360Id => $v360Info) $v360Videos[] = ['id' => $v360Id, 'ready' => $v360Info['ready'], 'duration' => $v360Info['duration'], 'thumb' => $v360Info['thumb']];
        $v360Selected = isset($detectedTours[$selectedId]) ? (string) $selectedId : '';
        if ($v360Mode === 'semua' && ($v360Selected === '' || (!isset($_GET['lokasi']) && empty($v360Raw['spots'][$v360Selected])))) {   // tab Video 360 dibuka tanpa memilih lokasi: mulai dari tur yang sudah punya hotspot (tab Video selalu lokasi yang dibuka)
            foreach (array_keys((array) $v360Raw['spots']) as $v360SpotTour) if (isset($detectedTours[$v360SpotTour])) { $v360Selected = (string) $v360SpotTour; break; }
        }
        if ($v360Selected === '') $v360Selected = (string) array_key_first($detectedTours);
        $v360Css = (glob($projectRoot . '/smart-kit/frontends/*/css/badung-video360.css') ?: [])[0] ?? '';
        $video360HotspotState = [
            'mode' => $v360Mode,   // semua = tab Video 360 (pilih lokasi sendiri); lokasi = tab Video › sub-tab Video 360 (lokasi mengikuti lokasi CMS yang dibuka)
            'csrf' => (string) ($_SESSION['cms_csrf'] ?? ''),
            'data' => ['videos' => (object) $v360Raw['videos'], 'spots' => (object) $v360Raw['spots']],
            'lists' => $v360Raw['list'],   // video di daftar kanan atas saja (tanpa ikon di panorama), hanya untuk ditampilkan
            'langs' => array_keys(cmsLanguages()),   // kolom judul mengikuti bahasa project (Rusia dan Jepang hanya Badung)
            'videos' => $v360Videos,
            'thumbBase' => projectUrl(basename($assetsBaseRoot) . '/360/videos/'),
            'tours' => $v360Tours,
            'selected' => $v360Selected,
            'node' => preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string) ($_GET['v3node'] ?? '')) ? (string) $_GET['v3node'] : '',
            'runtime' => v360RuntimeReady($projectRoot),
            'markerCss' => $v360Css !== '' ? projectUrl(str_replace('\\', '/', substr($v360Css, strlen($projectRoot) + 1))) . '?v=' . (int) filemtime($v360Css) : '',
        ];
    } catch (Throwable $v360Error) {
        $video360HotspotState = ['error' => $v360Error->getMessage()];
    }
}
// Inventaris Object Informasi & Video 360: dipakai tab Inventaris dan kartu ringkasan dashboard.
$inventoryObjects = [];
$inventoryVideos = [];
if (in_array($activeTab, ['dashboard', 'inventaris'], true)) {
  foreach ($detectedTours as $id => $tour) {
    // posisi WebElement tiap OI (untuk pratinjau di tab Inventaris): dicari lewat customnodeid maupun id panorama asli
    $inventoryPos = [];
    if ($activeTab === 'inventaris' && !empty($oiDatabase[$id])) {
      foreach (readTourWebElements($projectRoot, $tour) as $element) {
        foreach ([$element['nodeID'], $element['panoNodeId']] as $nodeKey) $inventoryPos[strtolower($nodeKey . '|' . $element['targetID'])] ??= $element;
      }
    }
    $inventoryTourUrl = projectUrl(trim((string) $tour['path'], '/') . '/');
    foreach (array_values($oiDatabase[$id] ?? []) as $index => $record) {
      if (!is_array($record)) continue;
      $posKey = strtolower(trim(str_replace(['{', '}'], '', (string) ($record['nodeID'] ?? ''))) . '|' . trim((string) ($record['targetID'] ?? '')));
      $pos = $inventoryPos[$posKey] ?? null;
      $inventoryObjects[] = [
        'url' => $inventoryTourUrl,
        'pos' => $pos ? ['node' => $pos['nodeID'], 'pano' => $pos['panoNodeId'], 'pan' => $pos['pan'], 'tilt' => $pos['tilt']] : null,
        'tour' => $id,
        'tour_name' => humanizeLocationId($id),
        'no' => $index + 1,
        'infoID' => (string) ($record['infoID'] ?? ''),
        'nodeID' => (string) ($record['nodeID'] ?? ''),
        'targetID' => (string) ($record['targetID'] ?? ''),
        'title' => (string) ($record['title'] ?? ''),
        'active' => !(array_key_exists('isActive', $record) && !$record['isActive']),   // sama dengan tur & matchObjectForElement: nonaktif hanya bila isActive ada dan salah
      ];
    }
    $tourDir = $projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $tour['path']);
    // Object Informasi berupa pin info Smart Kit (lokasi tanpa record oi-database, mis. Karawang)
    if (empty($oiDatabase[$id])) foreach (oiKitInventoryRows($tourDir, $id, readPanoramaNodes($projectRoot, $tour), $inventoryTourUrl, humanizeLocationId($id), oiKitAcuan((string) ($activeProject['id'] ?? ''))) as $kitRow) $inventoryObjects[] = $kitRow;
    $panoFile = $tourDir . '/pano.xml';
    if (!is_file($panoFile)) continue;
    // Video 360 = panorama yang punya <video><source url="videos/....webm"/> di pano.xml (hasil urai di-cache per pano.xml; 'exists' dicek ulang tiap kali).
    $videoRows = panoCached($panoFile, 'videos', '', __FILE__, static function () use ($panoFile): array {
      $videoDoc = new DOMDocument();
      libxml_use_internal_errors(true);
      $videoOk = $videoDoc->load($panoFile);
      libxml_clear_errors();
      if (!$videoOk) return [];
      $videoXp = new DOMXPath($videoDoc);
      $rows = [];
      foreach ($videoXp->query('//panorama') as $panoNode) {
        foreach ($videoXp->query('.//video/source[@url]', $panoNode) as $sourceNode) {
          $sourceUrl = trim((string) $sourceNode->getAttribute('url'));
          if ($sourceUrl !== '') $rows[] = ['node' => (string) $panoNode->getAttribute('id'), 'url' => $sourceUrl];
        }
      }
      return $rows;
    });
    $videoNo = 0;
    foreach ($videoRows as $videoRow) {
        $sourceUrl = $videoRow['url'];
        $inventoryVideos[] = [
          'tour' => $id,
          'tour_name' => humanizeLocationId($id),
          'no' => ++$videoNo,
          'node' => $videoRow['node'],
          'video' => (string) preg_replace('/^videos\//i', '', $sourceUrl),
          'exists' => is_file($tourDir . '/' . str_replace('/', DIRECTORY_SEPARATOR, $sourceUrl)),
          'source' => 'pano',
        ];
    }
  }
  // Video 360 juga = hotspot Video 360 yang dipasang lewat tab Video 360 (assets/360/hotspots.json, di luar pano.xml).
  // Dibaca ulang tiap halaman dimuat, jadi angkanya langsung ikut setelah hotspot disimpan.
  require_once __DIR__ . '/includes/video360-hotspots.php';
  $inventoryHs = v360HsRead(v360HsFile($assetsBaseRoot));
  $inventoryNo = [];
  foreach ($inventoryVideos as $row) $inventoryNo[$row['tour']] = max($inventoryNo[$row['tour']] ?? 0, (int) $row['no']);
  // video di daftar kanan atas saja (tanpa ikon di panorama): hotspots.json > list
  foreach ($inventoryHs['list'] as $tourId => $listIds) {
    $tourId = (string) $tourId;
    if (!isset($detectedTours[$tourId]) || !is_array($listIds)) continue;
    $spotVideos = array_column(array_filter((array) ($inventoryHs['spots'][$tourId] ?? []), 'is_array'), 'video');
    foreach ($listIds as $videoId) {
      if (!is_string($videoId) || $videoId === '' || in_array($videoId, $spotVideos, true)) continue;
      $title = $inventoryHs['videos'][$videoId]['title'] ?? [];
      $inventoryVideos[] = [
        'tour' => $tourId,
        'tour_name' => humanizeLocationId($tourId),
        'no' => $inventoryNo[$tourId] = ($inventoryNo[$tourId] ?? 0) + 1,
        'node' => '',
        'video' => $videoId,
        'title' => is_array($title) ? trim((string) ($title['id'] ?? $title['en'] ?? '')) : '',
        'exists' => v360DetectFormat(v360VideosRoot($assetsBaseRoot) . '/' . $videoId)['ready'],
        'source' => 'daftar',
      ];
    }
  }
  foreach ($inventoryHs['spots'] as $tourId => $spots) {
    $tourId = (string) $tourId;
    if (!isset($detectedTours[$tourId]) || !is_array($spots)) continue;
    foreach ($spots as $spot) {
      $videoId = (string) ($spot['video'] ?? '');
      if (!is_array($spot) || $videoId === '') continue;
      $title = $inventoryHs['videos'][$videoId]['title'] ?? [];
      $inventoryVideos[] = [
        'tour' => $tourId,
        'tour_name' => humanizeLocationId($tourId),
        'no' => $inventoryNo[$tourId] = ($inventoryNo[$tourId] ?? 0) + 1,
        'node' => (string) ($spot['node'] ?? ''),
        'video' => $videoId,
        'title' => is_array($title) ? trim((string) ($title['id'] ?? $title['en'] ?? '')) : '',
        'exists' => v360DetectFormat(v360VideosRoot($assetsBaseRoot) . '/' . $videoId)['ready'],   // MP4 multi-kualitas, MP4 tunggal, WebM, atau HLS
        'source' => 'hotspot',
      ];
    }
  }
  usort($inventoryVideos, static fn(array $a, array $b): int => strnatcasecmp($a['tour'], $b['tour']) ?: $a['no'] <=> $b['no']);
  // Tab Inventaris › Video 360: dikelompokkan per lokasi, dengan nama lokasi, nama panorama, thumbnail, dan durasi.
  if ($activeTab === 'inventaris' && $inventoryVideos !== []) {
    $invKit = null;   // nama scene Smart Kit (content.json › SCENE_NAMES) untuk panorama berjudul kosong / "default1", sama dengan tab Video 360
    try { if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true); require_once __DIR__ . '/smart-hub.php'; $invKit = shSettings($activeProject); } catch (Throwable) { $invKit = null; }
    $invClips = v360Videos($assetsBaseRoot);
    $invPanos = [];
    foreach (array_unique(array_column($inventoryVideos, 'tour')) as $tourId) {
      $names = [];
      $contentFile = $invKit ? $invKit['path'] . '/packs/' . $invKit['wilayah'] . '/' . $tourId . '/content.json' : '';
      if ($contentFile !== '' && is_file($contentFile)) {
        $contentJson = json_decode((string) file_get_contents($contentFile), true);
        foreach ((array) (is_array($contentJson) ? ($contentJson['SCENE_NAMES'] ?? []) : []) as $key => $name) if (is_string($name) && trim($name) !== '') $names[(string) $key] = trim($name);
      }
      foreach (readPanoramaNodes($projectRoot, $detectedTours[$tourId]) as $pano) {
        $title = trim((string) $pano['title']);
        $invPanos[$tourId][$pano['nodeId']] = ['name' => ($title !== '' && !preg_match('/^default\d*$/i', $title)) ? $title : (string) ($names[$pano['nodeId']] ?? ''), 'thumb' => (string) $pano['thumbnail']];
      }
    }
    foreach ($inventoryVideos as &$row) {
      $pano = $invPanos[$row['tour']][$row['node']] ?? ['name' => '', 'thumb' => ''];
      $clip = in_array($row['source'], ['hotspot', 'daftar'], true) ? ($invClips[$row['video']] ?? null) : null;
      $row['tour_name'] = trim((string) ($database[$row['tour']]['bahasa']['id']['lokasi'] ?? '')) ?: $row['tour_name'];
      $row['pano_name'] = $pano['name'];
      $row['duration'] = (int) ($clip['duration'] ?? 0);
      $row['thumb'] = ($clip['thumb'] ?? '') !== '' ? projectUrl(basename($assetsBaseRoot) . '/360/videos/' . rawurlencode($row['video']) . '/' . $clip['thumb'] . '?v=' . (int) ($clip['thumbTime'] ?? 0)) : $pano['thumb'];
    }
    unset($row);
  }
}
if ($activeTab === 'skin') {
    $activeSkinTemplateHash = $activeSkinTemplateId !== '' ? $skinTemplates[$activeSkinTemplateId]['skinHash'] : '';
    $skinHashNames = array_column($skinTemplates, 'name', 'skinHash');
    foreach ($detectedTours as $id => $tour) {
        $tourDirectory = $projectRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, $tour['path']);
        $skinFile = $tourDirectory . '/skin.js';
        $skinHash = is_file($skinFile) ? (string) md5_file($skinFile) : '';
        $skinMatches = $activeSkinTemplateHash !== '' && $skinHash === $activeSkinTemplateHash;
        // template dengan "loader": lokasi baru dianggap sesuai bila tag pemuat juga sudah ada di index.html
        // index.html sesuai template: pemuat lengkap, tag lama (remove/replace) sudah tidak ada
        $loaderReady = $activeSkinTemplateId === '' || !is_file($tourDirectory . '/index.html') || !skinIndexNeedsFix((string) file_get_contents($tourDirectory . '/index.html'), $skinTemplates[$activeSkinTemplateId]);
        $skinStatuses[$id] = ['same' => $skinMatches && $loaderReady, 'skinMatches' => $skinMatches, 'loaderReady' => $loaderReady, 'currentTemplate' => $skinHashNames[$skinHash] ?? '', 'size' => is_file($skinFile) ? filesize($skinFile) : 0];
    }
}
// Project, flash, lingkup lokasi, dan sub-tab sudah tersimpan. Lepaskan kunci sesi
// sebelum pemindaian sidebar/render agar request halaman berikutnya tidak mengantre.
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$dashboardTours = [];
$sidebarTourStatus = [];
$sidebarPinningStatus = [];
$selectedPinningInfo = null;
$selectedPackDir = null;
$cmsPackBaseDir = null;
try {
    if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
    require_once __DIR__ . '/smart-hub.php';
    $cmsShSettings = shSettings($activeProject);
    $cmsPackBaseDir = rtrim((string) $cmsShSettings['path'], '/\\') . '/packs/' . $cmsShSettings['wilayah'];
} catch (Throwable) { $cmsPackBaseDir = null; }
if ($activeTab === 'dashboard') {
    if (!defined('SMART_HUB_INCLUDE_ONLY')) define('SMART_HUB_INCLUDE_ONLY', true);
    require_once __DIR__ . '/smart-hub.php';
    $dashboardSettings = shSettings($activeProject);
    // shStatus membutuhkan bentuk data tur Smart Hub yang menyertakan path absolut `dir`.
    $dashboardStatuses = shStatus($dashboardSettings, shTours($projectRoot));
    foreach ($dashboardStatuses as $status) {
        $id = (string) $status['id'];
        if ($locationScope === 'baru' && !isset($detectedTours[$id])) continue;
        $row = smartKitDashboardTour($status, $detectedTours[$id] ?? [], $dashboardSettings);
        $cmsPin = isset($detectedTours[$id]) ? hlDetectPinningChange($projectRoot . '/' . $detectedTours[$id]['path'], null, $cmsPackBaseDir !== null ? $cmsPackBaseDir . '/' . $id : null) : null;
        $row['pinning_changed'] = !empty($cmsPin['hasChange']) || !empty($status['pinning']['changed']);
        $row['pinning_summary'] = (string) (($cmsPin['summaryText'] ?? '') ?: ($status['pinning']['summary'] ?? ''));
        $dashboardTours[] = $row;
    }
    // Jumlah Object Informasi & Video 360 per lokasi untuk kolom dashboard.
    $oiCounts = []; $oiOffCounts = [];   // hanya Object Informasi AKTIF yang dihitung sebagai "dipakai"; yang nonaktif dihitung terpisah
    foreach ($inventoryObjects as $row) { if ($row['active']) $oiCounts[$row['tour']] = ($oiCounts[$row['tour']] ?? 0) + 1; else $oiOffCounts[$row['tour']] = ($oiOffCounts[$row['tour']] ?? 0) + 1; }
    $videoCounts = []; foreach ($inventoryVideos as $row) if ($row['tour'] !== '') $videoCounts[$row['tour']] = ($videoCounts[$row['tour']] ?? 0) + 1;
    foreach ($dashboardTours as &$dashboardTour) {
        $dashboardTour['oi_count'] = $oiCounts[$dashboardTour['id']] ?? 0;
        $dashboardTour['oi_off_count'] = $oiOffCounts[$dashboardTour['id']] ?? 0;
        $dashboardTour['video360_count'] = $videoCounts[$dashboardTour['id']] ?? 0;
    }
    unset($dashboardTour);
    usort($dashboardTours, static fn(array $a, array $b): int => $a['score'] <=> $b['score'] ?: strnatcasecmp((string) $a['name'], (string) $b['name']));
} elseif (!in_array($activeTab, ['config', 'languages', 'translations', 'custom', 'skin', 'smart', 'aihub', 'inspector', 'loading', 'dsd', 'versions', 'video360', 'inventaris'], true)) {   // tab tanpa daftar status per lokasi: jangan mengurai pano.xml semua tur
    foreach ($detectedTours as $id => $tour) {
        $sidebarTourStatus[$id] = cachedTourCompletion($projectRoot, $id, $tour, $database[$id] ?? [], $oiDatabase[$id] ?? []);
        try {
            $pDir = $cmsPackBaseDir !== null ? $cmsPackBaseDir . '/' . $id : null;
            $sidebarPinningStatus[$id] = hlDetectPinningChange($projectRoot . '/' . $tour['path'], null, $pDir);
        } catch (Throwable) { $sidebarPinningStatus[$id] = null; }
    }
    if ($selectedId !== 'baru' && isset($detectedTours[$selectedId])) {
        $selectedPackDir = $cmsPackBaseDir !== null ? $cmsPackBaseDir . '/' . $selectedId : null;
        $selectedPinningInfo = $sidebarPinningStatus[$selectedId] ?? null;
    }
}

function e(mixed $value): string
{
    return cmsEscape($value);
}
?>
<?php require __DIR__ . '/views/app.php';
