# Smart Petition EVSU — PayMongo Phase 4.3 HTTPS Infrastructure Preparation

**Date:** 2026-12-09 (Asia/Manila)  
**Local preparation:** PASS — 12/12 checks  
**Public deployment:** Not performed  
**Official PayMongo provider acceptance:** Not performed

## Outcome

Phase 4.3 prepared a private loopback-only webhook router and launcher for the existing native PHP application. The router dispatches the dedicated webhook path to the current `student/paymongo_webhook.php` file as the single source of truth and rejects other paths. Synthetic local validation passed without a database write or provider request.

The prepared service is not running. No public tunnel was started, no public endpoint was created, and PayMongo was not contacted.

## HTTPS option selected

**Selected for a future, short test window:** Cloudflare Quick Tunnel. It can publish a temporary HTTPS hostname to a local service without an already-owned domain or a Cloudflare account. This makes it the simplest fit for a one-off test on the existing Linux Mint/XAMPP machine. [Cloudflare Quick Tunnels](https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/)

Cloudflare documents that anyone with the generated URL can reach the service, the URL changes when the tunnel is restarted, and Quick Tunnels have no uptime guarantee. Therefore, use one only for a short administrator-approved test window. The local router must continue to deny every path except the webhook route, and the handler's PayMongo signature verification remains required. A named Cloudflare Tunnel can provide a stable hostname but requires a managed domain and additional configuration. [Cloudflare Tunnel setup](https://developers.cloudflare.com/tunnel/get-started/)

ngrok is a viable alternative: its public endpoint forwards to a local service and Traffic Policy can filter paths and requests. It requires its own agent/account setup and policy configuration, which adds steps compared with a Quick Tunnel for this temporary test. [ngrok HTTP/S endpoints](https://ngrok.com/docs/gateway/endpoints/http), [ngrok Traffic Policy](https://ngrok.com/docs/gateway/traffic-policy).

Neither `cloudflared` nor `ngrok` was installed in the local environment. No tunnel was run.

## Private loopback service

Files prepared under `/home/kean/.config/evsu/paymongo-phase3/`:

- `webhook-loopback-router.php` — accepts only the exact path `/student/paymongo_webhook.php` without a query string, then includes the existing application handler. All other paths receive 404.
- `start-loopback-webhook.sh` — masks names found in the application-root `.env` without reading or printing their values, loads only `runtime-database.env` and `provider-test.env`, checks the exact database identity, requires provider requests and live payments to remain disabled, rejects nonblank migration credentials, and binds PHP's local server to `127.0.0.1:18942`. Run it with `bash` because the private file is mode `0600`.

Both files are outside the web root and were mode `0600`; their parent private directory is mode `0700`. The service was started temporarily with the prepared router for local validation and stopped afterward. The launcher was syntax-checked; it was not used to start that temporary validation server.

The persistent provider configuration remained disabled. For local handler validation only, synthetic test values and `PAYMONGO_ENABLED=true` were supplied to the temporary process. `PAYMONGO_TEST_API_REQUESTS_ENABLED=false` and `PAYMONGO_LIVE_PAYMENTS_ENABLED=false` remained false. No actual credential was used.

## Local validation — 12/12 PASS

1. The process configuration accepted the exact isolated database `evsu_paymongo_test_652dc5203f`.
2. Provider API requests and live payments remained disabled.
3. Migration database credentials were absent from the runtime worker.
4. The institutional and historical database names were rejected without connecting to them.
5. The actual runtime database connection, schema/table guard, schema marker 46, and DML-only grant guard passed on the isolated target.
6. The root and unrelated application paths were denied.
7. Student application routes were denied.
8. Query-string variants of the webhook route were denied.
9. GET to the intended webhook path was rejected; the handler requires POST.
10. A synthetic invalid webhook signature was rejected.
11. A validly signed synthetic event with `livemode=true` was ignored.
12. The local checks caused no webhook-event or payment-ledger write.

No tunnel URL or provider response was involved in these tests. The protected institutional database `evsu_petition_system` and historical demonstration database `evsu_phase9_3_demo_a73a36f127` were not selected or modified. No Student Portal UI file was changed.

## Administrator deployment actions

Actual public exposure requires explicit administrator approval. Once approved, the minimum actions are:

1. Install `cloudflared` from an approved source and review the temporary public-access implications.
2. Confirm the private test configuration is appropriate for the approved window and that no institutional `.env`, migration credentials, administration paths, database tools, or other application routes can enter the worker or tunnel.
3. Start the loopback service with `bash /home/kean/.config/evsu/paymongo-phase3/start-loopback-webhook.sh` and confirm it listens only on `127.0.0.1:18942`.
4. Only after explicit approval, run `cloudflared tunnel --url http://127.0.0.1:18942`. Keep the returned HTTPS URL private and register no provider webhook before approval.
5. Verify the public URL forwards only `/student/paymongo_webhook.php`, with all other routes denied, then stop the service and tunnel after the controlled window.

The tunnel command above is a handoff instruction only; it was not executed.

## Authorized merchant operator actions

An authorized adult or institutional merchant-account operator must privately provision the PayMongo test API key and the separate test webhook signing secret in the protected provider file, confirm test-mode GCash availability, and approve the test window. After the administrator approves the endpoint, the operator may register only `checkout_session.payment.paid` in the PayMongo Test-mode dashboard, send a test event, and authorize a controlled test checkout. Keep live payments disabled, use test credentials only, and disable test API requests after acceptance. Do not send credentials in chat. [Webhook testing](https://docs.paymongo.com/docs/webhook-testing), [Webhook setup and signature guidance](https://docs.paymongo.com/docs/developer-tools-webhook-setup-management).

## Exact files created

- `/home/kean/.config/evsu/paymongo-phase3/webhook-loopback-router.php`
- `/home/kean/.config/evsu/paymongo-phase3/start-loopback-webhook.sh`

Temporary local test client `/tmp/paymongo_phase43_local_check.php` was removed after use. No application source, environment file, database record, or Student Portal UI file was modified.

## Results

**PASS:** Cloudflare Quick Tunnel selected for a short approved test window; private loopback router and launcher prepared; 12/12 local route, signature, mode, configuration, and database-isolation checks passed.

**FAIL:** None.

**BLOCKED:** Public tunnel deployment awaits explicit administrator approval and installation of `cloudflared`.

**NOT RUN:** Installing tunnel software, starting a public tunnel, publishing a hostname, registering a merchant webhook, using provider credentials, initiating a provider request or payment, or performing official PayMongo acceptance.
