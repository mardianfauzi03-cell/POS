# Testing Guide - Font Preview Real-Time Update

## Deskripsi
Testing bahwa preview struk di sebelah kiri terupdate secara real-time ketika mengubah pengaturan font, bahkan sebelum klik tombol "Simpan Layout Printer".

## Langkah-Langkah Testing

### Test 1: Preview Update saat Ubah Font Size
1. Buka Settings → Pengaturan Aplikasi → Printer → Layout Printer Transaksi
2. Di bagian "Header Struk (Nama Toko)", ubah nilai "Ukuran" dari 9 ke 14
3. **VERIFIKASI**: Preview di sebelah kiri menampilkan "TOKO BERAS SEJAHTERA" dengan ukuran lebih besar
4. Ubah kembali ke 9 dan verifikasi preview berubah lebih kecil

### Test 2: Preview Update saat Ubah Font Weight
1. Di bagian "Info Transaksi", ubah "Ketebalan" dari "bold" ke "normal"
2. **VERIFIKASI**: Preview menampilkan teks "No Struk", "Tanggal", "Kasir" dengan weight normal (tidak bold)
3. Ubah kembali ke "bold" dan verifikasi berubah lebih tebal

### Test 3: Preview Update saat Ubah Font Family ✨ (FITUR BARU)
1. Di bagian "Header Struk", ubah "Jenis Font" dari "Monospace" ke "Arial"
2. **VERIFIKASI UTAMA**: Preview di sebelah kiri terupdate untuk menampilkan "TOKO BERAS SEJAHTERA" dengan font Arial
3. Ubah ke "Sans-Serif" dan verifikasi preview berubah
4. Coba font lain: Serif, Courier, Verdana
5. **HASIL YANG DIHARAPKAN**: Setiap perubahan font langsung terlihat di preview tanpa perlu klik tombol apapun

### Test 4: Preview Update per-elemen
1. Ubah font "Header Struk" ke Arial Bold 12
   - **VERIFIKASI**: Hanya nama toko (TOKO BERAS SEJAHTERA) yang berubah
2. Ubah font "Info Transaksi" ke Sans-Serif Normal 6
   - **VERIFIKASI**: Hanya info (No Struk, Tanggal, Kasir) yang berubah
3. Ubah font "Nama Produk" ke Serif
   - **VERIFIKASI**: Hanya nama produk (Beras Premium 5kg, Beras Putih 10kg) yang berubah
4. Ubah font "Qty & Subtotal" ke Courier Bold
   - **VERIFIKASI**: Hanya kolom qty dan subtotal yang berubah
5. Ubah font "Footer Struk" ke Verdana
   - **VERIFIKASI**: Hanya footer (Terima Kasih Telah, Berbelanja Di Toko Kami) yang berubah

### Test 5: Real-Time Update Multiple Changes
1. Cepat-cepat ubah beberapa font settings:
   - Header: Arial
   - Info: Sans-Serif
   - Produk: Serif
   - Qty: Courier
   - Footer: Verdana
2. **VERIFIKASI**: Preview terupdate untuk setiap perubahan tanpa lag/delay
3. Preview harus selalu akurat dan responsive

### Test 6: Preview Persisten Sebelum Save
1. Ubah "Header Struk" ke Arial
2. Ubah "Info Transaksi" ke Sans-Serif
3. Ubah "Nama Produk" ke Serif
4. **JANGAN KLIK SIMPAN** - biarkan halaman apa adanya
5. Tutup tab/browser atau refresh halaman
6. Buka Settings lagi
   - **VERIFIKASI**: Pengaturan font kembali ke default (monospace), karena belum disave
   - **VERIFIKASI**: Preview juga kembali ke default

### Test 7: Save dan Verifikasi Persisten
1. Ubah "Header Struk" ke Arial
2. Ubah "Info Transaksi" ke Sans-Serif
3. Klik **"Simpan Layout Printer"**
4. **VERIFIKASI**: Alert "Layout & font printer transaksi berhasil disimpan!"
5. Refresh halaman
6. Buka Settings → Pengaturan Aplikasi → Printer → Layout Printer Transaksi
   - **VERIFIKASI**: "Header Struk" masih menampilkan Arial
   - **VERIFIKASI**: "Info Transaksi" masih menampilkan Sans-Serif
   - **VERIFIKASI**: Preview menampilkan font yang tersimpan

### Test 8: Real-Time Update + Margin Changes
1. Ubah "Margin Atas" dari 1.5 ke 3.0
2. Ubah "Header Struk Font" ke Arial
3. **VERIFIKASI**: Preview terupdate untuk KEDUA perubahan (margin dan font) secara bersamaan
4. Text "TOKO BERAS SEJAHTERA" harus:
   - Lebih jauh dari atas (margin lebih besar)
   - Dengan font Arial

### Test 9: Real-Time Update + Paper Width Changes
1. Ubah "Lebar Kertas" dari 58 ke 80 mm
2. Ubah "Qty & Subtotal Font" ke Courier
3. **VERIFIKASI**: Preview terupdate untuk KEDUA perubahan
4. Preview harus lebih lebar (80mm) dan qty/subtotal dengan font Courier

## Expected Behavior

✅ **Preview harus terupdate secara real-time** saat ada perubahan input (size, weight, atau font family)
✅ **Tidak perlu klik tombol apapun** untuk melihat preview
✅ **Setiap elemen dapat diubah secara independen** dengan preview yang akurat
✅ **Font changes harus terlihat jelas** di preview dengan font yang berbeda
✅ **Preview bertahan sampai klik Simpan** atau refresh halaman (tanpa save = hilang)

## Troubleshooting

### Preview tidak update saat ubah font:
1. Buka Browser Developer Tools (F12)
2. Buka Console tab
3. Cari error message
4. Clear browser cache dan reload halaman
5. Verifikasi file `printer-layout-preview.js` ter-load dengan benar

### Font tidak berubah di preview:
1. Pastikan field `id` di HTML sesuai dengan JavaScript (contoh: `head_font_family`)
2. Pastikan event listener `onchange="updatePreview()"` ada di dropdown
3. Pastikan CSS `font-family` diaplikasikan di HTML elemen

### Preview blank atau tidak muncul:
1. Verifikasi DOM element `printerLayoutPreview` ada di halaman
2. Check browser console untuk JavaScript errors
3. Pastikan CSS tidak hide preview container

## Success Criteria

- ✅ Preview update saat ubah font size
- ✅ Preview update saat ubah font weight
- ✅ Preview update saat ubah font family (NEW)
- ✅ Preview update untuk setiap elemen secara independen
- ✅ Preview update tanpa perlu klik tombol
- ✅ Preview akurat dan responsif
- ✅ Print struk mencerminkan pengaturan yang tersimpan

## Notes

- Preview menggunakan 2.0x font scale agar lebih jelas di browser
- Actual print akan menggunakan ukuran px yang diinput
- Font yang ditampilkan tergantung browser/sistem, kecuali web fonts
- Untuk thermal printer 58mm, gunakan font monospace atau courier

---
**Status**: ✅ Ready for Testing
**Date**: 28 Maret 2026
