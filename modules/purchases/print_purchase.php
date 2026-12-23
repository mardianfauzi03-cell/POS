<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/price_calculator.php';
require_once __DIR__ . '/../../helpers/store_helper.php';
require_once __DIR__ . '/../../helpers/creator_identity_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'purchases'
enforceMenuAccess($conn, 'purchases');

function print_purchase_column_exists($conn, $column_name) {
        $sql = "SELECT 1
                        FROM information_schema.columns
                        WHERE table_schema = DATABASE()
                            AND table_name = 'pembelian'
                            AND column_name = ?
                        LIMIT 1";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
                return false;
        }
        $stmt->bind_param('s', $column_name);
        $stmt->execute();
        $result = $stmt->get_result();
        $exists = $result && $result->num_rows > 0;
        $stmt->close();
        return $exists;
}

$no_sj = $_GET['no_sj'] ?? '';

if (empty($no_sj)) {
    die("No SJ tidak valid");
}

// Fetch store settings INCLUDING printer format (scoped to active tenant & store)
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();
$settings = getStoreSettings($conn, $tenantId, $storeId);

// Determine format from settings or query (default small printer)
$format_query = isset($_GET['format']) ? strtolower($_GET['format']) : '';
// Use new printer type system
$printer_type = $settings['printer_pembelian_type'] ?? 'small';
$setting_raw = ($printer_type === 'small') ? '58' : '80';
if (in_array($format_query, ['58mm','65mm','80mm','a4'])) {
    $format = $format_query;
} else {
    $format = in_array($setting_raw, ['58','65','80']) ? ($setting_raw . 'mm') : 'a4';
}

// Get purchase details
$has_creator_col = print_purchase_column_exists($conn, 'dibuat_oleh');
$creator_select = $has_creator_col ? ", COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') as pembuat_nama" : ", 'Pengguna tidak diketahui' as pembuat_nama";
$creator_join = $has_creator_col ? "LEFT JOIN pengguna u ON p.dibuat_oleh = u.id" : "";
$sql = "SELECT 
            p.nomor_pembelian as nomor_pembelian,
            p.tanggal_pembelian as tanggal_pembelian,
            s.nama as supplier_name,
            s.alamat as supplier_address,
            s.telepon as supplier_phone,
            p.status_pembayaran as status_pembayaran,
            p.notes as catatan{$creator_select}
        FROM pembelian p
        LEFT JOIN pemasok s ON p.pemasok_id = s.id AND s.tenant_id = p.tenant_id AND s.store_id = p.store_id
        {$creator_join}
        WHERE p.nomor_pembelian = ? AND p.tenant_id = ? AND p.store_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param('sii', $no_sj, $tenantId, $storeId);
$stmt->execute();
$purchase = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$purchase) {
    die("Data pembelian tidak ditemukan");
}

// Get items
$has_jumlah_konversi = print_purchase_column_exists($conn, 'jumlah_konversi');
$has_satuan_digunakan = print_purchase_column_exists($conn, 'satuan_digunakan');
$has_nama_produk = print_purchase_column_exists($conn, 'nama_produk');
$jumlah_konversi_select = $has_jumlah_konversi ? 'p.jumlah_konversi' : 'p.jumlah';
$satuan_select = $has_satuan_digunakan ? 'p.satuan_digunakan' : "''";
$produk_select = $has_nama_produk ? 'COALESCE(p.nama_produk, pr.nama)' : 'pr.nama';

$sql_items = "SELECT 
                {$produk_select} as product_name,
                p.jumlah,
                                {$jumlah_konversi_select} as jumlah_konversi,
                                {$satuan_select} as satuan_digunakan,
                p.biaya,
                p.total_biaya
              FROM pembelian p
              LEFT JOIN produk pr ON p.produk_id = pr.id AND pr.tenant_id = p.tenant_id AND pr.store_id = p.store_id
              WHERE p.nomor_pembelian = ? AND p.tenant_id = ? AND p.store_id = ?
              ORDER BY p.id";

$stmt_items = $conn->prepare($sql_items);
$stmt_items->bind_param('sii', $no_sj, $tenantId, $storeId);
$stmt_items->execute();
$items_result = $stmt_items->get_result();
$items = [];
while ($row = $items_result->fetch_assoc()) {
    $items[] = $row;
}
$stmt_items->close();

$total_pembelian = array_sum(array_column($items, 'total_biaya'));
$total_qty = 0;
foreach ($items as $row) {
    $total_qty += ((float)($row['jumlah_konversi'] ?? 0) > 0) ? (float)$row['jumlah_konversi'] : (float)$row['jumlah'];
}

function format_decimal_id($value) {
    $formatted = number_format((float)$value, 3, ',', '.');
    $formatted = rtrim(rtrim($formatted, '0'), ',');
    return $formatted === '' ? '0' : $formatted;
}

function format_qty_unit_purchase($jumlah, $satuan, $jumlah_konversi) {
    $jumlah_display = format_decimal_id($jumlah);
    $satuan_display = trim((string)$satuan);
    $konversi_val = (float)$jumlah_konversi;

    if ($satuan_display !== '') {
        if ($konversi_val > 0 && abs($konversi_val - (float)$jumlah) > 0.0001) {
            return $jumlah_display . ' ' . $satuan_display . ' = ' . format_decimal_id($konversi_val) . ' pcs';
        }
        return $jumlah_display . ' ' . $satuan_display;
    }

    if ($konversi_val > 0 && abs($konversi_val - (float)$jumlah) > 0.0001) {
        return $jumlah_display . ' = ' . format_decimal_id($konversi_val) . ' pcs';
    }

    return $jumlah_display;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Pembelian - <?php echo htmlspecialchars($no_sj); ?></title>
    <style>
        body { font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 13px; margin: 0; padding: 0; color: #000; }
        .no-print { margin: 20px; text-align: center; }
        .btn { padding: 8px 15px; cursor: pointer; border-radius: 4px; border: 1px solid #ccc; background: #f0f0f0; }
        .btn-primary { background: #28a745; color: white; border-color: #218838; }
        
        @media print {
            .no-print { display: none; }
            body { color: #000 !important; }
        }

        <?php if ($format == '58mm'): ?>
        /* 58mm Thermal Printer Styles - Optimized for full number display */
        @page { size: 58mm auto; margin: 0; }
        body { width: 58mm; padding: 1mm 2mm; font-family: 'Courier New', Courier, monospace; font-size: 9px; line-height: 1.1; }
        .receipt-header { border-bottom: 1px dashed #000; padding-bottom: 3px; margin-bottom: 3px; text-align: center; }
        .receipt-header h2 { margin: 0 0 2px 0; font-size: 12px; font-weight: bold; text-transform: uppercase; }
        .receipt-header p { margin: 0; font-size: 9px; line-height: 1.2; }
        .receipt-info { margin-bottom: 3px; border-bottom: 1px dashed #000; padding-bottom: 3px; font-size: 9px; line-height: 1.3; }
        .receipt-table { width: 100%; border-collapse: collapse; margin-top: 2px; }
        .receipt-table th { border-bottom: 1px dashed #000; text-align: left; padding: 2px 0; font-size: 9px; }
        .receipt-table td { padding: 2px 0; vertical-align: top; font-size: 9px; }
        .item-name { display: block; font-weight: bold; font-size: 9px; }
        .item-detail { display: block; font-size: 8px; line-height: 1.2; }
        .receipt-total { border-top: 1px double #000; margin-top: 3px; padding-top: 3px; font-size: 10px; }
        .receipt-footer { margin-top: 8px; text-align: center; font-size: 8px; border-top: 1px dashed #000; padding-top: 3px; }
        <?php elseif ($format == '65mm'): ?>
        /* 65mm Thermal Printer Styles */
        @page { size: 65mm auto; margin: 0; }
        body { width: 65mm; padding: 2mm; font-family: 'Courier New', Courier, monospace; font-size: 12px; line-height: 1.2; }
        .receipt-header { border-bottom: 1px dashed #000; padding-bottom: 8px; margin-bottom: 8px; text-align: center; }
        .receipt-header h2 { margin: 0 0 4px 0; font-size: 16px; font-weight: bold; text-transform: uppercase; }
        .receipt-header p { margin: 0; font-size: 11px; }
        .receipt-info { margin-bottom: 8px; border-bottom: 1px dashed #000; padding-bottom: 5px; }
        .receipt-table { width: 100%; border-collapse: collapse; margin-top: 5px; }
        .receipt-table th { border-bottom: 1px dashed #000; text-align: left; padding: 3px 0; font-size: 11px; }
        .receipt-table td { padding: 4px 0; vertical-align: top; }
        .item-name { display: block; font-weight: bold; }
        .item-detail { display: block; font-size: 11px; }
        .receipt-total { border-top: 1px double #000; margin-top: 8px; padding-top: 8px; font-size: 13px; }
        .receipt-footer { margin-top: 15px; text-align: center; font-size: 11px; border-top: 1px dashed #000; padding-top: 5px; }
        <?php elseif ($format == '80mm'): ?>
        /* 80mm Thermal Printer Styles */
        @page { size: 80mm auto; margin: 0; }
        body { width: 80mm; padding: 3mm; font-family: 'Courier New', Courier, monospace; font-size: 13px; line-height: 1.3; }
        .receipt-header { border-bottom: 1px dashed #000; padding-bottom: 10px; margin-bottom: 10px; text-align: center; }
        .receipt-header h2 { margin: 0 0 5px 0; font-size: 18px; font-weight: bold; text-transform: uppercase; }
        .receipt-header p { margin: 0; font-size: 12px; }
        .receipt-info { margin-bottom: 10px; border-bottom: 1px dashed #000; padding-bottom: 7px; }
        .receipt-table { width: 100%; border-collapse: collapse; margin-top: 7px; }
        .receipt-table th { border-bottom: 1px dashed #000; text-align: left; padding: 4px 0; font-size: 12px; }
        .receipt-table td { padding: 5px 0; vertical-align: top; }
        .item-name { display: block; font-weight: bold; }
        .item-detail { display: block; font-size: 12px; }
        .receipt-total { border-top: 1px double #000; margin-top: 10px; padding-top: 10px; font-size: 14px; }
        .receipt-footer { margin-top: 18px; text-align: center; font-size: 12px; border-top: 1px dashed #000; padding-top: 7px; }
        <?php else: ?>
        /* A4 Styles (Improved layout for readability) */
        @page { size: A4; margin: 1.5cm; }
        body { width: 100%; padding: 0; background-color: #fff; font-family: Arial, sans-serif; }
        .invoice-box { 
            max-width: 820px; 
            margin: auto; 
            padding: 24px 28px; 
            border: 2px solid #000; 
            border-radius: 0;
            font-size: 13px; 
            line-height: 21px; 
            color: #000;
            font-weight: 600;
        }
        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
        }
        .store-title {
            font-size: 20px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .meta {
            font-size: 12px;
            color: #000;
            font-weight: 600;
        }
        .divider { border-top: 2px solid #000; margin: 10px 0 14px; }
        table { width: 100%; border-collapse: collapse; border: 2px solid #000; }
        th {
            background: #f8f9fa; border: 1px solid #000; padding: 8px; font-weight: 700; text-align: left;
        }
        td { border: 1px solid #000; padding: 8px; font-weight: 700; }
        td.text-end, th.text-end { text-align: right; }
        .totals-row td { font-weight: 700; background: #f8f9fa; }
        .notes { margin-top: 12px; font-size: 12px; color: #000; font-weight: 600; }
        .signature-section { 
            margin-top: 40px; 
            display: flex; 
            justify-content: space-between; 
            padding: 0 20px;
        }
        .signature-box { 
            text-align: center; 
            min-width: 200px;
        }
        .signature-box .title { 
            font-weight: 700; 
            margin-bottom: 60px;
            font-size: 13px;
        }
        .signature-box .name-line { 
            border-top: 1px solid #000; 
            padding-top: 4px;
            font-weight: 600;
            font-size: 12px;
        }
        .footer { margin-top: 20px; font-size: 12px; text-align: center; color: #000; font-weight: 600; }
        <?php endif; ?>
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="btn btn-primary" onclick="printPurchaseDirect(this)">Cetak (Thermal / Printer)</button>
        <button type="button" class="btn" onclick="window.print()">Cetak Browser / PDF</button>
        <a href="purchases.php" class="btn">Kembali</a>
        <hr>
        <strong>Format:</strong>
        <a href="?no_sj=<?php echo urlencode($no_sj); ?>&format=a4" class="btn <?php echo $format == 'a4' ? 'btn-primary' : ''; ?>">A4</a>
        <a href="?no_sj=<?php echo urlencode($no_sj); ?>&format=58mm" class="btn <?php echo $format == '58mm' ? 'btn-primary' : ''; ?>">58mm</a>
        <a href="?no_sj=<?php echo urlencode($no_sj); ?>&format=65mm" class="btn <?php echo $format == '65mm' ? 'btn-primary' : ''; ?>">65mm</a>
        <a href="?no_sj=<?php echo urlencode($no_sj); ?>&format=80mm" class="btn <?php echo $format == '80mm' ? 'btn-primary' : ''; ?>">80mm</a>
        <p style="margin-top:10px; color: #666;"><small><i class="fas fa-info-circle"></i> Format otomatis dari pengaturan: <strong><?php echo $format; ?></strong></small></p>
    </div>

    <?php if ($format == '58mm' || $format == '65mm' || $format == '80mm'): ?>
    <!-- Thermal Printer Layout -->
    <div class="receipt-header">
        <?php if (!empty($settings['logo_toko'])): ?>
            <?php echo renderStoreLogoReceiptHtml($settings['logo_toko']); ?>
        <?php endif; ?>
        <h2><?php echo htmlspecialchars($settings['nama_toko']); ?></h2>
        <p><?php echo htmlspecialchars($settings['alamat_toko']); ?><br>
        Telp: <?php echo htmlspecialchars($settings['no_tlp_toko']); ?></p>
    </div>
    
    <div class="receipt-info">
        <strong>PEMBELIAN BARANG</strong><br>
        No SJ: <?php echo htmlspecialchars($no_sj); ?><br>
        Tanggal: <?php echo date('d/m/Y H:i:s', strtotime($purchase['tanggal_pembelian'])); ?><br>
        Supplier: <?php echo htmlspecialchars($purchase['supplier_name'] ?? '-'); ?><br>
        Dibuat Oleh: <?php echo htmlspecialchars(resolveCreatorDisplayName($purchase['pembuat_nama'] ?? '')); ?><br>
        Status: <?php echo strtoupper(htmlspecialchars((string)($purchase['status_pembayaran'] ?? 'paid'))); ?>
    </div>

    <table class="receipt-table">
        <tbody>
            <?php foreach ($items as $item): ?>
            <?php $qty_display = format_qty_unit_purchase($item['jumlah'] ?? 0, $item['satuan_digunakan'] ?? '', $item['jumlah_konversi'] ?? 0); ?>
            <tr>
                <td colspan="2">
                    <span class="item-name"><?php echo htmlspecialchars($item['product_name']); ?></span>
                    <div style="display: flex; justify-content: space-between; font-size: 8px; margin-top: 1px;">
                        <span><?php echo htmlspecialchars($qty_display); ?> × <?php echo number_format($item['biaya'], 0, ',', '.'); ?></span>
                        <span style="font-weight: bold;"><?php echo number_format($item['total_biaya'], 0, ',', '.'); ?></span>
                    </div>
                    <?php 
                    $price_per_kg = format_price_per_kg($item['biaya'], $item['product_name']);
                    if (!empty($price_per_kg)): 
                    ?>
                    <span class="item-detail" style="font-style: italic; color: #666; font-size: 7px;">(<?php echo $price_per_kg; ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="receipt-total">
        <div style="display: flex; justify-content: space-between; margin-bottom: 2px;">
            <span>TOTAL QTY</span>
            <span><strong><?php echo format_decimal_id($total_qty); ?> pcs</strong></span>
        </div>
        <div style="display: flex; justify-content: space-between;">
            <span>TOTAL</span>
            <span><strong><?php echo number_format($total_pembelian, 0, ',', '.'); ?></strong></span>
        </div>
    </div>

    <?php if (!empty($purchase['catatan'])): ?>
    <div style="margin-top: 8px; font-size: 10px;">
        Catatan: <?php echo nl2br(htmlspecialchars($purchase['catatan'])); ?>
    </div>
    <?php endif; ?>

    <div class="receipt-footer">
        <?php echo nl2br(htmlspecialchars($settings['footer_struk'] ?? 'Terima Kasih')); ?>
    </div>

    <?php else: ?>
    <!-- A4 Layout (Professional Invoice) -->
    <div class="invoice-box">
        <div class="invoice-header">
            <div class="d-flex align-items-center gap-3">
                <?php if (!empty($settings['logo_toko'])): ?>
                    <?php echo renderStoreLogoReportHtml($settings['logo_toko'], '50px', '140px'); ?>
                <?php endif; ?>
                <div>
                    <div class="store-title"><?php echo htmlspecialchars($settings['nama_toko']); ?></div>
                    <div class="meta"><?php echo htmlspecialchars($settings['alamat_toko']); ?><?php if (!empty($settings['no_tlp_toko'])) echo ' · Telp: ' . htmlspecialchars($settings['no_tlp_toko']); ?></div>
                </div>
            </div>
            <div class="meta" style="text-align:right;">
                <div><strong>PEMBELIAN BARANG</strong></div>
                <div>No SJ: <?php echo htmlspecialchars($no_sj); ?></div>
                <div>Tanggal: <?php echo date('d/m/Y H:i:s', strtotime($purchase['tanggal_pembelian'])); ?></div>
                <div>Supplier: <?php echo htmlspecialchars($purchase['supplier_name'] ?? '-'); ?></div>
                <div>Dibuat Oleh: <?php echo htmlspecialchars(resolveCreatorDisplayName($purchase['pembuat_nama'] ?? '')); ?></div>
                <div>Status: <?php echo strtoupper(htmlspecialchars((string)($purchase['status_pembayaran'] ?? 'paid'))); ?></div>
            </div>
        </div>
        <div class="divider"></div>
        <table>
            <thead>
                <tr>
                    <th>Produk</th>
                    <th class="text-end">Jumlah</th>
                    <th class="text-end">Harga Beli</th>
                    <th class="text-end">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): 
                    $price_per_kg = format_price_per_kg($item['biaya'], $item['product_name']);
                    $qty_display = format_qty_unit_purchase($item['jumlah'] ?? 0, $item['satuan_digunakan'] ?? '', $item['jumlah_konversi'] ?? 0);
                ?>
                <tr>
                    <td>
                        <?php echo htmlspecialchars($item['product_name']); ?>
                        <?php if (!empty($price_per_kg)): ?>
                        <br><small style="font-style: italic; color: #666;">(<?php echo $price_per_kg; ?>)</small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end"><?php echo htmlspecialchars($qty_display); ?></td>
                    <td class="text-end">Rp <?php echo number_format($item['biaya'], 0, ',', '.'); ?></td>
                    <td class="text-end">Rp <?php echo number_format($item['total_biaya'], 0, ',', '.'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="totals-row">
                    <td><strong>Total</strong></td>
                    <td class="text-end"><strong><?php echo format_decimal_id($total_qty); ?> pcs</strong></td>
                    <td></td>
                    <td class="text-end"><strong>Rp <?php echo number_format($total_pembelian, 0, ',', '.'); ?></strong></td>
                </tr>
            </tfoot>
        </table>
        
        <div class="signature-section">
            <div class="signature-box">
                <div class="title">Pengirim</div>
                <div class="name-line">(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
            </div>
            <div class="signature-box">
                <div class="title">Penerima</div>
                <div class="name-line">(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
                <div style="font-size: 11px; font-weight: 600; margin-top: 4px;"><?php echo htmlspecialchars(resolveCreatorDisplayName($purchase['pembuat_nama'] ?? '')); ?></div>
            </div>
        </div>
        
        <div class="notes">Catatan: <?php echo nl2br(htmlspecialchars($purchase['catatan'] ?? '-')); ?></div>
        <div class="footer"><?php echo nl2br(htmlspecialchars($settings['footer_struk'] ?? 'Terima Kasih')); ?></div>
    </div>
    <?php endif; ?>
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/js/print-service-client.js?v=20261214"></script>
    <script>
        function printPurchaseDirect(btn) {
            if (typeof window.PrintServiceClient === 'undefined' || typeof window.PrintServiceClient.printDocument !== 'function') {
                window.print();
                return;
            }
            window.PrintServiceClient.printDocument({
                docType: 'purchase',
                docRef: <?php echo json_encode($no_sj); ?>,
                triggerButton: btn || null,
                allowBrowserFallback: true,
                browserPrintFn: function() { window.print(); },
                onSuccess: function(res) {
                    if (res && res.mode !== 'browser_print') {
                        alert(res.message || 'Bukti pembelian berhasil dikirim ke printer.');
                    }
                },
                onError: function(errMsg) {
                    alert(errMsg || 'Gagal mencetak bukti pembelian.');
                }
            });
        }
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof window.PrintServiceClient !== 'undefined' && window.PrintServiceClient.detectClientDevice() === 'desktop') {
                // Keep manual/desktop onload behavior only when using browser mode
                window.PrintServiceClient.getLiveStatus().then(function(st) {
                    if (!st || st.print_mode === 'browser' || (!st.lan_printer_ip && !st.printer_name && st.android_print_strategy !== 'android_bluetooth')) {
                        setTimeout(function() { window.print(); }, 200);
                    }
                });
            }
        });
    </script>
</body>
</html>
