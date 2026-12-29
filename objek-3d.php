<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/hotspot-calibration.php';
require_once __DIR__ . '/includes/obj3d.php';

/* Editor objek 3D (gambar, GIF, tulisan, garis ukur) dan arah hotspot di atas tur asli. */
try {
    $project = activeProject();
    $location = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) ($_REQUEST['id_lokasi'] ?? '')));
    $pano = $location === '' ? null : hcFindPano((string) $project['path'], $location);
    if ($pano === null) throw new RuntimeException('Tur lokasi ini tidak ditemukan.');
    $tour = dirname($pano);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        cmsAssertCsrf((string) ($_POST['csrf'] ?? ''));
        if (isset($_FILES['image'])) {
            if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Unggahan gagal (mungkin melebihi batas server).');
            cmsJsonResponse(['success' => true, 'src' => obj3dUpload($tour, $_FILES['image']['tmp_name'])]);
        }
        $data = json_decode((string) ($_POST['data'] ?? ''), true, 16, JSON_THROW_ON_ERROR);
        obj3dWrite($tour, obj3dClean((array) $data));
        cmsJsonResponse(['success' => true, 'message' => 'Tersimpan. Muat ulang tur untuk melihat hasilnya.']);
    }
} catch (Throwable $error) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') cmsJsonResponse(['success' => false, 'message' => $error->getMessage()], 400);
    http_response_code(404);
    exit(htmlspecialchars($error->getMessage()));
}

// Alamat tur relatif terhadap folder CMS.
$from = explode('/', trim(str_replace('\\', '/', __DIR__), '/'));
$to = explode('/', trim(str_replace('\\', '/', $tour), '/'));
while ($from !== [] && $to !== [] && strcasecmp($from[0], $to[0]) === 0) { array_shift($from); array_shift($to); }
$state = [
    'location' => $location,
    'csrf' => cmsEnsureCsrfToken(),
    'tour' => str_repeat('../', count($from)) . implode('/', array_map('rawurlencode', $to)) . '/',
    'node' => (string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['node'] ?? '')),
    'data' => obj3dRead($tour),
    'runtime' => 'assets/js/obj3d-runtime.js?v=' . filemtime(OBJ3D_RUNTIME),
];
$xml = simplexml_load_file($pano);
$state['nodes'] = [];
foreach ($xml->panorama ?? [] as $p) $state['nodes'][] = ['id' => (string) $p['id'], 'name' => trim((string) ($p->userdata['title'] ?? '')) ?: (string) $p['id']];
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Objek 3D: <?= htmlspecialchars($location) ?></title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; height: 100vh; display: grid; grid-template-columns: 1fr 330px; font: 14px/1.45 system-ui, sans-serif; color: #10212b; }
  iframe { width: 100%; height: 100%; border: 0; background: #0b1c27; }
  main { position: relative; min-width: 0; min-height: 0; }
  nav { position: absolute; left: 50%; bottom: 14px; transform: translateX(-50%); display: flex; gap: 6px; }
  nav button { min-width: 40px; }
  aside { overflow: auto; padding: 16px; display: flex; flex-direction: column; gap: 12px; border-left: 1px solid #d8e0e4; }
  h1 { font-size: 17px; margin: 0; }
  label { display: grid; gap: 4px; font-weight: 600; }
  input, select, textarea, button { font: inherit; }
  input:not([type=range]):not([type=color]), select, textarea { padding: 7px 9px; border: 1px solid #c3ced4; border-radius: 8px; width: 100%; }
  button { padding: 8px 12px; border: 1px solid #c3ced4; border-radius: 8px; background: #fff; cursor: pointer; }
  button.primary { background: #0d9488; border-color: #0d9488; color: #fff; font-weight: 700; }
  button:disabled { opacity: .5; cursor: default; }
  .row { display: flex; gap: 8px; flex-wrap: wrap; }
  .row > * { flex: 1; }
  #items button { text-align: left; }
  #items { display: grid; gap: 6px; }
  #items .on { border-color: #1a5cff; box-shadow: 0 0 0 2px #1a5cff; }
  #props { display: grid; gap: 10px; }
  [hidden] { display: none !important; }
  #msg { min-height: 1.45em; }
  #ukur, #ukLine { display: grid; gap: 10px; }
  #ukur h2 { font-size: 14px; margin: 6px 0 0; padding-top: 12px; border-top: 1px solid #d8e0e4; }
  #ukLines { display: grid; gap: 6px; }
  #ukLines button { display: flex; align-items: center; gap: 8px; text-align: left; }
  #ukLines i { width: 14px; height: 14px; border-radius: 4px; border: 1px solid #8a979e; flex: none; }
  #ukLines .on { border-color: #1a5cff; box-shadow: 0 0 0 2px #1a5cff; }
  label.check { display: flex; align-items: center; gap: 8px; font-weight: 400; }
  label.check input { width: auto; }
  .help { margin: 0; color: #4c5d66; font-size: 13px; }
</style>
</head>
<body>
<main>
  <iframe id="frame" title="Tur"></iframe>
  <nav aria-label="Kendali panorama">
    <button type="button" data-cam="pan:20" title="Geser ke kiri">◀</button>
    <button type="button" data-cam="tilt:15" title="Lihat ke atas">▲</button>
    <button type="button" data-cam="tilt:-15" title="Lihat ke bawah">▼</button>
    <button type="button" data-cam="pan:-20" title="Geser ke kanan">▶</button>
    <button type="button" data-cam="fov:-10" title="Perbesar">+</button>
    <button type="button" data-cam="fov:10" title="Perkecil">−</button>
  </nav>
</main>
<aside>
  <h1>Objek 3D</h1>
  <label>Panorama<select id="pano"></select></label>
  <div class="row"><button type="button" id="addImage">+ Gambar / GIF</button><button type="button" id="addText">+ Tulisan</button></div>
  <button type="button" id="addUkur">+ Garis Ukur (panah dan angka)</button>
  <input type="file" id="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
  <div id="items"></div>
  <div id="props" hidden>
    <div class="row"><button type="button" data-pose="stand">Berdiri</button><button type="button" data-pose="floor">Di lantai</button><button type="button" data-pose="ceil">Langit-langit</button><button type="button" data-pose="face">Hadap kamera</button></div>
    <label>Putar<input type="range" data-k="roll" min="-180" max="180"></label>
    <label>Tidurkan / tegakkan<input type="range" data-k="lay" min="-180" max="180"></label>
    <label>Belokkan<input type="range" data-k="turn" min="-90" max="90"></label>
    <div id="objOnly" style="display:grid; gap:10px">
      <label>Ukuran<input type="range" data-k="size" min="2" max="120"></label>
      <div id="textOnly" style="display:grid; gap:10px">
        <label>Tulisan<textarea data-k="text" rows="2" maxlength="500"></textarea></label>
        <div class="row"><label>Warna huruf<input type="color" data-k="color"></label><label>Latar<select data-k="bg"><option value="">Tanpa</option><option value="#000000b3">Gelap</option><option value="#ffffffe6">Terang</option><option value="#0d9488">Hijau</option></select></label></div>
      </div>
      <label>Saat diklik<select id="actionType"><option value="none">Tidak ada</option><option value="node">Pindah panorama</option><option value="url">Buka tautan</option><option value="popup">Tampilkan teks</option></select></label>
      <select id="actionNode" hidden></select>
      <input id="actionValue" maxlength="1000" hidden>
      <button type="button" id="remove">Hapus objek</button>
    </div>
  </div>
  <div id="ukur" hidden>
    <label>Bahasa teks<select id="ukLang"></select></label>
    <p class="help" id="ukLangHelp" hidden>Kosong berarti memakai teks Inggris. Bila Inggris juga kosong, dipakai teks Indonesia.</p>
    <label>Tulisan tombol<input id="ukTitle" maxlength="80"></label>
    <h2>Garis</h2>
    <div id="ukLines"></div>
    <button type="button" id="ukAdd">+ Garis</button>
    <div id="ukLine">
      <label>Nama garis<input id="ukName" maxlength="80"></label>
      <div class="row"><label>Angka<input id="ukValue" inputmode="decimal" placeholder="contoh: 3,55"></label><label>Satuan<select id="ukUnit"><option value="meter">meter</option><option value="kilometer">kilometer</option><option value="centimeter">sentimeter</option></select></label></div>
      <div class="row"><label>Warna<input type="color" id="ukColor"></label><label>Panah<select id="ukHeads"><option value="both">Dua ujung</option><option value="end">Ujung akhir</option><option value="none">Tanpa panah</option></select></label></div>
      <label>Tebal<input type="range" id="ukWidth" min="2" max="16" step="0.5"></label>
      <p class="help">Geser titik biru di panorama. Tarik titik putih kecil untuk menambah titik. Klik dua kali pada titik biru untuk menghapusnya. Tulisan angkanya juga bisa digeser.</p>
      <div class="row"><button type="button" id="ukFlip">Balik arah</button><button type="button" id="ukDrop">Hapus garis</button></div>
    </div>
    <h2>Kamera</h2>
    <div class="row"><button type="button" id="ukView">Pakai pandangan sekarang</button><button type="button" id="ukLook">Lihat pandangannya</button></div>
    <label class="check"><input type="checkbox" id="ukFollow">Kamera mengikuti garis panjang dari ujung ke ujung</label>
    <label class="check"><input type="checkbox" id="ukClean">Sembunyikan menu selama garis tampil</label>
    <label><span>Lama gerak: <output id="ukTimeOut"></output> detik</span><input type="range" id="ukTime" min="2" max="15" step="0.5"></label>
    <label><span>Geser pandangan di HP: <output id="ukShiftOut"></output>°</span><input type="range" id="ukShift" min="-30" max="30" step="1"></label>
    <button type="button" class="primary" id="ukPlay">Coba animasi</button>
    <button type="button" id="ukRemove">Hapus tombol dan semua garisnya</button>
  </div>
  <div class="row"><button type="button" id="undo" disabled>Urungkan</button><button type="button" class="primary" id="save" disabled>Simpan</button></div>
  <div id="msg" role="status"></div>
</aside>
<script>window.OBJ3D_STATE = <?= json_encode($state, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="assets/js/obj3d-editor.js?v=<?= filemtime(__DIR__ . '/assets/js/obj3d-editor.js') ?>"></script>
</body>
</html>
