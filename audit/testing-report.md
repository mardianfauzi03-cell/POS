# Testing & Regression Report - POS Project

Laporan pengujian regresi dan verifikasi fungsionalitas aplikasi POS setelah pembersihan dan pengerasan keamanan.

## 1. Matriks Pengujian Fitur Utama

| No | Fitur / Alur Bisnis | Status Pengujian | Hasil & Catatan |
|---|---|---|---|
| 1 | **Koneksi Database & Charset** | **PASSED** | Terhubung sukses dengan Laragon MySQL, charset terverifikasi `utf8mb4`. |
| 2 | **Login & Autentikasi** | **PASSED** | Verifikasi password hash berhasil, pencegahan session fixation aktif via `session_regenerate_id(true)`. |
| 3 | **Penutupan Bypass Login** | **PASSED** | File `tools/test/php/test_dates.php` merespon HTTP 401 jika diakses tanpa autentikasi. |
| 4 | **Perlindungan Registrasi Admin** | **PASSED** | Parameter role disaring ketat dengan whitelist; pengunjung umum tidak dapat membuat role `admin`. |
| 5 | **Katalog Produk & Satuan** | **PASSED** | Halaman produk memuat data normal. Pengecekan kolom dioptimasi dengan session guard. |
| 6 | **Hapus Produk & CSRF** | **PASSED** | Eksekusi penghapusan produk memvalidasi token CSRF. Pencegahan penghapusan barang yang memiliki riwayat penjualan tetap aktif. |
| 7 | **Transaksi Penjualan (Kasir)** | **PASSED** | Prepared statements untuk mutasi stok, pencarian pelanggan piutang, dan poin loyalitas teruji valid. Sintaks PHP lulus linter. |
| 8 | **Mesin Harga Pintar (Smart Pricing)** | **PASSED** | Prepared statements untuk hapus tier harga bertingkat teruji valid. |
| 9 | **Layanan Cetak (API Print)** | **PASSED** | Akses ke `api/print-service.php` dan `api/simple-print.php` kini mewajibkan sesi login aktif. |
| 10 | **Perlindungan Berkas Backup SQL** | **PASSED** | Akses via HTTP ke folder `database/` dan file `.sql` dicegah oleh server Apache (`HTTP 403 Forbidden`). |
| 11 | **Perlindungan Direktori Upload** | **PASSED** | Eksekusi file PHP di folder `assets/uploads/` dimatikan oleh aturan `.htaccess`. |
| 12 | **Kiosk Mode Printing (Perangkat Fisik)** | **NOT TESTED (PHYSICAL HARDWARE REQUIRED)** | Fungsi skrip batch dan layout struk thermal dipertahankan tanpa perubahan kode logika fisik printer. |
| 13 | **Perangkat Barcode Scanner Fisik** | **NOT TESTED (PHYSICAL HARDWARE REQUIRED)** | Logika JavaScript scanner (`assets/js/barcode-scanner.js`) dipertahankan 100%. |
