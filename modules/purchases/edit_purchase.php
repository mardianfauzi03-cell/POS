<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'purchases'
enforceMenuAccess($conn, 'purchases');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Edit Pembelian - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <h2>Edit Pembelian</h2>
        <?php
        if (isset($_GET['id'])) {
            $id = (int)$_GET['id'];
            $stmtPur = $conn->prepare("SELECT * FROM pembelian WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $stmtPur->bind_param("iii", $id, $tenantId, $storeId);
            $stmtPur->execute();
            $result = $stmtPur->get_result();
            if ($result && $result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $stmtPur->close();
            } else {
                $stmtPur->close();
                echo "<script>alert('Pembelian tidak ditemukan'); window.location='purchases.php';</script>";
                exit;
            }
        } else {
            header("Location: ../purchases/purchases.php");
            exit;
        }
        ?>
        <form method="post" action="update_purchase.php">
            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
            <div class="mb-3">
                <label for="supplier" class="form-label">Supplier</label>
                <select class="form-select" id="supplier" name="pemasok_id" required>
                    <option value="">Pilih Supplier</option>
                    <?php
                    $suppliers = $conn->query("SELECT * FROM pemasok WHERE tenant_id = {$tenantId} AND store_id = {$storeId}");
                    while($sup = $suppliers->fetch_assoc()) {
                        $selected = ($sup['id'] == $row['pemasok_id']) ? 'selected' : '';
                        echo "<option value='" . $sup["id"] . "' $selected>" . $sup["nama"] . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="product" class="form-label">Produk</label>
                <select class="form-select" id="product" name="produk_id" required>
                    <option value="">Pilih Produk</option>
                    <?php
                    $products = $conn->query("SELECT * FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId}");
                    while($prod = $products->fetch_assoc()) {
                        $selected = ($prod['id'] == $row['produk_id']) ? 'selected' : '';
                        echo "<option value='" . $prod["id"] . "' $selected>" . $prod["nama"] . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="quantity" class="form-label">Jumlah</label>
                <input type="number" class="form-control" id="quantity" name="jumlah" value="<?php echo $row['jumlah']; ?>" required>
            </div>
            <div class="mb-3">
                <label for="cost" class="form-label">Biaya per Unit</label>
                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="cost" name="biaya" value="<?php echo rtrim(rtrim(number_format($row['biaya'], 2, '.', ''), '0'), '.'); ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Update</button>
            <a href="purchases.php" class="btn btn-secondary">Batal</a>
        </form>
    </div>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
</body>
</html>