# Student Pay Now restoration and Maya sandbox acceptance

**Date:** 2026-12-07 (Asia/Manila)  
**Result:** Pay Now restored and a fresh Maya sandbox payment verified in an isolated synthetic database. Active XAMPP payments remain disabled. Cashier rendering, fresh Group Payment Certification, external webhook delivery, and a live failed-card checkout remain unverified or unavailable as detailed below.

## Root cause and scope

The active XAMPP site loads `student/student_payment.php` from this project, but `maya_is_sandbox_enabled()` returns false for its `evsu_petition_system` database. The active `.env` does not set `MAYA_ENABLED=true` or the other required service settings. Ports 8120 and 8131 were closed at the start of this task. The guard in `app/maya.php` explicitly requires a `evsu_phase9_3_demo_*` database, sandbox mode, credentials, a loopback service URL, and live payments disabled. Thus the previous conditional rendered no Pay Now control in the active runtime. Its published assessment query is provider independent: a read-only query still returned issued assessment 13, PET-2026-0006, for its owner. The malformed active `MAYA_BASE_URL` (`hhttps://...`) is an existing configuration defect, but the current Laravel gateway uses its fixed sandbox endpoint, so it did not cause the missing button.

I reviewed `PAYMENT_PHASE_9_3_2_FINAL_MAYA_SANDBOX_ACCEPTANCE_REPORT.md`, `PAYMENT_PHASE_9_3_LARAVEL_MAYA_SANDBOX_INTEGRATION_REPORT.md`, `STUDENT_PAYMENT_ASSESSMENT_VISIBILITY_REGRESSION_AUDIT.md`, and the payment workflow reports before editing. The project already had the native PHP handoff and the Laravel Maya service. No gateway or payment service was duplicated.

## Changes

- `student/student_payment.php`: unpaid rows now show **Pay Now** plus **View Slip** when the isolated sandbox guard passes. Partial rows show **Pay Remaining Balance** under the existing outstanding-balance policy; this is not offered after an already verified Maya payment. Processing rows show **Check Payment Status**. Paid rows show **View Receipt**. Cancelled assessments have no payment action. When checkout is unavailable, payable rows retain their assessment and slip, with a disabled **Pay Now** button and Cashier guidance. Failed, expired, and cancelled checkouts can be retried in sandbox. Cancelled rows initialize their attempt field before rendering, avoiding an undefined-key warning. The student dashboard layout and sidebar were preserved.
- `docs/screenshots/student_pay_now_*.png`: browser evidence for the authenticated isolated page, confirmation dialog, verified test receipt, cancelled checkout, unavailable gateway, and active login gate.
- This report and its matching knowledge-base copy.

Existing uncommitted work in the repository was preserved. The active `.env`, real student records, live-payment flag, API credentials, financial formulas, approval logic, and database schema were not changed.

## Runtime and isolation

The existing guarded launchers started the Laravel service on `127.0.0.1:8131` and the private demo app on `127.0.0.1:8120`. Both verified the private synthetic database identity, owner-only credential overlay, sandbox mode, private storage, and live payments disabled. The Laravel internal endpoint rejected an unsigned request with HTTP 401. For current-source browser testing, I ran the project code temporarily on `127.0.0.1:8121` with the same isolated `evsu_phase9_3_demo_a73a36f127` database and sandbox overlay. Its database identity was checked before the server started. An isolated synthetic student's password hash was temporarily changed for normal browser login and then restored exactly. No auth or payment guard was bypassed.

The configured return URL still targeted the standard `8120` demo app, which was not running during the `8121` current-source card test. The browser return therefore showed a connection error. The authenticated student used **Check Payment Status** on `8121`; the server independently queried Maya through the existing service and recorded the verified result. This demonstrates the supported reconciliation fallback, not successful return-page delivery in this temporary runtime.

At completion, ports 8120, 8121, and 8131 were closed. The active institutional database had **zero** `maya_sandbox` paid rows and total **PHP 0.00**.

## Fresh sandbox flow and test results

| Check | Result | Evidence |
|---|---|---|
| Published synthetic assessment visible | PASS | Authenticated synthetic student `SYNTH-002` saw assessment 29, SYN 2046, PHP 1,383.04. [Enabled page](screenshots/student_pay_now_isolated_enabled.png). |
| Pay Now and amount confirmation | PASS | Button opened the existing modal; reference, share, verified balance, and total all showed PHP 1,383.04. [Confirmation](screenshots/student_pay_now_isolated_confirmation.png). |
| Legitimate hosted checkout | PASS | Native handoff created Maya checkout `09cf1676-80ab-4d90-98ee-da82ba667d4d` at the allowlisted HTTPS host `payments-web-sandbox.maya.ph`; hosted order total was PHP 1,383.04. Hosted merchant branding was the shared test merchant **PokemonShop / Maya Developers Portal**, not EVSU. |
| Sandbox card payment and independent verification | PASS | An official Maya sandbox test card was submitted. The student status check called the signed Laravel service; its Secret-key provider lookup verified the payment. The page changed from Processing to Paid and outstanding fell by PHP 1,383.04. [Maya sandbox card documentation](https://developers.maya.ph/reference/sandbox-credentials-and-cards). |
| Ledger, duplicate transaction, receipt | PASS for this payment | Isolated payment ID 332 has assessment 29, PHP 1,383.04, PHP currency, provider `maya_sandbox`, paid status, verified timestamp, and provider transaction ID matching the checkout ID. Exactly one ledger row exists for that provider transaction. The student confirmation displays synthetic control reference `MAYA-TEST-332`, clearly marked **not an official receipt**. [Receipt](screenshots/student_pay_now_isolated_verified_receipt.png). |
| Cancelled checkout | PASS | A second checkout on assessment 28 was cancelled at Maya. Server reconciliation marked its attempt `cancelled`; the page showed Checkout Cancelled / Retry Pay Now. It has zero paid Maya ledger rows. [Cancelled state](screenshots/student_pay_now_isolated_cancelled.png). |
| Gateway unavailable | PASS | After stopping the Laravel service, the same published assessments remained visible, and payable rows showed a disabled Pay Now with Cashier instructions. [Unavailable state](screenshots/student_pay_now_isolated_gateway_unavailable.png). |
| Unauthorized access | PASS for login gate and service signature | Unauthenticated requests to the active and private payment pages redirected to student login. Unsigned Laravel internal request returned HTTP 401. [Active login gate](screenshots/student_pay_now_active_login_gate.png). Cross-student checkout was covered by existing server ownership checks but not repeated with a second browser login. |
| Invalid amount, wrong currency, provider mismatch, decline, untrusted checkout host, replay | PASS in existing isolated service suite | `MayaSandboxIntegrationTest`: 8 tests, 33 assertions. A separate live sandbox declined-card checkout was not run. |
| Partial payment action | Code path verified, browser not exercised | `maya_start_assessment_checkout()` computes and charges the verified outstanding cents; the student label is Pay Remaining Balance. It rejects zero balance and a second verified Maya payment. No partial fixture was mutated for this run. |
| Cashier view | Data source verified, UI not exercised for payment 332 | `payment_obligations(33)` returned assessment 29 with PHP 1,383.04 assessed and paid; `cashier/cashier_dashboard.php` consumes this source. A cashier browser session was not established. |
| Group full-payment and certification | Full-payment predicate PASS; fresh GPC BLOCKED | Group 33 had one eligible member, one fully paid obligation, and `group_fully_paid(33)` returned true. **The current project source has no Group Payment Certification module or UI**; it explicitly states that no separate certification record exists. The older private presentation copy does include GPC, and its previous acceptance report records a successful synthetic certification. That historical result does not prove fresh GPC in the current source. |

The isolated Maya attempt store ended with assessment 29 `paid` for 138304 cents and assessment 28 `cancelled` for 138304 cents; the latter has no provider transaction ID or ledger credit. The active database remained unchanged.

## Verification gates

- PHP syntax: `student/student_payment.php`, `student/maya_payment_action.php`, and `app/maya.php` passed `php -l`.
- `git diff --check -- student/student_payment.php` passed.
- Laravel `MayaSandboxIntegrationTest`: **8 passed, 33 assertions**.
- Native financial computation and synthetic PAOS PDF test: passed.
- Direct active-runtime checkout call returned `Maya sandbox checkout is unavailable in this environment.`
- Browser testing exercised login, Pay Now, confirmation, hosted checkout, status reconciliation, receipt, cancellation, and unavailable-gateway rendering in the isolated test runtime.

## Webhook status and remaining blockers

The current Maya path uses signed native-to-Laravel requests and authoritative Secret-key Payment Details retrieval. These are separate from external Maya webhooks. No Maya webhook endpoint or signature verifier was found in the current Laravel routes/controllers, and no external webhook was registered or delivered in this run. **Webhook signature acceptance and delivery are not verified.** No webhook success is claimed.

The active institutional XAMPP runtime correctly keeps checkout disabled by database identity and configuration. A live deployment would require a separately authorized isolated test runtime; it must never write sandbox transactions into the institutional database. The current source also needs a separate, scoped GPC integration before a fresh current-source GPC acceptance can pass. Cashier browser rendering, partial-payment browser behavior, and an actual failed-card checkout remain to be exercised. The temporary `8121` return URL mismatch affected only this test harness; the standard `8120` demo launcher is the configured return target.
