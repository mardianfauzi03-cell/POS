<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: login.php"); exit; } include 'db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penjualan - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* POS Container */
        .pos-container {
            width: 100vw;
            height: 100vh;
            margin: 0;
            padding: 0;
            overflow: hidden;
        }

        /* POS Header */
        .pos-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            margin: 0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        /* POS Content Layout */
        .pos-content {
            display: flex;
            gap: 0;
            height: calc(100vh - 80px);
            overflow: hidden;
        }

        /* Left Panel */
        .pos-left-panel {
            flex: 1;
            min-width: 400px;
        }

        .product-selection-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            height: 100%;
        }

        .card-header-custom {
            background: #f8f9fa;
            border-bottom: 2px solid #e9ecef;
            padding: 15px 20px;
            border-radius: 10px 10px 0 0;
        }

        .card-body-custom {
            padding: 20px;
        }

        /* Input Groups */
        .input-group-custom {
            margin-bottom: 15px;
        }

        .input-label {
            display: block;
            font-weight: 600;
            color: #495057;
            margin-bottom: 5px;
            font-size: 14px;
        }

        .form-control-lg {
            font-size: 16px;
            padding: 10px 15px;
            border-radius: 8px;
            border: 2px solid #e9ecef;
            transition: border-color 0.3s ease;
        }

        .form-control-lg:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        /* Quantity Controls */
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .quantity-input {
            flex: 1;
            text-align: center;
            font-weight: bold;
            font-size: 18px;
        }

        /* Buttons */
        .btn {
            border-radius: 8px;
            font-weight: 600;
            padding: 12px 20px;
            transition: all 0.3s ease;
        }

        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(40, 167, 69, 0.3);
        }

        .btn-outline-warning {
            border-color: #ffc107;
            color: #ffc107;
        }

        .btn-outline-warning:hover {
            background-color: #ffc107;
            border-color: #ffc107;
        }

        .btn-outline-info {
            border-color: #0dcaf0;
            color: #0dcaf0;
        }

        .btn-outline-info:hover {
            background-color: #0dcaf0;
            border-color: #0dcaf0;
        }

        /* Right Panel */
        .pos-right-panel {
            flex: 1;
            min-width: 400px;
        }

        .receipt-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            height: 100%;
        }

        /* Cart Container */
        .cart-container {
            max-height: 500px;
            overflow-y: auto;
            padding: 8px;
        }

        .cart-items-list {
            max-height: 400px;
            overflow-y: auto;
        }

        /* Cart Item */
        .cart-item {
            background: #f8f9fa;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 4px;
            border: 1px solid #e9ecef;
            transition: all 0.2s ease;
        }

        .cart-item:hover {
            background: #e9ecef;
        }

        .cart-item-name {
            font-weight: 600;
            color: #495057;
            font-size: 14px;
            margin-bottom: 2px;
        }

        .cart-item-details {
            font-size: 12px;
            color: #6c757d;
            line-height: 1.2;
        }

        .cart-item-price {
            font-weight: 700;
            color: #28a745;
            font-size: 14px;
        }

        .remove-item-btn {
            background: none;
            border: none;
            color: #dc3545;
            font-size: 14px;
            cursor: pointer;
            padding: 2px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .remove-item-btn:hover {
            background-color: #dc3545;
            color: white;
        }

        /* Cart Summary */
        .cart-summary {
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            margin: 15px;
        }

        /* Payment Section */
        .payment-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            border: 2px solid #e9ecef;
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .pos-content {
                flex-direction: column;
            }

            .pos-left-panel,
            .pos-right-panel {
                min-width: auto;
            }
        }

        @media (max-width: 768px) {
            .pos-container {
                padding: 10px;
            }

            .pos-header {
                padding: 15px;
            }

            .card-body-custom {
                padding: 15px;
            }

            .quantity-controls {
                flex-direction: column;
                gap: 5px;
            }

            .quantity-input {
                order: -1;
            }
        }

        /* Print Styles */
        @media print {
            #receipt {
                width: 58mm;
                font-size: 10px;
                font-family: monospace;
                margin: 0;
                padding: 5px;
            }
        }

        /* Loading Animation */
        .loading {
            opacity: 0.6;
            pointer-events: none;
        }

        /* Success Animation */
        .success-animation {
            animation: successPulse 0.5s ease-in-out;
        }

        @keyframes successPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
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

        /* Transaction Content */
        .transaction-content {
            padding: 20px;
        }

        .input-barang {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .input-barang input {
            flex: 1;
            padding: 10px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 16px;
        }

        .input-barang button {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .input-barang button:hover {
            transform: translateY(-2px);
        }

        .input-barang .danger {
            background: #dc3545;
            color: white;
        }

        .input-barang .danger:hover {
            background: #c82333;
            box-shadow: 0 4px 8px rgba(220, 53, 69, 0.3);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }

        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e9ecef;
        }

        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #495057;
        }

        .footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .footer .bayar {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .footer .bayar:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(40, 167, 69, 0.3);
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

            .input-barang {
                flex-direction: column;
            }

            .footer {
                flex-direction: column;
                gap: 15px;
            }

            table {
                font-size: 14px;
            }

            th, td {
                padding: 10px;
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
            <li><a href="products.php"><i class="fas fa-box"></i> Produk</a></li>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle active"><i class="fas fa-shopping-cart"></i> Penjualan</a>
                <ul class="dropdown-menu">
                    <li><a href="sales.php" class="active">Transaksi Penjualan</a></li>
                    <li><a href="products.php">Harga Jual Produk</a></li>
                    <li><a href="print_transaction.php">Cetak Transaksi</a></li>
                </ul>
            </li>
            <li><a href="purchases.php"><i class="fas fa-truck"></i> Pembelian</a></li>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-chart-bar"></i> Laporan</a>
                <ul class="dropdown-menu">
                    <li><a href="sales_report.php">Laporan Penjualan</a></li>
                    <li><a href="purchases_report.php">Laporan Pembelian</a></li>
                    <li><a href="receivables_report.php">Laporan Piutang</a></li>
                    <li><a href="profit_report.php">Laporan Keuntungan</a></li>
                </ul>
            </li>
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
            <h2>Transaksi Penjualan</h2>
            <div class="top-info">
                <span>Kasir: <?php echo $_SESSION['username']; ?></span>
            </div>
        </nav>

    <div class="transaction-content">
        <div class="input-barang">
        <input type="text" id="kode" placeholder="Masukkan kode barang">
        <button onclick="tambahBarang()">Tambah</button>
        <button class="danger" onclick="clearCart()">Clear</button>
    </div>

    <table>
        <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Barang</th>
                <th>Harga</th>
                <th>Jumlah</th>
                <th>Diskon</th>
                <th>Subtotal</th>
            </tr>
        </thead>
        <tbody id="cart">
        </tbody>
    </table>

    <div class="footer">
        <div>
            <span>Subtotal: <span id="subtotal">0</span></span>
            <span>Total: <span id="total">0</span></span>
        </div>
        <button class="bayar" onclick="bayar()">Bayar</button>
    </div>

    <!-- Hidden form for payment processing -->
    <form id="paymentForm" method="POST" action="process_sale.php" style="display: none;">
        <input type="hidden" name="action" value="save_print">
        <input type="hidden" name="customer_name" id="customerNameInput">
        <input type="hidden" name="payment" id="paymentInput">
        <input type="hidden" name="change" id="changeInput">
        <div id="cartInputs"></div>
    </form>
        <?php if (isset($_SESSION['last_sale'])): ?>
        <div class="mt-2">
            <button class="btn btn-outline-secondary btn-sm mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#receiptCollapse" aria-expanded="false" aria-controls="receiptCollapse">
                <i class="fas fa-receipt"></i> Tampilkan Struk Penjualan
            </button>
            <div class="collapse" id="receiptCollapse">
                <div id="receipt" class="border p-2" style="max-width: 300px; margin: auto; font-family: monospace; font-size: 12px;">
                <div class="text-center">
                    <h5>POS Toko Beras</h5>
                    <p>Jl. Contoh No. 123, Kota</p>
                    <p>Tel: 08123456789</p>
                    <hr>
                </div>
                <p><strong>Tanggal:</strong> <?php echo $_SESSION['last_sale']['date']; ?></p>
                <?php if (isset($_SESSION['last_sale']['ids'])): ?>
                    <p><strong>ID Transaksi:</strong> <?php echo implode(', ', $_SESSION['last_sale']['ids']); ?></p>
                <?php else: ?>
                    <p><strong>ID Transaksi:</strong> <?php echo $_SESSION['last_sale']['id']; ?></p>
                <?php endif; ?>
                <p><strong>No Struk:</strong> <?php echo $_SESSION['last_sale']['receipt_number']; ?></p>
                <?php if (!empty($_SESSION['last_sale']['customer_name'])): ?>
                    <p><strong>Pelanggan:</strong> <?php echo $_SESSION['last_sale']['customer_name']; ?></p>
                <?php endif; ?>
                <hr>
                <?php if (isset($_SESSION['last_sale']['items'])): ?>
                    <?php foreach ($_SESSION['last_sale']['items'] as $item): ?>
                        <p><strong>Produk:</strong> <?php echo $item['name']; ?></p>
                        <p><strong>Jumlah:</strong> <?php echo $item['quantity']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></p>
                        <p><strong>Subtotal:</strong> Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></p>
                        <hr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p><strong>Produk:</strong> <?php echo $_SESSION['last_sale']['product']; ?></p>
                    <p><strong>Jumlah:</strong> <?php echo $_SESSION['last_sale']['quantity']; ?> x Rp <?php echo number_format($_SESSION['last_sale']['total'] / $_SESSION['last_sale']['quantity'], 0, ',', '.'); ?></p>
                    <p><strong>Subtotal:</strong> Rp <?php echo number_format($_SESSION['last_sale']['total'], 0, ',', '.'); ?></p>
                    <hr>
                <?php endif; ?>
                <p><strong>Total:</strong> Rp <?php echo number_format($_SESSION['last_sale']['total'], 0, ',', '.'); ?></p>
                <p><strong>Bayar:</strong> Rp <?php echo number_format($_SESSION['last_sale']['payment'] ?? 0, 0, ',', '.'); ?></p>
                <p><strong>Kembali:</strong> Rp <?php echo number_format($_SESSION['last_sale']['change'] ?? 0, 0, ',', '.'); ?></p>
                <hr>
                <div class="text-center">
                    <p>Terima Kasih Atas Kunjungannya</p>
                    <p>Barang yang sudah dibeli tidak dapat dikembalikan</p>
                </div>
            </div>
            <div class="text-center mt-2">
                <button type="button" class="btn btn-primary btn-sm" onclick="printReceipt()">Cetak Struk</button>
            </div>
        </div>
    </div>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>
    <script>
            function printReceipt() {
                var printContents = document.getElementById('receipt').innerHTML;
                var originalContents = document.body.innerHTML;
                document.body.innerHTML = '<div style="width: 58mm; font-size: 10px; font-family: monospace; margin: 0; padding: 5px;">' + printContents + '</div>';
                window.print();
                document.body.innerHTML = originalContents;
                location.reload(); // Reset page
            }
        </script>
        <?php unset($_SESSION['last_sale']); ?>
        <?php endif; ?>
    </div>
    <script>
        let cart = [];
        let dataBarang = [];

        // Load products from database
        $(document).ready(function() {
            $.ajax({
                url: 'get_products.php',
                method: 'GET',
                success: function(data) {
                    dataBarang = data;
                    setupAutocomplete();
                },
                error: function() {
                    console.error('Failed to load products');
                }
            });
        });

        function setupAutocomplete() {
            $("#kode").autocomplete({
                source: function(request, response) {
                    var results = $.ui.autocomplete.filter(
                        dataBarang.map(item => item.code + ' - ' + item.name),
                        request.term
                    );
                    response(results);
                },
                select: function(event, ui) {
                    // Extract code from selected item
                    var selectedCode = ui.item.value.split(' - ')[0];
                    $("#kode").val(selectedCode);
                    setTimeout(function() {
                        tambahBarang();
                    }, 100);
                    return false;
                },
                minLength: 1
            });
        }

        function tambahBarang() {
            let kode = document.getElementById("kode").value.trim();
            let barang = dataBarang.find(b => b.code === kode);

            if (!barang) {
                alert("Barang tidak ditemukan!");
                return;
            }

            let item = cart.find(i => i.kode === kode);
            if (item) {
                item.qty++;
            } else {
                cart.push({
                    kode: barang.code,
                    nama: barang.name,
                    harga: parseInt(barang.price),
                    qty: 1,
                    diskon: 0
                });
            }

            renderCart();
            document.getElementById("kode").value = "";
        }

        // Scanner support - listen for Enter key
        document.getElementById("kode").addEventListener("keypress", function(event) {
            if (event.key === "Enter") {
                event.preventDefault();
                tambahBarang();
            }
        });

        function renderCart() {
            let tbody = document.getElementById("cart");
            tbody.innerHTML = "";
            let subtotal = 0;

            cart.forEach(item => {
                let sub = item.harga * item.qty;
                subtotal += sub;

                tbody.innerHTML += `
                    <tr>
                        <td>${item.kode}</td>
                        <td>${item.nama}</td>
                        <td>${item.harga}</td>
                        <td>${item.qty}</td>
                        <td>${item.diskon}</td>
                        <td>${sub}</td>
                    </tr>
                `;
            });

            document.getElementById("subtotal").innerText = subtotal;
            document.getElementById("total").innerText = subtotal;
        }

        function clearCart() {
            cart = [];
            renderCart();
        }

        function bayar() {
            if (cart.length === 0) {
                alert("Keranjang kosong!");
                return;
            }

            // Populate hidden form with cart data as JSON strings
            let cartInputs = document.getElementById('cartInputs');
            cartInputs.innerHTML = '';

            cart.forEach((item, index) => {
                // Find product by code to get ID
                let product = dataBarang.find(p => p.code === item.kode);
                if (product) {
                    let cartItem = {
                        id: product.id,
                        quantity: item.qty,
                        name: item.nama
                    };

                    let input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'cart[]';
                    input.value = JSON.stringify(cartItem);
                    cartInputs.appendChild(input);
                }
            });

            // Submit the form
            document.getElementById('paymentForm').submit();
        }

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

            // Open dropdown if it contains an active submenu
            const activeSubmenus = document.querySelectorAll('.dropdown-menu .active');
            activeSubmenus.forEach(active => {
                const dropdown = active.closest('.dropdown');
                if (dropdown) {
                    dropdown.classList.add('open');
                }
            });

            // Close sidebar when clicking outside on mobile
            // Removed to prevent auto-hide
        });
        });
    </script>
</body>
</html>
