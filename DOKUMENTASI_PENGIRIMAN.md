# Dokumentasi Fitur Pengiriman (PO BARANG & PENGIRIMAN ANTAR TOKO)

## 📋 Ringkasan Fitur

Sistem Pengiriman memberikan dua fungsi utama untuk pengelolaan pengiriman barang:

### 1. **PO BARANG** (Purchase Order)
- Untuk membuat usulan/permintaan barang ke supplier
- **TIDAK mengurangi stok** produk
- Status: Draft → Sent → Confirmed → Received → Cancelled
- Nomor PO: `PO` + YYYYMMDD + 4 digit (contoh: PO202402030001)

### 2. **PENGIRIMAN ANTAR TOKO**
- Untuk mengirim barang antar cabang/toko
- **MENGURANGI stok** produk secara otomatis
- Status: Draft → Dikirim → Diterima → Dibatalkan
- Nomor Pengiriman: `PGR` + YYYYMMDD + 4 digit (contoh: PGR202402030001)

---

## 🗄️ Struktur Database

### Tabel: `po_barang`
```sql
- id: INT AUTO_INCREMENT PRIMARY KEY
- nomor_po: VARCHAR(50) UNIQUE NOT NULL
- tanggal_po: DATETIME
- supplier_id: INT (Foreign Key ke pemasok)
- status: ENUM('Draft', 'Sent', 'Confirmed', 'Received', 'Cancelled')
- total_harga: DECIMAL(15, 2)
- keterangan: TEXT
- dibuat_oleh: INT (Foreign Key ke pengguna)
- dibuat_pada: TIMESTAMP
- diupdate_pada: TIMESTAMP
```

### Tabel: `po_barang_detail`
```sql
- id: INT AUTO_INCREMENT PRIMARY KEY
- po_id: INT (Foreign Key ke po_barang)
- produk_id: INT (Foreign Key ke produk)
- jumlah: DECIMAL(10, 2)
- satuan: VARCHAR(50)
- harga_satuan: DECIMAL(12, 2)
- subtotal: DECIMAL(15, 2)
```

### Tabel: `pengiriman_antar_toko`
```sql
- id: INT AUTO_INCREMENT PRIMARY KEY
- nomor_pengiriman: VARCHAR(50) UNIQUE NOT NULL
- tanggal_pengiriman: DATETIME
- toko_asal: VARCHAR(100) NOT NULL
- toko_tujuan: VARCHAR(100) NOT NULL
- status: ENUM('Draft', 'Dikirim', 'Diterima', 'Dibatalkan')
- total_jumlah: DECIMAL(10, 2)
- keterangan: TEXT
- dibuat_oleh: INT (Foreign Key ke pengguna)
- dibuat_pada: TIMESTAMP
- diupdate_pada: TIMESTAMP
```

### Tabel: `pengiriman_antar_toko_detail`
```sql
- id: INT AUTO_INCREMENT PRIMARY KEY
- pengiriman_id: INT (Foreign Key ke pengiriman_antar_toko)
- produk_id: INT (Foreign Key ke produk)
- jumlah: DECIMAL(10, 2)
- satuan: VARCHAR(50)
- harga_per_unit: DECIMAL(12, 2)
- subtotal: DECIMAL(15, 2)
```

### Tabel: `log_pengurangan_stok`
```sql
- id: INT AUTO_INCREMENT PRIMARY KEY
- produk_id: INT (Foreign Key ke produk)
- jumlah_dikurangi: DECIMAL(10, 2)
- alasan: ENUM('Pengiriman_Antar_Toko', 'Penjualan', 'Adjustment', 'Return')
- referensi_id: INT
- referensi_tipe: VARCHAR(50)
- keterangan: TEXT
- dibuat_pada: TIMESTAMP
```

---

## 📂 File-File yang Dibuat

### Halaman Utama
1. **po_barang.php** - Halaman input dan list PO BARANG
2. **pengiriman_antar_toko.php** - Halaman input dan list PENGIRIMAN ANTAR TOKO
3. **laporan_pengiriman.php** - Halaman laporan pengiriman

### File Process (Backend)
1. **process_po_barang.php** - Menyimpan/menghapus PO BARANG
2. **process_pengiriman_antar_toko.php** - Menyimpan/menghapus pengiriman (dengan pengurangan stok)

### File JavaScript
1. **assets/js/modules/delivery/po-barang.js** - Logic form PO BARANG
2. **assets/js/modules/delivery/pengiriman-antar-toko.js** - Logic form PENGIRIMAN ANTAR TOKO

### API Endpoints
1. **api/get_produk_list.php** - Mendapatkan list produk
2. **api/get_produk_detail.php** - Mendapatkan detail produk (satuan, stok, harga)

### Migration
1. **migrate_pengiriman_tables.php** - Membuat semua tabel yang diperlukan

---

## 🚀 Cara Menggunakan

### Step 1: Buat Tabel Database
Jalankan file migration terlebih dahulu:
```
http://localhost/pos%20beras/migrate_pengiriman_tables.php
```

### Step 2: Akses Menu Pengiriman
1. Login sebagai Admin
2. Di sidebar, pilih menu **Pengiriman** → akan muncul 3 submenu:
   - **PO BARANG**
   - **Pengiriman Antar Toko**
   - **Laporan Pengiriman**

---

## 📝 Workflow PO BARANG

### Membuat PO Baru
1. Masuk ke menu **Pengiriman** → **PO BARANG**
2. Klik tab **"Buat PO Baru"**
3. Isi form:
   - Pilih Supplier (wajib)
   - Pilih Tanggal PO (wajib, default: hari ini)
   - Tambah Barang (klik tombol "+ Tambah Barang")
   - Untuk setiap barang:
     - Pilih Produk
     - Masukkan Jumlah
     - Masukkan Harga Satuan
     - Subtotal dihitung otomatis
   - Total Harga dihitung otomatis
   - Tambah Keterangan (opsional)
4. Klik tombol **"Simpan PO"**
5. Sistem akan generate nomor PO otomatis (PO + YYYYMMDD + 4 digit)

### Melihat Daftar PO
1. Klik tab **"Daftar PO"**
2. Tabel menampilkan semua PO dengan:
   - Nomor PO
   - Tanggal PO
   - Nama Supplier
   - Status (Draft, Sent, Confirmed, Received, Cancelled)
   - Total Harga
3. Untuk PO dengan status Draft, bisa di-Edit atau Hapus
4. Untuk semua PO, bisa di-View untuk melihat detail

### Catatan PO BARANG
- ⚠️ **Stok produk TIDAK dikurangi** saat membuat PO
- PO hanya untuk usulan/permintaan ke supplier
- Status bisa diubah manually di database jika sudah dikonfirmasi supplier

---

## 📝 Workflow PENGIRIMAN ANTAR TOKO

### Membuat Pengiriman Baru
1. Masuk ke menu **Pengiriman** → **Pengiriman Antar Toko**
2. Klik tab **"Buat Pengiriman Baru"**
3. Isi form:
   - Pilih Toko Asal (wajib) - tempat barang diambil
   - Pilih Toko Tujuan (wajib) - tempat barang dikirim
   - Sistem akan validasi: **Toko asal harus berbeda dengan toko tujuan**
   - Pilih Tanggal Pengiriman (wajib, default: hari ini)
   - Tambah Barang (klik tombol "+ Tambah Barang")
   - Untuk setiap barang:
     - Pilih Produk
     - Sistem otomatis menampilkan Stok Tersedia
     - Masukkan Jumlah Kirim (tidak boleh melebihi stok tersedia)
     - Masukkan Harga/Unit (opsional)
     - Sistem akan validasi: jumlah ≤ stok
   - Total Jumlah dihitung otomatis
   - Tambah Keterangan (opsional)
4. Sistem akan menampilkan warning: **"PERHATIAN! Stok produk akan dikurangi..."**
5. Klik tombol **"Simpan Pengiriman (Stok akan dikurangi)"**
6. Setelah simpan:
   - Sistem generate nomor pengiriman otomatis (PGR + YYYYMMDD + 4 digit)
   - ✅ **Stok produk akan langsung dikurangi**
   - Entry log pengurangan stok akan dibuat otomatis
   - Log aktivitas akan dicatat

### Melihat Daftar Pengiriman
1. Klik tab **"Daftar Pengiriman"**
2. Tabel menampilkan semua pengiriman dengan:
   - Nomor Pengiriman
   - Tanggal
   - Toko Asal
   - Toko Tujuan
   - Status (Draft, Dikirim, Diterima, Dibatalkan)
   - Total Barang
3. Untuk pengiriman dengan status Draft, bisa di-Edit atau Hapus
4. Untuk semua pengiriman, bisa di-View untuk melihat detail

### Catatan PENGIRIMAN ANTAR TOKO
- ⚠️ **Stok produk AKAN dikurangi** saat menyimpan pengiriman
- Validasi: Jumlah pengiriman tidak boleh melebihi stok tersedia
- Jika pengiriman dihapus (hanya saat status Draft), stok tidak akan dikembalikan
- Entry di tabel `log_pengurangan_stok` akan dibuat untuk tracking

---

## 📊 Laporan Pengiriman

### Akses Laporan
1. Menu **Pengiriman** → **Laporan Pengiriman**
2. Terdapat 3 tab laporan yang dapat disaring

### Filter Tersedia
- **Dari Tanggal** - Tanggal mulai laporan
- **Sampai Tanggal** - Tanggal akhir laporan
- **Tipe Laporan**:
  - Semua (menampilkan PO + Pengiriman)
  - PO BARANG saja
  - PENGIRIMAN ANTAR TOKO saja

### Konten Laporan

#### Tab PO BARANG
- Summary Statistics:
  - Total PO
  - Total Nominal PO
  - Breakdown status (Draft, Sent, Confirmed, Received, Cancelled)
- Tabel Detail:
  - No PO, Tanggal, Supplier, Jumlah Item, Total Nominal, Status

#### Tab PENGIRIMAN ANTAR TOKO
- Summary Statistics:
  - Total Pengiriman
  - Total Unit Dikirim
  - Breakdown status (Draft, Dikirim, Diterima, Dibatalkan)
- Tabel Detail:
  - No Pengiriman, Tanggal, Dari Toko, Ke Toko, Jumlah Item, Total Unit, Status

### Cetak Laporan
1. Filter laporan sesuai kebutuhan
2. Klik tombol **"Cetak"**
3. Browser akan membuka dialog cetak
4. Pilih printer atau "Save as PDF"

---

## 🔧 Technical Details

### Nomor Otomatis
- Format: [PREFIX] + YYYYMMDD + 4 digit counter
- PO: `PO202402030001`
- Pengiriman: `PGR202402030001`
- Counter direset setiap hari

### Validasi Data
**PO BARANG:**
- Supplier wajib diisi
- Minimal 1 produk dengan jumlah dan harga
- Tidak ada validasi stok

**PENGIRIMAN ANTAR TOKO:**
- Toko asal dan toko tujuan wajib dan berbeda
- Minimal 1 produk dengan jumlah
- Jumlah tidak boleh melebihi stok tersedia
- Warning konfirmasi sebelum menyimpan

### Pengurangan Stok
Hanya terjadi pada PENGIRIMAN ANTAR TOKO:
1. Setiap item pengiriman akan mengurangi stok produk
2. Entry log dibuat di tabel `log_pengurangan_stok`
3. Transaction digunakan untuk konsistensi data
4. Jika ada error, semua perubahan akan di-rollback

### API Endpoints
- **GET `/api/get_produk_list.php`**
  - Response: Array of products dengan id, nama, kode, stok, satuan

- **GET `/api/get_produk_detail.php?id=[ID]`**
  - Response: Object dengan id, nama, kode, satuan, stok, harga

---

## ⚙️ Konfigurasi

### Setting Daftar Toko
Edit di file `pengiriman_antar_toko.php` atau tambahkan di pengaturan:
```php
$toko_list = array_filter(preg_split('/\s*,\s*/', 
    get_app_setting('daftar_toko', 'Toko A,Toko B,Toko C')
));
```

Atau masukkan ke database (table `pengaturan_app`):
- key_setting: `daftar_toko`
- value: `Toko A,Toko B,Toko C`

---

## 🐛 Troubleshooting

### Tabel tidak terbuat
- Pastikan run file `migrate_pengiriman_tables.php` terlebih dahulu
- Check error message di halaman migration

### Produk tidak muncul di dropdown
- Pastikan produk status "aktif" (is_active = 1)
- Pastikan sudah ada data di tabel `produk`

### Stok tidak berkurang
- Pastikan hanya menggunakan PENGIRIMAN ANTAR TOKO (bukan PO BARANG)
- Check tabel `log_pengurangan_stok` untuk tracking

### Error saat submit form
- Check browser console (F12) untuk error JavaScript
- Check server logs untuk PHP errors
- Pastikan data JSON items valid

---

## 📝 Maintenance

### Backup Data
Pastikan backup secara berkala:
```sql
-- Backup tabel pengiriman
SELECT * FROM po_barang;
SELECT * FROM po_barang_detail;
SELECT * FROM pengiriman_antar_toko;
SELECT * FROM pengiriman_antar_toko_detail;
SELECT * FROM log_pengurangan_stok;
```

### Monitoring Stok
Gunakan Laporan Stok untuk monitoring:
- Menu Dashboard → Laporan → Laporan Stok
- Check tabel `log_pengurangan_stok` untuk history pengurangan

---

## 📞 Support

Untuk pertanyaan atau issues, silakan:
1. Check dokumentasi ini terlebih dahulu
2. Review database structure
3. Check log aktivitas untuk history
4. Review error messages di browser/server logs

