<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    die('Unauthorized access');
}

require_once __DIR__ . '/config/db.php';

$result = [
    'status' => 'error',
    'message' => '',
    'details' => []
];

try {
    // Set connection charset
    $conn->set_charset("utf8mb4");

    // Baca file SN_OTISTA.sql
    $sqlFile = __DIR__ . '/config/SN_OTISTA.sql';
    if (!file_exists($sqlFile)) {
        throw new Exception("File SN_OTISTA.sql tidak ditemukan");
    }

    $sqlContent = file_get_contents($sqlFile);
    if ($sqlContent === false) {
        throw new Exception("Gagal membaca file SN_OTISTA.sql");
    }

    // Tabel yang akan dimigrate
    $targetTables = ['produk', 'penjualan', 'piutang', 'stok_opname', 'stok_opname_detail', 'satuan', 'pelanggan', 'pembayaran_piutang', 'pengeluaran'];

    // Counter untuk tracking
    $stats = [];

    // 1. Migrate SATUAN terlebih dahulu (dependency)
    $stats['satuan'] = migrateTableData($conn, $sqlContent, 'satuan');
    $result['details'][] = "✓ Satuan: {$stats['satuan']} records migrated";

    // 2. Migrate PELANGGAN
    $stats['pelanggan'] = migrateTableData($conn, $sqlContent, 'pelanggan');
    $result['details'][] = "✓ Pelanggan: {$stats['pelanggan']} records migrated";

    // 3. Migrate PRODUK
    $stats['produk'] = migrateTableData($conn, $sqlContent, 'produk');
    $result['details'][] = "✓ Produk: {$stats['produk']} records migrated";

    // 4. Migrate PENJUALAN
    $stats['penjualan'] = migrateTableData($conn, $sqlContent, 'penjualan');
    $result['details'][] = "✓ Penjualan: {$stats['penjualan']} records migrated";

    // 5. Migrate PIUTANG
    $stats['piutang'] = migrateTableData($conn, $sqlContent, 'piutang');
    $result['details'][] = "✓ Piutang: {$stats['piutang']} records migrated";

    // 6. Migrate PEMBAYARAN PIUTANG
    $stats['pembayaran_piutang'] = migrateTableData($conn, $sqlContent, 'pembayaran_piutang');
    $result['details'][] = "✓ Pembayaran Piutang: {$stats['pembayaran_piutang']} records migrated";

    // 7. Migrate PENGELUARAN
    $stats['pengeluaran'] = migrateTableData($conn, $sqlContent, 'pengeluaran');
    $result['details'][] = "✓ Pengeluaran: {$stats['pengeluaran']} records migrated";

    // 8. Migrate STOK_OPNAME
    $stats['stok_opname'] = migrateTableData($conn, $sqlContent, 'stok_opname');
    $result['details'][] = "✓ Stok Opname: {$stats['stok_opname']} records migrated";

    // 9. Migrate STOK_OPNAME_DETAIL
    $stats['stok_opname_detail'] = migrateTableData($conn, $sqlContent, 'stok_opname_detail');
    $result['details'][] = "✓ Stok Opname Detail: {$stats['stok_opname_detail']} records migrated";

    $totalRecords = array_sum($stats);
    $result['status'] = 'success';
    $result['message'] = "Total $totalRecords records berhasil dimigrate dari SN_OTISTA.sql";

} catch (Exception $e) {
    $result['message'] = "Error: " . $e->getMessage();
}

// Fungsi untuk migrate data dari satu tabel
function migrateTableData($conn, $sqlContent, $tableName) {
    // Cari semua INSERT statements untuk tabel ini
    $pattern = '/INSERT INTO `' . $tableName . '`\s*\((.*?)\)\s*VALUES\s*(.*?)(?=(?:INSERT INTO|UNLOCK|--\s*Data|$))/is';
    
    if (!preg_match($pattern, $sqlContent, $matches)) {
        return 0; // Tidak ada data untuk tabel ini
    }

    $columns = $matches[1];
    $valuesStr = $matches[2];

    // Parse columns
    $columnArray = array_map('trim', explode(',', $columns));
    $columnArray = array_map(function($col) {
        return trim($col, '`');
    }, $columnArray);

    // Parse VALUES - bisa multiple rows
    $valuePattern = '/\((.*?)\)(?=\s*[,;]|\s*(?:INSERT|UNLOCK|$))/s';
    $rowCount = 0;

    if (preg_match_all($valuePattern, $valuesStr, $valueMatches)) {
        foreach ($valueMatches[1] as $valueRow) {
            try {
                $values = parseInsertValues($valueRow);
                if (count($values) !== count($columnArray)) {
                    continue; // Skip jika jumlah kolom tidak sesuai
                }

                // Buat INSERT statement
                $cols = array_map(function($c) { return "`$c`"; }, $columnArray);
                $colStr = implode(', ', $cols);
                
                $valuesEscaped = array_map(function($v) use ($conn) {
                    if ($v === 'NULL') {
                        return 'NULL';
                    }
                    return "'" . $conn->real_escape_string($v) . "'";
                }, $values);
                $valStr = implode(', ', $valuesEscaped);

                $insertSql = "INSERT IGNORE INTO `$tableName` ($colStr) VALUES ($valStr)";
                
                if (!$conn->query($insertSql)) {
                    // Log error tapi lanjut
                    error_log("Insert error untuk $tableName: " . $conn->error);
                }
                $rowCount++;
            } catch (Exception $e) {
                error_log("Row error dalam $tableName: " . $e->getMessage());
                continue;
            }
        }
    }

    return $rowCount;
}

// Fungsi untuk parse values dari INSERT statement
function parseInsertValues($valueStr) {
    $values = [];
    $current = '';
    $inString = false;
    $stringChar = null;
    $i = 0;
    $len = strlen($valueStr);

    while ($i < $len) {
        $char = $valueStr[$i];

        if (!$inString) {
            if ($char === "'" || $char === '"') {
                $inString = true;
                $stringChar = $char;
                $current .= $char;
            } else if ($char === ',') {
                $values[] = trim($current, " \t\n\r");
                $current = '';
            } else if ($char !== ' ' || strlen($current) > 0) {
                $current .= $char;
            }
        } else {
            $current .= $char;
            if ($char === $stringChar && ($i === 0 || $valueStr[$i-1] !== '\\')) {
                $inString = false;
            }
        }

        $i++;
    }

    if (!empty($current)) {
        $values[] = trim($current, " \t\n\r");
    }

    // Process values - remove quotes and handle NULL
    $processed = [];
    foreach ($values as $val) {
        $val = trim($val, " \t\n\r");
        if (strtoupper($val) === 'NULL') {
            $processed[] = 'NULL';
        } else if (($val[0] === "'" && $val[strlen($val)-1] === "'") || 
                   ($val[0] === '"' && $val[strlen($val)-1] === '"')) {
            // Remove quotes dan unescape
            $processed[] = stripslashes(substr($val, 1, -1));
        } else {
            $processed[] = $val;
        }
    }

    return $processed;
}

// Return JSON
header('Content-Type: application/json');
echo json_encode($result);
?>
