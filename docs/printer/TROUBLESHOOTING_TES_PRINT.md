# Troubleshooting Tes Print

## Perbaikan yang Dilakukan

### 1. ✅ URL Path Fix di API (`api/test_print.php`)
**Masalah**: URL preview yang dikembalikan relatif dan salah
**Solusi**: Now generate absolute URL menggunakan `$_SERVER` variables

```php
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$preview_url = $protocol . '://' . $host . '/pos%20beras/modules/settings/test_print_preview.php';
```

### 2. ✅ JavaScript Handler Improvement (`modules/settings/settings.php`)
**Perbaikan**:
- Better error handling dengan response.ok check
- Console logging untuk debugging
- URL normalization di client-side
- User feedback dengan pesan sukses/error yang lebih jelas
- Pop-up blocker detection

```javascript
const previewUrl = data.preview_url.startsWith('http') 
    ? data.preview_url 
    : window.location.origin + '/' + data.preview_url.replace(/^\/+/, '');
const win = window.open(previewUrl, 'testprint', ...);
if (!win) {
    alert('⚠️ Pop-up blocked!');
}
```

### 3. ✅ Session Handling di Preview (`modules/settings/test_print_preview.php`)
**Perbaikan**: Pastikan session dapat di-preserve dengan benar

---

## CSS Warning: "-webkit-text-size-adjust"

**Apa itu?**
```
Kesalahan saat menguraikan nilai untuk '-webkit-text-size-adjust'. 
Deklarasi ditiadakan. bootstrap.min.css:5:5749
```

**Penjelasan**:
- Ini adalah **CSS warning**, bukan error
- Muncul dari Bootstrap.min.css (library eksternal)
- Tidak mempengaruhi functionality aplikasi
- Browser akan mengabaikan deklarasi tersebut secara otomatis

**Solusi**:
❌ Tidak perlu diperbaiki - warning ini normal di Bootstrap
✅ ATAU update Bootstrap ke versi terbaru di `assets/vendor/bootstrap/`

---

## Cara Test Tes Print

### Metode 1: Manual Testing
1. **Login ke aplikasi**
2. Buka **Pengaturan** → **Pengaturan Aplikasi** → Tab **"Pengaturan Printer"**
3. Pilih minimal satu printer di dropdown
4. **Klik tombol "Tes Print"**
5. Perhatikan dialog yang muncul

### Metode 2: Debug dengan Console Browser
1. Buka halaman pengaturan printer
2. Tekan **F12** untuk buka DevTools
3. Buka tab **"Console"**
4. Klik tombol "Tes Print"
5. Lihat messages/errors yang ditampilkan
6. Screenshot console output jika ada error

### Metode 3: System Test Page
1. Akses: `http://localhost/pos%20beras/test_print_system.php`
2. Halaman ini akan check:
   - ✅ Session status
   - ✅ Database connection
   - ✅ Tabel pengaturan
   - ✅ Kolom printer yang diperlukan
   - ✅ Session read/write capability

---

## Checklist Debugging

Jika tes print masih belum bisa:

- [ ] Pastikan sudah pilih printer kecil ATAU printer besar di dropdown
- [ ] Buka browser console (F12 → Console tab)
- [ ] Klik tombol "Tes Print"
- [ ] Lihat console messages (seharusnya ada `Test print response:`)
- [ ] Pastikan preview window terbuka (jika tidak, pop-up blocker mungkin aktif)
- [ ] Check halaman `test_print_system.php` untuk system status

---

## API Response Expected

Saat klik "Tes Print", API harus return JSON like:
```json
{
  "success": true,
  "message": "Tes cetak disiapkan untuk printer: [Printer Name]",
  "printer_name": "[Printer Name]",
  "printer_type": "small|large",
  "preview_url": "http://localhost/pos%20beras/modules/settings/test_print_preview.php"
}
```

---

## File yang Dimodifikasi

1. `api/test_print.php` - Fixed URL generation
2. `modules/settings/settings.php` - Improved JS error handling
3. `modules/settings/test_print_preview.php` - Better session handling
4. NEW: `test_print_system.php` - System diagnostics page

---

**Jika masih error, coba:**
1. Clear browser cache (Ctrl+Shift+Del)
2. Reload halaman (Ctrl+F5)
3. Coba di browser lain (Chrome/Firefox)
4. Cek `test_print_system.php` untuk diagnostics

**Support**: Jika perlu bantuan lebih, bagikan screenshot dari:
- Browser console (F12)
- Error messages yang muncul
- Halaman `test_print_system.php`

---

**Terakhir diupdate**: 2026-02-09
