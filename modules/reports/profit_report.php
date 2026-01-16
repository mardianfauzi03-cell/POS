<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once dirname(__DIR__, 2) . '/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuntungan - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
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
            padding: 5px 0;
            margin: 0;
            background: #5a67d8;
            max-height: 0;
            overflow: visible !important;
            transition: max-height 0.4s ease, opacity 0.3s ease, padding 0.3s ease;
            opacity: 0;
            display: block !important;
            visibility: visible;
        }

        .sidebar-menu .dropdown.open .dropdown-menu {
            max-height: 600px;
            opacity: 1;
            overflow: visible;
            padding: 10px 0;
        }

        .sidebar-menu .dropdown-menu li {
            position: relative;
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
            padding: 30px;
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
            margin-bottom: 20px;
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
            .top-navbar h2 {
                font-size: 18px;
            }

            .main-content {
                margin-left: 0;
                padding: 15px;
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
            <li><a href="../../index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-cogs"></i> Manajemen</a>
                <ul class="dropdown-menu">
                    <li><a href="../../products.php">Produk</a></li>
                    <li><a href="../../kategori.php">Kategori</a></li>
                    <li><a href="../../multisatuan.php">Multisatuan</a></li>
                    <li><a href="../../suppliers.php">Supplier</a></li>
                    <li><a href="../../purchases.php">Pembelian</a></li>
                </ul>
            </li>
            <li class="dropdown open">
                <a href="#" class="dropdown-toggle"><i class="fas fa-chart-bar"></i> Laporan</a>
                <ul class="dropdown-menu show">
                    <li><a href="../../sales_report.php">Laporan Penjualan</a></li>
                    <li><a href="../../purchases_report.php">Laporan Pembelian</a></li>
                    <li><a href="../../receivables_report.php">Laporan Piutang</a></li>
                    <li><a href="../../profit_report.php" class="active">Laporan Keuntungan</a></li>
                    <li><a href="../../stock_report.php">Laporan Stok</a></li>
                    <li><a href="../../transactions.php">Riwayat Transaksi</a></li>
                </ul>
            </li>
            <li><a href="../../sales.php"><i class="fas fa-shopping-cart"></i> Penjualan</a></li>
            <?php endif; ?>
        </ul>
        <div class="sidebar-footer">
            <div class="user-info">
                <span><?php echo $_SESSION['username']; ?></span>
                <a href="../../settings.php"><i class="fas fa-cog"></i></a>
                <a href="../../logout.php"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <h2>Laporan Keuntungan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>

        <!-- Report Content -->
        <div class="card" style="border: none; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <div class="card-body">
                <h4 class="card-title" style="color: #333; margin-bottom: 20px;">Laporan Keuntungan</h4>
                <button class="btn btn-primary mb-3" onclick="window.print()">
                    <i class="fas fa-print"></i> Cetak Laporan
                </button>
                <table class="table table-striped" style="margin-bottom: 0;">
                    <thead style="background: #f8f9fa;">
                        <tr>
                            <th>Produk</th>
                            <th>Omset</th>
                            <th>Biaya</th>
                            <th>Keuntungan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sql = "SELECT produk.nama, SUM(penjualan.total) AS omset, SUM(pembelian.biaya * penjualan.jumlah) AS biaya FROM penjualan JOIN produk ON penjualan.produk_id = produk.id LEFT JOIN pembelian ON pembelian.produk_id = produk.id GROUP BY produk.id";
                        $result = $conn->query($sql);
                        $total_keuntungan = 0;
                        if ($result->num_rows > 0) {
                            while($row = $result->fetch_assoc()) {
                                $keuntungan = $row["omset"] - ($row["biaya"] ?? 0);
                                echo "<tr><td>" . $row["nama"]. "</td><td>Rp " . number_format($row["omset"], 0, ',', '.') . "</td><td>Rp " . number_format($row["biaya"] ?? 0, 0, ',', '.') . "</td><td>Rp " . number_format($keuntungan, 0, ',', '.') . "</td></tr>";
                                $total_keuntungan += $keuntungan;
                            }
                        } else {
                            echo "<tr><td colspan='4' class='text-center'>Tidak ada data</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
                <div style="margin-top: 20px; padding: 15px; background: #f8f9fa; border-radius: 5px;">
                    <h5 style="margin: 0; color: #333;">Total Keuntungan: <strong style="color: #28a745;">Rp <?php echo number_format($total_keuntungan, 0, ',', '.'); ?></strong></h5>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar Script -->
    <script>
        // Dropdown toggle functionality
        document.querySelectorAll('.sidebar-menu .dropdown > a').forEach(function(toggle) {
            toggle.addEventListener('click', function(e) {
                e.preventDefault();
                const parent = this.parentElement;
                const isOpen = parent.classList.contains('open');
                
                // Close all other dropdowns
                document.querySelectorAll('.sidebar-menu .dropdown').forEach(function(dropdown) {
                    dropdown.classList.remove('open');
                    const menu = dropdown.querySelector('.dropdown-menu');
                    if (menu) menu.classList.remove('show');
                });
                
                // Toggle current
                if (!isOpen) {
                    parent.classList.add('open');
                }
            });
        });
    </script>
    <script src="../../assets/js/script.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>