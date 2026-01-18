<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: ../../index.php"); 
    exit; 
} 
require_once dirname(__DIR__, 2) . '/config/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Detail Transaksi - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/style.css" rel="stylesheet">
    <style>
        .main-content {
            margin-left: 250px;
            padding: 30px;
        }

        .filter-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .table-card {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .table {
            margin-bottom: 0;
        }

        .table thead {
            background: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
        }

        .table thead th {
            font-weight: 600;
            color: #495057;
            padding: 15px;
        }

        .table tbody td {
            padding: 12px 15px;
            vertical-align: middle;
        }

        .table tbody tr:hover {
            background: #f8f9fa;
        }

        .badge-info {
            background-color: #17a2b8;
        }

        .pagination {
            margin-top: 15px;
        }

        .total-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .total-card h5 {
            margin-bottom: 10px;
            font-weight: 600;
        }

        .total-amount {
            font-size: 28px;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4" style="margin-left: -30px; margin-right: -30px; margin-top: -30px;">
            <h2 class="h4 mb-0">Laporan Detail Transaksi</h2>
            <div class="user-info d-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="../../logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <div class="container-fluid">
            <!-- Filter Card -->
            <div class="filter-card">
                <form method="GET" action="">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Mulai</label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo isset($_GET['start_date']) ? htmlspecialchars($_GET['start_date']) : date('Y-m-01'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Akhir</label>
                            <input type="date" class="form-control" name="end_date" value="<?php echo isset($_GET['end_date']) ? htmlspecialchars($_GET['end_date']) : date('Y-m-d'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Nomor Struk</label>
                            <input type="text" class="form-control" name="nomor_struk" placeholder="Cari nomor struk..." value="<?php echo isset($_GET['nomor_struk']) ? htmlspecialchars($_GET['nomor_struk']) : ''; ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">&nbsp;</label>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search"></i> Filter
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <?php
            // Build query
            $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
            $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
            $nomor_struk = isset($_GET['nomor_struk']) ? $_GET['nomor_struk'] : '';

            // Get total summary
            $total_query = "SELECT 
                            COUNT(DISTINCT nomor_struk) as total_transaksi,
                            SUM(jumlah) as total_qty,
                            SUM(subtotal) as total_penjualan,
                            SUM(harga_beli * jumlah) as total_modal,
                            SUM(keuntungan) as total_keuntungan
                            FROM transaksi_detail
                            WHERE DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'";
            
            if (!empty($nomor_struk)) {
                $nomor_struk = $conn->real_escape_string($nomor_struk);
                $total_query .= " AND nomor_struk LIKE '%$nomor_struk%'";
            }
            
            $total_result = $conn->query($total_query);
            $total_row = $total_result->fetch_assoc();
            ?>

            <!-- Total Summary -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="total-card">
                        <h5>Total Penjualan</h5>
                        <div class="total-amount">Rp <?php echo number_format($total_row['total_penjualan'] ?? 0, 0, ',', '.'); ?></div>
                        <small><?php echo ($total_row['total_transaksi'] ?? 0) . ' transaksi • ' . ($total_row['total_qty'] ?? 0) . ' item'; ?></small>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="total-card">
                        <h5>Total Keuntungan</h5>
                        <div class="total-amount">Rp <?php echo number_format($total_row['total_keuntungan'] ?? 0, 0, ',', '.'); ?></div>
                        <small>Modal: Rp <?php echo number_format($total_row['total_modal'] ?? 0, 0, ',', '.'); ?></small>
                    </div>
                </div>
            </div>

            <!-- Detail Table -->
            <div class="table-card">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th style="width: 120px;">Nomor Struk</th>
                                <th style="width: 150px;">Tanggal</th>
                                <th style="width: 180px;">Nama Produk</th>
                                <th style="width: 80px;" class="text-center">Qty</th>
                                <th style="width: 120px;" class="text-right">Harga Jual</th>
                                <th style="width: 120px;" class="text-right">Harga Modal</th>
                                <th style="width: 120px;" class="text-right">Total</th>
                                <th style="width: 120px;" class="text-right">Keuntungan</th>
                                <th style="width: 150px;">Kasir</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $detail_query = "SELECT 
                                            nomor_struk,
                                            tanggal_transaksi,
                                            nama_produk,
                                            harga_jual,
                                            harga_beli,
                                            jumlah,
                                            subtotal,
                                            keuntungan,
                                            nama_kasir
                                            FROM transaksi_detail
                                            WHERE DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'";
                            
                            if (!empty($nomor_struk)) {
                                $nomor_struk_esc = $conn->real_escape_string($nomor_struk);
                                $detail_query .= " AND nomor_struk LIKE '%$nomor_struk_esc%'";
                            }
                            
                            $detail_query .= " ORDER BY tanggal_transaksi DESC, nomor_struk DESC";
                            
                            $detail_result = $conn->query($detail_query);
                            
                            if ($detail_result && $detail_result->num_rows > 0) {
                                while ($row = $detail_result->fetch_assoc()) {
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="badge badge-info"><?php echo htmlspecialchars($row['nomor_struk']); ?></span>
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($row['tanggal_transaksi'])); ?></td>
                                        <td><?php echo htmlspecialchars($row['nama_produk']); ?></td>
                                        <td class="text-center">
                                            <span class="badge bg-secondary"><?php echo $row['jumlah']; ?></span>
                                        </td>
                                        <td class="text-end">Rp <?php echo number_format($row['harga_jual'], 0, ',', '.'); ?></td>
                                        <td class="text-end">Rp <?php echo number_format($row['harga_beli'], 0, ',', '.'); ?></td>
                                        <td class="text-end">
                                            <strong>Rp <?php echo number_format($row['subtotal'], 0, ',', '.'); ?></strong>
                                        </td>
                                        <td class="text-end">
                                            <span class="<?php echo $row['keuntungan'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                <strong>Rp <?php echo number_format($row['keuntungan'], 0, ',', '.'); ?></strong>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['kasir'] ?? '-'); ?></td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo '<tr><td colspan="9" class="text-center py-4">Tidak ada data transaksi</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Print Button -->
            <div class="mt-3">
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Cetak Laporan
                </button>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/script.js"></script>
</body>
</html>
