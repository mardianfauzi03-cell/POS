# Laporan Audit Konfigurasi & Kueri Database (Database Audit)

## 1. Analisis Konfigurasi Koneksi (`config/db.php`)

### Sebelum Perbaikan
- **Kredensial**: Menggunakan akun root tanpa password yang tertulis secara *hardcoded*.
- **Charset**: Tidak menentukan charset koneksi, berpotensi mengalami ketidakcocokan karakter multibyte/UTF-8.
- **Timeout**: Tidak ada batasan waktu koneksi (*connection timeout*), jika database hang maka aplikasi akan ikut hang tanpa batas.
- **Error Handling**: `die("Connection failed: " . $conn->connect_error);` mengekspos rincian teknis port dan IP server database secara terbuka.
- **Environment**: Tidak ada isolasi konfigurasi antara dev/staging/produksi.

### Setelah Perbaikan (Hardened)
- **Dukungan .env**: Membaca variabel `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET`, `DB_TIMEOUT` dari file `.env`.
- **Fallback Aman**: Tetap memiliki fallback default yang kompatibel dengan instalasi lokal Laragon sehingga aplikasi tidak terputus saat `.env` belum dibuat.
- **Charset**: Diinisialisasi dengan `$conn->set_charset("utf8mb4")` untuk dukungan penuh unicode, emoji, dan integritas teks.
- **Connection Timeout**: Ditetapkan default 5 detik (`MYSQLI_OPT_CONNECT_TIMEOUT, 5`).
- **Error Logging Terisolasi**: Error teknis dicatat ke `error_log` internal PHP, sementara klien hanya menerima pesan umum bersahabat tanpa detail kredensial.
- **Template `.env.example`**: Disediakan di root dan di folder `database/` tanpa password sensitif.

---

## 2. Analisis Kueri SQL & Keamanan Transaksi

### Temuan & Mitigasi
1. **Pencegahan Injeksi SQL**:
   - Query penyesuaian stok produk pada `process_sale.php` telah dikonversi menggunakan prepared statements (`$updStockStmt = $conn->prepare(...)`).
   - Query pencarian dan pembuatan pelanggan piutang telah dikonversi menggunakan prepared statements.
   - Query pencatatan piutang telah dikonversi menggunakan prepared statements berparameter `sisddssi`.
   - Query update loyalitas poin dan nomor telepon pelanggan telah dikonversi menggunakan prepared statements.
   - Query penghapusan aturan tier pada `process_smart_pricing.php` telah dikonversi menggunakan prepared statements.
   - Query lookup level pelanggan di `save_new_customer.php` telah dikonversi menggunakan prepared statements.

2. **Optimasi Bebas Beban DDL di Waktu Muat Halaman**:
   - Di `modules/products/products.php`, sebelumnya terdapat pengecekan kolom `SHOW COLUMNS` dan `ALTER TABLE` pada setiap kali halaman dimuat. Hal ini dioptimasi dengan session guard (`$_SESSION['__produk_schema_verified']`) sehingga hanya dievaluasi satu kali per sesi pengguna, menghemat I/O kueri database secara signifikan.

3. **Integritas Transaksi (ACID)**:
   - Disarankan untuk transaksi multi-item kasir yang kompleks di masa depan untuk sepenuhnya memanfaatkan blok `mysqli::begin_transaction()`, `mysqli::commit()`, dan `mysqli::rollback()`.

---

## 3. Keamanan File Dump Database
- Seluruh 24 file `.sql` di folder `database/` telah diproteksi dengan `.htaccess` (`Deny from all`).
- File duplikat `config/SN_OTISTA.sql` telah dihapus dari folder konfigurasi.
- Database produksi tidak pernah diubah secara destruktif (tidak ada tabel yang di-drop).
