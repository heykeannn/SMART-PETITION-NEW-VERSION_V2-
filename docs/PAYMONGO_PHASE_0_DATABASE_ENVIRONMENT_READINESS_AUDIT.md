# PayMongo Phase 0 — Database and Environment Readiness Audit

**Date:** 2026-12-08 (Asia/Manila)  
**Scope:** Read-only diagnosis and reconciliation plan. No application source, configuration, database row, migration marker, provider setting, checkout, or webhook was changed. The two MariaDB identities were verified with `SELECT DATABASE()` before metadata queries; inspections used `START TRANSACTION READ ONLY` and ended with `ROLLBACK`.

## 1. Executive summary

**Verdict: BLOCKED for implementation on the current institutional or existing 8120 demo database.** MariaDB itself is healthy. The earlier PDO error 2002 resulted from this agent's restricted execution shell denying local socket/network access; the same configured PDO connection succeeds outside that restriction. Direct read-only inventory now confirms that `evsu_petition_system` lacks the mock-session, payment-confirmation, PayMongo session/event, and GPC tables. The private demo database has all those tables, but its PayMongo flag and keys are absent/disabled, its identity does not satisfy the Phase 4.1 adapter guard, and it contains unresolved synthetic attempts. Port 8120 and its 8131 Maya service are not listening at this audit's check.

The next build should use **this current project source** with a fresh, separately named disposable database and private environment overlay. It does not require another application copy. Source integration, migration reconciliation, and test-mode provider acceptance are later work; no PayMongo connection or operational GCash flow is claimed here.

The previous [comprehensive audit](./PAYMENT_SYSTEM_COMPREHENSIVE_AUDIT_REPORT.md) correctly separated active source from private staging but could not inspect live schema because of the same sandbox connection denial. This report replaces that *connectivity/schema uncertainty* with direct observations. The [reset preimplementation audit](./SUPERADMIN_RESET_TRANSACTION_DATA_PREIMPLEMENTATION_AUDIT.md) also used direct read-only inspection; its row counts were historical and have since changed.

## 2. MariaDB connectivity root cause

| Check | Direct result | Classification |
|---|---|---|
| XAMPP/MariaDB process | `mariadbd` is running as the `mysql` user; port 3306 listens on IPv4 and IPv6. | **PASS** |
| Unix socket | XAMPP configuration points to `/opt/lampp/var/mysql/mysql.sock`; the socket exists. | **PASS** |
| PHP driver | `/opt/lampp/bin/php` 8.3.37 has PDO and `pdo_mysql`; its default MySQL socket matches XAMPP. | **PASS** |
| Native app connection | `app/config.php` reads root `.env`; configured host is `127.0.0.1`, port 3306, database `evsu_petition_system`; username and password are present. Outside the restricted shell, PDO authenticates and `SELECT DATABASE()` returns that exact database on MariaDB 10.11.19. | **PASS** |
| Restricted shell | The same PDO call logs error 2002 there; direct Unix socket probing returns `Operation not permitted`, and local TCP probes are denied/blocked. | **FAIL — audit-shell access**, not a database failure |
| `lampp status` in restricted shell | It could not read/remove XAMPP PID files because of permission/read-only filesystem restrictions and reported MySQL stopped. Process, listener, and successful PDO evidence supersede that result. | **NOT VERIFIED as a service indicator** |
| Authentication | Configured credentials work outside the restricted shell. No credential value or password hash was displayed. | **PASS** |

**Root cause:** filesystem/network sandbox restrictions on the audit process produced PDO error 2002. MariaDB does not need starting, reinstalling, restoring, or reconfiguring. No startup command is applicable while it is running. No service state was changed.

## 3. Actual database inventory

The institutional identity was `evsu_petition_system`. The private demo `.env` identified, and the connection confirmed, `evsu_phase9_3_demo_a73a36f127`. The institutional account has `SELECT, INSERT, UPDATE, DELETE` on the institutional schema; the demo account has `ALL PRIVILEGES` only on its named demo schema and no named institutional grant. The latter is isolated by grant scope but is **not** a least-privilege DML-only account. Neither account was used to write in this audit.

| Requested object | Institutional actual | Demo actual | Relevant actual structure |
|---|---|---|---|
| `payments` | **PRESENT** | **PRESENT** | `DECIMAL(12,2)` amount, PHP currency, provider/status/transaction/idempotency/verification fields; PK `payment_id`, unique idempotency key and `(provider,provider_transaction_id)`, FK to `fee_assessments`. Checks require positive PHP amount and paid/refunded rows to have paid/verified timestamps and provider transaction ID. |
| `fee_assessments` | **PRESENT** | **PRESENT** | Petition/revision/amount/currency/status/issued and group-assessment fields; unique `(petition_id,revision_no)` and generated current-issued petition key; FKs to petition, issuing employee, group assessment. Checks require PHP/nonnegative amount and issued timestamp. |
| `group_assessments` | **PRESENT** | **PRESENT** | Group/rate/units/weeks/type/total/student count/status/preparer/publisher fields; unique group ID; FKs to group, faculty, program subject identity, preparer, publisher; computation and issued-publication checks. |
| `group_assessment_workflow_events` | **PRESENT** | **PRESENT** | Event ID, group assessment, `forwarded/returned/published`, actor, reason, timestamp; PK and assessment/actor indexes; FKs to assessment and user. |
| `mock_payment_sessions` | **ABSENT** | **PRESENT** | Demo: payment/student/state/expiry/completion fields; PK/FK on payment, FK to student, `(student_id,state,expires_at)` index. |
| `payment_confirmations` | **ABSENT** | **PRESENT** | Demo: payment/student/reference/amount/PHP/method/paid timestamp; unique payment and reference, student index, payment/student FKs, positive-PHP check. |
| `paymongo_checkout_sessions` | **ABSENT** | **PRESENT** | Demo: payment/local reference/session URL/intent/payment IDs/state/livemode/request snapshot; PK/FK on payment; unique local reference, checkout, intent, and provider payment IDs; state index. |
| `paymongo_webhook_events` | **ABSENT** | **PRESENT** | Demo: event ID PK, payment FK, event type, payload hash, processing state, rejection, timestamps; payment/time index. |
| `group_payment_certification_sequences` | **ABSENT** | **PRESENT** | Demo: year PK and positive next-number check. |
| `group_payment_certifications` | **ABSENT** | **PRESENT** | Demo: group/assessment/snapshot/totals/cashier/status/immutable document fields; unique reference, valid-assessment and document key; group/assessment/cashier FKs and exact-total check. |
| `group_payment_certification_members` | **ABSENT** | **PRESENT** | Demo: `(certification_id,assessment_id)` PK, petition/student/evidence/centavo fields; certification, assessment, petition, student FKs and exact-member-payment check. |
| `group_payment_certification_events` | **ABSENT** | **PRESENT** | Demo: event ID PK, unique event key, certification/actor FKs, certification/time index. |
| `schema_versions` | **PRESENT** | **PRESENT** | `version` PK and `installed_at` timestamp. Actual marker lists are below. |

**PASS — inspected, not inferred from SQL files.** Columns, indexes, foreign keys, and constraint names/types were read from `information_schema` for every present requested table in both selected databases. Institutional payment check clauses were joined by schema, *table*, and constraint name to avoid ambiguity from repeated generated names such as `CONSTRAINT_1`. The common ledger and assessment structures agree with the checked-in core SQL. The eight institutional absences above are direct live findings. The demo objects match the private Phase 4.1 migration 037 and staged GPC design at the inspected structural level; this is not proof of all historical migration steps or data integrity.

At this check the institutional database had **5 payments, 7 fee assessments, 6 group assessments, and 6 group-assessment workflow events**. The demo had **149 payments, 112 fee assessments, 11 group assessments, and 18 workflow events**. These counts are observational snapshots, not test fixtures to mutate or reuse automatically.

## 4. Migration reconciliation findings

**Institutional `schema_versions`, actual:** `1, 2, 8, 10, 11, 12, 13, 15, 16, 17, 19, 20, 21, 22, 23, 24, 25, 26, 27, 29, 30, 31, 32, 33, 34, 35, 39, 40` (maximum 40). `hitpay_payment_attempts`, `hitpay_payment_audit_events`, and `program_subject_petition_availability` actually exist, although current migration markers **41 and 42 are absent**. Subject-identity registry/alias objects corresponding to current 040 exist. Current 043/044 GPC objects are absent. The current 045 isolated mock-executive table is absent and is not an institutional prerequisite.

**Demo `schema_versions`, actual:** `24, 25, 26, 27, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 43, 44, 45`. PayMongo 037, mock 036, and GPC objects exist. Current migration 041 HitPay tables and 042 availability object are absent there. Current-source GPC 043/044 objects and immutable-document columns exist. Demo 045 mock-executive table exists, but its current SQL file leaves marker handling to its separate migration tool. Markers alone cannot prove the demo's entire current-source schema is complete.

**Number collisions:** private staging 039 means *GPC immutable documents*, while current project 039 means *all available petition offerings*. Private staging 040 means *isolated mock executive approval*, while current project 040 means *subject identity deduplication/guards*. Staging 038 GPC became current 043; staging 039 GPC document change became current 044. Replaying a migration by number or copying a marker between these lineages is unsafe. The next unused **project filename number** after current 045 is **046**; this is a planning slot, not permission to apply a migration or stamp a ledger row.

**Reconciliation plan only:** inventory exact objects, data state, SQL definitions, and marker provenance in a future disposable clone; record a reviewed mapping from staging 036–040 to current 039–045. Explain institutional 041/042 object-without-marker drift before any repair. Treat current GPC 043 then 044 as separately reviewed institutional deployment dependencies if that workflow is approved. Keep test-only 045 out of institutional deployment. Design a new additive 046 for PayMongo/shared confirmation dependencies with explicit structural preflight and rollback/recovery strategy; do not blindly `CREATE IF NOT EXISTS` over a mismatched existing table or blindly insert a version marker. No migration was run here.

## 5. Missing schema objects and dependencies

**FAIL — institutional actual:** `mock_payment_sessions`, `payment_confirmations`, both PayMongo tables, and all four GPC tables are missing. The current `app/group_payments.php` history/transaction queries unconditionally join `mock_payment_sessions`, `payment_confirmations`, and `paymongo_checkout_sessions`; they are incompatible with the institutional schema as observed. The current GPC service likewise cannot run there. A future production-safe read model should avoid requiring test-only mock metadata; a provider-neutral confirmation table and PayMongo-specific session/event tables require reviewed additive design. Do not install mock test tables into the institutional schema merely to satisfy a query.

**PASS — demo actual:** the staged PayMongo and shared confirmation objects already exist with uniqueness and FKs. **BLOCKED — ready-to-use claim:** adapter identity guard, absent test credentials/flag, unresolved attempts, marker collisions, and current-source 041/042 gaps prevent treating that DB as a clean PayMongo acceptance target. The checked-in `assets/database/schema/current_schema.sql` is also not an authoritative live inventory: it does not contain the GPC or PayMongo objects seen in the demo and cannot replace direct metadata inspection.

## 6. Demonstration environment readiness

**PASS — intended source and isolation:** `tools/start_maya_demo_app.py` now starts PHP with `-t` pointing to `/opt/lampp/htdocs/SMART-PETITION-BACKUP`, passes a private synthetic environment into the process, and checks that `SELECT DATABASE()` equals an `evsu_phase9_3_demo_<10 hex>` identity before serving. The demo database account is scoped to the named demo schema, with no named institutional grant. Sessions and uploads are directed to private locations. The companion Laravel launcher uses a private SQLite Maya attempt store and loopback service. This describes the launcher and the [last acceptance report](./PAYMENT_SANDBOX_FINAL_WORKFLOW_ACCEPTANCE_REPORT.md), not a currently running 8120 server.

**FAIL — current runtime availability:** independent host listener inspection found MariaDB on 3306 but no listeners on **8120 or 8131**. No HTTP page was fetched and neither launcher was started, because startup could create directories and the Laravel launcher runs a migration. The demo `.env` is owner-only (0600), `APP_ENV=test`, Maya mode sandbox, live payments disabled; its base Maya flag is disabled. A separate owner-only Maya overlay is configured for launcher-time enablement. No provider credential value was displayed.

**FAIL — existing demo as a fresh PayMongo target:** 149 existing synthetic ledger rows include 73 `paymongo_test` rows, of which **21 are pending and 7 processing**; 73 PayMongo checkout-session rows and 30 webhook-event rows already exist. These rows are historical test data, not evidence of an official PayMongo transaction. The private Maya SQLite store has **1 pending and 1 reconciliation-required** attempt among other terminal records. Its existing records must not be reset or repurposed for new PayMongo acceptance. Existing synthetic students/assessments may be useful as read-only reference examples, but a later test must create its own isolated records in a new database and preserve old provider references.

**Recommendation:** reuse the **current project source and guarded launcher pattern**, with a newly provisioned disposable PayMongo test database, separate private session/upload/attempt storage as needed, and a fresh synthetic fixture in a later authorized task. A second application copy is unnecessary. The current demo DB should remain an evidence archive until its unresolved attempts are reconciled through an authorized process.

## 7. PayMongo adapter compatibility

**PASS — reusable staged code contract:** `app/paymongo_payments.php` in the private Phase 4.1 tree provides `paymongo_test_api_request`, `paymongo_checkout_request_payload`, `paymongo_start_checkout`, `paymongo_latest_for_assessment`, `paymongo_has_unsettled_attempt`, `paymongo_owned_checkout`, `paymongo_reconcile_checkout`, `paymongo_test_verify_signature`, `paymongo_test_process_webhook`, and `paymongo_test_confirmation`. It uses a GCash-only PHP-centavo Hosted Checkout request, secret-key Basic authentication, a stored request/idempotency key, exact owner/amount/currency/reference/method checks, raw-body signature verification, event ID idempotency, and a provider-neutral `payments` ledger row after verified success. The Phase 4.1 [report](./PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md) records local mocked contracts and isolated workflow checks; actual PayMongo API/GCash/webhook acceptance is **NOT VERIFIED**.

**FAIL — direct drop-in compatibility:** the adapter is absent from the active tree, and `paymongo_test_enabled()` requires `APP_ENV=test`, `EVSU_PAYMONGO_TEST_ENABLED`, `sk_test_` secret, webhook secret, matching schema, and a DB name `evsu_phase4_test_<10 hex>`. The existing demo is `evsu_phase9_3_demo_<10 hex>`; disabling the identity guard would violate the isolation design. A later implementation must deliberately adapt it to a new, exact PayMongo disposable identity and verify actual connection identity before any provider call. Its existing webhook host/TLS and hosted-checkout URL allowlists must be preserved and reviewed for the new loopback/HTTPS test arrangement.

**PASS — integration points in current source:** `app/petitions.php::student_assessments()` scopes issued obligations to the student; `app/group_accounting.php::payment_obligations()` and `app/group_payments.php::group_payment_summary()` count verified paid ledger rows; `app/group_payment_certification.php::gpc_current_evidence()` requires exact member totals and separate Cashier certification; Accounting approval remains a separate stage. The current student page offers Maya sandbox actions, so PayMongo GCash UI, owned attempt/history links, and provider-specific unavailable/retry states require deliberate changes. `app/group_payments.php` already has PayMongo state joins, but the same queries require missing institutional metadata and need schema-aware behavior. Manual payment race protection from staging must be reconciled with the active Accounting service before PayMongo checkout is enabled.

## 8. Credential configuration plan

**NOT VERIFIED — user's PayMongo keys:** possession is stated by the user. The inspected root `.env`, project examples, private demo `.env`, and existing Maya overlay do not configure PayMongo Public/Secret API keys or a PayMongo webhook signing secret. The demo's `EVSU_PAYMONGO_TEST_ENABLED` is disabled. Key prefix and validity cannot be determined from these locations; no value, substring, API request, or provider authentication check was made.

**PASS — required names from staged adapter:** `PAYMONGO_SECRET_KEY` is required and must be a test key (`sk_test_...`) for this flow; `PAYMONGO_WEBHOOK_SECRET` signs the configured test webhook; `EVSU_PAYMONGO_TEST_ENABLED` is an explicit off-by-default switch. `PAYMONGO_TEST_WEBHOOK_HOST` is optional for the adapter's dedicated HTTPS webhook-host guard. `PAYMONGO_PUBLIC_KEY` is **not consumed by the staged server-side Hosted Checkout adapter** and should be added only if a reviewed feature actually needs it. The API base is pinned to `https://api.paymongo.com` in staging, not selected by an environment value.

**Recommended later location:** an owner-only (0600) PayMongo **test** overlay outside the web root, injected into the process that serves the **current source** after the disposable DB identity guard passes. `app/config.php` uses existing process variables before root `.env`, so this works without putting keys into the institutional root `.env`. Keep webhook secret distinct from API keys. The example file may document empty variable names after implementation, never values. Do not mix live keys, reuse the Maya overlay, enable live mode, or contact PayMongo during Phase 0.

## 9. Exact proposed implementation files

The following is a **future edit plan**, not a record of edits in this audit:

| File(s) | Proposed purpose |
|---|---|
| `app/paymongo_payments.php` | Port/review staged transport, isolated identity guard, checkout reservation/retry, retrieval, signature/event/ledger reconciliation. |
| `student/paymongo_payment_start.php`, `student/paymongo_checkout.php`, `student/paymongo_payment_return.php`, `student/paymongo_webhook.php`, `student/paymongo_payment_confirmation.php` | Port and adapt the five staged owner-scoped routes; keep return informational and webhook authenticated. |
| `student/student_payment.php`, `assets/css/student_payment.css`, and an existing or new student payment JS module only if required | Show GCash test action, owned status/confirmation/history, disabled and retry states while preserving current assessment details. |
| `app/group_payments.php` | Make provider-state/history joins compatible with each deployed schema; avoid a required mock-test table in institutional mode. |
| `app/group_accounting.php` | Reconcile manual OR versus unresolved online-checkout race protection without changing assessment computation. |
| `app/group_payment_certification.php`, `cashier/payment_monitor.php` | Review integration only; no business-rule change expected if verified PayMongo rows enter the shared ledger correctly. |
| `tools/start_maya_demo_app.py` or a reviewed sibling launcher using the same project root | Future private PayMongo overlay/identity guard for a fresh disposable DB; no second app copy. |
| `.env.example` | Empty, disabled test configuration names only; no keys. |
| `assets/database/migrations/046_paymongo_checkout_readiness.sql` (proposed name) | Reviewed additive shared-confirmation and PayMongo metadata schema with exact preflight; preserve existing rows/markers. |
| `tests/phase46_paymongo_contract_acceptance.php` and isolated DB/browser tests (proposed names) | Mock contract first; actual provider test-mode acceptance only after separate authorized environment setup. |

## 10. Proposed migration sequence

1. **Preflight, no writes now:** fingerprint actual current schema, existing data, all markers and version-to-purpose mappings. Preserve the institutional payments/assessment IDs and the demo's unresolved provider attempts.
2. **Future disposable target:** provision a new database with an exact allowlisted PayMongo test identity, restricted runtime credentials, private storage, and current-source schema baseline. Apply current migrations in a reviewed dependency order, accounting for the 039/040 lineage conflict. Validate schema and FKs before adding synthetic data.
3. **Future 046 design:** add `payment_confirmations` and PayMongo session/event metadata to the disposable target with unique references/provider IDs, FKs, and event idempotency. Keep `mock_payment_sessions` optional/test-only by changing unguarded read joins. For a demo database that already has equivalent 036/037 objects, compare every column/index/FK before deciding whether any 046 action or marker is appropriate; do not replay 037 merely because its filename is absent here.
4. **GPC dependency:** current 043 then 044 are required only for the approved GPC workflow on a target lacking those objects. Do not apply test-only 045 to the institutional database. Resolve active 041/042 object/marker drift separately with audited provenance; never insert markers solely to make numbers contiguous.
5. **Acceptance and deployment later:** run isolated contract and provider test-mode acceptance, then plan a separate institutional migration/release only after payment, fee, receipt, reconciliation, and rollback policies are approved. No institutional migration is authorized by this audit.

## 11. Risks and blockers

- **FAIL:** Institutional schema lacks eight requested payment/GPC objects, including three tables referenced unconditionally by current history/monitoring queries.
- **FAIL:** Existing 8120/8131 services are stopped; current demo PayMongo flag/keys are unset, and staged adapter's exact DB guard rejects its identity.
- **BLOCKED:** Existing demo has unresolved PayMongo ledger attempts and Maya SQLite attempts, so its synthetic records cannot be treated as a fresh payment acceptance fixture.
- **BLOCKED:** Migration markers 039/040 mean different things across staging/current lineages; institutional 041/042 objects exist without markers. A blind apply or marker repair could obscure provenance.
- **NOT VERIFIED:** User-held PayMongo key prefixes/validity, merchant GCash enablement, reachable HTTPS webhook, actual provider payloads, and official PayMongo payment/settlement/receipt behavior.
- **NOT VERIFIED:** Whether historical demo `paymongo_test` rows came from any official provider activity. Their presence is database state, not provider acceptance evidence.

## 12. Result classification

| Result | Finding |
|---|---|
| **PASS** | MariaDB, port 3306, PHP PDO MySQL, native authentication, exact selected database checks, current-source demo launcher isolation pattern, provider-neutral core ledger, and direct schema inventories. |
| **FAIL** | Restricted-shell DB access; missing institutional PayMongo/confirmation/GPC objects; stopped demo listeners; staged adapter incompatible with demo identity; active PayMongo configuration absent. |
| **BLOCKED** | Safe implementation on current demo/institutional DB until isolated target and reconciliation plan are executed in a later task. |
| **NOT VERIFIED** | PayMongo credential mode/validity, external API/GCash acceptance, webhook delivery, and provenance of historical test rows. |

## 13. Recommended Phase 1 implementation plan

Use one current-source application with a new guarded disposable PayMongo test database and private environment overlay. First implement/verify the 046 additive schema and schema-aware read models against that isolated target. Then adapt the staged adapter and five routes, add the GCash test UI/history, and preserve student ownership, exact centavo balance, idempotency, webhook signature, Cashier/GPC, and Accounting approval boundaries. Run local mocked tests and authenticated synthetic browser checks before any approved official PayMongo test-mode checkout. Keep the institutional database, existing demo records, Maya store, credentials, and feature flags unchanged until a separate deployment decision.

## 14. Final readiness verdict

**BLOCKED.** The architecture is understandable and the current source can host a later isolated integration, but the current institutional database is missing required objects and the existing demo is not a clean or configured PayMongo test target. Phase 1 should begin only after a separate disposable database and migration mapping are prepared. **PayMongo is not connected or operational in the active project.**

### Evidence inventory

Direct inspection: process/listener/socket/PHP driver checks; root and private demo `.env` status without values; `SELECT DATABASE()`, `information_schema.COLUMNS`, `STATISTICS`, `TABLE_CONSTRAINTS`, `KEY_COLUMN_USAGE`, payment check clauses, `schema_versions`, bounded counts and `SHOW GRANTS` classifications in read-only MariaDB transactions; read-only aggregate query of private Maya SQLite attempt statuses. Source reviewed: `app/config.php`, `app/petitions.php`, `app/group_accounting.php`, `app/group_payments.php`, `app/group_payment_certification.php`, `app/maya.php`, `student/student_payment.php`, staged `app/paymongo_payments.php` and five PayMongo routes, `tools/start_maya_demo_app.py`, `tools/start_maya_laravel_service.py`, `assets/database/schema/current_schema.sql`, current migrations 039–045, and private staging migrations 036–040. Reports reviewed: the four required reports named in the Phase 0 brief. Git status was checked before work; pre-existing changes were preserved.
