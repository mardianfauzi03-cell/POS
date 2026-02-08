# Implementasi Log Aktivitas - Dokumentasi

## File yang Dibuat/Diperbarui

### 1. Helper Functions (`helpers/log_helper.php`)
File ini berisi fungsi-fungsi helper untuk mencatat log aktivitas ke database. Fungsi utama:

- **`logActivity()`** - Fungsi umum untuk mencatat aktivitas
- **`logLogin()`** - Catat login pengguna
- **`logLogout()`** - Catat logout pengguna
- **`logSale()`** - Catat penjualan
- **`logPayment()`** - Catat pembayaran piutang
- **`logProduct()`** - Catat aktivitas produk (Tambah/Edit/Hapus)
- **`logSupplier()`** - Catat aktivitas supplier
- **`logPurchase()`** - Catat aktivitas pembelian
- **`logUser()`** - Catat aktivitas pengguna
- **`logCustomer()`** - Catat aktivitas pelanggan
- **`logExpense()`** - Catat aktivitas pengeluaran
- **`logStockAdjustment()`** - Catat penyesuaian stok
- **`logSettings()`** - Catat perubahan pengaturan
- **`logBackup()`** - Catat backup database

### 2. Modul Pengeluaran (`modules/expenses/process_pengeluaran.php`)
Sudah ditambahkan logging untuk:
- **Tambah Pengeluaran** - Tercatat saat pengeluaran baru ditambahkan
- **Edit Pengeluaran** - Tercatat saat pengeluaran diubah
- **Hapus Pengeluaran** - Tercatat saat pengeluaran dihapus

## Cara Menggunakan

### Menambahkan Logging ke Modul Lain

1. **Include helper file** di bagian atas file process:
```php
require_once __DIR__ . '/../../helpers/log_helper.php';
```

2. **Panggil fungsi logging** setelah operasi berhasil:

#### Contoh untuk Produk:
```php
// Setelah insert produk berhasil
logProduct($conn, $user_id, 'Tambah', $kode_produk, $nama_produk, $product_id);

// Setelah edit produk berhasil
logProduct($conn, $user_id, 'Edit', $kode_produk, $nama_produk, $product_id);

// Setelah hapus produk berhasil
logProduct($conn, $user_id, 'Hapus', $kode_produk, $nama_produk, $product_id);
```

#### Contoh untuk Penjualan:
```php
// Setelah penjualan berhasil disimpan
logSale($conn, $user_id, $nomor_struk, $total_bayar);
```

#### Contoh untuk Pembelian:
```php
// Setelah pembelian berhasil
logPurchase($conn, $user_id, 'Tambah', $nomor_pembelian, $total);
```

#### Contoh untuk Supplier:
```php
// Tambah supplier
logSupplier($conn, $user_id, 'Tambah', $nama_supplier, $supplier_id);

// Edit supplier
logSupplier($conn, $user_id, 'Edit', $nama_supplier, $supplier_id);

// Hapus supplier
logSupplier($conn, $user_id, 'Hapus', $nama_supplier, $supplier_id);
```

#### Contoh untuk Pelanggan:
```php
// Tambah pelanggan
logCustomer($conn, $user_id, 'Tambah', $nama_pelanggan, $customer_id);
```

#### Contoh untuk Login/Logout:
```php
// Di process_login.php setelah login berhasil
logLogin($conn, $user_id, $username);

// Di logout.php
logLogout($conn, $user_id, $username);
```

## File-file yang Perlu Ditambahkan Logging

### Prioritas Tinggi:
1. ✅ **Pengeluaran** - SUDAH SELESAI
2. ⏳ **Penjualan** (`process_sale.php`) - Perlu ditambahkan
3. ⏳ **Produk** (`process_product.php`) - Perlu ditambahkan
4. ⏳ **Pembelian** (`process_purchase.php`) - Perlu ditambahkan
5. ⏳ **Login/Logout** (`process_login.php`, `logout.php`) - Perlu ditambahkan

### Prioritas Sedang:
6. ⏳ **Supplier** (`process_supplier.php`) - Perlu ditambahkan
7. ⏳ **Pelanggan** (`modules/receivables/process_pelanggan.php`) - Perlu ditambahkan
8. ⏳ **Pembayaran Piutang** (`modules/receivables/process_pembayaran.php`) - Perlu ditambahkan
9. ⏳ **Pengguna** (`process_user.php`) - Perlu ditambahkan

### Prioritas Rendah:
10. ⏳ **Pengaturan** (`process_settings.php`) - Perlu ditambahkan
11. ⏳ **Backup** (`backup.php`) - Perlu ditambahkan

## Format Log yang Tercatat

Log akan tersimpan di tabel `log_aktivitas` dengan format:
- **pengguna_id**: ID pengguna yang melakukan aktivitas
- **deskripsi**: Deskripsi aktivitas (contoh: "Tambah pengeluaran - No: PGR202602030001, Kategori: Transportasi, Jumlah: Rp 200.000")
- **tabel**: Nama tabel terkait (contoh: "pengeluaran")
- **tabel_id**: ID record terkait (jika ada)
- **dibuat_pada**: Timestamp otomatis

## Status Implementasi

- ✅ Helper functions dibuat
- ✅ Modul pengeluaran sudah menggunakan logging
- ⏳ Modul lain menunggu implementasi

## Langkah Selanjutnya

Untuk mengaktifkan logging di semua modul, perlu menambahkan:
1. `require_once` helper file
2. Panggilan fungsi log setelah setiap operasi berhasil (tambah/edit/hapus)
