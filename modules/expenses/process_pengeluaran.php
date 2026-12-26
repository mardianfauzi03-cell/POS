<?php
// JSON-only response guard (prevents HTML notices/warnings)
ini_set('display_errors', '0');
error_reporting(E_ALL);

while (ob_get_level() > 0) {
    ob_end_clean();
}
ob_start();

header('Content-Type: application/json; charset=utf-8');

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $message,
    ]);
    exit;
});

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Fatal error: ' . $error['message'],
        ]);
    }
});

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['loggedin'])) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

// Check menu access untuk expenses
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'expenses', $role)) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

// Handle different actions
$action = isset($_POST['action']) ? $_POST['action'] : '';

if ($action === 'add') {
    $userId = $_SESSION['user_id'] ?? null;
    addExpense($conn, $userId);
} elseif ($action === 'edit') {
    $userId = $_SESSION['user_id'] ?? null;
    editExpense($conn, $userId);
} elseif ($action === 'get_list') {
    getExpenseList($conn);
} elseif ($action === 'get_detail') {
    getExpenseDetail($conn);
} elseif ($action === 'delete') {
    deleteExpense($conn);
} elseif ($action === 'add_category') {
    addCategory($conn);
} elseif ($action === 'get_categories') {
    getCategories($conn);
}

function fetchAllAssoc($stmt) {
    $meta = $stmt->result_metadata();
    if (!$meta) {
        return [];
    }

    $row = [];
    $bind = [];
    while ($field = $meta->fetch_field()) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }

    call_user_func_array([$stmt, 'bind_result'], $bind);

    $results = [];
    while ($stmt->fetch()) {
        $results[] = array_map(function ($value) {
            return $value;
        }, $row);
    }

    return $results;
}

function addExpense($conn, $user_id) {
    $kategori = isset($_POST['kategori']) ? trim($_POST['kategori']) : '';
    $description = isset($_POST['description']) ? trim($_POST['description']) : '';
    $jumlah = isset($_POST['jumlah']) ? floatval($_POST['jumlah']) : 0;
    $metode_pembayaran = isset($_POST['metodeP']) ? trim($_POST['metodeP']) : 'cash';
    $tanggal = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : date('Y-m-d');
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

    // Validation
    if (empty($kategori) || empty($description) || $jumlah <= 0) {
        echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
        exit;
    }

    // Generate nomor pengeluaran
    $date_prefix = str_replace('-', '', $tanggal);
    $nomor_pengeluaran = 'PGR' . $date_prefix;

    // Check existing number (scoped to tenant & store)
    $tenantId = requireValidTenantContext(true);
    $storeId = (int)getCurrentStoreId();
    if ($storeId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid']);
        exit;
    }
    $check_query = "SELECT COUNT(*) as count FROM pengeluaran WHERE tenant_id = ? AND store_id = ? AND nomor_pengeluaran LIKE ?";
    $stmt = $conn->prepare($check_query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $pattern = $nomor_pengeluaran . '%';
    $stmt->bind_param('iis', $tenantId, $storeId, $pattern);
    $stmt->execute();
    $rows = fetchAllAssoc($stmt);
    $count = isset($rows[0]['count']) ? (int)$rows[0]['count'] + 1 : 1;
    $nomor_pengeluaran .= str_pad($count, 4, '0', STR_PAD_LEFT);
    $stmt->close();

    // Handle file upload
    $receipt_file = null;
    if (isset($_FILES['receiptFile']) && $_FILES['receiptFile']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['receiptFile']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'message' => 'Upload file bukti gagal. Pastikan ukuran file <= 5MB.']);
            exit;
        }

        $file_ext = strtolower(pathinfo($_FILES['receiptFile']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'pdf'];
        $allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];
        $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
        $detMime = $finfo ? @finfo_file($finfo, $_FILES['receiptFile']['tmp_name']) : '';
        if ($finfo) @finfo_close($finfo);
        if (!in_array($file_ext, $allowed, true) || ($detMime !== '' && !in_array($detMime, $allowedMimes, true))) {
            echo json_encode(['success' => false, 'message' => 'Format bukti tidak didukung. Gunakan JPG, PNG, atau PDF yang valid.']);
            exit;
        }
        if ($_FILES['receiptFile']['size'] > 5242880) {
            echo json_encode(['success' => false, 'message' => 'Ukuran file bukti melebihi batas maksimal 5MB.']);
            exit;
        }

        $relReceiptDir = getTenantUploadRelDir('receipts', $tenantId);
        $upload_dir = __DIR__ . '/../../' . $relReceiptDir . '/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $filename = 'receipt_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $file_ext;
        if (move_uploaded_file($_FILES['receiptFile']['tmp_name'], $upload_dir . $filename)) {
            $receipt_file = $relReceiptDir . '/' . $filename;
        }
    }

    // Insert to database
    $insert_query = "INSERT INTO pengeluaran (tenant_id, store_id, nomor_pengeluaran, kategori, description, jumlah, metode_pembayaran, tanggal_pengeluaran, receipt_file, notes, pengguna_id) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($insert_query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param('iisssdssssi', $tenantId, $storeId, $nomor_pengeluaran, $kategori, $description, $jumlah, $metode_pembayaran, $tanggal, $receipt_file, $notes, $user_id);
    
    if ($stmt->execute()) {
        // Log aktivitas
        logExpense($conn, $user_id, 'Tambah', $nomor_pengeluaran, $kategori, $jumlah);
        echo json_encode(['success' => true, 'message' => 'Pengeluaran berhasil ditambahkan']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal menambahkan pengeluaran: ' . $stmt->error]);
    }
    $stmt->close();
}

function editExpense($conn, $user_id) {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $kategori = isset($_POST['kategori']) ? trim($_POST['kategori']) : '';
    $description = isset($_POST['description']) ? trim($_POST['description']) : '';
    $jumlah = isset($_POST['jumlah']) ? floatval($_POST['jumlah']) : 0;
    $metode_pembayaran = isset($_POST['metodeP']) ? trim($_POST['metodeP']) : 'cash';
    $tanggal = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : date('Y-m-d');
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

    if ($id <= 0 || empty($kategori) || empty($description) || $jumlah <= 0) {
        echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
        exit;
    }

    $tenantId = requireValidTenantContext(true);
    $storeId = max(1, getCurrentStoreId());
    $update_query = "UPDATE pengeluaran SET kategori = ?, description = ?, jumlah = ?, metode_pembayaran = ?, tanggal_pengeluaran = ?, notes = ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
    
    $stmt = $conn->prepare($update_query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param('ssdsssiii', $kategori, $description, $jumlah, $metode_pembayaran, $tanggal, $notes, $id, $tenantId, $storeId);
    
    if ($stmt->execute()) {
        // Get nomor pengeluaran for log
        $get_nomor = "SELECT nomor_pengeluaran FROM pengeluaran WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $stmt2 = $conn->prepare($get_nomor);
        $stmt2->bind_param('iii', $id, $tenantId, $storeId);
        $stmt2->execute();
        $rows = fetchAllAssoc($stmt2);
        $nomor = isset($rows[0]['nomor_pengeluaran']) ? $rows[0]['nomor_pengeluaran'] : '';
        $stmt2->close();
        
        // Log aktivitas
        logExpense($conn, $user_id, 'Edit', $nomor, $kategori, $jumlah);
        echo json_encode(['success' => true, 'message' => 'Pengeluaran berhasil diperbarui']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal memperbarui pengeluaran: ' . $stmt->error]);
    }
    $stmt->close();
}

function getExpenseList($conn) {
    $start_date = isset($_POST['start_date']) ? trim($_POST['start_date']) : date('Y-m-01');
    $end_date = isset($_POST['end_date']) ? trim($_POST['end_date']) : date('Y-m-d');
    $category = isset($_POST['category']) ? trim($_POST['category']) : '';

    $tenantId = requireValidTenantContext(true);
    $storeId = max(1, getCurrentStoreId());
    $query = "SELECT p.id, p.nomor_pengeluaran, p.tanggal_pengeluaran, p.kategori, p.description, p.jumlah, p.metode_pembayaran, p.notes, pg.nama_pengguna AS username
              FROM pengeluaran p 
              LEFT JOIN pengguna pg ON p.pengguna_id = pg.id 
              WHERE p.tenant_id = ? AND p.store_id = ? AND DATE(p.tanggal_pengeluaran) BETWEEN ? AND ?";

    $params = [$tenantId, $storeId, $start_date, $end_date];
    $types = 'iiss';

    if (!empty($category)) {
        $query .= " AND p.kategori = ?";
        $params[] = $category;
        $types .= 's';
    }

    $query .= " ORDER BY p.tanggal_pengeluaran DESC";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $expenses = fetchAllAssoc($stmt);
    $total = 0;
    $count = 0;

    foreach ($expenses as $row) {
        $total += $row['jumlah'];
        $count++;
    }

    $average = $count > 0 ? $total / $count : 0;
    $max = 0;
    foreach ($expenses as $exp) {
        if ($exp['jumlah'] > $max) {
            $max = $exp['jumlah'];
        }
    }

    echo json_encode([
        'success' => true,
        'data' => $expenses,
        'total' => $total,
        'count' => $count,
        'average' => $average,
        'max' => $max
    ]);
    $stmt->close();
}

function getExpenseDetail($conn) {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
        exit;
    }

    $tenantId = requireValidTenantContext(true);
    $storeId = max(1, getCurrentStoreId());
    $query = "SELECT p.*, pg.nama_pengguna AS username FROM pengeluaran p 
              LEFT JOIN pengguna pg ON p.pengguna_id = pg.id 
              WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ?";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param('iii', $id, $tenantId, $storeId);
    $stmt->execute();
    $rows = fetchAllAssoc($stmt);

    if (count($rows) > 0) {
        $data = $rows[0];
        echo json_encode(['success' => true, 'data' => $data]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    }
    $stmt->close();
}

function deleteExpense($conn) {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $user_id = $_SESSION['user_id'] ?? null;

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
        exit;
    }

    // Get nomor pengeluaran, kategori, and receipt file before delete
    $tenantId = requireValidTenantContext(true);
    $storeId = max(1, getCurrentStoreId());
    $query = "SELECT nomor_pengeluaran, kategori, receipt_file FROM pengeluaran WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param('iii', $id, $tenantId, $storeId);
    $stmt->execute();
    $rows = fetchAllAssoc($stmt);
    
    $nomor_pengeluaran = '';
    $kategori = '';
    if (count($rows) > 0) {
        $row = $rows[0];
        $nomor_pengeluaran = $row['nomor_pengeluaran'];
        $kategori = $row['kategori'];
        
        if (!empty($row['receipt_file'])) {
            $relR = ltrim(str_replace('\\', '/', $row['receipt_file']), '/');
            $file_path = strpos($relR, 'uploads/') === 0
                ? (__DIR__ . '/../../' . $relR)
                : (__DIR__ . '/../../assets/uploads/receipts/' . $relR);
            if (file_exists($file_path)) {
                @unlink($file_path);
            }
        }
    }
    $stmt->close();

    // Delete from database
    $delete_query = "DELETE FROM pengeluaran WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt = $conn->prepare($delete_query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param('iii', $id, $tenantId, $storeId);
    
    if ($stmt->execute()) {
        // Log aktivitas
        logExpense($conn, $user_id, 'Hapus', $nomor_pengeluaran, $kategori);
        echo json_encode(['success' => true, 'message' => 'Pengeluaran berhasil dihapus']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus pengeluaran: ' . $stmt->error]);
    }
    $stmt->close();
}

function addCategory($conn) {
    require_once __DIR__ . '/../../helpers/tenant_helper.php';
    $tenantId = (int)getCurrentTenantId();
    $storeId = (int)getCurrentStoreId();
    if ($tenantId <= 0 || $storeId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid']);
        exit;
    }

    $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $deskripsi = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : '';

    if (empty($nama)) {
        echo json_encode(['success' => false, 'message' => 'Nama kategori tidak boleh kosong']);
        exit;
    }

    // Check if category already exists in active store
    $check_query = "SELECT id FROM kategori_pengeluaran WHERE tenant_id = ? AND store_id = ? AND nama = ?";
    $stmt = $conn->prepare($check_query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param('iis', $tenantId, $storeId, $nama);
    $stmt->execute();
    $rows = fetchAllAssoc($stmt);

    if (count($rows) > 0) {
        echo json_encode(['success' => false, 'message' => 'Kategori dengan nama ini sudah ada']);
        $stmt->close();
        exit;
    }
    $stmt->close();

    // Insert new category
    $insert_query = "INSERT INTO kategori_pengeluaran (tenant_id, store_id, nama, deskripsi) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($insert_query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param('iiss', $tenantId, $storeId, $nama, $deskripsi);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Kategori berhasil ditambahkan', 'id' => $conn->insert_id]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal menambahkan kategori: ' . $stmt->error]);
    }
    $stmt->close();
}

function getCategories($conn) {
    require_once __DIR__ . '/../../helpers/tenant_helper.php';
    $tenantId = requireValidTenantContext(true);
    $storeId = (int)getCurrentStoreId();
    if ($storeId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid']);
        exit;
    }
    $stmt = $conn->prepare("SELECT id, nama, deskripsi FROM kategori_pengeluaran WHERE tenant_id = ? AND store_id = ? AND is_active = 1 ORDER BY nama ASC");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error']);
        exit;
    }
    $stmt->bind_param('ii', $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();

    $categories = [];
    while ($row = $result->fetch_assoc()) {
        $categories[] = $row;
    }
    $stmt->close();

    echo json_encode(['success' => true, 'data' => $categories]);
}
?>
