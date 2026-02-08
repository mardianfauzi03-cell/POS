<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Debug Session</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #f5f5f5; }
        .debug-box { background: white; padding: 20px; border-radius: 8px; margin: 10px 0; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .success { color: #28a745; font-weight: bold; }
        .error { color: #dc3545; font-weight: bold; }
        .warning { color: #ffc107; font-weight: bold; }
        pre { background: #263238; color: #aed581; padding: 15px; border-radius: 5px; overflow: auto; }
        h3 { border-bottom: 2px solid #007bff; padding-bottom: 10px; }
    </style>
</head>
<body>
    <h1>🔍 Session Debug</h1>
    
    <div class="debug-box">
        <h3>Session Data</h3>
        <pre><?php print_r($_SESSION); ?></pre>
    </div>
    
    <div class="debug-box">
        <h3>Role Check Results</h3>
        <?php
        $role = $_SESSION['role'] ?? 'NOT SET';
        echo "<p><strong>Session Role:</strong> <code>" . htmlspecialchars($role) . "</code></p>";
        echo "<p><strong>Role Type:</strong> <code>" . gettype($role) . "</code></p>";
        echo "<p><strong>Role Length:</strong> <code>" . strlen($role) . "</code></p>";
        
        echo "<h4>Comparison Tests:</h4>";
        
        // Test 1: Exact match (case sensitive)
        if ($role === 'admin') {
            echo "<p class='success'>✓ role === 'admin' (lowercase)</p>";
        } else {
            echo "<p class='error'>✗ role !== 'admin' (lowercase)</p>";
        }
        
        // Test 2: Exact match Admin
        if ($role === 'Admin') {
            echo "<p class='success'>✓ role === 'Admin' (capital A)</p>";
        } else {
            echo "<p class='error'>✗ role !== 'Admin' (capital A)</p>";
        }
        
        // Test 3: Case insensitive
        if (strtolower($role) === 'admin') {
            echo "<p class='success'>✓ strtolower(role) === 'admin' (RECOMMENDED)</p>";
        } else {
            echo "<p class='error'>✗ strtolower(role) !== 'admin'</p>";
        }
        
        // Test 4: Check whitespace
        $trimmed = trim($role);
        if ($trimmed !== $role) {
            echo "<p class='warning'>⚠ Role has whitespace! Original: '" . htmlspecialchars($role) . "' Trimmed: '" . htmlspecialchars($trimmed) . "'</p>";
        } else {
            echo "<p class='success'>✓ No whitespace in role</p>";
        }
        ?>
    </div>
    
    <div class="debug-box">
        <h3>Access Test</h3>
        <?php
        if (strtolower($_SESSION['role']) === 'admin') {
            echo "<p class='success'>✓ You HAVE access to PO and Pengiriman modules</p>";
            echo "<p>You can access:</p>";
            echo "<ul>";
            echo "<li><a href='po_barang.php'>PO Barang</a></li>";
            echo "<li><a href='pengiriman_antar_toko.php'>Pengiriman Antar Toko</a></li>";
            echo "<li><a href='laporan_pengiriman.php'>Laporan Pengiriman</a></li>";
            echo "</ul>";
        } else {
            echo "<p class='error'>✗ You DO NOT have access to admin modules</p>";
            echo "<p>Your role: <strong>" . htmlspecialchars($role) . "</strong></p>";
        }
        ?>
    </div>
    
    <div class="debug-box">
        <h3>Form Submit Test</h3>
        <p>Test if form can be submitted to process files:</p>
        <form method="POST" action="test_process_po.php" style="margin: 10px 0;">
            <input type="hidden" name="test" value="1">
            <button type="submit" style="padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer;">Test PO Process</button>
        </form>
        <form method="POST" action="test_process_pengiriman.php" style="margin: 10px 0;">
            <input type="hidden" name="test" value="1">
            <button type="submit" style="padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 5px; cursor: pointer;">Test Pengiriman Process</button>
        </form>
    </div>
    
    <hr>
    <p><a href="index.php">← Back to Dashboard</a></p>
</body>
</html>
