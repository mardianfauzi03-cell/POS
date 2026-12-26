<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';

enforceMenuAccess($conn, 'setoran');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$settings = getStoreSettings($conn);
$nama_toko = !empty($settings['nama_toko']) ? $settings['nama_toko'] : 'Kasir POS';
$alamat_toko = !empty($settings['alamat_toko']) ? $settings['alamat_toko'] : '';

$setoran_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($setoran_id <= 0) {
    die("ID Setoran tidak valid.");
}

$stmt = $conn->prepare("SELECT s.*, sk.shift_number 
    FROM setoran_kas s 
    LEFT JOIN shift_kasir sk ON s.shift_id = sk.id AND sk.tenant_id = s.tenant_id AND sk.store_id = s.store_id
    WHERE s.id = ? AND s.tenant_id = ? AND s.store_id = ?");
$stmt->bind_param("iii", $setoran_id, $tenantId, $storeId);
$stmt->execute();
$setoran = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$setoran) {
    die("Data setoran tidak ditemukan.");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Setoran - <?php echo htmlspecialchars($setoran['nomor_setoran']); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            font-family: 'Courier New', Courier, monospace;
            color: #000;
        }
        .receipt-card {
            max-width: 440px;
            margin: 20px auto;
            background: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            border: 1px solid #e2e8f0;
        }
        .header-title {
            text-align: center;
            border-bottom: 2px dashed #333;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .line-dashed {
            border-top: 1px dashed #333;
            margin: 10px 0;
        }
        .item-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 13.5px;
        }
        .signature-box {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            text-align: center;
            font-size: 13px;
        }
        .signature-line {
            width: 130px;
            border-bottom: 1px solid #000;
            margin-top: 45px;
        }
        @media print {
            body { background: #fff; margin: 0; padding: 0; }
            .no-print { display: none !important; }
            .receipt-card { box-shadow: none; border: none; width: 100%; max-width: 100%; padding: 0; margin: 0; }
            @page { size: auto; margin: 4mm; }
        }
    </style>
</head>
<body>

<div class="container py-3">
    <div class="no-print text-center mb-3">
        <button type="button" class="btn btn-primary px-4 me-2" onclick="printSetoranDoc(this)"><i class="fas fa-print me-1"></i> Cetak Bukti Setoran</button>
        <button class="btn btn-secondary px-3" onclick="window.close()"><i class="fas fa-times me-1"></i> Tutup</button>
    </div>

    <div class="receipt-card">
        <div class="header-title">
            <h4 class="mb-1" style="font-weight: 800;"><?php echo htmlspecialchars($nama_toko); ?></h4>
            <?php if (!empty($alamat_toko)): ?>
                <div style="font-size: 12px;"><?php echo nl2br(htmlspecialchars($alamat_toko)); ?></div>
            <?php endif; ?>
            <h5 class="mt-2 mb-0" style="font-weight: 700; text-transform: uppercase;">BUKTI TANDA TERIMA SETORAN KAS</h5>
        </div>

        <div class="item-row">
            <span>No. Setoran</span>
            <strong><?php echo htmlspecialchars($setoran['nomor_setoran']); ?></strong>
        </div>
        <div class="item-row">
            <span>Waktu</span>
            <span><?php echo date('d/m/Y H:i:s', strtotime($setoran['tanggal_jam'])); ?></span>
        </div>
        <div class="item-row">
            <span>Nama Kasir</span>
            <strong><?php echo htmlspecialchars($setoran['nama_kasir']); ?></strong>
        </div>
        <div class="item-row">
            <span>Shift Terkait</span>
            <span><?php echo htmlspecialchars($setoran['shift_number'] ?? 'Tanpa Shift'); ?></span>
        </div>
        <div class="item-row">
            <span>Metode Setoran</span>
            <span class="text-uppercase"><?php echo htmlspecialchars($setoran['metode_setoran']); ?></span>
        </div>
        <div class="item-row">
            <span>Status</span>
            <strong class="text-success text-uppercase"><?php echo htmlspecialchars($setoran['status']); ?></strong>
        </div>

        <div class="line-dashed"></div>

        <div class="item-row" style="font-size: 16px; font-weight: bold;">
            <span>NOMINAL SETORAN</span>
            <span class="text-primary">Rp <?php echo number_format($setoran['nominal'], 0, ',', '.'); ?></span>
        </div>

        <?php if (!empty($setoran['keterangan'])): ?>
            <div class="line-dashed"></div>
            <div class="small">
                <strong>Keterangan / Catatan:</strong><br>
                <?php echo nl2br(htmlspecialchars($setoran['keterangan'])); ?>
            </div>
        <?php endif; ?>

        <div class="line-dashed"></div>

        <div class="signature-box">
            <div>
                Diserahkan oleh (Kasir)
                <div class="signature-line"></div>
                ( <?php echo htmlspecialchars($setoran['nama_kasir']); ?> )
            </div>
            <div>
                Diterima oleh (Admin/Owner)
                <div class="signature-line"></div>
                ( .................... )
            </div>
        </div>

        <div class="text-center mt-4 small text-muted">
            Dicetak pada: <?php echo date('d/m/Y H:i:s'); ?>
        </div>
    </div>
</div>

<script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
<script src="../../assets/js/print-service-client.js?v=20261214"></script>
<script>
function printSetoranDoc(btn) {
    if (typeof window.PrintServiceClient === 'undefined' || typeof window.PrintServiceClient.printDocument !== 'function') {
        window.print();
        return;
    }
    window.PrintServiceClient.printDocument({
        docType: 'setoran',
        docRef: <?php echo json_encode((string)$setoran['id']); ?>,
        triggerButton: btn || null,
        allowBrowserFallback: true,
        browserPrintFn: function() { window.print(); },
        onSuccess: function(res) {
            if (res && res.mode !== 'browser_print') {
                alert(res.message || 'Bukti setoran berhasil dikirim ke printer.');
            }
        },
        onError: function(errMsg) {
            alert(errMsg || 'Gagal mencetak bukti setoran.');
        }
    });
}
</script>
</body>
</html>

