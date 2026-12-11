# Smart Petition EVSU — PayMongo Phase 4.5 Preflight Report

**Date:** 2026-12-09 (Asia/Manila)  
**Local webhook preflight:** PASS  
**Public HTTPS deployment:** NOT RUN  
**Official PayMongo acceptance:** NOT RUN

## Scope and outcome

This report records the remaining local webhook security preflight after the Phase 4.4 isolated portal acceptance. The existing PHP webhook worker on `127.0.0.1:18942` was inspected. The router correction below was applied, then the automated local route and unsigned-request matrix passed **14/14**. No provider API request, payment, tunnel, database change, or UI change was made.

## Verified checks

- The webhook worker was bound to loopback at `127.0.0.1:18942`; it was already running when inspected.
- The router dispatches only the exact `/student/paymongo_webhook.php` path without a query delimiter. Other paths receive JSON 404 responses.
- The exact webhook path returns 405 to GET, as required by the POST-only handler. An unsigned synthetic POST returns 401.
- PHP lint passed for the router.
- The request matrix verified 404 for `/`, an unrelated student route, an extra path segment, a filename suffix, duplicate slashes, dot segments, an encoded slash, named query strings, and a bare trailing `?` (for GET and POST). It verified 405 for GET on the exact webhook route and 401 for an unsigned POST to that route.
- The unsigned request is rejected before webhook processing. The check did not initiate payment processing or a database write.
- Provider API requests and live payments remained disabled in the isolated test configuration. No credential values were displayed, changed, or used.

## Router correction

Before the correction, the router rejected a nonempty `QUERY_STRING`. A URL ending in a bare `?` has an empty query-string value, so that malformed request passed the router’s query check and reached the webhook handler. GET then received the handler’s 405 response.

The private router now rejects any literal `?` in the request URI using `str_contains($uri, '?')`. The bare-query URL now receives 404. The canonical webhook URL still reaches the handler, where GET receives 405 and an unsigned POST receives 401.

**Modified file:** `/home/kean/.config/evsu/paymongo-phase3/webhook-loopback-router.php`.

## Automated regression results

| Check group | Result |
|---|---:|
| Route and unsigned-request cases | **14/14 PASS** |
| PHP router syntax check | **PASS** |
| Malformed path and query variants | **404 as expected** |
| Exact webhook GET | **405 as expected** |
| Unsigned synthetic webhook POST | **401 as expected** |

These are local loopback results only; they do not establish public HTTPS reachability or PayMongo delivery.

## Pending requirements

- Administrator approval and setup of a short, isolated public HTTPS test window.
- PayMongo Test-mode webhook registration and signed external delivery by the authorized account owner.
- Official Phase 4.7 acceptance against the approved public endpoint.

No public tunnel was started. No provider API call or live/test payment was made. The application UI, payment workflow, and databases were not modified.
