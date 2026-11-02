# Font Settings Implementation - POS Toko Beras

## Ringkasan Fitur
Fitur pengaturan jenis font untuk struk transaksi penjualan telah ditambahkan. Admin dapat memilih jenis font yang berbeda untuk setiap elemen struk tanpa perlu edit kode.

## File yang Diubah

### 1. Database Migration
**File:** `app/root-php/migrate_add_printer_layout.php`
- Ditambahkan kolom untuk menyimpan pilihan font family:
  - `head_font_family` - Font untuk header/judul struk
  - `footer_font_family` - Font untuk footer struk
  - `info_font_family` - Font untuk info transaksi (No, Tanggal, Kasir)
  - `product_font_family` - Font untuk nama produk
  - `qty_font_family` - Font untuk qty dan subtotal

### 2. Configuration
**File:** `config/printers/transaction_layout.php`
- Ditambahkan fungsi `validateFontFamily()` untuk validasi pilihan font
- Update `getTransactionPrinterLayout()` untuk include font family settings
- Daftar font yang tersedia:
  - `monospace` (Default)
  - `sans-serif`
  - `serif`
  - `courier`
  - `arial`
  - `verdana`

### 3. Form Settings
**File:** `modules/settings/settings.php`
- Ditambahkan dropdown untuk memilih font family di setiap section:
  - Tab "Pengaturan Printer" → Sub-tab "Layout Printer Transaksi"
  - Layout diubah dari 2 kolom (size + weight) menjadi 3 kolom (size + weight + font family)

Elemen yang bisa dikustomisasi:
- Header Struk (Nama Toko)
- Info Transaksi (No, Tanggal, Kasir)
- Nama Produk
- Qty & Subtotal
- Footer Struk

### 4. Backend Processing
**File:** `app/root-php/process_app_settings.php`
- Update form input detection untuk include font family fields
- Extract dan validasi input font family
- Update SQL query untuk menyimpan semua font family settings ke database

### 5. Frontend Preview
**File:** `assets/js/printer-layout-preview.js`
- Update `generateSampleReceipt()` untuk apply font family ke setiap elemen
- Update event listeners untuk include font family dropdown changes
- Live preview menampilkan perubahan font secara real-time

## Cara Menggunakan

### Untuk Admin:
1. Login ke aplikasi dengan akun admin
2. Buka **Settings → Pengaturan Aplikasi → Printer → Layout Printer Transaksi**
3. Pada bagian "Pengaturan Font Struk", setiap elemen memiliki 3 pilihan:
   - **Ukuran (px)** - Ukuran font dalam pixel
   - **Ketebalan** - Normal atau Bold
   - **Jenis Font** - Pilih dari dropdown (Monospace, Sans-Serif, Serif, Courier, Arial, Verdana)
4. Klik tombol "Simpan Layout Printer" untuk menyimpan perubahan
5. Preview struk akan terupdate secara real-time di sisi kiri

### Contoh Scenario:
- Jika ingin header struk lebih eye-catching dengan font Arial Bold 12px:
  - Header Struk → Ukuran: 12, Ketebalan: Bold, Jenis Font: Arial
  - Klik Simpan

## Database Schema

Kolom baru di tabel `pengaturan`:
```sql
head_font_family VARCHAR(50) DEFAULT 'monospace'
footer_font_family VARCHAR(50) DEFAULT 'monospace'
info_font_family VARCHAR(50) DEFAULT 'monospace'
product_font_family VARCHAR(50) DEFAULT 'monospace'
qty_font_family VARCHAR(50) DEFAULT 'monospace'
```

## Validasi

Semua input font family divalidasi di backend:
- Hanya menerima nilai yang terdaftar
- Default fallback ke 'monospace' jika input tidak valid
- Daftar font yang diizinkan: `monospace`, `sans-serif`, `serif`, `courier`, `courier new`, `arial`, `times new roman`, `verdana`, `georgia`

## Testing Checklist

- [ ] Login sebagai admin
- [ ] Buka Settings → Pengaturan Aplikasi
- [ ] Klik tab "Printer"
- [ ] Klik sub-tab "Layout Printer Transaksi"
- [ ] Verifikasi semua dropdown jenis font muncul dengan benar
- [ ] Preview struk menampilkan perubahan font secara real-time
- [ ] Ubah font untuk Header Struk (contoh: Arial)
- [ ] Ubah font untuk Info Transaksi (contoh: Sans-Serif)
- [ ] Ubah font untuk Nama Produk (contoh: Serif)
- [ ] Ubah font untuk Qty & Subtotal (contoh: Courier)
- [ ] Ubah font untuk Footer Struk (contoh: Verdana)
- [ ] Klik "Simpan Layout Printer"
- [ ] Verifikasi alert "Layout & font printer transaksi berhasil disimpan!"
- [ ] Refresh halaman
- [ ] Verifikasi pilihan font tersimpan dan ditampilkan kembali
- [ ] Buat transaksi penjualan baru
- [ ] Print struk
- [ ] Verifikasi font yang dipilih diterapkan pada struk yang tercetak

## Catatan Teknis

1. **Preview vs Print**: Preview di settings menggunakan zoom 2.0x agar lebih terlihat di browser. Ukuran aktual di printer akan sesuai dengan px yang diinput.

2. **Font System**: Font yang ditampilkan menggunakan CSS `font-family` property. Font yang tersedia tergantung pada sistem operasi printer/browser, kecuali untuk web fonts yang di-load secara eksplisit.

3. **Default Values**: Semua elemen default ke 'monospace' karena paling sesuai untuk struk thermal printer 58mm.

4. **Compatibility**: Fitur kompatibel dengan semua browser modern dan printer thermal standar.

## Troubleshooting

**Jika dropdown font tidak muncul:**
- Clear browser cache
- Refresh halaman
- Pastikan JavaScript printer-layout-preview.js ter-load dengan benar

**Jika font tidak berubah saat print:**
- Verifikasi pengaturan sudah disimpan (cek database)
- Pastikan browser support font yang dipilih
- Test dengan font monospace terlebih dahulu

**Jika font tidak sesuai harapan:**
- Preview menunjukkan representasi akurat
- Beberapa printer thermal mungkin hanya mendukung monospace
- Pertimbangkan untuk menggunakan font monospace/courier untuk thermal printer 58mm

## Fitur Masa Depan

Possible enhancements:
- Web fonts custom upload
- Font preview dalam dropdown
- Per-transaksi font override
- Print template selection berdasarkan jenis font
- QR code dan barcode dengan font khusus

---
**Last Updated:** 28 Maret 2026
