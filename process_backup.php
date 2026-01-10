<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'backup') {
    // Database credentials
    $host = 'localhost';
    $user = 'root';
    $pass = '';
    $dbname = 'pos_beras';

    $backupFile = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    $command = "mysqldump --opt -h $host -u $user -p$pass $dbname > $backupFile";

    exec($command, $output, $return);

    if ($return === 0) {
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename=' . basename($backupFile));
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($backupFile));
        readfile($backupFile);
        unlink($backupFile); // Delete file after download
        exit;
    } else {
        header("Location: backup.php?error=1");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['backupFile'])) {
    $file = $_FILES['backupFile'];

    if ($file['error'] === UPLOAD_ERR_OK) {
        $fileName = $file['tmp_name'];

        // Database credentials
        $host = 'localhost';
        $user = 'root';
        $pass = '';
        $dbname = 'pos_beras';

        $command = "mysql -h $host -u $user -p$pass $dbname < $fileName";

        exec($command, $output, $return);

        if ($return === 0) {
            header("Location: backup.php?success=1");
        } else {
            header("Location: backup.php?error=2");
        }
    } else {
        header("Location: backup.php?error=3");
    }
    exit;
}

header("Location: backup.php");
?>