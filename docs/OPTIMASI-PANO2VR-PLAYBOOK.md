# Playbook Optimasi Virtual Tour Pano2VR & Smart Kit

Dokumen ini merangkum seluruh audit, reverse-engineering `pano2vr_player.js`, optimasi loading, kompresi video, perbaikan 144 Hz FPS/popup, dan integrasi CMS yang telah diterapkan & diverifikasi pada proyek **Badung** (`badung.govirtual.id`, 50 lokasi + `maps-badung`).

Dirancang agar **agent lain atau developer** dapat langsung menerapkan standar yang sama ke proyek wilayah lain (**Jakarta**, **Kotabaru**, **Semarang**, atau wilayah baru) tanpa mengulangi jebakan yang sudah ditemukan.

---

## 1. Ringkasan Hasil Terukur (Studi Kasus Badung)

| Aspek | Sebelum | Sesudah |
|---|---|---|
| Total 51 video `desktop.mp4` | **9,84 GB** (maks 377 MB/lokasi) | **650,5 MB** (−93,5%, 1080p tajam + `+faststart`) |
| Intro video saat buka halaman | `preload="auto"` menyedot 190–300 MB sebelum klik | `preload="metadata"` + poster frame-0 (`video/poster.webp`) + abort stream saat *Lewati* |
| Start `pano.xml` | Menunggu `window.load` + cache-bust `Date.now()` | `<link rel="preload" as="fetch">` + langsung jalan + cacheable (`-opt2`) |
| Kembali ke panorama sebelumnya | Hapus tekstur GPU (`gl.deleteTexture`) → decode & upload ulang | **0 ms instan** dari WebGL VRAM LRU Pool (`__p2vrVram2`: 420 desktop / 180 mobile) |
| Drag / pan di monitor 144 Hz | Stuttering + inertia mati 2,4× terlalu cepat (hardcoded 60 Hz) | **144 Hz mulus 1:1** (`dt`-normalized `Qu()`, `pi()` tanpa reflow 144×/dtk, blur mati saat drag) |
| Popup Objek Info, Information, Destination | Lag (3 lapis full-screen `backdrop-filter` + 100× blur kartu) | Instan GPU `translate3d`, 0 `backdrop-filter` berat, pre-warm idle |
| Error 404 konsol | 6× video `.webm`/`.mp4`, `hub.json`, `semarang-destinations.json`, 1.091 thumb hotspot | **0× 404** |

### Referensi Commit Git
- **`cms-editor-pano2vr`**: `7b304ca` → `1dee53a` → `9799c50` → `c4f88b1` → `f302d2b` → `3ff2c1d` → `b35dfbb`
- **`badung`**: `ea5b1fb` → `27aeac3` → `e1b1cce` → `df20cc0` → `a02ed92` → `7e74ad7`
- **`smart-kit`**: `bdf9039` → `72142e5`

---

## 2. Jebakan Penting (DILARANG Diulangi!)

Temuan nyata dari pengujian live & localhost hari ini — wajib dipatuhi agent berikutnya:

1. **JANGAN pakai Service Worker `CacheStorage` untuk tile `/tiles/*.webp` di Windows Chrome**:
   - `cache.match(req, { ignoreSearch: true })` pada `CacheStorage` berisi ratusan/ribuan tile melakukan **linear disk scan O(N) per tile** (50× scan/panorama), membuat tab baru normal jauh lebih lambat daripada `Ctrl+Shift+R`.
   - **Solusi benar**: Gunakan **native HTTP cache Chrome (O(1) C++)** lewat `.htaccess` / Caddy (`image/webp` 30 hari) + **WebGL VRAM LRU Pool (`__p2vrVram2`)** di `pano2vr_player.js`. Berkas `sw.js` hanya dipakai sebagai **self-unregistering cleanup SW** untuk membersihkan SW lama pengunjung.
2. **JANGAN set `preload="none"` + `video.load()` sebelum `video.play()`**:
   - Memicu `AbortError` atau macet saat user klik *Nyalakan suara* pada MP4 besar.
   - **Solusi benar**: Gunakan `preload="metadata"` dan panggil `video.play()` langsung di handler klik tanpa `video.load()`.
3. **JANGAN set `l_1` (`937px`, 24 tile) menjadi `preload="1" predecode="1"` di `pano.xml`**:
   - Memaksa Pano2VR decode 24 tile sekaligus tiap pindah node (berat di CPU). Biarkan hanya `l_0` (`468px`, 6 tile) yang `preload="1" predecode="1"`.
4. **JANGAN prefetch tile tanpa query `?ts=` yang sama dengan `pano.setQueryParameter("ts=...")`**:
   - Beda query string = 100% cache miss di HTTP cache browser (download 2×).
5. **JANGAN prefetch massal semua node / `l_2` atau panggil `new Image().decode()` massal di background**:
   - Menyumbat 6 slot HTTP/1.1 localhost XAMPP & main thread. Prefetch harus pasca-intro, maks 4 tetangga langsung (`l_0` + `l_1`), concurrency 2, dan **wajib `AbortController.abort()`** seketika saat `beforechangenode`/`changenode`.
6. **JANGAN simpan backup video asli (`video/_original/`) di dalam folder proyek**:
   - Rawan ikut ter-upload (10 GB!). Simpan di luar folder proyek: `C:/xampp/htdocs/_<project>-video-originals/<slug>/desktop.mp4`.
7. **JANGAN menimpa `pano2vr_player.js` / `pano.xml` tanpa bump query `?ts=<asli>-opt2` di `index.html`**:
   - Browser/CDN akan menyajikan file lama dari disk cache sampai user menekan `Ctrl+Shift+R`.

---

## 3. Arsitektur Optimasi 7 Lapisan

### Lapisan 1 — Engine Optimasi Natif di CMS (`cms-editor-pano2vr`)
Sudah terpasang di menu **Media & Tools › Optimasi Loading** (`?tab=loading`):
- [optimizer.php](file:///c:/xampp/htdocs/cms-editor-pano2vr/optimizer.php):
  - `fast_state`: memindai 8 aset bersama + 5 cek per lokasi (`preload`, `instantXml`, `144Hz XML`, `loader`, `player VRAM`) + ukuran `video/desktop.mp4`.
  - `fast_apply`: 1-klik menerapkan semua patch ke `index.html`, `pano.xml`, `pano2vr_player.js`, mengisi thumbnail hotspot 404, serta aset bersama.
  - `fast_video`: kompresi 1-klik `video/desktop.mp4` via FFmpeg (`C:/ffmpeg/bin`) + backup di luar proyek + ekstrak `video/poster.webp`.
- [views/optimizer.php](file:///c:/xampp/htdocs/cms-editor-pano2vr/views/optimizer.php) & [assets/js/optimizer.js](file:///c:/xampp/htdocs/cms-editor-pano2vr/assets/js/optimizer.js): UI status `Sudah dioptimasi` / `Sebagian` / `Belum / Baru` + tombol 1-klik **`⚡ Optimasi Semua yang Belum (N)`** & **`🎬 Kompres`**.
- [views/app.php](file:///c:/xampp/htdocs/cms-editor-pano2vr/views/app.php): **banner peringatan otomatis di Dashboard** bila ada lokasi belum dioptimasi / tertimpa export ulang Pano2VR.
- [assets/js/smart-hub.js](file:///c:/xampp/htdocs/cms-editor-pano2vr/assets/js/smart-hub.js): peringatan **`Export baru · Wajib update`** + banner peringatan ke Smart Hub & Optimasi Loading + checkbox **Select All** di header tabel.
- Template siap salin: `tools/fastload/sw.js`, `tools/fastload/pano-prefetch.js`, `tools/fastload/patch-player-vram.mjs`.

### Lapisan 2 — Reverse-Engineering & Patch `pano2vr_player.js` (Pano2VR `7.1.12`)
Diterapkan otomatis oleh `optimizer.php` (`fastApplyTour`) atau CLI `node tools/fastload/patch-player-vram.mjs <path/pano2vr_player.js>`:
1. **In-node cache & concurrency**: `this.Dn=5;this.pe=0;this.Gr=50;` → `this.Dn=8;this.pe=0;this.Gr=180;` (1 panorama `l_2` = 96 tile, tidak lagi buang tile saat putar 360°).
2. **Persistent WebGL VRAM LRU Pool (`gl.__p2vrVram2`)**:
   - Di `ck(a,b,e)`: simpan `a._u = e`; bila `gl.__p2vrVram2.get(e)` ada → langsung pakai `WebGLTexture` tanpa `new Image()` / decode / `texImage2D` (**0 ms revisit seperti 3DVista**).
   - Di `Js(a)`: **hapus bug bawaan Pano2VR `createElement("canvas") + ctx2d.drawImage()`** yang membuang CPU & GC; simpan `a.Eb` ke `gl.__p2vrVram2` dengan batas LRU **420 tile (desktop) / 180 tile (mobile `<800px`)**, lalu `a.M = null`.
   - Di `$m()`: jangan `deleteTexture` bila tekstur dikelola `__p2vrVram2`.
3. **Upload GPU adaptif `Ks()`**: saat `body.smt-panning` aktif, upload maks **1 tile/frame** (jaga budget 6,9 ms @144 Hz); saat berhenti, **3 tile/frame**.
4. **Zero-reflow di loop utama `pi()`**: cek `this.ia.offsetWidth`/`offsetHeight` hanya tiap 20 frame (`0 === this.Tl % 20`) bukan 144×/detik.
5. **Fisika `Qu()` 144 Hz delta-time normalized (`performance.now()`)**:
   - `dt = Math.min(33, Math.max(1, now - last)) / 16.6667`
   - Drag 1:1 menempel ke pointer: `kd = 1 - Math.pow(0.08, dt)`
   - Zoom responsif: `kz = 1 - Math.pow(0.45, dt)`
   - Inertia meluncur halus di segala Hz: `damp = Math.pow(0.92 * (1 - b.cn), dt)`

### Lapisan 3 — `index.html` & `pano.xml` per Lokasi
Diterapkan otomatis oleh `fastApplyTour`:
- **`index.html`**:
  - Tambah `<link rel="preload" as="fetch" href="pano.xml?ts=<ts>-opt2" crossorigin="anonymous">` di `<head>`.
  - Hapus wrapper `window.addEventListener("load", ...)` & `Date.now()` → panggil langsung `pano.readConfigUrlAsync("pano.xml?ts=<ts>-opt2");`.
  - Bump `pano2vr_player.js?ts=<ts>-opt2`, `template-skin-loader.js?v=11`, `main-loader.js?v=20261210-2` (biarkan `pano.setQueryParameter("ts=<ts>")` tetap memakai `ts` asli agar cache tile valid).
- **`pano.xml`**:
  - `delay="none"` → `delay="previewtrack"` (tahan panorama lama sampai base cube WebGL siap, hilangkan flash abu-abu).
  - `blendtime` → `0.25`.
  - `levelbias="0.400"` → `0.200` & `levelbiashidpi="1.000"` → `0.700` (4× lebih sedikit upload tile `3750px` saat putar cepat; tetap naik `3750px` saat zoom-in).
  - Pastikan level `l_1` (`800–1099px`) tetap `preload="0" predecode="0"`.

### Lapisan 4 — Prefetcher, Cache HTTP, & Pembersih SW
- **`assets/main-loader/main-loader.js`**: ganti `String(Date.now())` ke revisi statis (`'20261210'`) agar 7 skrip data ter-cache; muat `'pano-prefetch.js?v=20261210-3'`.
- **`assets/main-loader/pano-prefetch.js`**:
  - Unregister SW lama otomatis.
  - Tunggu video intro selesai (`TemplateSkin.getState() === 'ready'`).
  - Prefetch `l_0` + `l_1` maks 4 node tetangga langsung dengan query `?ts=` persis (buang akhiran `-optN`), concurrency 2, `priority: 'low'`, dan `AbortController.abort()` saat `beforechangenode`/`changenode`.
  - Hormati `navigator.connection.saveData` & jaringan `2g`/`slow-2g`.
- **`.htaccess`** (atau Caddyfile/Cloudflare di produksi):
  - `*.html` / `*.htm`: `Cache-Control: no-cache, must-revalidate`.
  - JS & CSS: `ExpiresByType ... "access plus 0 seconds"` (revalidasi ETag cepat, tidak nyangkut 7 hari).
  - WebP / JPG / PNG / WOFF2: `access plus 30 days` – `180 days`.
- **`sw.js`** di root proyek: pakai template cleanup (`tools/fastload/sw.js`).

### Lapisan 5 — Video Intro & Poster Seamless (FFmpeg)
- **FFmpeg**: terpasang di `C:/ffmpeg/bin/ffmpeg.exe` & `ffprobe.exe` (otomatis terdeteksi `includes/video-optimizer.php › voFfmpeg()`).
- **Profil encoding standar** (tajam 1080p, turun ~93%, start < 0,3 dtk):
  ```bash
  ffmpeg -hide_banner -nostats -loglevel error -y -i input.mp4 \
    -vf "scale='if(gt(ih,1080),-2,trunc(iw/2)*2)':'if(gt(ih,1080),1080,trunc(ih/2)*2)'" \
    -c:v libx264 -profile:v high -crf 26 -maxrate 3500k -bufsize 7000k -preset medium -pix_fmt yuv420p \
    -c:a aac -b:a 128k -movflags +faststart desktop.mp4
  ```
  *(Tambahkan `,fps=30` di `-vf` hanya bila fps sumber > 31; pertahankan 24/25/30 fps asli.)*
- **Ekstrak poster frame pertama** (`video/poster.webp`):
  ```bash
  ffmpeg -hide_banner -nostats -loglevel error -y -i desktop.mp4 -frames:v 1 -q:v 82 video/poster.webp
  ```
- **`assets/template-skin/template-skin.html` & `template-skin.js`**:
  - `<video preload="metadata">`, `video.poster = 'video/poster.webp'` (fallback `preview.jpg` bila tak ada video).
  - Hanya pasang `<source>` `video/desktop.mp4` secara default (hapus probe `.webm` & `mobile.mp4` yang 404 kecuali diset di `TEMPLATE_SKIN_CONFIG`).
  - Saat `finish()` (user klik *Lewati* / selesai), hentikan unduhan video (`removeAttribute('src')`, hapus `<source>`, `video.load()`).

### Lapisan 6 — Smart Kit 144 Hz, Popup Cepat, & Anti-404
Semua sudah masuk ke repo master **`C:/xampp/htdocs/smart-kit`** (`bdf9039` + `72142e5`):
- **`smart.css`**: matikan `backdrop-filter` selama `body.smt-panning` pada `.smt-root *`, `.ggskin *`, `.tour-chat__ai-btn`; hapus `backdrop-filter` pada `.smt-scrim` & `.smt-sheet` + percepat animasi `0,18–0,22 dtk` GPU `translate3d`.
- **`guard.js`**: tambah kelas `body.smt-panning` saat drag/wheel di `#container` (+700 ms inertia), pause `check()` selama drag, naikkan interval `180 → 450 ms`.
- **`map.js`, `orbit.js`, `pinlayer.js`, `companion.js`**: cache hasil ukuran DOM & sudut, pakai `translate3d`, naikkan interval `hideOld`/`tagHS` ke 2.500 ms, skip `companion.js` `pointermove` saat `smt-panning`.
- **`fonts/jakarta.css` + `plus-jakarta-sans-400-800.woff2`**: ganti 5 file `.ttf` normal ke 1 variable WOFF2 (27 KB).
- **`frontends/badung-ui/css/badung.css`**: hapus `backdrop-filter` di `.pg` & `.x`, percepat `pg-in`/`rise` ke `0,20–0,24 dtk`.
- **`frontends/badung-ui/js/destination-popup.js`**: hapus `backdrop-filter` scrim, ganti `Date.now()` → `v=20261210-3`, tambah idle pre-warm iframe.
- **`webview/kategori.html`**: hapus 50× `.card .thumb::before` (`filter: blur(14px)` + `var(--img)` yang mematahkan `loading="lazy"`), hapus 50× `backdrop-filter` di `.visit`, tambah `content-visibility: auto`, tambah `setBgSmooth()` (preload+decode sebelum ganti latar → 0 kedip mobile), hapus `max-height` gepeng di desktop agar foto potret `13:15` utuh.
- **`assets/main-loader/oi-config.js` & `custom.css`**: hapus delay 150 ms, hapus `backdrop-filter` di `#oi-layar`, hover prefetch (`prefetchOi`), pertahankan `src` iframe saat ditutup (0 ms buka ulang), pause `skalaPeriksa`/`rapatPeriksa` saat `smt-panning`, hapus `@import` Poppins duplikat.
- **`govirtual-ai/frontend/guide.js`**: guard `if (!_cfg.catalogPath) return Promise.resolve(null);` (hapus 404 `semarang-destinations.json`).
- **Anti-404 paket & hotspot**: pastikan `smart-kit/packs/<wilayah>/<slug>/hub.json` ada (`{}` bila kosong) dan isi `images/ht_node_thumb_1_<node>_<hs>.webp` yang hilang (otomatis di `fastApplyTour`).

---

## 4. Langkah Eksekusi untuk Wilayah Lain (Jakarta / Kotabaru / Proyek Baru)

Agent berikutnya cukup jalankan urutan ini untuk wilayah `<slug>` (mis. `jakarta` atau `kotabaru`):

1. **Sync Smart Kit terbaru**:
   - Pastikan `C:/xampp/htdocs/smart-kit` di `origin/main` terbaru (`>= 72142e5`), lalu salin pembaruan `smart-kit` ke `C:/xampp/htdocs/<wilayah>/smart-kit/` (ingat: folder `smart-kit/` biasanya di-`.gitignore` di repo wilayah, jadi wajib sync manual saat deploy ke server!).
   - Untuk frontend wilayah lain (mis. `frontends/jakarta/css/jakarta.css`), cek apakah ada `backdrop-filter: blur(...)` full-screen di `.pg` / overlay popup — hapus/ganti latar semi-solid seperti di `badung.css`.
2. **Jalankan Optimasi 1-Klik di CMS**:
   - Buka CMS → pilih project `<wilayah>` → menu **Optimasi Loading** (`?tab=loading`).
   - Klik **Perbarui Aset Bersama** (memasang `sw.js` cleanup, `pano-prefetch.js`, update `main-loader.js`, `template-skin.html`, `guide.js`, dan font WOFF2).
   - Klik **`⚡ Optimasi Semua yang Belum`** (mem-patch semua `index.html`, `pano.xml`, `pano2vr_player.js`, dan mengisi thumbnail hotspot 404).
3. **Terapkan patch `template-skin.js` & `oi-config.js` & `.htaccess`** (bila wilayah memakai `assets/template-skin/` dan `assets/main-loader/` terpisah):
   - Cek `template-skin.js`: pastikan `preload="metadata"`, poster `video/poster.webp`, tanpa probe `.webm`/`mobile.mp4` bila tidak ada, tanpa `video.load()` sebelum `video.play()`, dan abort stream di `finish()`.
   - Cek `oi-config.js`: hapus delay 150 ms & `backdrop-filter` `#oi-layar`, tambahkan `prefetchOi`, pertahankan `src` iframe saat ditutup.
   - Cek `.htaccess`: `Cache-Control: no-cache, must-revalidate` untuk `.html`, `0 seconds` untuk JS/CSS, `30–180 days` untuk WebP/WOFF2.
4. **Kompres video `desktop.mp4` + ekstrak `video/poster.webp`**:
   - Bisa 1-klik per lokasi di CMS (`🎬 Kompres`), atau jalankan batch Node/FFmpeg dengan backup di `C:/xampp/htdocs/_<wilayah>-video-originals/` (di luar folder proyek!).
5. **Jika ada halaman Destination / Kategori (`webview/kategori.html`)**:
   - Terapkan checklist Lapisan 6: hapus blur massal kartu, pakai `content-visibility: auto`, `setBgSmooth()`, dan pastikan rasio `.card .thumb` sesuai rasio asli thumbnail.
6. **Verifikasi & Deploy**:
   - Cek di tab baru Chrome **tanpa `Ctrl+Shift+R`**: buka 3 lokasi lewat Destination, cek Network tab (0× 404, tidak ada double-download), klik *Nyalakan suara* (video langsung jalan dari poster frame-0), drag cepat di 144 Hz, pindah A → B → C → balik B (instan dari VRAM), buka popup Objek Info, Information, dan Destination.
   - Saat deploy ke server produksi: `git pull` **plus** sync manual folder yang di-`.gitignore` (`smart-kit/`, `govirtual-ai/`, `*/video/{desktop.mp4,poster.webp}`, `*/images/ht_node_thumb_1_*.webp`), lalu purge cache CDN bila memakai Cloudflare/Caddy cache.
