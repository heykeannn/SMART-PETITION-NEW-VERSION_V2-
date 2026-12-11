# Smart Petition EVSU — PayMongo Phase 4.1 Provider Configuration and Webhook Preparation

**Date:** 2026-12-09 (Asia/Manila)  
**Result:** Private test configuration and endpoint preparation complete  
**Provider acceptance:** Not performed

## Outcome

Phase 4.1 prepared a private, disabled-by-default test configuration and a dedicated webhook deployment plan. It verified the environment-loading behavior and the isolated database identity using read-only checks. No provider request, merchant webhook registration, payment, database write, source-code change, or Student Portal UI change was made in this phase.

## Private configuration

Private directory: `/home/kean/.config/evsu/paymongo-phase3/` — mode `0700`. The files listed below were verified as mode `0600`.

Existing files reviewed:

- `database.env` — contains isolated database settings and both runtime and migration database-account fields. It remains private and must not be loaded into web workers because it includes migration credentials.
- `provider-test.env.example` — blank API and webhook credential template; defaults are test mode and disabled.
- `connectivity-procedure.txt` — updated with separate runtime/provider environment loading and authorized test-window steps.

Files prepared:

- `runtime-database.env` — runtime-only database settings. Migration credential names are present only as blank guards so the application’s `.env` fallback cannot inject them into this process.
- `provider-test.env` — blank provider API key, webhook signing secret, application URL, and application key fields. `PAYMONGO_ENABLED`, `PAYMONGO_TEST_API_REQUESTS_ENABLED`, and `PAYMONGO_LIVE_PAYMENTS_ENABLED` are all `false`.
- `webhook-endpoint-plan.txt` — dedicated isolated HTTPS deployment and route restrictions.
- `fixture-repeatability-strategy.txt` — guarded test-only synthetic-fixture reset strategy.

Read-only checks confirmed the provider secret fields are blank, all three switches are off, the runtime file has no migration credentials, and the private directory/files have the stated permissions. No credential values are included in this report.

## Environment loading

`app/config.php` reads only the application-root `.env` file and fills variables only when the PHP process does not already have them. It does not load the private files directly. A CLI bootstrap check passed after exporting `runtime-database.env` and `provider-test.env`, confirming the isolated database name, test mode, blank provider fields, blank migration guards, and disabled switches.

For deployment, load those private files into a dedicated isolated PHP worker before PHP starts. Use an isolated application copy and ensure missing variables cannot fall through to the institutional application’s `.env`. The existing application `.env` and institutional environment were not changed.

## Isolated database verification

Read-only verification confirmed:

- Exact connected database: `evsu_paymongo_test_652dc5203f`.
- Schema marker: `46`.
- Runtime account: target-scoped `SELECT`, `INSERT`, `UPDATE`, `DELETE`, and `EXECUTE`; global grant `USAGE` only.
- The application’s isolated-target guard accepted the runtime identity in the Phase 3.1 acceptance run.

No database rows were changed in Phase 4.1. The institutional database `evsu_petition_system` and historical demonstration database `evsu_phase9_3_demo_a73a36f127` were not selected or modified.

## Webhook endpoint review and deployment plan

The existing `student/paymongo_webhook.php` handler accepts POST only, limits the raw body to 1 MiB, verifies `Paymongo-Signature` before event processing, enforces test-mode configuration, and returns controlled JSON/status responses. Phase 3.1 supplied synthetic signature, test-mode, amount/currency, and idempotency coverage. Phase 4.1 performed a source review only; it did not deploy or publicly expose the endpoint.

The private deployment plan requires a separate application copy and PHP-FPM pool/service, a public DNS hostname with a trusted CA TLS certificate, and ingress allowing only POST to `/student/paymongo_webhook.php`. All other application paths, configuration files, admin tools, database ports, and institutional services must remain denied/private. The isolated PHP worker must receive only runtime database credentials and its own test configuration. No tunnel, DNS, TLS listener, or merchant webhook was configured.

PayMongo requires a publicly reachable HTTPS endpoint using a domain name, POST delivery, and a successful 2xx JSON response. Test webhooks are mode-scoped and signed with the endpoint’s test secret. The authorized operator should subscribe only to `checkout_session.payment.paid`. [Creating a webhook endpoint](https://docs.paymongo.com/docs/creating-a-webhook-endpoint), [Webhook resource](https://docs.paymongo.com/reference/webhook-resource), [signature setup](https://docs.paymongo.com/docs/developer-tools-webhook-setup-management).

## Synthetic fixture repeatability

The repository acceptance suite mutates fixed synthetic fixtures: its successful path pays the webhook assessment and expires/cancels the pending fixture. It is not directly repeatable against its post-acceptance state. The private strategy requires an exact-target check, marker 46, DML-only runtime grants, and confirmation that all user/student records are synthetic before any fixture reset. It preserves schema objects and `schema_versions`, deletes only the known fixture graph, and reseeds through the existing seeder. If unrelated or unidentified rows exist, the procedure must stop; it must never reset protected or mixed data.

The strategy was reviewed and saved privately. It is not an automated reset runner, and no fixture reset was performed in Phase 4.1.

## Files changed

Created or updated under `/home/kean/.config/evsu/paymongo-phase3/`:

- `runtime-database.env` — created.
- `provider-test.env` — created.
- `connectivity-procedure.txt` — updated.
- `webhook-endpoint-plan.txt` — created.
- `fixture-repeatability-strategy.txt` — created.

Reviewed but not changed: `database.env` and `provider-test.env.example`. No application source, test source, active `.env`, database, or Student Portal UI file was changed.

## Results and remaining authorization

**PASS:** private configuration files and permissions; environment-loader behavior; exact isolated database identity, schema marker, and runtime grant verification; webhook handler source review; private endpoint and fixture strategy preparation; Student Portal files untouched.

**FAIL:** None.

**BLOCKED:** Dedicated HTTPS endpoint deployment and merchant webhook registration remain pending a separate isolated host/domain/TLS setup and approval by the authorized adult or institutional merchant account operator.

**NOT RUN:** Entering API or webhook credentials; enabling provider requests; registering a webhook; sending a dashboard test event; initiating or completing a hosted test payment; external webhook delivery; browser acceptance. No actual PayMongo credentials were used, and PayMongo was not contacted.

Before provider acceptance, the authorized adult/institutional operator must privately provision test-mode credentials and the distinct test webhook signing secret, verify the isolated endpoint, register only `checkout_session.payment.paid` in PayMongo Test mode, and explicitly approve a controlled test window. During that window, both `PAYMONGO_ENABLED` and `PAYMONGO_TEST_API_REQUESTS_ENABLED` may be enabled only for the isolated process; live payments must remain disabled. Disable both switches after testing. [Webhook testing](https://docs.paymongo.com/docs/webhook-testing).
