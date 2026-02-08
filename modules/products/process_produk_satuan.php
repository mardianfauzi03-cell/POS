<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check if this is from AJAX (editHargaSatuanModal) or form submission
    if (isset($_POST['produk_id']) && isset($_POST['satuan_id']) && isset($_POST['harga_jual'])) {
        // AJAX call from editHargaSatuanModal() - OLD FORMAT (backwards compatibility)
        header('Content-Type: application/json');
        
        error_log('process_produk_satuan.php AJAX call received');
        error_log('POST data: ' . json_encode($_POST));
        
        $produk_id = intval($_POST['produk_id']);
        $satuan_id = intval($_POST['satuan_id']);
        $harga_jual = intval($_POST['harga_jual']);
        
        error_log('Parsed values: produk_id=' . $produk_id . ', satuan_id=' . $satuan_id . ', harga_jual=' . $harga_jual);
        
        if ($produk_id <= 0 || $satuan_id <= 0 || $harga_jual <= 0) {
            error_log('Validation failed');
            echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
            exit;
        }
        
        // Update harga_jual for this satuan
        $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE produk_id = ? AND satuan_id = ?");
        $stmt->bind_param("iii", $harga_jual, $produk_id, $satuan_id);
        
        error_log('Executing query: UPDATE produk_satuan SET harga_jual = ' . $harga_jual . ' WHERE produk_id = ' . $produk_id . ' AND satuan_id = ' . $satuan_id);
        
        if ($stmt->execute()) {
            error_log('Update successful, affected rows: ' . $stmt->affected_rows);
            echo json_encode(['success' => true, 'message' => 'Harga satuan berhasil diupdate']);
        } else {
            error_log('Update failed: ' . $stmt->error);
            echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    } elseif (isset($_POST['ps_id']) && isset($_POST['harga_jual'])) {
        // NEW FORMAT - Edit harga dan barcode dari modal
        header('Content-Type: application/json');
        
        $ps_id = intval($_POST['ps_id']);
        $produk_id = intval($_POST['produk_id']);
        $harga_jual = intval($_POST['harga_jual']);
        $barcode = isset($_POST['barcode']) ? trim($_POST['barcode']) : '';
        
        if ($ps_id <= 0 || $harga_jual <= 0) {
            echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
            exit;
        }
        
        // Update harga_jual dan barcode
        if (!empty($barcode)) {
            $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, barcode = ? WHERE id = ?");
            $stmt->bind_param("isi", $harga_jual, $barcode, $ps_id);
        } else {
            $stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE id = ?");
            $stmt->bind_param("ii", $harga_jual, $ps_id);
        }
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Data satuan berhasil diupdate']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    }
    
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