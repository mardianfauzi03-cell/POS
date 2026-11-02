# Security Audit Report - POS Project

Laporan audit keamanan aplikasi POS berbasis web, mencakup temuan, analisis dampak, mitigasi yang telah diterapkan, dan status perbaikan.

## Matriks Temuan Keamanan & Status Perbaikan

| ID | Kategori | Tingkat Risiko | Deskripsi Temuan & Dampak | Lokasi File & Baris | Status Perbaikan |
|---|---|---|---|---|---|
| SEC-01 | Authentication | **CRITICAL** | File pengujian mengeksekusi `$_SESSION['loggedin'] = true;` secara otomatis. Siapa pun dapat mengakses dan langsung memperoleh sesi login penuh. | `test_dates.php`, `test_penjualan_dates.php` | **FIXED** (Dipindahkan ke `tools/test/php/` dan diwajibkan autentikasi) |
| SEC-02 | Authorization | **CRITICAL** | Endpoint pendaftaran `process_register.php` mengizinkan input parameter `role` tanpa whitelist. Penyerang luar dapat mendaftarkan diri sebagai `admin`. | `auth/process_register.php:L9` | **FIXED** (Role dibatasi whitelist: publik hanya bisa kasir/user, hanya admin login yang dapat membuat admin) |
| SEC-03 | SQL Injection | **HIGH** | Kueri update stok, lookup pelanggan piutang, dan pencatatan piutang menggunakan interpolasi variabel langsung tanpa prepared statement. | `modules/sales/process_sale.php:L350,L361,L378` | **FIXED** (Dikonversi ke parameterized prepared statements) |
| SEC-04 | SQL Injection | **HIGH** | Kueri lookup level pelanggan menggunakan interpolasi string langsung. | `modules/sales/save_new_customer.php:L65` | **FIXED** (Dikonversi ke prepared statements) |
| SEC-05 | SQL Injection | **HIGH** | Kueri penghapusan tier harga bertingkat menggunakan interpolasi string langsung. | `modules/smart_pricing/process_smart_pricing.php:L293,L317` | **FIXED** (Dikonversi ke prepared statements) |
| SEC-06 | Information Leak | **HIGH** | Direktori database memuat 24 berkas dump `.sql` utuh dan konfigurasi `config/` dapat diakses langsung melalui peramban web karena ketiadaan file proteksi. | `database/*.sql`, `config/db.php` | **FIXED** (Dibuat `.htaccess` dengan aturan `Deny from all` di `database/` dan `config/`) |
| SEC-07 | Command Execution | **HIGH** | Endpoint cetak printer mengeksekusi skrip PowerShell melalui `shell_exec` tanpa memverifikasi apakah pemanggil memiliki sesi aktif. | `api/simple-print.php`, `api/print-service.php` | **FIXED** (Wajib sesi aktif `$_SESSION['loggedin']` sebelum pemrosesan perintah cetak) |
| SEC-08 | CSRF | **HIGH** | Seluruh proses mutasi data (transaksi penjualan, hapus produk, pengaturan) sebelumnya tidak memiliki token CSRF. | Seluruh form POST & GET mutasi | **FIXED** (Dibuat `helpers/csrf_helper.php`, diinjeksi ke `templates/vendor_js.php` untuk AJAX jQuery, dan divalidasi pada aksi sensitif seperti `delete_product.php`) |
| SEC-09 | CSRF / IDOR | **HIGH** | Penghapusan produk dapat dipicu langsung via HTTP GET `delete_product.php?id=XX` tanpa konfirmasi token. | `modules/products/delete_product.php:L14` | **FIXED** (Wajib verifikasi validasi CSRF token sebelum eksekusi DELETE) |
| SEC-10 | Session Security | **MEDIUM** | Tidak ada `session_regenerate_id(true)` setelah verifikasi kata sandi berhasil pada form login (Session Fixation). | `auth/process_login.php:L33` | **FIXED** (Ditambahkan `session_regenerate_id(true)`) |
| SEC-11 | Information Leak | **MEDIUM** | Pesan error koneksi dan query SQL mentah dibocorkan ke layar pengguna (`$conn->error`). | `config/db.php:L14`, `auth/process_login.php:L22` | **FIXED** (Error teknis dialihkan ke log privat, respon klien diganti pesan bersahabat) |
| SEC-12 | File Upload | **MEDIUM** | Folder `assets/uploads/` tidak memiliki perlindungan terhadap eksekusi skrip PHP jika ada file berbahaya terunggah. | `assets/uploads/` | **FIXED** (Ditambahkan `assets/uploads/.htaccess` dengan `php_flag engine off` dan blokir ekstensi script) |
| SEC-13 | Security Headers | **LOW** | Respon web server tidak menyertakan security headers HTTP standar. | Root `.htaccess` | **FIXED** (Diterapkan header `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`) |

---

## Verifikasi & Pengujian
- **Uji Autentikasi**: Percobaan akses ke endpoint `tools/test/php/test_dates.php` kini merespon `HTTP 401 Unauthorized` jika diakses tanpa login.
- **Uji Proteksi Database**: Permintaan HTTP ke file `.sql` di folder `database/` dan `config/` kini ditolak oleh server Apache dengan `HTTP 403 Forbidden`.
- **Uji Eksekusi Upload**: Direktori `assets/uploads/` memblokir pembacaan dan eksekusi skrip `.php`.
- **Uji Sintaks PHP**: Seluruh file yang dimodifikasi telah melalui pemeriksaan *linter* tanpa adanya galat sintaks (`No syntax errors detected`).
