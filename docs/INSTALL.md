# Panduan Instalasi

Panduan ini menyiapkan dashboard PHP/MySQL dan EA MT5 dari repository.

## 1. Persiapan server

Siapkan:

- PHP 7.4 atau lebih baru.
- Ekstensi PHP `PDO` dan `pdo_mysql`.
- MySQL 5.7+ atau MariaDB 10.3+.
- Apache atau Nginx dengan PHP-FPM.
- Domain atau hostname yang dapat dijangkau dari komputer MT5. Gunakan HTTPS untuk server publik.
- MetaTrader 5 dan MetaEditor untuk memasang serta compile EA.
- Node.js dan npm hanya jika Anda ingin membangun ulang CSS.

Atur document root web server ke folder repository. Pastikan PHP dapat membaca file proyek. File `check-sync.php` juga perlu ikut terpasang: browser memeriksanya berkala untuk mendeteksi sync baru dan kemudian mengambil data terbaru dari `api-data.php`.

## 2. Buat database dan user MySQL

Masuk ke MySQL sebagai administrator, lalu buat database dan user aplikasi. Ganti password contoh dengan password kuat:

```sql
CREATE DATABASE jy_trading_journal
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER 'jy_trading_journal'@'127.0.0.1'
  IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_DATABASE_YANG_KUAT';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE
  ON jy_trading_journal.*
  TO 'jy_trading_journal'@'127.0.0.1';

FLUSH PRIVILEGES;
```

Import struktur tabel:

```sh
mysql -u root -p jy_trading_journal < database/schema.sql
```

Jika hosting tidak mengizinkan akses MySQL lewat terminal, buat database dan user dari panel hosting, lalu import `database/schema.sql` melalui phpMyAdmin. File schema membuat tabel yang dipakai dashboard dan API. Tabel `jy_pending_orders` juga dibuat otomatis oleh endpoint jika belum ada.

## 3. Konfigurasi koneksi PHP dan token API

Salin template konfigurasi:

```sh
cp config.example.php config.php
```

Buat token acak, misalnya:

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Edit `config.php` dan isi:

- `JY_DB_HOST`: host database, biasanya `127.0.0.1` atau `localhost`.
- `JY_DB_NAME`: nama database.
- `JY_DB_USER` dan `JY_DB_PASS`: user database.
- `JY_API_TOKEN`: token acak yang akan dimasukkan juga ke input EA.

Jangan gunakan token contoh dari template. Jangan unggah `config.php` ke GitHub.

## 4. Atur URL EA dan compile

Buka `JY_Journal_Sync.mq5` di MetaEditor. Atur input berikut sebelum compile atau sesudah memasang EA:

- `InpApiUrl`: URL lengkap ke endpoint, misalnya `https://journal.example.com/api-sync.php`.
- `InpApiToken`: harus sama persis dengan `JY_API_TOKEN` di `config.php`.
- `InpIsCentAccount`: `true` untuk akun cent dan `false` untuk akun biasa.
- Sesuaikan input interval dan batas history bila diperlukan.

Compile dengan MetaEditor. Pasang file hasil compile pada folder `MQL5/Experts`, lalu attach EA ke chart pada setiap akun trading yang ingin disinkronkan. Untuk menjalankan beberapa akun, pasang EA pada masing-masing login MT5 dengan URL dan token yang sama; identitas akun diambil otomatis dari login MT5.

## 5. Izinkan koneksi WebRequest di MT5

Di MetaTrader 5 buka:

`Tools > Options > Expert Advisors > Allow WebRequest for listed URL`

Tambahkan origin domain website, misalnya:

`https://journal.example.com`

Untuk server lokal, tambahkan URL lokal yang digunakan. Pastikan hostname dapat diakses dari komputer MT5. Jika memakai HTTPS, sertifikat TLS server harus valid.

## 6. Jalankan dan verifikasi

1. Buka dashboard melalui domain yang sudah dikonfigurasi.
2. Pastikan PHP dapat terhubung ke MySQL.
3. Attach EA pada chart dan aktifkan Algo Trading.
4. Lihat tab Journal/Experts MT5 untuk status sinkronisasi atau pesan error.
5. Setelah sync berhasil, akun akan tersimpan di database dan tampil pada dashboard. Pemilih akun muncul jika lebih dari satu akun sudah tersinkron.
6. Uji posisi terbuka, pending order, history, serta balance operation dari akun yang digunakan.

EA mengirim snapshot posisi terbuka dan pending order saat state akun berubah atau heartbeat. History awal dikirim sampai batas `InpMaxInitialTrades`, kemudian diperbarui secara incremental.

## 7. Build CSS (opsional)

CSS hasil build tersedia di `assets/css/app.css`. Untuk membuat ulang setelah mengubah class Tailwind:

```sh
npm ci
npm run build:css
```

Untuk development tanpa menjalankan build manual setiap perubahan:

```sh
npm run dev:css
```

Biarkan watcher tetap berjalan. Website tetap memakai hasil CSS terakhir dari `assets/css/app.css`.

## Catatan untuk deployment publik

- Lindungi `config.php` agar tidak dapat diunduh melalui web server. Repository menyediakan aturan Git ignore, tetapi aturan itu tidak menggantikan konfigurasi web server.
- Endpoint `api-data.php` menyajikan data dashboard dan belum memiliki autentikasi pengguna. Tambahkan HTTP authentication atau pembatasan akses web server jika data tidak boleh publik.
- Gunakan HTTPS. Jangan memasukkan password atau token asli ke source code yang akan diunggah.
- Jika kredensial pernah masuk ke commit Git, menghapusnya dari file saja tidak menghapusnya dari riwayat commit; rotasi password/token dan bersihkan riwayat sebelum repository dipublikasikan.
- Folder aplikasi harus dapat menulis `last_sync.txt`, yang diperbarui oleh `api-sync.php` dan dibaca oleh `check-sync.php` untuk memberi tahu browser bahwa ada sync baru. File ini dibuat otomatis saat sync pertama, jadi folder aplikasi harus dapat ditulisi oleh user web server.
