<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';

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
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, barcode = ?, konversi_override = ? WHERE id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("isdi", $harga_jual, $barcode, $konversi, $ps_id);
            } else {
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, konversi_override = ? WHERE id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("idi", $harga_jual, $konversi, $ps_id);
            }
        } else {
            // Fallback: only update harga and barcode
            if (!empty($barcode)) {
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, barcode = ? WHERE id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("isi", $harga_jual, $barcode, $ps_id);
            } else {
                $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE id = ?");
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("ii", $harga_jual, $ps_id);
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
        $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE produk_id = ? AND satuan_id = ?");
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Prepare error: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param("iii", $harga_jual, $produk_id, $satuan_id);
        
        if ($stmt->execute()) {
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
            $produk_id = $_POST['produk_id'];
            $satuan_id = $_POST['satuan_id'];
            $harga_jual = floatval($_POST['harga_jual']);

            if (empty($produk_id) || empty($satuan_id) || $harga_jual <= 0) {
                $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Semua field harus diisi dengan benar'];
                header("Location: multisatuan.php");
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO produk_satuan (produk_id, satuan_id, harga_jual) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE harga_jual=?, updated_at=CURRENT_TIMESTAMP");
            $stmt->bind_param("iidd", $produk_id, $satuan_id, $harga_jual, $harga_jual);
            
            if ($stmt->execute()) {
                $_SESSION['alert'] = ['type' => 'success', 'message' => 'Harga satuan berhasil ditambahkan/diupdate'];
            } else {
                $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
            }
            $stmt->close();
            header("Location: multisatuan.php");
            exit;
        }
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    $stmt = $conn->prepare("DELETE FROM produk_satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Harga satuan berhasil dihapus'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
    }
    $stmt->close();
    header("Location: multisatuan.php");
    exit;
} elseif (isset($_GET['action']) && $_GET['action'] == 'set_default') {
    $id = $_GET['id'];

    // First, get the produk_id for this unit
    $stmt = $conn->prepare("SELECT produk_id FROM produk_satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $produk_id = $row['produk_id'];
    $stmt->close();

    // Reset all defaults for this product
    $stmt = $conn->prepare("UPDATE produk_satuan SET is_default=0 WHERE produk_id=?");
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $stmt->close();

    // Set this one as default
    $stmt = $conn->prepare("UPDATE produk_satuan SET is_default=1 WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan default berhasil diubah'];
    header("Location: multisatuan.php");
    exit;
}

$conn->close();
?>