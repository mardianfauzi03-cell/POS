<?php
require_once dirname(__DIR__, 2) . '/helpers/printer_helper.php';

if (!function_exists('getSalesPrinterSettings')) {
    function getSalesPrinterSettings(array $settings): array
    {
        return resolveEffectiveSalesPrinter($settings);
    }
}
