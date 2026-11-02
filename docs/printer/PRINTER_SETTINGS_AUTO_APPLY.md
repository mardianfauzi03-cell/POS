# Dokumentasi: Pengaturan Printer Otomatis

## Ringkasan Perubahan
Sistem POS sekarang mendukung **pengaturan printer otomatis** di mana ukuran kertas yang dipilih di menu pengaturan akan **otomatis diterapkan** ke semua fungsi cetak tanpa perlu memilih ulang.

## Fitur Yang Diimplementasikan

### 1. Pengaturan Printer di Database
- Kolom: `ukuran_kertas_struk` di tabel `pengaturan`
- Nilai yang didukung:
  - `'58'` - Thermal Printer 58mm (default)
  - `'65'` - Thermal Printer 65mm
  - `'80'` - Thermal Printer 80mm / Kertas A6

### 2. File yang Dimodifikasi

#### A. Print Purchase (Pembelian)
**File: `modules/purchases/print_purchase.php`**
- ✅ Membaca `ukuran_kertas_struk` dari database
- ✅ Auto-detect format dari settings (tidak lagi hardcoded)
- ✅ Support 3 format: 58mm, 65mm, 80mm, A4
- ✅ Normalisasi format dengan suffix 'mm'
- ✅ Tetap allow manual override via URL parameter

**Kode Penting:**
```php
// Auto-detect format from settings, allow manual override via URL
$format = $_GET['format'] ?? ($settings['ukuran_kertas_struk'] ?? '58') . 'mm';
```

**Perubahan CSS:**
- Tambah style untuk 65mm dan 80mm
- Setiap ukuran memiliki font-size dan padding yang disesuaikan

**File: `assets/js/modules/purchases/purchases.js`**
- ✅ Hapus parameter `format` dari fungsi `doPrint()` dan `printExisting()`
- ✅ Format otomatis diambil dari database di server-side

**File: `modules/purchases/purchases.php`**
- ✅ Simplifikasi button cetak - hanya 1 button dengan tooltip "Auto Format"
- ✅ Modal success sekarang hanya tampilkan 1 tombol cetak dengan info "Format otomatis dari pengaturan"

---

#### B. Print Transaction (Penjualan)
**File: `modules/sales/print_transaction.php`**
- ✅ Membaca `ukuran_kertas_struk` dari database
- ✅ Tambah dynamic inline CSS di `<style>` tag
- ✅ @page size otomatis sesuai database setting
- ✅ Font-size, padding, dan spacing responsif terhadap ukuran kertas

**Kode Penting:**
```php
// Get paper size from settings for print CSS
$ukuran_kertas = $settings['ukuran_kertas_struk'] ?? '58';
```

**Dynamic CSS:**
```css
@media print {
    @page {
        size: <?php echo $ukuran_kertas; ?>mm auto;
        margin: 0;
    }
    
    .receipt-container {
        width: <?php echo $ukuran_kertas; ?>mm;
        font-size: <?php echo $ukuran_kertas == '58' ? '11px' : ($ukuran_kertas == '65' ? '12px' : '13px'); ?>;
    }
}
```

---

#### C. Sales Report (Laporan Penjualan)
**File: `modules/reports/sales_report.php`**
- ✅ Fetch printer settings dari database
- ✅ Dynamic @page size berdasarkan `ukuran_kertas`
- ✅ Font-size tabel responsif (9px/10px/11px)
- ✅ Padding cell disesuaikan dengan ukuran kertas

---

#### D. Purchases Report (Laporan Pembelian)
**File: `modules/reports/purchases_report.php`**
- ✅ Fetch printer settings dari database
- ✅ Dynamic @page size berdasarkan `ukuran_kertas`
- ✅ Layout cetak menyesuaikan dengan ukuran kertas

---

#### E. Profit Report (Laporan Keuntungan)
**File: `modules/reports/profit_report.php`**
- ✅ Fetch printer settings dari database
- ✅ Dynamic @page size
- ✅ Font-size dan padding responsif

---

#### F. Stock Report (Laporan Stok)
**File: `modules/reports/stock_report.php`**
- ✅ Fetch printer settings dari database
- ✅ Dynamic @page size
- ✅ Font-size dan padding responsif

---

## Cara Kerja Sistem

### Workflow Pengaturan Printer:
```
1. User masuk menu Settings/Pengaturan
2. Pilih ukuran kertas: 58mm / 65mm / 80mm
3. Klik Simpan
4. Sistem update tabel `pengaturan`.`ukuran_kertas_struk`
```

### Workflow Cetak (Otomatis):
```
1. User klik tombol Cetak (di Purchase / Transaction / Report)
2. PHP membaca `ukuran_kertas_struk` dari database
3. PHP generate dynamic CSS dengan @page size sesuai setting
4. Browser dialog print otomatis menggunakan ukuran yang sesuai
5. User tinggal klik Print tanpa perlu pilih format lagi
```

### Workflow Manual Override (Opsional):
```
Untuk Purchase Print, user masih bisa override via tombol format:
- Klik tombol A4 / 58mm / 65mm / 80mm di halaman preview
- URL parameter: ?no_sj=XXX&format=58mm
```

---

## Perbandingan Sebelum dan Sesudah

### SEBELUM:
❌ User harus pilih format cetak setiap kali (A4 / 58mm)
❌ Hardcoded default format (a4)
❌ Tidak konsisten antar modul
❌ Setting printer di menu pengaturan tidak berpengaruh

### SESUDAH:
✅ Pilih format 1x di menu pengaturan
✅ Semua fungsi cetak otomatis menggunakan format tersebut
✅ Konsisten di semua modul (Purchase, Sales, Reports)
✅ Setting printer langsung berpengaruh ke semua halaman cetak
✅ Ukuran kertas otomatis ter-set di browser print dialog

---

## Testing Checklist

### 1. Test Menu Pengaturan
- [ ] Buka `modules/settings/settings.php`
- [ ] Pilih tab "Pengaturan Printer"
- [ ] Ubah "Ukuran Kertas Struk" ke 58mm
- [ ] Simpan dan refresh
- [ ] Cek database: `SELECT ukuran_kertas_struk FROM pengaturan WHERE id = 1;`

### 2. Test Print Purchase
- [ ] Buat pembelian baru
- [ ] Klik tombol "Cetak Sekarang (Auto Format)"
- [ ] Verifikasi: halaman cetak menggunakan 58mm
- [ ] Print preview browser: ukuran kertas harus 58mm
- [ ] Ganti setting ke 80mm, test lagi

### 3. Test Print Transaction
- [ ] Buka `modules/sales/print_transaction.php`
- [ ] Pilih range tanggal, klik Cari
- [ ] Pilih transaksi, klik Cetak
- [ ] Verifikasi: receipt width = 58mm (atau sesuai setting)

### 4. Test All Reports
- [ ] Sales Report: Print harus sesuai setting
- [ ] Purchases Report: Print harus sesuai setting
- [ ] Profit Report: Print harus sesuai setting
- [ ] Stock Report: Print harus sesuai setting

### 5. Test Manual Override (Purchase Only)
- [ ] Buka print_purchase.php?no_sj=XXX&format=65mm
- [ ] Verifikasi: override format ke 65mm
- [ ] Tanpa parameter format, harus gunakan database setting

---

## Ukuran Kertas yang Didukung

| Ukuran | Width | Use Case | Font Size |
|--------|-------|----------|-----------|
| 58mm | 58mm | Thermal Printer Standar | 11px |
| 65mm | 65mm | Thermal Printer Medium | 12px |
| 80mm | 80mm | Thermal Printer Besar / A6 | 13px |
| A4 | 210mm x 297mm | Printer Biasa (Purchase only) | 14px |

---

## Database Schema

```sql
-- Tabel pengaturan
CREATE TABLE `pengaturan` (
  `id` int(11) NOT NULL PRIMARY KEY,
  `nama_toko` varchar(255) NOT NULL,
  `alamat_toko` text NOT NULL,
  `no_tlp_toko` varchar(20),
  `footer_struk` varchar(255),
  `gunakan_berat` tinyint(1) DEFAULT 0,
  `mode_pembulatan` varchar(20) DEFAULT 'none',
  `ukuran_kertas_struk` varchar(5) DEFAULT '58' -- KOLOM BARU
);

-- Values yang valid:
-- '58' = 58mm thermal
-- '65' = 65mm thermal
-- '80' = 80mm thermal
```

---

## File yang Berubah (Summary)

### PHP Files (8 files):
1. `modules/purchases/print_purchase.php` - Auto-detect format, support 65mm & 80mm
2. `modules/sales/print_transaction.php` - Dynamic inline CSS
3. `modules/reports/sales_report.php` - Dynamic print styles
4. `modules/reports/purchases_report.php` - Dynamic print styles
5. `modules/reports/profit_report.php` - Dynamic print styles
6. `modules/reports/stock_report.php` - Dynamic print styles
7. `modules/purchases/purchases.php` - Simplify print UI

### JavaScript Files (1 file):
1. `assets/js/modules/purchases/purchases.js` - Remove format parameter

### Total: 9 files modified

---

## Troubleshooting

### Problem: Printer masih menggunakan ukuran lama
**Solution:**
1. Clear browser cache (Ctrl + Shift + Del)
2. Cek database: `SELECT ukuran_kertas_struk FROM pengaturan WHERE id = 1;`
3. Pastikan kolom `ukuran_kertas_struk` ada (jika tidak, jalankan ALTER TABLE)

### Problem: Print preview tidak sesuai ukuran
**Solution:**
1. Pastikan browser support CSS @page size
2. Test di Chrome/Edge (Firefox kurang support)
3. Gunakan Print Preview browser untuk verify

### Problem: Format override tidak bekerja
**Solution:**
- URL harus: `print_purchase.php?no_sj=XXX&format=80mm` (dengan suffix 'mm')
- Cek console error di DevTools

---

## Maintenance Notes

### Menambah Ukuran Kertas Baru (misal: 72mm)
1. Update dropdown di `modules/settings/settings.php`:
   ```html
   <option value="72">72 mm</option>
   ```

2. Tambah CSS block di `print_purchase.php`:
   ```php
   <?php elseif ($format == '72mm'): ?>
   /* 72mm Thermal Printer Styles */
   @page { size: 72mm auto; margin: 0; }
   body { width: 72mm; font-size: 12.5px; }
   ...
   <?php endif; ?>
   ```

3. Update dynamic CSS di transaction & reports:
   ```php
   font-size: <?php echo $ukuran_kertas == '58' ? '11px' : 
                        ($ukuran_kertas == '65' ? '12px' : 
                        ($ukuran_kertas == '72' ? '12.5px' : '13px')); ?>;
   ```

---

## Developer Notes

### PHP Ternary untuk Responsive Sizing:
```php
<?php echo $ukuran_kertas == '58' ? '11px' : ($ukuran_kertas == '65' ? '12px' : '13px'); ?>
```

### Normalisasi Format (Purchase):
```php
// User input: '58' atau 'a4'
// Normalize: '58mm' atau 'a4'
$format = $_GET['format'] ?? ($settings['ukuran_kertas_struk'] ?? '58') . 'mm';
if (!in_array($format, ['58mm', '65mm', '80mm', 'a4'])) {
    $format = '58mm';
}
```

### Database Query Pattern:
```php
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? ['ukuran_kertas_struk' => '58'];
$ukuran_kertas = $settings['ukuran_kertas_struk'] ?? '58';
```

---

## Kesimpulan
✅ **Sistem pengaturan printer sekarang sepenuhnya terintegrasi**  
✅ **User experience meningkat - no repeated configuration**  
✅ **Konsisten di semua modul (Purchase, Sales, Reports)**  
✅ **Support 3 ukuran thermal printer + A4 option**  
✅ **Backward compatible dengan manual override**

---

**Tanggal Implementasi:** <?php echo date('Y-m-d'); ?>  
**Status:** ✅ COMPLETE  
**Tested:** ⏳ PENDING USER TESTING
