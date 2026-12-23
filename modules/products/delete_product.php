<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'products'
enforceMenuAccess($conn, 'products');

if (isset($_GET['id']) || isset($_POST['id'])) {
    $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (!validateCsrfToken($token)) {
        echo "<script>alert('Akses ditolak: Token keamanan (CSRF) tidak valid atau sesi berakhir. Silakan muat ulang halaman.'); window.location='products.php';</script>";
        exit;
    }
    
    $tenantId = requireValidTenantContext(false);
    $storeId = getCurrentStoreId();
    $id = intval($_POST['id'] ?? $_GET['id']);
    
    // Check apakah produk masih digunakan di produk_satuan
    $checkStmt = $conn->prepare("SELECT COUNT(*) as total FROM produk_satuan WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
    $checkStmt->bind_param("iii", $id, $tenantId, $storeId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $checkRow = $checkResult->fetch_assoc();
    $checkStmt->close();
    
    if ($checkRow['total'] > 0) {
        echo "<script>alert('Gagal menghapus produk!\\n\\nProduk ini masih memiliki " . $checkRow['total'] . " data satuan.\\nHapus semua data satuan produk ini terlebih dahulu di menu Multi Satuan.'); window.location='products.php';</script>";
        exit;
    }
    
    // Check apakah produk masih digunakan di penjualan
    $checkSalesStmt = $conn->prepare("SELECT COUNT(*) as total FROM penjualan WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
    $checkSalesStmt->bind_param("iii", $id, $tenantId, $storeId);
    $checkSalesStmt->execute();
    $checkSalesResult = $checkSalesStmt->get_result();
    $checkSalesRow = $checkSalesResult->fetch_assoc();
    $checkSalesStmt->close();
    
    if ($checkSalesRow['total'] > 0) {
        echo "<script>alert('Gagal menghapus produk!\\n\\nProduk ini masih memiliki " . $checkSalesRow['total'] . " transaksi penjualan.\\nProduk yang sudah pernah dijual tidak dapat dihapus.'); window.location='products.php';</script>";
        exit;
    }
    
    // Check apakah produk masih digunakan di pembelian
    $checkPurchasesStmt = $conn->prepare("SELECT COUNT(*) as total FROM pembelian WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
    $checkPurchasesStmt->bind_param("iii", $id, $tenantId, $storeId);
    $checkPurchasesStmt->execute();
    $checkPurchasesResult = $checkPurchasesStmt->get_result();
    $checkPurchasesRow = $checkPurchasesResult->fetch_assoc();
    $checkPurchasesStmt->close();
    
    if ($checkPurchasesRow['total'] > 0) {
        echo "<script>alert('Gagal menghapus produk!\\n\\nProduk ini masih memiliki " . $checkPurchasesRow['total'] . " transaksi pembelian.\\nProduk yang sudah pernah dibeli tidak dapat dihapus.'); window.location='products.php';</script>";
        exit;
    }
    
    // Hapus produk (aman sekarang)
    // Get product details BEFORE deleting for logging
    $getStmt = $conn->prepare("SELECT kode, nama FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $getStmt->bind_param("iii", $id, $tenantId, $storeId);
    $getStmt->execute();
    $getResult = $getStmt->get_result();
    $prod = $getResult->fetch_assoc();
    $getStmt->close();
    
    $stmt = $conn->prepare("DELETE FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmt->bind_param("iii", $id, $tenantId, $storeId);
    
    if ($stmt->execute()) {
        // Check if any rows were actually deleted
        if ($stmt->affected_rows > 0) {
            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id && $prod) {
                logProduct($conn, $user_id, 'Hapus', $prod['kode'], $prod['nama'], $id);
            }
            echo "<script>alert('Produk berhasil dihapus'); window.location='products.php';</script>";
        } else {
            echo "<script>alert('Produk dengan ID tersebut tidak ditemukan'); window.location='products.php';</script>";
        }
    } else {
        echo "<script>alert('Gagal menghapus produk: " . $stmt->error . "'); window.location='products.php';</script>";
    }
    $stmt->close();
} else {
    header("Location: products.php");
}
?>
