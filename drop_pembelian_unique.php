<?php
$conn = new mysqli('localhost','root','','pos_beras');
if ($conn->connect_error) { die($conn->connect_error); }
$indexes = ['purchase_number','nomor_pembelian'];
foreach ($indexes as $idx) {
    $sql = "ALTER TABLE pembelian DROP INDEX `$idx`";
    if ($conn->query($sql) === TRUE) {
        echo "Dropped index $idx\n";
    } else {
        echo "Skip $idx: " . $conn->error . "\n";
    }
}
