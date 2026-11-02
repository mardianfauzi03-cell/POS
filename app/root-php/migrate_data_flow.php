<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Check admin
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

$action = $_POST['action'] ?? '';
$result = ['status' => 'error', 'message' => ''];

try {
    if ($action === 'migrate_data') {
        $result = migrateDataFromSnapshot();
    } else {
        $result = ['status' => 'error', 'message' => 'Invalid action'];
    }
} catch (Exception $e) {
    $result = ['status' => 'error', 'message' => $e->getMessage()];
    error_log("Migration error: " . $e->getMessage());
}

header('Content-Type: application/json');
echo json_encode($result);

function migrateDataFromSnapshot() {
    global $conn;
    
    $result = [
        'status' => 'success',
        'message' => 'Data migration completed',
        'details' => []
    ];

    // Pastikan connected ke pos_beras
    if (!$conn->select_db('pos_beras')) {
        throw new Exception("Cannot select pos_beras database");
    }

    try {
        $snapshotFile = __DIR__ . '/../../config/SN_OTISTA.sql';
        if (!file_exists($snapshotFile)) {
            throw new Exception("File SN_OTISTA.sql tidak ditemukan");
        }

        // Get database config
        $dbHost = DB_HOST ?? 'localhost';
        $dbUser = DB_USER ?? 'root';
        $dbPass = DB_PASS ?? '';
        $dbName = 'pos_beras';

        $result['details'][] = "✓ Read SN_OTISTA.sql (" . filesize($snapshotFile) . " bytes)";

        // Approach 1: Try MySQL CLI dari Laragon
        $mysqlPath = findMysqlCliPath();
        
        if ($mysqlPath) {
            $result['details'][] = "→ Attempting MySQL CLI import...";
            
            // Prepare temp SQL file dengan hanya INSERT statements
            $tempFile = sys_get_temp_dir() . 'migrate_' . time() . '.sql';
            $sqlContent = file_get_contents($snapshotFile);
            $sqlContent = cleanupSqlContent($sqlContent);
            
            // Ekstrak hanya INSERT statements
            preg_match_all('/INSERT INTO.*?;/s', $sqlContent, $inserts);
            if (count($inserts[0]) > 0) {
                file_put_contents($tempFile, implode("\n", $inserts[0]));
                $result['details'][] = "✓ Extracted " . count($inserts[0]) . " INSERT statements";
                
                // Run MySQL import
                $escapedFile = escapeshellarg($tempFile);
                $escapedPassword = empty($dbPass) ? '' : '-p' . escapeshellarg($dbPass);
                
                $cmd = escapeshellarg($mysqlPath) . 
                       ' -h ' . escapeshellarg($dbHost) . 
                       ' -u ' . escapeshellarg($dbUser) . 
                       ' ' . $escapedPassword . 
                       ' ' . escapeshellarg($dbName) . 
                       ' < ' . $escapedFile;
                
                ob_start();
                $returnCode = 0;
                system($cmd, $returnCode);
                $output = ob_get_clean();
                
                @unlink($tempFile);
                
                if ($returnCode === 0) {
                    $result['details'][] = "✓ MySQL CLI import successful!";
                    $result['details'][] = "✓ Total " . count($inserts[0]) . " INSERT statements executed";
                    return $result;
                } else {
                    $result['details'][] = "⚠ MySQL CLI returned code: $returnCode";
                }
            }
        }

        // Approach 2: Fallback ke PHP MySQLi dengan parsing yang lebih baik
        $result['details'][] = "→ Attempting PHP MySQLi import...";
        
        $sqlContent = file_get_contents($snapshotFile);
        $sqlContent = cleanupSqlContent($sqlContent);
        
        // Extract INSERT statements lebih agresif
        // Match: INSERT INTO `tabla` VALUES (...),...;
        if (preg_match_all('/INSERT INTO\s+`([^`]+)`\s+VALUES\s+(.*?);/is', $sqlContent, $matches, PREG_SET_ORDER) === 0) {
            // Try alternative pattern tanpa backticks
            preg_match_all('/INSERT INTO\s+(\w+)\s+VALUES\s+(.*?);/is', $sqlContent, $matches, PREG_SET_ORDER);
        }
        
        if (count($matches) === 0) {
            throw new Exception("Tidak ada INSERT statement yang ditemukan dalam file");
        }

        $result['details'][] = "✓ Found " . count($matches) . " INSERT statement groups";

        // Disable foreign key checks
        $conn->query("SET FOREIGN_KEY_CHECKS=0");
        
        $totalRecords = 0;
        $tableStats = [];
        
        foreach ($matches as $match) {
            $tableName = trim($match[1], '`');
            $valuesStr = $match[2];
            
            if (!isset($tableStats[$tableName])) {
                $tableStats[$tableName] = 0;
            }
            
            // Split multiple value rows: (val1,val2,...), (val1,val2,...), ...
            $rowPattern = '/\(([^)]*(?:["\'])[^)]*|[^()]*)\)/';
            if (preg_match_all($rowPattern, $valuesStr, $valueRows)) {
                foreach ($valueRows[1] as $valueRow) {
                    $values = parseValuesFromString($valueRow);
                    
                    if (empty($values)) continue;
                    
                    // Build INSERT
                    $escapedValues = array_map(function($v) use ($conn) {
                        $v = trim($v);
                        if (strtoupper($v) === 'NULL') {
                            return 'NULL';
                        }
                        // Remove surrounding quotes
                        if ((substr($v, 0, 1) === "'" && substr($v, -1) === "'") ||
                            (substr($v, 0, 1) === '"' && substr($v, -1) === '"')) {
                            $v = substr($v, 1, -1);
                        }
                        return "'" . $conn->real_escape_string($v) . "'";
                    }, $values);
                    
                    $valStr = '(' . implode(',', $escapedValues) . ')';
                    $insertSQL = "INSERT IGNORE INTO `$tableName` VALUES $valStr";
                    
                    if ($conn->query($insertSQL)) {
                        $tableStats[$tableName]++;
                        $totalRecords++;
                    } else {
                        error_log("Insert error: " . $conn->error . " | Table: $tableName");
                    }
                }
            }
        }
        
        // Re-enable foreign keys
        $conn->query("SET FOREIGN_KEY_CHECKS=1");
        
        // Report
        foreach ($tableStats as $table => $count) {
            if ($count > 0) {
                $result['details'][] = "✓ {$table}: {$count} records";
            }
        }
        
        if ($totalRecords > 0) {
            $result['details'][] = "✓ Total {$totalRecords} records migrated successfully!";
        } else {
            throw new Exception("No records were inserted. Check SQL file format.");
        }

    } catch (Exception $e) {
        @$conn->query("SET FOREIGN_KEY_CHECKS=1");
        throw $e;
    }

    return $result;
}

// Find MySQL CLI path di Laragon
function findMysqlCliPath() {
    $possiblePaths = [
        'C:\\laragon\\bin\\mysql\\mysql-8.0.30-winx64\\bin\\mysql.exe',
        'C:\\laragon\\bin\\mysql\\mysql-5.7.28-winx64\\bin\\mysql.exe',
        'D:\\laragon\\bin\\mysql\\mysql-8.0.30-winx64\\bin\\mysql.exe',
        'D:\\laragon\\bin\\mysql\\mysql-5.7.28-winx64\\bin\\mysql.exe',
        'C:\\xampp\\mysql\\bin\\mysql.exe',
        'C:\\xampp\\mysql\\bin\\mysql',
    ];
    
    foreach ($possiblePaths as $path) {
        if (file_exists($path)) {
            return $path;
        }
    }
    
    // Try which command (Linux/Mac)
    if (PHP_OS_FAMILY !== 'Windows') {
        $which = shell_exec('which mysql 2>/dev/null');
        if ($which) {
            return trim($which);
        }
    }
    
    return null;
}

// Fungsi untuk membersihkan SQL dump content
function cleanupSqlContent($content) {
    // Preserve INSERT statements tapi remove yang lain
    
    // Remove MySQL version comments yang bermasalah /*!xxxxx ... */
    $content = preg_replace('/\/\*!\d+.*?\*\//s', '', $content);
    
    // Remove USE database statements
    $content = preg_replace('/^\s*USE\s+[`\']?[^\s`\']+[`\']?\s*;/mi', '', $content);
    
    // Remove DROP DATABASE statements
    $content = preg_replace('/DROP\s+DATABASE\s+.*?;/i', '', $content);
    
    // Remove DROP TABLE statements
    $content = preg_replace('/DROP\s+TABLE\s+.*?;/i', '', $content);
    
    // Remove ALTER TABLE statements (hanya untuk keys)
    $content = preg_replace('/ALTER\s+TABLE\s+[^;]*?(?:DISABLE|ENABLE)\s+KEYS\s*;/i', '', $content);
    
    // Remove CREATE TABLE statements
    $content = preg_replace('/CREATE\s+TABLE\s+.*?;(?=\s*\/\*|\s*LOCK|\s*INSERT|$)/is', '', $content);
    
    // Remove CREATE DATABASE
    $content = preg_replace('/CREATE\s+DATABASE.*?;/is', '', $content);
    
    // Remove LOCK/UNLOCK TABLES
    $content = preg_replace('/(?:LOCK|UNLOCK)\s+TABLES[^;]*;/i', '', $content);
    
    // Remove comment lines
    $lines = explode("\n", $content);
    $cleaned = [];
    
    foreach ($lines as $line) {
        $line = rtrim($line);
        // Keep INSERT lines dan lines yang bukan comments
        if (!empty($line) && !preg_match('/^\s*--/', $line) && !preg_match('/^\s*\/\*/', $line)) {
            $cleaned[] = $line;
        }
    }
    
    $content = implode("\n", $cleaned);
    
    // Remove extra whitespace
    $content = preg_replace('/\n\n+/', "\n", $content);
    
    return trim($content);
}

// Fungsi untuk parse nilai dari string nilai
function parseValuesFromString($valueStr) {
    $values = [];
    $current = '';
    $inQuote = false;
    $quoteChar = null;
    $escaped = false;
    
    for ($i = 0; $i < strlen($valueStr); $i++) {
        $char = $valueStr[$i];
        
        if ($escaped) {
            $current .= $char;
            $escaped = false;
            continue;
        }
        
        if ($char === '\\') {
            $current .= $char;
            $escaped = true;
            continue;
        }
        
        if (!$inQuote && ($char === "'" || $char === '"')) {
            $inQuote = true;
            $quoteChar = $char;
            $current .= $char;
        } else if ($inQuote && $char === $quoteChar) {
            $inQuote = false;
            $current .= $char;
        } else if (!$inQuote && $char === ',') {
            $values[] = trim($current);
            $current = '';
        } else {
            $current .= $char;
        }
    }
    
    if (!empty($current)) {
        $values[] = trim($current);
    }
    
    return $values;
}
?>
