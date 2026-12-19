# Public homepage release

No deployment has been performed. Existing Razorpay test mode and Delhivery mutation controls are unchanged. No new migration is required.

## Local build

```sh
npm ci
npm run build
bash deploy/build-hostinger-package.sh
php deploy/verify-package.php dist/pan-india-hostinger-phase6.zip
```

The ignored ZIP includes compiled assets, so Hostinger needs no npm. Use the existing package layout: private Laravel code in app, web files in public_html.

## Existing Hostinger installation

After backing up the database and both existing directories as described in HOSTINGER.md, upload the ZIP to the account home directory. These commands assume the existing installation uses that documented layout. Preserve the current .env, APP_KEY, storage and database; do not seed or recreate the admin.

```sh
cd "$HOME/domains/zupomni.com"
PHP_BIN=/opt/alt/php84/usr/bin/php
mkdir homepage-incoming
unzip -q "$HOME/pan-india-hostinger-phase6.zip" -d homepage-incoming
"$PHP_BIN" app/artisan down
cp -a homepage-incoming/pan-india-hostinger/app/. app/
cp -a homepage-incoming/pan-india-hostinger/public_html/. public_html/
cd app
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" deploy/check-production.php
"$PHP_BIN" artisan up
```

Stop on any failed command and resolve it before reopening the application. Verify /, /login, /register, /admin-access and the three policy pages after release. Tell authorized staff to use /admin-access; it is intentionally absent from public navigation.

## Configuration and acceptance

- Super Admin → Business settings: enter support phone and WhatsApp (country code, digits only for WhatsApp). Empty values hide the links.
- Edit the three plain-text policy drafts in Business settings. Public pages explicitly identify them as drafts pending client approval.
- support@zupomni.com is the public email.
- Use an approved local ZUPOMNI shipment AWB and existing Delhivery credentials for live read-only tracking acceptance. Automated tests use mock provider responses, not live customer data.
- Public tracking accepts POST /track, validates AWBs and limits requests to 10/minute/IP. It never calls the provider for AWBs absent from local shipments. It exposes only standardized statuses and timestamps, excluding scan instructions, locations, names, addresses and financial data.
- Login POST endpoints are limited to 5/minute/IP. /login admits agents; /admin-access admits active Super Admin and staff roles. Existing permission middleware remains in place.
- Policies: /privacy-policy, /terms-and-conditions, /refund-cancellation-policy.
