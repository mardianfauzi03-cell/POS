# File Inventory - POS Project

Inventarisasi direktori dan file dalam repositori aplikasi POS.

## 1. Inventaris Direktori Utama

| Direktori | Deskripsi | Status |
|---|---|---|
| `api/` | Endpoint API untuk komunikasi client-server (print, smart pricing, health-check) | Aktif & Terlindungi Sesi |
| `app/root-php/` | Berisi logika implementasi modul lama yang dipanggil oleh wrapper di root | Aktif (Legacy Integration) |
| `assets/` | Berkas statis CSS, JavaScript, vendor libraries, dan unggahan pengguna | Aktif (.htaccess pengaman di uploads) |
| `auth/` | Pengendali autentikasi pengguna (login, logout, registrasi) | Aktif & Dikeraskan |
| `config/` | Konfigurasi database dan profil cetak printer | Aktif & Terproteksi (.htaccess) |
| `database/` | Skrip migrasi dan arsip backup SQL | Aktif & Terproteksi (.htaccess) |
| `docs/` | Dokumentasi panduan operasional, fitur, dan log perbaikan | Aktif & Terorganisir |
| `helpers/` | Kelas dan fungsi pembantu (pricing, poin, menu access, CSRF, logging) | Aktif |
| `modules/` | Seluruh modul bisnis mandiri (products, sales, purchases, retur, dll.) | Aktif |
| `templates/` | Komponen layout bersama (sidebar, vendor scripts, header) | Aktif |
| `tools/` | Skrip pengujian internal, diagnostik, dan utilitas teknis | Aktif (Hanya untuk Admin/Dev) |
| `utils/` | Endpoint pembantu data AJAX | Aktif |
| `cleanup/` | Laporan dan karantina berkas sisa audit | Baru |
| `audit/` | Laporan komprehensif audit keamanan, database, dan arsitektur | Baru |

## 2. Inventaris Wrapper di Root
File-file PHP di root berfungsi sebagai gerbang URL lama (*URL proxy / forwarders*) yang menjaga tautan lama pengguna tetap berfungsi:
- `products.php` -> Memanggil `app/root-php/products.php` -> mengarah ke `modules/products/products.php`.
- `sales.php` -> Memanggil `modules/sales/sales.php`.
- `purchases.php` -> Memanggil `modules/purchases/purchases.php`.
- `settings.php` -> Memanggil `modules/settings/settings.php`.
- `users.php` -> Memanggil `modules/users/users.php`.
- `transactions.php`, `sales_report.php`, `profit_report.php`, `stock_report.php` -> Memanggil modul laporan terkait.
- `customer_levels.php`, `discounts.php`, `smart_pricing.php`, `pengeluaran.php` -> Mengarahkan ke modul bersangkutan.

Semua wrapper ini dipertahankan utuh untuk menjamin **nol regresi URL**.
