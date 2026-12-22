<#
.SYNOPSIS
    Backup Otomatis Offline Edition (Database MySQL + Folder Uploads + SHA-256 Checksum + Copy Eksternal).
.EXAMPLE
    .\auto_backup.ps1 -ExternalBackupDir "E:\POS_BACKUPS"
#>
param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path,
    [string]$MysqldumpExe = 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe',
    [string]$DbName = 'pos',
    [string]$DbUser = 'root',
    [string]$ExternalBackupDir = '',
    [int]$RetentionDays = 30
)

$ErrorActionPreference = 'Stop'
$stamp = Get-Date -Format 'yyyy-MM-dd_HH-mm-ss'
$backupRoot = Join-Path $ProjectRoot 'database\auto_backups'
if (-not (Test-Path $backupRoot)) { New-Item -ItemType Directory -Path $backupRoot -Force | Out-Null }

$sqlFile = Join-Path $backupRoot "pos_db_$stamp.sql"
$uploadsZip = Join-Path $backupRoot "pos_uploads_$stamp.zip"
$manifestFile = Join-Path $backupRoot "backup_$stamp.sha256"

# 1. Dump Database
if (-not (Test-Path $MysqldumpExe)) { throw "mysqldump.exe tidak ditemukan di $MysqldumpExe" }
& $MysqldumpExe -u $DbUser --single-transaction --routines --triggers $DbName --result-file=$sqlFile
if ($LASTEXITCODE -ne 0 -or -not (Test-Path $sqlFile)) { throw "Gagal dump database $DbName" }

# 2. Arsipkan Uploads
$uploadsDir = Join-Path $ProjectRoot 'uploads'
$hashes = @()
$hashes += "$((Get-FileHash $sqlFile -Algorithm SHA256).Hash)  $(Split-Path $sqlFile -Leaf)"

if (Test-Path $uploadsDir) {
    Compress-Archive -Path "$uploadsDir\*" -DestinationPath $uploadsZip -Force -ErrorAction SilentlyContinue
    if (Test-Path $uploadsZip) {
        $hashes += "$((Get-FileHash $uploadsZip -Algorithm SHA256).Hash)  $(Split-Path $uploadsZip -Leaf)"
    }
}

$hashes | Set-Content -Path $manifestFile -Encoding UTF8
Write-Host "[OK] Backup lokal tersimpan di $backupRoot (timestamp $stamp)." -ForegroundColor Green

# 3. Salin ke Drive Eksternal (USB / NAS) jika diisi
if ($ExternalBackupDir -ne '' -and (Test-Path $ExternalBackupDir)) {
    Copy-Item $sqlFile, $manifestFile -Destination $ExternalBackupDir -Force
    if (Test-Path $uploadsZip) { Copy-Item $uploadsZip -Destination $ExternalBackupDir -Force }
    Write-Host "[OK] Salinan backup dikirim ke $ExternalBackupDir." -ForegroundColor Green
}

# 4. Rotasi backup lama (> RetentionDays)
$cutoff = (Get-Date).AddDays(-$RetentionDays)
Get-ChildItem $backupRoot -File | Where-Object { $_.LastWriteTime -lt $cutoff } | Remove-Item -Force
