<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Check if logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    echo '<div class="alert alert-danger">Unauthorized</div>';
    exit;
}

$no_sj = $_GET['no_sj'] ?? '';

if (empty($no_sj)) {
    echo '<div class="alert alert-danger">No SJ tidak valid</div>';
    exit;
}

// Get purchase details - with proper column names
$sql = "SELECT 
            p.nomor_pembelian,
            p.tanggal_pembelian,
            s.nama as supplier_name,
            s.alamat as supplier_address,
            p.status_pembayaran,
            p.notes as catatan,
            COALESCE(u.nama_lengkap, u.nama_pengguna, 'User') as user_name
        FROM pembelian p
        LEFT JOIN pemasok s ON p.pemasok_id = s.id
        LEFT JOIN pengguna u ON p.user_id = u.id
        WHERE p.nomor_pembelian = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo '<div class="alert alert-danger">Database Error: ' . $conn->error . '</div>';
    exit;
}

$stmt->bind_param('s', $no_sj);
$stmt->execute();
$result = $stmt->get_result();
$purchase = $result->fetch_assoc();
$stmt->close();

if (!$purchase) {
    echo '<div class="alert alert-danger">Data pembelian tidak ditemukan</div>';
    exit;
}

// Get items - Include related items without nomor_pembelian
// We need to find items by same supplier, date, and user within a time window
$sql_items = "SELECT 
                pr.nama as product_name,
                p.jumlah,
                p.biaya,
                p.total_biaya,
                p.id
              FROM pembelian p
              LEFT JOIN produk pr ON p.produk_id = pr.id
              WHERE (p.nomor_pembelian = ? 
                     OR (p.nomor_pembelian IS NULL 
                         AND p.pemasok_id = (SELECT pemasok_id FROM pembelian WHERE nomor_pembelian = ? LIMIT 1)
                         AND ABS(TIMESTAMPDIFF(SECOND, p.tanggal_pembelian, (SELECT tanggal_pembelian FROM pembelian WHERE nomor_pembelian = ? LIMIT 1))) < 5))
              ORDER BY p.id";

$stmt_items = $conn->prepare($sql_items);
if (!$stmt_items) {
    echo '<div class="alert alert-danger">Database Error: ' . $conn->error . '</div>';
    exit;
}

$stmt_items->bind_param('sss', $no_sj, $no_sj, $no_sj);
$stmt_items->execute();
$items_result = $stmt_items->get_result();
$stmt_items->close();

$status_class = $purchase['status_pembayaran'] == 'paid' ? 'success' : ($purchase['status_pembayaran'] == 'partial' ? 'warning' : 'danger');
$status_text = $purchase['status_pembayaran'] == 'paid' ? 'Lunas' : ($purchase['status_pembayaran'] == 'partial' ? 'Sebagian' : 'Pending');
?>

<div class="purchase-detail">
    <div class="row mb-3">
        <div class="col-md-6">
            <h6><strong>No SJ:</strong></h6>
            <p><?php echo htmlspecialchars($purchase['nomor_pembelian']); ?></p>
        </div>
        <div class="col-md-6">
            <h6><strong>Tanggal:</strong></h6>
            <p><?php echo date('d/m/Y H:i:s', strtotime($purchase['tanggal_pembelian'])); ?></p>
        </div>
    </div>
    
    <div class="row mb-3">
        <div class="col-md-6">
            <h6><strong>Supplier:</strong></h6>
            <p><?php echo htmlspecialchars($purchase['supplier_name']); ?></p>
            <?php if ($purchase['supplier_address']): ?>
                <small class="text-muted"><?php echo htmlspecialchars($purchase['supplier_address']); ?></small>
            <?php endif; ?>
        </div>
        <div class="col-md-6">
            <h6><strong>Status Pembayaran:</strong></h6>
            <p><span class="badge bg-<?php echo $status_class; ?>"><?php echo $status_text; ?></span></p>
        </div>
    </div>
    
    <?php if ($purchase['user_name'] && $purchase['user_name'] !== 'User'): ?>
    <div class="row mb-3">
        <div class="col-md-12">
            <h6><strong>Diinput oleh:</strong></h6>
            <p><?php echo htmlspecialchars($purchase['user_name']); ?></p>
        </div>
    </div>
    <?php endif; ?>
    
    <h6><strong>Detail Produk:</strong></h6>
    <table class="table table-bordered table-sm">
        <thead class="table-light">
            <tr>
                <th>Produk</th>
                <th width="15%">Jumlah</th>
                <th width="20%">Harga Beli</th>
                <th width="20%">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $total = 0;
            while ($item = $items_result->fetch_assoc()): 
                $total += $item['total_biaya'];
            ?>
            <tr>
                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                <td><?php echo $item['jumlah']; ?></td>
                <td>Rp <?php echo number_format($item['biaya'], 0, ',', '.'); ?></td>
                <td>Rp <?php echo number_format($item['total_biaya'], 0, ',', '.'); ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
        <tfoot>
            <tr class="table-secondary">
                <td colspan="3" class="text-end"><strong>Total Pembelian:</strong></td>
                <td><strong>Rp <?php echo number_format($total, 0, ',', '.'); ?></strong></td>
            </tr>
        </tfoot>
    </table>
    
    <?php if ($purchase['catatan']): ?>
    <div class="row">
        <div class="col-md-12">
            <h6><strong>Catatan:</strong></h6>
            <p class="text-muted"><?php echo nl2br(htmlspecialchars($purchase['catatan'])); ?></p>
        </div>
    </div>
    <?php endif; ?>
</div>

