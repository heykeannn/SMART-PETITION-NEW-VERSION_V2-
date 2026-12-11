# Smart Petition EVSU — PayMongo Phase 4.4 Isolated Student Portal Acceptance

**Date:** 2026-12-09 (Asia/Manila)  
**Local isolated portal acceptance:** PASS  
**Public HTTPS deployment:** BLOCKED pending administrator approval and tunnel setup  
**Official PayMongo provider acceptance:** NOT RUN

## Outcome

The existing native PHP application was served locally from its current source with a temporary, isolated runtime configuration. A synthetic student authenticated and reached the existing Payment Assessment page. The PayMongo GCash test confirmation modal opened and displayed the synthetic assessment amount. The modal was canceled; checkout was not submitted.

No actual PayMongo API request or payment was initiated. The public endpoint was not deployed. This report records local application and webhook launcher acceptance only; it does not represent official PayMongo provider acceptance.

## Local endpoints and database

- **Student Portal:** `http://127.0.0.1:8140/student/student_payment.php` (loopback port **8140**; synthetic student authentication required).
- **Webhook worker:** `http://127.0.0.1:18942/student/paymongo_webhook.php` (loopback port **18942**).
- **Database:** `evsu_paymongo_test_652dc5203f`.
- **Schema marker:** **46**.

The portal runtime and webhook worker used separate process configurations and the same isolated database. Read-only verification confirmed the actual database identity and marker 46. The runtime database account passed the application grant guard: its grants are scoped to the isolated target and limited to the accepted runtime privileges (`SELECT`, `INSERT`, `UPDATE`, `DELETE`, and `EXECUTE`); no global or protected-database grants were accepted. The institutional database `evsu_petition_system` and historical demonstration database `evsu_phase9_3_demo_a73a36f127` were not selected or changed.

## Portal configuration and safeguards

The local portal used the existing application source, with no separate application copy. Its temporary launcher masked environment variable names from the application-root `.env` before loading the private runtime database and provider configuration, preventing institutional `.env` fallback. The launcher checked the exact isolated database identity and kept migration credentials out of the runtime.

Sessions and uploads used separate directories under `/tmp/evsu_paymongo_phase44_portal/`; the parent, session, upload, and launcher permissions were `0700`. The private provider configuration remained outside the web root with restrictive permissions. Its actual API and webhook credential fields were blank, `PAYMONGO_TEST_API_REQUESTS_ENABLED=false`, and `PAYMONGO_LIVE_PAYMENTS_ENABLED=false`. Process-only synthetic values enabled the test-mode interface for this local browser check; they were not merchant credentials.

## Browser acceptance and UI preservation

The browser completed the synthetic student login and loaded Payment Assessment from the existing Student Portal. The page displayed the EVSU header and logo, student profile menu, sidebar navigation, assessment table, and existing **View Slip** action. The assessment and history tables remained in the existing layout. The GCash confirmation modal displayed the test-mode notice, assessment amount, remaining balance, and PayMongo Hosted Checkout method.

The **Continue to Payment** action was not selected. The modal was canceled. Browser request inspection found no checkout-start request or request to PayMongo's API host. Existing payment history contained a failed synthetic transaction; therefore, the conditional **View Receipt** action was not rendered in this fixture. Its application markup and business rules were not changed.

### Payment-specific CSS correction

The browser check exposed a scoping defect in `assets/css/student_payment.css`: existing payment button, notice, and modal rules were inside the 480-pixel media block. At desktop width the GCash modal appeared unstyled. The stylesheet was corrected to close the mobile block after the table container, apply the existing payment styles at all widths, and keep the minimum table width inside the mobile media block. This restores the already-defined payment presentation; it does not redesign the Student Portal. The corrected modal was verified in the desktop browser.

### Screenshots

- Payment Assessment: `/opt/lampp/htdocs/SMART-PETITION-BACKUP/.playwright-mcp/paymongo-phase44-payment-assessment-desktop.png`
- GCash confirmation modal: `/opt/lampp/htdocs/SMART-PETITION-BACKUP/.playwright-mcp/paymongo-phase44-gcash-modal-desktop.png`

## Webhook launcher validation

The existing private launcher was executed and bound only to `127.0.0.1:18942`. Local synthetic checks returned:

- `GET /` — **404**.
- `GET /student/student_payment.php` — **404**.
- `GET /student/paymongo_webhook.php` — **405** (POST required).
- `POST /student/paymongo_webhook.php?x=1` — **404**.
- Unsigned synthetic `POST /student/paymongo_webhook.php` — **401**.

The launcher started with the exact isolated database target, blank migration credentials, and provider API/live switches disabled. No tunnel or public URL was started.

## Files modified or created

**Source file modified in Phase 4.4:**

- `assets/css/student_payment.css` — corrected the scope of existing payment-specific styles.

**Acceptance artifacts created:**

- `.playwright-mcp/paymongo-phase44-payment-assessment-desktop.png`
- `.playwright-mcp/paymongo-phase44-gcash-modal-desktop.png`
- `/tmp/evsu_paymongo_phase44_portal/start-portal.sh`
- `/tmp/evsu_paymongo_phase44_portal/sessions/` and `/tmp/evsu_paymongo_phase44_portal/uploads/`

The existing `student/student_payment.php`, PayMongo adapter, payment routes, financial rules, and payment ledger code were not modified in Phase 4.4. PayMongo source files already shown as modified or untracked in the working tree were pre-existing from earlier phases.

## Results

**PASS:** Synthetic student authentication; Payment Assessment access; GCash test modal display; desktop payment styling after the narrow CSS correction; loopback-only portal and webhook listeners; isolated database identity, schema marker 46, and runtime grants; private configuration and provider request safeguards; webhook route restriction and unsigned-request rejection; Student Portal layout preservation.

**FAIL:** None.

**BLOCKED:** Public HTTPS deployment requires explicit administrator approval and installation of Cloudflare Tunnel. The Student Portal port 8140 must remain private; only the dedicated webhook route may be exposed for an approved test window.

**NOT RUN:** Checkout submission, actual provider API connectivity, live payment, merchant webhook registration or delivery, and official PayMongo acceptance. The conditional View Receipt action was not displayed because the synthetic history row was failed.

## Remaining authorized actions

An administrator must approve the public test window, install Cloudflare Tunnel from an approved source, and expose only the dedicated webhook handler through the loopback router. The Student Portal and unrelated application routes must remain private. An authorized adult or institutional merchant-account operator must privately configure test-only credentials and register the approved test webhook after endpoint approval. No credentials should be sent in chat.
