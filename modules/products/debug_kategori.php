<?php
session_start();

// Jika belum login, arahkan ke login
if (!isset($_SESSION['loggedin'])) {
    echo "<h2>⚠️ Silakan login terlebih dahulu</h2>";
    echo "<p><a href='../auth/login.php' class='btn btn-primary'>Login</a></p>";
    exit;
}

require_once dirname(__DIR__) . '/db.php';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Debug Kategori HTML</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-5">
    <h2>Debug: HTML Output dari Kategori</h2>
    <p>User: <strong><?php echo $_SESSION['username']; ?></strong></p>
    
    <h3>Raw HTML Table Row (seperti yang di-generate PHP):</h3>
    <pre id="html-output" class="bg-light p-3 border"></pre>

    <h3>Rendered Table:</h3>
    <table class="table" id="test-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nama</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
        </tbody>
    </table>

    <h3>Test Klik Tombol</h3>
    <p>Klik tombol Hapus di atas, atau gunakan console (F12) untuk debugging</p>

</div>

<script>
    function deleteCategory(id) {
        console.log('deleteCategory(' + id + ') called');
        if (confirm('Delete category ' + id + '?')) {
            alert('User confirmed. Would redirect to: process_kategori.php?action=delete&id=' + id);
        }
    }

    window.addEventListener('load', function() {
        console.log('Page loaded');
        console.log('typeof deleteCategory:', typeof deleteCategory);

        // Simulasi data seperti dari database
        const testRows = [
            { id: 1, nama_kategori: 'Beras Putih', deskripsi: 'Beras berkualitas premium' },
            { id: 2, nama_kategori: 'Beras Merah', deskripsi: 'Beras organik' }
        ];

        let htmlOutput = '';
        const tbody = document.querySelector('#test-table tbody');

        testRows.forEach(row => {
            // Simulasi PHP echo dari kategori.php
            let rowHtml = '';
            
            // Seperti yang dihasilkan PHP:
            // echo "<td>";
            // echo "<div class='btn-group'>";
            // echo "<button onclick='deleteCategory(" . intval($row['id']) . ")'...";
            // echo "</div>";
            // echo "</td>";

            rowHtml += '<td>' + row.id + '</td>';
            rowHtml += '<td>' + row.nama_kategori + '</td>';
            rowHtml += '<td>';
            rowHtml += '<div class="btn-group">';
            rowHtml += '<button class="btn btn-sm btn-warning" onclick="deleteCategory(' + parseInt(row.id) + ')">Edit</button>';
            rowHtml += '<button class="btn btn-sm btn-danger" onclick="deleteCategory(' + parseInt(row.id) + ')"><i class="fas fa-trash"></i></button>';
            rowHtml += '</div>';
            rowHtml += '</td>';

            const tr = document.createElement('tr');
            tr.innerHTML = rowHtml;
            tbody.appendChild(tr);

            // Display raw HTML
            htmlOutput += '<tr>' + rowHtml + '</tr>\n';
        });

        document.getElementById('html-output').textContent = htmlOutput;
    });
</script>
</body>
</html>
