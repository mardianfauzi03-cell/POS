# Script untuk mengganti semua CDN URL dengan local path
# Update semua file PHP di proyek

$rootPath = "c:\xampp\htdocs\pos beras"

# Fungsi untuk hitung depth dari root
function Get-RelativePath {
    param($filePath)
    
    $relativePath = $filePath.Replace($rootPath, "").Replace("\", "/")
    $depth = ($relativePath.Split("/").Count) - 2
    
    if ($depth -eq 0) {
        return "assets"
    } else {
        return ("../" * $depth) + "assets"
    }
}

# Cari semua file PHP (exclude backup dan vendor)
$phpFiles = Get-ChildItem -Path $rootPath -Filter *.php -Recurse | 
    Where-Object { 
        $_.FullName -notmatch "backup_old_files" -and 
        $_.FullName -notmatch "vendor" -and
        $_.FullName -notmatch "\\assets\\" -and
        $_.FullName -notmatch "test_" -and
        $_.FullName -notmatch "debug_" -and
        $_.FullName -notmatch "DEBUG_" -and
        $_.FullName -notmatch "TEST_" -and
        $_.FullName -notmatch "FINAL_" -and
        $_.FullName -notmatch "MANUAL_" -and
        $_.FullName -notmatch "diagnostic_" -and
        $_.FullName -notmatch "ALL_MENU_"
    }

$updatedCount = 0

foreach ($file in $phpFiles) {
    $content = Get-Content $file.FullName -Raw
    $originalContent = $content
    
    # Hitung relative path dari file ini
    $assetsPath = Get-RelativePath $file.FullName
    
    # Replace Bootstrap CSS
    $content = $content -replace 'https://cdn\.jsdelivr\.net/npm/bootstrap@5\.3\.0/dist/css/bootstrap\.min\.css', "$assetsPath/vendor/bootstrap/css/bootstrap.min.css"
    
    # Replace Font Awesome CSS
    $content = $content -replace 'https://cdnjs\.cloudflare\.com/ajax/libs/font-awesome/6\.0\.0/css/all\.min\.css', "$assetsPath/vendor/fontawesome/css/all.min.css"
    
    # Replace Bootstrap JS
    $content = $content -replace 'https://cdn\.jsdelivr\.net/npm/bootstrap@5\.3\.0/dist/js/bootstrap\.bundle\.min\.js', "$assetsPath/vendor/bootstrap/js/bootstrap.bundle.min.js"
    
    # Replace Chart.js
    $content = $content -replace 'https://cdn\.jsdelivr\.net/npm/chart\.js', "$assetsPath/vendor/chartjs/chart.min.js"
    
    # Jika ada perubahan, save file
    if ($content -ne $originalContent) {
        Set-Content -Path $file.FullName -Value $content -NoNewline
        Write-Host "Updated: $($file.FullName)" -ForegroundColor Green
        $updatedCount++
    }
}

Write-Host "`nTotal files updated: $updatedCount" -ForegroundColor Cyan
Write-Host "Done! Aplikasi sekarang bisa berjalan offline." -ForegroundColor Green
