# Prerequisite Confirmation Workflow Fix Report

**Date:** 2026-12-02  
**Result:** Fixed the global proposal to student eligibility storage mismatch and made confirmation actions explicit. No live academic relationship was confirmed or otherwise changed.

## Root cause

The confirmation service was present. `save_program_subject_prerequisite_management()` and its standalone identity counterpart already accepted a verified decision only for a signed-in Super Admin, required a nonempty source reference, required an explicit accuracy confirmation, and checked duplicate, self, and circular edges. The management dialog exposed proposal and verify modes, but both ended at the vague **Save Changes** button.

The blocking defect was the storage boundary:

- Subject & Prerequisite Management saves global program-subject proposals and confirmations to Migration 029's `program_subject_prerequisite_reviews` and `program_subject_prerequisite_edges` tables.
- The student petition path uses Migration 030's exact `program_subject_identities` and `program_subject_identity_prerequisite_reviews` / `_edges` configuration. Its evidence selector and upload guard also read only the Migration 030 review tables.
- A verified global decision in Migration 029 therefore did not reach student prerequisite display, eligibility, or evidence requests. The proposal status was accurate in the management page, while student eligibility was looking at a different empty or unverified relationship store.

So the confirmation action was not absent or generally disabled. It was accessible to Super Admins through the verified review option, restricted to that role by both the page and service, and protected by source and attestation checks. The page's generic action label obscured that workflow. The confirmed functional root cause was that the action wrote a store the active student service did not consume.

## Database findings

The fresh read-only inspection selected `evsu_petition_system`. Its schema ledger contained versions `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26,29,30,31`. Migrations 029, 030, and 031 tables were present. Migrations 025 and 026 prerequisites for Migration 030 were recorded. Migrations 027 and 028 were not recorded; neither is a declared dependency of the 029-to-030 prerequisite bridge used by this fix. No migration ran during this task.

Read-only CCNA results:

| Target | Migration 029 state | Stored prerequisite | Exact Migration 030 identity | Identity review |
| --- | --- | --- | ---: | --- |
| CCNA 213 | `PENDING_CONFIRMATION` | None | 1 | `UNVERIFIED` |
| CCNA 223 | `PROPOSED_WITH_PREREQUISITES` | CCNA 213 | 1 | `UNVERIFIED` |
| CCNA 313 | `PROPOSED_WITH_PREREQUISITES` | CCNA 223 | 1 | `UNVERIFIED` |
| CCNA 323 | `PROPOSED_WITH_PREREQUISITES` | CCNA 313 | 1 | `UNVERIFIED` |

The CCNA 223 proposal was inspected but not verified. Its existing freeform source text is not an academic confirmation. All four global relationships remain unverified proposals, and the exact subject identities remain independently unverified. No subject or subject identity was created.

## Changes

- `superadmin/subject_prerequisite_management.php` — added separate **Save Proposal**, **Confirm With Prerequisites**, and **Confirm No Prerequisites** submissions; the server derives verification mode from the selected action and checks the expected yes/no choice. Status labels now show **Pending Confirmation**, **Proposed — Pending Confirmation**, **Verified With Prerequisites**, and **Verified — No Prerequisites**. Confirmation feedback and the official source reference field are explicit.
- `assets/js/subject_prerequisite_management.js` and `assets/css/subject_prerequisite_management.css` — show only the action appropriate to the chosen review state; enforce hidden dialog controls despite button display styling.
- `app/standalone_subject_prerequisites.php` — added a read bridge from Migration 029 to an exact Migration 030 identity. The bridge applies only when the catalog target and every prerequisite each resolve to one identity whose code, title, and units exactly match the catalog row. Ambiguous or variant identities fail closed and continue through identity-specific review.
- `app/curriculum_management.php` — student prerequisite detection now consumes that shared configuration, keeps proposals out of eligibility, displays verified prerequisite identities and completion states, and blocks identity mismatches and every non-passing outcome.
- `app/academic_evidence.php` — the evidence request selector and upload authorization use the same verified relationship resolver, so a confirmed Migration 029 edge is eligible for evidence linkage only after exact identity checks pass.
- `tests/test_prerequisite_confirmation_workflow_isolated.php` — added an isolated synthetic regression test for proposal, confirmation, authorization, persistence, eligibility, evidence, duplicate, cycle, and identity reuse behavior.

No migration file changed. PaddleOCR, curriculum activation, curriculum assignment, grade automation, PAOS, Accounting, payments, and approval workflows were not changed.

## Screenshots

The before screenshot is the authenticated active Super Admin CCNA proposal view captured before this fix. The after screenshots use a synthetic program in the isolated schema; they do not represent a confirmation of the live CCNA proposals.

### Before: active CCNA proposals remain pending

![Active CCNA proposal states before the workflow fix](screenshots/prerequisite_confirmation_before_ccna_proposal.png)

SHA-256: `876c2a8b79a685125627a99eba4844e1f6e70b81247509ab639bf5b13737d0d6`

### After: synthetic confirmed states in management

![Synthetic prerequisite statuses after the fix](screenshots/prerequisite_confirmation_after_synthetic_management.png)

SHA-256: `8eae277af399a66b44e43dc98e56b25b1988213f151eb718f598173b3b44dd1e`

### After: explicit confirmation action and source attestation

![Confirmation dialog with the explicit action, source reference, and attestation](screenshots/prerequisite_confirmation_after_synthetic_confirm_action.png)

SHA-256: `f30124b34c5b5eccbcb671d54c7bf9b990b01248776bc2de05205fb48b5b2e60`

## Test results

The test used a disposable schema-only copy of the active database structure, with synthetic academic records. No live student, subject, prerequisite, or migration data was written. The test required no curriculum activation or student curriculum assignment.

Passed **19 assertions**:

- Proposal and edge persistence; proposal remains pending and excluded from eligibility.
- Unauthorized confirmation rejected; confirmation without explicit attestation rejected; verified confirmation without source rejected.
- Authorized **Confirm With Prerequisites** and **Confirm No Prerequisites** decisions persist and survive a fresh service read.
- Student eligibility resolves the same exact program-level relationship after reload; existing identity count does not change.
- Verified prerequisites can be selected for academic evidence.
- Duplicate and circular relationships rejected.
- Missing, verified failed, and pending academic records block petition eligibility; pending and rejected evidence do not count as a passing grade, and pending evidence stays visible for review/resubmission.
- A verified passing record satisfies the prerequisite and removes it from the evidence request selector.

PHP syntax checks passed for the modified PHP files and the test script. `node --check` passed for `assets/js/subject_prerequisite_management.js`. An authenticated browser review of the isolated synthetic management page confirmed the exact status labels and that only the applicable confirmation button is visible.

## Limitations and protection notes

- The relationship confirmation still requires an authenticated Super Admin, official source reference, and explicit attestation. This application does not independently authenticate an external academic source.
- The bridge intentionally fails closed when one catalog code maps to multiple exact identities or when code, title, or units differ. Those identities require separate authorized resolution; the bridge does not create or infer identity records.
- The active CCNA identities are still `UNVERIFIED`. This task did not verify them or any student grades. Even after an authorized prerequisite confirmation, student eligibility continues to require a verified exact identity, an applicable petition offering and enrollment, and verified passing evidence for each prerequisite.
- The live CCNA proposal was not changed to verified. The before/after comparison is deliberately between the active proposal screenshot and synthetic after screenshots.
- The isolated copy inherited schema structure only. Migration scripts 029–031 were not executed during the test, and the active schema was read-only throughout.

## Matching report-copy checksum

The repository report and the Obsidian copy are byte-identical. Their SHA-256 is recorded in the adjacent `PREREQUISITE_CONFIRMATION_WORKFLOW_FIX_REPORT.md.sha256` sidecar files. The same three screenshots and their checksums are copied to both documentation locations.
