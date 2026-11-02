# Database Audit Report - POS Project

Salinan ringkas audit database untuk repositori `audit/` (merujuk pada analisis detail di `database/database-audit.md`).

## 1. Pembaruan Konfigurasi (`config/db.php`)
- **Pemuatan Berkas Lingkungan (.env)**: Konfigurasi host, port, user, password, charset, dan timeout sekarang dapat dimuat secara dinamis dari `.env` tanpa mengekspos kredensial ke Git.
- **Set Karakter utf8mb4**: Koneksi secara otomatis menginisialisasi `$conn->set_charset("utf8mb4")`.
- **Connection Timeout**: Diatur default 5 detik untuk mencegah proses PHP tertahan jika layanan basis data bermasalah.
- **Penyembunyian Pesan Kesalahan Teknis**: Error internal dicatat ke log server, bukan ke peramban pengguna.

## 2. Optimasi Kueri
- **Caching Skema Produk**: Kueri `SHOW COLUMNS` dan `ALTER TABLE` berulang pada setiap pembukaan halaman produk kini di-cache dalam sesi (`$_SESSION['__produk_schema_verified']`).
- **Hardening Prepared Statements**: Kueri mutasi stok, pembuatan pelanggan, pencatatan piutang, pemberian poin loyalitas, serta penghapusan tier harga bertingkat telah dikonversi ke prepared statements.

## 3. Perlindungan File Backup
- Berkas dump database dilindungi dari unduhan HTTP langsung melalui `database/.htaccess`.
- File duplikat di folder `config/` telah disingkirkan.
