<?php
session_start();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Debug Session</title>
    <style>
        body { font-family: monospace; background: #f0f0f0; padding: 20px; }
        .box { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        h2 { background: #333; color: white; padding: 10px; margin: -20px -20px 20px; }
    </style>
</head>
<body>
    <div class="box">
        <h2>Session Variables</h2>
        <pre><?php print_r($_SESSION); ?></pre>
    </div>
    
    <div class="box">
        <h2>Session Role Check</h2>
        <?php if (isset($_SESSION['role'])): ?>
            <p>✓ Role is set: <strong><?php echo $_SESSION['role']; ?></strong></p>
            <p>Role === 'admin': <?php echo ($_SESSION['role'] === 'admin') ? 'TRUE ✓' : 'FALSE ✗'; ?></p>
        <?php else: ?>
            <p>✗ Role not set in session</p>
        <?php endif; ?>
    </div>

    <div class="box">
        <h2>Test Dropdown Display</h2>
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <p style="color: green;">✓ Dropdown should be VISIBLE (role is admin)</p>
        <?php else: ?>
            <p style="color: red;">✗ Dropdown will be HIDDEN (role is not admin)</p>
        <?php endif; ?>
    </div>

    <div class="box">
        <h2>Back to Login</h2>
        <a href="logout.php" style="padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 5px;">Logout & Back to Login</a>
    </div>
</body>
</html>
