<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ensure kode_bar column exists
    $chk = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$chk || $chk->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }

    $id = intval($_POST['id'] ?? 0);
    $kode = trim($_POST['kode'] ?? '');
    $kode_bar = trim($_POST['kode_bar'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $harga_beli = floatval($_POST['harga_beli'] ?? 0);
    $harga_jual = floatval($_POST['harga_jual'] ?? 0);
    $stok = intval($_POST['stok'] ?? 0);
    $satuan_default = isset($_POST['satuan_default']) && !empty($_POST['satuan_default']) ? trim($_POST['satuan_default']) : 'pcs';

    if ($id <= 0 || empty($kode) || empty($nama) || $harga_beli <= 0 || $harga_jual <= 0 || $stok < 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Data tidak valid. Pastikan semua field diisi dengan benar.'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Guard: jual tidak boleh lebih kecil dari modal
    if ($harga_jual < $harga_beli) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Harga jual tidak boleh lebih kecil dari harga modal. Harga jual (Rp ' . number_format($harga_jual, 0, ',', '.') . ') harus lebih besar atau sama dengan harga modal (Rp ' . number_format($harga_beli, 0, ',', '.') . ')'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Check kode uniqueness (ignore current record)
    $pk = $conn->prepare("SELECT id FROM produk WHERE kode = ? AND id <> ? LIMIT 1");
    $pk->bind_param("si", $kode, $id);
    $pk->execute();
    $pk->store_result();
    if ($pk->num_rows > 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Kode produk sudah digunakan.'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Check kode_bar uniqueness if provided
    if (!empty($kode_bar)) {
        $pb = $conn->prepare("SELECT id FROM produk WHERE kode_bar = ? AND id <> ? LIMIT 1");
        $pb->bind_param("si", $kode_bar, $id);
        $pb->execute();
        $pb->store_result();
        if ($pb->num_rows > 0) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => '❌ Barcode/kode_bar sudah digunakan.'
            ];
            echo "<script>window.location='products.php';</script>";
            exit;
        }
    }

    $stmt = $conn->prepare("UPDATE produk SET kode = ?, kode_bar = ?, nama = ?, harga_beli = ?, harga_jual = ?, stok = ?, satuan_default = ? WHERE id = ?");
    $stmt->bind_param("sssddisi", $kode, $kode_bar, $nama, $harga_beli, $harga_jual, $stok, $satuan_default, $id);

    if ($stmt->execute()) {
        // Sync default satuan price with updated harga_jual
        $satuan_default_name = $satuan_default ?: 'pcs';
        $satuan_id = null;
        $check_satuan = $conn->prepare("SELECT id FROM satuan WHERE LOWER(nama_satuan) = LOWER(?) LIMIT 1");
        $check_satuan->bind_param("s", $satuan_default_name);
        $check_satuan->execute();
        $result_satuan = $check_satuan->get_result();
        if ($result_satuan && $result_satuan->num_rows > 0) {
            $satuan_id = (int)$result_satuan->fetch_assoc()['id'];
        } else {
            $colCheckBerat = $conn->query("SHOW COLUMNS FROM satuan LIKE 'berat_kg'");
            if ($colCheckBerat && $colCheckBerat->num_rows > 0) {
                $stmt_new_satuan = $conn->prepare("INSERT INTO satuan (nama_satuan, berat_kg, konversi, is_active) VALUES (?, 1, 1, 1)");
                $stmt_new_satuan->bind_param("s", $satuan_default_name);
            } else {
                $stmt_new_satuan = $conn->prepare("INSERT INTO satuan (nama_satuan, konversi, is_active) VALUES (?, 1, 1)");
                $stmt_new_satuan->bind_param("s", $satuan_default_name);
            }
            if ($stmt_new_satuan->execute()) {
                $satuan_id = (int)$conn->insert_id;
            }
            $stmt_new_satuan->close();
        }
        $check_satuan->close();

        if ($satuan_id) {
            // Reset defaults then upsert default unit with updated harga_jual
            $conn->query("UPDATE produk_satuan SET is_default = 0 WHERE produk_id = $id");
            $stmt_ps = $conn->prepare("INSERT INTO produk_satuan (produk_id, satuan_id, harga_jual, is_default, barcode) VALUES (?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE harga_jual = VALUES(harga_jual), is_default = 1, barcode = VALUES(barcode), updated_at = CURRENT_TIMESTAMP");
            $stmt_ps->bind_param("iids", $id, $satuan_id, $harga_jual, $kode_bar);
            $stmt_ps->execute();
            $stmt_ps->close();
        }
        // Log aktivitas
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        if ($user_id) {
            logProduct($conn, $user_id, 'Edit', $kode, $nama, $id);
        }
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => '✓ Produk berhasil diupdate'
        ];
        echo "<script>window.location='products.php';</script>";
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Gagal update: ' . $stmt->error
        ];
        echo "<script>window.location='products.php';</script>";
    }
    $stmt->close();
    
} else {
    header("Location: products.php");
}
?>
