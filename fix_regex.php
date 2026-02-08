<?php
// Fix invalid regex in sales.php
$file = __DIR__ . '/modules/sales/sales.php';
$content = file_get_contents($file);

// Replace the bad regex pattern
$old = '/[^ -9.-]/g';
$new = '/\D/g';

$content = str_replace($old, $new, $content);

file_put_contents($file, $content);
echo "✓ Fixed regex pattern in sales.php";
?>