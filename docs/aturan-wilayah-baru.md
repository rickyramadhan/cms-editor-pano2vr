# Aturan menyiapkan wilayah baru (Jakarta, Kota Baru, Karawang, Makassar, dst.)

> Ini hanya tahap A (wilayah dan server). Urutan lengkap dari tur sampai cerita, suara, hotspot, dan deploy: `smart-kit/docs/PLAYBOOK-WILAYAH-BARU.md`. Cara deploy ke server: `docs/deploy-gv-deployer.md`.

Dasar: pengalaman Badung. Satu wilayah = satu subdomain `https://<wilayah>.govirtual.id`, satu folder di server, tur per lokasi di dalamnya.

## 1. Struktur folder (wajib sama di semua wilayah)

```
<wilayah>.govirtual.id/            (docroot)
  <slug-lokasi>/                   satu folder per tur (index.html, pano.xml, tiles, video, ...)
  smart-kit/                       companion, Kirana/Jali, packs
    packs/<wilayah>/_region.json   data wilayah
    packs/<wilayah>/<slug>/content.json
  govirtual-ai/                    SATU folder AI bersama, di docroot wilayah
    api/                           tour-chat.php, ai-core.php, ai-provider.php, ...
    tours/<slug>/data|config/      pengetahuan AI per lokasi
  assets/
```

Aturan:
- `govirtual-ai` hanya satu, di docroot. Tidak boleh ada salinan per tur.
- Nama folder lokasi = slug. Huruf kecil, tanda hubung, tanpa spasi. Slug sama persis di folder tur, `_region.json`, `content.json`, dan `govirtual-ai/tours/<slug>/`.
- Jangan bertingkat kategori (seperti Jakarta sekarang: `heritage/`, `marithim/`, ...). Satu wilayah, satu level folder lokasi. Bila perlu kategori, simpan sebagai data di `_region.json`, bukan sebagai folder.

## 2. `_region.json`

Wajib berisi:
- `"aiApi": "../govirtual-ai/api/tour-chat.php"`. Tanpa ini Kirana memanggil `/<tur>/govirtual-ai/...` yang tidak ada.
- `"wilayah"`, `"tourBase": "../{slug}/"`, dan daftar `"tours"` yang hanya memuat tur yang benar-benar sudah di-deploy.

`content.json` per lokasi: `REGION.slug` sama dengan nama folder; `aiGuide.hubSlug` sama dengan slug.

## 3. Syarat server

- PHP aktif (FrankenPHP/Caddy tidak memakai `.htaccess`). Uji: minta file `.php` yang tidak ada. Pesan "Failed opening required" berarti PHP jalan. 404 atau isi file terlihat sebagai teks berarti PHP tidak jalan.
- PHP 8.x dengan ekstensi `curl`, `mbstring`, `json`.
- `display_errors=Off`, `log_errors=On`. Peringatan PHP yang tampil di depan JSON membuat Kirana gagal membaca balasan (kasus `curl_close()` di PHP 8.5).
- `govirtual-ai/api/config.php` berisi kunci API (buat dari `config.example.php`). Jangan masuk git, jangan ikut ZIP deploy. Isi hanya di server.
- Folder yang perlu ditulis PHP (cache AI, data Review): beri izin tulis ke user PHP.
- CORS: wilayah mengizinkan origin `https://semarang.govirtual.id` dan `https://virtualtour.govirtual.id` untuk `pano.xml`, tile, dan thumbnail (dipakai Govirtual Inspector Apps).

## 4. Kode `govirtual-ai/api`

- Sumber kode: salinan Badung terbaru (sudah bebas `curl_close` dan `display_errors` dimatikan di `ai-core.php`). Salin `api/*.php` kecuali `config.php`.
- Sumber tunggal adalah master runtime (`SOURCE_AI` di `ai-govirtual-studio/index.php`, bawaan `C:/xampp/htdocs/govirtual-ai/govirtual-ai`, atau env `GUIDE_RUNTIME_SOURCE`). Master harus sudah diperbaiki (tanpa `curl_close`, `display_errors` mati) sebelum `sync_runtime_all` / deploy dijalankan. Bila tidak, setiap deploy membawa bug lagi ke semua wilayah.
- Jangan mengubah kode `api` per wilayah. Bila perlu perbaikan, ubah di satu tempat lalu salin ke semua wilayah.
- Data per lokasi (`tours/<slug>/data/knowledge.json`, `curated-answers.json`, `scene-identity.json`, `recommended-questions.json`, `config/tour.json`) dibuat dari Hub. Lokasi tanpa data ini hanya dijawab secara umum oleh LLM.

## 5. Daftar periksa sebelum wilayah dianggap siap

Jalankan berurutan:
1. `https://<wilayah>.govirtual.id/<slug>/` terbuka, panorama tampil.
2. PHP aktif (uji file `.php` tidak ada, lihat bagian 3).
3. `https://<wilayah>.govirtual.id/govirtual-ai/api/ai-status.php` mengembalikan JSON dengan minimal satu provider `configured: true`.
4. POST uji ke `tour-chat.php` (body JSON: `tourId`, `message` ≤ 240 karakter, `tourContext.scenes`) mengembalikan JSON yang diawali `{`, tanpa teks HTML di depannya.
5. Di tur, tanya Kirana satu pertanyaan. Tab Network menunjukkan POST ke `/govirtual-ai/api/tour-chat.php` berstatus 200.
6. Tiap slug di `_region.json` → `tours` punya folder tur yang dapat dibuka (tidak 404).
7. Wilayah didaftarkan di `review-config.php` Govirtual Inspector Apps (`path` dan `base_url`), lalu `/review/?diag=1&a=<admin_key>` menampilkan jumlah lokasi yang benar.

## 6. Kegagalan umum dan penyebabnya

| Gejala | Penyebab |
|---|---|
| Kirana tidak menjawab | Balasan API bukan JSON murni (peringatan PHP tampil), atau `aiApi` kosong sehingga memanggil folder per tur |
| `Failed opening required` di `/<tur>/govirtual-ai/...` | `aiApi` kosong di `_region.json` |
| File `.php` terkirim sebagai teks | PHP tidak aktif di situs itu |
| Review Hub 0 lokasi | `path` salah, atau lokasi ada di subfolder kategori |
| Komentar Review tidak tersimpan | folder data tidak bisa ditulis PHP |
