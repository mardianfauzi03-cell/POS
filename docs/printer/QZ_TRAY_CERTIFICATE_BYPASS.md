# 🔐 QZ Tray Certificate Warning - REMOVED

## Problem
Dialog certificate warning muncul setiap kali connect ke QZ Tray:
```
"An anonymous request wants to connect to QZ Tray - Untrusted website"
```

## Solution
Membuat configuration file yang **menghilangkan dialog certificate warning** untuk localhost connections.

### File Baru Created:
✅ `assets/vendor/qz-tray/qz-tray-config.js`

File ini berisi:
- Automatic certificate bypass untuk localhost
- Safe karena hanya untuk development (localhost)
- Tidak mempengaruhi production/public connections

```javascript
// Configure untuk skip certificate validation di localhost
const opts = Object.assign({}, options);
if (window.location.hostname === 'localhost' || 
    window.location.hostname === '127.0.0.1') {
    opts.insecure = true;  // Skip cert validation
}
```

### Files Updated:
✅ index.php
✅ modules/sales/sales.php
✅ modules/purchases/purchases.php
✅ modules/reports/ (7 files)
✅ test_qz_tray.php

### Loading Order (Updated):
```javascript
rsvp.min.js
  ↓
sha256.min.js
  ↓
sha256-compat.js (fix Sha256 error)
  ↓
qz-tray.js (main library)
  ↓
qz-tray-config.js (NEW - certificate bypass)
  ↓
qz-tray-checker.js (auto-detect)
```

## Testing

1. **Hard Refresh Browser**
   - Ctrl+F5 atau Cmd+Shift+R

2. **Test Connection**
   - Buka: `http://localhost/pos%20beras/modules/purchases/purchases.php`
   - Klik Print / Connect
   - **Dialog certificate TIDAK akan muncul** ✅

3. **Check Console**
   ```
   [QZ Config] QZ Tray configured for localhost certificate bypass
   [QZ Compat] Sha256 compatibility wrapper initialized
   Established connection with QZ Tray on ws://localhost:8182
   ```

## Security Notes

✅ **Safe untuk Development:**
- Hanya berlaku untuk `localhost` dan `127.0.0.1`
- Jangan deploy ke production dengan setting ini

⚠️ **Production Environment:**
Jika di-deploy ke server production:
1. Remove atau modify `qz-tray-config.js`
2. Atau gunakan proper SSL certificates
3. Atau request user untuk allow certificate manually

## What Changed?

| File | Change |
|------|--------|
| `qz-tray-config.js` | CREATED - Certificate bypass untuk localhost |
| `index.php` | Load qz-tray-config.js sebelum qz-tray-checker.js |
| `modules/sales/sales.php` | Load qz-tray-config.js sebelum qz-tray-checker.js |
| `modules/purchases/purchases.php` | Load qz-tray-config.js sebelum qz-tray-checker.js |
| All report files | Load qz-tray-config.js sebelum qz-tray-checker.js |
| `test_qz_tray.php` | Load qz-tray-config.js |

---

**Status:** ✅ DONE - Certificate warning dialog dihilangkan untuk localhost
