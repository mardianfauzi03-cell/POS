<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

// Ensure barcode column exists in produk_satuan table
try {
    $colBarcode = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'barcode'");
    if (!$colBarcode || $colBarcode->num_rows === 0) {
        $conn->query("ALTER TABLE produk_satuan ADD COLUMN barcode VARCHAR(100) NULL AFTER harga_jual");
    }
} catch (Exception $e) {
    // silently ignore; page will still render
}

header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $produk_id = intval($_POST['produk_id']);
    $harga_jual = floatval($_POST['harga_jual']);
    
    // Support both old style (satuan_id) and new style (nama_satuan, konversi)
    $satuan_id = isset($_POST['satuan_id']) ? intval($_POST['satuan_id']) : 0;
    $nama_satuan = isset($_POST['nama_satuan']) ? trim($_POST['nama_satuan']) : '';
    $konversi = isset($_POST['konversi']) ? floatval($_POST['konversi']) : 1;
    $barcode = isset($_POST['barcode']) ? trim($_POST['barcode']) : '';

    if ($produk_id <= 0 || $harga_jual <= 0) {
        echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
        exit;
    }

    // If using old style with satuan_id
    if ($satuan_id > 0) {
        // Check if already exists
        $check = $conn->prepare("SELECT id FROM produk_satuan WHERE produk_id=? AND satuan_id=? AND tenant_id=? AND store_id=?");
        $check->bind_param("iiii", $produk_id, $satuan_id, $tenantId, $storeId);
        $check->execute();
        $result = $check->get_result();
        
        if ($result->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Satuan sudah ada untuk produk ini']);
            exit;
        }
        $check->close();

        // Satuan konversi TIDAK PERNAH menjadi default (old style)
        $is_default = 0;

        // Get main product barcode
        $get_main = $conn->prepare("SELECT kode_bar FROM produk WHERE id=? AND tenant_id=? AND store_id=?");
        $get_main->bind_param("iii", $produk_id, $tenantId, $storeId);
        $get_main->execute();
        $result_main = $get_main->get_result();
        $main_barcode = '';
        if ($result_main->num_rows > 0) {
            $main_row = $result_main->fetch_assoc();
            $main_barcode = $main_row['kode_bar'] ?? '';
        }
        $get_main->close();

        // Generate barcode for conversion unit
        $unit_barcode = !empty($barcode) ? $barcode : ($main_barcode . '-' . $satuan_id);
        $konv_override = null;

        $stmt = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, barcode, konversi_override, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iiiidsdi", $tenantId, $storeId, $produk_id, $satuan_id, $harga_jual, $unit_barcode, $konv_override, $is_default);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Satuan berhasil ditambahkan']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt->error]);
        }
        $stmt->close();
    } 
    // New style with nama_satuan and konversi
    else if (!empty($nama_satuan) && $konversi > 0) {
        // PENTING: Pastikan produk punya satuan terkecil (base unit) sebelum add konversi
        $check_base = $conn->prepare("SELECT COUNT(*) as count FROM produk_satuan WHERE produk_id = ? AND tenant_id = ? AND store_id = ?");
        $check_base->bind_param("iii", $produk_id, $tenantId, $storeId);
        $check_base->execute();
        $base_result = $check_base->get_result();
        $base_count = $base_result->fetch_assoc()['count'];
        $check_base->close();
        
        if ($base_count == 0) {
            // Produk belum punya satuan sama sekali, create base unit first
            $get_product = $conn->prepare("SELECT satuan_default, harga_jual, kode_bar FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $get_product->bind_param("iii", $produk_id, $tenantId, $storeId);
            $get_product->execute();
            $product_result = $get_product->get_result();
            
            if ($product_result->num_rows > 0) {
                $product_data = $product_result->fetch_assoc();
                $satuan_default = $product_data['satuan_default'] ?? 'pcs';
                $base_harga = $product_data['harga_jual'];
                $base_barcode = $product_data['kode_bar'] ?? '';
                
                // Get or create satuan_id for base unit
                $find_base_satuan = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?) AND is_active = 1");
                $find_base_satuan->bind_param("iis", $tenantId, $storeId, $satuan_default);
                $find_base_satuan->execute();
                $base_satuan_result = $find_base_satuan->get_result();
                
                if ($base_satuan_result->num_rows > 0) {
                    $base_satuan_id = $base_satuan_result->fetch_assoc()['id'];
                } else {
                    // Create new base satuan
                    $create_base = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
                    $create_base->bind_param("iis", $tenantId, $storeId, $satuan_default);
                    $create_base->execute();
                    $base_satuan_id = $create_base->insert_id;
                    $create_base->close();
                }
                $find_base_satuan->close();
                
                // Insert base unit as default
                $base_konv = 1.0;
                $insert_base = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, 1, ?, ?)");
                $insert_base->bind_param("iiiidsd", $tenantId, $storeId, $produk_id, $base_satuan_id, $base_harga, $base_barcode, $base_konv);
                $insert_base->execute();
                $insert_base->close();
            }
            $get_product->close();
        }
        
        // Now proceed with adding conversion unit
        // Check if satuan exists or create new one with konversi
        $check = $conn->prepare("SELECT id, konversi FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(TRIM(nama_satuan))=LOWER(?) AND is_active=1");
        $check->bind_param("iis", $tenantId, $storeId, $nama_satuan);
        $check->execute();
        $result = $check->get_result();
        
        $konv_override = null;
        if ($result->num_rows > 0) {
            $satuan_row = $result->fetch_assoc();
            $satuan_id = $satuan_row['id'];
            // Simpan perbedaan konversi ke produk_satuan.konversi_override agar tidak mengubah produk lain
            if (abs((float)$satuan_row['konversi'] - (float)$konversi) > 0.0001) {
                $konv_override = (float)$konversi;
            }
        } else {
            // Create new satuan with konversi
            $insert_satuan = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, ?, 1)");
            $insert_satuan->bind_param("iisd", $tenantId, $storeId, $nama_satuan, $konversi);
            if (!$insert_satuan->execute()) {
                echo json_encode(['success' => false, 'message' => 'Gagal membuat satuan: ' . $insert_satuan->error]);
                exit;
            }
            $satuan_id = $insert_satuan->insert_id;
            $insert_satuan->close();
        }
        $check->close();

        // Check if satuan already linked to this product
        $check_link = $conn->prepare("SELECT id FROM produk_satuan WHERE produk_id=? AND satuan_id=? AND tenant_id=? AND store_id=?");
        $check_link->bind_param("iiii", $produk_id, $satuan_id, $tenantId, $storeId);
        $check_link->execute();
        $result_link = $check_link->get_result();
        
        if ($result_link->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Satuan ini sudah ditambahkan untuk produk ini']);
            exit;
        }
        $check_link->close();

        // Satuan konversi TIDAK PERNAH menjadi default (new style)
        $is_default = 0;

        // Get main product barcode
        $get_main = $conn->prepare("SELECT kode_bar FROM produk WHERE id=? AND tenant_id=? AND store_id=?");
        $get_main->bind_param("iii", $produk_id, $tenantId, $storeId);
        $get_main->execute();
        $result_main = $get_main->get_result();
        $main_barcode = '';
        if ($result_main->num_rows > 0) {
            $main_row = $result_main->fetch_assoc();
            $main_barcode = $main_row['kode_bar'] ?? '';
        }
        $get_main->close();

        // Semua satuan konversi HARUS punya barcode berbeda dari barcode utama
        if (!empty($barcode)) {
            // Validasi barcode tidak sama dengan barcode utama
            if ($barcode === $main_barcode) {
                echo json_encode(['success' => false, 'message' => 'Barcode satuan konversi tidak boleh sama dengan barcode produk utama']);
                exit;
            }
            // Validasi barcode tidak sama dengan barcode satuan lain
            $check_barcode = $conn->prepare("SELECT id FROM produk_satuan WHERE produk_id=? AND barcode=? AND tenant_id=? AND store_id=?");
            $check_barcode->bind_param("isii", $produk_id, $barcode, $tenantId, $storeId);
            $check_barcode->execute();
            $result_barcode = $check_barcode->get_result();
            if ($result_barcode->num_rows > 0) {
                echo json_encode(['success' => false, 'message' => 'Barcode sudah digunakan untuk satuan lain']);
                $check_barcode->close();
                exit;
            }
            $check_barcode->close();
            $unit_barcode = $barcode;
        } else {
            // Generate barcode unik untuk satuan konversi jika kosong
            $unit_barcode = $main_barcode . '-' . strtoupper(substr($nama_satuan, 0, 3)) . '-' . $satuan_id;
        }

        $stmt = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, barcode, konversi_override, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iiiidsdi", $tenantId, $storeId, $produk_id, $satuan_id, $harga_jual, $unit_barcode, $konv_override, $is_default);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Satuan berhasil ditambahkan']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt->error]);
        }
        $stmt->close();
    }
    else {
        echo json_encode(['success' => false, 'message' => 'Parameter tidak lengkap']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}

$conn->close();
?>
