<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/image_upload_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

enforceMenuAccess($conn, 'products');

ensureTaxBundlePrintSchema($conn);
ensureProductPhotoColumn($conn);

// Ensure produk_satuan table exists
$create_table_sql = "CREATE TABLE IF NOT EXISTS produk_satuan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT NOT NULL,
    satuan_id INT NOT NULL,
    harga_jual DECIMAL(10,2) NOT NULL,
    is_default TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_produk_satuan (produk_id, satuan_id),
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE
)";
$conn->query($create_table_sql);

// Log untuk debugging
error_log("Add product form submitted: " . print_r($_POST, true));

$is_ajax = (isset($_POST['is_ajax']) && $_POST['is_ajax'] == '1') || 
           (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

function respondAddProductFail($message, $is_ajax) {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }
    echo "<script>alert(" . json_encode($message) . "); window.location='products.php';</script>";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $tenantId = requireValidTenantContext($is_ajax);
    $storeId = getCurrentStoreId();
    $kode = trim($_POST['kode']);
    $kode_bar = trim($_POST['barcode']); // Form uses 'barcode' but we save to 'kode_bar'
    $nama = trim($_POST['nama']);
    $harga_beli_input = floatval($_POST['harga_beli']);
    $harga_jual = floatval($_POST['harga_jual']);
    $stok = intval($_POST['stok']);
    $kategori_id = isset($_POST['kategori_id']) && !empty($_POST['kategori_id']) ? intval($_POST['kategori_id']) : 0;

    // Tax settings per product
    $pajak_pembelian_mode = in_array($_POST['pajak_pembelian_mode'] ?? 'inherit', ['inherit', 'custom', 'exempt'], true) ? $_POST['pajak_pembelian_mode'] : 'inherit';
    $pajak_pembelian_persen = ($pajak_pembelian_mode === 'custom' && isset($_POST['pajak_pembelian_persen']) && $_POST['pajak_pembelian_persen'] !== '')
        ? max(0, min(100, floatval($_POST['pajak_pembelian_persen'])))
        : null;
    $harga_beli_inklusif_raw = $_POST['harga_beli_inklusif_pajak'] ?? '';
    $harga_beli_inklusif_pajak = ($harga_beli_inklusif_raw === '0' || $harga_beli_inklusif_raw === '1') ? intval($harga_beli_inklusif_raw) : null;

    $pajak_penjualan_mode = in_array($_POST['pajak_penjualan_mode'] ?? 'inherit', ['inherit', 'custom', 'exempt'], true) ? $_POST['pajak_penjualan_mode'] : 'inherit';
    $pajak_penjualan_persen = ($pajak_penjualan_mode === 'custom' && isset($_POST['pajak_penjualan_persen']) && $_POST['pajak_penjualan_persen'] !== '')
        ? max(0, min(100, floatval($_POST['pajak_penjualan_persen'])))
        : null;

    // Mekanisme C: Hitung pajak modal & modal setelah pajak di server
    $globalTax = getGlobalTaxSettings($conn);
    $buyPolicy = resolveProductPurchaseTaxPolicy($conn, [
        'pajak_pembelian_mode' => $pajak_pembelian_mode,
        'pajak_pembelian_persen' => $pajak_pembelian_persen,
        'harga_beli_inklusif_pajak' => $harga_beli_inklusif_pajak,
    ], $globalTax);
    $costTaxCalc = calculatePurchaseCostWithTax($harga_beli_input, $buyPolicy['active'] ? $buyPolicy['rate'] : 0.0, $buyPolicy['is_inclusive']);
    $harga_modal_sebelum_pajak = $costTaxCalc['harga_sebelum_pajak'];
    $nominal_pajak_modal = $costTaxCalc['pajak_nominal'];
    $harga_modal_setelah_pajak = $costTaxCalc['harga_setelah_pajak'];
    $harga_beli = $harga_modal_setelah_pajak;

    // Jika user tidak mengisi harga jual manual / memilih Mekanisme C default
    if ($harga_jual <= 0 && !empty($_POST['use_default_sell_from_tax'])) {
        $harga_jual = $harga_modal_setelah_pajak;
    }

    // Validation
    if (empty($kode) || empty($nama) || $harga_beli_input <= 0 || $harga_jual <= 0 || $stok < 0) {
        respondAddProductFail('Data tidak valid. Pastikan semua field diisi dengan benar.', $is_ajax);
    }

    // Guard: jual tidak boleh lebih kecil dari modal (setelah pajak modal)
    if ($harga_jual < $harga_beli) {
        $msg = '❌ Harga jual tidak boleh lebih kecil dari harga modal setelah pajak. Harga jual (Rp ' . number_format($harga_jual, 0, ',', '.') . ') harus lebih besar atau sama dengan modal efektif (Rp ' . number_format($harga_beli, 0, ',', '.') . ')';
        if ($is_ajax) {
            respondAddProductFail($msg, $is_ajax);
        }
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => $msg
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Check if kode already exists
    $stmtChkKode = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode = ? LIMIT 1");
    $stmtChkKode->bind_param("iis", $tenantId, $storeId, $kode);
    $stmtChkKode->execute();
    $check = $stmtChkKode->get_result();
    if ($check && $check->num_rows > 0) {
        $stmtChkKode->close();
        respondAddProductFail('Kode produk sudah ada. Gunakan kode yang berbeda.', $is_ajax);
    }
    $stmtChkKode->close();

    // Ensure produk has kode_bar column
    $colKb = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$colKb || $colKb->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }

    // Check if barcode (kode_bar) already exists (if provided)
    if (!empty($kode_bar)) {
        $stmtChkBar = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ? AND kode_bar = ? LIMIT 1");
        $stmtChkBar->bind_param("iis", $tenantId, $storeId, $kode_bar);
        $stmtChkBar->execute();
        $check = $stmtChkBar->get_result();
        if ($check && $check->num_rows > 0) {
            $stmtChkBar->close();
            respondAddProductFail('Barcode/kode_bar sudah ada. Gunakan nilai yang berbeda.', $is_ajax);
        }
        $stmtChkBar->close();
    }

    // Ensure produk has kategori_id column
    $col = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
    if (!$col || $col->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kategori_id INT NULL");
    }
    
    // Ensure produk has satuan_default column
    $col_satuan = $conn->query("SHOW COLUMNS FROM produk LIKE 'satuan_default'");
    if (!$col_satuan || $col_satuan->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN satuan_default VARCHAR(50) DEFAULT 'pcs'");
    }
    
    // Get satuan terkecil from dropdown (or fallback to POST text input for backward compatibility)
    $satuan_terkecil_nama = isset($_POST['satuanTerkecilSelect']) && !empty($_POST['satuanTerkecilSelect']) 
        ? trim($_POST['satuanTerkecilSelect']) 
        : (isset($_POST['satuan_terkecil_nama']) ? trim($_POST['satuan_terkecil_nama']) : 'pcs');

    // Optional product photo upload (validated & compressed to WEBP <=800px)
    $fotoPath = null;
    if (isset($_FILES['foto']) && (int)($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadRes = processAndSaveProductPhoto($_FILES['foto']);
        if (!$uploadRes['ok']) {
            respondAddProductFail($uploadRes['message'] ?? 'Upload foto gagal', $is_ajax);
        }
        $fotoPath = $uploadRes['path'];
    }

    if ($kategori_id > 0) {
        $katChk = $conn->prepare("SELECT id FROM kategori WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        $katChk->bind_param("iii", $kategori_id, $tenantId, $storeId);
        $katChk->execute();
        if (!$katChk->get_result()->fetch_assoc()) {
            $katChk->close();
            respondAddProductFail('Kategori tidak valid atau bukan milik toko aktif.', $is_ajax);
        }
        $katChk->close();
        $stmt = $conn->prepare("INSERT INTO produk (tenant_id, store_id, kode, kode_bar, nama, foto, harga_beli, harga_jual, stok, kategori_id, satuan_default, pajak_pembelian_mode, pajak_pembelian_persen, harga_beli_inklusif_pajak, harga_modal_sebelum_pajak, nominal_pajak_modal, harga_modal_setelah_pajak, pajak_penjualan_mode, pajak_penjualan_persen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iissssddiissdidddsd", $tenantId, $storeId, $kode, $kode_bar, $nama, $fotoPath, $harga_beli, $harga_jual, $stok, $kategori_id, $satuan_terkecil_nama, $pajak_pembelian_mode, $pajak_pembelian_persen, $harga_beli_inklusif_pajak, $harga_modal_sebelum_pajak, $nominal_pajak_modal, $harga_modal_setelah_pajak, $pajak_penjualan_mode, $pajak_penjualan_persen);
    } else {
        $stmt = $conn->prepare("INSERT INTO produk (tenant_id, store_id, kode, kode_bar, nama, foto, harga_beli, harga_jual, stok, satuan_default, pajak_pembelian_mode, pajak_pembelian_persen, harga_beli_inklusif_pajak, harga_modal_sebelum_pajak, nominal_pajak_modal, harga_modal_setelah_pajak, pajak_penjualan_mode, pajak_penjualan_persen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iissssddissdidddsd", $tenantId, $storeId, $kode, $kode_bar, $nama, $fotoPath, $harga_beli, $harga_jual, $stok, $satuan_terkecil_nama, $pajak_pembelian_mode, $pajak_pembelian_persen, $harga_beli_inklusif_pajak, $harga_modal_sebelum_pajak, $nominal_pajak_modal, $harga_modal_setelah_pajak, $pajak_penjualan_mode, $pajak_penjualan_persen);
    }
    
    if ($stmt->execute()) {
        $produk_id = $conn->insert_id;
        
        // Handle Multisatuan (Kasir Pintar Style)
        // Step 1: Create/Get Satuan Terkecil (Base Unit)
        // $satuan_terkecil_nama already defined above
        $satuan_terkecil_barcode = isset($_POST['satuan_terkecil_barcode']) ? trim($_POST['satuan_terkecil_barcode']) : '';
        $satuan_terkecil_id = null;
        
        // Check if satuan terkecil exists in active store
        $check_satuan = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?)");
        $check_satuan->bind_param("iis", $tenantId, $storeId, $satuan_terkecil_nama);
        $check_satuan->execute();
        $result_satuan = $check_satuan->get_result();
        
        if ($result_satuan->num_rows > 0) {
            // Satuan already exists
            $satuan_terkecil_id = $result_satuan->fetch_assoc()['id'];
        } else {
            // Create new satuan terkecil
                $colCheckBerat = $conn->query("SHOW COLUMNS FROM satuan LIKE 'berat_kg'");
                if ($colCheckBerat && $colCheckBerat->num_rows > 0) {
                    $stmt_new_satuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, konversi, is_active) VALUES (?, ?, ?, 1, 1, 1)");
                    $stmt_new_satuan->bind_param("iis", $tenantId, $storeId, $satuan_terkecil_nama);
                } else {
                    $stmt_new_satuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
                    $stmt_new_satuan->bind_param("iis", $tenantId, $storeId, $satuan_terkecil_nama);
                }
                if ($stmt_new_satuan->execute()) {
                    $satuan_terkecil_id = $conn->insert_id;
                }
                $stmt_new_satuan->close();
        }
        $check_satuan->close();
        
        // Create produk_satuan for base unit (always default)
        if ($satuan_terkecil_id) {
            $base_konv = 1.0;
            $stmt_base = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, 1, ?, ?)");
            $stmt_base->bind_param("iiiidsd", $tenantId, $storeId, $produk_id, $satuan_terkecil_id, $harga_jual, $satuan_terkecil_barcode, $base_konv);
            $stmt_base->execute();
            $stmt_base->close();
        }
        
        // Step 2: Handle Satuan Konversi (if provided)
        if (isset($_POST['satuan_data']) && !empty($_POST['satuan_data'])) {
            $satuan_data = json_decode($_POST['satuan_data'], true);
            
            if (is_array($satuan_data) && count($satuan_data) > 0) {
                foreach ($satuan_data as $satuan) {
                    $nama_satuan = trim($satuan['nama_satuan']);
                    $jumlah_konversi = floatval($satuan['jumlah_konversi']);
                    $harga_jual_satuan = floatval($satuan['harga_jual']);
                    $barcode_satuan = isset($satuan['barcode']) ? trim($satuan['barcode']) : '';
                    $is_default = intval($satuan['is_default']);
                    
                    // Check if satuan exists in active store
                    $check_s = $conn->prepare("SELECT id, konversi FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?)");
                    $check_s->bind_param("iis", $tenantId, $storeId, $nama_satuan);
                    $check_s->execute();
                    $result_s = $check_s->get_result();
                    
                    $konv_override = null;
                    if ($result_s->num_rows > 0) {
                        // Satuan exists, get ID & set konversi_override if different
                        $s_row = $result_s->fetch_assoc();
                        $satuan_id = $s_row['id'];
                        if (abs((float)$s_row['konversi'] - $jumlah_konversi) > 0.0001) {
                            $konv_override = $jumlah_konversi;
                        }
                    } else {
                        // Create new satuan with konversi (include berat_kg only if column exists)
                        $colCheckBerat2 = $conn->query("SHOW COLUMNS FROM satuan LIKE 'berat_kg'");
                        if ($colCheckBerat2 && $colCheckBerat2->num_rows > 0) {
                            $stmt_s = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, konversi, is_active) VALUES (?, ?, ?, ?, ?, 1)");
                            $stmt_s->bind_param("iisdd", $tenantId, $storeId, $nama_satuan, $jumlah_konversi, $jumlah_konversi);
                        } else {
                            $stmt_s = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, ?, 1)");
                            $stmt_s->bind_param("iisd", $tenantId, $storeId, $nama_satuan, $jumlah_konversi);
                        }
                        if ($stmt_s->execute()) {
                            $satuan_id = $conn->insert_id;
                        }
                        $stmt_s->close();
                    }
                    $check_s->close();
                    
                    // Insert into produk_satuan
                    if (isset($satuan_id)) {
                        $stmt_ps = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt_ps->bind_param("iiiidisd", $tenantId, $storeId, $produk_id, $satuan_id, $harga_jual_satuan, $is_default, $barcode_satuan, $konv_override);
                        $stmt_ps->execute();
                        $stmt_ps->close();
                    }
                }
            }
        }
        
        // Log aktivitas
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        if ($user_id) {
            logProduct($conn, $user_id, 'Tambah', $kode, $nama, $produk_id);
        }
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'message' => 'Produk berhasil ditambahkan',
                'product' => [
                    'id' => $produk_id,
                    'kode' => $kode,
                    'kode_bar' => $kode_bar,
                    'nama' => $nama,
                    'harga_beli' => $harga_beli,
                    'harga_jual' => $harga_jual,
                    'stok' => $stok,
                    'satuan_default' => $satuan_terkecil_nama
                ]
            ]);
            exit;
        }

        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => '✅ Produk berhasil ditambahkan'
        ];
        echo "<script>window.location='products.php';</script>";
    } else {
        respondAddProductFail('Error: ' . $stmt->error, $is_ajax);
    }
    $stmt->close();
}
?>