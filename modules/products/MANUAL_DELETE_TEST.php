http://localhost/pos%20beras/modules/products/ALL_MENU_DELETE_DEBUG.php<?php
require_once '../../db.php';
session_start();

if (!isset($_SESSION['loggedin'])) {
    die('<h2 class="mt-4 text-danger">Silakan login: <a href="../../login.php">Login</a></h2>');
}

// Test if we can actually delete (without doing it)
$testId = 999; // Non-existent ID
$result = $conn->query("SELECT COUNT(*) as count FROM kategori WHERE id = $testId");
$row = $result->fetch_assoc();
$testDataExists = $row['count'] > 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>MANUAL TEST - Delete Button</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h2><i class="fas fa-flask"></i> Manual Delete Button Test</h2>
        
        <div class="alert alert-info">
            <strong>Langkah-Langkah:</strong>
            <ol>
                <li>Buka Console Browser (F12)</li>
                <li>Klik tombol "TEST DELETE" di bawah</li>
                <li>Lihat alert dan console log</li>
                <li>Konfirmasi dialog yang muncul</li>
                <li>Periksa apakah data benar-benar terhapus atau hanya simulate</li>
            </ol>
        </div>

        <h3>Test 1: Direct Function Call</h3>
        <button class="btn btn-danger" onclick="testDirectCall()">
            <i class="fas fa-trash"></i> Direct Function Call Test
        </button>

        <h3 class="mt-4">Test 2: Data Attribute + Event Listener</h3>
        <table class="table table-bordered">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nama</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $result = $conn->query("SELECT id, nama_kategori FROM kategori LIMIT 5");
                if ($result && $result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_kategori']) . "</td>";
                        echo "<td>";
                        echo "<button class='btn btn-sm btn-danger btn-delete-test' data-id='" . intval($row['id']) . "'>";
                        echo "<i class='fas fa-trash'></i> Delete";
                        echo "</button>";
                        echo "</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='3' class='text-center'>Tidak ada data kategori</td></tr>";
                }
                ?>
            </tbody>
        </table>

        <h3 class="mt-4">Test 3: Verify URL Structure</h3>
        <div class="alert alert-secondary">
            <p><strong>URL yang akan diakses:</strong></p>
            <code id="urlPreview">process_kategori.php?action=delete&id=123</code>
            <br><small class="text-muted">Ganti ID sesuai tombol yang diklik</small>
        </div>

        <div id="testResults" class="mt-4"></div>
    </div>

    <script>
        // Direct function test
        function testDirectCall() {
            console.log('testDirectCall executed');
            alert('Direct function call works!\n\nIni menunjukkan JavaScript berfungsi dengan benar.');
            document.getElementById('testResults').innerHTML = '<div class="alert alert-success">✓ Direct function call successful</div>';
        }

        // Delete function
        function deleteCategory(id) {
            console.log('deleteCategory called with ID:', id, 'Type:', typeof id);
            console.log('Will redirect to: process_kategori.php?action=delete&id=' + id);
            
            if (confirm('Hapus kategori ID ' + id + '?\n\nURL: process_kategori.php?action=delete&id=' + id)) {
                // Actually uncomment this line to perform real delete:
                window.location = 'process_kategori.php?action=delete&id=' + id;
            } else {
                console.log('Delete cancelled by user');
            }
        }

        // Attach event listeners
        document.addEventListener('DOMContentLoaded', function() {
            console.log('=== MANUAL TEST START ===');
            
            const deleteButtons = document.querySelectorAll('.btn-delete-test');
            console.log(`Found ${deleteButtons.length} delete test buttons`);
            
            deleteButtons.forEach((btn, index) => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    console.log(`Button ${index + 1} clicked. ID: ${id}, Type: ${typeof id}`);
                    
                    // Update URL preview
                    document.getElementById('urlPreview').textContent = 'process_kategori.php?action=delete&id=' + id;
                    
                    deleteCategory(id);
                });
            });
            
            console.log('Event listeners attached successfully');
            console.log('=== MANUAL TEST READY ===');
        });
    </script>
</body>
</html>
