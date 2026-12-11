# PAOS Staging Acceptance Test Guide

**Prepared:** 2026-11-30  
**Staging status:** Database and local application are isolated and running. End-to-end student testing is **blocked** until an academically verified BSIT subject and eligible student curriculum assignment are available.

## Staging instance and isolation

| Item | Staging value / result |
|---|---|
| Browser URL | `http://127.0.0.1:8765/` |
| Employee login | `http://127.0.0.1:8765/employee/employee_login.php` |
| Student login | `http://127.0.0.1:8765/student/student_login.php` |
| Accounting assessment page | `http://127.0.0.1:8765/accounting/accounting_assessments.php` |
| Database | `evsu_paos_025_026_20261130_093849_47729c` |
| Migration status | Schema 26; Migration 025 applied, then Migration 026, on this clone only |
| Active database | `evsu_petition_system`, schema 24; unchanged |
| App copy | `/tmp/evsu-paos-staging-20261130-093849-47729c/app` |
| Staging upload and PAOS storage | `/tmp/evsu-paos-staging-20261130-093849-47729c/private/uploads` |
| Session files | `/tmp/evsu-paos-staging-20261130-093849-47729c/private/sessions` |
| Staging DB login | Scoped to the staging database; an access attempt to the active database was denied |

The clone came from a fresh protected backup at `/tmp/vscode-agent-codex-sandbox-EEqWkN/paos-025-026-f2364c4a3fb7/active-before-migrations.sql` (mode `0600`, 177,443 bytes; SHA-256 `9e1c7437a1bca09b1c04b56956060d570a2358f116dee6394a651d217c8f7a50`). Restore and both migrations passed; the clone reached schema 26 with 89 foreign keys and no orphan values. The active database remained at schema 24.

The staging copy has no `.env` file. The active `.env` was not changed. The app runs on loopback port 8765 with a separate session directory, a separate upload/PAOS storage tree, and an isolated application key. SMTP host and sender are empty, and curriculum document import is disabled in this test instance. No email, OTP, or external notification delivery is configured. The one existing PAOS PDF referenced by the cloned database was copied to private staging storage; its SHA-256 matches the cloned revision record. New petition uploads and generated PDFs remain in staging storage.

The browser successfully loaded the staging employee login screen. An unauthenticated request to the protected Accounting assessment route redirected to employee login. No authenticated browser workflow result is claimed.

## Test accounts

Five synthetic employee accounts were inserted only into the staging clone for the existing roles: Department Head, Accounting, Campus Director, VPAA, and President. They use synthetic employee names and are not production employees or signatures. Their usernames and generated shared temporary password, plus the staging DB credential, are in this owner-readable file:

`/tmp/evsu-paos-staging-20261130-093849-47729c/private/credentials.txt` (mode `0600`; parent directories mode `0700`).

Open the employee login URL above, enter the relevant `paos_...` username and the listed temporary password, and select **Login**. Use a separate browser profile or private window for each role when checking role transitions. Do not reuse these credentials in the active app.

**Student petitioner account:** not created. The source audit found no eligible verified BSIT curriculum mapping and therefore no honest way to assign a student to a test subject. Do not use cloned real student accounts or infer a curriculum assignment.

## BSIT curriculum and test subject

No test curriculum/subject can currently be selected from verified records. BSIT curriculum ID 1 is inactive, has no verified admission cohort, has 0 of 52 subject records marked verified, and has no verified prerequisite relationships. The previous read-only audit found:

- Group 12 (`IT 343A` / IT Electives) has no exact authoritative curriculum definition.
- Group 13 (`CCNA 323` / Connecting Networks) has no exact authoritative curriculum definition.
- Group 21 (`IT 383A` / Systems Integration and Architecture 2) has a nonmatching candidate from an inactive, differently versioned curriculum; it is also mixed lecture/laboratory and must not be assigned a guessed multiplier.

Groups 12, 13, and 21 were not changed. No student curriculum mappings, prerequisite proofs, or test subjects were invented. Before student acceptance testing, an authorized academic owner must verify the applicable BSIT curriculum/cohort, subject identity, units and single LEC or LAB classification, prerequisite evidence rules, and eligible isolated test students. A mixed or ambiguous subject remains blocked pending an approved calculation rule.

## Browser acceptance sequence

Once the academic test records above have been approved and provisioned in staging, use only the isolated test accounts and staging payment mechanism:

1. **Student submission:** Sign in at `/student/student_login.php` with the staging student number and password provisioned by the academic test-data owner. Select the verified subject and term, provide the required prerequisite proof, submit, and confirm the petition and group retain the same `curriculum_subject_id`.
2. **Department Head approval:** Sign out; sign in with the staging Department Head username. Open the eligible group, assign the staging test instructor, and approve. Confirm initial PAOS V1 appears with one generated control number and the student/subject/instructor/Department Head data.
3. **Accounting calculation:** Sign in as staging Accounting and open `/accounting/accounting_assessments.php`. Confirm the assigned instructor rate is the Accounting-managed value, units and classification come from the verified curriculum record, and eligible petitioner count is correct. Enter the authorized number of weeks and confirm the preview updates.
4. **Publish assessment:** Check the displayed calculation against `hourly rate × units × weeks × subject multiplier`; verify total and each allocated student amount. Publish through the assessment page. Open PAOS and verify V2 uses the published snapshot and shows formula inputs, total, petitioner count, and each amount.
5. **Test payment:** Using the existing isolated test payment mechanism, record the applicable student payments. Do not use online payment integration. Confirm incomplete or unverified payments prevent advancement.
6. **Accounting approval:** Verify all required payments, then explicitly approve as Accounting. Confirm payment verification alone did not approve or forward the group. Confirm V3 is visible and the group moves to Campus Director.
7. **Campus Director:** Sign in as the staging Director, view the eligible V3 document, approve, and confirm V4 and forwarding to VPAA.
8. **VPAA:** Sign in as VPAA, view the eligible V4 document, approve, and confirm V5 and forwarding to President.
9. **President:** Sign in as President, view V5, approve finally, and confirm V6 is finalized with all actual staging approver names and the published financial snapshot.
10. **View/Download and integrity:** At each role’s eligible stage, use the authorized PAOS View and Download controls. Verify PDF opens/downloads, the response uses `application/pdf`, the correct inline/attachment disposition, and the stored SHA-256 integrity check passes. Confirm the control number remains unchanged from V1 through V6.
11. **Negative checks:** In staging only, verify unpaid/part-paid advancement, payment-only approval, duplicate approval, skipped stage, and a role without access are blocked.

Expected logical revision sequence: **V1 Department Head approval → V2 Accounting assessment publication → V3 Accounting approval → V4 Campus Director approval → V5 VPAA approval → V6 President final approval.**

### Calculation reference

The authoritative rule remains:

```text
Total = Accounting-managed instructor hourly rate × verified curriculum units × Accounting-entered weeks × subject multiplier
LEC multiplier = 1.15; LAB multiplier = 1.20
Individual payable amounts = total allocated across eligible petitioners using deterministic centavo allocation
```

For comparison only, a verified LEC case with rate PHP 200.44, 3 units, 6 weeks, multiplier 1.15, and 8 petitioners yields raw PHP 4,149.108, published PHP 4,149.11, allocated as 7 × PHP 518.64 and 1 × PHP 518.63. The corresponding LAB illustration at 1.20 yields raw PHP 4,329.504, published PHP 4,329.50, allocated as 6 × PHP 541.19 and 2 × PHP 541.18. These are calculation references, not a claim that those inputs match an approved BSIT subject or instructor.

## Remaining blockers and readiness

- **Student UAT blocked:** no academically verified applicable BSIT curriculum, cohort, subject classification, prerequisite rules, or eligible test student is available. The manual sequence cannot safely start at student petition submission until those records are approved and provisioned in staging.
- **Authenticated browser UAT pending:** only the login page load and unauthenticated route redirect were observed. The workflow, week-preview interaction, authenticated document routes, download headers, and six-revision browser journey have not been browser-tested.
- **Deployment not ready:** active database remains schema 24 and must not receive migrations until separately authorized. Curriculum readiness and authenticated browser UAT are still outstanding.

Staging server restart command, if needed:

```bash
/opt/lampp/bin/php /tmp/evsu-paos-staging-20261130-093849-47729c/start.php
```

The running staging instance is local to `127.0.0.1:8765`; keep it available for manual inspection and stop it when acceptance work is complete. Do not point it at the active database or active upload path.

**Staging setup: READY for isolated employee login and page inspection. Full PAOS user acceptance: BLOCKED pending verified academic test data. Deployment readiness: NOT READY.**
