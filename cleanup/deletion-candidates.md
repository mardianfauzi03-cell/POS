# Deletion Candidates & Actions - POS Project

Laporan ini memuat evaluasi file yang dipertimbangkan untuk dihapus atau dipindahkan beserta analisis risikonya.

## 1. Tindakan Penghapusan Terverifikasi (Aman)

| File | Ukuran | Fungsi | Alasan Penghapusan | Risiko | Tindakan |
|---|---|---|---|---|---|
| `config/SN_OTISTA.sql` | 145.9 KB | Database SQL dump | Merupakan duplikat persis dari `database/SN_OTISTA.sql`. Berbahaya jika berada di folder konfigurasi publik. | Nol. Versi identik tersimpan di folder `database/` yang terproteksi. | Dihapus dari `config/`. |
| `debug_print.log` | 51.8 MB | Log print request | Mengandung akumulasi dump payload HTML struk belanja ratusan transaksi. Menghabiskan kapasitas disk. | Nol. Informasi audit esensial tercatat di tabel `log_aktivitas`. | Log dikosongkan (truncate) dan diberi batas rotasi 2MB. |
| `OFFLINE_TESTING_CHECKLIST.md` (root) | 10.6 KB | Dokumentasi checklist | Duplikat dari `docs/offline/OFFLINE_TESTING_CHECKLIST.md`. | Nol. | Dihapus salinan di root, versi di `docs/offline/` dipertahankan. |

## 2. File Pengujian Berbahaya (Dipindahkan & Dinonaktifkan)

| File | Lokasi Asal | Lokasi Baru | Alasan | Modifikasi Keamanan |
|---|---|---|---|---|
| `test_dates.php` | Root | `tools/test/php/test_dates.php` | Mengandung backdoor bypass login `$_SESSION['loggedin'] = true;`. | Dipindahkan ke tools, baris bypass dihapus, wajib autentikasi. |
| `test_penjualan_dates.php` | Root | `tools/test/php/test_penjualan_dates.php` | Mengandung backdoor bypass login `$_SESSION['loggedin'] = true;`. | Dipindahkan ke tools, baris bypass dihapus, wajib autentikasi. |
| `test_retur_api.html` | Root | `tools/test/html/test_retur_api.html` | File uji manual AJAX retur di root. | Dipindahkan ke tools/test/html/. |
| `test_retur_orderby_fix.html` | Root | `tools/test/html/test_retur_orderby_fix.html` | File uji manual pengurutan retur. | Dipindahkan ke tools/test/html/. |
| `test_retur_syntax.html` | Root | `tools/test/html/test_retur_syntax.html` | File uji sintaks retur. | Dipindahkan ke tools/test/html/. |

## 3. File yang DIPERTAHANKAN (Tidak Dihapus)

| Kategori | File | Alasan Dipertahankan |
|---|---|---|
| **Root Wrappers** | `products.php`, `sales.php`, `purchases.php`, `settings.php`, `users.php`, dll. | Menjaga kompatibilitas bookmark URL lama, redirect modular, dan shortcut kiosk. |
| **PWA & Offline** | `manifest.json`, `offline.html`, `assets/js/service-worker.js` | Digunakan untuk fitur Offline PWA dan kasir standalone. |
| **Kiosk Scripts** | `BUAT_SHORTCUT_KIOSK.bat`, `START_KIOSK_CHROME.bat`, `START_KIOSK_EDGE.bat` | Digunakan oleh kasir di perangkat fisik untuk membuka mode fullscreen kiosk thermal printing. |
| **Migrations** | `database/*.sql` | Seluruh 24 file backup dan skema migrasi database tetap dipertahankan dan dilindungi `.htaccess`. |
