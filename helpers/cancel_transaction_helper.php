<?php
/**
 * Shared helpers for Admin-only transaction cancellation and safe schema guards.
 */

if (!function_exists('ensureCancelTransactionSchema')) {
    function ensureCancelTransactionSchema($conn) {
        if (!empty($_SESSION['__cancel_tx_schema_ok'])) {
            return;
        }
        try {
            $conn->query("CREATE TABLE IF NOT EXISTS transaction_cancellations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                transaction_type VARCHAR(30) NOT NULL,
                document_ref VARCHAR(80) NOT NULL,
                total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                cancel_reason TEXT NOT NULL,
                cancelled_by INT NOT NULL,
                cancelled_by_name VARCHAR(100) NOT NULL,
                cancelled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                reversal_summary TEXT NULL,
                KEY idx_cancel_type_ref (transaction_type, document_ref),
                KEY idx_cancel_at (cancelled_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $specs = [
                'penjualan' => [
                    'status' => "VARCHAR(20) NOT NULL DEFAULT 'completed'",
                    'cancelled_at' => "DATETIME NULL",
                    'cancelled_by' => "INT NULL",
                    'cancelled_by_name' => "VARCHAR(100) NULL",
                    'cancel_reason' => "TEXT NULL"
                ],
                'pembelian' => [
                    'status' => "VARCHAR(20) NOT NULL DEFAULT 'completed'",
                    'cancelled_at' => "DATETIME NULL",
                    'cancelled_by' => "INT NULL",
                    'cancelled_by_name' => "VARCHAR(100) NULL",
                    'cancel_reason' => "TEXT NULL"
                ],
                'po_barang' => [
                    'cancelled_at' => "DATETIME NULL",
                    'cancelled_by' => "INT NULL",
                    'cancelled_by_name' => "VARCHAR(100) NULL",
                    'cancel_reason' => "TEXT NULL"
                ],
                'pengiriman_antar_toko' => [
                    'cancelled_at' => "DATETIME NULL",
                    'cancelled_by' => "INT NULL",
                    'cancelled_by_name' => "VARCHAR(100) NULL",
                    'cancel_reason' => "TEXT NULL"
                ]
            ];

            foreach ($specs as $tbl => $cols) {
                foreach ($cols as $c => $def) {
                    $chk = $conn->query("SHOW COLUMNS FROM `{$tbl}` LIKE '{$c}'");
                    if (!$chk || $chk->num_rows === 0) {
                        $conn->query("ALTER TABLE `{$tbl}` ADD COLUMN `{$c}` {$def}");
                    }
                }
            }

            foreach (['penjualan' => 'idx_penjualan_status', 'pembelian' => 'idx_pembelian_status'] as $tbl => $idx) {
                $ix = $conn->query("SHOW INDEX FROM `{$tbl}` WHERE Key_name = '{$idx}'");
                if (!$ix || $ix->num_rows === 0) {
                    $conn->query("ALTER TABLE `{$tbl}` ADD INDEX `{$idx}` (`status`)");
                }
            }

            $pSt = $conn->query("SHOW COLUMNS FROM piutang LIKE 'status'");
            if ($pSt && ($pRow = $pSt->fetch_assoc())) {
                if (strpos((string)($pRow['Type'] ?? ''), "'cancelled'") === false) {
                    $conn->query("ALTER TABLE piutang MODIFY COLUMN status ENUM('unpaid','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid'");
                }
            }

            $_SESSION['__cancel_tx_schema_ok'] = true;
        } catch (Throwable $e) {
            // Do not crash page load if DB user lacks DDL privileges
        }
    }
}

if (!function_exists('verifyAdminForCancellation')) {
    function verifyAdminForCancellation($conn) {
        if (empty($_SESSION['loggedin'])) {
            return ['ok' => false, 'code' => 401, 'message' => 'Sesi berakhir. Silakan login kembali.'];
        }
        $userId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? $_SESSION['pengguna_id'] ?? 0);
        $username = trim((string)($_SESSION['username'] ?? ''));

        $stmt = null;
        if ($userId > 0) {
            $stmt = $conn->prepare("SELECT id, nama_pengguna, nama_pengguna AS display_name, peran FROM pengguna WHERE id = ? LIMIT 1");
            if ($stmt) $stmt->bind_param('i', $userId);
        } elseif ($username !== '') {
            $stmt = $conn->prepare("SELECT id, nama_pengguna, nama_pengguna AS display_name, peran FROM pengguna WHERE nama_pengguna = ? LIMIT 1");
            if ($stmt) $stmt->bind_param('s', $username);
        }
        if (!$stmt) {
            return ['ok' => false, 'code' => 500, 'message' => 'Gagal memverifikasi hak akses pengguna.'];
        }
        $stmt->execute();
        $uRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$uRow || strtolower(trim((string)($uRow['peran'] ?? ''))) !== 'admin') {
            return ['ok' => false, 'code' => 403, 'message' => 'Akses ditolak: hanya Admin yang diizinkan membatalkan transaksi.'];
        }
        return [
            'ok' => true,
            'user_id' => (int)$uRow['id'],
            'username' => (string)$uRow['nama_pengguna'],
            'display_name' => (string)($uRow['display_name'] ?: $uRow['nama_pengguna'])
        ];
    }
}

if (!function_exists('recordTransactionCancellation')) {
    function recordTransactionCancellation($conn, $txType, $docRef, $totalAmount, $reason, $adminId, $adminName, $reversalSummary = '') {
        require_once __DIR__ . '/tenant_helper.php';
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) {
            error_log("recordTransactionCancellation skipped: invalid tenant/store context");
            return;
        }
        $stmt = $conn->prepare("INSERT INTO transaction_cancellations (tenant_id, store_id, transaction_type, document_ref, total_amount, cancel_reason, cancelled_by, cancelled_by_name, cancelled_at, reversal_summary) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)");
        if ($stmt) {
            $stmt->bind_param('iissdsiss', $tenantId, $storeId, $txType, $docRef, $totalAmount, $reason, $adminId, $adminName, $reversalSummary);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('renderReceiptCancellationBannerHtml')) {
    function renderReceiptCancellationBannerHtml($docRef, $status, $cancelledByName = '', $cancelledAt = '', $cancelReason = '') {
        if (strtolower(trim((string)$status)) !== 'cancelled') {
            return '';
        }
        $refEsc = htmlspecialchars((string)$docRef);
        $byEsc = htmlspecialchars(trim((string)$cancelledByName) !== '' ? (string)$cancelledByName : '-');
        $atFormatted = '-';
        if (!empty($cancelledAt)) {
            $ts = strtotime((string)$cancelledAt);
            $atFormatted = $ts ? date('d/m/Y H:i:s', $ts) : htmlspecialchars((string)$cancelledAt);
        }
        $reasonTrim = trim((string)$cancelReason);
        $reasonHtml = $reasonTrim !== ''
            ? '<div><strong>Alasan:</strong> ' . htmlspecialchars($reasonTrim) . '</div>'
            : '';

        return '<div class="receipt-cancelled-banner" style="border: 2px solid #dc2626; background: #fef2f2; color: #991b1b; padding: 6px 8px; margin: 6px 0; border-radius: 4px; text-align: left; font-size: 11px; line-height: 1.35;">'
            . '<div style="text-align: center; font-weight: 800; font-size: 12.5px; letter-spacing: 0.5px; color: #dc2626; margin-bottom: 3px;">STATUS: TRANSAKSI DIBATALKAN</div>'
            . ($refEsc !== '' ? '<div><strong>No. Transaksi:</strong> ' . $refEsc . '</div>' : '')
            . '<div><strong>Dibatalkan oleh:</strong> ' . $byEsc . '</div>'
            . '<div><strong>Waktu Batal:</strong> ' . $atFormatted . '</div>'
            . $reasonHtml
            . '</div>';
    }
}
