<?php
/**
 * Stock Mutation Helper
 * Mencatat seluruh pergerakan barang masuk, barang keluar, dan saldo akhir
 * ke tabel riwayat_mutasi_stok secara real-time.
 */

require_once __DIR__ . '/schema_helper.php';

if (!function_exists('logStockMutation')) {
    function logStockMutation($conn, $produk_id, $jenis_transaksi, $nomor_referensi, $qty_masuk, $qty_keluar, $saldo_akhir, $satuan = 'pcs', $keterangan = '', $user_id = null, $nama_user = null) {
        if (!$conn || !$produk_id) {
            return false;
        }

        ensureMasterPosSchema($conn);

        if ($user_id === null) {
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        }
        if ($nama_user === null) {
            $nama_user = $_SESSION['username'] ?? 'Sistem';
        }

        $qty_masuk = max(0, (float)$qty_masuk);
        $qty_keluar = max(0, (float)$qty_keluar);
        $saldo_akhir = (float)$saldo_akhir;
        $satuan = trim((string)$satuan) ?: 'pcs';
        $nomor_referensi = trim((string)$nomor_referensi);
        $keterangan = trim((string)$keterangan);

        $stmt = $conn->prepare("INSERT INTO riwayat_mutasi_stok 
            (produk_id, tanggal, jenis_transaksi, nomor_referensi, qty_masuk, qty_keluar, saldo_akhir, satuan, user_id, nama_user, keterangan) 
            VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            error_log("Failed to prepare stock mutation: " . $conn->error);
            return false;
        }

        $stmt->bind_param("issdddssss", $produk_id, $jenis_transaksi, $nomor_referensi, $qty_masuk, $qty_keluar, $saldo_akhir, $satuan, $user_id, $nama_user, $keterangan);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }
}

