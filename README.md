# SANTAP+ (Platform Penyelamatan Makanan Surplus)

Aplikasi web PHP + MySQL untuk menghubungkan restoran yang memiliki makanan surplus dengan pengguna yang ingin mengambilnya secara gratis atau dengan harga rescue.

## Persyaratan Sistem
- PHP 8.0+ (ekstensi `pdo_mysql`, `fileinfo`)
- MySQL / MariaDB
- Apache (XAMPP/Laragon) atau PHP built-in server untuk pengembangan

## Cara Pemasangan

1. **Siapkan Database**
   - Buat database baru bernama `santapplus` di MySQL/MariaDB.
   - Impor struktur tabel dari `database/santapplus.sql`.
   - Untuk produksi, disarankan membuat user MySQL khusus (bukan `root`) dan memperbarui kredensial di `config/database.php`.

2. **Jalankan Aplikasi**
   - Salin folder `SANTAPPLUS` ke `htdocs/` (Apache), atau jalankan dengan PHP built-in server:
     ```bash
     php -S 127.0.0.1:8080 -t SANTAPPLUS
     ```
   - Buka `http://127.0.0.1:8080/` di browser.

3. **Jadwalkan Pembersih Kedaluwarsa (Cron / Task Scheduler)**
   - Skrip `cron/expire_foods.php` hanya dapat dijalankan melalui CLI (diblokir dari browser).
   - Di Windows, jadwalkan `cron/run_expiry.bat` melalui **Task Scheduler** agar berjalan setiap 5–15 menit.
   - Di Linux, tambahkan cron job:
     ```cron
     */10 * * * * php /path/to/SANTAPPLUS/cron/expire_foods.php
     ```

## Struktur Peran
- **Pengguna (`user`)**: Cari makanan, simpan favorit, buat & batalkan reservasi, lihat barcode pickup, beri rating & ulasan, kelola profil & reset password.
- **Restoran (`restaurant`)**: Kelola profil restoran, tambah/edit/tutup/hapus makanan beserta foto, verifikasi kode pickup (manual atau kamera), lihat riwayat & statistik.
- **Admin (`admin`)**: Persetujuan restoran, manajemen restoran, makanan, kategori, user, reservasi, statistik sistem, dan log aktivitas.
