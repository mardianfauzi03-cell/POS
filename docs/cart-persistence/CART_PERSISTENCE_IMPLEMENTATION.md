# Cart Persistence untuk Modul Pembelian - Implementasi Lengkap

## 📋 Ringkasan Fitur

Cart persistence memungkinkan item yang ditambahkan ke keranjang pembelian akan **tetap tersimpan** bahkan jika:
- ✅ Form pembelian ditutup
- ✅ Browser ditutup
- ✅ Browser di-refresh
- ✅ Komputer di-restart

Item hanya akan **dihapus** jika user:
- 🔴 Klik tombol hapus (trash icon) untuk item tertentu
- 🔴 Klik tombol "Simpan Pembelian" (data saved + cart cleared)

---

## 🔧 Implementasi Teknis

### 1. **Storage Key**
```javascript
const PURCHASE_CART_STORAGE_KEY = 'purchase_cart_' + new Date().toISOString().split('T')[0];
```
- Menggunakan **localStorage** browser untuk penyimpanan persistent
- Key unik per hari (format: `purchase_cart_YYYY-MM-DD`)
- Setiap hari baru, cart dimulai kosong (otomatis reset harian)

### 2. **Lifecycle Fungsi**

#### Saat Page Load (`DOMContentLoaded`):
```javascript
document.addEventListener('DOMContentLoaded', function() {
    loadCartFromStorage();  // Restore cart dari localStorage
    initializePurchaseForm();
    setupEventListeners();
});
```

#### Load Cart dari Storage:
```javascript
function loadCartFromStorage() {
    const savedCart = localStorage.getItem(PURCHASE_CART_STORAGE_KEY);
    if (savedCart) {
        cart = JSON.parse(savedCart);
        updateCartDisplay();  // Tampilkan cart
    }
}
```

#### Save Cart ke Storage:
- Dipanggil otomatis setelah:
  - ✅ Menambah item (`addToCart()`)
  - ✅ Mengubah qty (`updateQtyDirect()`)
  - ✅ Menghapus item (`removeFromCart()`)

```javascript
function saveCartToStorage() {
    localStorage.setItem(PURCHASE_CART_STORAGE_KEY, JSON.stringify(cart));
}
```

#### Clear Cart dari Storage:
- Hanya dipanggil setelah **berhasil menyimpan** pembelian

```javascript
function submitPurchase() {
    // ... validation & save ...
    if (data.success) {
        cart = [];
        clearCartFromStorage();  // Bersihkan hanya setelah save
        window.location.href = 'purchases.php?show_print=1';
    }
}
```

### 3. **Event Listeners**

#### Modal Shown:
Ketika modal pembelian dibuka, cart di-restore otomatis:
```javascript
addPurchaseModal.addEventListener('shown.bs.modal', function() {
    loadCartFromStorage();  // Restore cart
    resetForm();            // Reset hanya form fields
    setPurchaseDateToNow(dateInput);
});
```

---

## 📊 Data Structure

Cart disimpan sebagai JSON array:
```json
[
  {
    "id": "5",
    "name": "Beras Premium 5kg",
    "price": 50000,
    "sell_price": 65000,
    "qty": 2
  },
  {
    "id": "8",
    "name": "Beras Sushi 10kg",
    "price": 85000,
    "sell_price": 105000,
    "qty": 1
  }
]
```

**Disimpan di:**
- Browser `localStorage` dengan key: `purchase_cart_2026-02-08`

---

## ✨ User Experience Flow

### Scenario 1: Menambah Item → Close Browser → Buka Lagi
1. User buka halaman pembelian
2. Klik "Tambah Pembelian" → Modal terbuka
3. Pilih produk, input qty, klik "Tambah ke Keranjang"
   - ✅ Item muncul di tabel cart
   - ✅ Item **disimpan** ke localStorage
4. User tutup modal (atau close browser)
5. User buka halaman pembelian lagi
   - ✅ Cart **tetap ada** dengan item yang sama
   - Qty bisa diubah
   - Item bisa dihapus

### Scenario 2: Ubah Qty → Refresh → Masih Ada
1. Item di cart, qty = 2
2. User ubah qty jadi 5
   - ✅ Disimpan otomatis ke localStorage
3. User refresh page (F5)
   - ✅ Cart & qty tetap = 5

### Scenario 3: Simpan Pembelian
1. Cart ada items
2. User klik "Simpan Pembelian"
   - ✅ Data disimpan ke database
   - ✅ Cart **dihapus** dari localStorage
   - ✅ Modal ditutup
   - ✅ Redirect ke print preview
3. User buka modal baru
   - ✅ Cart kosong (siap untuk pembelian baru)

### Scenario 4: Hapus Item
1. Cart ada 2 items
2. User klik trash icon di item pertama
   - ✅ Item dihapus dari cart
   - ✅ Disimpan otomatis ke localStorage
3. Jika refresh, item tetap hilang

---

## 🧪 Testing Checklist

- [ ] Tambah item → tutup modal → buka lagi → item masih ada
- [ ] Tambah item → refresh page (F5) → item masih ada
- [ ] Tambah item → close browser → buka browser → item masih ada
- [ ] Ubah qty item → refresh → qty tetap terupdate
- [ ] Hapus item → refresh → item tetap hilang
- [ ] Simpan pembelian → buka modal baru → cart kosong (ready untuk pembelian baru)
- [ ] Ganti hari (besok) → buka halaman → cart kosong (storage key berbeda)

---

## 📝 File yang Dimodifikasi

### `assets/js/modules/purchases/purchases.js`
**Perubahan:** Memperbaiki event listener `shown.bs.modal`

**Sebelum:**
```javascript
addPurchaseModal.addEventListener('shown.bs.modal', function() {
    console.log('Modal shown, clearing cart');
    cart = [];  // ❌ Ini membersihkan cart!
    updateCartDisplay();
    resetForm();
});
```

**Sesudah:**
```javascript
addPurchaseModal.addEventListener('shown.bs.modal', function() {
    console.log('Modal shown - restoring saved cart');
    loadCartFromStorage();  // ✅ Restore cart dari storage
    // ✅ Hanya reset form, jangan clear cart
    resetForm();
    setPurchaseDateToNow(dateInput);
});
```

---

## 🔍 Debugging

Jika cart tidak persist, buka **Developer Console** (F12):

### Check localStorage:
```javascript
// Di console browser:
localStorage.getItem('purchase_cart_2026-02-08')
// Output: JSON array jika ada cart

// Lihat semua keys:
Object.keys(localStorage).filter(k => k.includes('purchase_cart'))
```

### Check cart variable:
```javascript
// Di console browser:
console.log(cart)
// Output: Array of items
```

### Clear cache manually:
```javascript
// Di console browser:
localStorage.removeItem('purchase_cart_2026-02-08')
// Atau clear semua:
localStorage.clear()
```

---

## 🚀 Fitur Bonus: Auto Reset Harian

Cart otomatis **reset setiap hari** karena storage key berisi tanggal:
- Hari 1 (8 Feb): `purchase_cart_2026-02-08`
- Hari 2 (9 Feb): `purchase_cart_2026-02-09` (storage baru, cart kosong)

Ini mencegah accumulation of data jika user tidak simpan pembelian.

---

## 📌 Notes

- Implementasi **tidak perlu backend** - semuanya di client-side localStorage
- **Tidak ada risiko data loss** jika user lupa simpan (data ada di localStorage)
- **Sesuai kebutuhan user**: hanya hapus saat "Simpan Pembelian" atau user klik delete

