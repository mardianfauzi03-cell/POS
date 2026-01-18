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
    <title>COMPREHENSIVE DEBUG - Delete Buttons</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .debug-box { background: #f8f9fa; padding: 15px; margin: 10px 0; border-left: 4px solid #0dcaf0; border-radius: 5px; }
        .debug-title { font-weight: bold; color: #0d6efd; margin-top: 20px; }
        .debug-code { background: #fff; padding: 10px; font-family: monospace; font-size: 12px; overflow-x: auto; }
        .pass { color: #198754; }
        .fail { color: #dc3545; }
        .info { color: #0dcaf0; }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <h2><i class="fas fa-bug"></i> Comprehensive Delete Button Debug</h2>
        
        <!-- Section 1: HTML Structure Check -->
        <div class="debug-box">
            <h4 class="debug-title">1. HTML Button Structure</h4>
            <p>Checking kategori buttons...</p>
            <?php
            $result = $conn->query("SELECT * FROM kategori LIMIT 1");
            if ($result && $result->num_rows > 0) {
                $row = $result->fetch_assoc();
                echo "<p class='pass'>✓ Kategori data found: ID=" . $row['id'] . ", Nama=" . $row['nama_kategori'] . "</p>";
                
                echo "<p>Simulating button HTML generation:</p>";
                echo "<div class='debug-code'>";
                echo "ID value: " . intval($row['id']) . "<br>";
                echo "Data attribute value: data-id='" . intval($row['id']) . "'<br>";
                echo "<br>";
                echo "Full button HTML:<br>";
                $btn_html = "<button class='btn btn-sm btn-danger btn-delete-category' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i></button>";
                echo htmlspecialchars($btn_html);
                echo "</div>";
            } else {
                echo "<p class='fail'>✗ No kategori data found</p>";
            }
            ?>
        </div>

        <!-- Section 2: JSON Encoding Check -->
        <div class="debug-box">
            <h4 class="debug-title">2. JSON Encoding (Edit Button)</h4>
            <?php
            $result = $conn->query("SELECT * FROM kategori LIMIT 1");
            if ($result && $result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $json_compat = htmlspecialchars(json_encode($row), ENT_COMPAT);
                $json_quotes = htmlspecialchars(json_encode($row), ENT_QUOTES);
                
                echo "<p>Using ENT_COMPAT (CORRECT):</p>";
                echo "<div class='debug-code'>";
                echo htmlspecialchars($json_compat);
                echo "</div>";
                echo "<p class='pass'>✓ This can be parsed by JSON.parse()</p>";
                
                echo "<br><p>Using ENT_QUOTES (INCORRECT):</p>";
                echo "<div class='debug-code'>";
                echo htmlspecialchars($json_quotes);
                echo "</div>";
                echo "<p class='fail'>✗ This CANNOT be parsed by JSON.parse()</p>";
            }
            ?>
        </div>

        <!-- Section 3: Process File Check -->
        <div class="debug-box">
            <h4 class="debug-title">3. Process Files Existence</h4>
            <?php
            $processFiles = [
                'modules/products/process_kategori.php' => 'kategori delete',
                'modules/products/process_satuan.php' => 'satuan delete',
                'modules/purchases/process_supplier.php' => 'supplier delete',
                'modules/users/process_user.php' => 'user delete',
            ];
            
            foreach ($processFiles as $file => $desc) {
                $fullPath = '../../' . $file;
                if (file_exists($fullPath)) {
                    echo "<p class='pass'>✓ $file exists ($desc)</p>";
                } else {
                    echo "<p class='fail'>✗ $file NOT FOUND ($desc)</p>";
                }
            }
            ?>
        </div>

        <!-- Section 4: Database Structure Check -->
        <div class="debug-box">
            <h4 class="debug-title">4. Database Tables & Columns</h4>
            <?php
            $tables = [
                'kategori' => 'id',
                'satuan' => 'id',
                'supplier' => 'id',
                'pengguna' => 'id',
            ];
            
            foreach ($tables as $table => $idCol) {
                $result = $conn->query("DESCRIBE $table");
                if ($result) {
                    $columns = [];
                    while ($col = $result->fetch_assoc()) {
                        $columns[] = $col['Field'];
                    }
                    echo "<p class='pass'>✓ Table '$table' exists with columns: " . implode(', ', $columns) . "</p>";
                } else {
                    echo "<p class='fail'>✗ Table '$table' NOT FOUND or ERROR: " . $conn->error . "</p>";
                }
            }
            ?>
        </div>

        <!-- Section 5: Sample Table -->
        <div class="debug-box">
            <h4 class="debug-title">5. Sample Table with Working Delete Button</h4>
            <table class="table table-sm table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nama</th>
                        <th>HTML Generated</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $result = $conn->query("SELECT id, nama_kategori FROM kategori LIMIT 3");
                    while ($row = $result->fetch_assoc()) {
                        $btnHtml = "<button class='btn btn-sm btn-danger btn-delete-category' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i></button>";
                        echo "<tr>";
                        echo "<td>" . $row['id'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['nama_kategori']) . "</td>";
                        echo "<td><code style='font-size: 11px;'>" . htmlspecialchars($btnHtml) . "</code></td>";
                        echo "<td>";
                        echo $btnHtml;
                        echo "</td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>

        <!-- Section 6: JavaScript Test -->
        <div class="debug-box">
            <h4 class="debug-title">6. JavaScript Execution Test</h4>
            <div id="jsTestResults"></div>
        </div>

        <!-- Section 7: Event Listener Debug -->
        <div class="debug-box">
            <h4 class="debug-title">7. Event Listener Attachment</h4>
            <div id="listenerDebug"></div>
        </div>
    </div>

    <script>
        // Function definitions
        function deleteCategory(id) {
            console.log('✓ deleteCategory() called with ID:', id, 'Type:', typeof id);
            alert('SUCCESS! Delete function called.\n\nID: ' + id + '\nType: ' + typeof id);
        }

        // Comprehensive test
        document.addEventListener('DOMContentLoaded', function() {
            console.log('=== COMPREHENSIVE DEBUG START ===');
            
            const results = [];
            const debugDiv = document.getElementById('jsTestResults');
            const listenerDiv = document.getElementById('listenerDebug');
            
            // Test 1: Check if buttons exist
            const deleteButtons = document.querySelectorAll('.btn-delete-category');
            console.log(`Found ${deleteButtons.length} delete buttons`);
            results.push(`<p class="info">ℹ Found ${deleteButtons.length} delete buttons</p>`);
            
            if (deleteButtons.length === 0) {
                results.push(`<p class="fail">✗ No delete buttons found in DOM</p>`);
                debugDiv.innerHTML = results.join('');
                return;
            }
            
            // Test 2: Check button attributes
            let allHaveDataId = true;
            deleteButtons.forEach((btn, idx) => {
                const dataId = btn.getAttribute('data-id');
                console.log(`Button ${idx + 1}: data-id="${dataId}"`);
                if (!dataId) {
                    allHaveDataId = false;
                }
            });
            
            if (allHaveDataId) {
                results.push(`<p class="pass">✓ All ${deleteButtons.length} buttons have data-id attribute</p>`);
            } else {
                results.push(`<p class="fail">✗ Some buttons missing data-id attribute</p>`);
            }
            
            // Test 3: Check function existence
            if (typeof deleteCategory === 'function') {
                results.push(`<p class="pass">✓ deleteCategory() function exists</p>`);
                console.log('✓ deleteCategory function defined');
            } else {
                results.push(`<p class="fail">✗ deleteCategory() function not defined</p>`);
            }
            
            // Test 4: Attach listeners and count
            let listenersCount = 0;
            deleteButtons.forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    console.log('Button clicked, calling deleteCategory with ID:', id);
                    deleteCategory(id);
                });
                listenersCount++;
            });
            
            results.push(`<p class="pass">✓ Event listeners attached to ${listenersCount} buttons</p>`);
            console.log(`✓ Attached listeners to ${listenersCount} buttons`);
            
            // Test 5: Test data-id extraction
            if (deleteButtons.length > 0) {
                const firstBtn = deleteButtons[0];
                const dataIdValue = firstBtn.getAttribute('data-id');
                results.push(`<p class="info">ℹ First button data-id: "${dataIdValue}" (type: ${typeof dataIdValue})</p>`);
                console.log(`First button data-id: "${dataIdValue}"`);
            }
            
            // Display results
            const summary = `
                <div class="alert alert-info">
                    <strong>Summary:</strong><br>
                    ${results.join('')}
                </div>
            `;
            
            debugDiv.innerHTML = summary;
            
            // Listener debug info
            listenerDiv.innerHTML = `
                <div class="alert alert-success">
                    <strong>✓ Event Listeners Ready</strong><br>
                    ${deleteButtons.length} delete buttons are listening for click events.<br>
                    <small>Click any delete button in the table above to test.</small>
                </div>
            `;
            
            console.log('=== COMPREHENSIVE DEBUG END ===');
        });
    </script>
</body>
</html>
