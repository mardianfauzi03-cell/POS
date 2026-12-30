<?php
session_start();
if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; }
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $sql = "SELECT penjualan.*, produk.nama as product_name FROM penjualan JOIN produk ON penjualan.produk_id = produk.id WHERE penjualan.id = ? AND penjualan.tenant_id = ? AND penjualan.store_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
    } else {
        $stmt->close();
        echo "<script>alert('Penjualan tidak ditemukan'); window.location='../../sales.php';</script>";
        exit;
    }
    $stmt->close();
} else {
    header("Location: ../../sales.php");
    exit;
}

$products = $conn->query("SELECT * FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId}");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Edit Penjualan - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <h2>Edit Penjualan</h2>
        <form method="post" action="update_sale.php">
            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
            <input type="hidden" name="old_quantity" value="<?php echo $row['quantity']; ?>">
            <div class="mb-3">
                <label for="product" class="form-label">Produk</label>
                <select class="form-select" id="product" name="product_id" required>
                    <option value="">Pilih Produk</option>
                    <?php
                    while($prod = $products->fetch_assoc()) {
                        $selected = ($prod['id'] == $row['product_id']) ? 'selected' : '';
                        echo "<option value='" . $prod["id"] . "' $selected>" . $prod["name"] . " - Rp " . number_format($prod["price"], 0, ',', '.') . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="quantity" class="form-label">Jumlah</label>
                <input type="number" class="form-control" id="quantity" name="quantity" value="<?php echo $row['quantity']; ?>" required min="1">
            </div>
            <button type="submit" class="btn btn-primary">Update</button>
            <a href="../../sales.php" class="btn btn-secondary">Batal</a>
        </form>
    </div>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>