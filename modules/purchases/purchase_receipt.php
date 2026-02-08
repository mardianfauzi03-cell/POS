<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit('Unauthorized');
}
require_once __DIR__ . '/../../config/db.php';

$no_sj = $_GET['no_sj'] ?? '';
if (empty($no_sj)) {
    http_response_code(400);
    exit('No SJ tidak valid');
}

// Store settings
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [];
$ukuran_kertas = $settings['printer_laporan'] ?? '80';

// Purchase header
$stmt = $conn->prepare("SELECT p.nomor_pembelian, p.tanggal_pembelian, p.notes, s.nama AS supplier
                        FROM pembelian p
                        LEFT JOIN pemasok s ON p.pemasok_id = s.id
                        WHERE p.nomor_pembelian = ?
                        ORDER BY p.id ASC
                        LIMIT 1");
$stmt->bind_param('s', $no_sj);
$stmt->execute();
$purchase = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$purchase) {
    http_response_code(404);
    exit('Data pembelian tidak ditemukan');
}

// Items
$stmt_items = $conn->prepare("SELECT pr.nama AS nama_produk, p.jumlah, p.biaya
                              FROM pembelian p
                              LEFT JOIN produk pr ON p.produk_id = pr.id
                              WHERE p.nomor_pembelian = ?
                              ORDER BY p.id ASC");
$stmt_items->bind_param('s', $no_sj);
$stmt_items->execute();
$result_items = $stmt_items->get_result();
$items = [];
$grand_total = 0;
while ($row = $result_items->fetch_assoc()) {
    $items[] = $row;
    $grand_total += ((float)$row['biaya'] * (int)$row['jumlah']);
}
$stmt_items->close();

// Build receipt HTML
ob_start();
?>
<div style="width: <?php echo htmlspecialchars($ukuran_kertas); ?>mm; font-family: 'Courier New', monospace; font-size: 11px; line-height: 1.4;">
    <div style="text-align: center; margin-bottom: 8px;">
        <div style="font-weight: bold; margin-bottom: 4px; font-size: 12px;">
            <?php echo strtoupper($settings['nama_toko'] ?? 'TOKO'); ?>
        </div>
        <?php if (!empty($settings['alamat_toko'])): ?>
            <div style="font-size: 10px;">
                <?php echo nl2br(htmlspecialchars($settings['alamat_toko'])); ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($settings['no_tlp_toko'])): ?>
            <div style="font-size: 10px; margin-top: 2px;">
                <?php echo htmlspecialchars($settings['no_tlp_toko']); ?>
            </div>
        <?php endif; ?>
    </div>

    <div style="text-align: center; font-size: 11px; margin: 6px 0; font-weight: bold;">NOTA PEMBELIAN</div>
    <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>

    <div style="font-size: 10px; margin-bottom: 4px;">
        <div style="margin-bottom: 2px;">No SJ: <?php echo htmlspecialchars($purchase['nomor_pembelian']); ?></div>
        <div style="margin-bottom: 2px;">Tanggal: <?php echo date('d/m/Y H:i:s', strtotime($purchase['tanggal_pembelian'])); ?></div>
        <div style="margin-bottom: 2px;">Supplier: <?php echo htmlspecialchars($purchase['supplier'] ?? '-'); ?></div>
        <div style="margin-bottom: 2px;">Admin: <?php echo htmlspecialchars($_SESSION['username'] ?? '-'); ?></div>
    </div>

    <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>

    <?php foreach ($items as $item):
        $subtotal = (float)$item['biaya'] * (int)$item['jumlah'];
    ?>
        <div style="margin-bottom: 5px;">
            <div style="font-weight: bold; margin-bottom: 2px;">
                <?php echo strtoupper($item['nama_produk'] ?? '-'); ?>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 10px;">
                <span><?php echo (int)$item['jumlah']; ?> x Rp <?php echo number_format($item['biaya'], 0, ',', '.'); ?></span>
                <span>Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
            </div>
        </div>
    <?php endforeach; ?>

    <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>

    <div style="display: flex; justify-content: space-between; margin-bottom: 4px; font-size: 11px; font-weight: bold;">
        <span>TOTAL</span>
        <span>Rp <?php echo number_format($grand_total, 0, ',', '.'); ?></span>
    </div>

    <?php if (!empty($purchase['notes'])): ?>
        <div style="font-size: 10px; margin-bottom: 4px;">
            Catatan: <?php echo nl2br(htmlspecialchars($purchase['notes'])); ?>
        </div>
    <?php endif; ?>

    <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
    <div style="text-align: center; font-size: 10px; margin-bottom: 4px;">
        <div><?php echo htmlspecialchars($settings['footer_struk'] ?? 'Terima Kasih'); ?></div>
    </div>
</div>
<?php
echo ob_get_clean();
?>
