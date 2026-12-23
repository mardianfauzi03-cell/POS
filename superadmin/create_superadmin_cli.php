<?php
/**
 * CLI-only Super Admin Creator
 * Jalankan: php superadmin/create_superadmin_cli.php <username> <password> "<full_name>"
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Hanya dapat dijalankan melalui CLI.\n");
}

require_once dirname(__DIR__) . '/config/db.php';

$username = trim((string)($argv[1] ?? ''));
$password = (string)($argv[2] ?? '');
$fullName = trim((string)($argv[3] ?? 'Super Admin'));

if ($username === '' || strlen($password) < 8) {
    fwrite(STDERR, "Usage: php superadmin/create_superadmin_cli.php <username> <password_min_8_chars> [full_name]\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO super_admins (username, password_hash, full_name, is_active) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name), is_active = 1");
$stmt->bind_param("sss", $username, $hash, $fullName);
if ($stmt->execute()) {
    echo "Super Admin '$username' berhasil dibuat/diperbarui.\n";
} else {
    fwrite(STDERR, "Gagal: " . $stmt->error . "\n");
    exit(1);
}
$stmt->close();
