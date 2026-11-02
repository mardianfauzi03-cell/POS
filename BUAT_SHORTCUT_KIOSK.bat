@echo off
setlocal
title Buat Shortcut Kiosk Printing POS di Desktop
echo ====================================================
echo   MEMBUAT SHORTCUT POS KIOSK PRINTING DI DESKTOP
echo   (Google Chrome ^& Microsoft Edge)
echo ====================================================
echo.

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\scripts\ps1\create_kiosk_shortcuts.ps1"

echo.
echo Selesai!
pause
endlocal
