<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Check admin access
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Migrasi Data - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container-center {
            max-width: 600px;
            width: 100%;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            overflow: hidden;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            font-weight: 600;
            font-size: 1.2em;
        }
        .card-body {
            padding: 30px;
        }
        .btn-migrate {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 8px;
            width: 100%;
        }
        .btn-migrate:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        .btn-migrate:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .progress-section {
            margin-top: 30px;
            display: none;
        }
        .progress-item {
            background: #f5f5f5;
            padding: 10px 15px;
            margin: 5px 0;
            border-left: 4px solid #667eea;
            border-radius: 3px;
            font-size: 0.9em;
            font-family: 'Courier New', monospace;
        }
        .progress-item.success {
            background: #e8f5e9;
            border-left-color: #4caf50;
            color: #2e7d32;
        }
        .progress-item.error {
            background: #ffebee;
            border-left-color: #f44336;
            color: #c62828;
        }
        .progress-item.warning {
            background: #fff3e0;
            border-left-color: #ff9800;
            color: #e65100;
        }
        .status-message {
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            display: none;
        }
        .status-message.success {
            background: #e8f5e9;
            color: #2e7d32;
            border-left: 4px solid #4caf50;
        }
        .status-message.error {
            background: #ffebee;
            color: #c62828;
            border-left: 4px solid #f44336;
        }
        .icon-check {
            color: #4caf50;
            margin-right: 8px;
        }
        .icon-warning {
            color: #ff9800;
            margin-right: 8px;
        }
        .info-box {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 0.95em;
        }
        .info-box i {
            margin-right: 8px;
            color: #2196f3;
        }
    </style>
</head>
<body>
    <div class="container-center">
        <div class="card">
            <div class="card-header">
                <i class="fas fa-database"></i> Migrasi Data dari SN_OTISTA
            </div>
            <div class="card-body">
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <strong>Catatan:</strong> Proses ini akan mengimport data produk, transaksi, piutang, dan stok dari file SN_OTISTA.sql ke database yang sekarang aktif.
                </div>

                <p class="text-muted mb-3">Data yang akan dimigrate:</p>
                <ul class="list-unstyled text-sm">
                    <li><i class="fas fa-check text-success"></i> Satuan</li>
                    <li><i class="fas fa-check text-success"></i> Kategori</li>
                    <li><i class="fas fa-check text-success"></i> Produk</li>
                    <li><i class="fas fa-check text-success"></i> Pelanggan</li>
                    <li><i class="fas fa-check text-success"></i> Pemasok</li>
                    <li><i class="fas fa-check text-success"></i> Data Penjualan</li>
                    <li><i class="fas fa-check text-success"></i> Data Piutang</li>
                    <li><i class="fas fa-check text-success"></i> Pembayaran Piutang</li>
                    <li><i class="fas fa-check text-success"></i> Pengeluaran</li>
                    <li><i class="fas fa-check text-success"></i> Stok Opname</li>
                </ul>

                <button type="button" id="btnMigrate" class="btn btn-primary btn-migrate mt-4">
                    <i class="fas fa-sync-alt"></i> Mulai Migrasi Data
                </button>

                <div class="progress-section" id="progressSection">
                    <h6 class="mt-4 mb-3"><i class="fas fa-spinner fa-spin"></i> Progress Migrasi:</h6>
                    <div id="progressList"></div>
                </div>

                <div id="statusMessage" class="status-message"></div>

                <div class="mt-3">
                    <a href="../../index.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-home"></i> Kembali ke Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        const btnMigrate = document.getElementById('btnMigrate');
        const progressSection = document.getElementById('progressSection');
        const progressList = document.getElementById('progressList');
        const statusMessage = document.getElementById('statusMessage');

        btnMigrate.addEventListener('click', async function() {
            btnMigrate.disabled = true;
            progressSection.style.display = 'block';
            progressList.innerHTML = '';
            statusMessage.style.display = 'none';

            try {
                const formData = new FormData();
                formData.append('action', 'migrate_data');

                const response = await fetch('migrate_data_flow.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.status === 'success') {
                    // Show success message
                    statusMessage.className = 'status-message success';
                    statusMessage.innerHTML = `<i class="fas fa-check-circle icon-check"></i><strong>${data.message}</strong>`;
                    statusMessage.style.display = 'block';

                    // Show details
                    if (data.details && Array.isArray(data.details)) {
                        data.details.forEach(detail => {
                            addProgressItem(detail);
                        });
                    }
                } else {
                    statusMessage.className = 'status-message error';
                    statusMessage.innerHTML = `<i class="fas fa-exclamation-circle"></i><strong>Error:</strong> ${data.message}`;
                    statusMessage.style.display = 'block';
                    
                    if (data.details && Array.isArray(data.details)) {
                        data.details.forEach(detail => {
                            addProgressItem(detail, 'error');
                        });
                    }
                }
            } catch (error) {
                statusMessage.className = 'status-message error';
                statusMessage.innerHTML = `<i class="fas fa-exclamation-circle"></i><strong>Error:</strong> ${error.message}`;
                statusMessage.style.display = 'block';
                addProgressItem(`Error: ${error.message}`, 'error');
            } finally {
                btnMigrate.disabled = false;
            }
        });

        function addProgressItem(text, type = 'info') {
            const item = document.createElement('div');
            item.className = 'progress-item';
            
            if (text.startsWith('✓')) {
                item.classList.add('success');
            } else if (text.startsWith('⚠')) {
                item.classList.add('warning');
            } else if (type === 'error' || text.startsWith('Error')) {
                item.classList.add('error');
            }
            
            item.textContent = text;
            progressList.appendChild(item);
            
            // Scroll to latest item
            item.scrollIntoView({ behavior: 'smooth' });
        }
    </script>
</body>
</html>
