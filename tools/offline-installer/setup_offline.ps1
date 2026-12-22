<#
.SYNOPSIS
    Setup & Verifikasi POS Offline Edition (Single PC & LAN) untuk Windows (Laragon).
.EXAMPLE
    .\setup_offline.ps1 -Mode SinglePC
    .\setup_offline.ps1 -Mode LAN
#>
param(
    [ValidateSet('SinglePC', 'LAN')]
    [string]$Mode = 'SinglePC',
    [string]$PhpExe = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe',
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
)

$ErrorActionPreference = 'Stop'
Write-Host "=== POS Offline Edition Setup ($Mode) ===" -ForegroundColor Cyan

if (-not (Test-Path $PhpExe)) {
    $cmdPhp = Get-Command php -ErrorAction SilentlyContinue
    if ($cmdPhp) { $PhpExe = $cmdPhp.Source }
    else { throw "PHP executable tidak ditemukan di $PhpExe." }
}

# 1. Cek ekstensi PHP wajib
$loadedExts = (& $PhpExe -m) -join "`n"
foreach ($reqExt in @('mysqli', 'openssl', 'gd', 'zip')) {
    if ($loadedExts -notmatch "(?m)^$reqExt\r?$") {
        throw "Ekstensi PHP kurang: $reqExt"
    }
}
Write-Host "[OK] Ekstensi PHP (mysqli, openssl, gd, zip) aktif." -ForegroundColor Green

# 2. Pastikan .env memakai APP_EDITION=offline
$envPath = Join-Path $ProjectRoot '.env'
if (-not (Test-Path $envPath)) {
    @"
APP_EDITION=offline
APP_TIMEZONE=Asia/Jakarta
DB_HOST=localhost
DB_USER=root
DB_PASS=
DB_NAME=pos
DB_PORT=3306
LICENSE_GRACE_DAYS=7
"@ | Set-Content -Path $envPath -Encoding UTF8
    Write-Host "[OK] File .env dibuat dengan APP_EDITION=offline." -ForegroundColor Green
} else {
    Write-Host "[OK] File .env ditemukan." -ForegroundColor Green
}

# 3. Jalankan migrasi idempoten SaaS/Offline v1
$migScript = Join-Path $ProjectRoot 'database\migrations\run_saas_v1_migration.php'
if (Test-Path $migScript) {
    & $PhpExe $migScript
    if ($LASTEXITCODE -ne 0) { throw "Migrasi database gagal." }
    Write-Host "[OK] Struktur database siap." -ForegroundColor Green
}

# 4. Konfigurasi jaringan LAN & Firewall jika Mode = LAN
if ($Mode -eq 'LAN') {
    $ips = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
        Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.PrefixOrigin -ne 'WellKnown' } |
        Select-Object -ExpandProperty IPAddress

    Write-Host "`nAlamat IP Server LAN terdeteksi:" -ForegroundColor Yellow
    foreach ($ip in $ips) {
        Write-Host "  -> http://$ip/pos" -ForegroundColor White
    }

    $ruleName = 'POS Toko Beras HTTP (LAN)'
    $existingRule = Get-NetFirewallRule -DisplayName $ruleName -ErrorAction SilentlyContinue
    if (-not $existingRule) {
        try {
            New-NetFirewallRule -DisplayName $ruleName -Direction Inbound -Protocol TCP -LocalPort 80,443 -Action Allow -Profile Private,Domain | Out-Null
            Write-Host "[OK] Aturan Firewall port 80/443 (Private/Domain) ditambahkan." -ForegroundColor Green
        } catch {
            Write-Warning "Jalankan PowerShell sebagai Administrator untuk menambah aturan Firewall otomatis."
        }
    } else {
        Write-Host "[OK] Aturan Firewall '$ruleName' sudah aktif." -ForegroundColor Green
    }
    Write-Host "[INFO] Port 3306 (MySQL) tetap tertutup dari luar demi keamanan database." -ForegroundColor Gray
} else {
    Write-Host "`nAkses Single PC: http://localhost/pos" -ForegroundColor Yellow
}
