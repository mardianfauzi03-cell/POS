<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/stock_mutation_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
ob_start();

// Check if user is logged in and has permission
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if (ob_get_length()) { ob_clean(); }
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Check menu access untuk stock adjustment
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'stock_adjustment', $role)) {
        if (ob_get_length()) { ob_clean(); }
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$action = isset($_POST['action']) ? $_POST['action'] : 'save';
$pengguna_id = $_SESSION['user_id'] ?? ($_SESSION['id'] ?? null);

// Handle delete
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
        exit;
    }

    // Get current adjustment data first
    $get_sql = "SELECT ps.*, p.nama FROM penyesuaian_stok ps JOIN produk p ON ps.produk_id = p.id WHERE ps.id = ? AND ps.tenant_id = ? AND ps.store_id = ?";
    $get_stmt = $conn->prepare($get_sql);
    $get_stmt->bind_param("iii", $id, $tenantId, $storeId);
    $get_stmt->execute();
    $get_result = $get_stmt->get_result();
    
    if ($get_result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
        exit;
    }

    $adjustment = $get_result->fetch_assoc();
    $produk_id = $adjustment['produk_id'];
    $jumlah = $adjustment['jumlah'];
    $tipe = $adjustment['tipe_penyesuaian'];
    $nama_produk = $adjustment['nama'];

    // Revert stock change
    $revert_type = $tipe === 'tambah' ? 'kurang' : 'tambah';
    $update_stok_sql = "UPDATE produk SET stok = stok " . ($revert_type === 'kurang' ? '-' : '+') . " ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $update_stmt = $conn->prepare($update_stok_sql);
    $update_stmt->bind_param("iiii", $jumlah, $produk_id, $tenantId, $storeId);
    $update_stmt->execute();

    // Delete adjustment record
    $delete_sql = "DELETE FROM penyesuaian_stok WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $delete_stmt = $conn->prepare($delete_sql);
    $delete_stmt->bind_param("iii", $id, $tenantId, $storeId);
    
    if ($delete_stmt->execute()) {
        // Log activity
        logActivity($conn, $pengguna_id, "Hapus penyesuaian stok - $nama_produk ($jumlah $tipe)", "penyesuaian_stok", $id);
        if (ob_get_length()) { ob_clean(); }
        echo json_encode(['success' => true, 'message' => 'Penyesuaian berhasil dihapus']);
    } else {
        if (ob_get_length()) { ob_clean(); }
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus penyesuaian: ' . $conn->error]);
    }
    exit;
}

// Handle save (add/edit)
$produk_id = intval($_POST['produk_id'] ?? 0);
$tipe_penyesuaian = trim($_POST['tipe_penyesuaian'] ?? '');
$jumlah = intval($_POST['jumlah'] ?? 0);
$keterangan = trim($_POST['keterangan'] ?? '');
$id = isset($_POST['id']) && !empty($_POST['id']) ? intval($_POST['id']) : null;

// Validation
if ($produk_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Produk tidak valid']);
    exit;
}

if (!in_array($tipe_penyesuaian, ['tambah', 'kurang'])) {
    echo json_encode(['success' => false, 'message' => 'Tipe penyesuaian tidak valid']);
    exit;
}

if ($jumlah <= 0) {
    echo json_encode(['success' => false, 'message' => 'Jumlah harus lebih dari 0']);
    exit;
}

// Check if product exists in active store
$prod_check_sql = "SELECT id, stok, nama FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?";
$prod_check_stmt = $conn->prepare($prod_check_sql);
$prod_check_stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
$prod_check_stmt->execute();
$prod_result = $prod_check_stmt->get_result();

if ($prod_result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan']);
    exit;
}

$produk = $prod_result->fetch_assoc();
$current_stok = intval($produk['stok']);
$nama_produk_add = $produk['nama'];

// Handle edit
if ($id && $id > 0) {
    // Get old adjustment data with product name
    $old_sql = "SELECT ps.*, p.nama FROM penyesuaian_stok ps JOIN produk p ON ps.produk_id = p.id WHERE ps.id = ? AND ps.tenant_id = ? AND ps.store_id = ?";
    $old_stmt = $conn->prepare($old_sql);
    $old_stmt->bind_param("iii", $id, $tenantId, $storeId);
    $old_stmt->execute();
    $old_result = $old_stmt->get_result();
    
    if ($old_result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Data penyesuaian tidak ditemukan']);
        exit;
    }

    $old_data = $old_result->fetch_assoc();
    $nama_produk = $old_data['nama'];
    
    // Revert old change
    $revert_type = $old_data['tipe_penyesuaian'] === 'tambah' ? '-' : '+';
    $revert_sql = "UPDATE produk SET stok = stok " . $revert_type . " ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $revert_stmt = $conn->prepare($revert_sql);
    $revert_stmt->bind_param("iiii", intval($old_data['jumlah']), $produk_id, $tenantId, $storeId);
    $revert_stmt->execute();

    // Apply new change
    $op = $tipe_penyesuaian === 'tambah' ? '+' : '-';
    $apply_sql = "UPDATE produk SET stok = stok " . $op . " ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $apply_stmt = $conn->prepare($apply_sql);
    $apply_stmt->bind_param("iiii", $jumlah, $produk_id, $tenantId, $storeId);
    $apply_stmt->execute();

    // Update adjustment record
    $update_sql = "UPDATE penyesuaian_stok 
                   SET produk_id = ?, jumlah = ?, tipe_penyesuaian = ?, keterangan = ?
                   WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("iissiii", $produk_id, $jumlah, $tipe_penyesuaian, $keterangan, $id, $tenantId, $storeId);
    
    if ($update_stmt->execute()) {
        logActivity($conn, "Edit penyesuaian stok - $nama_produk ($jumlah $tipe_penyesuaian)", "penyesuaian_stok", $id);
        echo json_encode(['success' => true, 'message' => 'Penyesuaian berhasil diubah']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal mengubah penyesuaian: ' . $conn->error]);
    }
    exit;
}

// Handle add
// Check if stock will go negative (for kurang operation)
if ($tipe_penyesuaian === 'kurang' && $current_stok < $jumlah) {
    echo json_encode(['success' => false, 'message' => 'Stok tidak cukup. Stok saat ini: ' . $current_stok]);
    exit;
}

// Update product stock
$op = $tipe_penyesuaian === 'tambah' ? '+' : '-';
$update_stok_sql = "UPDATE produk SET stok = stok " . $op . " ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
$update_stok_stmt = $conn->prepare($update_stok_sql);
$update_stok_stmt->bind_param("iiii", $jumlah, $produk_id, $tenantId, $storeId);
$update_stok_stmt->execute();

// Insert adjustment record
if ($pengguna_id) {
    $insert_sql = "INSERT INTO penyesuaian_stok 
                   (tenant_id, store_id, produk_id, jumlah, tipe_penyesuaian, keterangan, pengguna_id, tanggal_penyesuaian)
                   VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("iiiissi", $tenantId, $storeId, $produk_id, $jumlah, $tipe_penyesuaian, $keterangan, $pengguna_id);
} else {
    $insert_sql = "INSERT INTO penyesuaian_stok 
                   (tenant_id, store_id, produk_id, jumlah, tipe_penyesuaian, keterangan, pengguna_id, tanggal_penyesuaian)
                   VALUES (?, ?, ?, ?, ?, ?, NULL, NOW())";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("iiiiss", $tenantId, $storeId, $produk_id, $jumlah, $tipe_penyesuaian, $keterangan);
}

if ($insert_stmt->execute()) {
    $new_id = $conn->insert_id;
    logActivity($conn, "Tambah penyesuaian stok - $nama_produk_add ($jumlah $tipe_penyesuaian)", "penyesuaian_stok", $new_id);
    
    // Log mutasi stok
    $saldoStmt = $conn->prepare("SELECT stok, COALESCE(satuan_default, 'pcs') as satuan FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    $row_s = null;
    if ($saldoStmt) {
        $pidInt = (int)$produk_id;
        $saldoStmt->bind_param('iii', $pidInt, $tenantId, $storeId);
        $saldoStmt->execute();
        $row_s = $saldoStmt->get_result()->fetch_assoc();
        $saldoStmt->close();
    }
    $final_stk = $row_s ? (float)$row_s['stok'] : ($tipe_penyesuaian === 'tambah' ? $current_stok + $jumlah : $current_stok - $jumlah);
    $satuan_p = $row_s['satuan'] ?? 'pcs';
    $q_in = ($tipe_penyesuaian === 'tambah') ? (float)$jumlah : 0;
    $q_out = ($tipe_penyesuaian === 'kurang') ? (float)$jumlah : 0;
    $u_name = $_SESSION['username'] ?? 'Petugas';
    logStockMutation($conn, $produk_id, 'penyesuaian_stok', 'ADJ-' . $new_id, $q_in, $q_out, $final_stk, $satuan_p, "Penyesuaian stok: " . $keterangan, $pengguna_id, $u_name);

    if (ob_get_length()) { ob_clean(); }
    echo json_encode(['success' => true, 'message' => 'Penyesuaian berhasil ditambahkan']);
} else {
    if (ob_get_length()) { ob_clean(); }
    echo json_encode(['success' => false, 'message' => 'Gagal menambahkan penyesuaian: ' . $conn->error]);
}

$conn->close();

/**
 * Log activity to log_aktivitas table
 */
function logActivity($conn, $deskripsi, $tabel, $tabel_id) {
    $pengguna_id = $_SESSION['user_id'] ?? ($_SESSION['id'] ?? null);
    $tenantId = getCurrentTenantId();
    $storeId = getCurrentStoreId();
    if ($pengguna_id) {
        $log_sql = "INSERT INTO log_aktivitas (tenant_id, store_id, pengguna_id, deskripsi, tabel, tabel_id)
                    VALUES (?, ?, ?, ?, ?, ?)";
        $log_stmt = $conn->prepare($log_sql);
        $log_stmt->bind_param("iiissi", $tenantId, $storeId, $pengguna_id, $deskripsi, $tabel, $tabel_id);
    } else {
        $log_sql = "INSERT INTO log_aktivitas (tenant_id, store_id, pengguna_id, deskripsi, tabel, tabel_id)
                    VALUES (?, ?, NULL, ?, ?, ?)";
        $log_stmt = $conn->prepare($log_sql);
        $log_stmt->bind_param("iissi", $tenantId, $storeId, $deskripsi, $tabel, $tabel_id);
    }
    $log_stmt->execute();
}
?>
