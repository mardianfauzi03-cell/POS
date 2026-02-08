# Quick Testing Guide - Menu Penjualan

## 🚀 Cara Cepat Test Semua Fitur

### 1. Buka Halaman Penjualan
```
http://localhost/pos%20beras/modules/sales/sales.php
```

### 2. Buka Browser Console (F12)
Klik tab **Console** untuk lihat log debug

---

## ✅ Test Checklist

### A. Product Search
- [ ] Di input "Cari Produk..." ketik nama produk (misal: "beras")
- [ ] Lihat di dropdown hasil search dengan nama + harga + stok
- [ ] Klik salah satu produk → masuk ke cart
- [ ] Console log: "Found X results" muncul

**Expected:**
```
🔍 Searching for: beras
Found 3 results
Item: Beras Medium (BR002) - Rp 30000 | Stok: 50
```

---

### B. Cart Display
- [ ] Setelah tambah produk, table cart berisi:
  - Kode produk
  - Nama produk
  - Harga (format Rp X,XXX)
  - Quantity dengan +/- button
  - Diskon (Rp 0)
  - Subtotal (format Rp X,XXX)
  - Tombol Hapus (X)

- [ ] Footer menampilkan:
  - Subtotal: Rp XXX
  - Total: Rp XXX
  - Tombol "Bayar" (hijau)

**Expected:**
- Subtotal dan Total muncul dengan format Rupiah benar
- Total update otomatis saat ubah qty

---

### C. Quantity Control
- [ ] Klik button **+** → qty naik 1
- [ ] Klik button **-** → qty turun 1
- [ ] Ketik angka langsung di input qty → qty berubah
- [ ] Press Enter di qty input → qty update
- [ ] Alert "Stok tidak cukup" jika melampaui stok

**Expected:**
```
Item: Beras Medium, Price: 30000, Qty: 2, Subtotal: 60000
```

---

### D. Payment Modal (Rounding Test)
- [ ] Klik tombol **Bayar** → modal terbuka
- [ ] Lihat "Total Pembayaran" field dan "Kembalian" display
- [ ] Total HARUS sudah ter-round ke 1000 terdekat!

**Test Cases:**
1. Total Rp 15,234 → Modal tampil Rp 15,000 ✅
2. Total Rp 15,567 → Modal tampil Rp 16,000 ✅
3. Total Rp 50,000 → Modal tampil Rp 50,000 ✅

**Console log expected:**
```
bayar() called
Cart items: 2
Total calculated: 15234
Rounded total: 15000
Formatted total: Rp 15.000
Modal elements found: true true
Payment modal shown
```

---

### E. Cash Payment Flow
1. Pastikan "Tunai" radio button selected
2. Input jumlah pembayaran di field "Jumlah Bayar"
3. Lihat "Kembalian" calculate otomatis
4. Kembalian text color:
   - 🔴 Merah jika kurang bayar
   - 🟢 Hijau jika ada kembalian

**Test Case:**
- Total: Rp 15,000
- Input: 20,000
- Kembalian harus: Rp 5,000 (hijau)

**Console log:**
```
submitPayment() called
Total: 15234 | Rounded: 15000 | Method: cash
```

---

### F. Piutang (Debt) Payment
1. Klik radio button **Piutang**
2. Field "Jumlah Bayar" hilang, field customer name muncul
3. Input atau pilih nama customer dari autocomplete
4. Input jatuh tempo (days)
5. (Optional) Input catatan
6. Klik "Selesai & Print"

**Expected:**
- Field "Jumlah Bayar" hidden
- Field piutang (customer, jatuh tempo, catatan) visible
- "Kembalian" berubah text "Piutang" warna orange

---

### G. Clear Cart
- [ ] Klik tombol **Clear** → cart kosong
- [ ] Alert confirm muncul
- [ ] Setelah confirm, cart table muncul pesan "Keranjang kosong"
- [ ] localStorage dihapus (cek di DevTools → Application → localStorage)

---

### H. Delete Item
- [ ] Klik tombol **Hapus** di salah satu item
- [ ] Modal konfirmasi muncul dengan nama item
- [ ] Klik "Hapus" → item dihapus dari cart
- [ ] Total update otomatis

---

## 🔍 Debug Guide

### Console Errors yang TIDAK boleh muncul:
- ❌ "Uncaught ReferenceError: cart is not defined"
- ❌ "Uncaught ReferenceError: dataBarang is not defined"
- ❌ "Uncaught SyntaxError: invalid range in character class"
- ❌ "formatRupiah is not a function"
- ❌ "calculateTotal is not a function"

### Console Logs yang HARUS muncul:
- ✅ "SALES PAGE LOADED"
- ✅ "Products loaded: X items" (dari loadProducts())
- ✅ "Cart restored from localStorage" atau "Cart is empty"
- ✅ Ketika ketik di search: "Searching for: ..."
- ✅ Ketika klik produk: "Added new item to cart"
- ✅ Ketika klik Bayar: "bayar() called" dan "Rounded total: ..."

---

## 📱 Mobile Testing

- [ ] Buka di mobile browser
- [ ] Layout responsive (stack vertical)
- [ ] Touch events bekerja (tap produk, tap button)
- [ ] Keyboard numeric muncul untuk input qty/payment

---

## 🖨️ Print Testing (Optional)

- [ ] Klik "Selesai & Print" setelah payment → print preview muncul
- [ ] Struk format 58mm (thermal printer width)
- [ ] Data transaksi lengkap: tanggal, item, total, kembalian
- [ ] Print atau cancel

---

## 📋 Transaction Success

Setelah klik "Selesai & Print":
1. Modal payment close
2. Alert "Transaksi berhasil" muncul
3. Redirect ke halaman penjualan baru (cart kosong)
4. localStorage dihapus untuk hari itu

---

## 🐛 If Something is Wrong

**Masalah: Produk tidak muncul di search**
- Cek console: apakah "Products loaded" log muncul?
- Cek Network tab: apakah `get_products.php` return JSON valid?
- Cek Database: apakah ada produk di tabel `produk`?

**Masalah: Total NaN atau tidak muncul**
- Cek console: apakah "Total calculated: ..." muncul?
- Cek cart data: buka DevTools → Application → localStorage
- Verify `window.cart` ada dan bukan array kosong

**Masalah: Rounding tidak jalan**
- Cek modal: apakah "Rounded total: ..." muncul di console?
- Manual check: Total 15,234 harus jadi 15,000 di modal
- Cek syntax: `Math.round(total / 1000) * 1000` di payment.js

**Masalah: Modal tidak muncul**
- Cek console error
- Verify Bootstrap bundle loaded (check Network tab)
- Confirm element ID ada di HTML: `id="paymentModal"`

---

## 🎯 Final Checklist

- [ ] Tidak ada error di console
- [ ] Product search bekerja
- [ ] Cart display dengan Rupiah format benar
- [ ] Total calculate dan update otomatis
- [ ] Rounding bekerja (test 3-4 total numbers)
- [ ] Cash payment calculate kembalian
- [ ] Piutang mode hide payment amount field
- [ ] Clear cart dan delete item bekerja
- [ ] localStorage save/restore kerja

**Jika semua ✅ = READY FOR PRODUCTION!**
