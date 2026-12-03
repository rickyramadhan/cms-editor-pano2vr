# CMS Editor Pano2VR

CMS web (PHP, tanpa database) untuk mengelola banyak virtual tour hasil export **Pano2VR** dalam satu dashboard. Satu *project* = satu wilayah/kumpulan tur; skin, bahasa, media, dan konten dikelola sekali lalu diterapkan ke semua lokasi.

## Fitur
- **Project & lokasi**: deteksi tur otomatis (folder berisi `pano.xml` + `skin.js`), dashboard kelengkapan, kategori, pencarian.
- **Data lokasi & bahasa**: nama dan teks sambutan per bahasa, manajemen bahasa, Translation Center, terjemah otomatis.
- **Skin template**: template disimpan per folder di `skin-templates/<nama>/` (mis. `jakarta`, `badung`); pilih di tab Template Skin lalu terapkan ke lokasi terpilih (dengan cadangan `.skin-backups`). Tambah template = tambah folder, lihat `skin-templates/README.md`.
- **Media**: video mobile/desktop, video 360 (HLS), voice over (ElevenLabs), optimizer gambar WebP, audit `pano.xml`.
- **Smart Hub**: bangun paket konten per lokasi, isi konten lewat formulir/CSV (Tourism Guide, fakta, kalender, dll.), atur aksi tombol, menu, sumber data, identitas (logo), dan **front-end kustom** dari developer lain. Membutuhkan folder **Smart Kit** (repo/folder terpisah).
- **Optimasi Loading**: menjalankan mesin optimasi loading tur (`optimize-tour.js`) dari CMS, dengan progres, hentikan, dan undo. Lihat [OPTIMASI.md](OPTIMASI.md).
- **Login & peran**: admin/editor, akses per project, pembatasan percobaan login, log audit. Lihat [LOGIN.md](LOGIN.md).

## Kebutuhan
- PHP 8.1+ (disarankan 8.2) dengan `curl`, `mbstring`, `fileinfo`, `dom`; Apache (XAMPP) atau server lain yang menjalankan PHP.
- Opsional: Node.js 14+ (Optimasi Loading), FFmpeg (kompres video), Python 3 + Pillow (Smart Hub › Bangun paket), ekstensi `zip` PHP (hanya untuk fitur "zip lokasi").

## Pasang
1. Letakkan folder ini di web root, mis. `C:/xampp/htdocs/cms-virtual-tour/`.
2. Salin `cms-settings.sample.json` menjadi `cms-settings.json` dan sesuaikan `projects_root` (folder induk semua project/tur).
3. Buka `http://localhost/cms-virtual-tour/` dari komputer server. Halaman **Buat admin pertama** muncul (hanya dari localhost, atau dengan variabel lingkungan `CMS_SETUP_TOKEN`).
4. Tambahkan project di halaman **Project** (folder berisi tur Pano2VR). Untuk project baru, pilih *Pakai assets yang sudah ada* atau terapkan template assets dari project acuan.
5. Lokasi akun dan data runtime: folder `data/` (otomatis dibuat, diblokir dari web, tidak di-commit). Untuk produksi set `CMS_DATA_DIR` ke folder **di luar web root**.

## Rahasia & konfigurasi (tidak ada di repo)
| Apa | Di mana |
|---|---|
| Akun & log audit | `data/users.json`, `data/audit.log` (jangan di-commit) |
| Daftar project | `projects.json` (lihat `projects.sample.json`) |
| Pengaturan mesin | `cms-settings.json` (lihat `cms-settings.sample.json`) |
| Kunci ElevenLabs (voice over) | variabel lingkungan `ELEVENLABS_API_KEY`, atau `data/secrets.json` → `{"elevenlabs_api_key":"..."}` |

## Review Hub (untuk atasan / pemeriksa)
`review.php` menampilkan semua lokasi per kota (project): panorama darat, drone, Video 360, dan video teaser, lengkap dengan temuan otomatis (judul kosong, link kosong, video HEVC yang blank hitam, drone belum diatur). Pemeriksa hanya **melihat dan memberi komentar** (OK / Perlu perbaikan + catatan), nyaman di HP.

- **Tanpa login CMS**: admin membuka `review.php?links=1` (atau tombol *Review* di CMS), membuat link per orang dan memilih kota yang boleh dilihat, lalu mengirim link itu. Link bisa dicabut kapan saja. Staf CMS yang login juga bisa membuka `review.php`.
- **Deploy**: salin `review.php`, `review-viewer.html`, `includes/review-lib.php`, `assets/css/review.css`, `assets/js/review.js` (dan `projects.json` server). CMS dan folder tur harus satu server (link ke tur bersifat relatif, mis. `/cms/` dan `/badung/`). Set `CMS_DATA_DIR` di luar web root: catatan ada di `reviews/<project>.json`, link di `review-links.json`.
- **Keamanan**: halaman ini melewati login CMS (`CMS_AUTH_PUBLIC`) dan tidak memuat fitur CMS lain; satu-satunya tulis adalah catatan review. Pakai HTTPS agar link tidak terbaca di jaringan. Siapa pun yang memegang link bisa membuka dan berkomentar; tidak ada pembatasan laju.
- Klik thumbnail membuka **pemutar panorama murni** di dalam halaman (`review-viewer.html`: tanpa video intro, welcome text, HUD, atau audio; bisa digeser, dengan tombol sebelumnya/berikutnya). *Tur lengkap ↗* membuka tur biasa di tab baru.
- Ekspor catatan: tombol *Unduh CSV* di daftar lokasi.

## Keamanan
- Semua halaman dan endpoint wajib login; tindakan yang mengubah banyak lokasi, skin, atau menjalankan program (Optimasi, Smart Kit, unggah front-end) khusus admin.
- `.htaccess` memblokir `data/`, `includes/`, `views/`, `tools/`. **Di nginx** tambahkan aturan setara (lihat LOGIN.md); server dev `php -S` tidak membaca `.htaccess`.
- Jangan menaruh kunci API di kode. Bila kunci pernah terlanjur ter-commit di tempat lain, putar (rotate) kunci itu.

## Status
Dikembangkan untuk pipeline virtual tour GoVirtual. Belum ada: login dua langkah, kunci sunting bersamaan, pengujian otomatis.

## Integrasi AI Guide Hub (tab "AI Guide Hub")

CMS menjadi pusat kendali: satu lokasi = satu identitas (id folder tur) di CMS, Smart Kit, dan AI Guide Hub
(Hub memakai slug yang sama, `_` → `-`).

```
CMS (nama + welcome text)  ──sync──►  Hub knowledge.json (entri cms:location) + jawaban baku G03
CMS ──register──►  Hub (daftar tour, impor pano, konten awal)
CMS ──publish──►   Hub build paket ──► <folder tur>/govirtual-ai  ◄── Jali (smart-kit/companion.js) memanggil tour-chat.php
```

- Pengaturan per project: `projects.json › aiHub` `{ path, url, city, cityName, php }` (diisi dari tab AI Guide Hub).
- CMS **tidak** menulis ke database Hub; ia menjalankan `ai-guide-hub/tools/cms-bridge.php` (CLI, server yang sama).
- Langkah: **Daftar** → **Sinkron** → **Terbitkan** (`index.html` tur dicadangkan ke `.skin-backups` sebelum Hub menyisipkan blok AI).
- Profil Smart Kit menyimpan tautan balik di `content.json › REGION.aiGuide { hubSlug, hubCity }`.
- Hanya admin yang dapat mengubah pengaturan dan menjalankan langkah. Teks yang diubah di CMS perlu **Sinkron** (+ **Terbitkan**) ulang.
