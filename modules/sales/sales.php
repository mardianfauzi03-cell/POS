<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once dirname(__DIR__, 2) . '/config/db.php'; 
require_once dirname(__DIR__, 2) . '/config/printers/sales.php';
require_once dirname(__DIR__, 2) . '/config/printers/transaction_layout.php';
require_once dirname(__DIR__, 2) . '/app/root-php/migrate_add_printer_layout.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/printer_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/pricing_engine.php';
require_once dirname(__DIR__, 2) . '/helpers/tax_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
$canEditSalesPrice = canEditSalesUnitPrice($conn);
$global_tax_settings = getGlobalTaxSettings($conn);

// Ambil konfigurasi level pelanggan dan default umum
$default_customer_level = getDefaultCustomerLevel($conn);
$all_customer_levels = [];
$salesTenantId = getCurrentTenantId();
$salesStoreId = getCurrentStoreId();
$cl_stmt = $conn->prepare("SELECT * FROM level_pelanggan WHERE tenant_id = ? AND store_id = ? AND is_active = 1 ORDER BY urutan ASC");
if ($cl_stmt) {
    $cl_stmt->bind_param('ii', $salesTenantId, $salesStoreId);
    $cl_stmt->execute();
    $cl_res = $cl_stmt->get_result();
    while ($cl_res && $cl = $cl_res->fetch_assoc()) {
        $cl['nama_level'] = $cl['nama'] ?? 'Eceran';
        $cl['kode_level'] = $cl['kode'] ?? 'ECERAN';
        $all_customer_levels[] = $cl;
    }
    $cl_stmt->close();
}

if (isset($_GET['get_printer_config'])) {
    header('Content-Type: application/json; charset=utf-8');
    $live_settings = getStoreSettings($conn);
    $live_printer = resolveEffectiveSalesPrinter($live_settings);
    $live_layout = getTransactionPrinterLayout($live_settings);

    echo json_encode([
        'success' => true,
        'printerName' => (string)($live_printer['printer_name'] ?? ''),
        'windowsDefault' => (string)($live_printer['windows_default_printer'] ?? ''),
        'paperSize' => (string)($live_layout['kertas_width'] ?? $live_printer['paper_size'] ?? '58'),
        'paperWidth' => (int)($live_layout['kertas_width'] ?? 58),
        'autoCutThermal' => (bool)($live_printer['auto_cut_thermal'] ?? false)
    ]);
    exit;
}

// Handle AJAX request to clear last_sale session
if (isset($_GET['clear_session']) && $_GET['clear_session'] === '1') {
    if (isset($_SESSION['last_sale'])) {
        unset($_SESSION['last_sale']);
    }
    echo json_encode(['success' => true]);
    exit;
}

// Handle AJAX request for WhatsApp receipt text
if (isset($_GET['get_receipt_wa'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    $nomor_struk = isset($_GET['nomor_struk']) ? trim($_GET['nomor_struk']) : '';
    $sale = null;
    
    if (isset($_SESSION['last_sale']) && (empty($nomor_struk) || ($_SESSION['last_sale']['receipt_number'] ?? '') === $nomor_struk)) {
        $sale = $_SESSION['last_sale'];
    } elseif (!empty($nomor_struk)) {
        // Load from database if not in session
        $nomor_struk_esc = $conn->real_escape_string($nomor_struk);
        $td_res = $conn->query("SELECT * FROM transaksi_detail WHERE nomor_struk = '$nomor_struk_esc' ORDER BY id ASC");
        if ($td_res && $td_res->num_rows > 0) {
            $items = [];
            $total_raw = 0;
            $customer_name = '';
            $date = '';
            while ($row = $td_res->fetch_assoc()) {
                $items[] = [
                    'name' => $row['nama_produk'],
                    'quantity' => (int)$row['jumlah'],
                    'price' => (float)$row['harga_jual'],
                    'subtotal' => (float)$row['subtotal'],
                    'discount' => (float)($row['diskon'] ?? 0),
                    'satuan' => $row['satuan_digunakan'] ?? ''
                ];
                $total_raw += (float)$row['subtotal'];
                $customer_name = $row['nama_pelanggan'];
                $date = $row['tanggal_transaksi'];
            }
            
            $pj_res = $conn->query("SELECT * FROM penjualan WHERE nomor_struk = '$nomor_struk_esc' LIMIT 1");
            $pj = ($pj_res && $pj_res->num_rows > 0) ? $pj_res->fetch_assoc() : [];
            $diskon_transaksi = (float)($pj['diskon_transaksi'] ?? 0);
            
            $sale = [
                'receipt_number' => $nomor_struk,
                'customer_name' => $customer_name,
                'customer_phone' => '',
                'date' => $date ?: date('Y-m-d H:i:s'),
                'payment_method' => $pj['metode_pembayaran'] ?? 'cash',
                'biaya_ongkir' => (float)($pj['biaya_ongkir'] ?? 0),
                'diskon_transaksi' => $diskon_transaksi,
                'gross_subtotal' => $total_raw,
                'total_raw' => max(0, $total_raw - $diskon_transaksi),
                'total' => (float)($pj['total'] ?? $total_raw),
                'rounding_amount' => 0,
                'payment' => (float)($pj['total'] ?? $total_raw),
                'change' => 0,
                'items' => $items
            ];
            
            if (!empty($customer_name)) {
                $c_esc = $conn->real_escape_string($customer_name);
                $c_res = $conn->query("SELECT telepon, poin FROM pelanggan WHERE tenant_id = {$salesTenantId} AND store_id = {$salesStoreId} AND nama = '$c_esc' LIMIT 1");
                if ($c_res && $c_row = $c_res->fetch_assoc()) {
                    $sale['customer_phone'] = $c_row['telepon'] ?? '';
                    $sale['customer_total_poin'] = (int)($c_row['poin'] ?? 0);
                }
            }
            $sale['poin_didapat'] = (int)($pj['poin_didapat'] ?? 0);
        }
    }
    
    if (!$sale) {
        echo json_encode(['success' => false, 'message' => 'Struk tidak ditemukan atau sesi telah berakhir.']);
        exit;
    }
    
    // Fetch settings (scoped to active tenant & store)
    $settings = getStoreSettings($conn);
    
    $storeName = strtoupper($settings['nama_toko'] ?? 'POS TOKO');
    $strukNo = $sale['receipt_number'] ?? '-';
    $tgl = date('d/m/Y H:i', strtotime($sale['date'] ?? date('Y-m-d H:i:s')));
    $kasir = $_SESSION['username'] ?? 'Kasir';
    $cust = !empty($sale['customer_name']) ? $sale['customer_name'] : 'Umum';
    $metode = strtoupper($sale['payment_method'] ?? 'cash');
    
    $waText = "🧾 *{$storeName}*\n";
    if (!empty($settings['alamat_toko'])) {
        $waText .= trim($settings['alamat_toko']) . "\n";
    }
    if (!empty($settings['no_tlp_toko'])) {
        $waText .= "Telp: " . trim($settings['no_tlp_toko']) . "\n";
    }
    $waText .= "--------------------------------\n";
    $waText .= "No. Struk : *{$strukNo}*\n";
    $waText .= "Tanggal   : {$tgl}\n";
    $waText .= "Kasir     : {$kasir}\n";
    $waText .= "Pelanggan : {$cust}\n";
    $waText .= "Metode    : {$metode}\n";
    $waText .= "--------------------------------\n";
    
    $total_diskon = 0;
    if (!empty($sale['items'])) {
        foreach ($sale['items'] as $idx => $it) {
            $num = $idx + 1;
            $nama = $it['name'];
            $sat = !empty($it['satuan']) ? " (" . $it['satuan'] . ")" : "";
            $qty = $it['quantity'];
            $harga = number_format($it['price'], 0, ',', '.');
            $sub = number_format($it['subtotal'], 0, ',', '.');
            $disc = floatval($it['discount'] ?? 0);
            $total_diskon += $disc;
            
            $waText .= "{$num}. *{$nama}*{$sat}\n";
            if (!empty($it['is_bundle']) && !empty($it['bundle_components'])) {
                foreach ($it['bundle_components'] as $bcomp) {
                    $waText .= "    - " . ($bcomp['qty_total'] ?? $bcomp['qty_per_bundle'] ?? 1) . " " . ($bcomp['satuan'] ?? '') . " " . ($bcomp['nama'] ?? '') . "\n";
                }
            }
            $waText .= "    {$qty} x Rp {$harga} = Rp {$sub}\n";
            if ($disc > 0) {
                $waText .= "    (Diskon: -Rp " . number_format($disc, 0, ',', '.') . ")\n";
            }
        }
    }
    
    $waText .= "--------------------------------\n";
    $gross_subtotal = floatval($sale['gross_subtotal'] ?? 0);
    if ($gross_subtotal <= 0) {
        if (!empty($sale['items'])) {
            foreach ($sale['items'] as $it) {
                $gross_subtotal += floatval($it['gross_total'] ?? ($it['price'] * $it['quantity']));
            }
        }
        if ($gross_subtotal <= 0) {
            $gross_subtotal = floatval($sale['total_raw'] ?? $sale['total']);
        }
    }
    $diskon_transaksi = floatval($sale['diskon_transaksi'] ?? 0);
    $total_dpp_wa = floatval($sale['total_dpp'] ?? 0);
    $total_pajak_wa = floatval($sale['total_pajak'] ?? ($sale['tax'] ?? 0));
    if ($total_pajak_wa <= 0 && !empty($sale['items'])) {
        foreach ($sale['items'] as $it) {
            $total_pajak_wa += floatval($it['pajak_nominal'] ?? 0);
            $total_dpp_wa += floatval($it['dpp'] ?? 0);
        }
    }
    $waText .= "Subtotal   : Rp " . number_format($gross_subtotal, 0, ',', '.') . "\n";
    if ($diskon_transaksi > 0) {
        $waText .= "Diskon     : -Rp " . number_format($diskon_transaksi, 0, ',', '.') . "\n";
    } elseif ($total_diskon > 0) {
        $waText .= "Diskon     : -Rp " . number_format($total_diskon, 0, ',', '.') . "\n";
    }
    if ($total_pajak_wa > 0) {
        if ($total_dpp_wa > 0) {
            $waText .= "DPP        : Rp " . number_format($total_dpp_wa, 0, ',', '.') . "\n";
        }
        $taxInfoLbl = !empty($sale['pajak_persen_summary']) ? " ({$sale['pajak_persen_summary']})" : "";
        $waText .= "Pajak{$taxInfoLbl} : Rp " . number_format($total_pajak_wa, 0, ',', '.') . "\n";
    }
    if (!empty($sale['biaya_ongkir']) && $sale['biaya_ongkir'] > 0) {
        $waText .= "Ongkir     : +Rp " . number_format($sale['biaya_ongkir'], 0, ',', '.') . "\n";
    }
    if (!empty($sale['rounding_amount']) && $sale['rounding_amount'] > 0) {
        $waText .= "Pembulatan : +Rp " . number_format($sale['rounding_amount'], 0, ',', '.') . "\n";
    }
    $waText .= "*TOTAL      : Rp " . number_format($sale['total'], 0, ',', '.') . "*\n";
    
    if (($sale['payment_method'] ?? 'cash') === 'cash') {
        $waText .= "Bayar      : Rp " . number_format($sale['payment'] ?? 0, 0, ',', '.') . "\n";
        $waText .= "Kembalian  : Rp " . number_format($sale['change'] ?? 0, 0, ',', '.') . "\n";
    } elseif (($sale['payment_method'] ?? '') === 'split') {
        $waText .= "Tunai      : Rp " . number_format($sale['split_cash'] ?? 0, 0, ',', '.') . "\n";
        $waText .= strtoupper($sale['split_method'] ?? 'Non-Tunai') . ": Rp " . number_format($sale['split_non_tunai'] ?? 0, 0, ',', '.') . "\n";
    }
    
    $waText .= "================================\n";
    $footer = !empty($settings['footer_struk']) ? $settings['footer_struk'] : 'Terima Kasih Atas Kunjungannya';
    $waText .= "_{$footer}_\n";
    
    echo json_encode([
        'success' => true,
        'phone' => $sale['customer_phone'] ?? '',
        'customer_name' => $sale['customer_name'] ?? '',
        'receipt_number' => $strukNo,
        'message' => $waText
    ]);
    exit;
}

// Handle AJAX request for receipt content only
if (isset($_GET['get_receipt'])) {
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    $nomor_struk = isset($_GET['nomor_struk']) ? trim($_GET['nomor_struk']) : '';
    $sale = null;

    if (isset($_SESSION['last_sale']) && (empty($nomor_struk) || ($_SESSION['last_sale']['receipt_number'] ?? '') === $nomor_struk)) {
        $sale = $_SESSION['last_sale'];
    } elseif (!empty($nomor_struk)) {
        $nomor_struk_esc = $conn->real_escape_string($nomor_struk);
        $td_res = $conn->query("SELECT * FROM transaksi_detail WHERE nomor_struk = '$nomor_struk_esc' ORDER BY id ASC");
        if ($td_res && $td_res->num_rows > 0) {
            $items = [];
            $total_raw = 0;
            $total_dpp_db = 0;
            $total_pajak_db = 0;
            $customer_name = '';
            $kasir_name = '';
            $date = '';

            // Load bundle breakdown if present
            $bundleCompMap = [];
            $bsdRes = @$conn->query("SELECT bsd.transaksi_detail_id, p.nama, bsd.quantity_per_bundle AS qty_per_bundle, (bsd.quantity_per_bundle * bsd.bundle_qty) AS qty_total, bsd.satuan_digunakan AS satuan FROM bundle_sales_detail bsd LEFT JOIN produk p ON bsd.component_product_id = p.id WHERE bsd.nomor_struk = '$nomor_struk_esc' ORDER BY bsd.id ASC");
            if ($bsdRes) {
                while ($brow = $bsdRes->fetch_assoc()) {
                    $tdIdKey = (int)$brow['transaksi_detail_id'];
                    if (!isset($bundleCompMap[$tdIdKey])) {
                        $bundleCompMap[$tdIdKey] = [];
                    }
                    $bundleCompMap[$tdIdKey][] = [
                        'nama' => $brow['nama'] ?? 'Komponen',
                        'qty_per_bundle' => (float)$brow['qty_per_bundle'],
                        'qty_total' => (float)$brow['qty_total'],
                        'satuan' => $brow['satuan'] ?? 'pcs',
                    ];
                }
            }

            while ($row = $td_res->fetch_assoc()) {
                $tdId = (int)$row['id'];
                $dppVal = (float)($row['dpp'] ?? $row['subtotal']);
                $pjkVal = (float)($row['pajak_nominal'] ?? 0);
                $items[] = [
                    'name' => $row['nama_produk'],
                    'quantity' => (int)$row['jumlah'],
                    'price' => (float)$row['harga_jual'],
                    'gross_total' => ((float)$row['harga_jual'] * (int)$row['jumlah']),
                    'subtotal' => (float)$row['subtotal'],
                    'discount' => (float)($row['diskon'] ?? 0),
                    'dpp' => $dppVal,
                    'pajak_persen' => (float)($row['pajak_persen'] ?? 0),
                    'pajak_nominal' => $pjkVal,
                    'pajak_mode' => $row['pajak_mode'] ?? 'none',
                    'is_bundle' => (int)($row['is_bundle'] ?? 0),
                    'bundle_components' => $bundleCompMap[$tdId] ?? [],
                    'satuan' => $row['satuan_digunakan'] ?? ''
                ];
                $total_raw += ((float)$row['harga_jual'] * (int)$row['jumlah']) - (float)($row['diskon'] ?? 0);
                $total_dpp_db += $dppVal;
                $total_pajak_db += $pjkVal;
                $customer_name = $row['nama_pelanggan'];
                $kasir_name = $row['nama_kasir'] ?? '';
                $date = $row['tanggal_transaksi'];
            }
            
            $pj_res = $conn->query("SELECT * FROM penjualan WHERE nomor_struk = '$nomor_struk_esc' LIMIT 1");
            $pj = ($pj_res && $pj_res->num_rows > 0) ? $pj_res->fetch_assoc() : [];
            $diskon_transaksi = (float)($pj['diskon_transaksi'] ?? 0);
            $pjTaxSum = 0.0;
            $pjDppSum = 0.0;
            $pjTotalSum = 0.0;
            $pjAll = $conn->query("SELECT COALESCE(SUM(total),0) AS tot, COALESCE(SUM(tax),0) AS tx, COALESCE(SUM(dpp_total),0) AS dpp FROM penjualan WHERE nomor_struk = '$nomor_struk_esc'");
            if ($pjAll && ($pSum = $pjAll->fetch_assoc())) {
                $pjTotalSum = (float)$pSum['tot'];
                $pjTaxSum = (float)$pSum['tx'];
                $pjDppSum = (float)$pSum['dpp'];
            }
            $total_final_db = $pjTotalSum > 0 ? ($pjTotalSum + (float)($pj['biaya_ongkir'] ?? 0)) : (float)($pj['total'] ?? $total_raw);
            
            $sale = [
                'receipt_number' => $nomor_struk,
                'customer_name' => $customer_name,
                'cashier_name' => $kasir_name,
                'customer_phone' => '',
                'date' => $date ?: date('Y-m-d H:i:s'),
                'payment_method' => $pj['metode_pembayaran'] ?? 'cash',
                'biaya_ongkir' => (float)($pj['biaya_ongkir'] ?? 0),
                'diskon_transaksi' => $diskon_transaksi,
                'gross_subtotal' => $total_raw + array_sum(array_column($items, 'discount')),
                'total_dpp' => $pjDppSum > 0 ? $pjDppSum : $total_dpp_db,
                'total_pajak' => $pjTaxSum > 0 ? $pjTaxSum : $total_pajak_db,
                'pajak_persen_summary' => $pj['pajak_persen_summary'] ?? '',
                'pajak_status_inklusif' => $pj['pajak_status_inklusif'] ?? 'none',
                'rounding_amount' => (float)($pj['pembulatan'] ?? 0),
                'total_raw' => max(0, $total_raw - $diskon_transaksi),
                'total' => $total_final_db + (float)($pj['pembulatan'] ?? 0),
                'payment' => (float)($pj['bayar'] ?? $pj['uang_tunai'] ?? $total_final_db),
                'change' => (float)($pj['kembalian'] ?? 0),
                'split_cash' => (float)($pj['split_cash'] ?? $pj['uang_tunai'] ?? 0),
                'split_non_tunai' => (float)($pj['split_non_tunai'] ?? $pj['uang_non_tunai'] ?? 0),
                'split_method' => $pj['split_method'] ?? $pj['metode_non_tunai'] ?? 'Transfer',
                'status' => (string)($pj['status'] ?? 'completed'),
                'cancelled_at' => (string)($pj['cancelled_at'] ?? ''),
                'cancelled_by_name' => (string)($pj['cancelled_by_name'] ?? ''),
                'cancel_reason' => (string)($pj['cancel_reason'] ?? ''),
                'items' => $items
            ];
        }
    }

    if (!$sale) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<div style="text-align: center; padding: 40px; color: #dc3545;">';
        echo '<i class="fas fa-exclamation-circle" style="font-size: 48px; margin-bottom: 20px;"></i>';
        echo '<p style="font-size: 16px; margin-bottom: 10px;"><strong>Struk tidak ditemukan!</strong></p>';
        echo '<p style="font-size: 14px; color: #666;">Data struk telah dihapus atau telah habis masa berlaku sesi.</p>';
        echo '</div>';
        exit;
    }
    
    // Fetch settings (scoped to active tenant & store)
    $settings = getStoreSettings($conn);
    
    $printer_layout = getTransactionPrinterLayout($settings);
    $headFF = resolveFontFamily($printer_layout['head_font_family'] ?? 'system-ui, sans-serif');
    $infoFF = resolveFontFamily($printer_layout['info_font_family'] ?? 'system-ui, sans-serif');
    $productFF = resolveFontFamily($printer_layout['product_font_family'] ?? 'system-ui, sans-serif');
    $qtyFF = resolveFontFamily($printer_layout['qty_font_family'] ?? 'system-ui, sans-serif');
    $footerFF = resolveFontFamily($printer_layout['footer_font_family'] ?? 'system-ui, sans-serif');

    $headFS = intval($printer_layout['head_font_size']);
    $headFW = $printer_layout['head_font_weight'];
    $infoFS = intval($printer_layout['info_font_size']);
    $infoFW = $printer_layout['info_font_weight'];
    $productFS = intval($printer_layout['product_font_size']);
    $productFW = $printer_layout['product_font_weight'];
    $qtyFS = intval($printer_layout['qty_font_size']);
    $qtyFW = $printer_layout['qty_font_weight'];
    $footerFS = intval($printer_layout['footer_font_size']);
    $footerFW = $printer_layout['footer_font_weight'];

    $paper_width_mm = intval($printer_layout['kertas_width']);
    $container_width = $paper_width_mm . 'mm';
    $padding_box = "{$printer_layout['margin_top']}mm {$printer_layout['margin_right']}mm {$printer_layout['margin_bottom']}mm {$printer_layout['margin_left']}mm";

    $tgl_transaksi = strtotime($sale['date'] ?? date('Y-m-d H:i:s'));
    $kasir_name = !empty($sale['cashier_name']) ? $sale['cashier_name'] : (!empty($sale['nama_kasir']) ? $sale['nama_kasir'] : ($_SESSION['username'] ?? 'Kasir'));
    $customer_name = !empty($sale['customer_name']) ? $sale['customer_name'] : 'Umum';
    $receipt_number = !empty($sale['receipt_number']) ? $sale['receipt_number'] : (!empty($sale['nomor_struk']) ? $sale['nomor_struk'] : $nomor_struk);
    
    ob_start();
    ?>
    <div class="receipt-paper-box" style="width: <?php echo $container_width; ?>; max-width: <?php echo $container_width; ?>; box-sizing: border-box; font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>; line-height: 1.25; margin: 0 auto; padding: <?php echo $padding_box; ?>; background: #ffffff; color: #000000;">
        <!-- Header Toko -->
        <div class="receipt-header" style="text-align: center; margin-top: 0; margin-bottom: 1mm; font-family: <?php echo $headFF; ?>;">
            <?php if (!empty($settings['logo_toko'])): ?>
                <?php echo renderStoreLogoReceiptHtml($settings['logo_toko']); ?>
            <?php endif; ?>
            <div class="store-name receipt-store-title" style="font-family: <?php echo $headFF; ?>; font-weight: <?php echo $headFW; ?>; font-size: <?php echo $headFS; ?>px; margin-bottom: 0.8mm; text-transform: uppercase;"><?php echo htmlspecialchars($settings['nama_toko']); ?></div>
            <?php if (!empty($settings['alamat_toko'])): ?>
                <div style="font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>; color: #222; line-height: 1.3;">
                <?php 
                $alamat_lines = explode("\n", $settings['alamat_toko']);
                foreach ($alamat_lines as $line): 
                    if (trim($line) !== ''):
                ?>
                    <?php echo htmlspecialchars(trim($line)); ?><br>
                <?php 
                    endif;
                endforeach; 
                ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($settings['no_tlp_toko'])): ?>
                <div style="font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>; margin-top: 0.8mm; color: #222;">Telp: <?php echo htmlspecialchars($settings['no_tlp_toko']); ?></div>
            <?php endif; ?>
        </div>
        
        <div style="border-top: 1.5px dashed #444; margin: 1.2mm 0;"></div>
        
        <div class="receipt-info" style="font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>;">
        <table style="width: 100%; font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>; line-height: 1.3;" cellpadding="0" cellspacing="0">
            <tr>
                <td style="vertical-align: top; text-align: left; width: 46%;">
                    <div><?php echo date('Y-m-d', $tgl_transaksi); ?></div>
                    <div><?php echo date('H:i:s', $tgl_transaksi); ?></div>
                </td>
                <td style="vertical-align: top; text-align: right; width: 54%;">
                    <div>Kasir : <?php echo htmlspecialchars($kasir_name); ?></div>
                    <div>Pelanggan : <?php echo htmlspecialchars($customer_name); ?></div>
                </td>
            </tr>
        </table>
        
        <?php if (!empty($receipt_number)): ?>
        <div class="receipt-number-header" style="text-align: center; margin: 1mm 0 0.5mm 0; font-family: <?php echo $infoFF; ?>; font-size: <?php echo max(11, $infoFS + 1); ?>px; font-weight: bold; letter-spacing: 0.5px; color: #000000;">
            No: <?php echo htmlspecialchars($receipt_number); ?>
        </div>
        <?php endif; ?>
        <?php
            require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
            $saleStatus = (string)($sale['status'] ?? 'completed');
            $saleCancelledBy = (string)($sale['cancelled_by_name'] ?? '');
            $saleCancelledAt = (string)($sale['cancelled_at'] ?? '');
            $saleCancelReason = (string)($sale['cancel_reason'] ?? '');
            if ($saleStatus !== 'cancelled' && !empty($receipt_number)) {
                $rcEsc = $conn->real_escape_string($receipt_number);
                $rcRes = @$conn->query("SELECT status, cancelled_at, cancelled_by_name, cancel_reason FROM penjualan WHERE nomor_struk = '{$rcEsc}' LIMIT 1");
                if ($rcRes && ($rcRow = $rcRes->fetch_assoc())) {
                    $saleStatus = (string)($rcRow['status'] ?? 'completed');
                    $saleCancelledBy = (string)($rcRow['cancelled_by_name'] ?? '');
                    $saleCancelledAt = (string)($rcRow['cancelled_at'] ?? '');
                    $saleCancelReason = (string)($rcRow['cancel_reason'] ?? '');
                }
            }
            echo renderReceiptCancellationBannerHtml($receipt_number, $saleStatus, $saleCancelledBy, $saleCancelledAt, $saleCancelReason);
        ?>
        </div>
        
        <div style="border-top: 1.5px dashed #444; margin: 1.2mm 0;"></div>
        
        <div style="margin: 1mm 0;">
            <?php $total_diskon = 0; ?>
            <?php if (isset($sale['items'])): ?>
                <?php foreach ($sale['items'] as $item): ?>
                    <?php
                        $item_discount = floatval($item['discount'] ?? 0);
                        $item_gross = floatval($item['gross_total'] ?? ($item['subtotal'] + $item_discount));
                        $total_diskon += $item_discount;
                    ?>
                    <div class="receipt-item-block" style="margin-bottom: 1.2mm;">
                        <div class="item-name receipt-item-name" style="font-family: <?php echo $productFF; ?>; font-weight: <?php echo $productFW; ?>; font-size: <?php echo $productFS; ?>px; margin-bottom: 0.5mm; word-break: break-word;"><?php 
                            echo htmlspecialchars($item['name']);
                            if (empty($item['is_bundle']) && !empty($item['satuan'])) {
                                echo ' (' . htmlspecialchars($item['satuan']) . ')';
                            }
                        ?></div>
                        <?php if (!empty($item['is_bundle']) && !empty($item['bundle_components'])): ?>
                        <div style="font-size: <?php echo max(9, $qtyFS - 2); ?>px; color: #444; padding-left: 2mm; margin-bottom: 0.5mm; line-height: 1.2;">
                            <?php foreach ($item['bundle_components'] as $bcomp): ?>
                            <div>- <?php echo rtrim(rtrim(number_format((float)($bcomp['qty_total'] ?? $bcomp['qty_per_bundle'] ?? 1), 2, ',', '.'), '0'), ','); ?> <?php echo htmlspecialchars($bcomp['satuan'] ?? ''); ?> <?php echo htmlspecialchars($bcomp['nama'] ?? ''); ?></div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <table class="receipt-table" style="width: 100%; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px; font-weight: <?php echo $qtyFW; ?>;" cellpadding="0" cellspacing="0">
                            <tr>
                                <td class="receipt-qty-price" style="width: 60%; text-align: left;"><?php echo $item['quantity']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></td>
                                <td class="receipt-qty-price" style="width: 40%; text-align: right; white-space: nowrap;">Rp <?php echo number_format($item_gross, 0, ',', '.'); ?></td>
                            </tr>
                            <?php if ($item_discount > 0): ?>
                            <tr>
                                <td class="receipt-qty-price" style="color: #555;">Diskon</td>
                                <td class="receipt-qty-price" style="text-align: right; white-space: nowrap; color: #555;">- Rp <?php echo number_format($item_discount, 0, ',', '.'); ?></td>
                            </tr>
                            <?php endif; ?>
                        </table>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <div style="border-top: 1.5px dashed #444; margin: 1.2mm 0;"></div>
        
        <?php
            $gross_subtotal = floatval($sale['gross_subtotal'] ?? 0);
            if ($gross_subtotal <= 0) {
                if (!empty($sale['items'])) {
                    foreach ($sale['items'] as $it) {
                        $gross_subtotal += floatval($it['gross_total'] ?? ($it['price'] * $it['quantity']));
                    }
                }
                if ($gross_subtotal <= 0) {
                    $gross_subtotal = floatval($sale['total_raw'] ?? $sale['total']);
                }
            }
            $diskon_transaksi = floatval($sale['diskon_transaksi'] ?? 0);
            $total_dpp_rcp = floatval($sale['total_dpp'] ?? 0);
            $total_pajak_rcp = floatval($sale['total_pajak'] ?? 0);
            if ($total_pajak_rcp <= 0 && !empty($sale['items'])) {
                foreach ($sale['items'] as $it) {
                    $total_pajak_rcp += floatval($it['pajak_nominal'] ?? 0);
                    $total_dpp_rcp += floatval($it['dpp'] ?? 0);
                }
            }
            $pajak_rate_str = trim((string)($sale['pajak_persen_summary'] ?? ''));
            $pajak_mode_str = trim((string)($sale['pajak_status_inklusif'] ?? ''));
            $total_raw = $sale['total_raw'] ?? ($gross_subtotal - $diskon_transaksi);
            $rounding_amount = $sale['rounding_amount'] ?? 0;
            $biaya_ongkir = $sale['biaya_ongkir'] ?? 0;
            $total_final = $sale['total'] ?? $total_raw;
        ?>
        <table class="receipt-table receipt-total-row" style="width: 100%; font-family: <?php echo $qtyFF; ?>; font-weight: <?php echo $qtyFW; ?>; font-size: <?php echo $qtyFS; ?>px; line-height: 1.35; margin-bottom: 1mm;" cellpadding="0" cellspacing="0">
            <tr>
                <td>Sub Total</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">Rp <?php echo number_format($gross_subtotal, 0, ',', '.'); ?></td>
            </tr>
            <?php if (($total_diskon ?? 0) > 0): ?>
            <tr>
                <td>Diskon Produk</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">- Rp <?php echo number_format($total_diskon, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
            <?php if ($diskon_transaksi > 0): ?>
            <tr>
                <td>Diskon Transaksi</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">- Rp <?php echo number_format($diskon_transaksi, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
            <?php if ($total_pajak_rcp > 0): ?>
            <?php if ($total_dpp_rcp > 0): ?>
            <tr>
                <td>DPP</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">Rp <?php echo number_format($total_dpp_rcp, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
            <tr>
                <td>Pajak<?php echo $pajak_rate_str !== '' ? ' (' . htmlspecialchars($pajak_rate_str) . ($pajak_mode_str === 'inclusive' ? ' Incl' : '') . ')' : ''; ?></td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">Rp <?php echo number_format($total_pajak_rcp, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
            <?php if ($biaya_ongkir > 0): ?>
            <tr>
                <td>Ongkir</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">+ Rp <?php echo number_format($biaya_ongkir, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
            <?php if ($rounding_amount > 0): ?>
            <tr>
                <td>Pembulatan</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">+ Rp <?php echo number_format($rounding_amount, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
            <tr style="font-weight: bold; font-size: 1.05em;">
                <td style="padding-top: 0.8mm;">Total</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px; padding-top: 0.8mm;">Rp <?php echo number_format($total_final, 0, ',', '.'); ?></td>
            </tr>
            <?php $payment_method = strtolower($sale['payment_method'] ?? 'cash'); ?>
            <?php if ($payment_method === 'cash'): ?>
            <tr>
                <td style="padding-top: 0.8mm;">Bayar (Cash)</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px; padding-top: 0.8mm;">Rp <?php echo number_format($sale['payment'] ?? $total_final, 0, ',', '.'); ?></td>
            </tr>
            <?php if (($sale['change'] ?? 0) > 0): ?>
            <tr>
                <td>Kembali</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">Rp <?php echo number_format($sale['change'] ?? 0, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
            <?php elseif ($payment_method === 'split'): ?>
            <tr>
                <td style="padding-top: 0.8mm;">Tunai (Cash)</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px; padding-top: 0.8mm;">Rp <?php echo number_format($sale['split_cash'] ?? 0, 0, ',', '.'); ?></td>
            </tr>
            <tr>
                <td><?php echo strtoupper($sale['split_method'] ?? 'Non-Tunai'); ?></td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px;">Rp <?php echo number_format($sale['split_non_tunai'] ?? 0, 0, ',', '.'); ?></td>
            </tr>
            <?php else: ?>
            <tr>
                <td style="padding-top: 0.8mm;">Bayar (<?php echo strtoupper($payment_method); ?>)</td>
                <td style="text-align: right; white-space: nowrap; padding-left: 6px; padding-top: 0.8mm;">Rp <?php echo number_format($total_final, 0, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
        </table>
        
        <?php 
        $sale_poin = intval($sale['poin_didapat'] ?? 0);
        $total_poin_cust = intval($sale['customer_total_poin'] ?? 0);
        if ($sale_poin > 0 || $total_poin_cust > 0): 
        ?>
        <div style="border-top: 1px dashed #444; margin: 1.2mm 0; padding: 0.8mm 0; font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px;">
            <table style="width: 100%;" cellpadding="0" cellspacing="0">
                <?php if ($sale_poin > 0): ?>
                <tr>
                    <td>Poin Diperoleh</td>
                    <td style="text-align: right; font-weight: bold;">+<?php echo number_format($sale_poin, 0, ',', '.'); ?> Poin</td>
                </tr>
                <?php endif; ?>
                <?php if ($total_poin_cust > 0): ?>
                <tr>
                    <td>Total Poin Anda</td>
                    <td style="text-align: right; font-weight: bold;"><?php echo number_format($total_poin_cust, 0, ',', '.'); ?> Poin</td>
                </tr>
                <?php endif; ?>
            </table>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($settings['footer_struk'])): ?>
        <div style="border-top: 1.5px dashed #444; margin: 1.2mm 0;"></div>
        <div class="receipt-footer" style="text-align: center; padding-top: 1mm; padding-bottom: 2mm; font-family: <?php echo $footerFF; ?>; font-size: <?php echo $footerFS; ?>px; font-weight: <?php echo $footerFW; ?>;">
            <div class="receipt-footer-text"><?php echo htmlspecialchars($settings['footer_struk']); ?></div>
        </div>
        <?php endif; ?>
        <!-- Feed spacer agar printer mendorong struk melewati pisau cutter sebelum memotong -->
        <div class="receipt-cutter-feed" style="height: 45mm; min-height: 45mm; line-height: 11mm; font-size: 8px; color: #ffffff; background: #ffffff; text-align: center; clear: both; overflow: hidden; user-select: none;">.<br>.<br>.<br>.</div>
    </div>
    <?php
    echo ob_get_clean();
    exit;
}

// Fetch settings from database (scoped to active tenant & store)
$settings = getStoreSettings($conn);

// Set default printer settings (from pengaturan table & Windows Control Panel)
$printer_settings = resolveEffectiveSalesPrinter($settings);
$printer_layout = getTransactionPrinterLayout($settings);
$dynamic_printer_css = generatePrinterLayoutCSS($printer_layout);
$dynamic_font_css = generatePrinterFontCSS($printer_layout);
$nama_printer_penjualan = $printer_settings['printer_name'];
$ukuran_kertas_penjualan = (string)$printer_layout['kertas_width'];

require_once dirname(__DIR__, 2) . '/helpers/layout_helper.php';
$base_url = getAppBaseUrl();
$sales_print_css_url = $base_url . '/assets/css/print/sales-print.css';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Penjualan - <?php echo htmlspecialchars($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')); ?></title>
    <link rel="icon" type="image/svg+xml" href="../../assets/images/favicon.svg">
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/vendor/jquery-ui/jquery-ui.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/barcode-scanner.css?v=20261214" rel="stylesheet">

    <!-- PRINTER LAYOUT & FONT SETTINGS - Dynamic CSS dari Pengaturan Transaksi -->
    <style>
        <?php echo $dynamic_printer_css; ?>
        <?php echo $dynamic_font_css; ?>
    </style>

    <style>
        /* Reset & Base Styles */
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f7fa;
            overflow-x: hidden;
        }

        /* Modal Pilih Jenis Struk */
        #pilihJenisStrukModal .modal-content {
            border: none;
            border-radius: 20px;
            box-shadow: 0 20px 45px rgba(0,0,0,0.25);
            overflow: hidden;
        }

        .jenis-struk-card {
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 14px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .jenis-struk-card:hover, .jenis-struk-card:has(input:checked) {
            border-color: #00875a;
            background-color: #f0fdf4;
        }

        .custom-radio-teal {
            accent-color: #00875a;
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .custom-radio-teal:checked {
            background-color: #00875a !important;
            border-color: #00875a !important;
        }

        /* Top Navbar Styling */
        .top-navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }

        .top-navbar h2 {
            margin: 0;
            font-size: 24px;
            font-weight: 700;
        }

        .top-info {
            font-size: 14px;
            font-weight: 500;
        }

        /* Transaction Content Styles */
        .transaction-content {
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Search Input Group */
        .input-barang {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            align-items: stretch;
        }

        .input-barang input {
            flex: 1;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.3s ease;
        }

        .input-barang input:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        .input-barang button {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-size: 15px;
            min-width: 100px;
        }

        .input-barang button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }

        .input-barang .danger {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
        }

        .input-barang .danger:hover {
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.4);
        }

        /* Satuan Selection Modal */
        .satuan-option-btn {
            pointer-events: auto;
            position: relative;
            z-index: 1;
        }

        /* Autocomplete Styling */
        .ui-autocomplete {
            max-height: 300px;
            overflow-y: auto;
            overflow-x: hidden;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            z-index: 10000 !important;
            background: white;
            border: 2px solid #667eea;
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .ui-menu-item {
            padding: 0;
            margin: 0;
            border-bottom: 1px solid #e9ecef;
        }

        .ui-menu-item-wrapper {
            padding: 10px 12px;
            cursor: pointer;
            font-size: 14px;
            display: block;
            color: #495057;
        }

        .ui-menu-item:hover .ui-menu-item-wrapper,
        .ui-state-active .ui-menu-item-wrapper,
        .ui-state-focus .ui-menu-item-wrapper {
            background: #667eea !important;
            color: white !important;
            border-color: #667eea !important;
            margin: 0;
        }

        /* Table Styles (Scoped to data tables only, excluding receipts and POS interactive tables) */
        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) th, 
        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) td {
            padding: 15px 12px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }

        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-weight: 600;
            color: white;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) tbody tr {
            transition: background-color 0.2s ease;
        }

        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) tbody tr:hover {
            background-color: #f8f9fa;
        }

        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) tbody tr:last-child td {
            border-bottom: none;
        }

        table:not(.receipt-table):not(.pos-main-cart-table):not(#overlayProductTable) td {
            color: #495057;
            font-size: 14px;
        }

        /* Thermal Receipt Styles - Keep width only on table, preserve Pengaturan font & paper layout */
        #previewReceiptContent table,
        #receipt table,
        #autoPrintReceiptContainer table,
        #waReceiptPaperView table,
        .receipt-container table,
        table.receipt-table {
            width: 100% !important;
            border-collapse: collapse !important;
            border-spacing: 0 !important;
            background: transparent !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            margin: 0 !important;
            padding: 0 !important;
            border: none !important;
        }

        #previewReceiptContent table tr,
        #previewReceiptContent table td,
        #receipt table tr,
        #receipt table td,
        #autoPrintReceiptContainer table tr,
        #autoPrintReceiptContainer table td,
        #waReceiptPaperView table tr,
        #waReceiptPaperView table td,
        .receipt-container table tr,
        .receipt-container table td,
        table.receipt-table tr,
        table.receipt-table td {
            border-collapse: collapse !important;
            border-spacing: 0 !important;
            background: transparent !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            margin: 0 !important;
            padding: 1px 0 !important;
            border: none !important;
            line-height: 1.25 !important;
            color: #000 !important;
            letter-spacing: 0 !important;
            text-transform: none !important;
        }

        #previewReceiptContent td[style*="text-align: right"],
        #receipt td[style*="text-align: right"],
        .receipt-paper-box td[style*="text-align: right"] {
            white-space: nowrap !important;
            padding-left: 6px !important;
        }

        #previewReceiptContent table tr:hover,
        #receipt table tr:hover,
        #autoPrintReceiptContainer table tr:hover,
        #waReceiptPaperView table tr:hover,
        .receipt-container table tr:hover,
        table.receipt-table tr:hover {
            background: transparent !important;
        }

        .receipt-paper-box {
            background: #ffffff !important;
            box-shadow: 0 4px 15px rgba(0,0,0,0.15) !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 4px !important;
            margin: 0 auto !important;
            color: #000 !important;
            line-height: 1.25 !important;
            box-sizing: border-box !important;
            height: auto !important;
            min-height: fit-content !important;
            overflow: visible !important;
            display: block !important;
        }

        #previewReceiptContent {
            max-width: 100%;
            width: 100%;
            height: auto !important;
            margin: 0 auto;
            display: block !important;
        }

        #autoPrintReceiptContainer {
            display: none !important;
            visibility: hidden !important;
            position: absolute !important;
            left: -9999px !important;
            top: -9999px !important;
            width: 0 !important;
            height: 0 !important;
            overflow: hidden !important;
            pointer-events: none !important;
        }

        /* Action Buttons in Table */
        td button {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 13px;
            font-weight: 500;
        }

        td button.btn-danger {
            background: #dc3545;
            color: white;
        }

        td button.btn-danger:hover {
            background: #c82333;
            transform: scale(1.05);
        }

        /* Footer Styles */
        .footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: white;
            padding: 20px 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-top: 20px;
        }

        .footer > div {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .footer > div span {
            font-size: 16px;
            color: #495057;
            font-weight: 500;
        }

        .footer-amount {
            font-weight: 700;
            color: #667eea;
            font-size: 18px;
        }

        .footer .bayar {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            padding: 15px 40px;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 16px;
            min-width: 150px;
        }

        .footer .bayar:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.4);
        }

        .footer .bayar:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
        }

        /* Cart Scroll Container */
        .cart-scroll-container {
            max-height: 400px;
            overflow-y: auto;
            margin-bottom: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .cart-scroll-container table {
            margin-bottom: 0;
        }

        .cart-scroll-container th {
            position: sticky;
            top: 0;
            z-index: 10;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
            color: white !important;
            font-weight: 600;
            padding: 14px 12px !important;
            text-align: left;
            border: none !important;
        }

        .cart-scroll-container tbody tr {
            border-bottom: 1px solid #f0f0f0 !important;
        }

        .cart-scroll-container tbody tr:hover {
            background-color: #f8f9ff !important;
        }

        .cart-scroll-container tbody td {
            border: none !important;
            padding: 12px !important;
            color: #000 !important;
            vertical-align: middle;
        }

        /* Sticky Header */
        .cart-scroll-container thead {
            position: sticky;
            top: 0;
            z-index: 10;
        }

        /* Scrollbar styling */
        .cart-scroll-container::-webkit-scrollbar {
            width: 8px;
        }

        .cart-scroll-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .cart-scroll-container::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 10px;
        }

        .cart-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #764ba2;
        }
        @media print {
            .sidebar, .main-content, #paymentModal, .navbar, .top-navbar, .modal, .modal-backdrop {
                display: none !important;
                visibility: hidden !important;
            }
            #receipt {
                display: block !important;
                width: 58mm;
                font-size: 10px;
                font-family: monospace;
                margin: 0;
                padding: 5px;
            }
            #autoPrintReceiptContainer {
                display: block !important;
                visibility: visible !important;
                position: static !important;
                left: 0 !important;
                top: 0 !important;
                width: var(--paper-width, 58mm) !important;
                max-width: var(--paper-width, 58mm) !important;
                height: auto !important;
                overflow: visible !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            #autoPrintReceiptContainer * {
                visibility: visible !important;
            }
        }

        /* Responsive Design - Full Width Edge-to-Edge Mobile */
        @media (max-width: 768px) {
            .main-content {
                margin: 0 !important;
                padding: 0 !important;
                width: 100vw !important;
                max-width: 100vw !important;
                overflow-x: hidden !important;
            }

            .transaction-content,
            .kp-pos-wrapper {
                margin: 0 !important;
                padding: 0 !important;
                padding-bottom: 85px !important;
                width: 100% !important;
                max-width: 100vw !important;
            }

            .top-navbar {
                display: flex !important;
                flex-direction: row !important;
                align-items: center !important;
                justify-content: space-between !important;
                padding: 10px 14px !important;
                margin: 0 !important;
                border-radius: 0 !important;
                min-height: 52px !important;
                width: 100% !important;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1) !important;
                gap: 8px !important;
            }

            .top-navbar .menu-toggle,
            .top-navbar #menuToggle {
                position: static !important;
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                background: rgba(255, 255, 255, 0.2) !important;
                border: 1px solid rgba(255, 255, 255, 0.3) !important;
                color: #ffffff !important;
                width: 36px !important;
                height: 36px !important;
                border-radius: 8px !important;
                margin: 0 !important;
                box-shadow: none !important;
            }

            .top-navbar h2 {
                font-size: 15px !important;
                margin: 0 !important;
            }

            .top-navbar .pos-timedate-center {
                padding: 4px 8px !important;
                font-size: 11px !important;
                background: rgba(255, 255, 255, 0.2) !important;
                color: #ffffff !important;
                border-color: rgba(255, 255, 255, 0.3) !important;
            }

            .top-navbar .pos-timedate-center i {
                color: #ffffff !important;
            }

            .top-navbar .pos-timedate-center .clock-time {
                background: rgba(0, 0, 0, 0.2) !important;
                color: #ffffff !important;
                border-color: rgba(255, 255, 255, 0.3) !important;
                font-size: 11px !important;
            }

            .kp-top-actions {
                display: flex !important;
                align-items: center !important;
                gap: 6px !important;
            }

            .kp-badge-counter {
                background: rgba(255, 255, 255, 0.2) !important;
                color: #ffffff !important;
                padding: 4px 10px !important;
                border-radius: 20px !important;
                font-size: 11.5px !important;
                font-weight: 600 !important;
                border: 1px solid rgba(255, 255, 255, 0.25) !important;
                display: inline-flex !important;
                align-items: center !important;
                gap: 5px !important;
            }

            .kp-top-btn {
                background: rgba(255, 255, 255, 0.2) !important;
                border: 1px solid rgba(255, 255, 255, 0.25) !important;
                color: #ffffff !important;
                width: 32px !important;
                height: 32px !important;
                border-radius: 50% !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                font-size: 12px !important;
                cursor: pointer !important;
                padding: 0 !important;
                box-shadow: none !important;
                outline: none !important;
            }

            .input-barang {
                flex-wrap: wrap;
            }

            .input-barang .input-group {
                width: 100%;
            }

            .input-barang > button {
                flex: 1;
                min-height: 44px;
            }

            table {
                font-size: 12px;
            }

            th, td {
                padding: 10px 8px;
            }

            .footer {
                flex-direction: column;
                gap: 15px;
            }

            .footer .bayar {
                width: 100%;
            }
        }

        /* Keyboard Shortcut Styling */
        kbd {
            display: inline-block;
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
            color: #fff;
            background-color: #667eea;
            border-radius: 4px;
            box-shadow: 0 2px 4px rgba(102, 126, 234, 0.3);
            font-family: 'Courier New', monospace;
            text-transform: uppercase;
        }

    </style>
    <link href="../../assets/css/modules/sales-kasir-pintar.css?v=20261209c" rel="stylesheet">
    <link href="../../assets/css/modules/sales-mobile.css?v=20261209a" rel="stylesheet">
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Toast Notification for Product Updates -->
    <div id="productUpdateToast" style="position: fixed; top: 80px; right: 20px; z-index: 9999; display: none; min-width: 300px;">
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="box-shadow: 0 4px 12px rgba(0,0,0,0.15); border-left: 4px solid #28a745;">
            <i class="fas fa-sync-alt me-2"></i>
            <strong>Data Produk Diperbarui!</strong>
            <p class="mb-0 mt-1" style="font-size: 13px;">Data produk telah dimuat ulang dari database.</p>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <div class="d-flex align-items-center gap-3">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h2 class="mb-0 fw-bold">Penjualan</h2>
            </div>
            
            <!-- Posisi Tengah Atas: TimeDate Badge Realtime -->
            <div class="pos-timedate-center pos-live-clock" title="Waktu & Tanggal Sistem">
                <i class="fas fa-clock"></i>
                <span class="clock-date"><?php echo date('d M Y'); ?></span>
                <span class="clock-time font-monospace fw-bold"><?php echo date('H:i:s'); ?></span>
            </div>

            <div class="kp-top-actions">
                <button type="button" class="kp-top-btn" id="btnKpRefreshCatalog" title="Muat Ulang Katalog" onclick="refreshProductCatalog()"><i class="fas fa-sync-alt"></i></button>
            </div>
        </nav>

        <!-- Unified POS 2-Column Redesign (Left: Wide Cart Table, Right: Fixed 410px Payment Form) -->
        <div class="transaction-content kp-pos-wrapper">
            <!-- Mobile & Tablet Inline Catalog Section (Visible <= 1024px, Hidden on Desktop > 1024px) -->
            <div class="pos-mobile-catalog-section" id="posMobileCatalogSection">
                <div class="pos-mobile-catalog-bar">
                    <div class="pos-mobile-search-row">
                        <div class="pos-mobile-search-box">
                            <i class="fas fa-search text-muted me-1"></i>
                            <input type="search" id="kpMobileCatalogSearch" placeholder="Cari produk / scan barcode..." autocomplete="off">
                            <button type="button" class="btn btn-link text-muted p-1 text-decoration-none" id="btnKpMobileClearSearch" style="display: none; min-width: 32px; min-height: 32px;" aria-label="Hapus pencarian">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <button type="button" class="pos-mobile-tool-btn btn-scan" id="btnKpMobileScanBarcode" title="Scan Barcode Kamera HP" aria-label="Scan Barcode">
                            <i class="fas fa-barcode"></i>
                        </button>
                        <button type="button" class="pos-mobile-tool-btn" id="btnKpViewToggle" onclick="toggleCatalogViewMode()" title="Ubah Tampilan Grid / List" aria-label="Ubah Tampilan">
                            <i class="fas fa-list" id="kpViewToggleIcon"></i>
                        </button>
                    </div>
                    <div class="pos-mobile-quick-tools">
                        <button type="button" class="pos-mobile-quick-chip" onclick="openCustomerSelectionModal()">
                            <i class="fas fa-user text-primary"></i> <span id="mobileCustomerChipText">Umum</span>
                        </button>
                        <button type="button" class="pos-mobile-quick-chip" onclick="openGlobalDiscountModal()">
                            <i class="fas fa-tags text-danger"></i> Diskon
                        </button>
                        <button type="button" class="pos-mobile-quick-chip" onclick="openOngkirPrompt()">
                            <i class="fas fa-truck text-info"></i> Ongkir
                        </button>
                        <button type="button" class="pos-mobile-quick-chip" onclick="document.getElementById('btnKpManualAdd')?.click()">
                            <i class="fas fa-keyboard text-secondary"></i> Kode Manual
                        </button>
                        <button type="button" class="pos-mobile-quick-chip text-danger" onclick="clearCart()">
                            <i class="fas fa-trash-alt"></i> Reset
                        </button>
                    </div>
                </div>
                <div class="pos-mobile-category-bar" id="kpCategoryChips"></div>
                <div id="kpProductList"></div>
            </div>

            <!-- Main POS 2-Column Body -->
            <div class="kp-pos-body pos-redesign-body">
                <!-- ========================================================
                     KOLOM KIRI: KERANJANG BELANJA (FLEXIBLE WORKSPACE)
                     ======================================================== -->
                <div class="pos-cart-main-column">
                    <!-- Action Toolbar: Cari F1, Scan Barcode Langsung, Tambah Manual, Diskon, Ongkir, Reset -->
                    <div class="pos-cart-toolbar d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2 p-2 bg-white rounded-3 border shadow-sm">
                        <div class="d-flex align-items-center gap-2 flex-grow-1" style="min-width: 260px; max-width: 480px;">
                            <!-- Tombol Utama Buka Katalog Produk (F1) -->
                            <button type="button" class="btn btn-primary btn-sm fw-bold px-2.5 py-1 d-flex align-items-center gap-1.5 rounded-pill shadow-sm flex-shrink-0" id="btnPosOpenCatalog" onclick="openSearchOverlay()" title="Buka Katalog Produk Luas (F1)" style="height: 32px; font-size: 12.5px;">
                                <i class="fas fa-search"></i>
                                <span>Cari Produk</span>
                                <span class="badge bg-white text-primary rounded-pill px-1.5 py-0 fw-bold ms-1" style="font-size: 10.5px;">F1</span>
                            </button>

                            <!-- Input Barcode Langsung di Keranjang Belanja -->
                            <div class="input-group input-group-sm shadow-sm rounded-pill overflow-hidden border flex-grow-1 bg-white" style="height: 32px;">
                                <span class="input-group-text bg-white border-0 text-muted ps-2.5 pe-1.5" style="font-size: 12px;">
                                    <i class="fas fa-barcode"></i>
                                </span>
                                <input type="text" class="form-control border-0 py-1" id="product_search" placeholder="Scan Barcode / Ketik Kode (Enter)..." autocomplete="off" title="Ketik kode/barcode lalu tekan Enter untuk langsung menambahkan ke keranjang" style="font-size: 12.5px;">
                                <button class="btn btn-link text-muted border-0 pe-2 text-decoration-none" type="button" id="btnKpClearSearch" style="display: none;" title="Hapus">
                                    <i class="fas fa-times" style="font-size: 11px;"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Tombol Aksi Tambahan Toolbar -->
                        <div class="d-flex align-items-center gap-1.5 flex-wrap">
                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2.5 py-1" id="btnKpScanBarcode" title="Scan Barcode via Kamera HP/Webcam" style="height: 30px; font-size: 12px;">
                                <i class="fas fa-camera me-1"></i> Scan Kamera
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2.5 py-1" id="btnKpManualAdd" title="Ketik Manual Kode Produk" style="height: 30px; font-size: 12px;">
                                <i class="fas fa-plus me-1"></i> Tambah Manual
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2.5 py-1" id="btnKpDiscount" title="Diskon Transaksi / Promo" onclick="openGlobalDiscountModal()" style="height: 30px; font-size: 12px;">
                                <i class="fas fa-percent me-1"></i> Diskon
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2.5 py-1" id="btnKpOngkir" title="Tambah Biaya Ongkos Kirim" onclick="openOngkirPrompt()" style="height: 30px; font-size: 12px;">
                                <i class="fas fa-truck me-1"></i> Ongkir
                            </button>
                            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-2.5 py-1" id="btnKpClearCart" title="Kosongkan Keranjang Belanja" onclick="clearCart()" style="height: 30px; font-size: 12px;">
                                <i class="fas fa-trash-alt me-1"></i> Reset
                            </button>
                        </div>
                    </div>

                    <!-- Keranjang Belanja Card & Table Container -->
                    <div class="pos-cart-card card border-0 shadow-sm rounded-4 flex-grow-1 overflow-hidden d-flex flex-column">
                        <div class="card-header bg-white py-2 px-3 border-bottom d-flex align-items-center justify-content-between flex-shrink-0">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-primary-subtle text-primary rounded-circle p-1 d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; font-size: 12px;">
                                    <i class="fas fa-shopping-basket"></i>
                                </div>
                                <h6 class="mb-0 fw-bold text-dark" style="font-size: 14px;">Daftar Barang Belanja</h6>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill ms-1 px-2 py-0.5 fw-bold" id="posCartItemBadge" style="font-size: 11px;">0 Item</span>
                            </div>
                            <div class="small text-muted d-none d-md-block" style="font-size: 11.5px;">
                                <i class="fas fa-keyboard me-1 text-primary"></i> <kbd>F1</kbd> Katalog &bull; <kbd>F5</kbd> Pelanggan &bull; <kbd>F2</kbd> Bayar &bull; <kbd>ESC</kbd> Tutup
                            </div>
                        </div>

                        <!-- Area Scrollable Tabel Keranjang / Empty State -->
                        <div class="pos-cart-table-wrapper flex-grow-1 overflow-auto p-0" id="posCartTableWrapper">
                            <!-- Empty State: Ketika keranjang masih kosong -->
                            <div class="pos-cart-empty-state text-center py-4 px-3" id="cartEmptyState">
                                <div class="mb-2">
                                    <div class="d-inline-flex align-items-center justify-content-center bg-light rounded-circle shadow-sm" style="width: 70px; height: 70px; color: #94a3b8;">
                                        <i class="fas fa-shopping-cart fa-2x"></i>
                                    </div>
                                </div>
                                <h6 class="fw-bold text-dark mb-1">Keranjang Belanja Masih Kosong</h6>
                                <p class="text-muted small mb-3" style="max-width: 380px; margin: 0 auto; line-height: 1.4; font-size: 12px;">
                                    Belum ada produk yang dimasukkan ke transaksi. Tekan <strong>F1</strong> atau tombol <strong>Cari Produk</strong> di atas untuk membuka katalog, atau scan barcode langsung.
                                </p>
                                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 py-1.5 fw-semibold shadow-sm d-inline-flex align-items-center gap-1.5" onclick="openSearchOverlay()" style="font-size: 12px;">
                                    <i class="fas fa-search"></i>
                                    <span>Buka Katalog Produk (F1)</span>
                                </button>
                            </div>

                            <!-- Tabel Keranjang (Tampil jika ada barang) -->
                            <div id="cartTableContainer" style="display: none; height: 100%;">
                                <table class="table table-hover align-middle mb-0 pos-main-cart-table" id="mainPosCartTable">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width: 36px;">#</th>
                                            <th style="min-width: 180px;">Produk</th>
                                            <th class="text-center" style="width: 85px;">Satuan</th>
                                            <th class="text-end" style="width: 105px;">Harga Satuan</th>
                                            <th class="text-center" style="width: 115px;">Jumlah (Qty)</th>
                                            <th class="text-end" style="width: 110px;">Subtotal</th>
                                            <th class="text-center" style="width: 42px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="posCartTableBody">
                                        <!-- Diisi secara dinamis oleh JS renderDesktopCartItems() -->
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Fallback elemen tersembunyi agar fungsi-fungsi lama tetap bekerja sempurna -->
                        <table style="display: none;"><tbody id="cart"></tbody></table>
                        <div id="kpDesktopCartItems" style="display: none;"></div>
                    </div>
                </div>

                <!-- ========================================================
                     KOLOM KANAN: FORM PEMBAYARAN (FIXED 410px DESKTOP WIDTH)
                     ======================================================== -->
                <div class="pos-payment-main-column" id="posPaymentMainColumn">
                    <div class="pos-mobile-payment-topbar">
                        <button type="button" class="btn btn-sm btn-light rounded-pill px-3 fw-bold" style="min-height: 40px;" onclick="returnFromPaymentToCart()">
                            <i class="fas fa-arrow-left me-1"></i> Kembali
                        </button>
                        <div class="text-center">
                            <div class="fw-bold" style="font-size: 15px;">Pembayaran</div>
                            <div class="small opacity-75" id="mobilePaymentHeaderTotal">Rp 0</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-2" style="min-height: 40px;" onclick="openMobileCartDrawer()" title="Lihat Keranjang">
                            <i class="fas fa-shopping-cart"></i>
                        </button>
                    </div>
                    <div class="card border-0 shadow-sm rounded-4 h-100 d-flex flex-column overflow-hidden pos-payment-card">
                        <!-- Header Pelanggan -->
                        <div class="pos-payment-header py-3 px-3 border-bottom bg-light">
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="rounded-circle bg-primary-subtle text-primary p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                        <i class="fas fa-user-circle fs-5"></i>
                                    </div>
                                    <div>
                                        <small class="text-muted d-block" style="font-size: 11px; line-height: 1;">Pelanggan Aktif</small>
                                        <div class="d-flex align-items-center gap-1">
                                            <span id="kpDesktopCustomerName" class="fw-bold text-dark" style="font-size: 14px;">Umum</span>
                                            <span id="kpDesktopCustomerLevelBadge" class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 10.5px;"><?php echo htmlspecialchars($default_customer_level['nama'] ?? $default_customer_level['nama_level'] ?? 'Eceran'); ?></span>
                                        </div>
                                    </div>
                                </div>
                                <button type="button" id="btnChangeActiveCustomer" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-1 fw-semibold" onclick="openCustomerSelectionModal()" style="font-size: 12px;">
                                    <i class="fas fa-user-edit me-1"></i> Ubah
                                </button>
                            </div>
                        </div>

                        <!-- Scrollable Form Pembayaran Body -->
                        <div class="pos-payment-body flex-grow-1 overflow-auto p-3">
                            <!-- Informasi Customer / Kontak (disembunyikan otomatis saat pelanggan terdaftar dari tabel pelanggan aktif) -->
                            <div id="posCustomerContactFieldsWrap">
                                <div class="mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <label class="form-label small fw-semibold text-secondary mb-0">
                                            Nama Pelanggan <span id="customerRequired" style="color: red; display: none;">* (Wajib untuk Piutang)</span>
                                        </label>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-success text-decoration-none" onclick="pickContactForSalesPayment()" title="Ambil Nama & WhatsApp dari Kontak HP">
                                            <i class="fas fa-address-book me-1"></i> Ambil Kontak
                                        </button>
                                    </div>
                                    <input type="text" class="form-control form-control-sm" id="modalCustomerName" placeholder="Ketik nama pelanggan...">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary mb-1">
                                        No. WhatsApp <span class="text-muted fw-normal" style="font-size: 11px;">(Opsional, kirim nota digital)</span>
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white text-success border-end-0"><i class="fab fa-whatsapp"></i></span>
                                        <input type="tel" class="form-control border-start-0 ps-0" id="modalCustomerPhone" placeholder="Contoh: 08123456789">
                                    </div>
                                </div>
                            </div>

                            <hr class="my-3 text-secondary opacity-25">

                            <!-- Rincian Tagihan & Subtotal -->
                            <div class="pos-billing-summary mb-3 bg-light rounded-3 p-3 border">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="text-muted small">Subtotal Belanja:</span>
                                    <strong class="text-dark" id="subtotal">Rp 0</strong>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-1 d-none" id="rowDiskonProduk" style="color: #dc3545;">
                                    <span class="small">Diskon Produk:</span>
                                    <strong id="displayDiskonProduk">- Rp 0</strong>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-1 d-none" id="rowDiskonTransaksi" style="color: #dc3545;">
                                    <span class="small">Diskon Transaksi:</span>
                                    <div class="d-flex align-items-center gap-1">
                                        <strong id="displayDiskonTransaksi">- Rp 0</strong>
                                        <button type="button" class="btn btn-link text-danger p-0 ms-1" style="font-size: 11px; text-decoration: none;" onclick="removeTransactionDiscount()" title="Hapus Diskon Transaksi"><i class="fas fa-times-circle"></i></button>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-1 d-none" id="rowDppPajak">
                                    <span class="text-muted small">Dasar Pengenaan Pajak (DPP):</span>
                                    <strong class="text-secondary small" id="displayDppPajak">Rp 0</strong>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-2 d-none" id="rowPajakPenjualan">
                                    <span class="text-muted small" id="labelPajakPenjualan">Pajak Penjualan:</span>
                                    <strong class="text-dark small" id="displayPajakPenjualan">Rp 0</strong>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <label for="biayaOngkir" class="text-muted small mb-0">Ongkos Kirim:</label>
                                    <div style="width: 130px;">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text py-0 px-2" style="font-size: 11px;">Rp</span>
                                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm text-end" id="biayaOngkir" placeholder="0" oninput="updateTotal(); updateModalTotal();" onchange="updateTotal(); updateModalTotal();" onkeydown="if(event.key==='Enter'){event.preventDefault();updateTotal();updateModalTotal();var p=document.getElementById('modalPaymentAmount');if(p){p.focus();p.select();}}">
                                        </div>
                                    </div>
                                </div>

                                <div id="modalDiscountInfo" class="text-danger small mt-1" style="display: none; font-weight: 600;">
                                    <i class="fas fa-tag me-1"></i> Diskon: <span id="modalDiscountText">- Rp 0</span>
                                </div>

                                <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-2">
                                    <span class="fw-bold text-dark fs-6">TOTAL TAGIHAN:</span>
                                    <span class="fw-black fs-4 text-success font-monospace" id="total">Rp 0</span>
                                </div>
                                <!-- Hidden input/span untuk kompatibilitas fungsi submitPayment lama -->
                                <input type="hidden" id="modalTotalAmount" value="Rp 0">
                                <span id="modalDisplayTotal" style="display: none;">Rp 0</span>
                            </div>

                            <!-- Pilihan Metode Pembayaran -->
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary mb-1">Metode Pembayaran</label>
                                <select class="form-select form-select-sm fw-semibold" id="paymentMethod" onchange="handlePaymentMethodChange()">
                                    <option value="cash" selected>💵 Tunai (Cash)</option>
                                    <option value="transfer">📱 QRIS / Transfer Bank</option>
                                    <option value="debit">💳 Kartu Debit</option>
                                    <option value="credit">💳 Kartu Kredit</option>
                                    <option value="split">⚡ Split Payment (Tunai + Non-Tunai)</option>
                                    <option value="piutang">📝 Piutang / Kasbon</option>
                                </select>
                            </div>

                            <!-- Pembayaran Tunai & Kembalian -->
                            <div id="jumlahBayarContainer" class="mb-3">
                                <label class="form-label small fw-semibold text-secondary mb-1">Nominal Uang Diterima (Rp)</label>
                                <div class="input-group mb-2">
                                    <span class="input-group-text fw-bold bg-light">Rp</span>
                                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-lg fw-bold text-end font-monospace" id="modalPaymentAmount" placeholder="0" style="font-size: 20px;">
                                </div>

                                <!-- Quick Cash Presets -->
                                <div class="pos-quick-cash-grid d-flex flex-wrap gap-1 mb-2">
                                    <button type="button" class="btn btn-outline-secondary btn-sm flex-grow-1 py-1" onclick="setUangPas()" style="font-size: 11.5px; font-weight: 600;">
                                        Uang Pas
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm flex-grow-1 py-1" onclick="addPaymentQuickCash(10000)" style="font-size: 11.5px;">
                                        +10rb
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm flex-grow-1 py-1" onclick="addPaymentQuickCash(20000)" style="font-size: 11.5px;">
                                        +20rb
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm flex-grow-1 py-1" onclick="addPaymentQuickCash(50000)" style="font-size: 11.5px;">
                                        +50rb
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm flex-grow-1 py-1" onclick="addPaymentQuickCash(100000)" style="font-size: 11.5px;">
                                        +100rb
                                    </button>
                                </div>

                                <!-- Box Uang Kembalian Realtime -->
                                <div id="changeContainer" class="p-2 px-3 rounded-3 border d-flex align-items-center justify-content-between" style="background: #f0fdf4; border-color: #bbf7d0 !important;">
                                    <span class="fw-bold text-dark small">Kembalian:</span>
                                    <span class="fs-5 fw-bold font-monospace text-success" id="modalChange">Rp 0</span>
                                </div>
                            </div>

                            <!-- Split Payment Form -->
                            <div id="splitPaymentContainer" class="mb-3" style="display: none;">
                                <div style="background-color: #f0f8ff; border: 1.5px solid #667eea; border-radius: 10px; padding: 12px;">
                                    <h6 style="color: #667eea; font-size: 13px; font-weight: 700; margin-bottom: 10px;">
                                        <i class="fas fa-columns me-1"></i> Split Payment
                                    </h6>
                                    <div class="mb-2">
                                        <label class="form-label small mb-1" style="font-size: 11.5px;">Uang Tunai (Cash):</label>
                                        <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="splitCashAmount" placeholder="0" oninput="updateSplitPaymentCalculation()">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small mb-1" style="font-size: 11.5px;">Metode Non-Tunai:</label>
                                        <select class="form-select form-select-sm" id="splitNonTunaiMethod">
                                            <option value="transfer">QRIS / Transfer Bank</option>
                                            <option value="debit">Kartu Debit</option>
                                            <option value="credit">Kartu Kredit</option>
                                            <option value="ewallet">E-Wallet</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small mb-1" style="font-size: 11.5px;">Nominal Non-Tunai:</label>
                                        <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="splitNonTunaiAmount" placeholder="0" oninput="updateSplitPaymentCalculation()">
                                    </div>
                                    <div class="bg-white border rounded p-2 small mt-2">
                                        <div class="d-flex justify-content-between mb-1" style="font-size: 11px;">
                                            <span>Tagihan:</span>
                                            <strong id="splitTotalRequired">Rp 0</strong>
                                        </div>
                                        <div class="d-flex justify-content-between mb-1" style="font-size: 11px;">
                                            <span>Total Input:</span>
                                            <strong id="splitTotalInput">Rp 0</strong>
                                        </div>
                                        <div class="d-flex justify-content-between pt-1 border-top" style="font-size: 11.5px;">
                                            <span>Status:</span>
                                            <strong id="splitDifference" style="color: #dc3545;">Rp 0</strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sticky Pinned Footer: Tombol BAYAR SEKARANG (F2) Selalu Terlihat -->
                        <div class="pos-payment-footer p-3 border-top bg-white">
                            <button type="button" class="btn btn-success w-100 py-3 rounded-3 fw-bold fs-6 shadow-sm d-flex align-items-center justify-content-between px-3 btn-submit-payment-main" id="btnSubmitPaymentDesktop" onclick="submitPaymentDirect()" title="Tekan F2 untuk Bayar Sekarang">
                                <span class="d-flex align-items-center gap-2">
                                    <i class="fas fa-check-circle fa-lg"></i>
                                    <span>BAYAR SEKARANG</span>
                                </span>
                                <span class="badge bg-white text-success rounded-pill px-2 py-1 small">F2</span>
                            </button>
                            <div class="d-flex gap-2 mt-2">
                                <button type="button" class="btn btn-outline-success btn-sm w-100 py-1 fw-semibold" id="btnSubmitPaymentWa" onclick="submitPayment('wa')" title="Selesai & Kirim Struk WhatsApp">
                                    <i class="fab fa-whatsapp me-1"></i> Cetak & WA
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 fw-semibold" id="btnSubmitPaymentSaveOnly" onclick="submitPayment('save')" title="Simpan Transaksi Tanpa Cetak Struk">
                                    <i class="fas fa-save me-1"></i> Simpan Saja
                                </button>
                                <!-- Hidden button for submitPayment selector compatibility -->
                                <button type="button" id="btnSubmitPayment" onclick="submitPayment()" style="display: none;"></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sticky Bottom Floating Cart Bar for Mobile (Screens <= 1024px) -->
            <div class="kp-bottom-bar" id="kpBottomBar">
                <div class="kp-cart-badge-pill" id="kpCartPill" onclick="openMobileCartDrawer()">
                    <span class="kp-cart-qty-number" id="kpCartTotalQty">0</span>
                    <span class="kp-cart-qty-label">Item</span>
                </div>
                <button type="button" class="kp-btn-lanjut is-empty" id="btnKpLanjut" onclick="openMobileCartDrawer()">
                    <span class="kp-lanjut-text">KERANJANG</span>
                    <span class="kp-lanjut-total" id="kpBarTotal">Rp 0</span>
                    <i class="fas fa-chevron-right ms-1"></i>
                </button>
                <button type="button" class="kp-btn-customer" id="btnKpCustomer" title="Pelanggan" onclick="openCustomerSelectionModal()">
                    <i class="fas fa-user"></i>
                </button>
            </div>
        </div>

        <!-- Mobile Cart Drawer Modal (Kasir Pintar Style) -->
        <div class="modal fade" id="mobileCartModal" tabindex="-1" aria-labelledby="mobileCartModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header py-2 px-3 text-white" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                        <h5 class="modal-title fs-6 mb-0" id="mobileCartModalLabel">
                            <i class="fas fa-shopping-cart me-2"></i> Keranjang (<span id="mobileCartItemCount">0</span> Barang)
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body p-2" id="mobileCartModalBody">
                        <div id="mobileCartItemList">
                            <!-- Items dynamically injected -->
                        </div>

                        <!-- Summary card -->
                        <div class="card mt-2 border-0 bg-light p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-muted small">Subtotal:</span>
                                <strong class="text-dark" id="mobileDrawerSubtotal">Rp 0</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1 d-none" id="mobileRowDiskonProduk" style="color: #dc3545;">
                                <span class="small">Diskon Produk:</span>
                                <strong id="mobileDisplayDiskonProduk" class="small">- Rp 0</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1 d-none" id="mobileRowDiskonTransaksi" style="color: #dc3545;">
                                <span class="small">Diskon Transaksi:</span>
                                <div class="d-flex align-items-center gap-1">
                                    <strong id="mobileDisplayDiskonTransaksi" class="small">- Rp 0</strong>
                                    <button type="button" class="btn btn-link text-danger p-0 ms-1" style="font-size: 11px; text-decoration: none;" onclick="removeTransactionDiscount()" title="Hapus Diskon Transaksi"><i class="fas fa-times-circle"></i></button>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1 d-none" id="mobileRowDppPajak">
                                <span class="text-muted small">DPP:</span>
                                <strong id="mobileDisplayDppPajak" class="text-secondary small">Rp 0</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-2 d-none" id="mobileRowPajakPenjualan">
                                <span class="text-muted small" id="mobileLabelPajakPenjualan">Pajak Penjualan:</span>
                                <strong id="mobileDisplayPajakPenjualan" class="text-dark small">Rp 0</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                <span class="fw-bold">Total Pembayaran:</span>
                                <span class="fw-bold fs-5 text-primary" id="mobileDrawerTotal">Rp 0</span>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer p-2 d-flex gap-2">
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="clearCart(); const m = bootstrap.Modal.getInstance(document.getElementById('mobileCartModal')); if (m) m.hide();">
                            <i class="fas fa-trash-alt me-1"></i> Kosongkan
                        </button>
                        <button type="button" class="btn btn-success btn-sm flex-grow-1 fw-bold py-2" onclick="openPaymentFromMobile()">
                            <i class="fas fa-money-bill-wave me-1"></i> Bayar Sekarang
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Fullscreen / Wide Product Search Overlay (Shortcut F1 & Grid/List Modes) -->
        <div class="modal fade" id="modalProductSearchOverlay" tabindex="-1" aria-labelledby="modalProductSearchOverlayLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable" style="max-width: 1280px;">
                <div class="modal-content shadow-lg border-0" style="border-radius: 16px; overflow: hidden; height: 90vh;">
                    <div class="modal-header bg-light border-bottom py-3 px-4">
                        <div class="d-flex align-items-center gap-2 flex-grow-1 me-3">
                            <span class="badge bg-primary px-3 py-2 fs-6 shadow-sm"><i class="fas fa-search me-1"></i> F1</span>
                            <h5 class="modal-title fw-bold text-dark mb-0" id="modalProductSearchOverlayLabel">Katalog & Pencarian Produk</h5>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <!-- Toggle View Mode Grid / List -->
                            <div class="btn-group btn-group-sm me-2 shadow-sm rounded-pill overflow-hidden border bg-white" role="group" aria-label="Mode Tampilan Katalog">
                                <button type="button" class="btn btn-outline-primary active px-3 py-1 fw-semibold" id="btnOverlayViewGrid" onclick="setCatalogOverlayViewMode('grid')" title="Tampilan Kartu Grid">
                                    <i class="fas fa-th-large me-1"></i> Grid
                                </button>
                                <button type="button" class="btn btn-outline-primary px-3 py-1 fw-semibold" id="btnOverlayViewList" onclick="setCatalogOverlayViewMode('list')" title="Tampilan Tabel List">
                                    <i class="fas fa-list me-1"></i> List
                                </button>
                            </div>
                            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-1 fw-semibold" id="btnOverlayScanCamera">
                                <i class="fas fa-barcode me-1"></i> Scan Kamera
                            </button>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup" title="Tutup Katalog (ESC)"></button>
                        </div>
                    </div>
                    
                    <div class="modal-body p-3 p-md-3 d-flex flex-column" style="overflow: hidden; min-height: 0;">
                        <!-- Search Input Bar -->
                        <div class="search-bar-container mb-2 flex-shrink-0">
                            <div class="input-group shadow-sm rounded-pill overflow-hidden border bg-white" style="height: 38px;">
                                <span class="input-group-text bg-white border-0 ps-3 pe-2 text-primary" style="font-size: 13.5px;">
                                    <i class="fas fa-search"></i>
                                </span>
                                <input type="text" class="form-control border-0 py-1" id="overlayProductSearchInput" placeholder="Ketik nama produk, kode produk, atau barcode..." autocomplete="off" style="font-size: 13px;">
                                <button class="btn btn-link text-muted border-0 pe-3 text-decoration-none" type="button" id="btnClearOverlaySearch" style="display: none;" title="Hapus">
                                    <i class="fas fa-times" style="font-size: 12px;"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Category Chips Filter -->
                        <div class="category-chips-wrapper mb-2 flex-shrink-0 overflow-auto py-1 d-flex gap-1.5" id="overlayCategoryChips">
                            <!-- Populated dynamically by JS -->
                        </div>

                        <!-- Product Results Area (Grid Mode & List Mode) -->
                        <div class="overlay-product-grid-container flex-grow-1 p-2" id="overlayProductGridContainer" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; min-height: 0; display: flex; flex-direction: column; overflow: hidden;">
                            <!-- Container Mode Grid (Cards) -->
                            <div class="row g-2 overflow-auto flex-grow-1" id="overlayProductList" style="margin: 0; padding: 4px; height: 100%;">
                                <!-- Populated dynamically by JS in Grid Mode -->
                            </div>

                            <!-- Container Mode List (Table) -->
                            <div class="bg-white rounded-3 border shadow-sm flex-grow-1 overflow-auto" id="overlayProductTableWrapper" style="display: none; height: 100%;">
                                <table class="table table-hover align-middle mb-0" id="overlayProductTable">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width: 38px;">#</th>
                                            <th style="width: 130px;">Kode / Barcode</th>
                                            <th style="min-width: 200px;">Nama Produk</th>
                                            <th style="width: 110px;">Kategori</th>
                                            <th class="text-center" style="width: 75px;">Stok</th>
                                            <th style="width: 75px;">Satuan</th>
                                            <th class="text-end" style="width: 115px;">Harga Jual</th>
                                            <th class="text-center" style="width: 85px;">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="overlayProductTableBody">
                                        <!-- Populated dynamically by JS in List Mode -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light border-top py-2 px-4 d-flex justify-content-between align-items-center">
                        <small class="text-muted">
                            <i class="fas fa-info-circle text-primary me-1"></i> Gunakan <kbd>Panah</kbd> / <kbd>Tab</kbd> untuk memilih produk, <kbd>Enter</kbd> untuk tambah ke keranjang. Tekan <kbd>F5</kbd> ke kolom pelanggan atau <kbd>ESC</kbd> tutup.
                        </small>
                        <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i> Tutup Katalog (ESC)
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Hidden payment modal placeholder to maintain backward compatibility with JS scripts -->
        <div id="paymentModal" style="display: none;" aria-hidden="true"></div>

            <!-- Modal Pilih Promo Diskon Kasir -->
            <div class="modal fade" id="activeDiscountModal" tabindex="-1" aria-labelledby="activeDiscountModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title fw-bold" id="activeDiscountModalLabel">
                                <i class="fas fa-tags me-2"></i> Pilih Promo / Diskon Kasir
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <!-- Tab Options: Promo Terdaftar vs Diskon Total Transaksi -->
                            <ul class="nav nav-pills mb-3 nav-fill" id="discountTab" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active fw-bold" id="pills-promo-tab" data-bs-toggle="pill" data-bs-target="#pills-promo" type="button" role="tab">
                                        <i class="fas fa-gift me-1"></i> Promo Aktif Toko
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link fw-bold" id="pills-manual-tab" data-bs-toggle="pill" data-bs-target="#pills-manual" type="button" role="tab">
                                        <i class="fas fa-receipt me-1"></i> Diskon Total Transaksi
                                    </button>
                                </li>
                            </ul>

                            <div class="tab-content" id="discountTabContent">
                                <!-- TAB 1: PROMO AKTIF TOKO -->
                                <div class="tab-pane fade show active" id="pills-promo" role="tabpanel">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <span class="text-muted small">Promo yang sedang aktif hari ini (<?= date('d M Y') ?>):</span>
                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="resetAllDiscounts()">
                                            <i class="fas fa-times me-1"></i> Hapus Semua Diskon Keranjang
                                        </button>
                                    </div>
                                    <div id="activeDiscountListContainer">
                                        <div class="text-center py-4 text-muted">
                                            <i class="fas fa-spinner fa-spin fa-2x mb-2 text-primary"></i>
                                            <div>Memeriksa promo aktif...</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- TAB 2: MANUAL TRANSACTION DISCOUNT -->
                                <div class="tab-pane fade" id="pills-manual" role="tabpanel">
                                    <div class="card p-3 border-0 bg-light">
                                        <h6 class="fw-bold text-dark mb-3"><i class="fas fa-calculator me-1"></i> Terapkan Diskon Total Transaksi</h6>
                                        <div class="row g-3">
                                            <div class="col-md-5">
                                                <label class="form-label small fw-semibold">Tipe Diskon</label>
                                                <select class="form-select" id="manualDiscountType" onchange="(function(sel){var inp=document.getElementById('manualDiscountValue');if(!inp)return;if(sel.value==='rp'){inp.dataset.rupiahPaused='0';if(window.POSRupiah){window.POSRupiah.attach(inp);window.POSRupiah.setValue(inp,window.POSRupiah.parse(inp.value)||'');}}else{inp.dataset.rupiahPaused='1';if(window.POSRupiah){var v=window.POSRupiah.parse(inp.value);inp.value=v>0?String(v):'';}}})(this)">
                                                    <option value="rp" selected>Nominal Rupiah (Rp)</option>
                                                    <option value="percent">Persentase (%)</option>
                                                </select>
                                            </div>
                                            <div class="col-md-7">
                                                <label class="form-label small fw-semibold">Nilai Potongan</label>
                                                <div class="input-group">
                                                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="manualDiscountValue" placeholder="Contoh: 5.000">
                                                    <button class="btn btn-primary" type="button" onclick="applyManualGlobalDiscount()">
                                                        <i class="fas fa-check me-1"></i> Terapkan
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top">
                                            <small class="text-muted">Diskon ini langsung dipotong dari total belanja transaksi (bukan per item).</small>
                                            <button type="button" class="btn btn-sm btn-outline-danger" id="btnHapusDiskonTransaksi" onclick="removeTransactionDiscount()" style="display: none;">
                                                <i class="fas fa-trash-alt me-1"></i> Hapus Diskon
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hidden form and receipt section remain unchanged -->
            <form id="paymentForm" method="POST" action="process_sale.php" style="display: none;">
                <input type="hidden" name="action" value="save_print">
                <input type="hidden" name="customer_name" id="customerNameInput" value="Umum">
                <input type="hidden" name="customer_id" id="customerIdInput" value="">
                <input type="hidden" name="customer_level_id" id="customerLevelIdInput" value="<?php echo $default_customer_level['id'] ?? 1; ?>">
                <input type="hidden" name="customer_level_name" id="customerLevelNameInput" value="<?php echo htmlspecialchars($default_customer_level['nama'] ?? $default_customer_level['nama_level'] ?? 'Eceran'); ?>">
                <input type="hidden" name="customer_phone" id="customerPhoneInput" value="">
                <input type="hidden" name="payment" id="paymentInput">
                <input type="hidden" name="change" id="changeInput">
                <input type="hidden" name="payment_method" id="paymentMethodInput">
                <input type="hidden" name="rounding_amount" id="roundingAmountInput" value="0">
                <input type="hidden" name="total_raw" id="totalRawInput" value="0">
                <input type="hidden" name="biaya_ongkir" id="biayaOngkirInput" value="0">
                <input type="hidden" name="gross_subtotal" id="grossSubtotalInput" value="0">
                <input type="hidden" name="diskon_transaksi" id="diskonTransaksiInput" value="0">
                <input type="hidden" name="diskon_transaksi_type" id="diskonTransaksiTypeInput" value="rp">
                <input type="hidden" name="diskon_transaksi_value" id="diskonTransaksiValueInput" value="0">
                <!-- Split Payment Fields -->
                <input type="hidden" name="split_cash" id="splitCashInput" value="0">
                <input type="hidden" name="split_non_tunai" id="splitNonTunaiInput" value="0">
                <input type="hidden" name="split_method" id="splitMethodInput" value="">
                <input type="hidden" name="client_tx_id" id="clientTxIdInput" value="">
                <div id="cartInputs"></div>
            </form>

            <!-- Price Error Modal -->
            <div class="modal fade" id="priceErrorModalSales" tabindex="-1">
                <div class="modal-dialog modal-sm">
                    <div class="modal-content border-danger">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title"><i class="fas fa-times-circle"></i> Transaksi Dibatalkan</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-danger mb-0" role="alert">
                                <strong>Harga Tidak Valid!</strong>
                                <p class="mt-3 mb-0" id="priceErrorMessageSales"></p>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-danger" data-bs-dismiss="modal">OK, Perbaiki Harga</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Customer & Level Pelanggan Selection Modal -->
            <div class="modal fade" id="customerSelectModal" tabindex="-1" aria-labelledby="customerSelectModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header py-2 px-3 text-white" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);">
                            <h5 class="modal-title fs-6 mb-0" id="customerSelectModalLabel">
                                <i class="fas fa-users-cog me-2"></i> Pilih Pelanggan & Level Harga
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-3">
                            <!-- Status Pelanggan Aktif -->
                            <div class="p-2 mb-3 rounded bg-light border d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="small text-muted" style="font-size: 11px;">Pelanggan Aktif Saat Ini:</div>
                                    <div class="fw-bold text-dark" id="modalActiveCustNameDisplay">Umum</div>
                                </div>
                                <div class="text-end">
                                    <span class="badge bg-primary px-2 py-1" id="modalActiveCustLevelDisplay"><?php echo htmlspecialchars($default_customer_level['nama'] ?? $default_customer_level['nama_level'] ?? 'Eceran'); ?></span>
                                </div>
                            </div>

                            <!-- Tombol Cepat Pelanggan Umum -->
                            <div class="mb-3">
                                <button type="button" class="btn btn-outline-secondary w-100 py-2 d-flex align-items-center justify-content-between" onclick="selectQuickCustomerUmum()">
                                    <span><i class="fas fa-user me-2 text-primary"></i> <strong>Set ke Pelanggan Umum</strong></span>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($default_customer_level['nama'] ?? $default_customer_level['nama_level'] ?? 'Eceran'); ?></span>
                                </button>
                            </div>

                            <div class="position-relative my-3 text-center">
                                <hr class="text-muted">
                                <span class="position-absolute top-50 start-50 translate-middle bg-white px-2 small text-muted">atau pilih pelanggan terdaftar</span>
                            </div>

                            <!-- Cari Pelanggan dari Database -->
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Cari Pelanggan</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                                    <input type="text" class="form-control" id="customerSearchModalInput" placeholder="Ketik nama atau no HP pelanggan..." autocomplete="off">
                                </div>
                                <div id="customerSearchResultsList" class="list-group mt-2 border rounded" style="max-height: 180px; overflow-y: auto; display: none;"></div>
                            </div>

                            <!-- Level Pelanggan Transaksi Ini -->
                            <div class="mb-2">
                                <label class="form-label small fw-bold">Level Harga Berlaku:</label>
                                <select class="form-select" id="customerLevelOverrideSelect">
                                    <?php foreach ($all_customer_levels as $clv): 
                                        $clvNama = $clv['nama'] ?? $clv['nama_level'] ?? 'Level';
                                        $clvKode = $clv['kode'] ?? $clv['kode_level'] ?? '';
                                    ?>
                                        <option value="<?php echo $clv['id']; ?>" data-nama="<?php echo htmlspecialchars($clvNama); ?>" data-kode="<?php echo htmlspecialchars($clvKode); ?>" <?php echo ($clv['id'] == ($default_customer_level['id'] ?? 1)) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($clvNama); ?><?php echo $clvKode !== '' ? ' (' . htmlspecialchars($clvKode) . ')' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted mt-1 d-block" style="font-size: 11px;">
                                    <i class="fas fa-info-circle text-primary me-1"></i> Jika level harga diganti saat keranjang sudah berisi barang, sistem akan meminta konfirmasi untuk menghitung ulang seluruh harga item.
                                </small>
                            </div>
                        </div>
                        <div class="modal-footer py-2 px-3 bg-light">
                            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
                            <button type="button" class="btn btn-sm btn-primary" onclick="applyCustomerSelection()">
                                <i class="fas fa-check me-1"></i> Terapkan
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Satuan Selection Modal -->
            <div class="modal fade" id="satuanSelectionModal" tabindex="-1" aria-labelledby="satuanSelectionLabel">
                <div class="modal-dialog modal-sm">
                    <div class="modal-content">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title" id="satuanSelectionLabel">
                                <i class="fas fa-ruler"></i> Pilih Satuan & Harga
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div id="satuanOptions" style="display: flex; flex-direction: column; gap: 10px;">
                            </div>
                        </div>
                    </div>
                </div>
            </div>



            <!-- Success Transaction Modal -->
            <div class="modal fade" id="successTransactionModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content" style="border-radius: 15px; border: 3px solid #28a745;">
                        <div class="modal-header" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%); border-radius: 12px 12px 0 0;">
                            <h5 class="modal-title text-white">
                                <i class="fas fa-check-circle me-2"></i> Transaksi Berhasil!
                            </h5>
                        </div>
                        <div class="modal-body text-center py-3">
                            <div class="mb-2">
                                <i class="fas fa-check-circle" style="font-size: 54px; color: #28a745;"></i>
                            </div>
                            <h5 class="mb-1" style="color: #28a745; font-weight: bold;">Pembayaran Sukses</h5>
                            <div class="mb-2">
                                <span id="successStatusBadge" class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1">Lunas</span>
                            </div>
                            <div class="p-2 mb-2 rounded-3 bg-light border d-flex justify-content-between align-items-center small">
                                <span class="text-muted">Total Pembayaran</span>
                                <strong class="text-dark fs-6" id="successTotalAmountDisplay">Rp 0</strong>
                            </div>
                            <div id="changeDisplayContainer" style="display: none;">
                                <div class="p-2 mb-2" style="background: #f0fdf4; border-radius: 10px; border: 1.5px dashed #28a745;">
                                    <div class="text-muted" style="font-size: 12px;">Kembalian</div>
                                    <div id="changeDisplayAmount" style="font-size: 24px; font-weight: bold; color: #28a745;">Rp 0</div>
                                </div>
                            </div>
                            <div class="text-muted" style="font-size: 13px;">
                                <i class="fas fa-receipt me-1"></i> Struk: <strong id="receiptNumberDisplay">-</strong>
                            </div>
                            <div id="salesPrintStatusBadge" class="mt-2 small" style="display: none;"></div>
                        </div>
                        <div class="modal-footer flex-column gap-2" style="border-top: none; padding: 0 15px 15px;">
                            <div class="d-flex w-100 gap-2">
                                <button type="button" class="btn btn-outline-primary flex-fill" onclick="autoPrintReceipt(true)" style="border-radius: 8px; padding: 9px 12px; font-size: 13px;">
                                    <i class="fas fa-print me-1"></i> Cetak Ulang
                                </button>
                                <button type="button" class="btn btn-success flex-fill" onclick="openWhatsAppModal()" style="background-color: #25D366; border-color: #25D366; border-radius: 8px; padding: 9px 12px; font-weight: bold; font-size: 13px;">
                                    <i class="fab fa-whatsapp me-1"></i> Kirim WA
                                </button>
                            </div>
                            <button type="button" class="btn btn-primary w-100" onclick="continueNewTransaction()" style="border-radius: 8px; padding: 10px 16px; font-weight: bold;">
                                <i class="fas fa-shopping-cart me-2"></i> Transaksi Baru
                            </button>
                        </div>
                        <div class="text-center pb-3">
                            <a href="javascript:void(0)" onclick="previewLastTransaction()" class="text-muted" style="font-size: 12px; text-decoration: underline;">
                                <i class="fas fa-eye me-1"></i> Lihat Preview Struk
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Preview Receipt Modal -->
            <div class="modal fade" id="previewReceiptModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" style="z-index: 1060;">
                <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
                    <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.2); overflow: hidden;">
                        <div class="modal-header d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 15px 15px 0 0; padding: 12px 18px;">
                            <h5 class="modal-title text-white mb-0" style="font-size: 16px; font-weight: 700;">
                                <i class="fas fa-receipt me-2"></i> Preview Struk
                            </h5>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-light text-primary fw-bold" onclick="downloadPreviewReceipt()" title="Download Gambar Struk" style="border-radius: 8px; font-size: 12px; padding: 5px 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                                    <i class="fas fa-download me-1"></i> Download
                                </button>
                                <button type="button" class="btn btn-sm btn-light text-success fw-bold" id="btnShareReceiptPhoto" onclick="executeShareStruk()" title="Bagikan Foto Struk" style="border-radius: 8px; font-size: 12px; padding: 5px 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                                    <i class="fas fa-share-alt me-1"></i> Bagikan
                                </button>
                                <button type="button" class="btn-close btn-close-white ms-1" onclick="closePreviewModal()"></button>
                            </div>
                        </div>
                        <div class="modal-body p-3" style="max-height: 72vh; overflow-y: auto; background: #e2e8f0; display: block;">
                            <div id="previewReceiptContent" style="width: 100%; height: auto; display: block;">
                                <!-- Receipt content dynamically injected here -->
                            </div>
                        </div>
                        <div class="modal-footer justify-content-center gap-2" style="border-top: 2px solid #e9ecef; padding: 12px; background: #ffffff;">
                            <button type="button" class="btn btn-outline-secondary" onclick="closePreviewModal()" style="border-radius: 8px; padding: 8px 16px;">
                                <i class="fas fa-times me-1"></i> Tutup
                            </button>
                            <button type="button" class="btn btn-success" onclick="openWhatsAppModal()" style="background-color: #25D366; border-color: #25D366; border-radius: 8px; padding: 8px 16px; font-weight: bold;">
                                <i class="fab fa-whatsapp me-1"></i> Kirim WA
                            </button>
                            <button type="button" class="btn btn-primary" onclick="printReceiptFromModal()" style="border-radius: 8px; padding: 8px 16px;">
                                <i class="fas fa-print me-1"></i> Print Struk
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Bagikan Struk (Foto Struk Saja) -->

            <!-- WhatsApp Receipt Modal -->
            <div class="modal fade" id="waReceiptModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" style="z-index: 1065;">
                <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
                    <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.25);">
                        <div class="modal-header text-white" style="background: linear-gradient(135deg, #25D366 0%, #128C7E 100%); border-radius: 16px 16px 0 0;">
                            <h5 class="modal-title font-weight-bold">
                                <i class="fab fa-whatsapp me-2"></i> Kirim Struk via WhatsApp
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-3">
                            <div class="mb-3">
                                <label class="form-label font-weight-bold mb-1" style="font-size: 13px;">Nomor WhatsApp Penerima</label>
                                <div class="input-group">
                                    <span class="input-group-text" style="background: #e8f5e9; color: #25D366;"><i class="fab fa-whatsapp"></i></span>
                                    <input type="tel" class="form-control" id="waRecipientPhone" placeholder="Contoh: 08123456789 atau 62812...">
                                </div>
                                <small class="text-muted" style="font-size: 11px;">Nomor otomatis diformat ke standar WhatsApp (628...).</small>
                            </div>

                            <!-- Nav Tabs: Foto Struk & Teks Struk -->
                            <ul class="nav nav-pills nav-fill mb-2" id="waModalTabs" role="tablist" style="background: #f1f5f9; padding: 4px; border-radius: 10px;">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active py-1 fw-bold" id="wa-photo-tab" data-bs-toggle="pill" data-bs-target="#wa-photo-pane" type="button" role="tab" style="font-size: 12.5px; border-radius: 8px;">
                                        <i class="fas fa-image me-1"></i> Foto Struk
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link py-1 fw-bold" id="wa-text-tab" data-bs-toggle="pill" data-bs-target="#wa-text-pane" type="button" role="tab" style="font-size: 12.5px; border-radius: 8px;">
                                        <i class="fas fa-align-left me-1"></i> Teks Struk
                                    </button>
                                </li>
                            </ul>

                            <div class="tab-content" id="waModalTabContent">
                                <!-- Tab 1: Foto Struk -->
                                <div class="tab-pane fade show active" id="wa-photo-pane" role="tabpanel">
                                    <div id="waImageLoading" class="text-center py-4 text-muted">
                                        <i class="fas fa-spinner fa-spin fa-2x mb-2 text-success"></i>
                                        <div class="small fw-semibold">Membuat gambar foto struk...</div>
                                    </div>
                                    <div id="waImageContainer" class="text-center p-2 mb-2" style="display: none; background: #e2e8f0; border-radius: 8px; max-height: 330px; overflow-y: auto;">
                                        <img id="waReceiptImagePreview" src="" alt="Foto Struk Belanja" style="display: none; max-width: 280px; width: 100%; border-radius: 4px; box-shadow: 0 4px 14px rgba(0,0,0,0.18);">
                                    </div>

                                    <div class="d-flex gap-2 justify-content-center mb-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary flex-fill" onclick="copyReceiptImageToClipboard()" title="Salin gambar agar bisa langsung di-Paste (Ctrl+V) di WA">
                                            <i class="fas fa-copy me-1"></i> Salin Foto
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" onclick="downloadReceiptImage()" title="Download file foto struk">
                                            <i class="fas fa-download me-1"></i> Download
                                        </button>
                                    </div>

                                    <div class="alert alert-info py-1 px-2 mb-0 small" style="font-size: 11px;">
                                        <i class="fas fa-info-circle me-1"></i> Di HP: langsung terkirim sebagai foto. Di Laptop/PC: foto otomatis disalin, Anda cukup tekan <b>Ctrl + V (Paste)</b> di WhatsApp Web.
                                    </div>
                                </div>

                                <!-- Tab 2: Teks Struk -->
                                <div class="tab-pane fade" id="wa-text-pane" role="tabpanel">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="text-muted small" style="font-size: 11.5px;">Format pesan teks WhatsApp</span>
                                        <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" onclick="copyWaReceiptText()" style="font-size: 12px; color: #128C7E;">
                                            <i class="fas fa-copy me-1"></i> Salin Teks
                                        </button>
                                    </div>
                                    <textarea class="form-control" id="waReceiptMessagePreview" rows="8" style="font-family: 'Courier New', Courier, monospace; font-size: 11.5px; background: #fdfdfd; line-height: 1.35; resize: none;"></textarea>
                                </div>
                            </div>

                            <div id="waCopyAlert" class="alert alert-success py-1 px-2 mt-2 mb-0 text-center" style="display: none; font-size: 12px;">
                                <i class="fas fa-check-circle me-1"></i> <span id="waCopyAlertText">Teks struk berhasil disalin ke clipboard!</span>
                            </div>
                        </div>
                        <div class="modal-footer justify-content-between bg-light" style="border-radius: 0 0 16px 16px; border-top: 1px solid #e9ecef; padding: 12px 16px;">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 8px;">Tutup</button>
                            <button type="button" class="btn btn-success fw-bold" id="btnSendWaModal" onclick="sendWhatsAppReceiptAction()" style="background-color: #25D366; border-color: #25D366; border-radius: 8px; padding: 8px 18px;">
                                <i class="fab fa-whatsapp me-2"></i> Kirim ke WhatsApp
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hidden container for rendering receipt to canvas image -->
            <div id="waReceiptPaperView" style="display: none !important; position: absolute; left: -9999px; top: -9999px; width: 360px; max-width: 360px; background: #ffffff; padding: 12px 10px; font-family: 'Courier New', Courier, monospace; pointer-events: none; visibility: hidden;"></div>

            <!-- Container Cetak Thermal Otomatis (Aktif saat @media print) -->
            <div id="autoPrintReceiptContainer" style="display: none !important; position: absolute; left: -9999px; top: -9999px; width: 0; height: 0; overflow: hidden; pointer-events: none; visibility: hidden;"></div>
        </div>
    </div>
    
    <?php if (isset($_SESSION['last_sale'])): 
        // Use global printer settings
        $ukuran_kertas = $ukuran_kertas_penjualan;
        $nama_printer = $nama_printer_penjualan;
        $headFF = resolveFontFamily($printer_layout['head_font_family'] ?? 'monospace');
        $infoFF = resolveFontFamily($printer_layout['info_font_family'] ?? 'monospace');
        $productFF = resolveFontFamily($printer_layout['product_font_family'] ?? 'monospace');
        $qtyFF = resolveFontFamily($printer_layout['qty_font_family'] ?? 'monospace');
        $footerFF = resolveFontFamily($printer_layout['footer_font_family'] ?? 'monospace');

        $headFS = intval($printer_layout['head_font_size']);
        $headFW = $printer_layout['head_font_weight'];
        $infoFS = intval($printer_layout['info_font_size']);
        $infoFW = $printer_layout['info_font_weight'];
        $productFS = intval($printer_layout['product_font_size']);
        $productFW = $printer_layout['product_font_weight'];
        $qtyFS = intval($printer_layout['qty_font_size']);
        $qtyFW = $printer_layout['qty_font_weight'];
        $footerFS = intval($printer_layout['footer_font_size']);
        $footerFW = $printer_layout['footer_font_weight'];

        $paper_width_mm = intval($printer_layout['kertas_width']);
        $container_width = $paper_width_mm . 'mm';
        $padding_box = "{$printer_layout['margin_top']}mm {$printer_layout['margin_right']}mm {$printer_layout['margin_bottom']}mm {$printer_layout['margin_left']}mm";
    ?>
    <!-- Hidden receipt for direct printing -->
    <div id="receipt" style="display: none;">
        <?php if (isset($_SESSION['last_sale'])): ?>
        <div class="receipt-paper-box" style="width: <?php echo $container_width; ?>; max-width: <?php echo $container_width; ?>; box-sizing: border-box; font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; line-height: 1.25; margin: 0 auto; padding: <?php echo $padding_box; ?>; background: #ffffff;">
            <!-- Header Toko -->
            <div class="receipt-header" style="text-align: center; margin-bottom: 2mm; font-family: <?php echo $headFF; ?>;">
                <?php if (!empty($settings['logo_toko'])): ?>
                    <?php echo renderStoreLogoReceiptHtml($settings['logo_toko']); ?>
                <?php endif; ?>
                <div class="store-name receipt-store-title" style="font-family: <?php echo $headFF; ?>; font-weight: <?php echo $headFW; ?>; font-size: <?php echo $headFS; ?>px; margin-bottom: 1mm;"><?php echo strtoupper($settings['nama_toko']); ?></div>
                <?php if (!empty($settings['alamat_toko'])): ?>
                    <div style="font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>;">
                    <?php 
                    $alamat_lines = explode("\n", $settings['alamat_toko']);
                    foreach ($alamat_lines as $line): 
                        if (trim($line) !== ''):
                    ?>
                        <?php echo trim($line); ?><br>
                    <?php 
                        endif;
                    endforeach; 
                    ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($settings['no_tlp_toko'])): ?>
                    <div style="font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>; margin-top: 1mm;"><?php echo $settings['no_tlp_toko']; ?></div>
                <?php endif; ?>
            </div>
            
            <div style="text-align: center; margin: 1mm 0; border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 1mm 0; font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>;">STRUK PENJUALAN</div>
            
            <div class="receipt-info" style="margin-bottom: 1mm; font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>;">
                <div><?php echo date('d/m/Y H:i:s', strtotime($_SESSION['last_sale']['date'])); ?></div>
                <div>Kasir: <?php echo $_SESSION['username']; ?></div>
                <div>Customer: <?php echo htmlspecialchars($_SESSION['last_sale']['customer_name'] ?? 'Umum'); ?></div>
                <?php $fb_receipt = $_SESSION['last_sale']['receipt_number'] ?? ($_SESSION['last_sale']['nomor_struk'] ?? ''); ?>
                <?php if (!empty($fb_receipt)): ?>
                <div style="text-align: center; margin: 2mm 0 1mm 0; font-weight: bold; font-size: <?php echo max(11, $infoFS + 1); ?>px; letter-spacing: 0.5px;">
                    No: <?php echo htmlspecialchars($fb_receipt); ?>
                </div>
                <?php endif; ?>
                <?php if (isset($_SESSION['last_sale']['payment_method']) && $_SESSION['last_sale']['payment_method'] !== 'cash'): ?>
                <div>Status: <strong><?php echo strtoupper($_SESSION['last_sale']['payment_method']); ?></strong></div>
                <?php endif; ?>
            </div>
            
            <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 1mm 0; margin: 1mm 0;">
            <?php $total_diskon_hidden = 0; ?>
            <?php if (isset($_SESSION['last_sale']['items'])): ?>
                <?php foreach ($_SESSION['last_sale']['items'] as $item): ?>
                    <?php
                        $item_discount_hidden = floatval($item['discount'] ?? 0);
                        $item_gross_hidden = floatval($item['gross_total'] ?? ($item['subtotal'] + $item_discount_hidden));
                        $total_diskon_hidden += $item_discount_hidden;
                    ?>
                    <div class="receipt-item-block" style="margin-bottom: 1.5mm;">
                        <div class="item-name receipt-item-name" style="font-family: <?php echo $productFF; ?>; font-weight: <?php echo $productFW; ?>; font-size: <?php echo $productFS; ?>px; margin-bottom: 0.5mm;"><?php 
                            echo htmlspecialchars($item['name']);
                            if (!empty($item['satuan'])) {
                                echo ' (' . htmlspecialchars($item['satuan']) . ')';
                            }
                        ?></div>
                        <table class="receipt-table" style="width: 100%; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px; font-weight: <?php echo $qtyFW; ?>;" cellpadding="0" cellspacing="0">
                            <tr>
                                <td class="receipt-qty-price" style="width: 55%; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px; font-weight: <?php echo $qtyFW; ?>;"><?php echo $item['quantity']; ?> x <?php echo number_format($item['price'], 0, ',', '.'); ?></td>
                                <td class="receipt-qty-price" style="width: 45%; text-align: right; white-space: nowrap; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px; font-weight: <?php echo $qtyFW; ?>;"><?php echo number_format($item_gross_hidden, 0, ',', '.'); ?></td>
                            </tr>
                            <?php if ($item_discount_hidden > 0): ?>
                            <tr>
                                <td class="receipt-qty-price" style="width: 55%; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px; color: #444;">Diskon</td>
                                <td class="receipt-qty-price" style="width: 45%; text-align: right; white-space: nowrap; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px; color: #444;">- <?php echo number_format($item_discount_hidden, 0, ',', '.'); ?></td>
                            </tr>
                            <?php endif; ?>
                        </table>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            </div>
            
            <?php
                $gross_subtotal_fb = floatval($_SESSION['last_sale']['gross_subtotal'] ?? 0);
                if ($gross_subtotal_fb <= 0) {
                    if (!empty($_SESSION['last_sale']['items'])) {
                        foreach ($_SESSION['last_sale']['items'] as $it) {
                            $gross_subtotal_fb += floatval($it['gross_total'] ?? ($it['price'] * $it['quantity']));
                        }
                    }
                    if ($gross_subtotal_fb <= 0) {
                        $gross_subtotal_fb = floatval($_SESSION['last_sale']['total_raw'] ?? $_SESSION['last_sale']['total']);
                    }
                }
                $diskon_transaksi_fb = floatval($_SESSION['last_sale']['diskon_transaksi'] ?? 0);
                $total_raw = $_SESSION['last_sale']['total_raw'] ?? ($gross_subtotal_fb - $diskon_transaksi_fb);
                $rounding_amount = $_SESSION['last_sale']['rounding_amount'] ?? 0;
                $total_final = $_SESSION['last_sale']['total'] ?? $total_raw;
            ?>
            <table class="receipt-table receipt-total-row" style="width: 100%; font-family: <?php echo $qtyFF; ?>; font-weight: <?php echo $qtyFW; ?>; font-size: <?php echo $qtyFS; ?>px; margin-bottom: 1mm;" cellpadding="0" cellspacing="0">
                <tr>
                    <td>Sub Total</td>
                    <td style="text-align: right;"><?php echo number_format($gross_subtotal_fb, 0, ',', '.'); ?></td>
                </tr>
            </table>
            <?php if ($diskon_transaksi_fb > 0): ?>
            <table class="receipt-table receipt-total-row" style="width: 100%; margin-bottom: 1mm; font-family: <?php echo $qtyFF; ?>; font-weight: <?php echo $qtyFW; ?>; font-size: <?php echo $qtyFS; ?>px;" cellpadding="0" cellspacing="0">
                <tr>
                    <td>Diskon Transaksi</td>
                    <td style="text-align: right;">- <?php echo number_format($diskon_transaksi_fb, 0, ',', '.'); ?></td>
                </tr>
            </table>
            <?php elseif (($total_diskon_hidden ?? 0) > 0): ?>
            <table class="receipt-table receipt-total-row" style="width: 100%; margin-bottom: 1mm; font-family: <?php echo $qtyFF; ?>; font-weight: <?php echo $qtyFW; ?>; font-size: <?php echo $qtyFS; ?>px;" cellpadding="0" cellspacing="0">
                <tr>
                    <td>Total Diskon</td>
                    <td style="text-align: right;">- <?php echo number_format($total_diskon_hidden, 0, ',', '.'); ?></td>
                </tr>
            </table>
            <?php endif; ?>
            <?php if ($rounding_amount > 0): ?>
            <table class="receipt-table receipt-total-row" style="width: 100%; margin-bottom: 1mm; font-family: <?php echo $qtyFF; ?>; font-weight: <?php echo $qtyFW; ?>; font-size: <?php echo $qtyFS; ?>px;" cellpadding="0" cellspacing="0">
                <tr>
                    <td>Pembulatan</td>
                    <td style="text-align: right;"><?php echo number_format($rounding_amount, 0, ',', '.'); ?></td>
                </tr>
            </table>
            <?php endif; ?>
            <table class="receipt-table receipt-total-row" style="width: 100%; font-family: <?php echo $qtyFF; ?>; font-weight: <?php echo $qtyFW; ?>; font-size: <?php echo $qtyFS; ?>px; margin-bottom: 1mm;" cellpadding="0" cellspacing="0">
                <tr>
                    <td>Total Akhir</td>
                    <td style="text-align: right;"><?php echo number_format($total_final, 0, ',', '.'); ?></td>
                </tr>
            </table>
            
            <?php $payment_method = $_SESSION['last_sale']['payment_method'] ?? 'cash'; ?>
            <?php if ($payment_method === 'split'): ?>
            <!-- Split Payment Display -->
            <div style="background-color: #e7f3ff; border: 1px solid #0066cc; padding: 2mm; margin-bottom: 2mm; border-radius: 2px;">
                <div style="font-family: <?php echo $headFF; ?>; font-size: <?php echo $headFS; ?>px; font-weight: <?php echo $headFW; ?>; text-align: center; margin-bottom: 1mm; color: #0066cc;">SPLIT PAYMENT</div>
                <table class="receipt-table" style="width: 100%; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px; font-weight: <?php echo $qtyFW; ?>; margin-bottom: 1mm;" cellpadding="0" cellspacing="0">
                    <tr>
                        <td>Tunai (Cash)</td>
                        <td style="text-align: right;"><?php echo number_format($_SESSION['last_sale']['split_cash'] ?? 0, 0, ',', '.'); ?></td>
                    </tr>
                    <tr style="border-top: 1px solid #0066cc;">
                        <td><?php echo strtoupper($_SESSION['last_sale']['split_method'] ?? 'transfer'); ?></td>
                        <td style="text-align: right;"><?php echo number_format($_SESSION['last_sale']['split_non_tunai'] ?? 0, 0, ',', '.'); ?></td>
                    </tr>
                </table>
            </div>
            <?php elseif ($payment_method === 'cash'): ?>
            <table class="receipt-table receipt-total-row" style="width: 100%; margin-bottom: 1mm; font-family: <?php echo $qtyFF; ?>; font-weight: <?php echo $qtyFW; ?>; font-size: <?php echo $qtyFS; ?>px;" cellpadding="0" cellspacing="0">
                <tr>
                    <td>Bayar</td>
                    <td style="text-align: right;"><?php echo number_format($_SESSION['last_sale']['payment'] ?? 0, 0, ',', '.'); ?></td>
                </tr>
                <tr>
                    <td>Kembali</td>
                    <td style="text-align: right;"><?php echo number_format($_SESSION['last_sale']['change'] ?? 0, 0, ',', '.'); ?></td>
                </tr>
            </table>
            <?php else: ?>
            <div style="text-align: center; margin-bottom: 1mm; font-family: <?php echo $infoFF; ?>; font-size: <?php echo $infoFS; ?>px; font-weight: <?php echo $infoFW; ?>; padding: 1mm; background: #f0f0f0; border: 1px solid #000;">STATUS: <?php echo strtoupper($payment_method); ?></div>
            <?php endif; ?>
            
            <?php 
            $struk_poin_didapat = intval($_SESSION['last_sale']['poin_didapat'] ?? 0);
            $struk_total_poin = intval($_SESSION['last_sale']['customer_total_poin'] ?? 0);
            if ($struk_poin_didapat > 0 || $struk_total_poin > 0): 
            ?>
            <div style="border-top: 1px dashed #000; padding: 1mm 0; margin: 1mm 0; font-family: <?php echo $qtyFF; ?>; font-size: <?php echo $qtyFS; ?>px;">
                <table style="width: 100%;" cellpadding="0" cellspacing="0">
                    <?php if ($struk_poin_didapat > 0): ?>
                    <tr>
                        <td>Poin Diperoleh</td>
                        <td style="text-align: right; font-weight: bold;">+<?php echo number_format($struk_poin_didapat, 0, ',', '.'); ?> Poin</td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($struk_total_poin > 0): ?>
                    <tr>
                        <td>Total Poin Anda</td>
                        <td style="text-align: right; font-weight: bold;"><?php echo number_format($struk_total_poin, 0, ',', '.'); ?> Poin</td>
                    </tr>
                    <?php endif; ?>
                </table>
            </div>
            <?php endif; ?>

            <div class="receipt-footer" style="text-align: center; border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 1mm 0 1mm 0; margin: 1mm 0;">
                <div class="receipt-footer-text" style="font-family: <?php echo $footerFF; ?>; font-size: <?php echo $footerFS; ?>px; font-weight: <?php echo $footerFW; ?>;"><?php echo $settings['footer_struk'] ?? 'Terima Kasih'; ?></div>
            </div>
            <!-- Feed spacer agar printer mendorong struk melewati pisau cutter sebelum memotong -->
            <div class="receipt-cutter-feed" style="height: 45mm; min-height: 45mm; line-height: 11mm; font-size: 8px; color: #ffffff; background: #ffffff; text-align: center; clear: both; overflow: hidden; user-select: none;">.<br>.<br>.<br>.</div>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Konfigurasi printer dari pengaturan database
        window.PRINTER_CONFIG = {
            printerName: <?php echo json_encode($nama_printer_penjualan); ?>,
            paperSize: <?php echo json_encode((string)$printer_layout['kertas_width']); ?>,
            paperWidth: <?php echo json_encode($printer_layout['kertas_width'] . 'mm'); ?>,
            autoCutThermal: <?php echo json_encode((bool)($printer_settings['auto_cut_thermal'] ?? false)); ?>
        };
        
        // Helper function untuk mendapatkan printer config dengan fallback
        window.getPrinterConfig = function() {
            if (typeof window.PRINTER_CONFIG === 'undefined') {
                console.warn('PRINTER_CONFIG not defined, using defaults');
                return {
                    printerName: '',
                    paperSize: '58',
                    autoCutThermal: false
                };
            }
            return window.PRINTER_CONFIG;
        };

        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('autoprint') === '1') {
                setTimeout(function() {
                    printDirectReceipt();
                }, 300);
            } else if (urlParams.get('preview') === '1') {
                setTimeout(function() {
                    previewReceipt();
                }, 300);
            }
        });
        
        function printDirectReceipt() {
            const receiptContent = document.getElementById('receipt');
            if (!receiptContent) {
                window.location.href = 'sales.php';
                return;
            }

            const htmlContent = receiptContent.innerHTML;
            window.printToConfiguredSalesPrinter(htmlContent).then(function(success) {
                if (success) {
                    return;
                }
                alert('Gagal cetak otomatis ke printer yang disetting. Pastikan nama printer benar dan printer aktif di Windows.');
            });
        }

        function loadLatestSalesPrinterConfig() {
            return fetch('sales.php?get_printer_config=1', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(response) {
                return response.json().catch(function() { return null; }).then(function(data) {
                    return { ok: response.ok, data: data };
                });
            })
            .then(function(result) {
                if (result.ok && result.data && result.data.success) {
                    return {
                        printerName: String(result.data.printerName || '').trim(),
                        paperSize: String(result.data.paperSize || '58'),
                        autoCutThermal: !!result.data.autoCutThermal
                    };
                }

                const fallback = window.getPrinterConfig ? window.getPrinterConfig() : (window.PRINTER_CONFIG || {});
                return {
                    printerName: String(fallback.printerName || '').trim(),
                    paperSize: String(fallback.paperSize || '58'),
                    autoCutThermal: !!fallback.autoCutThermal
                };
            })
            .catch(function() {
                const fallback = window.getPrinterConfig ? window.getPrinterConfig() : (window.PRINTER_CONFIG || {});
                return {
                    printerName: String(fallback.printerName || '').trim(),
                    paperSize: String(fallback.paperSize || '58'),
                    autoCutThermal: !!fallback.autoCutThermal
                };
            });
        }

        function printToConfiguredSalesPrinter(htmlContent) {
            if (typeof window.printSalesReceiptDirect === 'function') {
                return window.printSalesReceiptDirect(htmlContent);
            }
            return Promise.resolve(false);
        }
        
        function previewReceipt() {
            const receiptContent = document.getElementById('receipt');
            if (!receiptContent) {
                window.location.href = 'sales.php';
                return;
            }

            const htmlContent = receiptContent.innerHTML;
            openPrintPreview(htmlContent, 'Preview Struk');
        }
    </script>
    <?php endif; ?>
    
    <?php 
    // Clear last sale session after page load
    if (isset($_SESSION['last_sale'])) {
        unset($_SESSION['last_sale']); 
    }
    ?>
    
    <script src="../../assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="../../assets/vendor/jquery-ui/jquery-ui.min.js"></script>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/vendor/html2pdf/html2pdf.bundle.min.js"></script>
    <script src="../../assets/vendor/html2canvas/html2canvas.min.js"></script>
    <!-- SweetAlert2 Modern Popups -->
    <script src="../../assets/vendor/sweetalert2/sweetalert2.all.min.js"></script>
    <!-- Common JS -->
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/android-bluetooth-client.js?v=<?php echo filemtime(__DIR__ . '/../../assets/js/android-bluetooth-client.js'); ?>"></script>
    <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
    <script src="../../assets/vendor/qz-tray/qz-tray-config.js?v=20270101"></script>
    <script src="../../assets/js/modules/settings/windows-printer-agent.js?v=20270101"></script>
    <script src="../../assets/js/print-service-client.js?v=<?php echo filemtime(__DIR__ . '/../../assets/js/print-service-client.js'); ?>"></script>
    <script src="../../assets/js/keyboard-shortcuts.js"></script>
    <script>
        window.POS_BASE_URL = <?php echo json_encode($base_url); ?>;
        window.PEMBULATAN_PEMBAGI = <?php echo json_encode($settings['mode_pembulatan'] ?? 'none'); ?>;
        window.__storeName = <?php echo json_encode($settings['nama_toko'] ?? 'POS'); ?>;
        window.POS_ALLOW_NEGATIVE_STOCK = <?php echo ((int)($global_tax_settings['allow_negative_stock'] ?? ($settings['allow_negative_stock'] ?? 0)) === 1) ? 'true' : 'false'; ?>;
        window.POS_SALES_SCAN_MODE = <?php echo json_encode((($settings['sales_scan_mode'] ?? 'select_unit') === 'auto_add') ? 'auto_add' : 'select_unit'); ?>;
        window.POS_SALES_CAMERA_SCAN_MODE = <?php echo json_encode((($settings['sales_camera_mode'] ?? 'single') === 'continuous') ? 'continuous' : 'single'); ?>;
        window.POS_APP_VERSION = <?php echo json_encode(defined('APP_VERSION') ? APP_VERSION : ''); ?>;
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof navigator !== 'undefined' && navigator.onLine && window.POSOfflineQueue && typeof window.POSOfflineQueue.savePolicy === 'function') {
                fetch('../../api/offline-sync.php?action=get_policy', { credentials: 'same-origin' })
                    .then(function(r) { return r.ok ? r.json() : null; })
                    .then(function(d) {
                        if (d && d.success && d.policy) {
                            window.POSOfflineQueue.savePolicy(d.policy);
                        }
                    })
                    .catch(function() {});
            }
        });
        window.POS_TAX_CONFIG = <?php echo json_encode([
            'sales_tax_active' => ((int)($global_tax_settings['pajak_penjualan_aktif'] ?? 0) === 1),
            'sales_tax_rate' => (float)($global_tax_settings['pajak_penjualan_persen'] ?? 11.0),
            'sales_tax_inclusive' => ((int)($global_tax_settings['pajak_penjualan_inklusif'] ?? 0) === 1),
        ]); ?>;
        window.POS_PRINT_CONFIG = <?php echo json_encode([
            'print_mode' => (string)($settings['print_mode'] ?? 'auto'),
            'print_after_sale' => ((int)($settings['print_after_sale'] ?? 1) === 1),
            'print_copies' => max(1, (int)($settings['print_copies'] ?? 1)),
            'android_print_strategy' => (string)($settings['android_print_strategy'] ?? 'server_bridge'),
            'android_bridge_url' => (string)($settings['android_bridge_url'] ?? 'http://127.0.0.1:9191/print'),
            'lan_printer_ip' => (string)($settings['lan_printer_ip'] ?? ''),
            'paper_width' => (int)($ukuran_kertas_penjualan ?: 58),
            'printer_name' => (string)$nama_printer_penjualan,
        ]); ?>;
        
        // Ensure PRINTER_CONFIG is available globally
        if (typeof window.PRINTER_CONFIG === 'undefined') {
            window.PRINTER_CONFIG = {
                printerName: <?php echo json_encode($nama_printer_penjualan); ?>,
                paperSize: <?php echo json_encode($ukuran_kertas_penjualan); ?>,
                autoCutThermal: <?php echo json_encode((bool)($printer_settings['auto_cut_thermal'] ?? false)); ?>
            };
        }
        
        // Ensure getPrinterConfig is available globally
        if (typeof window.getPrinterConfig === 'undefined') {
            window.getPrinterConfig = function() {
                if (typeof window.PRINTER_CONFIG === 'undefined') {
                    console.warn('PRINTER_CONFIG not defined, using defaults');
                    return {
                        printerName: '',
                        paperSize: '58',
                        autoCutThermal: false
                    };
                }
                return window.PRINTER_CONFIG;
            };
        }

        // Direct / Kiosk print khusus modul penjualan menggunakan hidden iframe
        // Tidak pernah diblokir popup blocker dan langsung mencetak ke Default Printer Windows (Control Panel)
        window.SALES_KIOSK_PRINTING = true;

        if (typeof window.loadLatestSalesPrinterConfig !== 'function') {
            window.loadLatestSalesPrinterConfig = function() {
                return fetch('sales.php?get_printer_config=1', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(response) {
                    return response.json().catch(function() { return null; }).then(function(data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function(result) {
                    if (result.ok && result.data && result.data.success) {
                        return {
                            printerName: String(result.data.printerName || '').trim(),
                            windowsDefault: String(result.data.windowsDefault || '').trim(),
                            paperSize: String(result.data.paperSize || '58'),
                            paperWidth: String(result.data.paperWidth || '58') + 'mm',
                            autoCutThermal: !!result.data.autoCutThermal
                        };
                    }

                    const fallback = window.getPrinterConfig ? window.getPrinterConfig() : (window.PRINTER_CONFIG || {});
                    return {
                        printerName: String(fallback.printerName || '').trim(),
                        windowsDefault: '',
                        paperSize: String(fallback.paperSize || '58'),
                        paperWidth: String(fallback.paperSize || '58') + 'mm',
                        autoCutThermal: !!fallback.autoCutThermal
                    };
                })
                .catch(function() {
                    const fallback = window.getPrinterConfig ? window.getPrinterConfig() : (window.PRINTER_CONFIG || {});
                    return {
                        printerName: String(fallback.printerName || '').trim(),
                        windowsDefault: '',
                        paperSize: String(fallback.paperSize || '58'),
                        paperWidth: String(fallback.paperSize || '58') + 'mm',
                        autoCutThermal: !!fallback.autoCutThermal
                    };
                });
            };
        }

        window.printSalesReceiptDirect = function(htmlContent, titleText) {
            return new Promise(function(resolve) {
                if (!htmlContent || !String(htmlContent).trim()) {
                    console.warn('[sales-print] Konten struk kosong');
                    resolve(false);
                    return;
                }

                // Sediakan konten pada container modal jika ada
                const autoPrintContainer = document.getElementById('autoPrintReceiptContainer');
                if (autoPrintContainer) {
                    autoPrintContainer.innerHTML = htmlContent;
                }

                const title = titleText || 'Struk Penjualan';
                const paperWidth = <?php echo json_encode($printer_layout['kertas_width'] . 'mm'); ?>;
                const dynamicPrinterCss = <?php echo json_encode($dynamic_printer_css); ?>;
                const dynamicFontCss = <?php echo json_encode($dynamic_font_css); ?>;
                const cssHref = <?php echo json_encode($sales_print_css_url); ?>;

                // Gunakan iframe tersembunyi agar popup blocker browser tidak memblokir cetak
                let printFrame = document.getElementById('salesPrintReceiptIframe');
                if (!printFrame) {
                    printFrame = document.createElement('iframe');
                    printFrame.id = 'salesPrintReceiptIframe';
                    printFrame.name = 'salesPrintReceiptIframe';
                    printFrame.style.position = 'fixed';
                    printFrame.style.right = '0';
                    printFrame.style.bottom = '0';
                    printFrame.style.width = '0';
                    printFrame.style.height = '0';
                    printFrame.style.border = '0';
                    printFrame.style.visibility = 'hidden';
                    printFrame.style.pointerEvents = 'none';
                    document.body.appendChild(printFrame);
                }

                const printHTML = `<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>${title}</title>
    <link rel="stylesheet" href="${cssHref}">
    <style>
        @page {
            size: auto;
            margin: 0mm !important;
        }
        :root {
            --paper-width: ${paperWidth};
        }
        html, body {
            margin: 0 !important;
            padding: 0 !important;
            background: #fff;
            font-family: monospace;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        #printArea, .receipt-container {
            width: 100%;
            margin: 0 !important;
            padding: 0 !important;
        }
        .receipt-cutter-feed {
            display: block !important;
            height: 45mm !important;
            min-height: 45mm !important;
            line-height: 11mm !important;
            font-size: 8px !important;
            color: #ffffff !important;
            background: #ffffff !important;
            clear: both !important;
            overflow: hidden !important;
            user-select: none !important;
        }
        ${dynamicPrinterCss}
        ${dynamicFontCss}
    </style>
</head>
<body>
    <div id="printArea">
        <div class="receipt-container">
            ${htmlContent}
        </div>
    </div>
</body>
</html>`;

                try {
                    const frameDoc = printFrame.contentWindow.document;
                    frameDoc.open();
                    frameDoc.write(printHTML);
                    frameDoc.close();

                    function waitForSalesPrintImages(doc, cb) {
                        let done = false;
                        const finish = function() {
                            if (done) return;
                            done = true;
                            setTimeout(cb, 120);
                        };
                        const imgs = doc ? Array.from(doc.querySelectorAll('img')) : [];
                        const pending = imgs.filter(function(img) { return !img.complete; });
                        if (pending.length === 0) {
                            finish();
                            return;
                        }
                        let left = pending.length;
                        const safety = setTimeout(finish, 2500);
                        const tick = function() {
                            left -= 1;
                            if (left <= 0) {
                                clearTimeout(safety);
                                finish();
                            }
                        };
                        pending.forEach(function(img) {
                            img.addEventListener('load', tick, { once: true });
                            img.addEventListener('error', tick, { once: true });
                        });
                    }

                    waitForSalesPrintImages(frameDoc, function() {
                        try {
                            printFrame.contentWindow.focus();
                            printFrame.contentWindow.print();
                            console.log('✓ Struk penjualan berhasil dikirim ke printer via iframe');
                            resolve(true);
                        } catch (frameErr) {
                            console.warn('[sales-print] Gagal via iframe, fallback window.print:', frameErr);
                            const receiptFallback = document.getElementById('receipt');
                            if (receiptFallback) receiptFallback.style.setProperty('display', 'none', 'important');
                            if (autoPrintContainer) {
                                autoPrintContainer.style.display = 'block';
                            }
                            window.print();
                            if (autoPrintContainer) {
                                setTimeout(function() {
                                    autoPrintContainer.style.display = 'none';
                                    if (receiptFallback) receiptFallback.style.removeProperty('display');
                                }, 2000);
                            }
                            resolve(true);
                        }
                    });
                } catch (writeErr) {
                    console.warn('[sales-print] Gagal menulis ke iframe, fallback window.print:', writeErr);
                    if (autoPrintContainer) {
                        autoPrintContainer.style.display = 'block';
                    }
                    window.print();
                    if (autoPrintContainer) {
                        setTimeout(function() {
                            autoPrintContainer.style.display = 'none';
                        }, 2000);
                    }
                    resolve(true);
                }
            });
        };

        window.printSalesReceiptKiosk = window.printSalesReceiptDirect;
        window.printToConfiguredSalesPrinter = window.printSalesReceiptDirect;

        // Print preview function - global agar selalu tersedia
        // Styling disesuaikan dengan transaction_detail_report preview
        function openPrintPreview(htmlContent, titleText) {
            console.log('[openPrintPreview] Opening print preview...');
            const printWindow = window.open('', '', 'height=600,width=450');
            if (!printWindow) {
                console.error('[openPrintPreview] Popup blocked!');
                alert('Popup diblokir. Izinkan popup untuk mencetak.');
                return;
            }
            console.log('[openPrintPreview] Popup window opened successfully');

            const title = titleText || 'Preview Struk';
            const paperWidth = <?php echo json_encode($printer_layout['kertas_width'] . 'mm'); ?>;
            const dynamicPrinterCss = <?php echo json_encode($dynamic_printer_css); ?>;
            const dynamicFontCss = <?php echo json_encode($dynamic_font_css); ?>;
            const cssHref = <?php echo json_encode($sales_print_css_url); ?>;
            
            printWindow.document.write('<html><head><title>' + title + '</title>');
            printWindow.document.write('<link rel="stylesheet" href="' + cssHref + '">');
            printWindow.document.write('<style>:root { --paper-width: ' + paperWidth + '; } ' + dynamicPrinterCss + ' ' + dynamicFontCss + '</style>');
            printWindow.document.write('</head><body class="sales-print-preview">');
            printWindow.document.write('<button class="close-btn" onclick="window.close()">✕ Tutup</button>');
            printWindow.document.write('<button class="print-btn" onclick="window.print();">🖨 Cetak</button>');
            printWindow.document.write('<div class="receipt-container">');
            printWindow.document.write(htmlContent);
            printWindow.document.write('</div>');
            printWindow.document.write('<div class="no-print">Tekan <strong>Ctrl+P</strong> atau klik tombol <strong>Cetak</strong> untuk mencetak</div>');
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.focus();

            printWindow.onafterprint = function() {
                try { printWindow.close(); } catch(e) {}
            };
        }

        function openAutoPrintWindow(htmlContent, titleText) {
            console.log('[openAutoPrintWindow] Opening auto print (iframe mode)...');

            const title = titleText || 'Cetak Struk';
            const paperWidth = <?php echo json_encode($printer_layout['kertas_width'] . 'mm'); ?>;
            const dynamicPrinterCss = <?php echo json_encode($dynamic_printer_css); ?>;
            const dynamicFontCss = <?php echo json_encode($dynamic_font_css); ?>;
            const cssHref = <?php echo json_encode($sales_print_css_url); ?>;

            const printHTML = '<html><head><title>' + title + '</title>' +
                '<link rel="stylesheet" href="' + cssHref + '">' +
                '<style>:root { --paper-width: ' + paperWidth + '; } ' + dynamicPrinterCss + ' ' + dynamicFontCss + ' html, body { margin: 0; padding: 0; background: #fff; }</style>' +
                '<script>' +
                'window.addEventListener("afterprint", function() { setTimeout(function() { window.close(); }, 50); });' +
                '<\/script>' +
                '</head><body class="sales-print-auto"><div class="receipt-container">' + htmlContent + '</div></body></html>';

            try {
                const iframe = document.createElement('iframe');
                iframe.id = 'salesAutoPrintFrame_' + Date.now();
                iframe.style.cssText = 'position:fixed;top:-9999px;left:-9999px;width:1px;height:1px;border:none;opacity:0;pointer-events:none;';
                iframe.setAttribute('aria-hidden', 'true');
                document.body.appendChild(iframe);

                const iframeDoc = iframe.contentWindow.document;
                iframeDoc.open();
                iframeDoc.write(printHTML);
                iframeDoc.close();

                function finishIframePrint() {
                    try {
                        if (iframe.parentNode) {
                            iframe.parentNode.removeChild(iframe);
                        }
                    } catch(e) {}
                }

                try {
                    iframe.contentWindow.addEventListener('afterprint', finishIframePrint);
                } catch(e) {}
                window.addEventListener('afterprint', function parentAfterAuto() {
                    window.removeEventListener('afterprint', parentAfterAuto);
                    finishIframePrint();
                });

                (function waitIframeImgsAndPrint() {
                    let triggered = false;
                    function go() {
                        if (triggered) return;
                        triggered = true;
                        setTimeout(function() {
                            try {
                                iframe.contentWindow.focus();
                                iframe.contentWindow.print();
                            } catch(e) {}
                            setTimeout(finishIframePrint, 2500);
                        }, 120);
                    }
                    const imgs = Array.from(iframeDoc.querySelectorAll('img'));
                    const pending = imgs.filter(function(i) { return !i.complete; });
                    if (pending.length === 0) {
                        go();
                        return;
                    }
                    let left = pending.length;
                    const timer = setTimeout(go, 2500);
                    const doneImg = function() {
                        left -= 1;
                        if (left <= 0) {
                            clearTimeout(timer);
                            go();
                        }
                    };
                    pending.forEach(function(i) {
                        i.addEventListener('load', doneImg, { once: true });
                        i.addEventListener('error', doneImg, { once: true });
                    });
                })();
                return;
            } catch (error) {
                console.warn('[openAutoPrintWindow] Iframe print failed, fallback popup:', error);
            }

            const printWindow = window.open('', '', 'height=600,width=450');
            if (!printWindow) {
                console.error('[openAutoPrintWindow] Popup blocked!');
                alert('Popup diblokir. Izinkan popup untuk mencetak.');
                return;
            }

            printWindow.document.write(printHTML);
            printWindow.document.close();
            printWindow.focus();

            printWindow.onafterprint = function() {
                try { printWindow.close(); } catch(e) {}
            };
            setTimeout(function() {
                try { printWindow.close(); } catch(e) {}
            }, 6000);
        }
        
        // Global listener: ketika cetak selesai atau dialog ditutup, pastikan tampilan struk bersih dan kasir kembali aktif
        window.addEventListener('afterprint', function() {
            console.log('[global afterprint] Selesai penyetrukan, membersihkan sisa elemen cetak...');
            const autoPrintContainer = document.getElementById('autoPrintReceiptContainer');
            if (autoPrintContainer) {
                autoPrintContainer.innerHTML = '';
                autoPrintContainer.style.display = 'none';
            }
            document.querySelectorAll('iframe[id*="PrintFrame"], iframe[id*="printFrame"], iframe[id*="kioskPrintFrame"]').forEach(function(el) {
                try { el.remove(); } catch(e) {}
            });
            const mainContent = document.getElementById('main-content');
            if (mainContent) {
                mainContent.style.display = '';
                mainContent.style.visibility = '';
            }
            const wrapper = document.querySelector('.kp-pos-wrapper');
            if (wrapper) {
                wrapper.style.display = '';
                wrapper.style.visibility = '';
            }
            if (typeof isMobileDevice === 'function' && !isMobileDevice()) {
                const searchInput = document.getElementById('product_search');
                if (searchInput) {
                    searchInput.focus();
                }
            }
        });
    </script>

    <script>
        const LOW_STOCK_THRESHOLD = <?php echo isset($_SESSION['low_stock_threshold']) ? intval($_SESSION['low_stock_threshold']) : 5; ?>;
        window.CAN_EDIT_SALES_PRICE = <?php echo $canEditSalesPrice ? 'true' : 'false'; ?>;
        const STORAGE_KEY = 'pos_sales_cart_' + '<?php echo date('Y-m-d'); ?>';
        let cart = [];
        let dataBarang = [];
        let lastSelectedItem = null;
        let suppressEnter = false;
        let pendingCartItem = null;  // For multi-satuan selection
        let satuanModalKeyHandler = null;
        // Smart Pricing & Customer Level State
        window.DEFAULT_CUSTOMER_LEVEL = <?php echo json_encode($default_customer_level); ?>;
        window.ALL_CUSTOMER_LEVELS = <?php echo json_encode($all_customer_levels); ?>;
        window.activeCustomer = {
            id: null,
            nama: 'Umum',
            telepon: '',
            level_id: window.DEFAULT_CUSTOMER_LEVEL ? parseInt(window.DEFAULT_CUSTOMER_LEVEL.id) : 1,
            level_nama: window.DEFAULT_CUSTOMER_LEVEL ? (window.DEFAULT_CUSTOMER_LEVEL.nama || window.DEFAULT_CUSTOMER_LEVEL.nama_level || 'Eceran') : 'Eceran',
            level_kode: window.DEFAULT_CUSTOMER_LEVEL ? (window.DEFAULT_CUSTOMER_LEVEL.kode || window.DEFAULT_CUSTOMER_LEVEL.kode_level || 'ECERAN') : 'ECERAN'
        };

        function getCumulativeProductQty(kode) {
            let total = 0;
            if (!Array.isArray(cart)) return 0;
            cart.forEach(function(item) {
                if (item.kode === kode) {
                    total += (parseInt(item.qty) || 0);
                }
            });
            return total;
        }

        function resolveSmartPrice(barang, customerLevelId, cumulativeQty, itemSatuan, itemPsId) {
            if (!barang) return null;

            // Cari satuan aktif yang cocok di barang.satuan_list berdasarkan ps_id atau nama satuan
            let activeSatuan = null;
            const satuanList = barang.satuan_list || [];

            if (satuanList.length > 0) {
                if (itemPsId) {
                    activeSatuan = satuanList.find(function(s) {
                        return parseInt(s.ps_id) === parseInt(itemPsId);
                    });
                }
                if (!activeSatuan && itemSatuan) {
                    const searchName = String(itemSatuan).toLowerCase().trim();
                    activeSatuan = satuanList.find(function(s) {
                        return (s.nama_satuan || '').toLowerCase().trim() === searchName;
                    });
                }
            }

            if (!activeSatuan) {
                activeSatuan = barang.default_satuan || (satuanList[0] || {});
            }

            // Tentukan basePrice dari satuan yang sesuai, atau fallback ke harga_jual produk dikali konversi
            let basePrice = 0;
            if (activeSatuan && activeSatuan.satuan_harga !== undefined && activeSatuan.satuan_harga !== null && activeSatuan.satuan_harga !== '') {
                basePrice = parseFloat(activeSatuan.satuan_harga);
            } else {
                const konv = parseFloat(activeSatuan ? activeSatuan.konversi : 1) || 1;
                basePrice = parseFloat(barang.harga_jual || 0) * (konv > 0 ? konv : 1);
            }

            const tierRules = barang.tier_rules || [];
            if (!tierRules.length) {
                return {
                    price: basePrice,
                    is_tiered: false,
                    base_price: basePrice,
                    tier: null,
                    level_id: customerLevelId
                };
            }

            const candidates = tierRules.filter(function(rule) {
                if (rule.is_active !== undefined && rule.is_active !== null && parseInt(rule.is_active) !== 1) {
                    return false;
                }
                if (parseInt(rule.level_id) !== parseInt(customerLevelId)) {
                    return false;
                }

                const konv = parseFloat(activeSatuan ? (activeSatuan.konversi || 1) : 1) || 1;
                const activeSatId = activeSatuan ? parseInt(activeSatuan.satuan_id) : null;
                const activePsId = activeSatuan ? parseInt(activeSatuan.ps_id) : null;

                if (rule.satuan_id) {
                    const ruleSatId = parseInt(rule.satuan_id);
                    if (ruleSatId !== activeSatId && ruleSatId !== activePsId && (!itemPsId || ruleSatId !== parseInt(itemPsId))) {
                        return false;
                    }
                } else if (konv > 1.0) {
                    // Aturan harga bertingkat tanpa satuan_id (satuan dasar produk)
                    // TIDAK boleh diterapkan ke satuan turunan dengan konversi > 1 (seperti kg, dus, pack)
                    return false;
                }

                const minQ = parseInt(rule.min_qty);
                const maxQ = (rule.max_qty !== null && rule.max_qty !== '' && rule.max_qty !== undefined) ? parseInt(rule.max_qty) : null;
                if (cumulativeQty < minQ) return false;
                if (maxQ !== null && cumulativeQty > maxQ) return false;
                return true;
            });

            // Urutkan kandidat:
            // 1. Prioritaskan aturan dengan satuan_id yang spesifik dibandingkan satuan_id null
            // 2. Prioritaskan min_qty terbesar (DESC) agar tier quantity yang paling tepat digunakan
            candidates.sort(function(a, b) {
                const aHasSat = (a.satuan_id !== null && a.satuan_id !== undefined && a.satuan_id !== '') ? 1 : 0;
                const bHasSat = (b.satuan_id !== null && b.satuan_id !== undefined && b.satuan_id !== '') ? 1 : 0;
                if (aHasSat !== bHasSat) {
                    return bHasSat - aHasSat;
                }
                return (parseInt(b.min_qty) || 0) - (parseInt(a.min_qty) || 0);
            });

            const matched = candidates.length > 0 ? candidates[0] : null;

            if (matched) {
                const tierPrice = parseFloat(matched.harga_satuan ?? matched.harga ?? basePrice);
                return {
                    price: tierPrice,
                    is_tiered: true,
                    base_price: basePrice,
                    tier: matched,
                    level_id: customerLevelId
                };
            }

            return {
                price: basePrice,
                is_tiered: false,
                base_price: basePrice,
                tier: null,
                level_id: customerLevelId
            };
        }

        function recalculateAllCartPrices(showNotice) {
            if (!cart || cart.length === 0) {
                renderCart();
                saveCartToStorage();
                return;
            }
            const currentLevelId = window.activeCustomer ? parseInt(window.activeCustomer.level_id) : 1;
            let changes = 0;

            cart.forEach(function(item) {
                if (item.is_manual_price) return; // Jangan timpa jika kasir sengaja input harga manual sementara
                const barang = dataBarang.find(function(b) { return b.kode === item.kode; });
                if (!barang) return;

                const cumQty = getCumulativeProductQty(item.kode);
                const pricing = resolveSmartPrice(barang, currentLevelId, cumQty, item.satuan, item.ps_id);

                if (pricing) {
                    const prevPrice = parseFloat(item.harga) || 0;
                    if (Math.abs(prevPrice - pricing.price) > 0.01) {
                        changes++;
                    }
                    item.harga = pricing.price;
                    item.base_price = pricing.base_price;
                    item.tier_info = pricing;
                }
            });

            renderCart();
            saveCartToStorage();

            if (showNotice && changes > 0) {
                console.log('[Smart Pricing] Harga ' + changes + ' item telah disesuaikan.');
            }
        }

        function applyCustomerState(newCust) {
            if (!newCust) return;
            const defLevel = window.DEFAULT_CUSTOMER_LEVEL || { id: 1, nama: 'Eceran', kode: 'ECERAN' };
            const newLevelId = parseInt(newCust.level_id) || (defLevel ? parseInt(defLevel.id) : 1);
            const newLevelNama = newCust.level_nama || newCust.nama_level || (defLevel ? (defLevel.nama || defLevel.nama_level || 'Eceran') : 'Eceran');
            const newLevelKode = newCust.level_kode || newCust.kode_level || (defLevel ? (defLevel.kode || defLevel.kode_level || 'ECERAN') : 'ECERAN');

            window.activeCustomer = {
                id: newCust.id || null,
                nama: newCust.nama || 'Umum',
                telepon: newCust.telepon || '',
                level_id: newLevelId,
                level_nama: newLevelNama,
                level_kode: newLevelKode
            };

            // Update UI Desktop
            const deskCustName = document.getElementById('kpDesktopCustomerName');
            if (deskCustName) deskCustName.innerText = window.activeCustomer.nama;

            const deskCustBadge = document.getElementById('kpDesktopCustomerLevelBadge');
            if (deskCustBadge) deskCustBadge.innerText = window.activeCustomer.level_nama;

            // Update Hidden Inputs
            const custNameInput = document.getElementById('customerNameInput');
            if (custNameInput) custNameInput.value = window.activeCustomer.nama;

            const custIdInput = document.getElementById('customerIdInput');
            if (custIdInput) custIdInput.value = window.activeCustomer.id || '';

            const custLevelIdInput = document.getElementById('customerLevelIdInput');
            if (custLevelIdInput) custLevelIdInput.value = window.activeCustomer.level_id;

            const custLevelNameInput = document.getElementById('customerLevelNameInput');
            if (custLevelNameInput) custLevelNameInput.value = window.activeCustomer.level_nama;

            const custPhoneInput = document.getElementById('customerPhoneInput');
            if (custPhoneInput) custPhoneInput.value = window.activeCustomer.telepon || '';

            // Sinkronkan ke modal pembayaran
            const modalCustName = document.getElementById('modalCustomerName');
            if (modalCustName) {
                modalCustName.value = (window.activeCustomer.nama && window.activeCustomer.nama !== 'Umum') ? window.activeCustomer.nama : '';
            }
            const modalCustPhone = document.getElementById('modalCustomerPhone');
            if (modalCustPhone) {
                modalCustPhone.value = window.activeCustomer.telepon || '';
            }
            // Sembunyikan input Nama Pelanggan & No. WhatsApp jika pelanggan aktif berasal dari tabel pelanggan
            const contactWrap = document.getElementById('posCustomerContactFieldsWrap');
            if (contactWrap) {
                const hasRegisteredCustomer = Boolean(
                    window.activeCustomer &&
                    parseInt(window.activeCustomer.id, 10) > 0 &&
                    (window.activeCustomer.nama || '').trim().toLowerCase() !== 'umum'
                );
                contactWrap.style.display = hasRegisteredCustomer ? 'none' : '';
            }
        }

        async function setActiveCustomer(newCust, forceConfirm) {
            if (!newCust) return false;
            const currentLevelId = window.activeCustomer ? parseInt(window.activeCustomer.level_id) : 1;
            const newLevelId = parseInt(newCust.level_id) || 1;

            if (cart.length > 0 && currentLevelId !== newLevelId && forceConfirm !== false) {
                const currentName = (window.activeCustomer && window.activeCustomer.level_nama) ? window.activeCustomer.level_nama : 'Level Saat Ini';
                const newName = newCust.level_nama || 'Level Baru';
                
                const confirmMsg = 'Level harga pelanggan berubah dari <strong>"' + currentName + '"</strong> ke <strong>"' + newName + '"</strong>.<br><br>Seluruh harga produk di keranjang akan dihitung ulang secara otomatis berdasarkan level baru.<br><br>Apakah Anda ingin melanjutkan?';
                
                let confirmed = false;
                if (typeof showConfirmDialog === 'function') {
                    confirmed = await showConfirmDialog(confirmMsg, {
                        title: 'Konfirmasi Perubahan Level Harga',
                        confirmText: 'Ya, Hitung Ulang',
                        cancelText: 'Batal',
                        tone: 'warning'
                    });
                } else {
                    confirmed = confirm('Perhatian: Level harga pelanggan berubah dari "' + currentName + '" ke "' + newName + '".\n\nSeluruh harga produk di keranjang akan dihitung ulang secara otomatis berdasarkan level baru. Lanjutkan?');
                }

                if (!confirmed) {
                    return false;
                }
            }

            applyCustomerState(newCust);
            recalculateAllCartPrices(true);
            saveCartToStorage();
            return true;
        }

        function openCustomerSelectionModal() {
            const modalEl = document.getElementById('customerSelectModal');
            if (!modalEl) return;

            const dispName = document.getElementById('modalActiveCustNameDisplay');
            if (dispName) dispName.innerText = window.activeCustomer.nama;

            const dispLevel = document.getElementById('modalActiveCustLevelDisplay');
            if (dispLevel) dispLevel.innerText = window.activeCustomer.level_nama;

            const selectEl = document.getElementById('customerLevelOverrideSelect');
            if (selectEl) selectEl.value = window.activeCustomer.level_id;

            const searchInput = document.getElementById('customerSearchModalInput');
            if (searchInput) searchInput.value = '';

            const resultsDiv = document.getElementById('customerSearchResultsList');
            if (resultsDiv) {
                resultsDiv.innerHTML = '';
                resultsDiv.style.display = 'none';
            }

            const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            bsModal.show();
        }

        async function selectQuickCustomerUmum() {
            const defLevel = window.DEFAULT_CUSTOMER_LEVEL || { id: 1, nama: 'Eceran', kode: 'ECERAN' };
            const defNama = defLevel.nama || defLevel.nama_level || 'Eceran';
            const defKode = defLevel.kode || defLevel.kode_level || 'ECERAN';
            const ok = await setActiveCustomer({
                id: null,
                nama: 'Umum',
                telepon: '',
                level_id: defLevel.id,
                level_nama: defNama,
                level_kode: defKode
            });

            if (ok) {
                const modalEl = document.getElementById('customerSelectModal');
                if (modalEl) {
                    if (document.activeElement && modalEl.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
                        document.activeElement.blur();
                    }
                    const bsModal = bootstrap.Modal.getInstance(modalEl);
                    if (bsModal) bsModal.hide();
                }
            }
        }

        async function applyCustomerSelection() {
            const selectEl = document.getElementById('customerLevelOverrideSelect');
            const selectedOpt = selectEl ? selectEl.options[selectEl.selectedIndex] : null;
            const newLevelId = selectEl ? parseInt(selectEl.value) : 1;
            const newLevelNama = selectedOpt ? selectedOpt.getAttribute('data-nama') : 'Eceran';
            const newLevelKode = selectedOpt ? selectedOpt.getAttribute('data-kode') : 'ECERAN';

            const updatedCust = {
                id: window.activeCustomer.id,
                nama: window.activeCustomer.nama,
                telepon: window.activeCustomer.telepon,
                level_id: newLevelId,
                level_nama: newLevelNama,
                level_kode: newLevelKode
            };

            const ok = await setActiveCustomer(updatedCust);
            if (ok) {
                const modalEl = document.getElementById('customerSelectModal');
                if (modalEl) {
                    if (document.activeElement && modalEl.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
                        document.activeElement.blur();
                    }
                    const bsModal = bootstrap.Modal.getInstance(modalEl);
                    if (bsModal) bsModal.hide();
                }
            }
        }

        let customerSearchTimeout = null;
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('customerSearchModalInput');
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const term = this.value.trim();
                    const resultsDiv = document.getElementById('customerSearchResultsList');
                    if (!resultsDiv) return;

                    if (customerSearchTimeout) clearTimeout(customerSearchTimeout);

                    if (term.length < 2) {
                        resultsDiv.innerHTML = '';
                        resultsDiv.style.display = 'none';
                        return;
                    }

                    customerSearchTimeout = setTimeout(function() {
                        const renderCustomerList = function(data) {
                            if (!Array.isArray(data) || data.length === 0) {
                                resultsDiv.innerHTML = '<div class="list-group-item text-muted small py-2">Tidak ada pelanggan ditemukan</div>';
                                resultsDiv.style.display = 'block';
                                return;
                            }

                            resultsDiv.innerHTML = '';
                            data.forEach(function(cust) {
                                const custId = cust.id || '';
                                const custNama = cust.nama || cust.value || '';
                                const custPhone = cust.telepon || '';
                                const levelId = cust.level_id || (window.DEFAULT_CUSTOMER_LEVEL ? window.DEFAULT_CUSTOMER_LEVEL.id : 1);
                                const levelNama = cust.nama_level || 'Eceran';
                                const levelKode = cust.kode_level || 'ECERAN';

                                const itemA = document.createElement('a');
                                itemA.href = 'javascript:void(0)';
                                itemA.className = 'list-group-item list-group-item-action py-2 px-3 d-flex justify-content-between align-items-center';
                                itemA.innerHTML = '<div>' +
                                    '<div class="fw-bold text-dark small"><i class="fas fa-user text-primary me-1"></i> ' + escapeHtml(custNama) + '</div>' +
                                    (custPhone ? '<div class="text-muted" style="font-size: 11px;"><i class="fas fa-phone-alt me-1"></i>' + escapeHtml(custPhone) + '</div>' : '') +
                                    '</div>' +
                                    '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">' + escapeHtml(levelNama) + '</span>';

                                itemA.addEventListener('click', function(e) {
                                    e.preventDefault();
                                    handleCustomerSearchResultClick(custId, custNama, custPhone, levelId, levelNama, levelKode);
                                });

                                resultsDiv.appendChild(itemA);
                            });

                            resultsDiv.style.display = 'block';
                        };

                        fetch('get_customers.php?term=' + encodeURIComponent(term))
                            .then(function(res) { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                            .then(function(data) {
                                if (Array.isArray(data) && window.POSOfflineSnapshots) {
                                    const prev = window.POSOfflineSnapshots.loadSync('customers_cache') || [];
                                    const byKey = new Map();
                                    prev.forEach(c => byKey.set(String(c.id || c.nama || ''), c));
                                    data.forEach(c => byKey.set(String(c.id || c.nama || ''), c));
                                    window.POSOfflineSnapshots.save('customers_cache', Array.from(byKey.values()).slice(0, 300));
                                }
                                renderCustomerList(data);
                            })
                            .catch(async function(err) {
                                console.warn('Customer search fallback offline:', err);
                                if (window.POSOfflineSnapshots) {
                                    const cached = (await window.POSOfflineSnapshots.load('customers_cache')) || [];
                                    const qLower = term.toLowerCase();
                                    const filtered = cached.filter(c =>
                                        String(c.nama || '').toLowerCase().includes(qLower) ||
                                        String(c.telepon || '').toLowerCase().includes(qLower)
                                    ).slice(0, 25);
                                    renderCustomerList(filtered);
                                }
                            });
                    }, 200);
                });
            }
        });

        async function handleCustomerSearchResultClick(id, nama, telepon, levelId, levelNama, levelKode) {
            const ok = await setActiveCustomer({
                id: id,
                nama: nama,
                telepon: telepon,
                level_id: parseInt(levelId),
                level_nama: levelNama,
                level_kode: levelKode
            });

            if (ok) {
                const modalEl = document.getElementById('customerSelectModal');
                if (modalEl) {
                    if (document.activeElement && modalEl.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
                        document.activeElement.blur();
                    }
                    const bsModal = bootstrap.Modal.getInstance(modalEl);
                    if (bsModal) bsModal.hide();
                }
            }
        }

        // LocalStorage functions
        function saveCartToStorage() {
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
                localStorage.setItem(STORAGE_KEY + '_discount', JSON.stringify(window.transactionDiscount || { type: 'rp', value: 0, amount: 0 }));
                if (window.activeCustomer) {
                    localStorage.setItem(STORAGE_KEY + '_customer', JSON.stringify(window.activeCustomer));
                }
            } catch (e) {
                console.warn('Failed to save cart to localStorage:', e);
            }
        }

        function loadCartFromStorage() {
            try {
                // Restore active customer from storage first
                const savedCust = localStorage.getItem(STORAGE_KEY + '_customer');
                if (savedCust) {
                    try {
                        const parsedCust = JSON.parse(savedCust);
                        if (parsedCust && parsedCust.nama) {
                            applyCustomerState(parsedCust);
                        }
                    } catch (errCust) {
                        console.warn('Failed to restore customer from localStorage:', errCust);
                    }
                }

                const savedDisc = localStorage.getItem(STORAGE_KEY + '_discount');
                if (savedDisc) {
                    try {
                        window.transactionDiscount = JSON.parse(savedDisc);
                    } catch (err) {
                        window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
                    }
                } else {
                    window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
                }
                const saved = localStorage.getItem(STORAGE_KEY);
                if (saved) {
                    cart = JSON.parse(saved);
                    renderCart();
                    return true;
                }
            } catch (e) {
                console.warn('Failed to load cart from localStorage:', e);
                localStorage.removeItem(STORAGE_KEY);
                localStorage.removeItem(STORAGE_KEY + '_discount');
                localStorage.removeItem(STORAGE_KEY + '_customer');
            }
            return false;
        }

        function clearCartStorage() {
            try {
                localStorage.removeItem(STORAGE_KEY);
                localStorage.removeItem(STORAGE_KEY + '_discount');
                localStorage.removeItem(STORAGE_KEY + '_customer');
                window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
            } catch (e) {
                console.warn('Failed to clear cart storage:', e);
            }
        }

        function syncCartSatuanDefaults() {
            let updated = false;

            cart.forEach(function(item) {
                const barang = dataBarang.find(function(b) { return b.kode === item.kode; });
                if (!barang) return;

                const preferredUnit = barang.default_satuan || barang.smallest_satuan || {};
                const preferredName = (preferredUnit.nama_satuan || barang.satuan_default || '').trim();
                if (!preferredName) return;

                const currentName = (item.satuan || '').trim().toLowerCase();
                const preferredLower = preferredName.toLowerCase();
                const satuanList = barang.satuan_list || [];
                const isMulti = satuanList.length > 1;
                const currentExists = satuanList.some(function(s) {
                    return (s.nama_satuan || '').toLowerCase() === currentName;
                });

                const shouldUpdate =
                    currentName === '' ||
                    (currentName === 'pcs' && preferredLower !== 'pcs') ||
                    (!isMulti && currentName !== preferredLower) ||
                    (!currentExists && currentName !== preferredLower);

                if (!shouldUpdate) return;

                let matchedUnit = null;
                if (satuanList.length > 0) {
                    matchedUnit = satuanList.find(function(s) {
                        return (s.nama_satuan || '').toLowerCase() === preferredLower;
                    });
                }

                if (matchedUnit) {
                    item.harga = parseInt(matchedUnit.satuan_harga || item.harga || 0);
                    item.konversi = parseFloat(matchedUnit.konversi || item.konversi || 1) || 1;
                    item.ps_id = matchedUnit.ps_id;
                }

                item.satuan = preferredName;
                updated = true;
            });

            if (updated) {
                renderCart();
                saveCartToStorage();
            }
        }

        function isMobileDevice() {
            return window.innerWidth <= 768 || ('ontouchstart' in window && (window.innerWidth <= 1024));
        }

        // Cache & on-demand loaders for fast POS search + full detail hydration
        window._salesDetailPromises = window._salesDetailPromises || {};
        window._salesSearchTimer = null;
        window._salesSearchController = null;

        function upsertSalesProductItem(item) {
            if (!item || !item.kode) return item;
            if (!Array.isArray(dataBarang)) dataBarang = [];
            const idx = dataBarang.findIndex(function(b) {
                return (b.id && item.id && Number(b.id) === Number(item.id)) || b.kode === item.kode;
            });
            if (idx >= 0) {
                // Never overwrite a hydrated detail object with a lightweight search stub
                if (dataBarang[idx].has_detail === true && item.has_detail !== true) {
                    return dataBarang[idx];
                }
                dataBarang[idx] = item;
            } else {
                dataBarang.push(item);
            }
            return item;
        }

        async function ensureProductDetailLoaded(criteria) {
            if (!criteria) return null;
            const lookup = typeof criteria === 'string' ? { kode: criteria } : criteria;
            const id = lookup.id ? parseInt(lookup.id, 10) : 0;
            const kode = (lookup.kode || '').trim();
            const barcode = (lookup.barcode || '').trim();

            const existing = (dataBarang || []).find(function(b) {
                if (id > 0 && Number(b.id) === id) return true;
                if (kode && (b.kode === kode || (b.kode_bar || '').toLowerCase() === kode.toLowerCase())) return true;
                if (barcode && ((b.kode_bar || '').toLowerCase() === barcode.toLowerCase() || (b.kode || '').toLowerCase() === barcode.toLowerCase())) return true;
                return false;
            });
            if (existing && (existing.has_detail === true || (Array.isArray(existing.satuan_list) && existing.satuan_list.length > 0 && existing.tier_rules !== undefined))) {
                return existing;
            }

            const cacheKey = id > 0 ? ('id:' + id) : (kode ? ('kode:' + kode) : ('bar:' + barcode));
            if (window._salesDetailPromises[cacheKey]) {
                return window._salesDetailPromises[cacheKey];
            }

            const params = new URLSearchParams();
            params.set('mode', 'detail');
            if (id > 0) params.set('id', String(id));
            else if (kode) params.set('kode', kode);
            else if (barcode) params.set('barcode', barcode);

            const p = fetch('get_products.php?' + params.toString(), { cache: 'no-store' })
                .then(function(res) { return res.json(); })
                .then(function(resp) {
                    if (resp && resp.success && resp.item) {
                        return upsertSalesProductItem(resp.item);
                    }
                    return null;
                })
                .catch(async function() {
                    const cached = window.POSOfflineSnapshots ? await window.POSOfflineSnapshots.load('catalog_products') : null;
                    if (Array.isArray(cached)) {
                        const hit = cached.find(function(b) {
                            if (id > 0 && Number(b.id) === id) return true;
                            if (kode && b.kode === kode) return true;
                            if (barcode && ((b.kode_bar || '').toLowerCase() === barcode.toLowerCase() || (b.kode || '').toLowerCase() === barcode.toLowerCase())) return true;
                            return false;
                        });
                        if (hit) return upsertSalesProductItem(hit);
                    }
                    return null;
                })
                .finally(function() {
                    delete window._salesDetailPromises[cacheKey];
                });

            window._salesDetailPromises[cacheKey] = p;
            return p;
        }

        // Unified catalog pagination state (shared by Mobile Catalog & Desktop F1 Overlay)
        window.salesCatalog = {
            items: [],
            categories: [],
            q: '',
            kategori: 'Semua',
            limit: 20,
            offset: 0,
            total: 0,
            hasMore: true,
            isLoading: false,
            seq: 0
        };

        function appendUniqueCatalogItems(targetList, newItems) {
            const seen = new Set(targetList.map(function(x) { return String(x.id || x.kode); }));
            (newItems || []).forEach(function(item) {
                upsertSalesProductItem(item);
                const key = String(item.id || item.kode);
                if (!seen.has(key)) {
                    seen.add(key);
                    targetList.push(item);
                }
            });
        }

        function rerenderCatalogViews() {
            if (typeof renderMobileCategories === 'function') renderMobileCategories();
            if (typeof renderMobileProductList === 'function') renderMobileProductList();
            if (typeof populateOverlayCategories === 'function') populateOverlayCategories();
            if (typeof renderOverlayProducts === 'function') renderOverlayProducts();
        }

        async function fetchSalesCatalogPage(opts) {
            const options = opts || {};
            const isReset = !!options.reset;
            if (options.q !== undefined) window.salesCatalog.q = String(options.q || '').trim();
            if (options.kategori !== undefined) window.salesCatalog.kategori = String(options.kategori || 'Semua').trim() || 'Semua';

            if (!isReset && (!window.salesCatalog.hasMore || window.salesCatalog.isLoading)) {
                return null;
            }

            if (isReset) {
                window.salesCatalog.offset = 0;
                window.salesCatalog.hasMore = true;
                window.salesCatalog.items = [];
                if (window._salesSearchController && typeof window._salesSearchController.abort === 'function') {
                    window._salesSearchController.abort();
                }
            }

            window.salesCatalog.isLoading = true;
            const reqSeq = ++window.salesCatalog.seq;
            rerenderCatalogViews();

            window._salesSearchController = typeof AbortController !== 'undefined' ? new AbortController() : null;
            const params = new URLSearchParams();
            params.set('mode', 'search');
            params.set('limit', String(window.salesCatalog.limit || 20));
            params.set('offset', String(window.salesCatalog.offset || 0));
            if (window.salesCatalog.q) params.set('q', window.salesCatalog.q);
            if (window.salesCatalog.kategori && window.salesCatalog.kategori !== 'Semua') {
                params.set('kategori_nama', window.salesCatalog.kategori);
            }
            if (options.includeCategories) params.set('include_categories', '1');

            const fetchOpts = { cache: 'no-store' };
            if (window._salesSearchController) fetchOpts.signal = window._salesSearchController.signal;

            try {
                const res = await fetch('get_products.php?' + params.toString(), fetchOpts);
                const resp = await res.json();
                if (reqSeq !== window.salesCatalog.seq) return null;
                if (resp && resp.success && Array.isArray(resp.items)) {
                    if (Array.isArray(resp.categories) && resp.categories.length > 0) {
                        window.salesCatalog.categories = resp.categories.map(function(c) { return c.nama; });
                    }
                    appendUniqueCatalogItems(window.salesCatalog.items, resp.items);
                    window.salesCatalog.offset = typeof resp.next_offset === 'number' ? resp.next_offset : window.salesCatalog.items.length;
                    window.salesCatalog.total = typeof resp.total === 'number' ? resp.total : window.salesCatalog.items.length;
                    window.salesCatalog.hasMore = !!resp.has_more;
                }
            } catch (err) {
                if (err && err.name === 'AbortError') return null;
                // Offline fallback from POSOfflineSnapshots
                const cached = window.POSOfflineSnapshots ? await window.POSOfflineSnapshots.load('catalog_products') : null;
                if (Array.isArray(cached) && cached.length > 0) {
                    cached.forEach(upsertSalesProductItem);
                    let localList = cached;
                    if (window.salesCatalog.kategori && window.salesCatalog.kategori !== 'Semua') {
                        const catLow = window.salesCatalog.kategori.toLowerCase();
                        localList = localList.filter(function(b) {
                            return (b.kategori_nama || 'Lainnya').trim().toLowerCase() === catLow;
                        });
                    }
                    if (window.salesCatalog.q) {
                        const qLow = window.salesCatalog.q.toLowerCase();
                        localList = localList.filter(function(b) {
                            return (b.nama || '').toLowerCase().includes(qLow)
                                || (b.kode || '').toLowerCase().includes(qLow)
                                || (b.kode_bar || '').toLowerCase().includes(qLow);
                        });
                    }
                    window.salesCatalog.items = localList;
                    window.salesCatalog.total = localList.length;
                    window.salesCatalog.hasMore = false;
                }
            } finally {
                if (reqSeq === window.salesCatalog.seq) {
                    window.salesCatalog.isLoading = false;
                    rerenderCatalogViews();
                }
            }
            return window.salesCatalog.items;
        }

        window.loadMoreSalesCatalog = function() {
            return fetchSalesCatalogPage({ reset: false });
        };

        function scheduleSalesServerSearch(term, onResults) {
            if (window._salesSearchTimer) clearTimeout(window._salesSearchTimer);
            window._salesSearchTimer = setTimeout(function() {
                fetchSalesCatalogPage({ reset: true, q: term }).then(function(items) {
                    if (typeof onResults === 'function' && items) onResults(items);
                });
            }, 300);
        }

        function buildCatalogFooterHtml(isTable) {
            const sc = window.salesCatalog;
            const loaded = sc.items.length;
            const total = sc.total || loaded;
            let content = '';
            if (sc.isLoading) {
                content = '<div class="py-2 text-center text-muted small"><i class="fas fa-spinner fa-spin me-1 text-primary"></i> Memuat produk berikutnya...</div>';
            } else if (sc.hasMore) {
                content = '<div class="py-2 text-center d-flex flex-column align-items-center gap-1">'
                    + '<div class="small text-muted">Menampilkan ' + loaded + ' dari ' + total + ' produk</div>'
                    + '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="loadMoreSalesCatalog()"><i class="fas fa-chevron-down me-1"></i> Muat 20 Produk Berikutnya</button>'
                    + '</div>';
            } else if (loaded > 0) {
                content = '<div class="py-2 text-center text-muted small"><i class="fas fa-check-circle text-success me-1"></i> Semua ' + total + ' produk telah ditampilkan</div>';
            }
            if (!content) return '';
            return isTable ? ('<tr><td colspan="8" class="bg-light border-0">' + content + '</td></tr>') : ('<div class="w-100 mt-2">' + content + '</div>');
        }

        function setupCatalogInfiniteScroll() {
            const containers = [
                document.getElementById('kpProductList'),
                document.querySelector('.pos-mobile-catalog-panel'),
                document.getElementById('overlayProductList'),
                document.getElementById('overlayProductTableWrapper')
            ];
            containers.forEach(function(el) {
                if (!el || el.dataset.infiniteBound) return;
                el.dataset.infiniteBound = '1';
                el.addEventListener('scroll', function() {
                    if (window.salesCatalog.isLoading || !window.salesCatalog.hasMore) return;
                    if (this.scrollTop + this.clientHeight >= this.scrollHeight - 160) {
                        window.loadMoreSalesCatalog();
                    }
                }, { passive: true });
            });
        }

        // Load products (lightweight initial batch) and active discounts from database
        $(document).ready(function() {
            // Load cart from localStorage first
            loadCartFromStorage();
            if (typeof renderDesktopCartItems === 'function') {
                renderDesktopCartItems();
            }

            // Muat aturan promo diskon aktif otomatis
            if (typeof fetchActiveDiscountsAuto === 'function') {
                fetchActiveDiscountsAuto();
            }

            $.ajax({
                url: 'get_products.php?mode=search&limit=20&offset=0&include_categories=1',
                method: 'GET',
                dataType: 'json',
                success: async function(resp) {
                    const initialItems = (resp && Array.isArray(resp.items)) ? resp.items : (Array.isArray(resp) ? resp : []);
                    if (resp && Array.isArray(resp.categories)) {
                        window.salesCatalog.categories = resp.categories.map(function(c) { return c.nama; });
                    }
                    window.salesCatalog.items = [];
                    appendUniqueCatalogItems(window.salesCatalog.items, initialItems);
                    window.salesCatalog.offset = typeof resp.next_offset === 'number' ? resp.next_offset : initialItems.length;
                    window.salesCatalog.total = typeof resp.total === 'number' ? resp.total : initialItems.length;
                    window.salesCatalog.hasMore = !!(resp && resp.has_more);
                    setupCatalogInfiniteScroll();
                    // Hydrate any items already in saved cart
                    if (Array.isArray(cart) && cart.length > 0) {
                        const uniqKodes = Array.from(new Set(cart.map(function(c) { return c.kode; }).filter(Boolean)));
                        await Promise.all(uniqKodes.map(function(k) { return ensureProductDetailLoaded({ kode: k }); }));
                    }
                    syncCartSatuanDefaults();
                    recalculateAllCartPrices(false);
                    if (typeof autoApplyActiveDiscountsToCart === 'function') {
                        autoApplyActiveDiscountsToCart();
                    }
                    setupAutocomplete();
                    if (typeof initMobileKasirPintar === 'function') {
                        initMobileKasirPintar();
                    }
                    if (typeof renderDesktopCartItems === 'function') {
                        renderDesktopCartItems();
                    }
                    // Refresh full offline snapshot quietly in background after idle so offline mode remains ready
                    setTimeout(function() {
                        if (navigator.onLine !== false && window.POSOfflineSnapshots) {
                            fetch('get_products.php', { cache: 'no-store' })
                                .then(function(r) { return r.ok ? r.json() : null; })
                                .then(function(fullData) {
                                    if (Array.isArray(fullData)) {
                                        window.POSOfflineSnapshots.save('catalog_products', fullData);
                                    }
                                })
                                .catch(function() {});
                        }
                    }, 3000);
                },
                error: async function(xhr, status, error) {
                    console.warn('Products load failed, checking offline snapshot:', error);
                    const cached = window.POSOfflineSnapshots ? await window.POSOfflineSnapshots.load('catalog_products') : null;
                    if (Array.isArray(cached) && cached.length > 0) {
                        dataBarang = cached;
                        syncCartSatuanDefaults();
                        recalculateAllCartPrices(false);
                        setupAutocomplete();
                        if (typeof initMobileKasirPintar === 'function') initMobileKasirPintar();
                        if (typeof renderDesktopCartItems === 'function') renderDesktopCartItems();
                        if (typeof showPosToast === 'function') {
                            showPosToast('Mode Offline: Menggunakan katalog produk tersimpan (' + cached.length + ' item).', 'warning');
                        }
                    } else {
                        alert('Gagal memuat data produk dan belum ada data offline tersimpan. Silakan hubungkan internet.');
                    }
                }
            });

            // Setup keyboard enter handler after page load
            setTimeout(function() {
                let searchInput = document.getElementById("product_search");
                if (searchInput) {
                    searchInput.addEventListener("keypress", function(event) {
                        if (event.key === "Enter") {
                            event.preventDefault();
                            if (suppressEnter) { return; }
                            tambahBarang();
                        }
                    });
                }
            }, 500);

            // Setup listener untuk detect product data updates dari halaman edit
            setupProductUpdateListener();

            // Setup event listeners for all button clicks
            // Main buttons
            const btnTambah = document.querySelector('button[onclick="tambahBarang()"]');
            if (btnTambah) {
                btnTambah.onclick = null;
                btnTambah.addEventListener('click', tambahBarang);
            }
            
            const btnClear = document.querySelector('button[onclick="clearCart()"]');
            if (btnClear) {
                btnClear.onclick = null;
                btnClear.addEventListener('click', clearCart);
            }
            
            const btnBayar = document.querySelector('button[onclick="bayar()"]');
            if (btnBayar) {
                btnBayar.onclick = null;
                btnBayar.addEventListener('click', bayar);
            }
            
            const btnSubmitPayment = document.querySelector('button[onclick="submitPayment()"]');
            if (btnSubmitPayment) {
                btnSubmitPayment.onclick = null;
                btnSubmitPayment.addEventListener('click', submitPayment);
            }
            
            const btnPreview = document.querySelector('button[onclick="previewLastTransaction()"]');
            if (btnPreview) {
                btnPreview.onclick = null;
                btnPreview.addEventListener('click', previewLastTransaction);
            }
            
            const btnContinue = document.querySelector('button[onclick="continueNewTransaction()"]');
            if (btnContinue) {
                btnContinue.onclick = null;
                btnContinue.addEventListener('click', continueNewTransaction);
            }
            
            const btnPrintModal = document.querySelector('button[onclick="printReceiptFromModal()"]');
            if (btnPrintModal) {
                btnPrintModal.onclick = null;
                btnPrintModal.addEventListener('click', printReceiptFromModal);
            }

            // Handle payment amount input change & Enter checkout
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            if (paymentAmountInput) {
                paymentAmountInput.addEventListener('input', function() {
                    const changeEl = document.getElementById('modalChange');
                    if (!changeEl) return;

                    const rawVal = (this.value || '').trim();
                    if (!rawVal) {
                        changeEl.innerText = 'Rp 0';
                        changeEl.style.color = '#10b981';
                        return;
                    }

                    let totals = calculateTotals(calculateTotal());
                    let total = totals.total_final + getBiayaOngkir();
                    let paymentAmount = window.POSRupiah ? window.POSRupiah.parse(rawVal) : (parseInt(rawVal, 10) || 0);
                    let change = paymentAmount - total;
                    if (change < 0) {
                        changeEl.innerText = 'Kurang Rp ' + formatRupiah(Math.abs(change));
                        changeEl.style.color = '#dc3545';
                    } else {
                        changeEl.innerText = 'Rp ' + formatRupiah(change);
                        changeEl.style.color = '#10b981';
                    }
                });

                paymentAmountInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        if (typeof submitPaymentDirect === 'function') {
                            submitPaymentDirect();
                        } else {
                            submitPayment();
                        }
                    }
                });
            }

            // Prevent accessibility warning & ensure clean modal backdrop removal
            const allModalIds = [
                'paymentModal', 'successTransactionModal', 'previewReceiptModal',
                'pilihJenisStrukModal', 'waReceiptModal', 'customerSelectModal',
                'satuanSelectionModal', 'globalDiscountModal', 'splitPaymentModal',
                'promoRuleModal'
            ];
            allModalIds.forEach(function(modalId) {
                const modalEl = document.getElementById(modalId);
                if (!modalEl) return;

                modalEl.addEventListener('hide.bs.modal', function() {
                    const activeEl = document.activeElement;
                    if (activeEl && modalEl.contains(activeEl) && typeof activeEl.blur === 'function') {
                        activeEl.blur();
                    }

                    if (!isMobileDevice()) {
                        const searchInput = document.getElementById('product_search');
                        if (searchInput && typeof searchInput.focus === 'function') {
                            setTimeout(function() {
                                searchInput.focus({ preventScroll: true });
                            }, 0);
                        }
                    }
                });

                modalEl.addEventListener('hidden.bs.modal', function() {
                    forceCleanModalBackdrops();
                });
            });

            // Global delegation for any modal to avoid "Blocked aria-hidden" when closing
            document.addEventListener('hide.bs.modal', function(e) {
                const modalEl = e.target;
                if (document.activeElement && modalEl && modalEl.contains && modalEl.contains(document.activeElement)) {
                    if (typeof document.activeElement.blur === 'function') {
                        document.activeElement.blur();
                    }
                }
            });

            window.addEventListener('afterprint', function() {
                setTimeout(forceCleanModalBackdrops, 150);
            });

            // Inisialisasi awal customer autocomplete & listener modal pembayaran
            setupCustomerAutocomplete();
            const pModal = document.getElementById('paymentModal');
            if (pModal) {
                pModal.addEventListener('shown.bs.modal', function() {
                    setupCustomerAutocomplete();
                });
                pModal.addEventListener('scroll', function() {
                    if ($("#modalCustomerName").data("ui-autocomplete")) {
                        $("#modalCustomerName").autocomplete("close");
                    }
                });
            }
        });

        function forceCleanModalBackdrops() {
            const openModals = document.querySelectorAll('.modal.show');
            if (openModals.length === 0) {
                document.querySelectorAll('.modal-backdrop').forEach(function(backdrop) {
                    backdrop.remove();
                });
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            } else {
                const backdrops = document.querySelectorAll('.modal-backdrop');
                if (backdrops.length > openModals.length) {
                    for (let i = openModals.length; i < backdrops.length; i++) {
                        backdrops[i].remove();
                    }
                }
            }
        }

        function hideModalSafely(modalId) {
            const modalEl = document.getElementById(modalId);
            if (!modalEl) return;

            const activeEl = document.activeElement;
            if (activeEl && modalEl.contains(activeEl) && typeof activeEl.blur === 'function') {
                activeEl.blur();
            }

            const modalInstance = bootstrap.Modal.getInstance(modalEl) || bootstrap.Modal.getOrCreateInstance(modalEl);
            if (modalInstance) {
                modalInstance.hide();
            }

            setTimeout(forceCleanModalBackdrops, 200);
            setTimeout(forceCleanModalBackdrops, 400);
        }

        function setupAutocomplete() {
            // Kolom pencarian produk tidak lagi menggunakan dropdown autocomplete popup
            // karena katalog produk sudah otomatis terfilter secara langsung di layar (list & grid).
            if ($("#product_search").hasClass("ui-autocomplete-input")) {
                try {
                    $("#product_search").autocomplete("destroy");
                } catch(e) {}
            }
        }

        function setupCustomerAutocomplete() {
            var $input = $("#modalCustomerName");
            if ($input.length === 0) return;

            if ($input.data("ui-autocomplete")) {
                try {
                    $input.autocomplete("destroy");
                } catch(e) {}
            }

            var ac = $input.autocomplete({
                source: function(request, response) {
                    $.ajax({
                        url: "get_customers.php",
                        dataType: "json",
                        data: { term: request.term },
                        success: function(data) {
                            response(data);
                        },
                        error: function(xhr, status, err) {
                            console.warn("Autocomplete customer error:", err);
                            response([]);
                        }
                    });
                },
                minLength: 1,
                delay: 150,
                appendTo: "body",
                focus: function(event, ui) {
                    return false;
                },
                select: function(event, ui) {
                    var chosenName = ui.item.nama || ui.item.value || '';
                    $(this).val(chosenName);
                    
                    if (ui.item.telepon) {
                        const phoneInput = document.getElementById('modalCustomerPhone');
                        if (phoneInput) {
                            phoneInput.value = ui.item.telepon;
                            phoneInput.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                    }

                    // Sinkronkan active customer dan hitung ulang harga jika level pelanggan berbeda
                    setActiveCustomer({
                        id: ui.item.id || null,
                        nama: chosenName,
                        telepon: ui.item.telepon || '',
                        level_id: ui.item.level_id || (window.DEFAULT_CUSTOMER_LEVEL ? window.DEFAULT_CUSTOMER_LEVEL.id : 1),
                        level_nama: ui.item.nama_level || 'Eceran',
                        level_kode: ui.item.kode_level || 'ECERAN'
                    }, false);

                    // Segera tutup dropdown list agar tidak muncul terus
                    const $self = $(this);
                    $self.autocomplete("close");
                    
                    // Alihkan fokus ke kolom jumlah bayar agar user bisa langsung transaksi
                    setTimeout(function() {
                        $self.autocomplete("close");
                        const bayarInput = document.getElementById('modalPaymentAmount');
                        if (bayarInput) {
                            bayarInput.focus();
                        }
                    }, 50);

                    return false;
                },
                close: function(event, ui) {
                    if (ac.data("ui-autocomplete") && ac.data("ui-autocomplete").menu) {
                        ac.data("ui-autocomplete").menu.element.hide();
                    }
                }
            });

            if (ac.data("ui-autocomplete")) {
                ac.data("ui-autocomplete")._renderItem = function(ul, item) {
                    var nameText = item.nama || item.value || '';
                    var phoneText = item.telepon || '';
                    var locationText = item.kota || '';
                    var levelText = item.nama_level || '';

                    var safeName = $('<div>').text(nameText).html();
                    var safePhone = $('<div>').text(phoneText).html();
                    var safeLocation = $('<div>').text(locationText).html();
                    var safeLevel = $('<div>').text(levelText).html();

                    var html = '<div class="d-flex align-items-center justify-content-between py-2 px-3 w-100" style="min-width: 260px;">' +
                        '<div>' +
                            '<strong class="text-dark"><i class="fas fa-user text-primary me-2"></i>' + safeName + '</strong>';
                    
                    if (safeLevel) {
                        html += '<span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2" style="font-size:10px;">' + safeLevel + '</span>';
                    }

                    if (locationText) {
                        html += '<span class="text-muted ms-2 small" style="font-size: 11.5px;"><i class="fas fa-map-marker-alt me-1 text-secondary"></i>' + safeLocation + '</span>';
                    }
                    
                    html += '</div>';

                    if (phoneText) {
                        html += '<div class="text-end">' +
                            '<span class="badge font-monospace" style="background-color: #e8f5e9; color: #2e7d32; font-size: 12px; font-weight: normal; border: 1px solid #c8e6c9;">' +
                                '<i class="fab fa-whatsapp me-1"></i>' + safePhone +
                            '</span>' +
                        '</div>';
                    } else {
                        html += '<div class="text-end">' +
                            '<span class="text-muted small fst-italic" style="font-size: 11px;">Tanpa No. HP</span>' +
                        '</div>';
                    }

                    html += '</div>';

                    return $("<li>")
                        .append(html)
                        .appendTo(ul);
                };
            }
            
            // Tambahkan event untuk insert customer baru jika tidak ditemukan
            $input.off('blur.checkCustomer').on('blur.checkCustomer', function() {
                const customerName = $(this).val().trim();
                // Pastikan list autocomplete tertutup saat blur/keluar dari kolom
                if ($(this).data("ui-autocomplete")) {
                    $(this).autocomplete("close");
                }
                if (customerName && customerName.length >= 3) {
                    $.ajax({
                        url: "get_customers.php",
                        dataType: "json",
                        data: { term: customerName, check_exact: 1 },
                        success: function(data) {
                            if (data.length === 0) {
                                console.log('Customer baru akan dibuat: ' + customerName);
                            }
                        }
                    });
                }
            });

            // Tutup dropdown jika user tekan Enter atau Escape
            $input.off('keydown.custClose').on('keydown.custClose', function(e) {
                if (e.key === 'Enter' || e.key === 'Escape') {
                    if ($(this).data("ui-autocomplete")) {
                        $(this).autocomplete("close");
                    }
                }
            });
        }

        // Ambil data customer langsung dari kontak HP di modal pembayaran
        function pickContactForSalesPayment() {
            if ('contacts' in navigator && !!navigator.contacts && typeof navigator.contacts.select === 'function') {
                navigator.contacts.select(['name', 'tel'], { multiple: false })
                    .then(function(contacts) {
                        if (contacts && contacts.length > 0) {
                            const c = contacts[0];
                            const name = (c.name && c.name[0]) ? c.name[0].trim() : '';
                            let tel = (c.tel && c.tel[0]) ? c.tel[0].trim() : '';
                            
                            if (tel) {
                                let cleaned = tel.replace(/[\s\-\(\)\.]/g, '').trim();
                                if (cleaned.startsWith('+62')) cleaned = '0' + cleaned.substring(3);
                                else if (cleaned.startsWith('62')) cleaned = '0' + cleaned.substring(2);
                                tel = cleaned.replace(/[^0-9]/g, '');
                            }

                            if (name) {
                                const nameInput = document.getElementById('modalCustomerName');
                                if (nameInput) {
                                    nameInput.value = name;
                                    nameInput.dispatchEvent(new Event('input', { bubbles: true }));
                                    if ($("#modalCustomerName").data("ui-autocomplete")) {
                                        $("#modalCustomerName").autocomplete("close");
                                    }
                                }
                            }

                            if (tel) {
                                const phoneInput = document.getElementById('modalCustomerPhone');
                                if (phoneInput) {
                                    phoneInput.value = tel;
                                    phoneInput.dispatchEvent(new Event('input', { bubbles: true }));
                                }
                            }
                        }
                    })
                    .catch(function(err) {
                        if (err.name === 'AbortError') return;
                        console.error('Contact picker error in sales:', err);
                    });
            } else {
                const pasted = prompt('Akses kontak otomatis memerlukan browser Android Chrome dengan HTTPS/Localhost.\n\nAnda dapat menempelkan kontak dari WhatsApp di sini (contoh: "Budi Santoso 08123456789"):');
                if (pasted && pasted.trim()) {
                    const phoneMatch = pasted.match(/(?:\+62|62|0)8[0-9\-\s]{7,15}/);
                    let phone = '';
                    let name = pasted.trim();

                    if (phoneMatch) {
                        let cleaned = phoneMatch[0].replace(/[\s\-\(\)\.]/g, '').trim();
                        if (cleaned.startsWith('+62')) cleaned = '0' + cleaned.substring(3);
                        else if (cleaned.startsWith('62')) cleaned = '0' + cleaned.substring(2);
                        phone = cleaned.replace(/[^0-9]/g, '');

                        name = name.replace(phoneMatch[0], '').replace(/[\:\-\–\|\,\;]/g, ' ').replace(/\s+/g, ' ').trim();
                    }

                    if (name) {
                        const nameInput = document.getElementById('modalCustomerName');
                        if (nameInput) nameInput.value = name;
                    }
                    if (phone) {
                        const phoneInput = document.getElementById('modalCustomerPhone');
                        if (phoneInput) phoneInput.value = phone;
                    }
                }
            }
        }

        function checkProposedPhysicalStock(candidateCart) {
            const list = candidateCart || cart || [];
            const usage = {};
            const meta = {};

            for (const cItem of list) {
                const prod = (dataBarang || []).find(function(b) { return b.kode === cItem.kode; });
                if (!prod) continue;
                const qty = parseInt(cItem.qty ?? cItem.quantity ?? 0, 10) || 0;
                if (qty <= 0) continue;

                const isBundle = parseInt(prod.is_bundle || cItem.is_bundle || 0, 10) === 1;
                if (isBundle && Array.isArray(prod.bundle_components) && prod.bundle_components.length > 0) {
                    for (const comp of prod.bundle_components) {
                        if (parseInt(comp.component_is_active ?? 1, 10) !== 1) {
                            return {
                                ok: false,
                                message: 'Paket "' + prod.nama + '" tidak dapat dijual karena komponen "' + (comp.component_nama || comp.nama || '') + '" sedang nonaktif.'
                            };
                        }
                        const cId = String(comp.component_product_id);
                        const compQty = parseFloat(comp.quantity ?? comp.qty ?? 1) || 1;
                        const compKonv = parseFloat(comp.konversi ?? 1) || 1;
                        const needBase = qty * compQty * compKonv;
                        usage[cId] = (usage[cId] || 0) + needBase;
                        if (!meta[cId]) {
                            meta[cId] = {
                                nama: comp.component_nama || comp.nama || 'Komponen',
                                stok: parseFloat(comp.component_stok ?? comp.stok_base ?? 0),
                                satuan: comp.component_satuan_default || comp.satuan_default || 'pcs',
                                viaBundle: prod.nama
                            };
                        }
                    }
                } else {
                    const pId = String(prod.id);
                    const konv = parseFloat(cItem.konversi || 1) || 1;
                    const needBase = qty * konv;
                    usage[pId] = (usage[pId] || 0) + needBase;
                    if (!meta[pId]) {
                        meta[pId] = {
                            nama: prod.nama || cItem.nama,
                            stok: parseFloat(prod.stok ?? cItem.stok ?? 0),
                            satuan: prod.satuan_default || cItem.satuan || 'pcs',
                            viaBundle: ''
                        };
                    }
                }
            }

            if (window.POS_ALLOW_NEGATIVE_STOCK) {
                return { ok: true };
            }

            for (const pid of Object.keys(usage)) {
                const need = usage[pid];
                const info = meta[pid];
                if (need > info.stok + 0.0001) {
                    const viaTxt = info.viaBundle ? ('\n(Dibutuhkan untuk ' + info.viaBundle + ')') : '';
                    return {
                        ok: false,
                        message: 'Stok komponen/produk "' + info.nama + '" tidak mencukupi!' + viaTxt + '\nStok tersedia: ' + info.stok + ' ' + info.satuan + '\nTotal dibutuhkan di keranjang: ' + need + ' ' + info.satuan
                    };
                }
            }
            return { ok: true };
        }

        function buildCartCandidateWithAdd(barang, addQty, satuanName, satuanId, psId, konversi, hargaSatuan, hargaBeli) {
            const clone = (cart || []).map(function(it) { return Object.assign({}, it); });
            const idx = clone.findIndex(function(c) { return c.kode === barang.kode && (c.satuan || '') === (satuanName || ''); });
            if (idx !== -1) {
                clone[idx].qty = (parseInt(clone[idx].qty, 10) || 0) + addQty;
            } else {
                clone.push({
                    kode: barang.kode,
                    nama: barang.nama,
                    is_bundle: parseInt(barang.is_bundle || 0, 10),
                    harga: hargaSatuan,
                    qty: addQty,
                    satuan: satuanName || '',
                    satuan_id: satuanId || null,
                    ps_id: psId || null,
                    konversi: konversi || 1,
                    harga_beli: hargaBeli || 0
                });
            }
            return clone;
        }

        let __cameraScanQueue = Promise.resolve();

        function enqueueCameraScanTask(barcode, meta) {
            __cameraScanQueue = __cameraScanQueue
                .then(function() {
                    return processBarcodeDirect(barcode, meta);
                })
                .catch(function(err) {
                    console.warn('Camera scan queue error:', err);
                });
            return __cameraScanQueue;
        }

        function waitForSatuanModalClose() {
            return new Promise(function(resolve) {
                const modalEl = document.getElementById('satuanSelectionModal');
                if (!modalEl) {
                    resolve();
                    return;
                }
                modalEl.addEventListener('hidden.bs.modal', function onHidden() {
                    resolve();
                }, { once: true });
            });
        }

        async function processBarcodeDirect(rawBarcode, meta) {
            const cleanCode = String(rawBarcode || '').trim();
            if (!cleanCode) return;

            const isContinuous = !!(meta && meta.mode === 'continuous');
            const setScannerFb = function(type, msg, showRepeat) {
                if (window.BarcodeScannerModule && typeof window.BarcodeScannerModule.setFeedback === 'function') {
                    window.BarcodeScannerModule.setFeedback(type, msg, !!showRepeat);
                }
            };

            let barang = null;
            let matchedSatuanFromScan = null;
            const localMatch = findLocalProductByBarcodeOrCode(cleanCode);
            if (localMatch) {
                barang = localMatch.barang;
                matchedSatuanFromScan = localMatch.matchedSatuan;
            }
            if (!barang) {
                barang = await ensureProductDetailLoaded({ barcode: cleanCode });
                if (barang) {
                    matchedSatuanFromScan = findMatchedSatuanByBarcode(barang, cleanCode);
                }
            }
            if (!barang) {
                try {
                    const sRes = await fetch('get_products.php?mode=search&limit=1&q=' + encodeURIComponent(cleanCode), { cache: 'no-store' });
                    const sData = await sRes.json();
                    if (sData && sData.success && Array.isArray(sData.items) && sData.items.length > 0) {
                        barang = upsertSalesProductItem(sData.items[0]);
                    }
                } catch (e) {}
            }
            if (barang && barang.kode) {
                barang = await ensureProductDetailLoaded({ id: barang.id, kode: barang.kode });
                if (!matchedSatuanFromScan) {
                    matchedSatuanFromScan = findMatchedSatuanByBarcode(barang, cleanCode);
                }
            }

            if (!barang) {
                if (isContinuous) {
                    setScannerFb('error', '<i class="fas fa-times-circle me-1"></i> Barcode tidak terdaftar: <strong>' + escapeHtml(cleanCode) + '</strong>', false);
                } else {
                    alert('Produk dengan barcode "' + cleanCode + '" tidak ditemukan.');
                }
                return;
            }

            const isBundle = parseInt(barang.is_bundle || 0, 10) === 1;
            const stokTersedia = parseInt(barang.stok ?? 0);
            const proposedQty = 1;
            const scanModeSetting = (window.POS_SALES_SCAN_MODE === 'auto_add') ? 'auto_add' : 'select_unit';
            const satuanList = (!isBundle && Array.isArray(barang.satuan_list)) ? barang.satuan_list : [];

            if (scanModeSetting !== 'auto_add' && satuanList.length > 1) {
                if (isContinuous && window.BarcodeScannerModule && typeof window.BarcodeScannerModule.pause === 'function') {
                    window.BarcodeScannerModule.pause();
                    setScannerFb('info', '<i class="fas fa-hand-pointer me-1"></i> Pilih satuan untuk <strong>' + escapeHtml(barang.nama) + '</strong>...', false);
                }
                pendingCartItem = {
                    kode: barang.kode,
                    nama: barang.nama,
                    qty: proposedQty,
                    stok: stokTersedia,
                    isUpdate: false,
                    satuanList: satuanList,
                    diskon: 0,
                    harga_beli: parseInt(barang.harga_beli ?? 0)
                };
                const waitPromise = waitForSatuanModalClose();
                showSatuanSelectionModal(satuanList);
                await waitPromise;
                if (isContinuous && window.BarcodeScannerModule && typeof window.BarcodeScannerModule.resume === 'function') {
                    window.BarcodeScannerModule.resume();
                }
                return;
            }

            const defaultSatuan = matchedSatuanFromScan || barang.default_satuan || barang.smallest_satuan || (satuanList[0] || {});
            const konversi = isBundle ? 1 : (parseFloat(defaultSatuan.konversi || 1) || 1);
            const satuanName = isBundle ? (barang.satuan_default || 'paket') : (defaultSatuan.nama_satuan || '');
            const harga_satuan = isBundle ? parseInt(barang.harga_jual || 0) : parseInt(defaultSatuan.satuan_harga || barang.harga_jual);
            const harga_beli = parseInt(barang.harga_beli || 0);

            if (typeof navigator !== 'undefined' && !navigator.onLine && window.POSOfflineQueue && barang.id) {
                const existingSame = cart.find(function(c) { return c.kode === barang.kode && c.satuan === satuanName; });
                const nextQty = (existingSame ? parseFloat(existingSame.qty || 0) : 0) + proposedQty;
                const offlineChk = window.POSOfflineQueue.validateItemStock(barang.id, nextQty * konversi, satuanName || 'satuan');
                if (!offlineChk.ok) {
                    if (isContinuous) {
                        setScannerFb('error', '<i class="fas fa-exclamation-triangle me-1"></i> ' + escapeHtml(offlineChk.message), false);
                    } else {
                        alert(offlineChk.message);
                    }
                    return;
                }
            }

            const stockCheck = checkProposedPhysicalStock(
                buildCartCandidateWithAdd(barang, proposedQty, satuanName, defaultSatuan.satuan_id || null, defaultSatuan.ps_id || null, konversi, harga_satuan, harga_beli)
            );
            if (!stockCheck.ok) {
                if (isContinuous) {
                    setScannerFb('error', '<i class="fas fa-exclamation-triangle me-1"></i> ' + escapeHtml(stockCheck.message), false);
                } else {
                    alert(stockCheck.message);
                }
                return;
            }

            if (!isBundle) {
                const min_harga_satuan = harga_beli * konversi;
                if (harga_satuan < min_harga_satuan) {
                    const priceMsg = 'Harga jual (' + barang.nama + ') lebih kecil dari harga modal!';
                    if (isContinuous) {
                        setScannerFb('error', '<i class="fas fa-exclamation-triangle me-1"></i> ' + escapeHtml(priceMsg), false);
                    } else {
                        alert('⚠️ ' + priceMsg);
                    }
                    return;
                }
            }

            let existingIdx = -1;
            for (let i = 0; i < cart.length; i++) {
                if (cart[i].kode === barang.kode && cart[i].satuan === satuanName) {
                    existingIdx = i;
                    break;
                }
            }

            let finalCartQty = proposedQty;
            if (existingIdx !== -1) {
                cart[existingIdx].qty = cart[existingIdx].qty + proposedQty;
                finalCartQty = cart[existingIdx].qty;
            } else {
                const autoDiscount = isBundle ? null : getAutoDiscountForProduct(barang.kode, barang.kategori_id, barang.id, satuanName, defaultSatuan.ps_id);
                cart.push({
                    kode: barang.kode,
                    nama: barang.nama,
                    is_bundle: isBundle ? 1 : 0,
                    bundle_components: isBundle ? (barang.bundle_components || []) : [],
                    bundle_normal_price: isBundle ? parseFloat(barang.bundle_normal_price || 0) : 0,
                    harga: harga_satuan,
                    qty: proposedQty,
                    diskon: 0,
                    diskon_type: autoDiscount ? autoDiscount.jenis_metode : 'rp',
                    diskon_value: autoDiscount ? autoDiscount.nilai_diskon : 0,
                    nama_promo: autoDiscount ? autoDiscount.nama_promo : '',
                    is_auto_promo: !!autoDiscount,
                    satuan: satuanName,
                    satuan_id: defaultSatuan.satuan_id || null,
                    ps_id: defaultSatuan.ps_id || null,
                    stok: stokTersedia,
                    konversi: konversi,
                    harga_beli: harga_beli,
                    tax_policy: barang.tax_policy || null
                });
            }

            recalculateAllCartPrices(false);
            if (typeof renderMobileProductList === 'function') renderMobileProductList();
            if (isContinuous) {
                setScannerFb(
                    'success',
                    '<i class="fas fa-check-circle me-1"></i> Masuk: <strong>' + escapeHtml(barang.nama) + '</strong> (' + escapeHtml(satuanName || 'pcs') + ') &bull; Qty: <strong>' + finalCartQty + '</strong>',
                    true
                );
            }
        }

        function findMatchedSatuanByBarcode(barang, rawTerm) {
            if (!barang || !rawTerm) return null;
            const term = String(rawTerm).trim().toLowerCase();
            if (!term) return null;
            const list = Array.isArray(barang.satuan_list) ? barang.satuan_list : [];
            for (let i = 0; i < list.length; i++) {
                const sBar = String(list[i].barcode || '').trim().toLowerCase();
                if (sBar && sBar === term) {
                    return list[i];
                }
            }
            if (barang.matched_ps_id) {
                const byPs = list.find(function(s) { return Number(s.ps_id) === Number(barang.matched_ps_id); });
                if (byPs) return byPs;
            }
            return null;
        }

        function findLocalProductByBarcodeOrCode(rawTerm) {
            const term = String(rawTerm || '').trim().toLowerCase();
            if (!term || !Array.isArray(dataBarang)) return null;
            for (let i = 0; i < dataBarang.length; i++) {
                const b = dataBarang[i];
                const list = Array.isArray(b.satuan_list) ? b.satuan_list : [];
                for (let j = 0; j < list.length; j++) {
                    const sBar = String(list[j].barcode || '').trim().toLowerCase();
                    if (sBar && sBar === term) {
                        return { barang: b, matchedSatuan: list[j] };
                    }
                }
            }
            const direct = dataBarang.find(function(b) {
                const bKode = String(b.kode || '').trim().toLowerCase();
                const bBarcode = String(b.kode_bar || '').trim().toLowerCase();
                return bKode === term || bBarcode === term;
            });
            return direct ? { barang: direct, matchedSatuan: null } : null;
        }

        async function tambahBarang() {
            const inputEl = document.getElementById("product_search");
            let inputVal = (inputEl.value || '').trim();
            let barang = null;
            let matchedSatuanFromScan = null;
            let isBarcodeScanInput = false;

            // Jika kasir mengetik manual dan berbeda dari lastSelectedItem, reset lastSelectedItem
            if (inputVal && lastSelectedItem && lastSelectedItem.name !== inputVal && lastSelectedItem.code !== inputVal) {
                lastSelectedItem = null;
            }

            if (lastSelectedItem && lastSelectedItem.code) {
                barang = await ensureProductDetailLoaded({ kode: lastSelectedItem.code });
                if (lastSelectedItem.matchedSatuan) {
                    matchedSatuanFromScan = lastSelectedItem.matchedSatuan;
                    isBarcodeScanInput = true;
                }
            } else if (inputVal) {
                var term = inputVal.toLowerCase();
                const localMatch = findLocalProductByBarcodeOrCode(inputVal);
                if (localMatch) {
                    barang = localMatch.barang;
                    matchedSatuanFromScan = localMatch.matchedSatuan;
                    isBarcodeScanInput = true;
                }
                if (!barang) {
                    barang = await ensureProductDetailLoaded({ barcode: inputVal });
                    if (barang) {
                        isBarcodeScanInput = true;
                        matchedSatuanFromScan = findMatchedSatuanByBarcode(barang, inputVal);
                    }
                }
                if (!barang) {
                    barang = dataBarang.find(function(b) {
                        return (b.nama || '').toLowerCase() === term;
                    }) || dataBarang.find(function(b) {
                        return (b.nama || '').toLowerCase().includes(term);
                    });
                }
                if (!barang) {
                    try {
                        const sRes = await fetch('get_products.php?mode=search&limit=1&q=' + encodeURIComponent(inputVal), { cache: 'no-store' });
                        const sData = await sRes.json();
                        if (sData && sData.success && Array.isArray(sData.items) && sData.items.length > 0) {
                            barang = upsertSalesProductItem(sData.items[0]);
                        }
                    } catch (e) {}
                }
                if (barang && barang.kode) {
                    barang = await ensureProductDetailLoaded({ id: barang.id, kode: barang.kode });
                    if (!matchedSatuanFromScan && isBarcodeScanInput) {
                        matchedSatuanFromScan = findMatchedSatuanByBarcode(barang, inputVal);
                    }
                }
            }

            if (!barang) {
                alert("Produk tidak ditemukan. Silakan pilih dari daftar atau masukkan kode yang valid!");
                lastSelectedItem = null;
                return;
            }

            const isBundle = parseInt(barang.is_bundle || 0, 10) === 1;
            const stokTersedia = parseInt(barang.stok ?? 0);
            const proposedQty = 1;
            const scanMode = (window.POS_SALES_SCAN_MODE === 'auto_add') ? 'auto_add' : 'select_unit';

            // Check if product has multiple satuan/price options (non-bundle only)
            const satuanList = (!isBundle && Array.isArray(barang.satuan_list)) ? barang.satuan_list : [];
            const shouldAutoAdd = (scanMode === 'auto_add' && isBarcodeScanInput && satuanList.length > 0);
            if (!shouldAutoAdd && satuanList.length > 1) {
                pendingCartItem = {
                    kode: barang.kode,
                    nama: barang.nama,
                    qty: proposedQty,
                    stok: stokTersedia,
                    isUpdate: false,
                    satuanList: satuanList,
                    diskon: 0,
                    harga_beli: parseInt(barang.harga_beli ?? 0)
                };
                showSatuanSelectionModal(satuanList);
                lastSelectedItem = null;
                inputEl.value = "";
                return;
            }

            // Single satuan, Bundle package, OR Auto-Add Barcode Scan (Method 1)
            const defaultSatuan = matchedSatuanFromScan || barang.default_satuan || barang.smallest_satuan || (satuanList[0] || {});
            const konversi = isBundle ? 1 : (parseFloat(defaultSatuan.konversi || 1) || 1);
            const satuanName = isBundle ? (barang.satuan_default || 'paket') : (defaultSatuan.nama_satuan || '');
            const harga_satuan = isBundle ? parseInt(barang.harga_jual || 0) : parseInt(defaultSatuan.satuan_harga || barang.harga_jual);
            const harga_beli = parseInt(barang.harga_beli || 0);

            const stockCheck = checkProposedPhysicalStock(
                buildCartCandidateWithAdd(barang, proposedQty, satuanName, defaultSatuan.satuan_id || null, defaultSatuan.ps_id || null, konversi, harga_satuan, harga_beli)
            );
            if (!stockCheck.ok) {
                alert(stockCheck.message);
                lastSelectedItem = null;
                return;
            }

            if (!isBundle) {
                const min_harga_satuan = harga_beli * konversi;
                if (harga_satuan < min_harga_satuan) {
                    alert("⚠️ Harga jual tidak boleh lebih kecil dari harga modal!\n\nProduk: " + barang.nama + "\nSatuan: " + (satuanName || 'pcs') + "\nHarga Modal: Rp " + min_harga_satuan.toLocaleString('id-ID') + "\nHarga Jual: Rp " + harga_satuan.toLocaleString('id-ID'));
                    lastSelectedItem = null;
                    return;
                }
            }

            let existingItem = null;
            for (let i = 0; i < cart.length; i++) {
                if (cart[i].kode === barang.kode && cart[i].satuan === satuanName) {
                    existingItem = i;
                    break;
                }
            }

            if (existingItem !== null) {
                cart[existingItem].qty = cart[existingItem].qty + proposedQty;
            } else {
                const autoDiscount = isBundle ? null : getAutoDiscountForProduct(barang.kode, barang.kategori_id, barang.id, satuanName, defaultSatuan.ps_id);

                cart.push({
                    kode: barang.kode,
                    nama: barang.nama,
                    is_bundle: isBundle ? 1 : 0,
                    bundle_components: isBundle ? (barang.bundle_components || []) : [],
                    bundle_normal_price: isBundle ? parseFloat(barang.bundle_normal_price || 0) : 0,
                    harga: harga_satuan,
                    qty: 1,
                    diskon: 0,
                    diskon_type: autoDiscount ? autoDiscount.jenis_metode : 'rp',
                    diskon_value: autoDiscount ? autoDiscount.nilai_diskon : 0,
                    nama_promo: autoDiscount ? autoDiscount.nama_promo : '',
                    is_auto_promo: !!autoDiscount,
                    satuan: satuanName,
                    satuan_id: defaultSatuan.satuan_id || null,
                    ps_id: defaultSatuan.ps_id || null,
                    stok: stokTersedia,
                    konversi: konversi,
                    harga_beli: harga_beli,
                    tax_policy: barang.tax_policy || null
                });
            }

            recalculateAllCartPrices(false);
            if (typeof playPosBeepSound === 'function') {
                playPosBeepSound();
            }
            lastSelectedItem = null;
            inputEl.value = "";
            mobileSearchTerm = '';
            const mCatSearch = document.getElementById('kpMobileCatalogSearch');
            if (mCatSearch) mCatSearch.value = '';
            const cBtn = document.getElementById('btnKpClearSearch');
            if (cBtn) cBtn.style.display = 'none';
            const mcBtn = document.getElementById('btnKpMobileClearSearch');
            if (mcBtn) mcBtn.style.display = 'none';
            if (typeof $ !== 'undefined' && $('#product_search').data('ui-autocomplete')) {
                try { $('#product_search').autocomplete('close'); } catch (e) {}
            }
            if (typeof renderMobileProductList === 'function') renderMobileProductList();
            if (!isMobileDevice()) {
                inputEl.focus();
            } else {
                inputEl.blur();
            }
        }

        function showSatuanSelectionModal(satuanList) {
            const optionsDiv = document.getElementById('satuanOptions');
            if (!optionsDiv) return;
            optionsDiv.innerHTML = '';
            
            satuanList.forEach(function(satuan, index) {
                const satuanName = satuan.nama_satuan || 'Satuan';
                const harga = parseInt(satuan.satuan_harga || 0);
                const konversi = (parseFloat(satuan.konversi || 1) || 1);
                const formattedHarga = harga.toLocaleString('id-ID');
                const totalStok = pendingCartItem ? parseInt(pendingCartItem.stok || 0) : 0;
                const effectiveStok = Math.floor(totalStok / konversi);
                const isOutOfStock = effectiveStok <= 0;
                
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn w-100 satuan-option-btn';
                btn.style.cssText = 'background: ' + (isOutOfStock ? '#6c757d' : 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)') + '; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: all 0.3s ease; text-align: left; opacity: ' + (isOutOfStock ? '0.75' : '1') + ';';
                btn.innerHTML = '<div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">' +
                    '<div>' +
                        '<div>' +
                            '<span>' + satuanName + '</span>' +
                            '<span style="font-size: 12px; opacity: 0.9; margin-left: 6px;">@' + konversi + '</span>' +
                        '</div>' +
                        '<div style="font-size: 11px; opacity: 0.9; margin-top: 2px;">' +
                            (isOutOfStock ? '<span style="color: #ffcdd2;"><i class="fas fa-exclamation-circle me-1"></i>Stok tidak cukup (tersedia: 0)</span>' : '<span><i class="fas fa-boxes me-1"></i>Stok: ' + effectiveStok + ' ' + satuanName + '</span>') +
                        '</div>' +
                    '</div>' +
                    '<span style="font-size: 14px; font-weight: 700;">Rp ' + formattedHarga + '</span>' +
                '</div>';
                
                btn.onmouseover = function() {
                    this.style.transform = 'translateY(-2px)';
                    this.style.boxShadow = '0 4px 12px rgba(102, 126, 234, 0.4)';
                };
                btn.onmouseout = function() {
                    this.style.transform = 'none';
                    this.style.boxShadow = 'none';
                };

                btn.onfocus = function() {
                    this.style.outline = '3px solid #ffc107';
                    this.style.outlineOffset = '2px';
                    this.style.transform = 'translateY(-2px)';
                    this.style.boxShadow = '0 0 0 3px rgba(255, 193, 7, 0.35), 0 6px 14px rgba(102, 126, 234, 0.45)';
                };

                btn.onblur = function() {
                    this.style.outline = 'none';
                    this.style.outlineOffset = '0';
                    this.style.transform = 'none';
                    this.style.boxShadow = 'none';
                };
                
                btn.addEventListener('click', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    selectSatuan(satuan);
                });
                
                optionsDiv.appendChild(btn);
            });

            const modalEl = document.getElementById('satuanSelectionModal');
            if (typeof satuanModalKeyHandler !== 'undefined' && satuanModalKeyHandler) {
                modalEl.removeEventListener('keydown', satuanModalKeyHandler);
            }

            satuanModalKeyHandler = function(event) {
                const optionButtons = Array.from(modalEl.querySelectorAll('.satuan-option-btn'));
                if (optionButtons.length === 0) return;

                const activeIndex = optionButtons.indexOf(document.activeElement);

                if (event.key === 'Tab') {
                    event.preventDefault();

                    if (activeIndex === -1) {
                        optionButtons[0].focus();
                        return;
                    }

                    let nextIndex;
                    if (event.shiftKey) {
                        nextIndex = (activeIndex - 1 + optionButtons.length) % optionButtons.length;
                    } else {
                        nextIndex = (activeIndex + 1) % optionButtons.length;
                    }
                    optionButtons[nextIndex].focus();
                    return;
                }

                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();

                    if (activeIndex === -1) {
                        optionButtons[0].focus();
                        return;
                    }

                    const direction = event.key === 'ArrowDown' ? 1 : -1;
                    const nextIndex = (activeIndex + direction + optionButtons.length) % optionButtons.length;
                    optionButtons[nextIndex].focus();
                    return;
                }

                if ((event.key === 'Enter' || event.key === ' ') && document.activeElement && document.activeElement.classList.contains('satuan-option-btn')) {
                    event.preventDefault();
                    document.activeElement.click();
                }
            };

            modalEl.addEventListener('keydown', satuanModalKeyHandler);
            modalEl.addEventListener('hide.bs.modal', function blurSatuanActive() {
                if (document.activeElement && modalEl.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
                    document.activeElement.blur();
                }
            });
            modalEl.addEventListener('hidden.bs.modal', function cleanupSatuanKeyboard() {
                if (satuanModalKeyHandler) {
                    modalEl.removeEventListener('keydown', satuanModalKeyHandler);
                    satuanModalKeyHandler = null;
                }
                pendingCartItem = null;
                lastSelectedItem = null;
                const ovEl = document.getElementById('modalProductSearchOverlay');
                if (ovEl && ovEl.classList.contains('show') && typeof window.restoreOverlayKeyboardFocus === 'function') {
                    setTimeout(function() {
                        window.restoreOverlayKeyboardFocus();
                    }, 30);
                }
            }, { once: true });

            modalEl.addEventListener('shown.bs.modal', function focusFirstSatuanOption() {
                const firstBtn = modalEl.querySelector('.satuan-option-btn');
                if (firstBtn) {
                    firstBtn.focus();
                }
            }, { once: true });

            const modal = new bootstrap.Modal(modalEl);
            modal.show();
        }

        function selectSatuan(satuan) {
            if (!pendingCartItem) return;
            
            const barang = dataBarang.find(function(b) { return b.kode === pendingCartItem.kode; });
            const harga_satuan = parseInt(satuan.satuan_harga || barang.harga_jual);
            const harga_beli = parseInt(barang.harga_beli || 0);
            const konversi = (parseFloat(satuan.konversi || 1) || 1);
            
            // Validate price >= harga_beli * konversi
            const min_harga_satuan = harga_beli * konversi;
            if (harga_satuan < min_harga_satuan) {
                alert("⚠️ Harga jual tidak boleh lebih kecil dari harga modal!\n\nProduk: " + (pendingCartItem.nama || (barang ? barang.nama : '')) + "\nSatuan: " + (satuan.nama_satuan || 'pcs') + "\nHarga Modal: Rp " + min_harga_satuan.toLocaleString('id-ID') + "\nHarga Jual: Rp " + harga_satuan.toLocaleString('id-ID'));
                return;
            }
            
            // Validate stock with konversi
            if (typeof navigator !== 'undefined' && !navigator.onLine && window.POSOfflineQueue && barang && barang.id) {
                const offlineChk = window.POSOfflineQueue.validateItemStock(barang.id, (pendingCartItem.qty || 1) * konversi, satuan.nama_satuan || 'satuan');
                if (!offlineChk.ok) {
                    alert(offlineChk.message);
                    return;
                }
            }
            const effective_stok = Math.floor(pendingCartItem.stok / konversi);
            if (pendingCartItem.qty > effective_stok) {
                alert("Stok tidak mencukupi dalam satuan " + satuan.nama_satuan + "!\n\nStok tersedia: " + effective_stok + " " + satuan.nama_satuan);
                return;
            }
            
            if (pendingCartItem.cartIndex !== undefined) {
                // Update existing item by index (ketika mengedit satuan item yang sudah ada di cart)
                if (cart[pendingCartItem.cartIndex]) {
                    const editItem = cart[pendingCartItem.cartIndex];
                    const oldQty = parseFloat(editItem.qty) || 1;
                    const oldKonversi = parseFloat(editItem.konversi || 1) || 1;
                    const baseQty = oldQty * oldKonversi;
                    const newQtyRaw = baseQty / konversi;
                    const newQtyRounded = Math.round(newQtyRaw);

                    if (Math.abs(newQtyRaw - newQtyRounded) > 1e-6 || newQtyRounded < 1) {
                        alert(
                            'Tidak dapat mengubah satuan ke ' + (satuan.nama_satuan || 'satuan baru') +
                            ' (@' + konversi + ') karena hasil konversi (' + Number(newQtyRaw.toFixed(4)) +
                            ') dari ' + oldQty + ' ' + (editItem.satuan || '') +
                            ' tidak bulat. Ubah jumlah terlebih dahulu.'
                        );
                        return;
                    }

                    if (typeof navigator !== 'undefined' && !navigator.onLine && window.POSOfflineQueue && barang && barang.id) {
                        const offlineChk = window.POSOfflineQueue.validateItemStock(barang.id, newQtyRounded * konversi, satuan.nama_satuan || 'satuan');
                        if (!offlineChk.ok) {
                            alert(offlineChk.message);
                            return;
                        }
                    }

                    if (typeof checkProposedPhysicalStock === 'function' && barang) {
                        const candidateCart = cart.map(function(it, idx) {
                            if (idx !== pendingCartItem.cartIndex) return Object.assign({}, it);
                            return Object.assign({}, it, {
                                qty: newQtyRounded,
                                konversi: konversi,
                                satuan: satuan.nama_satuan || '',
                                satuan_id: satuan.satuan_id || null,
                                ps_id: satuan.ps_id,
                                harga: harga_satuan
                            });
                        });
                        const stockChk = checkProposedPhysicalStock(candidateCart);
                        if (!stockChk.ok) {
                            alert(stockChk.message);
                            return;
                        }
                    }

                    editItem.qty = newQtyRounded;
                    editItem.harga = harga_satuan;
                    editItem.satuan = satuan.nama_satuan || '';
                    editItem.satuan_id = satuan.satuan_id || null;
                    editItem.ps_id = satuan.ps_id;
                    editItem.konversi = konversi;
                    editItem.harga_beli = harga_beli;

                    // Evaluasi ulang diskon otomatis berdasarkan satuan baru jika item sebelumnya menggunakan promo otomatis
                    if (!editItem.diskon_value || editItem.nama_promo || editItem.is_auto_promo) {
                        const autoDiscount = getAutoDiscountForProduct(editItem.kode, barang ? barang.kategori_id : null, barang ? barang.id : null, editItem.satuan, editItem.ps_id);
                        if (autoDiscount) {
                            editItem.diskon_type = autoDiscount.jenis_metode;
                            editItem.diskon_value = autoDiscount.nilai_diskon;
                            editItem.nama_promo = autoDiscount.nama_promo;
                            editItem.is_auto_promo = true;
                        } else if (editItem.is_auto_promo) {
                            editItem.diskon_type = 'percent';
                            editItem.diskon_value = 0;
                            editItem.nama_promo = '';
                            editItem.is_auto_promo = false;
                        }
                    }
                }
            } else {
                // Add new item - cek apakah sudah ada dengan kode dan satuan sama
                const satuanName = satuan.nama_satuan || '';
                let existingItem = null;
                
                for (let i = 0; i < cart.length; i++) {
                    if (cart[i].kode === pendingCartItem.kode && cart[i].satuan === satuanName) {
                        existingItem = i;
                        break;
                    }
                }
                
                if (existingItem !== null) {
                    // Item sudah ada, increment qty
                    const newQty = cart[existingItem].qty + 1;
                    if (typeof navigator !== 'undefined' && !navigator.onLine && window.POSOfflineQueue && barang && barang.id) {
                        const offlineChk = window.POSOfflineQueue.validateItemStock(barang.id, newQty * konversi, satuan.nama_satuan || 'satuan');
                        if (!offlineChk.ok) {
                            alert(offlineChk.message);
                            return;
                        }
                    }
                    const effective_stok = Math.floor(pendingCartItem.stok / konversi);
                    
                    if (newQty > effective_stok) {
                        alert("Stok tidak mencukupi dalam satuan " + satuan.nama_satuan + "!\n\nStok tersedia: " + effective_stok + " " + satuan.nama_satuan);
                        return;
                    }
                    
                    cart[existingItem].qty = newQty;
                } else {
                    // Item baru - Cari apakah ada promo diskon aktif otomatis
                    const autoDiscount = getAutoDiscountForProduct(pendingCartItem.kode, barang ? barang.kategori_id : null, barang ? barang.id : null, satuan.nama_satuan || '', satuan.ps_id);

                    cart.push({
                        kode: pendingCartItem.kode,
                        nama: pendingCartItem.nama,
                        harga: harga_satuan,
                        qty: 1,
                        diskon: 0,
                        diskon_type: autoDiscount ? autoDiscount.jenis_metode : 'rp',
                        diskon_value: autoDiscount ? autoDiscount.nilai_diskon : 0,
                        nama_promo: autoDiscount ? autoDiscount.nama_promo : '',
                        is_auto_promo: !!autoDiscount,
                        satuan: satuan.nama_satuan || '',
                        satuan_id: satuan.satuan_id || null,
                        ps_id: satuan.ps_id,
                        stok: pendingCartItem.stok,
                        konversi: konversi,
                        harga_beli: harga_beli
                    });
                }
            }
            
            recalculateAllCartPrices(false);
            if (typeof playPosBeepSound === 'function') {
                playPosBeepSound();
            }
            
            // Close modal
            const satuanModalElem = document.getElementById('satuanSelectionModal');
            if (satuanModalElem) {
                if (document.activeElement && satuanModalElem.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
                    document.activeElement.blur();
                }
                const modal = bootstrap.Modal.getInstance(satuanModalElem);
                if (modal) modal.hide();
            }
            
            // Clear pending item
            pendingCartItem = null;
            
            // Focus search and clear (desktop only)
            const inputEl = document.getElementById("product_search");
            lastSelectedItem = null;
            inputEl.value = "";
            mobileSearchTerm = '';
            const mCatSearch = document.getElementById('kpMobileCatalogSearch');
            if (mCatSearch) mCatSearch.value = '';
            const cBtn = document.getElementById('btnKpClearSearch');
            if (cBtn) cBtn.style.display = 'none';
            const mcBtn = document.getElementById('btnKpMobileClearSearch');
            if (mcBtn) mcBtn.style.display = 'none';
            if (typeof $ !== 'undefined' && $('#product_search').data('ui-autocomplete')) {
                try { $('#product_search').autocomplete('close'); } catch (e) {}
            }
            if (typeof renderMobileProductList === 'function') renderMobileProductList();
            if (!isMobileDevice()) {
                inputEl.focus();
            } else {
                inputEl.blur();
            }
        }

        function getItemGross(item) {
            const harga = parseFloat(item.harga) || 0;
            const qty = parseFloat(item.qty) || 0;
            return harga * qty;
        }

        function getItemDiscountAmount(item) {
            const gross = getItemGross(item);
            const discountType = item.diskon_type === 'percent' ? 'percent' : 'rp';
            let discountValue = parseFloat(item.diskon_value);

            if (!Number.isFinite(discountValue)) {
                discountValue = parseFloat(item.diskon) || 0;
            }

            if (discountType === 'percent') {
                const clampedPercent = Math.max(0, Math.min(100, discountValue));
                return gross * (clampedPercent / 100);
            }

            return Math.max(0, Math.min(gross, discountValue));
        }

        function getItemSubtotal(item) {
            return Math.max(0, getItemGross(item) - getItemDiscountAmount(item));
        }

        function showSalesPriceBelowCostAlert(productName, unitName, minModal, inputHarga) {
            const overlayId = 'salesPriceBelowCostOverlay';
            const existing = document.getElementById(overlayId);
            if (existing) existing.remove();

            const overlay = document.createElement('div');
            overlay.id = overlayId;
            overlay.setAttribute('role', 'alertdialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:1095;background:rgba(15,23,42,0.55);backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:16px;';

            overlay.innerHTML =
                '<div style="width:100%;max-width:380px;background:#ffffff;border-radius:16px;box-shadow:0 20px 40px rgba(15,23,42,0.25);overflow:hidden;border:1px solid #e2e8f0;">' +
                    '<div style="padding:20px 20px 14px;text-align:center;">' +
                        '<div style="width:52px;height:52px;margin:0 auto 12px;border-radius:50%;background:#fef2f2;color:#dc2626;display:flex;align-items:center;justify-content:center;font-size:22px;">' +
                            '<i class="fas fa-exclamation-triangle"></i>' +
                        '</div>' +
                        '<div style="font-size:16px;font-weight:700;color:#0f172a;margin-bottom:4px;">Harga Jual Di Bawah Modal!</div>' +
                        '<div style="font-size:13px;color:#64748b;">Harga jual sementara tidak boleh lebih kecil dari harga modal produk.</div>' +
                        '<div style="margin-top:12px;font-size:12.5px;font-weight:600;color:#1e293b;">' + escapeHtml(productName || '-') + ' <span style="color:#64748b;font-weight:500;">(' + escapeHtml(unitName || 'pcs') + ')</span></div>' +
                        '<div style="margin-top:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;text-align:left;font-size:13px;">' +
                            '<div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px;">' +
                                '<span style="color:#64748b;">Harga Modal Minimum</span>' +
                                '<strong style="color:#15803d;">Rp ' + (parseFloat(minModal) || 0).toLocaleString('id-ID') + '</strong>' +
                            '</div>' +
                            '<div style="border-top:1px dashed #cbd5e1;padding-top:6px;display:flex;justify-content:space-between;gap:8px;">' +
                                '<span style="color:#64748b;">Harga yang Dimasukkan</span>' +
                                '<strong style="color:#dc2626;">Rp ' + (parseFloat(inputHarga) || 0).toLocaleString('id-ID') + '</strong>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                    '<div style="padding:0 20px 18px;">' +
                        '<button type="button" id="btnCloseSalesPriceAlert" class="btn btn-primary w-100 fw-bold" style="border-radius:10px;height:40px;">Mengerti</button>' +
                    '</div>' +
                '</div>';

            document.body.appendChild(overlay);
            const closeAlert = function () {
                if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                document.removeEventListener('keydown', onEsc);
            };
            const onEsc = function (ev) {
                if (ev.key === 'Escape') closeAlert();
            };
            document.addEventListener('keydown', onEsc);
            overlay.addEventListener('click', function (ev) {
                if (ev.target === overlay) closeAlert();
            });
            const okBtn = document.getElementById('btnCloseSalesPriceAlert');
            if (okBtn) {
                okBtn.addEventListener('click', closeAlert);
                setTimeout(function () { okBtn.focus(); }, 30);
            }
        }

        function updateHargaJualSementara(index, inputEl) {
            if (!cart[index]) return;

            const input = inputEl || document.getElementById('harga-' + index) || document.getElementById('mobile-harga-' + index);
            if (!input) return;

            const item = cart[index];
            const previousHarga = parseFloat(item.harga) || 0;

            if (!window.CAN_EDIT_SALES_PRICE) {
                input.value = previousHarga;
                alert('Anda tidak memiliki hak akses untuk mengubah harga satuan pada transaksi penjualan.');
                return;
            }

            let newHarga = window.POSRupiah ? window.POSRupiah.parse(input.value) : parseFloat(input.value);

            if (!Number.isFinite(newHarga) || newHarga < 0) {
                newHarga = previousHarga;
            }

            const konversi = parseFloat(item.konversi ?? 1) || 1;
            const hargaBeliDasar = parseFloat(item.harga_beli ?? 0) || 0;
            const hargaModalMinimum = hargaBeliDasar * konversi;

            if (newHarga < hargaModalMinimum) {
                showSalesPriceBelowCostAlert(item.nama, item.satuan || 'pcs', hargaModalMinimum, newHarga);
                newHarga = Math.max(hargaModalMinimum, previousHarga);
            }

            item.harga = newHarga;
            item.is_manual_price = true;
            if (window.POSRupiah) {
                window.POSRupiah.setValue(input, newHarga);
            } else {
                input.value = newHarga;
            }
            renderCart();
            saveCartToStorage();
        }

        function updateDiskonType(index) {
            if (!cart[index]) return;

            const typeEl = document.getElementById('diskon-type-' + index);
            if (!typeEl) return;

            cart[index].diskon_type = typeEl.value === 'percent' ? 'percent' : 'rp';

            if (cart[index].diskon_type === 'percent') {
                const current = parseFloat(cart[index].diskon_value) || 0;
                cart[index].diskon_value = Math.min(100, Math.max(0, current));
            }

            renderCart();
            saveCartToStorage();
        }

        function updateDiskonValue(index) {
            if (!cart[index]) return;

            const valueEl = document.getElementById('diskon-value-' + index);
            if (!valueEl) return;

            const item = cart[index];
            let value = parseFloat(valueEl.value);
            if (!Number.isFinite(value) || value < 0) {
                value = 0;
            }

            if (item.diskon_type === 'percent') {
                value = Math.max(0, Math.min(100, value));
            } else {
                const gross = getItemGross(item);
                value = Math.max(0, Math.min(gross, value));
            }

            item.diskon_value = value;
            valueEl.value = value;
            renderCart();
            saveCartToStorage();
        }

        function renderCart() {
            let tbody = document.getElementById("cart");
            if (tbody) {
                tbody.innerHTML = "";
            }
            let subtotal = 0;

            cart.forEach(function(item, index) {
                const discountType = item.diskon_type === 'percent' ? 'percent' : 'rp';
                if (!Object.prototype.hasOwnProperty.call(item, 'diskon_type')) {
                    item.diskon_type = discountType;
                }
                if (!Object.prototype.hasOwnProperty.call(item, 'diskon_value')) {
                    item.diskon_value = parseFloat(item.diskon) || 0;
                }

                const discountAmount = getItemDiscountAmount(item);
                item.diskon = discountAmount;
                let sub = getItemSubtotal(item);
                subtotal += sub;
                
                // Calculate effective stock for display
                const konversi = item.konversi || 1;
                const effective_stok = Math.floor((item.stok || 0) / konversi);
                let remaining = effective_stok - item.qty;
                let lowStockBadge = "";
                if (remaining <= LOW_STOCK_THRESHOLD) {
                    lowStockBadge = '<span style="color:#dc3545; font-size:12px; margin-left:6px;">Sisa: ' + remaining + '</span>';
                }
                
                // Price validation badge
                const harga_beli = item.harga_beli || 0;
                const min_harga_satuan = harga_beli * konversi;
                const priceWarning = (item.harga < min_harga_satuan) 
                    ? '<span style="color:#dc3545; font-size:11px; margin-left:6px; font-weight:600;">⚠️ Harga < Modal</span>'
                    : '';

                const barang = dataBarang.find(function(b) { return b.kode === item.kode; });
                const hasSatuanList = barang && barang.satuan_list && barang.satuan_list.length > 1;
                const satuanDisplay = hasSatuanList 
                    ? '<span onclick="editItemSatuan(' + index + ')" style="cursor: pointer; color: #667eea; font-weight: 600; text-decoration: underline;">' + (item.satuan || 'pcs') + '</span>'
                    : '<span>' + (item.satuan || 'pcs') + '</span>';

                if (tbody) {
                    tbody.innerHTML +=
                        '<tr>' +
                            '<td>' + item.kode + '</td>' +
                            '<td>' + item.nama + ' ' + lowStockBadge + ' ' + priceWarning + '</td>' +
                            '<td>' +
                                '<input type="number" id="harga-' + index + '" value="' + (parseFloat(item.harga) || 0) + '" min="1" ' +
                                    'style="width: 120px; text-align: right; padding: 6px; border: 2px solid #e9ecef; border-radius: 6px; font-weight: 600; font-size: 14px;" ' +
                                    'onchange="updateHargaJualSementara(' + index + ')">' +
                                '<div style="font-size: 11px; color: #6c757d; margin-top: 4px;">Min modal: Rp ' + min_harga_satuan.toLocaleString('id-ID') + '</div>' +
                            '</td>' +
                            '<td>' +
                                '<input type="number" id="qty-' + index + '" value="' + item.qty + '" min="1" max="' + (effective_stok || 999) + '" ' +
                                    'style="width: 70px; text-align: center; padding: 6px; border: 2px solid #e9ecef; border-radius: 6px; font-weight: 600; font-size: 14px;" ' +
                                    'onchange="updateQtyFromInput(' + index + ')" ' +
                                    'onkeypress="handleQtyKeypress(event, ' + index + ')">' +
                            '</td>' +
                            '<td>' + satuanDisplay + '</td>' +
                            '<td>' +
                                '<div style="display:flex; gap:6px; align-items:center; margin-bottom:4px;">' +
                                    '<select id="diskon-type-' + index + '" onchange="updateDiskonType(' + index + ')" style="width:58px; padding:4px; border:1px solid #ced4da; border-radius:6px; font-size:12px;">' +
                                        '<option value="rp"' + (discountType === 'rp' ? ' selected' : '') + '>Rp</option>' +
                                        '<option value="percent"' + (discountType === 'percent' ? ' selected' : '') + '>%</option>' +
                                    '</select>' +
                                    '<input type="number" id="diskon-value-' + index + '" value="' + (parseFloat(item.diskon_value) || 0) + '" min="0" step="0.01" ' +
                                        'onchange="updateDiskonValue(' + index + ')" style="width:92px; text-align:right; padding:4px; border:1px solid #ced4da; border-radius:6px; font-size:12px;">' +
                                '</div>' +
                                '<div style="font-size:11px; color:#6c757d;">Potongan: Rp ' + discountAmount.toLocaleString('id-ID') + '</div>' +
                                (item.nama_promo ? '<div style="font-size:10.5px; color:#0d6efd; font-weight:600;"><i class="fas fa-tag"></i> ' + escapeHtml(item.nama_promo) + '</div>' : '') +
                            '</td>' +
                            '<td>Rp ' + sub.toLocaleString('id-ID') + '</td>' +
                            '<td><button onclick="removeItem(' + index + ')" class="btn-delete" style="padding: 6px 12px; background: #dc3545; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 500;">Hapus</button></td>' +
                        '</tr>';
                }
            });

            // Hitung subtotal kotor, diskon total transaksi, pembulatan, dan biaya ongkir
            const grossSubtotal = subtotal;
            const txDiscountAmount = getTransactionDiscountAmount(grossSubtotal);
            if (window.transactionDiscount) {
                window.transactionDiscount.amount = txDiscountAmount;
            }
            const netSubtotal = Math.max(0, grossSubtotal - txDiscountAmount);
            const totals = calculateTotals(netSubtotal);
            const taxSummary = calculateCartTaxAndTotals();
            syncBillingSummaryUI(taxSummary);

            if (typeof updateMobileKasirPintarCart === 'function') {
                updateMobileKasirPintarCart(totals, taxSummary.total_with_ongkir, taxSummary.after_item_discount, taxSummary.tx_discount, taxSummary);
            }
            if (typeof renderDesktopCartItems === 'function') {
                renderDesktopCartItems();
            }
            const overlayModalEl = document.getElementById('modalProductSearchOverlay');
            if (overlayModalEl && overlayModalEl.classList.contains('show') && typeof window.renderOverlayProducts === 'function') {
                window.renderOverlayProducts();
            }
        }

        async function editItemSatuan(index) {
            if (!cart[index]) return;
            
            const item = cart[index];
            let barang = dataBarang.find(function(b) { return b.kode === item.kode; });
            if ((!barang || !barang.satuan_list || barang.satuan_list.length <= 1) && typeof ensureProductDetailLoaded === 'function') {
                barang = await ensureProductDetailLoaded({ kode: item.kode });
            }
            
            if (!barang || !barang.satuan_list || barang.satuan_list.length <= 1) {
                alert('Produk tidak memiliki pilihan satuan lain');
                return;
            }
            
            pendingCartItem = {
                kode: item.kode,
                nama: item.nama,
                qty: item.qty,
                stok: parseInt(barang.stok ?? item.stok ?? 0),
                isUpdate: true,
                cartIndex: index,
                satuanList: barang.satuan_list,
                diskon: item.diskon
            };
            
            showSatuanSelectionModal(barang.satuan_list);
        }
        
        function updateQtyFromInput(index) {
            if (!cart[index]) return;
            const input = document.getElementById('qty-' + index);
            let value = parseInt(input.value) || 0;
            const item = cart[index];
            const stok = parseInt(item.stok ?? 0);
            const konversi = (parseFloat(item.konversi ?? 1) || 1);
            const effective_stok = Math.floor(stok / konversi);

            if (value <= 0) { value = 1; }
            const candidate = cart.map(function(it, idx) {
                return idx === index ? Object.assign({}, it, { qty: value }) : Object.assign({}, it);
            });
            const stockCheck = checkProposedPhysicalStock(candidate);
            if (!stockCheck.ok) {
                alert(stockCheck.message);
                value = Math.max(1, effective_stok > 0 ? Math.min(item.qty, effective_stok) : item.qty);
                if (input) input.value = value;
                return;
            }
            
            // Re-validate price (skip bundle modal check)
            const barang = dataBarang.find(function(b) { return b.kode === item.kode; });
            if (barang && parseInt(barang.is_bundle || item.is_bundle || 0, 10) !== 1) {
                const harga_beli = parseInt(item.harga_beli ?? barang.harga_beli ?? 0);
                const min_harga_satuan = harga_beli * konversi;
                if (item.harga < min_harga_satuan) {
                    alert("⚠️ Harga jual tidak boleh lebih kecil dari harga modal!\n\nProduk: " + item.nama + "\nSatuan: " + (item.satuan || 'pcs') + "\nHarga Modal: Rp " + min_harga_satuan.toLocaleString('id-ID') + "\nHarga Jual: Rp " + (parseFloat(item.harga) || 0).toLocaleString('id-ID'));
                }
            }
            
            cart[index].qty = value;
            recalculateAllCartPrices(false);
        }

        function handleQtyKeypress(event, index) {
            if (event.key === 'Enter') {
                updateQtyFromInput(index);
                event.target.blur();
            }
        }
        
        function removeItem(index) {
            const ask = (message, options) => {
                if (typeof showConfirmDialog === 'function') {
                    return showConfirmDialog(message, options);
                }
                return Promise.resolve(confirm(message));
            };

            ask('Hapus item ini dari keranjang?', {
                title: 'Konfirmasi Hapus',
                confirmText: 'Ya, Hapus',
                tone: 'danger'
            }).then((confirmed) => {
                if (!confirmed) return;
                cart.splice(index, 1);
                renderCart();
                saveCartToStorage();
                recalculateAllCartPrices(false);
            });
        }

        function handlePaymentMethodChange() {
            const method = document.getElementById('paymentMethod').value;
            const customerRequired = document.getElementById('customerRequired');
            const jumlahBayarContainer = document.getElementById('jumlahBayarContainer');
            const splitPaymentContainer = document.getElementById('splitPaymentContainer');
            const changeContainer = document.getElementById('changeContainer');
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            const totals = calculateTotals(calculateTotal());
            const totalFinal = totals.total_final;
            
            if (method === 'piutang') {
                // Untuk piutang, nama customer wajib
                customerRequired.style.display = 'inline';
                // Sembunyikan kolom jumlah bayar dan kembalian
                jumlahBayarContainer.style.display = 'none';
                changeContainer.style.display = 'none';
                splitPaymentContainer.style.display = 'none';
                // Set default payment ke 0
                paymentAmountInput.value = 0;
            } else if (method === 'split') {
                // Untuk split payment
                customerRequired.style.display = 'none';
                jumlahBayarContainer.style.display = 'none';
                changeContainer.style.display = 'none';
                splitPaymentContainer.style.display = 'block';
                // Reset split inputs
                document.getElementById('splitCashAmount').value = '';
                document.getElementById('splitNonTunaiAmount').value = '';
                document.getElementById('splitCashAmount').focus();
                // Update split payment calculation display
                updateSplitPaymentCalculation();
            } else {
                // Untuk payment method lain, nama customer tidak wajib
                customerRequired.style.display = 'none';
                // Tampilkan kolom jumlah bayar dan kembalian
                jumlahBayarContainer.style.display = 'block';
                changeContainer.style.display = 'flex';
                splitPaymentContainer.style.display = 'none';
                // Kolom jumlah bayar tetap kosong, biar user input manual
            }
            
            // Auto-focus field yang relevan sesuai metode pembayaran
            setTimeout(function() {
                if (method === 'piutang') {
                    const contactWrap = document.getElementById('posCustomerContactFieldsWrap');
                    const custInp = document.getElementById('modalCustomerName');
                    if (custInp && (!contactWrap || contactWrap.style.display !== 'none')) custInp.focus();
                } else if (method === 'split') {
                    const splitCash = document.getElementById('splitCashAmount');
                    if (splitCash) splitCash.focus();
                } else {
                    const bayarInp = document.getElementById('modalPaymentAmount');
                    if (bayarInp) bayarInp.focus();
                }
            }, 100);
        }

        function updateSplitPaymentCalculation() {
            const subtotal = calculateTotal();
            const totals = calculateTotals(subtotal);
            const biayaOngkir = getBiayaOngkir();
            const totalRequired = totals.total_final + biayaOngkir;
            
            const cashAmount = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('splitCashAmount').value) : (parseInt(document.getElementById('splitCashAmount').value) || 0);
            const nonTunaiAmount = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('splitNonTunaiAmount').value) : (parseInt(document.getElementById('splitNonTunaiAmount').value) || 0);
            const totalInput = cashAmount + nonTunaiAmount;
            const difference = totalInput - totalRequired;
            
            // Display calculation
            document.getElementById('splitTotalRequired').innerText = 'Rp ' + formatRupiah(totalRequired);
            document.getElementById('splitTotalInput').innerText = 'Rp ' + formatRupiah(totalInput);
            
            // Color difference based on match
            const diffElement = document.getElementById('splitDifference');
            if (difference === 0 && totalInput > 0) {
                diffElement.style.color = '#28a745';
                diffElement.innerText = '✓ Sesuai';
            } else if (difference > 0) {
                diffElement.style.color = '#ff9800';
                diffElement.innerText = 'Lebih Rp ' + formatRupiah(difference);
            } else {
                diffElement.style.color = '#dc3545';
                diffElement.innerText = 'Kurang Rp ' + formatRupiah(Math.abs(difference));
            }
        }

        function resetPaymentInputsToDefault() {
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            if (paymentAmountInput) {
                paymentAmountInput.value = '';
            }

            const changeEl = document.getElementById('modalChange');
            if (changeEl) {
                changeEl.innerText = 'Rp 0';
                changeEl.style.color = '#10b981';
            }

            const splitCashEl = document.getElementById('splitCashAmount');
            if (splitCashEl) splitCashEl.value = '';
            const splitNonTunaiEl = document.getElementById('splitNonTunaiAmount');
            if (splitNonTunaiEl) splitNonTunaiEl.value = '';
            const splitReqEl = document.getElementById('splitTotalRequired');
            if (splitReqEl) splitReqEl.innerText = 'Rp 0';
            const splitInpEl = document.getElementById('splitTotalInput');
            if (splitInpEl) splitInpEl.innerText = 'Rp 0';
            const splitDiffEl = document.getElementById('splitDifference');
            if (splitDiffEl) {
                splitDiffEl.innerText = 'Rp 0';
                splitDiffEl.style.color = '#dc3545';
            }

            const ongkirEl = document.getElementById('biayaOngkir');
            if (ongkirEl) ongkirEl.value = '';
            const mobileOngkirEl = document.getElementById('mobileOngkirInput');
            if (mobileOngkirEl) mobileOngkirEl.value = '';

            ['paymentInput', 'changeInput', 'splitCashInput', 'splitNonTunaiInput', 'biayaOngkirInput'].forEach(function(id) {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });

            const methodEl = document.getElementById('paymentMethod');
            if (methodEl) methodEl.value = 'cash';
            const customerRequired = document.getElementById('customerRequired');
            if (customerRequired) customerRequired.style.display = 'none';
            const jumlahBayarContainer = document.getElementById('jumlahBayarContainer');
            if (jumlahBayarContainer) jumlahBayarContainer.style.display = 'block';
            const changeContainer = document.getElementById('changeContainer');
            if (changeContainer) changeContainer.style.display = 'flex';
            const splitPaymentContainer = document.getElementById('splitPaymentContainer');
            if (splitPaymentContainer) splitPaymentContainer.style.display = 'none';
        }

        function clearCart() {
            const ask = (message, options) => {
                if (typeof showConfirmDialog === 'function') {
                    return showConfirmDialog(message, options);
                }
                return Promise.resolve(confirm(message));
            };

            ask('Hapus semua item dari keranjang?', {
                title: 'Kosongkan Keranjang',
                confirmText: 'Ya, Kosongkan',
                tone: 'warning'
            }).then((confirmed) => {
                if (!confirmed) return;
                cart = [];
                window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
                const manualDiscVal = document.getElementById('manualDiscountValue');
                if (manualDiscVal) manualDiscVal.value = '';
                clearCartStorage();
                const defLevel = window.DEFAULT_CUSTOMER_LEVEL || { id: 1, nama: 'Eceran', kode: 'ECERAN' };
                applyCustomerState({
                    id: null,
                    nama: 'Umum',
                    telepon: '',
                    level_id: defLevel.id,
                    level_nama: defLevel.nama || defLevel.nama_level || 'Eceran',
                    level_kode: defLevel.kode || defLevel.kode_level || 'ECERAN'
                });
                resetPaymentInputsToDefault();
                renderCart();
            });
        }

        function closeMobilePaymentScreen() {
            const paymentCol = document.getElementById('posPaymentMainColumn') || document.querySelector('.pos-payment-main-column');
            if (paymentCol) {
                paymentCol.classList.remove('is-mobile-payment-open');
            }
            document.body.classList.remove('pos-payment-sheet-open');
        }

        function returnFromPaymentToCart() {
            closeMobilePaymentScreen();
            if (Array.isArray(cart) && cart.length > 0 && typeof openMobileCartDrawer === 'function') {
                setTimeout(function() {
                    openMobileCartDrawer();
                }, 80);
            }
        }

        function bayar() {
            if (cart.length === 0) {
                alert("Keranjang belanja masih kosong!");
                return;
            }
            updateModalTotal();
            handlePaymentMethodChange();
            setupCustomerAutocomplete();

            const paymentCol = document.getElementById('posPaymentMainColumn') || document.querySelector('.pos-payment-main-column');
            if (paymentCol && window.innerWidth <= 1024) {
                paymentCol.classList.add('is-mobile-payment-open');
                document.body.classList.add('pos-payment-sheet-open');
                const hdrTotal = document.getElementById('mobilePaymentHeaderTotal');
                const deskTotal = document.getElementById('total');
                if (hdrTotal && deskTotal) {
                    hdrTotal.innerText = deskTotal.innerText;
                }
            } else {
                const paymentAmountInput = document.getElementById('modalPaymentAmount');
                if (paymentAmountInput) {
                    paymentAmountInput.focus();
                    paymentAmountInput.select();
                }
            }
        }

        function submitPaymentDirect(mode) {
            const submitMode = (typeof mode === 'string' && mode) ? mode : 'print';
            if (cart.length === 0) {
                alert("Keranjang belanja masih kosong! Silakan pilih produk terlebih dahulu.");
                return;
            }
            const method = document.getElementById('paymentMethod') ? document.getElementById('paymentMethod').value : 'cash';
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            const paymentAmount = paymentAmountInput ? (window.POSRupiah ? window.POSRupiah.parse(paymentAmountInput.value) : (parseInt(paymentAmountInput.value) || 0)) : 0;
            const totals = calculateTotals(calculateTotal());
            const totalFinal = totals.total_final + getBiayaOngkir();

            if (method === 'cash') {
                if (!paymentAmountInput || !paymentAmountInput.value || paymentAmount <= 0) {
                    setUangPas();
                } else if (paymentAmount < totalFinal) {
                    alert("Uang pembayaran kurang! Kurang Rp " + formatRupiah(totalFinal - paymentAmount));
                    paymentAmountInput.focus();
                    paymentAmountInput.select();
                    return;
                }
            } else if (method === 'piutang') {
                const customerName = document.getElementById('modalCustomerName') ? document.getElementById('modalCustomerName').value.trim() : '';
                if (!customerName || customerName.length < 3) {
                    alert("Nama pelanggan wajib diisi untuk transaksi Piutang / Kasbon!");
                    const custInput = document.getElementById('modalCustomerName');
                    if (custInput) { custInput.focus(); custInput.select(); }
                    return;
                }
            }
            submitPayment(submitMode);
        }

        function setUangPas() {
            const totals = calculateTotals(calculateTotal());
            const totalFinal = totals.total_final + getBiayaOngkir();
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            if (paymentAmountInput) {
                if (window.POSRupiah) {
                    window.POSRupiah.setValue(paymentAmountInput, totalFinal);
                } else {
                    paymentAmountInput.value = totalFinal;
                }
                paymentAmountInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        function addPaymentQuickCash(amount) {
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            if (paymentAmountInput) {
                const current = window.POSRupiah ? window.POSRupiah.parse(paymentAmountInput.value) : (parseInt(paymentAmountInput.value) || 0);
                if (window.POSRupiah) {
                    window.POSRupiah.setValue(paymentAmountInput, current + amount);
                } else {
                    paymentAmountInput.value = current + amount;
                }
                paymentAmountInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        function updateModalTotal() {
            const summary = calculateCartTaxAndTotals();
            syncBillingSummaryUI(summary);
            const totalFinal = summary.total_with_ongkir;
            const discountAmount = summary.tx_discount + summary.item_discount_total;

            const modalTotalAmount = document.getElementById('modalTotalAmount');
            if (modalTotalAmount) modalTotalAmount.value = 'Rp ' + formatRupiah(totalFinal);
            const modalDisplayTotal = document.getElementById('modalDisplayTotal');
            if (modalDisplayTotal) modalDisplayTotal.innerText = 'Rp ' + formatRupiah(totalFinal);

            const discountInfoEl = document.getElementById('modalDiscountInfo');
            const discountTextEl = document.getElementById('modalDiscountText');
            if (discountInfoEl && discountTextEl) {
                if (discountAmount > 0) {
                    discountInfoEl.style.display = 'block';
                    discountTextEl.innerText = '- Rp ' + formatRupiah(discountAmount);
                } else {
                    discountInfoEl.style.display = 'none';
                }
            }

            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            const changeEl = document.getElementById('modalChange');
            if (paymentAmountInput && changeEl) {
                const rawVal = (paymentAmountInput.value || '').trim();
                if (!rawVal) {
                    changeEl.innerText = 'Rp 0';
                    changeEl.style.color = '#10b981';
                } else {
                    const pVal = window.POSRupiah ? window.POSRupiah.parse(rawVal) : (parseInt(rawVal, 10) || 0);
                    const change = pVal - totalFinal;
                    if (change < 0) {
                        changeEl.innerText = 'Kurang Rp ' + formatRupiah(Math.abs(change));
                        changeEl.style.color = '#dc3545';
                    } else {
                        changeEl.innerText = 'Rp ' + formatRupiah(change);
                        changeEl.style.color = '#10b981';
                    }
                }
            }
        }

        function formatRupiah(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0 }).format(num);
        }

        function getRoundingDivisor() {
            const raw = typeof window.PEMBULATAN_PEMBAGI !== 'undefined' ? window.PEMBULATAN_PEMBAGI : 'none';
            const parsed = parseInt(raw, 10);
            return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
        }

        function getCartBeforeItemDiscountSubtotal() {
            return (cart || []).reduce(function(sum, item) { return sum + getItemGross(item); }, 0);
        }

        function getCartItemDiscountTotal() {
            return (cart || []).reduce(function(sum, item) { return sum + getItemDiscountAmount(item); }, 0);
        }

        function getCartGrossSubtotal() {
            return cart.reduce(function(sum, item) { return sum + getItemSubtotal(item); }, 0);
        }

        function getTransactionDiscountAmount(grossSubtotal) {
            if (!window.transactionDiscount) return 0;
            const gross = (typeof grossSubtotal === 'number') ? grossSubtotal : getCartGrossSubtotal();
            if (gross <= 0) return 0;

            const type = window.transactionDiscount.type || 'rp';
            const val = parseFloat(window.transactionDiscount.value) || 0;
            if (val <= 0) return 0;

            if (type === 'percent') {
                const clamped = Math.max(0, Math.min(100, val));
                return Math.round(gross * (clamped / 100));
            }
            return Math.max(0, Math.min(gross, Math.round(val)));
        }

        function resolveClientSalesTaxPolicy(barang) {
            const cfg = window.POS_TAX_CONFIG || { sales_tax_active: false, sales_tax_rate: 11, sales_tax_inclusive: false };
            const isIncl = !!cfg.sales_tax_inclusive;

            if (barang && barang.tax_policy) {
                return barang.tax_policy;
            }
            if (barang) {
                const pMode = barang.pajak_penjualan_mode || 'inherit';
                const pRate = barang.pajak_penjualan_persen !== null && barang.pajak_penjualan_persen !== undefined ? parseFloat(barang.pajak_penjualan_persen) : null;
                if (pMode === 'exempt') return { active: false, rate: 0, is_inclusive: false, mode: 'exempt' };
                if (pMode === 'custom' && pRate !== null && !isNaN(pRate)) {
                    const r = Math.max(0, Math.min(100, pRate));
                    return { active: r > 0, rate: r, is_inclusive: isIncl, mode: r > 0 ? (isIncl ? 'inclusive' : 'exclusive') : 'exempt' };
                }

                const cMode = barang.cat_pajak_mode || 'inherit';
                const cRate = barang.cat_pajak_persen !== null && barang.cat_pajak_persen !== undefined ? parseFloat(barang.cat_pajak_persen) : null;
                if (cMode === 'exempt') return { active: false, rate: 0, is_inclusive: false, mode: 'exempt' };
                if (cMode === 'custom' && cRate !== null && !isNaN(cRate)) {
                    const r = Math.max(0, Math.min(100, cRate));
                    return { active: r > 0, rate: r, is_inclusive: isIncl, mode: r > 0 ? (isIncl ? 'inclusive' : 'exclusive') : 'exempt' };
                }
            }

            if (!cfg.sales_tax_active || !(cfg.sales_tax_rate > 0)) {
                return { active: false, rate: 0, is_inclusive: false, mode: 'none' };
            }
            return {
                active: true,
                rate: parseFloat(cfg.sales_tax_rate) || 0,
                is_inclusive: isIncl,
                mode: isIncl ? 'inclusive' : 'exclusive'
            };
        }

        function calculateLineSalesTaxJS(lineAfterDiscount, policy) {
            const amount = Math.max(0, parseFloat(lineAfterDiscount) || 0);
            const active = !!(policy && policy.active);
            const rate = Math.max(0, Math.min(100, parseFloat(policy && policy.rate ? policy.rate : 0)));
            const isInclusive = !!(policy && policy.is_inclusive);

            if (!active || rate <= 0) {
                const d = Math.round(amount * 100) / 100;
                return { dpp: d, pajak_nominal: 0, total_incl_pajak: d, rate: 0, mode: (policy && policy.mode === 'exempt') ? 'exempt' : 'none' };
            }
            if (isInclusive) {
                const tot = Math.round(amount * 100) / 100;
                const dpp = Math.round((tot / (1 + rate / 100)) * 100) / 100;
                const tax = Math.round((tot - dpp) * 100) / 100;
                return { dpp: dpp, pajak_nominal: tax, total_incl_pajak: tot, rate: rate, mode: 'inclusive' };
            }
            const dpp = Math.round(amount * 100) / 100;
            const tax = Math.round((dpp * (rate / 100)) * 100) / 100;
            const tot = Math.round((dpp + tax) * 100) / 100;
            return { dpp: dpp, pajak_nominal: tax, total_incl_pajak: tot, rate: rate, mode: 'exclusive' };
        }

        function calculateCartTaxAndTotals() {
            const grossBeforeItemDisc = getCartBeforeItemDiscountSubtotal();
            const itemDiscountTotal = getCartItemDiscountTotal();
            const afterItemDiscount = getCartGrossSubtotal();
            const txDiscountAmount = getTransactionDiscountAmount(afterItemDiscount);
            if (window.transactionDiscount) window.transactionDiscount.amount = txDiscountAmount;

            let allocatedTx = 0;
            let totalDpp = 0;
            let totalPajak = 0;
            let totalInclTax = 0;
            const ratesUsed = [];
            const modesUsed = [];
            const list = cart || [];

            for (let i = 0; i < list.length; i++) {
                const item = list[i];
                const barang = (dataBarang || []).find(function(b) { return b.kode === item.kode; }) || item;
                const itemPreTx = getItemSubtotal(item);
                let itemTxDisc = 0;
                if (txDiscountAmount > 0 && afterItemDiscount > 0) {
                    if (i === list.length - 1) {
                        itemTxDisc = Math.max(0, Math.round((txDiscountAmount - allocatedTx) * 100) / 100);
                    } else {
                        itemTxDisc = Math.round((txDiscountAmount * (itemPreTx / afterItemDiscount)) * 100) / 100;
                        allocatedTx += itemTxDisc;
                    }
                }
                const lineAfterDisc = Math.max(0, itemPreTx - itemTxDisc);
                const policy = resolveClientSalesTaxPolicy(barang);
                const calc = calculateLineSalesTaxJS(lineAfterDisc, policy);

                totalDpp += calc.dpp;
                totalPajak += calc.pajak_nominal;
                totalInclTax += calc.total_incl_pajak;

                if (calc.pajak_nominal > 0 || calc.rate > 0) {
                    const rStr = parseFloat(calc.rate.toFixed(2)) + '%';
                    if (ratesUsed.indexOf(rStr) === -1) ratesUsed.push(rStr);
                }
                if (modesUsed.indexOf(calc.mode) === -1) modesUsed.push(calc.mode);
            }

            const divisor = getRoundingDivisor();
            const totalRaw = Math.round(totalInclTax * 100) / 100;
            const totalAfterRounding = divisor > 0 ? Math.ceil(totalRaw / divisor) * divisor : Math.round(totalRaw);
            const roundingAmount = totalAfterRounding - Math.round(totalRaw);
            const biayaOngkir = getBiayaOngkir();
            const totalWithOngkir = totalAfterRounding + biayaOngkir;

            return {
                gross_before_item_discount: Math.round(grossBeforeItemDisc),
                item_discount_total: Math.round(itemDiscountTotal),
                after_item_discount: Math.round(afterItemDiscount),
                tx_discount: Math.round(txDiscountAmount),
                total_dpp: Math.round(totalDpp),
                total_pajak: Math.round(totalPajak),
                total_incl_tax: Math.round(totalInclTax),
                tax_rates_summary: ratesUsed.join(', '),
                tax_modes_summary: modesUsed.join(','),
                has_inclusive: modesUsed.indexOf('inclusive') !== -1,
                total_raw: Math.round(totalRaw),
                total_final: totalAfterRounding,
                rounding_amount: roundingAmount,
                biaya_ongkir: biayaOngkir,
                total_with_ongkir: totalWithOngkir
            };
        }

        function syncBillingSummaryUI(summary) {
            const s = summary || calculateCartTaxAndTotals();
            const subtotalDisplay = s.gross_before_item_discount > 0 ? s.gross_before_item_discount : s.after_item_discount;

            const subtotalEl = document.getElementById("subtotal");
            if (subtotalEl) subtotalEl.innerText = "Rp " + subtotalDisplay.toLocaleString('id-ID');

            const rowDiscProd = document.getElementById("rowDiskonProduk");
            const dispDiscProd = document.getElementById("displayDiskonProduk");
            if (rowDiscProd && dispDiscProd) {
                rowDiscProd.classList.toggle("d-none", !(s.item_discount_total > 0));
                if (s.item_discount_total > 0) {
                    dispDiscProd.innerText = "- Rp " + s.item_discount_total.toLocaleString('id-ID');
                }
            }

            const rowDiskon = document.getElementById("rowDiskonTransaksi");
            const displayDiskon = document.getElementById("displayDiskonTransaksi");
            if (rowDiskon && displayDiskon) {
                rowDiskon.classList.toggle("d-none", !(s.tx_discount > 0));
                if (s.tx_discount > 0) {
                    displayDiskon.innerText = "- Rp " + s.tx_discount.toLocaleString('id-ID');
                }
            }

            const rowDpp = document.getElementById("rowDppPajak");
            const dispDpp = document.getElementById("displayDppPajak");
            const rowPajak = document.getElementById("rowPajakPenjualan");
            const lblPajak = document.getElementById("labelPajakPenjualan");
            const dispPajak = document.getElementById("displayPajakPenjualan");
            const showTax = (s.total_pajak > 0);
            if (rowDpp && dispDpp) {
                rowDpp.classList.toggle("d-none", !showTax);
                dispDpp.innerText = "Rp " + s.total_dpp.toLocaleString('id-ID');
            }
            if (rowPajak && dispPajak && lblPajak) {
                rowPajak.classList.toggle("d-none", !showTax);
                const ratePart = s.tax_rates_summary ? (" (" + s.tax_rates_summary + (s.has_inclusive ? " Incl." : "") + ")") : "";
                lblPajak.innerText = "Pajak Penjualan" + ratePart + ":";
                dispPajak.innerText = "Rp " + s.total_pajak.toLocaleString('id-ID');
            }

            const totalEl = document.getElementById("total");
            if (totalEl) totalEl.innerText = "Rp " + s.total_with_ongkir.toLocaleString('id-ID');
        }

        function calculateTotal() {
            const gross = getCartGrossSubtotal();
            const discount = getTransactionDiscountAmount(gross);
            return Math.max(0, gross - discount);
        }

        function getBiayaOngkir() {
            const biayaInput = document.getElementById('biayaOngkir');
            return biayaInput ? (window.POSRupiah ? window.POSRupiah.parse(biayaInput.value) : (parseInt(biayaInput.value) || 0)) : 0;
        }

        function calculateTotals(subtotal) {
            const summary = calculateCartTaxAndTotals();
            return {
                total_raw: summary.total_raw,
                total_final: summary.total_final,
                rounding_amount: summary.rounding_amount,
                total_dpp: summary.total_dpp,
                total_pajak: summary.total_pajak
            };
        }

        function updateTotal() {
            const summary = calculateCartTaxAndTotals();
            const totals = {
                total_raw: summary.total_raw,
                total_final: summary.total_final,
                rounding_amount: summary.rounding_amount
            };
            const totalWithOngkir = summary.total_with_ongkir;

            syncBillingSummaryUI(summary);

            const modalTotalAmount = document.getElementById("modalTotalAmount");
            if (modalTotalAmount) modalTotalAmount.value = "Rp " + totalWithOngkir.toLocaleString('id-ID');
            const modalDisplayTotal = document.getElementById("modalDisplayTotal");
            if (modalDisplayTotal) modalDisplayTotal.innerText = "Rp " + totalWithOngkir.toLocaleString('id-ID');

            // Sync kembalian otomatis jika kasir sudah mengisi nominal uang, atau kosongkan ke default
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            const changeEl = document.getElementById('modalChange');
            if (paymentAmountInput && changeEl) {
                const rawVal = (paymentAmountInput.value || '').trim();
                if (!rawVal) {
                    changeEl.innerText = 'Rp 0';
                    changeEl.style.color = '#10b981';
                } else {
                    const pVal = window.POSRupiah ? window.POSRupiah.parse(rawVal) : (parseInt(rawVal, 10) || 0);
                    const change = pVal - totalWithOngkir;
                    if (change < 0) {
                        changeEl.innerText = 'Kurang Rp ' + formatRupiah(Math.abs(change));
                        changeEl.style.color = '#dc3545';
                    } else {
                        changeEl.innerText = 'Rp ' + formatRupiah(change);
                        changeEl.style.color = '#10b981';
                    }
                }
            }
            
            if (typeof updateMobileKasirPintarCart === 'function') {
                updateMobileKasirPintarCart(totals, totalWithOngkir, summary.after_item_discount, summary.tx_discount, summary);
            }
            return totalWithOngkir;
        }

        function validateCartBeforeSubmit() {
            const stockCheck = checkProposedPhysicalStock(cart);
            if (!stockCheck.ok) {
                alert(stockCheck.message);
                return false;
            }
            for (const item of cart) {
                const barang = dataBarang.find(function(b) { return b.kode === item.kode; });
                if (barang && parseInt(barang.is_bundle || item.is_bundle || 0, 10) === 1) {
                    continue;
                }
                const konversi = (parseFloat(item.konversi ?? 1) || 1);
                const harga_beli = parseInt(item.harga_beli ?? (barang ? barang.harga_beli : 0) ?? 0);
                const min_harga_satuan = harga_beli * konversi;

                if (item.harga < min_harga_satuan) {
                    showSalesPriceBelowCostAlert(item.nama, item.satuan || 'pcs', min_harga_satuan, item.harga);
                    return false;
                }
            }
            return true;
        }

        function submitPayment(mode) {
            const submitMode = (typeof mode === 'string' && mode) ? mode : 'print';
            let subtotal = calculateTotal();
            let totals = calculateTotals(subtotal);
            let biayaOngkir = getBiayaOngkir();
            let totalFinal = totals.total_final + biayaOngkir;
            
            let paymentMethod = document.getElementById('paymentMethod').value;
            let paymentAmount = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('modalPaymentAmount').value) : (parseInt(document.getElementById('modalPaymentAmount').value) || 0);
            let customerName = document.getElementById('modalCustomerName').value.trim();
            let changeAmount = 0;
            
            // VALIDASI untuk metode SPLIT PAYMENT
            if (paymentMethod === 'split') {
                const cashAmount = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('splitCashAmount').value) : (parseInt(document.getElementById('splitCashAmount').value) || 0);
                const nonTunaiAmount = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('splitNonTunaiAmount').value) : (parseInt(document.getElementById('splitNonTunaiAmount').value) || 0);
                const totalSplit = cashAmount + nonTunaiAmount;
                
                // Validasi: kedua input tidak boleh kosong
                if (cashAmount === 0 || nonTunaiAmount === 0) {
                    alert("Silakan masukkan jumlah untuk kedua metode pembayaran (Tunai dan Non-Tunai)!");
                    document.getElementById('splitCashAmount').focus();
                    return;
                }
                
                // Validasi: total split harus sesuai dengan total transaksi
                if (totalSplit !== totalFinal) {
                    if (totalSplit < totalFinal) {
                        alert("Pembayaran tidak cukup! Total dibutuhkan: Rp " + formatRupiah(totalFinal) + "\nTotal Anda: Rp " + formatRupiah(totalSplit) + "\nKurang: Rp " + formatRupiah(totalFinal - totalSplit));
                    } else {
                        alert("Total pembayaran melebihi jumlah yang diperlukan! Total dibutuhkan: Rp " + formatRupiah(totalFinal) + "\nTotal Anda: Rp " + formatRupiah(totalSplit) + "\nLebih: Rp " + formatRupiah(totalSplit - totalFinal));
                    }
                    document.getElementById('splitCashAmount').focus();
                    return;
                }
                
                // Set payment amount untuk tracking (menggunakan total split)
                paymentAmount = totalSplit;
                changeAmount = 0; // No change for split payment
            } 
            // VALIDASI untuk metode PIUTANG
            else if (paymentMethod === 'piutang') {
                if (!customerName || customerName.length < 3) {
                    alert("Nama pelanggan wajib diisi untuk metode pembayaran Piutang!");
                    return;
                }
                paymentAmount = 0; // Untuk piutang, tidak ada pembayaran cash
            } 
            // VALIDASI untuk metode pembayaran LAINNYA
            else {
                // Validasi untuk metode pembayaran lain
                if (paymentAmount === 0) {
                    alert("Silakan masukkan jumlah pembayaran!");
                    return;
                }
                if (paymentAmount < totalFinal) {
                    alert("Pembayaran tidak cukup! Kurang Rp " + formatRupiah(totalFinal - paymentAmount));
                    return;
                }
                changeAmount = paymentAmount - totalFinal;
            }

            if (!validateCartBeforeSubmit()) {
                return;
            }
            
            // Close modal
            hideModalSafely('paymentModal');
            
            // Populate hidden form
            let cartInputs = document.getElementById('cartInputs');
            if (!cartInputs) {
                cartInputs = document.createElement('div');
                cartInputs.id = 'cartInputs';
                const paymentForm = document.getElementById('paymentForm');
                if (paymentForm) paymentForm.appendChild(cartInputs);
            }
            if (cartInputs) cartInputs.innerHTML = '';

            cart.forEach(function(item, index) {
                let product = dataBarang.find(function(p) { return p.kode === item.kode; });
                if (product) {
                    let cartItem = {
                        id: product.id,
                        quantity: item.qty,
                        name: item.nama,
                        price: item.harga,
                        is_manual_price: !!item.is_manual_price,
                        subtotal: getItemSubtotal(item),
                        satuan: item.satuan,
                        ps_id: item.ps_id,
                        konversi: item.konversi || 1,
                        harga_beli: item.harga_beli || 0,
                        diskon_type: item.diskon_type || 'rp',
                        diskon_value: item.diskon_value || 0,
                        diskon: getItemDiscountAmount(item)
                    };
                    let input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'cart[]';
                    input.value = JSON.stringify(cartItem);
                    cartInputs.appendChild(input);
                }
            });
            
            document.getElementById('customerNameInput').value = customerName;
            const customerPhone = (document.getElementById('modalCustomerPhone') ? document.getElementById('modalCustomerPhone').value.trim() : '');
            if (document.getElementById('customerPhoneInput')) {
                document.getElementById('customerPhoneInput').value = customerPhone;
            }
            if (document.getElementById('customerIdInput')) {
                document.getElementById('customerIdInput').value = window.activeCustomer ? (window.activeCustomer.id || '') : '';
            }
            if (document.getElementById('customerLevelIdInput')) {
                document.getElementById('customerLevelIdInput').value = window.activeCustomer ? (window.activeCustomer.level_id || '') : '';
            }
            if (document.getElementById('customerLevelNameInput')) {
                document.getElementById('customerLevelNameInput').value = window.activeCustomer ? (window.activeCustomer.level_nama || '') : '';
            }
            document.getElementById('paymentInput').value = paymentAmount;
            document.getElementById('changeInput').value = changeAmount;
            document.getElementById('paymentMethodInput').value = paymentMethod;
            document.getElementById('roundingAmountInput').value = totals.rounding_amount;
            document.getElementById('totalRawInput').value = totals.total_raw;
            document.getElementById('biayaOngkirInput').value = biayaOngkir;

            const grossSubtotal = getCartGrossSubtotal();
            const txDiscountAmount = getTransactionDiscountAmount(grossSubtotal);
            const txDiscType = (window.transactionDiscount && window.transactionDiscount.type) || 'rp';
            const txDiscValue = (window.transactionDiscount && window.transactionDiscount.value) || 0;

            const grossSubtotalInput = document.getElementById('grossSubtotalInput');
            if (grossSubtotalInput) grossSubtotalInput.value = grossSubtotal;

            const diskonTransaksiInput = document.getElementById('diskonTransaksiInput');
            if (diskonTransaksiInput) diskonTransaksiInput.value = txDiscountAmount;

            const diskonTransaksiTypeInput = document.getElementById('diskonTransaksiTypeInput');
            if (diskonTransaksiTypeInput) diskonTransaksiTypeInput.value = txDiscType;

            const diskonTransaksiValueInput = document.getElementById('diskonTransaksiValueInput');
            if (diskonTransaksiValueInput) diskonTransaksiValueInput.value = txDiscValue;
            
            // Set split payment fields if split method is selected
            if (paymentMethod === 'split') {
                document.getElementById('splitCashInput').value = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('splitCashAmount').value) : (parseInt(document.getElementById('splitCashAmount').value) || 0);
                document.getElementById('splitNonTunaiInput').value = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('splitNonTunaiAmount').value) : (parseInt(document.getElementById('splitNonTunaiAmount').value) || 0);
                document.getElementById('splitMethodInput').value = document.getElementById('splitNonTunaiMethod').value;
            }
            
            // Submit form via AJAX to handle JSON responses
            const submittedTotalRaw = Number(totalFinal) || parseInt(document.getElementById('totalRawInput')?.value || 0, 10);
            const submittedMethod = document.getElementById('paymentMethodInput')?.value || 'cash';
            const submittedCustName = document.getElementById('customerNameInput')?.value || 'Umum';
            const submittedItemCount = Array.isArray(cart) ? cart.length : 0;
            const clientTxInput = document.getElementById('clientTxIdInput');
            if (clientTxInput && window.POSOfflineQueue) {
                clientTxInput.value = window.POSOfflineQueue.generateClientTxId();
            }
            const paymentFormEl = document.getElementById('paymentForm');
            let formData = new FormData(paymentFormEl);

            async function handleOfflineQueueFallback() {
                if (!window.POSOfflineQueue || !paymentFormEl) return false;
                const cartItemsForOffline = Array.isArray(cart) ? cart.map(function(it) {
                    const bMatch = Array.isArray(dataBarang) ? dataBarang.find(function(b) { return b.kode === it.kode; }) : null;
                    const pid = Number(it.produk_id || it.id || (bMatch ? bMatch.id : 0));
                    const konv = Number(it.konversi || 1);
                    const q = Number(it.qty || 1);
                    return {
                        produk_id: pid,
                        kode: it.kode || '',
                        nama: it.nama || '',
                        qty: q,
                        konversi: konv,
                        qty_base: q * konv,
                        satuan: it.satuan || ''
                    };
                }) : [];

                let quotaWarning = false;
                if (typeof window.POSOfflineQueue.validateOfflineCheckout === 'function') {
                    const chk = window.POSOfflineQueue.validateOfflineCheckout(cartItemsForOffline, submittedTotalRaw);
                    if (!chk.ok) {
                        alert(chk.message, { tone: 'danger', title: 'Batas / Stok Offline' });
                        return false;
                    }
                    quotaWarning = !!(chk.quota && chk.quota.nearLimit);
                }

                const queued = await window.POSOfflineQueue.enqueueFromForm(paymentFormEl, {
                    total: submittedTotalRaw,
                    customerName: submittedCustName,
                    method: submittedMethod,
                    itemCount: submittedItemCount,
                    cartItems: cartItemsForOffline
                });
                if (!queued) return false;

                if (Array.isArray(dataBarang)) {
                    cartItemsForOffline.forEach(function(ci) {
                        if (ci.produk_id > 0) {
                            const b = dataBarang.find(function(x) { return Number(x.id) === ci.produk_id; });
                            if (b) b.stok = Math.max(0, Number(b.stok || 0) - ci.qty_base);
                        }
                    });
                }

                if (typeof closeMobilePaymentScreen === 'function') {
                    closeMobilePaymentScreen();
                }
                cart = [];
                window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
                const manualDiscVal = document.getElementById('manualDiscountValue');
                if (manualDiscVal) manualDiscVal.value = '';
                clearCartStorage();
                const defLevel = window.DEFAULT_CUSTOMER_LEVEL || { id: 1, nama: 'Eceran', kode: 'ECERAN' };
                applyCustomerState({
                    id: null,
                    nama: 'Umum',
                    telepon: '',
                    level_id: defLevel.id,
                    level_nama: defLevel.nama || defLevel.nama_level || 'Eceran',
                    level_kode: defLevel.kode || defLevel.kode_level || 'ECERAN'
                });
                resetPaymentInputsToDefault();
                renderCart();
                let offlineNotice = 'DISIMPAN SECARA LOKAL (BELUM MASUK SERVER) — ID: ' + queued.clientTxId + '. Akan otomatis disinkronkan saat koneksi online kembali.';
                if (quotaWarning) {
                    offlineNotice += ' (Perhatian: Kuota transaksi offline hampir mencapai batas!)';
                }
                if (typeof showPosToast === 'function') {
                    showPosToast(offlineNotice, 'warning');
                } else {
                    alert(offlineNotice, { tone: 'warning', title: 'Mode Offline: Antrean Lokal' });
                }
                return true;
            }

            if (typeof navigator !== 'undefined' && !navigator.onLine) {
                handleOfflineQueueFallback();
                return;
            }
            
            fetch('process_sale.php', {
                method: 'POST',
                body: formData
            })
            .then(function(response) {
                if (!response.ok && (response.status >= 500 || response.status === 503 || response.status === 0)) {
                    const offlineErr = new Error('Server offline atau tidak terjangkau (HTTP ' + response.status + ').');
                    offlineErr.isNetworkOrOffline = true;
                    throw offlineErr;
                }
                return response.text().then(function(text) {
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('Invalid JSON response from process_sale.php:', text);
                        const parseErr = new Error('Gagal memproses pembayaran: Respon server bukan JSON valid.');
                        parseErr.isNetworkOrOffline = (typeof navigator !== 'undefined' && !navigator.onLine);
                        throw parseErr;
                    }
                });
            })
            .then(function(data) {
                if (data.success === true) {
                    // Close mobile payment overlay if open
                    if (typeof closeMobilePaymentScreen === 'function') {
                        closeMobilePaymentScreen();
                    }

                    // Success - CLEAR CART IMMEDIATELY
                    cart = [];
                    window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
                    const manualDiscVal = document.getElementById('manualDiscountValue');
                    if (manualDiscVal) manualDiscVal.value = '';
                    clearCartStorage();
                    const defLevel = window.DEFAULT_CUSTOMER_LEVEL || { id: 1, nama: 'Eceran', kode: 'ECERAN' };
                    applyCustomerState({
                        id: null,
                        nama: 'Umum',
                        telepon: '',
                        level_id: defLevel.id,
                        level_nama: defLevel.nama || defLevel.nama_level || 'Eceran',
                        level_kode: defLevel.kode || defLevel.kode_level || 'ECERAN'
                    });
                    resetPaymentInputsToDefault();
                    renderCart();
                    
                    // Update modal content
                    document.getElementById('receiptNumberDisplay').innerText = data.receipt_number || '-';
                    window.__lastReceiptNumber = data.receipt_number || '';

                    const successTotalEl = document.getElementById('successTotalAmountDisplay');
                    const successStatusEl = document.getElementById('successStatusBadge');
                    const finalAmt = parseInt(data.total || submittedTotalRaw || 0, 10);
                    if (successTotalEl) {
                        successTotalEl.innerText = 'Rp ' + formatRupiah(finalAmt);
                    }
                    if (successStatusEl) {
                        const m = (data.payment_method || submittedMethod || 'cash').toLowerCase();
                        if (m === 'piutang') {
                            successStatusEl.className = 'badge bg-warning-subtle text-dark border border-warning rounded-pill px-3 py-1';
                            successStatusEl.innerText = 'Piutang / Kasbon';
                        } else {
                            const labelMap = { cash: 'Lunas (Tunai)', transfer: 'Lunas (Transfer/QRIS)', debit: 'Lunas (Debit)', credit: 'Lunas (Kredit)', split: 'Lunas (Split)' };
                            successStatusEl.className = 'badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1';
                            successStatusEl.innerText = labelMap[m] || 'Lunas';
                        }
                    }
                    
                    // Show/hide change display based on payment method
                    const changeContainer = document.getElementById('changeDisplayContainer');
                    const changeAmount = document.getElementById('changeDisplayAmount');
                    
                    if ((data.payment_method === 'cash' || data.payment_method === 'split') && data.change > 0) {
                        changeAmount.innerText = 'Rp ' + formatRupiah(data.change);
                        changeContainer.style.display = 'block';
                    } else {
                        changeContainer.style.display = 'none';
                    }

                    if (submitMode === 'wa') {
                        window.__salesAutoPrintPending = false;
                    } else {
                        // Auto print langsung dipicu secara otomatis jika mode print
                        window.__salesAutoPrintPending = true;
                    }

                    // Show success modal safely after backdrop clean
                    setTimeout(function() {
                        forceCleanModalBackdrops();
                        let successModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('successTransactionModal'));
                        setupSuccessModalKeyboard();
                        successModal.show();
                        
                        if (submitMode === 'wa') {
                            setTimeout(function() {
                                openWhatsAppModal(data.receipt_number);
                            }, 350);
                        } else {
                            // Langsung jalankan auto print dengan nomor struk
                            autoPrintReceipt(false, data.receipt_number);
                        }
                    }, 250);
                } else {
                    // Tampilkan pesan error dari backend secara aman
                    const errMsg = data.message || 'Terjadi kesalahan saat memproses transaksi. Silakan coba lagi.';
                    const priceErrorElem = document.getElementById('priceErrorMessageSales');
                    const priceModalElem = document.getElementById('priceErrorModalSales');

                    if (priceErrorElem && priceModalElem) {
                        priceErrorElem.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>' + errMsg;
                        const priceErrorModal = bootstrap.Modal.getOrCreateInstance(priceModalElem);
                        priceErrorModal.show();
                    } else {
                        alert(errMsg, { tone: 'error', title: 'Transaksi Dibatalkan' });
                    }
                }
            })
            .catch(async function(error) {
                console.error('Error:', error);
                const isNetworkErr = (error && (error.isNetworkOrOffline || error.name === 'TypeError' || /Failed to fetch|NetworkError/i.test(error.message || '')));
                if ((typeof navigator !== 'undefined' && !navigator.onLine) || isNetworkErr) {
                    if (typeof handleOfflineQueueFallback === 'function' && await handleOfflineQueueFallback()) {
                        return;
                    }
                }
                alert(error.message || 'Terjadi kesalahan saat memproses transaksi. Silakan coba lagi.', { tone: 'error', title: 'Terjadi Kesalahan' });
            });
        }

        function updateSalesPrintBadge(state, text) {
            const badge = document.getElementById('salesPrintStatusBadge');
            if (!badge) return;
            badge.style.display = 'block';
            if (state === 'printing') {
                badge.className = 'mt-2 small alert alert-info py-1 px-2 mb-0';
                badge.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> ' + escapeHtml(text || 'Sedang mengirim ke printer...');
            } else if (state === 'success') {
                badge.className = 'mt-2 small alert alert-success py-1 px-2 mb-0';
                badge.innerHTML = '<i class="fas fa-check-circle me-1"></i> ' + escapeHtml(text || 'Struk tercetak otomatis.');
            } else if (state === 'manual') {
                badge.className = 'mt-2 small alert alert-secondary py-1 px-2 mb-0';
                badge.innerHTML = '<i class="fas fa-print me-1"></i> ' + escapeHtml(text || 'Mode manual aktif. Klik Cetak Ulang bila diperlukan.');
            } else {
                badge.className = 'mt-2 small alert alert-warning py-1 px-2 mb-0';
                badge.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> ' + escapeHtml(text || 'Gagal cetak otomatis. Transaksi tetap tersimpan.');
            }
        }

        function autoPrintReceipt(isManualRetry, receiptNumber) {
            console.log('[autoPrintReceipt] Function called. Manual retry:', !!isManualRetry, 'Receipt:', receiptNumber);

            if (window.__salesAutoPrintLock === true && !isManualRetry) {
                console.log('[autoPrintReceipt] Skip duplicate call (lock active)');
                return;
            }
            window.__salesAutoPrintLock = true;

            const targetReceipt = receiptNumber || window.__lastReceiptNumber || '';
            const printCfg = window.POS_PRINT_CONFIG || { print_mode: 'auto', print_after_sale: true, android_print_strategy: 'server_bridge' };

            // Jika mode manual dan bukan retry tombol Cetak Ulang, jangan cetak otomatis
            if (!isManualRetry && (printCfg.print_mode === 'manual' || printCfg.print_after_sale === false)) {
                updateSalesPrintBadge('manual', 'Cetak otomatis dinonaktifkan. Klik "Cetak Ulang" jika butuh struk.');
                window.__salesAutoPrintLock = false;
                return;
            }

            // Refresh preview DOM di background (tanpa membuka dialog window.print())
            if (targetReceipt) {
                fetch('sales.php?get_receipt=1&_t=' + Date.now() + '&nomor_struk=' + encodeURIComponent(targetReceipt))
                    .then(function(r) { return r.ok ? r.text() : ''; })
                    .then(function(html) {
                        if (!html) return;
                        const previewContent = document.getElementById('previewReceiptContent');
                        if (previewContent) previewContent.innerHTML = html;
                    }).catch(function() {});
            }

            // Manual fallback lewat browser hanya jika user eksplisit pilih mode manual/browser_fallback dan menekan tombol cetak
            if (isManualRetry && printCfg.print_mode === 'manual' && printCfg.android_print_strategy === 'browser_fallback' && typeof window.PrintServiceClient !== 'undefined') {
                fetch('sales.php?get_receipt=1&_t=' + Date.now() + (targetReceipt ? '&nomor_struk=' + encodeURIComponent(targetReceipt) : ''))
                    .then(function(r) { return r.text(); })
                    .then(function(html) {
                        openPrintPreview(html, 'Cetak Struk');
                        updateSalesPrintBadge('manual', 'Dialog cetak manual dibuka.');
                    })
                    .finally(function() {
                        setTimeout(function() { window.__salesAutoPrintLock = false; }, 600);
                    });
                return;
            }

            if (typeof window.PrintServiceClient !== 'undefined' && targetReceipt) {
                const execFn = (typeof window.PrintServiceClient.printDocument === 'function')
                    ? function() {
                        return window.PrintServiceClient.printDocument({
                            docType: isManualRetry ? 'reprint' : 'receipt',
                            docRef: targetReceipt,
                            confirmUncertain: !!isManualRetry,
                            preflight: true,
                            triggerButton: isManualRetry ? document.querySelector('#previewReceiptModal button[onclick*="printReceiptFromModal"], button[onclick*="autoPrintReceipt(true)"]') : null
                        });
                    }
                    : function() {
                        return window.PrintServiceClient.printReceiptJob(targetReceipt, {
                            jobType: isManualRetry ? 'reprint' : 'receipt'
                        });
                    };

                updateSalesPrintBadge('printing', 'Mengirim struk ' + targetReceipt + ' ke printer...');
                execFn().then(function(res) {
                    if (res && res.duplicate_blocked) {
                        return;
                    }
                    if (res && res.success) {
                        updateSalesPrintBadge('success', res.message || 'Struk tercetak otomatis tanpa dialog.');
                    } else if (res && (res.uncertain || res.status === 'uncertain')) {
                        const uncTxt = res.error || 'Koneksi Bluetooth terputus saat kirim data. Periksa kertas struk fisik sebelum Cetak Ulang Manual.';
                        updateSalesPrintBadge('error', '⚠️ Status cetak belum pasti: ' + uncTxt);
                    } else {
                        const errTxt = (res && res.error) ? res.error : 'Printer sedang offline atau tidak ditemukan.';
                        updateSalesPrintBadge('error', errTxt + ' Klik Cetak Ulang untuk mencoba lagi.');
                    }
                }).catch(function(err) {
                    updateSalesPrintBadge('error', (err && err.message ? err.message : 'Gagal menghubungi Print Service.') + ' Transaksi aman tersimpan.');
                }).finally(function() {
                    setTimeout(function() {
                        window.__salesAutoPrintLock = false;
                    }, 800);
                });
                return;
            }

            window.__salesAutoPrintLock = false;
            updateSalesPrintBadge('error', 'Print Service belum siap.');
        }
        
        function setupSuccessModalKeyboard() {
            // Setup keyboard shortcuts untuk success modal
            const successModalEl = document.getElementById('successTransactionModal');
            if (!successModalEl) return;
            
            // Remove old listeners jika ada
            successModalEl.removeEventListener('keydown', handleSuccessModalKeyboard);
            successModalEl.removeEventListener('shown.bs.modal', handleSuccessModalShown);
            
            // Add new listener
            successModalEl.addEventListener('keydown', handleSuccessModalKeyboard);
            successModalEl.addEventListener('shown.bs.modal', handleSuccessModalShown);
        }

        function handleSuccessModalShown() {
            if (window.__salesAutoPrintPending === true) {
                window.__salesAutoPrintPending = false;
                console.log('[AUTO PRINT] Success modal shown, ensure autoPrintReceipt runs');
                autoPrintReceipt(false);
            }
        }
        
        function handleSuccessModalKeyboard(event) {
            // Enter atau Esc = trigger tombol Transaksi Baru
            if (event.key === 'Enter' || event.key === 'Escape') {
                event.preventDefault();
                continueNewTransaction();
            }
        }

        function continueNewTransaction() {
            console.log('[continueNewTransaction] Closing modal and starting new transaction...');
            
            // Bersihkan sisa tampilan struk cetak
            const autoPrintContainer = document.getElementById('autoPrintReceiptContainer');
            if (autoPrintContainer) {
                autoPrintContainer.innerHTML = '';
                autoPrintContainer.style.display = 'none';
            }

            // Close modals safely
            hideModalSafely('successTransactionModal');
            hideModalSafely('waReceiptModal');
            hideModalSafely('previewReceiptModal');
            hideModalSafely('pilihJenisStrukModal');
            forceCleanModalBackdrops();
            
            // Cart sudah di-clear saat transaksi sukses, pastikan form bayar dan session ikut bersih
            resetPaymentInputsToDefault();
            // Clear session
            fetch('sales.php?clear_session=1')
                .then(function() {
                    console.log('✓ Session cleared, ready for new transaction');
                    forceCleanModalBackdrops();
                    const desktopCustomerLabel = document.getElementById('kpDesktopCustomerName');
                    if (desktopCustomerLabel) desktopCustomerLabel.innerText = 'Umum';
                    const hiddenCustInput = document.getElementById('customerNameInput');
                    if (hiddenCustInput) hiddenCustInput.value = '';
                    const modalCustInput = document.getElementById('modalCustomerName');
                    if (modalCustInput) modalCustInput.value = '';
                    const phoneInput = document.getElementById('modalCustomerPhone');
                    if (phoneInput) phoneInput.value = '';
                    // Focus kembali ke pencarian produk (desktop only)
                    if (!isMobileDevice()) {
                        setTimeout(function() {
                            const searchInput = document.getElementById('product_search');
                            if (searchInput) {
                                searchInput.focus();
                                searchInput.select();
                            }
                        }, 100);
                    }
                })
                .catch(function(err) {
                    console.error('Error clearing session:', err);
                });
        }

        function closePreviewModal() {
            // Bersihkan sisa tampilan struk cetak
            const autoPrintContainer = document.getElementById('autoPrintReceiptContainer');
            if (autoPrintContainer) {
                autoPrintContainer.innerHTML = '';
                autoPrintContainer.style.display = 'none';
            }

            // Close preview modal
            hideModalSafely('previewReceiptModal');
            hideModalSafely('waReceiptModal');
            hideModalSafely('pilihJenisStrukModal');
            forceCleanModalBackdrops();
            
            // Clear cart
            cart = [];
            renderCart();
            clearCartStorage();
            
            // Clear session
            fetch('sales.php?clear_session=1')
                .then(function() {
                    console.log('✓ Preview closed, cart cleared');
                    forceCleanModalBackdrops();
                    // Focus kembali ke pencarian produk (desktop only)
                    if (!isMobileDevice()) {
                        setTimeout(function() {
                            const searchInput = document.getElementById('product_search');
                            if (searchInput) {
                                searchInput.focus();
                                searchInput.select();
                            }
                        }, 100);
                    }
                });
        }

        function previewLastTransaction(receiptNumber) {
            // Close success modal safely
            hideModalSafely('successTransactionModal');
            
            let targetReceipt = receiptNumber || window.__lastReceiptNumber || '';
            let url = 'sales.php?get_receipt=1';
            if (targetReceipt) {
                url += '&nomor_struk=' + encodeURIComponent(targetReceipt);
            }
            window.__lastReceiptNumber = targetReceipt;
            
            // Load receipt content to modal
            fetch(url)
                .then(function(response) { return response.text(); })
                .then(function(html) {
                    const contentEl = document.getElementById('previewReceiptContent');
                    if (contentEl) contentEl.innerHTML = html;
                    
                    if (!window.__lastReceiptNumber) {
                        const noMatch = html.match(/No:\s*([A-Za-z0-9\-]+)/);
                        if (noMatch) window.__lastReceiptNumber = noMatch[1];
                    }
                    
                    // Show preview modal
                    let previewModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('previewReceiptModal'));
                    previewModal.show();
                })
                .catch(function(error) {
                    console.error('Error loading receipt:', error);
                    alert('Gagal memuat struk. Silakan coba lagi.');
                });
        }

        function closePreviewReceiptModal() {
            hideModalSafely('pilihJenisStrukModal');
            if (typeof closePreviewModal === 'function') {
                closePreviewModal();
            } else {
                hideModalSafely('previewReceiptModal');
                forceCleanModalBackdrops();
            }
        }

        function renderElementToCanvas(element, options) {
            options = options || {};
            const targetWidth = options.width || 360; // Lebar thermal standar 58mm (kompak & tajam)
            const scale = options.scale || 2.5; // Skala 2.5x untuk kualitas retina di HP / WhatsApp
            const bg = options.backgroundColor || '#ffffff';

            return new Promise(function(resolve, reject) {
                if (!element) {
                    return reject(new Error('Konten struk tidak ditemukan.'));
                }

                // Ambil string HTML dari elemen atau input
                let html = '';
                if (typeof element === 'string') {
                    html = element;
                } else if (element.innerHTML) {
                    html = element.innerHTML;
                } else if (element.outerHTML) {
                    html = element.outerHTML;
                }

                if (!html || !html.trim()) {
                    return reject(new Error('Konten struk kosong.'));
                }

                // Buat wrapper virtual tepat 360px di (0,0) di bawah halaman (z-index -99999)
                // PENTING: Jangan gunakan visibility: hidden atau left: -9999px karena html2canvas akan melewatkan elemen tersebut
                const wrapper = document.createElement('div');
                wrapper.className = 'thermal-slip-canvas-wrapper';
                wrapper.style.cssText = 'position:fixed;left:0;top:0;width:' + targetWidth + 'px;max-width:' + targetWidth + 'px;min-width:' + targetWidth + 'px;background:#ffffff;padding:14px 12px;box-sizing:border-box;font-family:"Courier New",Courier,monospace;line-height:1.25;color:#000000;z-index:-99999;opacity:1;visibility:visible;pointer-events:none;';
                wrapper.innerHTML = html;

                // Normalisasi setiap container struk di dalamnya agar pas 100% dan terlihat oleh canvas
                wrapper.querySelectorAll('*').forEach(function(el) {
                    el.style.visibility = 'visible';
                });

                wrapper.querySelectorAll('.receipt-paper-box, .receipt-container').forEach(function(box) {
                    box.style.cssText = 'width:100% !important;max-width:100% !important;box-sizing:border-box !important;padding:0 !important;margin:0 auto !important;background:#ffffff !important;border:none !important;box-shadow:none !important;color:#000000 !important;visibility:visible !important;display:block !important;';
                });

                wrapper.querySelectorAll('.receipt-cutter-feed').forEach(function(el) {
                    el.style.cssText = 'display:none !important;height:0 !important;min-height:0 !important;line-height:0 !important;margin:0 !important;padding:0 !important;';
                });

                wrapper.querySelectorAll('table').forEach(function(tbl) {
                    tbl.style.cssText = 'width:100% !important;max-width:100% !important;border-collapse:collapse !important;box-sizing:border-box !important;background:transparent !important;margin:0 !important;color:#000000 !important;visibility:visible !important;display:table !important;';
                });

                document.body.appendChild(wrapper);

                function cleanup() {
                    try {
                        if (wrapper && wrapper.parentNode) {
                            wrapper.parentNode.removeChild(wrapper);
                        }
                    } catch(e) {}
                }

                setTimeout(function() {
                    const actualHeight = Math.max(wrapper.scrollHeight || 0, wrapper.offsetHeight || 0, 300);
                    const h2c = window.__h2c_orig || window.html2canvas;

                    if (typeof h2c === 'function') {
                        h2c(wrapper, {
                            scale: scale,
                            width: targetWidth,
                            height: actualHeight,
                            windowWidth: targetWidth,
                            windowHeight: actualHeight,
                            x: 0,
                            y: 0,
                            scrollX: 0,
                            scrollY: 0,
                            backgroundColor: bg,
                            useCORS: true,
                            logging: false
                        }).then(function(canvas) {
                            cleanup();
                            if (!canvas || canvas.width === 0 || canvas.height === 0) {
                                reject(new Error('Canvas struk kosong.'));
                            } else {
                                resolve(canvas);
                            }
                        }).catch(function(err) {
                            cleanup();
                            reject(err);
                        });
                        return;
                    }

                    // Prioritas 2: Gunakan html2pdf bundle
                    if (typeof window.html2pdf === 'function') {
                        try {
                            var worker = html2pdf().set({
                                margin: 0,
                                jsPDF: { unit: 'pt', format: [targetWidth, actualHeight], orientation: 'portrait' },
                                html2canvas: {
                                    scale: scale,
                                    width: targetWidth,
                                    height: actualHeight,
                                    backgroundColor: bg,
                                    useCORS: true,
                                    logging: false
                                }
                            }).from(wrapper).toCanvas();

                            if (worker && typeof worker.get === 'function') {
                                return worker.get('canvas').then(function(canvas) {
                                    cleanup();
                                    if (canvas && canvas.width > 0 && canvas.height > 0) {
                                        resolve(canvas);
                                    } else {
                                        reject(new Error('Gagal merender gambar struk dari modul pdf/canvas.'));
                                    }
                                }).catch(function(err) {
                                    cleanup();
                                    reject(err);
                                });
                            }
                        } catch (e) {
                            cleanup();
                            console.error('[renderElementToCanvas] html2pdf error:', e);
                            return reject(e);
                        }
                    }

                    cleanup();
                    reject(new Error('Pustaka pembuat gambar struk belum dimuat. Silakan muat ulang halaman.'));
                }, 80);
            });
        }

        function canvasToBlobPromise(canvas) {
            return new Promise(function(resolve) {
                if (!canvas) return resolve(null);
                if (typeof canvas.toBlob === 'function') {
                    canvas.toBlob(function(blob) {
                        if (blob) return resolve(blob);
                        resolve(canvasDataUrlToBlob(canvas));
                    }, 'image/png');
                } else {
                    resolve(canvasDataUrlToBlob(canvas));
                }
            });
        }

        function canvasDataUrlToBlob(canvas) {
            try {
                const dataUrl = canvas.toDataURL('image/png');
                const parts = dataUrl.split(',');
                const byteString = atob(parts[1]);
                const mimeString = parts[0].split(':')[1].split(';')[0];
                const ab = new ArrayBuffer(byteString.length);
                const ia = new Uint8Array(ab);
                for (let i = 0; i < byteString.length; i++) {
                    ia[i] = byteString.charCodeAt(i);
                }
                return new Blob([ab], { type: mimeString });
            } catch(e) {
                return null;
            }
        }

        function downloadPreviewReceipt() {
            const captureEl = document.querySelector('#previewReceiptContent .receipt-paper-box') || 
                              document.getElementById('previewReceiptContent');
            if (!captureEl) {
                alert('Konten struk tidak ditemukan!');
                return;
            }

            const downloadBtn = document.querySelector('#previewReceiptModal [onclick="downloadPreviewReceipt()"]');
            const origHtml = downloadBtn ? downloadBtn.innerHTML : '';
            if (downloadBtn) {
                downloadBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengunduh...';
                downloadBtn.disabled = true;
            }

            const receiptNo = window.__lastReceiptNumber || ('Struk_' + Date.now());

            renderElementToCanvas(captureEl, {
                width: 360,
                scale: 2.5,
                backgroundColor: '#ffffff'
            }).then(function(canvas) {
                if (downloadBtn) {
                    downloadBtn.innerHTML = origHtml;
                    downloadBtn.disabled = false;
                }
                return canvasToBlobPromise(canvas).then(function(blob) {
                    if (!blob) {
                        alert('Gagal membuat gambar struk!');
                        return;
                    }
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = 'Struk-' + receiptNo + '.png';
                    document.body.appendChild(a);
                    a.click();
                    setTimeout(function() {
                        document.body.removeChild(a);
                        URL.revokeObjectURL(url);
                    }, 300);
                });
            }).catch(function(err) {
                if (downloadBtn) {
                    downloadBtn.innerHTML = origHtml;
                    downloadBtn.disabled = false;
                }
                console.error('Error downloading receipt:', err);
                alert('Gagal mendownload struk: ' + (err.message || 'Error'));
            });
        }

        function openPilihJenisStrukModal() {
            executeShareStruk();
        }

        async function executeShareStruk() {
            const receiptNo = window.__lastReceiptNumber || '';

            const btn = document.getElementById('btnShareReceiptPhoto');
            const origBtnText = btn ? btn.innerHTML : '';
            if (btn) {
                btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                btn.disabled = true;
            }

            function resetBtn() {
                if (btn) {
                    btn.innerHTML = origBtnText;
                    btn.disabled = false;
                }
            }

            // Hanya bagikan foto struk (tanpa link / URL)
            const captureEl = document.querySelector('#previewReceiptContent .receipt-paper-box') || 
                              document.getElementById('previewReceiptContent');
            if (!captureEl) {
                alert('Konten struk tidak ditemukan!');
                resetBtn();
                return;
            }

            try {
                const canvas = await renderElementToCanvas(captureEl, {
                    width: 360,
                    scale: 2.5,
                    backgroundColor: '#ffffff'
                });

                const blob = await canvasToBlobPromise(canvas);
                resetBtn();
                if (!blob) {
                    alert('Gagal membuat gambar struk!');
                    return;
                }

                const nowD = new Date();
                const dPad = n => String(n).padStart(2, '0');
                const tglStr = dPad(nowD.getDate()) + '/' + dPad(nowD.getMonth() + 1) + '/' + nowD.getFullYear();
                const tglFile = dPad(nowD.getDate()) + '-' + dPad(nowD.getMonth() + 1) + '-' + nowD.getFullYear();
                const fileName = 'Struk-Penjualan-' + (receiptNo || Date.now()) + '-' + tglFile + '.png';
                const file = new File([blob], fileName, { type: 'image/png' });

                // Mobile Device (Android / iOS): share file gambar saja tanpa URL/link
                if (navigator.canShare && navigator.canShare({ files: [file] })) {
                    try {
                        await navigator.share({
                            title: 'Struk Penjualan ' + (receiptNo || '') + ' (' + tglStr + ')',
                            text: 'Struk Penjualan ' + tglStr,
                            files: [file]
                        });
                        return;
                    } catch (shareErr) {
                        if (shareErr.name === 'AbortError') return;
                    }
                }

                // Fallback desktop: salin gambar & unduh file lalu buka WA tanpa link
                let copied = false;
                if (navigator.clipboard && window.ClipboardItem) {
                    try {
                        await navigator.clipboard.write([
                            new ClipboardItem({ 'image/png': blob })
                        ]);
                        copied = true;
                    } catch (e) {
                        console.log('Clipboard copy failed:', e);
                    }
                }

                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = fileName;
                document.body.appendChild(a);
                a.click();
                setTimeout(function() {
                    document.body.removeChild(a);
                    URL.revokeObjectURL(url);
                }, 200);

                const phoneInput = document.getElementById('modalCustomerPhone');
                const phone = (phoneInput ? phoneInput.value.trim() : '') || (window.__customerPhone || '');
                if (copied) {
                    alert('Gambar struk telah disalin ke clipboard & diunduh! Anda dapat langsung Paste (Ctrl+V) di WhatsApp.');
                }
                if (phone) {
                    let cleanPhone = phone.replace(/[^0-9]/g, '');
                    if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
                    window.open('https://api.whatsapp.com/send?phone=' + cleanPhone, '_blank');
                } else {
                    openWhatsAppModal(receiptNo);
                }
            } catch (canvasErr) {
                resetBtn();
                console.error('Canvas error:', canvasErr);
                alert('Gagal merender gambar struk: ' + (canvasErr.message || 'Error'));
            }
        }

        function printReceiptFromModal() {
            hideModalSafely('previewReceiptModal');
            hideModalSafely('successTransactionModal');
            autoPrintReceipt(true, window.__lastReceiptNumber || '');
        }
        
        function clearCartAfterPrint() {
            // Clear cart, payment inputs, and session
            cart = [];
            resetPaymentInputsToDefault();
            renderCart();
            clearCartStorage();
            forceCleanModalBackdrops();
            fetch('sales.php?clear_session=1').then(function() {
                forceCleanModalBackdrops();
                if (!isMobileDevice()) {
                    const searchInput = document.getElementById('product_search');
                    if (searchInput) {
                        searchInput.focus();
                        searchInput.select();
                    }
                }
            });
        }

        // ============================================================
        // WHATSAPP RECEIPT FUNCTIONS (PHOTO & TEXT)
        // ============================================================
        window.__waReceiptBlob = null;
        window.__waReceiptNumber = '';

        function openWhatsAppModal(receiptNumber) {
            console.log('[openWhatsAppModal] Opening WA modal for receipt:', receiptNumber);
            window.__waReceiptBlob = null;
            window.__waReceiptNumber = receiptNumber || '';
            
            let url = 'sales.php?get_receipt_wa=1';
            let receiptHtmlUrl = 'sales.php?get_receipt=1';
            if (receiptNumber) {
                url += '&nomor_struk=' + encodeURIComponent(receiptNumber);
                receiptHtmlUrl += '&nomor_struk=' + encodeURIComponent(receiptNumber);
            }
            
            const modalPhoneVal = (document.getElementById('modalCustomerPhone') ? document.getElementById('modalCustomerPhone').value.trim() : '');
            if (modalPhoneVal) {
                const waPhoneInput = document.getElementById('waRecipientPhone');
                if (waPhoneInput) waPhoneInput.value = modalPhoneVal;
            }

            const previewEl = document.getElementById('waReceiptMessagePreview');
            if (previewEl) previewEl.value = 'Memuat format struk WhatsApp...';
            
            const imageLoading = document.getElementById('waImageLoading');
            const imageContainer = document.getElementById('waImageContainer');
            const imagePreview = document.getElementById('waReceiptImagePreview');
            if (imageLoading) {
                imageLoading.style.display = 'block';
                imageLoading.innerHTML = '<i class="fas fa-spinner fa-spin fa-2x mb-2 text-success"></i><div class="small fw-semibold">Membuat gambar foto struk...</div>';
            }
            if (imageContainer) imageContainer.style.display = 'none';
            if (imagePreview) {
                imagePreview.src = '';
                imagePreview.style.display = 'none';
            }
            
            const copyAlert = document.getElementById('waCopyAlert');
            if (copyAlert) copyAlert.style.display = 'none';

            // Reset tab ke Foto Struk
            const photoTabBtn = document.getElementById('wa-photo-tab');
            if (photoTabBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                bootstrap.Tab.getOrCreateInstance(photoTabBtn).show();
            }

            // Fetch text receipt
            fetch(url)
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    if (data && data.success) {
                        if (previewEl) previewEl.value = data.message || '';
                        if (data.phone) {
                            const waPhoneInput = document.getElementById('waRecipientPhone');
                            if (waPhoneInput && !waPhoneInput.value) {
                                waPhoneInput.value = data.phone;
                            }
                        }
                        if (data.receipt_number && !window.__waReceiptNumber) {
                            window.__waReceiptNumber = data.receipt_number;
                        }
                    } else if (previewEl) {
                        previewEl.value = 'Gagal memuat teks struk: ' + (data ? data.message : 'Unknown error');
                    }
                })
                .catch(function(err) {
                    console.error('Error fetching WA text receipt:', err);
                });

            // Fetch HTML and render photo to canvas
            fetch(receiptHtmlUrl)
                .then(function(res) { return res.text(); })
                .then(function(html) {
                    if (!html || !html.trim()) {
                        throw new Error('Data struk tidak ditemukan.');
                    }
                    renderReceiptToCanvas(html);
                })
                .catch(function(err) {
                    console.error('Error fetching HTML for WA photo:', err);
                    if (imageLoading) {
                        imageLoading.innerHTML = '<div class="text-danger small p-2"><i class="fas fa-exclamation-circle me-1"></i> Gagal memuat struk: ' + (err.message || 'Koneksi bermasalah') + '</div>';
                    }
                });

            const waModalEl = document.getElementById('waReceiptModal');
            if (waModalEl) {
                const waModal = bootstrap.Modal.getOrCreateInstance(waModalEl);
                waModal.show();
            }
        }

        function ensureWaReceiptBlob() {
            if (window.__waReceiptBlob) return window.__waReceiptBlob;
            const imgPreview = document.getElementById('waReceiptImagePreview');
            if (imgPreview && imgPreview.src && imgPreview.src.startsWith('data:image')) {
                try {
                    const parts = imgPreview.src.split(',');
                    const byteString = atob(parts[1]);
                    const mimeString = parts[0].split(':')[1].split(';')[0];
                    const ab = new ArrayBuffer(byteString.length);
                    const ia = new Uint8Array(ab);
                    for (let i = 0; i < byteString.length; i++) {
                        ia[i] = byteString.charCodeAt(i);
                    }
                    window.__waReceiptBlob = new Blob([ab], { type: mimeString });
                    return window.__waReceiptBlob;
                } catch(e) {
                    console.error('Fallback blob creation error:', e);
                }
            }
            return null;
        }

        function renderReceiptToCanvas(elementOrHtml) {
            const imageLoading = document.getElementById('waImageLoading');
            const imageContainer = document.getElementById('waImageContainer');
            const imagePreview = document.getElementById('waReceiptImagePreview');

            renderElementToCanvas(elementOrHtml, {
                width: 360,
                scale: 2.5,
                backgroundColor: '#ffffff'
            }).then(function(canvas) {
                if (!canvas || !canvas.width || !canvas.height) {
                    throw new Error('Ukuran gambar tidak valid.');
                }

                const dataUrl = canvas.toDataURL('image/png');
                if (!dataUrl || dataUrl === 'data:,' || dataUrl.length < 50) {
                    throw new Error('Data gambar struk kosong.');
                }

                if (imagePreview) {
                    imagePreview.src = dataUrl;
                    imagePreview.style.display = 'inline-block';
                }
                if (imageLoading) imageLoading.style.display = 'none';
                if (imageContainer) imageContainer.style.display = 'block';

                function generateBlobFromDataUrl(url) {
                    try {
                        const parts = url.split(',');
                        const byteString = atob(parts[1]);
                        const mimeString = parts[0].split(':')[1].split(';')[0];
                        const ab = new ArrayBuffer(byteString.length);
                        const ia = new Uint8Array(ab);
                        for (let i = 0; i < byteString.length; i++) {
                            ia[i] = byteString.charCodeAt(i);
                        }
                        return new Blob([ab], { type: mimeString });
                    } catch (e) {
                        return null;
                    }
                }

                if (typeof canvas.toBlob === 'function') {
                    canvas.toBlob(function(blob) {
                        window.__waReceiptBlob = blob || generateBlobFromDataUrl(dataUrl);
                    }, 'image/png');
                } else {
                    window.__waReceiptBlob = generateBlobFromDataUrl(dataUrl);
                }
            }).catch(function(err) {
                console.error('renderReceiptToCanvas error:', err);
                if (imageLoading) {
                    imageLoading.innerHTML = '<div class="text-danger small p-2"><i class="fas fa-exclamation-circle me-1"></i> Gagal membuat gambar struk: ' + (err.message || 'Error rendering') + '</div>';
                }
                if (imageContainer) imageContainer.style.display = 'none';
            });
        }

        function sendWhatsAppReceiptAction() {
            const photoTab = document.getElementById('wa-photo-tab');
            const isPhotoActive = photoTab && photoTab.classList.contains('active');

            if (isPhotoActive) {
                shareOrSendReceiptImage();
            } else {
                sendWhatsAppReceiptDirectly();
            }
        }

        function shareOrSendReceiptImage() {
            const phoneInput = document.getElementById('waRecipientPhone');
            let phone = phoneInput ? phoneInput.value.trim() : '';

            let cleanPhone = phone.replace(/[^0-9]/g, '');
            if (cleanPhone.startsWith('0')) {
                cleanPhone = '62' + cleanPhone.substring(1);
            } else if (cleanPhone.startsWith('8')) {
                cleanPhone = '62' + cleanPhone;
            }

            if (!cleanPhone && !phone) {
                cleanPhone = prompt('Masukkan nomor WhatsApp pelanggan (contoh: 08123456789):', '');
                if (!cleanPhone) return;
                cleanPhone = cleanPhone.replace(/[^0-9]/g, '');
                if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
                if (phoneInput) phoneInput.value = cleanPhone;
            }

            const receiptBlob = ensureWaReceiptBlob();
            if (!receiptBlob) {
                alert('Foto struk sedang diproses, silakan tunggu sesaat lalu coba lagi.');
                return;
            }

            const strukNum = window.__waReceiptNumber || 'Struk';
            const nowD = new Date();
            const dPad = n => String(n).padStart(2, '0');
            const tglStr = dPad(nowD.getDate()) + '/' + dPad(nowD.getMonth() + 1) + '/' + nowD.getFullYear();
            const tglFile = dPad(nowD.getDate()) + '-' + dPad(nowD.getMonth() + 1) + '-' + nowD.getFullYear();
            const file = new File([receiptBlob], 'Struk-Penjualan-' + strukNum + '-' + tglFile + '.png', { type: 'image/png' });

            // Mobile Device (Android/iOS): Web Share API with files opens WhatsApp directly with the photo attached!
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                navigator.share({
                    files: [file],
                    title: 'Struk Penjualan ' + strukNum + ' (' + tglStr + ')',
                    text: 'Struk Penjualan ' + tglStr
                }).catch(function(err) {
                    console.log('User canceled or share failed:', err);
                });
                return;
            }

            // Desktop / Laptop: Copy image to clipboard and open WhatsApp Web with recipient chat
            copyReceiptImageToClipboard(true);

            let waUrl = cleanPhone ? ('https://web.whatsapp.com/send?phone=' + cleanPhone) : 'https://web.whatsapp.com/';
            
            showWaAlert('✓ <b>Foto struk telah disalin otomatis!</b> WhatsApp Web sedang dibuka. Silakan tekan <b>Ctrl + V (Paste)</b> di chat untuk mengirim foto struk.', 'success', 8000);
            
            window.open(waUrl, '_blank');
        }

        function copyReceiptImageToClipboard(silent) {
            const receiptBlob = ensureWaReceiptBlob();
            if (!receiptBlob) {
                if (!silent) alert('Foto struk belum selesai dibuat.');
                return;
            }

            if (navigator.clipboard && window.ClipboardItem) {
                navigator.clipboard.write([
                    new ClipboardItem({ 'image/png': receiptBlob })
                ]).then(function() {
                    if (!silent) {
                        showWaAlert('✓ Foto struk berhasil disalin! Silakan buka WhatsApp lalu tekan Ctrl + V (Paste).', 'success');
                    }
                }).catch(function(err) {
                    console.error('Copy image failed:', err);
                    if (!silent) alert('Browser Anda belum mengizinkan salin gambar otomatis. Silakan gunakan tombol Download.');
                });
            } else {
                if (!silent) alert('Salin gambar otomatis tidak didukung di browser ini. Silakan gunakan tombol Download.');
            }
        }

        function downloadReceiptImage() {
            const receiptBlob = ensureWaReceiptBlob();
            if (!receiptBlob) {
                alert('Foto struk belum selesai dibuat.');
                return;
            }
            const strukNum = window.__waReceiptNumber || 'Struk';
            const a = document.createElement('a');
            a.href = URL.createObjectURL(receiptBlob);
            a.download = 'Struk-' + strukNum + '.png';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            showWaAlert('✓ Foto struk berhasil didownload: ' + a.download, 'success');
        }

        function showWaAlert(message, type, duration) {
            const alertEl = document.getElementById('waCopyAlert');
            const alertText = document.getElementById('waCopyAlertText');
            if (!alertEl || !alertText) return;

            alertEl.className = 'alert alert-' + (type || 'success') + ' py-1 px-2 mt-2 mb-0 text-center';
            alertText.innerHTML = message;
            alertEl.style.display = 'block';

            clearTimeout(window.__waAlertTimeout);
            window.__waAlertTimeout = setTimeout(function() {
                alertEl.style.display = 'none';
            }, duration || 4000);
        }

        function sendWhatsAppReceiptDirectly() {
            const phoneInput = document.getElementById('waRecipientPhone');
            let phone = phoneInput ? phoneInput.value.trim() : '';
            const previewEl = document.getElementById('waReceiptMessagePreview');
            const message = previewEl ? previewEl.value.trim() : '';

            if (!message || message.startsWith('Memuat') || message.startsWith('Gagal')) {
                alert('Teks struk belum siap atau kosong.');
                return;
            }

            if (!phone) {
                phone = prompt('Masukkan nomor WhatsApp pelanggan (contoh: 08123456789):', '');
                if (!phone || !phone.trim()) {
                    alert('Nomor WhatsApp wajib diisi.');
                    return;
                }
                phone = phone.trim();
                if (phoneInput) phoneInput.value = phone;
            }

            // Bersihkan format nomor ke standar internasional (62...)
            phone = phone.replace(/[^0-9]/g, '');
            if (phone.startsWith('0')) {
                phone = '62' + phone.substring(1);
            } else if (phone.startsWith('8')) {
                phone = '62' + phone;
            }

            if (phone.length < 9) {
                alert('Nomor WhatsApp tidak valid (terlalu pendek).');
                return;
            }

            const encodedText = encodeURIComponent(message);
            const waUrl = 'https://api.whatsapp.com/send?phone=' + phone + '&text=' + encodedText;
            window.open(waUrl, '_blank');
        }

        function copyWaReceiptText() {
            const previewEl = document.getElementById('waReceiptMessagePreview');
            if (!previewEl || !previewEl.value) return;

            const textToCopy = previewEl.value;

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(textToCopy).then(function() {
                    showWaAlert('✓ Teks struk berhasil disalin ke clipboard!', 'success');
                }).catch(function() {
                    fallbackCopy(textToCopy);
                });
            } else {
                fallbackCopy(textToCopy);
            }

            function fallbackCopy(text) {
                previewEl.select();
                previewEl.setSelectionRange(0, 99999);
                try {
                    document.execCommand('copy');
                    showWaAlert('✓ Teks struk berhasil disalin ke clipboard!', 'success');
                } catch (e) {
                    alert('Gagal menyalin teks ke clipboard.');
                }
            }
        }

        // Function untuk monitor product data updates
        function setupProductUpdateListener() {
            let lastProductUpdateTime = localStorage.getItem('lastProductUpdateTime') ? parseInt(localStorage.getItem('lastProductUpdateTime')) : 0;
            
            // Setup interval untuk cek update setiap 2 detik
            setInterval(function() {
                try {
                    const updateDataStr = localStorage.getItem('productDataUpdatedAllPages');
                    if (!updateDataStr) return;
                    
                    const updateData = JSON.parse(updateDataStr);
                    const currentUpdateTime = updateData.timestamp || 0;
                    
                    // Jika ada update yang lebih baru, reload data produk
                    if (currentUpdateTime > lastProductUpdateTime) {
                        console.log('Detected product data update:', updateData.message);
                        console.log('Reloading product data...');
                        
                        // Reload data produk dari server
                        $.ajax({
                            url: 'get_products.php',
                            method: 'GET',
                            dataType: 'json',
                            success: function(data) {
                                console.log('Product data reloaded:', data.length, 'products');
                                dataBarang = data;
                                setupAutocomplete();
                                
                                // Update last update time
                                localStorage.setItem('lastProductUpdateTime', currentUpdateTime.toString());
                                
                                // Show notification toast
                                const toast = document.getElementById('productUpdateToast');
                                if (toast) {
                                    toast.style.display = 'block';
                                    // Auto hide after 4 seconds
                                    setTimeout(function() {
                                        toast.style.display = 'none';
                                    }, 4000);
                                }
                                
                                console.log('%c✓ Data produk telah diperbarui', 'color: green; font-weight: bold;');
                            },
                            error: function(xhr, status, error) {
                                console.error('Failed to reload products:', error);
                            }
                        });
                        
                        lastProductUpdateTime = currentUpdateTime;
                    }
                } catch (e) {
                    console.error('Error checking product updates:', e);
                }
            }, 2000);
        }
    </script>

    <!-- Barcode Scanner Dependencies & Implementation -->
    <script src="../../assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="../../assets/js/barcode-scanner.js?v=20261214"></script>
    <script>
        // ==========================================
        // MOBILE KASIR PINTAR IMPLEMENTATION
        // ==========================================
        let activeMobileCategory = 'Semua';
        let mobileSearchTerm = '';

        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        let catalogViewMode = localStorage.getItem('pos_catalog_view_mode') || (window.innerWidth <= 1024 ? 'grid' : 'list');

        function toggleCatalogViewMode() {
            catalogViewMode = (catalogViewMode === 'list') ? 'grid' : 'list';
            localStorage.setItem('pos_catalog_view_mode', catalogViewMode);
            updateViewToggleIcon();
            renderMobileProductList();
        }

        function updateViewToggleIcon() {
            const icon = document.getElementById('kpViewToggleIcon');
            const btn = document.getElementById('btnKpViewToggle');
            if (!icon) return;
            if (catalogViewMode === 'grid') {
                icon.className = 'fas fa-list';
                if (btn) {
                    btn.title = 'Ubah ke Tampilan List';
                    btn.classList.add('active');
                }
            } else {
                icon.className = 'fas fa-th-large';
                if (btn) {
                    btn.title = 'Ubah ke Tampilan Grid';
                    btn.classList.remove('active');
                }
            }
        }

        function initMobileKasirPintar() {
            updateViewToggleIcon();
            renderMobileCategories();
            renderMobileProductList();
            setupMobileEventListeners();
            if (typeof renderDesktopCartItems === 'function') {
                renderDesktopCartItems();
            }
        }

        function renderMobileCategories() {
            const chipContainer = document.getElementById('kpCategoryChips');
            if (!chipContainer) return;

            const categories = ['Semua'];
            const sourceCats = (window.salesCatalog && Array.isArray(window.salesCatalog.categories) && window.salesCatalog.categories.length > 0)
                ? window.salesCatalog.categories
                : (dataBarang || []).map(function(b) { return (b.kategori_nama || 'Lainnya').trim(); });
            sourceCats.forEach(function(cat) {
                const c = String(cat || '').trim();
                if (c && categories.indexOf(c) === -1) {
                    categories.push(c);
                }
            });

            let html = '';
            categories.forEach(function(cat) {
                const isActive = (cat === activeMobileCategory) ? 'active' : '';
                html += '<button type="button" class="kp-chip ' + isActive + '" data-category="' + escapeHtml(cat) + '">' + escapeHtml(cat) + '</button>';
            });
            chipContainer.innerHTML = html;

            chipContainer.querySelectorAll('.kp-chip').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    chipContainer.querySelectorAll('.kp-chip').forEach(function(c) { c.classList.remove('active'); });
                    this.classList.add('active');
                    activeMobileCategory = this.getAttribute('data-category');
                    overlayActiveCategory = activeMobileCategory;
                    fetchSalesCatalogPage({ reset: true, kategori: activeMobileCategory, q: mobileSearchTerm });
                });
            });
        }

        function renderSalesProductThumb(barang, initials) {
            const rawPhoto = String((barang && (barang.foto || barang.bundle_foto)) || '').trim();
            if (!rawPhoto) {
                return '<span>' + initials + '</span>';
            }
            const cleanRel = rawPhoto.replace(/^\/+/, '');
            return '<img src="../../' + escapeHtml(cleanRel) + '" alt="' + escapeHtml((barang && barang.nama) || '') + '" loading="lazy" decoding="async" style="max-width:100%;max-height:100%;width:100%;height:100%;object-fit:contain;border-radius:inherit;display:block;" onerror="this.style.display=\'none\';if(this.nextElementSibling)this.nextElementSibling.style.display=\'inline\';">'
                + '<span style="display:none;">' + initials + '</span>';
        }

        function getBundleBadgeHtml(barang, compact) {
            if (!barang || parseInt(barang.is_bundle || 0, 10) !== 1) {
                return { badge: '', strike: '', components: '' };
            }
            const normalPrice = parseFloat(barang.bundle_normal_price || 0);
            const bundlePrice = parseFloat(barang.harga_jual || 0);
            const savings = normalPrice > bundlePrice ? Math.round(normalPrice - bundlePrice) : 0;
            const badge = '<span class="badge bg-warning text-dark border border-warning-subtle ' + (compact ? 'ms-1' : 'me-1') + '" style="font-size:9.5px; padding:2px 5px;"><i class="fas fa-box-open me-1"></i>PAKET PROMO</span>' +
                (savings > 0 ? '<span class="badge bg-success-subtle text-success border border-success-subtle ms-1" style="font-size:9.5px; padding:2px 5px;">HEMAT Rp ' + savings.toLocaleString('id-ID') + '</span>' : '');
            const strike = (savings > 0 && !compact)
                ? '<span class="text-muted text-decoration-line-through me-1" style="font-size:10.5px;">Rp ' + normalPrice.toLocaleString('id-ID') + '</span>'
                : '';
            let compsHtml = '';
            if (Array.isArray(barang.bundle_components) && barang.bundle_components.length > 0) {
                const compParts = barang.bundle_components.map(function(c) {
                    const q = parseFloat(c.quantity || 1);
                    const qStr = (q % 1 === 0) ? String(q) : q.toFixed(2);
                    return qStr + ' ' + escapeHtml(c.satuan_nama || c.component_satuan_default || 'pcs') + ' ' + escapeHtml(c.component_nama || '');
                });
                compsHtml = '<div class="text-muted mt-0.5" style="font-size:10px; line-height:1.25;"><i class="fas fa-cubes me-1 text-warning"></i>Isi: ' + compParts.join(' + ') + '</div>';
            }
            return { badge: badge, strike: strike, components: compsHtml };
        }

        function renderMobileProductList() {
            const listContainer = document.getElementById('kpProductList');
            if (!listContainer) return;

            let filtered = (window.salesCatalog && Array.isArray(window.salesCatalog.items)) ? window.salesCatalog.items : (dataBarang || []);

            if (filtered.length === 0 && !window.salesCatalog.isLoading) {
                listContainer.innerHTML = '<div class="text-center py-5 text-muted">' +
                    '<i class="fas fa-box-open fa-3x mb-2 text-secondary" style="opacity: 0.4;"></i>' +
                    '<div class="fw-semibold">Tidak ada produk ditemukan</div>' +
                '</div>';
                return;
            }

            let html = '';
            if (catalogViewMode === 'grid') {
                html = '<div class="kp-product-grid">';
                filtered.forEach(function(barang) {
                    const stok = parseInt(barang.stok || 0);
                    const defaultSatuan = barang.default_satuan || (barang.satuan_list && barang.satuan_list[0]) || {};
                    const konversi = (parseFloat(defaultSatuan.konversi || 1) || 1);
                    const effective_stok = Math.floor(stok / konversi);
                    const harga = parseInt(defaultSatuan.satuan_harga || barang.harga_jual || 0);
                    const formattedHarga = harga.toLocaleString('id-ID');

                    const inCart = cart.find(function(c) { return c.kode === barang.kode; });
                    const inCartQty = inCart ? inCart.qty : 0;

                    const cleanName = (barang.nama || 'PR').trim();
                    const initials = (cleanName.length >= 2) 
                        ? (cleanName.substring(0, 1).toUpperCase() + cleanName.substring(1, 2).toLowerCase())
                        : cleanName.toUpperCase();

                    const isLowStock = (effective_stok <= (window.LOW_STOCK_THRESHOLD || 5));
                    const stockClass = isLowStock ? 'kp-card-stock low-stock' : 'kp-card-stock';
                    const bMeta = getBundleBadgeHtml(barang, true);
                    const hasPhoto = Boolean(String(barang.foto || barang.bundle_foto || '').trim());
                    const thumbBoxStyle = hasPhoto
                        ? 'width:100%;aspect-ratio:1/1;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;overflow:hidden;display:flex;align-items:center;justify-content:center;margin-bottom:8px;'
                        : 'width:100%;aspect-ratio:1/1;border-radius:10px;background:#eef2ff;color:#4338ca;font-size:24px;font-weight:700;overflow:hidden;display:flex;align-items:center;justify-content:center;margin-bottom:8px;';

                    html += '<div class="kp-product-card" onclick="handleMobileProductTap(\'' + escapeHtml(barang.kode) + '\')">' +
                        (inCartQty > 0 ? '<span class="kp-card-badge">' + inCartQty + '</span>' : '') +
                        '<div style="' + thumbBoxStyle + '">' + renderSalesProductThumb(barang, initials) + '</div>' +
                        '<div class="kp-card-details" style="width:100%;">' +
                            '<div class="kp-card-name" title="' + escapeHtml(barang.nama) + '">' + escapeHtml(barang.nama) + bMeta.badge + '</div>' +
                            bMeta.components +
                        '</div>' +
                        '<div class="kp-card-bottom" style="margin-top:auto;padding-top:6px;">' +
                            '<div class="kp-card-price-group" style="display:flex;justify-content:space-between;align-items:center;width:100%;gap:6px;">' +
                                '<span class="kp-card-price">Rp ' + formattedHarga + '</span>' +
                                '<span class="' + stockClass + '" style="margin-left:auto;white-space:nowrap;">Sisa: ' + effective_stok + ' ' + escapeHtml(defaultSatuan.nama_satuan || barang.satuan || 'pcs') + '</span>' +
                            '</div>' +
                        '</div>' +
                    '</div>';
                });
                html += '</div>';
            } else {
                // List View (default)
                filtered.forEach(function(barang) {
                    const stok = parseInt(barang.stok || 0);
                    const defaultSatuan = barang.default_satuan || (barang.satuan_list && barang.satuan_list[0]) || {};
                    const konversi = (parseFloat(defaultSatuan.konversi || 1) || 1);
                    const effective_stok = Math.floor(stok / konversi);
                    const harga = parseInt(defaultSatuan.satuan_harga || barang.harga_jual || 0);
                    const formattedHarga = harga.toLocaleString('id-ID');

                    const inCart = cart.find(function(c) { return c.kode === barang.kode; });
                    const inCartQty = inCart ? inCart.qty : 0;

                    const cleanName = (barang.nama || 'PR').trim();
                    const initials = (cleanName.length >= 2) 
                        ? (cleanName.substring(0, 1).toUpperCase() + cleanName.substring(1, 2).toLowerCase())
                        : cleanName.toUpperCase();

                    const isLowStock = (effective_stok <= (window.LOW_STOCK_THRESHOLD || 5));
                    const stockClass = isLowStock ? 'kp-stock low-stock' : 'kp-stock';
                    const bMeta = getBundleBadgeHtml(barang, true);
                    const hasPhoto = Boolean(String(barang.foto || barang.bundle_foto || '').trim());
                    const avatarStyle = hasPhoto
                        ? 'overflow:hidden;width:54px;height:54px;border-radius:10px;flex-shrink:0;'
                        : 'overflow:hidden;';

                    html += '<div class="kp-product-item" onclick="handleMobileProductTap(\'' + escapeHtml(barang.kode) + '\')">' +
                        '<div class="kp-product-avatar" style="' + avatarStyle + '">' +
                            renderSalesProductThumb(barang, initials) +
                        '</div>' +
                        '<div class="kp-product-info">' +
                            '<div class="kp-product-name" title="' + escapeHtml(barang.nama) + '">' + escapeHtml(barang.nama) + bMeta.badge + '</div>' +
                            bMeta.components +
                            '<div class="kp-product-meta">' +
                                '<span class="' + stockClass + '">Sisa ' + effective_stok + ' ' + escapeHtml(defaultSatuan.nama_satuan || barang.satuan || '') + '</span> • <span class="kp-price">Rp ' + formattedHarga + '</span>' +
                            '</div>' +
                        '</div>' +
                        (inCartQty > 0
                            ? '<div class="kp-product-action"><span class="kp-item-badge">' + inCartQty + '</span></div>'
                            : '') +
                    '</div>';
                });
            }

            listContainer.innerHTML = html + buildCatalogFooterHtml(false);
        }

        async function handleMobileProductTap(kode) {
            const barang = await ensureProductDetailLoaded({ kode: kode });
            if (!barang) return;

            if (navigator.vibrate) {
                try { navigator.vibrate(30); } catch(e) {}
            }

            lastSelectedItem = {
                code: barang.kode,
                name: barang.nama,
                price: barang.harga_jual,
                stok: barang.stok ?? 0
            };

            const searchInput = document.getElementById("product_search");
            if (searchInput) {
                searchInput.value = "";
                searchInput.blur();
            }
            mobileSearchTerm = '';
            const mobileCatSearch = document.getElementById('kpMobileCatalogSearch');
            if (mobileCatSearch) mobileCatSearch.value = '';
            const clearSearchBtn = document.getElementById('btnKpClearSearch');
            if (clearSearchBtn) clearSearchBtn.style.display = 'none';
            const mobileCatClear = document.getElementById('btnKpMobileClearSearch');
            if (mobileCatClear) mobileCatClear.style.display = 'none';
            if (typeof $ !== 'undefined' && $('#product_search').data('ui-autocomplete')) {
                try { $('#product_search').autocomplete('close'); } catch (e) {}
            }

            await tambahBarang();
            renderMobileProductList();
        }

        function updateMobileKasirPintarCart(totals, totalWithOngkir, grossSubtotal, txDiscountAmount, taxSummaryObj) {
            try {
                const s = taxSummaryObj || calculateCartTaxAndTotals();
                const totalQty = cart.reduce(function(acc, item) { return acc + (parseInt(item.qty) || 0); }, 0);
                const bottomBar = document.getElementById('kpBottomBar');
                const totalQtyEl = document.getElementById('kpCartTotalQty');
                const barTotalEl = document.getElementById('kpBarTotal');
                const drawerSubtotal = document.getElementById('mobileDrawerSubtotal');
                const drawerTotal = document.getElementById('mobileDrawerTotal');
                const cartItemCount = document.getElementById('mobileCartItemCount');
                const mobileOngkirInput = document.getElementById('mobileOngkirInput');

                const subtotalDisp = s.gross_before_item_discount > 0 ? s.gross_before_item_discount : s.after_item_discount;
                const currentTxDisc = (typeof txDiscountAmount !== 'undefined') ? txDiscountAmount : s.tx_discount;
                const finalTot = (typeof totalWithOngkir !== 'undefined') ? totalWithOngkir : s.total_with_ongkir;

                if (totalQtyEl) totalQtyEl.innerText = totalQty;
                if (barTotalEl) barTotalEl.innerText = "Rp " + (finalTot || 0).toLocaleString('id-ID');
                if (drawerSubtotal) drawerSubtotal.innerText = "Rp " + subtotalDisp.toLocaleString('id-ID');
                if (drawerTotal) drawerTotal.innerText = "Rp " + (finalTot || 0).toLocaleString('id-ID');
                if (cartItemCount) cartItemCount.innerText = totalQty;

                const mobileRowDiscProd = document.getElementById('mobileRowDiskonProduk');
                const mobileDispDiscProd = document.getElementById('mobileDisplayDiskonProduk');
                if (mobileRowDiscProd && mobileDispDiscProd) {
                    mobileRowDiscProd.classList.toggle('d-none', !(s.item_discount_total > 0));
                    if (s.item_discount_total > 0) {
                        mobileDispDiscProd.innerText = "- Rp " + s.item_discount_total.toLocaleString('id-ID');
                    }
                }

                const mobileRowDiskon = document.getElementById('mobileRowDiskonTransaksi');
                const mobileDisplayDiskon = document.getElementById('mobileDisplayDiskonTransaksi');
                if (mobileRowDiskon && mobileDisplayDiskon) {
                    mobileRowDiskon.classList.toggle('d-none', !(currentTxDisc > 0));
                    if (currentTxDisc > 0) {
                        mobileDisplayDiskon.innerText = "- Rp " + currentTxDisc.toLocaleString('id-ID');
                    }
                }

                const mobileRowDpp = document.getElementById('mobileRowDppPajak');
                const mobileDispDpp = document.getElementById('mobileDisplayDppPajak');
                const mobileRowPjk = document.getElementById('mobileRowPajakPenjualan');
                const mobileLblPjk = document.getElementById('mobileLabelPajakPenjualan');
                const mobileDispPjk = document.getElementById('mobileDisplayPajakPenjualan');
                const showTax = (s.total_pajak > 0);
                if (mobileRowDpp && mobileDispDpp) {
                    mobileRowDpp.classList.toggle('d-none', !showTax);
                    mobileDispDpp.innerText = "Rp " + s.total_dpp.toLocaleString('id-ID');
                }
                if (mobileRowPjk && mobileDispPjk && mobileLblPjk) {
                    mobileRowPjk.classList.toggle('d-none', !showTax);
                    const rTxt = s.tax_rates_summary ? (" (" + s.tax_rates_summary + (s.has_inclusive ? " Incl." : "") + ")") : "";
                    mobileLblPjk.innerText = "Pajak Penjualan" + rTxt + ":";
                    mobileDispPjk.innerText = "Rp " + s.total_pajak.toLocaleString('id-ID');
                }

                const mainOngkirInput = document.getElementById('biayaOngkir');
                if (mobileOngkirInput && mainOngkirInput) {
                    mobileOngkirInput.value = mainOngkirInput.value;
                }

                const btnLanjut = document.getElementById('btnKpLanjut');
                if (btnLanjut) {
                    if (cart.length > 0) {
                        btnLanjut.classList.remove('is-empty');
                    } else {
                        btnLanjut.classList.add('is-empty');
                    }
                }
                const mobileCustChip = document.getElementById('mobileCustomerChipText');
                const deskCustName = document.getElementById('kpDesktopCustomerName');
                if (mobileCustChip && deskCustName) {
                    mobileCustChip.innerText = deskCustName.innerText || 'Umum';
                }
                const mobilePayHdrTotal = document.getElementById('mobilePaymentHeaderTotal');
                if (mobilePayHdrTotal) {
                    mobilePayHdrTotal.innerText = "Rp " + (totalWithOngkir || 0).toLocaleString('id-ID');
                }
            } catch (err) {
                console.error("Error updating cart totals:", err);
            }

            try {
                renderDesktopCartItems();
            } catch (err) {
                console.error("Error in renderDesktopCartItems:", err);
            }

            try {
                renderMobileCartDrawerItems();
            } catch (err) {
                console.error("Error in renderMobileCartDrawerItems:", err);
            }

            try {
                renderMobileProductList();
            } catch (err) {
                console.error("Error in renderMobileProductList:", err);
            }
        }

        function renderDesktopCartItems() {
            const tableBody = document.getElementById('posCartTableBody');
            const emptyState = document.getElementById('cartEmptyState');
            const tableContainer = document.getElementById('cartTableContainer');
            const badgeCount = document.getElementById('posCartItemBadge');
            const legacyContainer = document.getElementById('kpDesktopCartItems');

            const totalQty = (cart || []).reduce(function(sum, item) { return sum + (parseInt(item.qty) || 0); }, 0);
            if (badgeCount) {
                badgeCount.innerText = cart.length > 0 ? (cart.length + ' Item (' + totalQty + ' Pcs)') : '0 Item';
            }

            if (!cart || cart.length === 0) {
                if (emptyState) emptyState.style.display = 'block';
                if (tableContainer) tableContainer.style.display = 'none';
                if (tableBody) tableBody.innerHTML = '';
                if (legacyContainer) {
                    legacyContainer.innerHTML = '<div class="kp-cart-empty-state"><i class="fas fa-shopping-basket fa-3x mb-2 text-secondary" style="opacity: 0.3;"></i><div class="fw-semibold text-dark">Keranjang Masih Kosong</div></div>';
                }
                return;
            }

            if (emptyState) emptyState.style.display = 'none';
            if (tableContainer) tableContainer.style.display = 'block';

            let html = '';
            cart.forEach(function(item, index) {
                const itemSubtotal = getItemSubtotal(item);
                const discountAmount = item.diskon || 0;
                let discountBadge = '';
                if (discountAmount > 0) {
                    discountBadge = '<div class="text-danger small mt-0.5" style="font-size:10px;"><i class="fas fa-tag me-1"></i>Hemat: -Rp ' + discountAmount.toLocaleString('id-ID') + (item.nama_promo ? ' <span class="badge bg-light text-primary border" style="font-size:9.5px;">' + escapeHtml(item.nama_promo) + '</span>' : '') + '</div>';
                }
                const konversi = (parseFloat(item.konversi ?? 1) || 1) || 1;
                const effective_stok = Math.floor(parseInt(item.stok ?? 0) / konversi);
                const satuanDisplay = escapeHtml(item.satuan || 'pcs');

                const cleanName = (item.nama || 'PR').trim();
                const initials = (cleanName.length >= 2) 
                    ? (cleanName.substring(0, 1).toUpperCase() + cleanName.substring(1, 2).toLowerCase())
                    : cleanName.toUpperCase();

                const hargaFormatted = (parseFloat(item.harga) || 0).toLocaleString('id-ID');
                const subtotalFormatted = itemSubtotal.toLocaleString('id-ID');
                const rowNum = index + 1;

                let tierBadge = '';
                let strikethroughPrice = '';
                if (item.tier_info && item.tier_info.is_tiered) {
                    const minQ = item.tier_info.tier.min_qty;
                    const maxQ = item.tier_info.tier.max_qty ? item.tier_info.tier.max_qty : 'ke atas';
                    tierBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle ms-1" style="font-size:9.5px; padding: 1px 4px;"><i class="fas fa-layer-group me-1"></i>Tier ' + minQ + (item.tier_info.tier.max_qty ? '-' + maxQ : '+') + '</span>';
                    const baseP = parseFloat(item.base_price || item.tier_info.base_price || 0);
                    if (baseP > 0 && Math.abs(baseP - item.harga) > 0.01) {
                        strikethroughPrice = '<div class="text-muted text-decoration-line-through" style="font-size:10.5px;">Rp ' + baseP.toLocaleString('id-ID') + '</div>';
                    }
                }

                const barang = dataBarang.find(function(b) { return b.kode === item.kode; });
                const isBundleItem = parseInt((barang && barang.is_bundle) || item.is_bundle || 0, 10) === 1;
                const bCartMeta = getBundleBadgeHtml(barang || item, true);
                const hasSatuanList = !isBundleItem && barang && barang.satuan_list && barang.satuan_list.length > 1;
                const satuanBtn = hasSatuanList 
                    ? '<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill fw-semibold" style="font-size: 10.5px;" onclick="editItemSatuan(' + index + ')" title="Ganti Satuan Produk"><i class="fas fa-exchange-alt me-1" style="font-size: 9px;"></i>' + satuanDisplay + '</button>'
                    : '<span class="badge bg-light text-dark border px-2 py-0.5" style="font-size: 10.5px;">' + satuanDisplay + '</span>';
                const konversiInfo = konversi > 1 ? '<div class="text-muted" style="font-size: 9.5px;">1 ' + satuanDisplay + ' = ' + konversi + ' ' + (barang ? (barang.satuan_default || 'pcs') : 'pcs') + '</div>' : '';

                // Stock Warnings
                const remaining = effective_stok - item.qty;
                let stockWarning = '';
                if (remaining <= (window.LOW_STOCK_THRESHOLD || 5)) {
                    stockWarning = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1" style="font-size:9.5px; padding: 1px 4px;">Sisa: ' + remaining + '</span>';
                }
                const harga_beli = item.harga_beli || 0;
                const min_harga_satuan = harga_beli * konversi;
                const priceWarning = (!isBundleItem && item.harga < min_harga_satuan) 
                    ? '<div class="text-danger fw-bold mt-0.5" style="font-size:10px;"><i class="fas fa-exclamation-triangle me-1"></i>Harga < Modal (Rp ' + min_harga_satuan.toLocaleString('id-ID') + ')</div>' 
                    : '';

                html += '<tr data-index="' + index + '">' +
                    '<td class="text-center text-muted fw-bold" style="font-size: 12px;">' + rowNum + '</td>' +
                    '<td>' +
                        '<div class="d-flex align-items-center gap-2">' +
                            '<div class="kp-cart-item-avatar shadow-sm" style="width: 24px; height: 24px; font-size: 10px; border-radius: 6px; flex-shrink: 0;">' + initials + '</div>' +
                            '<div style="min-width: 0; flex: 1;">' +
                                '<div class="fw-bold text-dark text-truncate" title="' + escapeHtml(item.nama) + '" style="font-size: 12.5px; line-height: 1.25;">' + escapeHtml(item.nama) + bCartMeta.badge + ' ' + stockWarning + '</div>' +
                                '<div class="d-flex align-items-center gap-1 flex-wrap mt-0.5">' +
                                    '<span class="badge bg-light text-secondary border font-monospace" style="font-size: 9.5px; padding: 1px 4px;">' + escapeHtml(item.kode) + '</span>' +
                                    (item.kode_bar ? '<span class="text-muted" style="font-size: 9.5px;"><i class="fas fa-barcode me-1"></i>' + escapeHtml(item.kode_bar) + '</span>' : '') +
                                '</div>' +
                                bCartMeta.components +
                                priceWarning +
                            '</div>' +
                        '</div>' +
                    '</td>' +
                    '<td class="text-center">' +
                        '<div>' + satuanBtn + '</div>' +
                        konversiInfo +
                    '</td>' +
                    '<td class="text-end">' +
                        strikethroughPrice +
                        (window.CAN_EDIT_SALES_PRICE && !isBundleItem
                            ? '<input type="text" inputmode="numeric" data-rupiah="1" id="harga-' + index + '" class="form-control form-control-sm text-end fw-bold ms-auto" value="' + (parseFloat(item.harga) || 0) + '" style="width: 105px;" onfocus="this.select()" onchange="updateHargaJualSementara(' + index + ', this)" onkeypress="if(event.key===\'Enter\'){this.blur();}">' +
                              '<div class="text-muted mt-0.5" style="font-size: 9.5px;">Min: Rp ' + min_harga_satuan.toLocaleString('id-ID') + '</div>'
                            : '<div class="fw-bold text-dark" style="font-size: 12.5px;">Rp ' + hargaFormatted + tierBadge + '</div>') +
                    '</td>' +
                    '<td class="text-center">' +
                        '<div class="pos-cart-stepper" style="height: 26px;">' +
                            '<button type="button" class="pos-stepper-btn" style="width: 24px; height: 24px; font-size: 10px;" onclick="stepMobileCartQty(' + index + ', -1)" title="Kurangi"><i class="fas fa-minus"></i></button>' +
                            '<input type="number" inputmode="numeric" pattern="[0-9]*" class="pos-stepper-input" id="desktop-qty-' + index + '" value="' + item.qty + '" min="1" max="' + (effective_stok || 9999) + '" style="min-width: 58px; width: 64px; height: 24px; font-size: 12px; padding: 0 4px; text-align: center;" onfocus="this.select()" onchange="updateCartQtyDirect(' + index + ', this.value)" onkeypress="if(event.key===\'Enter\'){this.blur();}">' +
                            '<button type="button" class="pos-stepper-btn" style="width: 24px; height: 24px; font-size: 10px;" onclick="stepMobileCartQty(' + index + ', 1)" title="Tambah"><i class="fas fa-plus"></i></button>' +
                        '</div>' +
                        '<div class="text-muted mt-0.5" style="font-size: 9.5px;">Stok: ' + effective_stok + ' ' + satuanDisplay + '</div>' +
                    '</td>' +
                    '<td class="text-end">' +
                        '<strong class="text-primary font-monospace" style="font-size: 13.5px;">Rp ' + subtotalFormatted + '</strong>' +
                        discountBadge +
                    '</td>' +
                    '<td class="text-center">' +
                        '<button type="button" class="btn btn-outline-danger btn-sm p-0 rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 26px; height: 26px; font-size: 11px;" onclick="removeItem(' + index + ')" title="Hapus produk">' +
                            '<i class="far fa-trash-alt"></i>' +
                        '</button>' +
                    '</td>' +
                '</tr>';
            });

            if (tableBody) tableBody.innerHTML = html;
        }

        function renderMobileCartDrawerItems() {
            const container = document.getElementById('mobileCartItemList');
            if (!container) return;

            if (cart.length === 0) {
                container.innerHTML = '<div class="text-center py-4 text-muted">' +
                    '<i class="fas fa-shopping-basket fa-2x mb-2 text-secondary" style="opacity: 0.4;"></i>' +
                    '<div>Keranjang belanja kosong</div>' +
                '</div>';
                return;
            }

            let html = '';
            cart.forEach(function(item, index) {
                const itemSubtotal = getItemSubtotal(item);
                const discountAmount = item.diskon || 0;
                let discountText = '';
                if (discountAmount > 0) {
                    discountText = '<div class="text-danger small">Diskon: -Rp ' + discountAmount.toLocaleString('id-ID') + (item.nama_promo ? ' (' + escapeHtml(item.nama_promo) + ')' : '') + '</div>';
                }
                const konversi = (parseFloat(item.konversi ?? 1) || 1) || 1;
                const effective_stok = Math.floor(parseInt(item.stok ?? 0) / konversi);

                let mobileTierBadge = '';
                let mobileStrikethrough = '';
                if (item.tier_info && item.tier_info.is_tiered) {
                    const minQ = item.tier_info.tier.min_qty;
                    const maxQ = item.tier_info.tier.max_qty ? item.tier_info.tier.max_qty : 'ke atas';
                    mobileTierBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle ms-1" style="font-size:9.5px;"><i class="fas fa-layer-group me-1"></i>Tier ' + minQ + (item.tier_info.tier.max_qty ? '-' + maxQ : '+') + '</span>';
                    const baseP = parseFloat(item.base_price || item.tier_info.base_price || 0);
                    if (baseP > 0 && Math.abs(baseP - item.harga) > 0.01) {
                        mobileStrikethrough = '<span class="text-muted text-decoration-line-through me-1" style="font-size:10px;">Rp ' + baseP.toLocaleString('id-ID') + '</span>';
                    }
                }

                const mBarang = dataBarang.find(function(b) { return b.kode === item.kode; });
                const isBundleMobile = parseInt((mBarang && mBarang.is_bundle) || item.is_bundle || 0, 10) === 1;
                const bMobMeta = getBundleBadgeHtml(mBarang || item, true);
                const hasMultiUnit = !isBundleMobile && mBarang && mBarang.satuan_list && mBarang.satuan_list.length > 1;
                const unitChip = hasMultiUnit
                    ? '<button type="button" class="btn btn-outline-primary py-0 px-2 rounded-pill ms-1" style="font-size: 11px; min-height: 28px;" onclick="editItemSatuan(' + index + ')"><i class="fas fa-exchange-alt me-1"></i>' + escapeHtml(item.satuan || 'pcs') + '</button>'
                    : '<span class="badge bg-light text-dark border ms-1" style="font-size: 11px;">' + escapeHtml(item.satuan || 'pcs') + '</span>';

                const mobHargaBeli = parseFloat(item.harga_beli || 0) || 0;
                const mobMinModal = mobHargaBeli * konversi;
                const mobPriceHtml = (window.CAN_EDIT_SALES_PRICE && !isBundleMobile)
                    ? '<div class="d-inline-flex align-items-center gap-1 mt-1">' +
                        '<span class="text-muted" style="font-size:11px;">Rp</span>' +
                        '<input type="text" inputmode="numeric" data-rupiah="1" id="mobile-harga-' + index + '" class="form-control form-control-sm text-end fw-bold" value="' + (parseFloat(item.harga) || 0) + '" style="width: 78px; height: 28px; font-size: 12px; padding: 2px 5px;" onfocus="this.select()" onchange="updateHargaJualSementara(' + index + ', this)">' +
                      '</div>'
                    : (mobileStrikethrough + 'Rp ' + (parseFloat(item.harga) || 0).toLocaleString('id-ID'));

                html += '<div class="mobile-cart-item">' +
                    '<div style="flex: 1; min-width: 0;">' +
                        '<div class="mobile-cart-item-title">' + escapeHtml(item.nama) + bMobMeta.badge + '</div>' +
                        bMobMeta.components +
                        '<div class="mobile-cart-item-meta">' +
                            mobPriceHtml + unitChip + mobileTierBadge +
                            (window.CAN_EDIT_SALES_PRICE && !isBundleMobile ? '<div class="text-muted" style="font-size:10px;">Min modal: Rp ' + mobMinModal.toLocaleString('id-ID') + '</div>' : '') +
                            discountText +
                        '</div>' +
                        '<strong class="text-primary">Rp ' + itemSubtotal.toLocaleString('id-ID') + '</strong>' +
                    '</div>' +
                    '<div class="d-flex align-items-center gap-1 flex-shrink-0">' +
                        '<div class="mobile-cart-stepper">' +
                            '<button type="button" class="mobile-stepper-btn" style="width: 26px; min-width: 26px;" onclick="stepMobileCartQty(' + index + ', -1)" aria-label="Kurangi">' +
                                '<i class="fas fa-minus"></i>' +
                            '</button>' +
                            '<input type="number" inputmode="numeric" pattern="[0-9]*" class="mobile-stepper-input" id="mobile-qty-' + index + '" value="' + item.qty + '" min="1" max="' + (effective_stok || 9999) + '" style="min-width: 58px; width: 64px; padding: 0 4px; text-align: center;" onfocus="this.select()" onchange="updateCartQtyDirect(' + index + ', this.value)" onkeypress="if(event.key===\'Enter\'){this.blur();}">' +
                            '<button type="button" class="mobile-stepper-btn" style="width: 26px; min-width: 26px;" onclick="stepMobileCartQty(' + index + ', 1)" aria-label="Tambah">' +
                                '<i class="fas fa-plus"></i>' +
                            '</button>' +
                        '</div>' +
                        '<button type="button" class="btn btn-outline-danger btn-sm d-inline-flex align-items-center justify-content-center mobile-cart-del-btn" onclick="removeItem(' + index + ')" title="Hapus" aria-label="Hapus item">' +
                            '<i class="fas fa-trash-alt"></i>' +
                        '</button>' +
                    '</div>' +
                '</div>';
            });

            container.innerHTML = html;
        }

        function updateCartQtyDirect(index, value) {
            if (!cart[index]) return;
            const item = cart[index];
            const konversi = (parseFloat(item.konversi ?? 1) || 1) || 1;
            const effective_stok = Math.floor(parseInt(item.stok ?? 0) / konversi);

            let newQty = parseInt(value);
            if (isNaN(newQty) || newQty <= 0) {
                newQty = 1;
            }

            const candidate = cart.map(function(it, idx) {
                return idx === index ? Object.assign({}, it, { qty: newQty }) : Object.assign({}, it);
            });
            const stockCheck = checkProposedPhysicalStock(candidate);
            if (!stockCheck.ok) {
                alert(stockCheck.message);
                newQty = Math.max(1, effective_stok > 0 ? Math.min(item.qty, effective_stok) : item.qty);
            }

            cart[index].qty = newQty;
            recalculateAllCartPrices(false);
        }

        function stepMobileCartQty(index, change) {
            if (!cart[index]) return;
            const item = cart[index];
            let newQty = item.qty + change;
            if (newQty <= 0) {
                removeItem(index);
                return;
            }

            const candidate = cart.map(function(it, idx) {
                return idx === index ? Object.assign({}, it, { qty: newQty }) : Object.assign({}, it);
            });
            const stockCheck = checkProposedPhysicalStock(candidate);
            if (!stockCheck.ok) {
                alert(stockCheck.message);
                return;
            }

            cart[index].qty = newQty;
            recalculateAllCartPrices(false);
        }

        function openMobileCartDrawer() {
            if (cart.length === 0) {
                alert('Keranjang belanja masih kosong');
                return;
            }
            const modalEl = document.getElementById('mobileCartModal');
            if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                bsModal.show();
            }
        }

        function openPaymentFromMobile() {
            const modalEl = document.getElementById('mobileCartModal');
            if (modalEl) {
                const bsModal = bootstrap.Modal.getInstance(modalEl);
                if (bsModal) { bsModal.hide(); }
            }
            setTimeout(function() {
                bayar();
            }, 250);
        }

        function syncMobileOngkir(val) {
            const mainOngkirInput = document.getElementById('biayaOngkir');
            if (mainOngkirInput) {
                mainOngkirInput.value = val;
                updateTotal();
                updateModalTotal();
            }
        }

        function openOngkirPrompt() {
            const currentOngkir = document.getElementById('biayaOngkir').value || '0';
            const input = prompt('Masukkan Ongkos Kirim (Rp):', currentOngkir);
            if (input !== null) {
                const val = window.POSRupiah ? window.POSRupiah.parse(input) : (parseInt(input) || 0);
                const mainOngkir = document.getElementById('biayaOngkir');
                if (mainOngkir) {
                    if (window.POSRupiah) {
                        window.POSRupiah.setValue(mainOngkir, val > 0 ? val : '');
                    } else {
                        mainOngkir.value = val > 0 ? val : '';
                    }
                }
                syncMobileOngkir(val > 0 ? val : '');
            }
        }

        function openCustomerPromptMobile() {
            const modalCustomer = document.getElementById('modalCustomerName');
            const currentName = modalCustomer ? modalCustomer.value : '';
            const input = prompt('Nama Pelanggan / Customer:', currentName || 'Umum');
            if (input !== null && input.trim()) {
                const trimmed = input.trim();
                if (modalCustomer) modalCustomer.value = trimmed;
                const inputHidden = document.getElementById('customerNameInput');
                if (inputHidden) inputHidden.value = trimmed;
                const desktopCustomerLabel = document.getElementById('kpDesktopCustomerName');
                if (desktopCustomerLabel) desktopCustomerLabel.innerText = trimmed;
                alert('Pelanggan diset ke: ' + trimmed);
            }
        }

        let activeDiscountsList = [];

        async function fetchActiveDiscountsAuto() {
            try {
                const discBase = (typeof window.POS_BASE_PATH !== 'undefined' ? window.POS_BASE_PATH : '/pos');
                const res = await fetch(discBase + '/modules/discounts/process_discount.php?action=get_active_discounts');
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const result = await res.json();
                if (result.status === 'success') {
                    activeDiscountsList = result.data || [];
                    if (window.POSOfflineSnapshots) {
                        window.POSOfflineSnapshots.save('active_discounts', activeDiscountsList);
                    }
                    console.log('[Discounts] Promo aktif terdeteksi:', activeDiscountsList.length, 'aturan.');
                    if (cart.length > 0) {
                        autoApplyActiveDiscountsToCart();
                    }
                }
            } catch (e) {
                console.warn('[Discounts] Fallback promo offline:', e);
                if (window.POSOfflineSnapshots) {
                    const cached = await window.POSOfflineSnapshots.load('active_discounts');
                    if (Array.isArray(cached) && cached.length > 0) {
                        activeDiscountsList = cached;
                        if (cart.length > 0) autoApplyActiveDiscountsToCart();
                    }
                }
            }
        }

        function getAutoDiscountForProduct(kode, kategoriId, produkId, itemSatuan, itemPsId) {
            if (!activeDiscountsList || activeDiscountsList.length === 0) return null;

            const cleanItemSatuan = (itemSatuan || '').trim().toLowerCase();

            // Prioritas 1: Promo spesifik Produk + Satuan Tertentu (Multisatuan Khusus)
            const promoProdukSatuan = activeDiscountsList.find(p => {
                if (p.cakupan !== 'produk' || !p.satuan_id) return false;
                const matchProduct = (produkId && (parseInt(p.produk_id) === parseInt(produkId))) || (p.kode_barang && p.kode_barang === kode);
                if (!matchProduct) return false;
                
                // Cek nama_satuan atau cari satuan_id dari dataBarang
                if (p.nama_satuan && cleanItemSatuan && p.nama_satuan.toLowerCase() === cleanItemSatuan) {
                    return true;
                }
                const pData = dataBarang.find(b => b.kode === kode);
                if (pData && pData.satuan_list) {
                    const matchedUnit = pData.satuan_list.find(s => parseInt(s.satuan_id) === parseInt(p.satuan_id));
                    if (matchedUnit && (matchedUnit.nama_satuan || '').toLowerCase() === cleanItemSatuan) {
                        return true;
                    }
                }
                return false;
            });
            if (promoProdukSatuan) {
                return {
                    jenis_metode: promoProdukSatuan.jenis_metode,
                    nilai_diskon: parseFloat(promoProdukSatuan.nilai_diskon) || 0,
                    nama_promo: promoProdukSatuan.nama_promo + (promoProdukSatuan.nama_satuan ? ` (${promoProdukSatuan.nama_satuan})` : '')
                };
            }

            // Prioritas 2: Promo spesifik Produk (Semua Satuan)
            const promoProduk = activeDiscountsList.find(p => {
                if (p.cakupan !== 'produk' || p.satuan_id) return false;
                return (produkId && (parseInt(p.produk_id) === parseInt(produkId))) || (p.kode_barang && p.kode_barang === kode);
            });
            if (promoProduk) {
                return {
                    jenis_metode: promoProduk.jenis_metode,
                    nilai_diskon: parseFloat(promoProduk.nilai_diskon) || 0,
                    nama_promo: promoProduk.nama_promo
                };
            }

            // Prioritas 3: Promo Kategori
            if (kategoriId) {
                const promoKategori = activeDiscountsList.find(p => p.cakupan === 'kategori' && parseInt(p.kategori_id) === parseInt(kategoriId));
                if (promoKategori) {
                    return {
                        jenis_metode: promoKategori.jenis_metode,
                        nilai_diskon: parseFloat(promoKategori.nilai_diskon) || 0,
                        nama_promo: promoKategori.nama_promo
                    };
                }
            }

            // Prioritas 4: Promo Semua Produk (Global)
            const promoSemua = activeDiscountsList.find(p => p.cakupan === 'semua');
            if (promoSemua) {
                return {
                    jenis_metode: promoSemua.jenis_metode,
                    nilai_diskon: parseFloat(promoSemua.nilai_diskon) || 0,
                    nama_promo: promoSemua.nama_promo
                };
            }

            return null;
        }

        function autoApplyActiveDiscountsToCart() {
            if (!activeDiscountsList || activeDiscountsList.length === 0 || !cart || cart.length === 0) return;

            let updated = false;
            cart.forEach(function(item) {
                const pData = dataBarang.find(b => b.kode === item.kode);
                const katId = pData ? (pData.kategori_id || pData.id_kategori) : null;
                const prodId = pData ? (pData.id || pData.id_produk) : null;

                const autoDisc = getAutoDiscountForProduct(item.kode, katId, prodId, item.satuan, item.ps_id);
                if (autoDisc) {
                    // Hanya timpa diskon jika item belum memiliki diskon manual atau sebelumnya dari promo
                    if (!item.diskon_value || item.nama_promo || item.is_auto_promo) {
                        item.diskon_type = autoDisc.jenis_metode;
                        item.diskon_value = autoDisc.nilai_diskon;
                        item.nama_promo = autoDisc.nama_promo;
                        item.is_auto_promo = true;
                        updated = true;
                    }
                } else if (item.is_auto_promo) {
                    // Jika sebelumnya dapat promo tapi satuan diganti ke satuan non-promo, bersihkan
                    item.diskon_type = 'percent';
                    item.diskon_value = 0;
                    item.nama_promo = '';
                    item.is_auto_promo = false;
                    updated = true;
                }
            });

            if (updated) {
                renderCart();
                saveCartToStorage();
            }
        }

        function openGlobalDiscountModal() {
            if (cart.length === 0) {
                alert('Keranjang masih kosong. Tambahkan produk ke keranjang terlebih dahulu!');
                return;
            }

            const modalEl = document.getElementById('activeDiscountModal');
            if (!modalEl) return;

            // Sync input diskon transaksi
            const typeInput = document.getElementById('manualDiscountType');
            const valInput = document.getElementById('manualDiscountValue');
            const btnHapus = document.getElementById('btnHapusDiskonTransaksi');
            if (window.transactionDiscount && window.transactionDiscount.value > 0) {
                if (typeInput) typeInput.value = window.transactionDiscount.type || 'rp';
                if (valInput) valInput.value = window.transactionDiscount.value;
                if (btnHapus) btnHapus.style.display = 'inline-block';
            } else {
                if (typeInput) typeInput.value = 'rp';
                if (valInput) valInput.value = '';
                if (btnHapus) btnHapus.style.display = 'none';
            }

            const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.show();

            loadActiveDiscountsForCashier();
        }

        async function loadActiveDiscountsForCashier() {
            const container = document.getElementById('activeDiscountListContainer');
            if (!container) return;

            container.innerHTML = `
                <div class="text-center py-4 text-muted">
                    <div class="spinner-border spinner-border-sm text-primary mb-2" role="status"></div>
                    <div>Memuat daftar diskon aktif...</div>
                </div>
            `;

            try {
                const discBase = (window.POS_BASE_URL || '').replace(/\/$/, '');
                const res = await fetch(discBase + '/modules/discounts/process_discount.php?action=get_active_discounts');
                const result = await res.json();

                if (result.status !== 'success') {
                    throw new Error(result.message || 'Gagal memuat promo.');
                }

                activeDiscountsList = result.data || [];

                if (activeDiscountsList.length === 0) {
                    container.innerHTML = `
                        <div class="text-center py-4 text-muted border rounded bg-light">
                            <i class="fas fa-tags fa-2x mb-2 text-secondary"></i>
                            <div class="fw-bold">Tidak ada promo diskon aktif hari ini.</div>
                            <small class="text-muted">Anda tetap dapat menggunakan tab "Diskon Manual Per Item" di atas.</small>
                        </div>
                    `;
                    return;
                }

                let html = '<div class="row g-3">';
                activeDiscountsList.forEach(function(promo) {
                    const isPercent = promo.jenis_metode === 'persen';
                    const valueStr = isPercent ? (parseFloat(promo.nilai_diskon) + '%') : ('Rp ' + Number(promo.nilai_diskon).toLocaleString('id-ID'));
                    
                    let scopeText = 'Semua Produk';
                    let scopeBadge = '<span class="badge bg-primary">Semua Produk</span>';
                    if (promo.cakupan === 'kategori') {
                        scopeText = 'Kategori: ' + (promo.nama_kategori || 'Tertentu');
                        scopeBadge = '<span class="badge bg-info text-dark">' + scopeText + '</span>';
                    } else if (promo.cakupan === 'produk') {
                        const satuanText = promo.nama_satuan ? ` [Satuan: ${promo.nama_satuan}]` : '';
                        scopeText = 'Produk: ' + (promo.nama_barang || 'Tertentu') + satuanText;
                        scopeBadge = '<span class="badge bg-warning text-dark">' + scopeText + '</span>';
                    }

                    html += `
                        <div class="col-md-6">
                            <div class="card h-100 border p-3 shadow-sm hover-shadow" style="transition: all 0.2s; border-left: 4px solid #4e73df !important;">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h6 class="fw-bold text-primary mb-0">${promo.nama_promo}</h6>
                                    <span class="badge bg-success fs-6">${valueStr}</span>
                                </div>
                                <div class="mb-2">
                                    ${scopeBadge}
                                </div>
                                <p class="small text-muted mb-3 flex-grow-1">
                                    ${promo.keterangan ? promo.keterangan : 'Berlaku s/d ' + promo.end_date}
                                </p>
                                <button type="button" class="btn btn-sm btn-outline-primary w-100 fw-bold" onclick="applyPromoRule(${promo.id})">
                                    <i class="fas fa-check-circle me-1"></i> Gunakan Promo Ini
                                </button>
                            </div>
                        </div>
                    `;
                });
                html += '</div>';

                container.innerHTML = html;
            } catch (err) {
                container.innerHTML = `
                    <div class="alert alert-danger mb-0">
                        <i class="fas fa-exclamation-triangle me-2"></i> ${err.message || 'Gagal terhubung ke server.'}
                    </div>
                `;
            }
        }

        function applyPromoRule(promoId) {
            const promo = activeDiscountsList.find(p => parseInt(p.id) === parseInt(promoId));
            if (!promo) {
                alert('Data promo tidak ditemukan.');
                return;
            }

            let appliedCount = 0;
            const discountType = promo.jenis_metode === 'persen' ? 'percent' : 'rp';
            const discountValue = parseFloat(promo.nilai_diskon) || 0;

            cart.forEach(function(item) {
                let match = false;

                if (promo.cakupan === 'semua') {
                    match = true;
                } else if (promo.cakupan === 'kategori') {
                    // Cari kategori produk dari dataBarang
                    const pData = dataBarang.find(b => b.kode === item.kode);
                    if (pData && parseInt(pData.kategori_id) === parseInt(promo.kategori_id)) {
                        match = true;
                    }
                } else if (promo.cakupan === 'produk') {
                    const pData = dataBarang.find(b => b.kode === item.kode);
                    const prodMatch = pData && (parseInt(pData.id) === parseInt(promo.produk_id) || parseInt(pData.id_produk) === parseInt(promo.produk_id));
                    if (prodMatch) {
                        if (promo.satuan_id) {
                            const cleanItemSatuan = (item.satuan || '').trim().toLowerCase();
                            if (promo.nama_satuan && promo.nama_satuan.toLowerCase() === cleanItemSatuan) {
                                match = true;
                            } else if (pData && pData.satuan_list) {
                                const matchedUnit = pData.satuan_list.find(s => parseInt(s.satuan_id) === parseInt(promo.satuan_id));
                                if (matchedUnit && (matchedUnit.nama_satuan || '').toLowerCase() === cleanItemSatuan) {
                                    match = true;
                                }
                            }
                        } else {
                            match = true;
                        }
                    }
                }

                if (match) {
                    item.diskon_type = discountType;
                    item.diskon_value = discountValue;
                    item.nama_promo = promo.nama_promo;
                    item.is_auto_promo = false;
                    appliedCount++;
                }
            });

            if (appliedCount > 0) {
                renderCart();
                saveCartToStorage();

                const modalEl = document.getElementById('activeDiscountModal');
                if (modalEl) {
                    const modalInstance = bootstrap.Modal.getInstance(modalEl);
                    if (modalInstance) modalInstance.hide();
                }

                alert(`Promo "${promo.nama_promo}" berhasil diterapkan pada ${appliedCount} item keranjang.`);
            } else {
                alert(`Tidak ada produk di keranjang yang cocok dengan cakupan promo "${promo.nama_promo}".`);
            }
        }

        function applyManualGlobalDiscount() {
            if (cart.length === 0) {
                alert('Keranjang masih kosong!');
                return;
            }

            const type = document.getElementById('manualDiscountType').value;
            const val = type === 'rp' && window.POSRupiah
                ? window.POSRupiah.parse(document.getElementById('manualDiscountValue').value)
                : (parseFloat(document.getElementById('manualDiscountValue').value) || 0);

            if (val <= 0) {
                alert('Masukkan nilai diskon yang lebih besar dari 0.');
                return;
            }

            if (type === 'percent' && val > 100) {
                alert('Diskon persentase tidak boleh melebihi 100%.');
                return;
            }

            const grossSubtotal = getCartGrossSubtotal();
            if (type === 'rp' && val > grossSubtotal) {
                alert('Diskon nominal tidak boleh melebihi subtotal transaksi (Rp ' + grossSubtotal.toLocaleString('id-ID') + ').');
                return;
            }

            // Bersihkan diskon manual di per item agar tidak dobel/rancu
            cart.forEach(function(item) {
                if (item.nama_promo === 'Manual' || (!item.nama_promo && !item.is_auto_promo)) {
                    item.diskon_type = 'rp';
                    item.diskon_value = 0;
                    item.diskon = 0;
                }
            });

            window.transactionDiscount = {
                type: type,
                value: val,
                amount: 0
            };

            renderCart();
            saveCartToStorage();

            const modalEl = document.getElementById('activeDiscountModal');
            if (modalEl) {
                const modalInstance = bootstrap.Modal.getInstance(modalEl);
                if (modalInstance) modalInstance.hide();
            }

            const formattedVal = (type === 'percent') ? (val + '%') : ('Rp ' + val.toLocaleString('id-ID'));
            alert('Diskon total transaksi sebesar ' + formattedVal + ' berhasil diterapkan.');
        }

        function removeTransactionDiscount() {
            window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
            const inputVal = document.getElementById('manualDiscountValue');
            if (inputVal) inputVal.value = '';
            const btnHapus = document.getElementById('btnHapusDiskonTransaksi');
            if (btnHapus) btnHapus.style.display = 'none';

            renderCart();
            saveCartToStorage();
        }

        function resetAllDiscounts() {
            if (cart.length === 0 && (!window.transactionDiscount || window.transactionDiscount.value <= 0)) return;

            cart.forEach(function(item) {
                item.diskon_type = 'rp';
                item.diskon_value = 0;
                item.nama_promo = '';
                item.is_auto_promo = false;
            });

            window.transactionDiscount = { type: 'rp', value: 0, amount: 0 };
            const inputVal = document.getElementById('manualDiscountValue');
            if (inputVal) inputVal.value = '';

            renderCart();
            saveCartToStorage();

            const modalEl = document.getElementById('activeDiscountModal');
            if (modalEl) {
                const modalInstance = bootstrap.Modal.getInstance(modalEl);
                if (modalInstance) modalInstance.hide();
            }

            alert('Semua diskon pada keranjang telah dihapus.');
        }

        function showCategoryFilterMenu() {
            const chipContainer = document.getElementById('kpCategoryChips');
            if (chipContainer) {
                chipContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'start' });
            }
        }

        function refreshProductCatalog() {
            const listContainer = document.getElementById('kpProductList');
            if (listContainer) {
                listContainer.innerHTML = '<div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-2 text-primary"></i><div>Memuat ulang produk...</div></div>';
            }
            window._salesDetailPromises = {};
            fetchSalesCatalogPage({ reset: true, includeCategories: true }).then(function() {
                syncCartSatuanDefaults();
                setupAutocomplete();
                initMobileKasirPintar();
            });
        }

        function setupMobileEventListeners() {
            const searchInput = document.getElementById('product_search');
            const clearSearchBtn = document.getElementById('btnKpClearSearch');
            const mobileCatSearch = document.getElementById('kpMobileCatalogSearch');
            const mobileCatClear = document.getElementById('btnKpMobileClearSearch');
            const mobileScanBtn = document.getElementById('btnKpMobileScanBarcode');

            if (searchInput && !searchInput.dataset.bound) {
                searchInput.dataset.bound = '1';
                searchInput.addEventListener('input', function() {
                    lastSelectedItem = null;
                    mobileSearchTerm = (this.value || '').trim();
                    if (mobileCatSearch) mobileCatSearch.value = this.value;
                    if (clearSearchBtn) clearSearchBtn.style.display = mobileSearchTerm ? 'block' : 'none';
                    if (mobileCatClear) mobileCatClear.style.display = mobileSearchTerm ? 'inline-flex' : 'none';
                    renderMobileProductList();
                    scheduleSalesServerSearch(mobileSearchTerm, function() {
                        renderMobileProductList();
                    });
                });
            }

            if (mobileCatSearch && !mobileCatSearch.dataset.bound) {
                mobileCatSearch.dataset.bound = '1';
                mobileCatSearch.addEventListener('input', function() {
                    mobileSearchTerm = (this.value || '').trim();
                    if (mobileCatClear) mobileCatClear.style.display = mobileSearchTerm ? 'inline-flex' : 'none';
                    renderMobileProductList();
                    scheduleSalesServerSearch(mobileSearchTerm, function() {
                        renderMobileProductList();
                    });
                });
                mobileCatSearch.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        const term = (this.value || '').trim().toLowerCase();
                        if (!term) return;
                        const exact = (dataBarang || []).find(function(b) {
                            return ((b.kode_bar || '').toLowerCase() === term) || ((b.kode || '').toLowerCase() === term);
                        });
                        if (exact) {
                            handleMobileProductTap(exact.kode);
                            this.value = '';
                            mobileSearchTerm = '';
                            if (mobileCatClear) mobileCatClear.style.display = 'none';
                            renderMobileProductList();
                        }
                    }
                });
            }

            if (mobileCatClear && mobileCatSearch && !mobileCatClear.dataset.bound) {
                mobileCatClear.dataset.bound = '1';
                mobileCatClear.addEventListener('click', function() {
                    mobileCatSearch.value = '';
                    mobileSearchTerm = '';
                    mobileCatClear.style.display = 'none';
                    fetchSalesCatalogPage({ reset: true, q: '' });
                });
            }

            if (clearSearchBtn && searchInput && !clearSearchBtn.dataset.bound) {
                clearSearchBtn.dataset.bound = '1';
                clearSearchBtn.addEventListener('click', function() {
                    searchInput.value = '';
                    mobileSearchTerm = '';
                    clearSearchBtn.style.display = 'none';
                    fetchSalesCatalogPage({ reset: true, q: '' });
                    if (!isMobileDevice()) {
                        searchInput.focus();
                    } else {
                        searchInput.blur();
                    }
                });
            }

            // Manual Add Button
            const manualAddBtn = document.getElementById('btnKpManualAdd');
            if (manualAddBtn) {
                manualAddBtn.onclick = function() {
                    const input = prompt('Masukkan Kode atau Barcode Produk:');
                    if (input && input.trim()) {
                        const sInput = document.getElementById('product_search');
                        if (sInput) sInput.value = input.trim();
                        tambahBarang();
                    }
                };
            }

            // Mobile & Desktop Barcode Scan Handler
            function triggerCameraBarcodeScan(e) {
                if (e) e.preventDefault();
                if (typeof window.openCameraBarcodeScanner === 'function') {
                    window.openCameraBarcodeScanner({
                        title: 'Scan Barcode Produk (Penjualan)',
                        allowModeSwitch: true,
                        mode: (window.POS_SALES_CAMERA_SCAN_MODE === 'continuous') ? 'continuous' : 'single',
                        storageKey: 'pos_cam_mode_t' + (window.POS_CURRENT_TENANT_ID || 0) + '_s' + (window.POS_CURRENT_STORE_ID || 0),
                        restoreFocusTo: function() {
                            return !isMobileDevice() ? document.getElementById('product_search') : null;
                        },
                        onScan: function(barcode, _res, meta) {
                            enqueueCameraScanTask(barcode, meta);
                        }
                    });
                }
            }

            const kpScanBtn = document.getElementById('btnKpScanBarcode');
            if (kpScanBtn) kpScanBtn.onclick = triggerCameraBarcodeScan;
            if (mobileScanBtn) mobileScanBtn.onclick = triggerCameraBarcodeScan;

            if (!window._posMobileListenersAttached) {
                window._posMobileListenersAttached = true;

                // Listen for window resize to toggle between desktop grid and mobile list
                window.addEventListener('resize', function() {
                    if (window.innerWidth > 1024) {
                        closeMobilePaymentScreen();
                    }
                    renderMobileProductList();
                });

                // Global F2 keyboard shortcut for Bayar
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'F2') {
                        e.preventDefault();
                        const paymentModal = document.getElementById('paymentModal');
                        const isModalOpen = paymentModal && (paymentModal.classList.contains('show') || paymentModal.style.display === 'block');
                        if (!isModalOpen) {
                            bayar();
                        }
                    }
                });
            }
        }

        document.addEventListener('DOMContentLoaded', function() {

            // ========================================================
            // Fitur Audio Beep POS (Web Audio API Standar)
            // ========================================================
            window.playPosBeepSound = function() {
                try {
                    const AudioCtx = window.AudioContext || window.webkitAudioContext;
                    if (!AudioCtx) return;
                    const ctx = new AudioCtx();
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(1400, ctx.currentTime);
                    gain.gain.setValueAtTime(0.12, ctx.currentTime);
                    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.12);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start();
                    osc.stop(ctx.currentTime + 0.12);
                } catch(e) {}
            };

            // ========================================================
            // Fitur Pencarian Produk Fullscreen / Overlay (Shortcut F1)
            // ========================================================
            let overlayActiveCategory = 'Semua';
            let overlaySearchTerm = '';
            let catalogOverlayViewMode = localStorage.getItem('pos_catalog_overlay_mode') || 'grid';
            let overlaySelectedIndex = -1;
            let overlaySuppressReturnFocus = false;

            function getOverlayResultItems() {
                const selector = catalogOverlayViewMode === 'grid'
                    ? '#overlayProductList .overlay-product-item'
                    : '#overlayProductTableBody tr.overlay-product-item';
                return Array.from(document.querySelectorAll(selector));
            }

            function setOverlayActiveItem(index, shouldFocus) {
                const items = getOverlayResultItems();
                items.forEach(function(el) {
                    el.classList.remove('overlay-kb-active');
                });
                if (index < 0 || items.length === 0) {
                    overlaySelectedIndex = -1;
                    if (shouldFocus) {
                        const inp = document.getElementById('overlayProductSearchInput');
                        if (inp) inp.focus();
                    }
                    return;
                }
                const clamped = Math.max(0, Math.min(index, items.length - 1));
                overlaySelectedIndex = clamped;
                const target = items[clamped];
                target.classList.add('overlay-kb-active');
                target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                if (shouldFocus) {
                    target.focus({ preventScroll: true });
                }
            }

            function getOverlayGridColumnsCount(items) {
                if (!items || items.length <= 1) return 1;
                const firstCard = items[0].closest('.col-xl-3, .col-lg-4, .col-md-6, .col-sm-6') || items[0];
                const firstTop = firstCard.offsetTop;
                let cols = 0;
                for (let i = 0; i < items.length; i++) {
                    const colEl = items[i].closest('.col-xl-3, .col-lg-4, .col-md-6, .col-sm-6') || items[i];
                    if (Math.abs(colEl.offsetTop - firstTop) <= 8) {
                        cols++;
                    } else {
                        break;
                    }
                }
                return Math.max(1, cols);
            }

            window.restoreOverlayKeyboardFocus = function() {
                const items = getOverlayResultItems();
                if (items.length > 0 && overlaySelectedIndex >= 0) {
                    setOverlayActiveItem(Math.min(overlaySelectedIndex, items.length - 1), true);
                } else {
                    const inp = document.getElementById('overlayProductSearchInput');
                    if (inp) inp.focus();
                }
            };

            window.setCatalogOverlayViewMode = function(mode) {
                catalogOverlayViewMode = mode;
                localStorage.setItem('pos_catalog_overlay_mode', mode);
                const btnGrid = document.getElementById('btnOverlayViewGrid');
                const btnList = document.getElementById('btnOverlayViewList');
                if (btnGrid && btnList) {
                    if (mode === 'grid') {
                        btnGrid.classList.add('active');
                        btnList.classList.remove('active');
                    } else {
                        btnList.classList.add('active');
                        btnGrid.classList.remove('active');
                    }
                }
                renderOverlayProducts();
            };

            window.openSearchOverlay = function() {
                const overlayModalEl = document.getElementById('modalProductSearchOverlay');
                if (!overlayModalEl) return;
                const isShown = overlayModalEl.classList.contains('show') || overlayModalEl.style.display === 'block';
                if (isShown) {
                    closeSearchOverlay();
                    return;
                }
                const modal = bootstrap.Modal.getOrCreateInstance(overlayModalEl);
                populateOverlayCategories();
                
                // Sync tombol view mode aktif
                const btnGrid = document.getElementById('btnOverlayViewGrid');
                const btnList = document.getElementById('btnOverlayViewList');
                if (btnGrid && btnList) {
                    if (catalogOverlayViewMode === 'grid') {
                        btnGrid.classList.add('active');
                        btnList.classList.remove('active');
                    } else {
                        btnList.classList.add('active');
                        btnGrid.classList.remove('active');
                    }
                }

                renderOverlayProducts();
                modal.show();
            };

            // Safe autofocus saat modal katalog ditampilkan
            const overlayModalEl = document.getElementById('modalProductSearchOverlay');
            if (overlayModalEl) {
                overlayModalEl.addEventListener('shown.bs.modal', function() {
                    overlaySelectedIndex = -1;
                    overlaySuppressReturnFocus = false;
                    const inp = document.getElementById('overlayProductSearchInput');
                    if (inp) {
                        inp.focus();
                        inp.select();
                    }
                });
                overlayModalEl.addEventListener('hidden.bs.modal', function() {
                    const suppress = overlaySuppressReturnFocus;
                    overlaySuppressReturnFocus = false;
                    overlaySelectedIndex = -1;
                    if (!suppress) {
                        const mainSearch = document.getElementById('product_search');
                        if (mainSearch && !isMobileDevice()) {
                            mainSearch.focus();
                        }
                    }
                });
                overlayModalEl.addEventListener('focusin', function(e) {
                    const itemEl = e.target && e.target.closest ? e.target.closest('.overlay-product-item') : null;
                    if (itemEl) {
                        const idxAttr = parseInt(itemEl.getAttribute('data-overlay-index'), 10);
                        if (!isNaN(idxAttr)) {
                            setOverlayActiveItem(idxAttr, false);
                        }
                    } else if (e.target && e.target.id === 'overlayProductSearchInput') {
                        setOverlayActiveItem(-1, false);
                    }
                });
                overlayModalEl.addEventListener('keydown', function(e) {
                    const satuanModal = document.getElementById('satuanSelectionModal');
                    if (satuanModal && satuanModal.classList.contains('show')) return;
                    if (e.ctrlKey || e.metaKey || e.altKey) return;

                    const items = getOverlayResultItems();
                    const activeEl = document.activeElement;
                    const activeItem = activeEl && activeEl.closest ? activeEl.closest('.overlay-product-item') : null;
                    const searchEl = document.getElementById('overlayProductSearchInput');

                    if (activeEl === searchEl) {
                        if (e.key === 'ArrowDown' && items.length > 0) {
                            e.preventDefault();
                            setOverlayActiveItem(0, true);
                        } else if (e.key === 'ArrowUp' && items.length > 0) {
                            e.preventDefault();
                            setOverlayActiveItem(items.length - 1, true);
                        }
                        return;
                    }

                    if (!activeItem || items.length === 0) return;

                    const idx = items.indexOf(activeItem);
                    if (idx === -1) return;

                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        if (catalogOverlayViewMode === 'grid') {
                            const cols = getOverlayGridColumnsCount(items);
                            const nextIdx = idx + cols;
                            if (nextIdx < items.length) {
                                setOverlayActiveItem(nextIdx, true);
                            } else if (idx < items.length - 1) {
                                setOverlayActiveItem(items.length - 1, true);
                            } else {
                                setOverlayActiveItem(0, true);
                            }
                        } else {
                            setOverlayActiveItem((idx + 1) % items.length, true);
                        }
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (catalogOverlayViewMode === 'grid') {
                            const cols = getOverlayGridColumnsCount(items);
                            const prevIdx = idx - cols;
                            if (prevIdx >= 0) {
                                setOverlayActiveItem(prevIdx, true);
                            } else {
                                setOverlayActiveItem(-1, true);
                            }
                        } else {
                            if (idx > 0) {
                                setOverlayActiveItem(idx - 1, true);
                            } else {
                                setOverlayActiveItem(-1, true);
                            }
                        }
                    } else if (e.key === 'ArrowRight') {
                        e.preventDefault();
                        setOverlayActiveItem((idx + 1) % items.length, true);
                    } else if (e.key === 'ArrowLeft') {
                        e.preventDefault();
                        if (idx > 0) {
                            setOverlayActiveItem(idx - 1, true);
                        } else {
                            setOverlayActiveItem(-1, true);
                        }
                    } else if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        e.stopPropagation();
                        const kode = activeItem.getAttribute('data-kode');
                        if (kode) {
                            selectProductFromOverlay(kode, { keepItemFocus: true });
                        }
                    }
                });
            }

            window.closeSearchOverlay = function() {
                const modalEl = document.getElementById('modalProductSearchOverlay');
                if (!modalEl) return;
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
            };

            // Consecutive selection: Pilih produk TETAP DI KATALOG (tidak langsung menutup)
            window.selectProductFromOverlay = async function(kode, opts) {
                const keepFocus = opts && opts.keepItemFocus;
                const prevIdx = overlaySelectedIndex;
                await handleMobileProductTap(kode);
                playPosBeepSound();
                // Render ulang badge keranjang pada katalog tanpa menutup modal
                renderOverlayProducts();
                const satuanModal = document.getElementById('satuanSelectionModal');
                const satuanShown = satuanModal && satuanModal.classList.contains('show');
                if (keepFocus && !satuanShown && prevIdx >= 0) {
                    setOverlayActiveItem(prevIdx, true);
                }
            };

            function populateOverlayCategories() {
                const chipsContainer = document.getElementById('overlayCategoryChips');
                if (!chipsContainer) return;

                const cats = ['Semua'];
                const sourceCats = (window.salesCatalog && Array.isArray(window.salesCatalog.categories) && window.salesCatalog.categories.length > 0)
                    ? window.salesCatalog.categories
                    : (dataBarang || []).map(function(b) { return (b.kategori_nama || 'Lainnya').trim(); });
                sourceCats.forEach(function(cat) {
                    const c = String(cat || '').trim();
                    if (c && !cats.includes(c)) cats.push(c);
                });

                let html = '';
                cats.forEach(function(cat) {
                    const activeClass = (cat === overlayActiveCategory) ? 'btn-primary' : 'btn-outline-secondary';
                    html += '<button type="button" tabindex="-1" class="btn btn-sm ' + activeClass + ' rounded-pill px-3 py-1 flex-shrink-0" onclick="setOverlayCategory(\'' + escapeHtml(cat) + '\')">' + escapeHtml(cat) + '</button>';
                });
                chipsContainer.innerHTML = html;
            }

            window.setOverlayCategory = function(cat) {
                overlayActiveCategory = cat;
                activeMobileCategory = cat;
                populateOverlayCategories();
                fetchSalesCatalogPage({ reset: true, kategori: cat, q: overlaySearchTerm });
                const inp = document.getElementById('overlayProductSearchInput');
                if (inp) inp.focus();
            };

            function renderOverlayProducts() {
                const gridContainer = document.getElementById('overlayProductList');
                const tableWrapper = document.getElementById('overlayProductTableWrapper');
                const tableBody = document.getElementById('overlayProductTableBody');
                if (!gridContainer || !tableWrapper || !tableBody) return;

                let filtered = (window.salesCatalog && Array.isArray(window.salesCatalog.items)) ? window.salesCatalog.items : (dataBarang || []);

                if (filtered.length === 0 && !window.salesCatalog.isLoading) {
                    gridContainer.style.display = 'flex';
                    tableWrapper.style.display = 'none';
                    gridContainer.innerHTML = '<div class="col-12 text-center py-5 text-muted">' +
                        '<i class="fas fa-search fa-3x mb-3 text-secondary" style="opacity: 0.35;"></i>' +
                        '<div class="fs-5 fw-bold">Tidak ada produk yang cocok</div>' +
                        '<div class="small">Coba gunakan kata kunci nama, kode produk, atau barcode lainnya.</div>' +
                    '</div>';
                    tableBody.innerHTML = '';
                    return;
                }

                if (catalogOverlayViewMode === 'grid') {
                    gridContainer.style.display = 'flex';
                    tableWrapper.style.display = 'none';

                    let html = '';
                    filtered.forEach(function(barang, idx) {
                        const stok = parseInt(barang.stok || 0);
                        const defaultSatuan = barang.default_satuan || (barang.satuan_list && barang.satuan_list[0]) || {};
                        const konversi = (parseFloat(defaultSatuan.konversi || 1) || 1);
                        const effective_stok = Math.floor(stok / konversi);
                        const harga = parseInt(defaultSatuan.satuan_harga || barang.harga_jual || 0);
                        const formattedHarga = harga.toLocaleString('id-ID');

                        const inCart = (cart || []).find(function(c) { return c.kode === barang.kode; });
                        const inCartQty = inCart ? inCart.qty : 0;

                        const cleanName = (barang.nama || 'PR').trim();
                        const initials = (cleanName.length >= 2)
                            ? (cleanName.substring(0, 1).toUpperCase() + cleanName.substring(1, 2).toLowerCase())
                            : cleanName.toUpperCase();

                        const isLowStock = (effective_stok <= (window.LOW_STOCK_THRESHOLD || 5));
                        const stockClass = isLowStock ? 'text-danger fw-bold' : 'text-muted';
                        const bOverlayMeta = getBundleBadgeHtml(barang, false);
                        const activeCls = (idx === overlaySelectedIndex) ? ' overlay-kb-active' : '';

                        const hasPhoto = Boolean(String(barang.foto || barang.bundle_foto || '').trim());
                        const overlayThumbStyle = hasPhoto
                            ? 'width: 100%; aspect-ratio: 1 / 1; border-radius: 10px; background: #f8fafc; border: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: center; overflow: hidden; margin-bottom: 8px;'
                            : 'width: 100%; aspect-ratio: 1 / 1; border-radius: 10px; background: #eef2ff; color: #4338ca; font-weight: 700; font-size: 26px; display: flex; align-items: center; justify-content: center; overflow: hidden; margin-bottom: 8px;';

                        html += '<div class="col-xl-3 col-lg-4 col-md-6 col-sm-6">' +
                            '<div class="card h-100 shadow-sm border-0 position-relative overlay-product-item' + activeCls + '" tabindex="0" data-overlay-index="' + idx + '" data-kode="' + escapeHtml(barang.kode) + '" style="border-radius: 12px; cursor: pointer; transition: transform 0.15s, box-shadow 0.15s; background: #fff;" onclick="selectProductFromOverlay(\'' + escapeHtml(barang.kode) + '\')" onmouseover="this.style.transform=\'translateY(-3px)\'; this.style.boxShadow=\'0 8px 20px rgba(0,0,0,0.08)\'" onmouseout="this.style.transform=\'none\'; this.style.boxShadow=\'\'">' +
                                (inCartQty > 0 ? '<span class="badge bg-success position-absolute top-0 end-0 m-2 rounded-pill px-2 py-1 fs-7 shadow-sm" style="z-index:2;"><i class="fas fa-shopping-cart me-1"></i>' + inCartQty + '</span>' : '') +
                                '<div class="card-body p-3 d-flex flex-column justify-content-between">' +
                                    '<div style="min-width: 0;">' +
                                        '<div style="' + overlayThumbStyle + '">' + renderSalesProductThumb(barang, initials) + '</div>' +
                                        '<h6 class="mb-1 text-dark fw-bold text-truncate" title="' + escapeHtml(barang.nama) + '" style="font-size: 14px;">' + escapeHtml(barang.nama) + '</h6>' +
                                        (bOverlayMeta.badge ? '<div class="d-flex align-items-center gap-1 flex-wrap mb-1">' + bOverlayMeta.badge + '</div>' : '') +
                                        bOverlayMeta.components +
                                    '</div>' +
                                    '<div class="d-flex align-items-center justify-content-between pt-2 border-top mt-2 gap-2">' +
                                        '<div>' + bOverlayMeta.strike + '<span class="fw-bold text-primary fs-6">Rp ' + formattedHarga + '</span></div>' +
                                        '<div class="small ' + stockClass + ' text-end" style="font-size: 11.5px; white-space: nowrap;">Stok: ' + effective_stok + ' ' + escapeHtml(defaultSatuan.nama_satuan || barang.satuan || 'pcs') + '</div>' +
                                    '</div>' +
                                '</div>' +
                            '</div>' +
                        '</div>';
                    });
                    gridContainer.innerHTML = html + buildCatalogFooterHtml(false);
                    setupCatalogInfiniteScroll();
                } else {
                    // MODE LIST (Table Rows)
                    gridContainer.style.display = 'none';
                    tableWrapper.style.display = 'block';

                    let tableHtml = '';
                    filtered.forEach(function(barang, idx) {
                        const stok = parseInt(barang.stok || 0);
                        const defaultSatuan = barang.default_satuan || (barang.satuan_list && barang.satuan_list[0]) || {};
                        const konversi = (parseFloat(defaultSatuan.konversi || 1) || 1);
                        const effective_stok = Math.floor(stok / konversi);
                        const harga = parseInt(defaultSatuan.satuan_harga || barang.harga_jual || 0);
                        const formattedHarga = harga.toLocaleString('id-ID');

                        const inCart = (cart || []).find(function(c) { return c.kode === barang.kode; });
                        const inCartQty = inCart ? inCart.qty : 0;

                        const isLowStock = (effective_stok <= (window.LOW_STOCK_THRESHOLD || 5));
                        const stockBadge = isLowStock 
                            ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">' + effective_stok + '</span>'
                            : '<span class="badge bg-light text-dark border">' + effective_stok + '</span>';
                        const bTblMeta = getBundleBadgeHtml(barang, true);
                        const activeCls = (idx === overlaySelectedIndex) ? ' overlay-kb-active' : '';

                        tableHtml += '<tr class="overlay-product-item' + activeCls + '" tabindex="0" data-overlay-index="' + idx + '" data-kode="' + escapeHtml(barang.kode) + '" style="cursor: pointer;" onclick="selectProductFromOverlay(\'' + escapeHtml(barang.kode) + '\')">' +
                            '<td class="text-center text-muted fw-bold" style="font-size: 11.5px;">' + (idx + 1) + '</td>' +
                            '<td>' +
                                '<span class="badge bg-light text-secondary border font-monospace me-1" style="font-size: 10px; padding: 2px 4px;">' + escapeHtml(barang.kode) + '</span>' +
                                (barang.kode_bar ? '<span class="text-muted small" style="font-size: 10px;"><i class="fas fa-barcode me-1"></i>' + escapeHtml(barang.kode_bar) + '</span>' : '') +
                            '</td>' +
                            '<td>' +
                                '<div class="d-flex align-items-center gap-2">' +
                                    '<div style="width: ' + (Boolean(String(barang.foto || barang.bundle_foto || '').trim()) ? '44px; height: 44px; background: #f8fafc; border: 1px solid #e2e8f0; padding: 2px;' : '28px; height: 28px; background: #e0e7ff;') + ' border-radius: 6px; color: #4338ca; font-weight: 700; font-size: 11px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; overflow: hidden;">' +
                                        renderSalesProductThumb(barang, ((barang.nama || 'PR').trim().substring(0, 2).toUpperCase())) +
                                    '</div>' +
                                    '<div class="min-w-0">' +
                                        '<span class="text-dark fw-bold" style="font-size: 12.5px;">' + escapeHtml(barang.nama) + '</span>' +
                                        bTblMeta.badge +
                                        (inCartQty > 0 ? '<span class="badge bg-success rounded-pill ms-1.5" style="font-size: 9.5px; padding: 1px 5px;"><i class="fas fa-shopping-cart me-1"></i>' + inCartQty + ' di keranjang</span>' : '') +
                                        bTblMeta.components +
                                    '</div>' +
                                '</div>' +
                            '</td>' +
                            '<td><span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 10px; padding: 2px 6px;">' + escapeHtml(barang.kategori_nama || 'Umum') + '</span></td>' +
                            '<td class="text-center">' + stockBadge + '</td>' +
                            '<td><span class="text-muted" style="font-size: 11.5px;">' + escapeHtml(defaultSatuan.nama_satuan || barang.satuan || 'pcs') + '</span></td>' +
                            '<td class="text-end fw-bold text-primary font-monospace" style="font-size: 12.5px;">Rp ' + formattedHarga + '</td>' +
                            '<td class="text-center">' +
                                '<button type="button" tabindex="-1" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 py-0.5 fw-semibold" style="font-size: 11.5px;" title="Tambah ke Keranjang">' +
                                    '<i class="fas fa-plus me-1"></i> Pilih' +
                                '</button>' +
                            '</td>' +
                        '</tr>';
                    });
                    tableBody.innerHTML = tableHtml + buildCatalogFooterHtml(true);
                    setupCatalogInfiniteScroll();
                }
            }

            window.renderOverlayProducts = renderOverlayProducts;

            // Bind Overlay events
            const overlaySearchInput = document.getElementById('overlayProductSearchInput');
            const btnClearOverlay = document.getElementById('btnClearOverlaySearch');
            if (overlaySearchInput) {
                overlaySearchInput.addEventListener('input', function() {
                    overlaySearchTerm = (this.value || '').trim();
                    overlaySelectedIndex = -1;
                    if (btnClearOverlay) {
                        btnClearOverlay.style.display = overlaySearchTerm ? 'block' : 'none';
                    }
                    renderOverlayProducts();
                    scheduleSalesServerSearch(overlaySearchTerm, function() {
                        renderOverlayProducts();
                    });
                });

                overlaySearchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        const term = (this.value || '').trim().toLowerCase();
                        if (!term) return;
                        // Cek apakah ada exact match barcode atau kode
                        const exact = (dataBarang || []).find(function(b) {
                            return ((b.kode_bar || '').toLowerCase() === term) || ((b.kode || '').toLowerCase() === term);
                        });
                        if (exact) {
                            selectProductFromOverlay(exact.kode);
                        } else {
                            // Ambil item terpilih atau item pertama dari hasil filter
                            const activeEl = document.querySelector('#overlayProductList .overlay-product-item.overlay-kb-active, #overlayProductTableBody tr.overlay-product-item.overlay-kb-active, #overlayProductList .card, #overlayProductTable tbody tr');
                            if (activeEl) activeEl.click();
                        }
                    }
                });
            }

            if (btnClearOverlay && overlaySearchInput) {
                btnClearOverlay.addEventListener('click', function() {
                    overlaySearchInput.value = '';
                    overlaySearchTerm = '';
                    btnClearOverlay.style.display = 'none';
                    fetchSalesCatalogPage({ reset: true, q: '' });
                    overlaySearchInput.focus();
                });
            }

            // Scan Barcode from overlay
            const btnOverlayScan = document.getElementById('btnOverlayScanCamera');
            if (btnOverlayScan) {
                btnOverlayScan.addEventListener('click', function() {
                    if (typeof window.openCameraBarcodeScanner === 'function') {
                        window.openCameraBarcodeScanner({
                            title: 'Scan Barcode Katalog Produk',
                            allowModeSwitch: true,
                            restoreFocusTo: '#overlayProductSearchInput',
                            onScan: async function(barcode, _res, meta) {
                                const cleanBarcode = (barcode || '').trim().toLowerCase();
                                let found = (dataBarang || []).find(function(b) {
                                    return ((b.kode_bar || '').toLowerCase() === cleanBarcode) ||
                                           ((b.kode || '').toLowerCase() === cleanBarcode);
                                });
                                if (!found && cleanBarcode) {
                                    found = await ensureProductDetailLoaded({ barcode: barcode });
                                }
                                if (found) {
                                    if (overlaySearchInput) overlaySearchInput.value = '';
                                    overlaySearchTerm = '';
                                    if (btnClearOverlay) btnClearOverlay.style.display = 'none';
                                    selectProductFromOverlay(found.kode);
                                } else {
                                    if (overlaySearchInput) {
                                        overlaySearchInput.value = barcode;
                                        overlaySearchTerm = barcode;
                                        if (btnClearOverlay) btnClearOverlay.style.display = 'block';
                                        renderOverlayProducts();
                                    }
                                    if (meta && meta.mode === 'continuous') {
                                        alert('Produk dengan barcode "' + barcode + '" tidak ditemukan.');
                                    }
                                }
                            }
                        });
                    }
                });
            }

            // Shortcut F5 Desktop: Lompat langsung ke panel pembayaran kanan -> kolom pelanggan
            window.focusPaymentCustomerColumn = function() {
                const overlayEl = document.getElementById('modalProductSearchOverlay');
                if (overlayEl && (overlayEl.classList.contains('show') || overlayEl.style.display === 'block')) {
                    overlaySuppressReturnFocus = true;
                    closeSearchOverlay();
                }

                if (window.innerWidth <= 768 && typeof openPaymentFromMobile === 'function') {
                    openPaymentFromMobile();
                }

                const paymentCol = document.getElementById('posPaymentMainColumn');
                const paymentBody = paymentCol ? paymentCol.querySelector('.pos-payment-body') : null;
                if (paymentBody) {
                    paymentBody.scrollTop = 0;
                }

                const contactWrap = document.getElementById('posCustomerContactFieldsWrap');
                const custNameInput = document.getElementById('modalCustomerName');
                const changeCustBtn = document.getElementById('btnChangeActiveCustomer');
                const isContactVisible = custNameInput && (!contactWrap || contactWrap.style.display !== 'none') && custNameInput.offsetParent !== null;

                setTimeout(function() {
                    if (isContactVisible) {
                        custNameInput.focus();
                        if (typeof custNameInput.select === 'function') {
                            custNameInput.select();
                        }
                    } else if (changeCustBtn) {
                        changeCustBtn.focus();
                    } else if (paymentCol) {
                        const fallbackTarget = document.getElementById('modalPaymentAmount') || document.getElementById('paymentMethod');
                        if (fallbackTarget) fallbackTarget.focus();
                    }
                    if (paymentCol) {
                        paymentCol.classList.remove('pos-payment-f5-flash');
                        void paymentCol.offsetWidth;
                        paymentCol.classList.add('pos-payment-f5-flash');
                    }
                }, 40);
            };

            // Global Shortcuts: F1 (Toggle Overlay Katalog), F5 (Kolom Pelanggan Pembayaran), & F2 (Submit Bayar)
            document.addEventListener('keydown', function(e) {
                const scannerModalEl = document.getElementById('cameraBarcodeScannerModal');
                const isScannerOpen = scannerModalEl && scannerModalEl.classList.contains('show');

                if (e.key === 'F1') {
                    e.preventDefault();
                    if (isScannerOpen && typeof window.BarcodeScannerModule !== 'undefined') {
                        window.BarcodeScannerModule.close();
                    }
                    const overlayEl = document.getElementById('modalProductSearchOverlay');
                    const isShown = overlayEl && (overlayEl.classList.contains('show') || overlayEl.style.display === 'block');
                    if (isShown) {
                        closeSearchOverlay();
                    } else {
                        openSearchOverlay();
                    }
                } else if (e.key === 'F5' && !e.ctrlKey && !e.metaKey && !e.altKey) {
                    e.preventDefault();
                    if (isScannerOpen && typeof window.BarcodeScannerModule !== 'undefined') {
                        window.BarcodeScannerModule.close();
                    }
                    window.focusPaymentCustomerColumn();
                } else if (e.key === 'F2') {
                    e.preventDefault();
                    if (isScannerOpen && typeof window.BarcodeScannerModule !== 'undefined') {
                        window.BarcodeScannerModule.close();
                    }
                    if (typeof submitPaymentDirect === 'function') {
                        submitPaymentDirect();
                    } else {
                        submitPayment();
                    }
                }
            });

            // Expose globally to window object
            window.renderDesktopCartItems = renderDesktopCartItems;
            window.updateMobileKasirPintarCart = updateMobileKasirPintarCart;
            window.renderMobileProductList = renderMobileProductList;
            window.toggleCatalogViewMode = toggleCatalogViewMode;
            window.updateCartQtyDirect = updateCartQtyDirect;
            window.stepMobileCartQty = stepMobileCartQty;
            window.openMobileCartDrawer = openMobileCartDrawer;
            window.closeMobilePaymentScreen = closeMobilePaymentScreen;
            window.returnFromPaymentToCart = returnFromPaymentToCart;
            window.submitPaymentDirect = submitPaymentDirect;
            window.setUangPas = setUangPas;
            window.addPaymentQuickCash = addPaymentQuickCash;

            // Immediately render desktop cart items so cart list appears right away
            if (typeof renderDesktopCartItems === 'function') {
                renderDesktopCartItems();
            }

            // Cegah tombol Back browser/HP kembali ke halaman login setelah login langsung ke Kasir
            if (window.history && window.history.pushState) {
                const fromAuth = (document.referrer || '').indexOf('/auth/') !== -1 || window.history.length <= 2;
                if (fromAuth) {
                    window.history.replaceState({ posSalesGuard: true }, '', window.location.href);
                    window.history.pushState({ posSalesGuard: true }, '', window.location.href);
                }
                window.addEventListener('popstate', function() {
                    if (document.body.classList.contains('pos-payment-sheet-open') && typeof returnFromPaymentToCart === 'function') {
                        returnFromPaymentToCart();
                        window.history.pushState({ posSalesGuard: true }, '', window.location.href);
                        return;
                    }
                    const searchOverlay = document.getElementById('searchOverlay');
                    if (searchOverlay && searchOverlay.classList.contains('show') && typeof closeSearchOverlay === 'function') {
                        closeSearchOverlay();
                        window.history.pushState({ posSalesGuard: true }, '', window.location.href);
                        return;
                    }
                    if (fromAuth) {
                        window.history.pushState({ posSalesGuard: true }, '', window.location.href);
                    }
                });
            }
        });
    </script>
    <script src="../../assets/js/modules/sales/offline-queue.js?v=<?php echo filemtime(__DIR__ . '/../../assets/js/modules/sales/offline-queue.js'); ?>"></script>
</body>
</html>


