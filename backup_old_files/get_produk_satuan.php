<?php
include 'db.php';

if (isset($_GET['produk_id'])) {
    $produk_id = $_GET['produk_id'];

    $sql = "SELECT ps.id, s.nama_satuan, s.berat_kg, ps.harga_jual, ps.is_default
            FROM produk_satuan ps
            JOIN satuan s ON ps.satuan_id = s.id
            WHERE ps.produk_id = ?
            ORDER BY s.nama_satuan";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo "<table class='table table-sm table-bordered mt-3'>";
        echo "<thead><tr><th>Satuan</th><th>Berat (kg)</th><th>Harga Jual</th><th>Default</th><th>Aksi</th></tr></thead>";
        echo "<tbody>";
        
        while ($row = $result->fetch_assoc()) {
            $defaultBadge = $row['is_default'] ? '<span class="badge bg-primary">Default</span>' : '';
            echo "<tr>";
            echo "<td>" . $row['nama_satuan'] . "</td>";
            echo "<td>" . $row['berat_kg'] . "</td>";
            echo "<td>Rp " . number_format($row['harga_jual'], 0, ',', '.') . "</td>";
            echo "<td>$defaultBadge</td>";
            echo "<td>
                    <button class='btn btn-sm btn-warning' onclick='setDefault(" . $row['id'] . ")'>Set Default</button>
                    <button class='btn btn-sm btn-danger' onclick='deleteProductUnit(" . $row['id'] . ")'>Hapus</button>
                  </td>";
            echo "</tr>";
        }
        
        echo "</tbody></table>";
    } else {
        echo "<p class='text-muted mt-3'>Belum ada satuan yang dikonfigurasi untuk produk ini.</p>";
    }

    $stmt->close();
}

$conn->close();
?>