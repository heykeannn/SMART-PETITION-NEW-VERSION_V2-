# Actual Petition Submission Failure Fix

## Exact root cause

The failure was **private upload-directory permissions**, not missing migrations or manual identity verification.

Apache runs PHP as `daemon` (UID/GID 1). The configured directory `/home/kean/.local/share/evsu/uploads` granted that user only **--x**. It could traverse the directory but could not create evidence files. CLI tests ran as directory owner `kean`, so their successful saves did not establish Apache write access.

The real access log shows target/prerequisite POSTs returning 200 followed by repeated submission **503** responses at 02:14 on 2026-12-03. The Apache error log recorded `RuntimeException code=0`. `save_petition()` called `upload_directory()` before beginning its transaction; the write check threw before any INSERT. The global exception handler returned plain text rather than an actionable submission response.

## Reproduction and HTTP result

Authenticated Playwright MCP testing used the real Apache PHP handler, the same project source, isolated synthetic database/accounts/storage, and the same restrictive ACL. Both PNG checks succeeded: **CCNA 323 = 5.0**, **CCNA 313 = 2.8**. Submit enabled and an ordinary button click sent an actual POST to the student application endpoint.

| Stage | Actual response |
|---|---|
| Before correction | **503**, `The service is temporarily unavailable. Please contact the system administrator.` |
| Improved failure response, directory still unwritable | **503 JSON**, `ok:false`, explicit private-storage message and diagnostic reference; shown once beside Submit |
| Same validated files/session after allowing Apache writes | **200 JSON**, `ok:true`, `petition_id:33`, redirect to Student My Petitions |
| Duplicate final POST | **422 JSON**, `You already have an active petition for this subject and term. Open My Petitions to review it.` |

No application JavaScript exception prevented the request. Console errors corresponded to deliberate negative HTTP cases and initial temporary-harness setup. An initial native-PDF fixture was not accepted in Apache; final reproduction and acceptance used the unchanged working PNG OCR path.

## Changes made

- Corrected the active directory ACL with `setfacl -m u:daemon:-wx /home/kean/.local/share/evsu/uploads`. Apache receives write/traverse permission without directory listing or public access. Ownership, existing file permissions, and parent ACLs were preserved. An authenticated test probe running as Apache UID 1 successfully moved and deleted its temporary file in the actual production storage directory.
- [app/apply_petition.php](../app/apply_petition.php): unexpected storage/persistence failures return clear JSON with a diagnostic reference. Logs contain exception class, SQLSTATE/driver code and category, without credentials, evidence or SQL bindings. Readiness now includes existing duplicate/closed-group guards.
- [app/petitions.php](../app/petitions.php): shared early availability checks mirror the existing catalog-subject/student/term uniqueness rule and closed/Department Head-approved group rules. They run before storage; original transactional checks remain for race safety. Persistence SQL, evidence binding and rollback cleanup were preserved.
- [assets/js/student_apply.js](../assets/js/student_apply.js): submission failures appear once beside the visible button; validation rejection disables stale submission readiness; local guard failures give guidance. Removed an obsolete manual-identity-review fallback message.
- [test_petition_submission_availability.php](../tests/test_petition_submission_availability.php): focused availability/persistence regression coverage.

No UI design, upload sequence, OCR engine, prerequisite authority, identity verification records, PAOS, Accounting, payments, financial metadata or downstream routing was changed.

## Database findings

Verified XAMPP MariaDB at socket `/opt/lampp/var/mysql/mysql.sock`, host `keanuo-HP-EliteBook-830-G6`, port 3306, version 10.11.19. Runtime connects to `evsu_petition_system`; submission schema readiness is **true**. Migrations **027/032/033 are present**; 028 remains absent. No migrations or production DDL/DML were performed.

Definitions of all ten relevant persistence/configuration tables match the migrated synthetic schema, ignoring auto-increment counters: petitions, groups, target documents, prerequisite evidence, OCR claims, both canonical configuration tables, academic proofs, student records and proof-record links. Required columns, nullable grade/reason, foreign keys, indexes, JSON/identity checks and configuration reference support are present. The actual INSERTs are compatible. There was **no SQL constraint error in the reported failure**; its diagnostic category is private storage, SQLSTATE none, driver 0.

The only deliberate database error was isolated rollback injection: SQLSTATE **45000**, driver **1644**. It verifies recovery and is not a production schema defect.

## Focused acceptance results

- Authenticated Apache browser button: **passed**; submission 200, redirect and visible confirmation/My Petitions entry.
- Database: synthetic petition **33**, group **31**, configuration **39**; target document **24**, prerequisite proof **7**, exact prerequisite identity **39**, and one target OCR claim all exist. Petition and both evidence records remain **pending**. Both saved SHA-256 values match the independently uploaded screenshot.
- Department Head: application GET **200**; both target and prerequisite originals returned **200**, each 49,955 bytes. Original evidence verification remains mandatory.
- Error display: unwritable isolated storage returned an actionable 503 JSON message with reference, displayed once beside Submit.
- Duplicates: readiness becomes ineligible, Submit disables, final POST returns **422**; only one synthetic application exists for that student/subject/term.
- Availability regression: **10 checks passed**, including open/closed groups, Department Head approval gate, transaction rollback of temporary group changes, pending evidence, canonical reference and claim retention.
- Actual Apache failure injection after file moves: **passed**. All nine affected table counts remained unchanged, target/prerequisite/claim files were removed, no partial petition remained, and the isolated trigger was dropped.
- PHP/JavaScript syntax, editor diagnostics and focused whitespace checks: passed. No full regression suite was repeated.

Evidence: [My Petitions](./screenshots/actual-submission-my-petitions.png), [Department Head access](./screenshots/actual-submission-dh-access.png). Protected HTTP/console traces, detailed results, ACL snapshots and source rollback patch are retained in `/home/kean/evsu-actual-submission-20261203-WH3TP6`. Temporary Apache test entry points were removed after testing; synthetic database records/files remain isolated.

## Remaining live blocker and manual testing

**Production CCNA 323 identity 12, term 5 (2024–2025 Second Semester), already belongs to approved group 13.** Historical petitions 12 and 13 are approved. That group cannot accept further applications under the existing rules. No historical petition was deleted or group reopened. The interface now reports this legitimate closed/duplicate condition instead of enabling a misleading submission.

Reload the active [Student Application](http://localhost/SMART-PETITION-BACKUP/student/student_apply.php). Review My Petitions if an application already exists. For a new application, the authorized academic office must provide an eligible open offering/term through the existing configuration workflow. Then upload target 5.0, upload required passing prerequisite evidence, submit, and confirm pending status. No manual Verify Identity action is required. The Department Head reviews the originals before approval. Authenticated production submission was not performed against real student records.

For rollback, reverse `/home/kean/evsu-actual-submission-20261203-WH3TP6/submission-fix.patch` only after `git apply --check -R` succeeds. Restore the original ACL with `setfacl --restore=/home/kean/evsu-actual-submission-20261203-WH3TP6/active-upload-acl.before` only if intentionally reverting the storage correction; that restores the original Apache write failure. Preserve unrelated working-tree changes. No production database rollback is necessary.
