<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/db.php';

// Ambil data kategori untuk test
$sql = "SELECT * FROM kategori LIMIT 2";
$kategoris = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);

// Ambil data satuan untuk test  
$sql = "SELECT * FROM satuan LIMIT 2";
$satuans = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);

// Ambil data suppliers untuk test
$sql = "SELECT * FROM suppliers LIMIT 2";
$suppliers = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);

// Ambil data pengguna untuk test
$sql = "SELECT * FROM pengguna LIMIT 2";
$users = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Comprehensive Delete Button Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        pre { background: #f4f4f4; padding: 10px; max-height: 150px; overflow: auto; font-size: 11px; }
    </style>
</head>
<body>
<div class="container-fluid mt-3">
    <h1>Comprehensive Delete Button Test</h1>
    <p class="alert alert-info">Buka Browser Console (F12) dan klik tombol-tombol di bawah untuk test</p>

    <div class="row">
        <!-- KATEGORI -->
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5>Kategori.php - deleteCategory()</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <th>ID</th>
                            <th>Nama</th>
                            <th>Aksi</th>
                        </tr>
                        <?php
                        foreach ($kategoris as $row) {
                            echo "<tr>";
                            echo "<td>" . $row['id'] . "</td>";
                            echo "<td>" . $row['nama_kategori'] . "</td>";
                            echo "<td>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-warning' title='Edit'>Edit</button>";
                            echo "<button class='btn btn-sm btn-danger' title='Hapus' onclick='deleteCategory(" . intval($row['id']) . ")' ><i class='fas fa-trash'></i></button>";
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </table>
                    <h6>Generated HTML:</h6>
                    <pre><?php
                    $row = $kategoris[0] ?? ['id' => 1, 'nama_kategori' => 'Test'];
                    echo htmlspecialchars("<button class='btn btn-sm btn-danger' onclick='deleteCategory(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>");
                    ?></pre>
                </div>
            </div>
        </div>

        <!-- MULTISATUAN -->
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5>Multisatuan.php - deleteUnit()</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <th>ID</th>
                            <th>Nama</th>
                            <th>Aksi</th>
                        </tr>
                        <?php
                        foreach ($satuans as $row) {
                            echo "<tr>";
                            echo "<td>" . $row['id'] . "</td>";
                            echo "<td>" . $row['nama_satuan'] . "</td>";
                            echo "<td>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-warning' title='Edit'>Edit</button>";
                            echo "<button class='btn btn-sm btn-danger' title='Hapus' onclick='deleteUnit(" . intval($row['id']) . ")' ><i class='fas fa-trash'></i></button>";
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </table>
                    <h6>Generated HTML:</h6>
                    <pre><?php
                    $row = $satuans[0] ?? ['id' => 1, 'nama_satuan' => 'Test'];
                    echo htmlspecialchars("<button class='btn btn-sm btn-danger' onclick='deleteUnit(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>");
                    ?></pre>
                </div>
            </div>
        </div>

        <!-- SUPPLIERS -->
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5>Suppliers.php - deleteSupplier()</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <th>ID</th>
                            <th>Nama</th>
                            <th>Aksi</th>
                        </tr>
                        <?php
                        foreach ($suppliers as $row) {
                            echo "<tr>";
                            echo "<td>" . $row['id'] . "</td>";
                            echo "<td>" . $row['nama'] . "</td>";
                            echo "<td>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-warning' title='Edit'>Edit</button>";
                            echo "<button class='btn btn-sm btn-danger' onclick='deleteSupplier(" . intval($row['id']) . ")' title='Hapus'><i class='fas fa-trash'></i></button>";
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </table>
                    <h6>Generated HTML:</h6>
                    <pre><?php
                    $row = $suppliers[0] ?? ['id' => 1, 'nama' => 'Test'];
                    echo htmlspecialchars("<button class='btn btn-sm btn-danger' onclick='deleteSupplier(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>");
                    ?></pre>
                </div>
            </div>
        </div>

        <!-- USERS -->
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5>Users.php - deleteUser()</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <th>ID</th>
                            <th>Nama</th>
                            <th>Aksi</th>
                        </tr>
                        <?php
                        foreach ($users as $row) {
                            echo "<tr>";
                            echo "<td>" . $row['id'] . "</td>";
                            echo "<td>" . $row['nama_pengguna'] . "</td>";
                            echo "<td>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-warning' title='Edit'>Edit</button>";
                            echo "<button class='btn btn-sm btn-danger' title='Hapus' onclick='deleteUser(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>";
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </table>
                    <h6>Generated HTML:</h6>
                    <pre><?php
                    $row = $users[0] ?? ['id' => 1, 'nama_pengguna' => 'Test'];
                    echo htmlspecialchars("<button class='btn btn-sm btn-danger' onclick='deleteUser(" . intval($row['id']) . ")'><i class='fas fa-trash'></i></button>");
                    ?></pre>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
    function deleteCategory(id) {
        console.log('✅ deleteCategory(' + id + ') called');
        if (confirm('Delete category ' + id + '?')) {
            console.log('User confirmed');
            alert('Would redirect to: process_kategori.php?action=delete&id=' + id);
        }
    }

    function deleteUnit(id) {
        console.log('✅ deleteUnit(' + id + ') called');
        if (confirm('Delete unit ' + id + '?')) {
            console.log('User confirmed');
            alert('Would redirect to: process_satuan.php?action=delete&id=' + id);
        }
    }

    function deleteSupplier(id) {
        console.log('✅ deleteSupplier(' + id + ') called');
        if (confirm('Delete supplier ' + id + '?')) {
            console.log('User confirmed');
            alert('Would redirect to: process_supplier.php?action=delete&id=' + id);
        }
    }

    function deleteUser(id) {
        console.log('✅ deleteUser(' + id + ') called');
        if (confirm('Delete user ' + id + '?')) {
            console.log('User confirmed');
            alert('Would redirect to: process_user.php?action=delete&id=' + id);
        }
    }

    console.log('All delete functions loaded:');
    console.log('- deleteCategory:', typeof deleteCategory);
    console.log('- deleteUnit:', typeof deleteUnit);
    console.log('- deleteSupplier:', typeof deleteSupplier);
    console.log('- deleteUser:', typeof deleteUser);
</script>
</body>
</html>
