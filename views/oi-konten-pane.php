<?php
/**
 * Panel "Daftar Konten" di tab Object Informasi (hanya baca): status data tiap objek.
 * Variabel dari views/app.php: $oiKonten (hasil oiKontenReport, digabung oiKitMergeKonten), $oiLangs (kode => label),
 * $oiKit / $oiKitMode (laporan pin Smart Kit + spreadsheet acuan, includes/oi-kit.php; null bila lokasi memakai WebElement).
 *
 * Mode pin Smart Kit (mis. Karawang): Objek Info = pin info di packs/<wilayah>/<lokasi>/pins.js (kartu teks). Tiap pin divalidasi
 * (panorama, posisi, teks Indonesia, terjemahan) dan dicocokkan dengan spreadsheet acuan: mana yang sudah ada di tur, mana yang belum.
 */
$okcSummary = $oiKonten['summary'];
$okcKit = $oiKitMode ?? false;
$okcAcuan = $okcKit ? ($oiKit['acuan'] ?? null) : null;
$okcStatusLabel = $okcKit
    ? ['lengkap' => 'Lengkap', 'sebagian' => 'Terjemahan kurang', 'kosong' => 'Tidak tampil benar', 'belum' => 'Belum ada di tur']
    : ['lengkap' => 'Lengkap', 'sebagian' => 'Perlu dilengkapi', 'kosong' => 'Pemeliharaan'];
$okcDate = static function (string $iso): string {
    $t = strtotime($iso);
    if ($t === false) return $iso;
    $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return (int) date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y', $t);
};
?>
<div id="oiPaneKonten" class="okc" role="tabpanel" aria-labelledby="oiTabKonten" hidden<?= $okcKit ? ' data-default="konten"' : '' ?>>
    <div class="okc-head">
        <?php if ($okcKit): ?>
        <p class="okc-lead">Object Informasi lokasi ini berupa <b>pin Smart Kit</b> (kartu teks) dari <code><?= e($oiKit['packFile'] !== '' ? $oiKit['packFile'] : 'pins.json') ?></code>. Daftar ini memvalidasi tiap pin: panorama dan posisinya di tur, judul dan isi bahasa Indonesia, terjemahan tiap bahasa<?= $okcAcuan !== null ? ', serta kecocokannya dengan spreadsheet acuan' : '' ?>.<?php if (empty($oiKit['infoPinOn'])): ?> <b>Pin info sedang dimatikan</b> (<code>REGION.features.infoPin = false</code>), jadi tidak ada yang tampil di tur.<?php endif; ?></p>
        <?php if ($okcAcuan !== null): ?>
        <div class="okc-acuan<?= $okcAcuan['belum'] > 0 ? ' is-warn' : ' is-ok' ?>" role="status">
            <div class="okc-acuan__nums">
                <span><b><?= (int) $okcAcuan['total'] ?></b> di spreadsheet</span>
                <span class="is-ok"><b><?= (int) $okcAcuan['ada'] ?></b> sudah ada di tur</span>
                <span class="<?= $okcAcuan['belum'] > 0 ? 'is-miss' : 'is-zero' ?>"><b><?= (int) $okcAcuan['belum'] ?></b> belum ada</span>
                <?php if ($okcAcuan['luar'] > 0): ?><span class="is-extra"><b><?= (int) $okcAcuan['luar'] ?></b> pin di luar spreadsheet</span><?php endif; ?>
            </div>
            <small>Acuan: <?= e($okcAcuan['sumber'] !== '' ? $okcAcuan['sumber'] : 'spreadsheet Objek Informasi') ?><?= $okcAcuan['diambil'] !== '' ? ', disalin ' . e($okcDate($okcAcuan['diambil'])) : '' ?><?php if ($okcAcuan['url'] !== ''): ?> · <a href="<?= e($okcAcuan['url']) ?>" target="_blank" rel="noopener">Buka spreadsheet ↗</a><?php endif; ?></small>
        </div>
        <?php endif; ?>
        <?php else: ?>
        <p class="okc-lead">Isi kartu yang tampil saat pin Object Info diklik datang dari halaman webview <code>webview/objinfo/&lt;info-id&gt;</code>, yang membaca <code>webview/json/objinfo/&lt;info-id&gt;.json</code>. Daftar ini memeriksa apakah data tiap objek sudah ada; objek tanpa data menampilkan layar pemeliharaan di tur. Untuk mengubah Info ID atau posisi pin pakai tab <b>Editor</b>.</p>
        <?php endif; ?>
        <?php if (!$okcKit || $oiKonten['items'] !== []): ?>
        <div class="okc-tools">
            <div class="okc-filters" role="group" aria-label="Saring daftar konten">
                <button type="button" class="is-on" data-okc-filter="all" aria-pressed="true">Semua <b><?= (int) $okcSummary['total'] ?></b></button>
                <button type="button" data-okc-filter="lengkap" aria-pressed="false">Lengkap <b><?= (int) $okcSummary['lengkap'] ?></b></button>
                <?php if ($okcKit): ?>
                <button type="button" data-okc-filter="belum" aria-pressed="false">Belum ada di tur <b><?= (int) ($okcSummary['belum'] ?? 0) ?></b></button>
                <button type="button" data-okc-filter="perlu" aria-pressed="false">Terjemahan kurang <b><?= (int) $okcSummary['sebagian'] ?></b></button>
                <button type="button" data-okc-filter="pemeliharaan" aria-pressed="false">Tidak tampil benar <b><?= (int) $okcSummary['kosong'] ?></b></button>
                <?php else: ?>
                <button type="button" data-okc-filter="perlu" aria-pressed="false">Perlu dilengkapi <b><?= (int) $okcSummary['sebagian'] ?></b></button>
                <button type="button" data-okc-filter="pemeliharaan" aria-pressed="false">Pemeliharaan <b><?= (int) $okcSummary['kosong'] ?></b></button>
                <button type="button" data-okc-filter="nonaktif" aria-pressed="false">Tidak aktif <b><?= (int) $okcSummary['nonaktif'] ?></b></button>
                <?php endif; ?>
            </div>
            <input type="search" id="okcSearch" class="okc-search" placeholder="Cari objek…" aria-label="Cari objek di daftar konten">
        </div>
        <?php endif; ?>
    </div>

    <?php if ($oiKonten['items'] === []): ?>
        <p class="okc-blank"><?php if ($okcKit): ?>Lokasi ini belum punya Object Informasi: tidak ada di spreadsheet acuan dan belum ada pin info di <code><?= e($oiKit['packFile'] !== '' ? $oiKit['packFile'] : 'pins.json') ?></code>.<?php else: ?>Lokasi ini belum punya record Object Info.<?php endif; ?></p>
    <?php else: ?>
    <div class="okc-list" id="okcList">
        <?php foreach ($oiKonten['items'] as $item):
            $okcSource = (string) ($item['source'] ?? 'record');
            $q = mb_strtolower($item['title'] . ' ' . $item['scene'] . ' ' . $item['target'] . ' ' . $item['infoId']);
        ?>
        <article class="okc-item is-<?= e($item['status']) ?><?= $item['active'] ? '' : ' is-off' ?><?= $okcSource !== 'record' ? ' is-' . e($okcSource) : '' ?>" data-status="<?= e($item['status']) ?>" data-active="<?= $item['active'] ? '1' : '0' ?>" data-q="<?= e($q) ?>">
            <div class="okc-thumb<?= $okcSource !== 'record' ? ' is-text' : '' ?>">
                <?php if ($okcSource === 'kit'): ?><span>Kartu teks</span>
                <?php elseif ($okcSource === 'acuan'): ?><span>Belum ada<br>di tur</span>
                <?php elseif ($item['photo']['exists']): ?><img src="<?= e($item['photo']['url']) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><span>Belum ada foto</span><?php endif; ?>
            </div>
            <div class="okc-main">
                <header class="okc-top">
                    <h4><?= e($item['title'] !== '' ? $item['title'] : $item['route_key']) ?></h4>
                    <span class="okc-badge is-<?= e($item['status']) ?>"><?= e($okcStatusLabel[$item['status']] ?? $item['status']) ?></span>
                    <?php if (($item['sheet'] ?? null) === true && $okcSource === 'kit'): ?><span class="okc-badge is-sheet" title="Judul cocok dengan kolom OBJEK di spreadsheet acuan">Sesuai spreadsheet</span><?php endif; ?>
                    <?php if (($item['sheet'] ?? null) === false): ?><span class="okc-badge is-extra" title="Judul pin tidak ada di spreadsheet acuan">Di luar spreadsheet</span><?php endif; ?>
                    <?php if (!$item['active']): ?><span class="okc-badge is-off" title="Tidak dipakai di tur; hanya data pendukung">Tidak aktif</span><?php endif; ?>
                </header>
                <?php if ($okcSource === 'kit'): ?>
                <p class="okc-meta"><?= e($item['scene'] !== '' ? $item['scene'] : 'Panorama belum dipilih') ?> · pin <code><?= e($item['target']) ?></code><?php if (!empty($item['pos'])): ?> · <?= e($item['pos']['pano']) ?>, pan <?= e(number_format((float) $item['pos']['pan'], 0)) ?>°, tilt <?= e(number_format((float) $item['pos']['tilt'], 0)) ?>°<?php endif; ?></p>
                <?php elseif ($okcSource === 'acuan'): ?>
                <p class="okc-meta"><?= e($item['scene'] !== '' ? $item['scene'] : 'Spreadsheet acuan') ?></p>
                <?php else: ?>
                <p class="okc-meta"><?= e($item['scene'] !== '' ? $item['scene'] : 'Panorama belum dipilih') ?> · <?= e($item['target'] !== '' ? $item['target'] : 'tanpa target') ?> ·
                    <?php if ($item['infoId'] !== ''): ?><a href="<?= e($item['pageUrl']) ?>" target="_blank" rel="noopener" title="Buka halaman webview objek ini">objinfo/<?= e($item['infoId']) ?> ↗</a><?php else: ?>Info ID kosong<?php endif; ?></p>
                <?php endif; ?>
                <?php $okcIdText = $item['texts']['id'] ?? (reset($item['texts']) ?: null); if ($okcIdText !== null): ?><p class="okc-desc"><?= e($okcIdText['desc']) ?></p><?php endif; ?>
                <?php if ($okcSource !== 'acuan'): ?>
                <div class="okc-langs" aria-label="Kelengkapan bahasa">
                    <?php foreach ($oiLangs as $code => $label): ?><span class="okc-lang<?= !empty($item['langs'][$code]) ? ' is-on' : '' ?>" title="<?= e($label) ?>: <?= !empty($item['langs'][$code]) ? 'terisi' : 'belum diisi' ?>"><?= e(strtoupper((string) $code)) ?></span><?php endforeach; ?>
                    <?php if ($okcSource === 'record'): ?><span class="okc-lang okc-foto<?= $item['photo']['exists'] ? ' is-on' : '' ?>" title="Foto: <?= $item['photo']['exists'] ? 'ada' : 'belum ada' ?>">FOTO</span><?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if ($item['notes'] !== []): ?><ul class="okc-notes"><?php foreach ($item['notes'] as $note): ?><li><?= e($note) ?></li><?php endforeach; ?></ul><?php endif; ?>
                <?php if ($item['texts'] !== [] && $okcSource !== 'acuan'): ?>
                <details class="okc-more"><summary>Lihat isi tiap bahasa</summary>
                    <dl>
                        <?php foreach ($item['texts'] as $code => $text): ?>
                        <dt><?= e(strtoupper((string) $code)) ?></dt>
                        <dd dir="auto"><b><?= e($text['title']) ?></b><br><?= e($text['desc']) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </details>
                <?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="okc-blank" id="okcEmpty" hidden>Tidak ada objek untuk saringan ini.</p>
    <?php endif; ?>
</div>
