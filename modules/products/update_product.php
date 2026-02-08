<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

    // Ambil data lama untuk fallback (misal form lama tidak kirim kode/barcode)
    $stmtCurrent = $conn->prepare("SELECT kode, kode_bar FROM produk WHERE id = ?");
    $stmtCurrent->bind_param('i', $id);
    $stmtCurrent->execute();
    $current = $stmtCurrent->get_result()->fetch_assoc();
    $stmtCurrent->close();

    $kode = isset($_POST['kode']) ? trim($_POST['kode']) : ($current['kode'] ?? '');
    $name = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $barcode = isset($_POST['kode_bar']) ? trim($_POST['kode_bar']) : ($current['kode_bar'] ?? '');
    $kategori_id = isset($_POST['kategori_id']) ? (int) $_POST['kategori_id'] : 0;
    $cost_price = isset($_POST['harga_beli']) ? floatval($_POST['harga_beli']) : 0;
    $price = isset($_POST['harga_jual']) ? floatval($_POST['harga_jual']) : 0;
    $stock = isset($_POST['stok']) ? (int) $_POST['stok'] : 0;
    $satuan_default = isset($_POST['satuan_default']) && !empty($_POST['satuan_default']) ? trim($_POST['satuan_default']) : 'pcs';

    // Validation
    if ($id <= 0 || $kode === '' || $name === '' || $kategori_id <= 0 || $cost_price <= 0 || $price <= 0 || $stock < 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '⚠️ Data tidak valid. Pastikan semua field diisi dengan benar.'
        ];
        header('Location: products.php');
        exit;
    }

    // Guard: jual tidak boleh lebih kecil dari modal
    if ($price < $cost_price) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Harga jual tidak boleh lebih kecil dari harga modal. Harga jual (Rp ' . number_format($price, 0, ',', '.') . ') harus lebih besar atau sama dengan harga modal (Rp ' . number_format($cost_price, 0, ',', '.') . ')'
        ];
        header('Location: products.php');
        exit;
    }

    // Use prepared statement for security
    $stmt = $conn->prepare("UPDATE produk SET kode = ?, nama = ?, kode_bar = ?, kategori_id = ?, harga_beli = ?, harga_jual = ?, stok = ?, satuan_default = ? WHERE id = ?");
    $stmt->bind_param("sssiddisi", $kode, $name, $barcode, $kategori_id, $cost_price, $price, $stock, $satuan_default, $id);
    
    if ($stmt->execute()) {
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => '✅ Produk berhasil diupdate'
        ];
        header('Location: products.php');
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Gagal memperbarui produk: ' . $stmt->error
        ];
        header('Location: products.php');
    }
    $stmt->close();
}
?>