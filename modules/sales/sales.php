<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once dirname(__DIR__, 2) . '/config/db.php'; 

// Fetch settings from database
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [
    'nama_toko' => 'PJB PUSAT JAJANAN BOGOR',
    'alamat_toko' => 'Jl. Veteran III Tapos Citapen . jembatan citapen',
    'no_tlp_toko' => '',
    'footer_struk' => 'Terima Kasih Atas Kunjungannya'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penjualan - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/style.css" rel="stylesheet">
    <style>
        /* POS Specific Styles */
        body {
            overflow: hidden; /* Prevent body scroll for POS layout */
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
            .sidebar, .main-content, .pos-container, #paymentModal, .navbar {
                display: none !important;
            }
            #receipt {
                display: block !important;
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

        /* Transaction Content Styles - Kept for compatibility */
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

        .input-barang input:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        /* Autocomplete Styling */
        .ui-autocomplete {
            max-height: 300px;
            overflow-y: auto;
            overflow-x: hidden;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            z-index: 10000 !important;
            background: white;
            border: 2px solid #667eea;
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .ui-menu-item {
            padding: 0;
            margin: 0;
            border-bottom: 1px solid #e9ecef;
        }

        .ui-menu-item-wrapper {
            padding: 10px 12px;
            cursor: pointer;
            font-size: 14px;
            display: block;
            color: #495057;
        }

        .ui-menu-item:hover .ui-menu-item-wrapper,
        .ui-state-active .ui-menu-item-wrapper,
        .ui-state-focus .ui-menu-item-wrapper {
            background: #667eea !important;
            color: white !important;
            border-color: #667eea !important;
            margin: 0;
        }

        .input-barang button {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .input-barang button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(102, 126, 234, 0.4);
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
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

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
                <input type="text" id="product_search" placeholder="Scan Barcode atau Cari Nama Produk...">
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
                        <th>Aksi</th>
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

            <!-- Payment Modal -->
            <div class="modal fade" id="paymentModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title">Pembayaran</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">Nama Customer</label>
                                <input type="text" class="form-control" id="modalCustomerName" placeholder="Ketik nama customer atau pilih dari database">
                                <small class="form-text text-muted">
                                    <i class="fas fa-info-circle"></i> Ketik untuk mencari customer dari database atau input manual
                                </small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Total Pembayaran</label>
                                <input type="text" class="form-control form-control-lg" id="modalTotalAmount" readonly style="font-weight: bold; font-size: 20px; background-color: #f0f0f0;">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Jumlah Bayar</label>
                                <input type="number" class="form-control form-control-lg" id="modalPaymentAmount" placeholder="0" min="0" step="1000" style="font-size: 18px;">
                            </div>
                            <div class="mb-3 p-3" style="background-color: #f8f9fa; border-radius: 8px;">
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Total:</span>
                                    <span id="modalDisplayTotal" style="font-weight: bold;">Rp 0</span>
                                </div>
                                <div class="d-flex justify-content-between" style="border-top: 1px solid #ddd; padding-top: 10px;">
                                    <span style="font-size: 18px; font-weight: bold;">Kembalian:</span>
                                    <span id="modalChange" style="font-size: 20px; font-weight: bold; color: #28a745;">Rp 0</span>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="button" class="btn btn-primary" onclick="submitPayment()">Selesai & Print</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hidden form and receipt section remain unchanged -->
            <form id="paymentForm" method="POST" action="process_sale.php" style="display: none;">
                <input type="hidden" name="action" value="save_print">
                <input type="hidden" name="customer_name" id="customerNameInput">
                <input type="hidden" name="payment" id="paymentInput">
                <input type="hidden" name="change" id="changeInput">
                <div id="cartInputs"></div>
            </form>

            <!-- Price Error Modal -->
            <div class="modal fade" id="priceErrorModalSales" tabindex="-1">
                <div class="modal-dialog modal-sm">
                    <div class="modal-content border-danger">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title"><i class="fas fa-times-circle"></i> Transaksi Dibatalkan</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-danger mb-0" role="alert">
                                <strong>Harga Tidak Valid!</strong>
                                <p class="mt-3 mb-0" id="priceErrorMessageSales"></p>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-danger" data-bs-dismiss="modal">OK, Perbaiki Harga</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Price Error Modal -->
            <div class="modal fade" id="priceErrorModalSales" tabindex="-1">
                <div class="modal-dialog modal-sm">
                    <div class="modal-content border-danger">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title"><i class="fas fa-times-circle"></i> Transaksi Dibatalkan</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-danger mb-0" role="alert">
                                <strong>Harga Tidak Valid!</strong>
                                <p class="mt-3 mb-0" id="priceErrorMessageSales"></p>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-danger" data-bs-dismiss="modal">OK, Perbaiki Harga</button>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (isset($_SESSION['last_sale'])): ?>
            <div class="mt-2">
                <button class="btn btn-success btn-sm mb-2" type="button" data-bs-toggle="modal" data-bs-target="#receiptModal">
                    <i class="fas fa-receipt"></i> Tampilkan Struk Penjualan
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Receipt Modal -->
    <?php if (isset($_SESSION['last_sale'])): ?>
    <div class="modal fade" id="receiptModal" tabindex="-1" aria-labelledby="receiptModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="receiptModalLabel">
                        <i class="fas fa-receipt me-2"></i>Pratinjau Struk Penjualan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="receipt" class="p-4" style="max-width: 100%; margin: auto; font-family: 'Courier New', monospace; font-size: 11px; line-height: 1.4; background: white;">
                        <!-- Receipt content reused -->
                        <div style="text-align: center; margin-bottom: 10px;">
                            <div style="font-weight: bold; margin-bottom: 5px;"><?php echo strtoupper($settings['nama_toko']); ?></div>
                            <?php if (!empty($settings['alamat_toko'])): ?>
                                <?php foreach (explode("\n", $settings['alamat_toko']) as $line): ?>
                                    <div style="font-size: 10px;"><?php echo trim($line); ?></div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if (!empty($settings['no_tlp_toko'])): ?>
                                <div style="font-size: 10px; margin-top: 3px;"><?php echo $settings['no_tlp_toko']; ?></div>
                            <?php endif; ?>
                        </div>
                        <div style="text-align: center; margin-bottom: 8px; letter-spacing: 2px;">- - - - - - - - - - - - - - - - - -</div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 10px;">
                            <span><?php echo date('Y-m-d', strtotime($_SESSION['last_sale']['date'])); ?></span>
                            <span>Kasir : <?php echo $_SESSION['username']; ?></span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 10px;">
                            <span><?php echo date('H:i:s', strtotime($_SESSION['last_sale']['date'])); ?></span>
                            <?php if (!empty($_SESSION['last_sale']['customer_name'])): ?>
                                <span>Customer: <?php echo htmlspecialchars($_SESSION['last_sale']['customer_name']); ?></span>
                            <?php else: ?>
                                <span>Customer: Umum</span>
                            <?php endif; ?>
                        </div>
                        <div style="text-align: center; margin-bottom: 8px; letter-spacing: 2px;">- - - - - - - - - - - - - - - - - -</div>
                        <?php if (isset($_SESSION['last_sale']['items'])): ?>
                            <?php foreach ($_SESSION['last_sale']['items'] as $item): ?>
                                <div style="margin-bottom: 6px;">
                                    <div style="font-weight: bold; margin-bottom: 2px;"><?php echo strtoupper($item['name']); ?></div>
                                    <div style="display: flex; justify-content: space-between; font-size: 10px;">
                                        <span><?php echo $item['quantity']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></span>
                                        <span>Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <div style="text-align: center; margin: 8px 0; letter-spacing: 2px;">- - - - - - - - - - - - - - - - - -</div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 11px;">
                            <span>Sub Total</span>
                            <span>Rp <?php echo number_format($_SESSION['last_sale']['total'], 0, ',', '.'); ?></span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 12px; font-weight: bold;">
                            <span>Total</span>
                            <span>Rp <?php echo number_format($_SESSION['last_sale']['total'], 0, ',', '.'); ?></span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 10px;">
                            <span>Bayar (Cash)</span>
                            <span>Rp <?php echo number_format($_SESSION['last_sale']['payment'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 10px;">
                            <span>Kembali</span>
                            <span>Rp <?php echo number_format($_SESSION['last_sale']['change'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div style="text-align: center; margin-bottom: 8px; letter-spacing: 2px;">- - - - - - - - - - - - - - - - - -</div>
                        <div style="text-align: center; font-size: 10px;">
                            <div style="margin-bottom: 3px;"><?php echo $settings['footer_struk']; ?></div>
                            <div style="font-size: 9px;">Barang yang sudah dibeli tidak dapat dikembalikan</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" onclick="printReceipt()">
                        <i class="fas fa-print me-2"></i>Cetak
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="closeAndClearReceipt()">
                        <i class="fas fa-times me-2"></i>Selesai
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function printReceipt() {
            var printContents = document.getElementById('receipt').innerHTML;
            var originalContents = document.body.innerHTML;
            document.body.innerHTML = '<div style="width: 58mm; font-size: 10px; font-family: \'Courier New\', monospace; margin: 0; padding: 5px; line-height: 1.4;">' + printContents + '</div>';
            window.print();
            document.body.innerHTML = originalContents;
            location.reload(); 
        }
        
        function closeAndClearReceipt() {
            // Close modal and reload to clear session
            window.location.href = 'sales.php';
        }
    </script>
    <?php unset($_SESSION['last_sale']); ?>
    <?php endif; ?>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Common JS -->
    <script src="../../assets/js/script.js"></script>

    <script>
        const LOW_STOCK_THRESHOLD = <?php echo isset($_SESSION['low_stock_threshold']) ? intval($_SESSION['low_stock_threshold']) : 5; ?>;
        let cart = [];
        let dataBarang = [];
        let lastSelectedItem = null;
        let suppressEnter = false;

        // Load products from database
        $(document).ready(function() {
            $.ajax({
                url: 'get_products.php',
                method: 'GET',
                dataType: 'json',
                success: function(data) {
                    console.log('Products loaded:', data);
                    dataBarang = data;
                    setupAutocomplete();
                },
                error: function(xhr, status, error) {
                    console.error('Failed to load products:', error);
                    alert('Gagal memuat data produk. Silakan refresh halaman.');
                }
            });

            // Setup keyboard enter handler after page load
            setTimeout(function() {
                let searchInput = document.getElementById("product_search");
                if (searchInput) {
                    searchInput.addEventListener("keypress", function(event) {
                        if (event.key === "Enter") {
                            event.preventDefault();
                            if (suppressEnter) { return; }
                            tambahBarang();
                        }
                    });
                }
            }, 500);

            // Handle payment amount input change for modal
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            if (paymentAmountInput) {
                paymentAmountInput.addEventListener('input', function() {
                    let total = calculateTotal();
                    let paymentAmount = parseInt(this.value) || 0;
                    let change = paymentAmount - total;
                    
                    document.getElementById('modalChange').innerText = 'Rp ' + formatRupiah(Math.max(change, 0));
                    
                    if (change < 0) {
                        document.getElementById('modalChange').style.color = '#dc3545';
                    } else {
                        document.getElementById('modalChange').style.color = '#28a745';
                    }
                });
            }
        });

        function setupAutocomplete() {
            // ... (keep logic same as original)
            if ($("#product_search").hasClass("ui-autocomplete-input")) {
                $("#product_search").autocomplete("destroy");
            }
            
            $("#product_search").autocomplete({
                source: function(request, response) {
                    var term = request.term.toLowerCase();
                    var results = [];
                    for (var i = 0; i < dataBarang.length; i++) {
                        var item = dataBarang[i];
                        var name = (item.nama || '').toLowerCase();
                        var code = (item.kode || '').toLowerCase();
                        
                        if (name.indexOf(term) !== -1 || code.indexOf(term) !== -1) {
                            results.push({
                                label: item.nama + ' - Rp ' + parseInt(item.harga_jual).toLocaleString('id-ID') + ' - (Stok: ' + (item.stok ?? 0) + ')',
                                value: item.kode,
                                code: item.kode,
                                name: item.nama,
                                price: item.harga_jual,
                                stok: item.stok ?? 0
                            });
                        }
                        if (results.length >= 15) break;
                    }
                    response(results);
                },
                select: function(event, ui) {
                    event.preventDefault();
                    lastSelectedItem = ui.item;
                    $("#product_search").val(ui.item.label);
                    suppressEnter = true;
                    setTimeout(function() {
                        tambahBarang();
                        suppressEnter = false;
                    }, 50);
                    return false;
                },
                focus: function(event, ui) {
                    event.preventDefault();
                    lastSelectedItem = ui.item;
                    $("#product_search").val(ui.item.label);
                    return false;
                },
                minLength: 1,
                delay: 200
            });
        }

        function setupCustomerAutocomplete() {
            $("#modalCustomerName").autocomplete({
                source: function(request, response) {
                    $.ajax({
                        url: "get_customers.php",
                        dataType: "json",
                        data: { term: request.term },
                        success: function(data) { response(data); },
                        error: function() { response([]); }
                    });
                },
                minLength: 2,
                select: function(event, ui) {
                    $(this).val(ui.item.value);
                    return false;
                }
            });
        }

        function tambahBarang() {
            const inputEl = document.getElementById("product_search");
            let inputVal = (inputEl.value || '').trim();
            let barang = null;
            if (lastSelectedItem && lastSelectedItem.code) {
                barang = dataBarang.find(b => b.kode === lastSelectedItem.code);
            } else if (inputVal) {
                barang = dataBarang.find(b => b.kode === inputVal || (b.kode || '').toLowerCase() === inputVal.toLowerCase());
            }

            if (!barang) {
                alert("Produk tidak ditemukan. Silakan pilih dari daftar atau masukkan kode yang valid!");
                return;
            }

            const stokTersedia = parseInt(barang.stok ?? 0);
            let item = cart.find(i => i.kode === barang.kode);
            const proposedQty = item ? (item.qty + 1) : 1;

            if (proposedQty > stokTersedia) {
                alert("Stok tidak mencukupi. Stok tersedia: " + stokTersedia);
                return;
            }

            if (item) {
                item.qty = proposedQty;
            } else {
                cart.push({
                    kode: barang.kode,
                    nama: barang.nama,
                    harga: parseInt(barang.harga_jual),
                    qty: 1,
                    diskon: 0,
                    stok: stokTersedia
                });
            }

            renderCart();
            lastSelectedItem = null;
            inputEl.value = "";
            inputEl.focus();
        }

        function renderCart() {
            let tbody = document.getElementById("cart");
            tbody.innerHTML = "";
            let subtotal = 0;

            cart.forEach((item, index) => {
                let sub = item.harga * item.qty;
                subtotal += sub;
                let remaining = (item.stok !== undefined) ? (parseInt(item.stok) - parseInt(item.qty)) : undefined;
                let lowStockBadge = "";
                if (remaining !== undefined && remaining <= LOW_STOCK_THRESHOLD) {
                    lowStockBadge = `<span style="color:#dc3545; font-size:12px; margin-left:6px;">Sisa: ${remaining}</span>`;
                }

                tbody.innerHTML += `
                    <tr>
                        <td>${item.kode}</td>
                        <td>${item.nama} ${lowStockBadge}</td>
                        <td>Rp ${item.harga.toLocaleString('id-ID')}</td>
                        <td>
                            <div class="quantity-controls">
                                <button onclick="updateQty(${index}, -1)" style="padding: 2px 8px;">-</button>
                                <input type="number" id="qty-${index}" value="${item.qty}" min="1" max="${item.stok || 999}" 
                                    style="width: 60px; text-align: center; padding: 4px; border: 1px solid #ddd; border-radius: 4px;"
                                    onchange="updateQtyFromInput(${index})"
                                    onkeypress="handleQtyKeypress(event, ${index})">
                                <button onclick="updateQty(${index}, 1)" style="padding: 2px 8px;" ${item.stok !== undefined && item.qty >= item.stok ? 'disabled' : ''}>+</button>
                            </div>
                        </td>
                        <td>Rp ${item.diskon.toLocaleString('id-ID')}</td>
                        <td>Rp ${sub.toLocaleString('id-ID')}</td>
                        <td><button onclick="removeItem(${index})" class="danger" style="padding: 5px 10px;">Hapus</button></td>
                    </tr>
                `;
            });

            document.getElementById("subtotal").innerText = "Rp " + subtotal.toLocaleString('id-ID');
            document.getElementById("total").innerText = "Rp " + subtotal.toLocaleString('id-ID');
        }
        
        function updateQty(index, change) {
            if (!cart[index]) return;
            const current = cart[index];
            const stok = parseInt(current.stok ?? 0);
            const nextQty = current.qty + change;

            if (change > 0 && stok && nextQty > stok) {
                alert("Stok tidak mencukupi. Stok tersedia: " + stok);
                return;
            }

            current.qty = nextQty;
            if (current.qty <= 0) {
                cart.splice(index, 1);
            }
            renderCart();
        }

        function updateQtyFromInput(index) {
            if (!cart[index]) return;
            const input = document.getElementById(`qty-${index}`);
            let value = parseInt(input.value) || 0;
            const stok = parseInt(cart[index].stok ?? 0);

            if (value <= 0) { value = 1; }
            if (stok && value > stok) {
                alert("Stok tidak mencukupi. Stok tersedia: " + stok);
                value = stok;
            }
            cart[index].qty = value;
            renderCart();
        }

        function handleQtyKeypress(event, index) {
            if (event.key === 'Enter') {
                updateQtyFromInput(index);
                event.target.blur();
            }
        }
        
        function removeItem(index) {
            if (confirm('Hapus item ini dari keranjang?')) {
                cart.splice(index, 1);
                renderCart();
            }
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
            let paymentModal = new bootstrap.Modal(document.getElementById('paymentModal'));
            let total = calculateTotal();
            document.getElementById('modalTotalAmount').value = 'Rp ' + formatRupiah(total);
            document.getElementById('modalDisplayTotal').innerText = 'Rp ' + formatRupiah(total);
            document.getElementById('modalPaymentAmount').value = '';
            document.getElementById('modalChange').innerText = 'Rp 0';
            setupCustomerAutocomplete();
            paymentModal.show();
        }

        function formatRupiah(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0 }).format(num);
        }

        function calculateTotal() {
            return cart.reduce((sum, item) => sum + (item.harga * item.qty), 0);
        }

        function submitPayment() {
            let total = calculateTotal();
            let paymentAmount = parseInt(document.getElementById('modalPaymentAmount').value) || 0;
            let customerName = document.getElementById('modalCustomerName').value;
            
            if (paymentAmount === 0) {
                alert("Silakan masukkan jumlah pembayaran!");
                return;
            }
            if (paymentAmount < total) {
                alert("Pembayaran tidak cukup! Kurang Rp " + formatRupiah(total - paymentAmount));
                return;
            }
            
            // Close modal
            let paymentModal = bootstrap.Modal.getInstance(document.getElementById('paymentModal'));
            paymentModal.hide();
            
            // Populate hidden form
            let cartInputs = document.getElementById('cartInputs');
            cartInputs.innerHTML = '';

            cart.forEach((item, index) => {
                let product = dataBarang.find(p => p.kode === item.kode);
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
            
            document.getElementById('customerNameInput').value = customerName;
            document.getElementById('paymentInput').value = paymentAmount;
            document.getElementById('changeInput').value = paymentAmount - total;
            
            // Submit form via AJAX to handle JSON responses
            let formData = new FormData(document.getElementById('paymentForm'));
            
            fetch('process_sale.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success === true) {
                    // Success - show message and reload
                    alert(data.message);
                    window.location.href = 'sales.php';
                } else {
                    // Error - show in modal
                    document.getElementById('priceErrorMessageSales').innerHTML = 
                        '<i class="fas fa-exclamation-circle me-2"></i>' + data.message;
                    let priceErrorModal = new bootstrap.Modal(document.getElementById('priceErrorModalSales'));
                    priceErrorModal.show();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan. Silakan coba lagi.');
            });
        }
    </script>
</body>
</html>