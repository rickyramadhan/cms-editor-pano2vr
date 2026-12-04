# Aturan DSD (paket offline Pasflix / pesawat)

Perintah ke AI: **"bangun dsd lokasi <slug>"** (atau "bangun dsd badung", "bangun dsd jakarta pantai-xxx"). AI mengikuti dokumen ini.
Bisa juga tanpa AI: menu CMS **Export DSD** (pilih lokasi, klik "Buat DSD yang dipilih").

## Apa itu DSD
Salinan statis satu lokasi untuk aplikasi Pasflix (Pelita Air, jalan offline di pesawat). Komposisi file sama dengan versi online
(`<lokasi>/`, `assets/`, `smart-kit/`, `govirtual-ai/`, `webview/`); cara menyajikan (HTTP atau file) urusan Pasflix.
Keluaran ke folder TERPISAH: `<akar wilayah>-dsd` (mis. `C:/xampp/htdocs/badung` -> `C:/xampp/htdocs/badung-dsd`). Sumber tidak pernah diubah.

## Cara membangun
```
C:/xampp/php/php.exe tools/dsd/build-dsd.php <slug> [--src C:/xampp/htdocs/<wilayah>] [--out C:/xampp/htdocs/<wilayah>-dsd] [--max-level 1875] [--max-video 1440] [--dry]
```
- Satu perintah = satu lokasi. Jalankan per lokasi; bagian bersama (`assets`, `smart-kit`, `govirtual-ai`, `webview`) ditimpa, tidak dihapus, jadi lokasi DSD lain tetap utuh.
- `--dry` hanya menghitung. Laporan hasil: `<out>/<slug>/DSD-INFO.txt` (ukuran, level tile yang dibuang, host eksternal yang tersisa, catatan).
- Lewat CMS: `dsd-export.php` -> `tools/dsd/run-job.php` (latar belakang) -> `build-dsd.php`. Log tampil di halaman.
- Setelah build SELALU baca baris `CATATAN` / `patch DSD tidak cocok` di keluaran dan di DSD-INFO.txt. Itu tanda wilayah lain butuh penyesuaian (lihat bawah).

## Aturan isi DSD (keputusan pemilik)
Dimatikan / dibuang:
- Semua yang butuh internet: cuaca (chip HUD + header), berita, CCTV, Kata Kreator (YouTube/TikTok), peta online (ubin OSM/Esri kosong), tautan Maps, font Google (diganti font lokal `tools/dsd/fonts`).
- AI Guide lengkap (panel `guide.js/guide.css`) dan SEMUA tanya-jawab: Kirana hanya bercerita dari panorama ke panorama (dari `scene-guide`), tanpa kotak tanya, saran pertanyaan, "Tanya lagi", "Riwayat & balas".
- Tur lain (hotspot "lokasi terdekat" dikosongkan), cadangan (`.*backup*`, `_original`), semua `.php`/api.
- Level tile terbesar (> `--max-level`, default 1875 px) dan rendisi video 360 di atas `--max-video` (default 1440p).

Tetap ada (jangan dibuang): video teaser (sama), audio/narasi, 4 bahasa, Kirana, konten Smart Kit, Objek Info (`webview/objinfo.html?info=<id>`), popup Destinasi (hanya lokasi yang sudah dibangun), Paspor, Tourism Guide (daftar tetap, tautan Maps mati).
Tautan ke situs luar (mis. Layanan Publik) tetap bisa diklik tapi menampilkan pemberitahuan "butuh internet, coba lagi setelah sampai tujuan / tidak di pesawat" (`window.__dsdNote`, di `tools/dsd/offline/dsd-lite.js`).

## Cara kerja (agar bisa disesuaikan)
- `tools/dsd/build-dsd.php`: seluruh builder. Tahap 1-8 dicetak di log. Patch teks ke berkas keluaran lewat `$patch(<berkas>, [[cari, ganti]])`; bila teks tidak ditemukan builder mencatat `patch DSD tidak cocok di ...` (tidak gagal).
- `tools/dsd/offline/offline-ai.js`: mencegat `fetch` ke `tour-chat.php` / `ai-status.php`, menjawab lokal dari `window.GV_OFFLINE_DATA` (dibangun builder -> `govirtual-ai/tours/<slug>/data/offline-ai-data.js`), menolak cepat permintaan ke host online. Dipakai Kirana untuk bercerita per scene.
- `tools/dsd/offline/dsd-lite.js/.css`: menyembunyikan UI tanya-jawab dan chip cuaca, menyediakan `__dsdNote`.
- `tools/dsd/fonts/` (+ `fetch-fonts.py`): font lokal subset latin (OFL). Builder memasangnya ke semua html/css dan menimpa `smart-kit/fonts/gf.css`.
- Webview: `data.json` disaring ke lokasi yang sudah dibangun, gambar yang dirujuk saja yang disalin, `tours.php` -> `tours.json`, Leaflet lokal (`smart-kit/lib/leaflet`), ubin peta diganti gambar kosong, `OI_WEBVIEW` -> `objinfo.html?info=`.
- Daftar tur di `_region.json` (`REGION.tours`, `DESTINATIONS.items`) = semua lokasi yang sudah ada di folder keluaran.

## Wilayah lain (Jakarta, Kotabaru, Karawang, Makassar, dst.)
Builder dibuat dan diuji untuk **Badung** (`pantai-kuta`; `air-terjun-goa-gong-sulangai`, `water-blow-peninsula-nusa-dua` hanya dibangun, belum dibuka satu per satu). Wilayah lain memakai front-end Smart Kit yang berbeda, jadi beberapa patch Badung tidak cocok. Langkah untuk wilayah baru:
1. Bangun dulu: `--src C:/xampp/htdocs/<wilayah>`. Catat semua `patch DSD tidak cocok` dan host eksternal di DSD-INFO.txt.
2. Samakan hasilnya dengan aturan isi di atas, dengan membuat patch khusus wilayah itu di blok `// ---------- DSD: tanpa tanya-jawab ...` (jangan mengubah `smart-kit` sumber / versi online). Titik yang pasti berbeda:
   - Menu: Badung `frontends/badung-ui/pages/menu.html` (tab di `const TABS`). Jakarta memakai `m-menu.js` (`TABS`: layanan, cctv, berita, agenda, trans). Buang berita/CCTV, biarkan tab lain sesuai fiturnya.
   - HUD/header cuaca: Badung `shell.html` (`#wxb`) dan `hud.js` (`.smt-wx`, hanya muncul bila `FEATURES.live`; builder sudah mengisi `features.live=false`). Cek HUD wilayah lain.
   - Tourism Guide: Badung `pages/guide.html` (`maps`) dan `m-guide.js` (`goExternal`). Cek `REGION.guide.openExternal` di wilayah lain.
   - Destinasi: Badung `m-kategori.js` (data `DESTINATIONS.items`, varian `spotlight` untuk Jakarta) + `webview/kategori.html` bila ada. Periksa `DESTINATIONS` wilayah lain punya `items[]` dengan `slug`.
   - Objek Info: cek `oi-config.js` (`OI_WEBVIEW`) dan apakah wilayah punya folder `webview`.
   - Pemandu: cek apakah tur memakai blok `GOVIRTUAL AI` di `index.html` (builder membuang `guide.js/guide.css`).
3. Fitur yang tidak ada di wilayah itu cukup dilewati (patch tidak cocok = aman), tapi pastikan tidak ada tombol mati: buka tur di browser (gerbang suara: klik "Tanpa suara"), uji Kirana, menu, Tourism Guide, Destinasi, Objek Info, video 360, dan cek tab Network: tidak boleh ada permintaan ke luar (open-meteo, openstreetmap, arcgisonline, googleapis/gstatic, youtube, tiktok).
4. Kabari pemilik bila ada fitur wilayah itu yang butuh keputusan baru (mis. peta offline).

## Belum selesai / catatan
- Ubin peta Leaflet (peta mini, popup Destinasi, Tourism Guide) kosong tanpa internet; keputusan peta offline (gambar statis / matikan) belum dibuat.
- Teaser (`video/desktop.mp4`) dan audio belum dikompres (butuh ffmpeg; tidak terpasang di laptop ini). Pemilik: "teaser tetap sama".
- Belum ada ZIP otomatis di menu CMS; salin folder `<wilayah>-dsd` apa adanya.
- Tampilan akhir (zoom maksimum setelah level terbesar dibuang, Kirana, Destinasi, menu) belum diperiksa manual lewat UI penuh karena gerbang suara tidak bisa diklik oleh browser otomatis; periksa di browser biasa.
- Rebuild: lokasi yang sama ditimpa; build yang dihentikan tengah jalan aman diulang.
