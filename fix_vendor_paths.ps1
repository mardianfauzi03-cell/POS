# Script untuk fix semua path CDN ke local dengan path yang benar
$rootPath = "c:\xampp\htdocs\pos beras"

# Pattern untuk replace path yang salah
$patterns = @(
    @{Old='\.\.(/\.\.){5,}/assets/vendor'; New='../../assets/vendor'},
    @{Old='\.\.(/\.\.){4}/assets/vendor'; New='../../assets/vendor'},
    @{Old='\.\.(/\.\.){3}/assets/vendor'; New='../../assets/vendor'}
)

Get-ChildItem -Path $rootPath -Filter *.php -Recurse | 
    Where-Object { 
        $_.FullName -notmatch "backup_old_files" -and 
        $_.FullName -notmatch "test_|debug_|DEBUG|TEST|MANUAL|diagnostic|ALL_MENU"
    } | 
    ForEach-Object {
        $content = Get-Content $_.FullName -Raw
        $changed = $false
        
        foreach ($pattern in $patterns) {
            if ($content -match $pattern.Old) {
                $content = $content -replace $pattern.Old, $pattern.New
                $changed = $true
            }
        }
        
        if ($changed) {
            Set-Content -Path $_.FullName -Value $content -NoNewline
            Write-Host "Fixed: $($_.Name)" -ForegroundColor Green
        }
    }

Write-Host "`nDone! Semua path sudah diperbaiki." -ForegroundColor Cyan
