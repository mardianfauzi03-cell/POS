<?php
if (!function_exists('getReportPrinterSettings')) {
    /**
     * Ambil konfigurasi printer untuk semua halaman cetak laporan.
     *
     * Cara pakai per halaman:
     * - sales_report.php           => profile "sales"
     * - purchases_report.php       => profile "purchases"
     * - stock_report.php           => profile "stock"
     * - profit_report.php          => profile "profit"
     * - receivables_report.php     => profile "receivables"
     * - slip_keuangan.php          => profile "slip_keuangan"
     * - transaction_detail_report.php => profile "transaction_detail"
     */
    function getReportPrinterSettings(array $settings, string $profile = 'general'): array
    {
        $typeMap = [
            'sales' => 'printer_laporan_type',
            'purchases' => 'printer_pembelian_report_type',
            'stock' => 'printer_stok_type',
            'profit' => 'printer_laporan_type',
            'receivables' => 'printer_piutang_type',
            'slip_keuangan' => 'printer_slip_keuangan_type',
            'transaction_detail' => 'printer_laporan_type',
            'general' => 'printer_laporan_type',
        ];

        $settingKey = $typeMap[$profile] ?? $typeMap['general'];
        $printerType = (string)($settings[$settingKey] ?? 'large');
        $printerType = ($printerType === 'small') ? 'small' : 'large';

        $paperWidthMm = ($printerType === 'small') ? 58 : 80;
        $paperSize = (string)$paperWidthMm;

        return [
            'profile' => $profile,
            'setting_key' => $settingKey,
            'printer_type' => $printerType,
            'printer_name' => ($printerType === 'small')
                ? (string)($settings['nama_printer_kecil'] ?? '')
                : (string)($settings['nama_printer_besar'] ?? ''),
            'paper_size' => $paperSize,
            'paper_width_mm' => $paperWidthMm,
            'paper_width' => $paperSize . 'mm',
            'page_margin' => ($paperWidthMm >= 80) ? '5mm' : '3mm',
            'body_font_size' => ($paperWidthMm <= 58) ? '10px' : '12px',
            'table_font_size' => ($paperWidthMm <= 58) ? '10px' : '12px',
        ];
    }
}
