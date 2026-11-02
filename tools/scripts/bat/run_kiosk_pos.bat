@echo off
setlocal

set "POS_URL=http://localhost/pos/modules/sales/sales.php"
set "BROWSER_PATH="
set "PROFILE_DIR=%LOCALAPPDATA%\POS_Chrome_Kiosk"

REM 1. Cek Google Chrome
if exist "C:\Program Files\Google\Chrome\Application\chrome.exe" set "BROWSER_PATH=C:\Program Files\Google\Chrome\Application\chrome.exe"
if not defined BROWSER_PATH if exist "C:\Program Files (x86)\Google\Chrome\Application\chrome.exe" set "BROWSER_PATH=C:\Program Files (x86)\Google\Chrome\Application\chrome.exe"

REM 2. Fallback Microsoft Edge jika Chrome tidak ada
if not defined BROWSER_PATH (
    if exist "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" (
        set "BROWSER_PATH=C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
        set "PROFILE_DIR=%LOCALAPPDATA%\POS_Edge_Kiosk"
    )
    if not defined BROWSER_PATH if exist "C:\Program Files\Microsoft\Edge\Application\msedge.exe" (
        set "BROWSER_PATH=C:\Program Files\Microsoft\Edge\Application\msedge.exe"
        set "PROFILE_DIR=%LOCALAPPDATA%\POS_Edge_Kiosk"
    )
)

if not defined BROWSER_PATH (
    echo [ERROR] Browser Chrome atau Edge tidak ditemukan di komputer ini.
    pause
    exit /b 1
)

echo Menjalankan POS Kiosk Printing: %BROWSER_PATH%
start "" "%BROWSER_PATH%" --app="%POS_URL%" --kiosk-printing --user-data-dir="%PROFILE_DIR%" --disable-pinch --overscroll-history-navigation=0

endlocal
