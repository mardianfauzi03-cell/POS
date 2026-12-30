<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/shift_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';

$settings = getStoreSettings($conn);
$nama_toko = !empty($settings['nama_toko']) ? $settings['nama_toko'] : (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS');
$alamat_toko = !empty($settings['alamat_toko']) ? $settings['alamat_toko'] : '';
$no_tlp = !empty($settings['no_tlp_toko']) ? $settings['no_tlp_toko'] : '';

$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$shift_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($shift_id <= 0) {
    die("ID Shift tidak valid.");
}

$stmt = $conn->prepare("SELECT * FROM shift_kasir WHERE id = ? AND tenant_id = ? AND store_id = ?");
$stmt->bind_param("iii", $shift_id, $tenantId, $storeId);
$stmt->execute();
$shift = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$shift) {
    die("Data shift tidak ditemukan.");
}

$summary = calculateShiftSummary($conn, $shift_id);
$kas_seharusnya = (float)$shift['kas_seharusnya'];
$kas_aktual = (float)$shift['kas_aktual'];
$selisih = (float)$shift['selisih'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Shift - <?php echo htmlspecialchars($shift['shift_number']); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            font-family: 'Courier New', Courier, monospace;
            color: #000;
        }
        .receipt-card {
            max-width: 480px;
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
            padding-bottom: 12px;
            margin-bottom: 12px;
        }
        .line-dashed {
            border-top: 1px dashed #333;
            margin: 10px 0;
        }
        .item-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 4px;
            font-size: 13.5px;
        }
        .item-row.bold {
            font-weight: bold;
        }
        .signature-box {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            text-align: center;
            font-size: 13px;
        }
        .signature-line {
            width: 140px;
            border-bottom: 1px solid #000;
            margin-top: 50px;
        }
        @media print {
            body {
                background: #fff;
                margin: 0;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .receipt-card {
                box-shadow: none;
                border: none;
                width: 100%;
                max-width: 100%;
                padding: 0;
                margin: 0;
            }
            @page {
                size: auto;
                margin: 4mm;
            }
        }
    </style>
</head>
<body>

<div class="container py-3">
    <div class="no-print text-center mb-3">
        <button type="button" class="btn btn-primary px-4 me-2" onclick="printShiftDoc(this)"><i class="fas fa-print me-1"></i> Cetak Laporan Shift</button>
        <button class="btn btn-secondary px-3" onclick="window.close()"><i class="fas fa-times me-1"></i> Tutup</button>
    </div>

    <div class="receipt-card">
        <div class="header-title">
            <h4 class="mb-1" style="font-weight: 800;"><?php echo htmlspecialchars($nama_toko); ?></h4>
            <?php if (!empty($alamat_toko)): ?>
                <div style="font-size: 12px;"><?php echo nl2br(htmlspecialchars($alamat_toko)); ?></div>
            <?php endif; ?>
            <?php if (!empty($no_tlp)): ?>
                <div style="font-size: 12px;">Telp: <?php echo htmlspecialchars($no_tlp); ?></div>
            <?php endif; ?>
            <h5 class="mt-2 mb-0" style="font-weight: 700; text-transform: uppercase;">LAPORAN TUTUP SHIFT KASIR</h5>
        </div>

        <div class="item-row">
            <span>No. Shift</span>
            <strong><?php echo htmlspecialchars($shift['shift_number']); ?></strong>
        </div>
        <div class="item-row">
            <span>Nama Kasir</span>
            <strong><?php echo htmlspecialchars($shift['nama_kasir']); ?></strong>
        </div>
        <div class="item-row">
            <span>Waktu Buka</span>
            <span><?php echo date('d/m/Y H:i:s', strtotime($shift['waktu_buka'])); ?></span>
        </div>
        <div class="item-row">
            <span>Waktu Tutup</span>
            <span><?php echo $shift['waktu_tutup'] ? date('d/m/Y H:i:s', strtotime($shift['waktu_tutup'])) : '-'; ?></span>
        </div>
        <div class="item-row">
            <span>Status</span>
            <strong><?php echo strtoupper($shift['status']); ?></strong>
        </div>

        <div class="line-dashed"></div>

        <div class="item-row bold">
            <span>MODAL AWAL KAS</span>
            <span>Rp <?php echo number_format($shift['modal_awal'], 0, ',', '.'); ?></span>
        </div>

        <div class="line-dashed"></div>

        <div class="text-muted small fw-bold mb-1">PENERIMAAN PENJUALAN:</div>
        <div class="item-row">
            <span>+ Penjualan Tunai (Cash)</span>
            <span>Rp <?php echo number_format($shift['total_penjualan_tunai'], 0, ',', '.'); ?></span>
        </div>
        <div class="item-row">
            <span>* Penjualan QRIS/Transfer/Debit</span>
            <span>Rp <?php echo number_format($shift['total_penjualan_transfer'], 0, ',', '.'); ?></span>
        </div>
        <div class="item-row">
            <span>* Penjualan Piutang (Kredit)</span>
            <span>Rp <?php echo number_format($shift['total_penjualan_piutang'], 0, ',', '.'); ?></span>
        </div>

        <div class="line-dashed"></div>

        <div class="text-muted small fw-bold mb-1">PENGELUARAN &amp; SETORAN KAS LACI:</div>
        <div class="item-row">
            <span>- Pengeluaran Tunai Toko</span>
            <span>Rp <?php echo number_format($shift['total_pengeluaran_tunai'], 0, ',', '.'); ?></span>
        </div>
        <div class="item-row">
            <span>- Setoran Kas</span>
            <span>Rp <?php echo number_format($shift['total_setoran_tunai'], 0, ',', '.'); ?></span>
        </div>

        <div class="line-dashed"></div>

        <div class="item-row bold" style="font-size: 14.5px;">
            <span>TOTAL KAS SEHARUSNYA</span>
            <span>Rp <?php echo number_format($kas_seharusnya, 0, ',', '.'); ?></span>
        </div>
        <div class="item-row bold" style="font-size: 14.5px; color: #0284c7;">
            <span>UANG FISIK (AKTUAL)</span>
            <span>Rp <?php echo number_format($kas_aktual, 0, ',', '.'); ?></span>
        </div>

        <div class="line-dashed"></div>

        <?php 
        $color = ($selisih == 0) ? '#16a34a' : (($selisih > 0) ? '#2563eb' : '#dc2626');
        $label_selisih = ($selisih == 0) ? 'SESUAI (SEIMBANG)' : (($selisih > 0) ? 'SURPLUS (LEBIH)' : 'MINUS (DEFISIT)');
        ?>
        <div class="item-row bold" style="font-size: 15px; color: <?php echo $color; ?>;">
            <span>SELISIH KAS (<?php echo $label_selisih; ?>)</span>
            <span>Rp <?php echo number_format($selisih, 0, ',', '.'); ?></span>
        </div>

        <?php if (!empty($shift['catatan'])): ?>
            <div class="line-dashed"></div>
            <div class="small">
                <strong>Catatan / Keterangan:</strong><br>
                <?php echo nl2br(htmlspecialchars($shift['catatan'])); ?>
            </div>
        <?php endif; ?>

        <div class="signature-box">
            <div>
                Kasir
                <div class="signature-line"></div>
                ( <?php echo htmlspecialchars($shift['nama_kasir']); ?> )
            </div>
            <div>
                Supervisor / Admin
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
function printShiftDoc(btn) {
    if (typeof window.PrintServiceClient === 'undefined' || typeof window.PrintServiceClient.printDocument !== 'function') {
        window.print();
        return;
    }
    window.PrintServiceClient.printDocument({
        docType: 'shift',
        docRef: <?php echo json_encode((string)$shift['id']); ?>,
        triggerButton: btn || null,
        allowBrowserFallback: true,
        browserPrintFn: function() { window.print(); },
        onSuccess: function(res) {
            if (res && res.mode !== 'browser_print') {
                alert(res.message || 'Laporan shift berhasil dikirim ke printer.');
            }
        },
        onError: function(errMsg) {
            alert(errMsg || 'Gagal mencetak laporan shift.');
        }
    });
}
</script>
</body>
</html>

