# ✅ OFFLINE MODE TESTING CHECKLIST
**Tanggal**: 16 Maret 2026
**Status**: Ready for Testing

---

## 🔍 PRE-TESTING SETUP

### Database Setup
- [ ] MySQL running (XAMPP Control Panel)
- [ ] Database `pos_beras` sudah exist
- [ ] Table migrasi sudah complete
- [ ] Sample data sudah loaded

### Network Setup
- [ ] Disconnect internet connection
- [ ] Verify localhost:3306 MASIH akses (MySQL local)
- [ ] Browser localhost/pos%20beras accessible

### Browser Setup
- [ ] Chrome/Firefox/Edge ready
- [ ] Open DevTools (F12)
- [ ] Console tab clean (no initial errors)
- [ ] Network tab ready to monitor

---

## 📋 MAIN MENU TESTING

### 1. Authentication ✅
- [ ] Login page loads correctly
- [ ] No CDN errors (check console)
- [ ] Login dengan credentials yang valid
- [ ] Session start successfully
- [ ] Redirect ke dashboard

### 2. Dashboard 📊
```
URL: http://localhost/pos%20beras/
```
- [ ] Dashboard loads tanpa internet
- [ ] **Chart.js** menampilkan grafik (tidak blank)
- [ ] Stats cards show data
- [ ] No 404 errors di console
- [ ] No network requests to cdn/external URLs

**Pertanyaan**: Apakah Chart.js menampilkan grafik penjualan?
Expected: ✅ YES (Chart.js lokal)

### 3. Penjualan (Sales) 🛒
```
URL: http://localhost/pos%20beras/modules/sales/
```
- [ ] Page loads dengan CSS styling utuh
- [ ] Product autocomplete **berfungsi** (AJAX to local file)
- [ ] Shopping cart menampilkan items
- [ ] Total calculation correct
- [ ] Print receipt button present
- [ ] No CDN Bootstrap errors
- [ ] No CDN Font Awesome errors

**Pertanyaan**: Apakah autocomplete produk bekerja?
Expected: ✅ YES (get_products.php lokal)

### 4. Produk (Products) 📦
```
URL: http://localhost/pos%20beras/modules/products/
```
- [ ] Product table loads
- [ ] Add product form appears
- [ ] Edit/delete buttons functional
- [ ] Bootstrap modal working
- [ ] Font Awesome icons visible
- [ ] No external CSS requests

### 5. Pembelian (Purchases) 📥
```
URL: http://localhost/pos%20beras/modules/purchases/
```
- [ ] Purchase table displays
- [ ] Add purchase form works
- [ ] Multi-unit (multisatuan) dropdown functional
- [ ] jQuery UI autocomplete working
- [ ] Bootstrap styling applied

### 6. Pengguna (Users) 👥
```
URL: http://localhost/pos%20beras/modules/users/
```
- [ ] User list displays
- [ ] Add user modal appears
- [ ] Password validation works
- [ ] Edit/delete functional

### 7. Pengaturan (Settings) ⚙️
```
URL: http://localhost/pos%20beras/modules/settings/
```
- [ ] Settings form loads
- [ ] Printer settings accessible
- [ ] Store info editable
- [ ] Changes saved to DB

### 8. Supplier (Supplier) 🏢
```
URL: http://localhost/pos%20beras/suppliers.php
```
- [ ] Supplier list displays
- [ ] Add/edit/delete functional
- [ ] Form validation working

### 9. Kategori (Category) 🏷️
```
URL: http://localhost/pos%20beras/kategori.php
```
- [ ] Category list displays
- [ ] Add category form works
- [ ] Edit/delete functional

### 10. Multi Satuan (Multiple Units) ⚖️
```
URL: http://localhost/pos%20beras/multisatuan.php
```
- [ ] Unit list displays
- [ ] Conversion ratios functional
- [ ] Used in product management

---

## 📊 REPORTS TESTING

### 1. Laporan Penjualan 📈
```
URL: http://localhost/pos%20beras/modules/reports/sales_report.php
```
- [ ] Report page loads
- [ ] Date filter working
- [ ] Table displays data
- [ ] Print button functional
- [ ] Bootstrap styling intact
- [ ] No CDN requests

### 2. Laporan Pembelian 📉
```
URL: http://localhost/pos%20beras/modules/reports/purchases_report.php
```
- [ ] Records display
- [ ] Filter dates working
- [ ] Sticky header scrolling
- [ ] Print preview working

### 3. Laporan Stok 📍
```
URL: http://localhost/pos%20beras/modules/reports/stock_report.php
```
- [ ] Stock data displays
- [ ] Product codes visible (BRxxx format)
- [ ] Quantities accurate
- [ ] Price calculations correct

### 4. Laporan Keuntungan 💰
```
URL: http://localhost/pos%20beras/modules/reports/profit_report.php
```
- [ ] Profit data displays
- [ ] Date range filter working
- [ ] Calculations accurate
- [ ] Export functional

### 5. Laporan Piutang 💳
```
URL: http://localhost/pos%20beras/modules/reports/receivables_report.php
```
- [ ] Receivables list displays
- [ ] Customer info shown
- [ ] Amounts accurate

### 6. Slip Keuangan 📃
```
URL: http://localhost/pos%20beras/modules/reports/slip_keuangan.php
```
- [ ] Financial slip displays
- [ ] Formatting correct
- [ ] Print working

### 7. Riwayat Transaksi 🕐
```
URL: http://localhost/pos%20beras/modules/reports/transaction_detail_report.php
```
- [ ] Transaction list displays
- [ ] Date range working
- [ ] Details accessible
- [ ] Sorting functional

---

## 🔄 MODUL TAMBAHAN

### 1. Retur Penjualan ↩️
```
URL: http://localhost/pos%20beras/modules/retur/retur_penjualan.php
```
- [ ] Form loads dengan styling sempurna
- [ ] Bootstrap 5.3.0 styling applied ✅ LOKALS
- [ ] Font Awesome icons visible ✅ LOKAL
- [ ] Database interaction working
- [ ] Status updates functional
- [ ] No CDN requests

### 2. Retur Pembelian ↙️
```
URL: http://localhost/pos%20beras/modules/retur/retur_pembelian.php
```
- [ ] Form displays correctly
- [ ] All fields functional
- [ ] Calculations accurate
- [ ] Print working

### 3. Pengeluaran (Expenses) 💸
```
URL: http://localhost/pos%20beras/modules/expenses/
```
- [ ] Expense list displays
- [ ] Add expense modal works
- [ ] Filtering functional
- [ ] Delete/edit working

### 4. Kelola Pelanggan 👤
```
URL: http://localhost/pos%20beras/modules/receivables/pelanggan.php
```
- [ ] Customer list displays
- [ ] Add customer modal works
- [ ] Edit/delete functional
- [ ] Search working

### 5. Penyesuaian Stok 🔄
```
URL: http://localhost/pos%20beras/modules/penyesuaian_stok/
```
- [ ] Stock adjustment form appears
- [ ] Date picker working
- [ ] Product selection working
- [ ] Quantity adjustment functional

### 6. Log Aktivitas 📝
```
URL: http://localhost/pos%20beras/modules/log_aktivitas/
```
- [ ] Activity log displays
- [ ] Filtering by user/date working
- [ ] Timestamps accurate
- [ ] Pagination functional

### 7. PO Barang 📋
```
URL: http://localhost/pos%20beras/po_barang.php
```
- [ ] PO list displays
- [ ] Create PO form works
- [ ] Status tracking functional
- [ ] PDF export working

### 8. Pengiriman Antar Toko 🚚
```
URL: http://localhost/pos%20beras/pengiriman_antar_toko.php
```
- [ ] Delivery list displays
- [ ] Create delivery form works
- [ ] Store selection working
- [ ] Status updates functional

### 9. Laporan Pengiriman 📦
```
URL: http://localhost/pos%20beras/laporan_pengiriman.php
```
- [ ] Report displays
- [ ] Filtering working
- [ ] Data accurate

### 10. Backup Database 💾
```
URL: http://localhost/pos%20beras/backup.php
```
- [ ] Backup page loads
- [ ] Create backup button works
- [ ] File downloaded successfully
- [ ] Restore functionality working

---

## 🖨️ PRINTING TESTS

### Thermal Printer (58mm)
- [ ] QZ Tray installed & running
- [ ] Printer detected in settings
- [ ] Sales receipt prints correctly
- [ ] Report pages print formatted
- [ ] Font sizes appropriate for 58mm width

### Browser Print
- [ ] Print preview shows correctly
- [ ] Page breaks appropriate
- [ ] Headers/footers included
- [ ] No CDN resources missing

---

## 🔌 NETWORK VERIFICATION

### During Testing (Offline):

```
F12 → Network Tab
```

Check each request:
- ✅ All requests to `localhost`
- ✅ No requests to `cdn.jsdelivr.net`
- ✅ No requests to `cdnjs.cloudflare.com`
- ✅ No requests to `googleapis.com`
- ✅ No requests to `unpkg.com`
- ✅ No requests to `code.jquery.com`

**Expected**: 0 external CDN requests

### Console Verification:

```
F12 → Console Tab
```

Should see:
- ✅ No 404 errors
- ✅ No "Failed to load" messages
- ✅ No CORS errors
- ✅ No "net::" errors

---

## 💾 DATABASE VERIFICATION

### MySQL Connectivity
```bash
# Test dari terminal
mysql -u root -h localhost pos_beras

# Atau check di:
# http://localhost/phpmyadmin
```

- [ ] Can connect to MySQL
- [ ] Database `pos_beras` accessible
- [ ] All tables present
- [ ] Data integrity intact

### Core Tables
- [ ] `users` - user accounts
- [ ] `produk` - products
- [ ] `pembelian` - purchases
- [ ] `penjualan` - sales
- [ ] `retur_penjualan` - sales returns
- [ ] `retur_pembelian` - purchase returns
- [ ] `pengeluaran` - expenses
- [ ] `pengaturan` - settings
- [ ] `supplier` - suppliers
- [ ] `kategori` - categories
- [ ] `transaksi_detail` - transaction details

---

## 📱 RESPONSIVE DESIGN

### Desktop (1920x1080)
- [ ] Layout optimal
- [ ] Sidebar visible
- [ ] Tables readable
- [ ] Modals centered

### Tablet (768x1024)
- [ ] Responsive breakpoints work
- [ ] Touch interactions responsive
- [ ] Forms accessible

### Phone (375x667)
- [ ] Menu collapses properly
- [ ] Sidebar toggleable
- [ ] Tables scrollable
- [ ] Buttons clickable

---

## 🚀 PERFORMANCE CHECKS

### Load Times (Offline)
- [ ] Dashboard: < 1 second
- [ ] Menu navigation: < 500ms
- [ ] Form submission: < 2 seconds
- [ ] Report generation: < 5 seconds

### Cache Status
```
F12 → Network → Size column
```
- [ ] Should show "(from disk cache)" for assets
- [ ] Indicates proper cache headers

---

## 🎯 FINAL VERIFICATION

When all tests pass, sign off below:

```
✅ All menus accessible offline
✅ All features functional offline
✅ No CDN/external requests
✅ Database working
✅ Printing operational
✅ Performance acceptable
✅ No browser errors/warnings
✅ Data integrity maintained
✅ Application 100% OFFLINE READY
```

---

## 📝 TEST RESULTS LOG

**Date**: _______________
**Tester**: _______________
**Browser**: _______________
**Internet**: ✅ DISCONNECTED

### Overall Status:
✅ **PASSED** / ❌ **FAILED**

### Issues Found:
(List any problems encountered)

1. ________________
2. ________________
3. ________________

### Notes:
_________________________________________________________________

### Sign Off:
**Name**: _________________
**Date**: _________________
**Time**: _________________

---

**Aplikasi POS Toko Beras siap untuk offline operation! 🎉**
