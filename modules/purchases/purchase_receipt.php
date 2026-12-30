<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit('Unauthorized');
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/cancel_transaction_helper.php';
require_once __DIR__ . '/../../helpers/creator_identity_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';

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

function purchase_receipt_column_exists($conn, $column_name) {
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
    http_response_code(400);
    exit('No SJ tidak valid');
}

// Store settings (scoped to active tenant & store)
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$ukuran_kertas = $settings['printer_laporan'] ?? '80';

// Purchase header
$has_cancel_cols = purchase_receipt_column_exists($conn, 'status') && purchase_receipt_column_exists($conn, 'cancelled_at');
$has_creator_col = purchase_receipt_column_exists($conn, 'dibuat_oleh');
$cancel_select = $has_cancel_cols
    ? ', p.status, p.cancelled_at, p.cancelled_by_name, p.cancel_reason'
    : ", 'completed' AS status, NULL AS cancelled_at, NULL AS cancelled_by_name, NULL AS cancel_reason";
$creator_select = $has_creator_col
    ? ", COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama"
    : ", 'Pengguna tidak diketahui' AS pembuat_nama";
$creator_join = $has_creator_col ? "LEFT JOIN pengguna u ON p.dibuat_oleh = u.id" : "";
$stmt = $conn->prepare("SELECT p.nomor_pembelian, p.tanggal_pembelian, p.notes, p.status_pembayaran, s.nama AS supplier{$cancel_select}{$creator_select}
                        FROM pembelian p
                        LEFT JOIN pemasok s ON p.pemasok_id = s.id AND s.tenant_id = p.tenant_id AND s.store_id = p.store_id
                        {$creator_join}
                        WHERE p.nomor_pembelian = ? AND p.tenant_id = ? AND p.store_id = ?
                        ORDER BY p.id ASC
                        LIMIT 1");
$stmt->bind_param('sii', $no_sj, $tenantId, $storeId);
$stmt->execute();
$purchase = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$purchase) {
    http_response_code(404);
    exit('Data pembelian tidak ditemukan');
}

// Items
$has_jumlah_konversi = purchase_receipt_column_exists($conn, 'jumlah_konversi');
$has_satuan_digunakan = purchase_receipt_column_exists($conn, 'satuan_digunakan');
$has_nama_produk = purchase_receipt_column_exists($conn, 'nama_produk');
$jumlah_konversi_select = $has_jumlah_konversi ? 'p.jumlah_konversi' : 'p.jumlah';
$satuan_select = $has_satuan_digunakan ? 'p.satuan_digunakan' : "''";
$produk_select = $has_nama_produk ? 'COALESCE(p.nama_produk, pr.nama)' : 'pr.nama';

$stmt_items = $conn->prepare("SELECT {$produk_select} AS nama_produk, p.jumlah, {$jumlah_konversi_select} AS jumlah_konversi, {$satuan_select} AS satuan_digunakan, p.biaya, p.total_biaya
                              FROM pembelian p
                              LEFT JOIN produk pr ON p.produk_id = pr.id AND pr.tenant_id = p.tenant_id AND pr.store_id = p.store_id
                              WHERE p.nomor_pembelian = ? AND p.tenant_id = ? AND p.store_id = ?
                              ORDER BY p.id ASC");
$stmt_items->bind_param('sii', $no_sj, $tenantId, $storeId);
$stmt_items->execute();
$result_items = $stmt_items->get_result();
$items = [];
$grand_total = 0;
while ($row = $result_items->fetch_assoc()) {
    $items[] = $row;
    $lineTotal = isset($row['total_biaya']) && (float)$row['total_biaya'] > 0
        ? (float)$row['total_biaya']
        : ((float)$row['biaya'] * (float)$row['jumlah']);
    $grand_total += $lineTotal;
}
$stmt_items->close();
$creator_display = resolveCreatorDisplayName($purchase['pembuat_nama'] ?? '');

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

// Build receipt HTML
ob_start();
?>
<div style="width: 200mm; max-width: 100%; font-family: Arial, sans-serif; font-size: 11px; line-height: 1.4; padding: 10px; background: white;">
    <div style="text-align: center; margin-bottom: 12px; border-bottom: 1px solid #000; padding-bottom: 8px;">
        <div style="font-size: 13px; font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
        <?php if ($alamat_toko_report !== ''): ?>
            <div style="font-size: 10px; color: #666;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
        <?php endif; ?>
    </div>
    
    <!-- Header Info -->
    <div style="margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #000;">
        <div style="font-size: 10px; font-weight: 700; margin-bottom: 3px; letter-spacing: 0.4px;">
            JENIS TRANSAKSI: PEMBELIAN BARANG
        </div>
        <div style="font-size: 10px; margin-bottom: 2px;">
            <strong>No SJ:</strong> <?php echo htmlspecialchars($purchase['nomor_pembelian']); ?>
        </div>
        <div style="font-size: 10px; margin-bottom: 2px;">
            <strong>Supplier:</strong> <?php echo strtoupper(htmlspecialchars($purchase['supplier'] ?? '-')); ?>
        </div>
        <div style="font-size: 10px; margin-bottom: 2px;">
            <strong>Tanggal:</strong> <?php echo date('d/m/Y H:i', strtotime($purchase['tanggal_pembelian'])); ?>
        </div>
        <div style="font-size: 10px;">
            <strong>Dibuat Oleh:</strong> <?php echo htmlspecialchars($creator_display); ?>
        </div>
    </div>
    <?php
        echo renderReceiptCancellationBannerHtml(
            $purchase['nomor_pembelian'] ?? '',
            $purchase['status'] ?? 'completed',
            $purchase['cancelled_by_name'] ?? '',
            $purchase['cancelled_at'] ?? '',
            $purchase['cancel_reason'] ?? ''
        );
    ?>
    
    <!-- Items Table -->
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 10px; border: 1px solid #000;">
        <thead>
            <tr style="border-bottom: 1px solid #000;">
                <th style="text-align: left; padding: 5px 5px; font-weight: bold; word-wrap: break-word; border-right: 1px solid #000;">Produk</th>
                <th style="text-align: center; padding: 5px 5px; width: 12%; font-weight: bold; border-right: 1px solid #000;">Jumlah</th>
                <th style="text-align: right; padding: 5px 5px; width: 22%; font-weight: bold; border-right: 1px solid #000;">Harga Beli</th>
                <th style="text-align: right; padding: 5px 5px; width: 22%; font-weight: bold;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
        <?php 
        $total_qty = 0;
        foreach ($items as $item):
            $subtotal = (isset($item['total_biaya']) && (float)$item['total_biaya'] > 0)
                ? (float)$item['total_biaya']
                : ((float)$item['biaya'] * (float)$item['jumlah']);
            $qty_total_val = (float)($item['jumlah_konversi'] ?? 0) > 0 ? (float)$item['jumlah_konversi'] : (float)$item['jumlah'];
            $total_qty += $qty_total_val;
            $qty_display = format_qty_unit_purchase($item['jumlah'] ?? 0, $item['satuan_digunakan'] ?? '', $item['jumlah_konversi'] ?? 0);
        ?>
            <tr style="border-bottom: 1px solid #e0e0e0;">
                <td style="padding: 4px 5px; word-wrap: break-word; border-right: 1px solid #e0e0e0;"><?php echo htmlspecialchars($item['nama_produk'] ?? '-'); ?></td>
                <td style="text-align: center; padding: 4px 5px; border-right: 1px solid #e0e0e0;"><?php echo htmlspecialchars($qty_display); ?></td>
                <td style="text-align: right; padding: 4px 5px; border-right: 1px solid #e0e0e0;">Rp <?php echo number_format((float)$item['biaya'], 0, ',', '.'); ?></td>
                <td style="text-align: right; padding: 4px 5px;">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    
    <!-- Total -->
    <?php
    // Ambil biaya tambahan dari database (ambil dari baris pertama)
    $biaya_sopir = 0;
    $biaya_kuli = 0;
    $dp = 0;
    
    $biaya_query = "SELECT biaya_sopir, biaya_kuli, dp FROM pembelian WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ? LIMIT 1";
    $biaya_stmt = $conn->prepare($biaya_query);
    if ($biaya_stmt) {
        $biaya_stmt->bind_param('sii', $no_sj, $tenantId, $storeId);
        $biaya_stmt->execute();
        $biaya_result = $biaya_stmt->get_result();
        if ($biaya_row = $biaya_result->fetch_assoc()) {
            $biaya_sopir = (float)($biaya_row['biaya_sopir'] ?? 0);
            $biaya_kuli = (float)($biaya_row['biaya_kuli'] ?? 0);
            $dp = (float)($biaya_row['dp'] ?? 0);
        }
        $biaya_stmt->close();
    }
    
    // Hitung total bayar
    $total_bayar = $grand_total - $biaya_sopir - $biaya_kuli - $dp;
    ?>
    <div style="margin-bottom: 12px; border: 1px solid #000; border-top: 2px solid #000;">
            <div style="display: grid; grid-template-columns: 1fr 12% 22% 22%; gap: 0; font-weight: bold; font-size: 11px;">
            <div style="padding: 6px 5px; border-right: 1px solid #000; text-align: left;">Total</div>
                <div style="padding: 6px 5px; border-right: 1px solid #000; text-align: center;"><?php echo format_decimal_id($total_qty); ?></div>
            <div style="padding: 6px 5px; border-right: 1px solid #000;">&nbsp;</div>
            <div style="padding: 6px 5px; text-align: right;">Rp <?php echo number_format($grand_total, 0, ',', '.'); ?></div>
        </div>
        <?php if ($biaya_sopir > 0 || $biaya_kuli > 0 || $dp > 0): ?>
        <div style="border-top: 1px solid #000; padding: 6px 5px; font-size: 10px;">
            <?php if ($biaya_sopir > 0): ?>
            <div style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>Biaya Sopir</span>
                <span>- Rp <?php echo number_format($biaya_sopir, 0, ',', '.'); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($biaya_kuli > 0): ?>
            <div style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>Biaya Kuli</span>
                <span>- Rp <?php echo number_format($biaya_kuli, 0, ',', '.'); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($dp > 0): ?>
            <div style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>DP (Down Payment)</span>
                <span>- Rp <?php echo number_format($dp, 0, ',', '.'); ?></span>
            </div>
            <?php endif; ?>
            <div style="border-top: 1px solid #000; padding-top: 4px; display: flex; justify-content: space-between; font-weight: bold; font-size: 11px;">
                <span>Total Bayar</span>
                <span>Rp <?php echo number_format($total_bayar, 0, ',', '.'); ?></span>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Status -->
    <div style="text-align: center; font-size: 10px; margin-bottom: 12px;">
        <strong>Status: <?php echo strtoupper(htmlspecialchars((string)($purchase['status_pembayaran'] ?? 'PAID'))); ?></strong>
    </div>
    
    <!-- Catatan -->
    <?php if (trim((string)($purchase['notes'] ?? '')) !== ''): ?>
        <div style="font-size: 9px; margin-bottom: 12px; word-break: break-word;">
            <strong>Keterangan:</strong><br>
            <?php echo nl2br(htmlspecialchars((string)$purchase['notes'])); ?>
        </div>
    <?php endif; ?>
    
    <!-- Signature Section -->
    <div style="margin-top: 24px;">
        <div style="display: flex; justify-content: space-between; gap: 20px;">
            <!-- Pengirim -->
            <div style="flex: 1; text-align: center;">
                <div style="font-size: 10px; font-weight: bold;">Pengirim</div>
                <div style="height: 44px;">&nbsp;</div>
                <div style="border-top: 1px solid #000; padding-top: 4px; font-size: 9px;">(...........................)</div>
            </div>
            <!-- Penerima -->
            <div style="flex: 1; text-align: center;">
                <div style="font-size: 10px; font-weight: bold;">Penerima</div>
                <div style="height: 44px;">&nbsp;</div>
                <div style="border-top: 1px solid #000; padding-top: 4px; font-size: 9px;">(...........................)</div>
                <div style="font-size: 9px; font-weight: 600; margin-top: 2px;"><?php echo htmlspecialchars($creator_display); ?></div>
            </div>
        </div>
    </div>
    
</div>
<?php
echo ob_get_clean();
?>
