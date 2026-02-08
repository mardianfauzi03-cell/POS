# Implementasi Modal Kembalian - Dokumentasi

## Ringkasan Perubahan
Mengganti alert popup "Penjualan berhasil! Struk siap dicetak." dengan tampilan modal kembalian yang menarik untuk transaksi tunai (cash).

## File yang Dimodifikasi

### 1. **modules/sales/sales.php**
#### Penambahan Modal HTML (lines 744-793)
- Membuat modal baru dengan ID `kembalianModal`
- Styling gradient hijau (success color) dengan animasi smooth
- Menampilkan komponen:
  - ✅ Icon check-circle dengan animasi scale
  - ✅ Judul "Penjualan Berhasil!"
  - ✅ Nomor Struk (modalReceiptNumber)
  - ✅ Total Transaksi (modalTotalDisplay)
  - ✅ Uang Tunai (modalPaymentDisplay)
  - ✅ **KEMBALIAN** dengan ukuran besar dan pulsing animation (modalKembalianAmount)
  - ✅ Tombol "Selesai" untuk menutup modal
  - ✅ Status "Struk sedang dicetak..."

#### Penambahan CSS Animations (lines 532-556)
```css
@keyframes scaleIn {
    from {
        opacity: 0;
        transform: scale(0.3);
    }
    to {
        opacity: 1;
        transform: scale(1);
    }
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes pulse {
    0%, 100% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.05);
    }
}

#kembalianModal .modal-content {
    animation: slideUp 0.5s ease-out;
}

#modalKembalianAmount {
    animation: pulse 1s ease-in-out infinite;
}
```

### 2. **assets/js/modules/sales/payment.js**
#### Modifikasi submitPayment() function (lines 275-300)
Mengganti logika response handling:
- **Sebelum**: Langsung redirect ke `sales.php?autoprint=1` tanpa popup
- **Sesudah**: 
  - Menutup payment modal terlebih dahulu
  - Jika `payment_method === 'cash'`: Tampilkan kembalian modal
  - Jika `payment_method === 'piutang'`: Redirect langsung ke autoprint

#### Penambahan Helper Functions (lines 386-452)

##### 1. formatCurrency(value)
```javascript
function formatCurrency(value) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(value);
}
```
- Format angka ke format Rupiah Indonesia
- Digunakan untuk menampilkan total, uang tunai, dan kembalian

##### 2. window.showKembalianModal(transactionData)
```javascript
window.showKembalianModal = function showKembalianModal(transactionData) {
    // Update modal dengan data transaksi
    // - Receipt number
    // - Total
    // - Payment amount
    // - Change amount
    
    // Tampilkan modal dengan backdrop static
    // Auto-close setelah 8 detik -> closeKembalianModal()
}
```
- Menerima data transaksi dari process_sale.php
- Update setiap elemen dengan data terformat
- Show modal dengan `backdrop: 'static'` (tidak bisa ditutup dengan klik luar)
- Auto-close setelah 8 detik

##### 3. window.closeKembalianModal()
```javascript
window.closeKembalianModal = function closeKembalianModal() {
    // Tutup modal kembalian
    // Redirect ke sales.php?autoprint=1 untuk print receipt
}
```
- Menutup modal kembalian secara proper
- Redirect ke autoprint untuk cetak struk

### 3. **modules/sales/process_sale.php** (Sudah dimodifikasi sebelumnya)
Response JSON yang dikirim ke frontend:
```php
{
    'success': true,
    'message': 'Penjualan berhasil! Struk siap dicetak.',
    'receipt_number': 'STR202401100001',
    'total': 150000,
    'payment': 200000,
    'change': 50000,
    'payment_method': 'cash'
}
```

## Alur Kerja

### Transaksi Tunai (Cash):
1. User input pembayaran di payment modal
2. Klik "Selesai & Print"
3. submitPayment() mengirim data ke process_sale.php
4. Backend process dan return JSON response
5. payment.js mendeteksi `payment_method === 'cash'`
6. **showKembalianModal()** dipanggil
7. Modal kembalian ditampilkan dengan animasi:
   - ✅ Icon check-circle scale in
   - ✅ Modal slide up
   - ✅ Kembalian amount pulsing
8. User lihat detail transaksi & kembalian
9. Auto-close setelah 8 detik ATAU user klik "Selesai"
10. closeKembalianModal() dipanggil
11. Redirect ke sales.php?autoprint=1 → Receipt di-print otomatis

### Transaksi Piutang:
1. User pilih "Piutang" di payment modal
2. Klik "Selesai & Print"
3. submitPayment() mengirim data
4. Backend process dan return JSON response
5. payment.js mendeteksi `payment_method !== 'cash'`
6. Direct redirect ke sales.php?autoprint=1 (no kembalian modal)
7. Receipt di-print otomatis

## Fitur & Keunggulan

✅ **Desain Menarik**
- Gradient hijau (success color) Bootstrap
- Border radius smooth (20px)
- Shadow effect untuk depth
- Backdrop blur untuk detail area

✅ **Animasi Smooth**
- Scale in untuk icon
- Slide up untuk modal
- Pulsing animation untuk kembalian (eye-catching)

✅ **User Experience**
- Static backdrop (tidak bisa ditutup dengan klik luar)
- Keyboard tidak bisa dismiss (sesuai intent)
- Auto-close setelah 8 detik
- Tombol "Selesai" untuk close manual

✅ **Format & Accessibility**
- Menampilkan nomor struk
- Total transaksi jelas
- Uang tunai tertera
- **Kembalian** dengan size 48px, bold, pulsing
- Status "Struk sedang dicetak..."

✅ **Integrasi Sempurna**
- Hanya untuk transaksi cash
- Piutang bypass kembalian modal
- Auto-print setelah modal close
- Responsif dengan perubahan backend

## Testing Checklist

- [ ] Login ke POS
- [ ] Buat transaksi dengan produk
- [ ] Pembayaran cash, klik "Selesai & Print"
- [ ] Verify kembalian modal muncul
- [ ] Check nomor struk ditampilkan
- [ ] Check total/uang tunai/kembalian sesuai
- [ ] Check animasi icon & pulsing kembalian
- [ ] Wait 8 detik untuk auto-close
- [ ] Verify redirect ke autoprint & print works
- [ ] Test manual close dengan "Selesai" button
- [ ] Test transaksi piutang (bypass kembalian modal)

## Catatan Teknis

### Data Flow
```
Frontend (payment.js) 
  → POST process_sale.php 
  → JSON response 
  → showKembalianModal(data) 
  → Update DOM elements 
  → Auto-close/Manual close 
  → closeKembalianModal() 
  → Redirect autoprint
```

### Modal Properties
- **ID**: kembalianModal
- **Backdrop**: Static (tidak bisa dismiss)
- **Keyboard**: Disabled
- **Auto-close**: 8 detik
- **Size**: modal-dialog-centered

### Elemen Modal yang Updated
- `#modalReceiptNumber`: Nomor struk
- `#modalTotalDisplay`: Total transaksi (formatted)
- `#modalPaymentDisplay`: Uang tunai (formatted)
- `#modalKembalianAmount`: Kembalian (formatted) + pulsing

### Currency Format
- Menggunakan `Intl.NumberFormat('id-ID', ...)`
- Format: "Rp 150.000" (Rupiah dengan separator ribuan)
- 0 decimal places (IDR tidak perlu cent)
