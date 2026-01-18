<?php
// Test sederhana untuk verifikasi onclick attribute
require_once '../../db.php';
session_start();

// Simulasi login untuk test
$_SESSION['loggedin'] = true;
$_SESSION['username'] = 'admin';
$_SESSION['role'] = 'admin';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Onclick - Simple</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h2>Test Tombol Delete</h2>
        <p>Buka Console (F12) untuk melihat apakah fungsi dipanggil</p>
        
        <h3>Test 1: Button dengan onclick langsung (metode lama)</h3>
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nama</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $result = $conn->query("SELECT * FROM kategori LIMIT 3");
                while($row = $result->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>" . $row['id'] . "</td>";
                    echo "<td>" . htmlspecialchars($row['nama_kategori']) . "</td>";
                    echo "<td>";
                    echo "<button class='btn btn-sm btn-danger' onclick='deleteCategory(" . $row['id'] . ")'>Hapus</button>";
                    echo "</td>";
                    echo "</tr>";
                }
                ?>
            </tbody>
        </table>
        
        <h3>Test 2: Button dengan data attribute (metode baru)</h3>
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nama</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $result = $conn->query("SELECT * FROM kategori LIMIT 3");
                while($row = $result->fetch_assoc()) {
                    ?>
                    <tr>
                        <td><?php echo $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['nama_kategori']); ?></td>
                        <td>
                            <button class='btn btn-sm btn-danger delete-btn' data-id='<?php echo $row['id']; ?>' data-type='category'>
                                Hapus (Data Attr)
                            </button>
                        </td>
                    </tr>
                    <?php
                }
                ?>
            </tbody>
        </table>
        
        <h3>Test 3: View HTML Source</h3>
        <pre id="htmlSource" class="bg-light p-3" style="max-height: 300px; overflow: auto;"></pre>
    </div>
    
    <script>
        // Fungsi delete kategori
        function deleteCategory(id) {
            console.log('deleteCategory dipanggil dengan ID:', id);
            alert('Fungsi deleteCategory bekerja! ID: ' + id);
            // if (confirm('Hapus kategori ID ' + id + '?')) {
            //     window.location = 'process_kategori.php?action=delete&id=' + id;
            // }
        }
        
        // Event listener untuk data attribute method
        document.addEventListener('DOMContentLoaded', function() {
            // Tampilkan HTML source
            const firstTable = document.querySelectorAll('table')[0];
            document.getElementById('htmlSource').textContent = firstTable.outerHTML;
            
            // Setup event listener untuk delete-btn
            document.querySelectorAll('.delete-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const type = this.dataset.type;
                    console.log('Delete button clicked via event listener:', {id, type});
                    alert('Event listener bekerja! ID: ' + id);
                });
            });
            
            console.log('Page loaded. Ready for testing.');
            console.log('Total delete buttons found:', document.querySelectorAll('.btn-danger').length);
        });
    </script>
</body>
</html>
