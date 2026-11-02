#!/usr/bin/env php
<?php
/**
 * CLEANUP SCRIPT - Remove Duplicate Files
 * 
 * Script ini akan menghapus file-file duplikat yang tidak digunakan
 * Run dengan: php cleanup_duplicates.php
 */

echo "\n=== POS BERAS - CLEANUP DUPLICATES ===\n\n";

$files_to_delete = [
    'd:\\laragon\\www\\pos beras\\utils\\get_products.php' => 'File lama/outdated - tidak di-reference dalam kode'
];

$deleted_count = 0;
$error_count = 0;

foreach ($files_to_delete as $file_path => $reason) {
    echo "Checking: {$file_path}\n";
    
    if (file_exists($file_path)) {
        echo "  Status: EXISTS\n";
        echo "  Size: " . filesize($file_path) . " bytes\n";
        echo "  Reason to delete: {$reason}\n";
        
        if (unlink($file_path)) {
            echo "  Result: ✓ DELETED\n";
            $deleted_count++;
        } else {
            echo "  Result: ❌ FAILED TO DELETE\n";
            $error_count++;
        }
    } else {
        echo "  Status: NOT FOUND (sudah dihapus sebelumnya)\n";
    }
    
    echo "\n";
}

// Summary
echo "=== CLEANUP SUMMARY ===\n";
echo "Files deleted: {$deleted_count}\n";
echo "Errors: {$error_count}\n";
echo "\n";

if ($error_count === 0) {
    echo "✓ Cleanup completed successfully!\n";
} else {
    echo "❌ Cleanup completed with errors. Check permissions.\n";
}

echo "\n=== NEXT STEPS ===\n";
echo "1. Test the application\n";
echo "2. Go to Penjualan (Sales) menu\n";
echo "3. Try searching for products in the input field\n";
echo "4. Check browser console (F12) for any errors\n";
echo "\n";

if (file_exists('diagnostic_autocomplete.php')) {
    echo "You can also run diagnostic_autocomplete.php for full system check.\n";
}
?>
