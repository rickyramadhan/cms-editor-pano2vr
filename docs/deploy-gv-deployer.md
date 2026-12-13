# Deploy ke server lewat GV Deployer (SOP untuk agen AI)

Dokumen ini dipakai bila pengguna meminta: "deploy ke server", "upload ke domain deployer", atau "deploy lokasi X".
Urutan kerja wilayah baru secara keseluruhan: `smart-kit/docs/PLAYBOOK-WILAYAH-BARU.md` (repo smart-kit). Contoh yang sudah dijalankan: Badung, 13 Desember 2026 (47 unggahan, semuanya Completed dan cocok dengan lokal).

## 1. Aturan utama

1. **Deploy SEMUA berkas yang berubah, bukan hanya `index.html`.** Satu perubahan biasanya menyentuh beberapa jenis berkas (lihat bagian 4). Sebelum mulai, daftar dulu semua berkas yang berubah, lalu kirim satu per satu sampai daftar habis.
2. **Jangan percaya status "Completed" saja.** Setelah semua terkirim, bandingkan isi berkas di server dengan berkas lokal (bagian 6). Ini wajib.
3. **Pengguna login sendiri.** Agen tidak mengetik kata sandi. Minta pengguna login di Chrome, lalu lanjutkan.
4. **Jangan mengirim cadangan atau berkas sementara**: `*.zip`, `*.bak`, folder `data/backups`, folder `media-backups`. Tidak boleh ada rahasia atau API key di berkas yang dikirim.
5. **Kirim berkas bersama dulu, `index.html` terakhir.** `index.html` memuat nomor versi yang memaksa browser mengambil berkas baru. Bila dikirim lebih dulu, pengunjung bisa menerima halaman baru dengan berkas lama.
6. Mengirim ke server produksi mengubah situs publik. Bila pengguna belum menyebut daftar berkas atau lokasinya, tanyakan dulu.

## 2. Alat

- Dashboard: `https://gv-deployer.teman.dev/dashboard`, bagian **Upload Single File**.
- Alat browser yang bisa memilih berkas dari komputer adalah **Claude in Chrome** (alat `file_upload`). Panel browser bawaan aplikasi Claude tidak bisa memilih berkas lokal.
- Prasyarat: ekstensi Claude in Chrome tersambung (`tabs_context_mcp` tidak mengembalikan "not connected"), dan pengguna sudah login di dashboard.
- `file_upload` hanya membaca berkas di folder yang boleh dibaca sesi agen. Berkas di luar itu (misalnya `C:\xampp\htdocs\...`) ditolak. Salin dulu ke scratchpad sesi, dengan **nama berkas yang sama persis** (nama berkas di server mengikuti nama yang dikirim), lalu cocokkan hash salinan dengan aslinya (`sha256sum`).
- Satu unggahan = satu berkas, maksimum 50 MB. Berkas dengan nama yang sama diganti; versi lama disimpan di cadangan dashboard.
- Mengirim satu folder utuh memakai form "Create New Deployment" (zip dari Google Drive). Itu di luar SOP ini kecuali pengguna memintanya.

## 3. Cara mengirim satu berkas

Form Upload Single File berisi: Domain (pilihan), Folder (teks, diawali `/`, relatif terhadap `public_html` domain itu), File.

1. `navigate` ke dashboard, lalu `find` "Upload Single File form: domain select, folder input, file input, Upload File button". Hasilnya `ref_72` (domain), `ref_97` (folder), `ref_100` (berkas), `ref_102` (tombol). Referensi ini bisa berubah; ambil dari hasil `find` terbaru.
2. `form_input` domain, contoh `badung.govirtual.id`.
3. `form_input` folder, contoh `/kawasan-luar-pura-uluwatu` atau `/assets/template-skin`.
4. `file_upload` ke `ref_100` dengan jalur lengkap berkas di scratchpad. Jangan klik tombol "Choose File".
5. Klik `ref_102`, tunggu sekitar 4 detik. Halaman dimuat ulang. Baris baru muncul di tabel antrean (Queueing, lalu Completed dalam beberapa detik).
6. Banyak berkas bisa dirangkai dalam satu `browser_batch` (navigate, find, isi, upload, klik, tunggu, ulangi). Tunggu maksimum 10 detik per langkah `wait`; rangkaian yang terlalu lama bisa terputus.
7. Baca tabel antrean (`table tbody tr`) setelah tiap rangkaian. Status **Failed** berarti ulangi berkas itu.

Folder di server sama dengan jalur lokal terhadap folder domain. Untuk Badung, `C:\xampp\htdocs\badung\<jalur>` ke folder `/<jalur tanpa nama berkas>`.

## 4. Berkas apa yang harus ikut (Badung)

| Perubahan | Berkas yang dikirim | Folder di server |
|---|---|---|
| Judul/SEO tur | `<slug>/index.html` | `/<slug>` |
| Hotspot/panorama | `<slug>/pano.xml` | `/<slug>` |
| Suara cerita dan Jegeg | `assets/audio/<slug>/cerita/*.mp3`, `.../jegeg/*.mp3`, `vo-info.json` | `/assets/audio/<slug>/...` |
| Cerita tertulis | `smart-kit/packs/badung/<slug>/story.json`, `jegeg.json`, `scenes.js`, dll. | `/smart-kit/packs/badung/<slug>` |
| UI tur (tombol, gyro) | `smart-kit/frontends/badung-ui/shell.html`, `frontend.json`, `js/*.js` | `/smart-kit/frontends/badung-ui[/js]` |
| Mesin cerita | `smart-kit/story.js` dan berkas `smart-kit/*.js` lain | `/smart-kit` |
| Teaser, popup suara | `assets/template-skin/template-skin.js`, `.html`, `template-skin-loader.js` | `/assets/template-skin` |
| Pemuat utama | `assets/main-loader/main-loader.js` | `/assets/main-loader` |
| Video 360 | `assets/360/player/player.js`, `index.html`, `pano2vr-bridge.js` | `/assets/360/player` |

Jumlah audio bisa ratusan berkas per lokasi. Bila pengguna sudah mengunggah folder audio atau `smart-kit` lewat zip, tidak perlu mengirim ulang satu per satu: cukup lakukan pengecekan di bagian 6 dan kirim hanya yang berbeda.

## 5. Cache: wajib naikkan versi

Server (Caddy) mengirim `Cache-Control: public, max-age=43200` (12 jam). Pengunjung lama tetap memakai berkas lama sampai nomor versi di URL berubah. Rantai pemuatan Badung, dan yang harus dinaikkan bila berkas di ujungnya berubah:

| Berkas yang berubah | Nomor versi yang dinaikkan | Ada di |
|---|---|---|
| `template-skin.js` | `template-skin.js?v=NN` | `assets/template-skin/template-skin.html` |
| `template-skin.html` | `SKIN_REV` | `assets/template-skin/template-skin-loader.js` |
| `template-skin-loader.js` | `template-skin-loader.js?v=NN` | tiap `<slug>/index.html` |
| `pano2vr-bridge.js`, `player.js`, `player/index.html` | `pano2vr-bridge.js?v=...` dan `url.searchParams.set('v', ...)` | `assets/main-loader/main-loader.js`, `assets/360/player/pano2vr-bridge.js`, `smart-kit/frontends/badung-ui/js/video360-spots.js` (konstanta `BRIDGE`), dan `player.js?v=` di `player/index.html` |
| `main-loader.js` | `main-loader.js?v=...` | tiap `<slug>/index.html` |
| `shell.html`, `js/*.js` UI | `"version"` | `smart-kit/frontends/badung-ui/frontend.json` |
| `pano.xml` | `pano.xml?ts=...-rN` | tiap `<slug>/index.html` |

Setelah menaikkan angka, kirim berkas yang berubah dan semua `index.html` yang memuatnya. Hanya lokasi yang `index.html`-nya ikut dikirim yang langsung memakai versi baru; lokasi lain baru berganti saat cache 12 jam habis atau pengguna menekan Ctrl+Shift+R.

## 6. Cek wajib sesudah deploy

Lakukan semuanya sebelum melapor "berhasil".

1. **Status antrean.** Semua baris yang baru: Completed, tidak ada Failed.
2. **Isi berkas sama dengan lokal.** Untuk berkas tunggal:
   ```
   l=$(md5sum < berkas | cut -c1-10); v=$(curl -s "https://<domain>/<jalur>?x=$RANDOM" | md5sum | cut -c1-10)
   ```
   Harus sama. Untuk audio dan smart-kit per lokasi jalankan `python tools/deploy/verify-live.py <slug> ...` (membandingkan isi tiap berkas dan melaporkan `BEDA`, `HTTP 404`, atau `ERR`).
3. **Rujukan silang.** Semua node di `scenes.js` ada di `pano.xml`, dan ubin gambarnya ada di server (`tiles/<node>/cf_0/l_0/c_0/tile_0.webp` bernilai 200). Pada 13 Desember 2026, `pano.xml` Uluwatu di server ternyata versi lain (17 panorama, tanpa `node164`), sehingga cerita macet dan panorama tidak pindah. Status Completed tidak menangkap kasus ini; hanya perbandingan isi yang menangkapnya.
4. **Uji fungsi di halaman live**, minimal satu lokasi: buka `https://<domain>/<slug>/index.html`, tunggu popup "Nyalakan suara", pilih "Temani saya berkeliling", dan pastikan panorama pindah serta suara berbunyi (`window.govirtualExternalAudio` berisi `.../cerita/ID-NN.mp3` dengan `paused:false`). Periksa konsol: tidak ada error merah. Browser bisa menampilkan versi lama dari cache; bila ragu pakai Ctrl+Shift+R atau tambahkan `?x=1` ke URL.
5. **Catat hasilnya** ke pengguna: jumlah berkas terkirim, jumlah cocok, dan apa pun yang berbeda atau gagal.

## 7. Jebakan yang sudah pernah terjadi

- Berkas dipilih dari lokasi yang salah, sehingga `pano.xml` di server bukan milik lokasi itu. Selalu bandingkan isi (bagian 6.2).
- Daftar URL yang ditulis Python di Windows berakhiran `\r`; `curl` gagal dengan kode `000`. Hapus `\r` (`tr -d '\r'`).
- `404` pada `smart-kit/packs/badung/<slug>/.pinning.json` normal: berkas titik adalah milik alat lokal dan tidak dideploy.
- `404` pada `assets/audio/<slug>/cerita/index.json` normal: berkas itu tidak dipakai oleh `story.js`.
- Folder tur di server bisa berisi `*.zip` hasil ekspor. Jangan ikut dikirim dan jangan dijadikan acuan versi.
- Bila folder lokasi belum ada di server, unggahan satu berkas membuat folder yang hanya berisi berkas itu. Pastikan folder sudah ada (`curl -I https://<domain>/<slug>/pano.xml` bernilai 200) sebelum mengirim `index.html`.

## 8. Satu lokasi = satu paket utuh (aturan tambahan, 13 Des 2026)

Jangan mengirim sebagian. Tiap lokasi dikirim lengkap, lalu dibuktikan identik dengan lokal. Kasus nyata: audio Jegeg Tukad Bangkung dikirim lewat zip, tetapi `jegeg.json`, `pano.xml` dan `index.html` lokasinya tertinggal, sehingga di halaman live suara tidak berbunyi (`jegeg.json` di server belum punya `lines`).

Isi paket satu lokasi (`<slug>`):

| Berkas | Folder di server |
|---|---|
| `index.html`, `pano.xml` | `/<slug>` |
| semua audio `cerita/` dan `jegeg/` termasuk `index.json` dan `vo-info.json` | `/assets/audio/<slug>/cerita` dan `/jegeg` |
| semua berkas di `smart-kit/packs/<wilayah>/<slug>/` (`jegeg.json`, `story.json`, `scenes.js`, `content.json`, ...) | `/smart-kit/packs/<wilayah>/<slug>` |

Cara kerja:
1. `python tools/deploy/diff-live.py <slug> <folder-kerja>` mendaftar dan menyalin semua berkas yang beda dari server.
2. Kirim semuanya. Audio boleh lewat zip per lokasi (lihat bagian 9); sisanya satu per satu. `index.html` paling akhir.
3. Jalankan `diff-live.py` lagi. Hasil wajib `# 0 beda dari N`. Selama belum nol, lokasi belum selesai dan jangan dilaporkan selesai.
4. Uji putar di halaman live (cerita dan suara Jegeg).

## 9. Audio lewat zip Google Drive (lebih cepat untuk banyak berkas)

- Satu zip per lokasi berisi isi folder `assets/audio/<slug>/` apa adanya (tanpa folder `<slug>` di dalam zip), di bawah 100 MB supaya Google tidak menampilkan halaman peringatan virus dan kolom cookie tidak perlu diisi.
- Unggah zip ke folder Drive (siapa saja yang punya link). ID file diambil dari daftar Drive (`data-id` baris file), tautan: `https://drive.google.com/file/d/<ID>/view?usp=sharing`. Link folder tidak bisa dipakai, form butuh link file.
- Form "Create New Deployment": domain wilayah, path `/assets/audio/<slug>` (bukan `/assets/audio`, supaya lokasi lain tidak ikut tersentuh), mode "Keep them (default)", cookie dikosongkan. Cookie sesi Google adalah kredensial pengguna: agen tidak mengambil atau mengetiknya.
- Terbukti (Tukad Bangkung, #4134): audio lokasi lain tidak berubah. Belum teruji apakah berkas di folder tujuan yang tidak ada di zip dihapus; karena itu zip harus memuat isi folder lokasi secara lengkap.
- Jangan memakai zip untuk folder tur (`/<slug>`): isinya ubin dan berkas besar.

Daftar lengkap aturan dari pengguna (commit, prioritas RTX, deploy begitu berkas jadi, dan lainnya): `smart-kit/docs/PLAYBOOK-WILAYAH-BARU.md` bagian 0.1.

### 9.1 Agen mengunggah zip ke Drive sendiri (sudah dicoba, berhasil 13 Des 2026)

Syarat: pengguna sudah mengizinkan agen memakai folder Drive itu, dan Chrome sudah login Google.
1. Salin zip ke folder kerja sesi (alat `file_upload` menolak `Downloads`), nama sama.
2. Buka folder Drive. Lewat JavaScript, tambahkan `<input type="file" id="__up" multiple>` ke elemen `header` dan beri `aria-label`, supaya `find` dapat mengambil ref-nya (di `body` tidak terbaca).
3. `file_upload` ke ref itu. Batas 10 MB per panggilan: zip lebih besar harus dipecah per potongan (<9 MB), potongan digabung di halaman dengan `new File([...potongan], nama)` sebelum dijatuhkan.
4. Jatuhkan ke daftar file lewat `DragEvent` (`dragenter`, `dragover`, `drop`) dengan `DataTransfer` berisi file itu.
5. Drive menanyakan "Ganti file yang ada": pilih ganti (ID file dan link tidak berubah, hanya versi naik). Klik Upload, tunggu "Versi N" muncul.
6. Jangan klik menu "Baru > Unggah file": itu membuka dialog bawaan peramban yang tidak bisa dikendalikan.

## 10. version.json ikut diunggah (tab Versions)

Setiap deploy menyertakan manifest versi supaya tab Versions di CMS menunjukkan keadaan yang benar. Manifest mencakup semua berkas lokasi (halaman, `pano.xml`, `skin.js`, audio, pack smart-kit).

1. Selesaikan deploy paket utuh (`tools/deploy/diff-live.py <slug> ...` = 0 beda).
2. `php tools/deploy/version-stamp.php <wilayah> --publish <folder sementara di luar folder wilayah>`: mengunduh dari server, memverifikasi isi, lalu menulis manifest dari keadaan server yang terbukti.
3. Unggah berkas yang dicetak satu per satu: `version.json`, `version-files.json`, `smart-kit/version.json`, `govirtual-ai/version.json`, `<assets>/version.json`.
4. `php tools/deploy/version-stamp.php <wilayah> --check` dan buka `index.php?tab=versions`. Bukti langsung tanpa menulis: `--verify [slug ...]`.

Aturan lengkap: playbook wilayah baru 0.1 nomor 20.
