<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/creator_identity_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
ensureCancelTransactionSchema($conn);

// Enforce menu access - izinkan jika memiliki akses ke menu 'pengiriman_antar_toko'
enforceMenuAccess($conn, 'pengiriman_antar_toko');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$pengiriman_id = intval($_GET['id'] ?? 0);
if (!$pengiriman_id) {
    header("Location: pengiriman_antar_toko.php");
    exit;
}

// Get pengiriman data with creator identity (scoped to active tenant & store)
$query = "SELECT pg.*, COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama
          FROM pengiriman_antar_toko pg
          LEFT JOIN pengguna u ON pg.dibuat_oleh = u.id
          WHERE pg.id = ? AND pg.tenant_id = ? AND (pg.store_id = ? OR pg.source_store_id = ? OR pg.target_store_id = ?)";
$stmt = $conn->prepare($query);
$stmt->bind_param("iiiii", $pengiriman_id, $tenantId, $storeId, $storeId, $storeId);
$stmt->execute();
$result = $stmt->get_result();
$pengiriman = $result->fetch_assoc();

if (!$pengiriman) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Pengiriman tidak ditemukan'];
    header("Location: pengiriman_antar_toko.php");
    exit;
}

// Get pengiriman detail (LEFT JOIN so inactive/deleted products remain readable)
$detail_query = "SELECT pd.*, 
                        COALESCE(pd.nama_produk, p.nama, '-') as nama_produk,
                        COALESCE(p.kode, '-') as kode_produk, COALESCE(p.harga_beli, 0) as harga_beli,
                        pd.satuan as satuan_display
                 FROM pengiriman_antar_toko_detail pd 
                 LEFT JOIN produk p ON pd.produk_id = p.id
                 WHERE pd.pengiriman_id = ?";
$detail_stmt = $conn->prepare($detail_query);
$detail_stmt->bind_param("i", $pengiriman_id);
$detail_stmt->execute();
$detail_result = $detail_stmt->get_result();
$detail_items = [];
while ($row = $detail_result->fetch_assoc()) {
    $detail_items[] = $row;
}

// Calculate subtotal barang & ongkos kirim
$total_barang_nominal = 0.0;
foreach ($detail_items as $_di) {
    $total_barang_nominal += (float)($_di['subtotal'] ?? 0);
}
$metode_harga_val = trim((string)($pengiriman['metode_harga'] ?? 'harga_modal'));
$metode_harga_label = ($metode_harga_val === 'harga_jual') ? 'Harga Jual' : 'Harga Modal';
$ongkos_kirim_val = max(0.0, (float)($pengiriman['ongkos_kirim'] ?? 0));
$total_pengiriman_nominal = $total_barang_nominal + $ongkos_kirim_val;

// Helper function untuk format jumlah tanpa 0 di belakang koma
function formatQtyNoTrailingZero($val) {
    $s = number_format((float)$val, 2, ',', '.');
    return rtrim(rtrim($s, '0'), ',');
}

// Helper function untuk mengekstrak kg dari nama produk
function extractKgFromName($productName) {
    if (preg_match('/(\d+(?:\.\d+)?)\s*kg/i', $productName, $matches)) {
        return floatval($matches[1]);
    }
    return null;
}

$storeSettings = getStoreSettings($conn, $tenantId, $storeId);
$nama_toko = !empty($storeSettings['nama_toko']) ? $storeSettings['nama_toko'] : 'Toko';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Detail Pengiriman - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <link href="assets/css/modules/mobile-crud-list.css" rel="stylesheet">
    <link href="assets/css/modules/mobile-pos-txn.css" rel="stylesheet">
</head>
<body>
    <?php include 'templates/sidebar.php'; ?>

    <div class="main-content">
        <nav class="top-navbar mb-3 sticky-top">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h3 class="h5 mb-0 text-truncate">Detail Pengiriman #<?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></h3>
            </div>
            <div class="top-info d-none d-md-flex align-items-center gap-2">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            </div>
        </nav>

        <div class="container-fluid px-2 px-md-4">
            <div class="card">
                <div class="card-body">
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <p><strong>Jenis Transaksi:</strong> <span class="badge bg-success">PENGIRIMAN ANTAR TOKO</span></p>
                            <p><strong>Nomor Pengiriman:</strong> <?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></p>
                            <p><strong>Tanggal:</strong> <?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?></p>
                            <p><strong>Toko Asal:</strong> <?php echo htmlspecialchars($pengiriman['toko_asal']); ?></p>
                            <p><strong>Dibuat Oleh:</strong> <?php echo htmlspecialchars(resolveCreatorDisplayName($pengiriman['pembuat_nama'] ?? '')); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Toko Tujuan:</strong> <?php echo htmlspecialchars($pengiriman['toko_tujuan']); ?></p>
                            <p><strong>Status:</strong> <span class="badge bg-info"><?php echo htmlspecialchars($pengiriman['status']); ?></span></p>
                            <p><strong>Metode Harga:</strong> <span class="badge <?php echo $metode_harga_val === 'harga_jual' ? 'bg-primary' : 'bg-success'; ?>"><?php echo htmlspecialchars($metode_harga_label); ?></span></p>
                            <p><strong>Total Jumlah:</strong> <?php echo formatQtyNoTrailingZero($pengiriman['total_jumlah'] ?? 0); ?> unit</p>
                            <p><strong>Total Barang:</strong> Rp <?php echo number_format($total_barang_nominal, 0, ',', '.'); ?></p>
                            <p><strong>Ongkos Kirim:</strong> Rp <?php echo number_format($ongkos_kirim_val, 0, ',', '.'); ?></p>
                            <p><strong>Total Pengiriman:</strong> <strong class="text-success">Rp <?php echo number_format($total_pengiriman_nominal, 0, ',', '.'); ?></strong></p>
                            <p><strong>Keterangan:</strong> <?php echo trim((string)($pengiriman['keterangan'] ?? '')) !== '' ? nl2br(htmlspecialchars((string)$pengiriman['keterangan'])) : '-'; ?></p>
                        </div>
                    </div>

                    <?php
                    $isReceivedView = in_array($pengiriman['status'], ['Diterima', 'Diterima Sebagian'], true);
                    foreach ($detail_items as $_diCheck) {
                        if (isset($_diCheck['jumlah_diterima']) && $_diCheck['jumlah_diterima'] !== null) {
                            $isReceivedView = true;
                            break;
                        }
                    }
                    ?>
                    <h5>Detail Barang</h5>
                    <div class="mobile-only-view mb-3">
                        <div class="mobile-crud-list">
                            <?php foreach ($detail_items as $i => $item):
                                $kg = extractKgFromName($item['nama_produk']);
                                $hargaModalPerKg = ($kg && $kg > 0 && $item['harga_beli'] > 0)
                                    ? ('Rp ' . number_format($item['harga_beli'] / $kg, 0, ',', '.'))
                                    : '-';
                            ?>
                            <div class="mobile-crud-item" style="cursor: default;">
                                <div class="crud-avatar tone-green"><?php echo $i + 1; ?></div>
                                <div class="crud-body">
                                    <div class="crud-title-row">
                                        <span class="crud-title"><?php echo htmlspecialchars($item['nama_produk']); ?></span>
                                        <span class="crud-pill-tag status-success">Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></span>
                                    </div>
                                    <div class="crud-subtitle">Kode: <?php echo htmlspecialchars($item['kode_produk']); ?></div>
                                    <div class="crud-meta-row">
                                        <span class="crud-meta-pill">Dikirim: <?php echo formatQtyNoTrailingZero($item['jumlah'] ?? 0); ?> <?php echo htmlspecialchars($item['satuan_display'] ?? $item['satuan']); ?></span>
                                        <?php if ($isReceivedView && isset($item['jumlah_diterima']) && $item['jumlah_diterima'] !== null): ?>
                                        <span class="crud-meta-pill">Diterima: <?php echo formatQtyNoTrailingZero($item['jumlah_diterima']); ?></span>
                                        <?php $selisihVal = (float)($item['selisih_qty'] ?? 0); if ($selisihVal > 0): ?>
                                        <span class="crud-meta-pill text-danger">Selisih: -<?php echo formatQtyNoTrailingZero($selisihVal); ?></span>
                                        <?php endif; endif; ?>
                                        <span class="crud-meta-pill">@ Rp <?php echo number_format($item['harga_per_unit'], 0, ',', '.'); ?></span>
                                        <?php if ($hargaModalPerKg !== '-'): ?>
                                        <span class="crud-meta-pill">Modal/kg: <?php echo $hargaModalPerKg; ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php
                    $hasAnyModalKg = false;
                    foreach ($detail_items as $_di) {
                        $_kg = extractKgFromName($_di['nama_produk']);
                        if ($_kg && $_kg > 0 && ($_di['harga_beli'] ?? 0) > 0) {
                            $hasAnyModalKg = true;
                            break;
                        }
                    }
                    ?>
                    <div class="desktop-table-hide-mobile">
                    <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead class="table-light">
                            <tr>
                                <th>No</th>
                                <th>Kode Produk</th>
                                <th>Nama Produk</th>
                                <th>Jumlah</th>
                                <?php if ($isReceivedView): ?><th>Diterima</th><th>Selisih</th><?php endif; ?>
                                <th>Satuan</th>
                                <?php if ($hasAnyModalKg): ?><th>Harga Modal/kg</th><?php endif; ?>
                                <th>Harga/Unit</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detail_items as $i => $item): 
                                // Hitung harga modal per kg
                                $kg = extractKgFromName($item['nama_produk']);
                                $hargaModalPerKg = '';
                                if ($kg && $kg > 0 && $item['harga_beli'] > 0) {
                                    $hargaPerKg = $item['harga_beli'] / $kg;
                                    $hargaModalPerKg = 'Rp ' . number_format($hargaPerKg, 0, ',', '.');
                                } else {
                                    $hargaModalPerKg = '-';
                                }
                            ?>
                            <tr>
                                <td data-label="No"><?php echo $i + 1; ?></td>
                                <td data-label="Kode Produk"><?php echo htmlspecialchars($item['kode_produk']); ?></td>
                                <td data-label="Nama Produk"><?php echo htmlspecialchars($item['nama_produk']); ?></td>
                                <td data-label="Jumlah"><?php echo formatQtyNoTrailingZero($item['jumlah'] ?? 0); ?></td>
                                <?php if ($isReceivedView): ?>
                                <td data-label="Diterima"><?php echo isset($item['jumlah_diterima']) && $item['jumlah_diterima'] !== null ? formatQtyNoTrailingZero($item['jumlah_diterima']) : '-'; ?></td>
                                <td data-label="Selisih"><?php $sel = (float)($item['selisih_qty'] ?? 0); echo $sel > 0 ? '<span class="text-danger fw-bold">-' . formatQtyNoTrailingZero($sel) . '</span>' : '0'; ?></td>
                                <?php endif; ?>
                                <td data-label="Satuan"><?php echo htmlspecialchars($item['satuan_display'] ?? $item['satuan']); ?></td>
                                <?php if ($hasAnyModalKg): ?><td data-label="Harga Modal/kg"><?php echo $hargaModalPerKg; ?></td><?php endif; ?>
                                <td data-label="Harga/Unit">Rp <?php echo number_format($item['harga_per_unit'], 0, ',', '.'); ?></td>
                                <td data-label="Subtotal">Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    </div>

                    <?php if ($pengiriman['keterangan']): ?>
                    <div class="alert alert-info">
                        <strong>Keterangan:</strong> <?php echo htmlspecialchars($pengiriman['keterangan']); ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($pengiriman['confirmed_by_name']) || !empty($pengiriman['received_by_name'])): ?>
                    <div class="alert alert-secondary small">
                        <?php if (!empty($pengiriman['confirmed_by_name'])): ?>
                        <div><strong>Dikonfirmasi Kirim:</strong> <?php echo htmlspecialchars($pengiriman['confirmed_by_name']); ?><?php if (!empty($pengiriman['confirmed_at'])): ?> pada <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($pengiriman['confirmed_at']))); ?><?php endif; ?></div>
                        <?php endif; ?>
                        <?php if (!empty($pengiriman['received_by_name'])): ?>
                        <div><strong>Diterima Oleh:</strong> <?php echo htmlspecialchars($pengiriman['received_by_name']); ?><?php if (!empty($pengiriman['received_at'])): ?> pada <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($pengiriman['received_at']))); ?><?php endif; ?></div>
                        <?php endif; ?>
                        <?php if (!empty($pengiriman['receive_notes'])): ?>
                        <div><strong>Catatan Penerimaan:</strong> <?php echo nl2br(htmlspecialchars($pengiriman['receive_notes'])); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($pengiriman['status'] === 'Dibatalkan'): ?>
                    <div class="alert alert-danger">
                        <strong><i class="fas fa-ban me-1"></i>PENGIRIMAN DIBATALKAN</strong>
                        <?php if (!empty($pengiriman['cancelled_by_name'])): ?> oleh <?php echo htmlspecialchars($pengiriman['cancelled_by_name']); ?><?php endif; ?>
                        <?php if (!empty($pengiriman['cancelled_at'])): ?> pada <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($pengiriman['cancelled_at']))); ?><?php endif; ?>
                        <?php if (!empty($pengiriman['cancel_reason'])): ?><br>Alasan: <?php echo htmlspecialchars($pengiriman['cancel_reason']); ?><?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="mt-4 d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary" onclick="printDeliveryDoc(this)">
                            <i class="fas fa-print me-1"></i> Cetak Pengiriman
                        </button>
                        <?php if (strtolower((string)($_SESSION['role'] ?? '')) === 'admin' && !in_array($pengiriman['status'], ['Dibatalkan', 'Diterima'], true)): ?>
                        <button type="button" class="btn btn-danger" onclick="cancelDeliveryDoc()">
                            <i class="fas fa-ban me-1"></i> Batalkan Pengiriman
                        </button>
                        <?php endif; ?>
                        <a href="pengiriman_antar_toko.php" class="btn btn-secondary">← Kembali</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/common.js"></script>
    <script src="assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="assets/js/print-service-client.js?v=20261214"></script>
    <script src="assets/js/cancel-transaction-modal.js?v=20261214"></script>
    <script>
        function cancelDeliveryDoc() {
            if (typeof window.POSCancelTx === 'undefined') return;
            window.POSCancelTx.prompt({
                endpoint: 'process_pengiriman_antar_toko.php?action=cancel',
                payload: { id: <?php echo (int)$pengiriman['id']; ?> },
                docLabel: 'Pengiriman #' + <?php echo json_encode((string)$pengiriman['nomor_pengiriman']); ?>,
                title: 'Batalkan Pengiriman Antar Toko'
            });
        }
        function printDeliveryDoc(btn) {
            if (typeof window.PrintServiceClient === 'undefined' || typeof window.PrintServiceClient.printDocument !== 'function') {
                window.print();
                return;
            }
            window.PrintServiceClient.printDocument({
                docType: 'delivery',
                docRef: <?php echo json_encode((string)$pengiriman['nomor_pengiriman']); ?>,
                triggerButton: btn || null,
                allowBrowserFallback: true,
                browserPrintFn: function() { window.print(); },
                onSuccess: function(res) {
                    if (res && res.mode !== 'browser_print') {
                        alert(res.message || 'Bukti pengiriman berhasil dikirim ke printer.');
                    }
                },
                onError: function(errMsg) {
                    alert(errMsg || 'Gagal mencetak bukti pengiriman.');
                }
            });
        }
    </script>
</body>
</html>
