<?php
// Show exact HTML generated for delete buttons

session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}

require_once dirname(__DIR__, 2) . '/db.php';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Exact HTML Output Debug</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .code-box { background: #f4f4f4; padding: 10px; border: 1px solid #ddd; border-radius: 4px; margin: 5px 0; font-family: monospace; font-size: 12px; word-break: break-all; }
    </style>
</head>
<body>
<div class="container mt-5">
    <h2>Debug: Exact HTML Output for Delete Buttons</h2>

    <h3>1. Kategori.php</h3>
    <p><strong>Expected onclick:</strong> <code>onclick='deleteCategory(ID)'</code></p>
    <p><strong>Function test:</strong> <button class="btn btn-sm btn-danger" onclick="deleteCategory(999)">Test</button></p>
    <div class="code-box" id="html-kategori"></div>

    <h3>2. Multisatuan.php</h3>
    <p><strong>Expected onclick:</strong> <code>onclick='deleteUnit(ID)'</code></p>
    <p><strong>Function test:</strong> <button class="btn btn-sm btn-danger" onclick="deleteUnit(999)">Test</button></p>
    <div class="code-box" id="html-multisatuan"></div>

    <h3>3. Suppliers.php</h3>
    <p><strong>Expected onclick:</strong> <code>onclick='deleteSupplier(ID)'</code></p>
    <p><strong>Function test:</strong> <button class="btn btn-sm btn-danger" onclick="deleteSupplier(999)">Test</button></p>
    <div class="code-box" id="html-suppliers"></div>

    <h3>4. Users.php</h3>
    <p><strong>Expected onclick:</strong> <code>onclick='deleteUser(ID)'</code></p>
    <p><strong>Function test:</strong> <button class="btn btn-sm btn-danger" onclick="deleteUser(999)">Test</button></p>
    <div class="code-box" id="html-users"></div>

    <h3>5. Products.php</h3>
    <p><strong>Expected onclick:</strong> <code>onclick='hapusProduk(ID)'</code></p>
    <p><strong>Function test:</strong> <button class="btn btn-sm btn-danger" onclick="hapusProduk(999)">Test</button></p>
    <div class="code-box" id="html-products"></div>

</div>

<script>
    function deleteCategory(id) { console.log('deleteCategory(' + id + ')'); }
    function deleteUnit(id) { console.log('deleteUnit(' + id + ')'); }
    function deleteSupplier(id) { console.log('deleteSupplier(' + id + ')'); }
    function deleteUser(id) { console.log('deleteUser(' + id + ')'); }
    function hapusProduk(id) { console.log('hapusProduk(' + id + ')'); }
    function editCategory(data) { console.log('editCategory'); }
    function editUnit(data) { console.log('editUnit'); }
    function editSupplier(data) { console.log('editSupplier'); }
    function editUser(data) { console.log('editUser'); }

    // Simulate PHP echo for kategori
    const testRows = [
        { id: 1, nama_kategori: 'Test', deskripsi: 'Desc' },
        { id: 2, nama_kategori: 'Test2', deskripsi: 'Desc2' }
    ];

    let kategoriHtml = '';
    testRows.forEach(row => {
        kategoriHtml += '<button class="btn btn-sm btn-danger" onclick=\'deleteCategory(' + parseInt(row.id) + ')\'>';
        kategoriHtml += '<i class="fas fa-trash"></i></button>\n';
    });
    document.getElementById('html-kategori').textContent = kategoriHtml;

    let multisatuanHtml = '';
    testRows.forEach(row => {
        multisatuanHtml += '<button class="btn btn-sm btn-danger" title="Hapus" onclick=\'deleteUnit(' + parseInt(row.id) + ')\'>';
        multisatuanHtml += '<i class="fas fa-trash"></i></button>\n';
    });
    document.getElementById('html-multisatuan').textContent = multisatuanHtml;

    let suppliersHtml = '';
    testRows.forEach(row => {
        suppliersHtml += '<button class="btn btn-sm btn-danger" onclick=\'deleteSupplier(' + parseInt(row.id) + ')\' title="Hapus">';
        suppliersHtml += '<i class="fas fa-trash"></i></button>\n';
    });
    document.getElementById('html-suppliers').textContent = suppliersHtml;

    let usersHtml = '';
    testRows.forEach(row => {
        usersHtml += '<button class="btn btn-sm btn-danger" title="Hapus" onclick=\'deleteUser(' + parseInt(row.id) + ')\'>';
        usersHtml += '<i class="fas fa-trash"></i></button>\n';
    });
    document.getElementById('html-users').textContent = usersHtml;

    let productsHtml = '';
    testRows.forEach(row => {
        productsHtml += '<a href="delete_product.php?id=' + parseInt(row.id) + '" class="btn btn-danger btn-sm" onclick="return confirm(\'Apakah Anda yakin ingin menghapus produk ini?\')" title="Hapus">';
        productsHtml += '<i class="fas fa-trash"></i></a>\n';
    });
    document.getElementById('html-products').textContent = productsHtml;
</script>
</body>
</html>
