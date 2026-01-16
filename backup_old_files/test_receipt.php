<?php
session_start();

// Simulate last_sale session data as set by process_sale.php
$_SESSION['last_sale'] = [
    'ids' => [17, 18],
    'items' => [
        ['id' => 1, 'quantity' => 2, 'name' => 'Beras Premium', 'price' => 50000, 'subtotal' => 100000],
        ['id' => 2, 'quantity' => 1, 'name' => 'Beras Medium', 'price' => 40000, 'subtotal' => 40000]
    ],
    'total' => 140000,
    'receipt_number' => 'STR202601090002',
    'customer_name' => 'Test Customer',
    'payment' => 150000,
    'change' => 10000,
    'date' => date('Y-m-d H:i:s')
];

echo "Receipt Test:\n";
echo "Date: " . $_SESSION['last_sale']['date'] . "\n";
echo "Receipt: " . $_SESSION['last_sale']['receipt_number'] . "\n";
echo "Customer: " . $_SESSION['last_sale']['customer_name'] . "\n";
echo "Items:\n";
foreach ($_SESSION['last_sale']['items'] as $item) {
    echo "- " . $item['name'] . " x" . $item['quantity'] . " @ Rp " . number_format($item['price'], 0, ',', '.') . " = Rp " . number_format($item['subtotal'], 0, ',', '.') . "\n";
}
echo "Total: Rp " . number_format($_SESSION['last_sale']['total'], 0, ',', '.') . "\n";
echo "Payment: Rp " . number_format($_SESSION['last_sale']['payment'], 0, ',', '.') . "\n";
echo "Change: Rp " . number_format($_SESSION['last_sale']['change'], 0, ',', '.') . "\n";
?>
