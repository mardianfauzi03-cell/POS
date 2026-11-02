# Quarantine Manifest - POS Project

Dokumen ini mencatat seluruh file yang dipindahkan ke folder karantina (`cleanup/quarantine/`) selama proses audit dan pembersihan. Folder karantina diabaikan oleh Git via `.gitignore` untuk mencegah akumulasi file usang di repositori.

## Daftar File yang Dikarantina

| No | Nama File Asal | Lokasi Asal | Ukuran | Alasan Karantina | Status Verifikasi |
|---|---|---|---|---|---|
| 1 | `POS58` | `api/POS58` | ~2 KB | Dump HTML pengujian cetak thermal printer, tanpa ekstensi di folder API. | Aman dikarantina, tidak ada pemanggil. |
| 2 | `Canon G3010 series` | `api/Canon G3010 series` | ~2.5 KB | Dump HTML pengujian cetak printer besar, tanpa ekstensi di folder API. | Aman dikarantina, tidak ada pemanggil. |
| 3 | `copy_h2c.php` | `copy_h2c.php` (root) | 41 B | Berisi skrip self-unlink satu baris, sisa pengujian masa lalu. | Aman dikarantina. |
| 4 | `sales.php.backup_20260208` | `modules/sales/` | 72.7 KB | Salinan kode kasir lama bertanggal 08/02/2026. | Aman dikarantina. |
| 5 | `sales.php.bak` | `modules/sales/` | 66.4 KB | Salinan kode kasir lama. | Aman dikarantina. |
| 6 | `sales.php.pre_restore_20260126160815.bak` | `modules/sales/` | 0 B | File kosong sisa restore masa lalu. | Aman dikarantina. |
| 7 | `process_sale.php.bak` | `modules/sales/` | 10.6 KB | Salinan proses penjualan lama. | Aman dikarantina. |
| 8 | `print_purchase.php.backup` | `modules/purchases/` | 16.2 KB | Salinan cetak pembelian lama. | Aman dikarantina. |
| 9 | `purchases.js.bak` | `assets/js/modules/purchases/` | 17.9 KB | Salinan skrip JavaScript pembelian lama. | Aman dikarantina. |
| 10 | `transaction-detail-report.js.bak` | `assets/js/modules/reports/` | 13.3 KB | Salinan skrip laporan transaksi lama. | Aman dikarantina. |
| 11 | `sales.js.bak` | `assets/js/modules/sales/` | 6.4 KB | Salinan skrip penjualan lama. | Aman dikarantina. |
| 12 | `pengeluaran.js.backup` | `modules/expenses/` | 15.4 KB | Salinan skrip pengeluaran lama. | Aman dikarantina. |

## Catatan Keamanan
Semua file di atas telah tersimpan dalam commit checkpoint Git sebelumnya sehingga dapat dipulihkan sewaktu-waktu jika diperlukan.
Folder `cleanup/quarantine/` diproteksi dari akses web publik melalui `.htaccess` root.
