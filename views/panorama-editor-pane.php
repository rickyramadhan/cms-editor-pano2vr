<?php
/**
 * Panorama Editor › sub-tab "Editor Panorama": satu editor di tur asli untuk semua yang ada di panorama (satu halaman dengan daftar pano.xml Audit).
 *   - Hotspot (darat, drone, drone ke darat, lokasi lain): geser, tambah, hapus, judul, tujuan, ukuran, arah tiba, salin/tempel
 *   - Objek Info (WebElement): geser posisinya langsung di tur
 *   - Video 360 (assets/360/hotspots.json) dan lokasi terdekat (panorama drone, pano.xml <gvnearby>): tambah, geser, hapus
 *   - Cek tabrakan: mesin Kalibrasi dijalankan di panorama yang sedang dibuka; hasilnya jadi perubahan yang belum tersimpan
 * Mesinnya editor "Edit di panorama" (assets/js/hotspot-live-editor.js + hotspot-live-agent.js) dalam mode halaman (#hlInline);
 * skrip + #hlState dimuat sekali oleh panel daftar Panorama & Hotspot (views/app.php). Tur baru dimuat saat sub-tab ini dibuka.
 * ?tab=panorama (index.php) = Audit dengan sub-tab ini terbuka. Daftar URL Lokasi = sub-tab URL Lokasi; isi Objek Info, video, blur, dan perbaikan massal tetap di tab asalnya.
 */
$peLoc = rawurlencode((string) $selectedId);
?>
<div class="pe-unified" id="peUnified">
    <div class="pe-unified-bar">
        <details class="pe-tools">
            <summary><i data-lucide="wrench" aria-hidden="true"></i>Alat lain</summary>
            <nav aria-label="Alat panorama lain">
                <a href="?tab=object&amp;lokasi=<?= e($peLoc) ?>"><i data-lucide="scan-search" aria-hidden="true"></i>Isi Objek Info</a>
                <a href="?tab=video360&amp;lokasi=<?= e($peLoc) ?>"><i data-lucide="video" aria-hidden="true"></i>Kelola Video 360</a>
                <a href="?tab=kalibrasi&amp;lokasi=<?= e($peLoc) ?>&amp;kal=layout"><i data-lucide="compass" aria-hidden="true"></i>Perbaiki semua panorama</a>
                <a href="?tab=kalibrasi&amp;lokasi=<?= e($peLoc) ?>&amp;kal=blur"><i data-lucide="scan-face" aria-hidden="true"></i>Blur privasi</a>
            </nav>
        </details>
    </div>
    <div class="pe-unified-host" id="hlInline"></div>
</div>
