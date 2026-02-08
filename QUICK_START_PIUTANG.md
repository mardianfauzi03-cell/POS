# Quick Start - Fitur Pembayaran Piutang

## 🚀 Cara Menggunakan

### Transaksi Piutang dengan Customer Baru

**Step 1: Buka Menu Penjualan**
```
Dashboard → Penjualan
```

**Step 2: Tambah Item ke Cart**
```
Cari produk → Pilih satuan → Tentukan qty
```

**Step 3: Click Tombol Bayar**
```
Klik tombol "Bayar" di bawah cart
Modal pembayaran akan muncul
```

**Step 4: Ubah Metode ke Piutang**
```
Dropdown "Metode Pembayaran"
Pilih: Piutang

Hasil:
- Nama Customer: ⚠️ WAJIB (tanda * merah muncul)
- Jumlah Bayar: DISEMBUNYIKAN
- Kembalian: DISEMBUNYIKAN
```

**Step 5: Isi Nama Customer**
```
Ketik nama pelanggan (minimal 3 karakter)

Jika customer sudah ada:
→ Autocomplete akan suggest nama

Jika customer BARU:
→ Tetap ketik nama baru
→ Sistem akan auto-insert saat submit
```

**Step 6: Submit Transaksi**
```
Click "Selesai & Print"

Sistem akan:
✅ Cek apakah customer ada di database
✅ Jika tidak ada, insert customer baru
✅ Simpan transaksi dengan metode_pembayaran = 'piutang'
✅ Print receipt
```

---

## 💡 Tips

### ✅ DO
- ✅ Ketik nama customer yang jelas dan lengkap
- ✅ Gunakan metode Piutang untuk penjualan cicilan/kredit
- ✅ Ketik minimal 3 karakter untuk autocomplete bekerja
- ✅ Select dari autocomplete jika customer sudah ada

### ❌ DON'T
- ❌ Jangan biarkan Nama Customer kosong untuk metode Piutang
- ❌ Jangan mengetik nama customer < 3 karakter
- ❌ Jangan change metode pembayaran setelah input customer

---

## 📊 Contoh Scenario

### Scenario 1: Penjualan Tunai (Normal)
```
1. Tambah item
2. Click Bayar
3. Metode: Tunai (default)
4. Isi Jumlah Bayar: Rp 553.500
5. Sistem hitung kembalian otomatis
6. Click Selesai & Print
```

### Scenario 2: Penjualan Piutang - Customer Baru
```
1. Tambah item
2. Click Bayar
3. Ubah metode ke Piutang
4. Ketik nama: "Toko Kelontong Jaya"
   → Tidak ada hasil autocomplete
5. Click Selesai & Print
6. Hasil:
   ✅ Customer "Toko Kelontong Jaya" auto-insert ke pelanggan
   ✅ Transaksi tersimpan sebagai piutang
   ✅ Receipt di-print
```

### Scenario 3: Penjualan Piutang - Customer Existing
```
1. Tambah item
2. Click Bayar
3. Ubah metode ke Piutang
4. Ketik nama: "Toko"
   → Autocomplete muncul:
   - Toko Kelontong Jaya (081234567890)
   - Toko Emas Maju (082345678901)
5. Select "Toko Kelontong Jaya"
6. Click Selesai & Print
7. Transaksi tersimpan untuk customer yang existing
```

---

## ❓ FAQ

**Q: Bagaimana jika customer sudah ada tapi dengan nama berbeda?**
A: Pastikan mengetik nama yang sama persis atau select dari autocomplete yang muncul.

**Q: Bisa ganti metode pembayaran setelah isi customer?**
A: Bisa, tapi rekomendasi untuk tentukan metode dulu sebelum isi customer.

**Q: Customer baru yang di-insert bisa diedit di menu Pelanggan?**
A: Ya, bisa diedit di Menu Pelanggan dengan tambah info seperti telepon, alamat, dll.

**Q: Apakah transaksi piutang bisa di-track?**
A: Ya, di laporan penjualan akan terlihat kolom metode_pembayaran = 'piutang'.

**Q: Bagaimana jika typo saat ketik nama customer baru?**
A: Customer akan tersimpan dengan nama yang typo. Bisa diedit di menu Pelanggan.

---

## ⚠️ Penting

- Fitur auto-insert customer hanya bekerja untuk metode **PIUTANG**
- Customer lain (Tunai/Transfer/Debit/Kredit) tidak auto-insert
- Nama customer untuk metode lain tetap optional
- Validasi hanya untuk metode Piutang

---

**Dokumentasi dibuat**: 2026-02-04
