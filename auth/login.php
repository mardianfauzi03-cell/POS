<?php 
session_start();
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}
// Load DB config directly from config/db.php to avoid missing root db.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/branding.php';
require_once __DIR__ . '/../helpers/store_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/menu_access_helper.php';

// Jika pengguna sudah login, jangan tampilkan halaman login lagi (termasuk saat klik Back browser)
if (!empty($_SESSION['loggedin']) && $_SESSION['loggedin'] === true && !empty($_SESSION['user_id'])) {
    $uidCheck = (int)$_SESSION['user_id'];
    $uStmt = $conn->prepare("SELECT * FROM pengguna WHERE id = ? LIMIT 1");
    if ($uStmt) {
        $uStmt->bind_param("i", $uidCheck);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        $loggedUser = $uRes ? $uRes->fetch_assoc() : null;
        $uStmt->close();
        if ($loggedUser) {
            $redirectTarget = resolveUserPostLoginRedirect($conn, $loggedUser);
            if ($redirectTarget !== null) {
                header("Location: " . $redirectTarget);
                exit;
            }
        }
    }
}

// Pisahkan Identitas Aplikasi/Platform vs Nama Toko:
if (isset($_GET['expired']) && $_GET['expired'] == '1' && empty($_SESSION['error'])) {
    $r = (string)($_GET['reason'] ?? '');
    $_SESSION['error'] = ($r === 'absolute_timeout')
        ? 'Batas maksimum waktu sesi login telah tercapai. Silakan login kembali.'
        : 'Sesi login Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.';
}
// - Online Edition (sebelum login): tampilkan Nama Aplikasi/Platform dari config/branding.php (.env APP_NAME)
// - Offline Edition / jika sesi toko sudah ada: tampilkan Nama Toko aktif, fallback ke Nama Aplikasi/Platform
$appBrandName = getAppBrandName();
$appTagline = getAppTagline();
$logo_toko_url = '';
$displayLoginTitle = $appBrandName;

if (function_exists('isOfflineEdition') && isOfflineEdition()) {
    $storeSettings = getStoreSettings($conn, 1, 1);
    $rawStoreName = trim((string)($storeSettings['nama_toko'] ?? ''));
    if ($rawStoreName !== '' && strcasecmp($rawStoreName, 'Toko') !== 0) {
        $displayLoginTitle = $rawStoreName;
    }
    $logo_toko_url = getStoreLogoUrl($storeSettings['logo_toko'] ?? '');
} elseif (!empty($_SESSION['tenant_id']) && !empty($_SESSION['active_store_id'])) {
    $storeSettings = getStoreSettings($conn, (int)$_SESSION['tenant_id'], (int)$_SESSION['active_store_id']);
    $rawStoreName = trim((string)($storeSettings['nama_toko'] ?? ''));
    if ($rawStoreName !== '' && strcasecmp($rawStoreName, 'Toko') !== 0) {
        $displayLoginTitle = $rawStoreName;
    }
    $logo_toko_url = getStoreLogoUrl($storeSettings['logo_toko'] ?? '');
}
$nama_toko = htmlspecialchars($displayLoginTitle);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content">
    <title>Login - <?php echo $nama_toko; ?></title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            overflow-x: hidden;
        }

        body {
            min-height: 100vh;
            min-height: 100dvh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            padding: env(safe-area-inset-top, 0px) env(safe-area-inset-right, 0px) env(safe-area-inset-bottom, 0px) env(safe-area-inset-left, 0px);
        }

        .login-container {
            width: 100%;
            max-width: 450px;
            padding: 20px;
            margin: auto;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.95);
            border: none;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            backdrop-filter: blur(10px);
            animation: slideUp 0.5s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 40px 30px;
            text-align: center;
            color: white;
        }

        .login-header h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }

        .login-header p {
            font-size: 14px;
            opacity: 0.9;
            margin: 0;
            font-weight: 300;
        }

        .login-header .logo-icon {
            font-size: 50px;
            margin-bottom: 15px;
            display: inline-block;
            animation: float 3s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% {
                transform: translateY(0px);
            }
            50% {
                transform: translateY(-10px);
            }
        }

        .login-body {
            padding: 40px 35px;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control {
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 15px;
            transition: all 0.3s ease;
            background-color: #f9f9f9;
        }

        .form-control:focus {
            border-color: #667eea;
            background-color: #fff;
            box-shadow: 0 0 0 0 rgba(102, 126, 234, 0.1);
            outline: none;
        }

        .form-control::placeholder {
            color: #999;
        }

        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 12px;
            padding: 13px 30px;
            font-size: 16px;
            font-weight: 600;
            color: white;
            text-transform: uppercase;
            letter-spacing: 1px;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
            width: 100%;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 40px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .btn-login:active {
            transform: translateY(0);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.2);
        }

        .login-footer {
            padding: 20px 35px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e0e0e0;
        }

        .login-footer p {
            margin: 0;
            font-size: 14px;
            color: #666;
        }

        .btn-register {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-block;
            margin-top: 10px;
        }

        .btn-register:hover {
            color: #764ba2;
            text-decoration: underline;
        }

        .divider {
            text-align: center;
            margin: 20px 0;
            font-size: 13px;
            color: #999;
        }

        .divider::before {
            content: '';
            display: inline-block;
            width: 40%;
            height: 1px;
            background: #ddd;
            vertical-align: middle;
            margin-right: 10px;
        }

        .divider::after {
            content: '';
            display: inline-block;
            width: 40%;
            height: 1px;
            background: #ddd;
            vertical-align: middle;
            margin-left: 10px;
        }

        /* Alert Styles */
        .alert {
            border: none;
            border-radius: 12px;
            margin-bottom: 20px;
            animation: slideDown 0.3s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-danger {
            background-color: #fee;
            color: #c33;
            border-left: 4px solid #c33;
        }

        .alert-success {
            background-color: #efe;
            color: #3c3;
            border-left: 4px solid #3c3;
        }

        /* Responsive */
        @media (max-width: 576px) {
            .login-container {
                padding: 14px 16px;
            }

            .login-card {
                border-radius: 15px;
            }

            .login-header {
                padding: 26px 20px;
            }

            .login-header h1 {
                font-size: 23px;
            }

            .login-body {
                padding: 26px 20px;
            }

            .login-footer {
                padding: 14px 20px;
            }

            .form-control {
                font-size: 16px; /* Prevents zoom on iOS */
            }
        }

        /* Compact vertical spacing when virtual keyboard is active or screen height is short (mobile landscape) */
        @media (max-height: 640px) {
            .login-container {
                margin: 8px auto;
                padding: 10px 14px;
            }

            .login-header {
                padding: 16px 18px;
            }

            .login-header .logo-icon {
                font-size: 32px;
                margin-bottom: 6px;
            }

            .login-header img {
                max-height: 48px !important;
            }

            .login-header h1 {
                font-size: 20px;
                margin-bottom: 4px;
            }

            .login-body {
                padding: 18px 18px;
            }

            .form-group {
                margin-bottom: 14px;
            }

            .login-footer {
                padding: 10px 18px;
            }
        }

        body.keyboard-open .login-container {
            margin: 6px auto 20px auto;
        }

        body.keyboard-open .login-header {
            padding: 14px 18px;
        }

        body.keyboard-open .login-header .logo-icon {
            font-size: 28px;
            margin-bottom: 4px;
        }

        body.keyboard-open .login-header img {
            max-height: 44px !important;
        }

        body.keyboard-open .login-header h1 {
            font-size: 19px;
            margin-bottom: 2px;
        }

        body.keyboard-open .login-body {
            padding: 16px 18px;
        }

        body.keyboard-open .form-group {
            margin-bottom: 12px;
        }

        body.keyboard-open .login-footer {
            padding: 10px 18px;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <!-- Header -->
            <div class="login-header">
                <?php if (!empty($logo_toko_url)): ?>
                    <div class="mb-3 text-center">
                        <img src="<?php echo htmlspecialchars($logo_toko_url); ?>" alt="Logo Toko" style="max-height: 75px; max-width: 180px; object-fit: contain; filter: drop-shadow(0 4px 10px rgba(0,0,0,0.25));" class="img-fluid">
                    </div>
                <?php else: ?>
                    <div class="logo-icon">
                        <i class="fas fa-shopping-bag"></i>
                    </div>
                <?php endif; ?>
                <h1><?php echo $nama_toko; ?></h1>
                <p>Point of Sales System</p>
            </div>

            <!-- Body -->
            <div class="login-body">
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo htmlspecialchars((string)$_SESSION['error'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success" role="alert">
                        <i class="fas fa-check-circle"></i>
                        <?php echo htmlspecialchars((string)$_SESSION['success'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php unset($_SESSION['success']); ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="process_login.php">
                    <?php echo csrfField(); ?>
                    <div class="form-group">
                        <label for="username"><i class="fas fa-user"></i> Username</label>
                        <input 
                            type="text" 
                            class="form-control" 
                            id="username" 
                            name="username" 
                            placeholder="Masukkan username Anda"
                            autofocus
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="password"><i class="fas fa-lock"></i> Password</label>
                        <input 
                            type="password" 
                            class="form-control" 
                            id="password" 
                            name="password" 
                            placeholder="Masukkan password Anda"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-login">
                        <i class="fas fa-sign-in-alt"></i> Login
                    </button>
                </form>
            </div>

            <!-- Footer -->
            <div class="login-footer">
                <p>
                    <i class="fas fa-shield-alt"></i> Login aman dan terpercaya
                </p>
            </div>
        </div>
    </div>

    <script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-dismiss alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Desktop subtle input scale; mobile virtual keyboard & orientation handling via visualViewport
        const inputs = document.querySelectorAll('.form-control');
        const loginBtn = document.querySelector('.btn-login');
        const isTouchLikeViewport = function() {
            return window.innerWidth <= 1024 || ('ontouchstart' in window) || (navigator.maxTouchPoints > 0);
        };

        let lastViewportWidth = window.innerWidth;
        let baselineViewportHeight = (window.visualViewport ? window.visualViewport.height : window.innerHeight);

        function syncKeyboardLayout() {
            const vv = window.visualViewport;
            const curW = vv ? vv.width : window.innerWidth;
            const curH = vv ? vv.height : window.innerHeight;

            if (Math.abs(curW - lastViewportWidth) > 80) {
                lastViewportWidth = curW;
                baselineViewportHeight = curH;
            } else if (curH > baselineViewportHeight) {
                baselineViewportHeight = curH;
            }

            const activeTag = document.activeElement ? document.activeElement.tagName : '';
            const inputFocused = activeTag === 'INPUT' || activeTag === 'TEXTAREA' || activeTag === 'SELECT';
            const heightDrop = baselineViewportHeight - curH;
            const keyboardOpen = isTouchLikeViewport() && (heightDrop > 120 || (inputFocused && curH < 540));

            document.body.classList.toggle('keyboard-open', keyboardOpen);

            if (vv && isTouchLikeViewport()) {
                const coveredBottom = Math.max(0, window.innerHeight - curH - (vv.offsetTop || 0));
                document.body.style.paddingBottom = keyboardOpen && coveredBottom > 20
                    ? (coveredBottom + 16) + 'px'
                    : '';
            } else {
                document.body.style.paddingBottom = '';
            }
        }

        function ensureFieldAndLoginVisible(targetEl) {
            if (!isTouchLikeViewport()) return;
            setTimeout(function() {
                syncKeyboardLayout();
                if (targetEl && typeof targetEl.scrollIntoView === 'function') {
                    targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                if (loginBtn && document.activeElement && document.activeElement.id === 'password') {
                    const rect = loginBtn.getBoundingClientRect();
                    const visibleBottom = window.visualViewport ? window.visualViewport.height : window.innerHeight;
                    if (rect.bottom > visibleBottom - 8) {
                        loginBtn.scrollIntoView({ behavior: 'smooth', block: 'end' });
                    }
                }
            }, 180);
        }

        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                if (window.innerWidth > 768) {
                    this.parentElement.style.transform = 'scale(1.02)';
                }
                ensureFieldAndLoginVisible(this);
            });
            input.addEventListener('blur', function() {
                this.parentElement.style.transform = 'scale(1)';
                setTimeout(syncKeyboardLayout, 140);
            });
        });

        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', syncKeyboardLayout);
            window.visualViewport.addEventListener('scroll', syncKeyboardLayout);
        }
        window.addEventListener('orientationchange', function() {
            setTimeout(function() {
                lastViewportWidth = window.innerWidth;
                baselineViewportHeight = window.visualViewport ? window.visualViewport.height : window.innerHeight;
                syncKeyboardLayout();
            }, 250);
        });
    </script>
</body>
</html>
