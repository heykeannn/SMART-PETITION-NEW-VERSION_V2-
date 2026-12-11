# Student Petition End-to-End Test Guide

Date: 2026-12-03

## Choose the environment first

**Isolated synthetic application:** `http://127.0.0.1:8093`. This uses `evsu_prereq_browser_20261203`, synthetic accounts, and private test uploads. It completed the browser workflow documented in the [implementation report](./SUPERADMIN_PREREQUISITE_END_TO_END_IMPLEMENTATION_REPORT.md).

**Production/local active application:** `http://localhost/SMART-PETITION-BACKUP`. Its database is `evsu_petition_system`. Migrations 027/032/033 have not been authorized or deployed. Do not expect its Submit gate to open until deployment and an explicit Super Admin configuration save are complete.

Do not mix accounts, uploaded evidence, group IDs, or URLs between these environments.

The synthetic server is bound to loopback. If it has stopped, start it in a separate terminal:

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
source /home/kean/evsu-prerequisite-validation-20261203-YkaJp3/test-env.sh
PHP_CLI_SERVER_WORKERS=4 /opt/lampp/bin/php \
  -d session.save_path=/home/kean/evsu-prerequisite-validation-20261203-YkaJp3/sessions \
  -d upload_tmp_dir=/home/kean/evsu-prerequisite-validation-20261203-YkaJp3/tmp \
  -d sys_temp_dir=/home/kean/evsu-prerequisite-validation-20261203-YkaJp3/tmp \
  -S 127.0.0.1:8093 -t /opt/lampp/htdocs/SMART-PETITION-BACKUP tools/dev_router.php
```

The synthetic credentials are in the protected local file `/home/kean/evsu-prerequisite-validation-20261203-YkaJp3/synthetic-accounts.json`. Read that file locally; do not enter real-account credentials into a report or chat. Fixture documents are in the same directory's `fixtures/` folder. They are visibly marked synthetic and must not be used as real academic evidence.

## Account roles and entry URLs

For the isolated app, use the following paths after `http://127.0.0.1:8093`. For the active app, append the same paths after `http://localhost/SMART-PETITION-BACKUP`.

| Order | Role / synthetic login | Open |
|---|---|---|
| 1 | Super Admin / `synthetic_superadmin` | `/employee/employee_login.php`, then `/superadmin/subject_prerequisite_management.php?program_id=1` |
| 2 | Student / `SYNTH-001` or `SYNTH-002` | `/student/student_login.php`, then `/student/student_apply.php` |
| 3 | Department Head / `synthetic_department_head` | `/employee/employee_login.php`, then `/department_head/departHead_petition_groups.php` |
| 4 | Accounting / `synthetic_accounting` | `/accounting/accounting_assessments.php`, `/accounting/accounting_payment.php`, then `/workflow.php` |
| 5 | Campus Director / `synthetic_campus_director` | `/workflow.php` |
| 6 | VPAA / `synthetic_vpaa` | `/workflow.php` |
| 7 | President / `synthetic_university_president` | `/workflow.php` |

Log out before changing roles in the same browser. Existing synthetic CCNA group **23 is already fully approved** and should be inspected, not submitted or approved a second time. The existing SYN 102 group is pending and already has petitions for both synthetic students. Duplicate submission to it is expected to be rejected.

## A. Configure prerequisites

1. Sign in as Super Admin first. Open Prerequisite Management and choose BSIT.
2. Search `CCNA 223`. Confirm the displayed exact code, title, and 3.0 units. Click **Edit Prerequisites**.
3. Choose **Yes, it has prerequisites**. Select `CCNA 213 — Introduction to Networks`. For a multiple-prerequisite test also select `SYN 101 — Synthetic Computing Foundations` in the isolated app.
4. An optional reference may be entered. Click **Save Prerequisites**.
5. Reload and reopen the editor. Expected: the selected prerequisite chips persist immediately. No separate confirmation or curriculum workflow is required.
6. Remove one chip and save. Expected: only that prerequisite is removed from the current configuration. Previous petition versions remain preserved.
7. To configure none, choose **No prerequisites required** and save. Expected: no selected prerequisites and the explicit no-prerequisite status after reload.
8. Do not confuse **Not Configured** with **No Prerequisites**. An unconfigured subject must remain blocked. In the synthetic data, `SYN 103` is reserved for this check.

For active CCNA 223, select only the actual configuration intended by the authorized Super Admin. The implementation does not preassign CCNA 213.

## B. Prepare a fresh repeatable synthetic petition

The already-approved CCNA test cannot accept another student. Use a new synthetic subject for a complete repeat:

1. As Super Admin open `/superadmin/management.php?section=subjects`. Use the existing Add Subject flow to create a new uniquely named synthetic subject and associate it with BSIT. Retain its exact displayed code/title.
2. In Prerequisite Management expand **Add exact standalone program identity**, link that new catalog subject, and enter its exact code/title and 3.0 academic units. For this isolated example use **3.0 lecture hours and 0.0 laboratory hours**. These are synthetic fixture values, not live CCNA values.
3. Add it as unverified. Search the new code, open **Manage exact identity**, and verify it against a clearly identified synthetic test source using the existing identity controls.
4. In the same management section save its term offering: **2023-2024 — 2nd Semester**, Accept petitions, Regularly offered: No, minimum 1.
5. Use **Edit Prerequisites** to save the desired zero/one/multiple configuration. Verify exact prerequisites are also identity-verified.
6. Prepare a clearly labeled synthetic record showing the logged-in synthetic student's name, BSIT, term, and the **new target's exact code and title with grade 5.0**. Existing `target.png` shows CCNA 223, so it cannot be reused for a differently named target.

For inspection without creating another target, open `/paos_documents.php?group_id=23` to see the completed CCNA revision history and `/department_head/view_petition.php?id=23` as Department Head to inspect its verified originals.

## C. Student application

1. Log out of Super Admin. Log in as the intended student, then open Apply for Petition.
2. Search and select the fresh target. Expected: exact identity and active term resolve server-side; no year/semester guessing is needed.
3. Upload the target record. Expected: an unambiguous 5.0 enables preliminary eligibility. A passing target, INC, unsupported, or unreadable target does not enable this failed-subject route.
4. With explicitly no prerequisites, no prerequisite evidence uploaders should appear.
5. With one or several prerequisites, the existing independent uploader appears for each unmet requirement. Upload passing evidence showing the exact required code/title and the logged-in student's identity. Synthetic student 1 may reuse its already verified CCNA 213 and SYN 101 evidence; student 2 has no verified prerequisite completion from the automated tests.
6. If using the provided fixtures for CCNA inspection: student 1 files use `target.png`, `prereq.png`, and `second.png`. Student 2's native PDFs use the `other-` prefix. `failed.pdf`, `inc.pdf`, `wrong-subject.pdf`, `other-wrong-owner.pdf`, and `unreadable.png` are negative fixtures; use an exact matching target context for those checks.
7. Expected: each required prerequisite must read as 1.0–3.0. A failed/INC/unreadable result keeps Submit unavailable. Completing only one of multiple required uploads is insufficient. OCR does not mark an outcome officially passed.
8. Click **Submit Petition** once. Expected: My Petitions shows the pending petition; all originals and preliminary claims are attached. Note the generated group/reference for subsequent roles.
9. Repeat the same valid submission. Expected: a duplicate active petition is rejected. If a group is already approved/closed, submission is also rejected.

## D. Department Head review

1. Log in as the Department Head for the subject's department. Open the new group from Petition Groups.
2. Open the target original and each prerequisite original. Expected: authorized access succeeds; another role/department is denied.
3. Assign an active department instructor using **Assigned Instructor**. The instructor needs an authorized rate for Accounting later. The synthetic instructor is `Synthetic Faculty`, PHP 200.44/hour.
4. Attempt approval before verification. Expected: approval is blocked for the missing target or prerequisite verification.
5. Verify the target after comparing its original. For each new prerequisite choose **Verify evidence**, **Passed**, add review notes, and click **Record Academic Review**. A failed/INC outcome must not permit approval. Existing verified passing proof is reused rather than verified again.
6. Approve the group after evidence and instructor requirements are satisfied. Expected: the group advances to Accounting; PAOS version 1 is generated. Use View PAOS to inspect the PDF and record the control number.
7. No Department Head approval of the Super Admin's prerequisite configuration is required. The Department Head verifies student evidence and academic completion.

## E. Accounting, payment, and remaining approvals

1. Log in as Accounting. Open the new group in Fee Assessments.
2. Confirm exact units and lecture/laboratory classification, instructor, and hourly rate. For the stated synthetic lecture example enter **6 weeks**, then **Calculate & Save Draft**.
3. Expected: PHP 200.44 × 3 × 6 × 1.15 = **PHP 4,149.11**, allocated across the actual eligible petitioner count. The institution's existing rules determine other classifications; do not substitute guessed rates or hours.
4. Publish the assessment. Expected: students receive their assessment and PAOS version 2 includes the financial snapshot.
5. Open Payment Verification. Record the authorized test OR and amount against each synthetic student's issued assessment. Partial payment must not enable the next approval. Payment verification alone must not record Accounting approval.
6. Open Accounting's Approval Queue and approve explicitly once all issued shares are fully paid. Expected: PAOS version 3, with the same control number.
7. Log out and sign in as Campus Director; open Approval Queue, inspect PAOS, and approve. Expected: version 4 and forwarding to VPAA.
8. Repeat as VPAA. Expected: version 5 and forwarding to President.
9. Repeat as President. Expected: petition approved, PAOS finalized at version 6, all actual signatories recorded, same control number, accessible final PDF and retained revision history.
10. Super Admin can monitor but must not approve any stage. Wrong-role, out-of-order, and duplicate approvals must remain blocked.

**Live CCNA warning specific to this data:** identity 22 currently has lecture/laboratory hours `0.0 / 0.0`. Its Accounting classification remains blocked until an authorized source-backed metadata correction is made. Do not replace those values with the synthetic lecture example. No financial formula change is needed or authorized by this implementation.

## F. Layout and acceptance checklist

- Check the existing application at desktop width and 390 px mobile width. Student evidence fields, status messages, and Submit behavior should remain usable with the existing design.
- The existing Super Admin page currently has horizontal overflow on mobile. This was observed and documented, not marked as passing or redesigned.
- Review browser console/network and PHP logs. Expected validation responses (403/419/422) differ from unexplained server errors. No unexplained 503 is acceptable during a normal valid submission.
- Automated injected failures confirmed database rollback and cleanup of original/claim files; do not inject failures into the active database for manual UAT.
- Deployment authorization, required migrations, explicit live prerequisite saves, and live financial metadata remain prerequisites to production end-to-end acceptance.
