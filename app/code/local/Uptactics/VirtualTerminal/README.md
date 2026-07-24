# Uptactics_VirtualTerminal

Virtual Terminal for NtoTank M1 — admin-side card-present-free payment capture.
Allows staff to take a customer payment without a customer-facing cart.
Ticket: uptactics/ntotank #320.

---

## Install

1. Module code already in `app/code/local/Uptactics/VirtualTerminal/`.
2. Flush cache (admin or `php shell/compiler.php --flush`).
3. Setup script runs automatically on next request:
   `app/code/local/Uptactics/VirtualTerminal/sql/uptactics_virtualterminal_setup/mysql4-install-1.0.0.php`
4. Verify setup ran: check `sales_flat_order` and `sales_flat_order_grid` both have `is_virtual_terminal` column.
5. Verify placeholder product created: `SELECT sku, visibility, status FROM catalog_product_entity_varchar WHERE ... sku = 'MANUAL_PAYMENT'` — or load product via admin search.
6. Verify menu appears: Admin > Payments > Take Payment (only if user has ACL grant — see below).

---

## ACL

ACL resource path: `admin/sales/payments/take_payment`

Defined in `etc/adminhtml.xml` under `<acl><resources><admin><children><sales>`.

### Grant access

1. Admin > System > Permissions > Roles.
2. Open role, go to Role Resources.
3. Expand Sales > Take Payment (Virtual Terminal) > Take Payment.
4. Check "Take Payment". Save.
5. Re-assign user to role if needed.

### Verify grant works

1. Log in as user with role above.
2. Admin > Payments > Take Payment — form loads.
3. Confirm `_isAllowed()` in `PaymentsController` returns true via `admin/session::isAllowed('admin/sales/payments/take_payment')`.

### Verify denial works

1. Log in as user WITHOUT take_payment grant.
2. Navigate to `/index.php/{admin_key}/adminhtml/payments/index`.
3. Must redirect to admin dashboard with "Access Denied" — not show form.

---

## MOTO Caveat

MOTO = Mail Order / Telephone Order. Stripe applies a different risk classification; bypasses 3DS challenges.

### What module does

In `PaymentsController::_performSave()`, before order submission, calls:
`Mage::app()->getStore()->setConfig('payment/stripe_payments/moto_exemptions', 1)`.

Scoped to current PHP request only — not persisted to DB. Stripe's `PaymentIntent::confirm()` reads this config at line 621 of `Stripe/Payments/Model/PaymentIntent.php` to set `payment_method_options.card.moto = true` on the PaymentIntent.

Registry flag `uptactics_virtualterminal_active` is also set so the `sales_order_place_before` observer can tag the order.

### Why VT force-enables MOTO

Customer not present at terminal. Standard 3DS challenge loop cannot complete — no browser session for redirect. MOTO flag tells Stripe to skip 3DS and process as operator-initiated transaction.

### Fraud implication

MOTO transactions shift liability to merchant. Staff taking payment are liable actors. Do NOT grant take_payment ACL broadly.

### Role-gate recommendation

Restrict `admin/sales/payments/take_payment` to named senior staff roles only. Audit ACL grants quarterly.

---

## MANUAL_PAYMENT Placeholder Product

### Why exists

Virtual Terminal bypasses the cart — no real product to price. Module needs a line item for Magento's order engine to function (quote requires at least one product). Placeholder fills that slot at the VT amount.

### Product details

- SKU: `MANUAL_PAYMENT` (constant `Uptactics_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU`)
- Name: Manual Payment
- Type: virtual
- Status: Enabled
- Visibility: **Not Visible Individually** — does not appear in catalog, search, or standard frontend
- Price: 0 (runtime price set to VT amount via `custom_price` on quote item)
- Tax class: None (taxClassId = 0)
- Stock: unmanaged, always in-stock

### What appears on VT orders

Order line item shows "Manual Payment" at entered amount. This is expected.

### Filter from reports

Any sales report that counts distinct products sold will include `MANUAL_PAYMENT` entries.
Filter by `sku != 'MANUAL_PAYMENT'` or exclude visibility=1 products when generating revenue/product reports.

### If product gets deleted

Setup script is idempotent but only runs on version bump. If placeholder is deleted manually, re-run:
```sql
UPDATE core_resource SET version = '0.9.9' WHERE code = 'uptactics_virtualterminal_setup';
```
Then flush cache — setup runs again on next request and recreates product.

---

## is_virtual_terminal Order Attribute

### Added by setup script

`sales_flat_order.is_virtual_terminal` — TINYINT(1), default 0
`sales_flat_order_grid.is_virtual_terminal` — TINYINT(1), default 0

Both columns added idempotently (existence check before ALTER).

### Set by

Observer `tagOrder` fires on `sales_order_place_before`.
Checks `uptactics_virtualterminal_active` registry — only tags orders placed via VT controller.
Sets `is_virtual_terminal = 1` and adds order status history comment: "Placed via Virtual Terminal by {admin_username}".

### Query VT orders

```sql
SELECT increment_id, created_at, grand_total
FROM sales_flat_order
WHERE is_virtual_terminal = 1
ORDER BY created_at DESC;
```

### sales_flat_order_grid

Column present in grid table — populated by grid reindex or by `tagOrder` observer (grid row created from order data). If grid is out of sync, run `php shell/update_order_grid.php`.

---

## Virtual Terminal Column in Sales Grid

Class: `Uptactics_VirtualTerminal_Block_Adminhtml_Sales_Order_Grid`
Rewrites: `adminhtml/sales_order_grid` (via config.xml block rewrite)

### Column

Header: "Virtual Terminal"
Index: `is_virtual_terminal`
Type: options (Yes / No)
Position: after Status column

### Filter behaviour

Filter by "Yes" → `addFieldToFilter('is_virtual_terminal', [['eq' => 1]])` on `sales_flat_order_grid`.
Filter by "No" → `eq = 0`.
Filter cleared → no constraint added (shows all orders).

### Export behaviour

Column included in CSV/XML export from order grid. Exported value is 1 or 0 (integer, not label). Apply column rename in spreadsheet if human-readable label needed.

---

## Known Limitations

- Stripe only. Controller enforces `stripe_payments` method; any other method returns error and aborts.
- No partial capture support. Full amount charged at save.
- No refund UI in VT. Refund via standard order view (Stripe dashboard or admin credit memo).
- Placeholder appears in product-level sales reports. Must filter manually.
- MOTO classification non-negotiable when VT is used. Cannot opt out per transaction.
- No email sent by default. `send_confirmation` POST param must be checked on form to send order email.
- Grid rewrite conflicts: if another module also rewrites `adminhtml/sales_order_grid`, one will win. Check `config.xml` rewrite tree for conflicts.

---

## M1-Only Notice

**This module MUST NOT be ported structurally to Magento 2.**

Reasons:
- Extends `Mage_Adminhtml_Sales_Order_CreateController` directly — M2 has no equivalent inheritance target; admin order creation is plugin-based.
- Uses `Mage::registry()` for inter-layer signalling (`uptactics_virtualterminal_active`) — M2 registry is deprecated and removed.
- Block rewrite pattern (`<adminhtml><rewrite>`) does not exist in M2 — replaced by plugins/preferences.
- Setup script pattern (mysql4-install) replaced by M2 declarative schema + data patches.
- ACL XML structure is M1-specific; M2 uses `acl.xml` with different node schema.
- MOTO injection via `payment_method_assign_data` event — event name and payload shape differ in M2.

M2 rebuild must reimplement as: admin controller extension via plugin, declarative schema column, data patch for placeholder product, ACL via `etc/acl.xml`, MOTO via Stripe M2 SDK parameter, grid column via UI component XML.

---

## Test Plan (Manual Verification)

### Pre-flight

- [ ] `sales_flat_order.is_virtual_terminal` column exists
- [ ] `sales_flat_order_grid.is_virtual_terminal` column exists
- [ ] Product SKU `MANUAL_PAYMENT` exists in catalog, visibility = Not Visible Individually
- [ ] Admin > Payments > Take Payment menu item visible (with ACL grant)

### Happy path

- [ ] Open Admin > Payments > Take Payment
- [ ] Enter customer email, select existing customer or guest
- [ ] Enter amount > 0 in VT amount field
- [ ] Select payment method Stripe, enter card details
- [ ] Check or uncheck "Send order confirmation email"
- [ ] Submit — redirects to order view
- [ ] Order contains line item "Manual Payment" at entered amount
- [ ] Order status history contains "Placed via Virtual Terminal by {username}"
- [ ] `SELECT is_virtual_terminal FROM sales_flat_order WHERE entity_id = {order_id}` returns 1
- [ ] `SELECT is_virtual_terminal FROM sales_flat_order_grid WHERE entity_id = {order_id}` returns 1

### ACL denial

- [ ] Log in as user without `take_payment` grant
- [ ] Navigate to VT URL directly — access denied, not form

### Grid column

- [ ] Admin > Sales > Orders — "Virtual Terminal" column visible
- [ ] Filter by Virtual Terminal = Yes — only VT orders shown
- [ ] Filter by Virtual Terminal = No — VT orders excluded
- [ ] Export grid to CSV — `is_virtual_terminal` column present with values 0/1

### Error cases

- [ ] Amount = 0 — error shown, no order created
- [ ] Amount empty — error shown, no order created
- [ ] Payment method not Stripe — error shown, no order created
- [ ] Invalid card (Stripe test decline) — error shown, no order created, quote preserved
