@echo off
setlocal
set "JAVA_HOME=C:\Users\MARDIAN\.jdks\jbr-21.0.11"
set "ANDROID_HOME=C:\Users\MARDIAN\AppData\Local\Android\Sdk"
set "GRADLE_BIN=C:\Users\MARDIAN\.gradle\wrapper\dists\gradle-8.14.8-bin\8li12fifr6fzrsdzxwfgtwjuk\gradle-8.14.8\bin\gradle.bat"

echo ==================================================
echo   Build APK POS Universal Bluetooth Printer
echo ==================================================
echo JAVA_HOME: %JAVA_HOME%
cd /d "%~dp0"
call "%GRADLE_BIN%" assembleDebug --no-daemon --console=plain > build-apk.log 2>&1

if %ERRORLEVEL% NEQ 0 (
    echo.
    echo [GAGAL] Build APK gagal. Detail error dari build-apk.log:
    powershell -NoProfile -Command "Get-Content 'build-apk.log' -Tail 30"
    echo.
    pause
    exit /b %ERRORLEVEL%
)

echo.
echo [BERHASIL] File APK siap dipasang:
echo %~dp0app\build\outputs\apk\debug\app-debug.apk
echo.
pause
