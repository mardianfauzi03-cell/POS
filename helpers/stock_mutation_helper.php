<?php
/**
 * Stock Mutation Helper
 * Mencatat seluruh pergerakan barang masuk, barang keluar, dan saldo akhir
 * ke tabel riwayat_mutasi_stok secara real-time.
 */

require_once __DIR__ . '/schema_helper.php';
require_once __DIR__ . '/tenant_helper.php';

if (!function_exists('logStockMutation')) {
    function logStockMutation($conn, $produk_id, $jenis_transaksi, $nomor_referensi, $qty_masuk, $qty_keluar, $saldo_akhir, $satuan = 'pcs', $keterangan = '', $user_id = null, $nama_user = null) {
        $produk_id = (int)$produk_id;
        if (!$conn || $produk_id <= 0) {
            return false;
        }

        ensureMasterPosSchema($conn);

        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) {
            error_log("logStockMutation rejected: invalid tenant/store context (tenant_id=$tenantId, store_id=$storeId)");
            return false;
        }

        // Validasi produk benar-benar milik tenant & toko aktif
        $chkProd = $conn->prepare("SELECT id FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        if (!$chkProd) {
            error_log("logStockMutation product check prepare failed: " . $conn->error);
            return false;
        }
        $chkProd->bind_param("iii", $produk_id, $tenantId, $storeId);
        $chkProd->execute();
        $prodOk = $chkProd->get_result()->num_rows > 0;
        $chkProd->close();
        if (!$prodOk) {
            error_log("logStockMutation rejected: product $produk_id does not belong to tenant=$tenantId store=$storeId");
            return false;
        }

        if ($user_id === null) {
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        }
        $user_id_int = $user_id !== null ? (int)$user_id : null;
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
            (tenant_id, store_id, produk_id, tanggal, jenis_transaksi, nomor_referensi, qty_masuk, qty_keluar, saldo_akhir, satuan, user_id, nama_user, keterangan) 
            VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            error_log("Failed to prepare stock mutation: " . $conn->error);
            return false;
        }

        $stmt->bind_param("iiissdddsiss", $tenantId, $storeId, $produk_id, $jenis_transaksi, $nomor_referensi, $qty_masuk, $qty_keluar, $saldo_akhir, $satuan, $user_id_int, $nama_user, $keterangan);
        $res = $stmt->execute();
        if (!$res) {
            error_log("Failed to execute stock mutation: " . $stmt->error);
        }
        $stmt->close();
        return $res;
    }
}

