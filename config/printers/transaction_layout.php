<?php
/**
 * PRINTER LAYOUT SETTINGS - Transaction/Receipt Printer Configuration
 * File: config/printers/transaction_layout.php
 * 
 * FUNGSI: Helper functions untuk manage layout printer transaksi penjualan
 * BAGIAN SISTEM: Digunakan di modules/settings/settings.php untuk form pengaturan
 *                 dan di modules/reports/transaction_detail_report.php untuk reprint
 * CATATAN: Settingan disimpan di table pengaturan kolom margin_print_*
 */

/**
 * Ambil settingan layout printer transaksi
 * FUNGSI: Mengambil semua setting margin, ukuran kertas, dan font dari database
 * RETURN: Array berisi margin_top, margin_bottom, margin_left, margin_right, kertas_width, 
 *         head_font_size, head_font_weight, footer_font_size, footer_font_weight,
 *         info_font_size, info_font_weight, product_font_size, product_font_weight,
 *         qty_font_size, qty_font_weight
 * 
 * @param array $settings - Array dari query "SELECT * FROM pengaturan WHERE id = 1"
 * @return array - Layout settings dengan default values
 */
function getTransactionPrinterLayout($settings = []) {
    return [
        'kertas_width' => isset($settings['kertas_print_width']) ? (int)$settings['kertas_print_width'] : 58,
        'margin_top' => isset($settings['margin_print_top']) ? (float)$settings['margin_print_top'] : 1.5,
        'margin_bottom' => isset($settings['margin_print_bottom']) ? (float)$settings['margin_print_bottom'] : 1.5,
        'margin_left' => isset($settings['margin_print_left']) ? (float)$settings['margin_print_left'] : 0,
        'margin_right' => isset($settings['margin_print_right']) ? (float)$settings['margin_print_right'] : 0,
        
        // Font settings
        'head_font_size' => isset($settings['head_font_size']) ? (int)$settings['head_font_size'] : 9,
        'head_font_weight' => isset($settings['head_font_weight']) ? $settings['head_font_weight'] : 'bold',
        'head_font_family' => isset($settings['head_font_family']) ? $settings['head_font_family'] : 'monospace',
        
        'footer_font_size' => isset($settings['footer_font_size']) ? (int)$settings['footer_font_size'] : 6,
        'footer_font_weight' => isset($settings['footer_font_weight']) ? $settings['footer_font_weight'] : 'normal',
        'footer_font_family' => isset($settings['footer_font_family']) ? $settings['footer_font_family'] : 'monospace',
        
        'info_font_size' => isset($settings['info_font_size']) ? (int)$settings['info_font_size'] : 6,
        'info_font_weight' => isset($settings['info_font_weight']) ? $settings['info_font_weight'] : 'normal',
        'info_font_family' => isset($settings['info_font_family']) ? $settings['info_font_family'] : 'monospace',
        
        'product_font_size' => isset($settings['product_font_size']) ? (int)$settings['product_font_size'] : 6,
        'product_font_weight' => isset($settings['product_font_weight']) ? $settings['product_font_weight'] : 'normal',
        'product_font_family' => isset($settings['product_font_family']) ? $settings['product_font_family'] : 'monospace',
        
        'qty_font_size' => isset($settings['qty_font_size']) ? (int)$settings['qty_font_size'] : 6,
        'qty_font_weight' => isset($settings['qty_font_weight']) ? $settings['qty_font_weight'] : 'normal',
        'qty_font_family' => isset($settings['qty_font_family']) ? $settings['qty_font_family'] : 'monospace',
    ];
}

/**
 * Generate CSS rule untuk @page dan .receipt-container
 * FUNGSI: Membuat CSS string untuk diterapkan ke print stylesheet dinamis
 * DIGUNAKAN DI: transaction_detail_report.php untuk inject CSS print dinamis
 * 
 * @param array $layout - Layout settings dari getTransactionPrinterLayout()
 * @return string - CSS rules
 */
function generatePrinterLayoutCSS($layout) {
    $width = intval($layout['kertas_width']);
    $marginTop = floatval($layout['margin_top']);
    $marginBottom = floatval($layout['margin_bottom']);
    $marginLeft = floatval($layout['margin_left']);
    $marginRight = floatval($layout['margin_right']);
    
    $css = <<<CSS
    /* PRINTER LAYOUT SETTINGS - Auto Generated */
    .receipt-container,
    .receipt-paper-box,
    #previewReceiptContent .receipt-paper-box,
    #waReceiptPaperView .receipt-paper-box,
    #receipt .receipt-paper-box,
    #autoPrintReceiptContainer .receipt-paper-box {
        width: {$width}mm;
        max-width: {$width}mm;
        box-sizing: border-box;
    }

    @media screen {
        .receipt-cutter-feed {
            display: none !important;
            height: 0 !important;
            min-height: 0 !important;
            line-height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: hidden !important;
            font-size: 0 !important;
        }
    }

    @media print {
        @page {
            size: auto;
            margin: 0 !important;
        }
        
        html, body {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #ffffff !important;
        }

        #printArea {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        body.sales-print-auto .receipt-container,
        body.sales-print-preview .receipt-container,
        .receipt-container {
            width: 100% !important;
            max-width: {$width}mm !important;
            margin: 0 auto !important;
            padding: 0 !important;
            box-sizing: border-box !important;
        }

        .receipt-paper-box,
        #previewReceiptContent .receipt-paper-box,
        #waReceiptPaperView .receipt-paper-box,
        #receipt .receipt-paper-box,
        #autoPrintReceiptContainer .receipt-paper-box {
            width: 100% !important;
            max-width: {$width}mm !important;
            padding-top: 0mm !important;
            padding-right: {$marginRight}mm !important;
            padding-bottom: 0mm !important;
            padding-left: {$marginLeft}mm !important;
            box-sizing: border-box !important;
            margin: 0 auto !important;
        }

        .receipt-cutter-feed {
            display: block !important;
            height: 45mm !important;
            min-height: 45mm !important;
            line-height: 11mm !important;
            font-size: 8px !important;
            color: #ffffff !important;
            background: #ffffff !important;
            margin: 0 !important;
            padding: 0 !important;
            clear: both !important;
            overflow: hidden !important;
            user-select: none !important;
        }
    }
CSS;
    return $css;
}

/**
 * Generate inline style untuk preview struk
 * FUNGSI: Membuat CSS inline untuk preview elemen di browser
 * CATATAN: Preview lebar berbeda (lebih kecil untuk bisa dilihat di browser)
 *          tapi margin tetap proporsional
 * 
 * @param array $layout - Layout settings
 * @param float $scale - Faktor skala preview (default 2.5 = 58mm jadi ~230px)
 * @return array - Berisi style properties
 */
function getPreviewStyles($layout, $scale = 2.5) {
    $width = intval($layout['kertas_width']) * $scale;
    $marginTop = floatval($layout['margin_top']) * 2; // px untuk preview
    $marginBottom = floatval($layout['margin_bottom']) * 2;
    $marginLeft = floatval($layout['margin_left']) * 2;
    $marginRight = floatval($layout['margin_right']) * 2;
    
    return [
        'width' => $width . 'px',
        'padding' => $marginTop . 'px ' . $marginRight . 'px ' . $marginBottom . 'px ' . $marginLeft . 'px',
    ];
}

/**
 * Validasi margin values
 * FUNGSI: Memastikan margin bukan negative dan reasonable
 * CATATAN: Max margin 10mm untuk avoid content tidak terlihat
 * 
 * @param float $value - Nilai margin
 * @return float - Valid margin value
 */
function validateMargin($value) {
    $margin = floatval($value);
    if ($margin < 0) {
        $margin = 0;
    }
    if ($margin > 10) {
        $margin = 10;
    }
    return round($margin, 2);
}

/**
 * Validasi paper width
 * FUNGSI: Memastikan width hanya nilai yang supported
 * 
 * @param int $value - Nilai width dalam mm
 * @return int - Valid width
 */
function validatePaperWidth($value) {
    $width = intval($value);
    $allowed = [50, 53, 58, 65, 80];
    if (!in_array($width, $allowed)) {
        $width = 58; // default
    }
    return $width;
}

/**
 * Validasi font size
 * FUNGSI: Memastikan font size di range yang reasonable
 * 
 * @param int $value - Nilai font size dalam px
 * @return int - Valid font size (5-16px)
 */
function validateFontSize($value) {
    $size = intval($value);
    if ($size < 5) {
        $size = 5;
    }
    if ($size > 16) {
        $size = 16;
    }
    return $size;
}

/**
 * Validasi font weight
 * FUNGSI: Memastikan font weight hanya nilai yang valid
 * 
 * @param string $value - Nilai font weight
 * @return string - Valid font weight
 */
function validateFontWeight($value) {
    $weight = strtolower(trim($value));
    $allowed = ['normal', 'bold', '600', '700'];
    if (!in_array($weight, $allowed)) {
        $weight = 'normal';
    }
    return $weight;
}

/**
 * Validasi font family
 * FUNGSI: Memastikan font family hanya nilai yang valid
 * DAFTAR FONT: monospace, sans-serif, serif, courier
 * 
 * @param string $value - Nilai font family
 * @return string - Valid font family
 */
function validateFontFamily($value) {
    $family = strtolower(trim($value));
    $allowed = ['monospace', 'sans-serif', 'serif', 'courier', 'courier new', 'arial', 'times new roman', 'verdana', 'georgia'];
    if (!in_array($family, $allowed)) {
        $family = 'monospace';
    }
    return $family;
}

function resolveFontFamily($family) {
    $family = strtolower(trim($family ?? ''));
    switch ($family) {
        case 'sans-serif':
        case 'arial':
            return "Arial, 'Helvetica Neue', Helvetica, sans-serif";
        case 'verdana':
            return "Verdana, Geneva, sans-serif";
        case 'serif':
        case 'times new roman':
            return "'Times New Roman', Times, serif";
        case 'georgia':
            return "Georgia, serif";
        case 'monospace':
        case 'courier':
        case 'courier new':
        default:
            return "'Courier New', Courier, monospace";
    }
}

/**
 * Generate CSS untuk font settings
 * FUNGSI: Membuat CSS string untuk mengatur font size, weight & family berbagai elemen
 * DIGUNAKAN DI: transaction_detail_report.php, sales.php, dan print_transaction.php
 * 
 * @param array $layout - Layout settings dari getTransactionPrinterLayout()
 * @return string - CSS rules untuk font
 */
function generatePrinterFontCSS($layout) {
    $headFS = intval($layout['head_font_size']);
    $headFW = $layout['head_font_weight'];
    $headFF = resolveFontFamily($layout['head_font_family'] ?? 'monospace');
    
    $footerFS = intval($layout['footer_font_size']);
    $footerFW = $layout['footer_font_weight'];
    $footerFF = resolveFontFamily($layout['footer_font_family'] ?? 'monospace');
    
    $infoFS = intval($layout['info_font_size']);
    $infoFW = $layout['info_font_weight'];
    $infoFF = resolveFontFamily($layout['info_font_family'] ?? 'monospace');
    
    $productFS = intval($layout['product_font_size']);
    $productFW = $layout['product_font_weight'];
    $productFF = resolveFontFamily($layout['product_font_family'] ?? 'monospace');
    
    $qtyFS = intval($layout['qty_font_size']);
    $qtyFW = $layout['qty_font_weight'];
    $qtyFF = resolveFontFamily($layout['qty_font_family'] ?? 'monospace');
    
    $css = <<<CSS
    /* PRINTER FONT SETTINGS - Auto Generated for Print & Screen Preview */
    /* Header/Judul Struk */
    .receipt-container > div:first-child,
    .receipt-container .receipt-header,
    .receipt-container .receipt-header h5,
    .receipt-container .store-name,
    .receipt-paper-box .receipt-header,
    .receipt-paper-box .receipt-header > div:first-child,
    .receipt-paper-box .store-name,
    .receipt-store-title {
        font-size: {$headFS}px !important;
        font-weight: {$headFW} !important;
        font-family: {$headFF} !important;
    }
    
    /* Footer Struk */
    .receipt-container .receipt-footer,
    .receipt-container .receipt-footer p,
    .receipt-container > div:last-child,
    .receipt-paper-box .receipt-footer,
    .receipt-paper-box .receipt-footer-text {
        font-size: {$footerFS}px !important;
        font-weight: {$footerFW} !important;
        font-family: {$footerFF} !important;
    }
    
    /* Info Transaksi (No Struk, Tanggal, Kasir) */
    .receipt-container .receipt-info,
    .receipt-container .receipt-info table td,
    .receipt-container .receipt-info p,
    .receipt-paper-box .receipt-info,
    .receipt-paper-box .receipt-info div,
    .receipt-paper-box .receipt-info table td,
    .receipt-paper-box .receipt-info-text,
    .receipt-info-line,
    .transactionsTable tr:nth-child(1) td,
    .transactionsTable tr:nth-child(2) td,
    .transactionsTable tr:nth-child(3) td {
        font-size: {$infoFS}px !important;
        font-weight: {$infoFW} !important;
        font-family: {$infoFF} !important;
    }
    
    /* Daftar Produk */
    .transactionsTable tbody td:first-child,
    .receipt-container .item-name,
    .receipt-container .receipt-table td:first-child,
    .receipt-paper-box .item-name,
    .receipt-paper-box .receipt-item-name,
    .receipt-item-block .receipt-item-name {
        font-size: {$productFS}px !important;
        font-weight: {$productFW} !important;
        font-family: {$productFF} !important;
    }
    
    /* Qty & Subtotal & Total */
    .transactionsTable tbody td:nth-child(2),
    .transactionsTable tbody td:nth-child(3),
    .receipt-container .item-qty,
    .receipt-container .item-price,
    .receipt-container .receipt-table td,
    .receipt-container .receipt-total,
    .receipt-container .receipt-total div,
    .receipt-paper-box .item-qty,
    .receipt-paper-box .item-price,
    .receipt-paper-box .receipt-table td,
    .receipt-paper-box .receipt-qty-price,
    .receipt-paper-box .receipt-total-row td,
    .receipt-total-row,
    .receipt-total-row td {
        font-size: {$qtyFS}px !important;
        font-weight: {$qtyFW} !important;
        font-family: {$qtyFF} !important;
    }

    @media print {
        .receipt-container > div:first-child,
        .receipt-container .receipt-header,
        .receipt-container .receipt-header h5,
        .receipt-container .store-name,
        .receipt-paper-box .receipt-header,
        .receipt-paper-box .receipt-header > div:first-child,
        .receipt-paper-box .store-name,
        .receipt-store-title {
            font-size: {$headFS}px !important;
            font-weight: {$headFW} !important;
            font-family: {$headFF} !important;
        }
        
        .receipt-container .receipt-footer,
        .receipt-container .receipt-footer p,
        .receipt-container > div:last-child,
        .receipt-paper-box .receipt-footer,
        .receipt-paper-box .receipt-footer-text {
            font-size: {$footerFS}px !important;
            font-weight: {$footerFW} !important;
            font-family: {$footerFF} !important;
        }
        
        .receipt-container .receipt-info,
        .receipt-container .receipt-info table td,
        .receipt-container .receipt-info p,
        .receipt-paper-box .receipt-info,
        .receipt-paper-box .receipt-info div,
        .receipt-paper-box .receipt-info table td,
        .receipt-paper-box .receipt-info-text,
        .receipt-info-line,
        .transactionsTable tr:nth-child(1) td,
        .transactionsTable tr:nth-child(2) td,
        .transactionsTable tr:nth-child(3) td {
            font-size: {$infoFS}px !important;
            font-weight: {$infoFW} !important;
            font-family: {$infoFF} !important;
        }
        
        .transactionsTable tbody td:first-child,
        .receipt-container .item-name,
        .receipt-container .receipt-table td:first-child,
        .receipt-paper-box .item-name,
        .receipt-paper-box .receipt-item-name,
        .receipt-item-block .receipt-item-name {
            font-size: {$productFS}px !important;
            font-weight: {$productFW} !important;
            font-family: {$productFF} !important;
        }
        
        .transactionsTable tbody td:nth-child(2),
        .transactionsTable tbody td:nth-child(3),
        .receipt-container .item-qty,
        .receipt-container .item-price,
        .receipt-container .receipt-table td,
        .receipt-container .receipt-total,
        .receipt-container .receipt-total div,
        .receipt-paper-box .item-qty,
        .receipt-paper-box .item-price,
        .receipt-paper-box .receipt-table td,
        .receipt-paper-box .receipt-qty-price,
        .receipt-paper-box .receipt-total-row td,
        .receipt-total-row,
        .receipt-total-row td {
            font-size: {$qtyFS}px !important;
            font-weight: {$qtyFW} !important;
            font-family: {$qtyFF} !important;
        }
    }
CSS;
    return $css;
}
?>

