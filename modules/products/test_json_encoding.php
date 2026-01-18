<?php
require_once '../../db.php';
session_start();

if (!isset($_SESSION['loggedin'])) {
    die('Login required');
}

// Test kategori
$result = $conn->query("SELECT * FROM kategori LIMIT 1");
$row = $result->fetch_assoc();

echo "<h3>Test 1: JSON Encode dengan htmlspecialchars (SALAH)</h3>";
$encoded = htmlspecialchars(json_encode($row), ENT_QUOTES);
echo "Output: <pre>" . $encoded . "</pre>";
echo "Dalam attribute: data-kategori='" . $encoded . "'<br>";
echo "<button data-kategori='" . $encoded . "'>Test Button 1</button>";

echo "<hr><h3>Test 2: JSON Encode tanpa htmlspecialchars (BENAR)</h3>";
$encoded2 = json_encode($row);
echo "Output: <pre>" . htmlspecialchars($encoded2) . "</pre>";
echo "Dalam attribute: data-kategori='" . htmlspecialchars($encoded2) . "'<br>";
echo "<button class='test-btn' data-kategori='" . $encoded2 . "'>Test Button 2</button>";

echo "<hr><h3>Test 3: JSON Encode dengan htmlspecialchars tapi ENT_COMPAT (BENAR)</h3>";
$encoded3 = htmlspecialchars(json_encode($row), ENT_COMPAT);
echo "Output: <pre>" . htmlspecialchars($encoded3) . "</pre>";
echo "Dalam attribute: data-kategori='" . $encoded3 . "'<br>";
echo "<button class='test-btn2' data-kategori='" . $encoded3 . "'>Test Button 3</button>";

?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const btn = document.querySelector('.test-btn');
    if (btn) {
        console.log('Button 2 data-kategori:', btn.getAttribute('data-kategori'));
        try {
            const data = JSON.parse(btn.getAttribute('data-kategori'));
            console.log('Button 2 parsed OK:', data);
        } catch(e) {
            console.error('Button 2 parse error:', e);
        }
    }
    
    const btn2 = document.querySelector('.test-btn2');
    if (btn2) {
        console.log('Button 3 data-kategori:', btn2.getAttribute('data-kategori'));
        try {
            const data = JSON.parse(btn2.getAttribute('data-kategori'));
            console.log('Button 3 parsed OK:', data);
        } catch(e) {
            console.error('Button 3 parse error:', e);
        }
    }
});
</script>
