<?php
include 'db.php';

$conn->query("DELETE FROM pemasok WHERE nama LIKE 'Test%' OR nama LIKE 'Updated%'");
echo "Test data cleaned up\n";

$conn->close();
?>