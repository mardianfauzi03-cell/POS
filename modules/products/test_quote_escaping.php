<!DOCTYPE html>
<html>
<head>
    <title>Test Quote Escaping</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .test-row { margin-bottom: 20px; padding: 15px; border: 1px solid #ddd; }
        .code { background: #f5f5f5; padding: 5px; font-family: monospace; }
    </style>
</head>
<body>
    <div class="container mt-5">
        <h2>Test Quote Escaping di Onclick</h2>
        <p>Klik Console (F12) untuk melihat apakah fungsi dipanggil</p>
        
        <div class="test-row">
            <h4>Test 1: Single quotes di onclick (CORRECT)</h4>
            <p class="code">&lt;button onclick='testFunc(123)'&gt;</p>
            <button class="btn btn-danger" onclick='testFunc(123)'>Test 1</button>
        </div>
        
        <div class="test-row">
            <h4>Test 2: Double quotes di onclick (PROBLEMATIC)</h4>
            <p class="code">&lt;button onclick="testFunc(123)"&gt;</p>
            <button class="btn btn-danger" onclick="testFunc(123)">Test 2</button>
        </div>
        
        <div class="test-row">
            <h4>Test 3: Mixed quotes (COMMON ERROR)</h4>
            <p class="code">&lt;button onclick="testFunc('data')"&gt;</p>
            <button class="btn btn-danger" onclick="testFunc('data')">Test 3</button>
        </div>
        
        <div class="test-row">
            <h4>Test 4: Escaped quotes</h4>
            <p class="code">&lt;button onclick='testFunc(\"data\")'&gt;</p>
            <button class="btn btn-danger" onclick='testFunc("data")'>Test 4</button>
        </div>
        
        <div class="test-row">
            <h4>Test 5: PHP echo style - Single quotes wrapper</h4>
            <p class="code">echo '&lt;button onclick="testFunc(' . $id . ')"&gt;';</p>
            <?php 
            $id = 999;
            echo '<button class="btn btn-danger" onclick="testFunc(' . $id . ')">Test 5 (PHP echo single)</button>';
            ?>
        </div>
        
        <div class="test-row">
            <h4>Test 6: PHP echo style - Double quotes wrapper</h4>
            <p class="code">echo "&lt;button onclick='testFunc($id)'&gt;";</p>
            <?php 
            echo "<button class='btn btn-danger' onclick='testFunc($id)'>Test 6 (PHP echo double)</button>";
            ?>
        </div>
        
        <div class="test-row">
            <h4>Test 7: Current Production Style</h4>
            <p class="code">echo "&lt;button onclick='deleteCategory(" . intval($id) . ")' &gt;";</p>
            <?php 
            echo "<button class='btn btn-danger' onclick='deleteCategory(" . intval($id) . ")' >Test 7 (Production)</button>";
            ?>
        </div>
        
        <hr>
        <h3>Inspect Element pada tombol-tombol di atas</h3>
        <p>Klik kanan pada tombol → Inspect Element → Lihat attribute onclick</p>
        <p>Jika onclick muncul dengan warna berbeda atau tidak ada, berarti ada masalah quote escaping</p>
    </div>
    
    <script>
        function testFunc(param) {
            console.log('testFunc called with:', param, typeof param);
            alert('Fungsi bekerja! Parameter: ' + param);
        }
        
        function deleteCategory(id) {
            console.log('deleteCategory called with:', id);
            alert('deleteCategory bekerja! ID: ' + id);
        }
        
        console.log('Page loaded. Check onclick attributes in DOM inspector.');
    </script>
</body>
</html>
