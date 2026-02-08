<?php
$conn = new mysqli('localhost','root','','pos_beras');
if ($conn->connect_error) { die($conn->connect_error); }
$res = $conn->query('SHOW INDEX FROM pembelian');
while ($row = $res->fetch_assoc()) {
    echo $row['Key_name'], ' ', ($row['Non_unique'] ? 'NONUNIQUE' : 'UNIQUE'), ' Col:', $row['Column_name'], "\n";
}
