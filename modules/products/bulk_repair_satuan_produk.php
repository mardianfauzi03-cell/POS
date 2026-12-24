<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'products'
enforceMenuAccess($conn, 'products');
$tenantId = requireValidTenantContext(false);
$storeId = (int)getCurrentStoreId();
if ($storeId <= 0) {
    die('Konteks toko aktif tidak valid.');
}

function has_column(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result && $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

function find_or_create_satuan_id(mysqli $conn, string $namaSatuan, array &$stats, int $tenantId, int $storeId): int
{
    $nama = trim($namaSatuan) !== '' ? trim($namaSatuan) : 'pcs';

    $stmt = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama_satuan) = LOWER(?) LIMIT 1");
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query cari satuan.');
    }
    $stmt->bind_param('iis', $tenantId, $storeId, $nama);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stmt->close();
        return (int)$row['id'];
    }
    $stmt->close();

    $hasBeratKg = has_column($conn, 'satuan', 'berat_kg');
    $hasKonversi = has_column($conn, 'satuan', 'konversi');
    $hasIsActive = has_column($conn, 'satuan', 'is_active');

    if ($hasBeratKg && $hasKonversi && $hasIsActive) {
        $insert = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, berat_kg, konversi, is_active) VALUES (?, ?, ?, 1, 1, 1)");
    } elseif ($hasKonversi && $hasIsActive) {
        $insert = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi, is_active) VALUES (?, ?, ?, 1, 1)");
    } elseif ($hasKonversi) {
        $insert = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi) VALUES (?, ?, ?, 1)");
    } else {
        $insert = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan) VALUES (?, ?, ?)");
    }

    if (!$insert) {
        throw new RuntimeException('Gagal menyiapkan query tambah satuan.');
    }

    $insert->bind_param('iis', $tenantId, $storeId, $nama);
    if (!$insert->execute()) {
        $error = $insert->error;
        $insert->close();
        throw new RuntimeException('Gagal membuat satuan baru: ' . $error);
    }
    $insert->close();
    $stats['master_satuan_created']++;

    return (int)$conn->insert_id;
}

function find_fallback_satuan_default(mysqli $conn, int $produkId, int $tenantId, int $storeId): string
{
    $sql = "SELECT s.nama_satuan
            FROM produk_satuan ps
            JOIN satuan s ON s.id = ps.satuan_id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
            WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
            ORDER BY ps.is_default DESC,
                     COALESCE(ps.konversi_override, s.konversi, 1) ASC,
                     ps.id ASC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 'pcs';
    }
    $stmt->bind_param('iii', $produkId, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $nama = 'pcs';
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $nama = trim((string)($row['nama_satuan'] ?? ''));
        if ($nama === '') {
            $nama = 'pcs';
        }
    }
    $stmt->close();
    return $nama;
}

$stats = [
    'total' => 0,
    'produk_repaired' => 0,
    'produk_failed' => 0,
    'produk_satuan_default_updated' => 0,
    'master_satuan_created' => 0,
    'link_created' => 0,
    'link_updated' => 0,
    'old_default_removed' => 0,
];

$errors = [];

$hasPsBarcode = has_column($conn, 'produk_satuan', 'barcode');
$hasKonversiOverride = has_column($conn, 'produk_satuan', 'konversi_override');

$sqlProduk = "SELECT id, kode, nama, satuan_default, harga_jual, kode_bar FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY id";
$resultProduk = $conn->query($sqlProduk);

if (!$resultProduk) {
    die('Gagal membaca data produk: ' . htmlspecialchars($conn->error));
}

while ($produk = $resultProduk->fetch_assoc()) {
    $stats['total']++;

    $produkId = (int)$produk['id'];
    $kode = (string)($produk['kode'] ?? '');
    $namaProduk = (string)($produk['nama'] ?? '');
    $satuanDefault = trim((string)($produk['satuan_default'] ?? ''));
    $hargaJual = (float)($produk['harga_jual'] ?? 0);
    $barcodeProduk = trim((string)($produk['kode_bar'] ?? ''));

    $changed = false;

    try {
        $conn->begin_transaction();

        if ($satuanDefault === '') {
            $satuanDefault = find_fallback_satuan_default($conn, $produkId, $tenantId, $storeId);
            $stmtUpdateDefault = $conn->prepare("UPDATE produk SET satuan_default = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
            if (!$stmtUpdateDefault) {
                throw new RuntimeException('Gagal menyiapkan update satuan_default produk.');
            }
            $stmtUpdateDefault->bind_param('siii', $satuanDefault, $produkId, $tenantId, $storeId);
            if (!$stmtUpdateDefault->execute()) {
                $err = $stmtUpdateDefault->error;
                $stmtUpdateDefault->close();
                throw new RuntimeException('Gagal update satuan_default produk: ' . $err);
            }
            $stmtUpdateDefault->close();
            $stats['produk_satuan_default_updated']++;
            $changed = true;
        }

        $satuanId = find_or_create_satuan_id($conn, $satuanDefault, $stats, $tenantId, $storeId);

        $oldDefaultId = 0;
        $oldDefaultSatuanId = 0;

        $stmtOldDefault = $conn->prepare("SELECT id, satuan_id FROM produk_satuan WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND is_default = 1 ORDER BY id ASC LIMIT 1");
        if (!$stmtOldDefault) {
            throw new RuntimeException('Gagal menyiapkan query default lama.');
        }
        $stmtOldDefault->bind_param('iii', $tenantId, $storeId, $produkId);
        $stmtOldDefault->execute();
        $resOldDefault = $stmtOldDefault->get_result();
        if ($resOldDefault && $resOldDefault->num_rows > 0) {
            $oldDefault = $resOldDefault->fetch_assoc();
            $oldDefaultId = (int)($oldDefault['id'] ?? 0);
            $oldDefaultSatuanId = (int)($oldDefault['satuan_id'] ?? 0);
        }
        $stmtOldDefault->close();

        $stmtReset = $conn->prepare("UPDATE produk_satuan SET is_default = 0 WHERE tenant_id = ? AND store_id = ? AND produk_id = ?");
        if (!$stmtReset) {
            throw new RuntimeException('Gagal menyiapkan reset default produk_satuan.');
        }
        $stmtReset->bind_param('iii', $tenantId, $storeId, $produkId);
        if (!$stmtReset->execute()) {
            $err = $stmtReset->error;
            $stmtReset->close();
            throw new RuntimeException('Gagal reset default produk_satuan: ' . $err);
        }
        $stmtReset->close();

        $currentLinkId = 0;
        $stmtLink = $conn->prepare("SELECT id FROM produk_satuan WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND satuan_id = ? LIMIT 1");
        if (!$stmtLink) {
            throw new RuntimeException('Gagal menyiapkan cek link produk_satuan.');
        }
        $stmtLink->bind_param('iiii', $tenantId, $storeId, $produkId, $satuanId);
        $stmtLink->execute();
        $resLink = $stmtLink->get_result();
        if ($resLink && $resLink->num_rows > 0) {
            $currentLinkId = (int)$resLink->fetch_assoc()['id'];
        }
        $stmtLink->close();

        if ($currentLinkId > 0) {
            if ($hasPsBarcode && $hasKonversiOverride) {
                $stmtUpdateLink = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, is_default = 1, barcode = ?, konversi_override = 1 WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmtUpdateLink) {
                    throw new RuntimeException('Gagal menyiapkan update link produk_satuan.');
                }
                $stmtUpdateLink->bind_param('dsiii', $hargaJual, $barcodeProduk, $currentLinkId, $tenantId, $storeId);
            } elseif ($hasPsBarcode) {
                $stmtUpdateLink = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, is_default = 1, barcode = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmtUpdateLink) {
                    throw new RuntimeException('Gagal menyiapkan update link produk_satuan.');
                }
                $stmtUpdateLink->bind_param('dsiii', $hargaJual, $barcodeProduk, $currentLinkId, $tenantId, $storeId);
            } elseif ($hasKonversiOverride) {
                $stmtUpdateLink = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, is_default = 1, konversi_override = 1 WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmtUpdateLink) {
                    throw new RuntimeException('Gagal menyiapkan update link produk_satuan.');
                }
                $stmtUpdateLink->bind_param('diii', $hargaJual, $currentLinkId, $tenantId, $storeId);
            } else {
                $stmtUpdateLink = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, is_default = 1 WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if (!$stmtUpdateLink) {
                    throw new RuntimeException('Gagal menyiapkan update link produk_satuan.');
                }
                $stmtUpdateLink->bind_param('diii', $hargaJual, $currentLinkId, $tenantId, $storeId);
            }

            if (!$stmtUpdateLink->execute()) {
                $err = $stmtUpdateLink->error;
                $stmtUpdateLink->close();
                throw new RuntimeException('Gagal update link produk_satuan: ' . $err);
            }
            $stmtUpdateLink->close();
            $stats['link_updated']++;
        } else {
            if ($hasPsBarcode && $hasKonversiOverride) {
                $stmtInsertLink = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, 1, ?, 1)");
                if (!$stmtInsertLink) {
                    throw new RuntimeException('Gagal menyiapkan insert link produk_satuan.');
                }
                $stmtInsertLink->bind_param('iiiids', $tenantId, $storeId, $produkId, $satuanId, $hargaJual, $barcodeProduk);
            } elseif ($hasPsBarcode) {
                $stmtInsertLink = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode) VALUES (?, ?, ?, ?, ?, 1, ?)");
                if (!$stmtInsertLink) {
                    throw new RuntimeException('Gagal menyiapkan insert link produk_satuan.');
                }
                $stmtInsertLink->bind_param('iiiids', $tenantId, $storeId, $produkId, $satuanId, $hargaJual, $barcodeProduk);
            } elseif ($hasKonversiOverride) {
                $stmtInsertLink = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, konversi_override) VALUES (?, ?, ?, ?, ?, 1, 1)");
                if (!$stmtInsertLink) {
                    throw new RuntimeException('Gagal menyiapkan insert link produk_satuan.');
                }
                $stmtInsertLink->bind_param('iiiid', $tenantId, $storeId, $produkId, $satuanId, $hargaJual);
            } else {
                $stmtInsertLink = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default) VALUES (?, ?, ?, ?, ?, 1)");
                if (!$stmtInsertLink) {
                    throw new RuntimeException('Gagal menyiapkan insert link produk_satuan.');
                }
                $stmtInsertLink->bind_param('iiiid', $tenantId, $storeId, $produkId, $satuanId, $hargaJual);
            }

            if (!$stmtInsertLink->execute()) {
                $err = $stmtInsertLink->error;
                $stmtInsertLink->close();
                throw new RuntimeException('Gagal insert link produk_satuan: ' . $err);
            }
            $stmtInsertLink->close();
            $stats['link_created']++;
            $changed = true;
        }

        if ($oldDefaultId > 0 && $oldDefaultSatuanId !== $satuanId) {
            $stmtDeleteOld = $conn->prepare("DELETE FROM produk_satuan WHERE id = ? AND produk_id = ? AND tenant_id = ? AND store_id = ?");
            if ($stmtDeleteOld) {
                $stmtDeleteOld->bind_param('iiii', $oldDefaultId, $produkId, $tenantId, $storeId);
                if ($stmtDeleteOld->execute() && $stmtDeleteOld->affected_rows > 0) {
                    $stats['old_default_removed']++;
                    $changed = true;
                }
                $stmtDeleteOld->close();
            }
        }

        $conn->commit();

        if ($changed || $oldDefaultSatuanId !== $satuanId) {
            $stats['produk_repaired']++;
        }
    } catch (Throwable $e) {
        $conn->rollback();
        $stats['produk_failed']++;
        $errors[] = [
            'produk_id' => $produkId,
            'kode' => $kode,
            'nama' => $namaProduk,
            'error' => $e->getMessage(),
        ];
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Repair Satuan Produk</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
</head>
<body style="background:#f5f7fb;">
    <div class="container py-4" style="max-width: 980px;">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-tools me-2"></i>Bulk Repair Sinkron Satuan Produk</h5>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    Sinkronisasi selesai dijalankan untuk semua produk.
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Total Produk</strong><br><?php echo number_format($stats['total'], 0, ',', '.'); ?></div></div>
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Produk Diperbaiki</strong><br><?php echo number_format($stats['produk_repaired'], 0, ',', '.'); ?></div></div>
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Produk Gagal</strong><br><?php echo number_format($stats['produk_failed'], 0, ',', '.'); ?></div></div>
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Update satuan_default</strong><br><?php echo number_format($stats['produk_satuan_default_updated'], 0, ',', '.'); ?></div></div>
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Master Satuan Baru</strong><br><?php echo number_format($stats['master_satuan_created'], 0, ',', '.'); ?></div></div>
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Link produk_satuan Baru</strong><br><?php echo number_format($stats['link_created'], 0, ',', '.'); ?></div></div>
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Link produk_satuan Update</strong><br><?php echo number_format($stats['link_updated'], 0, ',', '.'); ?></div></div>
                    <div class="col-md-4"><div class="border rounded p-3 bg-light"><strong>Default Lama Dihapus</strong><br><?php echo number_format($stats['old_default_removed'], 0, ',', '.'); ?></div></div>
                </div>

                <?php if (count($errors) > 0): ?>
                    <div class="alert alert-danger">
                        Ada <?php echo count($errors); ?> produk gagal diproses. Detail di tabel bawah.
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Kode</th>
                                    <th>Nama</th>
                                    <th>Error</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($errors as $err): ?>
                                    <tr>
                                        <td><?php echo (int)$err['produk_id']; ?></td>
                                        <td><?php echo htmlspecialchars($err['kode']); ?></td>
                                        <td><?php echo htmlspecialchars($err['nama']); ?></td>
                                        <td><?php echo htmlspecialchars($err['error']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success mb-0">
                        Semua produk berhasil disinkronkan tanpa error.
                    </div>
                <?php endif; ?>
            </div>
            <div class="card-footer d-flex gap-2">
                <a href="products.php" class="btn btn-primary btn-sm"><i class="fas fa-box me-1"></i>Kembali ke Produk</a>
                <a href="bulk_repair_satuan_produk.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Jalankan Ulang</a>
            </div>
        </div>
    </div>
</body>
</html>
