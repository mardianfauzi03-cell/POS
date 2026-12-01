# Panduan Pemasangan Cetak Otomatis Mobile Android (Tanpa Dialog Print)

Browser Android biasa (`Chrome Android` / `Firefox Android`) **tidak mendukung silent printing langsung ke printer Bluetooth/USB/Wi-Fi tanpa komponen pendamping** karena batasan keamanan sandbox Android WebView/Browser.

Aplikasi POS ini menyediakan **dua arsitektur resmi**:

## Skenario B (Direkomendasikan): Server Windows Print Bridge (HP Android &rarr; Server Windows Laragon)
Cocok jika printer thermal terhubung ke komputer kasir Windows (USB/LAN) dan HP Android terhubung ke jaringan Wi-Fi toko yang sama.

1. Pastikan komputer kasir Windows menyalakan **Laragon (Apache + MySQL)** dan printer thermal sudah terpasang di **Control Panel Windows** (misal `EPSON TM-T82 ReceiptSA4`).
2. Buka menu **Pengaturan &rarr; Pengaturan Aplikasi &rarr; Pengaturan Printer &rarr; Setup Printer**.
3. Pilih **Mode Cetak = Otomatis (Silent Print)** dan **Strategi Cetak Android = Server Windows Bridge (Skenario B)**.
4. Dari HP Android, buka Chrome/Firefox ke IP Server Windows (misal `http://192.168.1.10/pos/`) lalu login.
5. Saat pembayaran selesai di HP Android, sistem otomatis mengirim pekerjaan cetak ke `api/print-jobs.php` pada server Windows, lalu server langsung mencetak ke printer thermal melalui Winspool RAW ESC/POS tanpa membuka dialog print di HP.

## Skenario A: Printer Jaringan LAN / Bridge Lokal di Perangkat Android
### Opsi A1 — Printer Wi-Fi / LAN Port `9100` (Tanpa Aplikasi Tambahan)
1. Masukkan **IP Printer LAN/Wi-Fi** (contoh `192.168.1.200`) dan port `9100` di **Pengaturan Printer**.
2. Server POS mengirim perintah ESC/POS langsung ke IP printer via TCP socket.

### Opsi A2 — Android Print Bridge Lokal (`android_print_bridge.py` via Termux)
1. Install aplikasi **Termux** di HP Android.
2. Jalankan perintah berikut di Termux:
   ```bash
   pkg install python -y
   export POS_PRINTER_TARGET="tcp://192.168.1.200:9100"
   python android_print_bridge.py
   ```
3. Di menu POS **Pengaturan Printer**, atur **Strategi Cetak Android = Android Print Bridge (Skenario A)** dengan URL `http://127.0.0.1:9191/print`.
4. Chrome/Firefox Android akan meneruskan payload ESC/POS Base64 ke bridge lokal tanpa dialog print.
