# FIX - Retur ORDER BY Clause Error

**Status:** ✅ FIXED - MySQL ONLY_FULL_GROUP_BY compliance

## Error yang Diperbaiki

```
Gagal memuat daftar tanggal: Invalid JSON: JSON.parse: unexpected character at line 1 column 1 of the JSON data 
| Response preview: <br /><b>Fatal error</b>: Uncaught mysqli_sql_exception: 
Expression #1 of ORDER BY clause is not in GROUP BY clause...
```

## Root Cause Analysis

**MySQL 8.0.30 dengan ONLY_FULL_GROUP_BY mode ON (default)**

Ketika MySQL strict mode diaktifkan untuk GROUP BY:
- Semua non-aggregated columns di SELECT harus ada di GROUP BY
- Aggregated columns harus menggunakan function: MIN(), MAX(), SUM(), COUNT(), dll
- ORDER BY columns harus di GROUP BY atau merupakan aggregated expression

### Query yang ERROR (Penjualan)
```sql
SELECT id, nomor_struk, nama_pelanggan, total, tanggal_penjualan
FROM penjualan 
WHERE DATE(tanggal_penjualan) = ? 
ORDER BY nomor_struk
```

**Masalah:**
- Tidak ada GROUP BY namun MySQL infer ada GROUP BY karena ONLY_FULL_GROUP_BY setting
- `id`, `nama_pelanggan`, `tanggal_penjualan` tidak consistent untuk setiap `nomor_struk`
- MySQL tidak bisa ORDER BY `nomor_struk` tanpa clear aggregation

## Solusi yang Diterapkan

### 1️⃣ File: `/modules/retur/api/get_sj_by_date.php`

**Query PENJUALAN - SEBELUM:**
```sql
SELECT id, nomor_struk, nama_pelanggan, total, tanggal_penjualan
FROM penjualan 
WHERE DATE(tanggal_penjualan) = ? 
ORDER BY nomor_struk
```

**Query PENJUALAN - SESUDAH (FIXED):**
```sql
SELECT MIN(id) as id,                         -- Agregat: ambil ID pertama
       nomor_struk,                           -- Group key
       MIN(nama_pelanggan) as nama_pelanggan, -- Agregat: ambil nama pertama (assumed sama)
       SUM(total) as total,                   -- Agregat: total dari semua item
       DATE(tanggal_penjualan) as tanggal_penjualan
FROM penjualan 
WHERE DATE(tanggal_penjualan) = ? 
GROUP BY nomor_struk                          -- Explicit GROUP BY
ORDER BY nomor_struk DESC
```

**Keuntungan:**
- ✅ Compliant dengan ONLY_FULL_GROUP_BY
- ✅ Correctly aggregates one record per nomor_struk
- ✅ SUM(total) mendapat total dari semua items dalam struk

### 2️⃣ File: `/modules/retur/api/get_items_by_sj.php`

**Problem:**
- Query asli: `WHERE p.id = ?` hanya return 1 item
- Tapi penjualan adalah line-item table (multiple items per nomor_struk)
- Jadi jika `id` adalah MIN(id), hanya 1 item yang direturn

**Solution:**
```php
// Penjualan: Query by nomor_struk, bukan by id
$stmt_struk = $conn->prepare("SELECT nomor_struk FROM penjualan WHERE id = ? LIMIT 1");
$stmt_struk->bind_param('i', $id);
$stmt_struk->execute();
$row_struk = $stmt_struk->get_result()->fetch_assoc();
$nomor_struk = $row_struk['nomor_struk'];
$stmt_struk->close();

// Fetch ALL items for this nomor_struk
$sql = "SELECT ... FROM penjualan WHERE p.nomor_struk = ? ORDER BY p.id";
```

**Result:**
- ✅ Mengembalikan semua item dalam satu transaksi/struk
- ✅ User bisa select multiple items untuk diretur

## Files yang Diubah

```
✅ /modules/retur/api/get_sj_by_date.php
   - Line 28: Penjualan query dengan GROUP BY nomor_struk
   - Agregat: MIN(id), MIN(nama_pelanggan), SUM(total)

✅ /modules/retur/api/get_items_by_sj.php  
   - Line 27-42: Tambah query untuk fetch nomor_struk dari id
   - Line 43-53: Query items by nomor_struk (bukan by id)
   - Sama untuk pembelian (sudah correct sebelumnya)
```

## Cara Test

### Option 1: Automated Test
1. Buka browser: `http://localhost/pos%20beras/test_retur_orderby_fix.html`
2. Klik tombol "Test Penjualan API" atau "Test Pembelian API"
3. Lihat hasil test di console

### Option 2: Manual Test
1. Buka `http://localhost/pos%20beras/modules/retur/retur_pembelian.php`
2. Klik "Tambah Retur" button
3. Buka Browser Console (F12)
4. Lihat console logs saat:
   - Modal muncul → logs "[API Response]" dengan status 200
   - Pilih tanggal → dropdown populate dengan transaksi
   - Pilih transaksi → items muncul di table
5. Tidak boleh ada error: `"Expression #1 of ORDER BY clause..."`

## Hasil yang Diharapkan

✅ **Console Output:**
```javascript
[API Response] {status: 200, ok: true, textLength: 345, preview: "{\"sj_list\":[{\"id\":123,\"nomor_sj\":\"STR20260318001\",..."]
```

✅ **UI Behavior:**
- Tanggal dropdown populate ✓
- Transaksi dropdown populate saat tanggal dipilih ✓
- Items table populate saat transaksi dipilih ✓
- Semua data muncul tanpa error ✓

❌ **Tidak boleh ada:**
- `Uncaught SyntaxError: JSON.parse...`
- `Expression #1 of ORDER BY clause...`
- `Gagal memuat daftar tanggal`

## Technical Details

### Kenapa MIN() dan SUM() digunakan?

Untuk penjualan yang di-GROUP BY nomor_struk:
- **MIN(id)** - Ambil id item pertama dari struk (digunakan sebagai reference)
- **MIN(nama_pelanggan)** - Ambil nama customer (assumed sama untuk semua items dalam satu struk)
- **SUM(total)** - Jumlahkan total dari semua items dalam struk

Contoh data:
```
penjualan table (line-items):
id | nomor_struk | nama_pelanggan | total
1  | STR001      | Budi          | 10000
2  | STR001      | Budi          | 20000
3  | STR002      | Ani           | 15000
4  | STR002      | Ani           | 25000

Query hasil (GROUP BY nomor_struk):
id | nomor_struk | nama_pelanggan | total
1  | STR001      | Budi           | 30000  (10000 + 20000)
3  | STR002      | Ani            | 40000  (15000 + 25000)
```

### Kemudian get_items_by_sj.php:

User klik id=1 (STR001) dari dropdown:
1. Query: `SELECT nomor_struk FROM penjualan WHERE id = 1` → STR001
2. Query: `SELECT ... FROM penjualan WHERE nomor_struk = 'STR001'` → Return 2 items
3. User bisa select items 1 & 2 untuk diretur

## Troubleshooting

### Jika masih error "Expression #1 of ORDER BY..."
1. Pastikan file sudah disave dengan benar
2. Clear browser cache (Ctrl+Shift+Delete)
3. Restart Laragon
4. Check PHP error log: `D:\laragon\logs\php-error.log`

### Jika dropdown kosong
1. Buka console (F12)
2. Check apakah response dari API adalah JSON yang valid
3. Copy URL dari console log dan buka di browser
4. Lihat response: seharusnya valid JSON dengan `{"sj_list": [...]}`

### Jika items tidak muncul
1. Check `get_items_by_sj.php` apakah return valid JSON
2. Verify `nomor_struk` field ada dalam response dari `get_sj_by_date.php`
3. Jika `nomor_struk` NULL, berarti query aggregation masalah

## Database Mode Check

Untuk cek MySQL strict mode di server:
```sql
SELECT @@sql_mode;
```

Output akan menunjukkan: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,...`

Jika `ONLY_FULL_GROUP_BY` ada → Laravel/MySQL enforce GROUP BY rules
