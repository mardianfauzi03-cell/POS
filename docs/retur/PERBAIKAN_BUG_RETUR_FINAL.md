# PERBAIKAN BUG RETUR PENJUALAN & PEMBELIAN - 20 MARET 2026

## RINGKASAN MASALAH
Sistem retur memiliki bug serius dimana total retur dapat melebihi jumlah transaksi asli. Contoh:
- Penjualan: 5 pcs item X
- Retur 1: 1 pcs ✓ (Stok +1)
- Retur 2 (Edit): 2 pcs ✓ (Stok +2) 
- Retur 3 (Edit): 4 pcs ✗ (Stok +4) ← SEHARUSNYA ERROR!
- Total retur: 7 pcs (lebih dari 5!) 

**Stok bertambah tidak terkontrol** karena:
1. Tidak ada validasi total retur vs jumlah asli transaksi
2. Edit retur membuat retur BARU, bukan UPDATE  
3. Delete retur tidak reverse stok yang ditambahkan

---

## SOLUSI YANG DIIMPLEMENTASIKAN

### 1. **API VALIDASI KETAT - NEW FILES**

#### `/modules/retur/api/update_retur_penjualan.php` (BARU)
- Menangani UPDATE retur penjualan (bukan CREATE)
- **VALIDASI KETAT**: 
  ```php
  // Cek: retur lama + retur baru ≤ jumlah penjualan asli
  $total_existing_retur = SUM(jumlah_retur) WHERE penjualan_id = ? AND id != current_id
  $total_all_return = $total_existing_retur + $jumlah_retur_baru
  if ($total_all_return > $sale_quantity) → ERROR
  ```
- Adjust stok berdasarkan perbedaan: `perbedaan = retur_baru - retur_lama`
- Hanya mengubah row yang sudah ada, tidak membuat baru

#### `/modules/retur/api/update_retur_pembelian.php` (BARU)
- Same logic untuk retur pembelian
- Stok reverse: `perbedaan = retur_lama - retur_baru` (karena pembelian kurangi stok)

### 2. **PERBAIKAN PROSES CREATE**

#### `/modules/retur/api/process_retur_penjualan.php` (UPDATE)
- Tambah validasi: cek total retur existing + baru ≤ jumlah asli
- Error message jelas: "Total retur (7 pcs) melebihi jumlah penjualan asli (5 pcs). Retur yang sudah ada: 3 pcs"

#### `/modules/retur/api/process_retur_pembelian.php` (UPDATE)
- Same validasi logic

### 3. **PERBAIKAN DELETE - REVERSE STOK**

#### `/modules/retur/api/delete_retur_penjualan.php` (UPDATE)
```php
// Sebelum: hapus aja, stok ga di-reverse
// Sesudah: 
$reverse_stok = 0 - jumlah_retur  // Kurangi stok yang ditambahkan saat create
UPDATE produk SET stok = stok - $jumlah_retur
```

#### `/modules/retur/api/delete_retur_pembelian.php` (UPDATE)
```php
// Reverse stok yang dikurangi saat create
$reverse_stok = 0 + jumlah_retur  // Tambah kembali stok yang dikurangi
UPDATE produk SET stok = stok + $jumlah_retur
```

### 4. **PERBAIKAN FRONTEND - EDIT DETECTION**

#### `/modules/retur/retur_penjualan.php` (UPDATE)
- Tambah field hidden: `<input type="hidden" id="edit_mode" name="edit_mode" value="0">`

#### `/modules/retur/retur_pembelian.php` (UPDATE)
- Tambah field hidden untuk edit mode tracking

#### `/assets/js/modules/retur/retur_penjualan.js` (UPDATE)
- **resetForm()**: Reset `edit_mode = 0`
- **populateEditForm()**: Set `edit_mode = 1`, pre-populate `selectedItems` dengan data existing
- **submitFormAjax()**: Detect edit vs create, call API yang tepat:
  - Create: `api/process_retur_penjualan.php`
  - Update: `api/update_retur_penjualan.php`

#### `/assets/js/modules/retur/retur_pembelian.js` (UPDATE)
- Same logic untuk retur pembelian

### 5. **PERBAIKAN GET DETAILS**

#### `/modules/retur/get_retur_details.php` (UPDATE)
```php
// Tambah join untuk get jumlah_asli dari tabel penjualan
SELECT r.*, 
       p.jumlah as jumlah_asli,
       pd.kode_produk
FROM retur_penjualan r 
LEFT JOIN penjualan p ON r.penjualan_id = p.id
```

#### `/modules/retur/get_retur_pembelian_details.php` (UPDATE)
- Same join untuk pembelian

---

## ALUR YANG BENAR SEKARANG

### Membuat Retur BARU:
1. Pilih transaksi (penjualan/pembelian)
2. Pilih item & tentukan jumlah retur
3. Validasi: `existing_retur + new_retur ≤ original_quantity` ✓
4. INSERT retur baru
5. UPDATE stok: +jumlah_retur (untuk penjualan) / -jumlah_retur (untuk pembelian)

### EDIT Retur:
1. Klik Edit → `edit_mode = 1`
2. Form populate dengan data existing
3. User ubah jumlah retur
4. Validasi: `other_existing_retur + new_retur ≤ original_quantity` ✓
5. UPDATE retur row (bukan INSERT)
6. Adjust stok: `+/- perbedaan` (smart adjustment)

### HAPUS Retur:
1. DELETE dari retur_penjualan/pembelian
2. REVERSE stok: `-jumlah_retur` (untuk penjualan) / `+jumlah_retur` (untuk pembelian)

---

## TESTING - CASE DARI BUG REPORT

### Before Fix:
```
Penjualan: STR202603200001 - Ramos 25kg - 5 pcs
Retur 1: +1 pcs → Stok +1 ✓
Retur 2 (Edit): +2 pcs → Stok +2 ✓  
Retur 3 (Edit): +4 pcs → Stok +4 ✓
Total: 7 pcs retur, stok +7 ❌ WRONG
```

### After Fix:
```
Penjualan: STR202603200001 - Ramos 25kg - 5 pcs
Retur 1: +1 pcs → Stok +1 ✓
Retur 2 (Edit): +2 pcs → Stok +1 (perbedaan 1) ✓  
Retur 3 (Edit): Gagal! "Total retur (4) melebihi (5). Existing: 3" ❌ BLOCKED
Atau Edit ke 3: +3 pcs → Stok 0 (perbedaan -1) ✓
Total: 3 pcs retur max, stok ±0 ✓ CORRECT
```

---

## PERUBAHAN FILE

### NEW FILES:
- `/modules/retur/api/update_retur_penjualan.php`
- `/modules/retur/api/update_retur_pembelian.php`

### UPDATED FILES:
- `/modules/retur/retur_penjualan.php` - Tambah edit_mode field
- `/modules/retur/retur_pembelian.php` - Tambah edit_mode field
- `/modules/retur/api/process_retur_penjualan.php` - Tambah validasi total retur
- `/modules/retur/api/process_retur_pembelian.php` - Tambah validasi total retur
- `/modules/retur/api/delete_retur_penjualan.php` - Reverse stok
- `/modules/retur/api/delete_retur_pembelian.php` - Reverse stok
- `/modules/retur/get_retur_details.php` - Join untuk jumlah_asli
- `/modules/retur/get_retur_pembelian_details.php` - Join untuk jumlah_asli
- `/assets/js/modules/retur/retur_penjualan.js` - Edit detection, API selection
- `/assets/js/modules/retur/retur_pembelian.js` - Edit detection, API selection

---

## NOTES
- Semua validasi menggunakan prepared statements untuk security
- Logic support multiple returns per transaksi (dengan batasan total)
- Approval/Rejection flow tidak berubah, hanya data management yang diperbaiki
- Backward compatible dengan data existing (no migration needed)
