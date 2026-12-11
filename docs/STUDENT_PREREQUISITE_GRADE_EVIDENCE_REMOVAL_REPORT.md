# Student Prerequisite Grade Evidence Removal Report

**Review date:** 2026-12-02 (Asia/Manila)  
**Project:** Smart Petitioned Subject Management System EVSU

## Scope finding

The `student/student_dashboard.php` home page does not contain a Prerequisite Grade Evidence section. The exact section and associated upload workflow were found in the Student **Apply for Petition** form at `student/student_apply.php`. The requested section was removed from that form, where it was actually rendered.

## Files changed for this task

- `student/student_apply.php`
- `assets/js/student_apply.js`
- `assets/css/student_apply.css`

These files already had local worktree modifications before this task. The requested removals were made as focused edits; other working tree changes were left intact.

## Components removed

- The Prerequisite Grade Evidence heading, section wrapper, status text, evidence cards container, upload progress/status regions, and Refresh status button.
- Prerequisite evidence rendering, card creation, upload/check handlers, refresh request listener, and associated event workflow from `student_apply.js`.
- Page-specific CSS for prerequisite evidence cards, upload controls, status displays, refresh control, and focus treatment.
- Prerequisite-only subject option data attributes that were used by the removed frontend section.

The remaining Academic Grade Evidence upload and its detected target-subject record display remain in place. The general eligibility notice and final submission controls also remain.

## Preserved functionality

- Server-side prerequisite calculation, eligibility filtering, and petition submission validation were not changed.
- `app/apply_petition.php`, `app/petitions.php`, and `app/curriculum_management.php` were inspected but not modified for this task.
- The prerequisite evidence-processing service and its backend request handlers remain available for a future UI implementation.
- No uploaded evidence, database records, schemas, PaddleOCR dependencies, or other modules were changed.

## Validation results

- **PHP syntax:** `php -l student/student_apply.php` passed.
- **PHP syntax of prerequisite backend:** `php -l app/apply_petition.php` passed; this file was not modified for this task.
- **JavaScript syntax:** `node --check assets/js/student_apply.js` passed.
- **Frontend reference scan:** No prerequisite evidence section IDs/classes, detected prerequisite content, prerequisite upload/check action, or refresh action remain in the Student Apply form, its script, or its stylesheet. The remaining “OCR confidence” display belongs to the separate target-subject Academic Grade Evidence check.
- **Server-side enforcement review:** `student_curriculum_subject_eligibility()` continues to evaluate verified prerequisite rules. Petition submission still resolves the selected subject through the eligible subject list in `save_petition()` and rejects unavailable subjects. No enforcement code was removed.
- **Browser validation:** Playwright navigation to `student/student_apply.php` redirected to `student/student_login.php`. No authenticated Student browser session was available. Therefore the rendered form spacing, runtime console, and unchanged dashboard appearance could not be visually confirmed. No screenshot was captured.

## Remaining limitations

Authenticated browser validation remains outstanding. In particular, visual confirmation that the form has no residual blank space and runtime confirmation that the remaining Student Apply interactions behave as before require an authorized Student session.

## Status

**Frontend removal implemented; static syntax and source checks passed; authenticated browser validation incomplete.**
