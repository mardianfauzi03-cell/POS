# ✅ QZ TRAY AUTO-DETECTION & STATUS CHECKER

## Status: AUTO-DETECTION IMPLEMENTED ✓

Sistem sekarang otomatis **detect** apakah QZ Tray running dan menampilkan status real-time di sidebar aplikasi.

---

## 🎯 Fitur Utama

### 1. **Auto-Detection saat Login**
- Setiap kali user login, sistem otomatis cek status QZ Tray
- Hasil ditampilkan di sidebar dalam bentuk badge berwarna
- Update real-time (tidak perlu refresh manual)

### 2. **Sidebar Status Indicator**
**Lokasi:** Bagian bawah sidebar (sebelum tombol Logout)

**Tampilan:**
```
┌─────────────────┐
│ Printer         │
│ 🖨️ QZ Aktif     │  ← Hijau (QZ Tray Running)
│     ?           │  ← Tombol untuk Setup Guide
└─────────────────┘
```

**Status:**
- ✅ **Hijau "QZ Tray Aktif"** → QZ Tray running & siap cetak
- ⚠️ **Kuning "QZ Tray Off"** → QZ Tray tidak running

### 3. **Setup Guide Modal**
Klik tombol "?" di sidebar atau "Panduan Setup" di notifikasi untuk membuka modal dengan panduan lengkap:
- Download QZ Tray
- Install
- Setup printer
- Test print

### 4. **Auto-Notification**
Jika QZ Tray tidak running saat login:
- Tampil alert warning di halaman (sekali per session)
- User bisa dismiss atau klik "Panduan Setup"
- User bisa klik "Cek Ulang" untuk re-check status

---

## 📁 File yang Ditambah/Diupdate

### File Baru:
- ✅ `assets/js/qz-tray-checker.js` - Core checker logic

### File Diupdate:
- ✅ `templates/sidebar.php` - Tambah status widget di footer sidebar
- ✅ `index.php` - Load QZ Tray & checker script
- ✅ `modules/sales/sales.php` - Load checker script
- ✅ `modules/purchases/purchases.php` - Load checker script

---

## 🔧 Cara Kerja

### Flow Auto-Detection:

```
User Login
    ↓
Page Load (DOMContentLoaded)
    ↓
checkQZTrayStatus() dipanggil
    ↓
Try: qz.websocket.connect() dengan timeout 2 detik
    ↓
├─→ SUCCESS: Set status = "running" (hijau)
│   ├─→ Update sidebar badge "🖨️ QZ Aktif"
│   └─→ No notification (normal state)
│
└─→ TIMEOUT/ERROR: Set status = "not running" (kuning)
    ├─→ Update sidebar badge "⚠️ QZ Tray Off"
    └─→ Show warning notification (once per session)
```

### User Interaction:

```
Klik "?" di sidebar
    ↓
Modal setup guide terbuka
    ├─→ Download QZ Tray section
    ├─→ Install instructions
    ├─→ Printer setup
    └─→ Test print guide

Klik "Cek Ulang" button
    ↓
checkQZTrayStatus() dipanggil lagi
    ↓
Sidebar badge update otomatis
```

---

## 📊 Functions Reference

### `checkQZTrayStatus()`
**Purpose:** Check if QZ Tray is running
**Returns:** Promise with status object
```javascript
checkQZTrayStatus().then(status => {
    console.log(status.running);    // true atau false
    console.log(status.message);    // status message
});
```

### `displayQZTrayStatus()`
**Purpose:** Display status in sidebar & page
**Called by:** DOMContentLoaded event

### `showQZTrayGuide()`
**Purpose:** Show setup guide modal
**Triggered by:** Click button or notification

### `retryQZTrayStatus()`
**Purpose:** Retry checking status
**Triggered by:** Click "Cek Ulang" button

### `injectQZTrayWidget()`
**Purpose:** Inject status widget into page
**Triggered by:** Auto on dashboard/report pages

---

## 🧪 Test Cases

### Test 1: QZ Tray Running
1. **Start QZ Tray** (icon muncul di system tray)
2. **Login** ke POS
3. ✅ **Expected:** Sidebar menunjukkan "🖨️ QZ Aktif" (hijau)
4. ✅ **Expected:** Tidak ada notification warning
5. ✅ **Expected:** Semua fitur print ready

### Test 2: QZ Tray Not Running
1. **Ensure QZ Tray not running**
2. **Login** ke POS
3. ✅ **Expected:** Sidebar menunjukkan "⚠️ QZ Tray Off" (kuning)
4. ✅ **Expected:** Warning notification muncul
5. ✅ **Expected:** Notification punya tombol "Panduan Setup" & "Cek Ulang"

### Test 3: Start QZ Tray After Login
1. **Login dengan QZ Tray off**
2. ✅ **Expected:** Sidebar kuning, notification muncul
3. **Start QZ Tray**
4. **Klik "Cek Ulang"**
5. ✅ **Expected:** Sidebar otomatis update ke hijau
6. ✅ **Expected:** Notification dismiss

### Test 4: Setup Guide Modal
1. Klik tombol "?" di sidebar
2. ✅ **Expected:** Modal terbuka dengan steps lengkap
3. Klik "Buka Website"
4. ✅ **Expected:** https://qz.io/download/ terbuka di tab baru

### Test 5: Printer Dropdown in Setup
1. Menu Pengaturan → Printer Selection
2. Buat transaksi
3. Klik Cetak
4. ✅ **Expected:** Print ke printer yang dipilih (auto, no dialog)

---

## 🎨 UI/UX Details

### Sidebar Status Widget:
```
┌──────────────────────────────┐
│ Printer                      │
│ 🖨️ QZ Tray Aktif  [?]         │  ← Clickable ?
│ (atau)                       │
│ ⚠️ QZ Tray Off    [?]         │
│                              │
│ [    Logout    ]             │
└──────────────────────────────┘
```

### Alert Notification:
```
┌─────────────────────────────────────────────────┐
│ ⚠️ QZ Tray Tidak Aktif                     [×]   │
│ QZ Tray tidak sedang berjalan. Untuk print      │
│ otomatis tanpa dialog, silakan jalankan         │
│ aplikasi QZ Tray dari Start Menu...             │
│                                                 │
│ [Panduan Setup] [Cek Ulang] [Tutup]             │
└─────────────────────────────────────────────────┘
```

### Modal Setup Guide:
```
╔═══════════════════════════════════════════╗
║   📖 Panduan Setup QZ Tray          [×]   ║
╠═══════════════════════════════════════════╣
║                                           ║
║ 📥 Langkah 1: Download QZ Tray            ║
║    Link: https://qz.io/download/          ║
║                                           ║
║ 💾 Langkah 2: Install QZ Tray             ║
║    1. Double-click installer              ║
║    2. Follow wizard                       ║
║    ...                                    ║
║                                           ║
╠═══════════════════════════════════════════╣
║ [Tutup]          [Buka Website] >>         ║
╚═══════════════════════════════════════════╝
```

---

## ⚙️ Configuration

**No additional setup needed!**

File `qz-tray-checker.js` sudah:
- ✅ Auto-load saat page init
- ✅ Auto-check QZ Tray status
- ✅ Auto-display status di sidebar
- ✅ Auto-show warning jika needed
- ✅ Never repeat warning (per session)

---

## 🚀 Benefits

### For Users:
- ✅ **Know QZ Tray status immediately** - hijau/kuning di sidebar
- ✅ **One-click setup** - click "?" → get full guide
- ✅ **Never forget to run QZ Tray** - notification reminds
- ✅ **No surprise errors** - know before trying to print

### For Support:
- ✅ **Less tickets** - users know QZ Tray status
- ✅ **Self-service** - guide & setup inside app
- ✅ **Clear troubleshooting** - status visible always

---

## 📝 Notes

### Auto-Detection Logic:
1. **Timeout:** 2 seconds (fast, no hang)
2. **Notification:** Once per session (not annoying)
3. **Sidebar:** Always visible (persistent indicator)
4. **Auto-disconnect:** Immediately after check (no port lock)

### Browser Compatibility:
- ✅ Chrome/Chromium (all versions)
- ✅ Firefox (all versions)
- ✅ Edge (all versions)
- ✅ Safari (10+)

### Performance:
- Async check (doesn't block UI)
- 2-second timeout (fast)
- No polling loop (check only on page load)
- Minimal memory footprint

---

## 🎉 Summary

**Sekarang QZ Tray status otomatis terlihat di sidebar!**

User tidak perlu lagi pusing apakah QZ Tray running atau tidak.
Status selalu visible, dan setup guide ada satu klik.

**Pengalaman print yang lebih smooth dan user-friendly!** ✨

