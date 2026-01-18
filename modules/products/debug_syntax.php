<?php
session_start();

if (!isset($_SESSION['loggedin'])) {
    echo "<h2>Silakan login terlebih dahulu</h2>";
    exit;
}

require_once dirname(__DIR__) . '/db.php';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Debug PHP Echo Syntax</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-5">
    <h2>Debug: PHP Echo Syntax Test</h2>

    <h3>Table dengan PHP echo (seperti kategori.php)</h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nama</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php
            // Test data
            $testRows = [
                ['id' => 1, 'nama_kategori' => 'Kategori A'],
                ['id' => 2, 'nama_kategori' => 'Kategori B'],
                ['id' => 3, 'nama_kategori' => 'Kategori C']
            ];

            foreach ($testRows as $row) {
                echo "<tr>";
                echo "<td>" . $row['id'] . "</td>";
                echo "<td>" . $row['nama_kategori'] . "</td>";
                echo "<td>";
                echo "<div class='btn-group'>";
                echo "<button class='btn btn-sm btn-warning' onclick='editCategory(1)'>Edit</button>";
                echo "<button class='btn btn-sm btn-danger' onclick='deleteCategory(" . intval($row['id']) . ")' title='Hapus'><i class='fas fa-trash'></i></button>";
                echo "</div>";
                echo "</td>";
                echo "</tr>";
            }
            ?>
        </tbody>
    </table>

    <h3>Raw HTML Source (Copy dari sini untuk lihat struktur)</h3>
    <pre class="bg-light p-3 border">
<?php
// Tampilkan raw HTML yang dihasilkan
foreach ($testRows as $row) {
    echo htmlspecialchars("<tr><td>" . $row['id'] . "</td><td>" . $row['nama_kategori'] . "</td><td><div class='btn-group'><button class='btn btn-sm btn-warning' onclick='editCategory(1)'>Edit</button><button class='btn btn-sm btn-danger' onclick='deleteCategory(" . intval($row['id']) . ")' title='Hapus'><i class='fas fa-trash'></i></button></div></td></tr>") . "\n";
}
?>
    </pre>

    <h3>Test Console</h3>
    <button class="btn btn-danger" onclick="console.log('Button clicked'); deleteCategory(999);">Click to Test</button>
</div>

<script>
    function editCategory(id) {
        console.log('editCategory called with id:', id);
    }

    function deleteCategory(id) {
        console.log('deleteCategory called with id:', id);
        if (confirm('Delete category ' + id + '?')) {
            console.log('User confirmed');
            alert('Would delete category ' + id);
        }
    }

    console.log('deleteCategory function exists:', typeof deleteCategory === 'function');
</script>
</body>
</html>
