# Enhancement Multisatuan dengan Harga Berbeda - Transaksi Penjualan

## Fitur Ditambahkan

### ✅ Pilihan Satuan & Harga Multi-Satuan pada Saat Transaksi

Ketika produk memiliki lebih dari satu satuan dengan harga berbeda, sistem akan memunculkan modal untuk user memilih satuan dan harga yang diinginkan.

## Implementasi Detail

### 1. Database Structure
- Tabel `produk_satuan` menyimpan semua satuan & harga per produk
- Field: `ps_id`, `satuan_id`, `nama_satuan`, `konversi`, `satuan_harga`, `is_default`
- Diambil dari `get_products.php` sebagai `satuan_list` dalam JSON response

### 2. Modal Satuan Selection
```html
<!-- Satuan Selection Modal -->
<div class="modal fade" id="satuanSelectionModal">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5>Pilih Satuan & Harga</h5>
            </div>
            <div class="modal-body">
                <div id="satuanOptions"></div>
            </div>
        </div>
    </div>
</div>
```

### 3. JavaScript Flow

#### Global Variable:
```javascript
let pendingCartItem = null;  // Menyimpan item yang sedang menunggu pilihan satuan
```

#### Function Flow:

**A. tambahBarang() - Deteksi Multi-Satuan**
```javascript
function tambahBarang() {
    // ... validation ...
    
    // Check if product has multiple satuan/price options
    const satuanList = barang.satuan_list || [];
    if (satuanList.length > 1) {
        // Store pending item
        pendingCartItem = {
            kode, nama, qty, stok, isUpdate, satuanList, diskon
        };
        // Show modal
        showSatuanSelectionModal(satuanList);
        return;
    }
    
    // Single satuan - add directly
    cart.push({ ... });
}
```

**B. showSatuanSelectionModal() - Generate Tombol Satuan**
```javascript
function showSatuanSelectionModal(satuanList) {
    // Generate tombol untuk setiap satuan
    satuanList.forEach((satuan) => {
        const btn = document.createElement('button');
        btn.innerHTML = `${satuan.nama_satuan} - Rp ${harga}`;
        btn.onclick = () => selectSatuan(satuan);
    });
    // Show modal
}
```

**C. selectSatuan() - Proses Pilihan**
```javascript
function selectSatuan(satuan) {
    // Update atau add item dengan satuan & harga terpilih
    const item = {
        harga: satuan.satuan_harga,
        satuan: satuan.nama_satuan,
        ps_id: satuan.ps_id
    };
    
    if (pendingCartItem.isUpdate) {
        // Update existing item
        cart[index].harga = ...;
        cart[index].satuan = ...;
    } else {
        // Add new item
        cart.push(...);
    }
    
    // Close modal & clear pendingCartItem
}
```

**D. editItemSatuan() - Edit Satuan Item Existing**
```javascript
function editItemSatuan(index) {
    // User klik pada satuan di cart table
    // Set pendingCartItem dengan cartIndex
    // Show modal untuk pilih satuan baru
    // selectSatuan() update item dengan satuan & harga baru
}
```

### 4. Cart Data Structure
```javascript
// Cart item dengan single satuan:
{
    kode: "BR001",
    nama: "Beras Premium",
    harga: 15000,        // Harga satuan yang dipilih
    qty: 2,
    diskon: 0,
    satuan: "kg",        // Satuan yang dipilih
    ps_id: 5,            // ID produk_satuan
    stok: 100
}
```

### 5. Render Cart dengan Edit Satuan Option
```javascript
function renderCart() {
    // Check if item has multiple satuan options
    const hasSatuanList = barang.satuan_list.length > 1;
    
    // Jika multiple satuan -> satuan bisa di-klik
    if (hasSatuanList) {
        satuanDisplay = `<span onclick="editItemSatuan(${index})" 
                        style="cursor: pointer; color: #667eea; 
                        font-weight: 600; text-decoration: underline;">
                        ${item.satuan}</span>`;
    } else {
        satuanDisplay = `<span>${item.satuan}</span>`;
    }
}
```

## User Flow

### Skenario 1: Add Item Pertama Kali (Multiple Satuan)
1. User search "Beras Premium" yang memiliki 3 satuan:
   - kg @ Rp 15,000
   - sak (5kg) @ Rp 70,000
   - drum (50kg) @ Rp 650,000
2. User klik "Tambah"
3. Modal satuan muncul dengan 3 pilihan tombol
4. User klik "sak (5kg) @ Rp 70,000"
5. Item ditambah ke cart dengan:
   - harga: 70000
   - satuan: "sak (5kg)"
   - qty: 1 (dalam satuan sak, bukan kg)

### Skenario 2: Change Satuan Item Existing
1. Item "Beras Premium (sak)" sudah ada di cart
2. User klik pada kolom "Satuan" (yang berwarna biru underline)
3. Modal satuan muncul lagi
4. User klik "kg @ Rp 15,000"
5. Item ter-update:
   - harga: 15000 (changed dari 70000)
   - satuan: "kg" (changed dari "sak")
   - qty: tetap 1 (tapi sekarang dalam satuan kg)

### Skenario 3: Single Satuan Product
1. User add item yang hanya punya 1 satuan
2. Modal tidak muncul
3. Item langsung ditambah ke cart

## LocalStorage Integration
```javascript
// saveCartToStorage() tetap dipanggil setelah selectSatuan()
// Data satuan & harga disimpan:
{
    kode: "BR001",
    satuan: "sak (5kg)",
    harga: 70000,
    ps_id: 5,
    ...
}

// loadCartFromStorage() restore dengan satuan & harga yang benar
```

## CSS & Styling Modal

Modal button styling:
```css
/* Each satuan option button */
background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
color: white;
padding: 12px;
border-radius: 8px;
font-weight: 600;
cursor: pointer;
transition: all 0.3s ease;

/* On hover */
transform: translateY(-2px);
box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);

/* Format: Satuan Name | Rp Harga */
display: flex;
justify-content: space-between;
align-items: center;
```

## Testing Checklist
- [x] Add item dengan multiple satuan → modal muncul
- [x] Pilih satuan → item ditambah dengan harga benar
- [x] Edit satuan item existing → harga terupdate
- [x] Cart persistence dengan satuan & harga → localStorage OK
- [x] Single satuan product → modal tidak muncul
- [x] Multiple satuan tampil dengan format "Satuan - Harga"
- [x] Harga per satuan berbeda → terekam dengan benar

## Performance Note
- Modal di-generate dinamis setiap kali user add multi-satuan item
- Tidak ada hardcoding satuan
- Data dari database via get_products.php
- Efisien untuk produk dengan 2-10 satuan

## Future Enhancement
- Bisa tambah catatan konversi di modal (misal "1 sak = 5kg")
- Bisa show stock per satuan
- Rekomendasi satuan based on popular sales
- Bulk discount per satuan

## Status
✅ COMPLETED - Multisatuan dengan harga berbeda sudah fully functional
