@echo off
setlocal
title POS Kasir - Kiosk Chrome Mode
echo ====================================================
echo  MEMBUKA POS KASIR DALAM MODE KIOSK PRINTING (CHROME)
echo  Struk akan langsung dicetak otomatis tanpa dialog print!
echo ====================================================

set "POS_URL=http://localhost/pos/modules/sales/sales.php"
set "CHROME_PATH="
set "PROFILE_DIR=%LOCALAPPDATA%\POS_Chrome_Kiosk"

if exist "C:\Program Files\Google\Chrome\Application\chrome.exe" set "CHROME_PATH=C:\Program Files\Google\Chrome\Application\chrome.exe"
if not defined CHROME_PATH if exist "C:\Program Files (x86)\Google\Chrome\Application\chrome.exe" set "CHROME_PATH=C:\Program Files (x86)\Google\Chrome\Application\chrome.exe"
if not defined CHROME_PATH if exist "%LOCALAPPDATA%\Google\Chrome\Application\chrome.exe" set "CHROME_PATH=%LOCALAPPDATA%\Google\Chrome\Application\chrome.exe"

if not defined CHROME_PATH (
    echo [ERROR] Google Chrome tidak ditemukan di komputer ini!
    echo Silakan install Google Chrome atau gunakan START_KIOSK_EDGE.bat
    pause
    exit /b 1
)

start "" "%CHROME_PATH%" --app="%POS_URL%" --kiosk-printing --user-data-dir="%PROFILE_DIR%" --disable-pinch --overscroll-history-navigation=0
exit /b 0
