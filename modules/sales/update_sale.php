<?php
session_start();
if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; }
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = intval($_POST['id']);
    $product_id = intval($_POST['product_id']);
    $quantity = intval($_POST['quantity']);
    $old_quantity = intval($_POST['old_quantity']);

    // Get current sale data within active store
    $stmtSale = $conn->prepare("SELECT * FROM penjualan WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmtSale->bind_param("iii", $id, $tenantId, $storeId);
    $stmtSale->execute();
    $sale = $stmtSale->get_result()->fetch_assoc();
    $stmtSale->close();
    if (!$sale) {
        die("Data penjualan tidak ditemukan.");
    }
    $old_product_id = intval($sale['produk_id']);

    // Get new product price within active store
    $stmtProd = $conn->prepare("SELECT harga_jual FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmtProd->bind_param("iii", $product_id, $tenantId, $storeId);
    $stmtProd->execute();
    $product = $stmtProd->get_result()->fetch_assoc();
    $stmtProd->close();
    if (!$product) {
        die("Produk tidak ditemukan.");
    }
    $price = floatval($product['harga_jual']);
    $total = $quantity * $price;

    // Update sale
    $stmtUpd = $conn->prepare("UPDATE penjualan SET produk_id = ?, jumlah = ?, total = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmtUpd->bind_param("iidiii", $product_id, $quantity, $total, $id, $tenantId, $storeId);
    if ($stmtUpd->execute()) {
        $stmtUpd->close();
        // Adjust stock within active store
        if ($old_product_id == $product_id) {
            $quantity_diff = $quantity - $old_quantity;
            $conn->query("UPDATE produk SET stok = stok - $quantity_diff WHERE id = $product_id AND tenant_id = $tenantId AND store_id = $storeId");
        } else {
            $conn->query("UPDATE produk SET stok = stok + $old_quantity WHERE id = $old_product_id AND tenant_id = $tenantId AND store_id = $storeId");
            $conn->query("UPDATE produk SET stok = stok - $quantity WHERE id = $product_id AND tenant_id = $tenantId AND store_id = $storeId");
        }
        echo "<script>alert('Penjualan berhasil diupdate'); window.location='sales.php';</script>";
    } else {
        echo "Error: " . $conn->error;
    }
}
?>