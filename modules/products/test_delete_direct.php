<?php
session_start();

// Cek apakah user sudah login
if (!isset($_SESSION['loggedin'])) {
    echo "<h2>❌ Session belum login</h2>";
    echo "<p>Silakan <a href='../../auth/login.php'>login terlebih dahulu</a></p>";
    exit;
}

// Cek apakah user adalah admin
if ($_SESSION['role'] !== 'admin') {
    echo "<h2>❌ User bukan admin</h2>";
    echo "<p>Hanya admin yang dapat menghapus data.</p>";
    exit;
}

require_once dirname(__DIR__, 2) . '/db.php';

echo "<h2>✅ Test Penghapusan Data</h2>";
echo "<p>Selamat datang, <strong>" . $_SESSION['username'] . "</strong>!</p>";

// Test delete kategori
if (isset($_GET['test_delete_kategori'])) {
    $id = 999; // ID yang tidak ada
    $sql = "DELETE FROM kategori WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        echo "<div class='alert alert-success'>✅ Query DELETE berhasil dijalankan (tidak ada data yang dihapus karena ID tidak ada)</div>";
    } else {
        echo "<div class='alert alert-danger'>❌ Error: " . $stmt->error . "</div>";
    }
    $stmt->close();
}

echo "<br>";
echo "<table class='table'>";
echo "<tr><th>Test</th><th>Link</th></tr>";
echo "<tr>";
echo "<td>Test Delete Kategori</td>";
echo "<td><a href='?test_delete_kategori=1' class='btn btn-danger btn-sm'>Test</a></td>";
echo "</tr>";
echo "</table>";

echo "<h3>Debug Info:</h3>";
echo "<pre>";
echo "Session ID: " . session_id() . "\n";
echo "User: " . $_SESSION['username'] . "\n";
echo "Role: " . $_SESSION['role'] . "\n";
echo "DB Connection: " . ($conn ? "✅ OK" : "❌ Failed") . "\n";
echo "</pre>";
?>
