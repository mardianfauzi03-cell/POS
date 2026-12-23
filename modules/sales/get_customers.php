<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([]);
    exit;
}

require_once __DIR__ . '/../../config/db.php';

$term = isset($_GET['term']) ? trim($_GET['term']) : '';
$check_exact = isset($_GET['check_exact']) ? intval($_GET['check_exact']) : 0;
$tenantId = getCurrentTenantId();
$storeId = getCurrentStoreId();

$customers = [];

if ($term !== '' && $tenantId > 0 && $storeId > 0) {
    if ($check_exact === 1) {
        $query = "SELECT p.id, p.nama, p.telepon, p.level_id, COALESCE(lp.nama, 'Eceran') as nama_level, COALESCE(lp.kode, 'ECERAN') as kode_level 
                  FROM pelanggan p 
                  LEFT JOIN level_pelanggan lp ON p.level_id = lp.id AND lp.tenant_id = p.tenant_id AND lp.store_id = p.store_id
                  WHERE p.tenant_id = ? AND p.store_id = ? AND (p.aktif = 1 OR p.aktif IS NULL) AND LOWER(TRIM(p.nama)) = LOWER(TRIM(?)) LIMIT 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('iis', $tenantId, $storeId, $term);
    } else {
        $termLike = '%' . $term . '%';
        $query = "SELECT p.id, p.nama, p.telepon, p.kota, p.alamat, p.level_id, COALESCE(lp.nama, 'Eceran') as nama_level, COALESCE(lp.kode, 'ECERAN') as kode_level 
                  FROM pelanggan p 
                  LEFT JOIN level_pelanggan lp ON p.level_id = lp.id AND lp.tenant_id = p.tenant_id AND lp.store_id = p.store_id
                  WHERE p.tenant_id = ? AND p.store_id = ? AND (p.aktif = 1 OR p.aktif IS NULL) AND (p.nama LIKE ? OR p.telepon LIKE ?) ORDER BY p.nama ASC LIMIT 15";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('iiss', $tenantId, $storeId, $termLike, $termLike);
    }
    
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $label = $row['nama'];
            if (!empty($row['nama_level'])) {
                $label .= ' [' . $row['nama_level'] . ']';
            }
            if (!empty($row['telepon'])) {
                $label .= ' (' . $row['telepon'] . ')';
            }
            if (!empty($row['kota'])) {
                $label .= ' - ' . $row['kota'];
            }
            
            $customers[] = [
                'id' => $row['id'],
                'label' => $label,
                'value' => $row['nama'],
                'nama' => $row['nama'],
                'level_id' => $row['level_id'],
                'nama_level' => $row['nama_level'] ?? 'Eceran',
                'kode_level' => $row['kode_level'] ?? 'ECERAN',
                'telepon' => $row['telepon'] ?? '',
                'kota' => $row['kota'] ?? '',
                'alamat' => $row['alamat'] ?? ''
            ];
        }
        $stmt->close();
    }
}

$conn->close();

header('Content-Type: application/json; charset=utf-8');
echo json_encode($customers);
?>
