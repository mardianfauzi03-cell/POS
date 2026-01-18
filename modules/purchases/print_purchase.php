<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/db.php';

$no_sj = $_GET['no_sj'] ?? '';
$format = $_GET['format'] ?? 'a4'; // default to a4

if (empty($no_sj)) {
    die("No SJ tidak valid");
}

// Fetch store settings
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [
    'nama_toko' => 'POS Toko Beras',
    'alamat_toko' => 'Jl. Veteran III Tapos Citapen',
    'no_tlp_toko' => '',
    'footer_struk' => 'Terima Kasih'
];

// Get purchase details
$sql = "SELECT 
            p.nomor_pembelian,
            p.tanggal_pembelian,
            s.nama as supplier_name,
            s.alamat as supplier_address,
            s.telepon as supplier_phone,
            p.status_pembayaran,
            p.catatan,
            COALESCE(u.nama_lengkap, u.nama_pengguna, 'User') as user_name
        FROM pembelian p
        LEFT JOIN suppliers s ON p.pemasok_id = s.id
        LEFT JOIN pengguna u ON p.pengguna_id = u.id
        WHERE p.nomor_pembelian = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param('s', $no_sj);
$stmt->execute();
$purchase = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$purchase) {
    die("Data pembelian tidak ditemukan");
}

// Get items
$sql_items = "SELECT 
                pr.nama as product_name,
                p.jumlah,
                p.biaya,
                p.total_biaya
              FROM pembelian p
              LEFT JOIN produk pr ON p.produk_id = pr.id
              WHERE (p.nomor_pembelian = ? 
                     OR (p.nomor_pembelian IS NULL 
                         AND p.pemasok_id = (SELECT pemasok_id FROM pembelian WHERE nomor_pembelian = ? LIMIT 1)
                         AND ABS(TIMESTAMPDIFF(SECOND, p.tanggal_pembelian, (SELECT tanggal_pembelian FROM pembelian WHERE nomor_pembelian = ? LIMIT 1))) < 5))
              ORDER BY p.id";

$stmt_items = $conn->prepare($sql_items);
$stmt_items->bind_param('sss', $no_sj, $no_sj, $no_sj);
$stmt_items->execute();
$items_result = $stmt_items->get_result();
$items = [];
while ($row = $items_result->fetch_assoc()) {
    $items[] = $row;
}
$stmt_items->close();

$total_pembelian = array_sum(array_column($items, 'total_biaya'));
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
        /* 58mm Thermal Printer Styles */
        @page { size: 58mm auto; margin: 0; }
        body { width: 58mm; padding: 2mm; font-family: 'Courier New', Courier, monospace; font-size: 11px; line-height: 1.2; }
        .receipt-header { border-bottom: 1px dashed #000; padding-bottom: 8px; margin-bottom: 8px; text-align: center; }
        .receipt-header h2 { margin: 0 0 4px 0; font-size: 15px; font-weight: bold; text-transform: uppercase; }
        .receipt-header p { margin: 0; font-size: 10px; }
        .receipt-info { margin-bottom: 8px; border-bottom: 1px dashed #000; padding-bottom: 5px; }
        .receipt-table { width: 100%; border-collapse: collapse; margin-top: 5px; }
        .receipt-table th { border-bottom: 1px dashed #000; text-align: left; padding: 3px 0; font-size: 10px; }
        .receipt-table td { padding: 4px 0; vertical-align: top; }
        .item-name { display: block; font-weight: bold; }
        .item-detail { display: block; font-size: 10px; }
        .receipt-total { border-top: 1px double #000; margin-top: 8px; padding-top: 8px; font-size: 12px; }
        .receipt-footer { margin-top: 15px; text-align: center; font-size: 10px; border-top: 1px dashed #000; padding-top: 5px; }
        <?php else: ?>
        /* A4 Styles */
        @page { size: A4; margin: 1.5cm; }
        body { width: 100%; padding: 0; background-color: #fff; }
        .invoice-box { 
            max-width: 800px; 
            margin: auto; 
            padding: 30px; 
            border: 1px solid #000; 
            font-size: 14px; 
            line-height: 24px; 
            color: #000; 
        }
        .invoice-box table { width: 100%; border-collapse: collapse; }
        .invoice-box table td { padding: 8px; vertical-align: top; }
        .invoice-box .top table td.title { font-size: 28px; font-weight: bold; color: #000; text-transform: uppercase; }
        .invoice-box .information table td { padding-bottom: 20px; border-bottom: 2px solid #000; }
        .invoice-box .heading td { 
            background: #f8f9fa; 
            border: 1px solid #000; 
            font-weight: bold; 
            text-align: center;
        }
        .invoice-box .item td { border: 1px solid #000; padding: 10px 8px; }
        .invoice-box .total td { font-weight: bold; border: 1px solid #000; background: #f8f9fa; }
        .invoice-box .status-badge { 
            display: inline-block; 
            padding: 2px 8px; 
            border: 1px solid #000; 
            font-weight: bold; 
            text-transform: uppercase;
        }
        .notes-section { margin-top: 20px; border: 1px solid #000; padding: 10px; }
        .signature-grid { margin-top: 40px; display: flex; justify-content: space-between; }
        .signature-box { text-align: center; width: 200px; }
        .signature-space { height: 60px; }
        <?php endif; ?>
    </style>
</head>
<body onload="window.print()">
    <div class="no-print">
        <button class="btn btn-primary" onclick="window.print()">Cetak</button>
        <a href="purchases.php" class="btn">Kembali</a>
        <hr>
        <strong>Format:</strong>
        <a href="?no_sj=<?php echo urlencode($no_sj); ?>&format=a4" class="btn <?php echo $format == 'a4' ? 'btn-primary' : ''; ?>">A4</a>
        <a href="?no_sj=<?php echo urlencode($no_sj); ?>&format=58mm" class="btn <?php echo $format == '58mm' ? 'btn-primary' : ''; ?>">58mm</a>
    </div>

    <?php if ($format == '58mm'): ?>
    <!-- 58mm Layout -->
    <div class="receipt-header">
        <h2><?php echo htmlspecialchars($settings['nama_toko']); ?></h2>
        <p><?php echo htmlspecialchars($settings['alamat_toko']); ?><br>
        Telp: <?php echo htmlspecialchars($settings['no_tlp_toko']); ?></p>
    </div>
    
    <div class="receipt-info">
        NO SJ  : <?php echo htmlspecialchars($no_sj); ?><br>
        TANGGAL: <?php echo date('d/m/y H:i', strtotime($purchase['tanggal_pembelian'])); ?><br>
        SUPPLIER: <?php echo substr(htmlspecialchars($purchase['supplier_name']), 0, 15); ?>
    </div>
    
    <table class="receipt-table">
        <thead>
            <tr>
                <th width="70%">Produk</th>
                <th width="30%" style="text-align:right">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td>
                    <span class="item-name"><?php echo htmlspecialchars($item['product_name']); ?></span>
                    <span class="item-detail"><?php echo $item['jumlah']; ?> x <?php echo number_format($item['biaya'], 0, ',', '.'); ?></span>
                </td>
                <td style="text-align:right; vertical-align:bottom"><?php echo number_format($item['total_biaya'], 0, ',', '.'); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div class="receipt-total" style="text-align:right">
        TOTAL : <strong>Rp <?php echo number_format($total_pembelian, 0, ',', '.'); ?></strong>
    </div>

    <div class="receipt-footer">
        <?php echo htmlspecialchars($settings['footer_struk']); ?><br>
        Admin: <?php echo htmlspecialchars($_SESSION['username']); ?><br>
        *** TERIMA KASIH ***
    </div>

    <?php else: ?>
    <!-- A4 Layout (Professional Invoice) -->
    <div class="invoice-box">
        <table cellpadding="0" cellspacing="0">
            <tr class="top">
                <td colspan="4">
                    <table>
                        <tr>
                            <td class="title">
                                <?php echo htmlspecialchars($settings['nama_toko']); ?>
                            </td>
                            <td style="text-align:right">
                                <h3 style="margin:0">BUKTI PEMBELIAN</h3>
                                <strong>NO SJ: #<?php echo htmlspecialchars($no_sj); ?></strong><br />
                                Tgl Cetak: <?php echo date('d/m/Y H:i'); ?>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <tr class="information">
                <td colspan="4">
                    <table style="border:none">
                        <tr>
                            <td width="50%" style="border:none">
                                <strong>SUPPLIER:</strong><br />
                                <span style="font-size:16px; font-weight:bold"><?php echo htmlspecialchars($purchase['supplier_name']); ?></span><br />
                                <?php echo htmlspecialchars($purchase['supplier_address'] ?: '-'); ?><br />
                                Telp: <?php echo htmlspecialchars($purchase['supplier_phone'] ?: '-'); ?>
                            </td>
                            <td width="50%" style="text-align:right; border:none">
                                <strong>TUJUAN:</strong><br />
                                <span style="font-size:16px; font-weight:bold"><?php echo htmlspecialchars($settings['nama_toko']); ?></span><br />
                                <?php echo htmlspecialchars($settings['alamat_toko']); ?><br />
                                Status: <span class="status-badge"><?php echo strtoupper($purchase['status_pembayaran']); ?></span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <tr class="heading">
                <td width="40%">NAMA PRODUK</td>
                <td width="15%">HARGA BELI</td>
                <td width="15%">JUMLAH</td>
                <td width="30%">SUBTOTAL</td>
            </tr>

            <?php foreach ($items as $index => $item): ?>
            <tr class="item">
                <td style="text-align:left"><?php echo htmlspecialchars($item['product_name']); ?></td>
                <td style="text-align:center">Rp <?php echo number_format($item['biaya'], 0, ',', '.'); ?></td>
                <td style="text-align:center"><?php echo $item['jumlah']; ?></td>
                <td style="text-align:right">Rp <?php echo number_format($item['total_biaya'], 0, ',', '.'); ?></td>
            </tr>
            <?php endforeach; ?>

            <tr class="total">
                <td colspan="3" style="text-align:right"><strong>TOTAL KESELURUHAN</strong></td>
                <td style="text-align:right">
                   <strong>Rp <?php echo number_format($total_pembelian, 0, ',', '.'); ?></strong>
                </td>
            </tr>
        </table>
        
        <?php if ($purchase['catatan']): ?>
        <div class="notes-section">
            <strong>CATATAN:</strong><br>
            <?php echo nl2br(htmlspecialchars($purchase['catatan'])); ?>
        </div>
        <?php endif; ?>

        <div class="signature-grid">
            <div class="signature-box">
                Penerima,<br><br>
                <div class="signature-space"></div>
                ( ____________________ )
            </div>
            <div class="signature-box">
                Supplier,<br><br>
                <div class="signature-space"></div>
                ( ____________________ )
            </div>
            <div class="signature-box">
                Hormat Kami,<br><br>
                <div class="signature-space"></div>
                ( <?php echo htmlspecialchars($purchase['user_name']); ?> )
            </div>
        </div>
    </div>
    <?php endif; ?>
</body>
</html>
