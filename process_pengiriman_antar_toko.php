<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once 'config/db.php';

// Cek role (case insensitive)
if (strtolower($_SESSION['role']) !== 'admin') {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Anda tidak memiliki akses'];
    header("Location: index.php");
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? null;

try {
    if ($action === 'delete') {
        // Hapus pengiriman (batalkan pengiriman yang belum diterima)
        $pengiriman_id = intval($_GET['id'] ?? 0);
        
        // Cek status pengiriman
        $check_query = "SELECT status FROM pengiriman_antar_toko WHERE id = ?";
        $stmt = $conn->prepare($check_query);
        $stmt->bind_param("i", $pengiriman_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $pengiriman = $result->fetch_assoc();
        
        if (!$pengiriman) {
            throw new Exception("Pengiriman tidak ditemukan");
        }
        
        if ($pengiriman['status'] !== 'Draft') {
            throw new Exception("Hanya pengiriman dengan status Draft yang dapat dihapus");
        }
        
        $conn->begin_transaction();
        
        // Hapus detail pengiriman
        $delete_detail = "DELETE FROM pengiriman_antar_toko_detail WHERE pengiriman_id = ?";
        $stmt = $conn->prepare($delete_detail);
        $stmt->bind_param("i", $pengiriman_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus detail pengiriman: " . $stmt->error);
        }
        
        // Hapus pengiriman
        $delete_pengiriman = "DELETE FROM pengiriman_antar_toko WHERE id = ?";
        $stmt = $conn->prepare($delete_pengiriman);
        $stmt->bind_param("i", $pengiriman_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus pengiriman: " . $stmt->error);
        }
        
        $conn->commit();
        
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Pengiriman berhasil dihapus'];
        header("Location: pengiriman_antar_toko.php");
        exit;
    } 
    else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Buat pengiriman baru
        $toko_asal = $_POST['toko_asal'] ?? '';
        $toko_tujuan = $_POST['toko_tujuan'] ?? '';
        $tanggal_pengiriman = $_POST['tanggal_pengiriman'] ?? date('Y-m-d');
        $keterangan = $_POST['keterangan'] ?? '';
        $items_json = $_POST['items_json'] ?? '[]';
        $user_id = intval($_SESSION['user_id'] ?? 0);
        
        if (!$toko_asal || !$toko_tujuan) {
            throw new Exception("Toko asal dan toko tujuan wajib diisi");
        }
        
        if ($toko_asal === $toko_tujuan) {
            throw new Exception("Toko asal dan toko tujuan harus berbeda");
        }
        
        $items = json_decode($items_json, true);
        if (empty($items)) {
            throw new Exception("Tidak ada produk dalam pengiriman");
        }
        
        // Validasi stok sebelum proses
        foreach ($items as $item) {
            $produk_id = intval($item['produk_id']);
            $jumlah = floatval($item['jumlah']);
            
            $stok_query = "SELECT stok FROM produk WHERE id = ?";
            $stmt = $conn->prepare($stok_query);
            $stmt->bind_param("i", $produk_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $produk = $result->fetch_assoc();
            
            if (!$produk || $produk['stok'] < $jumlah) {
                throw new Exception("Stok produk tidak cukup untuk pengiriman");
            }
        }
        
        // Generate nomor pengiriman
        $tanggal_format = date('Ymd', strtotime($tanggal_pengiriman));
        $nomor_pengiriman = 'PGR' . $tanggal_format;
        
        // Hitung counter untuk hari ini
        $counter_query = "SELECT COUNT(*) as count FROM pengiriman_antar_toko WHERE DATE(tanggal_pengiriman) = ?";
        $stmt = $conn->prepare($counter_query);
        $stmt->bind_param("s", $tanggal_pengiriman);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $counter = $row['count'] + 1;
        $nomor_pengiriman .= str_pad($counter, 4, '0', STR_PAD_LEFT);
        
        // Hitung total jumlah
        $total_jumlah = array_reduce($items, function($sum, $item) {
            return $sum + floatval($item['jumlah']);
        }, 0);
        
        $conn->begin_transaction();
        
        // Insert pengiriman
        $insert_pengiriman = "INSERT INTO pengiriman_antar_toko 
                             (nomor_pengiriman, toko_asal, toko_tujuan, tanggal_pengiriman, total_jumlah, keterangan, dibuat_oleh, status) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, 'Dikirim')";
        $stmt = $conn->prepare($insert_pengiriman);
        $stmt->bind_param("ssssdsi", $nomor_pengiriman, $toko_asal, $toko_tujuan, $tanggal_pengiriman, $total_jumlah, $keterangan, $user_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menyimpan pengiriman: " . $stmt->error);
        }
        
        $pengiriman_id = $conn->insert_id;
        
        // Insert pengiriman detail dan kurangi stok
        $insert_detail = "INSERT INTO pengiriman_antar_toko_detail 
                         (pengiriman_id, produk_id, jumlah, satuan, harga_per_unit, subtotal) 
                         VALUES (?, ?, ?, ?, ?, ?)";
        
        $update_stok = "UPDATE produk SET stok = stok - ? WHERE id = ?";
        
        $insert_log = "INSERT INTO log_pengurangan_stok 
                      (produk_id, jumlah_dikurangi, alasan, referensi_id, referensi_tipe, keterangan) 
                      VALUES (?, ?, 'Pengiriman_Antar_Toko', ?, 'pengiriman_antar_toko', ?)";
        
        foreach ($items as $item) {
            $produk_id = intval($item['produk_id']);
            $jumlah = floatval($item['jumlah']);
            $satuan = $item['satuan'];
            $harga_per_unit = floatval($item['harga_per_unit']);
            $subtotal = floatval($item['subtotal']);
            
            // Insert detail pengiriman
            $stmt = $conn->prepare($insert_detail);
            $stmt->bind_param("iidsdd", $pengiriman_id, $produk_id, $jumlah, $satuan, $harga_per_unit, $subtotal);
            if (!$stmt->execute()) {
                throw new Exception("Error menyimpan detail pengiriman: " . $stmt->error);
            }
            
            // Kurangi stok
            $stmt = $conn->prepare($update_stok);
            $stmt->bind_param("di", $jumlah, $produk_id);
            if (!$stmt->execute()) {
                throw new Exception("Error mengupdate stok: " . $stmt->error);
            }
            
            // Log pengurangan stok
            $keterangan_log = "Pengiriman #" . $nomor_pengiriman . " ke " . $toko_tujuan;
            $stmt = $conn->prepare($insert_log);
            $stmt->bind_param("idis", $produk_id, $jumlah, $pengiriman_id, $keterangan_log);
            $stmt->execute();
        }
        
        // Log aktivitas
        $log_desc = "Membuat Pengiriman Antar Toko #" . $nomor_pengiriman . " dari " . $toko_asal . " ke " . $toko_tujuan;
        $log_query = "INSERT INTO log_aktivitas (pengguna_id, deskripsi, tabel, tabel_id) VALUES (?, ?, 'pengiriman_antar_toko', ?)";
        $stmt = $conn->prepare($log_query);
        $stmt->bind_param("isi", $user_id, $log_desc, $pengiriman_id);
        $stmt->execute();
        
        $conn->commit();
        
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'Pengiriman berhasil dibuat dengan nomor: ' . $nomor_pengiriman . ' dan stok telah dikurangi'
        ];
        
        header("Location: pengiriman_antar_toko.php?tab=list");
        exit;
    }

} catch (Exception $e) {
    if ($conn->in_transaction) {
        $conn->rollback();
    }
    
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Error: ' . $e->getMessage()
    ];
    
    header("Location: pengiriman_antar_toko.php");
    exit;
}
?>
