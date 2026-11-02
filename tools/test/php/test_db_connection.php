<?php
require __DIR__ . '/config/db.php';
if ($conn->connect_error) {
    echo "CONN_ERROR: " . $conn->connect_error . PHP_EOL;
    exit(1);
}
$result = $conn->query("SHOW TABLES");
if (!$result) {
    echo "QUERY_ERROR: " . $conn->error . PHP_EOL;
    exit(1);
}
while ($row = $result->fetch_array()) {
    echo $row[0] . PHP_EOL;
}
echo "DONE" . PHP_EOL;
?>