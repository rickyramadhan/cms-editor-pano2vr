# Inspeksi Penitikan Hotspot

Rencana fitur CMS untuk memeriksa dan merapikan penitikan hotspot antar panorama, baik hasil tim penitikan manual maupun hasil otomatis (Auto Hotspot Connect, mesin Layout). Pilot: Badung › Kawasan Luar Pura Uluwatu.

## 1. Masalah yang ditemukan di lapangan

| Gejala | Contoh | Akibat bagi pengunjung |
|---|---|---|
| Arah salah | Hotspot di depan rumah genteng merah, tetapi tujuannya panorama lain | "Berjalan" ke tempat yang tidak dilihat; orientasi hilang |
| Tidak ada jalan balik | A → B ada, B → A tidak ada | Terjebak, harus pakai peta/menu |
| Balik ke arah aneh | Jalan balik B → A tidak menghadap ke tempat asal | Terasa melompat, bukan berjalan |
| Tujuan tidak masuk akal secara ruang | Hotspot di tangga, tujuannya toilet | Penitikan tidak paham ruang |
| Judul tidak sesuai | Judul "Tebing" untuk hotspot ke parkiran; banyak judul sama | Label menyesatkan |
| Terlalu ramai | 6–8 hotspot di satu panorama, beberapa menumpuk satu arah | Layar penuh, sulit memilih |
| Melompat terlalu jauh | Hotspot langsung ke panorama 150 m padahal ada panorama di antaranya | Melewati ruang, bukan berjalan |
| Ukuran tidak cocok di perangkat | Bagus di desktop, kebesaran/kekecilan di HP | Menutupi panorama atau tidak terlihat |

## 2. Prinsip "berjalan dari ruang ke ruang"

1. Hotspot darat diletakkan **di tempat yang dituju**, sejajar arah GPS dari panorama asal ke panorama tujuan, di permukaan yang bisa dilalui (jalan, paving, pasir), bukan di tembok, semak, atau langit.
2. Setiap hotspot darat punya **pasangan balik** di panorama tujuan yang menghadap kembali ke panorama asal (selisih arah kompas ±180°).
3. **Arah tiba** (atribut `target`, "Set as View") menghadap arah perjalanan, sehingga yang dilihat setelah klik adalah kelanjutan dari apa yang dilihat sebelum klik.
4. **Tetangga terdekat dulu**: jangan menautkan panorama jauh bila ada panorama yang lebih dekat pada arah yang sama (±20°). Itu membuat hotspot menumpuk.
5. **Jumlah wajar**: hotspot darat ideal 2–4 per panorama, maksimal 5. Jarak sudut minimal 12°.
6. **Judul = nama tempat tujuan** (nama panorama tujuan atau label ringkas yang benar), tidak generik, tidak berulang untuk tujuan berbeda.
7. **Ukuran nyaman di semua layar**: di desktop 1366×768 dan HP 390×844, lebar hotspot (termasuk thumbnail) 6–22% lebar layar dan tidak kurang dari 44 px.

## 3. Pemeriksaan otomatis (mesin geometri)

Sumber: `pano.xml` (hotspot, `pannorth`, GPS di `<userdata latitude longitude>`), nama panorama (`title` userdata atau scenes Smart Kit).

Rumus arah: **kompas hotspot = `pannorth` − `pan`** (diverifikasi di Uluwatu: rumus ini cocok dengan 66 dari 103 hotspot darat dalam ±30°; dua alternatif lain jauh lebih buruk).

| Kode | Pemeriksaan | Ambang |
|---|---|---|
| `arah` | Selisih kompas hotspot vs bearing GPS asal → tujuan | Toleransi = max(25°, atan(6 m / jarak)), karena GPS ±3–6 m. Di atas toleransi = peringatan, di atas 2× = galat |
| `utara` | Semua hotspot satu panorama meleset searah (median selisih > 25° dan konsisten) | `pannorth` panorama itu yang salah, bukan hotspotnya |
| `balik` | A → B tanpa B → A (darat ↔ darat) | galat |
| `balik-arah` | Hotspot balik B → A tidak menghadap A | seperti `arah` |
| `lompat` | Ada panorama C lebih dekat pada arah yang sama (±20°) dan C terhubung ke B | peringatan |
| `jauh` | Jarak GPS hotspot darat > 120 m | peringatan |
| `ramai` | > 5 hotspot darat, atau dua hotspot < 12° dan sama-sama di bawah horizon | peringatan |
| `judul` | Judul kosong, generik, tidak mengandung kata dari nama tujuan, atau satu judul dipakai untuk ≥ 2 tujuan berbeda di panorama yang sama | info/peringatan |
| `langit` | Hotspot darat dengan tilt > 5° (di atas horizon) | peringatan |
| `jenis` | Hotspot darat ke panorama drone, atau sebaliknya | galat (sudah dijaga `heCheckFormat`) |
| `ukuran` | Lebar tampil di desktop / HP di luar 6–22% layar atau < 44 px | diukur di pratinjau langsung (bagian 5) |
| `akses` | Judul "Keluar/Exit" yang justru menjauh dari pintu masuk fisik (panorama parkir/loket/tiket/gerbang), atau "Masuk/Pintu Masuk" yang justru kembali ke sana; dihitung dari jumlah langkah di graf darat. Judul yang sama dengan nama tujuan dan "Masuk <tempat>" (mis. Masuk Pura) tidak dihitung | peringatan, usulan = nama tujuan |
| `tiba` | Pandangan tiba (`target` pan/tilt/fov) kosong atau melenceng > 50° | info/peringatan, usulan otomatis (bagian 9.3) |
| `lokasi` | Hotspot "lokasi terdekat" (`<gvnearby>`) dibanding arah GPS tur tujuan dari panorama drone | > 15° peringatan, > 40° atau tanpa posisi = galat; > 6 km = sembunyikan |

## 4. Pemeriksaan visual (inspektur AI)

Geometri tidak tahu isi foto. Untuk tiap hotspot dibuat **kartu perjalanan** tiga gambar:

1. **Sebelum klik**: pandangan dari panorama asal ke arah hotspot (pan/tilt hotspot, FOV 70°) dengan penanda posisi hotspot.
2. **Sesudah klik**: pandangan di panorama tujuan pada arah tiba (`target` pan/tilt/fov, atau arah kompas perjalanan bila kosong).
3. **Melihat balik**: pandangan dari panorama tujuan ke arah panorama asal.

Inspektur AI (sementara: Claude di sesi kerja; kelak bisa model vision di AI Hub) menilai:
- Apakah hotspot berada di permukaan yang bisa dilalui, tepat di depan tempat tujuan?
- Apakah objek yang terlihat di gambar 1 (mis. rumah genteng merah) terlihat dekat di gambar 2?
- Apakah judulnya sesuai dengan yang terlihat?

Hasil disimpan per lokasi di `data/hotspot-inspect/<project>/<lokasi>.json`:
`{ "hotspots": { "node151|Point01": { "verdict": "ok|ubah|hapus", "note": "…", "fix": { "pan":…, "tilt":…, "title":…, "url":… } } } }`.
CMS menampilkannya sebagai "Catatan inspektur" di samping hasil mesin.

## 5. Halaman CMS: menu AI Hotspot

Menu tersendiri di sidebar (`?tab=aihotspot&lokasi=<id>`, ikon rute, setelah Inspector).

- **Ringkasan**: skor kesehatan penitikan (persen hotspot lulus), jumlah galat/peringatan per kode, peta koneksi (Leaflet, dipakai ulang dari Auto Hotspot Connect) dengan garis merah untuk hotspot bermasalah.
- **Daftar panorama**: thumbnail, jumlah hotspot, lencana masalah. Filter: Semua / Galat / Peringatan / Sudah dicek.
- **Detail hotspot**: kartu perjalanan (3 gambar dirender di browser dari tile kubus `l_0`/`l_1`), angka pemeriksaan (arah, jarak, balik), catatan inspektur, **usulan perbaikan** (arah dari GPS, judul dari nama tujuan, tambah hotspot balik).
- **Pratinjau perangkat**: dua bingkai tur sungguhan berdampingan, desktop 1366×768 dan HP 390×844 (diperkecil), dibuka di panorama dan arah hotspot terpilih; ukuran tampil hotspot diukur di masing-masing bingkai.
- **Usulan tambah hotspot**: jalan balik, drone ke darat, panorama tak terjangkau (bagian 9.4), tiap usulan dengan gambar posisi dan tombol Tambah.
- **Lokasi terdekat**: tiap kartu `<gvnearby>` dengan jarak, pan tersimpan vs pan GPS, dan masalahnya.
- **Aksi**: Terapkan usulan, Tandai sudah dicek, Buka di editor (editor langsung yang sudah ada). Penyimpanan lewat `hotspot-editor-save.php` (`heApply`): validasi, cadangan `pano.xml`, memori posisi.

## 6. Arsitektur berkas

| Berkas | Isi |
|---|---|
| `includes/hotspot-inspect.php` | Pembaca pano.xml + semua pemeriksaan bagian 3 + baca/tulis catatan inspektur |
| `hotspot-inspect.php` | Endpoint JSON: `scan` (hasil pemeriksaan), `review` (simpan catatan/tanda cek) |
| `views/hotspot-inspect-pane.php` | Kerangka halaman menu AI Hotspot |
| `assets/js/hotspot-inspect.js` | UI: daftar, detail, render kartu dari tile kubus, pratinjau desktop/HP, terapkan perbaikan |
| `assets/css/hotspot-inspect.css` | Gaya |
| `tools/hotspot-inspect/cards.py` | CLI: render kartu perjalanan ke JPG untuk inspektur AI (offline) |
| `tools/hotspot-inspect/apply.php` | CLI: terapkan keputusan inspektur + pandangan tiba usulan mesin, satu cadangan (`php tools/hotspot-inspect/apply.php <project> <lokasi> [--dry] [--no-target]`) |
| Smart Kit `frontends/badung-ui/shell.html` › `syncAir3d`, `bdgEdgeK`, `edgeFade`, `bdgEase3d` | Ukuran tampil hotspot di tur (bagian 9.1) |
| Smart Kit `frontends/badung-ui/js/nearby-locs.js` | Kartu lokasi terdekat: pilihan, ukuran, tabrakan (bagian 9.2) |

## 7. Alur kerja per lokasi

1. Buka Inspeksi penitikan, jalankan pemeriksaan otomatis.
2. Inspektur AI membuat kartu perjalanan dan menulis catatan (`cards.py` + penilaian visual).
3. Tim meninjau usulan di CMS (kartu + pratinjau desktop/HP), menerapkan atau mengubah.
4. Ukur ukuran di pratinjau; sesuaikan persen ukuran bila perlu.
5. Tangkap layar **sebelum/sesudah** (desktop & HP) untuk laporan.
6. Jalankan ulang pemeriksaan sampai tidak ada galat.

## 8. Batasan

- GPS ponsel/drone ±3–6 m: untuk panorama berjarak < 10 m, arah GPS hanya petunjuk; keputusan akhir dari gambar.
- Posisi hasil inspeksi tercatat di memori pano.xml (bisa dipulihkan setelah export ulang Pano2VR); hotspot baru/dihapus tidak.
- Inspektur AI otomatis di CMS (model vision) belum ada; tahap ini penilaian visual dilakukan Claude dan disimpan sebagai catatan.

## 9. Aturan standar (berlaku semua lokasi, ditetapkan 12 Des 2026)

Inspektur AI harus **kritis**: tidak ada usulan yang diterapkan hanya karena angka GPS cocok. Setiap usulan dicek dengan gambar (kartu perjalanan / render pandangan) dan dibuang bila gambar tidak mendukung. Lebih baik hotspot dihapus atau disembunyikan daripada mengarah ke tempat yang salah.

### 9.1 Ukuran hotspot di tur (Smart Kit, semua tur wilayah yang memakai badung-ui)

- **Satu ukuran per jenis perangkat**, semua jenis hotspot sama besar (darat, drone, drone ke darat, lokasi terdekat). Persen ukuran CMS / `distance3D` export tidak lagi membedakan ukuran tampil.
  | Perangkat | Penentuan | Lebar dasar (FOV 100) | Batas bawah saat zoom out (darat / drone) |
  |---|---|---|---|
  | mobile | sisi terpendek < 500 px | 118 px | 85% / 70% |
  | fold | layar sentuh 500–820 px, rasio < 1,4 | 125 px | 80% / 55% |
  | tablet | layar sentuh lainnya ≤ 1400 px | 145 px | 75% / 55% |
  | desktop | lainnya | 185 px | 75% / 55% |
- **Zoom in tidak membesarkan** hotspot (dikunci di ukuran FOV 100). **Zoom out mengecilkan wajar** seperti 3D, tapi tidak di bawah batas bawah, supaya di HP tetap terbaca dan di scene drone tidak menumpuk.
- **Tepi kiri/kanan**: hotspot mengecil (kompensasi tarikan perspektif ±1/cos²) lalu **memudar sampai hilang** (opacity penuh di 62% tengah layar, 0 di tepi). Tidak bisa diklik saat hampir hilang.
- **Perubahan ukuran selalu halus**: jarak 3D didekati ±25% per bingkai (requestAnimationFrame), tidak pernah melompat. Saat baru masuk scene langsung ukuran akhir.
- Fitur "anti-tumpuk" lama (hotspot hilang-muncul saat zoom) **dimatikan**: kerapian dijaga oleh ukuran dan jumlah hotspot, bukan menyembunyikan.

### 9.2 Hotspot lokasi terdekat (`<gvnearby>` di pano.xml, panorama drone)

- **Maksimal 2 lokasi** per panorama awal, yang paling dekat, **satu di kiri dan satu di kanan**, berjarak ≥ 18° (pan + tilt) dari kartu lain dan dari hotspot tur. Sisanya tidak tampil.
- Hanya lokasi yang **arahnya terbukti**: pan = `pannorth` drone − bearing GPS ke rata-rata GPS tur tujuan, lalu dicek di gambar bahwa tempat itu (atau garis pantai/arah menuju ke sana) memang terlihat di titik itu. Tilt di daratan/tempat itu, tidak di langit.
- Tidak terlihat dari drone (tertutup tebing, > 6 km, di balik horizon) → `hidden="1"`. Link tanpa pan/tilt dilarang (sebaran otomatis jatuh di tempat acak).
- Ukuran kartu = lebar bingkai hotspot tur (dihitung dari jarak hotspot tur, tanpa kalibrasi yang bergoyang).

### 9.3 Pandangan tiba (`target` hotspot)

- Darat → darat dan drone → darat: menghadap **arah perjalanan** (kompas asal → tujuan), tilt 0, FOV 90.
- Darat → drone: menunduk ke **tempat asal** (pengunjung paham dari mana ia terbang), tilt −15 sampai −45.
- Tidak diterapkan bila panorama asal/tujuan bermasalah `utara` (pannorth salah) atau tujuan hotspot sedang diganti.

### 9.4 Menambah hotspot (bukan hanya merapikan)

- **Jalan balik**: setiap A → B darat harus punya B → A, menghadap A.
- **Drone ke darat**: panorama drone dengan < 2 jalan turun mendapat usulan ke panorama darat terdekat (30–400 m), arah terpisah ≥ 25°, tilt dari tinggi terbang (median hotspot drone yang sudah ada, cadangan 60 m). Wajib dicek gambar: titik tepat di atas tempat itu.
- **Panorama tak terjangkau**: panorama darat tanpa hotspot masuk mendapat usulan dari panorama darat terdekat (≤ 60 m), atau dicatat sebagai kandidat duplikat untuk dihapus.
- Jangan memaksakan banyak hotspot: maksimal 5 hotspot darat per panorama, ideal 2–4.

### 9.5 Nama

- Judul hotspot = nama tempat tujuan yang terlihat, bukan kata generik ("Akses Jalan", "Tebing", "Pura Luhur Uluwatu" untuk semua).
- "Keluar/Exit" hanya bila benar menuju pintu keluar (cek `akses` + gambar papan/gerbang); "Pintu Masuk" hanya untuk pintu masuk sungguhan.
- Judul drone sama semua ("Drone Kawasan …") = perlu nama pembeda dari tim; AI tidak menebak nama arah mata angin bila `pannorth` drone diragukan.

### 9.6 Hotspot tidak boleh berdekatan (ditambah 13 Des 2026)
- Dua hotspot darat dalam satu panorama **minimal 20°** terpisah (pan dan tilt digabung, `HI_MIN_SEP` di `includes/hotspot-inspect.php`). Di bawah itu label dan kartunya bertumpuk di layar, walau kedua tujuannya benar.
- Bila dua hotspot berdekatan, **pakai satu saja**: hapus yang kurang penting atau hasil tambahan AI. Jangan menggeser keduanya sampai "cukup jauh" bila tujuan aslinya satu arah.
- AI **tidak boleh menambah** hotspot (jalan balik, yatim) yang jatuh kurang dari 20° dari hotspot yang ada. Lebih baik tidak ditambah daripada bikin jelek; satu galat "tanpa jalan balik" lebih murah daripada tampilan tumpuk.
- Hotspot panorama drone dikecualikan (letaknya berjauhan di foto udara), tetapi tetap dicek mata.
- Pemeriksaan dilakukan setiap kali sebelum dan sesudah menerapkan usulan. Gunakan pembaca XML sungguhan (bukan regex): `pano.xml` Uluwatu menaruh `id` bukan di atribut pertama sehingga regex lama melewatkan seluruh panorama dan memberi hasil "bersih" palsu.
- Kasus asal: Uluwatu node110 ("Jalan Paving Tembok Batu" dan "Persimpangan Jalan Paving", 15°) dan node132 (16°).

### 9.7 Ukuran hotspot kadang kecil banget sampai refresh (diperbaiki 13 Des 2026)
- Penyebab: `syncAir3d` (shell.html) mengunci "sudah dihitung" sebelum hotspot scene baru ada, sehingga hotspot yang muncul belakangan tidak pernah diukur dan tetap berukuran ekspor.
- Aturan: kunci hanya disimpan bila semua hotspot yang ada sudah dihitung, dan jumlah hotspot ikut masuk kunci. Cek di konsol: `window.BDG_SIZE_VER` harus `'13des-2'` (bila `undefined` halaman masih memakai shell lama dari cache).

### 9.8 Model Claude untuk AI Hotspot (ditetapkan user 13 Des 2026)
- **Sonnet**: inspeksi, `tools/hotspot-inspect/apply.php`, cadangan, cek jarak 20° dengan parser XML. Mekanis.
- **Opus**: sesudahnya, tinjau gambar hanya untuk hotspot yang ditandai (galat arah, usulan tambah, pasangan berdekatan, lokasi skor rendah) lalu betulkan yang keliru.
- Urutan lengkap bersama tur cerita dan RTX ada di `smart-kit/docs/PLAYBOOK-CERITA.md` bagian 4.1.

