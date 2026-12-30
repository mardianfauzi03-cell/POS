<?php
/**
 * Two-Way Inter-Store Stock Transfer Helper
 * Menangani pencocokan/pembuatan produk & multisatuan otomatis di toko penerima
 * tanpa menyalin atau menimpa Smart Pricing, Level Pelanggan, atau harga lokal yang sudah ada.
 */

if (!function_exists('transfer_has_column')) {
    function transfer_has_column(mysqli $conn, string $table, string $column): bool {
        static $cache = [];
        $key = $table . '.' . $column;
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $safeTable = $conn->real_escape_string($table);
        $safeCol = $conn->real_escape_string($column);
        $res = @$conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'");
        $cache[$key] = ($res && $res->num_rows > 0);
        return $cache[$key];
    }
}

if (!function_exists('transfer_ensure_store_category')) {
    function transfer_ensure_store_category(mysqli $conn, int $tenantId, int $sourceStoreId, int $targetStoreId, ?int $sourceKategoriId): ?int {
        if (!$sourceKategoriId || $sourceKategoriId <= 0) {
            return null;
        }
        $nameCol = transfer_has_column($conn, 'kategori', 'nama_kategori') ? 'nama_kategori' : 'nama';
        $hasDesk = transfer_has_column($conn, 'kategori', 'deskripsi');
        $selectCols = $hasDesk ? "`{$nameCol}` AS cat_name, deskripsi" : "`{$nameCol}` AS cat_name, '' AS deskripsi";

        $sStmt = $conn->prepare("SELECT {$selectCols} FROM kategori WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        if (!$sStmt) return null;
        $sStmt->bind_param("iii", $sourceKategoriId, $tenantId, $sourceStoreId);
        $sStmt->execute();
        $srcCat = $sStmt->get_result()->fetch_assoc();
        $sStmt->close();
        if (!$srcCat || trim((string)$srcCat['cat_name']) === '') {
            return null;
        }
        $catName = trim((string)$srcCat['cat_name']);
        $catDesc = (string)($srcCat['deskripsi'] ?? '');

        $tStmt = $conn->prepare("SELECT id FROM kategori WHERE tenant_id = ? AND store_id = ? AND LOWER(TRIM(`{$nameCol}`)) = LOWER(?) LIMIT 1");
        if ($tStmt) {
            $tStmt->bind_param("iis", $tenantId, $targetStoreId, $catName);
            $tStmt->execute();
            $existing = $tStmt->get_result()->fetch_assoc();
            $tStmt->close();
            if ($existing) {
                return (int)$existing['id'];
            }
        }

        $hasActive = transfer_has_column($conn, 'kategori', 'is_active');
        if ($hasDesk && $hasActive) {
            $insStmt = $conn->prepare("INSERT INTO kategori (tenant_id, store_id, `{$nameCol}`, deskripsi, is_active) VALUES (?, ?, ?, ?, 1)");
            if (!$insStmt) return null;
            $insStmt->bind_param("iiss", $tenantId, $targetStoreId, $catName, $catDesc);
        } elseif ($hasDesk) {
            $insStmt = $conn->prepare("INSERT INTO kategori (tenant_id, store_id, `{$nameCol}`, deskripsi) VALUES (?, ?, ?, ?)");
            if (!$insStmt) return null;
            $insStmt->bind_param("iiss", $tenantId, $targetStoreId, $catName, $catDesc);
        } else {
            $insStmt = $conn->prepare("INSERT INTO kategori (tenant_id, store_id, `{$nameCol}`) VALUES (?, ?, ?)");
            if (!$insStmt) return null;
            $insStmt->bind_param("iis", $tenantId, $targetStoreId, $catName);
        }
        if ($insStmt->execute()) {
            $newId = (int)$conn->insert_id;
            $insStmt->close();
            return $newId;
        }
        $insStmt->close();
        return null;
    }
}

if (!function_exists('transfer_ensure_store_satuan')) {
    /**
     * Cari atau buat satuan pada toko penerima.
     * Jika nama_satuan sudah ada dengan konversi berbeda, kembalikan satuan_id lokal + konversi_override yang dibutuhkan.
     */
    function transfer_ensure_store_satuan(mysqli $conn, int $tenantId, int $targetStoreId, string $namaSatuan, float $konversi): array {
        $namaSatuan = trim($namaSatuan) !== '' ? trim($namaSatuan) : 'pcs';
        $konversi = $konversi > 0 ? round($konversi, 4) : 1.0;

        // 1. Cari yang nama dan konversinya cocok persis
        $stExact = $conn->prepare("SELECT id, konversi FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(TRIM(nama_satuan)) = LOWER(?) ORDER BY id ASC LIMIT 1");
        if ($stExact) {
            $stExact->bind_param("iis", $tenantId, $targetStoreId, $namaSatuan);
            $stExact->execute();
            $row = $stExact->get_result()->fetch_assoc();
            $stExact->close();
            if ($row) {
                $existingKonv = (float)($row['konversi'] ?? 1);
                $override = abs($existingKonv - $konversi) > 0.0001 ? $konversi : null;
                return ['satuan_id' => (int)$row['id'], 'konversi_override' => $override];
            }
        }

        // 2. Buat satuan baru di toko penerima
        $ins = $conn->prepare("INSERT INTO satuan (tenant_id, store_id, nama_satuan, konversi) VALUES (?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("iisd", $tenantId, $targetStoreId, $namaSatuan, $konversi);
            if ($ins->execute()) {
                $newId = (int)$conn->insert_id;
                $ins->close();
                return ['satuan_id' => $newId, 'konversi_override' => null];
            }
            $ins->close();
        }
        return ['satuan_id' => null, 'konversi_override' => null];
    }
}

if (!function_exists('transfer_copy_multisatuan_to_target')) {
    function transfer_copy_multisatuan_to_target(mysqli $conn, int $tenantId, int $sourceStoreId, int $targetStoreId, int $sourceProdukId, int $targetProdukId, string $baseSatuanName): void {
        // Pastikan satuan dasar terdaftar di tabel satuan toko penerima
        transfer_ensure_store_satuan($conn, $tenantId, $targetStoreId, $baseSatuanName, 1.0);

        $srcUnitsStmt = $conn->prepare("
            SELECT ps.*, s.nama_satuan, s.konversi AS satuan_konversi
            FROM produk_satuan ps
            JOIN satuan s ON ps.satuan_id = s.id
            WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
            ORDER BY ps.id ASC
        ");
        if (!$srcUnitsStmt) return;
        $srcUnitsStmt->bind_param("iii", $sourceProdukId, $tenantId, $sourceStoreId);
        $srcUnitsStmt->execute();
        $units = $srcUnitsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $srcUnitsStmt->close();

        if (empty($units)) return;

        $hasKonvOverride = transfer_has_column($conn, 'produk_satuan', 'konversi_override');
        $hasBarcodeCol = transfer_has_column($conn, 'produk_satuan', 'barcode');
        $hasIsDefaultCol = transfer_has_column($conn, 'produk_satuan', 'is_default');

        foreach ($units as $u) {
            $unitName = trim((string)($u['nama_satuan'] ?? ''));
            if ($unitName === '') continue;
            $effKonv = isset($u['konversi_override']) && (float)$u['konversi_override'] > 0
                ? (float)$u['konversi_override']
                : (float)($u['satuan_konversi'] ?? 1);
            if ($effKonv <= 0) $effKonv = 1.0;

            $ensured = transfer_ensure_store_satuan($conn, $tenantId, $targetStoreId, $unitName, $effKonv);
            $targetSatuanId = $ensured['satuan_id'];
            if (!$targetSatuanId) continue;

            // Cek apakah produk tujuan sudah punya satuan_id ini
            $chk = $conn->prepare("SELECT id FROM produk_satuan WHERE produk_id = ? AND satuan_id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param("iiii", $targetProdukId, $targetSatuanId, $tenantId, $targetStoreId);
                $chk->execute();
                $exists = $chk->get_result()->num_rows > 0;
                $chk->close();
                if ($exists) continue;
            }

            $hargaJual = (float)($u['harga_jual'] ?? 0);
            $isDefault = $hasIsDefaultCol ? (int)($u['is_default'] ?? 0) : 0;
            $barcode = $hasBarcodeCol ? trim((string)($u['barcode'] ?? '')) : '';
            $konvOverride = $ensured['konversi_override'];

            if ($hasKonvOverride && $hasBarcodeCol && $hasIsDefaultCol) {
                $ins = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual, is_default, barcode, konversi_override) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                if ($ins) {
                    $bcVal = $barcode !== '' ? $barcode : null;
                    $ins->bind_param("iiiidisd", $tenantId, $targetStoreId, $targetProdukId, $targetSatuanId, $hargaJual, $isDefault, $bcVal, $konvOverride);
                    $ins->execute();
                    $ins->close();
                }
            } else {
                $ins = $conn->prepare("INSERT INTO produk_satuan (tenant_id, store_id, produk_id, satuan_id, harga_jual) VALUES (?, ?, ?, ?, ?)");
                if ($ins) {
                    $ins->bind_param("iiiid", $tenantId, $targetStoreId, $targetProdukId, $targetSatuanId, $hargaJual);
                    $ins->execute();
                    $ins->close();
                }
            }
        }
    }
}

if (!function_exists('transfer_resolve_or_create_target_product')) {
    /**
     * Temukan produk di toko penerima berdasarkan identitas stabil (origin_product_id, kode_bar, kode).
     * Jika belum ada, buat produk baru + kategori + multisatuan + salin harga awal dari pengirim.
     */
    function transfer_resolve_or_create_target_product(mysqli $conn, int $tenantId, int $sourceStoreId, int $targetStoreId, array $detailRow): array {
        $srcPid = (int)($detailRow['produk_id'] ?? 0);
        $snapKode = trim((string)($detailRow['kode_produk_snapshot'] ?? ''));
        $snapBar = trim((string)($detailRow['barcode_snapshot'] ?? ''));

        // Ambil data lengkap produk pengirim (jika masih ada)
        $srcProd = null;
        if ($srcPid > 0) {
            $sp = $conn->prepare("SELECT * FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            if ($sp) {
                $sp->bind_param("iii", $srcPid, $tenantId, $sourceStoreId);
                $sp->execute();
                $srcProd = $sp->get_result()->fetch_assoc();
                $sp->close();
            }
        }

        $matchKode = $snapKode !== '' ? $snapKode : trim((string)($srcProd['kode'] ?? ''));
        $matchBar = $snapBar !== '' ? $snapBar : trim((string)($srcProd['kode_bar'] ?? ''));
        $hasOriginCols = transfer_has_column($conn, 'produk', 'origin_product_id') && transfer_has_column($conn, 'produk', 'origin_store_id');

        // 1. Cari di toko penerima berdasarkan origin_product_id
        if ($hasOriginCols && $srcPid > 0) {
            $q1 = $conn->prepare("SELECT id, nama, stok, COALESCE(satuan_default, 'pcs') AS satuan_default FROM produk WHERE tenant_id = ? AND store_id = ? AND origin_product_id = ? LIMIT 1");
            if ($q1) {
                $q1->bind_param("iii", $tenantId, $targetStoreId, $srcPid);
                $q1->execute();
                $found = $q1->get_result()->fetch_assoc();
                $q1->close();
                if ($found) {
                    return ['produk_id' => (int)$found['id'], 'created' => false, 'satuan_default' => (string)$found['satuan_default']];
                }
            }
        }

        // 2. Cari berdasarkan barcode (kode_bar)
        if ($matchBar !== '') {
            $q2 = $conn->prepare("SELECT id, nama, stok, COALESCE(satuan_default, 'pcs') AS satuan_default FROM produk WHERE tenant_id = ? AND store_id = ? AND kode_bar = ? LIMIT 1");
            if ($q2) {
                $q2->bind_param("iis", $tenantId, $targetStoreId, $matchBar);
                $q2->execute();
                $found = $q2->get_result()->fetch_assoc();
                $q2->close();
                if ($found) {
                    return ['produk_id' => (int)$found['id'], 'created' => false, 'satuan_default' => (string)$found['satuan_default']];
                }
            }
        }

        // 3. Cari berdasarkan kode produk (kode)
        if ($matchKode !== '') {
            $q3 = $conn->prepare("SELECT id, nama, stok, COALESCE(satuan_default, 'pcs') AS satuan_default FROM produk WHERE tenant_id = ? AND store_id = ? AND kode = ? LIMIT 1");
            if ($q3) {
                $q3->bind_param("iis", $tenantId, $targetStoreId, $matchKode);
                $q3->execute();
                $found = $q3->get_result()->fetch_assoc();
                $q3->close();
                if ($found) {
                    return ['produk_id' => (int)$found['id'], 'created' => false, 'satuan_default' => (string)$found['satuan_default']];
                }
            }
        }

        // 4. Produk belum tersedia di toko penerima -> buat baru otomatis dengan harga awal disalin
        $namaBaru = trim((string)($srcProd['nama'] ?? ($detailRow['nama_produk'] ?? 'Produk Transfer')));
        $satuanDef = trim((string)($srcProd['satuan_default'] ?? ($detailRow['satuan'] ?? 'pcs')));
        if ($satuanDef === '') $satuanDef = 'pcs';

        $hargaBeli = (float)($srcProd['harga_beli'] ?? ($detailRow['harga_per_unit'] ?? 0));
        $hargaJual = (float)($srcProd['harga_jual'] ?? ($detailRow['harga_per_unit'] ?? 0));
        if ($hargaJual <= 0) $hargaJual = $hargaBeli;

        $srcKatId = isset($srcProd['kategori_id']) ? (int)$srcProd['kategori_id'] : null;
        $targetKatId = transfer_ensure_store_category($conn, $tenantId, $sourceStoreId, $targetStoreId, $srcKatId);

        $kodeBaru = $matchKode !== '' ? $matchKode : ('TRF-' . $targetStoreId . '-' . ($srcPid > 0 ? $srcPid : time()));
        $barBaru = $matchBar !== '' ? $matchBar : null;

        // Bangun INSERT dinamis yang aman sesuai kolom yang ada pada tabel produk
        $cols = ['tenant_id', 'store_id', 'nama', 'kode', 'kode_bar', 'kategori_id', 'satuan_default', 'harga_beli', 'harga_jual', 'stok'];
        $types = 'iisssisddd';
        $vals = [$tenantId, $targetStoreId, $namaBaru, $kodeBaru, $barBaru, $targetKatId, $satuanDef, $hargaBeli, $hargaJual, 0.0];

        if (transfer_has_column($conn, 'produk', 'harga_grosir') && isset($srcProd['harga_grosir'])) {
            $cols[] = 'harga_grosir';
            $types .= 'd';
            $vals[] = (float)$srcProd['harga_grosir'];
        }
        if (transfer_has_column($conn, 'produk', 'harga_modal_sebelum_pajak') && isset($srcProd['harga_modal_sebelum_pajak'])) {
            $cols[] = 'harga_modal_sebelum_pajak';
            $types .= 'd';
            $vals[] = (float)$srcProd['harga_modal_sebelum_pajak'];
        }
        if ($hasOriginCols) {
            $cols[] = 'origin_product_id';
            $cols[] = 'origin_store_id';
            $types .= 'ii';
            $vals[] = $srcPid > 0 ? $srcPid : null;
            $vals[] = $sourceStoreId;
        }

        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colList = implode(', ', $cols);
        $insProd = $conn->prepare("INSERT INTO produk ({$colList}) VALUES ({$placeholders})");
        if (!$insProd) {
            throw new Exception('Gagal membuat produk otomatis di toko penerima: ' . $conn->error);
        }
        $insProd->bind_param($types, ...$vals);
        if (!$insProd->execute()) {
            throw new Exception('Gagal menyimpan produk baru di toko penerima: ' . $insProd->error);
        }
        $newPid = (int)$conn->insert_id;
        $insProd->close();

        // Salin multisatuan otomatis jika ada di produk pengirim
        if ($srcPid > 0) {
            transfer_copy_multisatuan_to_target($conn, $tenantId, $sourceStoreId, $targetStoreId, $srcPid, $newPid, $satuanDef);
        }

        return ['produk_id' => $newPid, 'created' => true, 'satuan_default' => $satuanDef];
    }
}
