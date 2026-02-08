<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once dirname(__DIR__, 2) . '/config/db.php'; 

// Handle AJAX request to check session
if (isset($_GET['check_session']) && $_GET['check_session'] === '1') {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'has_last_sale' => isset($_SESSION['last_sale'])
    ]);
    exit;
}

// Handle AJAX request to clear last_sale session
if (isset($_GET['clear_session']) && $_GET['clear_session'] === '1') {
    if (isset($_SESSION['last_sale'])) {
        unset($_SESSION['last_sale']);
    }
    echo json_encode(['success' => true]);
    exit;
}

// Handle AJAX request for receipt content only
if (isset($_GET['get_receipt']) && isset($_SESSION['last_sale'])) {
    $sale = $_SESSION['last_sale'];
    
    // Fetch settings
    $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
    $settings_result = $conn->query($settings_query);
    $settings = $settings_result->fetch_assoc() ?? [
        'nama_toko' => 'PJB PUSAT JAJANAN BOGOR',
        'alamat_toko' => 'Jl. Veteran III Tapos Citapen . jembatan citapen',
        'no_tlp_toko' => '',
        'footer_struk' => 'Terima Kasih Atas Kunjungannya'
    ];
    
    ob_start();
    ?>
    <div style="font-family: 'Courier New', monospace; font-size: 12px; line-height: 1.5;">
        <!-- Header Toko -->
        <div style="text-align: center; margin-bottom: 12px;">
            <div style="font-weight: bold; margin-bottom: 6px; font-size: 14px;"><?php echo strtoupper($settings['nama_toko']); ?></div>
            <?php if (!empty($settings['alamat_toko'])): ?>
                <div style="font-size: 11px;">
                <?php 
                $alamat_lines = explode("\n", $settings['alamat_toko']);
                foreach ($alamat_lines as $line): 
                    if (trim($line) !== ''):
                ?>
                    <?php echo trim($line); ?><br>
                <?php 
                    endif;
                endforeach; 
                ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($settings['no_tlp_toko'])): ?>
                <div style="font-size: 11px; margin-top: 3px;"><?php echo $settings['no_tlp_toko']; ?></div>
            <?php endif; ?>
        </div>
        
        <div style="text-align: center; font-size: 11px; margin: 6px 0; border-top: 2px dashed #333; border-bottom: 2px dashed #333; padding: 3px 0;">STRUK PEMBELIAN</div>
        
        <div style="font-size: 11px; margin-bottom: 6px;">
            <div><?php echo date('d/m/Y H:i:s', strtotime($sale['date'])); ?></div>
            <div>Kasir: <?php echo $_SESSION['username']; ?></div>
            <div>Customer: <?php echo htmlspecialchars($sale['customer_name'] ?? 'Umum'); ?></div>
            <?php if (isset($sale['payment_method']) && $sale['payment_method'] !== 'cash'): ?>
            <div>Status: <strong><?php echo strtoupper($sale['payment_method']); ?></strong></div>
            <?php endif; ?>
        </div>
        
        <div style="border-top: 1px solid #333; border-bottom: 1px solid #333; padding: 6px 0; margin: 6px 0;">
            <?php if (isset($sale['items'])): ?>
                <?php foreach ($sale['items'] as $item): ?>
                    <div style="margin-bottom: 8px;">
                        <div style="font-weight: bold; margin-bottom: 3px;"><?php 
                            echo strtoupper($item['name']);
                            if (!empty($item['satuan'])) {
                                echo ' ' . strtoupper(htmlspecialchars($item['satuan']));
                            }
                        ?></div>
                        <div style="display: flex; justify-content: space-between;">
                            <span><?php echo $item['quantity']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></span>
                            <span style="font-weight: bold;">Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <?php
            $total_raw = $sale['total_raw'] ?? $sale['total'];
            $rounding_amount = $sale['rounding_amount'] ?? 0;
            $total_final = $sale['total'] ?? $total_raw;
        ?>
        <div style="display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 13px; font-weight: bold;">
            <span>TOTAL</span>
            <span>Rp <?php echo number_format($total_raw, 0, ',', '.'); ?></span>
        </div>
        <?php if ($rounding_amount > 0): ?>
        <div style="display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 11px;">
            <span>Pembulatan</span>
            <span>Rp <?php echo number_format($rounding_amount, 0, ',', '.'); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; margin-bottom: 6px; font-size: 13px; font-weight: bold;">
            <span>Total Akhir</span>
            <span>Rp <?php echo number_format($total_final, 0, ',', '.'); ?></span>
        </div>
        <?php endif; ?>
        
        <?php $payment_method = $sale['payment_method'] ?? 'cash'; ?>
        <?php if ($payment_method === 'cash'): ?>
        <div style="display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 11px;">
            <span>Bayar</span>
            <span>Rp <?php echo number_format($sale['payment'] ?? 0, 0, ',', '.'); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; margin-bottom: 6px; font-size: 11px;">
            <span>Kembali</span>
            <span>Rp <?php echo number_format($sale['change'] ?? 0, 0, ',', '.'); ?></span>
        </div>
        <?php else: ?>
        <div style="text-align: center; margin-bottom: 6px; font-size: 13px; font-weight: bold; padding: 8px; background: #fff3cd; border-radius: 4px;">STATUS: PIUTANG</div>
        <?php endif; ?>
        
        <div style="text-align: center; border-top: 2px dashed #333; border-bottom: 2px dashed #333; padding: 8px 0; margin: 8px 0;">
            <div style="font-size: 12px; margin-bottom: 4px;"><?php echo $settings['footer_struk'] ?? 'Terima Kasih'; ?></div>
        </div>
        
        <div style="text-align: center; font-size: 10px; margin-top: 6px; color: #666;">
            No. Struk: <?php echo $sale['receipt_number'] ?? ''; ?>
        </div>
    </div>
    <?php
    echo ob_get_clean();
    exit;
}

// Fetch settings from database
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [
    'nama_toko' => 'PJB PUSAT JAJANAN BOGOR',
    'alamat_toko' => 'Jl. Veteran III Tapos Citapen . jembatan citapen',
    'no_tlp_toko' => '',
    'footer_struk' => 'Terima Kasih Atas Kunjungannya'
];

// Set default printer settings (from pengaturan table)
$nama_printer_penjualan = $settings['nama_printer_penjualan'] ?? '';
$ukuran_kertas_penjualan = $settings['printer_penjualan'] ?? '58';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penjualan - POS Toko Beras</title>
    <link rel="icon" type="image/svg+xml" href="../../assets/images/favicon.svg">
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/vendor/jquery-ui/jquery-ui.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <style>
        /* Reset & Base Styles */
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f7fa;
            overflow-x: hidden;
        }

        /* Top Navbar Styling */
        .top-navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }

        .top-navbar h2 {
            margin: 0;
            font-size: 24px;
            font-weight: 700;
        }

        .top-info {
            font-size: 14px;
            font-weight: 500;
        }

        /* Transaction Content Styles */
        .transaction-content {
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Search Input Group */
        .input-barang {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            align-items: stretch;
        }

        .input-barang input {
            flex: 1;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.3s ease;
        }

        .input-barang input:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        .input-barang button {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-size: 15px;
            min-width: 100px;
        }

        .input-barang button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }

        .input-barang .danger {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
        }

        .input-barang .danger:hover {
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.4);
        }

        /* Satuan Selection Modal */
        .satuan-option-btn {
            pointer-events: auto;
            position: relative;
            z-index: 1;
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

        /* Table Styles */
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        th, td {
            padding: 15px 12px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }

        th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-weight: 600;
            color: white;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tbody tr {
            transition: background-color 0.2s ease;
        }

        tbody tr:hover {
            background-color: #f8f9fa;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        td {
            color: #495057;
            font-size: 14px;
        }

        /* Action Buttons in Table */
        td button {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 13px;
            font-weight: 500;
        }

        td button.btn-danger {
            background: #dc3545;
            color: white;
        }

        td button.btn-danger:hover {
            background: #c82333;
            transform: scale(1.05);
        }

        /* Footer Styles */
        .footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: white;
            padding: 20px 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-top: 20px;
        }

        .footer > div {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .footer > div span {
            font-size: 16px;
            color: #495057;
            font-weight: 500;
        }

        .footer-amount {
            font-weight: 700;
            color: #667eea;
            font-size: 18px;
        }

        .footer .bayar {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            padding: 15px 40px;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 16px;
            min-width: 150px;
        }

        .footer .bayar:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.4);
        }

        .footer .bayar:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
        }

        /* Cart Scroll Container */
        .cart-scroll-container {
            max-height: 400px;
            overflow-y: auto;
            margin-bottom: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .cart-scroll-container table {
            margin-bottom: 0;
        }

        /* Sticky Header */
        .cart-scroll-container thead {
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .cart-scroll-container th {
            position: sticky;
            top: 0;
            z-index: 10;
        }

        /* Scrollbar styling */
        .cart-scroll-container::-webkit-scrollbar {
            width: 8px;
        }

        .cart-scroll-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .cart-scroll-container::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 10px;
        }

        .cart-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #764ba2;
        }
        @media print {
            .sidebar, .main-content, #paymentModal, .navbar, .top-navbar {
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

        /* Responsive Design */
        @media (max-width: 768px) {
            .transaction-content {
                padding: 15px;
            }

            .top-navbar {
                padding: 15px;
            }

            .top-navbar h2 {
                font-size: 20px;
            }

            .input-barang {
                flex-wrap: wrap;
            }

            .input-barang input {
                width: 100%;
            }

            .input-barang button {
                flex: 1;
            }

            table {
                font-size: 12px;
            }

            th, td {
                padding: 10px 8px;
            }

            .footer {
                flex-direction: column;
                gap: 15px;
            }

            .footer .bayar {
                width: 100%;
            }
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

            <!-- Cart Scroll Container -->
            <div class="cart-scroll-container">
                <table>
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Barang</th>
                            <th>Harga</th>
                            <th>Jumlah</th>
                            <th>Satuan</th>
                            <th>Diskon</th>
                            <th>Subtotal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="cart">
                    </tbody>
                </table>
            </div>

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
                                <label class="form-label">Metode Pembayaran</label>
                                <select class="form-select" id="paymentMethod" onchange="handlePaymentMethodChange()">
                                    <option value="cash">Tunai</option>
                                    <option value="transfer">Transfer</option>
                                    <option value="debit">Debit</option>
                                    <option value="credit">Kredit</option>
                                    <option value="piutang">Piutang</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Nama Customer <span id="customerRequired" style="color: red; display: none;">*</span>
                                    <small class="text-muted ms-2">Tekan P: pilih customer</small>
                                </label>
                                <input type="text" class="form-control" id="modalCustomerName" placeholder="Ketik nama customer atau pilih dari database">
                                <small class="form-text text-muted">
                                    <i class="fas fa-info-circle"></i> Ketik untuk mencari customer dari database atau input nama baru
                                </small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Total Pembayaran</label>
                                <input type="text" class="form-control form-control-lg" id="modalTotalAmount" readonly style="font-weight: bold; font-size: 20px; background-color: #f0f0f0;">
                            </div>
                            <div id="jumlahBayarContainer" class="mb-3">
                                <label class="form-label">Jumlah Bayar
                                    <small class="text-muted ms-2">Tekan END: input pembayaran</small>
                                </label>
                                <input type="number" class="form-control form-control-lg" id="modalPaymentAmount" placeholder="0" min="0" step="1000" style="font-size: 18px;">
                            </div>
                            <div class="mb-3 p-3" style="background-color: #f8f9fa; border-radius: 8px;">
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Total:</span>
                                    <span id="modalDisplayTotal" style="font-weight: bold;">Rp 0</span>
                                </div>
                                <div id="changeContainer" class="d-flex justify-content-between" style="border-top: 1px solid #ddd; padding-top: 10px;">
                                    <span style="font-size: 18px; font-weight: bold;">Kembalian:</span>
                                    <span id="modalChange" style="font-size: 20px; font-weight: bold; color: #28a745;">Rp 0</span>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="button" class="btn btn-primary" id="paymentSubmitBtn" onclick="submitPayment()">Selesai & Print</button>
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
                <input type="hidden" name="payment_method" id="paymentMethodInput">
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

            <!-- Satuan Selection Modal -->
            <div class="modal fade" id="satuanSelectionModal" tabindex="-1" aria-labelledby="satuanSelectionLabel">
                <div class="modal-dialog modal-sm">
                    <div class="modal-content">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title" id="satuanSelectionLabel">
                                <i class="fas fa-ruler"></i> Pilih Satuan & Harga
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div id="satuanOptions" style="display: flex; flex-direction: column; gap: 10px;">
                            </div>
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

            <!-- Success Transaction Modal -->
            <div class="modal fade" id="successTransactionModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content" style="border-radius: 15px; border: 3px solid #28a745;">
                        <div class="modal-header" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%); border-radius: 12px 12px 0 0;">
                            <h5 class="modal-title text-white">
                                <i class="fas fa-check-circle me-2"></i> Transaksi Berhasil!
                            </h5>
                        </div>
                        <div class="modal-body text-center py-4">
                            <div class="mb-3">
                                <i class="fas fa-check-circle" style="font-size: 64px; color: #28a745;"></i>
                            </div>
                            <h5 class="mb-3" style="color: #28a745; font-weight: bold;">Pembayaran Sukses</h5>
                            <div id="changeDisplayContainer" style="display: none;">
                                <div class="p-3 mb-3" style="background: #f8f9fa; border-radius: 10px; border: 2px dashed #28a745;">
                                    <div class="text-muted mb-1" style="font-size: 14px;">Kembalian</div>
                                    <div id="changeDisplayAmount" style="font-size: 28px; font-weight: bold; color: #28a745;">Rp 0</div>
                                </div>
                            </div>
                            <div class="text-muted" style="font-size: 13px;">
                                <i class="fas fa-receipt me-1"></i> Struk: <span id="receiptNumberDisplay">-</span>
                            </div>
                            <div class="text-muted" style="font-size: 12px; margin-top: 12px;">
                                <i class="fas fa-print me-2"></i><span id="printStatusText">Sedang mencetak struk...</span>
                            </div>
                            <div class="text-muted" style="font-size: 11px; margin-top: 8px;">
                                <small>Tekan <kbd>Enter</kbd> atau <kbd>ESC</kbd> untuk transaksi baru</small>
                            </div>
                        </div>
                        <div class="modal-footer justify-content-center" style="border-top: none; padding-bottom: 20px;">
                            <button type="button" class="btn btn-success" onclick="continueNewTransaction()" style="border-radius: 8px; padding: 10px 20px; min-width: 120px;">
                                <i class="fas fa-shopping-cart me-2"></i> Transaksi Baru
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Preview Receipt Modal -->
            <div class="modal fade" id="previewReceiptModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
                    <div class="modal-content" style="border-radius: 15px;">
                        <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 12px 12px 0 0;">
                            <h5 class="modal-title text-white">
                                <i class="fas fa-receipt me-2"></i> Preview Struk
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body p-0" style="max-height: 70vh; overflow-y: auto; background: #f8f9fa;">
                            <div id="previewReceiptContent" style="padding: 20px; background: white; margin: 15px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                                <!-- Receipt content will be loaded here -->
                            </div>
                        </div>
                        <div class="modal-footer justify-content-center" style="border-top: 2px solid #e9ecef; padding: 15px;">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" style="border-radius: 8px; padding: 10px 24px;">
                                <i class="fas fa-times me-2"></i> Tutup
                            </button>
                            <button type="button" class="btn btn-primary" onclick="printReceiptFromModal()" style="border-radius: 8px; padding: 10px 24px;">
                                <i class="fas fa-print me-2"></i> Print Struk
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (isset($_SESSION['last_sale'])): 
        // Use global printer settings
        $ukuran_kertas = $ukuran_kertas_penjualan;
        $nama_printer = $nama_printer_penjualan;
    ?>
    <!-- Hidden receipt for direct printing -->
    <div id="receipt" style="display: none;">
        <div style="width: <?php echo $ukuran_kertas; ?>mm; font-family: 'Courier New', monospace; font-size: 11px; line-height: 1.4;">
            <!-- Header Toko -->
            <div style="text-align: center; margin-bottom: 8px;">
                <div style="font-weight: bold; margin-bottom: 4px; font-size: 12px;"><?php echo strtoupper($settings['nama_toko']); ?></div>
                <?php if (!empty($settings['alamat_toko'])): ?>
                    <div style="font-size: 10px;">
                    <?php 
                    $alamat_lines = explode("\n", $settings['alamat_toko']);
                    foreach ($alamat_lines as $line): 
                        if (trim($line) !== ''):
                    ?>
                        <?php echo trim($line); ?><br>
                    <?php 
                        endif;
                    endforeach; 
                    ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($settings['no_tlp_toko'])): ?>
                    <div style="font-size: 10px; margin-top: 2px;"><?php echo $settings['no_tlp_toko']; ?></div>
                <?php endif; ?>
            </div>
            
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <div style="font-size: 10px; margin-bottom: 4px;">
                <div><?php echo date('d/m/Y H:i:s', strtotime($_SESSION['last_sale']['date'])); ?></div>
                <div>Kasir: <?php echo $_SESSION['username']; ?></div>
                <div>Customer: <?php echo htmlspecialchars($_SESSION['last_sale']['customer_name'] ?? 'Umum'); ?></div>
                <?php if (isset($_SESSION['last_sale']['payment_method']) && $_SESSION['last_sale']['payment_method'] !== 'cash'): ?>
                <div>Status: <?php echo strtolower($_SESSION['last_sale']['payment_method']); ?></div>
                <?php endif; ?>
            </div>
            
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <?php if (isset($_SESSION['last_sale']['items'])): ?>
                <?php foreach ($_SESSION['last_sale']['items'] as $item): ?>
                    <div style="margin-bottom: 5px;">
                        <div style="font-weight: bold; margin-bottom: 2px;"><?php 
                            echo strtoupper($item['name']);
                            if (!empty($item['satuan'])) {
                                echo ' (' . strtolower(htmlspecialchars($item['satuan'])) . ')';
                            }
                        ?></div>
                        <div style="display: flex; justify-content: space-between; font-size: 10px;">
                            <span><?php echo $item['quantity']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></span>
                            <span>Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <?php
                $total_raw = $_SESSION['last_sale']['total_raw'] ?? $_SESSION['last_sale']['total'];
                $rounding_amount = $_SESSION['last_sale']['rounding_amount'] ?? 0;
                $total_final = $_SESSION['last_sale']['total'] ?? $total_raw;
            ?>
            <div style="display: flex; justify-content: space-between; margin-bottom: 2px; font-size: 11px; font-weight: bold;">
                <span>TOTAL</span>
                <span>Rp <?php echo number_format($total_raw, 0, ',', '.'); ?></span>
            </div>
            <?php if ($rounding_amount > 0): ?>
            <div style="display: flex; justify-content: space-between; margin-bottom: 2px; font-size: 10px;">
                <span>Pembulatan</span>
                <span>Rp <?php echo number_format($rounding_amount, 0, ',', '.'); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 4px; font-size: 11px; font-weight: bold;">
                <span>Total Akhir</span>
                <span>Rp <?php echo number_format($total_final, 0, ',', '.'); ?></span>
            </div>
            <?php endif; ?>
            
            <?php $payment_method = $_SESSION['last_sale']['payment_method'] ?? 'cash'; ?>
            <?php if ($payment_method === 'cash'): ?>
            <div style="display: flex; justify-content: space-between; margin-bottom: 2px; font-size: 10px;">
                <span>Bayar</span>
                <span>Rp <?php echo number_format($_SESSION['last_sale']['payment'] ?? 0, 0, ',', '.'); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 4px; font-size: 10px;">
                <span>Kembali</span>
                <span>Rp <?php echo number_format($_SESSION['last_sale']['change'] ?? 0, 0, ',', '.'); ?></span>
            </div>
            <?php else: ?>
            <div style="text-align: center; margin-bottom: 4px; font-size: 11px; font-weight: bold;">PIUTANG</div>
            <?php endif; ?>
            
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <div style="text-align: center; font-size: 10px; margin-bottom: 4px;">
                <div><?php echo $settings['footer_struk'] ?? 'Terima Kasih'; ?></div>
            </div>
            
            <div style="text-align: center; font-size: 9px; margin-top: 4px;">
                No. Struk: <?php echo $_SESSION['last_sale']['receipt_number'] ?? ''; ?>
            </div>
        </div>
    </div>
    
    <script>
        window.PRINTER_CONFIG = {
            printerName: <?php echo json_encode($nama_printer_penjualan); ?>,
            paperSize: <?php echo json_encode($ukuran_kertas_penjualan); ?>
        };
        
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('autoprint') === '1') {
                setTimeout(function() {
                    printDirectReceipt();
                }, 300);
            } else if (urlParams.get('preview') === '1') {
                setTimeout(function() {
                    previewReceipt();
                }, 300);
            }
        });
        
        function printDirectReceipt() {
            const receiptContent = document.getElementById('receipt');
            if (!receiptContent) {
                window.location.href = 'sales.php';
                return;
            }
            
            const htmlContent = receiptContent.innerHTML;
            const printerName = window.PRINTER_CONFIG.printerName;
            
            if (typeof qz !== 'undefined' && qz.websocket) {
                qz.websocket.connect()
                    .then(function() {
                        return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
                    })
                    .then(function(printer) {
                        const config = qz.configs.create(printer, { scaleContent: false });
                        const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                        return qz.print(config, data);
                    })
                    .then(function() {
                        window.location.href = 'sales.php';
                    })
                    .catch(function(err) {
                        console.warn('QZ Tray failed, using browser print:', err);
                        fallbackBrowserPrint(htmlContent);
                    });
                return;
            }
            
            fallbackBrowserPrint(htmlContent);
        }
        
        function previewReceipt() {
            const receiptContent = document.getElementById('receipt');
            if (!receiptContent) {
                window.location.href = 'sales.php';
                return;
            }
            
            const htmlContent = receiptContent.innerHTML;
            const printWindow = window.open('', '', 'height=600,width=400');
            printWindow.document.write('<html><head><title>Preview Struk</title>');
            printWindow.document.write('<style>');
            printWindow.document.write('body { margin: 0; padding: 10px; font-family: "Courier New", monospace; background: #f5f5f5; }');
            printWindow.document.write('.receipt-container { background: white; padding: 10px; margin: 0 auto; box-shadow: 0 0 10px rgba(0,0,0,0.1); }');
            printWindow.document.write('.print-btn { position: fixed; top: 10px; right: 10px; padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; }');
            printWindow.document.write('.print-btn:hover { background: #218838; }');
            printWindow.document.write('@media print { .print-btn { display: none; } body { background: white; padding: 0; } .receipt-container { box-shadow: none; } }');
            printWindow.document.write('</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write('<button class="print-btn" onclick="window.print()"><i class="fas fa-print"></i> Print</button>');
            printWindow.document.write('<div class="receipt-container">');
            printWindow.document.write(htmlContent);
            printWindow.document.write('</div>');
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            
            // Redirect back to sales after preview window is closed
            setTimeout(() => {
                window.location.href = 'sales.php';
            }, 1000);
        }
        
        function fallbackBrowserPrint(htmlContent) {
            const printWindow = window.open('', '', 'height=600,width=400');
            printWindow.document.write('<html><head><title>Print Receipt</title>');
            printWindow.document.write('<style>body { margin: 0; padding: 5px; font-family: "Courier New", monospace; }</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write(htmlContent);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.print();
            setTimeout(function() {
                printWindow.close();
                window.location.href = 'sales.php';
            }, 500);
        }
    </script>
    <?php endif; ?>
    
    <?php 
    // Clear last sale session after page load
    if (isset($_SESSION['last_sale'])) {
        unset($_SESSION['last_sale']); 
    }
    ?>
    
    <script src="../../assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="../../assets/vendor/jquery-ui/jquery-ui.min.js"></script>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    
    <!-- QZ Tray Dependencies (REQUIRED before qz-tray.js) - LOCAL FILES (OFFLINE) -->
    <?php if (file_exists(__DIR__ . '/../../assets/vendor/qz-tray/qz-tray.js')): ?>
        <!-- RSVP.js untuk Promises (LOCAL) -->
        <script src="../../assets/vendor/qz-tray/rsvp.min.js"></script>
        <!-- Sha256 untuk signing (LOCAL) -->
        <script src="../../assets/vendor/qz-tray/sha256.min.js"></script>
        <!-- QZ Tray library -->
        <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
        <!-- QZ Tray Checker (auto-detect & notify) -->
        <script src="../../assets/js/qz-tray-checker.js"></script>
    <?php endif; ?>
    
    <!-- Common JS -->
    <script src="../../assets/js/common.js"></script>

    <script>
        const LOW_STOCK_THRESHOLD = <?php echo isset($_SESSION['low_stock_threshold']) ? intval($_SESSION['low_stock_threshold']) : 5; ?>;
        const STORAGE_KEY = 'pos_sales_cart';
        let cart = [];
        let dataBarang = [];
        let lastSelectedItem = null;
        let suppressEnter = false;
        let pendingCartItem = null;  // For multi-satuan selection

        // LocalStorage functions
        function saveCartToStorage() {
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
            } catch (e) {
                console.warn('Failed to save cart to localStorage:', e);
            }
        }

        function loadCartFromStorage() {
            try {
                const saved = localStorage.getItem(STORAGE_KEY);
                if (saved) {
                    cart = JSON.parse(saved);
                    renderCart();
                    return true;
                }
            } catch (e) {
                console.warn('Failed to load cart from localStorage:', e);
                localStorage.removeItem(STORAGE_KEY);
            }
            return false;
        }

        function clearCartStorage() {
            try {
                localStorage.removeItem(STORAGE_KEY);
            } catch (e) {
                console.warn('Failed to clear cart storage:', e);
            }
        }

        // Load products from database
        $(document).ready(function() {
            // Load cart from localStorage
            loadCartFromStorage();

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
            const modalChange = document.getElementById('modalChange');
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
            console.log('Setting up autocomplete, dataBarang length:', dataBarang.length);
            
            if ($("#product_search").hasClass("ui-autocomplete-input")) {
                $("#product_search").autocomplete("destroy");
            }
            
            $("#product_search").autocomplete({
                source: function(request, response) {
                    console.log('Autocomplete source called, term:', request.term);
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
                    console.log('Autocomplete results:', results.length, 'items found');
                    response(results);
                },
                select: function(event, ui) {
                    event.preventDefault();
                    lastSelectedItem = ui.item;
                    $("#product_search").val(ui.item.name);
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
                    $("#product_search").val(ui.item.name);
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
                minLength: 1,
                select: function(event, ui) {
                    $(this).val(ui.item.value);
                    return false;
                }
            });
            
            // Tambahkan event untuk insert customer baru jika tidak ditemukan
            $("#modalCustomerName").on('blur', function() {
                const customerName = $(this).val().trim();
                if (customerName && customerName.length >= 3) {
                    // Cek apakah customer sudah ada di autocomplete list
                    $.ajax({
                        url: "get_customers.php",
                        dataType: "json",
                        data: { term: customerName, check_exact: 1 },
                        success: function(data) {
                            if (data.length === 0) {
                                // Customer tidak ditemukan, dan akan di-insert saat submit
                                console.log('Customer baru akan dibuat: ' + customerName);
                            }
                        }
                    });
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
            // Note: Item akan ditambahkan sebagai item baru jika satuan berbeda
            // Pencarian hanya untuk update quantity pada item yang sama (sama kode dan sama satuan)
            let item = null;
            const proposedQty = 1; // Selalu mulai dari 1 untuk item baru

            // Check if product has multiple satuan/price options
            const satuanList = barang.satuan_list || [];
            if (satuanList.length > 1) {
                // Show satuan selection modal
                pendingCartItem = {
                    kode: barang.kode,
                    nama: barang.nama,
                    qty: proposedQty,
                    stok: stokTersedia,
                    isUpdate: false,
                    satuanList: satuanList,
                    diskon: 0,
                    harga_beli: parseInt(barang.harga_beli ?? 0)

                };
                showSatuanSelectionModal(satuanList);
                lastSelectedItem = null;
                inputEl.value = "";
                return;
            }

            // Single satuan - add directly
            const defaultSatuan = barang.default_satuan || (satuanList[0] || {});
            const konversi = parseInt(defaultSatuan.konversi || 1);
            const effective_stok = Math.floor(stokTersedia / konversi);
            const harga_satuan = parseInt(defaultSatuan.satuan_harga || barang.harga_jual);
            const harga_beli = parseInt(barang.harga_beli || 0);

            if (proposedQty > effective_stok) {
                alert("Stok tidak mencukupi dalam satuan " + (defaultSatuan.nama_satuan || 'pcs') + "!\n\nStok tersedia: " + effective_stok + " " + (defaultSatuan.nama_satuan || 'pcs'));
                return;
            }

            if (harga_satuan < (harga_beli * konversi)) {
                alert("⚠️ Harga jual tidak boleh lebih kecil dari harga beli!\n\nHarga Beli: Rp " + harga_beli.toLocaleString('id-ID') + "\nHarga Satuan: Rp " + harga_satuan.toLocaleString('id-ID'));
                return;
            }

            cart.push({
                    kode: barang.kode,
                    nama: barang.nama,
                    harga: harga_satuan,
                    qty: 1,
                    diskon: 0,
                    satuan: defaultSatuan.nama_satuan || '',
                    ps_id: defaultSatuan.ps_id,
                    stok: stokTersedia,
                    konversi: konversi,
                    harga_beli: harga_beli
                });

            renderCart();
            saveCartToStorage();
            lastSelectedItem = null;
            inputEl.value = "";
            inputEl.focus();
        }

        function showSatuanSelectionModal(satuanList) {
            const optionsDiv = document.getElementById('satuanOptions');
            optionsDiv.innerHTML = '';
            
            satuanList.forEach((satuan, index) => {
                const satuanName = satuan.nama_satuan || 'Satuan';
                const harga = parseInt(satuan.satuan_harga || 0);
                const konversi = parseInt(satuan.konversi || 1);
                const formattedHarga = harga.toLocaleString('id-ID');
                
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn w-100 satuan-option-btn';
                btn.style.cssText = 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: all 0.3s ease; text-align: left;';
                btn.innerHTML = `<div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                    <span>${satuanName}</span>
                    <span style="font-size: 12px; opacity: 0.9;">@${konversi}</span>
                    <span style="font-size: 14px; font-weight: 700;">Rp ${formattedHarga}</span>
                </div>`;
                
                btn.onmouseover = function() {
                    this.style.transform = 'translateY(-2px)';
                    this.style.boxShadow = '0 4px 12px rgba(102, 126, 234, 0.4)';
                };
                btn.onmouseout = function() {
                    this.style.transform = 'none';
                    this.style.boxShadow = 'none';
                };
                
                btn.addEventListener('click', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    selectSatuan(satuan);
                });
                
                optionsDiv.appendChild(btn);
            });
            
            const modal = new bootstrap.Modal(document.getElementById('satuanSelectionModal'));
            modal.show();
        }

        function selectSatuan(satuan) {
            if (!pendingCartItem) return;
            
            const barang = dataBarang.find(b => b.kode === pendingCartItem.kode);
            const harga_satuan = parseInt(satuan.satuan_harga || barang.harga_jual);
            const harga_beli = parseInt(barang.harga_beli || 0);
            const konversi = parseInt(satuan.konversi || 1);
            
            // Validate price >= harga_beli * konversi
            const min_harga_satuan = harga_beli * konversi;
            if (harga_satuan < min_harga_satuan) {
                alert("⚠️ Harga jual tidak boleh lebih kecil dari harga beli!\n\nHarga Beli: Rp " + harga_beli.toLocaleString('id-ID') + "\nHarga Minimum: Rp " + min_harga_satuan.toLocaleString('id-ID'));
                return;
            }
            
            // Validate stock with konversi
            const effective_stok = Math.floor(pendingCartItem.stok / konversi);
            if (pendingCartItem.qty > effective_stok) {
                alert("Stok tidak mencukupi dalam satuan " + satuan.nama_satuan + "!\n\nStok tersedia: " + effective_stok + " " + satuan.nama_satuan);
                return;
            }
            
            if (pendingCartItem.cartIndex !== undefined) {
                // Update existing item by index (ketika mengedit satuan item yang sudah ada di cart)
                if (cart[pendingCartItem.cartIndex]) {
                    cart[pendingCartItem.cartIndex].harga = harga_satuan;
                    cart[pendingCartItem.cartIndex].satuan = satuan.nama_satuan || '';
                    cart[pendingCartItem.cartIndex].ps_id = satuan.ps_id;
                    cart[pendingCartItem.cartIndex].konversi = konversi;
                    cart[pendingCartItem.cartIndex].harga_beli = harga_beli;
                }
            } else {
                // Add new item (setiap satuan dianggap item baru)
                // Validate price >= harga_beli * konversi
                const min_harga_satuan = harga_beli * konversi;
                
                if (harga_satuan < min_harga_satuan) {
                    alert("⚠️ Harga jual tidak boleh lebih kecil dari harga beli!\n\nHarga Beli: Rp " + harga_beli.toLocaleString('id-ID') + "\nHarga Minimum: Rp " + min_harga_satuan.toLocaleString('id-ID'));
                    return;
                }
                
                // Validate stock with konversi
                const effective_stok = Math.floor(pendingCartItem.stok / konversi);
                
                if (1 > effective_stok) {
                    alert("Stok tidak mencukupi dalam satuan " + satuan.nama_satuan + "!\n\nStok tersedia: " + effective_stok + " " + satuan.nama_satuan);
                    return;
                }
                
                cart.push({
                    kode: pendingCartItem.kode,
                    nama: pendingCartItem.nama,
                    harga: harga_satuan,
                    qty: 1,
                    diskon: 0,
                    satuan: satuan.nama_satuan || '',
                    ps_id: satuan.ps_id,
                    stok: pendingCartItem.stok,
                    konversi: konversi,
                    harga_beli: harga_beli
                });
            }
            
            renderCart();
            saveCartToStorage();
            
            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('satuanSelectionModal'));
            modal.hide();
            
            // Clear pending item
            pendingCartItem = null;
            
            // Focus search and clear
            const inputEl = document.getElementById("product_search");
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
                
                // Calculate effective stock for display
                const konversi = item.konversi || 1;
                const effective_stok = Math.floor((item.stok || 0) / konversi);
                let remaining = effective_stok - item.qty;
                let lowStockBadge = "";
                if (remaining <= LOW_STOCK_THRESHOLD) {
                    lowStockBadge = `<span style="color:#dc3545; font-size:12px; margin-left:6px;">Sisa: ${remaining}</span>`;
                }
                
                // Price validation badge
                const harga_beli = item.harga_beli || 0;
                const min_harga_satuan = harga_beli * konversi;
                const priceWarning = (item.harga < min_harga_satuan) 
                    ? `<span style="color:#dc3545; font-size:11px; margin-left:6px; font-weight:600;">⚠️ Harga < Modal</span>`
                    : '';

                const barang = dataBarang.find(b => b.kode === item.kode);
                const hasSatuanList = barang && barang.satuan_list && barang.satuan_list.length > 1;
                const satuanDisplay = hasSatuanList 
                    ? `<span onclick="editItemSatuan(${index})" style="cursor: pointer; color: #667eea; font-weight: 600; text-decoration: underline;">${item.satuan || 'pcs'}</span>`
                    : `<span>${item.satuan || 'pcs'}</span>`;

                tbody.innerHTML += `
                    <tr>
                        <td>${item.kode}</td>
                        <td>${item.nama} ${lowStockBadge} ${priceWarning}</td>
                        <td>Rp ${item.harga.toLocaleString('id-ID')}</td>
                        <td>
                            <input type="number" id="qty-${index}" value="${item.qty}" min="1" max="${effective_stok || 999}" 
                                style="width: 70px; text-align: center; padding: 6px; border: 2px solid #e9ecef; border-radius: 6px; font-weight: 600; font-size: 14px;"
                                onchange="updateQtyFromInput(${index})"
                                onkeypress="handleQtyKeypress(event, ${index})">
                        </td>
                        <td>${satuanDisplay}</td>
                        <td>Rp ${item.diskon.toLocaleString('id-ID')}</td>
                        <td>Rp ${sub.toLocaleString('id-ID')}</td>
                        <td><button onclick="removeItem(${index})" class="btn-delete" style="padding: 6px 12px; background: #dc3545; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 500;">Hapus</button></td>
                    </tr>
                `;
            });

            document.getElementById("subtotal").innerText = "Rp " + subtotal.toLocaleString('id-ID');
            document.getElementById("total").innerText = "Rp " + subtotal.toLocaleString('id-ID');
        }

        function editItemSatuan(index) {
            if (!cart[index]) return;
            
            const item = cart[index];
            const barang = dataBarang.find(b => b.kode === item.kode);
            
            if (!barang || !barang.satuan_list || barang.satuan_list.length <= 1) {
                alert('Produk tidak memiliki pilihan satuan lain');
                return;
            }
            
            pendingCartItem = {
                kode: item.kode,
                nama: item.nama,
                qty: item.qty,
                stok: item.stok,
                isUpdate: true,
                cartIndex: index,
                satuanList: barang.satuan_list,
                diskon: item.diskon
            };
            
            showSatuanSelectionModal(barang.satuan_list);
        }
        
        function updateQtyFromInput(index) {
            if (!cart[index]) return;
            const input = document.getElementById(`qty-${index}`);
            let value = parseInt(input.value) || 0;
            const item = cart[index];
            const stok = parseInt(item.stok ?? 0);
            const konversi = parseInt(item.konversi ?? 1);
            const effective_stok = Math.floor(stok / konversi);

            if (value <= 0) { value = 1; }
            if (effective_stok && value > effective_stok) {
                alert("Stok tidak mencukupi dalam satuan " + item.satuan + "!\n\nStok tersedia: " + effective_stok + " " + item.satuan);
                value = effective_stok;
            }
            
            // Re-validate price
            const barang = dataBarang.find(b => b.kode === item.kode);
            if (barang) {
                const harga_beli = parseInt(item.harga_beli ?? barang.harga_beli ?? 0);
                const min_harga_satuan = harga_beli * konversi;
                if (item.harga < min_harga_satuan) {
                    alert("⚠️ Harga jual tidak boleh lebih kecil dari harga beli!\n\nHarga Beli: Rp " + harga_beli.toLocaleString('id-ID') + "\nHarga Minimum: Rp " + min_harga_satuan.toLocaleString('id-ID'));
                }
            }
            
            cart[index].qty = value;
            renderCart();
            saveCartToStorage();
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
                saveCartToStorage();
            }
        }

        function handlePaymentMethodChange() {
            const method = document.getElementById('paymentMethod').value;
            const customerRequired = document.getElementById('customerRequired');
            const jumlahBayarContainer = document.getElementById('jumlahBayarContainer');
            const changeContainer = document.getElementById('changeContainer');
            const paymentAmountInput = document.getElementById('modalPaymentAmount');
            const total = calculateTotal();
            
            if (method === 'piutang') {
                // Untuk piutang, nama customer wajib
                customerRequired.style.display = 'inline';
                // Sembunyikan kolom jumlah bayar dan kembalian
                jumlahBayarContainer.style.display = 'none';
                changeContainer.style.display = 'none';
                // Set default payment ke 0
                paymentAmountInput.value = 0;
            } else {
                // Untuk payment method lain, nama customer tidak wajib
                customerRequired.style.display = 'none';
                // Tampilkan kolom jumlah bayar dan kembalian
                jumlahBayarContainer.style.display = 'block';
                changeContainer.style.display = 'flex';
                // Set default payment ke total
                paymentAmountInput.value = '';
                if (modalChange) {
                    modalChange.innerText = 'Rp 0';
                    modalChange.style.color = '#28a745';
                }
            }
        }

        function clearCart() {
            if (confirm('Hapus semua item dari keranjang?')) {
                cart = [];
                renderCart();
                clearCartStorage();
            }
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
            document.getElementById('paymentMethod').value = 'cash'; // Default ke cash
            document.getElementById('modalPaymentAmount').value = '';
            document.getElementById('modalCustomerName').value = '';
            document.getElementById('modalChange').innerText = 'Rp 0';
            handlePaymentMethodChange(); // Update UI sesuai payment method
            setupCustomerAutocomplete();
            paymentModal.show();
        }

        function formatRupiah(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0 }).format(num);
        }

        function calculateTotal() {
            return cart.reduce((sum, item) => sum + (item.harga * item.qty), 0);
        }

        function validateCartBeforeSubmit() {
            for (const item of cart) {
                const barang = dataBarang.find(b => b.kode === item.kode);
                const stok = parseInt(item.stok ?? (barang ? barang.stok : 0) ?? 0);
                const konversi = parseInt(item.konversi ?? 1);
                const effective_stok = Math.floor(stok / konversi);
                const harga_beli = parseInt(item.harga_beli ?? (barang ? barang.harga_beli : 0) ?? 0);
                const min_harga_satuan = harga_beli * konversi;

                if (item.qty > effective_stok) {
                    alert("Stok tidak mencukupi dalam satuan " + (item.satuan || 'pcs') + "!\n\nStok tersedia: " + effective_stok + " " + (item.satuan || 'pcs'));
                    return false;
                }

                if (item.harga < min_harga_satuan) {
                    alert("⚠️ Harga jual tidak boleh lebih kecil dari harga beli!\n\nProduk: " + item.nama + "\nHarga Beli: Rp " + harga_beli.toLocaleString('id-ID') + "\nHarga Minimum: Rp " + min_harga_satuan.toLocaleString('id-ID'));
                    return false;
                }
            }
            return true;
        }

        function submitPayment() {
            let total = calculateTotal();
            let paymentMethod = document.getElementById('paymentMethod').value;
            let paymentAmount = parseInt(document.getElementById('modalPaymentAmount').value) || 0;
            let customerName = document.getElementById('modalCustomerName').value.trim();
            
            // Validasi untuk metode piutang
            if (paymentMethod === 'piutang') {
                if (!customerName || customerName.length < 3) {
                    alert("Nama pelanggan wajib diisi untuk metode pembayaran Piutang!");
                    return;
                }
                paymentAmount = 0; // Untuk piutang, tidak ada pembayaran cash
            } else {
                // Validasi untuk metode pembayaran lain
                if (paymentAmount === 0) {
                    alert("Silakan masukkan jumlah pembayaran!");
                    return;
                }
                if (paymentAmount < total) {
                    alert("Pembayaran tidak cukup! Kurang Rp " + formatRupiah(total - paymentAmount));
                    return;
                }
            }

            if (!validateCartBeforeSubmit()) {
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
                        name: item.nama,
                        price: item.harga,
                        satuan: item.satuan,
                        ps_id: item.ps_id,
                        konversi: item.konversi || 1,
                        harga_beli: item.harga_beli || 0,
                        diskon: item.diskon || 0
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
            document.getElementById('changeInput').value = paymentMethod === 'piutang' ? 0 : (paymentAmount - total);
            document.getElementById('paymentMethodInput').value = paymentMethod;
            
            // Submit form via AJAX to handle JSON responses
            let formData = new FormData(document.getElementById('paymentForm'));
            
            fetch('process_sale.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success === true) {
                    // Success - clear cart completely (array + storage + display)
                    cart = []; // Clear cart array
                    clearCartStorage(); // Clear localStorage
                    renderCart(); // Update display to show empty cart
                    
                    console.log('Transaction success data:', data); // Debug
                    
                    // Update modal content
                    document.getElementById('receiptNumberDisplay').innerText = data.receipt_number || '-';
                    
                    // Show/hide change display based on payment method
                    const changeContainer = document.getElementById('changeDisplayContainer');
                    const changeAmount = document.getElementById('changeDisplayAmount');
                    
                    console.log('Payment method:', data.payment_method, 'Change:', data.change); // Debug
                    
                    if (data.payment_method === 'cash' && data.change > 0) {
                        changeAmount.innerText = 'Rp ' + formatRupiah(data.change);
                        changeContainer.style.display = 'block';
                    } else {
                        changeContainer.style.display = 'none';
                    }
                    
                    // Show success modal
                    let successModal = new bootstrap.Modal(document.getElementById('successTransactionModal'));
                    const successModalEl = document.getElementById('successTransactionModal');
                    
                    // Auto-trigger print saat modal ditampilkan (tapi jangan auto-close)
                    successModalEl.addEventListener('shown.bs.modal', function() {
                        console.log('Success modal shown, triggering auto-print');
                        // Delay sedikit untuk memastikan DOM sudah fully rendered
                        setTimeout(function() {
                            triggerPrintOnly();
                        }, 800);
                    }, { once: true });
                    
                    // Add Enter/ESC listener for closing modal
                    const modalKeyHandler = function(e) {
                        if (e.key === 'Enter' || e.key === 'Escape') {
                            continueNewTransaction();
                            successModalEl.removeEventListener('keydown', modalKeyHandler);
                        }
                    };
                    successModalEl.addEventListener('keydown', modalKeyHandler);
                    
                    successModal.show();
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

        function triggerPrintOnly() {
            // Print tanpa close modal dan redirect
            const receiptContent = document.getElementById('receipt');
            if (!receiptContent) {
                document.getElementById('printStatusText').innerText = 'Struk tidak ditemukan';
                return;
            }
            
            const htmlContent = receiptContent.innerHTML;
            const printerName = window.PRINTER_CONFIG.printerName;
            
            // Try QZ Tray first
            if (typeof qz !== 'undefined' && qz.websocket) {
                qz.websocket.connect()
                    .then(function() {
                        return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
                    })
                    .then(function(printer) {
                        const config = qz.configs.create(printer, { scaleContent: false });
                        const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                        return qz.print(config, data);
                    })
                    .then(function() {
                        // Print success - update status
                        document.getElementById('printStatusText').innerText = 'Struk berhasil dicetak!';
                        // Clear session without redirect
                        return fetch('sales.php?clear_session=1');
                    })
                    .catch(function(err) {
                        console.error('Print error:', err);
                        document.getElementById('printStatusText').innerText = 'Gagal mencetak: ' + err.message;
                    });
            } else {
                // QZ Tray not available
                console.warn('QZ Tray not available');
                document.getElementById('printStatusText').innerText = 'QZ Tray tidak tersedia';
            }
        }

        function continueNewTransaction() {
            // Close modal
            let successModal = bootstrap.Modal.getInstance(document.getElementById('successTransactionModal'));
            if (successModal) successModal.hide();
            
            // Clear session and redirect
            fetch('sales.php?clear_session=1').then(() => {
                window.location.href = 'sales.php';
            });
        }

        function continueNewTransactionOld() {
            // Close modal
            let successModal = bootstrap.Modal.getInstance(document.getElementById('successTransactionModal'));
            if (successModal) successModal.hide();
            
            // Auto print receipt directly using QZ Tray
            const receiptContent = document.getElementById('receipt');
            if (receiptContent) {
                const htmlContent = receiptContent.innerHTML;
                const printerName = window.PRINTER_CONFIG.printerName;
                
                // Try QZ Tray first
                if (typeof qz !== 'undefined' && qz.websocket) {
                    qz.websocket.connect()
                        .then(function() {
                            return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
                        })
                        .then(function(printer) {
                            const config = qz.configs.create(printer, { scaleContent: false });
                            const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                            return qz.print(config, data);
                        })
                        .then(function() {
                            // Backup old behavior - not used
                            return fetch('sales.php?clear_session=1');
                        })
                        .then(function() {
                            window.location.href = 'sales.php';
                        })
                        .catch(function(err) {
                            console.error('Print error:', err);
                            fetch('sales.php?clear_session=1').then(() => {
                                window.location.href = 'sales.php';
                            });
                        });
                } else {
                    console.warn('QZ Tray not available');
                    fetch('sales.php?clear_session=1').then(() => {
                        window.location.href = 'sales.php';
                    });
                }
            } else {
                window.location.href = 'sales.php';
            }
        }

        function previewLastTransaction() {
            // Close success modal
            let successModal = bootstrap.Modal.getInstance(document.getElementById('successTransactionModal'));
            if (successModal) successModal.hide();
            
            // Load receipt content to modal
            fetch('sales.php?get_receipt=1')
                .then(response => response.text())
                .then(html => {
                    document.getElementById('previewReceiptContent').innerHTML = html;
                    
                    // Show preview modal
                    let previewModal = new bootstrap.Modal(document.getElementById('previewReceiptModal'));
                    previewModal.show();
                })
                .catch(error => {
                    console.error('Error loading receipt:', error);
                    alert('Gagal memuat struk. Silakan coba lagi.');
                });
        }

        function printReceiptFromModal() {
            // Close modals first
            let previewModal = bootstrap.Modal.getInstance(document.getElementById('previewReceiptModal'));
            if (previewModal) previewModal.hide();
            
            let successModal = bootstrap.Modal.getInstance(document.getElementById('successTransactionModal'));
            if (successModal) successModal.hide();
            
            // Print the receipt content directly using QZ Tray
            const receiptContent = document.getElementById('receipt');
            if (!receiptContent) {
                alert('Struk tidak ditemukan!');
                fetch('sales.php?clear_session=1').then(() => {
                    window.location.href = 'sales.php';
                });
                return;
            }
            
            const htmlContent = receiptContent.innerHTML;
            const printerName = window.PRINTER_CONFIG.printerName;
            
            // Try QZ Tray first for direct print
            if (typeof qz !== 'undefined' && qz.websocket) {
                qz.websocket.connect()
                    .then(function() {
                        console.log('QZ Tray connected for sales receipt');
                        return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
                    })
                    .then(function(printer) {
                        console.log('Printing to:', printer);
                        const config = qz.configs.create(printer, { scaleContent: false });
                        const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                        return qz.print(config, data);
                    })
                    .then(function() {
                        console.log('Print successful via QZ Tray');
                        // Print success - clear session then redirect
                        return fetch('sales.php?clear_session=1');
                    })
                    .then(function() {
                        window.location.href = 'sales.php';
                    })
                    .catch(function(err) {
                        console.error('QZ Tray error, using fallback:', err);
                        // Fallback to browser print with user confirmation
                        if (confirm('QZ Tray tidak aktif.\n\nGunakan browser print dialog?\n\nTip: Jalankan QZ Tray untuk direct print otomatis.')) {
                            printSalesFallback(htmlContent);
                        } else {
                            // User declined print - just clear and redirect
                            fetch('sales.php?clear_session=1').then(() => {
                                window.location.href = 'sales.php';
                            });
                        }
                    });
            } else {
                // QZ Tray library not loaded - use fallback
                console.log('QZ Tray not available, using browser print');
                if (confirm('QZ Tray tidak tersedia.\n\nGunakan browser print dialog?')) {
                    printSalesFallback(htmlContent);
                } else {
                    fetch('sales.php?clear_session=1').then(() => {
                        window.location.href = 'sales.php';
                    });
                }
            }
        }
        
        /**
         * Fallback print function for sales receipt
         */
        function printSalesFallback(htmlContent) {
            const printWindow = window.open('', '', 'height=600,width=400');
            if (!printWindow) {
                alert('Popup diblokir. Mohon izinkan popup untuk mencetak.');
                fetch('sales.php?clear_session=1').then(() => {
                    window.location.href = 'sales.php';
                });
                return;
            }
            
            printWindow.document.write('<html><head><title>Struk Penjualan</title>');
            printWindow.document.write('<style>body { margin: 0; padding: 5px; font-family: "Courier New", monospace; }</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write(htmlContent);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.print();
            
            // Clear session and redirect after print dialog
            setTimeout(function() {
                printWindow.close();
                fetch('sales.php?clear_session=1').then(() => {
                    window.location.href = 'sales.php';
                });
            }, 500);
        }
        }

        // Shortcut keyboard
        document.addEventListener('keydown', function(event) {
            const key = event.key;
            const paymentModalEl = document.getElementById('paymentModal');
            const isModalOpen = paymentModalEl && paymentModalEl.classList.contains('show');

            if (!isModalOpen) {
                if (key === 'F1') {
                    event.preventDefault();
                    const searchInput = document.getElementById('product_search');
                    if (searchInput) {
                        searchInput.focus();
                        searchInput.select();
                    }
                    return;
                }

                if (key === 'F2') {
                    if (Array.isArray(cart) && cart.length > 0 && typeof bayar === 'function') {
                        event.preventDefault();
                        bayar();
                    }
                    return;
                }
            }

            if (isModalOpen) {
                if (key === 'Enter') {
                    event.preventDefault();
                    const customerInput = document.getElementById('modalCustomerName');
                    const paymentAmountInput = document.getElementById('modalPaymentAmount');
                    const submitBtn = document.getElementById('paymentSubmitBtn');
                    const activeId = document.activeElement ? document.activeElement.id : '';

                    if (activeId === 'modalCustomerName') {
                        if (paymentAmountInput) {
                            paymentAmountInput.focus();
                            paymentAmountInput.select();
                        }
                        return;
                    }

                    if (activeId === 'modalPaymentAmount') {
                        if (submitBtn) {
                            submitBtn.focus();
                        }
                        return;
                    }

                    if (activeId === 'paymentSubmitBtn') {
                        // Trigger submit payment when Enter pressed on submit button
                        if (typeof submitPayment === 'function') {
                            submitPayment();
                        }
                        return;
                    }

                    // Default: focus to customer input
                    if (customerInput) {
                        customerInput.focus();
                        customerInput.select();
                    }
                    return;
                }

                if (key === 'End') {
                    event.preventDefault();
                    const paymentAmountInput = document.getElementById('modalPaymentAmount');
                    if (paymentAmountInput) {
                        paymentAmountInput.focus();
                        paymentAmountInput.select();
                    }
                    return;
                }

                if (key === 'p' || key === 'P') {
                    event.preventDefault();
                    const customerInput = document.getElementById('modalCustomerName');
                    if (customerInput) {
                        customerInput.focus();
                        customerInput.select();
                    }
                }
            }
        });
    </script>
</body>
</html>