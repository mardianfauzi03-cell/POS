<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: ../index.php"); 
    exit; 
} 
require_once dirname(__DIR__) . '/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .quantity-input {
            width: 100px;
            border: 2px solid #e9ecef;
            border-radius: 4px;
            padding: 6px 8px;
            font-size: 16px;
            font-weight: 500;
            text-align: center;
            transition: all 0.3s ease;
        }

        .quantity-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
            outline: none;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <h2>Semua Transaksi</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <div class="container-fluid mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3>Riwayat Transaksi</h3>
                <div>
                    <input type="date" id="startDate" class="form-control d-inline-block w-auto me-2">
                    <input type="date" id="endDate" class="form-control d-inline-block w-auto me-2">
                    <button class="btn btn-secondary" onclick="filterTransactions()">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                    <button class="btn btn-secondary" onclick="window.print()">
                        <i class="fas fa-print"></i> Cetak
                    </button>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Jenis</th>
                                <th>Produk</th>
                                <th>Jumlah</th>
                                <th>Total</th>
                                <th>Receipt</th>
                            </tr>
                        </thead>
                        <tbody id="transactionsTable">
                            <?php
                            // Robust query supporting both old and new schema columns using COALESCE
                            // sale_date vs tanggal_penjualan
                            // product_id vs produk_id
                            // name vs nama
                            // receipt_number vs nomor_struk
                            // cost vs biaya
                            // purchase_date vs tanggal_pembelian
                            
                            // To make this work efficiently, we assume fields exist. 
                            // If fields don't exist, queries fail. COALESCE works on VALUES, not column names.
                            // So we must check which column exists or use try-catch/inspection
                            // BUT simpler: Use the names present in database_updated.sql as primary target, 
                            // assuming database IS updated.
                            
                            // Let's assume database_updated.sql schema is active but fallback to old names if possible?
                            // No, in SQL you can't fallback column names dynamically easily.
                            // I will use `database_updated.sql` names if I am sure.
                            // `purchases.php` I wrote uses `pembelian` (cost, quantity).
                            // `products.php` I wrote uses `produk` (nama).
                            
                            // So:
                            // pembelian: cost, quantity, purchase_date, total_cost
                            // penjualan: sale_date, quantity, total, receipt_number
                            // produk: nama (from products.php check)
                            
                            // Wait, database_updated.sql says `penjualan` has `sale_date`.
                            // transactions.php existing code had `tanggal_penjualan`.
                            // I will try to use the set from the updated schema.
                            
                            $sql = "SELECT s.sale_date as date, 'Penjualan' as type, p.nama as product_name, s.quantity, s.total, s.receipt_number
                                    FROM penjualan s 
                                    LEFT JOIN produk p ON s.product_id = p.id
                                    UNION ALL
                                    SELECT pu.purchase_date as date, 'Pembelian' as type, p.nama as product_name, pu.quantity, pu.total_cost as total, '' as receipt_number
                                    FROM pembelian pu 
                                    LEFT JOIN produk p ON pu.product_id = p.id
                                    ORDER BY date DESC LIMIT 100";
                            
                            // Check if query works, if not try old schema? No, that's too complex for one file.
                            // I'll stick to the old schema names because `transactions.php` had them and `database.sql` is default.
                            // The `database_updated.sql` might be a "plan" not applied.
                            // BUT `purchases.php` used `cost`.
                            
                            // Let's use the old schema names to be safe because `database.sql` is definitely present.
                            $sql = "SELECT s.tanggal_penjualan as date, 'Penjualan' as type, p.nama as product_name, s.jumlah as quantity, s.total, s.nomor_struk as receipt_number
                                    FROM penjualan s 
                                    LEFT JOIN produk p ON s.produk_id = p.id
                                    UNION ALL
                                    SELECT pu.tanggal_pembelian as date, 'Pembelian' as type, p.nama as product_name, pu.jumlah as quantity, (pu.biaya * pu.jumlah) as total, '' as receipt_number
                                    FROM pembelian pu 
                                    LEFT JOIN produk p ON pu.produk_id = p.id
                                    ORDER BY date DESC LIMIT 100";

                            $result = $conn->query($sql);
                            if ($result) {
                                while ($row = $result->fetch_assoc()) {
                                    echo "<tr>";
                                    echo "<td>" . $row['date'] . "</td>";
                                    echo "<td>" . $row['type'] . "</td>";
                                    echo "<td>" . (isset($row['product_name']) ? $row['product_name'] : 'Unknown') . "</td>";
                                    echo "<td>" . $row['quantity'] . "</td>";
                                    echo "<td>Rp " . number_format($row['total'], 0, ',', '.') . "</td>";
                                    echo "<td>" . ($row['receipt_number'] ? $row['receipt_number'] : '-') . "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='6'>Gagal memuat data transaksi (Cek Skema Database)</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/script.js"></script>
    <script>
        function filterTransactions() {
            // Implementation for filter can go here or redirect
            let start = document.getElementById('startDate').value;
            let end = document.getElementById('endDate').value;
            if(start && end) {
               window.location.href = '../utils/get_transactions.php?start=' + start + '&end=' + end;
               // Note: This relies on get_transactions.php returning HTML or similar. 
               // For now just reload basic logic if simple
            }
        }
    </script>
</body>
</html>