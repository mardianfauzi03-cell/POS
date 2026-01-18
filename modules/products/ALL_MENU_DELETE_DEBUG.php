<?php
require_once '../../db.php';
session_start();

if (!isset($_SESSION['loggedin'])) {
    die('<h2>Silakan login: <a href="../../login.php">Login</a></h2>');
}

$debugInfo = [];

// Check 1: kategori.php
$files = [
    'kategori.php' => ['class' => 'btn-delete-category', 'func' => 'deleteCategory', 'process' => 'process_kategori.php'],
    'multisatuan.php' => ['class' => 'btn-delete-unit', 'func' => 'deleteUnit', 'process' => 'process_satuan.php'],
];

$purchases_files = [
    'suppliers.php' => ['class' => 'btn-delete-supplier', 'func' => 'deleteSupplier', 'process' => 'process_supplier.php'],
];

$users_files = [
    'users.php' => ['class' => 'btn-delete-user', 'func' => 'deleteUser', 'process' => 'process_user.php'],
];

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>ALL MENU DELETE DEBUG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .menu-section { margin: 30px 0; padding: 20px; border: 2px solid #0dcaf0; border-radius: 8px; }
        .pass { color: #198754; font-weight: bold; }
        .fail { color: #dc3545; font-weight: bold; }
        .code-block { background: #f8f9fa; padding: 10px; border-left: 3px solid #0dcaf0; margin: 10px 0; font-size: 12px; overflow-x: auto; }
        .button-test { margin: 5px; }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <h1><i class="fas fa-cogs"></i> ALL MENU - Delete Button Debug</h1>
        <p class="text-muted">Checking delete button functionality across all menus</p>

        <!-- KATEGORI SECTION -->
        <div class="menu-section">
            <h3>📦 KATEGORI Menu</h3>
            
            <h5>1. File Structure Check</h5>
            <?php
            $file = dirname(__FILE__) . '/kategori.php';
            if (file_exists($file)) {
                echo '<p class="pass">✓ kategori.php exists</p>';
                // Check for button class
                $content = file_get_contents($file);
                if (strpos($content, 'btn-delete-category') !== false) {
                    echo '<p class="pass">✓ Button class "btn-delete-category" found</p>';
                } else {
                    echo '<p class="fail">✗ Button class "btn-delete-category" NOT found</p>';
                }
            } else {
                echo '<p class="fail">✗ kategori.php NOT found</p>';
            }
            ?>

            <h5>2. Database Check</h5>
            <?php
            $result = $conn->query("SELECT COUNT(*) as count FROM kategori");
            $row = $result->fetch_assoc();
            echo '<p class="pass">✓ Kategori table has ' . $row['count'] . ' rows</p>';
            ?>

            <h5>3. Sample Data</h5>
            <table class="table table-sm table-bordered">
                <thead class="table-dark">
                    <tr><th>ID</th><th>Nama</th><th>Delete</th></tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT id, nama_kategori FROM kategori LIMIT 3");
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_kategori']) . "</td>";
                        echo "<td><button class='btn btn-sm btn-danger btn-delete-kategori-test' data-id='" . $row['id'] . "'><i class='fas fa-trash'></i></button></td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
            <div class="code-block">
                Process file: <strong>process_kategori.php?action=delete&id={id}</strong>
            </div>
        </div>

        <!-- SATUAN SECTION -->
        <div class="menu-section">
            <h3>⚖️ MULTISATUAN Menu</h3>
            
            <h5>1. File Structure Check</h5>
            <?php
            $file = dirname(__FILE__) . '/multisatuan.php';
            if (file_exists($file)) {
                echo '<p class="pass">✓ multisatuan.php exists</p>';
                $content = file_get_contents($file);
                if (strpos($content, 'btn-delete-unit') !== false) {
                    echo '<p class="pass">✓ Button class "btn-delete-unit" found</p>';
                } else {
                    echo '<p class="fail">✗ Button class "btn-delete-unit" NOT found</p>';
                }
            }
            ?>

            <h5>2. Database Check</h5>
            <?php
            $result = $conn->query("SELECT COUNT(*) as count FROM satuan");
            $row = $result->fetch_assoc();
            echo '<p class="pass">✓ Satuan table has ' . $row['count'] . ' rows</p>';
            ?>

            <h5>3. Sample Data</h5>
            <table class="table table-sm table-bordered">
                <thead class="table-dark">
                    <tr><th>ID</th><th>Nama</th><th>Delete</th></tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT id, nama_satuan FROM satuan LIMIT 3");
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_satuan']) . "</td>";
                        echo "<td><button class='btn btn-sm btn-danger btn-delete-satuan-test' data-id='" . $row['id'] . "'><i class='fas fa-trash'></i></button></td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
            <div class="code-block">
                Process file: <strong>process_satuan.php?action=delete&id={id}</strong>
            </div>
        </div>

        <!-- SUPPLIER SECTION -->
        <div class="menu-section">
            <h3>🏢 SUPPLIER Menu</h3>
            
            <h5>1. File Structure Check</h5>
            <?php
            $file = dirname(__FILE__, 2) . '/purchases/suppliers.php';
            if (file_exists($file)) {
                echo '<p class="pass">✓ suppliers.php exists</p>';
                $content = file_get_contents($file);
                if (strpos($content, 'btn-delete-supplier') !== false) {
                    echo '<p class="pass">✓ Button class "btn-delete-supplier" found</p>';
                } else {
                    echo '<p class="fail">✗ Button class "btn-delete-supplier" NOT found</p>';
                }
            }
            ?>

            <h5>2. Database Check</h5>
            <?php
            $result = $conn->query("SELECT COUNT(*) as count FROM suppliers");
            $row = $result->fetch_assoc();
            echo '<p class="pass">✓ Suppliers table has ' . $row['count'] . ' rows</p>';
            ?>

            <h5>3. Sample Data</h5>
            <table class="table table-sm table-bordered">
                <thead class="table-dark">
                    <tr><th>ID</th><th>Nama</th><th>Delete</th></tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT id, nama FROM suppliers LIMIT 3");
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama']) . "</td>";
                        echo "<td><button class='btn btn-sm btn-danger btn-delete-supplier-test' data-id='" . $row['id'] . "'><i class='fas fa-trash'></i></button></td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
            <div class="code-block">
                Process file: <strong>process_supplier.php?action=delete&id={id}</strong>
            </div>
        </div>

        <!-- PENGGUNA SECTION -->
        <div class="menu-section">
            <h3>👤 PENGGUNA Menu</h3>
            
            <h5>1. File Structure Check</h5>
            <?php
            $file = dirname(__FILE__, 2) . '/users/users.php';
            if (file_exists($file)) {
                echo '<p class="pass">✓ users.php exists</p>';
                $content = file_get_contents($file);
                if (strpos($content, 'btn-delete-user') !== false) {
                    echo '<p class="pass">✓ Button class "btn-delete-user" found</p>';
                } else {
                    echo '<p class="fail">✗ Button class "btn-delete-user" NOT found</p>';
                }
            }
            ?>

            <h5>2. Database Check</h5>
            <?php
            $result = $conn->query("SELECT COUNT(*) as count FROM pengguna");
            $row = $result->fetch_assoc();
            echo '<p class="pass">✓ Pengguna table has ' . $row['count'] . ' rows</p>';
            ?>

            <h5>3. Sample Data</h5>
            <table class="table table-sm table-bordered">
                <thead class="table-dark">
                    <tr><th>ID</th><th>Username</th><th>Delete</th></tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT id, nama_pengguna FROM pengguna LIMIT 3");
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_pengguna']) . "</td>";
                        echo "<td><button class='btn btn-sm btn-danger btn-delete-user-test' data-id='" . $row['id'] . "'><i class='fas fa-trash'></i></button></td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
            <div class="code-block">
                Process file: <strong>process_user.php?action=delete&id={id}</strong>
            </div>
        </div>

        <div class="alert alert-success mt-4">
            <h4><i class="fas fa-check-circle"></i> Testing Instructions</h4>
            <ol>
                <li>Klik salah satu tombol delete di tabel atas</li>
                <li>Lihat console (F12) untuk log messages</li>
                <li>Dialog konfirmasi akan muncul</li>
                <li>Klik OK untuk test delete (atau Cancel untuk skip)</li>
                <li>Periksa apakah page redirect ke process file</li>
            </ol>
        </div>
    </div>

    <script>
        // Define all delete functions
        function deleteCategory(id) {
            console.log('✓ deleteCategory called, ID:', id);
            if (confirm('Apakah Anda yakin ingin menghapus kategori ini?')) {
                window.location = 'process_kategori.php?action=delete&id=' + id;
            }
        }

        function deleteUnit(id) {
            console.log('✓ deleteUnit called, ID:', id);
            if (confirm('Apakah Anda yakin ingin menghapus satuan ini?')) {
                window.location = 'process_satuan.php?action=delete&id=' + id;
            }
        }

        function deleteSupplier(id) {
            console.log('✓ deleteSupplier called, ID:', id);
            if (confirm('Apakah Anda yakin ingin menghapus supplier ini?')) {
                window.location = 'process_supplier.php?action=delete&id=' + id;
            }
        }

        function deleteUser(id) {
            console.log('✓ deleteUser called, ID:', id);
            if (confirm('Apakah Anda yakin ingin menghapus pengguna ini?')) {
                window.location = '../users/process_user.php?action=delete&id=' + id;
            }
        }

        // Attach event listeners
        document.addEventListener('DOMContentLoaded', function() {
            console.log('=== ALL MENU DELETE DEBUG ===');

            // Kategori
            document.querySelectorAll('.btn-delete-kategori-test').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    console.log('Kategori delete clicked, ID:', id);
                    deleteCategory(id);
                });
            });

            // Satuan
            document.querySelectorAll('.btn-delete-satuan-test').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    console.log('Satuan delete clicked, ID:', id);
                    deleteUnit(id);
                });
            });

            // Supplier
            document.querySelectorAll('.btn-delete-supplier-test').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    console.log('Supplier delete clicked, ID:', id);
                    deleteSupplier(id);
                });
            });

            // User
            document.querySelectorAll('.btn-delete-user-test').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    console.log('User delete clicked, ID:', id);
                    deleteUser(id);
                });
            });

            console.log('✓ All event listeners attached');
            console.log('Ready to test delete functionality');
        });
    </script>
</body>
</html>
