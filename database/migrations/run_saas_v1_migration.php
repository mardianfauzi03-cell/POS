<?php
/**
 * CLI Runner untuk Migrasi Schema SaaS & Offline Licensed POS v1.
 * Jalankan via CLI: php database/migrations/run_saas_v1_migration.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Hanya dapat dijalankan melalui CLI.\n");
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/saas_migration_helper.php';

try {
    $logs = ensureSaasV1Schema($conn);
    echo "Migrasi SaaS v1 berhasil:\n";
    foreach ($logs as $line) {
        echo " - $line\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Migrasi gagal: " . $e->getMessage() . "\n");
    exit(1);
}
