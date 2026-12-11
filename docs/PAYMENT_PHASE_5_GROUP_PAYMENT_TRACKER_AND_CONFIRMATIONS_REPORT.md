# Payment Phase 5 — Group Payment Tracker and Payment Confirmations

**Date:** 2026-12-05 (Asia/Manila)  
**Implementation location:** private Phase 4.1 staging only  
**Disposition:** **Phase 5 isolated implementation and local acceptance passed; not deployed.**

## Executive result

Phase 5 adds provider-neutral group payment summaries to the existing Student Payment Assessment page, a Cashier Payment Monitoring view, student-owned and Cashier-authorized payment transaction history, and downloadable system payment-confirmation PDFs. The work reuses the existing `payments` ledger, published individual fee-assessment snapshots, existing provider metadata, and existing `payment_confirmations` rows. Group totals are derived on read; no second payment ledger or mutable aggregate table was added.

The implementation and tests ran only in `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205` against its disposable synthetic Phase 4 database. No active application code or active database records were modified. There is no new Phase 5 migration. Migrations 036 and 037 remain test-only and were not applied to the active database. No PayMongo network request, real GCash transaction, email, official receipt, or Group Payment Certification was created.

Fresh in-scope acceptance evidence: **151 behavior/browser assertions passed** (63 Accounting/Cashier/approval/PAOS regression + 54 PayMongo contract regression using injected transports + 15 Phase 5 group/payment assertions + 19 authenticated browser assertions). Nine PHP syntax checks and one JavaScript syntax check also passed, for **160 fresh passing checks total**. No unresolved test failures or blocked in-scope staging checks remain. External PayMongo/GCash acceptance remains deferred.

## Documentation and baseline

Read and reused:

- `PAYMENT_PHASE_3_3_FINANCIAL_WORKFLOW_DEPLOYMENT_REPORT.md`
- `PAYMENT_PHASE_4_STUDENT_PAYMENT_AND_MOCK_PROVIDER_IMPLEMENTATION_REPORT.md`
- `PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md`

No standalone PAOS background-watermark report was present under `docs/`; the Phase 4.1 report records that PAOS layout/watermark work was preserved. The Phase 4.1 private staging tree was verified and reused. Its `.env`, credentials, generated test identities, private storage, and test database were not included in the patch.

The runtime database identity was checked from the staging application connection before tests: `APP_ENV=test`, selected database matched the exact unique `evsu_phase4_test_<10 hex>` identity, and the active database name was explicitly rejected. The existing test schema marker was 37. The Cashier financial workflow was enabled only in the isolated CLI/HTTP process for compatibility tests; PayMongo was exercised through injected contract transports, not through the external API.

## Implementation

### Student Payment Assessment

The existing page now presents a per-published-assessment group tracker containing group reference, subject, assigned instructor, eligible snapshot member count, fully paid/unpaid member counts, fully-paid-member completion percentage, group assessment, verified collections, group outstanding balance, and the authenticated student's own assessed/paid/outstanding amounts. The tracker exposes group aggregates only; it does not render other petitioners' individual balances or transactions. An accurate empty state is shown where there is no valid published assessment snapshot.

The existing page also contains student-owned transaction history with an internal unique `EVSU-PAY-##########` reference, provider/manual reference where present, group and subject, amount, method, status, initiation and verification times, and confirmation actions. Provider metadata distinguishes expired and unresolved attempts from pending, failed, cancelled, refunded, and verified/paid records.

### Cashier Payment Monitoring

A Payment Monitoring navigation item and read-only view were added using the current Cashier layout. Cashier can search by group reference or subject, filter derived Unpaid/Partially Paid/Fully Paid statuses, inspect published groups and their eligible obligation rows, and inspect that group's payment history, provider/manual references, verification times, and authorized confirmation documents. It does not add or change payment, assessment, approval, or certification actions. Route access continues to require the existing Cashier role; detail and confirmation lookups are server-scoped to the published group/payment relationship.

### Derived calculation rules

- Eligible members come from issued `fee_assessments` associated with the published `group_assessment_id`; the computed row count must equal the saved `group_assessments.student_count`, otherwise the read model fails closed.
- Only PHP-denominated payment rows with `status='paid'` and non-null `verified_at` count toward verified collections.
- Each member is fully paid only when their own verified ledger total covers their issued snapshot amount. Group outstanding is the sum of individual non-negative balances; completion is fully-paid members divided by eligible snapshot members.
- Calculations use integer cents through the existing money helpers. Pending, processing/unresolved, failed, cancelled, expired, and refunded attempts do not reduce the balance.
- The Phase 4 mock and PayMongo adapters continue sharing the existing payment ledger. Manual Accounting payment rows remain included and their original receipt references are displayed separately.

### Payment confirmation documents

Student and authorized Cashier routes render inline and downloadable TCPDF documents only for paid, verified PHP transactions. Documents include a unique confirmation reference, petition group, authorized student details, subject, assessment amount, payment amount, remaining balance, method/provider, transaction and institutional receipt references when present, and verification time. Existing provider confirmation references are reused; manual-payment document references are deterministic from the unique ledger payment ID and require no confirmation-row insertion. Repeated viewing/downloading does not create records.

Mock and PayMongo test documents are labelled **SIMULATED TEST PAYMENT CONFIRMATION — NOT AN OFFICIAL UNIVERSITY RECEIPT — NO FUNDS TRANSFERRED**. A system confirmation is not represented as a university-issued receipt. Existing official manual receipt references are preserved, not fabricated or replaced. Confirmations do not alter PAOS, petition approval, or Group Payment Certification state.

## Files changed in private staging

- `app/group_payments.php` — derived group summary, ownership-scoped student tracker/history/confirmation queries, Cashier history read model, status display, internal reference.
- `student/student_payment.php` — tracker and transaction-history sections on the existing page.
- `student/payment_confirmation.php` — provider-neutral owner-scoped PDF view/download while retaining the prior mock confirmation URL.
- `assets/css/student_payment.css` — scoped tracker/history presentation.
- `cashier/components/cashier_sidebar.php` — Payment Monitoring navigation.
- `cashier/components/cashier_header.php` — synchronized to the current active header presentation (no redundant profile icon; existing dropdown retained).
- `cashier/payment_monitor.php` — searchable/filterable Cashier group summary and detail/history view.
- `cashier/payment_confirmation.php` — Cashier-authorized confirmation view/download.
- `tests/phase5_group_payment_acceptance.php` — rollback-only group calculation, status, privacy, and confirmation assertions.
- `tests/phase5_prepare_browser_fixture.php` — synthetic-only browser credential setup in private storage.
- `tests/phase5_browser_acceptance.cjs` — authenticated Student/Cashier browser assertions and screenshot capture.

Existing Accounting computation, payment verification, provider adapters, approval handlers, PAOS generation, prerequisite/OCR workflow, and historical document files were not modified by Phase 5. No schema migration or schema dump change was made for Phase 5.

## Test results

| Suite | Fresh result | Evidence |
|---|---:|---|
| Existing Accounting → Cashier publication, manual/mock payment, sequential approvals and PAOS V1–V6 regression | **63 PASS** | Private log `phase5-accounting-cashier-paos.log`; exact 8-member computation, six PAOS versions, unchanged control number, PDF hashes, signatories and snapshots; payment alone did not create Accounting approval. |
| PayMongo provider contract/security regression | **54 PASS** | Private log `phase5-payment-provider-regression.log`; injected transports only, including concurrent duplicate webhook delivery settled once, replay idempotency, exact amount/currency/reference, isolation, expiry, retry, Cashier read view, and no official receipt. No external API request was made. |
| Phase 5 group/payment acceptance | **15 PASS** | Fresh synthetic eight-member assessment inside a single transaction that was rolled back. Zero, one, three, and eight paid members; pending/failed/cancelled/refunded exclusion; expired/unresolved display; mixed manual/mock/provider totals; group/member balance equality; exact cents; student ownership; Cashier read model; repeated confirmation no duplicate rows; no official receipt reference. |
| Authenticated Student/Cashier browser acceptance | **19 PASS** | Separate synthetic authenticated sessions through normal login. Student tracker/history, other-member confirmation denial, Student-to-Cashier denial, owner PDF view/download, PDF signature, Cashier monitoring/detail/history and authorized download, invalid Cashier payment ID rejection, no duplicate Account Settings sidebar link, preserved dropdown access, and zero errors on target pages. |
| PHP syntax | **9 PASS** | All changed/new PHP implementation and test files. |
| JavaScript syntax | **1 PASS** | `node --check tests/phase5_browser_acceptance.cjs`. |

### Test iterations and disposition

An initial Phase 4 regression invocation was correctly stopped by its existing guard because the staging `.env` upload path was inside the document root. The regression was rerun with a mode-700 private external upload directory; all 63 assertions then passed. An early Phase 5 assertion also exposed that the raw assessment `status` field shadowed the derived group payment status; the read model now preserves that source value separately as `assessment_status`, and the final 15-check run passes. Screenshot review also found the reused staging header/sidebar lagged the active Cashier presentation. The private staging copy was synchronized (remove duplicate sidebar Account Settings and profile icon; retain dropdown Account Settings), and the existing dropdown script was included on the new page; authenticated browser checks then verified the corrected behavior. The unfiltered browser run found only the existing login page's default favicon 404; after normal authentication, the Student Payment and Cashier target pages have no console errors or page exceptions. These corrected setup/implementation iterations are not counted as final acceptance passes; final results are recorded in the table above.

### Financial acceptance evidence

The published synthetic eight-member assessment total was PHP 4,149.11: seven shares of PHP 518.64 and one of PHP 518.63. The 15-check Phase 5 suite verified the shares sum exactly to the stored published total, verified collections sum exactly to PHP 4,149.11 at full payment, all eight members then count fully paid, and group outstanding equals the sum of member balances at partial payment. The existing six-week synthetic fixture and formula were not interpreted as a new institutional duration policy; the six-versus-eighteen policy remains unresolved and unchanged.

### Screenshots and PDF evidence

Actual authenticated browser captures and generated PDF are retained with mode 600 inside the private evidence directory:

- `student-group-tracker.png` — SHA-256 `4010ea035df0355021fe1ae1037a831649c18b6d82f6ae3e4c902050785109f3`
- `student-transaction-history.png` — SHA-256 `fab06cb3372355c4dfd87bc1214334ed46f0650fb7007ee5956140e55e99155c`
- `cashier-group-payment-detail.png` — SHA-256 `e66cc89329d48044161467c585be49889263f494218f4e7927ba1d2f6280be77`
- `student-payment-confirmation.png` — SHA-256 `95fe02d9e8130376f974412a812afd3abde5bc39733594e69b88c093ea99e432`
- `payment-confirmation.pdf` — SHA-256 `e9b31bd993f416d33273bbd0516cda503298cc54fe1bbbaf880fec3013abe075`; `pdftotext` confirmed the simulated/no-funds/no-official-receipt warning and required confirmation fields.

Evidence directory: `/home/kean/.local/share/evsu/phase3_staging/phase4-private-storage-20261205/`. Synthetic browser credentials, test logs, and screenshots remain private and are not copied to `docs/` or the Obsidian vault.

## Patch and deployment compatibility

Sanitized cumulative patch: `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/artifacts/PAYMENT_PHASE_5_GROUP_PAYMENT_TRACKER_AND_CONFIRMATIONS.patch`  
SHA-256: `98f7748a17d90cd18f7fa15876a0acd50169465314371365cdcab9bdd3d75c27`  
Mode: `0600`; 30 repository-relative paths.

The patch is cumulative because the active project baseline predates the accepted private Phase 4/4.1 payment foundation on which Phase 5 depends. It includes that foundation plus Phase 5 changes; migration files 036 and 037 remain explicitly test-only. `.env` files, credentials, synthetic password fixtures, personal data, private evidence and absolute-path patch headers are excluded. Secret-pattern and path sanitation checks passed. `patch --dry-run -p1` passed against the latest active source tree; the patch was **not applied**.

The patch is a review artifact, not deployment authorization. Do not apply it to the active application/database as part of this phase. In particular, do not apply migrations 036/037 to the active database and do not enable mock payments or PayMongo.

## Safety, limitations and readiness

- All database writes from regression fixture creation were to the disposable synthetic test database. The Phase 5 state matrix used a transaction and rolled it back. The browser fixture changed only a synthetic test user's password in that disposable database.
- The active database and active application business logic were not used for tests or modified. Only this requested report is added to the active project tree.
- The final active Git worktree reports 410 changed/untracked entries. No cleanup, reset, revert, or checkout was run; the Phase 5 staging patch was only dry-run. The task's only active-project write was this report; existing application/worktree changes were preserved.
- No Phase 5 database migration was needed; no migration 038 exists or is proposed.
- Existing manual Accounting payments, Cashier publication, financial formula, rate snapshots, official five-stage approval hierarchy, and PAOS V1–V6 behavior passed the focused regression.
- External PayMongo API and actual GCash account acceptance remain **NOT TESTED / DEFERRED** because the merchant account is awaiting approval and no test credentials/webhook endpoint were configured. The 54-pass PayMongo suite used injected local contract transports and is not provider certification.
- The system-generated confirmation is not a university official receipt. Institutional authorization for official receipt issuance remains outside this implementation.
- Group Payment Certification remains **NOT IMPLEMENTED** and is reserved for Phase 6. No approval, PAOS revision, or certification is triggered by full payment.
- One unfiltered browser run observed the existing login page's browser-default `/favicon.ico` 404; the tested authenticated Student/Cashier target pages had no console errors or page exceptions.

### Result classification

- **PASS:** 160 fresh checks (151 behavior/browser assertions and 10 syntax checks).
- **FAIL:** 0 unresolved in-scope implementation or acceptance failures.
- **BLOCKED:** 0 in-scope local staging tests.
- **NOT TESTED:** External PayMongo API/GCash checkout and provider-delivered public HTTPS webhook.
- **NOT IMPLEMENTED:** Group Payment Certification and production provider activation, intentionally reserved/out of scope.

**Phase 5 readiness:** isolated implementation and acceptance are complete. It is ready for review as a private staging deliverable only. It is not deployed or production-ready; external PayMongo acceptance, a separate deployment authorization, and a future migration/deployment review remain prerequisites. Stop here; Phase 6 is not started.
