# ✅ TESTING CHECKLIST - Pengaturan Printer Otomatis

## 📋 Pre-Testing Setup

### 1. Cek Database
```sql
-- Pastikan kolom ukuran_kertas_struk ada
SHOW COLUMNS FROM pengaturan LIKE 'ukuran_kertas_struk';

-- Jika tidak ada, jalankan:
ALTER TABLE pengaturan 
ADD COLUMN ukuran_kertas_struk VARCHAR(5) DEFAULT '58';

-- Cek nilai saat ini:
SELECT id, nama_toko, ukuran_kertas_struk FROM pengaturan WHERE id = 1;
```

### 2. Clear Browser Cache
- Chrome: `Ctrl + Shift + Delete` → Clear cached images and files
- Edge: `Ctrl + Shift + Delete` → Clear cached data

### 3. Login
- URL: `http://localhost/pos%20beras/`
- Username: (admin account)
- Password: (admin password)

---

## 🧪 Test 1: Menu Pengaturan

### Test 1.1: Akses Menu
- [ ] Login sebagai Admin
- [ ] Klik menu "Pengaturan" / "Settings"
- [ ] Klik tab "Pengaturan Printer"
- [ ] Verifikasi dropdown "Ukuran Kertas Struk" ada
- [ ] Verifikasi opsi: 58mm, 65mm, 80mm

### Test 1.2: Update Setting ke 58mm
- [ ] Pilih "58 mm (Thermal Printer Standar)"
- [ ] Klik tombol "Simpan Pengaturan"
- [ ] Tunggu alert "Pengaturan berhasil disimpan"
- [ ] Refresh halaman
- [ ] Verifikasi dropdown masih menunjukkan 58mm (selected)

**Database Verification:**
```sql
SELECT ukuran_kertas_struk FROM pengaturan WHERE id = 1;
-- Expected: '58'
```

### Test 1.3: Update Setting ke 65mm
- [ ] Pilih "65 mm"
- [ ] Simpan
- [ ] Verifikasi database value = '65'

### Test 1.4: Update Setting ke 80mm
- [ ] Pilih "80 mm (Kertas A6)"
- [ ] Simpan
- [ ] Verifikasi database value = '80'

---

## 🧪 Test 2: Cetak Pembelian (Print Purchase)

### Setup:
- [ ] Set ukuran kertas ke **58mm** di pengaturan
- [ ] Buka menu "Pembelian" / "Purchases"

### Test 2.1: Cetak Pembelian Baru
- [ ] Klik "Tambah Pembelian"
- [ ] Pilih pemasok: (any supplier)
- [ ] Tambah produk ke cart
- [ ] Klik "Simpan Pembelian"
- [ ] Modal success muncul dengan No SJ
- [ ] **Verifikasi: Hanya ada 1 tombol "Cetak Sekarang (Auto Format)"**
- [ ] Klik tombol cetak
- [ ] Tab baru terbuka dengan halaman print

**Print Preview Verification:**
- [ ] Klik `Ctrl + P` untuk print preview
- [ ] **Verifikasi ukuran kertas di preview: 58mm**
- [ ] Verifikasi font size kecil (~11px)
- [ ] Verifikasi layout thermal printer (narrow)

### Test 2.2: Cetak Pembelian Existing
- [ ] Kembali ke list pembelian
- [ ] Cari pembelian yang sudah ada
- [ ] **Verifikasi: Hanya ada 2 button: [Detail] [Cetak]**
- [ ] Klik button "Cetak" (hijau dengan icon printer)
- [ ] Halaman print terbuka
- [ ] Verifikasi ukuran 58mm di print preview

### Test 2.3: Test dengan 65mm
- [ ] Ubah setting printer ke **65mm**
- [ ] Refresh halaman purchases
- [ ] Cetak pembelian yang sama
- [ ] **Verifikasi: Width = 65mm, font size = 12px**

### Test 2.4: Test dengan 80mm
- [ ] Ubah setting printer ke **80mm**
- [ ] Cetak pembelian
- [ ] **Verifikasi: Width = 80mm, font size = 13px**

### Test 2.5: Manual Override (Advanced)
- [ ] Copy URL dari print page: `print_purchase.php?no_sj=XXX`
- [ ] Edit URL jadi: `print_purchase.php?no_sj=XXX&format=a4`
- [ ] **Verifikasi: Format A4 diterapkan (override setting)**
- [ ] Edit URL jadi: `print_purchase.php?no_sj=XXX&format=65mm`
- [ ] **Verifikasi: Format 65mm diterapkan**

---

## 🧪 Test 3: Cetak Transaksi Penjualan (Print Transaction)

### Setup:
- [ ] Set ukuran kertas ke **58mm**
- [ ] Buka menu "Transaksi" / "Sales"

### Test 3.1: Buat Transaksi Baru
- [ ] Tambah produk ke cart
- [ ] Input customer name (optional)
- [ ] Klik "Simpan"
- [ ] Modal struk muncul
- [ ] Klik tombol "Cetak"

**Print Verification:**
- [ ] Struk ter-format untuk 58mm
- [ ] Font Courier New
- [ ] Layout compact (thermal style)

### Test 3.2: Cetak Transaksi dari List
- [ ] Buka `modules/sales/print_transaction.php`
- [ ] Pilih tanggal range
- [ ] Klik "Cari"
- [ ] List transaksi muncul
- [ ] Checklist 1 atau lebih transaksi
- [ ] Klik "Cetak Terpilih"
- [ ] Modal preview struk muncul
- [ ] Klik "Cetak" di modal
- [ ] **Verifikasi print preview: 58mm width**

### Test 3.3: Test dengan 65mm
- [ ] Ubah setting ke 65mm
- [ ] Refresh halaman print_transaction
- [ ] Cetak ulang transaksi
- [ ] **Verifikasi: Receipt width = 65mm, font = 12px**

### Test 3.4: Test dengan 80mm
- [ ] Ubah setting ke 80mm
- [ ] Cetak transaksi
- [ ] **Verifikasi: Receipt width = 80mm, font = 13px**

---

## 🧪 Test 4: Laporan Penjualan (Sales Report)

### Setup:
- [ ] Set ukuran kertas ke **58mm**
- [ ] Buka menu "Laporan" → "Laporan Penjualan"

### Test 4.1: Generate Report
- [ ] Pilih range tanggal (misal: bulan ini)
- [ ] Klik "Filter"
- [ ] Tabel laporan muncul
- [ ] Klik tombol "Cetak Laporan"

**Print Verification:**
- [ ] Print preview terbuka
- [ ] **Verifikasi: @page size = 58mm**
- [ ] Verifikasi: Font size kecil (~10px)
- [ ] Verifikasi: Tabel fit di 58mm width

### Test 4.2: Test dengan 65mm
- [ ] Ubah setting ke 65mm
- [ ] Refresh report page
- [ ] Cetak laporan
- [ ] **Verifikasi: Page width = 65mm, font = 11px**

### Test 4.3: Test dengan 80mm
- [ ] Ubah setting ke 80mm
- [ ] Cetak laporan
- [ ] **Verifikasi: Page width = 80mm, font = 12px**

---

## 🧪 Test 5: Laporan Pembelian (Purchases Report)

### Test 5.1: Test dengan 58mm
- [ ] Set printer ke 58mm
- [ ] Buka "Laporan" → "Laporan Pembelian"
- [ ] Generate report untuk range tanggal tertentu
- [ ] Klik "Cetak Laporan"
- [ ] **Verifikasi: Print width = 58mm**

### Test 5.2: Test dengan 80mm
- [ ] Ubah ke 80mm
- [ ] Cetak ulang
- [ ] **Verifikasi: Print width = 80mm**

---

## 🧪 Test 6: Laporan Keuntungan (Profit Report)

### Test 6.1: Test dengan 58mm
- [ ] Set printer ke 58mm
- [ ] Buka "Laporan" → "Laporan Keuntungan"
- [ ] Generate report
- [ ] Cetak
- [ ] **Verifikasi: Print width = 58mm**

### Test 6.2: Test dengan 65mm
- [ ] Ubah ke 65mm
- [ ] Cetak
- [ ] **Verifikasi: Print width = 65mm**

---

## 🧪 Test 7: Laporan Stok (Stock Report)

### Test 7.1: Test dengan 58mm
- [ ] Set printer ke 58mm
- [ ] Buka "Laporan" → "Laporan Stok"
- [ ] Cetak laporan
- [ ] **Verifikasi: Print width = 58mm**

### Test 7.2: Test dengan 80mm
- [ ] Ubah ke 80mm
- [ ] Cetak
- [ ] **Verifikasi: Print width = 80mm**

---

## 🧪 Test 8: Konsistensi Antar Browser

### Test 8.1: Chrome
- [ ] Buka di Chrome
- [ ] Test cetak purchase (58mm)
- [ ] Verifikasi print preview correct

### Test 8.2: Edge
- [ ] Buka di Microsoft Edge
- [ ] Test cetak sales (65mm)
- [ ] Verifikasi print preview correct

### Test 8.3: Firefox (Optional)
- [ ] Buka di Firefox
- [ ] Test cetak report (80mm)
- [ ] Note: Firefox mungkin tidak support @page size dengan baik

---

## 🧪 Test 9: Regression Testing

### Test 9.1: Verifikasi Tidak Ada Breaking Changes
- [ ] Menu Produk: Buka dan cek tidak ada error
- [ ] Menu Penjualan: Buat transaksi baru → success
- [ ] Menu Pembelian: Buat pembelian baru → success
- [ ] Menu Piutang: Buka dan cek tidak ada error
- [ ] Menu Pemasok: Buka dan cek tidak ada error
- [ ] Menu Users: Buka dan cek tidak ada error
- [ ] Dashboard: Charts dan stats tampil

### Test 9.2: Verifikasi JavaScript Console
- [ ] Buka DevTools (`F12`)
- [ ] Tab Console
- [ ] Navigasi ke semua menu
- [ ] **Verifikasi: Tidak ada error JavaScript**

---

## 🧪 Test 10: Edge Cases

### Test 10.1: Database Null Value
```sql
-- Test jika ukuran_kertas_struk = NULL
UPDATE pengaturan SET ukuran_kertas_struk = NULL WHERE id = 1;
```
- [ ] Refresh print page
- [ ] **Expected: Fallback ke 58mm default**

### Test 10.2: Invalid Value
```sql
-- Test jika value invalid
UPDATE pengaturan SET ukuran_kertas_struk = '999' WHERE id = 1;
```
- [ ] Refresh print page
- [ ] **Expected: Fallback ke 58mm default**

### Test 10.3: Empty String
```sql
UPDATE pengaturan SET ukuran_kertas_struk = '' WHERE id = 1;
```
- [ ] Refresh print page
- [ ] **Expected: Fallback ke 58mm default**

**Reset ke normal:**
```sql
UPDATE pengaturan SET ukuran_kertas_struk = '58' WHERE id = 1;
```

---

## 📊 Test Results Summary

### Test Summary Table:
| Test Category | Total Tests | Passed | Failed | Notes |
|--------------|------------|--------|--------|-------|
| Menu Pengaturan | 4 | [ ] | [ ] | |
| Print Purchase | 5 | [ ] | [ ] | |
| Print Transaction | 4 | [ ] | [ ] | |
| Sales Report | 3 | [ ] | [ ] | |
| Purchases Report | 2 | [ ] | [ ] | |
| Profit Report | 2 | [ ] | [ ] | |
| Stock Report | 2 | [ ] | [ ] | |
| Browser Compatibility | 3 | [ ] | [ ] | |
| Regression | 2 | [ ] | [ ] | |
| Edge Cases | 3 | [ ] | [ ] | |
| **TOTAL** | **30** | **0** | **0** | |

---

## 🐛 Bug Report Template

Jika menemukan bug, catat di sini:

### Bug #1
- **Test:** (nama test)
- **Expected:** (hasil yang diharapkan)
- **Actual:** (hasil yang terjadi)
- **Screenshot:** (optional)
- **Browser:** (Chrome/Edge/Firefox)
- **Steps to Reproduce:**
  1. 
  2. 
  3. 

---

## ✅ Sign Off

**Tester Name:** _______________  
**Date:** _______________  
**Overall Result:** [ ] PASS / [ ] FAIL  
**Ready for Production:** [ ] YES / [ ] NO  

**Notes:**
_____________________________________
_____________________________________
_____________________________________

---

**END OF CHECKLIST**

Jika semua test PASS, sistem siap untuk production! 🚀
