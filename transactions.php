<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: login.php"); exit; } include 'db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaksi - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Sidebar Styles */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 250px;
            height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transition: transform 0.3s ease;
            z-index: 1000;
            overflow-y: auto;
        }

        .sidebar.hidden {
            transform: translateX(-250px);
        }

        .sidebar-header {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header h4 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
        }

        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar-menu li {
            position: relative;
        }

        .sidebar-menu a {
            display: block;
            padding: 15px 20px;
            color: white;
            text-decoration: none;
            transition: background 0.3s ease;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background: rgba(255,255,255,0.1);
        }

        .sidebar-menu .dropdown-toggle::after {
            content: '\f107';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            float: right;
            transition: transform 0.3s ease;
        }

        .sidebar-menu .dropdown.open .dropdown-toggle::after {
            transform: rotate(180deg);
        }

        .sidebar-menu .dropdown-menu {
            list-style: none;
            padding: 0;
            margin: 0;
            background: rgba(255,255,255,0.1);
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease;
        }

        .sidebar-menu .dropdown.open .dropdown-menu {
            max-height: 300px;
        }

        .sidebar-menu .dropdown-menu a {
            padding: 10px 20px 10px 40px;
            font-size: 14px;
            border-bottom: none;
        }

        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
        }

        .user-info {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .user-info span {
            font-weight: 600;
        }

        .user-info a {
            color: white;
            text-decoration: none;
            margin-left: 10px;
            transition: color 0.3s ease;
        }

        .user-info a:hover {
            color: #ffc107;
        }

        /* Main Content */
        .main-content {
            margin-left: 250px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            background: #f8f9fa;
        }

        .main-content.full-width {
            margin-left: 0;
        }

        /* Top Navbar */
        .top-navbar {
            background: white;
            padding: 15px 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .top-navbar h2 {
            margin: 0;
            font-size: 24px;
            color: #495057;
        }

        .top-info {
            font-size: 14px;
            color: #6c757d;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar.show {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
            }

            .top-navbar h2 {
                font-size: 18px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h4>POS Toko Beras</h4>
        </div>
        <ul class="sidebar-menu">
            <li><a href="index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li><a href="products.php"><i class="fas fa-box"></i> Produk</a></li>
            <li><a href="users.php"><i class="fas fa-users"></i> Pengguna</a></li>
            <li><a href="suppliers.php"><i class="fas fa-truck"></i> Supplier</a></li>
            <?php endif; ?>
            <li><a href="sales.php"><i class="fas fa-shopping-cart"></i> Penjualan</a></li>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li><a href="purchases.php"><i class="fas fa-shopping-bag"></i> Pembelian</a></li>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-chart-bar"></i> Laporan</a>
                <ul class="dropdown-menu">
                    <li><a href="sales_report.php">Laporan Penjualan</a></li>
                    <li><a href="purchases_report.php">Laporan Pembelian</a></li>
                    <li><a href="receivables_report.php">Laporan Piutang</a></li>
                    <li><a href="profit_report.php">Laporan Keuntungan</a></li>
                    <li><a href="stock_report.php">Laporan Stok</a></li>
                </ul>
            </li>
            <li><a href="transactions.php" class="active"><i class="fas fa-list"></i> Transaksi</a></li>
            <li><a href="backup.php"><i class="fas fa-database"></i> Backup Database</a></li>
            <?php endif; ?>
        </ul>
        <div class="sidebar-footer">
            <div class="user-info">
                <span><?php echo $_SESSION['username']; ?></span>
                <a href="settings.php"><i class="fas fa-cog"></i></a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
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
                            $sql = "SELECT s.sale_date, 'Penjualan' as type, p.name, s.quantity, s.total, s.receipt_number
                                    FROM sales s JOIN products p ON s.product_id = p.id
                                    UNION ALL
                                    SELECT pu.purchase_date, 'Pembelian' as type, p.name, pu.quantity, pu.cost * pu.quantity as total, '' as receipt_number
                                    FROM purchases pu JOIN products p ON pu.product_id = p.id
                                    ORDER BY sale_date DESC LIMIT 100";
                            $result = $conn->query($sql);
                            while ($row = $result->fetch_assoc()) {
                                echo "<tr>";
                                echo "<td>" . $row['sale_date'] . "</td>";
                                echo "<td>" . $row['type'] . "</td>";
                                echo "<td>" . $row['name'] . "</td>";
                                echo "<td>" . $row['quantity'] . "</td>";
                                echo "<td>Rp " . number_format($row['total'], 0, ',', '.') . "</td>";
                                echo "<td>" . ($row['receipt_number'] ? $row['receipt_number'] : '-') . "</td>";
                                echo "</tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function filterTransactions() {
            const startDate = document.getElementById('startDate').value;
            const endDate = document.getElementById('endDate').value;
            // Implement filtering logic
            alert('Filter dari ' + startDate + ' sampai ' + endDate);
        }
    </script>
</body>
</html>