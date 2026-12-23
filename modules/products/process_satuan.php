<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';

// Check menu access untuk products
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
enforceMenuAccess($conn, 'products');
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'];

    function table_exists($conn, $table_name) {
        $query = "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $table_name);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result && $result->num_rows > 0;
    }

    function column_exists($conn, $table_name, $column_name) {
        $query = "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ss", $table_name, $column_name);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result && $result->num_rows > 0;
    }

    if ($action == 'add') {
        $nama_satuan = trim($_POST['nama_satuan']);
        $konversi = isset($_POST['konversi']) ? floatval($_POST['konversi']) : (isset($_POST['berat_kg']) ? floatval($_POST['berat_kg']) : 1.0);
        if ($konversi <= 0) $konversi = 1.0;
        $deskripsi = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : '';

        if (empty($nama_satuan)) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama satuan harus diisi dengan benar'];
            $redirect = isset($_POST['source']) && $_POST['source'] == 'products' ? 'products.php' : 'multisatuan.php';
            header("Location: $redirect");
            exit;
        }

        $hasBerat = column_exists($conn, 'satuan', 'berat_kg');
        $hasKonv = column_exists($conn, 'satuan', 'konversi');
        $hasActive = column_exists($conn, 'satuan', 'is_active');

        if ($hasBerat && $hasKonv) {
            $sql = $hasActive 
                ? "INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, berat_kg, deskripsi, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)"
                : "INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, berat_kg, deskripsi) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iisdds", $tenantId, $storeId, $nama_satuan, $konversi, $konversi, $deskripsi);
        } elseif ($hasKonv) {
            $sql = $hasActive 
                ? "INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, deskripsi, is_active) VALUES (?, ?, ?, ?, ?, 1)"
                : "INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, deskripsi) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iisds", $tenantId, $storeId, $nama_satuan, $konversi, $deskripsi);
        } elseif ($hasBerat) {
            $sql = $hasActive 
                ? "INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, deskripsi, is_active) VALUES (?, ?, ?, ?, ?, 1)"
                : "INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, deskripsi) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iisds", $tenantId, $storeId, $nama_satuan, $konversi, $deskripsi);
        } else {
            $stmt = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, deskripsi) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("iiss", $tenantId, $storeId, $nama_satuan, $deskripsi);
        }
        
        if ($stmt && $stmt->execute()) {
            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id) {
                $satuan_id = $conn->insert_id;
                logActivity($conn, $user_id, "Tambah satuan - $nama_satuan (konversi: $konversi)", "satuan", $satuan_id);
            }
            $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan berhasil ditambahkan'];
        } else {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . ($stmt ? $stmt->error : $conn->error)];
        }
        if ($stmt) $stmt->close();
        
        // Redirect ke products.php jika dipanggil dari form quick add, multisatuan.php jika dari multisatuan page
        $redirect = isset($_POST['source']) && $_POST['source'] == 'products' ? 'products.php' : 'multisatuan.php';
        header("Location: $redirect");
        exit;

    } elseif ($action == 'edit') {
        $id = intval($_POST['id']);
        $nama_satuan = trim($_POST['nama_satuan']);
        $konversi = isset($_POST['konversi']) ? floatval($_POST['konversi']) : (isset($_POST['berat_kg']) ? floatval($_POST['berat_kg']) : 1.0);
        if ($konversi <= 0) $konversi = 1.0;
        $deskripsi = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : '';

        if (empty($nama_satuan) || $id <= 0) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama satuan harus diisi dengan benar'];
            header("Location: multisatuan.php");
            exit;
        }

        $old_name = '';
        $stmt_old = $conn->prepare("SELECT nama_satuan FROM satuan WHERE id = ? AND tenant_id = ? AND store_id = ?");
        $stmt_old->bind_param("iii", $id, $tenantId, $storeId);
        $stmt_old->execute();
        $old_row = $stmt_old->get_result()->fetch_assoc();
        $stmt_old->close();
        if ($old_row && isset($old_row['nama_satuan'])) {
            $old_name = $old_row['nama_satuan'];
        }

        $hasBerat = column_exists($conn, 'satuan', 'berat_kg');
        $hasKonv = column_exists($conn, 'satuan', 'konversi');

        if ($hasBerat && $hasKonv) {
            $stmt = $conn->prepare("UPDATE satuan SET nama_satuan=?, konversi=?, berat_kg=?, deskripsi=? WHERE id=? AND tenant_id=? AND store_id=?");
            $stmt->bind_param("sddsiii", $nama_satuan, $konversi, $konversi, $deskripsi, $id, $tenantId, $storeId);
        } elseif ($hasKonv) {
            $stmt = $conn->prepare("UPDATE satuan SET nama_satuan=?, konversi=?, deskripsi=? WHERE id=? AND tenant_id=? AND store_id=?");
            $stmt->bind_param("sdsiii", $nama_satuan, $konversi, $deskripsi, $id, $tenantId, $storeId);
        } elseif ($hasBerat) {
            $stmt = $conn->prepare("UPDATE satuan SET nama_satuan=?, berat_kg=?, deskripsi=? WHERE id=? AND tenant_id=? AND store_id=?");
            $stmt->bind_param("sdsiii", $nama_satuan, $konversi, $deskripsi, $id, $tenantId, $storeId);
        } else {
            $stmt = $conn->prepare("UPDATE satuan SET nama_satuan=?, deskripsi=? WHERE id=? AND tenant_id=? AND store_id=?");
            $stmt->bind_param("ssiii", $nama_satuan, $deskripsi, $id, $tenantId, $storeId);
        }
        
        if ($stmt && $stmt->execute()) {
            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id) {
                logActivity($conn, $user_id, "Edit satuan - $nama_satuan (konversi: $konversi)", "satuan", $id);
            }
            if ($old_name !== '' && strcasecmp($old_name, $nama_satuan) !== 0) {
                $update_targets = [
                    ['produk', 'satuan_default']
                ];

                foreach ($update_targets as $target) {
                    $table = $target[0];
                    $column = $target[1];
                    if (!table_exists($conn, $table) || !column_exists($conn, $table, $column)) {
                        continue;
                    }
                    $sql = "UPDATE {$table} SET {$column} = ? WHERE {$column} = ? AND tenant_id = ? AND store_id = ?";
                    $upd = $conn->prepare($sql);
                    if ($upd) {
                        $upd->bind_param("ssii", $nama_satuan, $old_name, $tenantId, $storeId);
                        $upd->execute();
                        $upd->close();
                    }
                }
            }
            $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan berhasil diupdate'];
        } else {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
        }
        $stmt->close();
        header("Location: multisatuan.php");
        exit;
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    // Check foreign key constraint
    $check_sql = "SELECT COUNT(*) as total FROM produk_satuan WHERE satuan_id = ? AND tenant_id = ? AND store_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("iii", $id, $tenantId, $storeId);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();

    if ($check_result['total'] > 0) {
        $_SESSION['alert'] = ['type' => 'warning', 'message' => 'Gagal menghapus satuan! Satuan ini masih digunakan oleh ' . $check_result['total'] . ' produk. Hapus relasi produk terlebih dahulu.'];
        header("Location: multisatuan.php");
        exit;
    }

    // Get satuan name for logging BEFORE deleting
    $nameStmt = $conn->prepare("SELECT nama_satuan FROM satuan WHERE id=? AND tenant_id=? AND store_id=?");
    $nameStmt->bind_param("iii", $id, $tenantId, $storeId);
    $nameStmt->execute();
    $nameResult = $nameStmt->get_result()->fetch_assoc();
    $nameStmt->close();

    $stmt = $conn->prepare("DELETE FROM satuan WHERE id=? AND tenant_id=? AND store_id=?");
    $stmt->bind_param("iii", $id, $tenantId, $storeId);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id) {
                if ($nameResult) {
                    logActivity($conn, $user_id, "Hapus satuan - " . $nameResult['nama_satuan'], "satuan", $id);
                } else {
                    logActivity($conn, $user_id, "Hapus satuan - ID: $id", "satuan", $id);
                }
            }
        }
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan berhasil dihapus'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
    }
    $stmt->close();
    header("Location: multisatuan.php");
    exit;
}

$conn->close();
?>