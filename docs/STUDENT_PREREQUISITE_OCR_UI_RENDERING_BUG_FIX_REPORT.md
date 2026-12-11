# Student Prerequisite Evidence OCR UI Rendering Bug Fix

**Date:** 2026-12-07  
**Scope:** Student petition application page, evidence upload layout only

## Existing state and reproduction

I reviewed the recent student upload, application layout, and all-available-subjects reports, plus the existing uncommitted changes before editing. The application page and its CSS and JavaScript already contained substantial uncommitted work. This fix adds one CSS declaration to that existing state; it does not replace those changes.

In an authenticated desktop browser, I selected a synthetic subject with three prerequisites, uploaded a target grade record, then uploaded the first prerequisite grade record. Both requests returned valid JSON with the expected OCR values. After the second upload, the browser's document became 2,513 px tall in a 900 px viewport and its root scroll position reached 1,228 px. The header and sidebar were still in the DOM, but their top positions were approximately -1,228 px and -1,143 px, so they appeared to vanish. The first OCR result remained in its dedicated container. No duplicate IDs, unexpected HTML response, or JavaScript exception explained the layout shift.

## Root cause and fix

The visually hidden file inputs use `position: absolute`. Their upload labels, `.file-dropzone`, had no positioned containing block. The browser therefore positioned those inputs against the page body. When the dynamic prerequisite cards were inserted and the file inputs were activated, their absolute coordinates extended the root document and the browser scrolled the whole page instead of only the application's content pane.

Added `position: relative;` to `.file-dropzone` in [`assets/css/student_apply.css`](../assets/css/student_apply.css). Each hidden input is now positioned within its own upload label. A live browser style trial first confirmed that this change collapsed document height to the viewport and restored the header and sidebar; the same result held after the saved stylesheet was loaded. Hiding root overflow alone did not fix the scroll position in the browser trial.

No OCR parser, request handler, validation rule, petition workflow, or shared page-shell CSS was changed.

## Browser verification

Tests used a temporary PHP server and an isolated database clone, `evsu_student_prereq_ocr_20261207`, with synthetic students, subjects, grades, and uploads. The active application database was not used. Browser screenshots are in [`docs/screenshots`](screenshots/).
The temporary server and database were removed after verification.

| Scenario | Result |
| --- | --- |
| Target grade OCR, then first prerequisite OCR on desktop | Pass. Both summaries remain in their own containers; the prerequisite grade is 1.0. Root document height equals the 900 px viewport, root scroll position is 0, header top is 0, and sidebar top is 85 px. |
| Three passing prerequisites | Pass. All three prerequisite cards show successful results and submission becomes available. |
| Failing prerequisite grade | Pass. A 5.0 prerequisite result is rejected and submission remains disabled. |
| Invalid file and retry | Pass. Invalid file type is rejected, the summary clears, and a later valid upload succeeds. |
| Simulated upload connection failure on mobile, then retry | Pass. The error appears, the valid retry succeeds, and the target summary persists. The deliberate request abort produced one expected browser resource error; no JavaScript exception was observed. |
| Mobile at 390 × 844 | Pass. Root scroll position is 0, document height is 844 px, header and navigation remain visible, and document width is 390 px without horizontal overflow. The content pane scrolls internally. |
| Subject with no prerequisites on mobile | Pass. The prerequisite section is hidden, target OCR succeeds, and submission is available without prerequisite evidence. |
| Synthetic final submission | Pass. One pending petition and three prerequisite evidence links were saved for the synthetic student in the isolated database. |

The upload responses inspected during reproduction had HTTP 200 and `application/json; charset=utf-8`. A separate OCR extraction/manual-review case also returned valid JSON. The browser failure was caused by CSS positioning, not response rendering.

Evidence: [broken after second upload](screenshots/student-prereq-ocr-broken-after-second-upload.png), [fixed after second upload](screenshots/student-prereq-ocr-fixed-after-second-upload.png), [all prerequisites ready on desktop](screenshots/student-prereq-ocr-fixed-all-ready-desktop.png), [fixed mobile upload](screenshots/student-prereq-ocr-fixed-mobile.png), [mobile subject without prerequisites](screenshots/student-prereq-ocr-fixed-no-prereq-mobile.png).

`git diff --check -- assets/css/student_apply.css` passed. The existing unrelated uncommitted changes were preserved.
