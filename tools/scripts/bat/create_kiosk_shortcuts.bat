@echo off
setlocal

set "SCRIPT_DIR=%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%SCRIPT_DIR%..\ps1\create_kiosk_shortcuts.ps1"

if errorlevel 1 (
    echo.
    echo Gagal membuat shortcut kiosk.
    pause
    exit /b 1
)

echo.
pause
endlocal
