<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit('Unauthorized');
}
require_once __DIR__ . '/../../config/db.php';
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
        http_response_code(403);
        exit('Forbidden');
    }
}

function purchase_detail_column_exists($conn, $column_name) {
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
if ($no_sj === '') { http_response_code(400); exit('No SJ tidak valid'); }

$has_jumlah_konversi = purchase_detail_column_exists($conn, 'jumlah_konversi');
$has_satuan_digunakan = purchase_detail_column_exists($conn, 'satuan_digunakan');
$has_nama_produk = purchase_detail_column_exists($conn, 'nama_produk');
$has_dibuat_oleh = purchase_detail_column_exists($conn, 'dibuat_oleh');
$jumlah_konversi_select = $has_jumlah_konversi ? 'p.jumlah_konversi' : 'p.jumlah';
$satuan_select = $has_satuan_digunakan ? 'p.satuan_digunakan' : "''";
$produk_select = $has_nama_produk ? 'COALESCE(p.nama_produk, pr.nama)' : 'pr.nama';
$creator_select = $has_dibuat_oleh ? "COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama" : "'Pengguna tidak diketahui' AS pembuat_nama";
$creator_join = $has_dibuat_oleh ? "LEFT JOIN pengguna u ON u.id = p.dibuat_oleh" : "";

$stmt = $conn->prepare("SELECT p.nomor_pembelian, p.tanggal_pembelian, p.jumlah, {$jumlah_konversi_select} AS jumlah_konversi, {$satuan_select} AS satuan_digunakan, p.biaya, p.total_biaya, p.status_pembayaran, p.notes,
                               {$produk_select} AS produk, s.nama AS supplier, {$creator_select}
                        FROM pembelian p
                        LEFT JOIN produk pr ON pr.id = p.produk_id AND pr.tenant_id = p.tenant_id AND pr.store_id = p.store_id
                        LEFT JOIN pemasok s ON s.id = p.pemasok_id AND s.tenant_id = p.tenant_id AND s.store_id = p.store_id
                        {$creator_join}
                        WHERE p.nomor_pembelian = ? AND p.tenant_id = ? AND p.store_id = ?
                        ORDER BY p.id ASC");
if (!$stmt) { http_response_code(500); exit('DB error'); }
$stmt->bind_param('sii', $no_sj, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo '<div class="alert alert-warning mb-0">Data pembelian tidak ditemukan.</div>';
    exit;
}

$rows = $result->fetch_all(MYSQLI_ASSOC);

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

$total = 0;
ob_start();
?>
<div class="mb-1"><strong>Jenis Transaksi:</strong> <span class="badge bg-primary">PEMBELIAN BARANG</span></div>
<div class="mb-1"><strong>No SJ:</strong> <?php echo htmlspecialchars($no_sj); ?></div>
<div class="mb-1"><strong>Supplier:</strong> <?php echo htmlspecialchars($rows[0]['supplier'] ?? '-'); ?></div>
<div class="mb-1"><strong>Tanggal:</strong> <?php echo date('d/m/Y H:i:s', strtotime($rows[0]['tanggal_pembelian'])); ?></div>
<div class="mb-1"><strong>Dibuat Oleh:</strong> <?php echo htmlspecialchars($rows[0]['pembuat_nama'] ?? 'Pengguna tidak diketahui'); ?></div>
<?php if (trim((string)($rows[0]['notes'] ?? '')) !== ''): ?>
<div class="mb-3"><strong>Keterangan:</strong> <?php echo nl2br(htmlspecialchars((string)$rows[0]['notes'])); ?></div>
<?php else: ?>
<div class="mb-3"></div>
<?php endif; ?>
<div class="table-responsive">
<table class="table table-sm table-striped">
    <thead>
        <tr>
            <th>Produk</th>
            <th class="text-end">Jumlah</th>
            <th class="text-end">Harga Beli</th>
            <th class="text-end">Subtotal</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $row): 
            $subtotal = (float)$row['biaya'] * (int)$row['jumlah'];
            $total += $subtotal;
            $produk_nama = $row['produk'] ?? '';
            $harga_modal = (float)$row['biaya'];
            $kg = null;
            if ($produk_nama !== '' && preg_match('/(\d+(?:\.\d+)?)\s*kg/i', $produk_nama, $matches)) {
                $kg = (float)$matches[1];
            }
            $harga_per_kg = ($kg && $kg > 0 && $harga_modal > 0) ? ($harga_modal / $kg) : null;
        ?>
        <tr>
            <td><?php echo htmlspecialchars($row['produk'] ?? '-'); ?></td>
            <td class="text-end"><?php echo htmlspecialchars(format_qty_unit_purchase($row['jumlah'], $row['satuan_digunakan'] ?? '', $row['jumlah_konversi'] ?? 0)); ?></td>
            <td class="text-end">
                Rp <?php echo number_format($row['biaya'], 0, ',', '.'); ?>
                <?php if ($harga_per_kg !== null): ?>
                    <div class="text-muted small">Rp <?php echo number_format($harga_per_kg, 0, ',', '.'); ?>/kg</div>
                <?php endif; ?>
            </td>
            <td class="text-end">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr class="table-secondary">
            <td colspan="3" class="text-end"><strong>Total</strong></td>
            <td class="text-end"><strong>Rp <?php echo number_format($total, 0, ',', '.'); ?></strong></td>
        </tr>
    </tfoot>
</table>
</div>
<div class="mt-2"><strong>Status:</strong> <?php echo htmlspecialchars($rows[0]['status_pembayaran']); ?></div>
<div class="mt-1"><strong>Catatan:</strong> <?php echo nl2br(htmlspecialchars($rows[0]['notes'] ?? '-')); ?></div>
<?php
$html = ob_get_clean();
echo $html;
