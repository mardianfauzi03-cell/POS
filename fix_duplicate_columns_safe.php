<?php
include 'db.php';

echo "=== ANALYZING DATABASE STRUCTURE ===\n\n";

$tables = [
    'pengguna',
    'produk',
    'penjualan',
    'pemasok',
    'pembelian',
    'pelanggan',
    'piutang',
    'pembayaran_piutang',
    'penyesuaian_stok',
    'pengeluaran',
    'log_aktivitas',
    'pengaturan',
    'kategori',
    'satuan',
    'produk_satuan',
    'transaksi_detail'
];

$columns_to_drop = [
    'pengguna' => ['username', 'password', 'full_name', 'email', 'phone', 'role', 'last_login', 'is_active'],
    'produk' => ['barcode', 'is_active', 'created_at', 'updated_at'],
    'penjualan' => ['product_id', 'payment_method', 'payment_amount', 'change_amount', 'cashier_id', 'sale_date'],
    'pemasok' => ['code', 'contact_person', 'phone', 'address', 'city', 'postal_code', 'tax_number', 'payment_terms', 'is_active', 'created_at', 'updated_at'],
    'pembelian' => ['purchase_number', 'supplier_id', 'cost', 'total_cost', 'payment_status', 'payment_amount', 'user_id', 'purchase_date'],
    'pelanggan' => ['total_purchases', 'total_transactions', 'last_transaction_date', 'is_active', 'created_at', 'updated_at'],
    'piutang' => ['invoice_number', 'customer_id', 'receipt_number', 'total_amount', 'paid_amount', 'remaining_amount', 'due_date', 'created_by', 'created_at', 'updated_at'],
    'pembayaran_piutang' => ['receivable_id', 'payment_amount', 'payment_method', 'payment_date', 'created_by']
];

foreach ($tables as $table) {
    echo "Table: $table\n";

    $result = $conn->query("DESCRIBE $table");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            echo "  {$row['Field']} - {$row['Type']}\n";
        }
    }
    echo "\n";
}

echo "=== ALTER STATEMENTS TO DROP DUPLICATE COLUMNS ===\n\n";

$alter_statements = [];

foreach ($columns_to_drop as $table => $columns) {
    // Get existing columns for this table
    $existing_columns = [];
    $result = $conn->query("DESCRIBE $table");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $existing_columns[] = $row['Field'];
        }
    }

    foreach ($columns as $column) {
        if (in_array($column, $existing_columns)) {
            $alter_statements[] = "ALTER TABLE $table DROP COLUMN $column;";
        }
    }
}

foreach ($alter_statements as $stmt) {
    echo "$stmt\n";
}

echo "\n=== EXECUTING ALTER STATEMENTS ===\n\n";

foreach ($alter_statements as $stmt) {
    echo "Executing: $stmt\n";
    if ($conn->query($stmt) === TRUE) {
        echo "✓ Success\n";
    } else {
        echo "✗ Error: " . $conn->error . "\n";
    }
    echo "\n";
}

echo "=== FINAL DATABASE STRUCTURE ===\n\n";

foreach ($tables as $table) {
    echo "Table: $table\n";

    $result = $conn->query("DESCRIBE $table");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            echo "  {$row['Field']} - {$row['Type']}\n";
        }
    }
    echo "\n";
}

$conn->close();
?>