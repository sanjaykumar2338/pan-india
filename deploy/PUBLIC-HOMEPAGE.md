# Public homepage release

No deployment has been performed. Existing Razorpay test mode and Delhivery mutation controls are unchanged. Run the included migration to install the client-confirmed public business details. The business-details migration updates only the five public contact/brand settings. The subsequent policy migration imports the three client documents only where content is absent, empty, or exactly matches the original draft. Customized policies and their approval status are preserved.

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
set -e
cd "$HOME/domains/zupomni.com"
PHP_BIN=/opt/alt/php84/usr/bin/php
mkdir homepage-incoming
unzip -q "$HOME/pan-india-hostinger-phase6.zip" -d homepage-incoming
"$PHP_BIN" app/artisan down
cp -a homepage-incoming/pan-india-hostinger/app/. app/
cp -a homepage-incoming/pan-india-hostinger/public_html/. public_html/
cd app
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" deploy/check-production.php
"$PHP_BIN" artisan up
```

Stop on any failed command and resolve it before reopening the application. Verify /, /login, /register, /admin-access and the three policy pages after release. Tell authorized staff to use /admin-access; it is intentionally absent from public navigation.

## Client policy release

Source: subhashghanchi-attachments.zip (privacy-policy.html, terms.html, refund-policy.html). Only each document’s main content is imported; standalone navigation, page CSS and footer are omitted in favour of the existing site layout. Imported snapshots and original draft comparison text are under database/migrations/policies. The migration does not modify wallet, payments or cancellation behaviour. Rollback intentionally retains legal content and administrator edits.

After uploading the rebuilt package, run the deployment commands above, including artisan migrate --force. No new environment variables are needed. Confirm all three policy pages have one heading/contact block and no draft notice for imported final content.

## Configuration and acceptance

- The migration sets ZUPOMNI, support phone +919511731524, WhatsApp 919511731524, support@zupomni.com, and Near Pulse Hospital, Tathawade Chowk, Pune, Maharashtra – 411033. It intentionally replaces any previous public contact settings once.
- Super Admin → Business settings: review/edit public brand, support email, office address, phone and WhatsApp. Empty numbers hide their links and the floating WhatsApp button. WhatsApp uses country code and digits only. No new environment variables are required.
- Client policies are imported as final HTML with their original headings, lists, wording, December 2026 date and contact block. Admin → Business settings supports safe HTML or plain text and a separate draft/final approval status for each policy. Customized policies skipped by the migration require manual review; they are never silently approved.
- The shared footer uses configured contacts. Policy bodies retain the client’s exact business details and remain separately editable. Review those policy details when changing business contacts; they are intentionally not rewritten automatically.
- Use an approved local ZUPOMNI shipment AWB and existing Delhivery credentials for live read-only tracking acceptance. Automated tests use mock provider responses, not live customer data.
- Public tracking accepts POST /track, validates AWBs and limits requests to 10/minute/IP. It never calls the provider for AWBs absent from local shipments. It exposes only standardized statuses and timestamps, excluding scan instructions, locations, names, addresses and financial data.
- Login POST endpoints are limited to 5/minute/IP. /login admits agents; /admin-access admits active Super Admin and staff roles. Existing permission middleware remains in place.
- Policies: /privacy-policy, /terms-and-conditions, /refund-cancellation-policy.

## Coverage update — approval required for legal wording

Homepage marketing and its SEO description now state 19,000+ pincodes. The client-supplied Terms & Conditions, section 4 (Limitation of Liability), still states 27,000+ pincodes. That legal wording and its import snapshot are unchanged pending client approval. After approval, update the published Terms & Conditions through Business Settings; do not rerun or edit the historical import migration.

Deploy the rebuilt package and rebuild Blade caches. This coverage-only change needs no database migration or environment-setting update.
