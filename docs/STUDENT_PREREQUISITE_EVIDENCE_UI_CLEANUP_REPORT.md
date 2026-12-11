# Student Prerequisite Evidence UI Cleanup Report

**Date:** 2026-12-02  
**Status:** Implemented and exercised in the authenticated isolated test application.

## Summary and confirmed cause

The prerequisite evidence backend, prerequisite detection, and authorized academic review path were already present. The student page had accumulated overlapping presentation: repeated prerequisite and review messages, more than one state label for the same evidence, a separate listing/instruction path, and a browser-native file control inside an otherwise styled upload area. This made a successful OCR read and the next evidence action difficult to follow. The issue reproduced as a UI and interaction cleanup issue; this change does not alter prerequisite policy, evidence persistence, identity resolution, or OCR.

The page now presents a single **Prerequisite Grade Evidence** section, one live card per prerequisite returned for the selected subject, one concise status per card, and the existing detected academic summary. The card upload uses the shared upload-progress component, starts its record check on file selection, and presents the accessible file input inside the styled drop area without showing the native browser control. Pending review uses neutral styling; actual failed, incomplete, rejected, or unresolved states retain blocker styling and messages. A small secondary **Refresh status** action remains for a server eligibility refresh that does not resend a file or scan a document.

## Modified implementation files

- `student/student_apply.php` — keeps a single prerequisite evidence section and dynamic card host.
- `assets/js/student_apply.js` — renders prerequisite cards from the server response, gives each prerequisite an independent evidence flow, starts OCR checking on selection, preserves other cards during submission, refreshes server eligibility after a successful evidence submission, and clears stale target/card state when the selected subject changes.
- `assets/css/student_apply.css` — styles the shared full-width drop areas, upload progress and academic summaries; uses two columns for desktop summaries and one on mobile; applies neutral pending-state styling and contains page-width overflow.

No OCR engine, database schema, prerequisite service, identity resolver, evidence review endpoint, or final server eligibility rule was changed for this UI cleanup.

## Before and after screenshots

All images use synthetic fixture data. The before image is from the prior student page state and shows repeated status/review text and the visible native file chooser. The after images were captured through authenticated Playwright in the isolated application.

- [Before cleanup: repeated status text and native file control](screenshots/student_prerequisite_evidence_ui_before.png)
- [After cleanup: desktop, two independently pending prerequisite cards](screenshots/student_prerequisite_evidence_ui_after_desktop.png)
- [After cleanup: extracted prerequisite summary](screenshots/student_prerequisite_evidence_ui_after_detected_summary.png)
- [After cleanup: mobile viewport](screenshots/student_prerequisite_evidence_ui_after_mobile.png)

The same four screenshot files are copied byte-for-byte into the Obsidian development folder's `screenshots/` subfolder.

## Authenticated browser and isolated database results

Tests ran against the isolated application copy at `SMART-PETITION-BACKUP-TEST` and a separate clone database, `evsu_prereq_ui_20261202`, using a synthetic student authenticated through the student login page. The test used synthetic subject identities only: target `SYN-UI-T200`, prerequisites `SYN-UI-PR101` and `SYN-UI-PR102`, and a no-prerequisite target `SYN-UI-N200`. No real student grade or CCNA prerequisite relationship was touched.

| Check | Actual result |
|---|---|
| Target OCR and dynamic detection | Passed. Selecting the synthetic target record automatically initiated the existing record check. OCR identified `SYN-UI-T200`, grade `2.00`, academic year `2025-2026`, second semester, section `SYN-UI-A`, and confidence `94.3%` (estimate). The program was not available in the image and the UI reported that accurately. Two prerequisite cards appeared from the returned server configuration. |
| Prerequisite OCR summaries | Passed. The alpha evidence summary showed grade `1.75` and the beta summary showed grade `2.00`. The summaries retained the source year, semester, section, and OCR confidence fields. |
| Independent evidence submissions | Passed. Alpha and beta were submitted independently. A deliberately mismatched beta fixture was rejected with HTTP 422 and a visible retry/replace path; replacing it with the matching synthetic record succeeded. |
| Pending review persistence | Passed. After reload, both cards showed “Evidence submitted — pending academic verification” with their summaries. The isolated database contained proof IDs 5 and 6 with `verification_status=pending`, and linked subject records 51 and 52 with `completion_status=not_started` and `verification_status=pending`. No grade was automatically verified. |
| Eligibility enforcement | Passed. The server response remained `eligible=false` with the message that a prerequisite was not verified as passed. **Submit Petition** stayed disabled and the clone contained zero petitions for the synthetic student. Refresh used `form_action=refresh_prerequisite_status` without a file and retained both pending states. |
| No-prerequisite subject | Passed. Selecting `SYN-UI-N200` hid the prerequisite evidence section and rendered zero prerequisite cards. |
| Subject change | Passed. Changing from the two-prerequisite synthetic target to the no-prerequisite target cleared the prior target summary and prerequisite cards. |
| Upload, processing, and accessible control | Passed. File selection triggered the record check automatically and exposed the separate upload/processing result states. The file input remains available to assistive technology and keyboard use; the regular browser “Choose File” control is visually clipped to a one-pixel accessible input. |
| Responsive layout | Passed at 1440px desktop and 390px mobile widths. Desktop summaries used two columns; mobile summaries used one column. At 390px, document and body widths were 390px with no page-level horizontal overflow. The shared sidebar navigation retains its own internal horizontal scrolling on mobile. |
| Browser console | No console errors remained after the final page reload. The intentional mismatched-file test produced the expected HTTP 422 validation response. |

## Limitations

- The local PaddleOCR API returned HTTP 401 during this isolated run, so the application's existing Tesseract fallback handled the synthetic OCR checks. No OCR configuration or engine code was changed. PaddleOCR service availability was not validated by this run.
- The test clone did not have Migration 027's optional `petitions.declared_grade` column. The application therefore reported `submission_available=false`; no final petition submission or schema migration was attempted. Prerequisite evidence submission and server-side prerequisite blocking were verified independently.
- The run exercised the pending evidence path and the file mismatch rejection path. It did not simulate an authorized reviewer changing a pending grade to passed or failed; those staff decisions remain governed by the existing academic review workflow.
- The existing shared sidebar navigation has internal horizontal scrolling at the mobile viewport, although the document, body, form, and prerequisite cards do not overflow horizontally.

## Cleanup and scope protection

The main development database was not used for test writes. Test code was authenticated only against the isolated clone. The actual CCNA 223 relationship was not confirmed or modified. No curriculum activation, migration, grade verification, OCR engine change, PAOS, Accounting, payment, or approval-flow change was made.

## Matching hashes

The project report and Obsidian report are byte-identical. Their shared SHA-256 digest is listed for both paths in [the checksum manifest](STUDENT_PREREQUISITE_EVIDENCE_UI_CLEANUP_REPORT.md.sha256). From the directory containing either report, validate both copies with:

```sh
sha256sum -c STUDENT_PREREQUISITE_EVIDENCE_UI_CLEANUP_REPORT.md.sha256
```

Screenshot SHA-256 values:

- Before: `0232ed9840e9ce4d6519766d002513808f923d233e6c31aa0d371149e96116dd`
- After desktop: `b782685dcefa30940625a2049845fc2dcf02a0a6ac25949a0a3958afff637223`
- After detected summary: `87d75be49ba4aeb88cd8d5c89f137629fcac785206c8b6eae024016893240b17`
- After mobile: `2fa655fc80563673de9a125d45a89b8fa1f31d9dfb09fe0481c1d9bee41e1edc`

