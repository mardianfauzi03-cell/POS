<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../auth/login.php");
    exit;
}

// Test tes print flow
$errors = [];
$success = [];

// 1. Test API endpoint akses
$success[] = "✅ Akses halaman test berhasil";

// 2. Test session
if (isset($_SESSION['loggedin'])) {
    $success[] = "✅ Session aktif";
} else {
    $errors[] = "❌ Session tidak aktif";
}

// 3. Test koneksi database
require_once __DIR__ . '/config/db.php';
if ($conn) {
    $success[] = "✅ Koneksi database berhasil";
} else {
    $errors[] = "❌ Koneksi database gagal";
}

// 4. Test tabel pengaturan
if ($conn) {
    $result = $conn->query("SELECT * FROM pengaturan WHERE id = 1 LIMIT 1");
    if ($result && $result->num_rows > 0) {
        $settings = $result->fetch_assoc();
        $success[] = "✅ Tabel pengaturan ada dengan data";
        
        // Check kolom printer
        $cols_to_check = ['nama_printer_kecil', 'nama_printer_besar', 'printer_struk_type'];
        foreach ($cols_to_check as $col) {
            if (isset($settings[$col])) {
                $success[] = "   ✅ Kolom '$col' ada";
            } else {
                $errors[] = "   ❌ Kolom '$col' tidak ada";
            }
        }
    } else {
        $errors[] = "❌ Tabel pengaturan kosong";
    }
}

// 5. Test session set/get untuk tes print
$_SESSION['test_print_content'] = "TEST CONTENT";
$_SESSION['test_print_printer'] = "Test Printer";

if (isset($_SESSION['test_print_content'])) {
    $success[] = "✅ Session test_print_content bisa disimpan";
} else {
    $errors[] = "❌ Session test_print_content gagal disimpan";
}

// 6. Test unset session
unset($_SESSION['test_print_content']);
if (!isset($_SESSION['test_print_content'])) {
    $success[] = "✅ Session test_print_content bisa dihapus";
} else {
    $errors[] = "❌ Session test_print_content tidak bisa dihapus";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Tes Print</title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            padding: 20px;
        }
        .container {
            max-width: 800px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-microscope"></i> Test Tes Print System</h5>
            </div>
            <div class="card-body">
                <?php if (!empty($success)): ?>
                <h6 class="text-success mb-3"><i class="fas fa-check-circle"></i> Berhasil:</h6>
                <div class="alert alert-success" role="alert">
                    <?php foreach ($success as $msg): ?>
                        <div><?php echo htmlspecialchars($msg); ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                <h6 class="text-danger mb-3"><i class="fas fa-exclamation-circle"></i> Error:</h6>
                <div class="alert alert-danger" role="alert">
                    <?php foreach ($errors as $msg): ?>
                        <div><?php echo htmlspecialchars($msg); ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <hr>

                <h6 class="mt-4">📋 Info Sistem:</h6>
                <table class="table table-sm">
                    <tr>
                        <td><strong>PHP Version:</strong></td>
                        <td><?php echo phpversion(); ?></td>
                    </tr>
                    <tr>
                        <td><strong>Session ID:</strong></td>
                        <td><?php echo session_id(); ?></td>
                    </tr>
                    <tr>
                        <td><strong>Username:</strong></td>
                        <td><?php echo $_SESSION['username'] ?? 'N/A'; ?></td>
                    </tr>
                    <tr>
                        <td><strong>Role:</strong></td>
                        <td><?php echo $_SESSION['role'] ?? 'N/A'; ?></td>
                    </tr>
                </table>

                <hr>

                <div class="alert alert-info">
                    <h6><i class="fas fa-info-circle"></i> Langkah Selanjutnya:</h6>
                    <ol class="mb-0">
                        <li>Buka browser console (F12) sambil di halaman pengaturan printer</li>
                        <li>Klik tombol "Tes Print"</li>
                        <li>Perhatikan apa yang ditampilkan di console</li>
                        <li>Screenshot console output dan share untuk lebih detail debugging</li>
                    </ol>
                </div>
            </div>
        </div>

        <div class="mt-3">
            <a href="modules/settings/settings.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Kembali ke Pengaturan
            </a>
        </div>
    </div>

    <script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
