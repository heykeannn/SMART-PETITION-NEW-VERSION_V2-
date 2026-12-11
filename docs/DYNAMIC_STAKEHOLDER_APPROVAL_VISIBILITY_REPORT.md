# Dynamic stakeholder approval visibility

Date: 2026-12-03 (Asia/Manila).

## Status

Dynamic routing implementation is installed in the shared checkout. **108 authenticated isolated browser checks and 28 database assertions passed. Production acceptance is incomplete:** campus-boundary confirmation and a manually authenticated localhost Director session are unavailable. No production petition was approved, no production account was changed, and no production migration was applied.

## Exact root cause and live findings

1. **The current live blocker is the unconfigured campus boundary.** The previous implementation requires `DIRECTOR_CAMPUS_SCOPE_MODE=single_campus` and a nonempty `DIRECTOR_CAMPUS_NAME`. The configured environment returns `ready=false`. Consequently the Director dashboard withholds records and the queue/action/PAOS guards deny access before stage routing. Department NULL normalization alone cannot clear this guard.
2. **The production account correction already exists.** At the start of this task, `test_director` was active, User 27 / Employee 14, role `campus_director`, department NULL, auth_version 3. Employee 4 also has NULL department. No additional account correction was needed or performed here.
3. **Eligibility logic was duplicated.** Director dashboard, executive dashboard helper, shared queue, Director details, approval service and PAOS authorization separately interpreted preceding approvals, current stage, terminal status and historical decisions. The Director used its own query, while the shared queue used `MAX(sequence_no)` candidates and separate filtering. This could produce disagreement between visible records and actionable records when workflow state was inconsistent.
4. **PAOS history had a confirmed role-list defect.** Executive pages rendered Version history links, but `paos_documents.php` admitted only Department Head, Accounting and Super Admin. Authenticated synthetic Director access returned **HTTP 403, “You do not have access to this page.”**
5. Existing stakeholder search/status/pagination controls lacked handlers, and footers displayed static totals and page counts. These controls now operate on the authorized records actually returned.

Targeted inspection of `evsu_petition_system` found no campus/institution mapping columns or campus table. Campus ownership cannot be inferred from a NULL department or a PAOS template name. A confirmation question and manual localhost Director-login request were presented; both remain unanswered.

### Current live regression record

| Field | Actual read-only result |
|---|---|
| Group/reference | 22 / EVSU-G-658A8BA09A08 |
| Subject/department | CCNA 323 / department 1 |
| Status | under_review |
| Department Head | Sequence 1, approved, Employee 1 |
| Accounting | Sequence 2, approved, Employee 3 |
| Current pending step | 3, Campus Director |
| Payment readiness | Fully paid |
| PAOS | EVSU-PAOS-2026-000002, V3, current stage 2, in_progress |
| Authenticated localhost visibility | **Blocked: manual login and confirmed campus boundary unavailable** |

The actual localhost Director URL redirects the shared browser to Employee Login. This is recorded separately from isolated browser success. The real group remains unapproved at Stage 3.

## Corrected role/access policy

- **Department Head:** existing department restrictions, original-evidence/prerequisite verification, and instructor assignment requirements remain unchanged.
- **Accounting:** existing Department Head-approved group, assessment, publication, payment and explicit approval services remain unchanged.
- **Campus Director:** no employee department filter. Authorized campus scope is checked independently; account creation/My Profile retain their existing department-free Director behavior.
- **VPAA and President:** no department filters. Their existing institutional role authority applies to this application instance. If institution mapping metadata is introduced, access fails closed until supported mappings exist.
- **All executive roles:** active authenticated role, correct sequential stage, complete role-matched preceding approvals, nonterminal review state, and existing payment readiness are required to act. The actual authenticated employee is recorded as approver.
- Authorized historical role decisions remain accessible to existing and newly created stakeholder accounts. History provides no second approval form.

### Campus/institution boundary limitation

The current model supports a **confirmed single-campus deployment**. A deployment owner must first establish that the entire database exclusively belongs to that campus. Then administrator-controlled configuration can name the campus and enable single-campus mode. Scope is shared by all eligible groups; no per-subject or per-petition configuration is required.

The active environment was not changed while confirmation is outstanding. Multi-campus/multi-institution assignment resolution is not implemented by this schema. Synthetic metadata probes demonstrated that unsupported scope mappings deny disclosure and actions; they do not prove real mapped multi-campus routing. No scope boundary was bypassed to make a test pass.

## Dynamic implementation

[executive_group_visibility](../app/petitions.php) is the shared read/action predicate. It derives eligibility from the complete committed approval sequence, expected roles, group status and existing `group_fully_paid()` service. Missing/gapped or later unexpected stages cannot produce an actionable executive row. Existing decisions grant authorized historical access while keeping actions unavailable.

[executive_approval_dashboard](../app/petitions.php) now serves all three executive roles, including Campus Director. It supplies both summary/counter rows and shared queue records. Pending petitioner counts reuse `eligible_group_members()` so active enrollment eligibility agrees with existing financial/payment checks.

Director details, final approval writes and PAOS access use the same predicate. Approval writes revalidate inside the existing locked transaction. No routing depends on employee creation dates, employee IDs, department IDs, subject codes, academic terms or references.

PAOS history now admits authorized executive roles and limits its registry/search/pagination to groups allowed by that same policy. Existing retry, correction and management rights remain restricted to their original roles.

## Files modified

| File | Targeted change |
|---|---|
| [app/petitions.php](../app/petitions.php) | Shared executive eligibility, dashboard/queue rows and final-write revalidation. |
| [app/campus_scope.php](../app/campus_scope.php) | Active executive role checks and fail-closed handling of unsupported institutional metadata. Existing campus boundary guard retained. |
| [app/paos.php](../app/paos.php) | Shared executive document authorization; scoped executive history registry. |
| [workflow.php](../workflow.php) | Executive queue/history uses shared authorized records; Department Head/Accounting query behavior retained. |
| [campusdirector/campusdirector_dashboard.php](../campusdirector/campusdirector_dashboard.php) | Replaces independent query/counters with shared service. |
| [campusdirector/view_petition.php](../campusdirector/view_petition.php) | Shared scope, detail and action eligibility. |
| [vicepresident/vicepresident_dashboard.php](../vicepresident/vicepresident_dashboard.php), [president/president_dashboard.php](../president/president_dashboard.php) | Scope-error display and working shared table controls. |
| [paos_documents.php](../paos_documents.php) | Authorizes scoped executive history access using existing layout and controls. |
| [assets/js/stakeholder_dashboard.js](../assets/js/stakeholder_dashboard.js) | Existing search/status/pagination controls filter authorized rows; real totals replace static footer values. |

Tests added: [fixture/database assertions](../tests/test_dynamic_stakeholder_visibility.php), [authenticated setup](../tests/test_dynamic_stakeholder_prepare_browser.js), [multi-stakeholder browser flow](../tests/test_dynamic_stakeholder_visibility_browser.js). Other working-tree changes were preserved. No financial formulas, prerequisite/OCR services, payment implementation, PAOS template or database schema were modified.

## Actual focused regression results

Isolated database: `evsu_dynamic_approval_20261203`, cloned from the earlier synthetic profile-test database. Private uploads/sessions were used. Primary browser server: `127.0.0.1:8098`; port 8099 exercised missing campus configuration. These results are separate from XAMPP localhost acceptance.

| Coverage | Actual result |
|---|---|
| New account receives older pending petitions | Newly created Director completed the required password change and immediately saw the existing eligible synthetic group. |
| New petitions after stakeholder creation | Super Admin created two authorized batches after the Director account; pending synthetic petition/evidence fixtures were added afterward. Both followed the existing approval services without manual routing. |
| Multiple departments/programs/terms | Departments 1 and 9, programs 1 and 9, terms 1 and 2, subject identities 101 and 110. |
| Multiple batches of one exact subject/term | Existing batch 101 and new batch 110 shared subject identity 101/term 1; applications and PAOS documents remained independent. |
| Accounting routing | Actual Department Head approval, Accounting calculation/publication, payment verification and explicit Accounting approval were performed through authenticated HTTP handlers/buttons. Publication alone did not route to Director. |
| Simultaneous pending groups/counters | Director displayed three independent pending groups, three affected eligible petitioners and one historical group. Table/queue/search/status filters agreed. |
| Full executive sequence | Actual Director, VPAA and President approval buttons completed new batch 110 in order; pending queues/counters advanced after each commit. |
| Rejection and independence | Actual Director Reject action changed only batch 111; older pending batch 101 remained available. |
| History and documents | Actual dashboard Open, View PAOS, Download PDF and Version history clicks passed for all three executive roles. Each authorized history page displayed V1–V6. Earlier-stage registry records stayed hidden from VPAA/President. |
| Unauthorized/premature/duplicate access | Department Head cross-department details, PAOS and forged approvals were rejected. Premature President approval and duplicate executive decisions were rejected. Inactive/nonexecutive scope checks failed closed. |
| Campus/institution boundaries | Missing campus configuration: 5 browser checks; unsupported campus metadata: 5; unsupported institutional metadata: 9. Scope probes were removed from the isolated schema afterward. |
| PAOS integrity | New batch generated V1–V6 under its own control number. Actual approver IDs/names, stage links and PDF hashes matched. Existing PAOS rows/PDFs and historical financial/payment/approval rows remained unchanged. |

**Totals:** 6 authenticated setup checks + 63 workflow checks + 14 actual link/download/history checks + 5 missing-scope checks + 9 institution-boundary checks + 5 campus-boundary checks + 6 final counter checks = **108 browser checks passed**. **28 database assertions passed.** Ten PHP files and three JavaScript files passed syntax checks; focused editor diagnostics reported no errors.

Existing student OCR/submission regression results were reused. New pending academic records were explicit synthetic fixtures, with synthetic original PDFs subsequently verified by authenticated Department Head services. This run does **not** claim a new student OCR/upload-browser test. All new approval/payment records were created by the existing authenticated application services. Test harness selectors and waits were corrected for the existing Department Head button label and dashboard count-up animation; that animation was preserved.

## Screenshot evidence

Authenticated isolated application screenshots:

- [Director: three simultaneous pending batches](screenshots/dynamic_stakeholder_visibility/01_director_multiple_pending.png)
- [VPAA: newly routed pending batch](screenshots/dynamic_stakeholder_visibility/02_vpaa_pending.png)
- [President: newly routed pending batch](screenshots/dynamic_stakeholder_visibility/03_president_pending.png)
- [Director: authorized PAOS V1–V6 history](screenshots/dynamic_stakeholder_visibility/04_director_paos_history.png)

Live environment evidence: [localhost authentication gate](screenshots/dynamic_stakeholder_visibility/05_live_authentication_gate.png). This screenshot is **not** an authenticated production dashboard test.

## Production integrity and acceptance

Ordered full-row SHA-256 fingerprints match the protected pre-task baseline for all ten production tables checked: users, employees, petition_groups, petitions, petition_approvals, group_assessments, fee_assessments, payments, paos_documents and paos_document_versions. Production DML/DDL was not performed.

Authentication, active status, CSRF, role/actor matching, department protection for Department Heads, payment readiness, group locking, transactional rollback and duplicate prevention remain enforced. Production group 22 and PAOS V3 are unchanged. No plaintext passwords are included in this report.

**Required production acceptance steps:**

1. Confirm whether `evsu_petition_system` exclusively serves EVSU Ormoc City Campus. If multiple campuses exist, establish authoritative employee/group campus relationships before enabling access.
2. After exclusive-campus confirmation, configure `DIRECTOR_CAMPUS_SCOPE_MODE=single_campus` and `DIRECTOR_CAMPUS_NAME="EVSU Ormoc City Campus"` in administrator-controlled deployment configuration. No database migration is needed for the confirmed single-campus mode.
3. Complete manual Campus Director login in the opened localhost Employee Login tab. Verify group 22 appears in its pending dashboard, shared queue, details and authorized PAOS history/download. Do not approve the live petition just to test visibility.
4. Complete any additional production stakeholder acceptance through authorized sessions. Synthetic full-route results do not substitute for this live acceptance.

The task must remain **production acceptance blocked**, not fully complete, until the required campus scope and authenticated live visibility are verified.

## Rollback

Pre-task source copies, isolated results and a task-specific reverse patch are protected under `/home/kean/evsu-dynamic-approval-20261203-pbz13hn7/`. The reverse patch dry run passed. Review subsequent edits before applying it; preserve unrelated working-tree changes.

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
patch -p1 -R --dry-run -i /home/kean/evsu-dynamic-approval-20261203-pbz13hn7/dynamic-visibility.patch
# Apply only after reviewing the dry-run output:
patch -p1 -R -i /home/kean/evsu-dynamic-approval-20261203-pbz13hn7/dynamic-visibility.patch
```

No production database restoration is required for this task. Preserve existing accounts, approval history and PAOS files. If deployment campus settings are subsequently added, review their rollback separately; none were added during this task.
