# Dokumentasi Teknis - Pembayaran Piutang

## Arsitektur

```
User Interface (Modal Pembayaran)
        ↓
JavaScript Handler
├─ handlePaymentMethodChange()    [Toggle UI based on payment method]
├─ setupCustomerAutocomplete()    [Autocomplete dari API]
└─ submitPayment()                [Validasi & submit transaksi]
        ↓
POST /process_sale.php
├─ Ambil payment_method dari $_POST
├─ Jika piutang: auto-insert customer ke tabel pelanggan
└─ Simpan transaksi dengan metode_pembayaran
        ↓
Database
├─ penjualan.metode_pembayaran = 'piutang'
└─ pelanggan (insert jika baru)
```

## Alur Data

### 1. Inisialisasi Modal
```php
// sales.php - fungsi bayar()
GET /payment_method.value = 'cash' (default)
GET /handlePaymentMethodChange() (update UI)
GET /setupCustomerAutocomplete() (setup autocomplete)
```

### 2. User Change Payment Method
```javascript
// sales.php - handlePaymentMethodChange()
if (paymentMethod === 'piutang') {
    customerRequired.show();              // Show * di label
    jumlahBayarContainer.hide();         // Hide jumlah bayar
    changeContainer.hide();               // Hide kembalian
    paymentAmountInput.value = 0;        // Set payment 0
}
```

### 3. User Submit Pembayaran
```javascript
// sales.php - submitPayment()
const paymentMethod = document.getElementById('paymentMethod').value;

if (paymentMethod === 'piutang') {
    // Validasi wajib
    if (!customerName || customerName.length < 3) {
        alert("Nama pelanggan wajib diisi!");
        return;
    }
    paymentAmount = 0;  // Force payment 0 untuk piutang
} else {
    // Validasi normal
    if (paymentAmount < total) {
        alert("Pembayaran tidak cukup!");
        return;
    }
}

// Submit form
POST /process_sale.php {
    action: 'save_print',
    customer_name: 'Toko ABC',
    payment_method: 'piutang',
    payment: 0,
    change: 0,
    cart: [...]
}
```

### 4. Backend Process
```php
// process_sale.php
$payment_method = $_POST['payment_method'] ?? 'cash';

if ($payment_method === 'piutang' && !empty($customer_name)) {
    // Cek customer existing
    SELECT id FROM pelanggan 
    WHERE LOWER(nama) = LOWER(?) AND aktif = 1
    
    if (tidak ada) {
        // Insert customer baru
        INSERT INTO pelanggan (nama, aktif) 
        VALUES (?, 1)
    }
}

// Insert penjualan
INSERT INTO penjualan 
(produk_id, jumlah, total, nama_pelanggan, metode_pembayaran, ...)
VALUES (?, ?, ?, ?, 'piutang', ...)
```

---

## Component Breakdown

### UI Components

#### Modal Payment Method Dropdown
```html
<select id="paymentMethod" onchange="handlePaymentMethodChange()">
    <option value="cash">Tunai</option>
    <option value="transfer">Transfer</option>
    <option value="debit">Debit</option>
    <option value="credit">Kredit</option>
    <option value="piutang">Piutang</option>
</select>
```

#### Customer Name Input (Always Present)
```html
<input type="text" id="modalCustomerName" 
       placeholder="Ketik nama customer atau pilih dari database">
```

#### Dynamic Container - Jumlah Bayar
```html
<div id="jumlahBayarContainer">
    <!-- Hidden untuk piutang -->
</div>
```

#### Dynamic Container - Kembalian
```html
<div id="changeContainer">
    <!-- Hidden untuk piutang -->
</div>
```

### JavaScript Functions

#### handlePaymentMethodChange()
```javascript
function handlePaymentMethodChange() {
    const method = document.getElementById('paymentMethod').value;
    const customerRequired = document.getElementById('customerRequired');
    const jumlahBayarContainer = document.getElementById('jumlahBayarContainer');
    const changeContainer = document.getElementById('changeContainer');
    
    if (method === 'piutang') {
        customerRequired.style.display = 'inline';  // Show asterisk
        jumlahBayarContainer.style.display = 'none';
        changeContainer.style.display = 'none';
        paymentAmountInput.value = 0;
    } else {
        customerRequired.style.display = 'none';
        jumlahBayarContainer.style.display = 'block';
        changeContainer.style.display = 'flex';
        paymentAmountInput.value = total;
    }
}
```

#### setupCustomerAutocomplete()
```javascript
function setupCustomerAutocomplete() {
    $("#modalCustomerName").autocomplete({
        source: function(request, response) {
            $.ajax({
                url: "get_customers.php",
                dataType: "json",
                data: { term: request.term },
                success: function(data) { response(data); }
            });
        },
        minLength: 1,
        select: function(event, ui) {
            $(this).val(ui.item.value);
            return false;
        }
    });
    
    // Event blur untuk detect customer baru
    $("#modalCustomerName").on('blur', function() {
        const customerName = $(this).val().trim();
        if (customerName && customerName.length >= 3) {
            // Auto akan di-insert saat submit jika belum ada
        }
    });
}
```

#### submitPayment()
```javascript
function submitPayment() {
    let total = calculateTotal();
    let paymentMethod = document.getElementById('paymentMethod').value;
    let paymentAmount = parseInt(document.getElementById('modalPaymentAmount').value) || 0;
    let customerName = document.getElementById('modalCustomerName').value.trim();
    
    // Validasi Piutang
    if (paymentMethod === 'piutang') {
        if (!customerName || customerName.length < 3) {
            alert("Nama pelanggan wajib diisi untuk metode pembayaran Piutang!");
            return;
        }
        paymentAmount = 0;
    } else {
        // Validasi normal
        if (paymentAmount === 0) {
            alert("Silakan masukkan jumlah pembayaran!");
            return;
        }
        if (paymentAmount < total) {
            alert("Pembayaran tidak cukup!");
            return;
        }
    }
    
    // ... build form data dan submit
    fetch('process_sale.php', {
        method: 'POST',
        body: formData
    })
}
```

### Backend Functions

#### process_sale.php - Auto-insert Customer
```php
if ($payment_method === 'piutang' && !empty($customer_name)) {
    // Prepared statement untuk security
    $check_query = "SELECT id FROM pelanggan WHERE LOWER(nama) = LOWER(?) AND aktif = 1";
    $stmt = $conn->prepare($check_query);
    $stmt->bind_param('s', $customer_name);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows == 0) {
        // Customer tidak ada, insert baru
        $insert_query = "INSERT INTO pelanggan (nama, aktif) VALUES (?, 1)";
        $stmt = $conn->prepare($insert_query);
        $stmt->bind_param('s', $customer_name);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt->close();
    }
}
```

#### get_customers.php - API Autocomplete
```php
$term = isset($_GET['term']) ? $_GET['term'] : '';

if (!empty($term)) {
    $term = '%' . $term . '%';
    $query = "SELECT id, nama, telepon FROM pelanggan 
              WHERE aktif = 1 AND (nama LIKE ? OR telepon LIKE ?) 
              ORDER BY nama ASC LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ss', $term, $term);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $customers[] = [
            'id' => $row['id'],
            'label' => $row['nama'] . ($row['telepon'] ? ' (' . $row['telepon'] . ')' : ''),
            'value' => $row['nama']
        ];
    }
}

echo json_encode($customers);
```

---

## Database Schema

### penjualan table
```sql
CREATE TABLE penjualan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT,
    jumlah INT,
    total DECIMAL(15,2),
    nomor_struk VARCHAR(20),
    nama_pelanggan VARCHAR(100),  -- Customer name (auto-insert untuk piutang)
    metode_pembayaran ENUM('cash','transfer','debit','credit','piutang') DEFAULT 'cash',
    kasir_id INT,
    satuan_digunakan VARCHAR(255),
    tanggal_penjualan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ...
);
```

### pelanggan table
```sql
CREATE TABLE pelanggan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100),
    telepon VARCHAR(20),
    alamat TEXT,
    aktif INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ...
);
```

---

## Security Considerations

✅ **Prepared Statements**: Semua query menggunakan prepared statements
✅ **Session Validation**: Setiap endpoint check `$_SESSION['loggedin']`
✅ **Input Sanitization**: Nama customer di-trim dan di-escape
✅ **Duplicate Check**: Cek case-insensitive sebelum insert
✅ **CSRF Protection**: Via session token (sudah ada di framework)

---

## Error Handling

| Error | Handler | Message |
|-------|---------|---------|
| Piutang tanpa customer | JavaScript validation | "Nama pelanggan wajib..." |
| Piutang customer < 3 char | JavaScript validation | "Nama pelanggan wajib..." |
| Tunai tanpa payment | JavaScript validation | "Silakan masukkan jumlah..." |
| Tunai payment < total | JavaScript validation | "Pembayaran tidak cukup..." |
| DB error insert | PHP error handler | Error message dari DB |

---

## Testing Checklist

```
[ ] Test dropdown metode pembayaran berfungsi
[ ] Test UI toggle show/hide berdasarkan method
[ ] Test autocomplete autocomplete pelanggan
[ ] Test validasi piutang tanpa customer
[ ] Test validasi piutang customer < 3 char
[ ] Test submit transaksi piutang customer baru
[ ] Test submit transaksi piutang customer existing
[ ] Test customer baru auto-insert ke tabel pelanggan
[ ] Test metode_pembayaran tersimpan di penjualan
[ ] Test tunai/transfer/debit/credit tetap berfungsi normal
[ ] Test receipt print untuk piutang
[ ] Test DB integrity (no duplicate customer)
```

---

## File Manifest

| File | Type | Changes |
|------|------|---------|
| modules/sales/sales.php | Modified | UI Modal + JS functions |
| modules/sales/process_sale.php | Modified | Auto-insert customer logic |
| modules/sales/get_customers.php | Modified | Minor (prepare for future) |
| modules/sales/save_new_customer.php | New | API endpoint (optional) |

---

## Performance Notes

- ✅ Single query untuk check customer existing (indexed by nama)
- ✅ Autocomplete minimal 1 char (server-side filter)
- ✅ Limit 10 results untuk autocomplete
- ✅ Prepared statements (efficient & secure)

---

**Dokumentasi dibuat**: 2026-02-04
**Last Updated**: 2026-02-04
