<?php
/**
 * Helper Functions untuk Log Aktivitas
 * Gunakan fungsi ini untuk mencatat semua aktivitas pengguna di sistem
 */

/**
 * Catat aktivitas pengguna ke database
 * 
 * @param mysqli $conn - Koneksi database
 * @param int $pengguna_id - ID pengguna yang melakukan aktivitas
 * @param string $deskripsi - Deskripsi aktivitas (Tambah, Edit, Hapus, dll)
 * @param string $tabel - Nama tabel yang terkait
 * @param int|null $tabel_id - ID record yang terkait (opsional)
 * @return bool - True jika berhasil, false jika gagal
 */
require_once __DIR__ . '/tenant_helper.php';

function logActivity($conn, $pengguna_id, $deskripsi, $tabel, $tabel_id = null) {
    try {
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) {
            error_log("Log Activity skipped: invalid tenant/store context (tenant_id=$tenantId, store_id=$storeId)");
            return false;
        }

        $sql = "INSERT INTO log_aktivitas (tenant_id, store_id, pengguna_id, deskripsi, tabel, tabel_id) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        
        if (!$stmt) {
            error_log("Log Activity Error: " . $conn->error);
            return false;
        }
        
        $uidInt = (int)$pengguna_id;
        $tidInt = $tabel_id !== null ? (int)$tabel_id : null;
        $stmt->bind_param("iiissi", $tenantId, $storeId, $uidInt, $deskripsi, $tabel, $tidInt);
        $result = $stmt->execute();
        if (!$result) {
            error_log("Log Activity Execute Error: " . $stmt->error);
        }
        $stmt->close();
        
        return $result;
    } catch (Exception $e) {
        error_log("Log Activity Exception: " . $e->getMessage());
        return false;
    }
}

/**
 * Catat aktivitas login
 */
function logLogin($conn, $pengguna_id, $username) {
    return logActivity($conn, $pengguna_id, "Login ke sistem - $username", "pengguna", $pengguna_id);
}

/**
 * Catat aktivitas logout
 */
function logLogout($conn, $pengguna_id, $username) {
    return logActivity($conn, $pengguna_id, "Logout dari sistem - $username", "pengguna", $pengguna_id);
}

/**
 * Catat aktivitas penjualan
 */
function logSale($conn, $pengguna_id, $nomor_struk, $total) {
    $deskripsi = "Penjualan baru - Struk: $nomor_struk, Total: Rp " . number_format($total, 0, ',', '.');
    return logActivity($conn, $pengguna_id, $deskripsi, "penjualan", null);
}

/**
 * Catat aktivitas pembayaran piutang
 */
function logPayment($conn, $pengguna_id, $nomor_struk, $jumlah_bayar) {
    $deskripsi = "Pembayaran piutang - Struk: $nomor_struk, Bayar: Rp " . number_format($jumlah_bayar, 0, ',', '.');
    return logActivity($conn, $pengguna_id, $deskripsi, "pembayaran_piutang", null);
}

/**
 * Catat aktivitas produk
 */
function logProduct($conn, $pengguna_id, $action, $kode_produk, $nama_produk, $produk_id = null) {
    $deskripsi = "$action produk - [$kode_produk] $nama_produk";
    return logActivity($conn, $pengguna_id, $deskripsi, "produk", $produk_id);
}

/**
 * Catat aktivitas supplier
 */
function logSupplier($conn, $pengguna_id, $action, $nama_supplier, $supplier_id = null) {
    $deskripsi = "$action supplier - $nama_supplier";
    return logActivity($conn, $pengguna_id, $deskripsi, "supplier", $supplier_id);
}

/**
 * Catat aktivitas pembelian
 */
function logPurchase($conn, $pengguna_id, $action, $nomor_pembelian, $total = 0) {
    if ($total > 0) {
        $deskripsi = "$action pembelian - No: $nomor_pembelian, Total: Rp " . number_format($total, 0, ',', '.');
    } else {
        $deskripsi = "$action pembelian - No: $nomor_pembelian";
    }
    return logActivity($conn, $pengguna_id, $deskripsi, "pembelian", null);
}

/**
 * Catat aktivitas pengguna
 */
function logUser($conn, $pengguna_id, $action, $nama_pengguna, $target_user_id = null) {
    $deskripsi = "$action pengguna - $nama_pengguna";
    return logActivity($conn, $pengguna_id, $deskripsi, "pengguna", $target_user_id);
}

/**
 * Catat aktivitas pelanggan
 */
function logCustomer($conn, $pengguna_id, $action, $nama_pelanggan, $customer_id = null) {
    $deskripsi = "$action pelanggan - $nama_pelanggan";
    return logActivity($conn, $pengguna_id, $deskripsi, "pelanggan", $customer_id);
}

/**
 * Catat aktivitas pengeluaran
 */
function logExpense($conn, $pengguna_id, $action, $nomor_pengeluaran, $kategori, $jumlah = 0) {
    if ($jumlah > 0) {
        $deskripsi = "$action pengeluaran - No: $nomor_pengeluaran, Kategori: $kategori, Jumlah: Rp " . number_format($jumlah, 0, ',', '.');
    } else {
        $deskripsi = "$action pengeluaran - No: $nomor_pengeluaran, Kategori: $kategori";
    }
    return logActivity($conn, $pengguna_id, $deskripsi, "pengeluaran", null);
}

/**
 * Catat aktivitas penyesuaian stok
 */
function logStockAdjustment($conn, $pengguna_id, $kode_produk, $nama_produk, $jenis, $jumlah) {
    $deskripsi = "Penyesuaian stok - [$kode_produk] $nama_produk, $jenis: $jumlah";
    return logActivity($conn, $pengguna_id, $deskripsi, "penyesuaian_stok", null);
}

/**
 * Catat aktivitas pengaturan
 */
function logSettings($conn, $pengguna_id, $action) {
    $deskripsi = "$action pengaturan sistem";
    return logActivity($conn, $pengguna_id, $deskripsi, "pengaturan", null);
}

/**
 * Catat aktivitas backup database
 */
function logBackup($conn, $pengguna_id, $filename) {
    $deskripsi = "Backup database - File: $filename";
    return logActivity($conn, $pengguna_id, $deskripsi, "backup", null);
}
