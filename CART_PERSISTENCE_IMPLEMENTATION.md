# Implementasi Cart Persistence untuk Modul Pembelian

## Tanggal Implementasi
8 Februari 2026

## Deskripsi Fitur
Implementasi fitur **Cart Persistence** pada modul pembelian sehingga item yang telah dimasukkan ke dalam keranjang pembelian tidak akan hilang ketika:
- Halaman di-refresh (F5)
- Browser ditutup dan dibuka kembali
- Program direstart
- User melakukan aktivitas lain (selama dalam hari yang sama)

## Implementasi Detail

### 1. LocalStorage Key
```javascript
const PURCHASE_CART_STORAGE_KEY = 'purchase_cart_' + new Date().toISOString().split('T')[0];
```
- Menggunakan localStorage browser dengan key unik per hari (format: `purchase_cart_2026-02-08`)
- Setiap hari akan membuat key baru, sehingga data otomatis "reset" di hari berikutnya
- Data persisten selama satu hari penuh

### 2. Fungsi-Fungsi Baru

#### a. `loadCartFromStorage()`
- Dipanggil saat halaman pertama kali load (DOMContentLoaded)
- Membaca data dari localStorage
- Mengembalikan cart ke state sebelumnya
- Memicu `updateCartDisplay()` untuk menampilkan items

#### b. `saveCartToStorage()`
- Dipanggil setiap kali cart dimodifikasi:
  - Setelah `addToCart()`
  - Setelah `updateQtyDirect()`
  - Setelah `removeFromCart()`
- Menyimpan cart array ke localStorage dalam format JSON

#### c. `clearCartFromStorage()`
- Dipanggil saat cart dihapus:
  - Setelah `submitPurchase()` berhasil
  - Saat `clearCartAndForm()` dipanggil
- Menghapus data dari localStorage

#### d. `clearCartAndForm()` (BARU)
- Tombol "Bersihkan Keranjang" di modal footer
- Menanyakan konfirmasi kepada user
- Menghapus semua items dari cart
- Reset form untuk pembelian baru
- Membaharui tampilan cart

### 3. Perubahan pada Modal

#### Header
- Tetap sama: "Form Pembelian Baru"

#### Footer (DIUBAH)
Sebelum:
- Tombol "Batal"
- Tombol "Simpan Pembelian"

Sesudah:
- Tombol "Bersihkan Keranjang" (warna warning/kuning)
- Tombol "Batal"
- Tombol "Simpan Pembelian" (warna primary/biru)

### 4. Pemberitahuan di Halaman Utama
- **Element baru**: `#cartPersistenceNotification`
- Tampil otomatis jika ada items di cart saat halaman dimuat
- Isi: Notifikasi bahwa ada items dari sesi sebelumnya
- Tombol quick action: "Lanjutkan Pembelian"
- Dapat ditutup dengan tombol "X"

### 5. Flow Pembelian (Updated)

**Skenario 1: Pembelian Normal**
```
1. User klik "Tambah Pembelian Baru"
2. Modal form terbuka dengan cart kosong (atau items dari session sebelumnya)
3. User menambah items ke cart
   → setiap item disimpan ke localStorage
4. Jika user refresh/close/restart:
   → items tetap tersimpan
   → notifikasi muncul saat load ulang
5. User lanjutkan pembelian + klik "Simpan Pembelian"
   → data disimpan ke database
   → cart dikosongkan dari localStorage
   → redirect ke print preview

**Skenario 2: User Ingin Mulai Ulang**
```
1. User klik "Bersihkan Keranjang"
2. Sistem minta konfirmasi
3. Jika ya:
   → cart dikosongkan
   → localStorage dihapus
   → form di-reset
   → ready untuk pembelian baru
4. Jika tidak:
   → tidak ada perubahan

## Files yang Diubah

### 1. `modules/purchases/purchases.php`
- **Perubahan**: Tambah notification div dan button "Bersihkan Keranjang"
- **Baris**: 105-119 (notification div)
- **Baris**: 353-360 (modal footer dengan button baru)

### 2. `assets/js/modules/purchases/purchases.js`
- **Perubahan 1**: Update DOMContentLoaded listener (baris 13-27)
  - Tambah logika untuk show notification jika cart ada
  
- **Perubahan 2**: Fix modal shown.bs.modal event (baris 128-147)
  - Ubah dari "clear cart saat modal shown" menjadi "preserve cart"
  - Tambah event listener untuk hide.bs.modal
  
- **Perubahan 3**: Tambah function clearCartAndForm() (baris 437-468)
  - Fungsi baru untuk clear cart dengan konfirmasi
  - Reset form dan localStorage
  - Alert konfirmasi sebelum clear

## Lifecycle Data

### Penyimpanan
1. **Saat penambahan item**: `addToCart()` → `saveCartToStorage()`
2. **Saat perubahan qty**: `updateQtyDirect()` → `saveCartToStorage()`
3. **Saat penghapusan item**: `removeFromCart()` → `saveCartToStorage()`

### Penghapusan
1. **Saat simpan berhasil**: `submitPurchase()` → `clearCartFromStorage()`
2. **Saat user klik clear**: `clearCartAndForm()` → `clearCartFromStorage()`
3. **Saat hari berganti**: LocalStorage key otomatis berubah (old data tidak terakses)

### Loading
1. **Saat halaman pertama kali load**: `DOMContentLoaded` → `loadCartFromStorage()`
2. **Saat modal ditampilkan**: Tetap preserve cart (tidak di-clear)
3. **Saat modal ditutup**: Cart tetap di-simpan (ready untuk session berikutnya)

## Browser Compatibility
- ✅ Chrome/Chromium
- ✅ Firefox
- ✅ Safari
- ✅ Edge
- ✅ Semua browser yang mendukung localStorage

## Notes
- Data disimpan dalam JSON format di browser localStorage
- Setiap browser dan device memiliki localStorage terpisah
- Data hanya tersimpan selama satu hari (reset otomatis di tengah malam)
- Jika user clear browser cache/cookies, data cart akan hilang
- Kapasitas localStorage ~5-10MB (cukup untuk ribuan items)

## Testing Checklist
- ✅ Add items ke cart
- ✅ Refresh halaman - items masih ada
- ✅ Close tab/browser - buka lagi - items masih ada
- ✅ Ubah qty item - simpan ke localStorage
- ✅ Hapus item - update localStorage
- ✅ Klik "Bersihkan Keranjang" - cart kosong
- ✅ Notification muncul jika ada items dari session lalu
- ✅ Simpan pembelian - cart otomatis dikosongkan
- ✅ Hari baru - cart otomatis kosong (key localStorage baru)
