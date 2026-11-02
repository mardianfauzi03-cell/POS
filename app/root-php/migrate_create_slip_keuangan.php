<?php
require_once dirname(__DIR__, 2) . '/config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS slip_keuangan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_slip VARCHAR(30) NOT NULL UNIQUE,
    tanggal_awal DATE NOT NULL,
    tanggal_akhir DATE NOT NULL,
    omzet DECIMAL(15,2) NOT NULL DEFAULT 0,
    keuntungan DECIMAL(15,2) NOT NULL DEFAULT 0,
    piutang DECIMAL(15,2) NOT NULL DEFAULT 0,
    pembayaran_piutang DECIMAL(15,2) NOT NULL DEFAULT 0,
    pengeluaran DECIMAL(15,2) NOT NULL DEFAULT 0,
    saldo_bersih DECIMAL(15,2) NOT NULL DEFAULT 0,
    pengguna_id INT NULL,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_slip_tanggal (tanggal_awal, tanggal_akhir),
    INDEX idx_pengguna (pengguna_id),
    CONSTRAINT fk_slip_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

if ($conn->query($sql)) {
    // Pastikan kolom pembayaran_piutang ada untuk tabel yang sudah pernah dibuat
    $checkCol = $conn->prepare("SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'slip_keuangan' AND COLUMN_NAME = 'pembayaran_piutang'");
    if ($checkCol) {
        $checkCol->execute();
        $res = $checkCol->get_result();
        $row = $res ? $res->fetch_assoc() : ['cnt' => 0];
        $checkCol->close();
        if ((int)($row['cnt'] ?? 0) === 0) {
            $conn->query("ALTER TABLE slip_keuangan ADD COLUMN pembayaran_piutang DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER piutang");
        }
    }

    echo "Tabel slip_keuangan berhasil dibuat/sudah ada.";
} else {
    echo "Gagal membuat tabel slip_keuangan: " . $conn->error;
}
