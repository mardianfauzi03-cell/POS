@echo off
setlocal
title POS Kasir - Kiosk Edge Mode
echo ====================================================
echo  MEMBUKA POS KASIR DALAM MODE KIOSK PRINTING (EDGE)
echo  Struk akan langsung dicetak otomatis tanpa dialog print!
echo ====================================================

set "POS_URL=http://localhost/pos/modules/sales/sales.php"
set "EDGE_PATH="
set "PROFILE_DIR=%LOCALAPPDATA%\POS_Edge_Kiosk"

if exist "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" set "EDGE_PATH=C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
if not defined EDGE_PATH if exist "C:\Program Files\Microsoft\Edge\Application\msedge.exe" set "EDGE_PATH=C:\Program Files\Microsoft\Edge\Application\msedge.exe"
if not defined EDGE_PATH if exist "%LOCALAPPDATA%\Microsoft\Edge\Application\msedge.exe" set "EDGE_PATH=%LOCALAPPDATA%\Microsoft\Edge\Application\msedge.exe"

if not defined EDGE_PATH (
    echo [ERROR] Microsoft Edge tidak ditemukan di komputer ini!
    pause
    exit /b 1
)

start "" "%EDGE_PATH%" --app="%POS_URL%" --kiosk-printing --user-data-dir="%PROFILE_DIR%" --disable-pinch --overscroll-history-navigation=0
exit /b 0
