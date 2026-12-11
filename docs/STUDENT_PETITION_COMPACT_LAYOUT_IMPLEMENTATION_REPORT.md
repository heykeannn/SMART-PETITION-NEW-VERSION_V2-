# Student Petition Compact Layout Implementation Report

**Date:** 2026-12-01  
**Status:** Presentation styles were changed; the live PHP layout was not verified. See the regression report linked below.

> **Retrospective correction:** The static preview in this report did not match the PHP page's parent-child structure. In the actual source at that time, `.petition_guidance` was outside the `.apply_form` grid, so the preview's 72/28 measurement did not verify the real application. The grid-parent defect and the limits of current authenticated verification are documented in [Student Petition Desktop Layout Regression Fix Report](./STUDENT_PETITION_DESKTOP_LAYOUT_REGRESSION_FIX_REPORT.md). Do not treat the earlier static preview as acceptance evidence for the live page.

## Summary

The initial attempt changed the styles for a two-column desktop composition while preserving the current single-page petition form and OCR flow. The accompanying static preview showed a 72/28 composition and mobile stacking, but it did not match the PHP page's parent-child structure. These preview measurements do not establish the actual rendered layout.

The historic layout was inspected in Git snapshot `51019ee` (`student/student_apply.php`, `assets/css/student_apply.css`). It contained a two-column `2fr 1fr` application/guidance grid and “Individual Petitions” / “Eligibility Requirements” cards. Only the former guidance and layout were restored; the old multi-step wizard and its outdated conditions were not.

The real-time upload module and backend were not modified. `student_upload_progress.js` remains connected to the grade and prerequisite evidence hosts and continues to own actual-byte progress, speed/ETA, cancel, retry, processing and server-confirmed completion.

## Files changed

| Path | Change |
|---|---|
| `student/student_apply.php` | Added three concise instructional panels and a presentation class on the existing grade file dropzone. Preserved form fields, IDs, action, existing section structure and script includes. |
| `assets/css/student_apply.css` | Added compact 72/28 desktop grid, max widths, responsive stacking, compact card/section spacing, 88px grade dropzone, short label/value distance, and maroon instructional card styling. Corrected specificity so the grade dropzone remains flex-laid-out within the general form-label rule. |
| `docs/screenshots/student_petition_compact_layout_before_desktop.png` | Playwright static layout preview of the prior single-column presentation. |
| `docs/screenshots/student_petition_compact_layout_before_mobile.png` | Playwright static mobile preview of the prior presentation. |
| `docs/screenshots/student_petition_compact_layout_after_desktop.png` | Playwright static preview of the compact desktop layout with synthetic upload progress. |
| `docs/screenshots/student_petition_compact_layout_after_mobile.png` | Playwright static mobile preview with guidance below the form. |

No JavaScript, PHP backend, database schema, academic policy, PAOS, Accounting, payment, or approval workflow file was changed.

## UI changes

- The desktop form and instructions align at the top, with a measured 72% / 28% split at a 1440px viewport in the layout preview.
- Main content and petition content are constrained to prevent excessive width on large monitors.
- Guidance cards cover individual petitions, eligibility, and grade evidence. They state that program/term, enrollment/window, applicable verified academic requirements, and server-side submission checks apply. They do not reinstate the old failed/dropped/INC-only target rule or require manual reasons.
- Grade upload target measured 88px high before file selection in desktop and mobile layout previews.
- Detected academic information displays labels and values in adjacent columns, with wrapping for long values.
- At 390px, the preview’s document width equaled the viewport (390px), and guidance began below the application card.
- The fixed header, sidebar shell and scrollable main-content behavior remain governed by the existing `student_layout.css`.

### Playwright layout preview screenshots

These images use synthetic preview content and are not live student records.

**Before — previous single-column presentation**

![Before compact layout, desktop](screenshots/student_petition_compact_layout_before_desktop.png)

**After — restored two-column desktop layout**

![After compact layout, desktop](screenshots/student_petition_compact_layout_after_desktop.png)

**Before and after — mobile**

![Before compact layout, mobile](screenshots/student_petition_compact_layout_before_mobile.png)

![After compact layout, mobile](screenshots/student_petition_compact_layout_after_mobile.png)

## Upload and OCR behavior preserved

The existing progress component (`assets/js/student_upload_progress.js`) was not changed. It continues to use XHR upload progress events and measured transfer data rather than timer-generated percentages. It reports `Uploading`, transitions to `Upload complete. Processing your file...` after transfer completion, and only reports success after a valid server response. OCR remains preliminary; review remains authorized and pending until an academic reviewer decides it.

For upload/OCR implementation history, transfer speed/ETA calculation, MIME/size checks, CSRF, storage and prior isolated test results, see [Student Proof Upload Progress Implementation Report](./STUDENT_PROOF_UPLOAD_PROGRESS_IMPLEMENTATION_REPORT.md). That earlier report records 23/23 browser checks in an isolated environment; those end-to-end tests were not rerun as part of this visual refinement.

## Verification results

### Static and parser checks

Commands run:

```text
php -l student/student_apply.php
node --check assets/js/student_apply.js
node --check assets/js/student_upload_progress.js
php tests/test_petition_grade_record.php
git diff --check -- student/student_apply.php assets/css/student_apply.css
```

Results: PHP syntax passed; both JavaScript syntax checks passed; grade-record matching tests passed; `git diff --check` reported no whitespace errors in the changed source files.

### Playwright layout and upload UI checks

Playwright was used with a static, synthetic HTML layout fixture containing the same layout classes and key upload host/input IDs. It loaded the current `student_apply.css` and `student_layout.css`; it did not execute the PHP page or contact the database.

| Check | Result |
|---|---|
| Desktop at 1440px | Form 793px, guidance 309px, ratio 72%, three guidance cards; no document overflow. |
| Mobile at 390px | Document width 390px; no horizontal overflow; guidance stacked below the form. |
| Grade dropzone | 88px height at desktop and mobile widths. |
| Upload hook IDs | Core form, grade file/host, prerequisite file/host and final-submit hooks were present in the fixture and confirmed in source. |
| Upload state rendering | Existing progress module was loaded in the fixture with mocked XHR events; `Uploading proof...` → `Upload complete. Processing your file...` → successful response; terminal UI showed 100%, transferred bytes, and `Complete`. This tests UI rendering only, not actual transfer/backend behavior. |
| Screenshots | Before/after desktop and mobile captures saved under `docs/screenshots/`. |

The screenshots use synthetic content and are **layout previews**, not screenshots of an authenticated live application session. The XAMPP application/database was not running in this environment, so actual PHP rendering, OCR requests, persisted evidence, and petition submission could not be exercised.

## Database and policy impact

None. No database connection, migration, schema change, or record write was needed or attempted. No academic policy or eligibility checks changed. No real student data appears in the screenshots.

## Remaining limitations

- The live student page could not be authenticated or rendered because the XAMPP runtime/database is unavailable; dynamic PHP values and real student data were not tested.
- No actual file upload, OCR backend request, cancellation against a server, successful petition submission, or database duplicate check was run in this task. Existing isolated upload/OCR test evidence is historical and referenced above.
- Desktop/mobile screenshots are static fixture previews. Use an authenticated disposable application environment for final visual acceptance.

## Final status

**The earlier source change is not accepted as a live layout fix.** The static fixture does not validate the actual PHP layout. See [Student Petition Desktop Layout Regression Fix Report](./STUDENT_PETITION_DESKTOP_LAYOUT_REGRESSION_FIX_REPORT.md): the grid-parent structure has been corrected, but authenticated browser verification is still required before the regression can be marked resolved.
