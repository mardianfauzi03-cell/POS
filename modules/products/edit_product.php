<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once dirname(__DIR__, 2) . '/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Produk - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <h2>Edit Produk</h2>
        <?php
        if (isset($_GET['id'])) {
            $id = $_GET['id'];
            $sql = "SELECT * FROM produk WHERE id = $id";
            $result = $conn->query($sql);
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
            } else {
                echo "<script>alert('Produk tidak ditemukan'); window.location='products.php';</script>";
                exit;
            }
        } else {
            header("Location: products.php");
            exit;
        }
        ?>
        <form method="post" action="update_product.php">
            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
            <div class="mb-3">
                <label for="name" class="form-label">Nama Produk</label>
                <input type="text" class="form-control" id="name" name="nama" value="<?php echo $row['nama']; ?>" required>
            </div>
            <div class="mb-3">
                <label for="kategori" class="form-label">Kategori</label>
                <select class="form-control" id="kategori" name="kategori_id" required>
                    <option value="">-- Pilih Kategori --</option>
                    <?php
                    $kategori_sql = "SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama";
                    $kategori_result = $conn->query($kategori_sql);
                    while ($kategori_row = $kategori_result->fetch_assoc()) {
                        $selected = ($kategori_row['id'] == $row['kategori_id']) ? 'selected' : '';
                        echo "<option value='" . $kategori_row['id'] . "' $selected>" . $kategori_row['nama'] . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="cost_price" class="form-label">Harga Beli</label>
                <input type="number" class="form-control" id="cost_price" name="harga_beli" step="0.01" value="<?php echo $row['harga_beli']; ?>" required>
            </div>
            <div class="mb-3">
                <label for="price" class="form-label">Harga Jual</label>
                <input type="number" class="form-control" id="price" name="harga_jual" step="0.01" value="<?php echo $row['harga_jual']; ?>" required>
            </div>
            <div class="mb-3">
                <label for="stock" class="form-label">Stok</label>
                <input type="number" class="form-control" id="stock" name="stok" value="<?php echo $row['stok']; ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Update</button>
            <a href="../../products.php" class="btn btn-secondary">Batal</a>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>