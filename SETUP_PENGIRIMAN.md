# 🚚 SETUP FITUR PENGIRIMAN

## ✅ Checklist Setup

### 1. **Buat Tabel Database**
Jalankan migration untuk membuat semua tabel yang diperlukan:
```
http://localhost/pos%20beras/migrate_pengiriman_tables.php
```

**Tabel yang akan dibuat:**
- ✓ `po_barang` - Menyimpan Purchase Order
- ✓ `po_barang_detail` - Detail item dalam PO
- ✓ `pengiriman_antar_toko` - Menyimpan pengiriman antar toko
- ✓ `pengiriman_antar_toko_detail` - Detail item dalam pengiriman
- ✓ `log_pengurangan_stok` - Log history pengurangan stok

### 2. **Verify Menu di Sidebar**
Setelah setup, periksa sidebar:
- ✓ Admin akan melihat menu **Pengiriman** dengan 3 submenu:
  - PO BARANG
  - Pengiriman Antar Toko
  - Laporan Pengiriman

### 3. **Konfigurasi Daftar Toko (Opsional)**
Untuk PENGIRIMAN ANTAR TOKO, edit daftar toko yang tersedia:

**Option A: Di Database**
Insert ke tabel `pengaturan_app`:
```sql
INSERT INTO pengaturan_app (key_setting, value) 
VALUES ('daftar_toko', 'Toko Pusat,Toko Cabang 1,Toko Cabang 2');
```

**Option B: Di Code**
Edit file `pengiriman_antar_toko.php` line 28:
```php
$toko_list = array_filter(preg_split('/\s*,\s*/', 
    'Toko Pusat,Toko Cabang 1,Toko Cabang 2'
));
```

---

## 📁 File Structure

```
pos beras/
├── po_barang.php                          # Halaman input PO BARANG
├── pengiriman_antar_toko.php              # Halaman input PENGIRIMAN ANTAR TOKO
├── laporan_pengiriman.php                 # Halaman laporan pengiriman
├── process_po_barang.php                  # Backend: Simpan/Hapus PO
├── process_pengiriman_antar_toko.php      # Backend: Simpan/Hapus pengiriman (dengan stok)
├── migrate_pengiriman_tables.php           # Migration: Buat tabel database
├── api/
│   ├── get_produk_list.php               # API: List produk
│   └── get_produk_detail.php             # API: Detail produk
├── assets/js/modules/delivery/
│   ├── po-barang.js                      # Form logic: PO BARANG
│   └── pengiriman-antar-toko.js          # Form logic: PENGIRIMAN ANTAR TOKO
├── templates/
│   └── sidebar.php                        # Updated: Menambah menu Pengiriman
└── DOKUMENTASI_PENGIRIMAN.md              # Dokumentasi lengkap
```

---

## 🎯 Quick Start

### Membuat PO BARANG (Usulan ke Supplier)
```
1. Menu Pengiriman → PO BARANG
2. Tab "Buat PO Baru"
3. Pilih Supplier & Tanggal
4. Tambah item barang (jumlah & harga)
5. Klik Simpan PO
✅ PO TIDAK akan mengurangi stok
✅ Nomor PO auto: PO20240203XXXX
```

### Membuat Pengiriman Antar Toko (Transfer Stok)
```
1. Menu Pengiriman → Pengiriman Antar Toko
2. Tab "Buat Pengiriman Baru"
3. Pilih Toko Asal & Toko Tujuan (harus beda)
4. Tambah item barang (stok akan dikurangi)
5. Klik Simpan Pengiriman
⚠️ STOK AKAN DIKURANGI OTOMATIS!
✅ Nomor Pengiriman auto: PGR20240203XXXX
```

### Melihat Laporan
```
1. Menu Pengiriman → Laporan Pengiriman
2. Filter: Tanggal, Tipe (PO/Pengiriman/Semua)
3. Klik Tampilkan
4. Klik Cetak untuk print/export PDF
```

---

## ⚠️ Penting: Perbedaan PO vs Pengiriman

| Aspek | PO BARANG | PENGIRIMAN ANTAR TOKO |
|-------|-----------|----------------------|
| **Tujuan** | Usulan barang ke supplier | Transfer barang antar toko |
| **Pengaruh Stok** | ❌ TIDAK mengurangi | ✅ MENGURANGI |
| **Validasi Stok** | ❌ Tidak ada | ✅ Ada (jumlah ≤ stok) |
| **Nomor** | PO20240203XXXX | PGR20240203XXXX |
| **Status** | Draft, Sent, Confirmed, Received, Cancelled | Draft, Dikirim, Diterima, Dibatalkan |

---

## 📊 Dashboard Integration

Setelah setup, sistem akan:
1. ✅ Menampilkan menu Pengiriman di sidebar (Admin only)
2. ✅ Auto-generate nomor dokumen (PO/PGR + YYYYMMDD + counter)
3. ✅ Tracking stok via log_pengurangan_stok
4. ✅ Log aktivitas di log_aktivitas
5. ✅ Cetak laporan dalam format tabular

---

## 🔐 Security & Validasi

- ✅ Admin only (role check)
- ✅ Transaction untuk consistency
- ✅ Prepared statements untuk query
- ✅ Validasi input di frontend & backend
- ✅ HTML escape untuk XSS prevention
- ✅ Stok validation untuk pengiriman

---

## 📝 Catatan

1. **Hanya Admin** yang bisa akses menu Pengiriman
2. **PO BARANG** untuk request ke supplier (tidak kurangi stok)
3. **PENGIRIMAN ANTAR TOKO** untuk transfer stok antar cabang
4. **Laporan** tersedia untuk audit & monitoring
5. **Stok history** tercatat di `log_pengurangan_stok`

---

## 🆘 Troubleshooting

### ❌ "Tabel po_barang tidak ditemukan"
**Solusi:** Jalankan `migrate_pengiriman_tables.php` terlebih dahulu

### ❌ "Menu Pengiriman tidak muncul"
**Solusi:** 
- Login ulang sebagai Admin
- Clear browser cache (Ctrl+Shift+Del)
- Check `$_SESSION['role']` === 'Admin' atau 'admin'

### ❌ "Stok tidak berkurang saat pengiriman"
**Solusi:** 
- Pastikan menggunakan PENGIRIMAN ANTAR TOKO (bukan PO BARANG)
- Check tabel `log_pengurangan_stok` untuk confirm
- Check query di `process_pengiriman_antar_toko.php`

### ❌ "Error JSON parsing"
**Solusi:**
- Check browser console (F12) → Console tab
- Verify PHP JSON extension enabled
- Check format items di `po-barang.js` atau `pengiriman-antar-toko.js`

---

## 📧 Next Steps

1. ✅ Run migration script
2. ✅ Test PO BARANG feature
3. ✅ Test PENGIRIMAN ANTAR TOKO feature
4. ✅ Verify stok changes di products.php
5. ✅ Check laporan pengiriman
6. ✅ Review log_pengurangan_stok

Happy shipping! 🚚📦

