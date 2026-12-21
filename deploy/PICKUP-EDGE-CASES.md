# Pickup location edge cases

Delhivery's official [Clientwarehouse Edit API](https://delhivery-express-api-doc.readme.io/reference/clientwarehouse-edit-api) documents `POST /api/backend/clientwarehouse/edit/` for an existing warehouse. Its sample uses `name`, `registered_name`, `address`, `pin`, and `phone`. The implementation preserves the registered warehouse name and never calls warehouse creation for an update. The API does not confirm return-address changes in that edit payload; verify return routing separately with Delhivery when the shop address changes.

## Deployment

Deploy the changed application files and run `php artisan migrate --force`. Keep the existing database queue worker/scheduler running so approved updates are processed. Run `php artisan optimize:clear` followed by normal config/route/view cache steps. This change adds no Composer or frontend dependency.

`DELHIVERY_MUTATIONS_ENABLED=false` and `DELHIVERY_WAREHOUSE_UPDATES_ENABLED=false` are the safe defaults. Keep both false in production until the existing operational approval for real courier mutations and Delhivery account support for the edit endpoint are confirmed. Approved requests then enter manual reconciliation without making an API call. To use automatic updates later, configure both flags true, an enabled Delhivery provider, a token matching its environment, and a functioning database queue worker. Test against Delhivery staging first; no live courier call was made during this work.

The new migration replaces previously stored untrusted registration error text with a generic verification instruction. Review any legacy failed/uncertain warehouses in Delhivery One before retrying. New rejection messages are mapped to safe categories and never persist raw responses.

Super Admin reviews requests at Admin > Pickup locations > Shop change approvals and history. An approval queues an edit of the same warehouse. A failed, unsupported, or uncertain result holds previous details and requires verification on the existing warehouse. For manual reconciliation, confirm the exact warehouse name and every proposed detail in Delhivery One or with the account contact, then record whether the proposed details were applied or previous details remain. An interrupted synchronization becomes eligible for reconciliation after two minutes. Audit records retain the request, reviewer, timestamps, prior/proposed fields, and reconciliation note without storing courier responses or credentials.

Verification: focused PHPUnit pickup lifecycle, integration, and change tests; local Chrome against isolated SQLite fixture and mocked Delhivery HTTP; Vite build; route and view compilation. Production courier mutations stayed disabled. The isolated browser fixture is outside the deployment files.
