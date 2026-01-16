<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: login.php"); exit; } include 'db.php'; 

// Fetch nama toko
$nama_toko_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
$nama_toko_result = $conn->query($nama_toko_query);
$nama_toko = ($nama_toko_result && $nama_toko_result->num_rows > 0) 
    ? $nama_toko_result->fetch_assoc()['nama_toko'] 
    : 'POS Toko Beras';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Dropdown</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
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
            z-index: 1000;
            overflow-y: auto;
            padding-top: 0;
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
            padding-top: 20px;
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

        .sidebar-menu a:hover {
            background: rgba(255,255,255,0.1);
        }

        /* Dropdown Toggle Arrow */
        .sidebar-menu .dropdown-toggle::after {
            content: '\f107';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            float: right;
            transition: transform 0.3s ease;
            font-size: 12px;
        }

        .sidebar-menu .dropdown.open .dropdown-toggle::after {
            transform: rotate(180deg);
        }

        /* Dropdown Menu */
        .sidebar-menu .dropdown-menu {
            list-style: none;
            padding: 5px 0;
            margin: 0;
            background: rgba(0,0,0,0.2);
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.4s ease, opacity 0.3s ease;
            opacity: 0;
            display: block;
        }

        .sidebar-menu .dropdown.open .dropdown-menu {
            max-height: 600px;
            opacity: 1;
        }

        .sidebar-menu .dropdown-menu li {
            position: relative;
        }

        .sidebar-menu .dropdown-menu a {
            padding: 10px 20px 10px 40px;
            font-size: 14px;
            border-bottom: none;
        }

        .main-content {
            margin-left: 250px;
            padding: 20px;
        }

        .test-box {
            background: white;
            padding: 20px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h4><?php echo $nama_toko; ?></h4>
        </div>
        <ul class="sidebar-menu">
            <li><a href="#"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-cogs"></i> Manajemen</a>
                <ul class="dropdown-menu">
                    <li><a href="products.php">Produk</a></li>
                    <li><a href="kategori.php">Kategori</a></li>
                    <li><a href="multisatuan.php">Multisatuan</a></li>
                    <li><a href="suppliers.php">Supplier</a></li>
                    <li><a href="purchases.php">Pembelian</a></li>
                </ul>
            </li>
            <?php endif; ?>

            <li><a href="sales.php"><i class="fas fa-shopping-cart"></i> Penjualan</a></li>

            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-chart-bar"></i> Laporan</a>
                <ul class="dropdown-menu">
                    <li><a href="sales_report.php">Laporan Penjualan</a></li>
                    <li><a href="purchases_report.php">Laporan Pembelian</a></li>
                    <li><a href="receivables_report.php">Laporan Piutang</a></li>
                    <li><a href="profit_report.php">Laporan Keuntungan</a></li>
                    <li><a href="stock_report.php">Laporan Stok</a></li>
                    <li><a href="transactions.php">Riwayat Transaksi</a></li>
                </ul>
            </li>
            <?php endif; ?>

            <li><a href="settings.php"><i class="fas fa-sliders-h"></i> Pengaturan</a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="test-box">
            <h2>Test Dropdown Menu</h2>
            <p>Klik pada menu "Manajemen" atau "Laporan" di sidebar untuk test dropdown.</p>
            <p><strong>Debug Info:</strong></p>
            <ul>
                <li>Role: <?php echo $_SESSION['role']; ?></li>
                <li>Is Admin: <?php echo ($_SESSION['role'] === 'admin') ? 'YES' : 'NO'; ?></li>
                <li>Dropdown should be visible: <?php echo ($_SESSION['role'] === 'admin') ? 'YES' : 'NO'; ?></li>
            </ul>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Document loaded');
            
            // Handle dropdown menus
            const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
            console.log('Found ' + dropdownToggles.length + ' dropdown toggles');
            
            dropdownToggles.forEach(toggle => {
                console.log('Adding click handler to:', toggle.textContent);
                toggle.addEventListener('click', function(e) {
                    console.log('Dropdown clicked:', this.textContent);
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const parent = this.closest('.dropdown');
                    console.log('Parent dropdown:', parent);
                    
                    if (!parent) {
                        console.error('Parent dropdown not found!');
                        return;
                    }
                    
                    const isOpen = parent.classList.contains('open');
                    console.log('Is currently open:', isOpen);
                    
                    // Close all other dropdowns
                    document.querySelectorAll('.dropdown.open').forEach(dropdown => {
                        if (dropdown !== parent) {
                            console.log('Closing other dropdown');
                            dropdown.classList.remove('open');
                        }
                    });
                    
                    // Toggle current dropdown
                    if (isOpen) {
                        console.log('Closing current dropdown');
                        parent.classList.remove('open');
                    } else {
                        console.log('Opening current dropdown');
                        parent.classList.add('open');
                    }
                });
            });
        });
    </script>
</body>
</html>
