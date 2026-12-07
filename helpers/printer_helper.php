<?php
/**
 * Printer Helper
 * Mendeteksi default printer Windows (Control Panel) dan daftar printer terpasang di sistem.
 */

if (!function_exists('isWindowsOs')) {
    function isWindowsOs(): bool
    {
        return stripos(PHP_OS_FAMILY, 'Windows') === 0 || strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    }
}

if (!function_exists('canExecuteShellCommand')) {
    function canExecuteShellCommand(string $fn = 'exec'): bool
    {
        if (!function_exists($fn)) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        return !in_array($fn, $disabled, true);
    }
}

if (!function_exists('getWindowsDefaultPrinterName')) {
    function getWindowsDefaultPrinterName(): string
    {
        if (!isWindowsOs()) {
            return '';
        }

        // 1. Cek registry HKCU (paling cepat ~10ms dan langsung membaca "Set as default printer" dari Control Panel)
        if (canExecuteShellCommand('exec')) {
            $output = [];
            $exitCode = 1;
            @exec('reg query "HKCU\Software\Microsoft\Windows NT\CurrentVersion\Windows" /v Device 2>nul', $output, $exitCode);
            if ($exitCode === 0 && !empty($output)) {
                foreach ($output as $line) {
                    if (preg_match('/Device\s+REG_SZ\s+([^,]+)/i', $line, $matches)) {
                        $name = trim($matches[1]);
                        if ($name !== '') {
                            return $name;
                        }
                    }
                }
            }
        }

        // 2. Fallback via PowerShell Win32_Printer
        if (canExecuteShellCommand('shell_exec')) {
            $psCmd = 'powershell.exe -NoProfile -Command "(Get-CimInstance Win32_Printer | Where-Object { $_.Default -eq $true } | Select-Object -First 1).Name" 2>nul';
            $psOut = @shell_exec($psCmd);
            if ($psOut) {
                $name = trim($psOut);
                if ($name !== '') {
                    return $name;
                }
            }
        }

        return '';
    }
}

if (!function_exists('getWindowsInstalledPrintersList')) {
    function getWindowsInstalledPrintersList(): array
    {
        if (!isWindowsOs()) {
            return [];
        }

        // 1. Cek registry HKCU Devices (sangat cepat ~10ms, tanpa overhead PowerShell)
        $printers = [];
        if (canExecuteShellCommand('exec')) {
            $output = [];
            $exitCode = 1;
            @exec('reg query "HKCU\Software\Microsoft\Windows NT\CurrentVersion\Devices" 2>nul', $output, $exitCode);
            if ($exitCode === 0 && !empty($output)) {
                foreach ($output as $line) {
                    $line = trim($line);
                    if (empty($line) || strpos($line, 'HKEY_') === 0) continue;
                    if (preg_match('/^\s*([^\t]+?)\s+REG_SZ\s+/i', $line, $matches)) {
                        $pName = trim($matches[1]);
                        if ($pName !== '') {
                            $printers[] = $pName;
                        }
                    }
                }
            }
        }

        if (!empty($printers)) {
            return array_values(array_unique($printers));
        }

        // 2. Fallback via PowerShell jika registry kosong
        if (canExecuteShellCommand('shell_exec')) {
            $psCmd = 'powershell.exe -NoProfile -Command "Get-CimInstance Win32_Printer | Select-Object -ExpandProperty Name" 2>nul';
            $psOut = @shell_exec($psCmd);
            if ($psOut) {
                $lines = explode("\n", str_replace("\r", "", $psOut));
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $printers[] = $line;
                    }
                }
            }
        }

        return array_values(array_unique($printers));
    }
}

if (!function_exists('resolveEffectiveSalesPrinter')) {
    function resolveEffectiveSalesPrinter(array $settings): array
    {
        $winDefault = getWindowsDefaultPrinterName();
        $paperSize = (string)($settings['printer_penjualan'] ?? '58');
        $paperSize = in_array($paperSize, ['58', '65', '80'], true) ? $paperSize : '58';

        $configuredName = trim((string)($settings['nama_printer_penjualan'] ?? ''));
        if ($configuredName === '' || strtolower($configuredName) === 'default') {
            $configuredName = trim((string)($settings['nama_printer'] ?? ''));
        }
        if ($configuredName === '' || strtolower($configuredName) === 'default') {
            $configuredName = trim((string)($settings['nama_printer_kecil'] ?? ''));
        }
        if ($configuredName === '' || strtolower($configuredName) === 'default') {
            $configuredName = trim((string)($settings['nama_printer_besar'] ?? ''));
        }

        $isDefaultWindows = false;
        $finalPrinterName = $configuredName;

        // Jika pengaturan kosong, bernilai "0", atau "default", otomatis pakai default Windows Control Panel
        if ($finalPrinterName === '' || $finalPrinterName === '0' || strtolower($finalPrinterName) === 'default' || strtolower($finalPrinterName) === 'windows_default') {
            $finalPrinterName = $winDefault;
            $isDefaultWindows = true;
        }

        // Jika nama yang disetting tidak ditemukan di Windows, fallback ke default Windows
        if ($finalPrinterName !== '' && $winDefault !== '') {
            $installed = getWindowsInstalledPrintersList();
            if (!empty($installed)) {
                $found = false;
                foreach ($installed as $inst) {
                    if (strcasecmp($inst, $finalPrinterName) === 0) {
                        $found = true;
                        $finalPrinterName = $inst; // normalkan nama casing
                        break;
                    }
                }
                if (!$found) {
                    $finalPrinterName = $winDefault;
                    $isDefaultWindows = true;
                }
            }
        }

        $previewFontSize = $paperSize === '58' ? '9px' : ($paperSize === '65' ? '10px' : '11px');
        $receiptFontSize = $paperSize === '58' ? '9px' : ($paperSize === '65' ? '11px' : '13px');
        $autoCutThermal = ((int)($settings['auto_cut_thermal'] ?? 0) === 1);

        // Pastikan printer terpilih aktif sebagai Default Printer di Windows Control Panel
        if ($finalPrinterName !== '' && strcasecmp($finalPrinterName, $winDefault) !== 0) {
            setWindowsDefaultPrinterName($finalPrinterName);
            $winDefault = $finalPrinterName;
        }

        return [
            'printer_name' => $finalPrinterName,
            'windows_default_printer' => $winDefault,
            'is_default_windows' => $isDefaultWindows,
            'configured_printer_name' => $configuredName,
            'paper_size' => $paperSize,
            'paper_width' => $paperSize . 'mm',
            'preview_font_size' => $previewFontSize,
            'receipt_font_size' => $receiptFontSize,
            'auto_cut_thermal' => $autoCutThermal,
        ];
    }
}

if (!function_exists('setWindowsDefaultPrinterName')) {
    function setWindowsDefaultPrinterName(string $printerName): bool
    {
        $printerName = trim($printerName);
        if ($printerName === '' || !isWindowsOs() || !canExecuteShellCommand('exec')) {
            return false;
        }
        if (!preg_match('/^[a-zA-Z0-9\s\-_\.:()\/\\\\]+$/', $printerName)) {
            return false;
        }
        $curr = getWindowsDefaultPrinterName();
        if (strcasecmp($curr, $printerName) === 0) {
            return true;
        }
        $pEsc = str_replace("'", "''", $printerName);
        @exec("powershell.exe -NoProfile -NonInteractive -Command \"(New-Object -ComObject WScript.Network).SetDefaultPrinter('{$pEsc}')\" 2>nul");
        return true;
    }
}

