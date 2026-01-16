<?php
include 'db.php';
echo "<h2>Test kode_bar Listing</h2>";
$res = $conn->query("SELECT id, kode, kode_bar, nama FROM produk ORDER BY id DESC LIMIT 10");
if ($res === false) {
    echo "<p style='color:red'>Query error: " . $conn->error . "</p>";
} else {
    echo "<table border='1' cellpadding='6'><tr><th>ID</th><th>Kode</th><th>Kode Bar</th><th>Nama</th></tr>";
    while ($r = $res->fetch_assoc()) {
        echo "<tr><td>".$r['id']."</td><td>".htmlspecialchars($r['kode'])."</td><td>".htmlspecialchars($r['kode_bar'] ?? '-')."</td><td>".htmlspecialchars($r['nama'])."</td></tr>";
    }
    echo "</table>";
}
?>