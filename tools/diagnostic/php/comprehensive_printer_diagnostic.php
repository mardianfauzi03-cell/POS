<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}

require_once __DIR__ . '/config/db.php';

$results = [];
$errors = [];
$warnings = [];

// ========================================
// 1. CHECK DATABASE STRUCTURE
// ========================================
$results[] = "=== DATABASE STRUCTURE CHECK ===";

// Check tabel pengaturan exists
$table_check = $conn->query("SHOW TABLES LIKE 'pengaturan'");
if ($table_check && $table_check->num_rows > 0) {
    $results[] = "✅ Tabel 'pengaturan' exists";
    
    // Check all required columns
    $required_columns = [
        'nama_printer_kecil',
        'nama_printer_besar',
        'printer_struk_type',
        'printer_pembelian_type',
        'printer_laporan_type',
        'printer_retur_type',
        'printer_hutang_type',
        'printer_pulang_type'
    ];
    
    $columns_query = $conn->query("SHOW COLUMNS FROM pengaturan");
    $existing_columns = [];
    while ($row = $columns_query->fetch_assoc()) {
        $existing_columns[] = $row['Field'];
    }
    
    foreach ($required_columns as $col) {
        if (in_array($col, $existing_columns)) {
            $results[] = "  ✅ Kolom '$col' exists";
        } else {
            $errors[] = "  ❌ Kolom '$col' TIDAK ADA - perlu ditambahkan!";
        }
    }
} else {
    $errors[] = "❌ Tabel 'pengaturan' TIDAK ADA!";
}

// ========================================
// 2. CHECK CURRENT SETTINGS DATA
// ========================================
$results[] = "\n=== CURRENT SETTINGS DATA ===";

$settings_query = $conn->query("SELECT * FROM pengaturan WHERE id = 1");
if ($settings_query && $settings_query->num_rows > 0) {
    $settings = $settings_query->fetch_assoc();
    $results[] = "✅ Settings record exists (id=1)";
    
    $results[] = "Data Printer:";
    $results[] = "  - Nama Printer Kecil: " . ($settings['nama_printer_kecil'] ?? 'NULL');
    $results[] = "  - Nama Printer Besar: " . ($settings['nama_printer_besar'] ?? 'NULL');
    $results[] = "  - Struk Type: " . ($settings['printer_struk_type'] ?? 'NULL');
    $results[] = "  - Pembelian Type: " . ($settings['printer_pembelian_type'] ?? 'NULL');
    $results[] = "  - Laporan Type: " . ($settings['printer_laporan_type'] ?? 'NULL');
    $results[] = "  - Retur Type: " . ($settings['printer_retur_type'] ?? 'NULL');
    $results[] = "  - Hutang Type: " . ($settings['printer_hutang_type'] ?? 'NULL');
    $results[] = "  - Pulang Type: " . ($settings['printer_pulang_type'] ?? 'NULL');
    
    if (empty($settings['nama_printer_kecil']) && empty($settings['nama_printer_besar'])) {
        $warnings[] = "⚠️ Belum ada printer yang dipilih di pengaturan";
    }
} else {
    $errors[] = "❌ Tidak ada settings record (id=1)";
}

// ========================================
// 3. CHECK FILE EXISTENCE
// ========================================
$results[] = "\n=== FILE EXISTENCE CHECK ===";

$required_files = [
    'process_app_settings.php' => __DIR__ . '/process_app_settings.php',
    'modules/settings/settings.php' => __DIR__ . '/modules/settings/settings.php',
    'api/test_print.php' => __DIR__ . '/api/test_print.php',
    'modules/settings/test_print_preview.php' => __DIR__ . '/modules/settings/test_print_preview.php'
];

foreach ($required_files as $name => $path) {
    if (file_exists($path)) {
        $results[] = "✅ File exists: $name";
        $results[] = "   Path: " . realpath($path);
    } else {
        $errors[] = "❌ File NOT FOUND: $name";
        $errors[] = "   Expected: $path";
    }
}

// ========================================
// 4. CHECK API ENDPOINT ACCESSIBILITY
// ========================================
$results[] = "\n=== API ENDPOINT CHECK ===";

$api_file = __DIR__ . '/api/test_print.php';
if (file_exists($api_file)) {
    $results[] = "✅ API file accessible at: " . realpath($api_file);
    
    // Check if file is readable
    if (is_readable($api_file)) {
        $results[] = "✅ API file is readable";
    } else {
        $errors[] = "❌ API file exists but NOT READABLE";
    }
    
    // Check file permissions
    $perms = fileperms($api_file);
    $results[] = "  File permissions: " . decoct($perms & 0777);
} else {
    $errors[] = "❌ API file does not exist";
}

// ========================================
// 5. TEST SESSION FUNCTIONALITY
// ========================================
$results[] = "\n=== SESSION FUNCTIONALITY TEST ===";

// Test session write
$_SESSION['test_diagnostic'] = 'test_value_' . time();
if (isset($_SESSION['test_diagnostic'])) {
    $results[] = "✅ Session WRITE works";
    $results[] = "  Test value: " . $_SESSION['test_diagnostic'];
} else {
    $errors[] = "❌ Session WRITE failed";
}

// Test session read
$test_val = $_SESSION['test_diagnostic'] ?? null;
if ($test_val) {
    $results[] = "✅ Session READ works";
} else {
    $errors[] = "❌ Session READ failed";
}

// Clean up
unset($_SESSION['test_diagnostic']);

$results[] = "Session Info:";
$results[] = "  - Session ID: " . session_id();
$results[] = "  - Session Name: " . session_name();
$results[] = "  - Save Path: " . session_save_path();

// ========================================
// 6. TEST API CALL (INTERNAL)
// ========================================
$results[] = "\n=== INTERNAL API TEST ===";

// Simulate API request data
$test_printer_name = "Test Printer - Diagnostic";
$test_printer_type = "small";

$_SESSION['test_print_content'] = "TEST CONTENT - " . date('Y-m-d H:i:s');
$_SESSION['test_print_printer'] = $test_printer_name;

if (isset($_SESSION['test_print_content']) && isset($_SESSION['test_print_printer'])) {
    $results[] = "✅ Test session data stored successfully";
    $results[] = "  Content length: " . strlen($_SESSION['test_print_content']);
    $results[] = "  Printer: " . $_SESSION['test_print_printer'];
} else {
    $errors[] = "❌ Failed to store test session data";
}

// ========================================
// 7. CHECK JAVASCRIPT FILES
// ========================================
$results[] = "\n=== JAVASCRIPT/ASSETS CHECK ===";

$asset_files = [
    'bootstrap CSS' => __DIR__ . '/assets/vendor/bootstrap/css/bootstrap.min.css',
    'bootstrap JS' => __DIR__ . '/assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
    'fontawesome CSS' => __DIR__ . '/assets/vendor/fontawesome/css/all.min.css'
];

foreach ($asset_files as $name => $path) {
    if (file_exists($path)) {
        $results[] = "✅ $name exists";
    } else {
        $warnings[] = "⚠️ $name NOT FOUND (may cause UI issues)";
    }
}

// ========================================
// 8. SERVER ENVIRONMENT CHECK
// ========================================
$results[] = "\n=== SERVER ENVIRONMENT ===";

$results[] = "PHP Version: " . phpversion();
$results[] = "Server Software: " . ($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown');
$results[] = "Document Root: " . $_SERVER['DOCUMENT_ROOT'];
$results[] = "Script Filename: " . $_SERVER['SCRIPT_FILENAME'];
$results[] = "Current Working Dir: " . getcwd();

// ========================================
// 9. URL GENERATION TEST
// ========================================
$results[] = "\n=== URL GENERATION TEST ===";

$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$script_path = dirname($_SERVER['SCRIPT_NAME']);

$results[] = "Protocol: $protocol";
$results[] = "Host: $host";
$results[] = "Script Path: $script_path";
$results[] = "Base URL: $protocol://$host$script_path";

$expected_api_url = "$protocol://$host$script_path/api/test_print.php";
$expected_preview_url = "$protocol://$host$script_path/modules/settings/test_print_preview.php";

$results[] = "\nExpected URLs:";
$results[] = "  API: $expected_api_url";
$results[] = "  Preview: $expected_preview_url";

// ========================================
// SUMMARY
// ========================================
$total_errors = count($errors);
$total_warnings = count($warnings);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprehensive Printer Diagnostic</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; padding: 20px; font-family: monospace; }
        .container { max-width: 1200px; }
        .result-box { background: #1e1e1e; color: #0f0; padding: 20px; border-radius: 5px; white-space: pre-wrap; font-size: 13px; max-height: 600px; overflow-y: auto; }
        .error-box { background: #3d1e1e; color: #ff6b6b; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .warning-box { background: #3d3d1e; color: #ffd93d; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .summary { padding: 20px; border-radius: 5px; margin: 20px 0; }
        .summary.good { background: #1e3d1e; color: #6bff6b; }
        .summary.bad { background: #3d1e1e; color: #ff6b6b; }
        .fix-sql { background: #2d2d2d; color: #fff; padding: 15px; border-radius: 5px; margin: 10px 0; overflow-x: auto; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0"><i class="fas fa-stethoscope"></i> Comprehensive Printer System Diagnostic</h5>
            </div>
            <div class="card-body">
                
                <!-- SUMMARY -->
                <div class="summary <?php echo $total_errors === 0 ? 'good' : 'bad'; ?>">
                    <h4>
                        <?php if ($total_errors === 0): ?>
                            ✅ SISTEM TERDETEKSI LENGKAP
                        <?php else: ?>
                            ❌ DITEMUKAN <?php echo $total_errors; ?> ERROR
                        <?php endif; ?>
                    </h4>
                    <?php if ($total_warnings > 0): ?>
                        <p>⚠️ <?php echo $total_warnings; ?> warning(s) detected</p>
                    <?php endif; ?>
                </div>

                <!-- ERRORS -->
                <?php if (!empty($errors)): ?>
                <div class="error-box">
                    <h6><i class="fas fa-exclamation-triangle"></i> ERRORS DETECTED:</h6>
                    <?php foreach ($errors as $error): ?>
                        <div><?php echo htmlspecialchars($error); ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- WARNINGS -->
                <?php if (!empty($warnings)): ?>
                <div class="warning-box">
                    <h6><i class="fas fa-exclamation-circle"></i> WARNINGS:</h6>
                    <?php foreach ($warnings as $warning): ?>
                        <div><?php echo htmlspecialchars($warning); ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- DETAILED RESULTS -->
                <h6 class="mt-4">Detailed Diagnostic Results:</h6>
                <div class="result-box">
<?php foreach ($results as $result): ?>
<?php echo htmlspecialchars($result) . "\n"; ?>
<?php endforeach; ?>
                </div>

                <!-- FIX MISSING COLUMNS -->
                <?php if (in_array("  ❌ Kolom 'nama_printer_kecil' TIDAK ADA - perlu ditambahkan!", $errors)): ?>
                <div class="card mt-4 border-danger">
                    <div class="card-header bg-danger text-white">
                        <h6 class="mb-0"><i class="fas fa-wrench"></i> FIX: Missing Database Columns</h6>
                    </div>
                    <div class="card-body">
                        <p>Kolom printer belum ada di database. Jalankan query ini:</p>
                        <div class="fix-sql">
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS nama_printer_kecil VARCHAR(255) DEFAULT '';
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS nama_printer_besar VARCHAR(255) DEFAULT '';
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS printer_struk_type VARCHAR(10) DEFAULT 'small';
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS printer_pembelian_type VARCHAR(10) DEFAULT 'small';
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS printer_laporan_type VARCHAR(10) DEFAULT 'large';
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS printer_retur_type VARCHAR(10) DEFAULT 'small';
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS printer_hutang_type VARCHAR(10) DEFAULT 'large';
ALTER TABLE pengaturan ADD COLUMN IF NOT EXISTS printer_pulang_type VARCHAR(10) DEFAULT 'large';
                        </div>
                        <button class="btn btn-danger mt-2" onclick="fixDatabase()">
                            <i class="fas fa-magic"></i> Auto-Fix Database
                        </button>
                        <div id="fix-result" class="mt-3"></div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- ACTION BUTTONS -->
                <div class="mt-4">
                    <a href="modules/settings/settings.php" class="btn btn-primary">
                        <i class="fas fa-cog"></i> Go to Settings
                    </a>
                    <a href="api_tester.php" class="btn btn-success">
                        <i class="fas fa-flask"></i> API Tester
                    </a>
                    <button class="btn btn-info" onclick="location.reload()">
                        <i class="fas fa-sync"></i> Re-Run Diagnostic
                    </button>
                    <button class="btn btn-secondary" onclick="copyResults()">
                        <i class="fas fa-copy"></i> Copy Results
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        function copyResults() {
            const results = document.querySelector('.result-box').textContent;
            navigator.clipboard.writeText(results).then(() => {
                alert('✅ Results copied to clipboard!');
            });
        }

        function fixDatabase() {
            const resultDiv = document.getElementById('fix-result');
            resultDiv.innerHTML = '<div class="alert alert-info">Fixing database...</div>';
            
            fetch('fix_printer_database.php', {
                method: 'POST'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    resultDiv.innerHTML = '<div class="alert alert-success">✅ Database fixed! Please reload this page.</div>';
                    setTimeout(() => location.reload(), 2000);
                } else {
                    resultDiv.innerHTML = '<div class="alert alert-danger">❌ Error: ' + data.error + '</div>';
                }
            })
            .catch(error => {
                resultDiv.innerHTML = '<div class="alert alert-danger">❌ Error: ' + error.message + '</div>';
            });
        }
    </script>
</body>
</html>
