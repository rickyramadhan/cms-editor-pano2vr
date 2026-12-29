<?php
// Uji: php tools/test-obj3d.php
require __DIR__ . '/../includes/obj3d.php';
$obj = ['id' => 'a1', 'type' => 'text', 'pan' => 10, 'tilt' => -200, 'text' => '</script>', 'action' => ['type' => 'none'], 'evil' => 1];
$out = obj3dClean(['nodes' => ['node1' => ['objects' => [$obj], 'spots' => ['Point01' => ['roll' => 0]]]]]);
$o = ((array) $out['nodes'])['node1']['objects'][0];
if ($o['tilt'] !== -90.0 || isset($o['evil']) || (array) ((array) $out['nodes'])['node1']['spots'] !== []) exit("GAGAL: pembersihan\n");
foreach ([['src' => '../x.php', 'type' => 'image'], ['action' => ['type' => 'url', 'value' => 'javascript:alert(1)']], ['id' => '<x>']] as $bad) {
    try { obj3dClean(['nodes' => ['n' => ['objects' => [$bad + $obj]]]]); exit('GAGAL: diterima ' . json_encode($bad) . "\n"); } catch (RuntimeException) { }
}
$dir = sys_get_temp_dir() . '/obj3d-uji-' . getmypid();
mkdir($dir);
file_put_contents("$dir/index.html", "<body></body>");
obj3dWrite($dir, $out);
obj3dWrite($dir, $out);
$html = file_get_contents("$dir/index.html");
if (substr_count($html, 'data-obj3d') !== 1 || obj3dRead($dir)['nodes']['node1']['objects'][0]['text'] !== '</script>' || str_contains(strtok(file_get_contents("$dir/obj3d.js"), "\n"), '</script>')) exit("GAGAL: tulis/baca\n");
unlink("$dir/index.html"); unlink("$dir/obj3d.js"); rmdir($dir);
echo "OK\n";
