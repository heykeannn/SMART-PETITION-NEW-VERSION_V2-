# Student Application Layout and Final Submission UX Fix

> **Workflow superseded (2026-12-02):** The layout findings and historical screenshots remain useful. The former final-submission readiness rule that waited for prerequisite verification is replaced by the simplified flow in [the new implementation report](./SIMPLIFIED_STUDENT_PETITION_APPLICATION_IMPLEMENTATION_REPORT.md).

**Date:** 2026-12-02  
**Project:** Smart Petitioned Subject Management System EVSU  
**Scope:** `student/student_apply.php` and its existing student application UI

## Summary

The blank area and page overflow came from two active vertical scroll containers. The shared student layout correctly gave `.content` its own scroll area, but the document root could still scroll because only `body` was locked. Once OCR inserted prerequisite cards, the document height exceeded the viewport; the browser scrolled the page shell as well as the content pane. A flex sizing mismatch on the application content also made the shell less reliable at narrow widths.

The application now locks the document to the viewport, sizes the existing shell with shrinkable flex items, and lets only the main content pane scroll vertically. The fixed header and sidebar stay in place. Final Submission remains hidden while evidence is being prepared and appears only after the authoritative eligibility response says the selected subject is eligible. Evidence actions are shown only in the state where they are useful.

## Confirmed Root Cause

Before the fix, the authenticated browser reproduction after prerequisite OCR measured a 1,459 px document against a 1,024 px viewport. The document had `scrollY=435` while `.content.scrollTop=789`; the shell shifted upward and left a large white area below it. This matches the supplied reproduction screenshot.

The shared `assets/css/student_layout.css` already established an internal vertical scroller on `.content`, but did not prevent the `html` element from scrolling. The affected page also used a 100% width/max-width content box alongside the fixed-width sidebar without `min-width: 0` and a zero-basis flex rule. Dynamic evidence cards exposed both problems.

Before screenshot: [prerequisite OCR and blank page area](screenshots/student_application_prerequisite_ocr_before.png)

## Changes

- [`student/student_apply.php`](../student/student_apply.php): the Final Submission panel and the secondary eligibility notice start hidden. The existing eligibility and submission controls remain in the same application form.
- [`assets/css/student_apply.css`](../assets/css/student_apply.css): page-scoped shell sizing locks `html` and `body`, keeps the header/sidebar shell within the viewport, allows flex children to shrink, prevents horizontal overflow in the application, and assigns vertical scrolling to `main.content` only. A ready state was added for successfully extracted prerequisite evidence.
- [`assets/js/student_apply.js`](../assets/js/student_apply.js): reveals Final Submission only after the selected subject’s current server eligibility response is true and its target evidence matches the checked file. It avoids repeating the prerequisite blocker in the secondary notice. Prerequisite upload fields remain driven by the selected subject’s direct prerequisite items; verified completions and evidence already pending review do not request another upload. The Submit Evidence for Review button now appears only after an upload has produced a review receipt, with concise processing, ready, and pending messages.

The existing OCR and evidence submission handlers were reused. OCR output remains preliminary and never verifies a grade. No OCR engine, fallback, academic policy, database schema, migration, identity, PAOS, Accounting, payment, or approval workflow was changed.

## Database Findings

### Active application database, read only

The active database configured by the project is `evsu_petition_system`. A read-only query found the exact BSIT identity for **CCNA 223** (identity 22) has one saved direct edge to **CCNA 213 — Introduction to Networks**. The identity is `VERIFIED`, while its prerequisite review status remains `PROPOSED_WITH_PREREQUISITES`, with the source note “pending authorized academic confirmation.” No relationship was confirmed or otherwise changed during this work.

The active database also has `petitions.declared_grade VARCHAR(10) NOT NULL`. The application’s existing submission-availability check requires this column to be nullable, so even an eligible student sees the final action disabled until a separately authorized schema change resolves this constraint.

### Isolated synthetic test database

Playwright application tests used the isolated database `evsu_student_layout_test_20261202`, cloned from a synthetic-only fixture database. It contained no real student records. Initially the synthetic target had one direct prerequisite and one indirect prerequisite. The UI showed only the target evidence field and the one direct-prerequisite field. For the multiple-card case, a second edge to an already existing synthetic identity was added only in the clone; no subject identity was created.

The clone had the same `petitions.declared_grade NOT NULL` constraint. No migration was run because the task prohibits unauthorized schema changes. The isolated database and its database-specific grant were removed after testing; test-app overlays and its original `.env` were restored.

## Browser and Database Test Results

Authenticated Playwright MCP testing used an isolated student browser context and synthetic image fixtures. The app’s PaddleOCR service endpoint returned HTTP 401 in this local test environment; the existing fallback extracted the synthetic target and prerequisite records. No OCR configuration or code was modified.

| Scenario | Result |
|---|---|
| Initial desktop page and selected subject before upload | Document stayed at 1920×1024, `scrollY=0`; header and sidebar remained fixed; Final Submission stayed hidden. |
| Target OCR success, one direct prerequisite | Target OCR returned the exact synthetic target. The direct prerequisite appeared; its indirect ancestor did not. Two visible upload fields total: target plus direct prerequisite. No page overflow. |
| Prerequisite OCR success | The prerequisite OCR returned the exact synthetic identity and grade. The card displayed detected information, a green ready message, and an enabled Submit Evidence for Review action. The repeated upload instruction was removed; Final Submission stayed hidden. |
| Evidence submission and reload | Submission changed the card to “Evidence submitted — pending academic verification.” The submit button and uploader disappeared. After reload, the target selection/OCR summary and pending prerequisite status remained. The clone showed proof 7 / record 54 linked to exact identity 139; proof and record review states were `pending`. The academic completion state was not changed to passed. |
| Previously verified direct prerequisite | A synthetic reviewer-verified passing record for an existing identity produced a visible “Prerequisite verified” card with no upload field or disabled submit button. |
| Multiple direct prerequisites, one still missing proof | Two direct cards rendered. One was verified passed; the other remained missing. The UI showed one prerequisite uploader plus the target uploader, for two visible required uploads total. |
| No-prerequisite subject | The server returned eligible after target OCR; no prerequisite cards appeared and Final Submission became visible. Its button correctly remained disabled because the isolated schema reported `declared_grade` as `NOT NULL`, with the message that final petition submission is temporarily unavailable. |
| Ineligible final submission attempt | A direct POST for the synthetic target with an unverified prerequisite received HTTP 422 from the existing server-side offering/eligibility validation. The synthetic student still had zero petition rows. |
| Mobile, 390×844 | Document and body stayed 390×844 with no page-level horizontal overflow and `scrollY=0`. The content pane scrolled to 2,092 px; header stayed at y=0 and sidebar at y=78. Two prerequisite cards rendered without shifting the shell. |

After the layout fix, the desktop document remained exactly 1920×1024 while the internal content pane grew and scrolled. The mobile document remained exactly 390×844 while the content pane grew to 2,784 px. These measurements confirm that dynamic OCR content no longer expands or scrolls the page shell.

### Screenshots

- [Desktop page before upload](screenshots/student_application_layout_after_initial_desktop.png)
- [After target OCR](screenshots/student_application_layout_after_target_ocr.png)
- [After prerequisite OCR: detected evidence and review action](screenshots/student_application_prerequisite_ocr_card_after_fix.png)
- [Two direct prerequisites, only the missing one requests proof](screenshots/student_application_multiple_prerequisites_one_proof_needed.png)
- [Verified and pending prerequisite states after reload](screenshots/student_application_multiple_prerequisites_verified_completion.png)
- [Evidence submitted and pending after reload](screenshots/student_application_evidence_pending_after_submit.png)
- [No-prerequisite final section and schema blocker](screenshots/student_application_no_prerequisite_final_section.png)
- [Mobile prerequisite workflow](screenshots/student_application_mobile_prerequisite_workflow_after_fix.png)

### Screenshot SHA-256

| Screenshot | SHA-256 |
|---|---|
| `student_application_prerequisite_ocr_before.png` | `e1b0ba86faab1450e1ecabce9ac92ee044ad30bfaf1f0dc4a58dd46e876b05b8` |
| `student_application_layout_after_initial_desktop.png` | `dae97c25dca777034878edb68c20357fa584907f0acc0365d1c9bef76145a0e2` |
| `student_application_layout_after_target_ocr.png` | `b7aeef3edaf7dc21ec294b3e5e6ac88a882bccda1d08ac89e32e1ed8c55bdea3` |
| `student_application_prerequisite_ocr_card_after_fix.png` | `c46825d5b96dcb3b2ebafb451116a0b6096fd9d83d8f2144dee660881e307450` |
| `student_application_multiple_prerequisites_one_proof_needed.png` | `089c80bf659d10aecfb6b4f3d5601042012e54efb1389f261d97af5c557c6ab6` |
| `student_application_multiple_prerequisites_verified_completion.png` | `f39c3dce5632feecaa3bfcfebfe342d8bc17a6f38a3211a98a1c456fc23d2014` |
| `student_application_evidence_pending_after_submit.png` | `6435decd8e06a0aeec80cbd0d337bbd941e77b9d45804e3249d5ab735784be0f` |
| `student_application_no_prerequisite_final_section.png` | `e29d267ef323a70a2af7f601345528b9557a1ff151f47f8f3070628b26a89677` |
| `student_application_mobile_prerequisite_workflow_after_fix.png` | `fccad97d17526233805ab9dc41d01051619af01a70616fe90737d2c46bb88d17` |

## Validation and Limitations

- `php -l student/student_apply.php` passed.
- `node --check assets/js/student_apply.js` passed.
- `git diff --check` passed for the affected PHP, JavaScript, and CSS files.
- No schema migration was run. Successful final petition creation could not be exercised because both the active and isolated schemas keep `declared_grade NOT NULL`; enabling it would require a separately authorized schema change.
- Failed and incomplete academic outcomes were not separately seeded in this layout-focused run. Their existing blocker text and upload eligibility logic were preserved.
- The active database CCNA 223 relationship remains proposed. Its academic confirmation must occur through the authorized academic workflow before student eligibility can consume it.
- No actual student grades or evidence were verified. The passing record used in one UI state test was synthetic fixture data only.

## Integrity

The report is saved in the project and in the Obsidian Development folder. Their matching SHA-256 is recorded in the companion `.sha256` manifest alongside the report copies. Screenshot copies in both locations are byte-identical and match the hashes above.
