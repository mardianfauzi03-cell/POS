<?php
session_start();
if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; }
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
require_once __DIR__ . '/../../helpers/stock_mutation_helper.php';

enforceMenuAccess($conn, 'sales');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();
if ($storeId <= 0) {
    die("Konteks toko aktif tidak valid.");
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = intval($_POST['id'] ?? 0);
    $product_id = intval($_POST['product_id'] ?? 0);
    $quantity = intval($_POST['quantity'] ?? 0);
    if ($id <= 0 || $product_id <= 0 || $quantity <= 0) {
        die("Parameter transaksi atau kuantitas tidak valid.");
    }

    $conn->begin_transaction();
    try {
        // Lock current sale row within active store and take authoritative old_quantity from DB (never from browser)
        $stmtSale = $conn->prepare("SELECT id, produk_id, jumlah, nomor_struk FROM penjualan WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1 FOR UPDATE");
        $stmtSale->bind_param("iii", $id, $tenantId, $storeId);
        $stmtSale->execute();
        $sale = $stmtSale->get_result()->fetch_assoc();
        $stmtSale->close();
        if (!$sale) {
            throw new RuntimeException("Data penjualan tidak ditemukan.");
        }
        $old_product_id = intval($sale['produk_id']);
        $old_quantity = intval($sale['jumlah']);

        // Get new product price within active store
        $stmtProd = $conn->prepare("SELECT harga_jual, stok, COALESCE(satuan_default, 'pcs') AS satuan_default FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1 FOR UPDATE");
        $stmtProd->bind_param("iii", $product_id, $tenantId, $storeId);
        $stmtProd->execute();
        $product = $stmtProd->get_result()->fetch_assoc();
        $stmtProd->close();
        if (!$product) {
            throw new RuntimeException("Produk tidak ditemukan pada toko aktif.");
        }
        $price = floatval($product['harga_jual']);
        $total = $quantity * $price;

        $stmtUpd = $conn->prepare("UPDATE penjualan SET produk_id = ?, jumlah = ?, total = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
        $stmtUpd->bind_param("iidiii", $product_id, $quantity, $total, $id, $tenantId, $storeId);
        if (!$stmtUpd->execute()) {
            throw new RuntimeException("Gagal memperbarui transaksi.");
        }
        $stmtUpd->close();

        // Adjust stock atomically within active store
        if ($old_product_id === $product_id) {
            $quantity_diff = $quantity - $old_quantity;
            if ($quantity_diff !== 0) {
                $stStk = $conn->prepare("UPDATE produk SET stok = stok - ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                $stStk->bind_param("iiii", $quantity_diff, $product_id, $tenantId, $storeId);
                $stStk->execute();
                $stStk->close();
                $newBal = (int)$product['stok'] - $quantity_diff;
                $qIn = $quantity_diff < 0 ? abs($quantity_diff) : 0;
                $qOut = $quantity_diff > 0 ? $quantity_diff : 0;
                logStockMutation($conn, $product_id, 'penjualan', (string)($sale['nomor_struk'] ?? ('EDIT-' . $id)), $qIn, $qOut, $newBal, (string)$product['satuan_default'], 'Koreksi edit penjualan');
            }
        } else {
            $stOld = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $stOld->bind_param("iiii", $old_quantity, $old_product_id, $tenantId, $storeId);
            $stOld->execute();
            $stOld->close();

            $stNew = $conn->prepare("UPDATE produk SET stok = stok - ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $stNew->bind_param("iiii", $quantity, $product_id, $tenantId, $storeId);
            $stNew->execute();
            $stNew->close();
        }

        $conn->commit();
        echo "<script>alert('Penjualan berhasil diupdate'); window.location='sales.php';</script>";
    } catch (Throwable $e) {
        $conn->rollback();
        echo "Error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }
}
?>