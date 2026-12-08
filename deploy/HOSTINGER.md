# Hostinger shared-hosting deployment

This is a preparation guide. Do not upload or enable live payments or courier mutations until hosting access and operational approval are available. The ZIP contains `app/` (private Laravel code and production `vendor/`) and `public_html/` (only the web entry point and compiled assets). It has no `.env`, demo seeder, tests, KYC files, development packages, or Git data.

Hostinger's default web root is `public_html`, and Premium Web or higher provides SSH. The lockfile currently requires **PHP 8.4.1 or newer** for both web and CLI. Set PHP 8.4 in hPanel PHP Configuration, and check the CLI version over SSH. Hostinger documents the alternate CLI binary path `/opt/alt/php84/usr/bin/php`; verify it exists on your account. [Web root](https://www.hostinger.com/support/5973000-how-to-open-the-website-s-root-directory-via-ssh-in-hostinger/), [SSH](https://www.hostinger.com/support/1583645-how-to-enable-ssh-access-in-hostinger/), [PHP version](https://www.hostinger.com/support/1575755-how-to-change-the-php-version-of-your-hostinger-hosting-plan/), [CLI PHP selection](https://www.hostinger.com/support/5792082-how-to-solve-common-composer-issues-at-hostinger/).

## Build and verify locally

From the repository root:

```sh
npm ci
npm run build
bash deploy/build-hostinger-package.sh
php deploy/verify-package.php dist/pan-india-hostinger-phase6.zip
shasum -a 256 dist/pan-india-hostinger-phase6.zip
```

The ZIP is deliberately Git-ignored. Transfer it over SFTP or Hostinger File Manager. Do not upload the repository or local `.env`.

## First installation after access is provided

Create a new empty site and its MySQL database/user in hPanel. Enable HTTPS, SSH and PHP 8.4. Upload the ZIP to your SSH home directory. Replace `your-domain.com` below with the actual site domain. Run these commands over SSH:

```sh
cd "$HOME/domains/your-domain.com/public_html"
SITE_DIR="$(dirname "$PWD")"
PHP_BIN=/opt/alt/php84/usr/bin/php
"$PHP_BIN" -v
"$PHP_BIN" -m | grep -E 'pdo_mysql|openssl|fileinfo|dom|mbstring'
cd "$SITE_DIR"
mkdir .phase6-incoming
unzip -q "$HOME/pan-india-hostinger-phase6.zip" -d .phase6-incoming
mv .phase6-incoming/pan-india-hostinger/app app
mv public_html public_html.before-phase6
mv .phase6-incoming/pan-india-hostinger/public_html public_html
rmdir .phase6-incoming/pan-india-hostinger .phase6-incoming
cp app/deploy/production.env.template app/.env
chmod 600 app/.env
nano app/.env
```

Fill in the real HTTPS domain, Hostinger MySQL name/user/password, SMTP host/port/user/password and a verified sender address. Leave `APP_KEY` empty for the next command. Keep `APP_ENV=production`, `APP_DEBUG=false`, `RAZORPAY_MODE=test`, `RAZORPAY_LIVE_ENABLED=false` and `DELHIVERY_MUTATIONS_ENABLED=false`. Add test Razorpay credentials and webhook secret only when ready to test; the Delhivery API token is entered through the admin Courier APIs page and stored encrypted in MySQL. Keep the Delhivery provider disabled until approved.

```sh
cd "$SITE_DIR/app"
"$PHP_BIN" artisan key:generate --force
chmod 600 .env
find storage bootstrap/cache -type d -exec chmod 750 {} \;
find storage bootstrap/cache -type f -exec chmod 640 {} \;
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" deploy/create-admin.php
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" deploy/check-production.php
"$PHP_BIN" artisan migrate:status
```

`create-admin.php` prompts for a unique email and a hidden password of at least 16 characters. It creates the admin and disabled Delhivery defaults. **Do not run `migrate --seed` or `db:seed` in production**; the repository's local seeder uses demo credentials and is excluded from this ZIP. Keep the generated `APP_KEY` stable because provider tokens and sessions depend on it. The app directory and `.env` must remain outside `public_html`; never move them into the web root. The only web entry point is `public_html/index.php`.

## Scheduler and operational checks

In hPanel → Advanced → Cron Jobs, add one **Custom** cron running every minute (`* * * * *`) with the command below. Replace the account ID and domain with actual values. Hostinger evaluates cron schedules in UTC; every minute is unaffected. The app scheduler runs a bounded database queue worker each minute. Run the command once over SSH before saving the cron entry and inspect the hPanel last-run output. [Cron setup](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/), [cron troubleshooting](https://www.hostinger.com/support/1583514-troubleshooting-cron-jobs-at-hostinger/).

```sh
/opt/alt/php84/usr/bin/php /home/u123456789/domains/your-domain.com/app/artisan schedule:run
```

Check `https://your-domain.com/up`, login, password-reset email, queue failures and `app/storage/logs` over SSH. KYC uploads remain under private `app/storage/app/private/kyc`; do not create a public storage link for them. Confirm that direct requests to `/.env`, `/vendor/autoload.php`, `/storage/app/private/...` and `/artisan` cannot retrieve files.

## Backup and rollback

Before each subsequent release, stop transactions with `"$PHP_BIN" artisan down`, then back up **the current database, app directory including `.env` and private KYC files, and `public_html`** to a protected location outside the web root. Hostinger's hPanel Backups page can download site files and database snapshots; phpMyAdmin can export SQL. Retain the `APP_KEY` with the encrypted backup. [Hostinger backups](https://www.hostinger.com/support/5981435-how-to-download-backups-at-hostinger/), [phpMyAdmin export](https://www.hostinger.com/support/4529011-how-to-export-a-database-with-phpmyadmin-in-hostinger/).

If `mysqldump` is available, an exact database backup command (password is prompted) is:

```sh
mysqldump --single-transaction --routines --triggers -h localhost -u YOUR_DB_USER -p YOUR_DB_NAME | gzip > "$HOME/pan-india-db-before-release.sql.gz"
```

For rollback, leave maintenance mode on, restore the saved app and `public_html` directories, restore the matching SQL snapshot through phpMyAdmin or the command below, clear/rebuild caches, run `deploy/check-production.php`, then reopen the app. Do not rely on `migrate:rollback` for financial data. Any transactions accepted after the snapshot must be reconciled before restoring it.

```sh
cd "$SITE_DIR/app"
gunzip -c "$HOME/pan-india-db-before-release.sql.gz" | mysql -h localhost -u YOUR_DB_USER -p YOUR_DB_NAME
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" deploy/check-production.php
"$PHP_BIN" artisan up
```

## Final acceptance checklist

Keep live payment and courier mutation flags **off** during preparation. With provider approval and a controlled acceptance window, verify:

- [ ] HTTPS, `APP_DEBUG=false`, private KYC access, CSRF rejection, webhook signature rejection, real SMTP delivery and no demo accounts.
- [ ] Test Razorpay capture, duplicate webhook protection, exact wallet credit once, failed-payment handling and daily wallet/ledger reconciliation. Before any live switch, confirm live keys, webhook endpoint and secret with Razorpay.
- [ ] Delhivery serviceability/rate checks, registered pickup location, confirmed booking with unique AWB, single wallet debit, failed booking release and uncertain booking manual reconciliation. Do not trigger external mutations without explicit approval.
- [ ] Pickup registration and request lifecycle, duplicate prevention, confirmed handover and manifest.
- [ ] Thermal and A4 labels, barcode scan, receipt and actual printer alignment against Delhivery packing-slip data.
- [ ] Weight dispute deduction, security reserve recovery, recharge recovery and blocked bookings until the reserve is restored.
- [ ] Agent/admin report totals, CSV/PDF exports and agent data isolation against real reconciled entries.
- [ ] Mobile login, navigation, booking form, wallet, parcel tables, document download and error states on narrow screens and physical devices.
