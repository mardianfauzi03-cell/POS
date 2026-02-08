# PANDUAN PIUTANG DENGAN AUTOCOMPLETE CUSTOMER

## 🎯 Fitur Baru: Autocomplete Customer untuk Piutang

Sekarang ketika Anda memilih metode pembayaran **PIUTANG**, sistem akan:
1. ✅ Meminta Anda mengisi NAMA CUSTOMER (wajib)
2. ✅ Menampilkan autocomplete ketika Anda mengetik
3. ✅ Memudahkan pencarian customer dari database

---

## 📋 Langkah-Langkah Penggunaan

### **Step 1: Klik Tombol "Bayar"**
```
┌─────────────────────────────────────────┐
│  Keranjang Belanja                      │
│  ├─ Beras Putih - 10 kg - Rp 150.000   │
│  ├─ Gula Putih - 5 kg - Rp 75.000      │
│  └─ Total: Rp 225.000                  │
│                                         │
│                      [Bayar] ← Click!   │
└─────────────────────────────────────────┘
```

### **Step 2: Modal Pembayaran Muncul**
```
┌─────────────────────────────────────────┐
│  Pembayaran                        X    │
├─────────────────────────────────────────┤
│                                         │
│  Nama Customer                          │
│  [Ketik nama customer...              ]│
│  ℹ️ Ketik untuk mencari customer...    │
│                                         │
│  Total Pembayaran                       │
│  [Rp 225.000                          ]│
│                                         │
│  Metode Pembayaran                      │
│  ◉ Tunai        ○ Piutang              │
│                                         │
│  Jumlah Bayar                           │
│  [                                    ]│
│                                         │
└─────────────────────────────────────────┘
```

### **Step 3: Pilih PIUTANG**
Klik radio button **Piutang**
```
┌─────────────────────────────────────────┐
│  Pembayaran                        X    │
├─────────────────────────────────────────┤
│                                         │
│  Nama Customer *  ← Red asterisk appears│
│  [Ketik nama customer...              ]│
│  ⚠️ Nama customer WAJIB diisi!         │ ← Text changes
│                                         │
│  Total Pembayaran                       │
│  [Rp 225.000                          ]│
│                                         │
│  Metode Pembayaran                      │
│  ○ Tunai        ◉ Piutang ← Selected   │
│                                         │
│  ┌────────────────────────────────────┐│ ← New section
│  │ Jatuh Tempo (hari)                │ │
│  │ [7                                ]│ │
│  │ Catatan (Opsional)                │ │
│  │ [                                 ]│ │
│  │ ℹ️ Customer akan mencicil sesuai  │ │
│  └────────────────────────────────────┘│
│                                         │
└─────────────────────────────────────────┘
```

### **Step 4: Ketik Nama Customer (Autocomplete Aktivasi)**
Mulai mengetik minimal 2 karakter
```
┌─────────────────────────────────────────┐
│  Pembayaran                        X    │
├─────────────────────────────────────────┤
│                                         │
│  Nama Customer *                        │
│  [Bu        ← Ketik 2 karakter        ]│
│  ├─ Bubur Sari (081234567890)         │
│  ├─ Budi Santoso (0812345678)         │
│  ├─ Bunga Makmur                      │
│  └─ Bustomi (085123456)               │
│                                         │
│  [Dropdown dengan customer list]       │
│                                         │
└─────────────────────────────────────────┘
```

### **Step 5: Pilih Customer dari Dropdown**
Klik salah satu customer atau terus ketik untuk filter
```
Contoh: User click "Budi Santoso (0812345678)"

Hasil: Field terisi dengan "Budi Santoso"
┌─────────────────────────────────────────┐
│  Nama Customer *                        │
│  [Budi Santoso                        ]│
│  ℹ️ Nama customer WAJIB diisi!         │
│                                         │
│  [✓ Customer ditemukan & siap]         │
└─────────────────────────────────────────┘
```

### **Step 6: Isi Jatuh Tempo & Catatan (Opsional)**
```
Jatuh Tempo (hari):
┌─────────────────────────────────────────┐
│  [7] ← Pembayaran dalam 7 hari          │
│  [14] ← Pembayaran dalam 14 hari        │
│  [30] ← Pembayaran dalam 1 bulan        │
└─────────────────────────────────────────┘

Catatan (Opsional):
┌─────────────────────────────────────────┐
│  [Pembayaran di awal bulan            ]│
│  [Khusus untuk bulk order - potongan]  │
│  [                                    ]│
└─────────────────────────────────────────┘
```

### **Step 7: Klik "Selesai & Print"**
```
┌─────────────────────────────────────────┐
│  Pembayaran                        X    │
├─────────────────────────────────────────┤
│                                         │
│  Total:                    Rp 225.000   │
│  Kembalian:                Piutang     │
│  (orange color)                        │
│                      [Batal] [Selesai] │
│                                         │
└─────────────────────────────────────────┘
```

---

## ❌ Jika Lupa Isi Nama Customer

Ketika PIUTANG dipilih tapi Nama Customer kosong:

```
┌─────────────────────────────────────────┐
│         PERINGATAN                      │
├─────────────────────────────────────────┤
│                                         │
│  ⚠️ Nama customer WAJIB diisi untuk    │
│  metode piutang!                        │
│                                         │
│  Silakan masukkan nama customer atau   │
│  pilih dari daftar.                     │
│                                    [OK]│
│                                         │
└─────────────────────────────────────────┘

→ Field Nama Customer akan mendapat Red Border
→ Cursor otomatis pindah ke field Nama Customer
→ Anda HARUS isi nama sebelum bisa lanjut
```

---

## 🔄 Autocomplete Tips

| Situasi | Hasil |
|---------|-------|
| Ketik "Budi" | Tampil semua customer dengan "Budi" dalam nama |
| Ketik "081" | Tampil semua customer dengan nomor "081" |
| Ketik "SA" | Tidak ada hasil (case-insensitive, tapi harus tepat) |
| Belum ketik / <2 char | Dropdown belum muncul, teruskan ketik |
| Pilih dari dropdown | Field otomatis terisi dengan nama customer |

---

## 💾 Data Disimpan

Ketika transaksi piutang berhasil, sistem mencatat:

```
TABEL: piutang
├─ Customer: Budi Santoso
├─ Nomor Faktur: INV20240115001
├─ Total: Rp 225.000
├─ Jatuh Tempo: 2024-01-22 (7 hari dari transaksi)
├─ Catatan: [Dari field catatan, jika ada]
├─ Status: Belum Bayar (Unpaid)
└─ Terhubung ke Struk: STR20240115XXXX

TABEL: pelanggan
├─ Nama: Budi Santoso
├─ Telepon: 0812345678 (jika dipilih dari database)
├─ Aktif: Ya
└─ [Data customer linked ke piutang]
```

---

## 📊 Tracking Piutang

Setelah transaksi piutang:

1. **Lihat di Menu:** Piutang → [Receivables Dashboard]
2. **Detail Piutang:** Klik nomor faktur untuk lihat detail
3. **Recordkan Pembayaran:** Klik "Bayar Piutang" untuk input pembayaran
4. **Generate Laporan:** Laporan → Piutang untuk rekap

---

## ✅ Checklist

- [ ] Piutang modal muncul saat klik Bayar
- [ ] Customer field menampilkan dropdown saat mengetik
- [ ] Required indicator (*) muncul saat piutang dipilih
- [ ] Red border pada nama customer saat error
- [ ] Autocomplete menampilkan nama + telepon customer
- [ ] Jatuh Tempo field muncul saat piutang dipilih
- [ ] Catatan field muncul saat piutang dipilih
- [ ] Tidak bisa submit tanpa isi nama customer (piutang)
- [ ] Piutang record created dengan benar di database
- [ ] Customer auto-linked ke piutang transaksi

---

## ❓ FAQ

**Q: Bagaimana jika customer baru (belum ada di database)?**
A: Ketik saja nama customer. Sistem akan auto-create customer baru dan link ke piutang.

**Q: Bisa ganti customer setelah transaksi?**
A: Tidak, customer sudah tercatat. Edit via Piutang → Detail Piutang jika perlu.

**Q: Autocomplete tidak muncul?**
A: Pastikan sudah ketik minimal 2 karakter. Cek console (F12) untuk error.

**Q: Berapa hari default jatuh tempo?**
A: Default 7 hari, bisa diubah di field Jatuh Tempo.

**Q: Apakah telepon customer wajib?**
A: Tidak, tapi helpful untuk contact customer nanti.

---

## 🎓 Training untuk Tim

Pastikan semua kasir tahu:
1. **Kapan pakai Piutang:** Saat customer tidak bisa bayar tunai
2. **Isi Nama Customer:** WAJIB, gunakan autocomplete
3. **Set Jatuh Tempo:** Sesuai kesepakatan dengan customer
4. **Catatan:** Guna untuk reminder pembayaran
5. **Track di Menu Piutang:** Follow up pembayaran via dashboard Piutang

---

**Status:** ✅ Fitur Piutang dengan Autocomplete Customer AKTIF
**Terakhir Update:** 2024
**Maintenance:** Pastikan database pelanggan ter-update dengan data aktual
