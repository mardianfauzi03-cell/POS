<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

require_once __DIR__ . '/../../config/db.php';

$term = isset($_GET['term']) ? $_GET['term'] : '';
$check_exact = isset($_GET['check_exact']) ? intval($_GET['check_exact']) : 0;

$customers = [];

if (!empty($term)) {
    $term = '%' . $term . '%';
    $query = "SELECT id, nama, telepon FROM pelanggan WHERE aktif = 1 AND (nama LIKE ? OR telepon LIKE ?) ORDER BY nama ASC LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ss', $term, $term);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $customers[] = [
            'id' => $row['id'],
            'label' => $row['nama'] . ($row['telepon'] ? ' (' . $row['telepon'] . ')' : ''),
            'value' => $row['nama']
        ];
    }
    
    $stmt->close();
}

$conn->close();

header('Content-Type: application/json');
echo json_encode($customers);
?>
