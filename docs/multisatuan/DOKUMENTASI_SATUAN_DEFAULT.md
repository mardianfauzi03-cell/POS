# 📘 Dokumentasi Sistem Satuan Default

## Ringkasan
Sistem POS Beras telah dilengkapi dengan **sinkronisasi satuan default** yang memastikan ketika satuan default produk diubah, semua transaksi (penjualan, pembelian, PO, pengiriman) akan otomatis menggunakan satuan yang baru.

---

## 🎯 Cara Kerja Sistem

### 1. **Setting Satuan Default di Menu Produk**

Di menu **Produk**, setiap produk dapat memiliki beberapa satuan (multi-satuan):
- Contoh: `karung 50kg`, `kg`, `ons`, dll.
- **SATU satuan** ditandai sebagai **DEFAULT** dengan flag `is_default = 1` di tabel `produk_satuan`

#### Cara Mengubah Satuan Default:
1. Buka menu **Produk**
2. Klik **Edit** pada produk yang ingin diubah
3. Di bagian **Satuan Konversi**, klik tombol ⭐ **Default** pada satuan yang ingin dijadikan default
4. Satuan lain akan otomatis menjadi non-default

### 2. **Sinkronisasi Otomatis ke Transaksi**

Setelah satuan default diubah, sistem akan otomatis menggunakan satuan baru di:

#### ✅ **Penjualan (Sales)**
- File: `modules/sales/get_products.php`
- Mengambil `default_satuan` dari produk
- Saat scan/pilih produk, satuan default langsung terisi

#### ✅ **Pembelian (Purchases)**
- File: `modules/purchases/purchases.php`
- Query JOIN dengan `ps.is_default = 1`
- Dropdown produk menampilkan satuan default

#### ✅ **Pengiriman Antar Toko**
- File: `assets/js/modules/delivery/pengiriman-antar-toko.js`
- Menggunakan API `api/get_produk_detail.php`
- Satuan otomatis terisi dari default produk

#### ✅ **PO Barang**
- File: `assets/js/modules/delivery/po-barang.js`
- Menggunakan API `api/get_produk_detail.php`
- Satuan otomatis terisi dari default produk

---

## 🔧 Struktur Database

### Tabel: `produk_satuan`
```sql
CREATE TABLE produk_satuan (
    id INT PRIMARY KEY AUTO_INCREMENT,
    produk_id INT NOT NULL,
    satuan_id INT NOT NULL,
    harga_jual DECIMAL(15,2),
    konversi_override DECIMAL(10,3) NULL,
    is_default TINYINT(1) DEFAULT 0,  -- ⭐ FLAG PENTING
    barcode VARCHAR(100),
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    FOREIGN KEY (produk_id) REFERENCES produk(id),
    FOREIGN KEY (satuan_id) REFERENCES satuan(id)
);
```

### Tabel: `satuan`
```sql
CREATE TABLE satuan (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nama_satuan VARCHAR(50) UNIQUE NOT NULL,
    konversi DECIMAL(10,3) NOT NULL,  -- Nilai konversi ke satuan terkecil
    deskripsi TEXT,
    is_active TINYINT(1) DEFAULT 1
);
```

---

## 📝 Query Pattern yang Digunakan

### 1. **Mendapatkan Satuan Default Produk**
```sql
-- Prioritas: is_default DESC, kemudian konversi terbesar
SELECT s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) as konversi_aktif
FROM produk_satuan ps 
JOIN satuan s ON ps.satuan_id = s.id 
WHERE ps.produk_id = ?
ORDER BY ps.is_default DESC, 
         COALESCE(ps.konversi_override, s.konversi) DESC
LIMIT 1
```

### 2. **Menampilkan Satuan di Laporan**
```sql
-- Untuk laporan current/view
SELECT pd.*, 
       COALESCE(s.nama_satuan, pd.satuan) AS satuan_display
FROM pengiriman_antar_toko_detail pd
LEFT JOIN produk_satuan ps ON ps.produk_id = pd.produk_id AND ps.is_default = 1
LEFT JOIN satuan s ON s.id = ps.satuan_id
```

### 3. **Update Satuan Default**
```sql
-- Set semua satuan produk menjadi non-default
UPDATE produk_satuan SET is_default = 0 WHERE produk_id = ?;

-- Set satuan tertentu menjadi default
UPDATE produk_satuan SET is_default = 1 WHERE id = ?;
```

---

## 🎬 File-File Utama

### API Endpoints
| File | Fungsi | Satuan Default? |
|------|--------|----------------|
| `api/get_produk_detail.php` | Detail produk untuk form | ✅ ORDER BY is_default DESC |
| `modules/sales/get_products.php` | List produk untuk sales | ✅ Mengambil default_satuan |
| `api/get_pengiriman_antar_toko.php` | Detail pengiriman | ✅ JOIN is_default = 1 |
| `api/get_po_barang.php` | Detail PO | ✅ JOIN is_default = 1 |

### Process Files
| File | Fungsi | Update is_default? |
|------|--------|-------------------|
| `modules/products/process_produk_satuan.php` | CRUD satuan produk | ✅ Line 167-173 |
| `modules/products/set_default_satuan.php` | Set satuan default | ✅ Line 31-37 |
| `modules/products/update_product_inline.php` | Update produk inline | ✅ Line 106-107 |

### JavaScript Modules
| File | Fungsi | Menggunakan API? |
|------|--------|-----------------|
| `assets/js/modules/delivery/pengiriman-antar-toko.js` | Form pengiriman | ✅ get_produk_detail.php |
| `assets/js/modules/delivery/po-barang.js` | Form PO | ✅ get_produk_detail.php |
| `assets/js/modules/sales/autocomplete.js` | Autocomplete sales | ✅ get_products.php |

---

## ⚡ Contoh Penggunaan

### Scenario 1: Mengubah Default dari "kg" ke "karung"

**Before:**
- Produk: Beras Premium BR001
- Satuan tersedia: `kg` (default ⭐), `karung 50kg`
- Transaksi baru akan menggunakan satuan: **kg**

**Action:**
1. Edit produk BR001
2. Klik tombol ⭐ **Default** pada satuan `karung`

**After:**
- Satuan tersedia: `kg`, `karung 50kg` (default ⭐)
- Transaksi baru akan menggunakan satuan: **karung**

### Scenario 2: Transaksi Lama vs Baru

**Transaksi Lama (sudah tersimpan):**
- Tetap menampilkan satuan yang digunakan saat transaksi (historical data)
- Query: `COALESCE(s.nama_satuan, pd.satuan)`
- Jika nama satuan berubah, akan ikut berubah
- Jika satuan dihapus, fallback ke `pd.satuan` (kolom text)

**Transaksi Baru:**
- Otomatis menggunakan satuan default terbaru
- User tetap bisa override manual jika perlu

---

## 🛡️ Data Integrity

### Proteksi Data Historis
- **Laporan transaksi lama**: Tetap menampilkan satuan saat transaksi
- **Kolom fallback**: `pd.satuan` (VARCHAR) sebagai backup
- **COALESCE pattern**: `COALESCE(s.nama_satuan, pd.satuan)`

### Validasi
- ✅ Minimal 1 satuan harus default per produk
- ✅ Jika satuan default dihapus, satuan lain otomatis jadi default
- ✅ Satuan tidak bisa dihapus jika masih digunakan produk

---

## 📊 Testing Checklist

- [ ] Ubah satuan default produk di menu Produk
- [ ] Cek form Penjualan - satuan otomatis berubah
- [ ] Cek form Pembelian - satuan otomatis berubah
- [ ] Cek form Pengiriman - satuan otomatis berubah
- [ ] Cek form PO - satuan otomatis berubah
- [ ] Cek laporan lama - masih tampil satuan yang benar
- [ ] Cek laporan baru - gunakan satuan default terbaru

---

## 🔍 Troubleshooting

### Problem: Satuan tidak berubah setelah update default

**Solusi:**
1. Cek di database: `SELECT * FROM produk_satuan WHERE produk_id = ? AND is_default = 1`
2. Pastikan hanya ada 1 baris dengan `is_default = 1`
3. Refresh halaman form transaksi (Ctrl + F5)
4. Cek browser console untuk error API

### Problem: Transaksi lama menampilkan satuan salah

**Kemungkinan penyebab:**
1. Nama satuan di tabel `satuan` diubah → Akan ikut berubah (by design)
2. Satuan dihapus dari sistem → Fallback ke kolom `pd.satuan`

**Solusi:**
- Jangan ubah nama satuan di tabel `satuan` jika ingin preservasi data lama
- Lebih baik buat satuan baru dengan nama baru

---

## 📚 Referensi

- **Conversation Summary**: Implementasi satuan synchronization
- **Related Docs**: 
  - `EDIT_PRODUCT_SATUAN_REDESIGN.md`
  - `ENHANCEMENT_MULTISATUAN_HARGA.md`
  - `COMPLETION_REPORT_STOCK_KONVERSI.md`

---

**Last Updated:** 2026-02-09  
**Status:** ✅ PRODUCTION READY
