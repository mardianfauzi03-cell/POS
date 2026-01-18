<?php
require_once '../../db.php';
session_start();

if (!isset($_SESSION['loggedin'])) {
    die('<h2>Silakan login: <a href="../../login.php">Login</a></h2>');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>DEBUG KATEGORI - Popup Tidak Muncul</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid mt-4">
        <h2><i class="fas fa-bug"></i> DEBUG KATEGORI - Popup Issue</h2>

        <div class="alert alert-danger">
            <h4>Langkah Debug:</h4>
            <ol>
                <li>Buka Console (F12) sebelum klik tombol</li>
                <li>Klik tombol delete di tabel bawah</li>
                <li>Lihat console untuk log messages</li>
                <li>Periksa apakah popup muncul</li>
            </ol>
        </div>

        <h3>Test 1: Inline onclick (Simple)</h3>
        <button class="btn btn-danger" onclick="testInlineOnclick()">
            <i class="fas fa-trash"></i> Test Inline Onclick
        </button>
        <p class="text-muted small">Jika popup muncul di sini, berarti confirm() berfungsi</p>

        <h3 class="mt-4">Test 2: Real Kategori Data dengan Event Listener</h3>
        <table class="table table-bordered table-sm">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nama Kategori</th>
                    <th>Aksi (Event Listener)</th>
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
                        echo "<button class='btn btn-sm btn-danger btn-delete-debug' data-id='" . intval($row['id']) . "' data-name='" . htmlspecialchars($row['nama_kategori']) . "'>";
                        echo "<i class='fas fa-trash'></i> Delete";
                        echo "</button>";
                        echo "</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='3' class='text-center'>Tidak ada kategori</td></tr>";
                }
                ?>
            </tbody>
        </table>

        <h3 class="mt-4">Test 3: Manual Test dengan console.log Detail</h3>
        <button class="btn btn-danger" onclick="testDetailedDelete(999)">
            <i class="fas fa-trash"></i> Test Detailed Delete
        </button>
        <p class="text-muted small">Ini akan menampilkan step-by-step di console</p>

        <div class="alert alert-info mt-4">
            <h5>Konsole Output:</h5>
            <div id="consoleOutput" style="background: #f8f9fa; padding: 15px; border-radius: 5px; max-height: 400px; overflow-y: auto; font-family: monospace; font-size: 12px;"></div>
        </div>
    </div>

    <script>
        // Capture console output
        const consoleDiv = document.getElementById('consoleOutput');
        const originalLog = console.log;
        const originalError = console.error;

        console.log = function(...args) {
            originalLog.apply(console, args);
            const msg = args.map(arg => typeof arg === 'object' ? JSON.stringify(arg) : String(arg)).join(' ');
            consoleDiv.innerHTML += '<p style="color: #198754;">✓ ' + msg + '</p>';
            consoleDiv.scrollTop = consoleDiv.scrollHeight;
        };

        console.error = function(...args) {
            originalError.apply(console, args);
            const msg = args.map(arg => typeof arg === 'object' ? JSON.stringify(arg) : String(arg)).join(' ');
            consoleDiv.innerHTML += '<p style="color: #dc3545;">✗ ' + msg + '</p>';
            consoleDiv.scrollTop = consoleDiv.scrollHeight;
        };

        // Test 1: Inline
        function testInlineOnclick() {
            console.log('Test 1: testInlineOnclick() dipanggil');
            console.log('Step 1: Tentang memanggil confirm()');
            const result = confirm('Test popup - apakah muncul?');
            console.log('Step 2: confirm() mengembalikan:', result);
            if (result) {
                console.log('User klik OK');
            } else {
                console.log('User klik Cancel');
            }
        }

        // Test 3: Detailed
        function testDetailedDelete(id) {
            console.log('=== TEST DETAILED DELETE ===');
            console.log('Step 1: Function testDetailedDelete(' + id + ') dipanggil');
            
            console.log('Step 2: Tentang check tipe data');
            console.log('  ID value: ' + id);
            console.log('  ID type: ' + typeof id);
            
            console.log('Step 3: Tentang membuat pesan');
            const msg = 'Apakah Anda yakin ingin menghapus kategori ini?';
            console.log('  Message: ' + msg);
            
            console.log('Step 4: Tentang call confirm()');
            const result = confirm(msg);
            
            console.log('Step 5: confirm() selesai');
            console.log('  Result: ' + result);
            console.log('  Result type: ' + typeof result);
            
            if (result) {
                console.log('Step 6: User klik OK');
                console.log('  URL yang akan di-load: process_kategori.php?action=delete&id=' + id);
                // Uncomment untuk actual redirect:
                // window.location = 'process_kategori.php?action=delete&id=' + id;
                console.log('  (Redirect disabled untuk debug)');
            } else {
                console.log('Step 6: User klik Cancel');
                console.log('  Tidak ada aksi');
            }
            console.log('=== TEST SELESAI ===');
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            console.log('PAGE LOADED');
            console.log('Document ready. Setting up event listeners...');

            // Attach listeners ke delete buttons
            const deleteButtons = document.querySelectorAll('.btn-delete-debug');
            console.log('Found ' + deleteButtons.length + ' delete buttons');

            if (deleteButtons.length === 0) {
                console.error('ERROR: No buttons found with class .btn-delete-debug');
            }

            deleteButtons.forEach((btn, index) => {
                console.log('Setting up button ' + (index + 1) + ' with ID: ' + btn.getAttribute('data-id'));
                
                btn.addEventListener('click', function(e) {
                    console.log('EVENT: Button ' + (index + 1) + ' clicked');
                    e.preventDefault();
                    console.log('EVENT: preventDefault() called');
                    
                    const id = this.getAttribute('data-id');
                    const name = this.getAttribute('data-name');
                    console.log('EVENT: ID = ' + id + ', Name = ' + name);
                    
                    console.log('EVENT: Tentang call confirm()');
                    const result = confirm('Apakah Anda yakin ingin menghapus kategori: ' + name + ' (ID: ' + id + ')?');
                    console.log('EVENT: confirm() returned ' + result);
                    
                    if (result) {
                        console.log('EVENT: User accepted - would delete');
                        // window.location = 'process_kategori.php?action=delete&id=' + id;
                    } else {
                        console.log('EVENT: User cancelled');
                    }
                });
            });

            console.log('All event listeners attached');
            console.log('PAGE READY - Ready to test');
        });
    </script>
</body>
</html>
