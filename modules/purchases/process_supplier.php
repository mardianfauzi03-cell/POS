<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'suppliers'
enforceMenuAccess($conn, 'suppliers');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = $_POST['name'] ?? '';
    $contact = $_POST['contact'] ?? '';
    $address = $_POST['address'] ?? '';

    if ($id > 0) {
        // Update existing supplier
        $sql = "UPDATE pemasok SET nama = ?, telepon = ?, alamat = ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssiii", $name, $contact, $address, $id, $tenantId, $storeId);
    } else {
        // Insert new supplier
        $sql = "INSERT INTO pemasok (tenant_id, store_id, nama, telepon, alamat) VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iisss", $tenantId, $storeId, $name, $contact, $address);
    }

    if ($stmt->execute()) {
                // Log aktivitas
                $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
                $action = $id > 0 ? 'Edit' : 'Tambah';
                $supplier_id_final = $id > 0 ? $id : $conn->insert_id;
                if ($user_id) {
                    logSupplier($conn, $user_id, $action, $name, $supplier_id_final);
                }
        header("Location: suppliers.php?success=" . ($id > 0 ? "3" : "1"));
    } else {
        header("Location: suppliers.php?error=1");
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    // First check if supplier is used in purchases or PO
    $check_sql = "SELECT id FROM pembelian WHERE pemasok_id = ? AND tenant_id = ? AND store_id = ? LIMIT 1";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("iii", $id, $tenantId, $storeId);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        header("Location: suppliers.php?error=used");
        exit;
    }

    $check_po_sql = "SELECT id FROM po_barang WHERE supplier_id = ? AND tenant_id = ? AND store_id = ? LIMIT 1";
    $check_po_stmt = $conn->prepare($check_po_sql);
    if ($check_po_stmt) {
        $check_po_stmt->bind_param("iii", $id, $tenantId, $storeId);
        $check_po_stmt->execute();
        if ($check_po_stmt->get_result()->num_rows > 0) {
            $check_po_stmt->close();
            header("Location: suppliers.php?error=used");
            exit;
        }
        $check_po_stmt->close();
    }

    // Get supplier name for logging BEFORE deleting
    $getStmt = $conn->prepare("SELECT nama FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $getStmt->bind_param("iii", $id, $tenantId, $storeId);
    $getStmt->execute();
    $getResult = $getStmt->get_result();
    $supplier = $getResult->fetch_assoc();
    $getStmt->close();

    $sql = "DELETE FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $id, $tenantId, $storeId);

    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id && $supplier) {
                logSupplier($conn, $user_id, 'Hapus', $supplier['nama'], $id);
            }
        }
        header("Location: suppliers.php?success=2");
    } else {
        header("Location: suppliers.php?error=2");
    }
    exit;
}

header("Location: suppliers.php");
?>