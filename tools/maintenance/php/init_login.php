<?php
session_start();
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "pos_beras";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h1>🔐 LOGIN SECURITY SETUP</h1>";
echo "<hr>";

// 1. Create pengguna table if not exists
echo "<h3>1️⃣ Checking Pengguna Table...</h3>";

$create_pengguna = "CREATE TABLE IF NOT EXISTS pengguna (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nama_pengguna VARCHAR(50) UNIQUE NOT NULL,
    kata_sandi VARCHAR(255) NOT NULL,
    peran ENUM('admin', 'user') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";

if ($conn->query($create_pengguna) === TRUE) {
    echo "✅ Pengguna table ready<br>";
} else {
    echo "❌ Error: " . $conn->error . "<br>";
}

echo "<br>";

// 2. Check if admin user exists
echo "<h3>2️⃣ Checking Admin User...</h3>";

$check_sql = "SELECT * FROM pengguna WHERE nama_pengguna = 'admin'";
$check_result = $conn->query($check_sql);

if ($check_result->num_rows > 0) {
    echo "✅ Admin user already exists<br>";
} else {
    echo "⚠️ Admin user not found, creating...<br>";
    
    $admin_user = "admin";
    $admin_pass = password_hash("password", PASSWORD_DEFAULT);
    $admin_role = "admin";
    
    $insert_sql = "INSERT INTO pengguna (nama_pengguna, kata_sandi, peran) VALUES (?, ?, ?)";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("sss", $admin_user, $admin_pass, $admin_role);
    
    if ($insert_stmt->execute()) {
        echo "✅ Admin user created successfully!<br>";
        echo "<strong style='color: green;'>Username: admin</strong><br>";
        echo "<strong style='color: green;'>Password: password</strong><br>";
    } else {
        echo "❌ Error: " . $insert_stmt->error . "<br>";
    }
}

echo "<br>";

// 3. Check if pengaturan table exists
echo "<h3>3️⃣ Checking Pengaturan Table...</h3>";

$create_pengaturan = "CREATE TABLE IF NOT EXISTS pengaturan (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nama_toko VARCHAR(100) DEFAULT 'POS Toko Beras',
    alamat TEXT,
    nomor_telepon VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";

if ($conn->query($create_pengaturan) === TRUE) {
    echo "✅ Pengaturan table ready<br>";
    
    // Check if default settings exist
    $check_settings = "SELECT COUNT(*) as count FROM pengaturan WHERE id = 1";
    $settings_result = $conn->query($check_settings);
    $settings_row = $settings_result->fetch_assoc();
    
    if ($settings_row['count'] == 0) {
        $insert_settings = "INSERT INTO pengaturan (id, nama_toko) VALUES (1, 'POS Toko Beras')";
        $conn->query($insert_settings);
        echo "✅ Default settings created<br>";
    } else {
        echo "✅ Settings already exist<br>";
    }
} else {
    echo "❌ Error: " . $conn->error . "<br>";
}

echo "<br>";

// 4. List all users
echo "<h3>4️⃣ Current Users in Database</h3>";

$list_sql = "SELECT id, nama_pengguna, peran FROM pengguna ORDER BY id";
$list_result = $conn->query($list_sql);

if ($list_result->num_rows > 0) {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>ID</th><th>Username</th><th>Role</th></tr>";
    while ($row = $list_result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td><strong>" . htmlspecialchars($row['nama_pengguna']) . "</strong></td>";
        echo "<td>" . $row['peran'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ No users found<br>";
}

echo "<br><br>";

// 5. Test login flow
echo "<h3>5️⃣ Test Login Flow</h3>";
echo "<form method='POST'>";
echo "  <label for='username'>Username:</label>";
echo "  <input type='text' id='username' name='test_username' value='admin' style='padding: 5px;'>";
echo "  <br><br>";
echo "  <label for='password'>Password:</label>";
echo "  <input type='password' id='password' name='test_password' value='password' style='padding: 5px;'>";
echo "  <br><br>";
echo "  <button type='submit' name='test_login' value='1' style='padding: 10px 20px; background: #667eea; color: white; border: none; border-radius: 5px; cursor: pointer;'>";
echo "    🔓 Test Login";
echo "  </button>";
echo "</form>";

if (isset($_POST['test_login'])) {
    $test_user = $_POST['test_username'];
    $test_pass = $_POST['test_password'];
    
    $test_sql = "SELECT * FROM pengguna WHERE nama_pengguna = ?";
    $test_stmt = $conn->prepare($test_sql);
    $test_stmt->bind_param("s", $test_user);
    $test_stmt->execute();
    $test_result = $test_stmt->get_result();
    
    echo "<hr>";
    echo "<div style='background: #f5f5f5; padding: 15px; border-radius: 5px;'>";
    
    if ($test_result->num_rows > 0) {
        $user = $test_result->fetch_assoc();
        if (password_verify($test_pass, $user['kata_sandi'])) {
            echo "✅ <strong>Login TEST SUCCESSFUL!</strong><br>";
            echo "User: " . htmlspecialchars($user['nama_pengguna']) . "<br>";
            echo "Role: " . $user['peran'] . "<br>";
            $_SESSION['loggedin'] = true;
            $_SESSION['username'] = $user['nama_pengguna'];
            $_SESSION['role'] = $user['peran'];
        } else {
            echo "❌ Password is incorrect<br>";
        }
    } else {
        echo "❌ User not found<br>";
    }
    
    echo "</div>";
}

echo "<br><br>";

// 6. Links
echo "<h3>6️⃣ Quick Links</h3>";
echo "<ul>";
echo "  <li><a href='index.php' style='color: #667eea;'>🏠 Go to Dashboard (requires login)</a></li>";
echo "  <li><a href='login.php' style='color: #667eea;'>🔑 Go to Login Page</a></li>";
echo "  <li><a href='auth/login.php' style='color: #667eea;'>🔑 Direct to Auth Login</a></li>";
echo "</ul>";

$conn->close();
?>

<hr>
<p style='color: #666; font-size: 12px;'>
<strong>Status:</strong> ✅ All login systems initialized and ready to use.
</p>
