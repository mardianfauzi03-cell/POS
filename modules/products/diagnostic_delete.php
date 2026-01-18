<?php
require_once '../../db.php';
session_start();

// Check login
if (!isset($_SESSION['loggedin'])) {
    die('<h2>Silakan login terlebih dahulu</h2>');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnostic Test - Delete Buttons</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid mt-4">
        <h2>Diagnostic: Test Delete Button Onclick</h2>
        <p class="alert alert-info">
            <strong>Instruksi:</strong><br>
            1. Buka Console (F12)<br>
            2. Klik tombol "Hapus" pada tabel<br>
            3. Lihat apakah fungsi JavaScript dipanggil di console<br>
            4. Inspect Element (Klik kanan → Inspect) pada tombol untuk melihat attribute onclick
        </p>
        
        <div class="row">
            <div class="col-md-6">
                <h3>Kategori (Production Code)</h3>
                <table class="table table-bordered">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Nama</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $result = $conn->query("SELECT * FROM kategori LIMIT 5");
                        while($row = $result->fetch_assoc()) {
                            echo "<tr>";
                            echo "<td>" . $row['id'] . "</td>";
                            echo "<td>" . htmlspecialchars($row['nama_kategori']) . "</td>";
                            echo "<td>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-danger' title='Hapus' onclick='deleteCategory(" . intval($row['id']) . ")' ><i class='fas fa-trash'></i></button>";
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
            
            <div class="col-md-6">
                <h3>HTML Generated (View Source)</h3>
                <pre id="htmlGenerated" class="bg-light p-3" style="max-height: 400px; overflow: auto; font-size: 12px;"></pre>
            </div>
        </div>
        
        <div class="row mt-4">
            <div class="col-12">
                <h3>Event Listeners Status</h3>
                <div id="eventStatus" class="alert alert-secondary"></div>
            </div>
        </div>
    </div>
    
    <script>
        // Function definition
        function deleteCategory(id) {
            console.log('✓ deleteCategory() CALLED with ID:', id);
            console.log('Type of ID:', typeof id);
            alert('SUCCESS! deleteCategory bekerja dengan ID: ' + id);
            
            // Uncomment untuk test real delete
            // if (confirm('Hapus kategori ID ' + id + '?')) {
            //     window.location = 'process_kategori.php?action=delete&id=' + id;
            // }
        }
        
        // Diagnostic on page load
        document.addEventListener('DOMContentLoaded', function() {
            console.log('=== DIAGNOSTIC START ===');
            
            // Check if function exists
            console.log('deleteCategory function exists:', typeof deleteCategory === 'function');
            
            // Get all delete buttons
            const deleteButtons = document.querySelectorAll('.btn-danger');
            console.log('Total delete buttons found:', deleteButtons.length);
            
            // Inspect each button
            deleteButtons.forEach((btn, index) => {
                console.log(`Button ${index + 1}:`);
                console.log('  - Has onclick:', btn.hasAttribute('onclick'));
                console.log('  - onclick value:', btn.getAttribute('onclick'));
                console.log('  - onclick property:', btn.onclick);
            });
            
            // Display HTML source
            const tbody = document.querySelector('tbody');
            if (tbody) {
                document.getElementById('htmlGenerated').textContent = tbody.innerHTML;
            }
            
            // Event status
            const statusDiv = document.getElementById('eventStatus');
            statusDiv.innerHTML = `
                <strong>Diagnostic Results:</strong><br>
                - Total delete buttons: ${deleteButtons.length}<br>
                - deleteCategory function: ${typeof deleteCategory === 'function' ? '✓ EXISTS' : '✗ NOT FOUND'}<br>
                - Buttons with onclick: ${Array.from(deleteButtons).filter(b => b.hasAttribute('onclick')).length}<br>
                <br>
                <strong>Klik tombol "Hapus" untuk test</strong>
            `;
            
            console.log('=== DIAGNOSTIC END ===');
        });
    </script>
</body>
</html>
