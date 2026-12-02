# AGENTS.md

## Stack

Vanilla PHP 8.1+ (`mysqli`, `ext-curl`, `ext-json`) + MySQL 8.0 / MariaDB + Composer (`midtrans/midtrans-php` `^2.6`). No framework, build step, or JS bundler. Served via XAMPP/WAMP/LAMP. Run `composer install` on fresh clones (`vendor/` is gitignored).

## Configuration

- **`.env`** (gitignored, template `.env.example`) is required — `includes/config.php` calls `die()` if missing, populates `$_ENV`, and defines `HOSTNAME`, `DBNAME`, `USERNAME`, `PASSWORD`, `BASE_URL`.
- `includes/conn.php` loads `config.php` and creates `$conn` (`mysqli`) and `DB_CONN`.
- Midtrans (`includes/midtrans.php`): `MIDTRANS_CLIENT_KEY`, `MIDTRANS_SERVER_KEY`, optional `MIDTRANS_SIGNATURE_KEY` (webhook falls back to server key if empty), `MIDTRANS_IS_PRODUCTION`, `MIDTRANS_EXPIRY_DURATION` (seconds, default `86400`).
- RajaOngkir / Komerce (`includes/ongkir_service.php`): `RAJAONGKIR_SHIPPING_COST_API_KEY` (not the Payment/QRISLY keys), `RAJAONGKIR_ORIGIN_ID` (`> 0`), `RAJAONGKIR_WEIGHT_GRAM`, `RAJAONGKIR_COURIER`.

## Database & Migrations

- Migrasi schema awal: `database/migrations/20261008_initial_schema.sql`.
- Buat database, lalu jalankan migrasi sesuai urutan berikut:
  1. `mysql -u root -e "CREATE DATABASE IF NOT EXISTS beautyland"`
  2. `mysql -u root beautyland < database/migrations/20261008_initial_schema.sql`
  3. `mysql -u root beautyland < database/migrations/20261126_add_midtrans_columns.sql`
  4. `mysql -u root beautyland < database/migrations/20261126_add_stock_reservations_and_checkout_idempotency.sql`
  5. `mysql -u root beautyland < database/migrations/20261202_update_pengiriman_and_drop_bukti.sql`
  6. `mysql -u root beautyland < database/migrations/20261202_drop_konsultasi_tables.sql`
- **SQL dialect gotcha**: `20261202_update_pengiriman_and_drop_bukti.sql` uses MariaDB `ADD COLUMN IF NOT EXISTS` / `DROP COLUMN IF EXISTS` syntax, which errors on MySQL 8.0 unless rewritten.
- **Legacy artifacts**: `transaksi.bukti_pembayaran` was dropped in the 2026-12-02 migration (`assets/bukti/` holds unused legacy files). `pelanggan/pengiriman_user.php` just redirects to `pelanggan/pesanan_user.php`.

## Architecture & Payment/Stock Flow

- Entrypoints: `index.php`, `login.php`, `register.php`, `logout.php`, `midtrans_notification.php` (webhook), `cron_expire_reservations.php` (CLI/HTTP cleanup), `admin/` (admin panel), `pelanggan/` (customer panel), `includes/` (shared config, DB, sidebars, services).
- **Checkout & Ongkir**: `pelanggan/check_out.php` calls `cari_lokasi.php` and `cek_ongkir.php` (caches rates in `$_SESSION['ongkir_tarif_cache']`). `pelanggan/proses_checkout.php` re-validates the chosen tariff server-side via `validasiTarifOngkirTerpilih()` and stores `$_SESSION['pending_order']` with a `checkout_idempotency_key`.
- **Midtrans Snap & Stock Reservation**: `pelanggan/create_snap_token.php` locks `produk` rows ordered by `id_produk ASC` `FOR UPDATE`, reserves stock (`reserve_stock()`), and **commits the MySQL transaction before calling `\Midtrans\Snap::createTransaction()`**. On Snap timeout or DB token-save failure (`W-02`), it sets `snap_status = 'Perlu Rekonsiliasi'` and **never** releases stock reservations.
- **Transaction ownership**: `reserve_stock()`, `release_stock_reservation()`, and `convert_stock_reservation()` in `includes/stock_reservation.php` never call `commit()` or `rollback()` — callers must manage the DB transaction. `expire_stale_reservations()` manages its own per-order transactions and runs both via `cron_expire_reservations.php` and opportunistically on `check_out.php`, `proses_checkout.php`, `pesanan_user.php`, and `admin/pesanan.php`.
- **Webhook (`midtrans_notification.php`)**: Verifies SHA-512 `signature_key` and `gross_amount`, returns HTTP 200 on Midtrans Dashboard test pings, logs raw requests to `midtrans_debug.log` (`*.log` is gitignored), and converts/releases stock idempotently. See `docs/panduan_tunneling_webhook_midtrans.md` for local tunnel setup.

## Auth

- `login.php` sets `$_SESSION['user']`, `$_SESSION['role']` (`'admin'` or `'pelanggan'`), and `$_SESSION['id_pelanggan']`.
- Admin guard: `if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin')`.
- Customer guard: `if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'pelanggan')` (some endpoints check `$_SESSION['id_pelanggan']` too).
- Passwords use unsalted `md5()` in both `login.php` and `register.php`; switching to `password_hash()`/`password_verify()` requires updating both together.

## Conventions

- UI text is in **Bahasa Indonesia**; inline HTML + `<style>` blocks (no template engine or CSS framework); Playfair Display & DM Sans via Google Fonts CDN.
- File naming: `snake_case` Indonesian words; form-processing endpoints prefixed `proses_`.
- Always use `require_once __DIR__ . '/...'` for includes.
- HTML asset/navigation URLs (`<link>`, `<img>`, `<a href>`) must use `<?= BASE_URL ?>/...`; local filesystem ops (`move_uploaded_file`, `file_exists`, `unlink`) use relative paths (`../assets/...`).
- JSON endpoints (`create_snap_token.php`, `cek_ongkir.php`, `cari_lokasi.php`, `midtrans_notification.php`) must emit clean JSON with no stray HTML or PHP warnings (`create_snap_token.php` uses `ob_start()`/`ob_clean()`).

## Testing & Verification

- No linter, formatter, or CI. Run `php -l <file>` for syntax checks.
- **Isolated mock test** (in-memory `MockDbConn`, no DB or network required):
  `php tests/test_midtrans_stock_reservation.php`
- **Live webhook integration test** (requires migrated `beautyland` DB, `.env` Midtrans keys, and running web server at `BASE_URL`; inserts and cleans up test rows):
  `php tests/test_midtrans_webhook_simulation.php`

## Known Gotchas

- Many older queries still use string interpolation; **use prepared statements for all new or edited queries**.
- No CSRF protection on forms.
- `assets/gambar/` uploads are tracked in git (ignore rules in `.gitignore` are commented out).
