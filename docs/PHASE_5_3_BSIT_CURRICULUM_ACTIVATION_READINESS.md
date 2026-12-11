# Phase 5.3 — BSIT Curriculum Review and Activation Readiness

**Result: Review & Correct is available and can safely correct the existing import. Activation is not ready.** Investigation used read-only queries against the active database and parser checks against the matching source fixture. No curriculum, student, petition, evidence, or verifier configuration records were changed. BSIT curriculum ID 1 remains inactive.

## 1. Runtime verification

Verified through the actual XAMPP PHP connection on 2026-11-30:

- Active database: `evsu_petition_system`; MariaDB 10.11.19.
- Schema version: **24**.
- `academic_foundation_schema_ready()`: **true**.
- Curriculum document import `importEnabled()`: **true**.
- Global MariaDB `read_only`: **OFF**, restored to the pre-deployment value. The application connection has `SELECT`, `INSERT`, `UPDATE`, and `DELETE` on this schema. No write probe was issued.
- Apache configuration test: **Syntax OK**. XAMPP serves `/opt/lampp/htdocs`; `AllowOverride All` is active for that document root and `mod_alias` is loaded. The project root [`.htaccess`](../.htaccess) returns 404 for `/app`, `/tools`, `/tests`, `/vendor`, `/storage`, `/.runtime`, and `/tmp`. [tests/fixtures/.htaccess](../tests/fixtures/.htaccess) denies all access. Therefore the deployment and test PHP files are not executable through their direct public HTTP paths. No test or migration HTTP request was issued.

## 2. Existing BSIT curriculum and source provenance

The active record for curriculum ID 1 is:

| Field | Stored value | Source-verified value |
|---|---|---|
| Program | BSIT | BSIT |
| Curriculum name | Bachelor of Science in Information Technology Curriculum | Consistent |
| Curriculum version | Board Resolution No. 76, series of 2020 | **Board Resolution No. 64, s. 2018; CMO No. 25, s. 2015** |
| Effective academic year | 2025-2026 | 2025-2026 |
| Status | Inactive | Keep inactive until all gates pass |

Import ID 1 records source file `BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx` with SHA-256 `da383707ae942dee376a83a88dafb68f166c1e79c330f9f61ad79b77dccf553`. That exactly matches the available fixture [BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx](../tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx). The XAMPP parser test passed and extracted 52 subjects, 155 units, nine term groupings, and 29 listed subject-code references. All 29 references resolve to subject codes in this curriculum; the source reference graph has no cycle.

The parser identifies the primary references in the document introduction. Board Resolution No. 76, s. 2020 is retained as an elective-section document reference and must not remain the main curriculum version. The stored provenance currently includes Board Resolution No. 64 and Board Resolution No. 76 but omits CMO No. 25. The correction workflow unions verified source references into the existing provenance, so the elective reference can remain while the missing CMO reference is added.

The existing import row stores 52 subjects and 155 units. The live curriculum mappings also total 52 subjects, 155 units, and nine year/semester groupings.

## 3. Existing academic review state

Current stored status for curriculum ID 1:

- Curriculum subject details: 28 `EXTRACTED`, 24 `REVIEW_REQUIRED`, **0 `VERIFIED`**.
- Requisite verification: all 52 curriculum subjects remain `UNVERIFIED`; there are **0 stored prerequisite edges**.
- Requirements: 50 rows are historically stored as `ambiguous`, all `REVIEW_REQUIRED`; two special requirements are `REVIEW_REQUIRED`.
- Academic notes: two, both `REVIEW_REQUIRED`.
- Verified applicable admission cohorts: **0**.

Reclassification against the exact source shows the 50 historical “ambiguous” rows are recoverable through the existing correction workflow: **24 are blank requisite cells and 26 are direct subject-code entries containing 29 total references**. All 50 stored requisite texts match the corresponding source rows. The two special entries are CACR and Fourth Year Standing; the stored Fourth Year Standing wording is “Fourth Year Standing,” while the source says “4th Year Standing.” The parser recognizes these as equivalent Fourth Year Standing markers.

The document parser does not classify any of the 29 source references as unresolved or ambiguous. That is an extraction result, not academic approval. A Super Admin must inspect the source rows and explicitly confirm each direct relationship; blank cells also require explicit review. No relationship should be confirmed merely by using a bulk button.

Comparing the source definitions with existing global and curriculum-specific subject definitions found **20 title differences** (no unit, lecture-hour, or laboratory-hour differences): IT 113, IT 123, IT 143, IT 163, RIZAL 001, IT 223, IT 263, IT 333, IT 353, IT 363, IT 373, IT 383, IT 323, IT 353A, IT 363A, IT 373A, IT 383A, IT 393, IT 303, and IT 303A. The comparison UI displays source, global, and curriculum-specific definitions side by side. Accept reviewed mappings only in the BSIT curriculum-specific definition; the workflow preserves global historical subject rows.

## 4. Review & Correct and activation UI

Static inspection of the current Super Admin template confirms the inactive imported curriculum row exposes **View Curriculum**, **View Prerequisites**, **Review & Correct**, and **Activate Curriculum**. The activation button is disabled while activation blockers exist. The correction screen reuses the document preview and existing controls:

- Review All Extracted Records.
- Confirm Reviewed Subjects Without Listed Prerequisites.
- Confirm Selected Direct Prerequisite Relationships.
- Confirm Safe Curriculum-Specific Mappings.
- Show Only Records Requiring Attention.
- Side-by-side subject conflict review.
- Separate CACR and Fourth Year Standing review controls.
- Academic-notes review and a recalculated confirmation summary.

The preview is tied to the existing inactive curriculum ID and refuses a document unless its SHA-256 matches the recorded source. Saving preview edits changes only the session preview; final confirmation persists corrections transactionally to the existing record and keeps the curriculum inactive. No second curriculum is created. This report verifies template routes and conditions statically; it did not sign in to a browser or submit the correction form.

## 5. Current activation blockers

The live `curriculum_activation_issues(1)` returned these five blockers:

1. **No verified admission cohort is mapped to this curriculum.** The institution must approve which admission years use this version. Do not infer cohort applicability from its effective year.
2. **Subject details and requisite cells still require academic review.** All 52 prerequisite states are unverified and no prerequisite edges are stored.
3. **Extracted requirements remain unresolved or unreviewed.** This includes the 50 correctable historical requisite rows and the two special requirements.
4. **Both curriculum-level academic notes remain unreviewed.** Review the TOPCIT and DICT notes against the official document and applicable policy.
5. **Fourth Year Standing has no approved policy and evidence handler.** The activation gate deliberately blocks this special requirement even if its source text is reviewed.

No stored prerequisite edges currently exist, so there is no existing cycle. The source-derived candidate graph has no cycle; the workflow also checks relationships when they are confirmed and during activation.

The version string is currently wrong even though it is non-empty. The gate validates required metadata presence and year format, but it does not independently know whether a supplied resolution is the correct primary reference. Correct and source-check the version in Review & Correct before treating metadata as ready.

The academic verifier allowlist is empty. Do not assign a role without institutional approval. Cohort verification and student academic-evidence decisions remain unavailable until the institution approves the verifier role(s). Fourth Year Standing also remains blocked until the institution defines its criteria and acceptable evidence. Do not invent admission cohort mappings or standing policy.

## 6. Manual Super Admin review instructions

1. Sign in as Super Admin and open **Curriculum & Prerequisites → Curriculums**.
2. Locate the BSIT curriculum row with ID 1 and choose **Review & Correct**. Confirm the row is still inactive.
3. Upload the original DOCX only if prompted. It must be the exact recorded source with SHA-256 `da383707ae942dee376a83a88dafb68f166c1e79c330f9f61ad79b77dccf553`. The matching local fixture is linked above. A different revision will be rejected by the existing-source fingerprint check.
4. Verify the metadata against the document introduction: set the main version to **Board Resolution No. 64, s. 2018; CMO No. 25, s. 2015**, and effective year to **2025-2026**. Keep Board Resolution No. 76, s. 2020 only in the elective-related source provenance. Verify 52 subjects, 155 units, nine terms, 29 listed references, both special requirements, and both academic notes.
5. Review every subject detail. Use the attention filter to work through the 24 blank cells, the 26 direct-reference rows, the special requirements, and title conflicts. Confirm blank cells only after checking the source. Confirm direct prerequisite links only after reviewing every listed code and its direction. Keep ambiguous logic unresolved if the source does not establish it.
6. Compare each flagged subject definition side by side. For the 20 title differences, accept the correct source-specific mapping only after review; do not overwrite the global subject catalog.
7. Review CACR and Fourth Year Standing separately. Review the TOPCIT and DICT academic notes separately. Mark only items actually reviewed against the source. Source review does not approve a standing policy or make an academic evidence decision.
8. Choose **Save Preview Corrections** to refresh the summary. This does not persist database corrections. Recheck every pending count, reference, mapping, and special requirement.
9. When the preview is correct, use **Confirm Curriculum Corrections** and the explicit confirmation modal. This saves transactionally to curriculum ID 1, preserves its identity and import fingerprint, records audit history, and leaves it inactive.
10. Return to the Curriculums tab and inspect the remaining blocker list. Do **not** activate until the university approves the applicable cohort mapping, authorizes academic verifier role(s), resolves the Fourth Year Standing criteria/evidence policy, and all academic reviews pass the activation gate.

## 7. Test results and scope

- `/opt/lampp/bin/php tests/test_curriculum_docx_parser.php`: **PASS**; asserts source references, 52 subjects, 155 units, nine terms, 29 requisite references, CACR, Fourth Year Standing, and the elective-only Board Resolution No. 76 reference.
- Active schema/readiness, import flag, write-mode, curriculum status, review counts, fingerprint, and activation issues: **read-only checks completed**.
- Apache `httpd -t`: **Syntax OK**; deny rules and `AllowOverride All` confirmed from the live XAMPP configuration.
- No migration was run. No active records were modified. No verifier was configured. Curriculum ID 1 remains inactive.
- Browser form submission and a full persisted correction were not tested; those are intentionally left for the authorized Super Admin review of the official source.
