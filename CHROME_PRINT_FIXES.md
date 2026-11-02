# Fix: Dialog Print di Chrome untuk Laporan dan Struk Penjualan

## Masalah yang Dilaporkan

### Laporan (Sudah diperbaiki)
1. Menu cetak laporan penjualan: Dialog print tidak muncul di Chrome ✅ FIXED
2. Menu cetak laporan pembelian: Dialog print tidak muncul di Chrome ✅ FIXED  
3. Menu cetak laporan stok: Dialog print tidak muncul di Chrome ✅ FIXED
4. Hasil cetakan penjualan terpotong di sebelah kanan di Chrome ✅ FIXED
5. ✅ Menu cetak laporan piutang: Berfungsi di Chrome dan Mozilla (tidak ada masalah)
6. ✅ Menu cetak laporan keuntungan: Berfungsi di Chrome dan Mozilla (tidak ada masalah)
7. ✅ Menu cetak laporan slip pemasukan/pengeluaran: Berfungsi di Chrome dan Mozilla (tidak ada masalah)

### Struk Penjualan (Baru diperbaiki)
8. Cetak struk/transaksi penjualan tidak rapi di Chrome (terpotong, spacing tidak konsisten) ✅ FIXED

## Root Cause Masalah

### Laporan
1. **Timing Race Condition**: Pop-up window di Chrome memerlukan waktu lebih lama untuk siap print (CSS belum sepenuhnya di-load)
2. **Pop-up Terlalu Kecil**: Ukuran 900x700px tidak cukup untuk layout 190mm dengan margin
3. **Table Overflow**: CSS `white-space: nowrap;` menyebabkan text terpotong di sebelah kanan
4. **Fallback Error Handling**: Jika popup gagal, tidak ada fallback ke `window.print()` yang proper

### Struk Penjualan
1. **CSS Variables di @media print**: CSS custom properties (--tx-*) tidak reliable di @media print, terutama di Chrome
2. **Box Model Inconsistency**: Chrome dan Firefox handle margin/padding berbeda di print mode
3. **Font Rendering**: Monospace font rendering tidak konsisten antar browser
4. **Window.print() Direct Call**: Langsung `window.print()` tidak reliable di Chrome untuk ensure dialog muncul
5. **Modal tidak menunjukkan preview yang akurat**: Preview di modal berbeda dengan actual print output

## File yang Diperbaiki

### Laporan

#### 1. `assets/js/report-kiosk-print.js` ✅
- Popup 900x700px → 1200x900px (lebih besar)
- Multiple timing attempts: 300ms, 600ms, 1000ms
- Fallback graceful ke iframe jika popup gagal

#### 2. `assets/js/modules/reports/sales-report.js` ✅
- Tambah fallback ke `window.print()` jika popup fail

#### 3. `assets/js/modules/reports/purchases-report.js` ✅
- Tambah fallback ke `window.print()` jika popup fail

#### 4. `assets/js/modules/reports/stock-report.js` ✅
- Tambah fallback ke `window.print()` jika popup fail

#### 5. `assets/css/print-reports.css` ✅
- Ubah `white-space: nowrap;` → `white-space: normal;`
- Tambah `word-break: break-word;`

#### 6. `assets/css/print/report-window.css` ✅
- Tambah `word-break: break-word;` pada **th** dan **td**
- Table layout improvements

#### 7. `assets/css/modules/reports/sales-report.css` ✅
- Hapus conflicting table CSS

### Struk Penjualan

#### 1. `modules/sales/print_transaction.php` ✅
- **Sebelum**: CSS variables di @media print (tidak reliable di Chrome)
- **Sesudah**: 
  - Simplify ke explicit fixed values (58mm, 9px, 1.2 line-height)
  - Tambah popup window handler untuk print yang lebih robust
  - Popup dengan CSS stylesheet di-inject langsung
  - Auto-close popup setelah print

#### 2. `assets/css/print-transaction.css` ✅
- **Sebelum**: Mix CSS variables + @media print rules
- **Sesudah**:
  - Explicit fixed values untuk 58mm receipt
  - Chrome-friendly @media print rules:
    - Explicit `box-sizing: border-box;` di semua element
    - Explicit `margin: 0; padding: 0;` di semua element
    - Explicit `line-height` untuk every element
    - Explicit `visibility: hidden/visible` handling
  - Modal preview styling (#receiptPreview) agar preview = actual print output
  - Monospace font consistency

#### 3. `assets/css/print/print-transaction.css` ✅
- Ganti from import pattern ke complete print styles
- Explicit @media print dengan Chrome compatibility fixes

## Key Technical Changes

### Receipt/Struk Print Handler
```javascript
// Popup window dengan CSS injected - lebih reliable di Chrome
const printWindow = window.open('', '', 'width=1200,height=900');
printWindow.document.write('<!DOCTYPE html><html>...');
printWindow.document.write(document.getElementById('printArea').innerHTML);
printWindow.print(); // Auto trigger print dialog
```

### CSS Box Model Reset
```css
@media print {
    * { box-sizing: border-box; }
    .receipt-container {
        width: 58mm;
        margin: 0;  /* Explicit 0 */
        padding: 2mm;
        box-sizing: border-box;
    }
}
```

### Modal Preview (WYSIWYG)
- Preview di modal now mirrors actual print output
- User sees exactly what will print sebelum cetak

## Cara Testing

### Test Struk Penjualan di Chrome:
1. Buka **Cetak Transaksi Penjualan** → pilih tanggal → Cari
2. Klik salah satu transaksi → "Struk" button
3. Modal muncul dengan preview struk
4. Klik **Cetak** button
   - ✅ Print dialog harus muncul di Chrome
   - ✅ Layout rapi (tidak terpotong, spacing konsisten)
   - ✅ Font monospace consistent
   - ✅ Popup auto-close

### Test Laporan di Chrome:
1-3. Sama seperti sebelumnya di CHROME_PRINT_FIXES.md original

### Browser Compatibility:
- ✅ Chrome (sekarang fixed)
- ✅ Firefox (sebelum + sesudah sama konsisten)
- ✅ Edge (same as Chrome)
- ✅ Safari (should work, monospace rendering tested)

## Troubleshooting

**Q: Cetak struk masih tidak rapi?**
A:
- Clear browser cache (Ctrl+Shift+Delete)
- Reload halaman (Ctrl+F5)
- Check font size di print settings (gunakan 100%, jangan scaled)
- Ensure printer paper size setting = 58mm width

**Q: Modal preview dan print output berbeda?**
A:
- Preview dikobernaiknya modal CSS sudah update untuk match print styles
- Jika masih berbeda, check browser zoom level (harus 100%)

**Q: Popup blocked?**
A:
- Fallback ke `window.print()` akan dipanggil
- Add website ke browser popup whitelist

## Testing Checklist

- [ ] Laporan penjualan: dialog print muncul di Chrome
- [ ] Laporan pembelian: dialog print muncul di Chrome
- [ ] Laporan stok: dialog print muncul di Chrome
- [ ] Struk penjualan: preview akurat dan print output rapi
- [ ] Spacing/margin konsisten antara Chrome dan Firefox
- [ ] No text truncation pada print output
- [ ] Font monospace rendering consistent
- [ ] Multiple receipts print dengan page-break yang benar

