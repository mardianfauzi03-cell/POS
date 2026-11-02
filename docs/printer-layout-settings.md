# Menu Pengaturan Printer - Layout Printer Transaksi Penjualan

## 📋 Ringkasan Fitur

Menu pengaturan printer telah ditingkatkan dengan fitur **"Layout Printer Transaksi"** yang memungkinkan user untuk:

1. **Pilih Ukuran Kertas** (50mm, 53mm, 58mm, 65mm, 80mm)
2. **Atur Margin Kertas** (Atas, Bawah, Kiri, Kanan dalam mm)
3. **Live Preview Struk** - Melihat hasil print secara real-time
4. **Sinkronisasi Otomatis** - Setting ini langsung diterapkan di menu "Reprint Transaksi Penjualan"

---

## 🎯 Lokasi Fitur

**Path Menu:** `Pengaturan → Pengaturan Aplikasi → Pengaturan Printer → Layout Printer Transaksi`

![Screenshot Demo]
- Kolom Kiri: Live Preview Struk Penjualan (simulasi hasil print)
- Kolom Kanan: Input Form untuk Ukuran Kertas & Margin

---

## ⚙️ Cara Menggunakan

### 1. Buka Menu Pengaturan Printer
- Masuk ke halaman **Pengaturan** (hanya admin)
- Klik tab **Pengaturan Aplikasi**
- Pilih tab **Pengaturan Printer**
- Klik sub-tab **Layout Printer Transaksi**

### 2. Tentukan Ukuran Kertas
```
Pilih ukuran sesuai printer thermal Anda:
- 50mm (Narrow)
- 53mm (Medium)
- 58mm (Thermal Standard) ← Rekomendasi
- 65mm (Wide)
- 80mm (A6 Paper)
```

### 3. Atur Margin Kertas
Input margin dalam satuan **mm** untuk setiap sisi:
- **Atas**: Margin dari atas kertas
- **Bawah**: Margin dari bawah kertas
- **Kiri**: Margin dari sisi kiri
- **Kanan**: Margin dari sisi kanan

**Contoh Default:**
```
Atas   = 1.5 mm
Bawah  = 1.5 mm
Kiri   = 0 mm
Kanan  = 0 mm
```

### 4. Lihat Preview
- Preview struk akan **otomatis update** saat input berubah
- Preview menunjukkan representasi akurat dari hasil print thermal
- Gunakan untuk debug jika hasil cetak tidak sesuai

### 5. Simpan Setting
- Klik tombol **"Simpan Layout Printer"** (hijau besar)
- Sistem akan menyimpan ke database
- ✅ Setting otomatis terpakai di menu "Reprint Transaksi"

---

## 🔗 Sinkronisasi Sistem

Setting layout printer **secara otomatis disinkronisasi** ke:

### Menu: Laporan → Reprint Transaksi Penjualan
- Saat membuka halaman reprint, setting margin & ukuran kertas diterapkan
- User tidak perlu setting ulang di reprint
- Dynamic CSS di-inject otomatis berdasarkan setting

### File yang Terlibat:
- **Setup:** `modules/settings/settings.php` (UI Form)
- **Process:** `app/root-php/process_app_settings.php` (Save to DB)
- **Reprint:** `modules/reports/transaction_detail_report.php` (Auto apply)
- **Helper:** `config/printers/transaction_layout.php` (Utility functions)

---

## 📁 File-File yang Ditambahkan

### 1. **config/printers/transaction_layout.php**
```php
FUNGSI: Helper functions untuk manage printer layout settings
EXPORT:
  - getTransactionPrinterLayout($settings)     → Ambil setting dari DB
  - generatePrinterLayoutCSS($layout)          → Generate CSS untuk print
  - getPreviewStyles($layout, $scale)          → Style untuk preview
  - validateMargin($value)                     → Validasi input margin
  - validatePaperWidth($value)                 → Validasi ukuran kertas
```

### 2. **app/root-php/migrate_add_printer_layout.php**
```php
FUNGSI: Database migration untuk add kolom margin ke table pengaturan
KOLOM BARU:
  - kertas_print_width (INT)          : Lebar kertas dalam mm
  - margin_print_top (DECIMAL)        : Margin atas dalam mm
  - margin_print_bottom (DECIMAL)     : Margin bawah dalam mm
  - margin_print_left (DECIMAL)       : Margin kiri dalam mm
  - margin_print_right (DECIMAL)      : Margin kanan dalam mm
```

### 3. **assets/js/printer-layout-preview.js**
```js
FUNGSI: Live preview JavaScript
EXPORT:
  - generateSampleReceipt()           → Generate sample struk HTML
  - updatePreview()                   → Update preview styling
  - DOMContentLoaded handler          → Init preview on page load
```

---

## 🏗️ Struktur Database

**Table: pengaturan**
```sql
ALTER TABLE pengaturan ADD COLUMN kertas_print_width INT DEFAULT 58;
ALTER TABLE pengaturan ADD COLUMN margin_print_top DECIMAL(5,2) DEFAULT 1.5;
ALTER TABLE pengaturan ADD COLUMN margin_print_bottom DECIMAL(5,2) DEFAULT 1.5;
ALTER TABLE pengaturan ADD COLUMN margin_print_left DECIMAL(5,2) DEFAULT 0;
ALTER TABLE pengaturan ADD COLUMN margin_print_right DECIMAL(5,2) DEFAULT 0;
```

**Default Values:**
```
kertas_print_width = 58 mm (standard thermal)
margin_print_top = 1.5 mm
margin_print_bottom = 1.5 mm
margin_print_left = 0 mm
margin_print_right = 0 mm
```

---

## 🔧 Flow Teknis

### 1️⃣ **User Input di Settings**
```
User input form (ukuran kertas & margin) 
  ↓
POST ke process_app_settings.php
```

### 2️⃣ **Validasi & Simpan**
```
process_app_settings.php:
  1. Validate margin (0-10mm)
  2. Validate paper width (50, 53, 58, 65, 80)
  3. INSERT/UPDATE tabel pengaturan
  4. Redirect dengan success message
  ✅ Setting saved di DB
```

### 3️⃣ **Auto-Sync ke Reprint**
```
Saat buka modules/reports/transaction_detail_report.php:
  1. Include transaction_layout.php
  2. Call getTransactionPrinterLayout($settings)
  3. Generate CSS via generatePrinterLayoutCSS()
  4. Inject CSS ke <style> tag
  ✅ Setting auto-applied
```

### 4️⃣ **Apply saat Print**
```
User klik Print (Ctrl+P) di reprint page:
  @media print CSS rules diaplickan:
    - @page size: 58mm (dari setting)
    - margin atas/bawah/kiri/kanan (dari setting)
    - .receipt-container width match @page size
  ✅ Thermal printer format dengan setting yang benar
```

---

## 🎨 Frontend: Live Preview Mechanism

### Preview Container
```html
<div id="printerLayoutPreview">
    <!-- Struk sample HTML rendered di sini -->
</div>
```

### JavaScript Logic
```js
user input margin/width
  ↓
onchange event trigger updatePreview()
  ↓
Calculate preview size:
  - scale = 2.0 (58mm → 116px)
  - width = kertas_width * scale
  - padding = margin * 2px
  ↓
Apply style to #printerLayoutPreview
  ↓
User lihat preview update real-time
```

---

## 🐛 Troubleshooting

### Preview Tidak Muncul
- Periksa console browser (F12)
- Pastikan `printer-layout-preview.js` ter-load
- Refresh halaman

### Hasil Cetak Masih Terpotong
1. Buka Settings → Pengaturan Printer → Layout Printer Transaksi
2. Kurangi ukuran kertas (58mm → 53mm → 50mm)
3. Simpan dan print ulang

### Setting Tidak Terselamat
- Periksa permission admin user
- Lihat error message di alert box
- Cek PHP error logs di browser console

---

## ✨ Best Practices

### 1. Default Configuration (Rekomendasi)
```
Printer Thermal 58mm:
  Width: 58mm
  Margin Top: 1.5mm
  Margin Bottom: 1.5mm
  Margin Left: 0mm
  Margin Right: 0mm
```

### 2. Testing Workflow
```
1. Test di browser preview duluh
2. Lihat preview untuk validasi layout
3. Print 1-2 struk test ke thermal printer
4. Adjust margin kalau perlu
5. Simpan setting baru
6. Test di menu Reprint Transaksi
```

### 3. Untuk Kertas A6 (80mm)
```
Kertas A6 lebih lebar, adjust:
  Width: 80mm
  Margin Top: 2mm
  Margin Left: 1mm
  Margin Right: 1mm
  (Tergantung desain struk)
```

---

## 📝 Notes untuk Development

### Adding New Printer Type
Jika ingin support printer type baru:

1. Edit `transaction_layout.php`:
   ```php
   $allowed = [50, 53, 58, 65, 80, 100]; // Tambah 100
   ```

2. Edit `modules/settings/settings.php`:
   ```php
   <option value="100">100 mm (Custom)</option>
   ```

3. Update DEFAULT di database migration

### Extending Preview
Untuk custom preview HTML:
```js
// Edit printer-layout-preview.js
function generateSampleReceipt() {
    // Return custom HTML struk sesuai kebutuhan
}
```

### Sync ke Halaman Lain
Untuk pakai setting ini di halaman print lainnya:
```php
require_once 'config/printers/transaction_layout.php';
$layout = getTransactionPrinterLayout($settings);
$css = generatePrinterLayoutCSS($layout);
// Inject CSS ke halaman print
```

---

## 🎓 Summary Command Reference

### Database Columns
```sql
kertas_print_width      INT     [50, 53, 58, 65, 80]
margin_print_top        DECIMAL (0-10 mm)
margin_print_bottom     DECIMAL (0-10 mm)
margin_print_left       DECIMAL (0-10 mm)
margin_print_right      DECIMAL (0-10 mm)
```

### Functions
```php
getTransactionPrinterLayout($settings)
generatePrinterLayoutCSS($layout)
getPreviewStyles($layout, $scale)
validateMargin($value)
validatePaperWidth($value)
```

### JavaScript
```js
updatePreview()
generateSampleReceipt()
```

---

**Last Updated:** March 11, 2026
**Version:** 1.0
**Status:** ✅ Production Ready
