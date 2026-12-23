<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}
require_once '../../config/db.php';
require_once '../../helpers/menu_access_helper.php';
require_once '../../helpers/log_helper.php';
require_once '../../helpers/tenant_helper.php';

// Check menu access untuk retur pembelian
enforceMenuAccess($conn, 'retur_pembelian');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? null;
    $pembelian_id = $_POST['pembelian_id'] ?? null;
    $jumlah_retur = $_POST['jumlah_retur'] ?? 0;
    $harga_satuan = $_POST['harga_satuan'] ?? 0;
    $alasan_retur = $_POST['alasan_retur'] ?? '';
    $keterangan = $_POST['keterangan'] ?? '';
    $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

    // Validate input
    if (empty($pembelian_id) || empty($jumlah_retur) || empty($alasan_retur)) {
        header("Location: retur_pembelian.php?error=Semua field yang wajib harus diisi");
        exit;
    }

    // Get purchase details
    $stmt = $conn->prepare("SELECT 
                            p.nomor_pembelian, 
                            p.produk_id, 
                            pd.nama as nama_produk, 
                            p.biaya, 
                            p.satuan_digunakan 
                           FROM pembelian p 
                           LEFT JOIN produk pd ON p.produk_id = pd.id 
                           WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? 
                           LIMIT 1");
    $stmt->bind_param('iii', $pembelian_id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        header("Location: retur_pembelian.php?error=Transaksi pembelian tidak ditemukan");
        exit;
    }

    $purchase = $result->fetch_assoc();
    $stmt->close();

    // Calculate total return
    $total_retur = $jumlah_retur * $harga_satuan;
    $nama_produk_esc = $conn->real_escape_string($purchase['nama_produk'] ?? 'Produk');
    $alasan_retur_esc = $conn->real_escape_string($alasan_retur);
    $keterangan_esc = $conn->real_escape_string($keterangan);
    $satuan_digunakan_esc = $conn->real_escape_string($purchase['satuan_digunakan'] ?? '');

    if ($id) {
        // Update existing return
        $sql = "UPDATE retur_pembelian 
                SET jumlah_retur = $jumlah_retur, 
                    harga_satuan = $harga_satuan, 
                    total_retur = $total_retur, 
                    alasan_retur = '$alasan_retur_esc', 
                    keterangan = '$keterangan_esc',
                    updated_at = NOW()
                WHERE id = " . intval($id) . " AND tenant_id = {$tenantId} AND store_id = {$storeId}";
        
        if ($conn->query($sql) === TRUE) {
            header("Location: retur_pembelian.php?success=Retur berhasil diperbarui");
            exit;
        } else {
            header("Location: retur_pembelian.php?error=" . urlencode($conn->error));
            exit;
        }
    } else {
        // Insert new return
        $sql = "INSERT INTO retur_pembelian 
                (tenant_id, store_id, nomor_pembelian, tanggal_retur, pembelian_id, produk_id, nama_produk, jumlah_retur, satuan_digunakan, 
                 harga_satuan, total_retur, alasan_retur, keterangan, status, diinput_oleh) 
                VALUES 
                ($tenantId, $storeId, '$purchase[nomor_pembelian]', NOW(), $pembelian_id, '$purchase[produk_id]', '$nama_produk_esc', $jumlah_retur, 
                 '$satuan_digunakan_esc', $harga_satuan, $total_retur, '$alasan_retur_esc', '$keterangan_esc', 'pending', " . ($user_id ? $user_id : 'NULL') . ")";
        
        if ($conn->query($sql) === TRUE) {
            $retur_id = $conn->insert_id;
            // Log activity
            if ($user_id) {
                $desc = "Tambah retur pembelian - $purchase[nomor_pembelian] (Rp " . number_format($total_retur, 0, ',', '.') . ")";
                logActivity($conn, $user_id, $desc, "retur_pembelian", $retur_id);
            }
            header("Location: retur_pembelian.php?success=Retur berhasil ditambahkan");
            exit;
        } else {
            header("Location: retur_pembelian.php?error=" . urlencode($conn->error));
            exit;
        }
    }
} else {
    header("Location: retur_pembelian.php");
    exit;
}
?>
