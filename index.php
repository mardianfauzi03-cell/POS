<?php 
session_start();

// Cek apakah user sudah login
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    // Belum login, redirect ke halaman login
    header("Location: login.php");
    exit;
}
require_once 'db.php';
// Mendapatkan nama toko untuk judul
$nama_toko = 'POS Toko Beras';
$nama_toko_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
$nama_toko_result = $conn->query($nama_toko_query);
if ($nama_toko_result && $nama_toko_result->num_rows > 0) {
    $nama_toko = $nama_toko_result->fetch_assoc()['nama_toko'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        /* Dashboard specific styles */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-left: 4px solid #28a745;
        }

        .stat-card.success { border-left-color: #28a745; }
        .stat-card.info { border-left-color: #17a2b8; }
        .stat-card.warning { border-left-color: #ffc107; }

        .stat-card h3 {
            margin: 0 0 10px 0;
            font-size: 14px;
            color: #6c757d;
            text-transform: uppercase;
            font-weight: 600;
        }

        .stat-card .value {
            font-size: 28px;
            font-weight: 700;
            color: #495057;
            margin: 0;
        }

        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .chart-container h3 {
            margin-bottom: 20px;
            color: #495057;
        }

        .welcome-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        @media (max-width: 768px) {
            .welcome-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4 sticky-top">
            <h2 class="h4 mb-0">Dashboard</h2>
            <div class="user-info d-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            </div>
        </nav>

        <div class="container-fluid px-4">
            <div class="welcome-header">
                <div>
                    <h1 class="h3">Selamat Datang di <?php echo htmlspecialchars($nama_toko); ?></h1>
                    <p class="text-muted">Aplikasi Point of Sales untuk toko beras dengan tampilan responsif.</p>
                </div>
                <button type="button" class="btn btn-secondary" onclick="window.print()"><i class="fas fa-print me-2"></i> Cetak</button>
            </div>

            <div class="stats-cards">
                <div class="stat-card success">
                    <h3>Omset Penjualan</h3>
                    <p class="value">
                        <?php
                        $sql = "SELECT SUM(total) AS omset FROM penjualan";
                        $result = $conn->query($sql);
                        $row = $result->fetch_assoc();
                        echo "Rp " . number_format($row['omset'] ?? 0, 0, ',', '.');
                        ?>
                    </p>
                </div>
                <div class="stat-card info">
                    <h3>Keuntungan Penjualan</h3>
                    <p class="value">
                        <?php
                        // Keuntungan sederhana: omset - biaya pembelian (asumsi cost dari purchases)
                        $sql = "SELECT SUM(s.total) - SUM(p.biaya * s.jumlah) AS keuntungan FROM penjualan s JOIN pembelian p ON s.produk_id = p.produk_id";
                        $result = $conn->query($sql);
                        $row = $result->fetch_assoc();
                        echo "Rp " . number_format($row['keuntungan'] ?? 0, 0, ',', '.');
                        ?>
                    </p>
                </div>
                <div class="stat-card warning">
                    <h3>Total Produk</h3>
                    <p class="value">
                        <?php
                        $sql = "SELECT COUNT(*) AS total_produk FROM produk";
                        $result = $conn->query($sql);
                        $row = $result->fetch_assoc();
                        echo $row['total_produk'];
                        ?>
                    </p>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0">Produk Terlaris</h5>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Terjual</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $sql = "SELECT p.nama, SUM(s.jumlah) AS terjual FROM penjualan s JOIN produk p ON s.produk_id = p.id GROUP BY s.produk_id ORDER BY terjual DESC LIMIT 10";
                                    $result = $conn->query($sql);
                                    if ($result && $result->num_rows > 0) {
                                        while ($row = $result->fetch_assoc()) {
                                            echo '<tr><td>' . htmlspecialchars($row['nama']) . '</td><td>' . intval($row['terjual']) . '</td></tr>';
                                        }
                                    } else {
                                        echo '<tr><td colspan="2">Tidak ada data</td></tr>';
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-warning text-dark">
                            <h5 class="mb-0">Stok Produk</h5>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Stok</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $sql = "SELECT nama, stok FROM produk ORDER BY stok ASC LIMIT 20";
                                    $result = $conn->query($sql);
                                    if ($result && $result->num_rows > 0) {
                                        while ($row = $result->fetch_assoc()) {
                                            echo '<tr><td>' . htmlspecialchars($row['nama']) . '</td><td>' . intval($row['stok']) . '</td></tr>';
                                        }
                                    } else {
                                        echo '<tr><td colspan=\"2\">Tidak ada data</td></tr>';
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom JS -->
    <script src="assets/js/script.js"></script>
    
    <script>
        // Data untuk grafik
        <?php
        $salesData = [];
        for ($i = 1; $i <= 12; $i++) {
            $month = str_pad($i, 2, '0', STR_PAD_LEFT);
            $sql = "SELECT SUM(total) AS total FROM penjualan WHERE MONTH(tanggal_penjualan) = $i AND YEAR(tanggal_penjualan) = YEAR(CURRENT_DATE())";
            $result = $conn->query($sql);
            $row = $result->fetch_assoc();
            $salesData[] = $row['total'] ?? 0;
        }
        ?>
        const ctx = document.getElementById('salesChart').getContext('2d');
        const salesChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Omset Penjualan Tahun Ini',
                    data: <?php echo json_encode($salesData); ?>,
                    borderColor: 'rgba(40, 167, 69, 1)',
                    backgroundColor: 'rgba(40, 167, 69, 0.2)',
                    tension: 0.1,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value, index, values) {
                                return 'Rp ' + new Intl.NumberFormat('id-ID').format(value);
                            }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                if (context.parsed.y !== null) {
                                    label += new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR' }).format(context.parsed.y);
                                }
                                return label;
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>