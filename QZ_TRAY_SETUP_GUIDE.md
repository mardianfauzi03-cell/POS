# QZ Tray Setup & Troubleshooting Guide

## 📋 Apa itu QZ Tray?

QZ Tray adalah software yang memungkinkan aplikasi web untuk **print langsung** ke printer thermal/receipt printer **tanpa** dialog print browser.

**Tanpa QZ Tray:**
- User harus klik "OK" di dialog print browser setiap kali
- Tidak bisa auto-print

**Dengan QZ Tray:**
- Print langsung otomatis ke printer thermal
- Tidak perlu klik dialog
- Cocok untuk kasir/POS

---

## 🔧 Cara Install QZ Tray

### 1. Download QZ Tray
- **Official Website:** https://qz.io/download/
- **Direct Download:** https://github.com/qzind/tray/releases
- Pilih versi untuk OS Anda:
  - Windows: `qz-tray-x.x.x.exe`
  - Mac: `qz-tray-x.x.x.pkg`
  - Linux: `qz-tray-x.x.x.run`

### 2. Install
- Double-click installer
- Follow wizard (Next → Next → Install)
- QZ Tray akan auto-start setelah install

### 3. Verify Installation
- Setelah install, icon QZ Tray akan muncul di **System Tray** (kanan bawah taskbar)
- Icon: 🖨️ (printer kecil)
- Right-click icon → pilih **"Open"** untuk test

---

## ✅ Cara Menggunakan di POS Beras

### Setup Pertama Kali:

1. **Install QZ Tray** (lihat di atas)

2. **Jalankan QZ Tray**
   - Windows: Start Menu → QZ Tray
   - Atau: Auto-start saat boot (default)

3. **Setting Printer di POS**
   - Login sebagai **Admin**
   - Menu: **Pengaturan** → **Pengaturan Umum**
   - Scroll ke bagian **"Pengaturan Printer Laporan"**
   - Pilih nama printer thermal Anda (contoh: "POS-80", "Epson TM-T20")
   - Klik **Simpan**

4. **Test Print**
   - Buka menu **Pembelian** atau **Penjualan**
   - Klik tombol **Print** pada salah satu transaksi
   - Jika QZ Tray aktif, printer akan langsung cetak
   - Jika QZ Tray tidak aktif, akan muncul browser print dialog

---

## 🐛 Troubleshooting Error Console

### Error: "QZ Tray gagal: The current connection attempt has not returned yet"

**Penyebab:** QZ Tray software **tidak running**

**Solusi:**
1. Buka QZ Tray application:
   - Windows: Start Menu → QZ Tray
   - Mac: Applications → QZ Tray
   - Linux: Jalankan `qz-tray`

2. Pastikan icon QZ Tray muncul di system tray (kanan bawah)

3. Refresh halaman browser (F5)

4. Test print lagi

---

### Error: "NS_ERROR_CONNECTION_REFUSED" (Firefox)

**Penyebab:** QZ Tray tidak berjalan atau port di-block

**Solusi:**
1. Jalankan QZ Tray
2. Check firewall tidak block port: **8182, 8283, 8384, 8485**
3. Right-click icon QZ Tray → **Advanced** → pastikan websocket enabled

---

### Error: "Gagal mencetak. Pastikan QZ Tray aktif"

**Penyebab:** Printer tidak tersedia atau nama printer salah

**Solusi:**
1. Pastikan printer thermal sudah **ON** dan terkoneksi
2. Buka **Pengaturan** di POS → cek nama printer
3. Pastikan nama printer **sama persis** dengan nama di Control Panel → Devices & Printers
4. Test print dari Windows (bukan dari POS) dulu

---

## 🔄 Fallback Mode (Tanpa QZ Tray)

Aplikasi POS Beras **tetap bisa print** meskipun QZ Tray tidak terinstall:

### Mode Fallback:
- Menggunakan **browser print dialog**
- User harus klik "Print" manual
- Tidak otomatis ke printer thermal

### Cara Kerja Fallback:
1. User klik tombol "Print" di POS
2. Sistem deteksi QZ Tray tidak aktif
3. Muncul dialog konfirmasi: "QZ Tray tidak aktif. Gunakan browser print?"
4. Jika user klik OK → buka print preview browser
5. User pilih printer → klik Print

**Kelebihan:**
- ✅ Tetap bisa print meskipun QZ Tray error
- ✅ Tidak perlu install software tambahan
- ✅ Universal (bisa di semua OS)

**Kekurangan:**
- ❌ Harus klik manual setiap print
- ❌ Tidak cocok untuk kasir yang sibuk

---

## 📊 Console Errors (Aman Diabaikan)

### Error CSS dari Bootstrap/FontAwesome:
```
Properti '-moz-column-gap' tidak diketahui
Pseudo-class '-moz-focus-inner' tidak diketahui
```

**Status:** ✅ **AMAN DIABAIKAN**

**Alasan:**
- Ini adalah **vendor prefixes** untuk browser lama (Firefox < 50)
- Browser modern sudah tidak pakai prefix `-moz-`
- Bootstrap/FontAwesome sengaja include untuk compatibility
- **Tidak mempengaruhi functionality**

---

### Warning Font "Glyph bbox was incorrect":
```
downloadable font: Glyph bbox was incorrect (glyph ids 2 3 5...)
```

**Status:** ✅ **AMAN DIABAIKAN**

**Alasan:**
- Warning tentang bounding box font FontAwesome
- Hanya informational warning dari Firefox
- Icons tetap tampil normal
- **Tidak mempengaruhi tampilan**

---

### Error Source Map 404:
```
Error: request failed with status 404
URL Peta Sumber: /sm/62372538c5623d4493194b5bf9692e32d43395b021eec9b158e187d9f3676f19.map
```

**Status:** ✅ **AMAN DIABAIKAN**

**Alasan:**
- Source map untuk debugging (development only)
- File `.map` tidak disertakan dalam production build
- **Tidak mempengaruhi functionality**
- Hanya berguna untuk developer saat debug

---

## 🎯 Kesimpulan

### Error yang HARUS diperbaiki:
- ❌ QZ Tray connection refused → **Install & jalankan QZ Tray**
- ❌ Printer not found → **Check nama printer di Pengaturan**

### Error yang AMAN diabaikan:
- ✅ CSS vendor prefixes (`-moz-*`, `-webkit-*`)
- ✅ Font glyph bbox warnings
- ✅ Source map 404 errors

### Mode Operasi:

| Mode | QZ Tray Status | Print Method | Auto Print |
|------|---------------|--------------|------------|
| **Direct Print** | ✅ Running | Direct to printer | ✅ Yes |
| **Fallback** | ❌ Not running | Browser dialog | ❌ No (manual) |

---

## 📞 Support

Jika masih ada masalah:
1. Restart QZ Tray application
2. Restart browser
3. Check firewall/antivirus tidak block QZ Tray
4. Test printer dari Windows Control Panel dulu
5. Verify printer name di Pengaturan POS sama dengan Windows

**QZ Tray Official Docs:** https://qz.io/wiki/

