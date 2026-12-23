<#
.SYNOPSIS
    Membuat paket distribusi bersih Offline Edition (tanpa superadmin/, private key, atau dump DB lama).
.EXAMPLE
    .\build_offline_package.ps1 -OutputDir "D:\pos_offline_release"
#>
param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path,
    [string]$OutputDir = 'D:\pos_offline_release'
)

$ErrorActionPreference = 'Stop'
if (Test-Path $OutputDir) {
    Remove-Item $OutputDir -Recurse -Force
}
New-Item -ItemType Directory -Path $OutputDir -Force | Out-Null

$excludeDirs = @('.git', 'superadmin', 'node_modules', 'audit', 'cleanup')
$robocopyArgs = @($ProjectRoot, $OutputDir, '/E', '/NFL', '/NDL', '/NJH', '/NJS', '/XD') + $excludeDirs + @('/XF', '*.pem', '*.sql', '.env', '.install_id')
& robocopy @robocopyArgs | Out-Null

# Pastikan folder penting ada
foreach ($sub in @('uploads', 'logs', 'database\migrations', 'database\auto_backups')) {
    $p = Join-Path $OutputDir $sub
    if (-not (Test-Path $p)) { New-Item -ItemType Directory -Path $p -Force | Out-Null }
}

# Salin migration runner
$migSrc = Join-Path $ProjectRoot 'database\migrations\run_saas_v1_migration.php'
if (Test-Path $migSrc) {
    Copy-Item $migSrc -Destination (Join-Path $OutputDir 'database\migrations\run_saas_v1_migration.php') -Force
}

Write-Host "[OK] Paket Offline Edition bersih dibuat di $OutputDir (tanpa superadmin/ & tanpa private key)." -ForegroundColor Green
