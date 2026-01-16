<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: login.php"); exit; } include 'db.php'; ?>
<!DOCTYPE html>
<html>
<head>
    <title>Check HTML Structure</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-5">
    <h2>HTML Structure Check</h2>
    
    <div class="alert alert-info">
        <h4>Session Info</h4>
        <p>Role: <strong><?php echo $_SESSION['role']; ?></strong></p>
        <p>Is Admin: <strong><?php echo ($_SESSION['role'] === 'admin') ? 'YES' : 'NO'; ?></strong></p>
    </div>

    <?php
    $file = 'index.php';
    $content = file_get_contents($file);
    
    // Check for dropdown HTML
    echo '<h4>Checking ' . htmlspecialchars($file) . ':</h4>';
    
    $checks = [
        'dropdown-toggle' => substr_count($content, 'dropdown-toggle'),
        'dropdown-menu' => substr_count($content, 'dropdown-menu'),
        'Manajemen' => substr_count($content, 'Manajemen'),
        'Laporan' => substr_count($content, 'Laporan'),
        'dropdown class' => substr_count($content, 'class="dropdown"'),
    ];
    
    echo '<table class="table">';
    foreach ($checks as $key => $count) {
        $status = $count > 0 ? '<span class="badge bg-success">✓ Found</span>' : '<span class="badge bg-danger">✗ Missing</span>';
        echo '<tr><td>' . htmlspecialchars($key) . '</td><td>' . $count . '</td><td>' . $status . '</td></tr>';
    }
    echo '</table>';
    
    // Check if dropdown is inside admin IF statement
    echo '<h4>Dropdown Admin Check:</h4>';
    preg_match_all('/\<\?php\s+if\s+\(\$_SESSION\[.role.\]\s*===\s*["\']admin["\']\):\s*\?>.*?<li\s+class="dropdown">/s', $content, $matches);
    if (count($matches[0]) > 0) {
        echo '<p><span class="badge bg-success">✓ Dropdown is inside admin IF block</span></p>';
    } else {
        echo '<p><span class="badge bg-warning">⚠ Dropdown might not be in admin IF block</span></p>';
    }
    
    // Show raw HTML of dropdown section
    echo '<h4>Raw Dropdown HTML (from index.php):</h4>';
    echo '<pre style="background: #f5f5f5; padding: 10px; border-radius: 5px; overflow-x: auto;">';
    
    // Extract dropdown section
    if (preg_match('/<li class="dropdown">.*?<\/li>\s*<\?php endif; \?>/s', $content, $match)) {
        echo htmlspecialchars(substr($match[0], 0, 500)) . '...';
    } else {
        echo 'Could not find dropdown HTML pattern';
    }
    
    echo '</pre>';
    
    ?>
    
</div>
</body>
</html>
