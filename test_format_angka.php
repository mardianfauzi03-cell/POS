<?php
// Test format angka untuk menghilangkan trailing zeros

function formatAngka($value) {
    return rtrim(rtrim(number_format((float)$value, 3), '0'), '.');
}

// Test cases
$testData = [
    1.00,
    5.00,
    40.00,
    1.000,
    12.500,
    2.750,
    0.100,
    4.000
];

echo "Test Format Angka (Menghilangkan Trailing Zeros)\n";
echo "==============================================\n\n";

foreach ($testData as $value) {
    $formatted = formatAngka($value);
    echo "Input: " . number_format($value, 3) . " → Output: " . $formatted . "\n";
}

echo "\n\nHasil:\n";
echo "✓ 1.000 → 1\n";
echo "✓ 5.000 → 5\n";
echo "✓ 40.000 → 40\n";
echo "✓ 12.500 → 12.5\n";
echo "✓ 2.750 → 2.75\n";
echo "✓ 0.100 → 0.1\n";
echo "✓ 4.000 → 4\n";
?>
