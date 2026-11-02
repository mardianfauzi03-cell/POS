<?php
/**
 * Migrasi: Buat tabel kategori_pengeluaran jika belum ada
 */

require_once dirname(__DIR__, 2) . '/config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS `kategori_pengeluaran` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `deskripsi` text,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama` (`nama`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=latin1";

if ($conn->query($sql) === TRUE) {
    echo "Tabel kategori_pengeluaran berhasil dibuat/sudah ada.<br>";
    
    // Insert default categories if table is empty
    $check = $conn->query("SELECT COUNT(*) as count FROM kategori_pengeluaran");
    $result = $check->fetch_assoc();
    
    if ($result['count'] == 0) {
        $defaults = [
            ['Utilitas', 'Listrik, air, internet, telepon'],
            ['Transportasi', 'Bahan bakar, ongkos kirim, parkir'],
            ['Akomodasi', 'Sewa tempat usaha'],
            ['Promosi', 'Iklan, diskon, hadiah'],
            ['Lainnya', 'Pengeluaran lainnya']
        ];
        
        foreach ($defaults as $cat) {
            $nama = $cat[0];
            $deskripsi = $cat[1];
            $insert = "INSERT INTO kategori_pengeluaran (nama, deskripsi) VALUES (?, ?)";
            $stmt = $conn->prepare($insert);
            $stmt->bind_param('ss', $nama, $deskripsi);
            $stmt->execute();
            $stmt->close();
        }
        echo "Data default kategori berhasil ditambahkan.<br>";
    }
} else {
    echo "Error: " . $conn->error;
}

$conn->close();
echo "Migrasi selesai!";
?>
