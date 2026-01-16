<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Ambil input (nama field form mengikuti halaman purchases.php)
    $supplier_id = (int)($_POST['supplier_id'] ?? 0);
    $product_id  = (int)($_POST['product_id'] ?? 0);
    $quantity    = (int)($_POST['quantity'] ?? 0);
    $cost        = (float)($_POST['cost'] ?? 0);
    $action      = $_POST['action'] ?? 'save';

    // Validasi sederhana
    if ($supplier_id <= 0 || $product_id <= 0 || $quantity <= 0 || $cost < 0) {
        echo "<script>alert('Data tidak valid'); window.location='purchases.php';</script>";
        exit;
    }

    // 1) Insert ke tabel pembelian dengan kolom yang benar (pemasok_id, produk_id, jumlah, biaya)
    $stmt = $conn->prepare("INSERT INTO pembelian (pemasok_id, produk_id, jumlah, biaya, total_biaya) VALUES (?, ?, ?, ?, (? * ?))");
    if ($stmt) {
        $stmt->bind_param('iiidii', $supplier_id, $product_id, $quantity, $cost, $quantity, $cost);
        $ok = $stmt->execute();
        $insertId = $stmt->insert_id;
        $stmt->close();
    } else {
        echo "Error: " . $conn->error;
        exit;
    }

    if ($ok) {
        // 2) Update stok produk (kolom yang benar adalah 'stok')
        $stmt2 = $conn->prepare("UPDATE produk SET stok = stok + ? , harga_beli = ? WHERE id = ?");
        if ($stmt2) {
            $stmt2->bind_param('idi', $quantity, $cost, $product_id);
            $stmt2->execute();
            $stmt2->close();
        }

        // 3) Jika perlu simpan data untuk cetak struk
        if ($action === 'save_print') {
            $supplier_name = '';
            $product_name  = '';
            if ($res = $conn->query("SELECT nama FROM suppliers WHERE id = {$supplier_id} LIMIT 1")) {
                if ($r = $res->fetch_assoc()) { $supplier_name = $r['nama'] ?? ''; }
                $res->close();
            }
            if ($res = $conn->query("SELECT nama FROM produk WHERE id = {$product_id} LIMIT 1")) {
                if ($r = $res->fetch_assoc()) { $product_name = $r['nama'] ?? ''; }
                $res->close();
            }
            $_SESSION['last_purchase'] = [
                'id'       => $insertId,
                'supplier' => $supplier_name,
                'product'  => $product_name,
                'quantity' => $quantity,
                'cost'     => $cost,
                'total'    => $quantity * $cost,
                'date'     => date('Y-m-d H:i:s')
            ];
        }

        $message = ($action === 'save_print') ? 'Pembelian berhasil! Struk siap dicetak.' : 'Pembelian berhasil disimpan.';
        echo "<script>alert('$message'); window.location='purchases.php';</script>";
    } else {
        echo "Error saat menyimpan pembelian.";
    }
}
?>