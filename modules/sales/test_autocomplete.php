<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Test Autocomplete Sales</title>
<link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
<link href="../../assets/vendor/jquery-ui/jquery-ui.css" rel="stylesheet">
<style>
body { padding: 20px; background: #f5f5f5; }
.container { max-width: 600px; background: white; padding: 30px; border-radius: 8px; }
h2 { color: #667eea; margin-bottom: 20px; }
.form-group { margin-bottom: 20px; }
.result { background: #f0f0f0; padding: 15px; border-radius: 4px; margin-top: 20px; display: none; }
.success { background: #d4edda; border-left: 4px solid #28a745; }
.error { background: #f8d7da; border-left: 4px solid #dc3545; }
</style>
</head>
<body>
<div class="container">
<h2>🔍 Test Autocomplete Pencarian Produk</h2>

<div class="form-group">
    <label for="product_search">Cari Produk:</label>
    <input type="text" id="product_search" class="form-control" placeholder="Ketik nama atau kode produk...">
    <small class="form-text text-muted">Mulai ketik untuk melihat autocomplete</small>
</div>

<div id="result" class="result"></div>

<div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd;">
<h4>🛠️ Debug Info:</h4>
<pre id="debug" style="background: #f9f9f9; padding: 10px; border-radius: 4px; font-size: 12px; max-height: 300px; overflow-y: auto;"></pre>
</div>
</div>

<script src="../../assets/vendor/jquery/jquery-3.6.0.min.js"></script>
<script src="../../assets/vendor/jquery-ui/jquery-ui.min.js"></script>
<script>
let dataBarang = [];
let debugLog = [];

function addDebug(msg) {
    const time = new Date().toLocaleTimeString();
    const log = `[${time}] ${msg}`;
    debugLog.push(log);
    $('#debug').text(debugLog.join('\n'));
}

$(document).ready(function() {
    addDebug('Page loaded');
    
    // Load products
    $.ajax({
        url: 'get_products.php',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            addDebug('✓ get_products.php loaded: ' + data.length + ' products');
            dataBarang = data;
            setupAutocomplete();
        },
        error: function(xhr, status, error) {
            addDebug('❌ Error loading products: ' + error + ' (Status: ' + status + ')');
            if (xhr.status === 401) {
                addDebug('⚠️ Unauthorized - Please login first');
            }
            $('#result').addClass('error').text('Gagal memuat data produk: ' + error).show();
        }
    });
});

function setupAutocomplete() {
    addDebug('Setting up autocomplete with ' + dataBarang.length + ' items');
    
    if ($("#product_search").hasClass("ui-autocomplete-input")) {
        $("#product_search").autocomplete("destroy");
    }
    
    $("#product_search").autocomplete({
        source: function(request, response) {
            var term = request.term.toLowerCase();
            var results = [];
            
            addDebug('Searching for: "' + request.term + '"');
            
            for (var i = 0; i < dataBarang.length; i++) {
                var item = dataBarang[i];
                var name = (item.nama || '').toLowerCase();
                var code = (item.kode || '').toLowerCase();
                
                if (name.indexOf(term) !== -1 || code.indexOf(term) !== -1) {
                    results.push({
                        label: item.nama + ' - Rp ' + parseInt(item.harga_jual).toLocaleString('id-ID') + ' - (Stok: ' + (item.stok ?? 0) + ')',
                        value: item.kode,
                        code: item.kode,
                        name: item.nama,
                        price: item.harga_jual,
                        stok: item.stok ?? 0
                    });
                }
                if (results.length >= 15) break;
            }
            
            addDebug('Found ' + results.length + ' matches');
            response(results);
        },
        select: function(event, ui) {
            addDebug('Selected: ' + ui.item.name);
            $('#result').addClass('success').html(
                '<strong>✓ Produk Terpilih:</strong><br>' +
                'Nama: ' + ui.item.name + '<br>' +
                'Kode: ' + ui.item.code + '<br>' +
                'Harga: Rp ' + ui.item.price.toLocaleString('id-ID') + '<br>' +
                'Stok: ' + ui.item.stok
            ).show();
            return false;
        },
        minLength: 1,
        delay: 200
    });
    
    addDebug('Autocomplete initialized');
}
</script>
</body>
</html>
