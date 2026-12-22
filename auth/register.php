<?php
http_response_code(403);
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi Dinonaktifkan</title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="card shadow-sm border-0" style="max-width: 420px;">
        <div class="card-body p-4 text-center">
            <h5 class="fw-bold text-danger mb-2">Registrasi Publik Dinonaktifkan</h5>
            <p class="text-muted small mb-3">Pembuatan akun pengguna hanya dapat dilakukan oleh Administrator Toko atau Super Admin.</p>
            <a href="login.php" class="btn btn-primary btn-sm">Kembali ke Login</a>
        </div>
    </div>
</body>
</html>
