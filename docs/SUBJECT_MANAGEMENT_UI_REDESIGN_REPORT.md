# Subject Management UI Redesign

Date: 2026-12-03. **Implemented and verified with authenticated browser tests.**

## Changes

- Replaced the inline **Manage exact identity** expansion with **Manage Subject**, opening a centered native modal with an approximately 850px maximum width.
- **Offering:** compact two-column desktop form, single-column mobile form, existing academic term/availability/regular/minimum fields and Save Offering handler.
- **Petition Batches:** compact cards with reference, open/closed status, minimum and application count. Existing Create Open Batch and Cancel Empty Batch forms are retained. View Petitioners expands the batch's student list; View application opens the existing authorized detail page in another tab.
- **Prerequisites:** displays the saved configuration, including assigned subject codes/titles or explicit no-prerequisite status. Edit Prerequisites reuses the existing editor and save handler.
- Moved manual identity verification and legacy requirement tools into a collapsed **Advanced academic record review** section outside the normal modal. Existing handlers and historical records remain available. No identity verification eligibility requirement was introduced.
- Applied the requested EVSU colors, consistent controls, subtle borders, compact spacing, scrollable content and fixed modal header/tabs/footer. Sidebar, page header and unrelated pages retain their existing design.
- Added arrow/Home/End tab navigation, native focus containment, Escape/close support, focus return and unsaved-change protection. Term switching and closing require confirmation before discarding edits; tab switching preserves edits. Failed offering saves restore the entered draft for correction. Successful actions retain subject, term and relevant tab using URL context and per-user session return state.

## Files changed

- [Super Admin page](../superadmin/subject_prerequisite_management.php): presentation assembly, modal triggers and a read-only batch-petitioner query. The existing POST handler section is **byte-for-byte unchanged**.
- [Batch cards](../superadmin/components/petition_batch_controls.php): presentation of the existing forms and batch members.
- [JavaScript](../assets/js/subject_prerequisite_management.js): modal/tabs, return state, keyboard handling and draft protection around the existing controls.
- [CSS](../assets/css/subject_prerequisite_management.css): scoped responsive modal styles; stylesheet cache versioning enabled.
- New [modal template](../superadmin/components/subject_management_modal.php) and [advanced review template](../superadmin/components/subject_identity_advanced_review.php). Direct access returns 404.

## Actual verification

Authenticated Playwright MCP testing used the same source with isolated synthetic accounts/database/storage at `127.0.0.1:8093`, database `evsu_prereq_browser_20261203`. No production data or schemas were modified.

| Check | Result |
| --- | --- |
| Save Offering | Passed: synthetic identity 81, term 12, minimum **3 → 5 → 3**; committed values matched MariaDB and survived refresh. Term 13 independently retained minimum 8. |
| Preserve action context | Passed: Offering, Create/Cancel Batch and Save Prerequisites returned to the same subject/term and appropriate tab. |
| Create Open Batch | Passed: existing handler created synthetic batch **43**, term 13, minimum 8; success notice and open card displayed. |
| Cancel Empty Batch | Passed: batch 43 became cancelled; the existing approved historical batch 35 remained approved with minimum 7. |
| View Petitioners | Passed: batch 36 displayed its actual synthetic member; View application opened existing detail URL for petition **35** under the authenticated session. |
| Edit Prerequisites | Passed: existing editor opened; saving the unchanged explicit no-prerequisite decision created configuration **47** while preserving prior configuration 46. Existing CCNA 323 → CCNA 313 displayed correctly in the summary. |
| Backend validation error | Passed: contradictory regular/accepting settings returned the existing exact error; modal, term, tab and entered draft remained available. Committed settings stayed unchanged. |
| Unsaved changes | Passed: Escape, close and term-switch dismissal retained drafts; confirmed discard restored committed settings on reopening. Prerequisite editing also protected unsaved changes. Native confirmation was observed; deterministic accept/dismiss branch checks used a temporary browser test stub, restored afterward. |
| Keyboard/accessibility | Passed: arrow/Home/End navigation, selected-tab semantics, focus containment and return to Manage Subject. Ten explicit guard/navigation assertions passed. |
| Desktop/mobile | Passed at **1440×1000**, **390×844** and **320×568**. All tabs fit horizontally; at 390px the modal was 370px wide and the document remained 390px wide. At 320px, the content scrolled vertically while header/tabs/footer remained available. |
| Security/diagnostics | New include URLs returned 404; normal admin inclusion worked. PHP/JavaScript syntax, editor diagnostics and whitespace checks passed. Browser console reported no errors or warnings. |

Business source checksums remained unchanged for batch management, offering/prerequisite persistence, petition submission, academic evidence, OCR/application handling, student JavaScript, PAOS and group accounting. No migrations, eligibility/routing changes or financial changes were made. Previous business workflow results were reused; the full regression suite was not repeated.

## Screenshots

| View | Desktop | Mobile |
| --- | --- | --- |
| Offering | [Offering](./screenshots/subject-management-desktop-offering.png) | [Offering](./screenshots/subject-management-mobile-offering.png) |
| Petition Batches | [Petitioners](./screenshots/subject-management-desktop-batches.png), [Open batch](./screenshots/subject-management-desktop-open-batch.png) | [Batches](./screenshots/subject-management-mobile-batches.png) |
| Prerequisites | [Prerequisites](./screenshots/subject-management-desktop-prerequisites.png) | [Prerequisites](./screenshots/subject-management-mobile-prerequisites.png) |

Screenshots contain synthetic test records. The CCNA screenshots use the isolated fixture's 2023–2024 term; production term configuration was not changed.

## Manual use and limitations

Hard-refresh Subject & Prerequisite Management and click **Manage Subject**. Choose the intended academic term on Offering, save settings, then switch to Petition Batches or Prerequisites. View Petitioners expands within its card. Batch creation/cancellation still follows existing server rules. Unsaved offering edits can be kept while changing tabs; saving another action first requests confirmation before discarding them.

No known blocker remains in the requested UI controls. Production account testing was not performed; authenticated functional verification used the isolated database. JavaScript and a browser supporting native dialogs are required. Unsaved drafts are protected against accidental navigation, not intended as permanent saved settings. The temporary test server was stopped after testing.

## Rollback and report copy

Protected source snapshots, browser results and task-only rollback patch: `/home/kean/evsu-subject-ui-20261203-nX2NBy/`. From the project directory, run `git apply --check -R /home/kean/evsu-subject-ui-20261203-nX2NBy/subject-management-ui.patch` before applying that patch in reverse. The reverse check passed. Preserve unrelated/subsequent changes; no production database rollback is needed.

An identical report copy is saved at `/home/kean/Documents/EVSU_Knowledge/SUBJECT_MANAGEMENT_UI_REDESIGN_REPORT.md`.
