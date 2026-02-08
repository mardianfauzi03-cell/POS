# ⚡ Quick Fix Script - Upgrade File Test ke Offline

Gunakan script PowerShell ini untuk mengupgrade semua file test ke offline mode.

## 🔧 Langkah-Langkah

### Option 1: Gunakan PowerShell Script
Jalankan di PowerShell (sebagai Admin):

```powershell
# Copy-paste script di bawah ini ke PowerShell
$rootPath = "C:\xampp\htdocs\pos beras"

# Array file yang perlu diupdate
$testFiles = @(
    "$rootPath\test_add_product.html",
    "$rootPath\test_bootstrap.html",
    "$rootPath\test_dropdown_verify.html",
    "$rootPath\test_fungsi_produk.html",
    "$rootPath\panduan_dropdown.html",
    "$rootPath\TEST_POPUP_KONFIRMASI.html",
    "$rootPath\modules\products\debug_kategori.php",
    "$rootPath\modules\products\diagnostic_delete.php",
    "$rootPath\modules\products\FINAL_TEST_DELETE_FIXED.php",
    "$rootPath\modules\products\test_onclick_simple.php",
    "$rootPath\modules\products\test_quote_escaping.php",
    "$rootPath\modules\products\test_all_deletes.php",
    "$rootPath\modules\products\MANUAL_DELETE_TEST.php",
    "$rootPath\modules\products\DEBUG_DELETE_COMPREHENSIVE.php"
)

foreach ($file in $testFiles) {
    if (Test-Path $file) {
        $content = Get-Content $file -Raw
        
        # Replace CDN Bootstrap CSS
        $content = $content -replace 'https://cdn\.jsdelivr\.net/npm/bootstrap@5\.3\.0/dist/css/bootstrap\.min\.css', 
            '../../assets/vendor/bootstrap/css/bootstrap.min.css'
        $content = $content -replace 'https://cdn\.jsdelivr\.net/npm/bootstrap@5\.3\.0/dist/css/bootstrap\.min\.css', 
            '../assets/vendor/bootstrap/css/bootstrap.min.css'
        
        # Replace CDN Bootstrap JS
        $content = $content -replace 'https://cdn\.jsdelivr\.net/npm/bootstrap@5\.3\.0/dist/js/bootstrap\.bundle\.min\.js', 
            '../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js'
        $content = $content -replace 'https://cdn\.jsdelivr\.net/npm/bootstrap@5\.3\.0/dist/js/bootstrap\.bundle\.min\.js', 
            '../assets/vendor/bootstrap/js/bootstrap.bundle.min.js'
        
        # Replace CDN Font Awesome
        $content = $content -replace 'https://cdnjs\.cloudflare\.com/ajax/libs/font-awesome/6\.0\.0/css/all\.min\.css', 
            '../../assets/vendor/fontawesome/css/all.min.css'
        $content = $content -replace 'https://cdnjs\.cloudflare\.com/ajax/libs/font-awesome/6\.0\.0/css/all\.min\.css', 
            '../assets/vendor/fontawesome/css/all.min.css'
        
        # Replace CDN jQuery
        $content = $content -replace 'https://code\.jquery\.com/jquery-3\.6\.0\.min\.js', 
            '../../assets/vendor/jquery/jquery-3.6.0.min.js'
        
        Set-Content $file -Value $content
        Write-Host "✅ Updated: $file"
    } else {
        Write-Host "⚠️ File not found: $file"
    }
}

Write-Host "✅ Semua file test sudah diupdate ke offline mode!"
```

### Option 2: Manual Update

Edit setiap file dan ganti:

#### Bootstrap CSS
```
❌ Dari: https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css
✅ Ke:   ../../assets/vendor/bootstrap/css/bootstrap.min.css
        (atau ../assets/vendor/bootstrap/css/bootstrap.min.css untuk file di subfolder)
```

#### Bootstrap JS
```
❌ Dari: https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js
✅ Ke:   ../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js
```

#### Font Awesome
```
❌ Dari: https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css
✅ Ke:   ../../assets/vendor/fontawesome/css/all.min.css
```

#### jQuery
```
❌ Dari: https://code.jquery.com/jquery-3.6.0.min.js
✅ Ke:   ../../assets/vendor/jquery/jquery-3.6.0.min.js
```

---

## 📋 File-File yang Perlu Diupdate

### Root Level (6 file):
- [ ] `test_add_product.html`
- [ ] `test_bootstrap.html`
- [ ] `test_dropdown_verify.html`
- [ ] `test_fungsi_produk.html`
- [ ] `panduan_dropdown.html`
- [ ] `TEST_POPUP_KONFIRMASI.html`

### modules/products/ (8 file):
- [ ] `debug_kategori.php`
- [ ] `diagnostic_delete.php`
- [ ] `FINAL_TEST_DELETE_FIXED.php`
- [ ] `test_onclick_simple.php`
- [ ] `test_quote_escaping.php`
- [ ] `test_all_deletes.php`
- [ ] `MANUAL_DELETE_TEST.php`
- [ ] `DEBUG_DELETE_COMPREHENSIVE.php`

---

## ✅ Verifikasi

Setelah update, verifikasi dengan:

1. **Open file di browser**:
   ```
   http://localhost/pos%20beras/test_bootstrap.html
   ```

2. **Inspect di DevTools** (F12):
   - Buka Network tab
   - Cari apakah masih ada request ke `cdn.jsdelivr.net` atau `cdnjs.cloudflare.com`
   - Seharusnya hanya ke `localhost`

3. **Test offline**:
   - Matikan internet
   - Refresh halaman
   - Seharusnya masih tampil sempurna

---

## 📌 Catatan

- Setelah update, **clear browser cache** (Ctrl + Shift + Delete)
- Gunakan **Hard Reload** (Ctrl + F5) untuk memastikan cache lama tidak digunakan
- Jika ada error 404 di console, berarti path relativo salah

---

## 🗑️ Optional: Hapus File Test (Recommended)

Jika tidak lagi digunakan, hapus file test untuk membuat folder lebih rapi:

```powershell
# Hapus file test di root
Remove-Item "C:\xampp\htdocs\pos beras\test_*.html"
Remove-Item "C:\xampp\htdocs\pos beras\TEST_*.html"
Remove-Item "C:\xampp\htdocs\pos beras\panduan_*.html"

# Hapus file test di modules/products
Remove-Item "C:\xampp\htdocs\pos beras\modules\products\debug_*.php"
Remove-Item "C:\xampp\htdocs\pos beras\modules\products\test_*.php"
Remove-Item "C:\xampp\htdocs\pos beras\modules\products\FINAL_*.php"
Remove-Item "C:\xampp\htdocs\pos beras\modules\products\MANUAL_*.php"
Remove-Item "C:\xampp\htdocs\pos beras\modules\products\DEBUG_*.php"
Remove-Item "C:\xampp\htdocs\pos beras\modules\products\diagnostic_*.php"
```

---

**Update Date**: 18 Januari 2026
**Status**: Ready for cleanup
