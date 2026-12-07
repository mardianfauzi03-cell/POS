<?php
/**
 * Receipt Formatter Helper
 * Fetches normalized receipt data (including tax DPP/PPN and bundle compositions)
 * and builds ESC/POS raw byte payloads for 58mm / 80mm thermal silent printing.
 */

require_once __DIR__ . '/feature_migration_helper.php';
require_once __DIR__ . '/bundle_helper.php';
require_once __DIR__ . '/tax_helper.php';

if (!function_exists('getStructuredReceiptData')) {
    function getStructuredReceiptData($conn, $nomorStruk) {
        ensureTaxBundlePrintSchema($conn);
        $nomorStruk = trim((string)$nomorStruk);
        if ($nomorStruk === '' || !$conn) {
            return null;
        }

        $settings = $conn->query("SELECT * FROM pengaturan WHERE id = 1 LIMIT 1")->fetch_assoc() ?: [];

        $pStmt = $conn->prepare("
            SELECT p.*, u.nama_pengguna AS nama_kasir
            FROM penjualan p
            LEFT JOIN pengguna u ON u.id = p.kasir_id
            WHERE p.nomor_struk = ?
            ORDER BY p.id ASC
        ");
        $pStmt->bind_param('s', $nomorStruk);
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
            LEFT JOIN produk pr ON pr.id = td.produk_id
            WHERE td.nomor_struk = ?
            ORDER BY td.id ASC
        ");
        $tdStmt->bind_param('s', $nomorStruk);
        $tdStmt->execute();
        $tdRows = $tdStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $tdStmt->close();

        // Bundle components breakdown mapped by bundle_product_id
        $bundleCompsByParent = [];
        $bcStmt = $conn->prepare("
            SELECT bsd.*, cp.nama AS component_nama
            FROM bundle_sales_detail bsd
            JOIN produk cp ON cp.id = bsd.component_product_id
            WHERE bsd.nomor_struk = ?
            ORDER BY bsd.id ASC
        ");
        if ($bcStmt) {
            $bcStmt->bind_param('s', $nomorStruk);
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
                'nama' => $settings['nama_toko'] ?? 'POS Toko Beras',
                'alamat' => $settings['alamat_toko'] ?? '',
                'telepon' => $settings['no_tlp_toko'] ?? '',
                'footer' => $settings['footer_struk'] ?? 'Terima Kasih Atas Kunjungannya',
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

if (!function_exists('buildEscPosReceiptBinary')) {
    function buildEscPosReceiptBinary($receiptData, $paperWidthMm = 58, $copies = 1, $autoCut = true) {
        $cols = ((int)$paperWidthMm >= 80) ? 48 : (((int)$paperWidthMm >= 65) ? 38 : 32);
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
        $cols = ((int)$paperWidthMm >= 80) ? 48 : (((int)$paperWidthMm >= 65) ? 38 : 32);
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
