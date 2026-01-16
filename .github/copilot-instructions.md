# POS Toko Beras - AI Coding Assistant Guidelines

## Project Overview
This is a Point of Sale (POS) system for a rice shop built with PHP, MySQL, Bootstrap, and vanilla JavaScript. It features product management, sales transactions with receipt printing, purchases, and reporting. The application uses session-based authentication with role-based access (admin/user).

## Architecture & Patterns
- **Structure**: Procedural PHP with no frameworks. Each page includes `db.php` for database connection and checks `$_SESSION['loggedin']` at the top.
- **Data Flow**: User forms submit to `process_*.php` files which validate input, update database, and redirect back with alerts.
- **AJAX**: Used for dynamic data loading (e.g., `get_products.php` returns JSON for autocomplete in `sales.php`).
- **UI**: Bootstrap 5 with Font Awesome icons. Custom CSS for green gradient sidebars (always visible, no toggle). Responsive design with sidebar fixed on desktop.
- **Printing**: Receipts formatted for 58mm thermal printers using `window.print()` with monospace fonts.
- **Security**: Passwords hashed with `password_hash()` (bcrypt), verified with `password_verify()`. Prepared statements used for login/register/settings to prevent SQL injection.

## Key Conventions
- **Language**: Indonesian for UI text and comments.
- **Product Codes**: Format `BRxxx` (e.g., BR001, BR002).
- **Receipt Numbers**: `STR` + YYYYMMDD + 4-digit sequential (e.g., STR202401100001).
- **Currency**: Indonesian Rupiah with `number_format($value, 0, ',', '.')`.
- **Roles**: Admin can manage products/purchases/reports/suppliers/users; all users can do sales.
- **Stock Management**: Deduct stock on sales, no reordering alerts.
- **Session Handling**: Store transaction data in `$_SESSION['last_sale']` for printing.
- **Password Requirements**: Minimum 6 characters for new passwords.

## Common Patterns
- **Database Queries**: Direct MySQLi queries with prepared statements for security-critical operations (login, register, settings). Legacy code may use direct queries.
- **Form Validation**: Basic checks in PHP with minimum length requirements, alerts on failure with `window.location` redirects.
- **Cart Implementation**: Client-side JavaScript array, submitted as JSON strings in hidden form inputs.
- **Reports**: SQL aggregations with date filters, displayed in Bootstrap tables with print buttons.
- **Charts**: Chart.js for dashboard visualizations (e.g., monthly sales line chart).
- **Dropdown Menus**: Custom CSS with max-height transitions; auto-open if active submenu exists.
- **Error Handling**: JavaScript alerts for user feedback, PHP redirects on errors.

## Development Workflow
- **Setup**: Import `database.sql` into MySQL, configure `db.php`, run on XAMPP at `http://localhost/pos%20beras/`.
- **Testing**: Manual browser testing; no automated tests. Use `test_*.php` files for specific features.
- **Printing**: Test receipts by collapsing receipt div and using browser print (58mm width).
- **Debugging**: Check browser console for JS errors, PHP errors in XAMPP logs.
- **Version Control**: Use Git branches for features (e.g., `feature/security-improvements`). Commit frequently with descriptive messages.
- **Security Updates**: Always use prepared statements for user inputs; hash passwords with `password_hash()`.

## Examples
- **Adding Products**: Use `add_product.php` form → `process_product.php` inserts into `products` table.
- **Sales Transaction**: `sales.php` builds cart array → submits to `process_sale.php` → inserts multiple `sales` rows, updates stock.
- **Reports**: `sales_report.php` queries with `DATE(sale_date) BETWEEN ? AND ?`, sums totals.
- **Secure Login**: `process_login.php` uses prepared statements and `password_verify()`.

## File Reference
- `index.php`: Dashboard with stats cards and Chart.js chart.
- `sales.php`: POS interface with autocomplete product search and cart table.
- `process_sale.php`: Handles cart submission, generates receipt numbers, updates stock.
- `database.sql`: Schema with tables for products, sales, purchases, users, suppliers.
- `process_login.php`: Secure login with prepared statements and password verification.
- `process_register.php`: User registration with password hashing.
- `process_settings.php`: Password change with validation and hashing.
- `suppliers.php`: Supplier management (admin only).
- `users.php`: User management (admin only).