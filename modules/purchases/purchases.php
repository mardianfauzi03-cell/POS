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
require_once dirname(__DIR__, 2) . '/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembelian - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/style.css" rel="stylesheet">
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
                                p.nomor_pembelian,
                                p.tanggal_pembelian,
                                s.nama as supplier,
                                COUNT(p.id) as total_items,
                                SUM(p.total_biaya) as total_cost,
                                p.status_pembayaran
                            FROM pembelian p 
                            LEFT JOIN suppliers s ON p.pemasok_id = s.id 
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
                            echo "<td>" . date('d/m/Y H:i', strtotime($row["tanggal_pembelian"])) . "</td>";
                            echo "<td>" . htmlspecialchars($row["supplier"]) . "</td>";
                            echo "<td>" . $row["total_items"] . " item</td>";
                            echo "<td><strong>Rp " . number_format($row["total_cost"], 0, ',', '.') . "</strong></td>";
                            echo "<td><span class='badge bg-{$status_class}'>{$status_text}</span></td>";
                            echo "<td>
                                    <div class='btn-group'>
                                        <button class='btn btn-info btn-sm' onclick='viewPurchaseDetail(\"" . htmlspecialchars($row["nomor_pembelian"]) . "\")' title='Detail'>
                                            <i class='fas fa-eye'></i>
                                        </button>
                                        <button class='btn btn-primary btn-sm' onclick='printExisting(\"" . htmlspecialchars($row["nomor_pembelian"]) . "\", \"a4\")' title='Cetak A4'>
                                            <i class='fas fa-file-invoice'></i>
                                        </button>
                                        <button class='btn btn-success btn-sm' onclick='printExisting(\"" . htmlspecialchars($row["nomor_pembelian"]) . "\", \"58mm\")' title='Cetak 58mm'>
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
        <div class="modal-dialog modal-xl">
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
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><strong>Supplier</strong></label>
                                <select class="form-control" id="supplierId" name="supplier_id" required>
                                    <option value="">-- Pilih Supplier --</option>
                                    <?php
                                    $sql = "SELECT * FROM suppliers WHERE aktif = 1 ORDER BY nama";
                                    $result = $conn->query($sql);
                                    if ($result && $result->num_rows > 0) {
                                        while($row = $result->fetch_assoc()) {
                                            echo "<option value='" . $row["id"] . "'>" . htmlspecialchars($row["nama"]) . "</option>";
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><strong>Tanggal Pembelian</strong></label>
                                <input type="date" class="form-control" id="purchaseDate" name="purchase_date" value="<?php echo date('Y-m-d'); ?>" required>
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
                                            $sql = "SELECT * FROM produk ORDER BY nama";
                                            $result = $conn->query($sql);
                                            if ($result && $result->num_rows > 0) {
                                                while($row = $result->fetch_assoc()) {
                                                    echo "<option value='" . $row["id"] . "' data-name='" . htmlspecialchars($row["nama"]) . "'>" . htmlspecialchars($row["nama"]) . "</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Jumlah</label>
                                        <input type="number" class="form-control" id="productQty" placeholder="0" min="1">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Harga Beli (per unit)</label>
                                        <input type="number" class="form-control" id="productCost" placeholder="0" min="0" step="0.01">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">&nbsp;</label>
                                        <button type="button" class="btn btn-success w-100" onclick="addToCart()">
                                            <i class="fas fa-plus"></i> Tambah ke Keranjang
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
                                    <table class="table table-bordered" id="cartTable">
                                        <thead class="table-light">
                                            <tr>
                                                <th width="40%">Produk</th>
                                                <th width="15%">Jumlah</th>
                                                <th width="20%">Harga Beli</th>
                                                <th width="20%">Subtotal</th>
                                                <th width="5%">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="cartBody">
                                            <tr id="emptyCartRow">
                                                <td colspan="5" class="text-center text-muted">Keranjang masih kosong</td>
                                            </tr>
                                        </tbody>
                                        <tfoot>
                                            <tr class="table-secondary">
                                                <td colspan="3" class="text-end"><strong>Total Pembelian:</strong></td>
                                                <td colspan="2"><strong id="totalCost">Rp 0</strong></td>
                                            </tr>
                                        </tfoot>
                                    </table>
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

    <!-- Modal Pilihan Cetak -->
    <div class="modal fade" id="printModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i> Pembelian Berhasil</h5>
                </div>
                <div class="modal-body text-center py-4">
                    <p class="mb-4">Pembelian dengan No SJ: <strong id="printedNoSJ"></strong> berhasil disimpan. Pilih format cetak:</p>
                    <div class="row g-3">
                        <div class="col-6">
                            <button type="button" class="btn btn-outline-primary w-100 py-3" onclick="doPrint('a4')">
                                <i class="fas fa-file-invoice fa-2x mb-2"></i><br>
                                Kertas A4
                            </button>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-outline-success w-100 py-3" onclick="doPrint('58mm')">
                                <i class="fas fa-print fa-2x mb-2"></i><br>
                                Kertas 58mm
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="location.reload()">Selesai & Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let cart = [];
        let isSubmitting = false; // Flag untuk mencegah multiple submit

        // Reset form when modal opens
        document.getElementById('addPurchaseModal').addEventListener('show.bs.modal', function() {
            resetForm();
        });

        function resetForm() {
            cart = [];
            isSubmitting = false;
            document.getElementById('purchaseForm').reset();
            document.getElementById('purchaseDate').value = '<?php echo date('Y-m-d'); ?>';
            updateCartDisplay();
            
            // Re-enable submit button
            const btnSubmit = document.getElementById('btnSubmitPurchase');
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<i class="fas fa-save"></i> Simpan Pembelian';
        }

        // Remove real-time validation - server will handle uniqueness

        function addToCart() {
            const productSelect = document.getElementById('productSelect');
            const qty = parseInt(document.getElementById('productQty').value);
            const cost = parseFloat(document.getElementById('productCost').value);

            if (!productSelect.value) {
                alert('Pilih produk terlebih dahulu!');
                return;
            }
            if (!qty || qty <= 0) {
                alert('Masukkan jumlah yang valid!');
                return;
            }
            if (!cost || cost <= 0) {
                alert('Masukkan harga beli yang valid!');
                return;
            }

            const productId = productSelect.value;
            const productName = productSelect.options[productSelect.selectedIndex].dataset.name;

            // Check if product already in cart
            const existingIndex = cart.findIndex(item => item.id === productId);
            if (existingIndex !== -1) {
                cart[existingIndex].qty = qty;
                cart[existingIndex].cost = cost;
                cart[existingIndex].subtotal = qty * cost;
            } else {
                cart.push({
                    id: productId,
                    name: productName,
                    qty: qty,
                    cost: cost,
                    subtotal: qty * cost
                });
            }

            updateCartDisplay();
            
            // Reset form
            productSelect.value = '';
            document.getElementById('productQty').value = '';
            document.getElementById('productCost').value = '';
        }

        function removeFromCart(index) {
            cart.splice(index, 1);
            updateCartDisplay();
        }

        function updateCartDisplay() {
            const cartBody = document.getElementById('cartBody');
            const emptyRow = document.getElementById('emptyCartRow');
            
            if (cart.length === 0) {
                emptyRow.style.display = '';
                document.getElementById('cartCount').textContent = '0 item';
                document.getElementById('totalCost').textContent = 'Rp 0';
                return;
            }

            emptyRow.style.display = 'none';
            
            let html = '';
            let total = 0;
            
            cart.forEach((item, index) => {
                total += item.subtotal;
                html += `
                    <tr>
                        <td>${item.name}</td>
                        <td>${item.qty}</td>
                        <td>Rp ${formatNumber(item.cost)}</td>
                        <td>Rp ${formatNumber(item.subtotal)}</td>
                        <td>
                            <button type="button" class="btn btn-danger btn-sm" onclick="removeFromCart(${index})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });

            cartBody.innerHTML = html + emptyRow.outerHTML;
            document.getElementById('cartCount').textContent = cart.length + ' item';
            document.getElementById('totalCost').textContent = 'Rp ' + formatNumber(total);
        }

        function formatNumber(num) {
            return new Intl.NumberFormat('id-ID').format(num);
        }

        function submitPurchase() {
            // Check if already submitting
            if (isSubmitting) {
                console.log('Submit already in progress, ignoring duplicate request');
                return;
            }

            const noSJ = document.getElementById('noSJ').value.trim();
            const supplierId = document.getElementById('supplierId').value;
            const purchaseDate = document.getElementById('purchaseDate').value;
            const paymentStatus = document.getElementById('paymentStatus').value;
            const notes = document.getElementById('notes').value;
            const btnSubmit = document.getElementById('btnSubmitPurchase');

            if (!noSJ) {
                alert('Masukkan No SJ!');
                return;
            }
            if (!supplierId) {
                alert('Pilih supplier!');
                return;
            }
            if (cart.length === 0) {
                alert('Keranjang masih kosong! Tambahkan produk terlebih dahulu.');
                return;
            }

            // Set flag to prevent multiple submit
            isSubmitting = true;
            
            // Disable button to prevent double submit
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';

            // Prepare data
            const formData = new FormData();
            formData.append('no_sj', noSJ);
            formData.append('supplier_id', supplierId);
            formData.append('purchase_date', purchaseDate);
            formData.append('payment_status', paymentStatus);
            formData.append('notes', notes);
            formData.append('cart', JSON.stringify(cart));

            // Add timeout to prevent hanging request
            const controller = new AbortController();
            const timeoutId = setTimeout(() => {
                controller.abort();
                isSubmitting = false;
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = '<i class="fas fa-save"></i> Simpan Pembelian';
                alert('⏱️ Request timeout! Silakan coba lagi.');
            }, 30000); // 30 seconds timeout

            // Submit
            fetch('process_purchase.php', {
                method: 'POST',
                body: formData,
                signal: controller.signal
            })
            .then(response => {
                clearTimeout(timeoutId);
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Tutup modal form pembelian
                    const addModalInstance = bootstrap.Modal.getInstance(document.getElementById('addPurchaseModal'));
                    if (addModalInstance) addModalInstance.hide();
                    
                    // Tampilkan modal cetak
                    document.getElementById('printedNoSJ').textContent = data.no_sj;
                    const printModal = new bootstrap.Modal(document.getElementById('printModal'));
                    printModal.show();
                    
                    // Reset flag
                    isSubmitting = false;
                } else {
                    alert('❌ Error: ' + data.message);
                    // Re-enable button on error
                    isSubmitting = false;
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = '<i class="fas fa-save"></i> Simpan Pembelian';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('❌ Terjadi kesalahan saat menyimpan pembelian!');
                // Re-enable button on error
                isSubmitting = false;
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = '<i class="fas fa-save"></i> Simpan Pembelian';
            });
        }

        function viewPurchaseDetail(noSJ) {
            const modal = new bootstrap.Modal(document.getElementById('detailModal'));
            modal.show();
            
            fetch('get_purchase_detail.php?no_sj=' + encodeURIComponent(noSJ))
                .then(response => response.text())
                .then(html => {
                    document.getElementById('detailContent').innerHTML = html;
                })
                .catch(error => {
                    document.getElementById('detailContent').innerHTML = '<div class="alert alert-danger">Gagal memuat detail</div>';
                });
        }

        function doPrint(format) {
            const noSJ = document.getElementById('printedNoSJ').textContent;
            window.open(`print_purchase.php?no_sj=${encodeURIComponent(noSJ)}&format=${format}`, '_blank');
        }

        // Add this function if you want to print from the table list
        function printExisting(noSJ, format) {
            window.open(`print_purchase.php?no_sj=${encodeURIComponent(noSJ)}&format=${format}`, '_blank');
        }
    </script>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/script.js"></script>
</body>
</html>