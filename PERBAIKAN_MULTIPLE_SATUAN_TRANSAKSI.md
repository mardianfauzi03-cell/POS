# Perbaikan: Multiple Satuan pada Transaksi Penjualan

## Masalah
Ketika item yang sama ditambahkan ke transaksi dengan satuan berbeda, sistem hanya menambahkan quantity (jumlah) pada item yang sama, bukan membuat item baru yang terpisah.

**Contoh Masalah:**
- Tambah: Beras BR001 dengan satuan "kg" (qty 1)
- Tambah: Beras BR001 dengan satuan "karung" → Sebelumnya: qty menjadi 2 (SALAH)
- Seharusnya: Muncul sebagai 2 line item berbeda ✓

## Solusi
Mengubah logic penambahan item di `modules/sales/sales.php` agar setiap item dengan satuan berbeda dianggap sebagai item baru, tidak hanya berdasarkan kode produk.

### Perubahan Kode

#### 1. Pada fungsi `addProduct()` (sekitar line 908)
**Sebelum:**
```javascript
let item = cart.find(i => i.kode === barang.kode);
const proposedQty = item ? (item.qty + 1) : 1;
```

**Sesudah:**
```javascript
let item = null;
const proposedQty = 1; // Selalu mulai dari 1 untuk item baru
```

**Penjelasan:**
- Tidak lagi mencari item yang sudah ada di cart berdasarkan kode
- Setiap penambahan dimulai dengan qty = 1
- Ini memastikan setiap satuan dianggap item baru

#### 2. Pada fungsi `selectSatuan()` (sekitar line 1043-1050)
**Sebelum:**
```javascript
} else if (pendingCartItem.isUpdate) {
    // Update existing item by kode
    let item = cart.find(i => i.kode === pendingCartItem.kode);
    if (item) {
        item.qty = pendingCartItem.qty;
        // ... update properties
    }
} else {
    // Add new item
```

**Sesudah:**
```javascript
} else {
    // Add new item (setiap satuan dianggap item baru)
    // Validate price & stock...
    cart.push({
        // ... push item baru
    });
}
```

**Penjelasan:**
- Menghapus kondisi `isUpdate` karena setiap pemilihan satuan akan menambahkan item baru
- Hanya kondisi `cartIndex` yang dipertahankan untuk kasus edit satuan pada item yang sudah ada di cart

## Fitur yang Tetap Bekerja
1. ✅ Edit satuan item yang sudah ada di cart (via `editItemSatuan()`)
   - Menggunakan `cartIndex` untuk menemukan item spesifik
   - Tidak membuat item baru, hanya mengubah satuan dan harga

2. ✅ Validasi stok dengan konversi satuan
   - Tetap berfungsi normal

3. ✅ Validasi harga minimum berdasarkan harga beli
   - Tetap berfungsi normal

4. ✅ Pesan error yang jelas
   - Tetap informatif

## Testing
Untuk memverifikasi perbaikan:
1. Buka menu Penjualan
2. Tambahkan produk dengan multiple satuan (contoh: Beras BR001)
3. Pilih satuan "kg"
4. Tambahkan produk yang sama (BR001) lagi
5. Pilih satuan "karung"
6. **Hasil yang diharapkan:** Ada 2 line item terpisah di cart
   - Line 1: BR001 - 1 kg
   - Line 2: BR001 - 1 karung (dengan harga satuan berbeda)

## File yang Dimodifikasi
- `modules/sales/sales.php`

## Tanggal Perbaikan
4 Februari 2026
