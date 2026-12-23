<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

function get_purchase_detail_column_exists($conn, $column_name) {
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

// Check if logged in
if (!isset($_SESSION['loggedin'])) {
    echo '<div class="alert alert-danger">Unauthorized</div>';
    exit;
}

require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Check menu access untuk purchases
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'purchases', $role)) {
        echo '<div class="alert alert-danger">Unauthorized</div>';
        exit;
    }
}

$no_sj = $_GET['no_sj'] ?? '';

if (empty($no_sj)) {
    echo '<div class="alert alert-danger">No SJ tidak valid</div>';
    exit;
}

// Get purchase details - with proper column names
$has_dibuat_oleh = get_purchase_detail_column_exists($conn, 'dibuat_oleh');
$creator_select = $has_dibuat_oleh ? "COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') as user_name" : "'Pengguna tidak diketahui' as user_name";
$creator_join = $has_dibuat_oleh ? "LEFT JOIN pengguna u ON p.dibuat_oleh = u.id" : "";
$sql = "SELECT 
            p.nomor_pembelian,
            p.tanggal_pembelian,
            s.nama as supplier_name,
            s.alamat as supplier_address,
            p.status_pembayaran,
            p.notes as catatan,
            {$creator_select}
        FROM pembelian p
        LEFT JOIN pemasok s ON p.pemasok_id = s.id AND s.tenant_id = p.tenant_id AND s.store_id = p.store_id
        {$creator_join}
        WHERE p.nomor_pembelian = ? AND p.tenant_id = ? AND p.store_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo '<div class="alert alert-danger">Database Error: ' . $conn->error . '</div>';
    exit;
}

$stmt->bind_param('sii', $no_sj, $tenantId, $storeId);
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
$has_jumlah_konversi = get_purchase_detail_column_exists($conn, 'jumlah_konversi');
$has_satuan_digunakan = get_purchase_detail_column_exists($conn, 'satuan_digunakan');
$jumlah_konversi_select = $has_jumlah_konversi ? 'p.jumlah_konversi' : 'p.jumlah';
$satuan_select = $has_satuan_digunakan ? 'p.satuan_digunakan' : "''";

    $has_jumlah_konversi = get_purchase_detail_column_exists($conn, 'jumlah_konversi');
    $has_satuan_digunakan = get_purchase_detail_column_exists($conn, 'satuan_digunakan');
    $has_nama_produk = get_purchase_detail_column_exists($conn, 'nama_produk');
    $jumlah_konversi_select = $has_jumlah_konversi ? 'p.jumlah_konversi' : 'p.jumlah';
    $satuan_select = $has_satuan_digunakan ? 'p.satuan_digunakan' : "''";
    $produk_select = $has_nama_produk ? 'COALESCE(p.nama_produk, pr.nama)' : 'pr.nama';

$sql_items = "SELECT 
                {$produk_select} as product_name,
                p.jumlah,
                {$jumlah_konversi_select} as jumlah_konversi,
                {$satuan_select} as satuan_digunakan,
                p.biaya,
                p.total_biaya,
                p.id
              FROM pembelian p
              LEFT JOIN produk pr ON p.produk_id = pr.id AND pr.tenant_id = p.tenant_id AND pr.store_id = p.store_id
              WHERE p.tenant_id = ? AND p.store_id = ? AND (p.nomor_pembelian = ? 
                     OR (p.nomor_pembelian IS NULL 
                         AND p.pemasok_id = (SELECT pemasok_id FROM pembelian WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ? LIMIT 1)
                         AND ABS(TIMESTAMPDIFF(SECOND, p.tanggal_pembelian, (SELECT tanggal_pembelian FROM pembelian WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ? LIMIT 1))) < 5))
              ORDER BY p.id";

$stmt_items = $conn->prepare($sql_items);
if (!$stmt_items) {
    echo '<div class="alert alert-danger">Database Error: ' . $conn->error . '</div>';
    exit;
}

$stmt_items->bind_param('iissiisii', $tenantId, $storeId, $no_sj, $no_sj, $tenantId, $storeId, $no_sj, $tenantId, $storeId);
$stmt_items->execute();
$items_result = $stmt_items->get_result();
$stmt_items->close();

$status_class = $purchase['status_pembayaran'] == 'paid' ? 'success' : ($purchase['status_pembayaran'] == 'partial' ? 'warning' : 'danger');
$status_text = $purchase['status_pembayaran'] == 'paid' ? 'Lunas' : ($purchase['status_pembayaran'] == 'partial' ? 'Sebagian' : 'Pending');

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

                $jumlah_display = format_qty_unit_purchase(
                    $item['jumlah'] ?? 0,
                    $item['satuan_digunakan'] ?? '',
                    $item['jumlah_konversi'] ?? 0
                );
            ?>
            <tr>
                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                <td><?php echo htmlspecialchars($jumlah_display); ?></td>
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

