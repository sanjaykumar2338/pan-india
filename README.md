# Courier Portal — Phase 1

Laravel 12 foundation for a PAN-India B2B courier portal. Requires PHP 8.2+, MySQL 8+/MariaDB, Composer, and Node.js only to build frontend assets. It uses Blade, Tailwind CSS, Alpine.js, database queues, and cron-compatible scheduling. No live courier or payment requests are implemented.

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

## Phase 1 boundaries

Delhivery One is configured as the default provider through `CourierProviderInterface` and `CourierManager`. Live booking, pickup registration, payment processing, wallet deductions, labels, manifests, and external API status checks await official documentation, credentials, and subsequent phases. Their navigation items currently show clear availability messages.

## Verification

Run `php artisan test`. The feature tests cover registration and KYC storage, admin approval and suspension, role and data isolation, encrypted credential masking, login and logout, and dashboard navigation.
