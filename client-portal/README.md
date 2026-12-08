# ABN88 Client Portal (PHP + MySQL)

A client-only portal that matches the look of the admin portal, with its own menu.
It uses the SAME MySQL database as the admin/staff portal (`abn88_db`).

## Setup (XAMPP)
1. Copy this folder into `htdocs/` (for example `htdocs/abn88/client/`).
2. Open `config.php` and set `DB_NAME`, `DB_USER`, `DB_PASS`.
3. Set `SHOP_FILES_URL` to where the admin portal keeps product/catalog photos (default `../`).
4. Open `http://localhost/abn88/client/login.php`. Clients can sign up on their own.
5. For PayMongo test mode, put your test secret key (`sk_test_...`) in `PAYMONGO_SECRET_KEY`.
   With no key, a "demo payment" button records a fake payment for testing. Set
   `ALLOW_DEMO_PAYMENTS` to `false` before going live.

## Menu (different from the admin portal)
- Overview: Dashboard
- Ready-made items: Browse Items, My Reservations
- Made-to-order: Order Catalog, My Orders
- Account: Payments, My Profile, Log out

## How it follows your documents
- Reservations (ready-made items) and Custom Orders (made-to-order) are two separate flows with separate menus, tables, and statuses.
- Available quantity = stock_quantity - reserved_quantity. Reserving raises `reserved_quantity` only; stock is deducted by staff at pick-up.
- A reservation is held until pick-up date + `RESERVATION_HOLD_DAYS`, then it becomes `expired` and the hold is released automatically.
- Only items marked `is_reservable` can be reserved, and never more than the available quantity.
- Clients can cancel only while nothing is paid. After any payment: no cancellation, no refund.
- Buffer days and reorder status are shop-side stock monitoring, so they are NOT in the client portal. There is no re-order point level anywhere. Clients only see "available", "Only N left" (from `low_stock_threshold`), or "Out of stock".
- Order status changes are written to `order_status_history`. Payments are written to `payments` (received_by empty = paid online).

## Things to check against your real database
- Built against your `abn88_db.sql` dump (tables, columns, and the order statuses pending / confirmed / in_production / ready_for_pickup / completed / cancelled).
- PayMongo checkout is written from the public API shape; test it in test mode before relying on it.

## Tested
Syntax checked with PHP 8.3, and the flows were run against a MariaDB import of your `abn88_db.sql`: sign-up/login, browse, reserve (and over-reserve rejection), cancel before/after payment, expiry release, custom order with options and price, status history, demo payments, and blocking other clients' records.
