<?php
/**
 * Setup script untuk membuat tabel retur
 * Jalankan script ini dari browser: http://localhost/pos beras/setup_retur.php
 */

session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}

require_once 'config/db.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Retur Tables</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Setup Tabel Retur</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        // Read and execute migration SQL
                        $migrationFile = 'database/migration_retur_tables.sql';
                        
                        if (!file_exists($migrationFile)) {
                            echo '<div class="alert alert-danger">File migrasi tidak ditemukan: ' . $migrationFile . '</div>';
                            exit;
                        }

                        $sqlContent = file_get_contents($migrationFile);
                        
                        // Split by semicolon and execute each statement
                        $statements = array_filter(array_map('trim', explode(';', $sqlContent)));
                        $successCount = 0;
                        $errors = [];

                        foreach ($statements as $stmt) {
                            if (empty($stmt)) continue;
                            
                            try {
                                if ($conn->multi_query($stmt)) {
                                    $successCount++;
                                    // Clear all results from multi_query
                                    while ($conn->next_result()) {
                                        if ($result = $conn->use_result()) {
                                            $result->free();
                                        }
                                    }
                                } else {
                                    $errors[] = $conn->error;
                                }
                            } catch (Exception $e) {
                                $errors[] = $e->getMessage();
                            }
                        }

                        if ($successCount > 0) {
                            echo '<div class="alert alert-success">';
                            echo '<h6>Setup Berhasil!</h6>';
                            echo '<p>✓ Tabel <strong>retur_penjualan</strong> berhasil dibuat</p>';
                            echo '<p>✓ Tabel <strong>retur_pembelian</strong> berhasil dibuat</p>';
                            echo '<p>✓ Triggers dan indexes berhasil ditambahkan</p>';
                            echo '</div>';
                        }

                        if (!empty($errors)) {
                            echo '<div class="alert alert-warning">';
                            echo '<h6>Catatan:</h6>';
                            echo '<ul>';
                            foreach ($errors as $error) {
                                echo '<li>' . htmlspecialchars($error) . '</li>';
                            }
                            echo '</ul>';
                            echo '</div>';
                        }

                        // Verify tables exist
                        $checkRTP = $conn->query("SHOW TABLES LIKE 'retur_penjualan'");
                        $checkRTB = $conn->query("SHOW TABLES LIKE 'retur_pembelian'");

                        echo '<div class="alert alert-info">';
                        echo '<h6>Status Tabel:</h6>';
                        echo '<p>' . ($checkRTP->num_rows > 0 ? '✓' : '✗') . ' Tabel retur_penjualan: ' . ($checkRTP->num_rows > 0 ? 'Ada' : 'Tidak Ada') . '</p>';
                        echo '<p>' . ($checkRTB->num_rows > 0 ? '✓' : '✗') . ' Tabel retur_pembelian: ' . ($checkRTB->num_rows > 0 ? 'Ada' : 'Tidak Ada') . '</p>';
                        echo '</div>';

                        echo '<div class="mt-3">';
                        echo '<a href="modules/retur/retur_penjualan.php" class="btn btn-primary">Ke Menu Retur Penjualan</a> ';
                        echo '<a href="modules/retur/retur_pembelian.php" class="btn btn-primary">Ke Menu Retur Pembelian</a>';
                        echo '</div>';
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
