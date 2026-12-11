# PAOS Final Pre-Deployment Verification

**Audit date:** 2026-11-30  
**Deployment readiness:** **NOT READY**

## Summary

The native XAMPP PHP/database path is available again. Read-only inspection confirms the active database is `evsu_petition_system`, PHP 8.3.37, MariaDB 10.11.19, and schema version 24. Migration 025 is not applied. The current Group 21 PAOS revision is present and passes the application’s path and SHA-256 verifier. Current PHP syntax checks pass for the PAOS workflow, accounting, and document route files.

The six-revision/five-role lifecycle was already exercised successfully against an isolated database in `PAOS_FINAL_INTEGRATION_VERIFICATION.md`; it was not repeated. Browser verification of authenticated document delivery remains blocked because this browser has no authorized employee session or isolated test accounts. Both document URL modes redirected to the login page, so no PDF response was returned and response headers could not be verified over HTTP.

## Active schema and stored documents

| Check | Current result |
|---|---|
| PHP / database | PHP 8.3.37; MariaDB 10.11.19-MariaDB |
| Active database | `evsu_petition_system` |
| Latest recorded schema version | 24 |
| Migration 025 | **Not applied**; version 25 is absent from `schema_versions` |
| Current `paos_document_versions` assessment uniqueness | `uq_paos_assessment` still exists |
| Current stage uniqueness | `uq_paos_stage(paos_id, workflow_stage)` still exists |
| Existing revision/approval/file uniqueness | `uq_paos_version`, `uq_paos_approval`, and `uq_paos_file` are present |
| PAOS source/snapshot/stage checks and foreign keys | Present, including all four PAOS version foreign keys |
| PAOS document records | One record: Group 21, control `EVSU-PAOS-2026-000001`, current V1 / Department Head stage, `in_progress` |
| Registered revisions | One record: V1 / stage 1, 139,803 bytes |
| Storage permissions | PAOS directory `0700`; stored PDF `0600` |
| V1 integrity | **PASS** — actual SHA-256 `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d` matches stored metadata; file size matches |

Migration 025 remains necessary for the V2 assessment preview and V3 Accounting approval revision to coexist. The active schema still enforces one revision per workflow stage and one version per assessment. Consequently, the new Accounting approval revision cannot be considered deployable against this schema. No migration or database write was performed.

## Financial computation audit

The existing calculation is `assessment_total()` in `app/group_accounting.php`. It uses integer cents and half-up cent rounding. Connected behavior in `save_group_assessment()` and `publish_group_assessment()` was reviewed; the calculation was not changed.

| Value or rule | Existing system source | Difference from the reference example |
|---|---|---|
| `LAB.` | Subject identity/code and title are available to the system; there is no lecture/laboratory calculation branch in this assessment formula. | The label does not activate a lab-specific multiplier. |
| `200.44` | For hourly basis, the rate comes from the assigned instructor’s `faculty_profiles.hourly_rate`; a posted rate override is ignored. Fixed basis uses the Accounting-entered group total instead. | The reference number is not hardcoded and was not confirmed against Group 21’s instructor profile. |
| First `3` | Subject units are available from the curriculum identity query, but `assessment_total()` does not multiply by units. | No unit multiplier is used by the current formula. |
| Second `3` | Teaching hours are entered by Accounting in the assessment form and stored as `group_assessments.teaching_hours` for hourly basis. | This value is not necessarily derived from subject units or a timetable. |
| `6` | No weeks multiplier is present in `assessment_total()` or the connected save/publish path. | No existing system source for six weeks was found. |
| `1.15` | No applicable charge multiplier or additional fee is applied. The Accounting view explicitly states no additional fees are added. | No existing system source for a 1.15 charge was found. |
| `/ 8` | The eligible petitioner count is computed from active enrolled members when the draft is saved and revalidated at publication. | Eight is dynamic and must match the group’s eligible petitioners; it is not a constant. |
| Per-student allocation | Published total cents are divided over eligible students; remainder cents are assigned one at a time to the first rows. `fee_assessments` are the published amounts. | The displayed PAOS per-student amounts reflect those issued rows and can differ by one cent when a remainder exists. |

For the reference expression, `200.44 × 3 × 3 × 6 × 1.15 = 12,447.324`, while the reference shows PHP 12,448.00. Dividing the unrounded product by eight is PHP 1,555.9155, while the shown share is PHP 1,556.00. The example therefore implies a rounding or charge rule not represented by the existing calculation. Its operands’ meanings and official rounding policy remain unconfirmed. **No financial rule should be changed until Accounting confirms the authorized formula and the sample discrepancy in writing.**

The existing PAOS output uses the actual hourly rate and entered applicable hours, or the published fixed total, then displays the published total and individual issued shares. It does not introduce the sample’s unit, week, or 1.15 multipliers.

## HTTP and browser verification

The integrated browser reached the running Apache/PHP app. Direct requests for Group 21 `paos_document.php` in both `mode=view` and `mode=download` redirected to `/employee/employee_login.php`; the final page response was HTML with status 200. This confirms the unauthenticated route does not expose the stored PDF. It does not verify authenticated document delivery.

| Requested check | Result |
|---|---|
| Department Head PAOS visibility | **Not verified in browser.** No Department Head browser session/test account was available. Source scopes Department Head visibility to the user’s department. |
| Accounting visibility before approval | **Not verified in browser.** No Accounting browser session/test account was available. Source permits Accounting to view an existing generated PAOS (`current_version > 0`), including the active Group 21 V1. |
| Authorized View / Download | **Not verified over HTTP.** Both unauthenticated requests were redirected to login. The prior isolated CLI integration exercised endpoint view/download for authorized approver roles and returned integrity-checked PDF bytes; that is not browser-session evidence. |
| Correct PDF response headers | **Not verified over HTTP.** The endpoint source sets `Content-Type: application/pdf`, inline/attachment `Content-Disposition`, `Content-Length`, private no-store caching, `nosniff`, PAOS status, and SHA-256 headers. Browser requests received login HTML, not these PDF headers. |
| Role-based access | **Partially verified.** Source authorization rules were reviewed; prior isolated CLI checks allowed approver roles and denied Student/Faculty. Current browser behavior only verified the unauthenticated redirect. |
| Automatic revision visibility after approvals | **Previously verified in isolated workflow, not repeated.** The prior run generated V1–V6 and served the latest eligible revision. Current active Group 21 has only V1, so there are no later active revisions to inspect. |

The prior isolated integration report also records checksum corruption rejection and generation-failure retry. These tests were not repeated because no source changed after that report. No workflow action, notification, email, approval, payment, or document mutation was performed in this audit.

## PHP syntax

Native XAMPP PHP syntax validation passed for:

- `app/paos.php`
- `app/paos_pdf.php`
- `app/petitions.php`
- `app/group_accounting.php`
- `paos_documents.php`
- `paos_document.php`
- `workflow.php`
- `accounting/accounting_assessments.php`
- `accounting/accounting_payment.php`

No subsequent implementation source changes were made, so the previously passed isolated lifecycle tests were not repeated.

## Files changed and remaining blockers

Created this report only: `docs/PAOS_FINAL_PREDEPLOYMENT_REPORT.md`. Existing broad uncommitted changes were preserved. The active database, historical approvals, payment records, control numbers, and PAOS files were not modified.

Remaining blockers:

1. Migration 025 must be reviewed and applied only in an authorized maintenance window with a verified backup and recovery procedure. It was not applied here.
2. Accounting must confirm the official financial formula, multiplier meanings, and rounding discrepancy before any calculation changes.
3. Authenticated HTTP/browser verification requires authorized isolated Department Head and Accounting test sessions. It should cover pre-approval visibility, view/download responses and headers, and role denial without using production credentials or fabricating production approvals.

**Final deployment readiness: NOT READY.** The active schema is incompatible with the new append-only Accounting approval revision, Accounting’s formula confirmation is outstanding, and authenticated browser delivery remains unverified.
