# Smart Petition EVSU — PayMongo Phase 4.6 Deployment Readiness

**Date:** 2026-12-09 (Asia/Manila)  
**Local deployment preflight:** PASS  
**Public deployment:** BLOCKED / NOT STARTED  
**Official PayMongo acceptance:** PENDING

## Readiness summary

The local webhook route is prepared for a future approved test window. This review did not start a tunnel, contact PayMongo, access credential values, initiate a payment, or modify application code or a database. The latest available Phase 4 source reports in `docs/` are Phases 4.1 through 4.4; no Phase 4.5 or 4.6 report existed before this report was created.

## Verified current state

- **Webhook listener:** PHP is listening on `127.0.0.1:18942` with the private loopback router. The Student Portal is not the intended public target.
- **Router:** only `/student/paymongo_webhook.php` without any query delimiter is dispatched. Malformed paths return 404. The completed Phase 4.5 local suite passed 14/14; that suite was not repeated for this readiness report.
- **Cloudflare:** `cloudflared` is installed at `/usr/local/bin/cloudflared`, version `2026.12.0`. No Cloudflare tunnel process is running. There is no `~/.cloudflared` configuration directory. The documented Quick Tunnel method does not require a named-tunnel configuration, but it still requires an approved window before public exposure.
- **Isolated test configuration:** non-secret settings identify `APP_ENV=test`, `PAYMONGO_MODE=test`, and the exact isolated database `evsu_paymongo_test_652dc5203f`. `PAYMONGO_ENABLED`, `PAYMONGO_TEST_API_REQUESTS_ENABLED`, and `PAYMONGO_LIVE_PAYMENTS_ENABLED` are all `false`.
- **Credentials:** the readiness output was limited to non-secret settings; credential values were not displayed, changed, or used.

## Deployment readiness decision

**Local preflight is ready. Public deployment is not authorized or active.** No public hostname or endpoint has been issued, no webhook has been registered, and external HTTPS delivery has not been validated. A Quick Tunnel URL would be publicly reachable by anyone who obtains it; it must be handled as temporary and private during an approved test window.

## Administrator handoff

When the administrator approves a specific test window:

1. Keep the service bound to `127.0.0.1:18942`; use the existing worker and router.
2. Start the documented Quick Tunnel only for that window, forwarding to `http://127.0.0.1:18942`. Do not expose the Student Portal, administration routes, configuration files, or database services.
3. Verify the generated HTTPS URL reaches only `/student/paymongo_webhook.php`; confirm unrelated paths and query-string variants remain denied.
4. Keep the tunnel URL private. Stop the tunnel and local worker after the approved window.

The handoff command is `cloudflared tunnel --url http://127.0.0.1:18942`. It is documentation only and was not run.

## Authorized PayMongo account owner handoff

After the administrator approves and verifies the endpoint, the authorized account owner should:

1. Use **PayMongo Test mode** and register the approved HTTPS endpoint ending in `/student/paymongo_webhook.php`.
2. Subscribe only to `checkout_session.payment.paid`, as specified by the Phase 4 preparation reports.
3. Retrieve the endpoint’s **test webhook signing secret** and store it privately in the isolated provider configuration. It is distinct from the test API key. Do not send either value in chat or place them in global settings.
4. Keep all provider settings in the isolated test worker. Enabling test checkout or test API requests requires explicit approval for that window; live payments must remain disabled. Turn test requests back off afterward.

## Phase 4.7 acceptance requirements — pending

Phase 4.7 should be considered complete only after an approved test window verifies all of the following and records the evidence:

- The public HTTPS endpoint presents a trusted certificate and forwards only the exact webhook route; the Student Portal and unrelated paths remain private or denied.
- PayMongo Test mode delivers a correctly signed `checkout_session.payment.paid` event and the handler returns the expected successful response.
- Invalid/unsigned signatures are rejected; replay or duplicate delivery does not double-credit; live-mode events are rejected or ignored according to the handler’s contract.
- Any database-backed acceptance evidence confirms the isolated test database only, expected idempotent event/payment effects, and no changes to protected databases. Do not run destructive fixture resets without the documented exact-target and synthetic-data safeguards.
- Test API requests are disabled after acceptance, live payments remain disabled, and the tunnel and temporary service are stopped.
- The report records endpoint scope, test-mode event outcome, response status, isolated database effects, and cleanup, without including credentials or the private tunnel URL.

## Remaining blockers

- Administrator approval for temporary public exposure.
- Public HTTPS tunnel startup and external route validation.
- Authorized owner’s Test-mode webhook registration and private signing-secret setup.
- Signed external webhook delivery and the remaining Phase 4.7 acceptance evidence.

No tunnel, provider request, payment, credential value display/change/use, application/UI change, or database modification occurred during this review.
