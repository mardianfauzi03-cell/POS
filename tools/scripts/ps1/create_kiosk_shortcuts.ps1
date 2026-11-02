param(
    [string]$PosUrl = 'http://localhost/pos/modules/sales/sales.php'
)

$desktopPath = [Environment]::GetFolderPath('Desktop')
$shell = New-Object -ComObject WScript.Shell

function New-KioskShortcut {
    param(
        [Parameter(Mandatory = $true)][string]$ShortcutName,
        [Parameter(Mandatory = $true)][string]$BrowserPath,
        [Parameter(Mandatory = $true)][string]$Url,
        [Parameter(Mandatory = $true)][string]$ProfileName
    )

    $shortcutPath = Join-Path $desktopPath ($ShortcutName + '.lnk')
    $profileDir = Join-Path $env:LOCALAPPDATA $ProfileName
    $shortcutArgs = '--app="' + $Url + '" --kiosk-printing --user-data-dir="' + $profileDir + '" --disable-pinch --overscroll-history-navigation=0'

    $shortcut = $shell.CreateShortcut($shortcutPath)
    $shortcut.TargetPath = $BrowserPath
    $shortcut.Arguments = $shortcutArgs
    $shortcut.WorkingDirectory = Split-Path $BrowserPath
    $shortcut.IconLocation = $BrowserPath + ',0'
    $shortcut.Description = 'POS Kasir Mode Kiosk Silent Printing'
    $shortcut.Save()

    Write-Host ('[OK] Shortcut berhasil dibuat: ' + $shortcutPath)
}

$chromeCandidates = @(
    'C:\Program Files\Google\Chrome\Application\chrome.exe',
    'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
    (Join-Path $env:LOCALAPPDATA 'Google\Chrome\Application\chrome.exe')
)
$chromePath = $chromeCandidates | Where-Object { Test-Path $_ } | Select-Object -First 1

$edgeCandidates = @(
    'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
    'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
    (Join-Path $env:LOCALAPPDATA 'Microsoft\Edge\Application\msedge.exe')
)
$edgePath = $edgeCandidates | Where-Object { Test-Path $_ } | Select-Object -First 1

Write-Host '==================================================='
Write-Host '   PEMBUATAN SHORTCUT POS KIOSK PRINTING'
Write-Host ('   URL POS: ' + $PosUrl)
Write-Host '==================================================='

$created = 0
if ($chromePath) {
    New-KioskShortcut -ShortcutName 'POS Kasir - Chrome Kiosk Print' -BrowserPath $chromePath -Url $PosUrl -ProfileName 'POS_Chrome_Kiosk'
    $created++
} else {
    Write-Host '[INFO] Google Chrome tidak ditemukan.'
}

if ($edgePath) {
    New-KioskShortcut -ShortcutName 'POS Kasir - Edge Kiosk Print' -BrowserPath $edgePath -Url $PosUrl -ProfileName 'POS_Edge_Kiosk'
    $created++
} else {
    Write-Host '[INFO] Microsoft Edge tidak ditemukan.'
}

if ($created -gt 0) {
    Write-Host ''
    Write-Host "Berhasil membuat $created shortcut di Desktop!"
    Write-Host 'Gunakan shortcut di Desktop untuk membuka POS dalam mode auto print tanpa dialog.'
} else {
    Write-Error 'Tidak ditemukan Chrome maupun Edge di komputer ini.'
    exit 1
}
