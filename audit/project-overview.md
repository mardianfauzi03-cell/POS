# Project Overview - POS System (Pusat Jajanan Bogor / Toko Beras)

## 1. Deskripsi Aplikasi
Aplikasi POS (Point of Sale) ini adalah sistem kasir ritel dan grosir berbasis web yang dirancang khusus untuk toko bahan pokok/sembako dan beras. Sistem mendukung transaksi multi-satuan (sak, kg, pcs), level harga bertingkat (eceran, grosir, langganan), manajemen pelanggan dan poin loyalitas, kasir offline (PWA), cetak struk otomatis (kiosk thermal), piutang, pengeluaran kas, serta manajemen stok opname dan retur.

## 2. Stack Teknologi
- **Backend**: PHP 7.4 / 8.1+ dengan ekstensi MySQLi Native.
- **Database**: MySQL 5.7+ / MariaDB 10.4+.
- **Frontend**: HTML5, CSS3, JavaScript (Vanilla ES6 + jQuery), Bootstrap 5, FontAwesome, SweetAlert2.
- **Printing**: Direct Browser Printing via Iframe, Windows Kiosk Silent Print, QZ Tray support, dan PowerShell spooler helper.
- **Offline / PWA**: Service Worker Cache, LocalStorage / IndexedDB, Web App Manifest.

## 3. Modul & Fungsionalitas Inti
1. **Sales (Kasir)**: Antarmuka kasir cepat (Kasir Pintar style), barcode scanner, kalkulasi harga pintar, diskon produk/transaksi, rounding/pembulatan total belanja, dan multi-metode pembayaran (Tunai, QRIS, Transfer, Piutang).
2. **Products**: Katalog barang, barcode generator, multi-satuan dengan konversi berat/rasio, status aktif/non-aktif, dan impor/ekspor Excel.
3. **Purchases**: Manajemen pembelian stok ke supplier, Purchase Order (PO), cetak bukti terima barang, dan kalkulasi HPP.
4. **Receivables**: Pencatatan piutang jatuh tempo, riwayat pembayaran angsuran, dan kartu piutang pelanggan.
5. **Expenses**: Pencatatan pengeluaran operasional toko dan lampiran bukti kwitansi.
6. **Smart Pricing & Levels**: Penetapan aturan harga otomatis berdasarkan jumlah kuantiti pembelian dan kelompok level pelanggan.
7. **Stok Opname**: Penyesuaian stok sistem dengan stok fisik di gudang.
8. **Retur**: Retur barang penjualan dari pembeli dan retur barang pembelian ke pemasok.
9. **Reports**: Laporan penjualan harian/bulanan, laba kotor & bersih, pergerakan stok, dan slip keuangan.
10. **Users & Role Permission**: Pengaturan pengguna (Admin, Kasir) dengan kontrol akses menu granular.
