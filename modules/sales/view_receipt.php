<?php
// Public / Online Receipt Viewer for Customer & Staff
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/config/printers/sales.php';
require_once dirname(__DIR__, 2) . '/config/printers/transaction_layout.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';

// Fetch settings (will be refined once sale's tenant_id & store_id are known)
$settings = getStoreSettings($conn);

$nomor_struk = isset($_GET['nomor_struk']) ? trim($_GET['nomor_struk']) : '';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$sale = null;

if (!empty($nomor_struk) || $id > 0) {
    $vrTenantId = getCurrentTenantId();
    $vrStoreId = getCurrentStoreId();
    $vrScopeTd = $vrTenantId > 0 ? (" AND td.tenant_id = " . (int)$vrTenantId . ($vrStoreId > 0 ? " AND td.store_id = " . (int)$vrStoreId : "")) : "";
    $vrScopePj = $vrTenantId > 0 ? (" AND tenant_id = " . (int)$vrTenantId . ($vrStoreId > 0 ? " AND store_id = " . (int)$vrStoreId : "")) : "";

    if (!empty($nomor_struk)) {
        $nomor_struk_esc = $conn->real_escape_string($nomor_struk);
        $where_td = "td.nomor_struk = '$nomor_struk_esc'" . $vrScopeTd;
        $where_pj = "nomor_struk = '$nomor_struk_esc'" . $vrScopePj;
    } else {
        $where_pj = "id = $id" . $vrScopePj;
        $pj_check = $conn->query("SELECT nomor_struk, tenant_id, store_id FROM penjualan WHERE id = $id" . $vrScopePj . " LIMIT 1");
        $pjChkRow = $pj_check ? $pj_check->fetch_assoc() : null;
        $ns = $pjChkRow ? $pjChkRow['nomor_struk'] : '';
        $ns_esc = $conn->real_escape_string($ns);
        $where_td = "td.nomor_struk = '$ns_esc'" . $vrScopeTd;
    }

    $td_res = $conn->query("SELECT * FROM transaksi_detail td WHERE $where_td ORDER BY id ASC");
    if ($td_res && $td_res->num_rows > 0) {
        $items = [];
        $total_raw = 0;
        $total_dpp_vr = 0;
        $total_pajak_vr = 0;
        $customer_name = '';
        $kasir_name = '';
        $date = '';
        $actual_nomor_struk = '';
        $bundleCompVr = [];

        $nsForBundle = !empty($nomor_struk) ? $conn->real_escape_string($nomor_struk) : ($ns_esc ?? '');
        if ($nsForBundle !== '') {
            $bsdVr = @$conn->query("SELECT bsd.transaksi_detail_id, p.nama, bsd.quantity_per_bundle AS qty_per_bundle, (bsd.quantity_per_bundle * bsd.bundle_qty) AS qty_total, bsd.satuan_digunakan AS satuan FROM bundle_sales_detail bsd LEFT JOIN produk p ON bsd.component_product_id = p.id WHERE bsd.nomor_struk = '$nsForBundle' ORDER BY bsd.id ASC");
            if ($bsdVr) {
                while ($br = $bsdVr->fetch_assoc()) {
                    $k = (int)$br['transaksi_detail_id'];
                    if (!isset($bundleCompVr[$k])) $bundleCompVr[$k] = [];
                    $bundleCompVr[$k][] = [
                        'nama' => $br['nama'] ?? 'Komponen',
                        'qty_per_bundle' => (float)$br['qty_per_bundle'],
                        'qty_total' => (float)$br['qty_total'],
                        'satuan' => $br['satuan'] ?? 'pcs',
                    ];
                }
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
                'bundle_components' => $bundleCompVr[$tdId] ?? [],
                'satuan' => $row['satuan_digunakan'] ?? ''
            ];
            $total_raw += ((float)$row['harga_jual'] * (int)$row['jumlah']) - (float)($row['diskon'] ?? 0);
            $total_dpp_vr += $dppVal;
            $total_pajak_vr += $pjkVal;
            $customer_name = $row['nama_pelanggan'];
            $customer_level_name = $row['nama_level_pelanggan'] ?? '';
            $kasir_name = $row['nama_kasir'] ?? '';
            $date = $row['tanggal_transaksi'];
            $actual_nomor_struk = $row['nomor_struk'];
        }

        $pj_res = $conn->query("SELECT * FROM penjualan WHERE $where_pj LIMIT 1");
        $pj = ($pj_res && $pj_res->num_rows > 0) ? $pj_res->fetch_assoc() : [];
        if (empty($customer_level_name) && !empty($pj['nama_level_pelanggan'])) {
            $customer_level_name = $pj['nama_level_pelanggan'];
        }
        $pjSumVr = $conn->query("SELECT COALESCE(SUM(total),0) AS tot, COALESCE(SUM(tax),0) AS tx, COALESCE(SUM(dpp_total),0) AS dpp FROM penjualan WHERE " . (!empty($actual_nomor_struk) ? "nomor_struk = '" . $conn->real_escape_string($actual_nomor_struk) . "'" : $where_pj));
        $vrSum = ($pjSumVr && $pjSumVr->num_rows > 0) ? $pjSumVr->fetch_assoc() : [];
        $pjTotalAll = (float)($vrSum['tot'] ?? 0);
        $pjTaxAll = (float)($vrSum['tx'] ?? 0);
        $pjDppAll = (float)($vrSum['dpp'] ?? 0);

        $sale = [
            'receipt_number' => $actual_nomor_struk ?: $nomor_struk,
            'customer_name' => $customer_name,
            'customer_level_name' => $customer_level_name,
            'cashier_name' => $kasir_name,
            'date' => $date ?: ($pj['tanggal'] ?? date('Y-m-d H:i:s')),
            'payment_method' => $pj['metode_pembayaran'] ?? 'cash',
            'biaya_ongkir' => (float)($pj['biaya_ongkir'] ?? 0),
            'rounding_amount' => (float)($pj['pembulatan'] ?? 0),
            'total_raw' => $total_raw,
            'total_dpp' => $pjDppAll > 0 ? $pjDppAll : $total_dpp_vr,
            'total_pajak' => $pjTaxAll > 0 ? $pjTaxAll : $total_pajak_vr,
            'pajak_persen_summary' => $pj['pajak_persen_summary'] ?? '',
            'pajak_status_inklusif' => $pj['pajak_status_inklusif'] ?? 'none',
            'total' => ($pjTotalAll > 0 ? ($pjTotalAll + (float)($pj['biaya_ongkir'] ?? 0) + (float)($pj['pembulatan'] ?? 0)) : (float)($pj['total'] ?? $total_raw)),
            'payment' => (float)($pj['bayar'] ?? $pj['uang_tunai'] ?? ($pj['total'] ?? $total_raw)),
            'change' => (float)($pj['kembalian'] ?? 0),
            'split_cash' => (float)($pj['split_cash'] ?? $pj['uang_tunai'] ?? 0),
            'split_non_tunai' => (float)($pj['split_non_tunai'] ?? $pj['uang_non_tunai'] ?? 0),
            'split_method' => $pj['split_method'] ?? $pj['metode_non_tunai'] ?? 'Transfer',
            'diskon_transaksi' => (float)($pj['diskon_transaksi'] ?? 0),
            'status' => (string)($pj['status'] ?? 'completed'),
            'cancelled_at' => (string)($pj['cancelled_at'] ?? ''),
            'cancelled_by_name' => (string)($pj['cancelled_by_name'] ?? ''),
            'cancel_reason' => (string)($pj['cancel_reason'] ?? ''),
            'items' => $items
        ];
    }
}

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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Struk Transaksi - <?php echo htmlspecialchars($settings['nama_toko']); ?></title>
    <link rel="stylesheet" href="../../assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../../assets/vendor/fontawesome/css/all.min.css">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            background-color: #00875a;
            color: #1f2937;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Top App Bar (Kasir Pintar Style) */
        .app-header {
            background-color: #00875a;
            color: #ffffff;
            height: 56px;
            padding: 0 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .app-header .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .app-header .header-title {
            font-size: 19px;
            font-weight: 700;
            letter-spacing: 0.5px;
            color: #ffffff;
        }
        .app-header .btn-icon {
            background: transparent;
            border: none;
            color: #ffffff;
            font-size: 19px;
            cursor: pointer;
            padding: 8px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: background 0.15s ease;
        }
        .app-header .btn-icon:hover, .app-header .btn-icon:active {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
        }
        .app-header .header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Content Area */
        .main-container {
            flex: 1;
            padding: 12px 14px 40px 14px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }

        .receipt-wrapper {
            width: 100%;
            max-width: 380px;
            filter: drop-shadow(0 4px 14px rgba(0,0,0,0.22));
        }

        /* Thermal Paper Sawtooth Tear Top */
        .receipt-sawtooth-top {
            height: 9px;
            width: 100%;
            background: linear-gradient(135deg, #ffffff 5px, transparent 0), linear-gradient(-135deg, #ffffff 5px, transparent 0);
            background-position: left bottom;
            background-repeat: repeat-x;
            background-size: 10px 9px;
            margin-bottom: -1px;
        }

        .receipt-card {
            background: #ffffff;
            padding: 20px 20px 30px 20px;
            border-radius: 0 0 6px 6px;
            color: #000000;
        }

        .dashed-line {
            border-top: 1.5px dashed #444444;
            margin: 10px 0;
        }

        /* Custom Modal Pilih Jenis Struk */
        #pilihJenisStrukModal .modal-content {
            border: none;
            border-radius: 20px;
            box-shadow: 0 20px 45px rgba(0,0,0,0.3);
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

        @media print {
            body {
                background: #ffffff !important;
            }
            .app-header, .no-print {
                display: none !important;
            }
            .main-container {
                padding: 0 !important;
            }
            .receipt-wrapper {
                max-width: 100% !important;
                filter: none !important;
            }
            .receipt-sawtooth-top {
                display: none !important;
            }
            .receipt-card {
                padding: 0 !important;
            }
        }
    </style>
</head>
<body>

    <!-- Header bar matching Screenshot 1 -->
    <header class="app-header">
        <div class="header-left">
            <a href="javascript:history.length > 1 ? history.back() : window.close()" class="btn-icon" title="Kembali">
                <i class="fas fa-arrow-left"></i>
            </a>
            <span class="header-title">STRUK</span>
        </div>
        <div class="header-actions">
            <button type="button" class="btn-icon" id="btnDownload" onclick="downloadReceiptImage()" title="Download Gambar Struk">
                <i class="fas fa-download"></i>
            </button>
            <button type="button" class="btn-icon" onclick="openJenisStrukModal()" title="Bagikan Struk">
                <i class="fas fa-share-alt"></i>
            </button>
            <div class="dropdown">
                <button type="button" class="btn-icon" data-bs-toggle="dropdown" aria-expanded="false" title="Menu Lainnya">
                    <i class="fas fa-ellipsis-v"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow" style="border-radius: 12px; font-size: 14px; border: none;">
                    <li><a class="dropdown-item py-2" href="javascript:void(0)" onclick="printReceiptSmart(this)"><i class="fas fa-print me-2 text-primary"></i> Cetak Struk</a></li>
                    <li><a class="dropdown-item py-2" href="javascript:void(0)" onclick="copyReceiptLink()"><i class="fas fa-link me-2 text-info"></i> Salin Tautan Struk</a></li>
                </ul>
            </div>
        </div>
    </header>

    <!-- Content Area -->
    <main class="main-container">
        <div class="receipt-wrapper" id="receiptCaptureWrapper">
            <?php if (!$sale): ?>
                <div class="receipt-sawtooth-top"></div>
                <div class="receipt-card text-center py-5">
                    <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                    <h5 class="fw-bold">Struk Tidak Ditemukan</h5>
                    <p class="text-muted small">Data transaksi nomor <strong><?php echo htmlspecialchars($nomor_struk ?: $id); ?></strong> tidak tersedia atau belum tersimpan.</p>
                </div>
            <?php else: 
                $tgl_transaksi = strtotime($sale['date'] ?? date('Y-m-d H:i:s'));
                $kasir_name = !empty($sale['cashier_name']) ? $sale['cashier_name'] : 'Kasir';
                $customer_name = !empty($sale['customer_name']) ? $sale['customer_name'] : 'Umum';
                $total_diskon = 0;
            ?>
                <!-- Sawtooth Top -->
                <div class="receipt-sawtooth-top"></div>

                <!-- Receipt Paper Card -->
                <div class="receipt-card" id="receiptPaperCard">
                    <!-- Store Header -->
                    <div style="text-align: center; font-family: <?php echo $headFF; ?>;">
                        <?php if (!empty($settings['logo_toko'])): ?>
                            <?php echo renderStoreLogoReceiptHtml($settings['logo_toko'], '55px', '160px'); ?>
                        <?php endif; ?>
                        <h4 style="font-size: 17px; font-weight: 700; margin-bottom: 3px; letter-spacing: 0.3px; text-transform: uppercase;">
                            <?php echo htmlspecialchars($settings['nama_toko']); ?>
                        </h4>
                        <?php if (!empty($settings['alamat_toko'])): ?>
                            <div style="font-size: 13px; color: #222; line-height: 1.35; margin-bottom: 3px;">
                                <?php echo nl2br(htmlspecialchars($settings['alamat_toko'])); ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($settings['no_tlp_toko'])): ?>
                            <div style="font-size: 13px; color: #222;">
                                Telp: <?php echo htmlspecialchars($settings['no_tlp_toko']); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Dashed line -->
                    <div class="dashed-line"></div>

                    <!-- Info: Date & Cashier / Customer -->
                    <table style="width: 100%; font-size: 13.5px; line-height: 1.35;" cellpadding="0" cellspacing="0">
                        <tr>
                            <td style="vertical-align: top; text-align: left; width: 50%;">
                                <div><?php echo date('Y-m-d', $tgl_transaksi); ?></div>
                                <div><?php echo date('H:i:s', $tgl_transaksi); ?></div>
                            </td>
                            <td style="vertical-align: top; text-align: right; width: 50%;">
                                <div>Kasir : <?php echo htmlspecialchars($kasir_name); ?></div>
                                <div>Pelanggan : <?php echo htmlspecialchars($customer_name); ?><?php if (!empty($customer_level_name)): ?> <span style="font-size: 11px; color: #555;">(<?php echo htmlspecialchars($customer_level_name); ?>)</span><?php endif; ?></div>
                            </td>
                        </tr>
                    </table>

                    <?php $vr_receipt = $sale['receipt_number'] ?? ($sale['nomor_struk'] ?? ''); ?>
                    <?php if (!empty($vr_receipt)): ?>
                    <div style="text-align: center; margin: 6px 0 2px 0; font-weight: bold; font-size: 14px; letter-spacing: 0.5px; color: #000;">
                        No: <?php echo htmlspecialchars($vr_receipt); ?>
                    </div>
                    <?php endif; ?>
                    <?php
                        echo renderReceiptCancellationBannerHtml(
                            $vr_receipt,
                            $sale['status'] ?? 'completed',
                            $sale['cancelled_by_name'] ?? '',
                            $sale['cancelled_at'] ?? '',
                            $sale['cancel_reason'] ?? ''
                        );
                    ?>

                    <!-- Dashed line -->
                    <div class="dashed-line"></div>

                    <!-- Items list -->
                    <div style="margin: 8px 0;">
                        <?php 
                            $total_diskon = 0;
                            $gross_subtotal = 0;
                        ?>
                        <?php if (!empty($sale['items'])): ?>
                            <?php foreach ($sale['items'] as $item): 
                                $item_discount = floatval($item['discount'] ?? 0);
                                $item_gross = floatval($item['gross_total'] ?? ($item['subtotal'] + $item_discount));
                                $total_diskon += $item_discount;
                                $gross_subtotal += $item_gross;
                            ?>
                                <div style="margin-bottom: 8px;">
                                    <div style="font-weight: 700; font-size: 14px; margin-bottom: 2px;">
                                        <?php 
                                            echo htmlspecialchars($item['name']); 
                                            if (!empty($item['satuan'])) {
                                                echo ' (' . htmlspecialchars($item['satuan']) . ')';
                                            }
                                            if (!empty($item['is_bundle'])) {
                                                echo ' <span class="badge bg-warning text-dark" style="font-size:10px;">PAKET</span>';
                                            }
                                        ?>
                                    </div>
                                    <?php if (!empty($item['is_bundle']) && !empty($item['bundle_components'])): ?>
                                    <div style="font-size: 11.5px; color: #555; padding-left: 8px; margin-bottom: 3px;">
                                        <?php foreach ($item['bundle_components'] as $bcomp): ?>
                                            <div>- <?php echo rtrim(rtrim(number_format((float)($bcomp['qty_total'] ?? $bcomp['qty_per_bundle'] ?? 1), 2, ',', '.'), '0'), ','); ?> <?php echo htmlspecialchars($bcomp['satuan'] ?? ''); ?> <?php echo htmlspecialchars($bcomp['nama'] ?? ''); ?></div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php endif; ?>
                                    <table style="width: 100%; font-size: 13.5px;" cellpadding="0" cellspacing="0">
                                        <tr>
                                            <td style="width: 60%; text-align: left;">
                                                <?php echo $item['quantity']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?>
                                            </td>
                                            <td style="width: 40%; text-align: right; white-space: nowrap;">
                                                Rp <?php echo number_format($item_gross, 0, ',', '.'); ?>
                                            </td>
                                        </tr>
                                        <?php if ($item_discount > 0): ?>
                                            <tr style="color: #555;">
                                                <td>Diskon</td>
                                                <td style="text-align: right;">- Rp <?php echo number_format($item_discount, 0, ',', '.'); ?></td>
                                            </tr>
                                        <?php endif; ?>
                                    </table>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Dashed line -->
                    <div class="dashed-line"></div>

                    <!-- Totals -->
                    <?php
                        $diskon_transaksi = floatval($sale['diskon_transaksi'] ?? 0);
                        $total_raw = $gross_subtotal > 0 ? $gross_subtotal : ($sale['total_raw'] ?? $sale['total']);
                        $rounding_amount = $sale['rounding_amount'] ?? 0;
                        $biaya_ongkir = $sale['biaya_ongkir'] ?? 0;
                        $total_final = $sale['total'] ?? ($total_raw - $total_diskon - $diskon_transaksi + $biaya_ongkir + $rounding_amount);
                        $payment_method = strtolower($sale['payment_method'] ?? 'cash');
                    ?>
                    <table style="width: 100%; font-size: 13.5px; line-height: 1.45;" cellpadding="0" cellspacing="0">
                        <tr>
                            <td>Sub Total</td>
                            <td style="text-align: right;">Rp <?php echo number_format($total_raw, 0, ',', '.'); ?></td>
                        </tr>
                        <?php if ($total_diskon > 0): ?>
                            <tr>
                                <td>Diskon Produk</td>
                                <td style="text-align: right;">- Rp <?php echo number_format($total_diskon, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if ($diskon_transaksi > 0): ?>
                            <tr>
                                <td>Diskon Transaksi</td>
                                <td style="text-align: right;">- Rp <?php echo number_format($diskon_transaksi, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php
                            $vr_dpp = floatval($sale['total_dpp'] ?? 0);
                            $vr_pajak = floatval($sale['total_pajak'] ?? 0);
                            $vr_rate_lbl = trim((string)($sale['pajak_persen_summary'] ?? ''));
                            $vr_mode_lbl = trim((string)($sale['pajak_status_inklusif'] ?? ''));
                        ?>
                        <?php if ($vr_pajak > 0): ?>
                            <?php if ($vr_dpp > 0): ?>
                                <tr>
                                    <td>DPP</td>
                                    <td style="text-align: right;">Rp <?php echo number_format($vr_dpp, 0, ',', '.'); ?></td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <td>Pajak<?php echo $vr_rate_lbl !== '' ? ' (' . htmlspecialchars($vr_rate_lbl) . ($vr_mode_lbl === 'inclusive' ? ' Incl' : '') . ')' : ''; ?></td>
                                <td style="text-align: right;">Rp <?php echo number_format($vr_pajak, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if ($biaya_ongkir > 0): ?>
                            <tr>
                                <td>Ongkir</td>
                                <td style="text-align: right;">+ Rp <?php echo number_format($biaya_ongkir, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if ($rounding_amount > 0): ?>
                            <tr>
                                <td>Pembulatan</td>
                                <td style="text-align: right;">+ Rp <?php echo number_format($rounding_amount, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr style="font-weight: 700; font-size: 15px;">
                            <td style="padding-top: 5px;">Total</td>
                            <td style="text-align: right; padding-top: 5px;">Rp <?php echo number_format($total_final, 0, ',', '.'); ?></td>
                        </tr>
                        <?php if ($payment_method === 'cash'): ?>
                            <tr>
                                <td style="padding-top: 5px;">Bayar (Cash)</td>
                                <td style="text-align: right; padding-top: 5px;">Rp <?php echo number_format($sale['payment'] ?? $total_final, 0, ',', '.'); ?></td>
                            </tr>
                            <?php if (($sale['change'] ?? 0) > 0): ?>
                                <tr>
                                    <td>Kembali</td>
                                    <td style="text-align: right;">Rp <?php echo number_format($sale['change'] ?? 0, 0, ',', '.'); ?></td>
                                </tr>
                            <?php endif; ?>
                        <?php elseif ($payment_method === 'split'): ?>
                            <tr>
                                <td style="padding-top: 5px;">Tunai (Cash)</td>
                                <td style="text-align: right; padding-top: 5px;">Rp <?php echo number_format($sale['split_cash'] ?? 0, 0, ',', '.'); ?></td>
                            </tr>
                            <tr>
                                <td><?php echo strtoupper($sale['split_method'] ?? 'Non-Tunai'); ?></td>
                                <td style="text-align: right;">Rp <?php echo number_format($sale['split_non_tunai'] ?? 0, 0, ',', '.'); ?></td>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <td style="padding-top: 5px;">Bayar (<?php echo strtoupper($payment_method); ?>)</td>
                                <td style="text-align: right; padding-top: 5px;">Rp <?php echo number_format($total_final, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endif; ?>
                    </table>

                    <?php if (!empty($settings['footer_struk'])): ?>
                        <!-- Dashed line -->
                        <div class="dashed-line"></div>
                        <div style="text-align: center; font-size: 13px; color: #333; margin-top: 6px; padding-bottom: 12px;">
                            <?php echo htmlspecialchars($settings['footer_struk']); ?>
                        </div>
                    <?php else: ?>
                        <div style="padding-bottom: 12px;"></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Modal Pilih Jenis Struk (Screenshot 2) -->
    <div class="modal fade" id="pilihJenisStrukModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 360px; margin: 1.5rem auto;">
            <div class="modal-content">
                <div class="modal-body p-4">
                    <h5 class="text-center mb-4" style="font-size: 16px; font-weight: 800; color: #1e293b; letter-spacing: 0.5px;">
                        PILIH JENIS STRUK
                    </h5>
                    
                    <div class="d-flex flex-column gap-3 mb-4">
                        <!-- Option 1: Gambar -->
                        <label class="jenis-struk-card d-flex align-items-start" for="jenisStrukGambar">
                            <div class="me-3 mt-1">
                                <input class="form-check-input custom-radio-teal" type="radio" name="jenis_struk_opt" id="jenisStrukGambar" value="gambar" checked>
                            </div>
                            <div class="flex-grow-1">
                                <div style="font-size: 15px; font-weight: 700; color: #1e293b;">Gambar</div>
                                <div class="text-muted" style="font-size: 12px; line-height: 1.35; margin-top: 2px;">
                                    Cocok untuk transaksi dengan sedikit data barang
                                </div>
                            </div>
                        </label>

                        <!-- Option 2: Link -->
                        <label class="jenis-struk-card d-flex align-items-start" for="jenisStrukLink">
                            <div class="me-3 mt-1">
                                <input class="form-check-input custom-radio-teal" type="radio" name="jenis_struk_opt" id="jenisStrukLink" value="link">
                            </div>
                            <div class="flex-grow-1">
                                <div style="font-size: 15px; font-weight: 700; color: #1e293b;">Link</div>
                                <div class="text-muted" style="font-size: 12px; line-height: 1.35; margin-top: 2px;">
                                    Tautan struk online yang dapat dibuka pelanggan
                                </div>
                            </div>
                        </label>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="button" class="btn flex-fill" data-bs-dismiss="modal" style="background-color: #f1f5f9; color: #1e293b; font-weight: 700; font-size: 13.5px; border-radius: 25px; padding: 10px 0; border: none;">
                            BATAL
                        </button>
                        <button type="button" class="btn flex-fill" id="btnLanjutkanAction" onclick="handleContinueShare()" style="background-color: #00875a; color: #ffffff; font-weight: 700; font-size: 13.5px; border-radius: 25px; padding: 10px 0; border: none;">
                            LANJUTKAN
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/vendor/html2pdf/html2pdf.bundle.min.js"></script>
    <script src="../../assets/vendor/html2canvas/html2canvas.min.js"></script>
    <script>
        const receiptNo = <?php echo json_encode($sale['receipt_number'] ?? 'Struk'); ?>;
        const storeName = <?php echo json_encode($settings['nama_toko'] ?? 'POS'); ?>;
        const currentUrl = window.location.href;

        function renderElementToCanvas(element, options) {
            options = options || {};
            const scale = options.scale || 2.2;
            const bg = options.backgroundColor || '#ffffff';

            return new Promise(function(resolve, reject) {
                if (!element) {
                    return reject(new Error('Konten struk tidak ditemukan.'));
                }

                const h2c = window.__h2c_orig || window.html2canvas;
                if (typeof h2c === 'function') {
                    return h2c(element, {
                        scale: scale,
                        useCORS: true,
                        backgroundColor: bg,
                        logging: false
                    }).then(resolve).catch(reject);
                }

                if (typeof window.html2pdf === 'function') {
                    try {
                        var worker = html2pdf().set({
                            html2canvas: {
                                scale: scale,
                                backgroundColor: bg,
                                useCORS: true,
                                logging: false
                            }
                        }).from(element).toCanvas();

                        if (worker && typeof worker.get === 'function') {
                            return worker.get('canvas').then(function(canvas) {
                                if (canvas) resolve(canvas);
                                else reject(new Error('Gagal merender canvas dari html2pdf.'));
                            }).catch(reject);
                        }
                    } catch (e) {
                        console.error('[renderElementToCanvas] html2pdf error:', e);
                    }
                }

                reject(new Error('Pustaka pembuat gambar struk belum dimuat.'));
            });
        }

        function openJenisStrukModal() {
            const modalEl = document.getElementById('pilihJenisStrukModal');
            if (modalEl) {
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            }
        }

        function downloadReceiptImage() {
            const captureEl = document.getElementById('receiptCaptureWrapper');
            if (!captureEl) return;

            const btn = document.getElementById('btnDownload');
            const origIcon = btn ? btn.innerHTML : '';
            if (btn) btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

            renderElementToCanvas(captureEl, {
                scale: 2.2,
                backgroundColor: '#ffffff'
            }).then(function(canvas) {
                if (btn) btn.innerHTML = origIcon;
                canvas.toBlob(function(blob) {
                    if (!blob) return alert('Gagal membuat gambar struk!');
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(blob);
                    link.download = 'Struk-' + receiptNo + '.png';
                    document.body.appendChild(link);
                    link.click();
                    setTimeout(function() {
                        document.body.removeChild(link);
                        URL.revokeObjectURL(link.href);
                    }, 200);
                }, 'image/png');
            }).catch(function(err) {
                if (btn) btn.innerHTML = origIcon;
                console.error(err);
                alert('Gagal mendownload struk: ' + err.message);
            });
        }

        function copyReceiptLink() {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(currentUrl).then(function() {
                    alert('Tautan struk berhasil disalin ke clipboard!');
                });
            } else {
                prompt('Salin tautan struk berikut:', currentUrl);
            }
        }

        function handleContinueShare() {
            const selectedOpt = document.querySelector('input[name="jenis_struk_opt"]:checked');
            const mode = selectedOpt ? selectedOpt.value : 'gambar';

            const modalEl = document.getElementById('pilihJenisStrukModal');
            const modalInstance = bootstrap.Modal.getInstance(modalEl);
            if (modalInstance) modalInstance.hide();

            if (mode === 'link') {
                const shareText = 'Berikut tautan struk belanja Anda dari ' + storeName + ':\n' + currentUrl;
                if (navigator.share) {
                    navigator.share({
                        title: 'Struk ' + receiptNo,
                        text: shareText,
                        url: currentUrl
                    }).catch(function(err) {
                        if (err.name !== 'AbortError') copyReceiptLink();
                    });
                } else {
                    copyReceiptLink();
                }
            } else {
                // Gambar
                const captureEl = document.getElementById('receiptCaptureWrapper');
                if (!captureEl) return;

                renderElementToCanvas(captureEl, {
                    scale: 2.2,
                    backgroundColor: '#ffffff'
                }).then(async function(canvas) {
                    canvas.toBlob(async function(blob) {
                        if (!blob) return alert('Gagal membuat gambar struk!');
                        const file = new File([blob], 'Struk-' + receiptNo + '.png', { type: 'image/png' });

                        if (navigator.canShare && navigator.canShare({ files: [file] })) {
                            try {
                                await navigator.share({
                                    title: 'Struk ' + receiptNo,
                                    text: 'Struk Transaksi ' + storeName,
                                    files: [file]
                                });
                                return;
                            } catch (e) {
                                if (e.name === 'AbortError') return;
                            }
                        }

                        // Fallback download & copy
                        downloadReceiptImage();
                    }, 'image/png');
                });
            }
        }
    </script>
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/js/print-service-client.js?v=20261214"></script>
    <script>
        function printReceiptSmart(triggerEl) {
            if (typeof window.PrintServiceClient === 'undefined' || !receiptNo) {
                window.print();
                return;
            }
            window.PrintServiceClient.printDocument({
                docType: 'reprint',
                docRef: receiptNo,
                triggerButton: triggerEl || null,
                allowBrowserFallback: true,
                browserPrintFn: function() { window.print(); },
                onSuccess: function(res) {
                    if (res && res.mode !== 'browser_print') {
                        alert(res.message || 'Struk berhasil dikirim ke printer.');
                    }
                },
                onError: function(errMsg) {
                    alert(errMsg || 'Gagal mencetak struk.');
                }
            });
        }
    </script>
</body>
</html>
