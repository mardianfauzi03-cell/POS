# Shopping Cart Persistence Implementation

## Overview
Implemented localStorage-based cart persistence for both **Sales** and **Purchases** modules. Shopping cart items now persist across page refresh, browser close, and navigation—unless manually deleted or checkout is completed.

## Changes Made

### 1. modules/sales/sales.php
- **Added Storage Constants & Functions** (lines 913-988):
  - `CART_STORAGE_KEY = 'sales_cart_' + date` (unique per day)
  - `loadCartFromStorage()` - Restores cart from localStorage on page init
  - `saveCartToStorage()` - Persists cart to localStorage
  - `clearCartFromStorage()` - Removes cart from localStorage

- **Integrated Save Calls**:
  - `tambahBarang()` (line ~1253): Calls `saveCartToStorage()` after `cart.push()`
  - `confirmDelete()` (line ~1353): Calls `saveCartToStorage()` after `cart.splice()`
  - `clearCart()` (line ~1370): Calls `clearCartFromStorage()`
  - `submitPayment()` success (line ~1493): Calls `clearCartFromStorage()` before reload

### 2. modules/purchases/purchases.js
- **Added Storage Constants & Functions** (lines 8-54):
  - `PURCHASE_CART_STORAGE_KEY = 'purchase_cart_' + date` (unique per day)
  - `loadCartFromStorage()` - Restores cart from localStorage on page init
  - `saveCartToStorage()` - Persists cart to localStorage
  - `clearCartFromStorage()` - Removes cart from localStorage

- **Integrated Save Calls**:
  - `DOMContentLoaded` (line ~45): Calls `loadCartFromStorage()` before initialization
  - `initializePurchaseForm()` (line ~65): Preserves cart from storage instead of clearing
  - `addToCart()` (line ~219): Calls `saveCartToStorage()` after `cart.push()` or quantity update
  - `updateQty()` (line ~314): Calls `saveCartToStorage()` after quantity change
  - `removeFromCart()` (line ~327): Calls `saveCartToStorage()` after `cart.splice()`
  - `submitPurchase()` success (line ~399): Calls `clearCartFromStorage()` before reload

## Storage Strategy

### Key Naming Convention
- **Sales**: `sales_cart_YYYY-MM-DD` (e.g., `sales_cart_2025-01-22`)
- **Purchases**: `purchase_cart_YYYY-MM-DD` (e.g., `purchase_cart_2025-01-22`)

### Rationale
- **Unique per day**: Prevents mixing old/stale data from previous sessions
- **Automatic cleanup**: Old storage keys (from previous dates) naturally become orphaned as date changes
- **No conflicts**: Separate prefixes prevent collision between modules

### Data Format
Both modules store cart as JSON stringified array:
```javascript
// Sales cart structure
[
  {kode, id, nama, price, harga, qty, satuan, satuan_id, stok, diskon, customer, notes},
  ...
]

// Purchases cart structure
[
  {id, name, price, sell_price, qty},
  ...
]
```

## Lifecycle

### On Page Load (Initial)
1. `DOMContentLoaded` event fires
2. Check localStorage for cart with today's key
3. If found, restore cart array and re-render display
4. If not found, initialize empty cart

### During Session (User Interactions)
1. **Add Item**: Cart.push() → `saveCartToStorage()`
2. **Update Qty**: Cart[i].qty change → `saveCartToStorage()`
3. **Delete Item**: Cart.splice() → `saveCartToStorage()`
4. Each operation immediately persists to localStorage

### On Page Refresh/Close
- localStorage retains cart data
- On next page load, cart auto-restored from storage

### On Checkout/Submit
1. Form validation passes
2. AJAX request to server (process_sale.php or process_purchase.php)
3. On success response:
   - `clearCartFromStorage()` removes storage entry
   - Cart array cleared: `cart = []`
   - Modal closed
   - Page reloaded to show updated transaction list
4. localStorage entry completely removed, preventing stale data

### On Manual Delete
- User clicks action delete button on cart row
- Item removed: `cart.splice(index, 1)`
- Display updated: `updateCartDisplay()`
- Storage updated: `saveCartToStorage()`
- No full page reload, user can continue adding items

## Error Handling

All storage operations wrapped in try-catch:
```javascript
function saveCartToStorage() {
    try {
        localStorage.setItem(PURCHASE_CART_STORAGE_KEY, JSON.stringify(cart));
        console.log('Purchase cart saved to localStorage');
    } catch (e) {
        console.error('Failed to save purchase cart:', e);
    }
}
```

Prevents:
- Private browsing mode (localStorage disabled)
- Quota exceeded errors (storage full)
- Browser security restrictions
- Graceful fallback: Session continues normally, just without persistence

## Testing Checklist

### Sales Module (modules/sales/sales.php)
- [ ] **Add items to cart** → Verify items display in cart table
- [ ] **Refresh page** → Verify cart items still present
- [ ] **Close browser tab/window** → Reopen → Verify cart still present
- [ ] **Delete item manually** → Verify item removed and storage updated
- [ ] **Clear cart button** → Verify all items cleared from both display and storage
- [ ] **Submit payment** → Verify cart cleared from localStorage after success
- [ ] **Reopen sales page after submit** → Verify cart is empty (not restored old data)

### Purchases Module (modules/purchases/purchases.php)
- [ ] **Add items to cart** → Verify items display in cart table
- [ ] **Refresh page** → Verify cart items still present
- [ ] **Close browser tab/window** → Reopen → Verify cart still present
- [ ] **Update quantity** → Refresh page → Verify updated quantity persists
- [ ] **Delete item manually** → Verify item removed and storage updated
- [ ] **Submit purchase** → Verify cart cleared from localStorage after success
- [ ] **Reopen purchases page after submit** → Verify cart is empty

### Browser Tools Inspection
1. **Open Browser DevTools** (F12)
2. **Go to Application → Storage → Local Storage** → Select domain
3. **Look for keys**:
   - `sales_cart_YYYY-MM-DD`
   - `purchase_cart_YYYY-MM-DD`
4. **Verify JSON structure** matches expected cart format
5. **Verify removal** after successful checkout
6. **Monitor console** for debug logs (loadCartFromStorage, saveCartToStorage calls)

## Performance Impact
- **Minimal**: localStorage operations are synchronous but very fast (~1ms per operation)
- **Network**: No additional network calls; uses client-side storage only
- **Battery**: Negligible impact on mobile devices
- **Storage Quota**: Modern browsers allow 5-10MB per domain; cart data is <1KB

## Backward Compatibility
- **No breaking changes**: Existing functionality unchanged
- **Graceful degradation**: If localStorage unavailable, cart just doesn't persist (no errors)
- **User experience**: Unaware of storage—just works as expected

## Future Enhancements (Optional)
- [ ] Add UI indicator showing "Cart persisted" with timestamp
- [ ] Add "Restore Previous Cart" option if user returns after page close
- [ ] Clear orphaned storage keys from previous dates (cleanup task)
- [ ] Export/import cart as JSON for offline work
- [ ] Show warning if storage quota exceeded

## Debugging
Check browser console for these log messages:
- `"Page loaded, initializing purchases module"`
- `"Purchase cart restored from localStorage:"` + cart array
- `"Purchase cart saved to localStorage"`
- `"Failed to save purchase cart:"` + error (if failed)
- `"Removed:"` + item name
- `"Added new product to cart:"` + product object

Enable developer console (F12 → Console tab) to see real-time storage operations during testing.
