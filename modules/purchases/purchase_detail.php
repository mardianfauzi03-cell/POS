<?php
session_start();
if (!isset($_SESSION['loggedin'])) { http_response_code(401); exit('Unauthorized'); }
require_once __DIR__ . '/../../config/db.php';

$no_sj = $_GET['no_sj'] ?? '';
if ($no_sj === '') { http_response_code(400); exit('No SJ tidak valid'); }

$stmt = $conn->prepare("SELECT p.nomor_pembelian, p.tanggal_pembelian, p.jumlah, p.biaya, p.total_biaya, p.status_pembayaran, p.notes,
                               pr.nama AS produk, s.nama AS supplier
                        FROM pembelian p
                        LEFT JOIN produk pr ON pr.id = p.produk_id
                        LEFT JOIN pemasok s ON s.id = p.pemasok_id
                        WHERE p.nomor_pembelian = ?
                        ORDER BY p.id ASC");
if (!$stmt) { http_response_code(500); exit('DB error'); }
$stmt->bind_param('s', $no_sj);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo '<div class="alert alert-warning mb-0">Data pembelian tidak ditemukan.</div>';
    exit;
}

$rows = $result->fetch_all(MYSQLI_ASSOC);

$total = 0;
ob_start();
?>
<div class="mb-2"><strong>No SJ:</strong> <?php echo htmlspecialchars($no_sj); ?></div>
<div class="mb-2"><strong>Supplier:</strong> <?php echo htmlspecialchars($rows[0]['supplier'] ?? '-'); ?></div>
<div class="mb-3"><strong>Tanggal:</strong> <?php echo date('d/m/Y H:i:s', strtotime($rows[0]['tanggal_pembelian'])); ?></div>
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
            <td class="text-end"><?php echo number_format($row['jumlah'], 0, ',', '.'); ?></td>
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
<div class="mt-2"><strong>Status:</strong> <?php echo htmlspecialchars($rows[0]['status_pembayaran']); ?></div>
<div class="mt-1"><strong>Catatan:</strong> <?php echo nl2br(htmlspecialchars($rows[0]['notes'] ?? '-')); ?></div>
<?php
$html = ob_get_clean();
echo $html;
