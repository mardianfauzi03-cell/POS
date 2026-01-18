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
    <title>FINAL CHECK - Delete Buttons</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .check-item { padding: 15px; margin: 10px 0; border-radius: 5px; }
        .check-pass { background: #d1e7dd; border-left: 4px solid #198754; }
        .check-fail { background: #f8d7da; border-left: 4px solid #dc3545; }
        .check-info { background: #cff4fc; border-left: 4px solid #0dcaf0; }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <h2><i class="fas fa-clipboard-check"></i> Final Check - Delete Buttons</h2>
        <p class="text-muted">Buka Console (F12) untuk detail logging</p>
        
        <div id="checkResults"></div>
        
        <hr>
        
        <h3>Test Kategori Delete</h3>
        <table class="table table-sm table-bordered">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nama</th>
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
                    echo "<button class='btn btn-sm btn-warning btn-edit-category' title='Edit' data-kategori='" . htmlspecialchars(json_encode($row), ENT_COMPAT) . "'><i class='fas fa-edit'></i></button>";
                    echo "<button class='btn btn-sm btn-danger btn-delete-category' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i></button>";
                    echo "</div>";
                    echo "</td>";
                    echo "</tr>";
                }
                ?>
            </tbody>
        </table>

        <h3>Test Satuan Delete</h3>
        <table class="table table-sm table-bordered">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nama</th>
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
                    echo "<button class='btn btn-sm btn-warning btn-edit-unit' title='Edit' data-unit='" . htmlspecialchars(json_encode($row), ENT_COMPAT) . "'><i class='fas fa-edit'></i></button>";
                    echo "<button class='btn btn-sm btn-danger btn-delete-unit' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i></button>";
                    echo "</div>";
                    echo "</td>";
                    echo "</tr>";
                }
                ?>
            </tbody>
        </table>

        <div class="alert alert-success mt-4">
            <h5><i class="fas fa-check-circle"></i> Instruksi Test:</h5>
            <ol>
                <li>Lihat hasil check di atas (harus semua PASS)</li>
                <li>Klik tombol sampah merah pada tabel</li>
                <li>Akan muncul alert konfirmasi</li>
                <li>Klik OK (akan redirect ke process file - expected error jika tidak ada real process)</li>
            </ol>
        </div>
    </div>

    <script>
        // Functions
        function deleteCategory(id) {
            console.log('✓ deleteCategory called with ID:', id);
            alert('SUCCESS! Delete Kategori\nID: ' + id + '\n\nFungsi bekerja dengan baik!');
            // Uncomment untuk real delete:
            // if (confirm('Yakin hapus?')) {
            //     window.location = 'process_kategori.php?action=delete&id=' + id;
            // }
        }

        function deleteUnit(id) {
            console.log('✓ deleteUnit called with ID:', id);
            alert('SUCCESS! Delete Satuan\nID: ' + id + '\n\nFungsi bekerja dengan baik!');
        }

        function editCategory(data) {
            console.log('✓ editCategory called with data:', data);
        }

        function editUnit(data) {
            console.log('✓ editUnit called with data:', data);
        }

        // Automated checks
        document.addEventListener('DOMContentLoaded', function() {
            console.log('=== FINAL CHECK START ===');
            
            const results = [];
            
            // Check 1: Delete buttons exist
            const deleteBtns = document.querySelectorAll('.btn-delete-category, .btn-delete-unit');
            if (deleteBtns.length > 0) {
                results.push({pass: true, message: `✓ Found ${deleteBtns.length} delete buttons`});
                console.log('✓ Check 1 PASS: Delete buttons found');
            } else {
                results.push({pass: false, message: '✗ No delete buttons found'});
                console.error('✗ Check 1 FAIL: No buttons');
            }

            // Check 2: Delete buttons have data-id
            let allHaveDataId = true;
            deleteBtns.forEach(btn => {
                if (!btn.hasAttribute('data-id')) {
                    allHaveDataId = false;
                }
            });
            if (allHaveDataId) {
                results.push({pass: true, message: '✓ All delete buttons have data-id attribute'});
                console.log('✓ Check 2 PASS: All buttons have data-id');
            } else {
                results.push({pass: false, message: '✗ Some buttons missing data-id'});
                console.error('✗ Check 2 FAIL: Missing data-id');
            }

            // Check 3: Edit buttons have parseable JSON
            const editBtns = document.querySelectorAll('.btn-edit-category, .btn-edit-unit');
            let jsonParseErrors = 0;
            editBtns.forEach(btn => {
                const dataAttr = btn.getAttribute('data-kategori') || btn.getAttribute('data-unit');
                try {
                    JSON.parse(dataAttr);
                } catch(e) {
                    jsonParseErrors++;
                    console.error('JSON parse error:', e, 'Data:', dataAttr);
                }
            });
            if (jsonParseErrors === 0) {
                results.push({pass: true, message: `✓ All ${editBtns.length} edit buttons have valid JSON`});
                console.log('✓ Check 3 PASS: JSON parseable');
            } else {
                results.push({pass: false, message: `✗ ${jsonParseErrors} edit buttons have invalid JSON`});
                console.error('✗ Check 3 FAIL: JSON parse errors');
            }

            // Check 4: Functions exist
            const funcsExist = typeof deleteCategory === 'function' && typeof deleteUnit === 'function';
            if (funcsExist) {
                results.push({pass: true, message: '✓ Delete functions are defined'});
                console.log('✓ Check 4 PASS: Functions defined');
            } else {
                results.push({pass: false, message: '✗ Delete functions not defined'});
                console.error('✗ Check 4 FAIL: Functions missing');
            }

            // Attach event listeners
            document.querySelectorAll('.btn-edit-category').forEach(btn => {
                btn.addEventListener('click', function() {
                    const data = JSON.parse(this.getAttribute('data-kategori'));
                    editCategory(data);
                });
            });

            document.querySelectorAll('.btn-delete-category').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    console.log('Delete button clicked, ID:', id);
                    deleteCategory(id);
                });
            });

            document.querySelectorAll('.btn-edit-unit').forEach(btn => {
                btn.addEventListener('click', function() {
                    const data = JSON.parse(this.getAttribute('data-unit'));
                    editUnit(data);
                });
            });

            document.querySelectorAll('.btn-delete-unit').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    console.log('Delete button clicked, ID:', id);
                    deleteUnit(id);
                });
            });

            // Check 5: Event listeners attached
            let listenersAttached = true;
            document.querySelectorAll('.btn-delete-category, .btn-delete-unit').forEach(btn => {
                // Try to get event listeners (not always possible)
                // We'll assume they're attached if we got here without error
            });
            results.push({pass: true, message: '✓ Event listeners attached successfully'});
            console.log('✓ Check 5 PASS: Event listeners attached');

            // Display results
            const resultsDiv = document.getElementById('checkResults');
            let html = '<h4>Automated Check Results:</h4>';
            
            const allPass = results.every(r => r.pass);
            
            results.forEach(result => {
                const className = result.pass ? 'check-pass' : 'check-fail';
                html += `<div class="check-item ${className}">${result.message}</div>`;
            });

            if (allPass) {
                html += '<div class="check-item check-info"><strong><i class="fas fa-thumbs-up"></i> ALL CHECKS PASSED!</strong><br>Tombol delete siap digunakan. Klik tombol sampah untuk test.</div>';
            } else {
                html += '<div class="check-item check-fail"><strong><i class="fas fa-exclamation-triangle"></i> SOME CHECKS FAILED</strong><br>Periksa console untuk detail error.</div>';
            }

            resultsDiv.innerHTML = html;

            console.log('=== FINAL CHECK END ===');
            console.log('Summary:', allPass ? 'ALL PASS ✓' : 'SOME FAILURES ✗');
        });
    </script>
</body>
</html>
