<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } if ($_SESSION['role'] !== 'admin') { header("Location: ../../index.php"); exit; } require_once dirname(__DIR__, 2) . '/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penjualan - POS Toko Beras</title>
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
            padding: 20px;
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
                <ul class="dropdown-menu">
                    <li><a href="../../sales_report.php" class="active">Laporan Penjualan</a></li>
                    <li><a href="../../purchases_report.php">Laporan Pembelian</a></li>
                    <li><a href="../../receivables_report.php">Laporan Piutang</a></li>
                    <li><a href="../../profit_report.php">Laporan Keuntungan</a></li>
                    <li><a href="../../stock_report.php">Laporan Stok</a></li>
                    <li><a href="../../transactions.php">Riwayat Transaksi</a></li>
                </ul>
            </li>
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
            <button class="sidebar-toggle" id="sidebar-toggle">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Laporan Penjualan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
    <div class="container mt-4">
        <h2>Laporan Penjualan</h2>
        <button class="btn btn-primary mb-3" onclick="window.print()">Cetak Laporan</button>
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Produk</th>
                    <th>Jumlah</th>
                    <th>Total</th>
                    <th>Tanggal</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sql = "SELECT penjualan.id, produk.nama, penjualan.jumlah, penjualan.total, penjualan.tanggal_penjualan FROM penjualan JOIN produk ON penjualan.produk_id = produk.id ORDER BY penjualan.tanggal_penjualan DESC";
                $result = $conn->query($sql);
                $total_omset = 0;
                if ($result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        echo "<tr><td>" . $row["id"]. "</td><td>" . $row["nama"]. "</td><td>" . $row["jumlah"]. "</td><td>Rp " . number_format($row["total"], 0, ',', '.') . "</td><td>" . $row["tanggal_penjualan"]. "</td></tr>";
                        $total_omset += $row["total"];
                    }
                } else {
                    echo "<tr><td colspan='5'>Tidak ada data penjualan</td></tr>";
                }
                ?>
            </tbody>
        </table>
        <h4>Total Omset: Rp <?php echo number_format($total_omset, 0, ',', '.'); ?></h4>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Handle dropdown menus
            const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
            dropdownToggles.forEach(toggle => {
                toggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    const parent = this.parentElement;
                    const isOpen = parent.classList.contains('open');
                    
                    // Close all other dropdowns
                    document.querySelectorAll('.dropdown.open').forEach(dropdown => {
                        if (dropdown !== parent) {
                            dropdown.classList.remove('open');
                        }
                    });
                    
                    // Toggle current dropdown
                    parent.classList.toggle('open');
                });
            });

            // Open dropdown if it contains an active submenu
            const activeSubmenus = document.querySelectorAll('.dropdown-menu .active');
            activeSubmenus.forEach(active => {
                const dropdown = active.closest('.dropdown');
                if (dropdown) {
                    dropdown.classList.add('open');
                }
            });
        });
    </script>
    <script src="../../assets/js/script.js"></script>
</body>
</html>