# Panduan Setup POS Offline Edition (Single PC & LAN)

## 1. Kebutuhan Sistem Server Lokal
- **OS:** Windows 10 / 11 / Windows Server 2019+
- **Web & DB Stack:** Laragon (Apache/Nginx + PHP 8.1+ dengan ekstensi `mysqli`, `openssl`, `gd`, `zip` + MySQL 8.0 / MariaDB 10.6+)
- **Browser Client:** Google Chrome / Microsoft Edge (terbaru)

## 2. Mode 1 — Offline Single PC
1. Letakkan source code di folder web server (misal `D:\laragon\www\pos`).
2. Jalankan Laragon (`Start All`).
3. Buka PowerShell di folder `tools\offline-installer` dan jalankan:
   ```powershell
   .\setup_offline.ps1 -Mode SinglePC
   ```
4. Buka browser dan akses `http://localhost/pos`.
5. Login sebagai Admin Toko lalu buka **Pengaturan -> Status Lisensi & Aktivasi** (`modules/settings/license.php`) untuk mengimpor file lisensi `.poslic`.

## 3. Mode 2 — Offline LAN (1 Server + Banyak Client Kasir/Gudang)
1. **Di Komputer Server:**
   - Tetapkan **IP Statis** (atau DHCP Reservation di router Wi-Fi, contoh `192.168.1.100`).
   - Buka PowerShell **Run as Administrator** dan jalankan:
     ```powershell
     .\setup_offline.ps1 -Mode LAN
     ```
   - Pastikan hanya port `80`/`443` (HTTP/HTTPS) yang dibuka di Windows Firewall profil Private/Domain. **Jangan membuka port `3306` MySQL** ke jaringan LAN.
2. **Di Komputer Client (Kasir / Gudang / HP di Wi-Fi yang sama):**
   - Tidak perlu menginstal PHP maupun database.
   - Buka browser dan akses `http://192.168.1.100/pos`.
   - Seluruh transaksi langsung masuk ke database pusat di komputer server sehingga stok, nomor struk, dan laporan selalu sinkron.

## 4. Backup Otomatis & Pemulihan Data
- Jalankan manual atau jadwalkan di **Windows Task Scheduler** setiap hari:
  ```powershell
  powershell.exe -ExecutionPolicy Bypass -File "D:\laragon\www\pos\tools\offline-installer\auto_backup.ps1" -ExternalBackupDir "E:\POS_BACKUPS"
  ```
- Setiap paket backup menghasilkan file `.sql`, arsip `uploads.zip`, dan file `.sha256` untuk verifikasi integritas.
