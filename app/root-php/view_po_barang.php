<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/creator_identity_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
ensureCancelTransactionSchema($conn);

// Enforce menu access - izinkan user jika memiliki akses ke menu 'po_barang'
enforceMenuAccess($conn, 'po_barang');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$po_id = intval($_GET['id'] ?? 0);
if (!$po_id) {
    header("Location: po_barang.php");
    exit;
}

// Get PO data with creator identity (scoped to active store)
$query = "SELECT pb.*, COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama
          FROM po_barang pb
          LEFT JOIN pengguna u ON pb.dibuat_oleh = u.id AND u.tenant_id = pb.tenant_id
          WHERE pb.id = ? AND pb.tenant_id = ? AND pb.store_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $po_id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();
$po = $result->fetch_assoc();

if (!$po) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'PO tidak ditemukan'];
    header("Location: po_barang.php");
    exit;
}

// Get PO detail (LEFT JOIN so inactive/deleted products remain readable)
$detail_query = "SELECT pd.*, 
                        COALESCE(pd.nama_produk, p.nama, '-') as nama_produk,
                        COALESCE(p.kode, '-') as kode_produk, COALESCE(p.harga_beli, 0) as harga_beli,
                        pd.satuan as satuan_display
                 FROM po_barang_detail pd 
                 LEFT JOIN produk p ON pd.produk_id = p.id
                 WHERE pd.po_id = ?";
$detail_stmt = $conn->prepare($detail_query);
$detail_stmt->bind_param("i", $po_id);
$detail_stmt->execute();
$detail_result = $detail_stmt->get_result();
$detail_items = [];
while ($row = $detail_result->fetch_assoc()) {
    $detail_items[] = $row;
}

// Get supplier name
$supplier_query = "SELECT nama FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ?";
$supplier_stmt = $conn->prepare($supplier_query);
$supplier_stmt->bind_param("iii", $po['supplier_id'], $tenantId, $storeId);
$supplier_stmt->execute();
$supplier_result = $supplier_stmt->get_result();
$supplier = $supplier_result->fetch_assoc();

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

// Calculate total items
$total_jumlah = 0;
foreach ($detail_items as $item) {
    $total_jumlah += $item['jumlah'] ?? 0;
}

$storeSettings = getStoreSettings($conn, $tenantId, $storeId);
$nama_toko = !empty($storeSettings['nama_toko']) ? $storeSettings['nama_toko'] : 'Toko';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Detail PO - <?php echo htmlspecialchars($nama_toko); ?></title>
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
                <h3 class="h5 mb-0 text-truncate">Detail PO #<?php echo htmlspecialchars($po['nomor_po']); ?></h3>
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
                            <p><strong>Jenis Transaksi:</strong> <span class="badge bg-primary">PURCHASE ORDER (PO)</span></p>
                            <p><strong>Nomor PO:</strong> <?php echo htmlspecialchars($po['nomor_po']); ?></p>
                            <p><strong>Tanggal:</strong> <?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?></p>
                            <p><strong>Supplier:</strong> <?php echo htmlspecialchars($supplier['nama'] ?? 'Tidak Ada'); ?></p>
                            <p><strong>Dibuat Oleh:</strong> <?php echo htmlspecialchars(resolveCreatorDisplayName($po['pembuat_nama'] ?? '')); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Status:</strong> <span class="badge bg-info"><?php echo htmlspecialchars($po['status']); ?></span></p>
                            <p><strong>Total Jumlah:</strong> <?php echo formatQtyNoTrailingZero($total_jumlah); ?> unit</p>
                            <p><strong>Total Harga:</strong> Rp <?php echo number_format($po['total_harga'] ?? 0, 0, ',', '.'); ?></p>
                            <p><strong>Keterangan:</strong> <?php echo trim((string)($po['keterangan'] ?? '')) !== '' ? nl2br(htmlspecialchars((string)$po['keterangan'])) : '-'; ?></p>
                        </div>
                    </div>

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
                                <div class="crud-avatar tone-indigo"><?php echo $i + 1; ?></div>
                                <div class="crud-body">
                                    <div class="crud-title-row">
                                        <span class="crud-title"><?php echo htmlspecialchars($item['nama_produk']); ?></span>
                                        <span class="crud-pill-tag status-primary">Rp <?php echo number_format($item['subtotal'] ?? 0, 0, ',', '.'); ?></span>
                                    </div>
                                    <div class="crud-subtitle">Kode: <?php echo htmlspecialchars($item['kode_produk']); ?></div>
                                    <div class="crud-meta-row">
                                        <span class="crud-meta-pill">Qty: <?php echo formatQtyNoTrailingZero($item['jumlah'] ?? 0); ?> <?php echo htmlspecialchars($item['satuan_display'] ?? $item['satuan'] ?? ''); ?></span>
                                        <span class="crud-meta-pill">@ Rp <?php echo number_format($item['harga_satuan'] ?? 0, 0, ',', '.'); ?></span>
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
                                <td data-label="Satuan"><?php echo htmlspecialchars($item['satuan_display'] ?? $item['satuan'] ?? ''); ?></td>
                                <?php if ($hasAnyModalKg): ?><td data-label="Harga Modal/kg"><?php echo $hargaModalPerKg; ?></td><?php endif; ?>
                                <td data-label="Harga/Unit">Rp <?php echo number_format($item['harga_satuan'] ?? 0, 0, ',', '.'); ?></td>
                                <td data-label="Subtotal">Rp <?php echo number_format($item['subtotal'] ?? 0, 0, ',', '.'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    </div>

                    <?php if (!empty($po['keterangan'])): ?>
                    <div class="alert alert-info">
                        <strong>Keterangan:</strong> <?php echo htmlspecialchars($po['keterangan']); ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($po['status'] === 'Cancelled'): ?>
                    <div class="alert alert-danger">
                        <strong><i class="fas fa-ban me-1"></i>PO DIBATALKAN</strong>
                        <?php if (!empty($po['cancelled_by_name'])): ?> oleh <?php echo htmlspecialchars($po['cancelled_by_name']); ?><?php endif; ?>
                        <?php if (!empty($po['cancelled_at'])): ?> pada <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($po['cancelled_at']))); ?><?php endif; ?>
                        <?php if (!empty($po['cancel_reason'])): ?><br>Alasan: <?php echo htmlspecialchars($po['cancel_reason']); ?><?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="mt-4 d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary" onclick="printPoDoc(this)">
                            <i class="fas fa-print me-1"></i> Cetak PO
                        </button>
                        <?php if (strtolower((string)($_SESSION['role'] ?? '')) === 'admin' && !in_array($po['status'], ['Cancelled', 'Received'], true)): ?>
                        <button type="button" class="btn btn-danger" onclick="cancelPoDoc()">
                            <i class="fas fa-ban me-1"></i> Batalkan PO
                        </button>
                        <?php endif; ?>
                        <a href="po_barang.php" class="btn btn-secondary">← Kembali</a>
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
        function cancelPoDoc() {
            if (typeof window.POSCancelTx === 'undefined') return;
            window.POSCancelTx.prompt({
                endpoint: 'process_po_barang.php?action=cancel',
                payload: { id: <?php echo (int)$po['id']; ?> },
                docLabel: 'PO #' + <?php echo json_encode((string)$po['nomor_po']); ?>,
                title: 'Batalkan Purchase Order'
            });
        }
        function printPoDoc(btn) {
            if (typeof window.PrintServiceClient === 'undefined' || typeof window.PrintServiceClient.printDocument !== 'function') {
                window.print();
                return;
            }
            window.PrintServiceClient.printDocument({
                docType: 'po',
                docRef: <?php echo json_encode((string)$po['nomor_po']); ?>,
                triggerButton: btn || null,
                allowBrowserFallback: true,
                browserPrintFn: function() { window.print(); },
                onSuccess: function(res) {
                    if (res && res.mode !== 'browser_print') {
                        alert(res.message || 'PO berhasil dikirim ke printer.');
                    }
                },
                onError: function(errMsg) {
                    alert(errMsg || 'Gagal mencetak PO.');
                }
            });
        }
    </script>
</body>
</html>
