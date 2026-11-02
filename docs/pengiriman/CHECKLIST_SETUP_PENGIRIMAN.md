# ✅ CHECKLIST SETUP FITUR PENGIRIMAN

## 📋 Pre-Setup
- [ ] Backup database (optional tapi recommended)
- [ ] Ensure MySQL running
- [ ] Ensure PHP environment working

## 🚀 Setup Steps

### Step 1: Create Database Tables
- [ ] Buka browser: `http://localhost/pos%20beras/migrate_pengiriman_tables.php`
- [ ] Tunggu sampai selesai
- [ ] Verify semua tabel berhasil dibuat:
  - [ ] ✓ Tabel po_barang berhasil dibuat
  - [ ] ✓ Tabel po_barang_detail berhasil dibuat
  - [ ] ✓ Tabel pengiriman_antar_toko berhasil dibuat
  - [ ] ✓ Tabel pengiriman_antar_toko_detail berhasil dibuat
  - [ ] ✓ Tabel log_pengurangan_stok berhasil dibuat

### Step 2: Verify Menu di Sidebar
- [ ] Login sebagai Admin
- [ ] Lihat sidebar sebelah kiri
- [ ] Verify ada menu **"Pengiriman"** dengan dropdown icon
- [ ] Klik menu "Pengiriman" untuk expand
- [ ] Verify ada 3 submenu:
  - [ ] 📄 PO BARANG
  - [ ] 🚚 Pengiriman Antar Toko
  - [ ] 📊 Laporan Pengiriman

## 🧪 Testing: PO BARANG

### Create PO
- [ ] Klik menu: Pengiriman → PO BARANG
- [ ] Klik tab: "Buat PO Baru"
- [ ] Isi form:
  - [ ] Pilih Supplier (wajib)
  - [ ] Pilih Tanggal PO (default: hari ini)
- [ ] Tambah item produk:
  - [ ] Klik "Tambah Barang"
  - [ ] Pilih Produk dari dropdown
  - [ ] Isi Jumlah (contoh: 10)
  - [ ] Isi Harga Satuan (contoh: 50000)
  - [ ] Verify Subtotal otomatis hitung
- [ ] Verify Total Harga otomatis hitung
- [ ] Klik "Simpan PO"
- [ ] Verify success message: "PO berhasil dibuat dengan nomor: PO[YYYYMMDD][XXXX]"

### View & Verify PO
- [ ] Klik tab: "Daftar PO"
- [ ] Verify PO yang baru dibuat tampil di list
- [ ] Verify kolom: No PO, Tanggal, Supplier, Status, Total Harga
- [ ] Verify status awal: "Draft"
- [ ] **VERIFY STOK TIDAK BERKURANG** di menu Produk

### Edit/Delete PO
- [ ] Klik icon mata (view) → lihat detail
- [ ] Klik icon pensil (edit) → edit form
- [ ] Klik icon trash (delete) → hapus dengan confirm

## 🧪 Testing: PENGIRIMAN ANTAR TOKO

### Create Pengiriman
- [ ] Klik menu: Pengiriman → Pengiriman Antar Toko
- [ ] Klik tab: "Buat Pengiriman Baru"
- [ ] Isi form:
  - [ ] Pilih Toko Asal (contoh: Toko Pusat)
  - [ ] Pilih Toko Tujuan (contoh: Toko Cabang 1)
  - [ ] Verify: Sistem validasi jika toko sama → error alert
  - [ ] Pilih Tanggal Pengiriman (default: hari ini)
- [ ] Tambah item produk:
  - [ ] Klik "Tambah Barang"
  - [ ] Pilih Produk dari dropdown
  - [ ] Verify: "Stok Tersedia" otomatis tampil
  - [ ] Isi Jumlah Kirim (harus ≤ stok tersedia)
  - [ ] Jika jumlah > stok → alert: "Jumlah tidak boleh melebihi stok"
  - [ ] Isi Harga/Unit (opsional)
- [ ] Verify Total Jumlah otomatis hitung
- [ ] Klik "Simpan Pengiriman"
- [ ] Verify warning: "PERHATIAN! Stok produk akan dikurangi..."
- [ ] Klik OK di warning
- [ ] Verify success message: "Pengiriman berhasil dibuat dengan nomor: PGR[YYYYMMDD][XXXX] dan stok telah dikurangi"

### Verify Stok Berkurang
- [ ] Buka menu: Produk
- [ ] Cari produk yang baru dikirim
- [ ] Verify kolom "Stok" berkurang sesuai jumlah yang dikirim
- [ ] ✅ STOK BERKURANG TERBUKTI

### View & Edit Pengiriman
- [ ] Klik tab: "Daftar Pengiriman"
- [ ] Verify pengiriman yang baru dibuat tampil di list
- [ ] Verify status: "Dikirim"
- [ ] Verify kolom: No Pengiriman, Tanggal, Dari Toko, Ke Toko, Status, Total Barang

## 🧪 Testing: LAPORAN PENGIRIMAN

### View Laporan
- [ ] Klik menu: Pengiriman → Laporan Pengiriman
- [ ] Verify ada dua tab: PO BARANG, PENGIRIMAN ANTAR TOKO
- [ ] Verify ada filter:
  - [ ] Dari Tanggal
  - [ ] Sampai Tanggal
  - [ ] Tipe Laporan (Semua/PO/Pengiriman)
- [ ] Verify ada tombol: Tampilkan, Cetak

### Test Filter
- [ ] Set Dari Tanggal: hari ini
- [ ] Set Sampai Tanggal: hari ini
- [ ] Set Tipe Laporan: "Semua"
- [ ] Klik "Tampilkan"
- [ ] Verify summary statistics:
  - [ ] Total PO
  - [ ] Total Nominal PO
  - [ ] Status Breakdown
  - [ ] Total Pengiriman
  - [ ] Total Unit Dikirim
  - [ ] Status Breakdown
- [ ] Verify tabel menampilkan data PO & Pengiriman

### Test Print
- [ ] Klik tombol "Cetak"
- [ ] Browser buka dialog print
- [ ] Preview: "Print to PDF"
- [ ] Verify layout OK & readable
- [ ] Cancel (atau save PDF jika testing)

## 📊 Database Verification

### Check Tables
- [ ] Buka MySQL/PHPMyAdmin
- [ ] Check database: `pos_beras`
- [ ] Verify tabel ada:
  - [ ] po_barang
  - [ ] po_barang_detail
  - [ ] pengiriman_antar_toko
  - [ ] pengiriman_antar_toko_detail
  - [ ] log_pengurangan_stok

### Check Data
- [ ] Query table po_barang:
  ```sql
  SELECT * FROM po_barang ORDER BY id DESC LIMIT 5;
  ```
  - [ ] Verify nomor_po format: PO[YYYYMMDD][XXXX]
  - [ ] Verify status values

- [ ] Query table pengiriman_antar_toko:
  ```sql
  SELECT * FROM pengiriman_antar_toko ORDER BY id DESC LIMIT 5;
  ```
  - [ ] Verify nomor_pengiriman format: PGR[YYYYMMDD][XXXX]
  - [ ] Verify toko_asal ≠ toko_tujuan

- [ ] Query table log_pengurangan_stok:
  ```sql
  SELECT * FROM log_pengurangan_stok ORDER BY id DESC LIMIT 5;
  ```
  - [ ] Verify ada entries untuk pengiriman yang dibuat
  - [ ] Verify alasan: "Pengiriman_Antar_Toko"

- [ ] Query table log_aktivitas:
  ```sql
  SELECT * FROM log_aktivitas WHERE tabel IN ('po_barang', 'pengiriman_antar_toko') 
  ORDER BY id DESC LIMIT 5;
  ```
  - [ ] Verify activity logged

## 🔐 Security Verification

- [ ] Test akses sebagai User (non-Admin):
  - [ ] Klik menu → tidak ada menu Pengiriman (jika setting benar)
  - [ ] Try manual URL: `/po_barang.php` → redirect atau access denied
  
- [ ] Test input validation:
  - [ ] PO: try submit tanpa supplier → error
  - [ ] Pengiriman: try toko asal = toko tujuan → error
  - [ ] Pengiriman: try jumlah > stok → error

## ✅ Final Checklist

- [ ] Migration script ran successfully
- [ ] All 5 tables created in database
- [ ] Menu "Pengiriman" visible in sidebar
- [ ] PO BARANG create/read working
- [ ] PO BARANG tidak mengurangi stok ✅
- [ ] Pengiriman Antar Toko create/read working
- [ ] Pengiriman Antar Toko mengurangi stok ✅
- [ ] Stok berkurang verified di Produk menu
- [ ] Laporan filter & display working
- [ ] Laporan print working
- [ ] Database tables verified
- [ ] Data entries verified
- [ ] Log aktivitas recorded
- [ ] Log pengurangan stok recorded
- [ ] Security role check working

## 🎉 SETUP COMPLETE!

Jika semua checklist ✅, maka fitur Pengiriman sudah siap digunakan!

---

## 📚 Quick Reference

**File Files:**
- Migration: `migrate_pengiriman_tables.php`
- PO Page: `po_barang.php`
- Pengiriman Page: `pengiriman_antar_toko.php`
- Laporan: `laporan_pengiriman.php`

**Documentation:**
- Setup Guide: `SETUP_PENGIRIMAN.md`
- Full Docs: `DOKUMENTASI_PENGIRIMAN.md`
- Summary: `IMPLEMENTATION_SUMMARY_PENGIRIMAN.md`

**Key Difference:**
- **PO BARANG** = Request to supplier, stok TIDAK berkurang
- **PENGIRIMAN ANTAR TOKO** = Transfer to branch, stok BERKURANG

---

## 🆘 If Something Goes Wrong

1. **Tabel tidak terbuat?**
   - Check error message di halaman migration
   - Verify database connection
   - Run migration ulang

2. **Menu tidak muncul?**
   - Clear browser cache (Ctrl+Shift+Del)
   - Login ulang
   - Check $_SESSION['role'] === 'Admin'

3. **Stok tidak berkurang?**
   - Verify menggunakan PENGIRIMAN ANTAR TOKO (bukan PO)
   - Check tabel log_pengurangan_stok
   - Check browser console untuk JS errors

4. **Data tidak tampil?**
   - Check network tab di browser F12
   - Check PHP errors di server logs
   - Verify API endpoints working

---

**Happy Shipping! 🚚📦**

