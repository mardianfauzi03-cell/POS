<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Get produk 4 dengan satuannya
$produk_id = 4;
$sql = "SELECT * FROM produk WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $produk_id);
$stmt->execute();
$produk_result = $stmt->get_result();
$produk = $produk_result->fetch_assoc();
$stmt->close();

if (!$produk) {
    die("Produk tidak ditemukan");
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Test Edit Harga Satuan - COMPLETE FLOW</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body { padding: 20px; }
        .test-section { background: #f8f9fa; border: 1px solid #dee2e6; padding: 15px; margin: 15px 0; border-radius: 5px; }
        .console-log { background: #000; color: #0f0; font-family: monospace; padding: 10px; border-radius: 5px; height: 200px; overflow-y: auto; }
    </style>
</head>
<body>
    <h1>Test: Edit Harga Satuan - Complete Flow</h1>
    
    <div class="test-section">
        <h3>Produk: <?php echo htmlspecialchars($produk['nama']); ?></h3>
        <p><strong>ID:</strong> <?php echo $produk['id']; ?></p>
        <p><strong>Harga Jual:</strong> Rp <?php echo number_format($produk['harga_jual'], 0, ',', '.'); ?></p>
    </div>
    
    <div class="test-section">
        <h3>Daftar Satuan (from DB):</h3>
        <table class="table table-sm table-bordered">
            <thead>
                <tr>
                    <th>Satuan</th>
                    <th>Jml</th>
                    <th>Harga</th>
                    <th>Default</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody id="tbodySatuanEditKP<?php echo $produk['id']; ?>">
                <?php
                $sql_ps = "SELECT ps.*, s.id as satuan_id, s.nama_satuan, s.konversi
                          FROM produk_satuan ps 
                          JOIN satuan s ON ps.satuan_id = s.id 
                          WHERE ps.produk_id = ? 
                          ORDER BY ps.is_default DESC, s.nama_satuan";
                $stmt_ps = $conn->prepare($sql_ps);
                $stmt_ps->bind_param("i", $produk_id);
                $stmt_ps->execute();
                $result_ps = $stmt_ps->get_result();
                
                if ($result_ps && $result_ps->num_rows > 0) {
                    while ($row_ps = $result_ps->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td><strong>" . htmlspecialchars($row_ps['nama_satuan']) . "</strong></td>";
                        echo "<td>" . intval($row_ps['konversi']) . " pcs</td>";
                        echo "<td>";
                        if ($row_ps['is_default']) {
                            echo "<input type='number' class='form-control form-control-sm' style='max-width:120px;' value='" . intval($row_ps['harga_jual']) . "' readonly>";
                        } else {
                            // Non-default: show price with edit button
                            $hargaDisplay = number_format($row_ps['harga_jual'], 0, ',', '.');
                            echo "<span style='display:flex; gap:6px; align-items:center;'>";
                            echo "<span>Rp " . $hargaDisplay . "</span>";
                            echo "<button type=\"button\" class=\"btn btn-sm btn-warning\" onclick=\"editHargaSatuanModal(" . $row_ps['id'] . ", " . $produk['id'] . ", " . $row_ps['satuan_id'] . ", " . $row_ps['harga_jual'] . ")\" title=\"Edit harga\"><i class=\"fas fa-edit\"></i></button>";
                            echo "</span>";
                        }
                        echo "</td>";
                        echo "<td class='text-center'>";
                        if ($row_ps['is_default']) {
                            echo "<span class='badge bg-success'>✓ Default</span>";
                        }
                        echo "</td>";
                        echo "<td class='text-center'><button class='btn btn-sm btn-danger'>Delete</button></td>";
                        echo "</tr>";
                    }
                }
                $stmt_ps->close();
                ?>
            </tbody>
        </table>
    </div>
    
    <div class="test-section">
        <h3>Console Logs:</h3>
        <div id="consoleLog" class="console-log"></div>
    </div>
    
    <div class="test-section">
        <h3>Instructions:</h3>
        <ol>
            <li>Cari button Edit (ikon pensil) di kolom Harga untuk satuan "DUS"</li>
            <li>Klik button tersebut</li>
            <li>Prompt dialog akan muncul dengan harga saat ini</li>
            <li>Input harga baru (cth: 75000)</li>
            <li>Klik OK</li>
            <li>Lihat console logs di bawah untuk debug info</li>
            <li>Tabel harus reload dengan harga baru</li>
        </ol>
    </div>
    
    <script>
    // Custom console.log for display
    const consoleDiv = document.getElementById('consoleLog');
    const originalLog = console.log;
    const originalError = console.error;
    
    function logToScreen(msg) {
        const timestamp = new Date().toLocaleTimeString();
        consoleDiv.innerHTML += `<div><span style="color: #888;">[${timestamp}]</span> ${msg}</div>`;
        consoleDiv.scrollTop = consoleDiv.scrollHeight;
    }
    
    console.log = function(...args) {
        originalLog(...args);
        logToScreen(args.map(a => typeof a === 'object' ? JSON.stringify(a) : a).join(' '));
    };
    
    console.error = function(...args) {
        originalError(...args);
        logToScreen('<span style="color: #f00;">ERROR: ' + args.map(a => typeof a === 'object' ? JSON.stringify(a) : a).join(' ') + '</span>');
    };
    
    function editHargaSatuanModal(psId, productId, satuanId, currentHarga) {
        console.log('=== editHargaSatuanModal CALLED ===');
        console.log('psId:', psId);
        console.log('productId:', productId);
        console.log('satuanId:', satuanId);
        console.log('currentHarga:', currentHarga);
        
        const newHarga = prompt('Edit harga satuan (Rp):', currentHarga);
        console.log('User input harga:', newHarga);
        
        if (newHarga === null) {
            console.log('User cancelled');
            return;
        }
        
        const parsedHarga = parseInt(newHarga) || 0;
        console.log('Parsed harga:', parsedHarga);
        
        if (parsedHarga <= 0) {
            alert('Harga harus lebih dari 0');
            console.log('Invalid harga (≤ 0)');
            return;
        }
        
        const fetchBody = 'produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + parsedHarga;
        console.log('Fetch body:', fetchBody);
        
        fetch('process_produk_satuan.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: fetchBody
        })
        .then(response => {
            console.log('Response status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('Response data:', data);
            if (data.success) {
                alert('✓ Harga berhasil diupdate!');
                console.log('Success! Reloading table...');
                reloadSatuanTableEditKP(productId);
            } else {
                alert(data.message || 'Gagal menyimpan harga satuan');
            }
        })
        .catch(error => {
            console.error('Fetch error:', error);
            alert('Terjadi kesalahan: ' + error.message);
        });
    }
    
    function reloadSatuanTableEditKP(productId) {
        console.log('reloadSatuanTableEditKP called with productId:', productId);
        
        fetch('get_product_satuan.php?produk_id=' + productId)
        .then(response => {
            console.log('AJAX response status:', response.status);
            return response.text();
        })
        .then(html => {
            console.log('AJAX response html length:', html.length);
            const tbody = document.getElementById('tbodySatuanEditKP' + productId);
            console.log('tbody element found:', tbody !== null);
            
            if (tbody) {
                tbody.innerHTML = html;
                console.log('tbody innerHTML updated');
            } else {
                console.error('tbody element NOT found. Trying ID: tbodySatuanEditKP' + productId);
            }
        })
        .catch(error => {
            console.error('AJAX fetch error:', error);
        });
    }
    
    console.log('Page loaded. Ready to test.');
    </script>
</body>
</html>
```