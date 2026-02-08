# QUICK REFERENCE: Harga Satuan Terkecil Auto-Sync

## 🎯 Masalah
```
SEBELUM FIX:
┌─ Form Edit Produk ─────────┐     ┌─ Daftar Satuan ─────┐
│ Harga Jual: [4300]         │     │ Satuan | Harga      │
│ (diubah dari 4000)         │     │ pcs    | 4000 ❌    │  
│ Tombol Simpan ➜ CLICK      │     │ (TIDAK BERUBAH)     │
└────────────────────────────┘     └─────────────────────┘

SETELAH FIX:
┌─ Form Edit Produk ─────────┐     ┌─ Daftar Satuan ──────┐
│ Harga Jual: [4300]         │     │ Satuan | Harga       │
│ (diketik) REAL-TIME        │     │ pcs    | 4300 ✅    │
│ (TDK perlu klik Simpan)    │     │ (OTOMATIS BERUBAH)   │
└────────────────────────────┘     └──────────────────────┘
```

## 🔧 Solusi Teknis

### Perubahan 1: Event Listener (products.php)
```javascript
// Sebelum: hanya validasi & update text
input.addEventListener('input', function() {
    // ... validasi
    defaultPriceEl.textContent = 'Rp ' + hargaJual.toLocaleString();
});

// Sesudah: + reload satuan table
input.addEventListener('input', function() {
    // ... validasi
    defaultPriceEl.textContent = 'Rp ' + hargaJual.toLocaleString();
    
    // ✅ BARU: Reload daftar satuan dari database
    if (this.classList.contains('harga-jual-input')) {
        reloadSatuanTableEditKP(productId);
    }
});
```

### Perubahan 2: Data Source (get_product_satuan.php)
```php
// Sebelum: ambil dari produk_satuan (bisa outdated)
SELECT ps.*, s.nama_satuan 
FROM produk_satuan ps 
WHERE ps.produk_id = ?

// Sesudah: ambil harga_jual terbaru dari produk
SELECT satuan_default, harga_jual FROM produk WHERE id = ?
// ✅ SELALU gunakan produk.harga_jual untuk satuan terkecil
```

## 📊 State Management

```
User Action: Edit harga jual input
       │
       ▼
Event: 'input' pada .harga-jual-input
       │
       ▼
Validasi: harga >= harga beli?
       │
       ├─ YES ▶ reloadSatuanTableEditKP(id)
       │
       ▼
AJAX: GET /modules/products/get_product_satuan.php?produk_id=X
       │
       ▼
Server: Query produk.harga_jual terbaru
       │
       ▼
Response: HTML dengan harga satuan terkecil = harga_jual utama
       │
       ▼
DOM: Update tbody#tbodySatuanEditKP{id}
       │
       ▼
UI: ✅ Daftar satuan menampilkan harga baru
```

## 🧪 Testing Checklist

- [ ] Buka menu Manajemen Produk
- [ ] Klik Edit pada produk yang ada satuan konversi
- [ ] Ubah harga jual (contoh: 4000 → 4300)
- [ ] **Amati:** Daftar Satuan harus update otomatis (lihat satuan terkecil)
- [ ] Tidak perlu klik tombol Simpan
- [ ] Ulangi dengan harga berbeda-beda
- [ ] Cek browser console (F12) untuk error

## 📍 Lokasi File yang Dimodifikasi

```
pos beras/
├── modules/products/
│   ├── products.php                    ✏️ EVENT LISTENER (line 703-705)
│   └── get_product_satuan.php          ✏️ DATA SOURCE (line 4-9, 36)
└── FIX_HARGA_SATUAN_OTOMATIS.md        📄 DOKUMENTASI LENGKAP
```

## ⏱️ Performance

- **Event Listener:** Real-time (instant feedback)
- **AJAX Call:** ~100-200ms (tergantung server)
- **Total Response Time:** Terasa instant bagi user

## 🔗 Related Functions

| Function | File | Purpose |
|----------|------|---------|
| `reloadSatuanTableEditKP()` | products.php | Trigger AJAX reload |
| `get_product_satuan.php` | get_product_satuan.php | Render tabel satuan |
| `update_product_inline.php` | update_product_inline.php | Simpan perubahan ke DB |

## 📞 Troubleshooting

**Harga masih tidak berubah?**
1. Hard refresh browser (Ctrl+F5)
2. Cek browser console (F12) untuk error AJAX
3. Verifikasi produk_id parameter di-pass dengan benar
4. Cek bahwa satuan terkecil sudah di-set

**Harga berubah tapi lambat?**
1. Cek kecepatan koneksi server
2. Cek database query performance
3. Monitor network tab di DevTools

