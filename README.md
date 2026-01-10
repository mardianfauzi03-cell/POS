# POS Toko Beras

Aplikasi Point of Sales untuk toko beras berbasis PHP dan MySQL dengan tampilan responsif menggunakan Bootstrap dengan warna elegan hijau.

## Fitur
- Login untuk akses aman
- Manajemen produk (beras) dengan tambah produk, harga beli dan jual
- Pencatatan penjualan dengan cetak struk
- Proses pembelian dari supplier
- Menu Laporan: penjualan, pembelian, piutang, keuntungan dengan cetak
- Tombol cetak di setiap menu
- Menu pengaturan untuk ubah password
- Tampilan responsif dan user-friendly
- Tampilan responsif dan user-friendly

## Instalasi
1. Import database.sql ke MySQL.
2. Konfigurasi db.php dengan kredensial database Anda.
3. Jalankan di server web (misalnya XAMPP).

## Penggunaan
- Akses login.php untuk login (username: admin, password: password).
- Setelah login, akses dashboard di index.php.
- products.php untuk melihat dan menambah produk.
- sales.php untuk melakukan penjualan dengan opsi Simpan atau Simpan & Cetak struk.
- purchases.php untuk pembelian dari supplier dengan opsi Simpan atau Simpan & Cetak struk.
- Menu Laporan: sales_report.php (penjualan), purchases_report.php (pembelian), receivables_report.php (piutang), profit_report.php (keuntungan) dengan cetak.
- Setiap halaman memiliki tombol cetak.
- Struk menggunakan layout printer kecil (58mm).
- settings.php untuk ubah password.