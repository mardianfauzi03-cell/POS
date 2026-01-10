<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: login.php");
    exit;
}
include 'db.php';

header('Content-Type: application/json');

$start_date = $_GET['start_date'];
$end_date = $_GET['end_date'];

$sql = "SELECT s.id, s.total, s.sale_date, s.customer_name, s.receipt_number,
               p.name as product_name, s.quantity
        FROM sales s
        LEFT JOIN products p ON s.product_id = p.id
        WHERE DATE(s.sale_date) BETWEEN '$start_date' AND '$end_date'
        ORDER BY s.sale_date DESC";

$result = $conn->query($sql);

$transactions = [];
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
}

echo json_encode($transactions);
?>
