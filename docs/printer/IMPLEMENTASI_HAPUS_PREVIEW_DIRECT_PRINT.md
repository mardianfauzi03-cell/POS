# HAPUS PREVIEW CETAK & AUTO-PRINT LANGSUNG - DOKUMENTASI

## Ringkasan Perubahan
Berhasil menghapus preview/pratinjau cetak transaksi penjualan dan pembelian. Sekarang sistem langsung print ke printer yang sudah tersetting di menu pengaturan tanpa menampilkan dialog preview.

## File yang Dimodifikasi

### 1. **modules/sales/sales.php** - Transaksi Penjualan

#### Yang Dihapus:
1. **Tombol "Tampilkan Struk Penjualan"** (lines ~603-611)
   - Tombol yang memunculkan receipt modal dihapus
   - Section `<?php if (isset($_SESSION['last_sale'])): ?>` untuk button dihapus

2. **Entire Receipt Modal** (lines ~613-717)
   - Modal dengan id="receiptModal" dihapus seluruhnya
   - Termasuk header, body, footer modal
   - Preview HTML struk dalam modal dihapus

3. **Print Functions** (lines ~700-715)
   - Function `printReceipt()` dihapus
   - Function `closeAndClearReceipt()` dihapus

#### Yang Ditambahkan:
1. **Hidden Receipt DIV untuk Direct Print** (lines ~605-689)
   ```php
   <div id="receipt" style="display: none;">
       <!-- Receipt HTML content -->
   </div>
   ```
   - Berisi HTML struk yang akan langsung di-print
   - Menggunakan ukuran kertas dari `$settings['printer_penjualan']`
   - Format disesuaikan untuk thermal printer (58mm/80mm)

2. **Print Configuration** (lines ~691-750)
   ```javascript
   window.PRINTER_CONFIG = {
       printerName: "<?php echo $nama_printer; ?>",
       paperSize: "<?php echo $ukuran_kertas; ?>"
   };
   ```
   - Mengambil nama printer dari `$settings['nama_printer_penjualan']`
   - Mengambil ukuran kertas dari `$settings['printer_penjualan']`

3. **Auto-print Logic** (DOMContentLoaded Event)
   ```javascript
   document.addEventListener('DOMContentLoaded', function() {
       const urlParams = new URLSearchParams(window.location.search);
       if (urlParams.get('autoprint') === '1') {
           setTimeout(function() {
               printDirectReceipt();
           }, 300);
       }
   });
   ```
   - Otomatis cetak saat parameter `?autoprint=1` ada di URL
   - Delay 300ms untuk memastikan DOM loaded

4. **printDirectReceipt() Function**
   ```javascript
   function printDirectReceipt() {
       const htmlContent = document.getElementById('receipt').innerHTML;
       const printerName = window.PRINTER_CONFIG.printerName;
       
       // Try QZ Tray first
       if (typeof qz !== 'undefined' && qz.websocket) {
           qz.websocket.connect()
               .then(() => printerName ? qz.printers.find(printerName) : qz.printers.getDefault())
               .then((printer) => {
                   const config = qz.configs.create(printer, { scaleContent: false });
                   const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                   return qz.print(config, data);
               })
               .then(() => window.location.href = 'sales.php')
               .catch((err) => fallbackBrowserPrint(htmlContent));
           return;
       }
       
       // Fallback to browser print
       fallbackBrowserPrint(htmlContent);
   }
   ```
   - Prioritas 1: QZ Tray hardware printing
   - Prioritas 2: Browser print dialog (fallback)

5. **fallbackBrowserPrint() Function**
   ```javascript
   function fallbackBrowserPrint(htmlContent) {
       const printWindow = window.open('', '', 'height=600,width=400');
       printWindow.document.write('<html><head><title>Print Receipt</title>');
       printWindow.document.write('<style>body { margin: 0; padding: 5px; font-family: "Courier New", monospace; }</style>');
       printWindow.document.write('</head><body>');
       printWindow.document.write(htmlContent);
       printWindow.document.write('</body></html>');
       printWindow.document.close();
       printWindow.print();
       setTimeout(() => {
           printWindow.close();
           window.location.href = 'sales.php';
       }, 500);
   }
   ```
   - Membuka window baru dengan receipt content
   - Trigger browser print dialog
   - Auto-close setelah print & redirect ke sales.php

6. **QZ Tray Script Loading**
   ```php
   <?php if (file_exists(__DIR__ . '/../../assets/vendor/qz-tray/qz-tray.js')): ?>
       <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
   <?php endif; ?>
   ```

### 2. **modules/purchases/purchases.php** - Transaksi Pembelian

#### Yang Dihapus:
1. **Tombol Cetak** di Table (line ~159)
   - Button `onclick='printExisting(...)'` dihapus
   - Hanya tersisa tombol "Detail" untuk view purchase detail

2. **Modal Pilihan Cetak** (lines ~374-399)
   - Entire `id="printModal"` dihapus
   - Header "Pembelian Berhasil" dihapus
   - Button "Cetak Sekarang (Auto Format)" dihapus
   - Function call `doPrint()` tidak lagi diperlukan

#### Yang Ditambahkan:
1. **Hidden Receipt DIV untuk Direct Print** (lines ~425-500)
   ```php
   <div id="receiptPurchase" style="display: none;">
       <!-- Purchase receipt HTML content -->
   </div>
   ```
   - Berisi HTML nota pembelian
   - Menggunakan ukuran kertas dari `$settings['printer_laporan']`
   - Format disesuaikan untuk printer laporan (80mm biasanya)
   - Menampilkan: No SJ, Supplier, Items, Total, Status Pembayaran

2. **Print Configuration** (lines ~501-505)
   ```javascript
   window.PRINTER_CONFIG_PURCHASE = {
       printerName: "<?php echo $nama_printer; ?>",
       paperSize: "<?php echo $ukuran_kertas; ?>"
   };
   ```
   - Mengambil nama printer dari `$settings['nama_printer_laporan']`
   - Mengambil ukuran kertas dari `$settings['printer_laporan']`

3. **Auto-print Logic untuk Pembelian**
   ```javascript
   document.addEventListener('DOMContentLoaded', function() {
       const urlParams = new URLSearchParams(window.location.search);
       if (urlParams.get('autoprint') === '1') {
           setTimeout(function() {
               printPurchaseReceipt();
           }, 300);
       }
   });
   ```

4. **printPurchaseReceipt() Function**
   - Sama seperti sales, prioritas QZ Tray kemudian fallback ke browser print
   - Menggunakan printer settings dari `nama_printer_laporan`

5. **QZ Tray Script Loading**
   ```php
   <?php if (file_exists(__DIR__ . '/../../assets/vendor/qz-tray/qz-tray.js')): ?>
       <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
   <?php endif; ?>
   ```

### 3. **modules/purchases/process_purchase.php** - Backend Processing

#### Yang Ditambahkan:
1. **Session Storage untuk last_purchase**
   ```php
   $_SESSION['last_purchase'] = [
       'no_sj' => $no_sj,
       'supplier_id' => $supplier_id,
       'date' => $purchase_date,
       'payment_status' => $payment_status,
       'notes' => $notes,
       'items' => $cart,
       'total' => $grand_total
   ];
   ```

2. **Return Data untuk Auto-print**
   ```php
   echo json_encode([
       'success' => true,
       'message' => 'Pembelian berhasil...',
       'no_sj' => $no_sj,
       'total' => $grand_total,  // Ditambahkan
       'request_id' => $request_id
   ]);
   ```

### 4. **assets/js/modules/purchases/purchases.js** - Frontend Logic

#### Yang Dimodifikasi:
**Sebelum:**
```javascript
if (data.success) {
    alert('Pembelian berhasil disimpan! No: ' + data.nomor_pembelian);
    // Reset dan reload
    location.reload();
}
```

**Sesudah:**
```javascript
if (data.success) {
    // Clear cart and storage
    cart = [];
    clearCartFromStorage();
    
    // Close modal
    const modal = bootstrap.Modal.getInstance(document.getElementById('addPurchaseModal'));
    if (modal) modal.hide();

    // Redirect to autoprint
    window.location.href = 'purchases.php?autoprint=1';
}
```

## Alur Kerja Baru

### Transaksi Penjualan (Sales):
1. User input produk ke cart → Klik "Bayar"
2. Payment modal muncul → Input pembayaran
3. Klik "Selesai & Print"
4. submitPayment() submit ke process_sale.php
5. Backend return JSON response success
6. **Jika cash**: Kembalian modal muncul (8 detik auto-close)
7. **Jika piutang**: Direct redirect ke autoprint
8. closeKembalianModal() dipanggil
9. Redirect ke `sales.php?autoprint=1`
10. **DOMContentLoaded** detect autoprint=1
11. **printDirectReceipt()** dipanggil otomatis
12. **QZ Tray** (jika available): 
    - Connect ke printer yang tersetting (`nama_printer_penjualan`)
    - Print langsung tanpa preview
13. **Browser Print** (jika QZ Tray tidak available):
    - Open new window dengan receipt content
    - Trigger browser print dialog
14. Setelah print selesai → Redirect ke sales.php (clean session)

### Transaksi Pembelian (Purchases):
1. User input data pembelian (No SJ, Supplier, Items)
2. Klik "Simpan Pembelian"
3. submitPurchaseForm() submit ke process_purchase.php
4. Backend:
   - Save to database
   - Store in `$_SESSION['last_purchase']`
   - Return JSON success dengan no_sj dan total
5. Frontend:
   - Clear cart dan localStorage
   - Close modal
   - **Redirect ke `purchases.php?autoprint=1`**
6. **DOMContentLoaded** detect autoprint=1
7. **printPurchaseReceipt()** dipanggil otomatis
8. **QZ Tray** (jika available):
   - Connect ke printer yang tersetting (`nama_printer_laporan`)
   - Print nota pembelian langsung
9. **Browser Print** (jika QZ Tray tidak available):
   - Open new window dengan nota content
   - Trigger browser print dialog
10. Setelah print selesai → Redirect ke purchases.php (clean session)

## Printer Settings yang Digunakan

### Penjualan:
- **printer_penjualan**: Ukuran kertas (58mm/80mm)
- **nama_printer_penjualan**: Nama printer hardware (e.g., "POS58 Printer")

### Pembelian:
- **printer_laporan**: Ukuran kertas laporan (80mm/A4)
- **nama_printer_laporan**: Nama printer untuk laporan/pembelian (e.g., "Epson TM-T82")

### Laporan:
- **printer_laporan**: Ukuran kertas laporan (80mm/A4)
- **nama_printer_laporan**: Nama printer untuk cetak laporan

## Teknologi yang Digunakan

### QZ Tray:
- JavaScript library untuk hardware printing
- Mendukung thermal printer, label printer, receipt printer
- Auto-detect printer by name atau default printer
- Tidak memunculkan dialog print (silent printing)

### Browser Print (Fallback):
- `window.open()` untuk new window
- `window.print()` untuk trigger print dialog
- User harus pilih printer manual jika QZ Tray tidak tersedia

### Receipt Format

### Struktur Struk Penjualan (58mm):
```
============================
  NAMA TOKO
  Alamat Toko Line 1
  Alamat Toko Line 2
  No. Telepon
============================
01/01/2024 10:30:00
Kasir: admin
Customer: Umum
============================
BERAS PREMIUM (KARUNG)
1 x Rp 500.000   Rp 500.000
GULA PASIR (KG)
2 x Rp 15.000     Rp 30.000
============================
TOTAL        Rp 530.000
Pembulatan   Rp 0
Total Akhir  Rp 530.000
Bayar        Rp 550.000
Kembali      Rp 20.000
============================
Terima Kasih
No. Struk: STR202401100001
```

### Struktur Nota Pembelian (80mm):
```
============================
  NAMA TOKO
  Alamat Toko Line 1
  Alamat Toko Line 2
  No. Telepon
============================
   NOTA PEMBELIAN
============================
No SJ: SJ202401100001
Tanggal: 01/01/2024 10:30:00
Supplier: PT Supplier Beras
Admin: admin
============================
BERAS PREMIUM
10 x Rp 450.000  Rp 4.500.000
GULA PASIR
20 x Rp 12.000     Rp 240.000
============================
TOTAL        Rp 4.740.000
Status: PAID
Catatan: Pembelian rutin bulanan
============================
Terima Kasih
```

## Testing Checklist

### Penjualan:
- [ ] Login ke POS
- [ ] Buat transaksi dengan beberapa produk
- [ ] Pembayaran cash → Verify kembalian modal muncul
- [ ] Wait 8 detik untuk auto-print atau klik "Selesai"
- [ ] Check jika QZ Tray available: print langsung ke printer settings
- [ ] Check jika QZ Tray tidak available: browser print dialog muncul
- [ ] Verify printer yang digunakan sesuai dengan `nama_printer_penjualan`
- [ ] Verify ukuran kertas sesuai dengan `printer_penjualan`
- [ ] Check piutang transaction: bypass kembalian modal, langsung print
- [ ] Verify session cleared setelah print

### Pembelian:
- [ ] Login ke POS (role admin)
- [ ] Buat transaksi pembelian baru
- [ ] Input No SJ, Supplier, Items
- [ ] Klik "Simpan Pembelian"
- [ ] Verify modal tertutup dan langsung redirect ke autoprint
- [ ] Check QZ Tray: print nota pembelian ke `nama_printer_laporan`
- [ ] Check fallback: browser print dialog muncul
- [ ] Verify nota berisi: No SJ, Supplier, Items, Total, Status
- [ ] Verify ukuran kertas sesuai `printer_laporan`
- [ ] Verify session cleared setelah print
- [ ] Check tidak ada tombol "Cetak" di table purchase list

### Pengaturan Printer:
- [ ] Masuk menu Pengaturan
- [ ] Set `Printer Penjualan` (58mm/80mm)
- [ ] Set `Nama Printer Penjualan` (nama hardware printer)
- [ ] Set `Printer Laporan` (80mm/A4)
- [ ] Set `Nama Printer Laporan` (nama hardware printer)
- [ ] Simpan → Verify tersimpan
- [ ] Buat transaksi penjualan → Verify print ke printer penjualan
- [ ] Buat transaksi pembelian → Verify print ke printer laporan

## Keunggulan Implementasi

✅ **No Preview Dialog**: Print langsung tanpa konfirmasi preview
✅ **Auto Printer Selection**: Menggunakan printer yang sudah tersetting
✅ **Fallback System**: Browser print jika QZ Tray tidak tersedia
✅ **Clean UX**: User tidak perlu klik "Cetak" lagi setelah transaksi
✅ **Kembalian Modal**: Display kembalian sebelum print (cash transaction)
✅ **Session Management**: Auto-clear session setelah print
✅ **Printer Settings Integration**: Menggunakan setting dari pengaturan table

## Catatan Teknis

### QZ Tray Configuration:
- File location: `assets/vendor/qz-tray/qz-tray.js`
- Connection: Websocket (localhost:8182 default)
- Printer config: `{ scaleContent: false }`
- Data type: `{ type: 'html', format: 'plain' }`

### Browser Print Fallback:
- Window size: 400x600
- Auto-close: 500ms setelah print
- Redirect: sales.php (clean state)

### Session Variables Used:

**Penjualan:**
- `$_SESSION['last_sale']` - Complete transaction data
- `$_SESSION['username']` - Kasir name
- Fields: receipt_number, total, payment, change, items, date, customer_name, payment_method

**Pembelian:**
- `$_SESSION['last_purchase']` - Complete purchase data
- `$_SESSION['username']` - Admin name
- Fields: no_sj, supplier_id, date, payment_status, notes, items, total

### Settings Table Fields:
- `printer_penjualan` (VARCHAR(10)) - Paper size: "58" or "80"
- `nama_printer_penjualan` (VARCHAR(255)) - Hardware printer name for sales
- `printer_laporan` (VARCHAR(10)) - Paper size: "80" or "A4"
- `nama_printer_laporan` (VARCHAR(255)) - Hardware printer name for reports/purchases
- `nama_toko` - Store name for receipt header
- `alamat_toko` - Store address (multi-line)
- `no_tlp_toko` - Store phone number
- `footer_struk` - Receipt footer message

## File Changes Summary

### Deleted:
- **sales.php**: 105 lines removed (receipt modal + functions)
- **purchases.php**: ~30 lines removed (print button + modal)

### Added:
- **sales.php**: ~150 lines added (hidden receipt DIV + print functions)
- **purchases.php**: ~170 lines added (hidden receipt DIV + print functions)
- **process_purchase.php**: ~10 lines added (session storage + return data)
- **purchases.js**: Modified fetch response handling for autoprint redirect

### Total:
- File size increased untuk purchases (added print functionality)
- File size reduced untuk sales (removed modal overhead)
- Better integration with printer settings for both modules
- Consistent print behavior across all transaction types
