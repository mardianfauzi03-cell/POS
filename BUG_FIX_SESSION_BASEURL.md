# ✅ Bug Fix - Session dan BASE_URL Issues

## 🐛 Error yang Diperbaiki

### Error 1: Undefined array key "peran"
```
Warning: Undefined array key "peran" in D:\laragon\www\pos beras\modules\log_aktivitas\log_aktivitas.php on line 11
```

**Penyebab**: Session menggunakan key `'role'` bukan `'peran'`

**Solusi**: Ubah dari `$_SESSION['peran']` menjadi `$_SESSION['role']`

### Error 2: Undefined constant "BASE_URL"
```
Fatal error: Uncaught Error: Undefined constant "BASE_URL" in D:\laragon\www\pos beras\modules\log_aktivitas\log_aktivitas.php:12
```

**Penyebab**: `BASE_URL` digunakan sebelum didefinisikan

**Solusi**: Definisikan `BASE_URL` sebelum menggunakannya di header redirect

---

## 📝 Perubahan yang Dilakukan

### File: `modules/log_aktivitas/log_aktivitas.php`

**Sebelum**:
```php
<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: " . BASE_URL . "login.php");  // ❌ BASE_URL belum didefinisikan
    exit;
}

if ($_SESSION['peran'] !== 'admin' && $_SESSION['peran'] !== 'manager') {  // ❌ 'peran' salah
    header("Location: " . BASE_URL . "index.php");
    exit;
}

// Define BASE_URL if not already defined
if (!defined('BASE_URL')) {
    define('BASE_URL', '/pos%20beras/');  // ❌ Terlalu lambat
}
```

**Sesudah**:
```php
<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Define BASE_URL if not already defined  ✅ Didefinisikan LEBIH DULU
if (!defined('BASE_URL')) {
    define('BASE_URL', '/pos%20beras/');
}

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: " . BASE_URL . "auth/login.php");  ✅ BASE_URL sudah ada
    exit;
}

// Check if user has admin or manager role
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'manager')) {  ✅ Gunakan 'role'
    header("Location: " . BASE_URL . "index.php");
    exit;
}
```

### File: `modules/penyesuaian_stok/penyesuaian_stok.php`

Perubahan yang sama seperti di atas.

---

## ✅ Hasil Perbaikan

| Modul | Status |
|-------|--------|
| Log Aktivitas | ✅ Fixed |
| Penyesuaian Stok | ✅ Fixed |

---

## 🔍 Verifikasi

Kedua modul sekarang bisa diakses tanpa error:
- ✅ `http://localhost/pos%20beras/modules/log_aktivitas/log_aktivitas.php`
- ✅ `http://localhost/pos%20beras/modules/penyesuaian_stok/penyesuaian_stok.php`

---

## 📌 Key Learning Points

### 1. Session Keys Consistency
Penting untuk memahami key names yang digunakan dalam `$_SESSION`:
- Di login: `$_SESSION['role'] = $user['peran'];`
- Di cek: `if ($_SESSION['role'] === 'admin')`
- ❌ Jangan: `$_SESSION['peran']` (ini tidak ada)

### 2. Constant Definition Order
Konstanta harus didefinisikan SEBELUM digunakan:
```php
// ✅ BENAR
if (!defined('BASE_URL')) {
    define('BASE_URL', '/pos%20beras/');
}
header("Location: " . BASE_URL . "page.php");  // Bisa digunakan

// ❌ SALAH
header("Location: " . BASE_URL . "page.php");  // Error: BASE_URL tidak defined
if (!defined('BASE_URL')) {
    define('BASE_URL', '/pos%20beras/');
}
```

### 3. Login Path Correction
Update login path dari:
- ❌ `login.php` → ✅ `auth/login.php`

Ini sesuai dengan struktur folder yang ada di project.

---

## 🔧 Testing

Untuk memastikan fix bekerja:

1. **Akses tanpa login**:
   - Seharusnya redirect ke `auth/login.php` ✅
   
2. **Login sebagai non-admin**:
   - Seharusnya redirect ke `index.php` ✅
   
3. **Login sebagai admin/manager**:
   - Seharusnya bisa akses modul ✅

---

## 📚 Related Files Modified

```
✅ modules/log_aktivitas/log_aktivitas.php
✅ modules/penyesuaian_stok/penyesuaian_stok.php
```

---

## 🎯 Status: RESOLVED ✅

Semua error sudah diperbaiki dan modul siap digunakan.

