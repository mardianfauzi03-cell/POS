# Dokumentasi: Pengaturan Printer Kecil-Besar dengan Tes Print

## Ringkasan Fitur
Fitur ini memungkinkan admin untuk:
1. Memilih printer kecil (58mm) dan printer besar (A4) yang tersedia di sistem
2. Mengatur dokumen mana saja yang akan dicetak ke printer kecil vs printer besar
3. Menjalankan tes cetak untuk memverifikasi konfigurasi printer

## Lokasi Pengaturan
- **Menu**: Pengaturan → Pengaturan Aplikasi → Tab "Pengaturan Printer"
- **Akses**: Admin saja

## Komponen Sistem

### 1. Database Schema
Kolom baru di tabel `pengaturan`:
- `nama_printer_kecil` - Nama printer thermal kecil (58mm)
- `nama_printer_besar` - Nama printer besar (A4/80mm)
- `printer_struk_type` - Tipe printer untuk struk penjualan (small/large)
- `printer_pembelian_type` - Tipe printer untuk struk pembelian (small/large)
- `printer_laporan_type` - Tipe printer untuk laporan penjualan (small/large)
- `printer_retur_type` - Tipe printer untuk struk retur (small/large)
- `printer_hutang_type` - Tipe printer untuk laporan hutang (small/large)
- `printer_pulang_type` - Tipe printer untuk pengiriman pulang (small/large)

### 2. File-File yang Dimodifikasi

#### a. `process_app_settings.php`
- Menambahkan kolom printer ke tabel jika belum ada
- Memproses input checkbox dari form pengaturan printer
- Menyimpan pilihan printer untuk setiap jenis dokumen

#### b. `modules/settings/settings.php`
- Menampilkan form dengan:
  - Dropdown untuk memilih nama printer kecil dan besar
  - Radio buttons untuk memilih tipe printer per dokumen
  - Tombol "Tes Print"
- JavaScript untuk:
  - Memuat daftar printer yang tersedia
  - Menampilkan dialog pemilihan printer untuk tes cetak
  - Mengirim request tes print ke API

### 3. File-File Baru

#### a. `api/test_print.php`
Endpoint untuk menangani permintaan tes cetak:
- Menerima `printer_name` dan `printer_type` (small/large)
- Menghasilkan konten tes cetak yang sesuai
- Menyimpan konten ke session dan mengembalikan URL preview

#### b. `modules/settings/test_print_preview.php`
Halaman preview tes cetak:
- Menampilkan konten tes cetak dalam format monospace
- Menyediakan tombol "Cetak" untuk mengirim ke printer
- Dapat di-print langsung menggunakan `window.print()`

## Cara Menggunakan

### Setup Awal
1. Akses **Pengaturan** → **Pengaturan Aplikasi** → **Pengaturan Printer**
2. Di bagian "Data Printer":
   - Pilih printer kecil di dropdown "Nama Printer Kecil (58mm)"
   - Pilih printer besar di dropdown "Nama Printer Besar (A4/80mm)"
3. Di bagian "Pilihan Cetak per Dokumen":
   - Untuk setiap jenis dokumen, pilih apakah akan dicetak ke printer kecil atau besar
   - Pilihan default:
     - Struk Penjualan: Printer Kecil
     - Struk Pembelian: Printer Kecil
     - Struk Retur: Printer Kecil
     - Laporan Hutang: Printer Besar
     - Pengiriman Pulang: Printer Besar
     - Laporan Penjualan: Printer Besar
4. Klik tombol **"Simpan Pengaturan Printer"**

### Tes Cetak
1. Setelah setup, klik tombol **"Tes Print"**
2. Jika hanya satu printer yang dikonfigurasi, tes cetak akan langsung berjalan
3. Jika dua printer dikonfigurasi, sistem akan menanyakan printer mana yang ingin ditest
4. Preview tes cetak akan terbuka di jendela baru
5. Klik **"Cetak"** di preview window untuk mengirim ke printer
6. Atau gunakan `Ctrl+P` untuk membuka dialog print browser

## Tipe Konten Tes Cetak

### Printer Kecil (Small)
Konten format 58mm thermal printer:
- Sederhana dan ringkas
- Font monospace
- Lebar format sesuai 58mm

### Printer Besar (Large)
Konten format A4/80mm printer:
- Format laporan yang lebih detail
- Kolom-kolom terstruktur
- Cocok untuk laporan penjualan

## Integrasi dengan Modul Lain

Pengaturan printer ini nantinya akan digunakan oleh:
- **Sales Module** - Untuk cetak struk penjualan
- **Purchase Module** - Untuk cetak struk pembelian
- **Reports Module** - Untuk cetak berbagai laporan
- **Return Module** - Untuk cetak struk retur
- **Delivery Module** - Untuk cetak pengiriman

### Cara Mengambil Pengaturan Printer
```php
// Di setiap modul yang perlu cetak, ambil settings:
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc();

// Tentukan printer berdasarkan jenis dokumen
$printer_name = '';
if ($settings['printer_struk_type'] === 'small') {
    $printer_name = $settings['nama_printer_kecil'];
} else {
    $printer_name = $settings['nama_printer_besar'];
}
```

## Troubleshooting

### Daftar Printer Kosong
- Sistem akan menggunakan fallback daftar printer standar
- Pastikan minimal satu printer terinstall di sistem Windows

### Tes Cetak Tidak Muncul
- Periksa browser console untuk error messages
- Verifikasi bahwa `api/test_print.php` dapat diakses
- Pastikan session sedang aktif

### Preview Tidak Terbuka
- Periksa pengaturan pop-up blocker browser
- Pastikan folder `modules/settings/` dapat diakses
- Verifikasi file `test_print_preview.php` ada

## Catatan Teknis

- Semua operasi menggunakan prepared statements untuk keamanan
- Tes print content disimpan di session, bukan database
- Kompatibel dengan QZ Tray untuk printer thermal (jika diaktifkan)
- Format monospace memastikan alignment sempurna pada thermal printer

## Changelog

### v1.0 (Current)
- Implementasi awal sistem printer kecil-besar
- Tambah fitur tes print
- Support 6 tipe dokumen berbeda

---

**Terakhir Diupdate**: 2026-02-09
