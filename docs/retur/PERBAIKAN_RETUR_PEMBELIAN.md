# Laporan Perbaikan Menu Retur - Tanggal Tidak Menampilkan Data

## 📋 Ringkasan
Masalah pada menu **Retur Pembelian** di mana klik tanggal tidak menampilkan data nomor pembelian dan item sudah **DIPERBAIKI**.

## 🔍 Penyebab Masalah
Ada **3 error pada query SQL di file `/modules/retur/api/get_sj_by_date.php`**:

### Error 1: Nama Kolom Salah
- **Query lama**: `SELECT id, nomor_po, ...` ❌
- **Kolom sebenarnya**: `nomor_pembelian` (bukan `nomor_po`)
- **Perbaikan**: Ubah ke `p.nomor_pembelian` ✅

### Error 2: Kolom Tidak Ada
- **Query lama**: `SELECT ..., nama_suplier, ...` ❌
- **Masalah**: Tidak ada kolom `nama_suplier` di tabel `pembelian`
- **Perbaikan**: JOIN dengan tabel `pemasok` → `LEFT JOIN pemasok pm ON p.pemasok_id = pm.id` ✅

### Error 3: Nama Kolom Total Salah  
- **Query lama**: `SELECT ..., total, ...` ❌
- **Kolom sebenarnya**: `total_biaya` (bukan `total`)
- **Perbaikan**: Ubah ke `SUM(p.total_biaya) as total` ✅

### Error 4: Multiple Rows Per Pembelian
- **Masalah**: Tabel `pembelian` adalah **line-item table** (satu row per produk)
- Satu nomor pembelian bisa punya multiple produk → Multiple rows
- **Perbaikan**: Gunakan `GROUP BY nomor_pembelian` dengan `SUM(total_biaya)` ✅

## ✅ File yang Diperbaiki

### 1. `/modules/retur/api/get_sj_by_date.php`
**Query Pembelian Sebelum:**
```sql
SELECT id, nomor_po, nama_suplier, total, tanggal_pembelian
FROM pembelian 
WHERE DATE(tanggal_pembelian) = ?
```

**Query Pembelian Sesudah:**
```sql
SELECT MIN(p.id) as id, p.nomor_pembelian, pm.nama as nama_suplier, 
       SUM(p.total_biaya) as total, p.tanggal_pembelian
FROM pembelian p 
LEFT JOIN pemasok pm ON p.pemasok_id = pm.id
WHERE DATE(p.tanggal_pembelian) = ? 
GROUP BY p.nomor_pembelian, p.pemasok_id, pm.id, p.tanggal_pembelian
ORDER BY p.nomor_pembelian DESC
```

### 2. `/modules/retur/api/get_items_by_sj.php`
Diperbaiki untuk mengambil semua items dari satu nomor pembelian (tidak hanya ID tunggal):
- Ambil `nomor_pembelian` dari ID pembelian
- Query dengan `WHERE p.nomor_pembelian = ?` untuk ambil semua items

## 📊 Hasil Testing
✅ **Tanggal menampilkan data pembelian**
✅ **Nomor pembelian menampilkan dengan nama supplier**
✅ **Items menampilkan dengan benar**

## 🎯 Apakah Perlu Kolom Tambahan?
**TIDAK PERLU!** ❌ Tabel retur sudah cukup. Masalah hanya error query SQL, bukan kurangnya kolom.

## 📝 Catatan
- Tidak ada perubahan struktur database yang diperlukan
- Tidak ada kolom tambahan yang dibutuhkan pada tabel `retur_pembelian`
- Semua data sudah tersedia di database, hanya query yang perlu diperbaiki
