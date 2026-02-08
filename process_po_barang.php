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
        // Hapus PO
        $po_id = intval($_GET['id'] ?? 0);
        
        $conn->begin_transaction();
        
        // Hapus detail PO terlebih dahulu
        $delete_detail = "DELETE FROM po_barang_detail WHERE po_id = ?";
        $stmt = $conn->prepare($delete_detail);
        $stmt->bind_param("i", $po_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus detail PO: " . $stmt->error);
        }
        
        // Hapus PO
        $delete_po = "DELETE FROM po_barang WHERE id = ?";
        $stmt = $conn->prepare($delete_po);
        $stmt->bind_param("i", $po_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menghapus PO: " . $stmt->error);
        }
        
        $conn->commit();
        
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'PO berhasil dihapus'];
        header("Location: po_barang.php");
        exit;
    }
    else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $post_action = $_POST['action'] ?? 'create';
        
        if ($post_action === 'update') {
            // Update PO yang sudah ada
            $po_id = intval($_POST['po_id'] ?? 0);
            $supplier_id = intval($_POST['supplier_id'] ?? 0);
            $tanggal_po = $_POST['tanggal_po'] ?? date('Y-m-d');
            $keterangan = $_POST['keterangan'] ?? '';
            $user_id = intval($_SESSION['user_id'] ?? 0);
            
            // Get existing PO first
            $check_query = "SELECT * FROM po_barang WHERE id = ? AND status = 'Draft'";
            $stmt = $conn->prepare($check_query);
            $stmt->bind_param("i", $po_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                throw new Exception("PO tidak ditemukan atau bukan Draft");
            }
            
            $conn->begin_transaction();
            
            // Collect items from POST
            $produk_ids = $_POST['produk_id'] ?? [];
            $jumlah_arr = $_POST['jumlah'] ?? [];
            $satuan_arr = $_POST['satuan'] ?? [];
            $harga_satuan_arr = $_POST['harga_satuan'] ?? [];
            
            if (empty($produk_ids)) {
                throw new Exception("Minimal harus ada 1 barang dalam PO");
            }
            
            // Calculate total
            $total_harga = 0;
            foreach ($produk_ids as $idx => $pid) {
                $jumlah = floatval($jumlah_arr[$idx] ?? 0);
                $harga = floatval($harga_satuan_arr[$idx] ?? 0);
                $total_harga += ($jumlah * $harga);
            }
            
            // Update PO header
            $update_po = "UPDATE po_barang SET supplier_id = ?, tanggal_po = ?, total_harga = ?, keterangan = ? WHERE id = ?";
            $stmt = $conn->prepare($update_po);
            $stmt->bind_param("isdsi", $supplier_id, $tanggal_po, $total_harga, $keterangan, $po_id);
            if (!$stmt->execute()) {
                throw new Exception("Error mengupdate PO: " . $stmt->error);
            }
            
            // Delete existing detail
            $delete_detail = "DELETE FROM po_barang_detail WHERE po_id = ?";
            $stmt = $conn->prepare($delete_detail);
            $stmt->bind_param("i", $po_id);
            if (!$stmt->execute()) {
                throw new Exception("Error menghapus detail lama: " . $stmt->error);
            }
            
            // Insert new details
            $insert_detail = "INSERT INTO po_barang_detail (po_id, produk_id, jumlah, satuan, harga_satuan, subtotal) 
                             VALUES (?, ?, ?, ?, ?, ?)";
            
            foreach ($produk_ids as $idx => $produk_id) {
                $produk_id = intval($produk_id);
                $jumlah = floatval($jumlah_arr[$idx] ?? 0);
                $satuan = $satuan_arr[$idx] ?? 'unit';
                $harga_satuan = floatval($harga_satuan_arr[$idx] ?? 0);
                $subtotal = $jumlah * $harga_satuan;
                
                $stmt = $conn->prepare($insert_detail);
                $stmt->bind_param("iidsdd", $po_id, $produk_id, $jumlah, $satuan, $harga_satuan, $subtotal);
                if (!$stmt->execute()) {
                    throw new Exception("Error menyimpan detail PO: " . $stmt->error);
                }
            }
            
            $conn->commit();
            
            $_SESSION['alert'] = [
                'type' => 'success',
                'message' => 'PO berhasil diupdate'
            ];
            
            header("Location: po_barang.php?tab=list");
            exit;
        }
        
        // Buat PO baru
        $supplier_id = intval($_POST['supplier_id'] ?? 0);
        $tanggal_po = $_POST['tanggal_po'] ?? date('Y-m-d');
        $keterangan = $_POST['keterangan'] ?? '';
        $items_json = $_POST['items_json'] ?? '[]';
        $user_id = intval($_SESSION['user_id'] ?? 0);
        
        if ($supplier_id <= 0) {
            throw new Exception("Supplier tidak valid");
        }
        
        $items = json_decode($items_json, true);
        if (empty($items)) {
            throw new Exception("Tidak ada produk dalam PO");
        }
        
        // Generate nomor PO
        $tanggal_format = date('Ymd', strtotime($tanggal_po));
        $nomor_po = 'PO' . $tanggal_format;
        
        // Hitung counter untuk hari ini
        $counter_query = "SELECT COUNT(*) as count FROM po_barang WHERE DATE(tanggal_po) = ?";
        $stmt = $conn->prepare($counter_query);
        $stmt->bind_param("s", $tanggal_po);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $counter = $row['count'] + 1;
        $nomor_po .= str_pad($counter, 4, '0', STR_PAD_LEFT);
        
        // Hitung total harga
        $total_harga = array_reduce($items, function($sum, $item) {
            return $sum + ($item['jumlah'] * $item['harga_satuan']);
        }, 0);
        
        $conn->begin_transaction();
        
        // Insert PO
        $insert_po = "INSERT INTO po_barang (nomor_po, supplier_id, tanggal_po, total_harga, keterangan, dibuat_oleh, status) 
                      VALUES (?, ?, ?, ?, ?, ?, 'Draft')";
        $stmt = $conn->prepare($insert_po);
        $stmt->bind_param("sisdss", $nomor_po, $supplier_id, $tanggal_po, $total_harga, $keterangan, $user_id);
        if (!$stmt->execute()) {
            throw new Exception("Error menyimpan PO: " . $stmt->error);
        }
        
        $po_id = $conn->insert_id;
        
        // Insert PO detail
        $insert_detail = "INSERT INTO po_barang_detail (po_id, produk_id, jumlah, satuan, harga_satuan, subtotal) 
                         VALUES (?, ?, ?, ?, ?, ?)";
        
        foreach ($items as $item) {
            $produk_id = intval($item['produk_id']);
            $jumlah = floatval($item['jumlah']);
            $satuan = $item['satuan'];
            $harga_satuan = floatval($item['harga_satuan']);
            $subtotal = floatval($item['subtotal']);
            
            $stmt = $conn->prepare($insert_detail);
            $stmt->bind_param("iidsdd", $po_id, $produk_id, $jumlah, $satuan, $harga_satuan, $subtotal);
            if (!$stmt->execute()) {
                throw new Exception("Error menyimpan detail PO: " . $stmt->error);
            }
        }
        
        // Log aktivitas
        $log_desc = "Membuat PO Barang #" . $nomor_po;
        $log_query = "INSERT INTO log_aktivitas (pengguna_id, deskripsi, tabel, tabel_id) VALUES (?, ?, 'po_barang', ?)";
        $stmt = $conn->prepare($log_query);
        $stmt->bind_param("isi", $user_id, $log_desc, $po_id);
        $stmt->execute();
        
        $conn->commit();
        
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'PO berhasil dibuat dengan nomor: ' . $nomor_po
        ];
        
        header("Location: po_barang.php?tab=list");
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
    
    header("Location: po_barang.php");
    exit;
}
?>
