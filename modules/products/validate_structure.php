<?php
// Validate HTML structure in all category files

$files = [
    'kategori.php' => 'deleteCategory',
    'multisatuan.php' => 'deleteUnit',
    '../purchases/suppliers.php' => 'deleteSupplier',
    '../users/users.php' => 'deleteUser',
    'products.php' => 'hapusProduk'
];

echo "<h2>HTML Structure Validation</h2>";

foreach ($files as $file => $func) {
    $path = __DIR__ . '/' . $file;
    if (!file_exists($path)) {
        $path = __DIR__ . '/../purchases/' . basename($file);
    }
    if (!file_exists($path)) {
        $path = __DIR__ . '/../users/' . basename($file);
    }
    
    if (file_exists($path)) {
        $content = file_get_contents($path);
        
        // Check if function exists
        $hasFunctionDef = preg_match("/function\s+" . preg_quote($func) . "\s*\(/", $content);
        
        // Check if onclick pattern exists
        $hasOnclick = preg_match("/onclick\s*=\s*['\"]" . preg_quote($func) . "/", $content);
        
        echo "<div class='alert alert-" . ($hasFunctionDef && $hasOnclick ? 'success' : 'danger') . "'>";
        echo "<strong>$file</strong> - Function: <code>$func</code><br>";
        echo "✓ Function defined: " . ($hasFunctionDef ? '<span class="text-success">YES</span>' : '<span class="text-danger">NO</span>') . "<br>";
        echo "✓ Onclick exists: " . ($hasOnclick ? '<span class="text-success">YES</span>' : '<span class="text-danger">NO</span>');
        echo "</div>";
    }
}
?>
