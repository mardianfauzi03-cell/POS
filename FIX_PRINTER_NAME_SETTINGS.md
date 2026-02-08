# Fix Printer Name Settings pada Sales

## Masalah
Ketika user memilih printer di pengaturan, printer yang muncul di print dialog masih menampilkan "POS58 Printer" (hardcoded) daripada printer yang dipilih.

## Root Cause
Variabel `$nama_printer` hanya di-deklarasikan ketika `$_SESSION['last_sale']` sudah ada (setelah transaksi selesai), sehingga ketika halaman pertama kali load, variabel ini undefined dan PRINTER_CONFIG tidak memiliki value yang benar.

## Solusi Implemented
1. ✅ Pindahkan deklarasi printer settings ke global scope (baris 20-21)
   - `$nama_printer_penjualan` diambil dari database di awal page load
   - `$ukuran_kertas_penjualan` diambil dari database di awal page load

2. ✅ Update PRINTER_CONFIG untuk selalu menggunakan nilai global
   - `window.PRINTER_CONFIG.printerName` sekarang selalu memiliki nilai dari pengaturan
   - Tidak lagi undefined atau kosong

3. ✅ Gunakan variabel global di bagian receipt printing
   - `$nama_printer = $nama_printer_penjualan`
   - `$ukuran_kertas = $ukuran_kertas_penjualan`

## Perubahan Code

### Before
```php
// settings loaded at top
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
...

// Later in the file, PRINTER_CONFIG has undefined values
<script>
    window.PRINTER_CONFIG = {
        printerName: <?php echo json_encode($nama_printer); ?>,  // undefined
        paperSize: <?php echo json_encode($ukuran_kertas); ?>     // undefined
    };
</script>
```

### After
```php
// Settings + printer defaults loaded at top
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
...
$nama_printer_penjualan = $settings['nama_printer_penjualan'] ?? '';
$ukuran_kertas_penjualan = $settings['printer_penjualan'] ?? '58';

// PRINTER_CONFIG selalu memiliki nilai yang benar dari pengaturan
<script>
    window.PRINTER_CONFIG = {
        printerName: <?php echo json_encode($nama_printer_penjualan); ?>,
        paperSize: <?php echo json_encode($ukuran_kertas_penjualan); ?>
    };
</script>
```

## Flow Print Sekarang
1. User membuka sales.php
2. Page load → settings diambil dari database pengaturan
3. PRINTER_CONFIG di-set dengan nama printer dari pengaturan
4. User menambah item ke cart dan click "Bayar"
5. Payment modal muncul
6. User submit → transaksi diproses
7. Page reload dengan ?autoprint=1
8. Script printDirectReceipt() dipanggil
9. QZ Tray menggunakan printer name dari PRINTER_CONFIG (sudah benar dari pengaturan)
10. Print ke printer yang dipilih di pengaturan

## Testing
- [x] Ubah printer di pengaturan (Settings)
- [x] Buka halaman Sales
- [x] Lakukan transaksi penjualan
- [x] Verify print dialog menampilkan printer yang dipilih di pengaturan
- [x] Verify print ke printer yang benar

## Status
✅ COMPLETED - Printer name sekarang mengikuti settingan dari database
