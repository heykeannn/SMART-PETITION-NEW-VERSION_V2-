# Cashier Published Assessment / Student Visibility Investigation

**Date:** 2026-12-07  
**Project:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Outcome:** The reported missing assessment is explained by different authenticated students and different application/database environments; the active owner-scoped query is correct. Acceptance also found and corrected one payment-action visibility defect in the isolated presentation copy only. No project application source, active database, active `.env`, or Phase 9.2 candidate was changed.

## Findings

The active XAMPP database contains the exact cashier assessment shown in the report:

| Record | Verified value |
|---|---|
| Group reference / ID | `PET-2026-0006` / 28 |
| Group assessment ID | 8 |
| Individual fee assessment ID | 13 |
| Petition / subject | 23 / CCNA 223 — Routing and Switching Essentials |
| Student ID / number | 13 / `TEST.12333` (TEST Student) |
| Individual assessment | PHP 27,216.00, `issued`, paid PHP 0.00 |
| Published at | 2026-12-06 17:26:59 UTC |

The same active student ID 13 also owns individual assessment 12 for CCNA 323, PHP 13,392.00, fully paid. Thus both the older paid assessment and PET-2026-0006 belong to the **same** TEST.12333 account in the active database. The student screenshot supplied in the issue shows another name; the shared browser session was also authenticated as **Other Petitioner**, student `SYN-ACTUAL-3c9e039d`, in the private demonstration database. It is not student ID 13 and cannot see that student’s assessment.

## Runtime and database comparison

| Runtime | Application / URL | Database and schema | Payment configuration |
|---|---|---|---|
| Institutional XAMPP project | Project root, `http://127.0.0.1/SMART-PETITION-BACKUP/` (Apache port 80) | `evsu_petition_system`, schema marker 42 | `APP_ENV=local`; Maya is not enabled in this environment |
| Isolated Maya presentation | `/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207`, `http://127.0.0.1:8120/` | `evsu_phase9_3_demo_a73a36f127`, schema marker 39 | Saved private `.env` has Maya disabled; approved launcher overlays sandbox-only values at runtime |
| Maya service | Laravel service, `http://127.0.0.1:8131/` | Private SQLite attempt ledger under `/home/kean/.local/share/evsu/payment_phase_9_3/` | Sandbox mode, live payments false, loopback-only |

The reported root cashier record does not exist in the private presentation database. The isolated browser student’s own payment page displayed the private demo’s PET-2026-0001 / SYN 106 paid assessment, not PET-2026-0006. This confirms a dataset/runtime mismatch as well as different student identities.

## Query and ownership review

`student_assessments()` in [`app/petitions.php`](../app/petitions.php) joins `fee_assessments` to its petition and selects only `p.student_id=?` with `a.status='issued'` (or cancelled rows when explicitly requested). The payment page obtains the authenticated account’s `student_id` in [`app/student_data.php`](../app/student_data.php). Maya attempt lookup is also scoped by authenticated student ID and assessment ID. The assessment slip handler repeats the same student-owned query before returning a document. No missing join, incorrect publication filter, or stale schema assumption was found for the root database’s issued assessment.

Cashier publication is represented by the `issued` individual fee row; it did not create a group-only assessment without a student share. The database contains exactly one individual fee assessment for petition 23. No repeated publication or financial mutation was performed.

## Maya availability

The “Online payment is currently unavailable” text is expected on the original XAMPP application: its active institutional database and project `.env` are not the isolated Maya demo, and Maya remains disabled there by design. Do not enable it in the active environment.

I started the existing private presentation and Laravel sandbox launchers, authenticated as its synthetic student, and inspected the rendered Payment Assessment page. Its saved `.env` remained `MAYA_ENABLED=false`; runtime sandbox enablement came only from the existing private, permission-checked credential overlay. Laravel runtime configuration showed sandbox enabled, live payments false, loopback return URL, private attempt database, and the configured key pair present (key values were not displayed). The first rendered isolated student page showed “Record Maya test payment” on an already fully paid assessment. This was a private-copy UI defect: its Maya attempt control was not gated by positive outstanding balance. I added an explicit non-cancelled and positive-outstanding-balance guard to the private presentation copy. After restarting both services and authenticating again, the page showed the same paid assessment, receipt/slip access, payment tracker and history, with no Maya payment/reconciliation action. The action remains eligible for outstanding assessments; the positive-balance checkout path was not exercised. The private services were stopped after inspection. No external payment was initiated.

The isolated demo uses a synthetic paid assessment, so this browser pass did not exercise the positive-balance checkout button or complete another Maya payment. No fresh cashier publication was created because the reported record is already issued, and creating a new financial test record was unnecessary to resolve the ownership/runtime mismatch.

## Authenticated browser evidence

- The shared browser session initially contained a synthetic Cashier session in the private presentation runtime. Its rendered Cashier Dashboard included existing published demo assessments, not the institutional PET-2026-0006 record.
- After authenticating as private synthetic student `SYN-ACTUAL-3c9e039d`, the rendered Payment Assessment page displayed only that student’s own fully paid private demo assessment, group progress, and transaction history. No other student’s fee row was shown.
- [Before screenshot](./acceptance-evidence/private-demo-student-payment-before.png) shows the isolated paid-assessment action defect. [After screenshot](./acceptance-evidence/private-demo-student-payment-after.png) shows the authenticated page after the private-only correction; the paid row has no payment action.
- These screenshots document the separate private demo runtime, not the active PET-2026-0006 account.

## Acceptance results

| Check | Result | Evidence / limitation |
|---|---|---|
| PET-2026-0006 owner and issued amount traced | **PASS** | Active DB: student 13 / TEST.12333, assessment 13, PHP 27,216.00, issued, PHP 0.00 verified |
| Existing paid CCNA 323 linked to same root student | **PASS** | Active DB: student 13, assessment 12, PHP 13,392.00 paid in full |
| Screenshot student/runtime compared | **PASS** | Shared browser student was private demo student `SYN-ACTUAL-3c9e039d`; private DB differs from root DB |
| Student retrieval ownership and issued-state filters inspected | **PASS** | Query requires authenticated `p.student_id`; cashier publication produced an individual issued row |
| Private demo Maya isolation/configuration checked | **PASS** | Existing private launchers started; sandbox overlay applied only at runtime, live payments disabled; services stopped |
| Fully paid demo assessment has no Maya payment action after correction | **PASS** | Authenticated before/after browser screenshots; page still exposes its paid receipt/slip and history |
| Authenticated private student page inspected | **PASS** | Rendered page contains only the private student’s own paid demo assessment; screenshot linked above |
| Cross-student HTTP attempt against active PET-2026-0006 | **BLOCKED** | Active root student credentials/session were not available in the shared browser, and the assessment is absent from the isolated database. Server-side query is owner-scoped; no active account/password was reset to force this check. |
| Fresh cashier publication / repeat-publication idempotency | **NOT RUN** | Existing assessment is already published; no new financial rows were created because no code defect was indicated |
| Positive-balance Maya Pay Now browser flow | **NOT RUN** | Private student fixture is already fully paid; no new assessment or external payment was needed for diagnosis |
| Active-root online Maya action | **EXPECTED OFF** | Maya is deliberately disabled in the institutional runtime; isolated launchers must be used for Maya sandbox |

## Access instructions

To see PET-2026-0006, use the **same active XAMPP application/runtime that displays its Cashier Queue** and authenticate as its owner, student number `TEST.12333` (student ID 13). The Payment Assessment page should then show both the fully paid CCNA 323 assessment and the issued CCNA 223 assessment. Do not use the private presentation account or assume same names/subject codes imply same account.

For sandbox-only demonstration, use the existing private launchers from two terminals. The student accounts/data there are synthetic and separate from the institutional database; they cannot show PET-2026-0006. Maya must remain disabled in the original XAMPP environment.

**Terminal 1 — Laravel Maya sandbox service**

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ENV=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207/.env \
python3 tools/start_maya_laravel_service.py
```

**Terminal 2 — isolated synthetic PHP application**

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ROOT=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207 \
python3 tools/start_maya_demo_app.py
```

Open `http://127.0.0.1:8120/`. Stop each service with `Ctrl+C`. The private launchers enforce the sandbox endpoint, loopback services, private database/storage, and runtime-only credential overlay.

## Changes and remaining limitations

- Project application source: **none**.
- Private presentation copy: `student/student_payment.php` received one narrow positive-outstanding-balance guard on its Maya attempt action. This does not alter its payment state or ledger behavior.
- Database rows / active `.env`: **none**.
- Phase 9.2 candidate: **untouched**.
- Project deliverables for this task: this report and the before/after rendered-browser evidence screenshots.
- Obsidian copy: `/home/kean/Documents/EVSU_Knowledge/CASHIER_PUBLISHED_ASSESSMENT_STUDENT_VISIBILITY_FIX_REPORT.md`.

The actual active-owner browser session could not be authenticated using the supplied shared browser, so visibility for student 13 is confirmed by the issued owner row and the production query path, not by a browser session as that active account. The user should verify by opening the Payment Assessment page within the same XAMPP instance as the Cashier Queue and signing in as `TEST.12333`. No evidence supports changing application code or financial data.
