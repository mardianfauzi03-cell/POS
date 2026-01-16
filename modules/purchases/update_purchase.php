<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id         = (int)$_POST['id'];
    $pemasok_id = (int)$_POST['pemasok_id'];
    $produk_id  = (int)$_POST['produk_id'];
    $jumlah     = (int)$_POST['jumlah'];
    $biaya      = (float)$_POST['biaya'];

    $stmt = $conn->prepare("UPDATE pembelian SET pemasok_id = ?, produk_id = ?, jumlah = ?, biaya = ?, total_biaya = (? * ?) WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param('iiidiii', $pemasok_id, $produk_id, $jumlah, $biaya, $jumlah, $biaya, $id);
        if ($stmt->execute()) {
            echo "<script>alert('Pembelian berhasil diupdate'); window.location='purchases.php';</script>";
        } else {
            echo "Error: Gagal mengupdate pembelian.";
        }
        $stmt->close();
    } else {
        echo "Error: " . $conn->error;
    }
}
?>