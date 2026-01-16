<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: login.php"); exit; } include 'db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Transaksi - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @media print {
            .no-print {
                display: none;
            }
            .receipt {
                width: 58mm;
                font-size: 10px;
                font-family: monospace;
                margin: 0;
                padding: 5px;
            }
        }
    </style>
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
                        <a class="nav-link dropdown-toggle active" href="#" id="salesDropdown" role="button" data-bs-toggle="dropdown">
                            Penjualan
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="sales.php">Transaksi Penjualan</a></li>
                            <li><a class="dropdown-item" href="products.php">Harga Jual Produk</a></li>
                            <li><a class="dropdown-item active" href="print_transaction.php">Cetak Transaksi</a></li>
                        </ul>
                    </li>
                    <li class="nav-item"><a class="nav-link" href="purchases.php">Pembelian</a></li>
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
    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <h2>Cetak Transaksi Penjualan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
    <div class="container mt-4">
        <h2>Cetak Transaksi Penjualan</h2>
        <form id="printForm" method="post">
            <div class="mb-3">
                <label for="start_date" class="form-label">Tanggal Mulai</label>
                <input type="date" class="form-control" id="start_date" name="start_date" required>
            </div>
            <div class="mb-3">
                <label for="end_date" class="form-label">Tanggal Akhir</label>
                <input type="date" class="form-control" id="end_date" name="end_date" required>
            </div>
            <button type="button" id="loadTransactionsBtn" class="btn btn-primary">Muat Transaksi</button>
        </form>
        <div id="transactionsContainer" class="mt-4" style="display: none;">
            <h5>Daftar Transaksi</h5>
            <form id="selectTransactionsForm">
                <table class="table table-bordered" id="transactionsTable">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="selectAll"></th>
                            <th>ID</th>
                            <th>Tanggal</th>
                            <th>No Struk</th>
                            <th>Pelanggan</th>
                            <th>Produk</th>
                            <th>Jumlah</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody id="transactionsBody">
                    </tbody>
                </table>
                <button type="button" id="printSelectedBtn" class="btn btn-success no-print">Cetak Transaksi Terpilih</button>
            </form>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar functionality
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.getElementById('main-content');

            // Handle dropdown menus
            const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
            dropdownToggles.forEach(toggle => {
                toggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    const parent = this.parentElement;
                    parent.classList.toggle('open');
                });
            });

            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(e) {
                if (window.innerWidth <= 768) {
                    if (!sidebar.contains(e.target)) {
                        sidebar.classList.add('hidden');
                        mainContent.classList.add('full-width');
                    }
                }
            });
        });
    </script>
    <script>
        document.getElementById('loadTransactionsBtn').addEventListener('click', function() {
            const startDate = document.getElementById('start_date').value;
            const endDate = document.getElementById('end_date').value;

            if (!startDate || !endDate) {
                alert('Pilih tanggal mulai dan akhir!');
                return;
            }

            fetch(`get_transactions.php?start_date=${startDate}&end_date=${endDate}`)
                .then(response => response.json())
                .then(data => {
                    displayTransactions(data);
                })
                .catch(error => console.error('Error fetching transactions:', error));
        });

        function displayTransactions(transactions) {
            const tbody = document.getElementById('transactionsBody');
            tbody.innerHTML = '';

            transactions.forEach(transaction => {
                const row = `
                    <tr>
                        <td><input type="checkbox" name="selected_transactions[]" value="${transaction.id}"></td>
                        <td>${transaction.id}</td>
                        <td>${transaction.sale_date}</td>
                        <td>${transaction.receipt_number}</td>
                        <td>${transaction.customer_name || '-'}</td>
                        <td>${transaction.product_name}</td>
                        <td>${transaction.quantity}</td>
                        <td>Rp ${transaction.total.toLocaleString('id-ID')}</td>
                    </tr>
                `;
                tbody.innerHTML += row;
            });

            document.getElementById('transactionsContainer').style.display = 'block';

            // Select all functionality
            document.getElementById('selectAll').addEventListener('change', function() {
                const checkboxes = document.querySelectorAll('input[name="selected_transactions[]"]');
                checkboxes.forEach(cb => cb.checked = this.checked);
            });
        }

        document.getElementById('printSelectedBtn').addEventListener('click', function() {
            const selected = document.querySelectorAll('input[name="selected_transactions[]"]:checked');
            if (selected.length === 0) {
                alert('Pilih setidaknya satu transaksi!');
                return;
            }

            const selectedIds = Array.from(selected).map(cb => cb.value);
            printTransactions(selectedIds);
        });

        function printTransactions(ids) {
            // Open a new window for printing
            const printWindow = window.open('', '_blank');
            printWindow.document.write('<html><head><title>Cetak Transaksi</title>');
            printWindow.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">');
            printWindow.document.write('<style>@media print { .no-print { display: none; } .receipt { width: 58mm; font-size: 10px; font-family: monospace; margin: 0; padding: 5px; } }</style>');
            printWindow.document.write('</head><body>');

            ids.forEach(id => {
                // Fetch transaction details (simplified, in real implementation you'd fetch from server)
                printWindow.document.write(`<div class="receipt">`);
                printWindow.document.write('<div class="text-center"><h5>POS Toko Beras</h5><p>Jl. Contoh No. 123, Kota</p><p>Tel: 08123456789</p><hr></div>');
                printWindow.document.write(`<p><strong>ID Transaksi:</strong> ${id}</p>`);
                printWindow.document.write('<p><strong>Tanggal:</strong> [Tanggal]</p>');
                printWindow.document.write('<p><strong>No Struk:</strong> [No Struk]</p>');
                printWindow.document.write('<p><strong>Produk:</strong> [Produk]</p>');
                printWindow.document.write('<p><strong>Jumlah:</strong> [Jumlah]</p>');
                printWindow.document.write('<p><strong>Total:</strong> Rp [Total]</p>');
                printWindow.document.write('<hr><div class="text-center"><p>Terima Kasih Atas Kunjungannya</p></div>');
                printWindow.document.write('</div><br>');
            });

            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.print();
        }
    </script>
</body>
</html>
