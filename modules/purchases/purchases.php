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
require_once __DIR__ . '/../../config/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembelian - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/purchases/purchases.css" rel="stylesheet">
    <style>
        /* Cart table styling dengan scroll container */
        #cartTable {
            table-layout: fixed;
            width: 100%;
            margin-bottom: 0;
            font-size: 0.9rem;
        }
        
        #cartTable td, #cartTable th {
            padding: 0.5rem 0.75rem !important;
            vertical-align: middle;
            word-wrap: break-word;
        }
        
        /* Column widths - consistent sizing */
        #cartTable th:nth-child(1),
        #cartTable td:nth-child(1) { width: 36%; }
        
        #cartTable th:nth-child(2),
        #cartTable td:nth-child(2) { width: 8%; }
        
        #cartTable th:nth-child(3),
        #cartTable td:nth-child(3) { width: 18%; }
        
        #cartTable th:nth-child(4),
        #cartTable td:nth-child(4) { width: 18%; }
        
        #cartTable th:nth-child(5),
        #cartTable td:nth-child(5) { width: 15%; }
        
        #cartTable th:nth-child(6),
        #cartTable td:nth-child(6) { width: 5%; }

        #cartTable .qty-input {
            width: 70px;
            padding: 0.25rem 0.4rem;
            text-align: center;
            margin: 0 auto;
        }
        
        /* Scrollbar styling */
        .cart-scroll-wrapper::-webkit-scrollbar {
            width: 6px;
        }
        
        .cart-scroll-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 3px;
        }
        
        .cart-scroll-wrapper::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 3px;
        }
        
        .cart-scroll-wrapper::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
        
        /* Firefox scrollbar */
        .cart-scroll-wrapper {
            scrollbar-width: thin;
            scrollbar-color: #888 #f1f1f1;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <h2>Manajemen Pembelian</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <div class="container-fluid mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2>Manajemen Pembelian</h2>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPurchaseModal">
                    <i class="fas fa-plus"></i> Tambah Pembelian Baru
                </button>
            </div>

            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>No SJ</th>
                        <th>Tanggal</th>
                        <th>Supplier</th>
                        <th>Total Item</th>
                        <th>Total Biaya</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Group purchases by nomor_pembelian
                    $sql = "SELECT 
                                p.nomor_pembelian as nomor_pembelian,
                                p.tanggal_pembelian as tanggal_pembelian,
                                s.nama as supplier,
                                COUNT(p.id) as total_items,
                                SUM(p.total_biaya) as total_cost,
                                p.status_pembayaran as status_pembayaran
                            FROM pembelian p 
                            LEFT JOIN pemasok s ON p.pemasok_id = s.id 
                            WHERE p.nomor_pembelian IS NOT NULL
                            GROUP BY p.nomor_pembelian, p.tanggal_pembelian, s.nama, p.status_pembayaran
                            ORDER BY p.tanggal_pembelian DESC";
                    
                    $result = $conn->query($sql);
                    if ($result && $result->num_rows > 0) {
                        while($row = $result->fetch_assoc()) {
                            $status_class = $row['status_pembayaran'] == 'paid' ? 'success' : ($row['status_pembayaran'] == 'partial' ? 'warning' : 'danger');
                            $status_text = $row['status_pembayaran'] == 'paid' ? 'Lunas' : ($row['status_pembayaran'] == 'partial' ? 'Sebagian' : 'Pending');
                            
                            echo "<tr>";
                            echo "<td><strong>" . htmlspecialchars($row["nomor_pembelian"]) . "</strong></td>";
                            echo "<td>" . date('d/m/Y H:i:s', strtotime($row["tanggal_pembelian"])) . "</td>";
                            echo "<td>" . htmlspecialchars($row["supplier"]) . "</td>";
                            echo "<td>" . $row["total_items"] . " item</td>";
                            echo "<td><strong>Rp " . number_format($row["total_cost"], 0, ',', '.') . "</strong></td>";
                            echo "<td><span class='badge bg-{$status_class}'>{$status_text}</span></td>";
                            echo "<td>
                                    <div class='btn-group'>
                                        <button class='btn btn-info btn-sm' onclick='viewPurchaseDetail(\"" . htmlspecialchars($row["nomor_pembelian"]) . "\")' title='Detail'>
                                            <i class='fas fa-eye'></i>
                                        </button>
                                        <button class='btn btn-success btn-sm' onclick='printExisting(\"" . htmlspecialchars($row["nomor_pembelian"]) . "\")' title='Cetak'>
                                            <i class='fas fa-print'></i>
                                        </button>
                                    </div>
                                  </td>";
                            echo "</tr>";
                        }
                    } else {
                        echo "<tr><td colspan='7' class='text-center'>Belum ada pembelian</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Form Pembelian -->
    <div class="modal fade" id="addPurchaseModal" tabindex="-1" aria-labelledby="addPurchaseModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="addPurchaseModalLabel">
                        <i class="fas fa-shopping-cart"></i> Form Pembelian Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="purchaseForm">
                        <!-- Header Info -->
                        <div class="row mb-4">
                            <div class="col-md-4">
                                <label class="form-label"><strong>No SJ (Surat Jalan)</strong> <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="noSJ" name="no_sj" placeholder="Contoh: SJ-20260118-001" required>
                                <small class="text-info">✓ Nomor digunakan apa adanya. Pastikan UNIK!</small>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="autoNoSJ">
                                    <label class="form-check-label" for="autoNoSJ">Buat otomatis</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><strong>Supplier</strong></label>
                                <div class="input-group">
                                    <select class="form-control" id="supplierId" name="supplier_id" required>
                                        <option value="">-- Pilih Supplier --</option>
                                                <?php
                                                // Use aktif filter only if column exists, otherwise select all suppliers
                                                $colCheck = $conn->query("SHOW COLUMNS FROM pemasok LIKE 'aktif'");
                                                if ($colCheck && $colCheck->num_rows > 0) {
                                                    $sql = "SELECT * FROM pemasok WHERE aktif = 1 ORDER BY nama";
                                                } else {
                                                    $sql = "SELECT * FROM pemasok ORDER BY nama";
                                                }
                                                $result = $conn->query($sql);
                                                if ($result && $result->num_rows > 0) {
                                                    while($row = $result->fetch_assoc()) {
                                                        echo "<option value='" . $row["id"] . "'>" . htmlspecialchars($row["nama"]) . "</option>";
                                                    }
                                                }
                                                ?>
                                    </select>
                                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addSupplierModal" title="Tambah Supplier Baru">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><strong>Tanggal Pembelian</strong></label>
                                <input type="datetime-local" class="form-control" id="purchaseDate" name="purchase_date" value="<?php echo date('Y-m-d\TH:i:s'); ?>" step="1" required>
                            </div>
                        </div>

                        <!-- Product Selection -->
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <strong>Tambah Produk ke Pembelian</strong>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <label class="form-label">Produk</label>
                                        <select class="form-control" id="productSelect">
                                            <option value="">-- Pilih Produk --</option>
                                            <?php
                                              // Some installations may not have 'berat_kg' column in 'satuan' table.
                                              // Check and include it only if present.
                                              $berat_select = '';
                                              $colCheckBerat = $conn->query("SHOW COLUMNS FROM satuan LIKE 'berat_kg'");
                                              if ($colCheckBerat && $colCheckBerat->num_rows > 0) {
                                                  $berat_select = ", s.berat_kg";
                                              }

                                              $sql = "SELECT p.id, p.nama, p.harga_beli, p.harga_jual,
                                                        ps.id as ps_id, ps.harga_jual as ms_harga,
                                                        s.nama_satuan, s.konversi" . $berat_select . "\n"
                                                     . "FROM produk p\n"
                                                     . "LEFT JOIN produk_satuan ps ON ps.produk_id = p.id AND ps.is_default = 1\n"
                                                     . "LEFT JOIN satuan s ON s.id = ps.satuan_id\n"
                                                     . "ORDER BY p.nama";
                                            $result = $conn->query($sql);
                                            if ($result && $result->num_rows > 0) {
                                                while($row = $result->fetch_assoc()) {
                                                    $ms_harga = $row["ms_harga"] ?? '';
                                                    $ms_unit = $row["nama_satuan"] ?? '';
                                                    $ms_konv = $row["konversi"] ?? '';
                                                    $ps_id = $row["ps_id"] ?? '';
                                                    $unitInfo = $ms_unit ? $ms_unit : 'Satuan terkecil';
                                                    echo "<option value='" . $row["id"] . "' data-name='" . htmlspecialchars($row["nama"]) . "' data-cost='" . $row["harga_beli"] . "' data-sell='" . $row["harga_jual"] . "' data-msprice='" . $ms_harga . "' data-msunit='" . htmlspecialchars($ms_unit) . "' data-mskonv='" . $ms_konv . "' data-psid='" . $ps_id . "' data-unit='" . htmlspecialchars($unitInfo) . "' data-beratkg='" . ($row["berat_kg"] ?? '') . "'>" . htmlspecialchars($row["nama"]) . "</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Jumlah</label>
                                        <input type="number" class="form-control" id="productQty" placeholder="0" value="0" min="1">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Harga Beli</label>
                                        <input type="number" class="form-control" id="productCost" placeholder="0" min="0" step="0.01">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Harga Jual</label>
                                        <input type="number" class="form-control" id="productSell" placeholder="0" min="0" step="0.01">
                                    </div>
                                </div>
                                <!-- Harga Modal Per Kg Info -->
                                <div class="row mt-2">
                                    <div class="col-md-12">
                                        <small id="pricePerKgInfo" class="text-info" style="font-style: italic;"></small>
                                    </div>
                                </div>
                                <div class="row mt-2">
                                    <div class="col-md-2 ms-auto">
                                        <button type="button" class="btn btn-success btn-sm w-100" id="addToCartBtn" onclick="addToCart()">
                                            <i class="fas fa-plus"></i> Tambah
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Cart Table -->
                        <div class="card">
                            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                <strong>Keranjang Pembelian</strong>
                                <span class="badge bg-primary" id="cartCount">0 item</span>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <div class="cart-scroll-wrapper" style="max-height: 400px; overflow-y: auto; position: relative;">
                                        <table class="table table-bordered" id="cartTable">
                                            <thead class="table-light" style="position: sticky; top: 0; z-index: 10; background: white;">
                                                <tr>
                                                    <th width="36%">Produk</th>
                                                    <th width="8%">Jumlah</th>
                                                    <th width="18%">Harga Beli</th>
                                                    <th width="18%">Harga Jual</th>
                                                    <th width="15%">Subtotal</th>
                                                    <th width="5%">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody id="cartBody">
                                                <tr id="emptyCartRow">
                                                    <td colspan="6" class="text-center text-muted">Keranjang masih kosong</td>
                                                </tr>
                                            </tbody>
                                            <tfoot>
                                                <tr class="table-secondary" style="position: sticky; bottom: 0; z-index: 10; background: #e9ecef;">
                                                    <td colspan="4" class="text-end"><strong>Total Pembelian:</strong></td>
                                                    <td colspan="2"><strong id="totalCost">Rp 0</strong></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Info -->
                        <div class="row mt-3">
                            <div class="col-md-6">
                                <label class="form-label">Status Pembayaran</label>
                                <select class="form-control" id="paymentStatus" name="payment_status">
                                    <option value="paid">Lunas</option>
                                    <option value="partial">Pembayaran Sebagian</option>
                                    <option value="pending">Belum Dibayar</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Catatan</label>
                                <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Catatan tambahan (opsional)"></textarea>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" id="btnSubmitPurchase" onclick="submitPurchase()">
                        <i class="fas fa-save"></i> Simpan Pembelian
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Detail Pembelian -->
    <div class="modal fade" id="detailModal" tabindex="-1" aria-labelledby="detailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="detailModalLabel">Detail Pembelian</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="detailContent">
                    <div class="text-center">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Preview Cetak Pembelian -->
    <div class="modal fade" id="printPreviewModal" tabindex="-1" aria-labelledby="printPreviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="printPreviewModalLabel">
                        <i class="fas fa-print"></i> Pratinjau Cetak Pembelian
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="printPreviewContent" class="cart-scroll-wrapper" style="max-height: 70vh; overflow-y: auto;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-success" onclick="printPurchaseReceipt()">
                        <i class="fas fa-print"></i> Cetak
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Satuan Konversi -->
    <div class="modal fade" id="msModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-secondary text-white">
                    <h5 class="modal-title"><i class="fas fa-layer-group me-2"></i>Tambah Satuan Konversi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Produk</label>
                        <input type="text" class="form-control" id="msProductName" readonly>
                        <input type="hidden" id="msProductId">
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Satuan</label>
                            <input type="text" class="form-control" id="productMsName" placeholder="contoh: karung" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Konversi</label>
                            <input type="number" class="form-control" id="productMsKonversi" step="0.001" value="1" min="0.001">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Berat (kg)</label>
                            <input type="number" class="form-control" id="productMsBerat" step="0.001" value="1" min="0.001">
                        </div>
                    </div>
                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Harga Dasar (satuan terkecil)</label>
                            <input type="number" class="form-control" id="productMsBasePrice" step="0.01" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Harga Jual Satuan Ini</label>
                            <input type="number" class="form-control" id="productMsPriceNew" step="0.01" min="0">
                        </div>
                    </div>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="productMsDefault">
                        <label class="form-check-label" for="productMsDefault">Jadikan satuan default produk</label>
                    </div>
                    <small class="text-muted">Harga dihitung dari harga dasar × konversi. Sesuaikan jika perlu.</small>
                    <div class="alert alert-danger mt-3 d-none" id="msError"></div>
                    <div class="alert alert-success mt-3 d-none" id="msSuccess"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" id="btnSaveMs" onclick="saveMultisatuan()">
                        <i class="fas fa-save"></i> Simpan Satuan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($_SESSION['last_purchase'])): 
        require_once dirname(__DIR__, 2) . '/config/db.php';
        $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
        $settings_result = $conn->query($settings_query);
        $settings = $settings_result->fetch_assoc() ?? [];
        
        $ukuran_kertas = $settings['printer_laporan'] ?? '80';
        $nama_printer = $settings['nama_printer_laporan'] ?? '';
        
        // Get supplier name
        $supplier_name = 'Unknown';
        if ($_SESSION['last_purchase']['supplier_id'] > 0) {
            $supplier_query = $conn->prepare("SELECT nama FROM pemasok WHERE id = ?");
            $supplier_query->bind_param('i', $_SESSION['last_purchase']['supplier_id']);
            $supplier_query->execute();
            $supplier_result = $supplier_query->get_result();
            if ($supplier_row = $supplier_result->fetch_assoc()) {
                $supplier_name = $supplier_row['nama'];
            }
        }
    ?>
    <!-- Hidden receipt for printing -->
    <div id="receiptPurchase" style="display: none;">
        <div style="width: <?php echo $ukuran_kertas; ?>mm; font-family: 'Courier New', monospace; font-size: 11px; line-height: 1.4;">
            <!-- Header Toko -->
            <div style="text-align: center; margin-bottom: 8px;">
                <div style="font-weight: bold; margin-bottom: 4px; font-size: 12px;"><?php echo strtoupper($settings['nama_toko'] ?? 'TOKO'); ?></div>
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
            
            <div style="text-align: center; font-size: 11px; margin: 6px 0; font-weight: bold;">NOTA PEMBELIAN</div>
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <!-- Info Transaksi -->
            <div style="font-size: 10px; margin-bottom: 4px;">
                <div style="margin-bottom: 2px;">No SJ: <?php echo htmlspecialchars($_SESSION['last_purchase']['no_sj']); ?></div>
                <div style="margin-bottom: 2px;">Tanggal: <?php echo date('d/m/Y H:i:s', strtotime($_SESSION['last_purchase']['date'])); ?></div>
                <div style="margin-bottom: 2px;">Supplier: <?php echo htmlspecialchars($supplier_name); ?></div>
                <div style="margin-bottom: 2px;">Admin: <?php echo $_SESSION['username']; ?></div>
            </div>
            
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <!-- Items -->
            <?php if (isset($_SESSION['last_purchase']['items'])): ?>
                <?php 
                $grand_total = 0;
                foreach ($_SESSION['last_purchase']['items'] as $item): 
                    $subtotal = (float)$item['harga_beli'] * (int)$item['jumlah'];
                    $grand_total += $subtotal;
                ?>
                    <div style="margin-bottom: 5px;">
                        <div style="font-weight: bold; margin-bottom: 2px;"><?php echo strtoupper($item['nama_produk']); ?></div>
                        <div style="display: flex; justify-content: space-between; font-size: 10px;">
                            <span><?php echo $item['jumlah']; ?> x Rp <?php echo number_format($item['harga_beli'], 0, ',', '.'); ?></span>
                            <span>Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <!-- Total -->
            <div style="display: flex; justify-content: space-between; margin-bottom: 4px; font-size: 11px; font-weight: bold;">
                <span>TOTAL</span>
                <span>Rp <?php echo number_format($grand_total, 0, ',', '.'); ?></span>
            </div>
            
            <!-- Status Pembayaran -->
            <div style="text-align: center; margin-bottom: 4px; font-size: 10px;">
                Status: <?php echo strtoupper($_SESSION['last_purchase']['payment_status'] ?? 'PAID'); ?>
            </div>
            
            <?php if (!empty($_SESSION['last_purchase']['notes'])): ?>
            <div style="font-size: 10px; margin-bottom: 4px;">
                Catatan: <?php echo htmlspecialchars($_SESSION['last_purchase']['notes']); ?>
            </div>
            <?php endif; ?>
            
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            
            <!-- Footer -->
            <div style="text-align: center; font-size: 10px; margin-bottom: 4px;">
                <div><?php echo $settings['footer_struk'] ?? 'Terima Kasih'; ?></div>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('show_print') === '1') {
                const receiptContent = document.getElementById('receiptPurchase');
                const previewContent = document.getElementById('printPreviewContent');
                if (receiptContent && previewContent) {
                    previewContent.innerHTML = receiptContent.innerHTML;
                    const modalEl = document.getElementById('printPreviewModal');
                    const modal = new bootstrap.Modal(modalEl);
                    modal.show();
                }
            }
        });
        
        function printPurchaseReceipt() {
            const receiptContent = document.getElementById('receiptPurchase');
            if (!receiptContent) {
                window.location.href = 'purchases.php';
                return;
            }
            
            const htmlContent = receiptContent.innerHTML;
            const printerName = window.PRINTER_CONFIG_PURCHASE.printerName;
            
            // Check if QZ Tray is available
            if (typeof qz !== 'undefined' && qz.websocket) {
                qz.websocket.connect()
                    .then(function() {
                        console.log('QZ Tray connected for purchase receipt');
                        return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
                    })
                    .then(function(printer) {
                        console.log('Printing to:', printer);
                        const config = qz.configs.create(printer, { scaleContent: false });
                        const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                        return qz.print(config, data);
                    })
                    .then(function() {
                        console.log('Print successful');
                        window.location.href = 'purchases.php';
                    })
                    .catch(function(err) {
                        console.warn('QZ Tray error, using browser print:', err);
                        // Show info dialog
                        alert('QZ Tray tidak aktif.\n\nMenggunakan browser print dialog sebagai alternatif.\n\nTip: Install dan jalankan QZ Tray untuk direct print ke printer thermal.');
                        fallbackBrowserPrintPurchase(htmlContent);
                    });
                return;
            }
            
            // QZ Tray not available - use browser print
            console.log('QZ Tray not available, using browser print');
            fallbackBrowserPrintPurchase(htmlContent);
        }
        
        function fallbackBrowserPrintPurchase(htmlContent) {
            const printWindow = window.open('', '', 'height=600,width=400');
            if (!printWindow) {
                alert('Popup diblokir. Mohon izinkan popup untuk mencetak.');
                window.location.href = 'purchases.php';
                return;
            }
            
            printWindow.document.write('<html><head><title>Print Purchase Receipt</title>');
            printWindow.document.write('<style>body { margin: 0; padding: 5px; font-family: "Courier New", monospace; }</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write(htmlContent);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.print();
            setTimeout(function() {
                printWindow.close();
                window.location.href = 'purchases.php';
            }, 500);
        }
    </script>
    <?php 
    unset($_SESSION['last_purchase']); 
    endif; 
    ?>

    <?php
    // Printer settings for direct print
    $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
    $settings_result = $conn->query($settings_query);
    $settings = $settings_result->fetch_assoc() ?? [];
    $ukuran_kertas = $settings['printer_laporan'] ?? '80';
    $nama_printer = $settings['nama_printer_laporan'] ?? '';
    ?>
    <script>
        window.PRINTER_CONFIG_PURCHASE = {
            printerName: <?php echo json_encode($nama_printer); ?>,
            paperSize: <?php echo json_encode($ukuran_kertas); ?>
        };
    </script>

    <!-- Modal Tambah Supplier Baru -->
    <div class="modal fade" id="addSupplierModal" tabindex="-1" aria-labelledby="addSupplierModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="addSupplierModalLabel">
                        <i class="fas fa-truck"></i> Tambah Supplier Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formTambahSupplier">
                        <div class="mb-3">
                            <label for="namaSupplier" class="form-label">Nama Supplier <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="namaSupplier" name="nama" required placeholder="Masukkan nama supplier">
                        </div>
                        <div class="mb-3">
                            <label for="kontakSupplier" class="form-label">Kontak</label>
                            <input type="text" class="form-control" id="kontakSupplier" name="kontak" placeholder="Nomor telepon/HP">
                        </div>
                        <div class="mb-3">
                            <label for="alamatSupplier" class="form-label">Alamat</label>
                            <textarea class="form-control" id="alamatSupplier" name="alamat" rows="3" placeholder="Alamat lengkap supplier"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="button" class="btn btn-success" id="btnSimpanSupplier">
                        <i class="fas fa-save"></i> Simpan Supplier
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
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
    
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/purchases/purchases.js"></script>
    <script>
        // Handler untuk menyimpan supplier baru
        document.getElementById('btnSimpanSupplier').addEventListener('click', function() {
            const form = document.getElementById('formTambahSupplier');
            const namaSupplier = document.getElementById('namaSupplier').value.trim();
            
            if (!namaSupplier) {
                alert('Nama supplier harus diisi!');
                return;
            }
            
            const formData = new FormData(form);
            
            fetch('../../utils/add_supplier.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Tutup modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('addSupplierModal'));
                    modal.hide();
                    
                    // Reset form
                    form.reset();
                    
                    // Update dropdown supplier
                    const supplierSelect = document.getElementById('supplierId');
                    const newOption = new Option(data.nama, data.id, true, true);
                    supplierSelect.add(newOption);
                    
                    // Tampilkan pesan sukses
                    alert('Supplier berhasil ditambahkan!');
                } else {
                    alert('Error: ' + (data.message || 'Gagal menyimpan supplier'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan saat menyimpan supplier');
            });
        });
    </script>
</body>
</html>