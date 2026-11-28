# BSIT Curriculum Validation Report — Phase 5.3

Source: BSIT-Curriculum-Revision-SY-2025-2026-Updated(1).docx, pages 1–2, EVSU Ormoc, College of Engineering, effective first semester SY 2025–2026; BR 64 s.2018 / CMO 25 s.2015. User-supplied source, not independently authenticated.

## Extraction and checks

| Year | Semester | Subjects | Units |
|---|---|---:|---:|
| 1 | 1st Semester | 9 | 26 |
| 1 | 2nd Semester | 8 | 23 |
| 2 | 1st Semester | 8 | 23 |
| 2 | 2nd Semester | 8 | 23 |
| 3 | 1st Semester | 7 | 21 |
| 3 | 2nd Semester | 7 | 21 |
| 3 | Summer | 2 | 6 |
| 4 | 1st Semester | 2 | 6 |
| 4 | 2nd Semester | 1 | 6 |
| Total | | 52 | 155 |

- 47 regular first–third year entries are within petition scope, subject to eligibility; 5 Summer/fourth-year entries are reference only.
- 52 unique course codes; all listed subject-code references resolve within this curriculum; no cycles or self references detected.
- 15 columns match the Phase 5.2.4 reported importer contract; UTF-8 without BOM; semicolon-separated prerequisite codes; source references at most 255 characters.
- 26 rows with listed subject codes; 29 individual relationships. These are encoded as VERIFIED_WITH_PREREQUISITES based on the supplied checklist and the user's stated interpretation of listed earlier-term requirements. This is source transcription, not independent institutional verification.
- Blank requisite cells remain UNVERIFIED (not proof of absence). Confirm whether blank means no prerequisites before enabling these subjects. The combined prerequisite/co-requisite heading and comma-separated lists do not explicitly define relationship type or AND/OR semantics; confirm before enforcing multiple requirements. All listed codes are retained.
- IT 303A: CACR (completed all course requirements from first year to third year second semester); IT 426: 4th Year Standing. Both UNVERIFIED, condition preserved in source reference, no fabricated edges. The asterisk in IT 303A title is retained from source.
- Classification is inferred: four explicitly named elective slots are elective; other checklist rows required. Elective option lists are not additional mandatory subjects. GE EL 003 spelling preserved exactly. Practicum weekly hours 0/0 and 6 units preserved; 486 hours in title.
- TOPCIT and DICT Diagnostic Exam notes are retained here as policy references, not fabricated course rows.
- Curriculum name/version strings are proposed identifiers; verify they do not collide with existing curriculum records or cohort assignments.

## Eligibility rules supplied by user (not implemented by this CSV)

Block already-passed target subjects and unresolved INC (refer to instructor). Failed or not-yet-taken targets may proceed only when applicable prerequisites are passed and other requirements are satisfied. Unclear proof, DRP and 4.00 require review/policy confirmation. Do not infer absence of a course from an incomplete screenshot. No grade threshold is invented.

## Import readiness

Static validation passed. Independent importer audit and isolated preview/commit tests remain pending. Check active BSIT program, existing subject variants, status semantics, blank cells, elective classification, multiple prerequisite parsing and scope. Do not import into active database until migrations 020/021 are authorized and deployed after remaining regression checks. No database was accessed or modified in this task.
