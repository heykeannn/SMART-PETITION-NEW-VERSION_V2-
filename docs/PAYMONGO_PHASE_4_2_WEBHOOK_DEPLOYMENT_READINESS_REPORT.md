# Smart Petition EVSU — PayMongo Phase 4.2 Webhook Deployment Readiness

**Date:** 2026-12-09 (Asia/Manila)  
**Local validation:** PASS — 9/9 checks  
**Public HTTPS deployment:** Not ready  
**Official PayMongo provider acceptance:** Not performed

## Outcome

Phase 4.2 validated the existing webhook handler locally through a temporary server bound only to `127.0.0.1`. The route harness dispatched the intended webhook URL to the existing `student/paymongo_webhook.php` source and denied unrelated paths. Synthetic checks passed without a database write or external provider request.

This local validation does not establish public HTTPS reachability, PayMongo webhook delivery, or official provider acceptance.

## Local webhook validation — 9/9 PASS

1. The isolated runtime configuration accepted `evsu_paymongo_test_652dc5203f`.
2. Provider API requests and live payments remained disabled.
3. The institutional and historical database names were rejected by the application guard without connecting to either database.
4. The actual runtime database connection and application grant guard resolved to the isolated target.
5. An unrelated application path was denied by the route harness.
6. `GET` to the webhook path was rejected; only POST is accepted.
7. A synthetic invalid webhook signature was rejected.
8. A validly signed synthetic event with `livemode=true` was ignored.
9. The checks caused no webhook-event or ledger write.

The local test process used synthetic test key/signature values only. `PAYMONGO_TEST_API_REQUESTS_ENABLED=false` and `PAYMONGO_LIVE_PAYMENTS_ENABLED=false` remained false. The temporary server was stopped after the checks, and the temporary router/client harness files were removed.

## Existing webhook handler

The reviewed handler is `student/paymongo_webhook.php`, which remains the single source of truth. It accepts POST only, limits the raw request body to 1 MiB, reads the `Paymongo-Signature` header, checks the test signature and timestamp before processing, rejects live-mode events, and emits controlled JSON/status responses. Database-backed payment credit remains behind the isolated database guard and transactional/idempotent repository path.

## Available hosting infrastructure and blockers

The environment has an XAMPP Apache binary, SSL configuration, and a certificate whose subject and issuer are both `CN=localhost`. Apache was inactive, with no HTTP or HTTPS listener. No PHP-FPM or Nginx service, Certbot/Let's Encrypt certificate directory, public webhook hostname, or configured public DNS/TLS endpoint was found.

The local certificate and loopback server are not suitable for PayMongo delivery. PayMongo requires a publicly reachable HTTPS URL with a domain name; webhook delivery uses POST and expects a successful 2xx response. [Creating a webhook endpoint](https://docs.paymongo.com/docs/creating-a-webhook-endpoint), [Webhook resource](https://docs.paymongo.com/reference/webhook-resource).

**Public deployment is blocked** until an administrator provisions and approves an isolated web-server process, public DNS name, trusted CA certificate, HTTPS ingress, and route allowlist. No service was deployed or exposed during Phase 4.2.

## Isolation and configuration

Read-only local validation confirmed the worker used the exact database `evsu_paymongo_test_652dc5203f`, schema marker 46, and a runtime account limited to target-scoped `SELECT`, `INSERT`, `UPDATE`, `DELETE`, and `EXECUTE`, with global `USAGE` only. The adapter rejected both protected database names. Neither protected database was selected or modified.

The private environment files remain outside the web root with restricted permissions. The deployment plan requires a dedicated isolated process that receives only runtime database credentials and test configuration, avoids fallback to the institutional `.env`, and permits only POST to `/student/paymongo_webhook.php`. Every other application path, private file, administration interface, database port, and institutional service must remain inaccessible.

## Exact files changed

- `/home/kean/.config/evsu/paymongo-phase3/webhook-endpoint-plan.txt` — updated with the hosting inventory and local validation results.
- `/tmp/paymongo_phase42_loopback_router.php` and `/tmp/paymongo_phase42_local_check.php` — temporary local test harness files; both were removed after execution.

No application source, test source, provider/database environment file, database record, or Student Portal UI file was changed. The original Student Portal design remains untouched.

## Required actions before public test acceptance

**Administrator:** provision a dedicated isolated Apache instance/configuration or separate PHP worker, an approved public DNS hostname, trusted TLS certificate, HTTPS ingress/firewall rules, exact webhook-path routing, and deny rules for all other application/admin/database paths. Configure the isolated process with runtime-only database credentials and prevent institutional `.env` fallback. Do not add credentials to global Apache/PHP settings.

**Authorized adult/institutional merchant account operator:** privately provision test-mode API and webhook signing credentials; confirm test-mode GCash availability; register only `checkout_session.payment.paid` in the PayMongo Test-mode dashboard after the endpoint is approved; authorize a controlled test checkout and signed test webhook. The API and webhook secrets are separate and must stay out of chat. During a later approved window, keep live payments disabled and turn off test requests again afterward. [Webhook setup and signature guidance](https://docs.paymongo.com/docs/developer-tools-webhook-setup-management), [Webhook testing](https://docs.paymongo.com/docs/webhook-testing).

## Results

**PASS:** 9/9 local synthetic checks; exact database isolation and runtime grant guard; provider request/live switches remained off; route restrictions and signature/test-mode checks.

**FAIL:** None.

**BLOCKED:** Public endpoint deployment, pending an approved host, domain, trusted TLS, ingress, and administrator setup.

**NOT RUN:** Public HTTPS validation, merchant webhook registration, provider API requests, test payments, external webhook delivery, and browser acceptance. PayMongo was not contacted.
