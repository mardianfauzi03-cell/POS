# Fitur Harga Modal Per 1kg - Dokumentasi

## 📋 Ringkasan
Fitur ini menampilkan harga modal per 1kg untuk produk beras yang memiliki informasi berat dalam nama produknya (misal: "ramos 5kg", "Beras Premium 10kg").

## 🎯 Tujuan
Memudahkan analisis harga beli per kilogram untuk produk-produk beras dalam berbagai kemasan.

## ⚙️ Cara Kerja

### 1. Ekstraksi Berat dari Nama Produk
Sistem menggunakan regex pattern untuk mengekstrak angka kg dari nama produk:
```php
// Pattern: (\d+(?:\.\d+)?)\s*kg
// Contoh yang cocok:
- "ramos 5kg" → 5
- "Beras Premium 10kg" → 10
- "Beras Ekonomis 25 kg" → 25
- "Maknyos 2.5kg" → 2.5
```

### 2. Kalkulasi Harga Per Kg
```php
harga_per_kg = harga_modal_total / berat_kg
```

Contoh:
- Beras Ramos 5kg, harga modal Rp 50.000
- Harga per kg = 50.000 / 5 = Rp 10.000/kg

### 3. Tampilan di 4 Lokasi

#### A. Form Pembelian (`purchases.php`)
- **Lokasi**: Di bawah input Harga Beli dan Harga Jual
- **Tampilan**: Info text berwarna biru dengan icon
- **Contoh**: `ℹ️ Harga modal per 1kg: Rp 10.000`
- **Dinamis**: Berubah saat memilih produk berbeda

#### B. Cetak Pembelian (`print_purchase.php`)
**Format Thermal (58mm/65mm/80mm)**:
- Tampil di bawah detail item (jumlah × harga)
- Format: `(Rp 10.000/kg)` dalam font kecil italic
- Warna abu-abu untuk membedakan dari info utama

**Format A4**:
- Tampil di baris kedua dalam kolom Produk
- Format: `<small>(Rp 10.000/kg)</small>`
- Font kecil, italic, warna abu-abu

#### C. Laporan Stok (`stock_report.php`)
- **Lokasi**: Baris kedua di kolom Nama Produk
- **Tampilan**: `<small style='font-style: italic; color: #666;'>(Rp 10.000/kg)</small>`
- **Terlihat di**: Browser dan hasil cetak

#### D. Laporan Keuntungan (`profit_report.php`)
- **Lokasi**: Baris kedua di kolom Produk
- **Tampilan**: Sama seperti laporan stok
- **Catatan**: Menggunakan total modal (bukan harga per unit)

## 📁 File yang Dimodifikasi

### 1. Helper Functions (Baru)
**File**: `helpers/price_calculator.php`
**Fungsi**:
```php
- extract_kg_from_name($product_name)
  → Ekstrak berat kg dari nama produk
  
- calculate_price_per_kg($harga_modal, $product_name, $manual_kg = null)
  → Hitung harga per kg
  
- format_price_per_kg($harga_modal, $product_name, $manual_kg = null)
  → Format display "Rp X/kg"
  
- is_rice_product($product_name)
  → Check apakah produk beras (punya info kg)
```

### 2. Form Pembelian
**File**: `modules/purchases/purchases.php`
**Perubahan**:
- Tambah `<small id="pricePerKgInfo">` di bawah input harga

**File**: `assets/js/modules/purchases/purchases.js`
**Fungsi Baru**:
```javascript
- extractKgFromName(productName)
  → Ekstrak kg dari nama (JavaScript version)
  
- updatePricePerKgInfo(productName, modalPrice)
  → Update display harga per kg secara dinamis
```

**Fungsi Dimodifikasi**:
```javascript
- updateProductFields()
  → Tambah call ke updatePricePerKgInfo()
  
- clearProductFields()
  → Clear info harga per kg saat reset
```

### 3. Cetak Pembelian
**File**: `modules/purchases/print_purchase.php`
**Perubahan**:
- Include `helpers/price_calculator.php`
- Tambah display harga per kg di item detail (thermal & A4)
- Format berbeda untuk thermal (inline) vs A4 (baris baru)

### 4. Laporan Stok
**File**: `modules/reports/stock_report.php`
**Perubahan**:
- Include `helpers/price_calculator.php`
- Tambah `<br><small>` di kolom Nama Produk
- Display hanya jika produk punya info kg

### 5. Laporan Keuntungan
**File**: `modules/reports/profit_report.php`
**Perubahan**:
- Include `helpers/price_calculator.php`
- Tambah display di kolom Produk
- Kalkulasi berdasarkan total modal

## 💡 Contoh Penggunaan

### Skenario 1: Pembelian Beras Ramos 5kg
1. Buka menu Pembelian
2. Pilih produk "ramos 5kg"
3. Input harga beli: Rp 50.000
4. **Muncul info**: "ℹ️ Harga modal per 1kg: Rp 10.000"
5. Tambah ke cart dan simpan
6. Cetak → terlihat "(Rp 10.000/kg)" di item

### Skenario 2: Laporan Stok
1. Buka Laporan Stok
2. Produk "Beras Premium 10kg" (modal Rp 90.000)
   - Tampil: "Beras Premium 10kg"
   - Baris 2: "(Rp 9.000/kg)"
3. Produk "Tissu Basah" (bukan beras)
   - Tampil: "Tissu Basah"
   - Tanpa info per kg

### Skenario 3: Laporan Keuntungan
1. Periode: 1-31 Jan 2026
2. Terjual 3 karung "ramos 5kg" @ Rp 50.000 = Rp 150.000
3. Tampil:
   ```
   ramos 5kg
   (Rp 10.000/kg)
   ```

## 🔧 Kustomisasi

### Mengubah Format Display
Edit `helpers/price_calculator.php`:
```php
function format_price_per_kg($harga_modal, $product_name, $manual_kg = null) {
    $price_per_kg = calculate_price_per_kg($harga_modal, $product_name, $manual_kg);
    
    if ($price_per_kg !== null) {
        // Format custom
        return 'Rp ' . number_format($price_per_kg, 0, ',', '.') . ' per kg';
    }
    
    return '';
}
```

### Mendukung Unit Lain (misal: liter)
Tambah fungsi di `helpers/price_calculator.php`:
```php
function extract_liter_from_name($product_name) {
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:liter|L)/i', $product_name, $matches)) {
        return floatval($matches[1]);
    }
    return null;
}
```

### Mengubah Warna Info di Form
Edit `modules/purchases/purchases.php`:
```html
<small id="pricePerKgInfo" class="text-success" style="font-style: italic;"></small>
<!-- Ubah text-info → text-success untuk hijau -->
```

## ⚠️ Catatan Penting

1. **Naming Convention**:
   - Produk HARUS punya format "Xkg" atau "X kg" di nama
   - Case insensitive (5KG, 5kg, 5Kg semua valid)
   - Desimal didukung (2.5kg)

2. **Produk Non-Beras**:
   - Tidak akan tampil harga per kg
   - Tidak ada error, hanya tidak muncul info tambahan

3. **Database**:
   - Tidak ada perubahan struktur database
   - Semua kalkulasi dilakukan on-the-fly

4. **Performance**:
   - Regex matching sangat cepat
   - Tidak ada query tambahan ke database
   - Cocok untuk ratusan produk

## 🐛 Troubleshooting

### Info tidak muncul di form pembelian
**Cek**:
1. Nama produk ada "kg"?
2. Harga modal > 0?
3. Browser console ada error?

**Solusi**:
```javascript
// Tambah console.log di updatePricePerKgInfo()
console.log('Product:', productName, 'Modal:', modalPrice);
```

### Harga per kg salah di cetak
**Cek**:
1. Include helper sudah benar?
2. Variabel `$item['biaya']` terisi?

**Debug**:
```php
// Tambah di print_purchase.php
echo "<!-- DEBUG: " . $item['product_name'] . " - " . $item['biaya'] . " -->";
```

### Tidak tampil di laporan
**Cek**:
1. Helper di-include?
2. PHP error logs?

**Test**:
```php
// Test helper function
var_dump(extract_kg_from_name("ramos 5kg")); // Should return float(5)
```

## 📝 Changelog

**Tanggal**: 3 Februari 2026

**Versi**: 1.0.0

**Perubahan**:
- ✅ Buat helper `price_calculator.php`
- ✅ Tambah display di form pembelian (dinamis)
- ✅ Tambah display di cetak pembelian (thermal + A4)
- ✅ Tambah display di laporan stok
- ✅ Tambah display di laporan keuntungan
- ✅ JavaScript untuk update real-time di form

**Testing**:
- [x] Form pembelian - info muncul saat pilih produk
- [x] Form pembelian - info hilang saat clear
- [x] Cetak thermal - format sesuai
- [x] Cetak A4 - format sesuai
- [x] Laporan stok - tampil untuk beras, tidak untuk non-beras
- [x] Laporan keuntungan - kalkulasi benar

## 🚀 Pengembangan Selanjutnya

Fitur potensial:
1. Tambah kolom `berat_kg` di tabel `produk` untuk override manual
2. Support multi-unit (kg, liter, meter)
3. Grafik perbandingan harga per kg antar supplier
4. Alert jika harga per kg jauh dari rata-rata pasar
5. Export ke Excel dengan kolom harga per kg

---
**Dibuat oleh**: GitHub Copilot  
**Tanggal**: 3 Februari 2026
