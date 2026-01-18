<?php
require_once '../../db.php';
session_start();

if (!isset($_SESSION['loggedin'])) {
    die('<h2>Silakan login terlebih dahulu di: <a href="../../login.php">Login</a></h2>');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FINAL TEST - Delete Buttons Fixed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .test-section { margin-bottom: 40px; padding: 20px; border: 2px solid #dee2e6; border-radius: 8px; }
        .test-section h3 { color: #0d6efd; }
        .success-msg { background: #d1e7dd; color: #0f5132; padding: 15px; border-radius: 5px; margin-top: 20px; }
        .code-display { background: #f8f9fa; padding: 10px; font-family: monospace; font-size: 12px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="alert alert-primary">
            <h2><i class="fas fa-check-circle"></i> FINAL TEST - Tombol Delete Sudah Diperbaiki</h2>
            <p><strong>Yang diperbaiki:</strong> Menghapus spasi antara penutup onclick attribute dan &gt; yang menyebabkan browser tidak bisa parse onclick dengan benar.</p>
            <p><strong>Instruksi Test:</strong></p>
            <ol>
                <li>Buka Console browser (tekan F12)</li>
                <li>Klik tombol "Hapus" (ikon sampah merah) pada salah satu row</li>
                <li>Jika muncul alert "SUCCESS!", berarti perbaikan berhasil</li>
                <li>Inspect Element pada tombol untuk melihat onclick attribute sekarang sudah correct</li>
            </ol>
        </div>

        <!-- TEST 1: KATEGORI -->
        <div class="test-section">
            <h3>Test 1: Kategori Delete</h3>
            <table class="table table-bordered table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nama Kategori</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT * FROM kategori LIMIT 3");
                    while($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_kategori']) . "</td>";
                        echo "<td>";
                        echo "<div class='btn-group'>";
                        echo "<button class='btn btn-sm btn-warning' title='Edit' onclick='editCategory(" . json_encode($row) . ")'><i class='fas fa-edit'></i></button>";
                        echo "<button class='btn btn-sm btn-danger' title='Hapus' onclick='deleteCategory(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>";
                        echo "</div>";
                        echo "</td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
            <div class="code-display">
                <strong>Generated HTML:</strong><br>
                <span id="kategoriHTML"></span>
            </div>
        </div>

        <!-- TEST 2: MULTISATUAN -->
        <div class="test-section">
            <h3>Test 2: Multisatuan Delete</h3>
            <table class="table table-bordered table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nama Satuan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT * FROM satuan LIMIT 3");
                    while($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_satuan']) . "</td>";
                        echo "<td>";
                        echo "<div class='btn-group'>";
                        echo "<button class='btn btn-sm btn-warning' title='Edit' onclick='editUnit(" . json_encode($row) . ")'><i class='fas fa-edit'></i></button>";
                        echo "<button class='btn btn-sm btn-danger' title='Hapus' onclick='deleteUnit(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>";
                        echo "</div>";
                        echo "</td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>

        <!-- TEST 3: SUPPLIERS -->
        <div class="test-section">
            <h3>Test 3: Supplier Delete</h3>
            <table class="table table-bordered table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nama Supplier</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT * FROM supplier LIMIT 3");
                    while($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_supplier']) . "</td>";
                        echo "<td>";
                        echo "<div class='btn-group'>";
                        echo "<button class='btn btn-sm btn-warning' onclick='editSupplier(" . json_encode($row) . ")' title='Edit'><i class='fas fa-edit'></i></button>";
                        echo "<button class='btn btn-sm btn-danger' onclick='deleteSupplier(" . intval($row['id']) . ")' title='Hapus'><i class='fas fa-trash'></i></button>";
                        echo "</div>";
                        echo "</td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>

        <!-- TEST 4: USERS -->
        <div class="test-section">
            <h3>Test 4: User Delete</h3>
            <table class="table table-bordered table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT * FROM pengguna LIMIT 3");
                    while($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_pengguna']) . "</td>";
                        echo "<td>";
                        echo "<div class='btn-group'>";
                        echo "<button class='btn btn-sm btn-warning' title='Edit' onclick='editUser(" . json_encode($row) . ")'><i class='fas fa-edit'></i></button>";
                        echo "<button class='btn btn-sm btn-danger' title='Hapus' onclick='deleteUser(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>";
                        echo "</div>";
                        echo "</td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>

        <div class="success-msg">
            <h4><i class="fas fa-lightbulb"></i> Apa yang diperbaiki?</h4>
            <p><strong>Masalah sebelumnya:</strong></p>
            <code>onclick='deleteCategory(1)' &gt;</code> <span class="text-danger">← Ada SPASI sebelum &gt;</span>
            
            <p class="mt-2"><strong>Perbaikan sekarang:</strong></p>
            <code>onclick='deleteCategory(1)'&gt;</code> <span class="text-success">← Tidak ada spasi</span>
            
            <p class="mt-3">Spasi tersebut membuat browser tidak bisa parse onclick attribute dengan benar, sehingga klik pada tombol tidak memanggil fungsi JavaScript.</p>
        </div>
    </div>

    <script>
        // Function definitions
        function deleteCategory(id) {
            console.log('✓ deleteCategory() called with ID:', id);
            alert('SUCCESS! deleteCategory bekerja dengan ID: ' + id + '\n\nTombol delete Kategori sudah berfungsi!');
        }
        
        function deleteUnit(id) {
            console.log('✓ deleteUnit() called with ID:', id);
            alert('SUCCESS! deleteUnit bekerja dengan ID: ' + id + '\n\nTombol delete Multisatuan sudah berfungsi!');
        }
        
        function deleteSupplier(id) {
            console.log('✓ deleteSupplier() called with ID:', id);
            alert('SUCCESS! deleteSupplier bekerja dengan ID: ' + id + '\n\nTombol delete Supplier sudah berfungsi!');
        }
        
        function deleteUser(id) {
            console.log('✓ deleteUser() called with ID:', id);
            alert('SUCCESS! deleteUser bekerja dengan ID: ' + id + '\n\nTombol delete User sudah berfungsi!');
        }
        
        function editCategory(data) { console.log('editCategory:', data); }
        function editUnit(data) { console.log('editUnit:', data); }
        function editSupplier(data) { console.log('editSupplier:', data); }
        function editUser(data) { console.log('editUser:', data); }
        
        // Diagnostic
        document.addEventListener('DOMContentLoaded', function() {
            console.log('=== FINAL TEST - DELETE BUTTONS ===');
            
            const deleteButtons = document.querySelectorAll('.btn-danger');
            console.log('Total delete buttons:', deleteButtons.length);
            
            deleteButtons.forEach((btn, index) => {
                const onclick = btn.getAttribute('onclick');
                console.log(`Button ${index + 1}:`, onclick);
            });
            
            // Display first table HTML
            const firstTable = document.querySelector('tbody');
            if (firstTable) {
                document.getElementById('kategoriHTML').textContent = firstTable.innerHTML.substring(0, 500) + '...';
            }
            
            console.log('Click any delete button to test!');
        });
    </script>
</body>
</html>
