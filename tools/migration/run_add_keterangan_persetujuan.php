<?php
session_start();
if (!isset($_SESSION['loggedin']) || (strtolower($_SESSION['role'] ?? '') !== 'admin')) {
    http_response_code(403);
    echo "Access Denied. Admin only.";
    exit;
}

require_once '../../config/db.php';

$results = [];
$success = true;

try {
    // Check and add keterangan_persetujuan column to retur_penjualan
    $checkSql1 = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
                  WHERE TABLE_NAME = 'retur_penjualan' AND COLUMN_NAME = 'keterangan_persetujuan' 
                  AND TABLE_SCHEMA = DATABASE()";
    $checkResult1 = $conn->query($checkSql1);
    
    if ($checkResult1 && $checkResult1->num_rows === 0) {
        $sql1 = "ALTER TABLE retur_penjualan ADD COLUMN keterangan_persetujuan TEXT NULL AFTER tanggal_persetujuan";
        if ($conn->query($sql1)) {
            $results[] = ['table' => 'retur_penjualan', 'status' => 'success', 'message' => 'Column keterangan_persetujuan added successfully'];
        } else {
            $results[] = ['table' => 'retur_penjualan', 'status' => 'error', 'message' => $conn->error];
            $success = false;
        }
    } else {
        $results[] = ['table' => 'retur_penjualan', 'status' => 'info', 'message' => 'Column keterangan_persetujuan already exists'];
    }
    
    // Check and add keterangan_persetujuan column to retur_pembelian
    $checkSql2 = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
                  WHERE TABLE_NAME = 'retur_pembelian' AND COLUMN_NAME = 'keterangan_persetujuan' 
                  AND TABLE_SCHEMA = DATABASE()";
    $checkResult2 = $conn->query($checkSql2);
    
    if ($checkResult2 && $checkResult2->num_rows === 0) {
        $sql2 = "ALTER TABLE retur_pembelian ADD COLUMN keterangan_persetujuan TEXT NULL AFTER tanggal_persetujuan";
        if ($conn->query($sql2)) {
            $results[] = ['table' => 'retur_pembelian', 'status' => 'success', 'message' => 'Column keterangan_persetujuan added successfully'];
        } else {
            $results[] = ['table' => 'retur_pembelian', 'status' => 'error', 'message' => $conn->error];
            $success = false;
        }
    } else {
        $results[] = ['table' => 'retur_pembelian', 'status' => 'info', 'message' => 'Column keterangan_persetujuan already exists'];
    }
    
    $conn->close();
    
} catch (Exception $e) {
    $results[] = ['status' => 'error', 'message' => 'Exception: ' . $e->getMessage()];
    $success = false;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Migration - Retur</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">Database Migration: Add keterangan_persetujuan Column</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($success): ?>
                            <div class="alert alert-success" role="alert">
                                <h5 class="alert-heading">✓ Migration Completed!</h5>
                                <p>Database migration has been completed. Check details below.</p>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-danger" role="alert">
                                <h5 class="alert-heading">✗ Migration Failed!</h5>
                                <p>Some errors occurred during migration. See details below.</p>
                            </div>
                        <?php endif; ?>
                        
                        <h5>Migration Results:</h5>
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Table</th>
                                    <th>Status</th>
                                    <th>Message</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($results as $result): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($result['table'] ?? 'N/A'); ?></td>
                                        <td>
                                            <?php if ($result['status'] === 'success'): ?>
                                                <span class="badge bg-success">Success</span>
                                            <?php elseif ($result['status'] === 'info'): ?>
                                                <span class="badge bg-info">Info</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">Error</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($result['message']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <hr>
                        <p class="text-muted mb-0">
                            Migration completed at <?php echo date('Y-m-d H:i:s'); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
