# Pickup location release — 21 December 2026

## Cause and behavior

Pickup details were created only at approval (and only when the provider existed), legacy empty fields were only partly repaired, and registered-only rate selectors hid pending shops. Selection and ownership logic differed between the form and booking service. Approval made a synchronous warehouse HTTP request without a durable background job.

Signup now creates local details immediately. Approval atomically queues a database job, which rechecks agent approval and the existing mutation flag. Owner-scoped selection prefers the agent's registered shop; shared business locations remain available and admins can calculate from any location or a manual pincode. Quotes do not require registration or wallet funds; booking still requires a registered identifier and existing wallet checks.

The sync command fills missing local details, creates missing agent records, and preserves existing identifiers and business locations. Failed registrations are corrected/retried individually. A stable warehouse name and database row locks prevent repeated approvals/workers from registering twice. Timeouts, duplicate responses and interrupted workers require admin verification instead of automatic retry. Admin reconciliation is audited. Do not mark a warehouse absent without checking Delhivery One/account support.

Official references checked: [warehouse creation](https://delhivery-express-api-doc.readme.io/reference/clientwarehouse-create-api), [payload fields](https://delhivery-express-api-doc.readme.io/reference/testinput-2), [current API catalogue](https://one.delhivery.com/developer-portal/documents/b2c/). The public B2C catalogue exposes create/update, not a list endpoint; this release does not invent a warehouse-list API. Delhivery uses the warehouse name for shipment pickup; the confirmed name is stored as `external_id`. Contact person is included in the address because the documented payload has no contact-person field.

## Settings

Keep the existing production APP_KEY, database credentials and encrypted provider token. Use `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `RAZORPAY_MODE=test`, and `RAZORPAY_LIVE_ENABLED=false`. Keep the existing `DELHIVERY_MUTATIONS_ENABLED` value unchanged; development uses false and tests mock HTTP. Real automatic registration requires this existing flag to be true under the client's existing operational approval, plus an enabled Delhivery provider and token configured through admin. Provider environment must match the token. There is no new mock mode or production bypass.

Use one scheduler cron, not a second overlapping worker cron. Queue retry-after must exceed the 60-second worker timeout (the existing database default is 90 seconds). The worker runs once per minute with bounded runtime; local repair runs every five minutes. While mutations are disabled, attempted registrations become Failed with an actionable message; retry them after configuration is approved.

## Deployment to the existing split Hostinger layout

The incremental archive `dist/zupomni-pickup-release.zip` contains changed runtime files under `app/` and rebuilt assets under both `app/public/build/` and `public_html/build/`. It excludes credentials, tests, dependencies and browser fixtures. It assumes the previously deployed latest main, the existing `domains/zupomni.com/app` + `public_html` layout, and unchanged Composer dependencies. Upload it to the SSH account's home directory. Pause the existing scheduler cron in hPanel during deployment and take a database backup in hPanel before proceeding.

Run over SSH:

```sh
set -eu
cd "$HOME/domains/zupomni.com"
/opt/alt/php84/usr/bin/php app/artisan down
/opt/alt/php84/usr/bin/php app/artisan queue:restart
# Let any previously started bounded worker finish before replacing code.
sleep 65
tar -czf "$HOME/zupomni-before-pickups-$(date +%Y%m%d-%H%M%S).tar.gz" app public_html
unzip -o "$HOME/zupomni-pickup-release.zip" -d "$PWD"
cd app
/opt/alt/php84/usr/bin/php artisan optimize:clear
/opt/alt/php84/usr/bin/php artisan migrate --force
# Local repair only: does not call Delhivery or dispatch warehouse creation.
/opt/alt/php84/usr/bin/php artisan courier:sync-pickups
/opt/alt/php84/usr/bin/php artisan config:cache
/opt/alt/php84/usr/bin/php artisan route:cache
/opt/alt/php84/usr/bin/php artisan view:cache
/opt/alt/php84/usr/bin/php artisan migrate:status
/opt/alt/php84/usr/bin/php artisan schedule:list
/opt/alt/php84/usr/bin/php artisan queue:failed
/opt/alt/php84/usr/bin/php artisan up
```

Before resuming cron, review existing approved agents in Admin → Pickup locations. Link already-existing warehouses by their exact verified Delhivery name, avoiding unnecessary creation for legacy agents. The scheduler's next sync queues approved unregistered shops. When real registration is authorized/configured, the same queueing can be triggered immediately with:

```sh
cd "$HOME/domains/zupomni.com/app"
/opt/alt/php84/usr/bin/php artisan courier:sync-pickups --queue
```

Resume the single hPanel Custom cron, schedule `* * * * *`, command:

```sh
cd "$HOME/domains/zupomni.com/app" && /opt/alt/php84/usr/bin/php artisan schedule:run >> storage/logs/scheduler.log 2>&1
```

Review Pending/Registered/Failed states and `queue:failed`. For rollback, pause cron and restore the protected pre-release code/database backup under maintenance mode; preserve APP_KEY and private uploads. No live deployment was performed during development.

## Verification

- Full PHPUnit suite: 71 tests / 620 assertions passed before the final two edge-case additions.
- Final focused suite: 27 tests / 134 assertions passed, with HTTP fakes and stray requests blocked in lifecycle tests.
- Covers local signup, KYC approval/database worker, repeated approvals, revoked approval, mutation guard, zero-wallet quotes, commission, registered booking, access isolation, legacy repair, duplicate/timeout/server errors, interrupted jobs and reconciliation.
- Vite production build and Laravel route/view compilation passed.
- Local Chrome verification was attempted with isolated SQLite and mocked HTTP; the user stopped Computer Use with Escape before workflow verification completed. Browser acceptance remains outstanding. The local helper was stopped and is not included in the release.
- SQLite tests verify state transitions; concurrent MySQL worker contention has not been exercised against production.
