<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: login.php"); exit; } include 'db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Pembelian - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container">
            <a class="navbar-brand" href="#">POS Toko Beras</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="index.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="products.php">Produk</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="salesDropdown" role="button" data-bs-toggle="dropdown">
                            Penjualan
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="sales.php">Transaksi Penjualan</a></li>
                            <li><a class="dropdown-item" href="products.php">Harga Jual Produk</a></li>
                            <li><a class="dropdown-item" href="print_transaction.php">Cetak Transaksi</a></li>
                        </ul>
                    </li>
                    <li class="nav-item"><a class="nav-link active" href="purchases.php">Pembelian</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="reportsDropdown" role="button" data-bs-toggle="dropdown">
                            Laporan
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="sales_report.php">Laporan Penjualan</a></li>
                            <li><a class="dropdown-item" href="purchases_report.php">Laporan Pembelian</a></li>
                            <li><a class="dropdown-item" href="receivables_report.php">Laporan Piutang</a></li>
                            <li><a class="dropdown-item" href="profit_report.php">Laporan Keuntungan</a></li>
                        </ul>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <?php echo $_SESSION['username']; ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="settings.php">Pengaturan</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="container mt-4">
        <h2>Edit Pembelian</h2>
        <?php
        if (isset($_GET['id'])) {
            $id = $_GET['id'];
            $sql = "SELECT * FROM purchases WHERE id = $id";
            $result = $conn->query($sql);
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
            } else {
                echo "<script>alert('Pembelian tidak ditemukan'); window.location='purchases.php';</script>";
                exit;
            }
        } else {
            header("Location: purchases.php");
            exit;
        }
        ?>
        <form method="post" action="update_purchase.php">
            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
            <div class="mb-3">
                <label for="supplier" class="form-label">Supplier</label>
                <select class="form-select" id="supplier" name="supplier_id" required>
                    <option value="">Pilih Supplier</option>
                    <?php
                    $suppliers = $conn->query("SELECT * FROM suppliers");
                    while($sup = $suppliers->fetch_assoc()) {
                        $selected = ($sup['id'] == $row['supplier_id']) ? 'selected' : '';
                        echo "<option value='" . $sup["id"] . "' $selected>" . $sup["name"] . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="product" class="form-label">Produk</label>
                <select class="form-select" id="product" name="product_id" required>
                    <option value="">Pilih Produk</option>
                    <?php
                    $products = $conn->query("SELECT * FROM products");
                    while($prod = $products->fetch_assoc()) {
                        $selected = ($prod['id'] == $row['product_id']) ? 'selected' : '';
                        echo "<option value='" . $prod["id"] . "' $selected>" . $prod["name"] . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="quantity" class="form-label">Jumlah</label>
                <input type="number" class="form-control" id="quantity" name="quantity" value="<?php echo $row['quantity']; ?>" required>
            </div>
            <div class="mb-3">
                <label for="cost" class="form-label">Biaya per Unit</label>
                <input type="number" class="form-control" id="cost" name="cost" step="0.01" value="<?php echo $row['cost']; ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Update</button>
            <a href="purchases.php" class="btn btn-secondary">Batal</a>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>