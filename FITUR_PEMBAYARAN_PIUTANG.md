# Fitur Pembayaran Piutang - Dokumentasi Implementasi

## Overview
Telah ditambahkan fitur pembayaran Piutang (cicilan/kredit) pada menu transaksi penjualan. Fitur ini memungkinkan mencatat penjualan yang belum dibayar dan otomatis membuat customer baru jika belum ada di database.

## Fitur Utama

### 1. Metode Pembayaran Piutang
- **Lokasi**: Modal Pembayaran
- **Opsi**: Tunai, Transfer, Debit, Kredit, **Piutang (Baru)**
- **Default**: Tunai

### 2. Validasi Nama Customer untuk Piutang
- Ketika metode **Piutang** dipilih:
  - ✅ Nama Customer wajib diisi (minimal 3 karakter)
  - ✅ Kolom "Jumlah Bayar" disembunyikan
  - ✅ Kolom "Kembalian" disembunyikan
  - ✅ Pembayaran otomatis diset ke 0

### 3. Autocomplete Nama Customer
- ✅ Sinkron dengan tabel `pelanggan`
- ✅ Menampilkan nama dan telepon customer
- ✅ Minimal 1 karakter untuk trigger autocomplete
- ✅ Jika customer tidak ditemukan, nama dapat diketik manual

### 4. Auto-Insert Customer Baru
- Ketika metode **Piutang** dan nama customer digunakan untuk pertama kali:
  - ✅ Sistem otomatis mengecek apakah customer ada di database
  - ✅ Jika tidak ada, customer baru otomatis dibuat
  - ✅ Customer disimpan dengan status `aktif = 1`

## File yang Dimodifikasi/Dibuat

### 1. **modules/sales/sales.php**
**Perubahan UI Modal Pembayaran:**
- ✅ Tambah dropdown "Metode Pembayaran" dengan opsi: Tunai, Transfer, Debit, Kredit, Piutang
- ✅ Tambah logic untuk show/hide kolom berdasarkan metode pembayaran
- ✅ Input "Nama Customer" tetap ada dan sekarang wajib untuk Piutang

**Perubahan JavaScript:**
- ✅ `handlePaymentMethodChange()` - menangani perubahan metode pembayaran
- ✅ `bayar()` - diupdate untuk inisialisasi payment method default ke 'cash'
- ✅ `submitPayment()` - diupdate untuk validasi customer untuk metode piutang
- ✅ `setupCustomerAutocomplete()` - ditingkatkan dengan event blur untuk detect customer baru

**Perubahan HTML:**
- ✅ Tambah input hidden untuk `payment_method`

### 2. **modules/sales/process_sale.php**
**Perubahan Logic:**
- ✅ Mengambil `payment_method` dari POST
- ✅ Ketika metode piutang dan customer tidak ada, otomatis insert ke tabel `pelanggan`
- ✅ Query sudah prepared statement untuk security
- ✅ Menyimpan `payment_method` ke database pada setiap transaksi

### 3. **modules/sales/get_customers.php**
- ✅ Minor: Menambah support untuk parameter `check_exact` (untuk future use)

### 4. **modules/sales/save_new_customer.php** (Baru)
- ✅ API endpoint untuk insert customer baru (prepared statement)
- ✅ Cek duplikat sebelum insert
- ✅ Return JSON response

## Alur Kerja

### Scenario 1: Transaksi Tunai (Normal)
```
1. Click "Bayar"
2. Modal muncul - default "Tunai"
3. Isi Nama Customer (optional)
4. Isi Jumlah Bayar >= Total
5. Click "Selesai & Print"
6. Transaksi tersimpan dengan metode_pembayaran = 'cash'
```

### Scenario 2: Transaksi Piutang - Customer Baru
```
1. Click "Bayar"
2. Modal muncul - default "Tunai"
3. Ubah metode ke "Piutang"
   → Nama Customer menjadi wajib (tanda * merah)
   → Kolom "Jumlah Bayar" dan "Kembalian" disembunyikan
4. Ketik nama customer baru (contoh: "Toko ABC")
   → Autocomplete mencari di database
   → Tidak ada hasil
5. Click "Selesai & Print"
6. Sistem otomatis insert customer "Toko ABC" ke tabel pelanggan
7. Transaksi tersimpan dengan metode_pembayaran = 'piutang'
```

### Scenario 3: Transaksi Piutang - Customer Existing
```
1. Click "Bayar"
2. Modal muncul - default "Tunai"
3. Ubah metode ke "Piutang"
4. Ketik nama customer (contoh: "Toko ABC")
   → Autocomplete menampilkan "Toko ABC (08123456789)"
5. Select dari autocomplete
6. Click "Selesai & Print"
7. Transaksi tersimpan dengan metode_pembayaran = 'piutang'
```

## Database Changes

### Tabel `penjualan`
- Kolom `metode_pembayaran` enum sudah support: `('cash','transfer','debit','credit','piutang')`

### Tabel `pelanggan`
- Tidak ada perubahan struktur
- Auto-insert customer baru dengan `aktif = 1`

## Validasi & Error Handling

| Scenario | Validasi | Error Message |
|----------|----------|---------------|
| Piutang tanpa nama customer | ✅ | "Nama pelanggan wajib diisi untuk metode pembayaran Piutang!" |
| Piutang dengan nama < 3 karakter | ✅ | "Nama pelanggan wajib diisi untuk metode pembayaran Piutang!" |
| Tunai tanpa pembayaran | ✅ | "Silakan masukkan jumlah pembayaran!" |
| Tunai pembayaran < total | ✅ | "Pembayaran tidak cukup! Kurang Rp ..." |

## Security
- ✅ Prepared statements untuk semua query database
- ✅ Session validation di semua endpoints
- ✅ Sanitasi input customer name
- ✅ CSRF protection via session

## Testing Checklist

- [ ] Test transaksi Tunai normal
- [ ] Test transaksi Tunai dengan customer
- [ ] Test metode Piutang tanpa nama customer (harus error)
- [ ] Test metode Piutang dengan nama customer baru
- [ ] Test metode Piutang dengan nama customer existing
- [ ] Verifikasi customer baru tersimpan di tabel pelanggan
- [ ] Verifikasi payment_method tersimpan di tabel penjualan
- [ ] Test metode Transfer/Debit/Kredit (masih normal)
- [ ] Test autocomplete mencari customer existing
- [ ] Test receipt print untuk transaksi piutang

## Catatan
- Metode pembayaran akan ditampilkan di receipt jika sudah diimplement di template receipt
- Customer otomatis dibuat hanya saat transaksi, tidak dari modal saja
- Untuk integration dengan modul piutang (receivables), dapat menggunakan field `nama_pelanggan` dan `metode_pembayaran` dari tabel `penjualan`

## Tanggal Implementasi
4 Februari 2026
