<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: index.php"); 
    exit; 
} 
include 'db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembelian - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <h2>Manajemen Pembelian</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <div class="container mt-4">
            <h2>Tambah Pembelian</h2>
            <form method="post" action="process_purchase.php" class="mb-4">
                <div class="row">
                    <div class="col-md-3">
                        <select class="form-control" name="supplier_id" required>
                            <option value="">Pilih Supplier</option>
                            <?php
                            $sql = "SELECT * FROM pemasok";
                            $result = $conn->query($sql);
                            if ($result && $result->num_rows > 0) {
                                while($row = $result->fetch_assoc()) {
                                    // Try name or nama
                                    $name = isset($row["name"]) ? $row["name"] : (isset($row["nama"]) ? $row["nama"] : "Supplier " . $row["id"]);
                                    echo "<option value='" . $row["id"] . "'>" . $name . "</option>";
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" name="product_id" required>
                            <option value="">Pilih Produk</option>
                            <?php
                            $sql = "SELECT * FROM produk";
                            $result = $conn->query($sql);
                            if ($result && $result->num_rows > 0) {
                                while($row = $result->fetch_assoc()) {
                                    // Try name or nama
                                    $name = isset($row["name"]) ? $row["name"] : (isset($row["nama"]) ? $row["nama"] : "Produk " . $row["id"]);
                                    echo "<option value='" . $row["id"] . "'>" . $name . "</option>";
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="number" class="form-control" name="quantity" placeholder="Jumlah" required>
                    </div>
                    <div class="col-md-2">
                        <input type="number" class="form-control" name="cost" placeholder="Harga Beli" step="0.01" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-success">Tambah</button>
                        <button type="button" class="btn btn-secondary ms-2" onclick="window.print()">Cetak</button>
                    </div>
                </div>
            </form>

            <h2>Daftar Pembelian</h2>
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Supplier</th>
                        <th>Produk</th>
                        <th>Jumlah</th>
                        <th>Harga Beli</th>
                        <th>Total</th>
                        <th>Tanggal</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Fixed query to use consistent table names (pembelian, pemasok, produk)
                    // Assuming columns: supplier_id, product_id, quantity, cost, purchase_date, name/nama
                    $sql = "SELECT p.id, 
                                   COALESCE(s.name, s.nama, 'Unknown') as supplier, 
                                   COALESCE(pr.name, pr.nama, 'Unknown') as product, 
                                   p.quantity, p.cost, 
                                   (p.quantity * p.cost) AS total_cost, 
                                   p.purchase_date 
                            FROM pembelian p 
                            JOIN pemasok s ON p.supplier_id = s.id 
                            JOIN produk pr ON p.product_id = pr.id 
                            ORDER BY p.purchase_date DESC";
                    
                    $result = $conn->query($sql);
                    if ($result && $result->num_rows > 0) {
                        while($row = $result->fetch_assoc()) {
                            echo "<tr>";
                            echo "<td>" . $row["id"]. "</td>";
                            echo "<td>" . $row["supplier"]. "</td>";
                            echo "<td>" . $row["product"]. "</td>";
                            echo "<td>" . $row["quantity"]. "</td>";
                            echo "<td>Rp " . number_format($row["cost"], 0, ',', '.') . "</td>";
                            echo "<td>Rp " . number_format($row["total_cost"], 0, ',', '.') . "</td>";
                            echo "<td>" . $row["purchase_date"]. "</td>";
                            echo "<td><a href='edit_purchase.php?id=" . $row["id"] . "' class='btn btn-warning btn-sm'>Edit</a></td>";
                            echo "</tr>";
                        }
                    } else {
                        echo "<tr><td colspan='8' class='text-center'>Tidak ada pembelian</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/script.js"></script>
</body>
</html>