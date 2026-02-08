<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$alert = null;
if (isset($_GET['error'])) {
    $err = (int) $_GET['error'];
    if ($err === 1) $alert = ['type' => 'danger', 'msg' => 'Gagal membuat backup. Pastikan mysqldump tersedia.'];
    elseif ($err === 2) $alert = ['type' => 'danger', 'msg' => 'Gagal mengembalikan backup ke database.'];
    elseif ($err === 3) $alert = ['type' => 'danger', 'msg' => 'File upload bermasalah.'];
}
if (isset($_GET['success'])) {
    $alert = ['type' => 'success', 'msg' => 'Backup berhasil dikembalikan.'];
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Backup Database - POS Toko Beras</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-4">
    <div class="card">
        <div class="card-body">
            <h5 class="card-title"><i class="fas fa-database"></i> Backup / Restore Database</h5>
            <?php if ($alert): ?>
                <div class="alert alert-<?php echo htmlspecialchars($alert['type']); ?>" role="alert">
                    <?php echo htmlspecialchars($alert['msg']); ?>
                </div>
            <?php endif; ?>

            <p>Gunakan fitur ini untuk mengunduh snapshot database atau mengunggah file SQL untuk restore.</p>

            <div class="mb-3">
                <a href="process_backup.php?action=backup" class="btn btn-primary">Download Backup (.sql)</a>
                <a href="modules/settings/settings.php" class="btn btn-secondary">Kembali ke Pengaturan</a>
            </div>

            <hr>
            <h6>Restore dari file SQL</h6>
            <form method="post" action="process_backup.php" enctype="multipart/form-data">
                <div class="mb-3">
                    <label for="backupFile" class="form-label">Pilih file .sql</label>
                    <input class="form-control" type="file" id="backupFile" name="backupFile" accept=".sql" required>
                </div>
                <button type="submit" class="btn btn-danger">Upload dan Restore</button>
            </form>
        </div>
    </div>
</div>
<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
