# ✅ QZ TRAY DIRECT PRINT - IMPLEMENTASI LENGKAP

## Status: SEMUA MENU CETAK MENGGUNAKAN QZ TRAY ✓

Semua fitur cetak di aplikasi POS Beras sudah menggunakan **QZ Tray** untuk direct print ke printer thermal **tanpa dialog browser**.

---

## 🎯 Menu yang Sudah Diupdate

### 1. **Penjualan (Sales)** ✓
- **File:** `modules/sales/sales.php`
- **Fungsi:** `printReceiptFromModal()`, `printSalesFallback()`
- **Trigger:** Setelah simpan transaksi → Auto print struk
- **Mode:**
  - ✅ **QZ Tray ON:** Direct print ke thermal printer
  - ✅ **QZ Tray OFF:** Confirm dialog → Browser print

### 2. **Pembelian (Purchases)** ✓
- **File:** `modules/purchases/purchases.php`, `assets/js/modules/purchases/purchases.js`
- **Fungsi:** `printPurchaseReceipt()`, `printExisting()`, `printWithBrowser()`
- **Trigger:** 
  - Setelah simpan pembelian → Print preview modal
  - Klik tombol print di list pembelian
- **Mode:**
  - ✅ **QZ Tray ON:** Direct print
  - ✅ **QZ Tray OFF:** Fallback browser print

### 3. **Laporan Penjualan (Sales Report)** ✓
- **File:** `modules/reports/sales_report.php`
- **Fungsi:** `printReport()`
- **Trigger:** Klik "Cetak Laporan"
- **Mode:** QZ Tray → Fallback

### 4. **Laporan Keuntungan (Profit Report)** ✓
- **File:** `modules/reports/profit_report.php`
- **Fungsi:** `printPage({title: 'Laporan Keuntungan'})`
- **Trigger:** Klik "Cetak Laporan"
- **Mode:** QZ Tray → Fallback

### 5. **Laporan Pembelian (Purchases Report)** ✓
- **File:** `modules/reports/purchases_report.php`
- **Fungsi:** `printPage({title: 'Laporan Pembelian'})`
- **Trigger:** Klik "Cetak Laporan"
- **Mode:** QZ Tray → Fallback

### 6. **Detail Transaksi (Transaction Detail)** ✓
- **File:** `modules/reports/transaction_detail_report.php`
- **Fungsi:** `printPage({title: 'Detail Transaksi'})`
- **Trigger:** Klik "Cetak"
- **Mode:** QZ Tray → Fallback

### 7. **Laporan Stok (Stock Report)** ✓
- **File:** `modules/reports/stock_report.php`
- **Fungsi:** `printPage({title: 'Laporan Stok'})`
- **Trigger:** Klik "Cetak"
- **Mode:** QZ Tray → Fallback

### 8. **Slip Keuangan (Financial Slip)** ✓
- **File:** `modules/reports/slip_keuangan.php`
- **Fungsi:** `printPage({title: 'Slip Keuangan'})`
- **Trigger:** Klik "Cetak Slip"
- **Mode:** QZ Tray → Fallback

### 9. **Laporan Piutang (Receivables Report)** ✓
- **File:** `modules/reports/receivables_report.php`
- **Fungsi:** `printPage({title: 'Laporan Piutang'})`
- **Trigger:** Klik "Cetak Laporan"
- **Mode:** QZ Tray → Fallback

---

## 🛠️ Universal Helper Function

### File: `assets/js/qz-print-helper.js`

Fungsi helper universal yang dipakai semua menu:

#### **1. `qzPrint(htmlContent, options)`**
Print HTML content via QZ Tray dengan automatic fallback.

**Parameters:**
```javascript
qzPrint(htmlContent, {
    title: 'Document Title',        // Optional, default 'Print Document'
    printerName: 'Printer Name',    // Optional, uses default if not set
    onSuccess: function() {},       // Optional callback
    onError: function(err) {},      // Optional callback
    silent: false                   // Optional, true = no confirm dialogs
});
```

**Workflow:**
1. Coba connect ke QZ Tray
2. Jika berhasil → print langsung ke printer
3. Jika gagal → tampilkan confirm dialog
4. User pilih Ya → fallback ke browser print
5. User pilih Tidak → cancel print

#### **2. `printPage(options)`**
Print current page content (untuk laporan).

**Usage:**
```javascript
printPage({title: 'Laporan Penjualan'});
```

**Features:**
- Auto-detect `.print-container` element
- Include print-optimized styles
- QZ Tray dengan fallback otomatis

#### **3. `printReceipt(htmlContent, options)`**
Print receipt (optimized untuk thermal printer).

**Usage:**
```javascript
printReceipt(receiptHtml, {
    title: 'Struk Penjualan',
    silent: true  // No confirm dialogs
});
```

**Features:**
- Monospace font untuk thermal printer
- Compact layout
- Auto-sizing untuk 58mm/80mm paper

#### **4. `browserPrint(htmlContent, title)`**
Fallback browser print function.

**Usage:**
```javascript
browserPrint(htmlContent, 'Receipt');
```

---

## 📦 Dependencies yang Dimuat

Setiap halaman yang punya fitur print sekarang memuat:

```html
<!-- QZ Tray Dependencies -->
<script src="../../assets/vendor/qz-tray/rsvp.min.js"></script>
<script src="../../assets/vendor/qz-tray/sha256.min.js"></script>
<script src="../../assets/vendor/qz-tray/qz-tray.js"></script>

<!-- Helper Function -->
<script src="../../assets/js/qz-print-helper.js"></script>

<!-- Printer Config -->
<script>
    window.PRINTER_CONFIG = {
        printerName: 'Nama Printer dari DB'
    };
</script>
```

---

## 🔄 Cara Kerja

### Mode 1: QZ Tray AKTIF (Direct Print)
```
User klik "Cetak"
    ↓
qzPrint() dipanggil
    ↓
QZ Tray connect() → SUCCESS
    ↓
Get printer (configured atau default)
    ↓
Send HTML ke printer
    ↓
Print langsung (NO DIALOG)
    ↓
Alert "Dokumen berhasil dicetak!"
```

### Mode 2: QZ Tray TIDAK AKTIF (Fallback)
```
User klik "Cetak"
    ↓
qzPrint() dipanggil
    ↓
QZ Tray connect() → FAIL
    ↓
Tampilkan confirm dialog:
"QZ Tray tidak aktif. Gunakan browser print?"
    ↓
User klik OK
    ↓
browserPrint() → Open new window
    ↓
window.print() → Browser dialog
    ↓
User pilih printer & klik Print
```

---

## ⚙️ Konfigurasi Printer

### Setting Sekali, Apply ke Semua

**Lokasi:** Menu **Pengaturan** → **Pengaturan Umum**

1. Login sebagai **Admin**
2. Scroll ke **"Pengaturan Printer Laporan"**
3. Pilih printer dari dropdown
4. Klik **Simpan**

**Efek:**
- ✅ Semua menu cetak otomatis pakai printer ini
- ✅ Sales → Auto print struk ke printer ini
- ✅ Purchases → Auto print receipt ke printer ini
- ✅ Semua Reports → Auto print ke printer ini

**Database:** Disimpan di tabel `pengaturan`, kolom `nama_printer_laporan`

---

## 🧪 Testing Checklist

### Pre-requisite:
- [x] QZ Tray terinstall
- [x] QZ Tray running (icon di system tray)
- [x] Printer thermal ON & terkoneksi
- [x] Nama printer sudah di-set di Pengaturan

### Test Cases:

#### Test 1: Sales Receipt
1. Buat transaksi penjualan
2. Isi customer & payment
3. Klik "Simpan & Cetak"
4. ✅ **Expected:** Struk print langsung ke thermal printer (no dialog)

#### Test 2: Purchase Receipt
1. Buat pembelian baru
2. Tambah items ke cart
3. Klik "Simpan Pembelian"
4. Klik "Cetak" di modal preview
5. ✅ **Expected:** Receipt print langsung (no dialog)

#### Test 3: Sales Report
1. Buka menu Laporan → Laporan Penjualan
2. Filter tanggal
3. Klik "Cetak Laporan"
4. ✅ **Expected:** Laporan print langsung (no dialog)

#### Test 4: Fallback Mode
1. **Stop QZ Tray** (klik icon → Exit)
2. Buka Sales Report
3. Klik "Cetak Laporan"
4. ✅ **Expected:** Muncul confirm "QZ Tray tidak aktif. Gunakan browser print?"
5. Klik OK
6. ✅ **Expected:** Browser print dialog muncul

#### Test 5: Custom Printer
1. Pengaturan → Ganti nama printer
2. Simpan
3. Test print dari Sales
4. ✅ **Expected:** Print ke printer yang baru dipilih

---

## 📊 Summary Perubahan

### Files Created:
- `assets/js/qz-print-helper.js` - Universal print helper

### Files Modified:
- `modules/sales/sales.php` - Update printReceiptFromModal dengan fallback
- `modules/purchases/purchases.php` - Update printPurchaseReceipt dengan fallback
- `assets/js/modules/purchases/purchases.js` - Update printExisting dengan fallback
- `modules/reports/sales_report.php` - Add QZ Tray + printReport function
- `modules/reports/profit_report.php` - Add QZ Tray + printPage
- `modules/reports/purchases_report.php` - Add QZ Tray + printPage
- `modules/reports/transaction_detail_report.php` - Add QZ Tray + printPage
- `modules/reports/stock_report.php` - Add QZ Tray + printPage
- `modules/reports/slip_keuangan.php` - Add QZ Tray + printPage
- `modules/reports/receivables_report.php` - Add QZ Tray + printPage

### Dependencies Added to Each Page:
- RSVP.js (Promise library)
- sha256.js (Hashing library)
- qz-tray.js (QZ Tray main library)
- qz-print-helper.js (Universal helper)
- window.PRINTER_CONFIG (Printer settings from DB)

---

## 🎉 Benefits

### Sebelum (window.print()):
- ❌ User harus klik "Print" manual setiap kali
- ❌ Harus pilih printer dari dialog
- ❌ Lambat untuk kasir yang sibuk
- ❌ Setting printer tidak persistent

### Sesudah (QZ Tray):
- ✅ **AUTO PRINT** langsung ke thermal printer
- ✅ **NO DIALOG** - print langsung
- ✅ **FAST** - cocok untuk kasir
- ✅ **ONE-TIME SETUP** - pilih printer sekali, apply ke semua
- ✅ **FALLBACK** - tetap bisa print jika QZ Tray off
- ✅ **OFFLINE** - semua dependencies lokal

---

## 🚀 Production Ready

✅ **Semua menu cetak sudah menggunakan QZ Tray**
✅ **Auto fallback jika QZ Tray tidak aktif**
✅ **User-friendly error messages**
✅ **Universal helper untuk maintainability**
✅ **Offline-capable (no CDN)**

**Tinggal jalankan QZ Tray → Print otomatis tanpa dialog!** 🎊

