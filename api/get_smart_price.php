<?php
/**
 * Smart Pricing API Endpoint
 * Memberikan informasi harga pintar secara real-time untuk halaman kasir dan pengujian
 */

session_start();
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/pricing_engine.php';
require_once dirname(__DIR__) . '/helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'single';

try {
    switch ($action) {
        case 'single':
            $productId = intval($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
            $qty = floatval($_GET['quantity'] ?? $_POST['quantity'] ?? 1);
            $customerId = isset($_GET['customer_id']) ? intval($_GET['customer_id']) : (isset($_POST['customer_id']) ? intval($_POST['customer_id']) : null);
            $customerName = isset($_GET['customer_name']) ? trim($_GET['customer_name']) : (isset($_POST['customer_name']) ? trim($_POST['customer_name']) : null);
            $levelId = isset($_GET['level_id']) ? intval($_GET['level_id']) : (isset($_POST['level_id']) ? intval($_POST['level_id']) : null);
            $satuanId = isset($_GET['satuan_id']) ? intval($_GET['satuan_id']) : (isset($_POST['satuan_id']) ? intval($_POST['satuan_id']) : null);
            $satuanName = isset($_GET['satuan_name']) ? trim($_GET['satuan_name']) : (isset($_POST['satuan_name']) ? trim($_POST['satuan_name']) : null);

            if ($productId <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID Produk tidak valid']);
                exit;
            }

            $result = calculateSmartPrice($conn, $productId, $qty, [
                'customer_id' => $customerId,
                'customer_name' => $customerName,
                'level_id' => $levelId,
                'satuan_id' => $satuanId,
                'satuan_name' => $satuanName
            ]);

            echo json_encode($result);
            break;

        case 'cart':
            $rawItems = $_POST['items'] ?? $_GET['items'] ?? '[]';
            $cartItems = is_array($rawItems) ? $rawItems : json_decode($rawItems, true);
            if (!is_array($cartItems)) {
                $cartItems = [];
            }

            $customerId = isset($_POST['customer_id']) ? intval($_POST['customer_id']) : (isset($_GET['customer_id']) ? intval($_GET['customer_id']) : null);
            $customerName = isset($_POST['customer_name']) ? trim($_POST['customer_name']) : (isset($_GET['customer_name']) ? trim($_GET['customer_name']) : null);

            $result = calculateCartSmartPrices($conn, $cartItems, $customerId, $customerName, true);
            echo json_encode(array_merge(['success' => true], $result));
            break;

        case 'levels':
            $res = $conn->query("SELECT id, kode, nama, deskripsi, urutan, is_default_umum, is_default_baru, is_active FROM level_pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1 ORDER BY urutan ASC, nama ASC");
            $levels = [];
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $levels[] = $row;
                }
            }
            echo json_encode(['success' => true, 'levels' => $levels]);
            break;

        case 'product_tiers':
            $productId = intval($_GET['product_id'] ?? 0);
            if ($productId <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID Produk tidak valid']);
                exit;
            }

            $stmt = $conn->prepare("
                SELECT hb.*, lp.nama as nama_level, lp.kode as kode_level, s.nama_satuan
                FROM harga_bertingkat hb
                JOIN level_pelanggan lp ON hb.level_id = lp.id AND lp.tenant_id = hb.tenant_id AND lp.store_id = hb.store_id
                LEFT JOIN satuan s ON hb.satuan_id = s.id AND s.tenant_id = hb.tenant_id AND s.store_id = hb.store_id
                WHERE hb.produk_id = ? AND hb.tenant_id = ? AND hb.store_id = ?
                ORDER BY lp.urutan ASC, hb.min_qty ASC
            ");
            $stmt->bind_param("iii", $productId, $tenantId, $storeId);
            $stmt->execute();
            $res = $stmt->get_result();
            $tiers = [];
            while ($row = $res->fetch_assoc()) {
                $tiers[] = $row;
            }
            $stmt->close();

            echo json_encode(['success' => true, 'tiers' => $tiers]);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Action tidak dikenali']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
