<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: ../../public/index.php"); 
    exit; 
} 
require_once dirname(__DIR__, 2) . '/config/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <h2>Riwayat Transaksi</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            </div>
        </nav>
        
        <div class="container-fluid mt-4">
            <div class="card">
                <div class="card-header">
                    <h5>Daftar Semua Transaksi</h5>
                </div>
                <div class="card-body">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>No. Struk</th>
                                <th>Produk</th>
                                <th>Jumlah</th>
                                <th>Total</th>
                                <th>Kasir</th>
                                <th>Tanggal</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT pj.id, pj.nomor_struk, p.nama, pj.jumlah, pj.total, pg.nama_lengkap, pj.tanggal_penjualan 
                                    FROM penjualan pj 
                                    LEFT JOIN produk p ON pj.produk_id = p.id 
                                    LEFT JOIN pengguna pg ON pj.kasir_id = pg.id 
                                    ORDER BY pj.tanggal_penjualan DESC";
                            $result = $conn->query($sql);
                            if ($result && $result->num_rows > 0) {
                                while($row = $result->fetch_assoc()) {
                                    echo "<tr>";
                                    echo "<td>" . htmlspecialchars($row['nomor_struk']) . "</td>";
                                    echo "<td>" . htmlspecialchars($row['nama'] ?? '-') . "</td>";
                                    echo "<td>" . $row['jumlah'] . "</td>";
                                    echo "<td>Rp " . number_format($row['total'], 0, ',', '.') . "</td>";
                                    echo "<td>" . htmlspecialchars($row['nama_lengkap'] ?? '-') . "</td>";
                                    echo "<td>" . date('d/m/Y H:i', strtotime($row['tanggal_penjualan'])) . "</td>";
                                    echo "<td class='text-center'>";
                                    echo "<a class='btn btn-sm btn-outline-primary' href='../../modules/sales/print_transaction.php?id=" . intval($row['id']) . "' target='_blank'>";
                                    echo "<i class='fas fa-receipt me-1'></i> Struk";
                                    echo "</a>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='7' class='text-center'>Tidak ada transaksi</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/script.js"></script>
</body>
</html>
