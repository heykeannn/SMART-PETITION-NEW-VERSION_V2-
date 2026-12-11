# Campus Director Approval Visibility

Date: 2026-12-03 (Asia/Manila)

## Actual result

**Root cause confirmed; scope protections fixed and isolated tests passed. Production account correction is awaiting authenticated Super Admin access.** No production account, petition, approval, payment, or PAOS record was changed. The live petition has not been approved by this task.

## Exact live findings

Petition **EVSU-G-658A8BA09A08**, group **22**, is CCNA 323, subject ID **12**, department **1 — Computer Department**, term **5**, status `under_review`.

| Approval | Committed record | Actor | Timestamp, UTC |
|---|---|---|---|
| Department Head, sequence 1 | Approval 45, approved | Employee 1 | 2026-12-02 20:45:15 |
| Accounting, sequence 2 | Approval 46, approved | Employee 3 | 2026-12-02 23:59:38 |
| Campus Director, sequence 3 | No decision yet | Not assigned to a previous employee | Pending |

The approved prefix is complete and the existing payment checks return fully paid. `current_workflow_step(22)` returns **3**. No workflow reset or additional Accounting action is required.

| Account | User / employee ID | Role and status | Department scope |
|---|---|---|---|
| **bern torres**, username `test_director`, employee number `Test` | User **27**, Employee **14** | `campus_director`, active, password-change flag 0 | **9 — Department of Information Technology** |
| Existing `demo.director.ormoc` | User **5**, Employee **4** | `campus_director`, active, password-change flag 1 | NULL; existing legacy behavior has no department filter |

**The visibility failure is department 9 versus department 1.** The Campus Director dashboard and detail page correctly filter by the new account's saved department. Account creation date is not part of their queries. Approval records store the actual actor after a decision; there is no pending sequence-3 row tied to Employee 4. That account and its historical records were preserved, and its NULL scope was not copied to the new account.

Live PAOS: **EVSU-PAOS-2026-000002**, current version **3**, workflow stage **2**, `in_progress`. V1 references Department Head approval 45; V2 captures Accounting publication; V3 references explicit Accounting approval 46. No Campus Director revision exists yet, as expected.

## Minimal source correction

The mismatch must be corrected through authenticated employee management. Investigation also confirmed an adjacent scope inconsistency: the shared queue treated Campus Directors as unscoped, its POST relied on an optional department argument, and `paos_can_view()` did not restrict Campus Directors by their saved department. A read-only permission check confirmed Employee 14 could previously qualify for the out-of-department PAOS even though the dashboard hid the petition.

Changed only:

- [Approval service](../app/petitions.php): independently enforce a scoped Campus Director's saved department before approval, including shared-queue POSTs with no department argument.
- [PAOS authorization](../app/paos.php): apply the Director's saved scope before allowing access to decisions/documents.
- [Shared queue](../workflow.php): apply the same department filter to scoped Campus Directors.
- Added [focused authenticated browser test](../tests/test_campus_director_visibility_browser.js) and [database assertions](../tests/test_campus_director_visibility.php).

The Campus Director dashboard/design, sequential routing, financial calculations, PAOS templates, and historical revisions were not changed. No migrations were created or executed. Existing legacy NULL-scope behavior was not broadened or assigned to another account.

## Actual focused tests

**26 authenticated Playwright checks and 18 database checks passed.** Tests used only `evsu_director_visibility_20261203`, a copy of the previous synthetic financial test database, with private sessions/uploads at port 8096. Normal authenticated services recorded the synthetic payment, Accounting decision, employee creation, required first password changes, and downstream decisions; no production record was fabricated or approved.

- A Super Admin created a department-1 Director **after Accounting approval was committed**. That Director saw the existing pending group, accessed its detail page and PAOS PDF (HTTP 200), and approved using the actual browser button (HTTP 303).
- A department-9 Director could not see the department-1 group on either dashboard/queue, could not access details (404) or PAOS, and a forged shared-queue approval POST was rejected by the server's department check.
- VPAA could not see the pending group before Director approval; after the Director's HTTP approval it became visible and could be approved. President visibility followed VPAA approval, and the normal President action completed the synthetic workflow.
- Duplicate Director approval was rejected. Exactly five ordered approval records exist, with the **actual newly created Director employee ID** in sequence 3.
- Six PAOS revisions completed under the original control number. V4's actor and Campus Director signatory match the actual new Director; all six PDF hashes pass. Previous V1/V2 rows/snapshots/hashes and the published financial assessment remained identical.
- PHP/JavaScript syntax checks and editor diagnostics passed.
- Before/after full-row fingerprints match for eight production petition/financial/PAOS tables and both Director accounts. The live petition remains fully paid at sequence 3. Its out-of-scope PAOS permission now returns false.

Protected test results, integrity baselines, source copies, and task-only patch: `/home/kean/evsu-director-visibility-20261203-1C0n72/`. The isolated test server is stopped after verification. Production browser acceptance is not claimed: its Playwright tab remains at Employee Login.

## Remaining blocker and exact correction

**Employee 14 is still assigned to department 9.** Correcting the dashboard to ignore that scope would grant unauthorized access and was not done.

The localhost Super Admin employee-management page was opened with Playwright and redirected to login. Manual Super Admin login was requested; no authenticated production Super Admin session was available at report time.

After login, use the existing authenticated `save_user` employee-management handler for **User 27 / Employee 14**, retaining the current email, username `test_director`, employee number `Test`, first/last names, role, and active status. Change only the department to **Computer Department, ID 1**; leave password/confirmation blank. Do not create another account, copy Employee 4's NULL scope, reset a password, or insert approval records. The existing handler increments `auth_version`, so the Director must sign in again after the profile update. This correction remains pending; no successful production save is claimed.

Then sign in normally as `test_director`, open the Campus Director dashboard, and confirm group **EVSU-G-658A8BA09A08** is awaiting approval. Open its details and PAOS V3. The real Director decides whether to approve; this agent has not approved it. After that authorized decision, VPAA should see the petition; President follows VPAA through the existing workflow, as verified in isolation.

## Rollback

No production data rollback is needed because no records were changed. Review subsequent edits before reversing this task's source patch:

```bash
git apply --reverse --check /home/kean/evsu-director-visibility-20261203-1C0n72/scope-fix.patch
git apply --reverse /home/kean/evsu-director-visibility-20261203-1C0n72/scope-fix.patch
```

Reverse applicability passed. Reversal restores the previous scope gaps; it does not resolve the account's department mismatch. Preserve all real approvals, financial obligations, PAOS history, and unrelated working-tree changes.

Identical report copy: `/home/kean/Documents/EVSU_Knowledge/CAMPUS_DIRECTOR_APPROVAL_VISIBILITY_FIX.md`.
