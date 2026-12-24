<?php
/**
 * Receipt Formatter Helper
 * Fetches normalized receipt data (including tax DPP/PPN and bundle compositions)
 * and builds ESC/POS raw byte payloads for 58mm / 80mm thermal silent printing.
 */

require_once __DIR__ . '/feature_migration_helper.php';
require_once __DIR__ . '/bundle_helper.php';
require_once __DIR__ . '/tax_helper.php';
require_once __DIR__ . '/store_helper.php';

if (!function_exists('getStructuredReceiptData')) {
    function getStructuredReceiptData($conn, $nomorStruk, $tenantId = null, $storeId = null) {
        ensureTaxBundlePrintSchema($conn);
        $nomorStruk = trim((string)$nomorStruk);
        if ($nomorStruk === '' || !$conn) {
            return null;
        }

        $tid = $tenantId !== null ? (int)$tenantId : getCurrentTenantId();
        $sid = $storeId !== null ? (int)$storeId : getCurrentStoreId();
        if ($tid <= 0 || $sid <= 0) {
            return null;
        }

        $settings = getStoreSettings($conn, $tid, $sid);

        $pStmt = $conn->prepare("
            SELECT p.*, u.nama_pengguna AS nama_kasir
            FROM penjualan p
            LEFT JOIN pengguna u ON u.id = p.kasir_id
            WHERE p.nomor_struk = ? AND p.tenant_id = ? AND p.store_id = ?
            ORDER BY p.id ASC
        ");
        $pStmt->bind_param('sii', $nomorStruk, $tid, $sid);
        $pStmt->execute();
        $pRows = $pStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $pStmt->close();

        if (empty($pRows)) {
            return null;
        }

        $first = $pRows[0];

        $tdStmt = $conn->prepare("
            SELECT td.*, COALESCE(pr.is_bundle, td.is_bundle, 0) AS item_is_bundle
            FROM transaksi_detail td
            LEFT JOIN produk pr ON pr.id = td.produk_id AND pr.tenant_id = td.tenant_id AND pr.store_id = td.store_id
            WHERE td.nomor_struk = ? AND td.tenant_id = ? AND td.store_id = ?
            ORDER BY td.id ASC
        ");
        $tdStmt->bind_param('sii', $nomorStruk, $tid, $sid);
        $tdStmt->execute();
        $tdRows = $tdStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $tdStmt->close();

        // Bundle components breakdown mapped by bundle_product_id
        $bundleCompsByParent = [];
        $bcStmt = $conn->prepare("
            SELECT bsd.*, cp.nama AS component_nama
            FROM bundle_sales_detail bsd
            JOIN produk cp ON cp.id = bsd.component_product_id AND cp.tenant_id = bsd.tenant_id AND cp.store_id = bsd.store_id
            WHERE bsd.nomor_struk = ? AND bsd.tenant_id = ? AND bsd.store_id = ?
            ORDER BY bsd.id ASC
        ");
        if ($bcStmt) {
            $bcStmt->bind_param('sii', $nomorStruk, $tid, $sid);
            $bcStmt->execute();
            $bcRes = $bcStmt->get_result();
            while ($bRow = $bcRes->fetch_assoc()) {
                $pid = (int)$bRow['bundle_product_id'];
                if (!isset($bundleCompsByParent[$pid])) {
                    $bundleCompsByParent[$pid] = [];
                }
                $bundleCompsByParent[$pid][] = $bRow;
            }
            $bcStmt->close();
        }

        $items = [];
        $subtotalGross = 0.0;
        $totalItemDiscount = 0.0;
        $totalDpp = 0.0;
        $totalPajak = 0.0;
        $totalInclPajak = 0.0;
        $hasInclusive = false;
        $hasExclusive = false;

        foreach ($tdRows as $td) {
            $qty = (int)$td['jumlah'];
            $unitPrice = (float)$td['harga_jual'];
            $diskon = (float)($td['diskon'] ?? 0);
            $dpp = (float)($td['dpp'] ?? 0) > 0 ? (float)$td['dpp'] : (float)$td['subtotal'];
            $pajakNom = (float)($td['pajak_nominal'] ?? 0);
            $totalIncl = (float)($td['total_incl_pajak'] ?? 0) > 0 ? (float)$td['total_incl_pajak'] : ($dpp + $pajakNom);
            $pajakMode = $td['pajak_mode'] ?? 'none';

            if ($pajakMode === 'inclusive') $hasInclusive = true;
            if ($pajakMode === 'exclusive') $hasExclusive = true;

            $subtotalGross += ($unitPrice * $qty);
            $totalItemDiscount += $diskon;
            $totalDpp += $dpp;
            $totalPajak += $pajakNom;
            $totalInclPajak += $totalIncl;

            $prodId = (int)$td['produk_id'];
            $isBundle = ((int)($td['item_is_bundle'] ?? 0) === 1);
            $items[] = [
                'produk_id' => $prodId,
                'nama_produk' => $td['nama_produk'],
                'kode_produk' => $td['kode_produk'],
                'qty' => $qty,
                'satuan' => $td['satuan_digunakan'] ?: 'pcs',
                'harga_jual' => $unitPrice,
                'diskon' => $diskon,
                'dpp' => $dpp,
                'pajak_persen' => (float)($td['pajak_persen'] ?? 0),
                'pajak_nominal' => $pajakNom,
                'pajak_mode' => $pajakMode,
                'subtotal' => $totalIncl,
                'is_bundle' => $isBundle,
                'bundle_components' => $isBundle ? ($bundleCompsByParent[$prodId] ?? []) : [],
            ];
        }

        $diskonTransaksi = (float)($first['diskon_transaksi'] ?? 0);
        $ongkir = (float)($first['biaya_ongkir'] ?? 0);
        if ((float)($first['dpp_total'] ?? 0) > 0) {
            $totalDpp = (float)$first['dpp_total'];
        }
        $sumRowTax = 0.0;
        $sumRowTotal = 0.0;
        foreach ($pRows as $pr) {
            $sumRowTax += (float)($pr['tax'] ?? 0);
            $sumRowTotal += (float)($pr['total'] ?? 0);
        }
        if ($sumRowTax > 0 && $totalPajak <= 0) {
            $totalPajak = $sumRowTax;
        }

        $grandTotal = max($totalInclPajak + $ongkir, $sumRowTotal + $ongkir);
        $sessionReceipt = (!empty($_SESSION['last_receipt']) && ($_SESSION['last_receipt']['receipt_number'] ?? '') === $nomorStruk)
            ? $_SESSION['last_receipt']
            : null;
        if ($sessionReceipt && isset($sessionReceipt['total'])) {
            $grandTotal = (float)$sessionReceipt['total'];
        }

        $payment = $sessionReceipt ? (float)($sessionReceipt['payment'] ?? 0) : (float)($first['uang_tunai'] ?? 0);
        $change = $sessionReceipt ? (float)($sessionReceipt['change'] ?? 0) : max(0.0, $payment - $grandTotal);
        if ($payment <= 0 && ($first['metode_pembayaran'] ?? 'cash') === 'cash') {
            $payment = $grandTotal;
            $change = 0.0;
        }

        return [
            'store' => [
                'nama' => $settings['nama_toko'] ?? 'Toko',
                'alamat' => $settings['alamat_toko'] ?? '',
                'telepon' => $settings['no_tlp_toko'] ?? '',
                'footer' => $settings['footer_struk'] ?? 'Terima Kasih Atas Kunjungannya',
                'logo_toko' => $settings['logo_toko'] ?? '',
            ],
            'nomor_struk' => $nomorStruk,
            'tanggal' => $first['tanggal_penjualan'] ?? date('Y-m-d H:i:s'),
            'kasir' => $first['nama_kasir'] ?? ($tdRows[0]['nama_kasir'] ?? ($_SESSION['username'] ?? 'Kasir')),
            'pelanggan' => $first['nama_pelanggan'] ?: 'Umum',
            'metode_pembayaran' => $first['metode_pembayaran'] ?? 'cash',
            'split_cash' => (float)($first['uang_tunai'] ?? 0),
            'split_non_tunai' => (float)($first['uang_non_tunai'] ?? 0),
            'split_method' => $first['metode_non_tunai'] ?? '',
            'items' => $items,
            'subtotal_gross' => round($subtotalGross, 2),
            'diskon_produk' => round($totalItemDiscount, 2),
            'diskon_transaksi' => round($diskonTransaksi, 2),
            'dpp_total' => round($totalDpp, 2),
            'pajak_total' => round($totalPajak, 2),
            'pajak_status' => $first['pajak_status_inklusif'] ?? ($hasInclusive ? 'inclusive' : ($hasExclusive ? 'exclusive' : 'none')),
            'pajak_summary' => $first['pajak_persen_summary'] ?? '',
            'ongkir' => round($ongkir, 2),
            'rounding_amount' => $sessionReceipt ? (float)($sessionReceipt['rounding_amount'] ?? 0) : 0.0,
            'grand_total' => round($grandTotal, 2),
            'payment' => round($payment, 2),
            'change' => round($change, 2),
            'status' => (string)($first['status'] ?? 'completed'),
            'cancelled_at' => (string)($first['cancelled_at'] ?? ''),
            'cancelled_by_name' => (string)($first['cancelled_by_name'] ?? ''),
            'cancel_reason' => (string)($first['cancel_reason'] ?? ''),
        ];
    }
}

if (!function_exists('escposNormalizeIndonesianText')) {
    function escposNormalizeIndonesianText($text) {
        $text = (string)$text;
        if ($text === '') {
            return '';
        }
        $replacements = [
            "\xC2\xA0" => ' ',
            "\xE2\x80\x98" => "'", "\xE2\x80\x99" => "'",
            "\xE2\x80\x9C" => '"', "\xE2\x80\x9D" => '"',
            "\xE2\x80\x93" => '-', "\xE2\x80\x94" => '-',
            "\xE2\x80\xA2" => '*', "\xC3\x97" => 'x',
        ];
        $text = strtr($text, $replacements);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($converted !== false && $converted !== '') {
                $text = $converted;
            }
        }
        // Strip remaining non-printable/high-bit bytes except newline and tab
        return preg_replace('/[^\x20-\x7E\n\t]/', '', $text);
    }
}

if (!function_exists('escposLinePair')) {
    function escposLinePair($left, $right, $width = 32) {
        $left = escposNormalizeIndonesianText($left);
        $right = escposNormalizeIndonesianText($right);
        $rLen = strlen($right);
        $maxLeft = max(1, $width - $rLen - 1);
        if (strlen($left) > $maxLeft) {
            $left = substr($left, 0, $maxLeft);
        }
        $spaces = max(1, $width - strlen($left) - $rLen);
        return $left . str_repeat(' ', $spaces) . $right . "\n";
    }
}

if (!function_exists('getEscPosColumnsForPaper')) {
    function getEscPosColumnsForPaper($paperWidthMm = 58) {
        $w = (int)$paperWidthMm;
        if ($w >= 80) {
            return 48;
        }
        if ($w >= 65) {
            return 38;
        }
        if ($w >= 58) {
            return 32;
        }
        if ($w >= 53) {
            return 30;
        }
        return 28;
    }
}

if (!function_exists('escposNormalizeDocText')) {
    function escposNormalizeDocText($text) {
        if (function_exists('escposNormalizeIndonesianText')) {
            return escposNormalizeIndonesianText($text);
        }
        $clean = trim((string)$text);
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', $clean);
        return $clean === null ? '' : $clean;
    }
}

if (!function_exists('escposWrapLines')) {
    function escposWrapLines($text, $cols) {
        $clean = escposNormalizeDocText($text);
        if ($clean === '') {
            return [''];
        }
        $wrapped = wordwrap($clean, max(8, (int)$cols), "\n", true);
        return explode("\n", $wrapped);
    }
}

if (!function_exists('escposDocPair')) {
    function escposDocPair($left, $right, $cols = 32) {
        if (function_exists('escposLinePair')) {
            return escposLinePair($left, $right, $cols);
        }
        $l = escposNormalizeDocText($left);
        $r = escposNormalizeDocText($right);
        $space = max(1, (int)$cols - strlen($l) - strlen($r));
        if (strlen($l) + strlen($r) + 1 > (int)$cols) {
            $maxLeft = max(4, (int)$cols - strlen($r) - 1);
            $l = substr($l, 0, $maxLeft);
            $space = 1;
        }
        return $l . str_repeat(' ', $space) . $r . "\n";
    }
}

if (!function_exists('escposFormatMoneyId')) {
    function escposFormatMoneyId($amount) {
        return 'Rp ' . number_format((float)$amount, 0, ',', '.');
    }
}

if (!function_exists('escposFormatQtyId')) {
    function escposFormatQtyId($qty) {
        $formatted = number_format((float)$qty, 3, ',', '.');
        $formatted = rtrim(rtrim($formatted, '0'), ',');
        return $formatted === '' ? '0' : $formatted;
    }
}

if (!function_exists('buildEscPosGenericReportBinary')) {
    function buildEscPosGenericReportBinary($docData, $settings, $paperWidthMm = 58, $copies = 1, $autoCut = true) {
        $cols = getEscPosColumnsForPaper($paperWidthMm);
        $sepDash = str_repeat('-', $cols) . "\n";
        $sepEq = str_repeat('=', $cols) . "\n";
        $copies = max(1, min(5, (int)$copies));

        $ESC = "\x1B";
        $GS = "\x1D";
        $INIT = $ESC . "@";
        $ALIGN_LEFT = $ESC . "a\x00";
        $ALIGN_CENTER = $ESC . "a\x01";
        $BOLD_ON = $ESC . "E\x01";
        $BOLD_OFF = $ESC . "E\x00";
        $CUT = $GS . "V\x42\x00";

        $storeNama = escposNormalizeDocText($settings['nama_toko'] ?? 'Toko');
        $storeAlamat = escposNormalizeDocText($settings['alamat_toko'] ?? '');
        $title = escposNormalizeDocText($docData['title'] ?? 'LAPORAN');
        $subtitle = escposNormalizeDocText($docData['subtitle'] ?? '');
        $meta = is_array($docData['meta'] ?? null) ? $docData['meta'] : [];
        $rows = is_array($docData['rows'] ?? null) ? $docData['rows'] : [];
        $totals = is_array($docData['totals'] ?? null) ? $docData['totals'] : [];
        $footer = escposNormalizeDocText($docData['footer'] ?? ('Dicetak: ' . date('d/m/Y H:i')));

        $single = '';
        $single .= $INIT;
        $logoPath = $docData['logo_toko'] ?? ($settings['logo_toko'] ?? '');
        if ($logoPath !== '' && function_exists('escposBuildLogoRasterCommand')) {
            $logoCmd = escposBuildLogoRasterCommand($logoPath, $paperWidthMm);
            if ($logoCmd !== '') {
                $single .= $ALIGN_CENTER . $logoCmd;
            }
        }
        $single .= $ALIGN_CENTER . $BOLD_ON . $storeNama . "\n" . $BOLD_OFF;
        if ($storeAlamat !== '') {
            foreach (escposWrapLines($storeAlamat, $cols) as $line) {
                $single .= $line . "\n";
            }
        }
        $single .= $sepEq;
        $single .= $BOLD_ON . $title . "\n" . $BOLD_OFF;
        if ($subtitle !== '') {
            foreach (escposWrapLines($subtitle, $cols) as $line) {
                $single .= $line . "\n";
            }
        }
        $single .= $ALIGN_LEFT . $sepDash;

        foreach ($meta as $m) {
            if (is_array($m) && isset($m['label'])) {
                $single .= escposDocPair($m['label'], $m['value'] ?? '', $cols);
            }
        }
        if (!empty($meta)) {
            $single .= $sepDash;
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                foreach (escposWrapLines((string)$row, $cols) as $line) {
                    $single .= $line . "\n";
                }
                continue;
            }
            $label = escposNormalizeDocText($row['label'] ?? ($row['name'] ?? ''));
            $detail = escposNormalizeDocText($row['detail'] ?? '');
            $value = escposNormalizeDocText($row['value'] ?? '');
            if ($label !== '' && $value !== '' && $detail === '') {
                $single .= escposDocPair($label, $value, $cols);
            } else {
                if ($label !== '') {
                    foreach (escposWrapLines($label, $cols) as $line) {
                        $single .= (!empty($row['bold']) ? $BOLD_ON : '') . $line . "\n" . (!empty($row['bold']) ? $BOLD_OFF : '');
                    }
                }
                if ($detail !== '' || $value !== '') {
                    $single .= escposDocPair($detail !== '' ? ('  ' . $detail) : '', $value, $cols);
                }
            }
        }

        if (!empty($totals)) {
            $single .= $sepDash;
            foreach ($totals as $t) {
                if (is_array($t)) {
                    $isBold = !empty($t['bold']);
                    $single .= ($isBold ? $BOLD_ON : '') . escposDocPair($t['label'] ?? '', $t['value'] ?? '', $cols) . ($isBold ? $BOLD_OFF : '');
                }
            }
        }

        $single .= $sepEq;
        $single .= $ALIGN_CENTER . $footer . "\n";
        $single .= $ALIGN_LEFT . "\n\n\n";
        if ($autoCut) {
            $single .= $CUT;
        }

        $out = '';
        for ($c = 0; $c < $copies; $c++) {
            $out .= $single;
        }
        return $out;
    }
}

if (!function_exists('buildEscPosPriceLabelBinary')) {
    function buildEscPosPriceLabelBinary($docData, $settings, $paperWidthMm = 58, $autoCut = true) {
        $cols = getEscPosColumnsForPaper($paperWidthMm);
        $ESC = "\x1B";
        $GS = "\x1D";
        $INIT = $ESC . "@";
        $ALIGN_LEFT = $ESC . "a\x00";
        $ALIGN_CENTER = $ESC . "a\x01";
        $BOLD_ON = $ESC . "E\x01";
        $BOLD_OFF = $ESC . "E\x00";
        $DOUBLE_ON = $GS . "!\x11";
        $DOUBLE_OFF = $GS . "!\x00";
        $CUT = $GS . "V\x42\x00";

        $items = is_array($docData['items'] ?? null) ? $docData['items'] : [];
        if (empty($items)) {
            return null;
        }

        $showStore = !empty($docData['show_store_name']);
        $storeName = escposNormalizeDocText($settings['nama_toko'] ?? 'Toko');
        $sepDash = str_repeat('-', $cols) . "\n";
        $out = $INIT;

        $totalPrinted = 0;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = escposNormalizeDocText($item['nama'] ?? 'Produk');
            $unit = escposNormalizeDocText($item['satuan'] ?? 'pcs');
            $price = (float)($item['harga'] ?? 0);
            $barcode = preg_replace('/[^A-Za-z0-9\-\.\_\/\+ ]/', '', (string)($item['barcode'] ?? ($item['kode'] ?? '')));
            $qty = max(1, min(200, (int)($item['qty'] ?? 1)));

            for ($i = 0; $i < $qty; $i++) {
                $totalPrinted++;
                if ($totalPrinted > 300) {
                    break 2;
                }
                $out .= $ALIGN_CENTER;
                if ($showStore && $storeName !== '') {
                    $out .= $storeName . "\n";
                }
                foreach (escposWrapLines($name, $cols) as $line) {
                    $out .= $BOLD_ON . $line . "\n" . $BOLD_OFF;
                }
                $priceText = escposFormatMoneyId($price) . ($unit !== '' ? (' / ' . $unit) : '');
                if (strlen($priceText) * 2 <= $cols) {
                    $out .= $DOUBLE_ON . $BOLD_ON . escposFormatMoneyId($price) . "\n" . $DOUBLE_OFF . $BOLD_OFF;
                    if ($unit !== '') {
                        $out .= 'per ' . $unit . "\n";
                    }
                } else {
                    $out .= $BOLD_ON . $priceText . "\n" . $BOLD_OFF;
                }

                if ($barcode !== '') {
                    $payload = '{B' . substr($barcode, 0, 24);
                    // GS H 2 (HRI below), GS h 52 (height), GS w 2 (width), GS k 73 n data (CODE128)
                    $out .= $GS . "H\x02";
                    $out .= $GS . "h\x34";
                    $out .= $GS . "w\x02";
                    $out .= $GS . "k\x49" . chr(strlen($payload)) . $payload . "\n";
                }

                $out .= $sepDash . "\n";
                if ($autoCut && !empty($docData['cut_per_label'])) {
                    $out .= $CUT;
                }
            }
        }

        if ($totalPrinted === 0) {
            return null;
        }
        $out .= $ALIGN_LEFT . "\n\n";
        if ($autoCut && empty($docData['cut_per_label'])) {
            $out .= $CUT;
        }
        return $out;
    }
}

if (!function_exists('buildEscPosDocumentBinary')) {
    function buildEscPosDocumentBinary($conn, $jobType, $docRef, $settings = [], $docData = [], $paperWidthMm = 58, $copies = 1, $autoCut = true) {
        $jobType = strtolower(trim((string)$jobType));
        $docRef = trim((string)$docRef);
        $docData = is_array($docData) ? $docData : [];

        if ($jobType === 'label') {
            return buildEscPosPriceLabelBinary($docData, $settings, $paperWidthMm, $autoCut);
        }

        if ($jobType === 'report') {
            return buildEscPosGenericReportBinary($docData, $settings, $paperWidthMm, $copies, $autoCut);
        }

        if ($jobType === 'purchase') {
            if ($docRef === '') {
                return null;
            }
            $hasCreatorCol = false;
            try {
                $chkCr = $conn->query("SHOW COLUMNS FROM pembelian LIKE 'dibuat_oleh'");
                $hasCreatorCol = ($chkCr && $chkCr->num_rows > 0);
            } catch (Throwable $e) {}
            $creatorSel = $hasCreatorCol ? ", COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama" : ", 'Pengguna tidak diketahui' AS pembuat_nama";
            $creatorJoin = $hasCreatorCol ? "LEFT JOIN pengguna u ON p.dibuat_oleh = u.id" : "";
            $escTid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
            $escSid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
            $scopeClause = ($escTid > 0 && $escSid > 0) ? " AND p.tenant_id = {$escTid} AND p.store_id = {$escSid}" : "";
            $stmt = $conn->prepare("SELECT p.nomor_pembelian, p.tanggal_pembelian, s.nama AS supplier_name, p.status_pembayaran, p.notes, p.status, p.cancelled_at, p.cancelled_by_name, p.cancel_reason{$creatorSel} FROM pembelian p LEFT JOIN pemasok s ON p.pemasok_id = s.id AND s.tenant_id = p.tenant_id AND s.store_id = p.store_id {$creatorJoin} WHERE p.nomor_pembelian = ?{$scopeClause} LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('s', $docRef);
            $stmt->execute();
            $hdr = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$hdr) {
                return null;
            }

            $itemsStmt = $conn->prepare("SELECT COALESCE(p.nama_produk, pr.nama) AS product_name, p.jumlah, COALESCE(p.jumlah_konversi, p.jumlah) AS jumlah_konversi, COALESCE(p.satuan_digunakan, '') AS satuan_digunakan, p.biaya, p.total_biaya FROM pembelian p LEFT JOIN produk pr ON p.produk_id = pr.id AND pr.tenant_id = p.tenant_id AND pr.store_id = p.store_id WHERE p.nomor_pembelian = ?{$scopeClause} ORDER BY p.id ASC");
            if (!$itemsStmt) {
                return null;
            }
            $itemsStmt->bind_param('s', $docRef);
            $itemsStmt->execute();
            $res = $itemsStmt->get_result();
            $rows = [];
            $grandTotal = 0.0;
            while ($r = $res->fetch_assoc()) {
                $qtyLabel = escposFormatQtyId($r['jumlah']) . ($r['satuan_digunakan'] !== '' ? (' ' . $r['satuan_digunakan']) : '');
                $rows[] = [
                    'label' => $r['product_name'] ?? 'Produk',
                    'detail' => $qtyLabel . ' x ' . escposFormatMoneyId($r['biaya'] ?? 0),
                    'value' => escposFormatMoneyId($r['total_biaya'] ?? 0)
                ];
                $grandTotal += (float)($r['total_biaya'] ?? 0);
            }
            $itemsStmt->close();

            $purchaseMeta = [
                ['label' => 'Tanggal', 'value' => date('d/m/Y H:i', strtotime($hdr['tanggal_pembelian']))],
                ['label' => 'Supplier', 'value' => $hdr['supplier_name'] ?? 'Umum'],
                ['label' => 'Dibuat Oleh', 'value' => trim((string)($hdr['pembuat_nama'] ?? '')) ?: 'Pengguna tidak diketahui'],
                ['label' => 'Status', 'value' => strtoupper((string)($hdr['status_pembayaran'] ?? 'paid'))]
            ];
            $isPurchaseCancelled = (strtolower(trim((string)($hdr['status'] ?? ''))) === 'cancelled');
            if ($isPurchaseCancelled) {
                $purchaseMeta[] = ['label' => 'KET', 'value' => 'TRANSAKSI DIBATALKAN'];
                $purchaseMeta[] = ['label' => 'Batal oleh', 'value' => trim((string)($hdr['cancelled_by_name'] ?? '')) ?: '-'];
                if (!empty($hdr['cancelled_at'])) {
                    $tsC = strtotime((string)$hdr['cancelled_at']);
                    $purchaseMeta[] = ['label' => 'Waktu Batal', 'value' => $tsC ? date('d/m/Y H:i', $tsC) : (string)$hdr['cancelled_at']];
                }
                if (!empty($hdr['cancel_reason'])) {
                    $purchaseMeta[] = ['label' => 'Alasan', 'value' => trim((string)$hdr['cancel_reason'])];
                }
            }

            return buildEscPosGenericReportBinary([
                'title' => $isPurchaseCancelled ? 'BUKTI PEMBELIAN (DIBATALKAN)' : 'BUKTI PEMBELIAN BARANG',
                'subtitle' => 'No SJ: ' . $hdr['nomor_pembelian'],
                'meta' => $purchaseMeta,
                'rows' => $rows,
                'totals' => [
                    ['label' => 'TOTAL PEMBELIAN', 'value' => escposFormatMoneyId($grandTotal), 'bold' => true]
                ],
                'footer' => !empty($hdr['notes']) ? ('Catatan: ' . $hdr['notes']) : ('Dicetak: ' . date('d/m/Y H:i'))
            ], $settings, $paperWidthMm, $copies, $autoCut);
        }

        if ($jobType === 'po') {
            if ($docRef === '') {
                return null;
            }
            $escTid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
            $escSid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
            $poScopeClause = ($escTid > 0 && $escSid > 0) ? " AND po.tenant_id = {$escTid} AND po.store_id = {$escSid}" : "";
            $stmt = $conn->prepare("SELECT po.*, s.nama AS supplier_name, COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama FROM po_barang po LEFT JOIN pemasok s ON po.supplier_id = s.id AND s.tenant_id = po.tenant_id AND s.store_id = po.store_id LEFT JOIN pengguna u ON po.dibuat_oleh = u.id WHERE (po.id = ? OR po.nomor_po = ?){$poScopeClause} LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $poIdInt = ctype_digit($docRef) ? (int)$docRef : 0;
            $stmt->bind_param('is', $poIdInt, $docRef);
            $stmt->execute();
            $po = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$po) {
                return null;
            }

            $detailStmt = $conn->prepare("SELECT pd.jumlah, pd.satuan, pd.harga_satuan, pd.subtotal, COALESCE(pd.nama_produk, pr.nama) AS nama_produk FROM po_barang_detail pd LEFT JOIN produk pr ON pd.produk_id = pr.id WHERE pd.po_id = ? ORDER BY pd.id ASC");
            $detailStmt->bind_param('i', $po['id']);
            $detailStmt->execute();
            $res = $detailStmt->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc()) {
                $rows[] = [
                    'label' => $r['nama_produk'] ?? 'Produk',
                    'detail' => escposFormatQtyId($r['jumlah']) . ' ' . ($r['satuan'] ?? '') . ' x ' . escposFormatMoneyId($r['harga_satuan'] ?? 0),
                    'value' => escposFormatMoneyId($r['subtotal'] ?? 0)
                ];
            }
            $detailStmt->close();

            return buildEscPosGenericReportBinary([
                'title' => 'PURCHASE ORDER (PO)',
                'subtitle' => 'No PO: ' . $po['nomor_po'],
                'meta' => [
                    ['label' => 'Tanggal', 'value' => date('d/m/Y', strtotime($po['tanggal_po']))],
                    ['label' => 'Supplier', 'value' => $po['supplier_name'] ?? '-'],
                    ['label' => 'Pembuat PO', 'value' => trim((string)($po['pembuat_nama'] ?? '')) ?: 'Pengguna tidak diketahui'],
                    ['label' => 'Status', 'value' => strtoupper((string)($po['status'] ?? 'Draft'))]
                ],
                'rows' => $rows,
                'totals' => [
                    ['label' => 'TOTAL PO', 'value' => escposFormatMoneyId($po['total_harga'] ?? 0), 'bold' => true]
                ],
                'footer' => !empty($po['keterangan']) ? ('Ket: ' . $po['keterangan']) : ('Dicetak: ' . date('d/m/Y H:i'))
            ], $settings, $paperWidthMm, $copies, $autoCut);
        }

        if ($jobType === 'delivery') {
            if ($docRef === '') {
                return null;
            }
            $stmt = $conn->prepare("SELECT pg.*, COALESCE(NULLIF(u.nama_pengguna, ''), 'Pengguna tidak diketahui') AS pembuat_nama FROM pengiriman_antar_toko pg LEFT JOIN pengguna u ON pg.dibuat_oleh = u.id WHERE pg.id = ? OR pg.nomor_pengiriman = ? LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $delivIdInt = ctype_digit($docRef) ? (int)$docRef : 0;
            $stmt->bind_param('is', $delivIdInt, $docRef);
            $stmt->execute();
            $deliv = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$deliv) {
                return null;
            }

            $detailStmt = $conn->prepare("SELECT pd.jumlah, pd.satuan, pd.harga_per_unit, pd.subtotal, COALESCE(pd.nama_produk, pr.nama) AS nama_produk FROM pengiriman_antar_toko_detail pd LEFT JOIN produk pr ON pd.produk_id = pr.id WHERE pd.pengiriman_id = ? ORDER BY pd.id ASC");
            $detailStmt->bind_param('i', $deliv['id']);
            $detailStmt->execute();
            $res = $detailStmt->get_result();
            $rows = [];
            $totalNominal = 0.0;
            while ($r = $res->fetch_assoc()) {
                $sub = (float)($r['subtotal'] ?? 0);
                $totalNominal += $sub;
                $rows[] = [
                    'label' => $r['nama_produk'] ?? 'Produk',
                    'detail' => escposFormatQtyId($r['jumlah']) . ' ' . ($r['satuan'] ?? '') . ' x ' . escposFormatMoneyId($r['harga_per_unit'] ?? 0),
                    'value' => escposFormatMoneyId($sub)
                ];
            }
            $detailStmt->close();

            $metodeHargaLabel = (trim((string)($deliv['metode_harga'] ?? 'harga_modal')) === 'harga_jual') ? 'Harga Jual' : 'Harga Modal';
            $ongkosKirimDeliv = max(0.0, (float)($deliv['ongkos_kirim'] ?? 0));
            $grandTotalDeliv = $totalNominal + $ongkosKirimDeliv;
            $delivTotals = [
                ['label' => 'Total Unit', 'value' => escposFormatQtyId($deliv['total_jumlah'] ?? 0)],
                ['label' => 'Total Barang', 'value' => escposFormatMoneyId($totalNominal)]
            ];
            if ($ongkosKirimDeliv > 0) {
                $delivTotals[] = ['label' => 'Ongkos Kirim', 'value' => escposFormatMoneyId($ongkosKirimDeliv)];
            }
            $delivTotals[] = ['label' => 'TOTAL PENGIRIMAN', 'value' => escposFormatMoneyId($grandTotalDeliv), 'bold' => true];

            return buildEscPosGenericReportBinary([
                'title' => 'PENGIRIMAN ANTAR TOKO',
                'subtitle' => 'No: ' . $deliv['nomor_pengiriman'],
                'meta' => [
                    ['label' => 'Tanggal', 'value' => date('d/m/Y', strtotime($deliv['tanggal_pengiriman']))],
                    ['label' => 'Asal', 'value' => $deliv['toko_asal'] ?? '-'],
                    ['label' => 'Tujuan', 'value' => $deliv['toko_tujuan'] ?? '-'],
                    ['label' => 'Metode Harga', 'value' => $metodeHargaLabel],
                    ['label' => 'Dibuat Oleh', 'value' => trim((string)($deliv['pembuat_nama'] ?? '')) ?: 'Pengguna tidak diketahui'],
                    ['label' => 'Status', 'value' => strtoupper((string)($deliv['status'] ?? 'Draft'))]
                ],
                'rows' => $rows,
                'totals' => $delivTotals,
                'footer' => !empty($deliv['keterangan']) ? ('Ket: ' . $deliv['keterangan']) : ('Dicetak: ' . date('d/m/Y H:i'))
            ], $settings, $paperWidthMm, $copies, $autoCut);
        }

        if ($jobType === 'shift') {
            $shiftIdInt = ctype_digit($docRef) ? (int)$docRef : 0;
            $stmt = $conn->prepare("SELECT * FROM shift_kasir WHERE id = ? OR shift_number = ? LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('is', $shiftIdInt, $docRef);
            $stmt->execute();
            $shift = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$shift) {
                return null;
            }

            return buildEscPosGenericReportBinary([
                'title' => 'LAPORAN SHIFT KASIR',
                'subtitle' => 'No: ' . $shift['shift_number'],
                'meta' => [
                    ['label' => 'Kasir', 'value' => $shift['nama_kasir'] ?? '-'],
                    ['label' => 'Buka', 'value' => date('d/m/Y H:i', strtotime($shift['waktu_buka']))],
                    ['label' => 'Tutup', 'value' => !empty($shift['waktu_tutup']) ? date('d/m/Y H:i', strtotime($shift['waktu_tutup'])) : '-'],
                    ['label' => 'Status', 'value' => strtoupper((string)($shift['status'] ?? ''))]
                ],
                'rows' => [
                    ['label' => 'Modal Awal Kas', 'value' => escposFormatMoneyId($shift['modal_awal'] ?? 0)],
                    ['label' => '+ Penjualan Tunai', 'value' => escposFormatMoneyId($shift['total_penjualan_tunai'] ?? 0)],
                    ['label' => '* Penjualan Transfer', 'value' => escposFormatMoneyId($shift['total_penjualan_transfer'] ?? 0)],
                    ['label' => '* Penjualan Piutang', 'value' => escposFormatMoneyId($shift['total_penjualan_piutang'] ?? 0)],
                    ['label' => '- Pengeluaran Tunai', 'value' => escposFormatMoneyId($shift['total_pengeluaran_tunai'] ?? 0)],
                    ['label' => '- Setoran Kas', 'value' => escposFormatMoneyId($shift['total_setoran_tunai'] ?? 0)]
                ],
                'totals' => [
                    ['label' => 'Kas Seharusnya', 'value' => escposFormatMoneyId($shift['kas_seharusnya'] ?? 0)],
                    ['label' => 'Kas Aktual', 'value' => escposFormatMoneyId($shift['kas_aktual'] ?? 0)],
                    ['label' => 'SELISIH', 'value' => escposFormatMoneyId($shift['selisih'] ?? 0), 'bold' => true]
                ]
            ], $settings, $paperWidthMm, $copies, $autoCut);
        }

        if ($jobType === 'setoran') {
            $setIdInt = ctype_digit($docRef) ? (int)$docRef : 0;
            $stmt = $conn->prepare("SELECT s.*, sk.shift_number FROM setoran_kas s LEFT JOIN shift_kasir sk ON s.shift_id = sk.id WHERE s.id = ? OR s.nomor_setoran = ? LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('is', $setIdInt, $docRef);
            $stmt->execute();
            $setoran = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$setoran) {
                return null;
            }

            return buildEscPosGenericReportBinary([
                'title' => 'BUKTI SETORAN KAS',
                'subtitle' => 'No: ' . $setoran['nomor_setoran'],
                'meta' => [
                    ['label' => 'Waktu', 'value' => date('d/m/Y H:i', strtotime($setoran['tanggal_jam']))],
                    ['label' => 'Kasir', 'value' => $setoran['nama_kasir'] ?? '-'],
                    ['label' => 'Shift', 'value' => $setoran['shift_number'] ?? '-'],
                    ['label' => 'Metode', 'value' => strtoupper((string)($setoran['metode_setoran'] ?? ''))],
                    ['label' => 'Status', 'value' => strtoupper((string)($setoran['status'] ?? ''))]
                ],
                'rows' => [],
                'totals' => [
                    ['label' => 'NOMINAL SETORAN', 'value' => escposFormatMoneyId($setoran['nominal'] ?? 0), 'bold' => true]
                ],
                'footer' => !empty($setoran['keterangan']) ? ('Ket: ' . $setoran['keterangan']) : ('Dicetak: ' . date('d/m/Y H:i'))
            ], $settings, $paperWidthMm, $copies, $autoCut);
        }

        if ($jobType === 'piutang') {
            $pIdInt = ctype_digit($docRef) ? (int)$docRef : 0;
            $stmt = $conn->prepare("SELECT p.*, pel.nama AS nama_pelanggan FROM piutang p LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id WHERE p.id = ? OR p.nomor_faktur = ? LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('is', $pIdInt, $docRef);
            $stmt->execute();
            $piu = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$piu) {
                return null;
            }

            $payStmt = $conn->prepare("SELECT tanggal_pembayaran, jumlah_pembayaran, metode_pembayaran FROM pembayaran_piutang WHERE piutang_id = ? ORDER BY tanggal_pembayaran DESC LIMIT 10");
            $payRows = [];
            if ($payStmt) {
                $payStmt->bind_param('i', $piu['id']);
                $payStmt->execute();
                $res = $payStmt->get_result();
                while ($pr = $res->fetch_assoc()) {
                    $payRows[] = [
                        'label' => date('d/m/Y', strtotime($pr['tanggal_pembayaran'])) . ' (' . strtoupper((string)($pr['metode_pembayaran'] ?? 'cash')) . ')',
                        'value' => escposFormatMoneyId($pr['jumlah_pembayaran'] ?? 0)
                    ];
                }
                $payStmt->close();
            }

            return buildEscPosGenericReportBinary([
                'title' => 'KARTU PIUTANG PELANGGAN',
                'subtitle' => 'Faktur: ' . $piu['nomor_faktur'],
                'meta' => [
                    ['label' => 'Pelanggan', 'value' => $piu['nama_pelanggan'] ?? '-'],
                    ['label' => 'Status', 'value' => strtoupper((string)($piu['status'] ?? ''))],
                    ['label' => 'Jatuh Tempo', 'value' => !empty($piu['tanggal_jatuh_tempo']) ? date('d/m/Y', strtotime($piu['tanggal_jatuh_tempo'])) : '-']
                ],
                'rows' => $payRows,
                'totals' => [
                    ['label' => 'Total Piutang', 'value' => escposFormatMoneyId($piu['total_jumlah'] ?? 0)],
                    ['label' => 'Sudah Dibayar', 'value' => escposFormatMoneyId($piu['jumlah_dibayar'] ?? 0)],
                    ['label' => 'SISA PIUTANG', 'value' => escposFormatMoneyId($piu['sisa_jumlah'] ?? 0), 'bold' => true]
                ]
            ], $settings, $paperWidthMm, $copies, $autoCut);
        }

        if ($jobType === 'retur') {
            if (!empty($docData['title']) || !empty($docData['rows'])) {
                return buildEscPosGenericReportBinary($docData, $settings, $paperWidthMm, $copies, $autoCut);
            }
            $rIdInt = ctype_digit($docRef) ? (int)$docRef : 0;
            if ($rIdInt > 0) {
                $table = (!empty($docData['retur_kind']) && $docData['retur_kind'] === 'pembelian') ? 'retur_pembelian' : 'retur_penjualan';
                $stmt = $conn->prepare("SELECT * FROM {$table} WHERE id = ? LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param('i', $rIdInt);
                    $stmt->execute();
                    $ret = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($ret) {
                        return buildEscPosGenericReportBinary([
                            'title' => $table === 'retur_pembelian' ? 'BUKTI RETUR PEMBELIAN' : 'BUKTI RETUR PENJUALAN',
                            'subtitle' => 'ID Retur #' . $ret['id'],
                            'meta' => [
                                ['label' => 'Tanggal', 'value' => date('d/m/Y H:i', strtotime($ret['tanggal_retur'] ?? 'now'))],
                                ['label' => 'Status', 'value' => strtoupper((string)($ret['status'] ?? ''))],
                                ['label' => 'Alasan', 'value' => $ret['alasan_retur'] ?? '-']
                            ],
                            'rows' => [
                                ['label' => $ret['nama_produk'] ?? 'Produk', 'detail' => 'Qty: ' . escposFormatQtyId($ret['jumlah'] ?? 0), 'value' => escposFormatMoneyId($ret['total_retur'] ?? 0)]
                            ],
                            'totals' => [
                                ['label' => 'TOTAL RETUR', 'value' => escposFormatMoneyId($ret['total_retur'] ?? 0), 'bold' => true]
                            ]
                        ], $settings, $paperWidthMm, $copies, $autoCut);
                    }
                }
            }
            return null;
        }

        return null;
    }
}

if (!function_exists('escposBuildLogoRasterCommand')) {
    function escposBuildLogoRasterCommand($logoPath, $paperWidthMm = 58) {
        if (empty($logoPath) || !function_exists('imagecreatefromstring')) {
            return '';
        }
        $normalized = ltrim(str_replace('\\', '/', (string)$logoPath), '/');
        if (strpos($normalized, 'pos/') === 0) {
            $normalized = substr($normalized, 4);
        }
        $serverFile = dirname(__DIR__) . '/' . $normalized;
        if (!file_exists($serverFile) || !is_readable($serverFile)) {
            return '';
        }
        $ext = strtolower(pathinfo($serverFile, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            return '';
        }
        $raw = @file_get_contents($serverFile);
        if ($raw === false) {
            return '';
        }
        $srcImg = @imagecreatefromstring($raw);
        if (!$srcImg) {
            return '';
        }

        $origW = imagesx($srcImg);
        $origH = imagesy($srcImg);
        if ($origW <= 0 || $origH <= 0) {
            imagedestroy($srcImg);
            return '';
        }

        // Lebar cetak thermal: 58mm ~384 dots (pakai max 200px agar proporsional), 80mm ~576 dots (max 300px)
        $maxW = ((int)$paperWidthMm >= 75) ? 280 : 192;
        $maxH = 110;
        $scale = min($maxW / $origW, $maxH / $origH, 1.0);
        $targetW = max(8, (int)round($origW * $scale));
        $targetH = max(8, (int)round($origH * $scale));
        // Bulatkan lebar ke kelipatan 8 bit
        $targetW = (int)(ceil($targetW / 8) * 8);

        $canvas = imagecreatetruecolor($targetW, $targetH);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $srcImg, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
        imagedestroy($srcImg);

        $bytesPerRow = (int)($targetW / 8);
        $xL = $bytesPerRow & 0xFF;
        $xH = ($bytesPerRow >> 8) & 0xFF;
        $yL = $targetH & 0xFF;
        $yH = ($targetH >> 8) & 0xFF;

        $cmd = "\x1D\x76\x30\x00" . chr($xL) . chr($xH) . chr($yL) . chr($yH);
        for ($y = 0; $y < $targetH; $y++) {
            for ($bx = 0; $bx < $bytesPerRow; $bx++) {
                $byte = 0;
                for ($bit = 0; $bit < 8; $bit++) {
                    $x = ($bx * 8) + $bit;
                    $rgb = imagecolorat($canvas, $x, $y);
                    $r = ($rgb >> 16) & 0xFF;
                    $g = ($rgb >> 8) & 0xFF;
                    $b = $rgb & 0xFF;
                    $lum = (0.299 * $r) + (0.587 * $g) + (0.114 * $b);
                    if ($lum < 165) {
                        $byte |= (1 << (7 - $bit));
                    }
                }
                $cmd .= chr($byte);
            }
        }
        imagedestroy($canvas);
        return $cmd . "\n";
    }
}

if (!function_exists('buildEscPosReceiptBinary')) {
    function buildEscPosReceiptBinary($receiptData, $paperWidthMm = 58, $copies = 1, $autoCut = true) {
        $cols = getEscPosColumnsForPaper($paperWidthMm);
        $sep = str_repeat('-', $cols) . "\n";
        $copies = max(1, min(5, (int)$copies));

        $ESC = "\x1B";
        $GS = "\x1D";
        $init = $ESC . "@";
        $alignCenter = $ESC . "a\x01";
        $alignLeft = $ESC . "a\x00";
        $boldOn = $ESC . "E\x01";
        $boldOff = $ESC . "E\x00";
        $cut = $GS . "V\x00";

        $single = $init;
        $logoCmd = escposBuildLogoRasterCommand($receiptData['store']['logo_toko'] ?? '', $paperWidthMm);
        if ($logoCmd !== '') {
            $single .= $alignCenter . $logoCmd;
        }
        $single .= $alignCenter . $boldOn . strtoupper(escposNormalizeIndonesianText($receiptData['store']['nama'])) . "\n" . $boldOff;
        if (!empty($receiptData['store']['alamat'])) {
            $single .= wordwrap(escposNormalizeIndonesianText($receiptData['store']['alamat']), $cols, "\n", true) . "\n";
        }
        if (!empty($receiptData['store']['telepon'])) {
            $single .= "Telp: " . escposNormalizeIndonesianText($receiptData['store']['telepon']) . "\n";
        }
        $single .= $sep . $alignLeft;
        $single .= "No   : " . escposNormalizeIndonesianText($receiptData['nomor_struk']) . "\n";
        $single .= "Tgl  : " . date('d/m/Y H:i', strtotime($receiptData['tanggal'])) . "\n";
        $single .= "Kasir: " . escposNormalizeIndonesianText($receiptData['kasir']) . "\n";
        $single .= "Plg  : " . escposNormalizeIndonesianText($receiptData['pelanggan']) . "\n";
        if (strtolower(trim((string)($receiptData['status'] ?? ''))) === 'cancelled') {
            $single .= $sep . $alignCenter . $boldOn . "STATUS: TRANSAKSI DIBATALKAN\n" . $boldOff . $alignLeft;
            $cBy = trim((string)($receiptData['cancelled_by_name'] ?? ''));
            $single .= "Batal: " . escposNormalizeIndonesianText($cBy !== '' ? $cBy : '-') . "\n";
            if (!empty($receiptData['cancelled_at'])) {
                $tsC = strtotime((string)$receiptData['cancelled_at']);
                $single .= "Waktu: " . ($tsC ? date('d/m/Y H:i', $tsC) : (string)$receiptData['cancelled_at']) . "\n";
            }
            $cReason = trim((string)($receiptData['cancel_reason'] ?? ''));
            if ($cReason !== '') {
                $single .= wordwrap("Alasan: " . escposNormalizeIndonesianText($cReason), $cols, "\n", true) . "\n";
            }
        }
        $single .= $sep;

        foreach ($receiptData['items'] as $it) {
            $title = $it['is_bundle'] ? ('[PAKET] ' . $it['nama_produk']) : $it['nama_produk'];
            $single .= $boldOn . wordwrap(escposNormalizeIndonesianText($title), $cols, "\n", true) . "\n" . $boldOff;
            $left = $it['qty'] . ' ' . escposNormalizeIndonesianText($it['satuan']) . ' x ' . number_format($it['harga_jual'], 0, ',', '.');
            $right = 'Rp ' . number_format($it['subtotal'], 0, ',', '.');
            $single .= escposLinePair($left, $right, $cols);
            if ($it['diskon'] > 0) {
                $single .= escposLinePair('  Diskon item', '-Rp ' . number_format($it['diskon'], 0, ',', '.'), $cols);
            }
            if (!empty($it['bundle_components'])) {
                foreach ($it['bundle_components'] as $bc) {
                    $cLine = '  - ' . escposNormalizeIndonesianText($bc['component_nama']) . ' x' . rtrim(rtrim(number_format((float)$bc['quantity_per_bundle'] * $it['qty'], 2, '.', ''), '0'), '.') . ' ' . escposNormalizeIndonesianText($bc['satuan_digunakan']);
                    $single .= substr($cLine, 0, $cols) . "\n";
                }
            }
        }

        $single .= $sep;
        $single .= escposLinePair('Subtotal', 'Rp ' . number_format($receiptData['subtotal_gross'], 0, ',', '.'), $cols);
        if ($receiptData['diskon_produk'] > 0) {
            $single .= escposLinePair('Diskon Item', '-Rp ' . number_format($receiptData['diskon_produk'], 0, ',', '.'), $cols);
        }
        if ($receiptData['diskon_transaksi'] > 0) {
            $single .= escposLinePair('Diskon Trx', '-Rp ' . number_format($receiptData['diskon_transaksi'], 0, ',', '.'), $cols);
        }
        if ($receiptData['pajak_total'] > 0 || $receiptData['pajak_status'] !== 'none') {
            $single .= escposLinePair('DPP', 'Rp ' . number_format($receiptData['dpp_total'], 0, ',', '.'), $cols);
            $taxLbl = 'Pajak' . ($receiptData['pajak_summary'] ? ' (' . $receiptData['pajak_summary'] . ')' : '');
            $single .= escposLinePair($taxLbl, 'Rp ' . number_format($receiptData['pajak_total'], 0, ',', '.'), $cols);
        }
        if ($receiptData['ongkir'] > 0) {
            $single .= escposLinePair('Ongkir', 'Rp ' . number_format($receiptData['ongkir'], 0, ',', '.'), $cols);
        }
        if (!empty($receiptData['rounding_amount']) && abs((float)$receiptData['rounding_amount']) > 0.01) {
            $rnd = (float)$receiptData['rounding_amount'];
            $single .= escposLinePair('Pembulatan', ($rnd >= 0 ? '+' : '-') . 'Rp ' . number_format(abs($rnd), 0, ',', '.'), $cols);
        }
        $single .= $boldOn . escposLinePair('TOTAL', 'Rp ' . number_format($receiptData['grand_total'], 0, ',', '.'), $cols) . $boldOff;
        $single .= escposLinePair('Metode', strtoupper(escposNormalizeIndonesianText($receiptData['metode_pembayaran'])), $cols);
        if (!empty($receiptData['split_cash']) && !empty($receiptData['split_non_tunai'])) {
            $single .= escposLinePair('Bayar Tunai', 'Rp ' . number_format($receiptData['split_cash'], 0, ',', '.'), $cols);
            $nmLbl = !empty($receiptData['split_method']) ? strtoupper(escposNormalizeIndonesianText($receiptData['split_method'])) : 'Non-Tunai';
            $single .= escposLinePair('Bayar ' . $nmLbl, 'Rp ' . number_format($receiptData['split_non_tunai'], 0, ',', '.'), $cols);
        }
        if ($receiptData['payment'] > 0) {
            $single .= escposLinePair('Bayar', 'Rp ' . number_format($receiptData['payment'], 0, ',', '.'), $cols);
            $single .= escposLinePair('Kembali', 'Rp ' . number_format($receiptData['change'], 0, ',', '.'), $cols);
        }
        $single .= $sep . $alignCenter;
        $single .= wordwrap(escposNormalizeIndonesianText($receiptData['store']['footer']), $cols, "\n", true) . "\n";
        $single .= "\n\n\n";
        if ($autoCut) {
            $single .= $cut;
        }

        return str_repeat($single, $copies);
    }
}

if (!function_exists('buildEscPosTestBinary')) {
    function buildEscPosTestBinary($storeNama, $printerName, $paperWidthMm = 58, $autoCut = true) {
        $cols = getEscPosColumnsForPaper($paperWidthMm);
        $sep = str_repeat('=', $cols) . "\n";
        $ESC = "\x1B";
        $GS = "\x1D";
        $out = $ESC . "@" . $ESC . "a\x01" . $ESC . "E\x01";
        $out .= strtoupper(escposNormalizeIndonesianText($storeNama)) . "\n" . $ESC . "E\x00";
        $out .= "TES CETAK PRINTER THERMAL\n";
        $out .= $sep . $ESC . "a\x00";
        $out .= "Printer : " . escposNormalizeIndonesianText($printerName) . "\n";
        $out .= "Kertas  : " . $paperWidthMm . " mm\n";
        $out .= "Waktu   : " . date('d/m/Y H:i:s') . "\n";
        $out .= $sep . $ESC . "a\x01";
        $out .= "Silent Print Siap Digunakan!\n\n\n\n";
        if ($autoCut) {
            $out .= $GS . "V\x00";
        }
        return $out;
    }
}
