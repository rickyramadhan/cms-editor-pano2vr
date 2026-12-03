# Mesin Voice Over RTX

Tab **Voice Over** di CMS punya dua tombol per bahasa:

- **ElevenLabs VO**: layanan online berbayar (kredit akun ElevenLabs, kunci di `data/secrets.json`).
- **RTX**: dibuat di GPU NVIDIA komputer yang menjalankan CMS dengan [OmniVoice](https://github.com/k2-fsa/OmniVoice). Suaranya hasil kloning suara narator, sama dengan narasi Map Explorer Badung dan Kotabaru. Gratis dan tidak butuh internet setelah terpasang.

Pekerjaan RTX masuk antrean dan dikerjakan satu per satu di GPU. Kemajuannya tampil live di kartu bahasa: tahap, langkah dekode, persen, dan perkiraan waktu. Antrean bisa dibatalkan. Tiap audio dicatat sumbernya di `assets/audio/<lokasi>/vo-info.json` (`"engine": "rtx"` atau `"elevenlabs"`), dan CMS menampilkannya sebagai "VO ini dibuat dengan RTX …". Audio lama selalu disalin dulu ke `data/backups/<wilayah>/assets/audio/<lokasi>/voice-backups/`.

## Memasang di laptop lain (sekali saja)

Syarat: Windows, GPU NVIDIA minimal 4 GB VRAM dengan driver terbaru, ruang disk sekitar 9 GB, dan internet saat memasang.

1. Ambil versi terbaru CMS dari GitHub (`git pull`).
2. Siapkan rekaman suara narator. File ini **tidak ada di repo** karena repo publik dan rekaman suara bisa dipakai siapa saja untuk mengkloning suara. Minta `suara-narator.wav` dan `suara-narator.txt` langsung ke pemilik proyek.
3. Jalankan `tools\vo-rtx\setup-rtx.bat` (klik dua kali), atau klik **Pasang mesin RTX** di tab Voice Over. Tombol ini muncul bila CMS dibuka dari `localhost` dan mesinnya belum terpasang.
4. Ikuti jendelanya. Pemasang akan:
   - memeriksa GPU;
   - memasang uv, Python 3.11, dan paket di `requirements.txt` (PyTorch CUDA 12.8, OmniVoice, dan lainnya);
   - meminta file suara narator (seret ke jendela);
   - menulis `data\vo-rtx\config.json`;
   - mengunduh model (sekitar 4 GB);
   - membuat satu klip contoh `data\vo-rtx\selftest.mp3`.
5. Muat ulang tab Voice Over. Tombol **RTX** sekarang aktif.

Lokasi pemasangan bawaan adalah `D:\AI Support\vo-rtx` (atau `%LOCALAPPDATA%\vo-rtx` bila tidak ada drive D:). Lokasi lain bisa dipilih dengan `setup-rtx.bat -InstallDir "E:\vo-rtx"`. Rekaman narator lain (.wav/.mp3, 10–30 detik, jernih, tanpa musik) juga bisa dipakai. Pemasang akan memotongnya ke 9–15 detik lalu mentranskripsinya otomatis. Bila transkripsinya keliru, perbaiki `data\vo-rtx\suara-narator.txt`.

## Membuat banyak VO sekaligus

```
php tools/vo-rtx/enqueue.php badung                      # semua lokasi, bahasa id + en
php tools/vo-rtx/enqueue.php badung --lang=id --only=pantai-kuta,pantai-legian
php tools/vo-rtx/enqueue.php badung --dry                # lihat dulu tanpa mengantre
```

Teks diambil dari `welcomeText` di `global-database.js`. Kemajuan tampil di tab Voice Over tiap lokasi, dan lognya ada di `data\vo-rtx\worker.log`.

## Cara kerja singkat

- `voice-rtx.php` menerima permintaan dari CMS (`enqueue`, `status`, `cancel`, `install`) dan menulis antrean ke `data/vo-rtx/jobs/`.
- `vo_rtx_worker.py` dijalankan di latar belakang dan hanya satu yang boleh berjalan (kunci `worker.lock`). Worker memuat model ke GPU dan mengerjakan antrean. Teks dipotong per kalimat menjadi kelompok sekitar 20 detik, karena VRAM 4 GB tidak muat bila semua potongan diproses bersamaan.
- Angka dan satuan dibaca dalam kata (`2,5 km` → "dua koma lima kilometer", `1930-an`, `Rp 50.000`).
- Tiap audio dicek dengan Whisper (di CPU) dan dicoba hingga 3 kali; yang pengucapannya paling cocok yang dipakai. Volumenya disamakan dengan VO ElevenLabs yang lama (sekitar -12 dBFS saat bicara).
- Model dilepas dari GPU setelah 3 menit menganggur.
- Di RTX 2050 (laptop) satu klip sekitar 15 detik selesai dalam 30–60 detik, termasuk pemeriksaan Whisper (klip 30 detik yang perlu dicoba ulang bisa sampai 3 menit). GPU yang lebih besar jauh lebih cepat.
