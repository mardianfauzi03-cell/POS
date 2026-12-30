<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(isset($_POST['ps_id']) || isset($_POST['produk_id']) && !isset($_POST['action']));
$storeId = getCurrentStoreId();

// PASTIKAN TIDAK ADA OUTPUT SEBELUM HEADER
// Set header ASAP untuk avoid output buffer issues
header('Content-Type: application/json; charset=utf-8');

// Check menu access untuk products
if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'products', $role)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check if this is from AJAX (editHargaSatuanModal) or form submission
    if (isset($_POST['ps_id']) && isset($_POST['harga_jual']) && isset($_POST['konversi'])) {
        // NEW FORMAT - Edit harga, barcode, dan konversi dari modal
        // (Move ini ke atas agar dicek lebih dulu)
        
        $ps_id = intval($_POST['ps_id']);
        $produk_id = intval($_POST['produk_id']);
        $harga_jual = intval($_POST['harga_jual']);
        $barcode = isset($_POST['barcode']) ? trim($_POST['barcode']) : '';
        $konversi = isset($_POST['konversi']) ? floatval($_POST['konversi']) : null;
        
        if ($ps_id <= 0 || $harga_jual <= 0) {
            echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
            exit;
        }
        
        if ($konversi !== null && $konversi <= 0) {
            echo json_encode(['success' => false, 'message' => 'Isi per unit harus lebih dari 0']);
            exit;
        }
        
        // Pastikan kolom konversi_override ada
        $check_col = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
        if ($check_col && $check_col->num_rows == 0) {
            if (!$conn->query("ALTER TABLE produk_satuan ADD COLUMN konversi_override DECIMAL(10,3) NULL AFTER barcode")) {
                echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
                exit;
            }
        }
        
        // Update harga_jual, barcode, dan konversi
        if ($konversi !== null) {
            if (!empty($barcode)) {
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, barcode = ?, konversi_override = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("isdiii", $harga_jual, $barcode, $konversi, $ps_id, $tenantId, $storeId);
            } else {
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, konversi_override = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("idiii", $harga_jual, $konversi, $ps_id, $tenantId, $storeId);
            }
        } else {
            // Fallback: only update harga and barcode
            if (!empty($barcode)) {
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, barcode = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("isiii", $harga_jual, $barcode, $ps_id, $tenantId, $storeId);
            } else {
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("iiii", $harga_jual, $ps_id, $tenantId, $storeId);
            }
        }
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Data satuan berhasil diupdate']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
        
    } elseif (isset($_POST['produk_id']) && isset($_POST['satuan_id']) && isset($_POST['harga_jual'])) {
        // AJAX call from editHargaSatuanModal() - OLD FORMAT (backwards compatibility)
        
        $produk_id = intval($_POST['produk_id']);
        $satuan_id = intval($_POST['satuan_id']);
        $harga_jual = intval($_POST['harga_jual']);
        
        if ($produk_id <= 0 || $satuan_id <= 0 || $harga_jual <= 0) {
            echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
            exit;
        }
        
        // Update harga_jual for this satuan
        $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE produk_id = ? AND satuan_id = ? AND tenant_id = ? AND store_id = ?");
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param("iiiii", $harga_jual, $produk_id, $satuan_id, $tenantId, $storeId);
        
        if ($stmt->execute()) {
            try {
                $psHelper = __DIR__ . '/../../helpers/price_sync_helper.php';
                if (file_exists($psHelper)) {
                    require_once $psHelper;
                    if (function_exists('price_sync_on_source_price_changed')) {
                        $uIdSync = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
                        price_sync_on_source_price_changed($conn, $tenantId, $storeId, $produk_id, ['multisatuan'], $uIdSync, (string)($_SESSION['username'] ?? ''));
                    }
                }
            } catch (Throwable $eSync) {}
            echo json_encode(['success' => true, 'message' => 'Harga satuan berhasil diupdate']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
        
    } else {
        // Form submission (multisatuan.php add form)
        $action = isset($_POST['action']) ? $_POST['action'] : '';

        if ($action == 'add') {
            $produk_id = intval($_POST['produk_id'] ?? 0);
            $satuan_id = intval($_POST['satuan_id'] ?? 0);
            $harga_jual = floatval($_POST['harga_jual'] ?? 0);
            $konversi_input = isset($_POST['konversi_override']) && $_POST['konversi_override'] !== '' ? floatval($_POST['konversi_override']) : null;

            if ($produk_id <= 0 || $satuan_id <= 0 || $harga_jual <= 0) {
                $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Semua field harus diisi dengan benar'];
                header("Location: multisatuan.php");
                exit;
            }
            if ($konversi_input !== null && $konversi_input <= 0) {
                $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Isi per satuan harus lebih dari 0'];
                header("Location: multisatuan.php");
                exit;
            }

            // Cek konversi master satuan agar override hanya disimpan bila berbeda
            $konv_override = null;
            if ($konversi_input !== null) {
                $stMaster = $conn->prepare("SELECT konversi FROM satuan WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
                if ($stMaster) {
                    $stMaster->bind_param("iii", $satuan_id, $tenantId, $storeId);
                    $stMaster->execute();
                    $mr = $stMaster->get_result()->fetch_assoc();
                    $stMaster->close();
                    $masterKonv = $mr ? (float)$mr['konversi'] : 1.0;
                    if (abs($konversi_input - $masterKonv) > 0.0001) {
                        $konv_override = $konversi_input;
                    }
                } else {
                    $konv_override = $konversi_input;
                }
            }

            $stmt = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, konversi_override) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE harga_jual=VALUES(harga_jual), konversi_override=VALUES(konversi_override), updated_at=CURRENT_TIMESTAMP");
            $stmt->bind_param("iiiidd", $tenantId, $storeId, $produk_id, $satuan_id, $harga_jual, $konv_override);
            
            if ($stmt->execute()) {
                try {
                    $psHelper = __DIR__ . '/../../helpers/price_sync_helper.php';
                    if (file_exists($psHelper)) {
                        require_once $psHelper;
                        if (function_exists('price_sync_on_source_price_changed')) {
                            $uIdSync = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
                            price_sync_on_source_price_changed($conn, $tenantId, $storeId, $produk_id, ['multisatuan'], $uIdSync, (string)($_SESSION['username'] ?? ''));
                        }
                    }
                } catch (Throwable $eSync) {}
                $_SESSION['alert'] = ['type' => 'success', 'message' => 'Harga & konversi satuan berhasil ditambahkan/diupdate'];
            } else {
                $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
            }
            $stmt->close();
            header("Location: multisatuan.php");
            exit;
        }
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = intval($_GET['id']);

    $stmt = $conn->prepare("DELETE FROM produk_satuan WHERE id=? AND tenant_id=? AND store_id=?");
    $stmt->bind_param("iii", $id, $tenantId, $storeId);
    
    if ($stmt->execute()) {
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Harga satuan berhasil dihapus'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
    }
    $stmt->close();
    header("Location: multisatuan.php");
    exit;
} elseif (isset($_GET['action']) && $_GET['action'] == 'set_default') {
    $id = intval($_GET['id']);

    // First, get the produk_id for this unit
    $stmt = $conn->prepare("SELECT produk_id FROM produk_satuan WHERE id=? AND tenant_id=? AND store_id=?");
    $stmt->bind_param("iii", $id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $produk_id = (int)($row['produk_id'] ?? 0);
    $stmt->close();

    if ($produk_id > 0) {
        // Reset all defaults for this product
        $stmt = $conn->prepare("UPDATE produk_satuan SET is_default=0 WHERE produk_id=? AND tenant_id=? AND store_id=?");
        $stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
        $stmt->execute();
        $stmt->close();

        // Set this one as default
        $stmt = $conn->prepare("UPDATE produk_satuan SET is_default=1 WHERE id=? AND tenant_id=? AND store_id=?");
        $stmt->bind_param("iii", $id, $tenantId, $storeId);
        $stmt->execute();
        $stmt->close();
    }

    $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan default berhasil diubah'];
    header("Location: multisatuan.php");
    exit;
}

$conn->close();
?>