# Courier Portal

For the prepared Hostinger shared-hosting package and deployment procedure, see [deploy/HOSTINGER.md](deploy/HOSTINGER.md). Live payments and courier mutations remain disabled.

Laravel 12 PAN-India B2B courier portal. Requires PHP 8.2+, MySQL 8+/MariaDB, Composer, and Node.js to build frontend assets. It uses Blade, Tailwind CSS, Alpine.js, database queues, and cron-compatible scheduling. Live courier mutations and live payments are disabled by default.

## Local setup

1. `composer install`
2. `cp .env.example .env` and set `APP_KEY`, database connection, and mail transport. For a new key: `php artisan key:generate`.
3. Create the MySQL database named in `DB_DATABASE`.
4. `php artisan migrate --seed`
5. `npm install && npm run build`
6. `php artisan serve --host=127.0.0.1 --port=8000`
7. Open `http://127.0.0.1:8000`.

Local demo users from the seeder:

| Role | Email | Password |
| --- | --- | --- |
| Super Admin | admin@example.test | DemoAdmin#2026 |
| Active Agent | agent@example.test | DemoAgent#2026 |

Replace demo passwords or omit demo seeding outside local development. Configure `MAIL_MAILER` for password reset delivery. The local `.env` uses log mail and is excluded from Git.

## Operations

- Database queue: `QUEUE_CONNECTION=database`. Run `php artisan queue:work database --stop-when-empty` through cron, or let the scheduled task run it.
- Scheduler: add `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1` to cron.
- For shared hosting, point the web document root at Laravel's `public` directory. Run `npm run build` before upload if Node.js is unavailable on the host. Deploy the generated `public/build` directory with the release.
- KYC uploads use Laravel's private local disk under `storage/app/private/kyc`; only authenticated admin download routes expose files. Keep `storage` outside the public document root and back it up securely.
- Provider API tokens use Laravel's encrypted cast and require a stable `APP_KEY`. Do not rotate the key without re-encrypting stored values.
- All monetary database columns are integer paise; commission percentages use basis points.

## Production deployment

- Set `APP_ENV=production`, `APP_DEBUG=false`, a stable secret `APP_KEY`, HTTPS `APP_URL`, production MySQL credentials, and a working mail transport. Point the web server only at `public/`; keep `.env` and `storage/app/private` outside web access.
- Run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `npm ci && npm run build`, `php artisan config:cache`, `php artisan route:cache`, and `php artisan view:cache` for each release. Ensure `storage` and `bootstrap/cache` are writable. Back up MySQL and private KYC files; test restore procedures.
- Run the scheduler every minute and a supervised `php artisan queue:work` process. Configure mail for password resets and master wallet alerts. Monitor queue failures, application logs, webhook delivery and the manually recorded Delhivery master wallet balance.
- Keep `RAZORPAY_MODE=test`, `RAZORPAY_LIVE_ENABLED=false`, and `DELHIVERY_MUTATIONS_ENABLED=false` until credentials, webhook delivery, warehouse registration, label layout, courier reconciliation procedures, and financial operations have been validated with the respective providers. Never set live keys in frontend variables.
- Use the admin Courier APIs page for encrypted provider tokens, activation, commission and master wallet alerts. Business settings control the minimum ₹500 recharge and at least ₹200 security reserve. Sensitive changes and weight disputes are audit logged without storing token values.

## Verification

Run `php artisan test`. The feature tests cover registration and KYC storage, role isolation, wallets and payments, mocked Delhivery serviceability and pricing, booking settlement and reconciliation, pickup registration and duplicate prevention. Run `php tests/mysql_wallet_concurrency.php` against a MySQL account that can create a temporary database to verify independent connection locking; it creates and drops an isolated database.

## Wallet recharges and commission (Phase 2)

Run `php artisan migrate --force` after deployment. Approved agents receive a wallet automatically; existing approved agents without one are backfilled. Amounts are stored in integer paise. The minimum recharge is ₹500 and the minimum unavailable security reserve is ₹200. Admins can raise either value under Business settings. Additional holds and releases are recorded separately in the immutable wallet ledger.

Set `RAZORPAY_MODE=test`, `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, and `RAZORPAY_WEBHOOK_SECRET` in the server environment to enable test recharges. Configure the Razorpay webhook URL as `https://YOUR-DOMAIN/webhooks/razorpay` with `payment.captured` and `payment.failed` events. Keep the webhook secret distinct from the API key secret. Payment capture is required before wallet credit; checkout callbacks also fetch the payment from Razorpay before credit. To allow live mode, supply live keys, set `RAZORPAY_MODE=live`, and explicitly set `RAZORPAY_LIVE_ENABLED=true`. Never put secrets in `VITE_` variables.

The Super Admin can set a fixed paise margin or a percentage in basis points on the Courier APIs page, and preview a booking charge on Commission settings. Delhivery master wallet balances are manually recorded. A balance below the configured threshold sends an admin email and appears as a recorded balance on the dashboard; automatic synchronization is disabled until Delhivery confirms an appropriate API capability. Courier mutation calls remain disabled by default.

## Delhivery One B2C integration (Phase 3)

This implementation follows Delhivery's [B2C developer portal](https://one.delhivery.com/developer-portal/documents/b2c/) and [Express API reference](https://delhivery-express-api-doc.readme.io/reference/7-steps-of-integration). Configure the existing encrypted provider API token, the exact Delhivery client account name, environment and enabled setting in Courier APIs. Read-only pincode and estimated rate lookups use the documented endpoints. The rate endpoint accepts weight and pincodes; Delhivery's [official FAQ](https://one.delhivery.com/developer-portal/document/b2c/detail/faq) says staging may return zero because charges are not stored there. A zero rate blocks booking rather than inventing a test price. Submitted dimensions are stored and sent on manifestation but do not alter the displayed estimate. Actual courier charges may differ.

`DELHIVERY_MUTATIONS_ENABLED=false` is the default. Leave it disabled until sandbox credentials are validated and an operator explicitly authorizes external warehouse, shipment and pickup calls. Tests mock every Delhivery response. When enabled, approval can start warehouse registration; admins can retry confirmed failed registrations. Uncertain warehouse, booking and pickup outcomes require manual verification in Delhivery One. In particular, an uncertain shipment retains its wallet hold and is never sent again automatically. Admins resolve it as booked with a confirmed AWB or failed only after confirming no shipment exists. Admins close completed pickups to allow a new request from the same shop.

Delhivery now documents a read-only [`get-wallet-details` MCP tool](https://help.delhivery.com/docs/delhivery-one-mcp-setup-use-cases-example), but it uses separate OAuth client credentials and account-specific MCP configuration. The supplied static B2C API token does not provide that configuration, so automatic synchronization remains disabled. The manually recorded balance and existing ₹2,000 threshold alert remain available.

## Parcel operations and documents (Phase 4)

Inward scans are unique per agent and AWB. Outward scans accept one or many AWBs per submission and require booked shipments plus a confirmed scheduled pickup. The handover batch is atomic; a shipment can only be handed over once. Agents may set a customer retail price on a booked shipment without changing its wallet charge.

[Delhivery's packing slip API](https://delhivery-express-api-doc.readme.io/reference/packing-slip-api) returns JSON for one AWB. The app checks that it finds a package for each confirmed booking, then renders a Code 128 barcode and the saved booking details as 4×6 thermal, A4 two-up or A4 four-up PDF labels. The label read request does not enable courier mutations. Receipts and pickup manifests are generated from local records. Live packing slip response details and the final label layout still require account-specific validation with Delhivery before production use.

## Financial reports and weight disputes (Phase 5)

Admin and agent reports offer daily, weekly, monthly and custom dates, CSV and PDF exports, confirmed bookings, completed wallet recharges, courier costs including recorded weight adjustments, commission, booking revenue, inward and outward parcels. Agents also have booking history filters, wallet statements and retail revenue, expense and profit summaries. Booking figures use the confirmed booking event date; recharge figures use the completion update date. Pending, failed and unresolved bookings do not contribute to financial totals. Retail profit is recorded retail price less the full confirmed wallet charge and recorded weight adjustments, and excludes any unrecorded customer payments or other shop overhead.

Admins may record a courier weight adjustment against a confirmed shipment using a unique courier case reference. Recovery deducts available wallet funds, including the security reserve, with an immutable ledger entry for every deduction. Unpaid amounts are recovered on later credits. Bookings remain blocked while a dispute is unpaid or the configured reserve is not restored. External dispute synchronization is disabled because no officially supported API has been established for this account.
