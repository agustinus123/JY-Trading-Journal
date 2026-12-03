# JY Trading Journal

Dashboard jurnal trading MT5 berbasis PHP dan MySQL. Expert Advisor (EA) mengirim data akun ke API, lalu dashboard menampilkan ringkasan performa, kalender profit harian, posisi terbuka, pending orders, riwayat transaksi, dan operasi saldo. Beberapa akun trading dapat disimpan dan dipilih dari dashboard.

## Isi repository

- `index.php`: dashboard web.
- `api-sync.php`: endpoint penerima data dari EA.
- `api-data.php`: endpoint data dashboard.
- `check-sync.php`: endpoint kecil untuk memberi tahu browser saat ada sinkronisasi baru, agar dashboard bisa memperbarui data tanpa reload manual.
- `JY_Journal_Sync.mq5`: source Expert Advisor MT5.
- `database/schema.sql`: schema database MySQL.
- `config.example.php`: template konfigurasi tanpa kredensial.
- `assets/css/app.css`: CSS Tailwind hasil compile yang dipakai website.

## Mulai instalasi

Ikuti [Panduan instalasi](docs/INSTALL.md) untuk menyiapkan database, konfigurasi PHP, web server, dan EA.

## Build CSS

File CSS hasil build sudah disertakan, jadi Node.js tidak diperlukan hanya untuk menjalankan website. Jika mengubah class Tailwind:

```sh
npm ci
npm run build:css
```

Untuk development dengan compile otomatis saat file berubah:

```sh
npm run dev:css
```

Biarkan proses watch berjalan di terminal, lalu refresh browser sesudah build selesai.

## Keamanan sebelum upload

- Jangan commit `config.php`; file ini berisi password database dan token API lokal.
- Gunakan `config.example.php` sebagai template dan buat token API unik untuk instalasi Anda.
- Jangan commit file hasil compile EA `.ex5`; compile dari source `.mq5` menggunakan MetaEditor.
- API token hanya mengautentikasi pengiriman data ke `api-sync.php`. Jika dashboard dipasang di internet dan datanya harus privat, batasi akses web dengan autentikasi atau aturan akses di web server.
