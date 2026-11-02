<?php
$hosts = ['localhost', '127.0.0.1'];
foreach ($hosts as $h) {
    echo "Trying host: $h\n";
    $mysqli = @new mysqli($h, 'root', 'kmzway87aa', 'pos_beras');
    if ($mysqli->connect_error) {
        echo "ERROR: " . $mysqli->connect_error . "\n\n";
    } else {
        $res = $mysqli->query('SHOW TABLES');
        if (!$res) echo "QUERY ERROR: " . $mysqli->error . "\n";
        else {
            while ($r = $res->fetch_array()) echo $r[0] . "\n";
        }
        $mysqli->close();
        echo "SUCCESS\n\n";
    }
}
?>