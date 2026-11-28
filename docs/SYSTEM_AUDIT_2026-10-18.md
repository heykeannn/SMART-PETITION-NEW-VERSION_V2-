# System audit — EVSU Petition System

> **Historical-record note (2026-11-26):** this dated report is preserved as
> written, including pre-reorganization SQL filenames and line numbers. The
> current locations are `assets/database/schema/current_schema.sql`,
> `assets/database/legacy/v2_schema_proposal.sql`, and
> `assets/database/legacy/legacy_schema.sql`. See
> `assets/database/documentation/MIGRATION_HISTORY.md`.

Date: 18 October 2026. Scope: kasalukuyang workspace; review lamang, walang binagong application code o database.

**Resulta: partial implementation pa ang system. May authentication at petition-submission backend, pero hindi pa kumpleto ang proseso mula submission hanggang approval, assessment, payment, at class activation. May confirmed bug na humaharang sa normal student submission.**

## Saklaw at validation

- In-inventory at sinuri ang 106 first-party source files: 56 PHP, 13 JavaScript, 34 CSS, at 3 SQL. Kasama ang lahat ng role folders, `app/`, root entry points, `tools/`, at `tests/`.
- Sinuri rin ang `.env.example`, `.htaccess`, `.gitignore`, `.vscode/launch.json`, README files, dependency metadata, at available MySQL log/configuration.
- PHP lint: **59/59 files passed**, kasama ang 3 vendored PHPMailer source files. Local CLI: PHP 8.2.12. Syntax validation ito, hindi patunay na gumagana ang workflows.
- Static form/route scan: **1 POST form na walang CSRF field** at **5 references sa PHP files na wala sa project**.
- Isolated CLI reproduction: ang submission-shaped POST na walang `csrf` ay tinanggihan ng tunay na `app/bootstrap.php`, na may **HTTP 419**. Walang database access o write sa probe.
- CSS local `url(...)` references: walang missing asset na nakita sa scan. May responsive media queries; walang browser visual/accessibility certification na ginawa.
- Walang `.env` sa workspace. Wala rin sa audit process environment ang `APP_URL`, `APP_KEY`, `DB_USERNAME`, `UPLOAD_DIR`, at `SMTP_HOST`. Posibleng may hiwalay na Apache environment configuration; hindi iyon na-verify.
- Walang authenticated end-to-end browser run, live SMTP delivery, database migration, payment transaction, o concurrency test na ginawa. Walang live database na binago. Vendored library: inventory/syntax/integration check lamang, hindi buong third-party vulnerability audit.

Priority: **P1** = humaharang sa core workflow o mahalagang correctness issue; **P2** = functional/operational gap; **P3** = usability/maintenance improvement. Ang missing modules ay batay sa mga ipinapakitang capability ng kasalukuyang UI; kailangang kumpirmahin pa ang opisyal na university policy.

## Mga kailangang unahin

### 1. [P1] Hindi makapag-submit ang student gamit ang normal form

Evidence: `student/student_apply.php:70`; `app/bootstrap.php:28` at `:43`.

Walang `csrf_field()` sa loob ng petition form. Ang token sa logout form sa parehong page ay hindi kasama sa petition submission. Lahat ng POST ay dumadaan sa `check_csrf()` bago makarating sa submission handler, kaya HTTP 419 ang resulta kahit valid ang subject, term, grade, at file.

Kailangan: CSRF field sa mismong petition form, pagkatapos ay isang authenticated submission check na nagpapatunay na naisave ang petition, membership, document metadata, at private file.

### 2. [P1] Wala pang approval processing at status progression

Evidence: `assets/database/schema.sql:115`; `app/petitions.php:50`; `campusdirector/campusdirector_dashboard.php:114`; `vicepresident/vicepresident_dashboard.php:114`; `president/president_dashboard.php:114`.

May `petition_approvals` table pero walang first-party PHP query na gumagawa, nagbabasa, o nag-a-update ng approval records. Walang approve/reject/endorse handler o workflow initialization. Nagsisimulang `pending` ang petition/group at walang implemented action para maituloy ang approval.

Sa Campus Director, VPAA, at President dashboards, walang assignment/query para sa `$subject_summary`; literal na zero ang counters. Ang `Open` button sa line 147 ng bawat page ay walang link o handler.

Kailangan: agreed approval order, current-step queue, detail view, approve/reject with remarks, actor/role/scope validation, duplicate-action protection, transaction para sa status at audit, at resubmission policy.

### 3. [P1] Walang staff document/eligibility review

Evidence: `app/petition_detail.php:8`; `department_head/view_petition.php:7`; `assets/database/schema.sql:106`.

Naipapakita at nada-download ang document, pero walang action na mag-verify/reject nito, mag-record ng findings, o magpasya kung eligible ang student. May verification columns pero walang writer. Wala ring hiwalay na eligibility review fields sa canonical petition model.

Kailangan: review queue, evidence decision, reviewer/date/remarks, correction/resubmission, at malinaw na pagkakaiba ng document verification at overall petition approval.

### 4. [P1] Hindi pa implemented ang minimum-petitioner rule

Evidence: `app/petitions.php:50`, `:72`, `:78`.

Naiimbak ang `min_petitioners`, ngunit walang threshold-triggered endorsement o eligibility gate. Binibilang sa displayed count ang `pending`, `under_review`, at `approved` applications kahit hindi verified ang dokumento. Kaya ang count ay submitted/active applications, hindi confirmed eligible petitioners.

Kailangan: agreed definition ng eligible active member, magkahiwalay na submitted at eligible counts, at transaction-safe threshold evaluation. Huwag gawing official eligible count ang kasalukuyang display.

### 5. [P1] Hindi gumagana ang fee computation at assessment issuance

Evidence: `accounting/accounting_assessments.php:101`; `assets/database/schema.sql:123`; `app/petitions.php:82`.

Walang accounting data loader o handler para mag-compute, mag-confirm, at mag-issue ng assessment. Student side ay reader lamang ng existing `fee_assessments` records. Walang implemented rate/hours/group-total/share calculation at historical input snapshots.

Kailangan: approved fee formula, instructor rate and teaching hours, eligible participant snapshot, exact centavo allocation, immutable issued amount, revision policy, due dates kung required, at assessment issuance audit.

### 6. [P1] Mali ang source ng displayed “Total Fee”

Evidence: `app/petitions.php:82`; `student/student_payment.php:91`.

Parehong `a.amount` ang `total_fee` at `my_share`. Ang assessment ay naka-link sa isang student's petition, kaya walang hiwalay na group-total source. Kapag total class fee ang ibig sabihin ng UI, student share ang naipapakita sa parehong columns.

Kailangan: group assessment total at per-student assessment amount, o palitan ang UI labels ayon sa tunay na stored meaning. Ipakita rin ang paid amount at remaining balance bawat assessment para malinaw ang installments.

### 7. [P1] Nawawala ang payment-verification endpoint

Evidence: `accounting/accounting_payment.php:109`; `assets/database/schema.sql:133`.

Ang form ay nagpo-POST sa `accounting/process_payment.php`, na wala. Wala ring loaders para sa `$subject_info` at `$student_list`, at walang PHP writer sa `payments`. Walang automatic advance matapos mabayaran ang group.

Ang kasalukuyang form ay student ID at OR number lamang; kailangan nitong matukoy ang tamang assessment/payment at validated amount. Ang canonical schema ay may provider transaction/idempotency fields, pero walang dedicated recorded-by/verified-by payment columns at hindi unique ang `receipt_reference`.

Kailangan: piliin ang manual cashier/OR flow o provider flow ayon sa requirement. Para sa manual flow: assessment reference, amount, valid unique receipt scope, recorder/verifier identity, partial-payment handling, balance locking, duplicate protection, correction/refund policy, at audit. Payment gateway integration ay optional maliban kung nasa requirements.

### 8. [P1] Walang instructor model/assignment sa ginagamit na schema

Evidence: `department_head/departHead_instructors.php:100` at `:136`; `app/petitions.php:71` at `:77`; `assets/database/schema.sql`.

Wala ang `edit_instructor.php` at `add_instructor_process.php`. Walang `$instructors` query. `NULL AS instructor` ang queries para sa student at department groups. Walang `faculty_profiles` o `faculty_assignments` table sa canonical schema.

Kailangan: faculty profile, rank/rate, teaching load, assignment history, acceptance/decline kung required, at constraints na pipigil sa conflicting current assignments. Ang sample instructor names/rates sa department dashboard ay kailangang palitan ng actual data.

### 9. [P1] Hindi pa functional ang administrative maintenance

Evidence: `superadmin/admin_user_management.php:101` at `:212`; `assets/js/admin_user.js`; `superadmin/admin_subject_management.php:98` at `:197`; `assets/js/admin_subject.js`; `department_head/departHead_subjects.php:131` at `:170`.

Static HTML rows ang admin users/subjects. Modal open/close lang ang JavaScript; walang save/update/delete request handlers. Wala ang department subject add/edit processing files. May CLI account provisioning sa `tools/create_account.php`, pero hindi nito pinapalitan ang promised web administration.

Wala ring implemented management/import process para sa departments, programs, terms, petition windows, subject-program mapping, offerings, at verified term enrollments. Kailangan ang mga record na iyon bago may lumabas na available subjects.

Kailangan: validated administrative CRUD/import, scope checks, deactivation sa halip na pagkawala ng history, enrollment verification provenance, at bootstrap instructions para sa unang admin at academic records.

### 10. [P1] Hindi tugma ang schemas at setup documentation

Evidence: `tools/setup.php:14`; `assets/database/schema.sql:1`; `assets/database/schema_v2.sql:24`; `assets/database/README.md:3`.

| File | Aktuwal na gamit/estado |
| --- | --- |
| `schema.sql` | Canonical installer input; 21 tables; ito ang contract ng kasalukuyang PHP. |
| `schema_v2.sql` | Separate review draft; 24 tables; ibang petition, auth, assessment, payment, at audit contracts. |
| `schema_legacy.sql` | Old 14-table design; ibang database name at identity/profile fields. |

Hindi compatible replacement ang v2: wala rito ang `users.auth_version`, `student_otps`, `auth_rate_limits`, `petition_groups`, at `fee_assessments` na ginagamit ng current code. Sa v2, shared group ang `petitions`; sa canonical schema, individual application ito. May required `audit_logs.entity_type` din sa v2 na hindi sinusupply ng `audit()`.

Outdated ang database README na tumutukoy sa `schema.sql` bilang original design. Wala ang `docs/SETUP.md` na binabanggit ng installer. Wala ring upgrade/migration implementation; fresh-empty-database installation lang ang available.

Kailangan: isang authoritative schema, updated setup guide, at reviewed migration kapag may existing data. Huwag basta i-import ang v2 sa ginagamit na database.

### 11. [P1, depende sa confirmed workflow] Faculty/Cashier/Registrar at class activation ay wala

Evidence: `superadmin/admin_workflow.php:183`, `:203`, `:243`; `superadmin/admin_user_management.php:169`; `app/auth.php:3`; `assets/database/schema.sql:21`.

Ipinapakita ng UI ang Faculty, Cashier, at Registrar, ngunit wala sila sa canonical user-role enum, dashboard routing, o dedicated pages. Wala rin ang canonical `classes`/`class_students` tables at activation/roster/schedule processing.

Kailangan: kumpirmahin kung separate offices/roles sila o merged responsibilities. Kung bahagi ng approved process, idagdag ang roles, permissions, pages, assignment/payment/registration operations, at final class creation. Kung hindi, itugma ang UI sa tunay na process.

## Iba pang functional gaps

### 12. [P2] Mock data pa ang reports, logs, at maraming dashboard

Evidence: `superadmin/admin_report.php:93`; `superadmin/admin_logs.php:112`; `superadmin/admin_petition_management.php:105`; `superadmin/admin_workflow.php:96`; `department_head/departHead_dashboard.php:76`; `department_head/departHead_students.php:90`.

- Admin reports: literal na 124 total, 86 approved, 24 pending, 14 rejected; static charts at subject rankings.
- System logs: fixed dates, users, actions, at IPs sa HTML; hindi binabasa ang tunay na `audit_logs` table.
- All/pending/approved/rejected petition pages: fixed rows; hindi tunay na filtered queries.
- Workflow tracking: nagpapalit ng modal title/student ang JS, pero fixed ang approval timeline.
- Department dashboard: zero counters at fixed instructor rates/loads; hindi ginagamit ang loaded groups para sa metrics.
- Department Students: hardcoded empty state kahit may actual applicants.
- Department Reports: walang populated report datasets; Accounting at executive dashboards ay blank/zero defaults.

Kailangan: real queries/aggregations, academic-term filters, scoped results, at actual audit history. May Generate/PDF/Excel buttons sa admin report ngunit walang implementation; idagdag kung required.

### 13. [P2] Walang persistent notification system

Evidence: `assets/js/student_dropdown.js:23`; `assets/js/admin_dropdown.js:23`; `assets/database/schema.sql`.

`Mark all as read` ay nag-aalis lang ng CSS class at nagtatago ng badge sa current page. Walang notification table sa canonical schema, API, creation events, o persisted read state. OTP email lang ang implemented outbound email.

Kailangan: notifications para sa review decision, assessment, payment confirmation, at class activation; read/unread persistence at recipient ownership checks.

### 14. [P2] May definite JavaScript null access sa admin pages

Evidence: `assets/js/admin_dropdown.js:38` at `:41`; `superadmin/admin.php:145`.

Kinukuha ang `petitionManagementMenu` at `petitionManagementButton`, pagkatapos ay tinatawag agad ang `.classList`/`.parentElement`. Wala ang IDs sa ilang pages na naglo-load ng script, kabilang ang admin dashboard/user/subject/report/log/workflow pages. Magta-throw ang DOMContentLoaded callback kapag `null` ang menu.

Kailangan: element guards o page-specific initialization. Hindi nito awtomatikong ibig sabihing patay ang lahat ng JS sa page; ang affected callback ang mapuputol.

### 15. [P2] Search, filters, pagination, at status labels ay hindi integrated

Evidence: `student/student_myPetition.php:74`; `department_head/departHead_petition_groups.php:80` at `:121`; `campusdirector/campusdirector_dashboard.php:170`; `assets/js/admin_workflow.js:10`.

Maraming search/filter controls ang walang form submission o JS listener. May local search ang admin workflow, pero sample rows lang ang sini-search. Static/disabled ang pagination at walang backend LIMIT/OFFSET sa student/group lists.

Lowercase values gaya ng `approved`/`rejected` ang nasa database, pero uppercase phrases gaya ng `FULLY APPROVED`/`CLASS ACTIVATED` ang badge/filter conditions sa ilang templates. Laging `status_gathering` ang student row badge class kahit ibang status.

Kailangan: central stored-status-to-display mapping, real filters, stable pagination, at explicit academic-year/term scope. Ang student/group queries ay kumukuha rin ng historical terms habang may screens na nagsasabing current-term records.

### 16. [P2] Password recovery at password-policy UX ay hindi kumpleto

Evidence: `employee/employee_forgotpass.php:20`; `employee/employee_changepass.php:46`; `assets/js/password_validation.js:18`; `app/change_password.php:9`.

Forgot Password page ay instruction lang na kontakin ang admin; wala ring implemented administrator reset action. May working change-password backend para sa logged-in employee pero walang dashboard navigation papunta rito.

UI/JS ay nagsasabing 8+ characters at character-class requirements; backend ay 12–72 bytes gamit ang `strlen()` at walang parehong character-class checks. Maaaring sabihing valid/strong ng UI ang password na itatakwil ng backend.

Kailangan: pare-parehong policy at validation, madaling ma-access na Change Password, at controlled administrator reset o expiring single-use reset flow. Hindi kailangan ng public signup kung provisioned accounts talaga ang design.

### 17. [P2, conditional requirement] Walang OCR processing

Evidence: `assets/js/student_apply.js:43`; `assets/database/schema.sql:110`.

Tamang sinasabi ng UI na walang OCR na naganap; file selection lang ang ginagawa ng JavaScript. Walang OCR worker/library/service integration, grade extraction/confidence, o detected-grade persistence.

Kung required ang OCR, implement ito bilang assistance sa staff review, kasama ang failure/manual-review path. Kung manual review ang agreed scope, hindi kailangang idagdag ang OCR, pero kailangang kumpleto ang review workflow sa finding 3.

### 18. [P2] Walang withdrawal/correction/resubmission workflow

Evidence: `app/petitions.php:47` at `:53`; `student/student_myPetition.php:118`; `app/petition_detail.php`.

May status values at duplicate-active-petition protection, ngunit walang student withdrawal/cancel action, document replacement, correction request, decision remarks display, o reopening/appeal process. Isang group lang bawat subject/term at hindi na tumatanggap kapag nasa closed status.

Kailangan: agreed lifecycle, retained evidence history, epekto sa group threshold/assessment, at explicit policy para sa rejection at pag-open muli. Huwag i-assume na required ang multiple sections o appeals nang walang policy.

## Deployment, testing, at maintainability

### 19. [P1 for local bring-up] Hindi configured ang inspected checkout

Evidence: `.env.example`; `app/config.php:24` at `:36`; `app/petitions.php:13`; `app/mail.php:9`.

Walang `.env` at wala ang key settings sa audit process environment. Kailangan ng APP_URL, sufficiently long APP_KEY, DB connection/user, approved student domains, SMTP settings, at existing writable private upload directory outside the web root. Kapag wala ang APP_URL sa subfolder deployment, root-relative URLs ang mabubuo; kapag walang APP_KEY/DB_USERNAME, magfa-fail ang relevant backend calls.

Hindi ito patunay na walang configuration ang hiwalay na Apache process. I-verify ang aktuwal na deployment environment bago mag-diagnose ng production failure.

Available MySQL log: nag-record ng successful startup noong October 13, 2026 sa port 13367. `.env.example` uses port 3306. Hindi patunay ng current server health ang historical log; itugma ang connection sa intended instance.

### 20. [P2] VS Code development-server launch ay hindi gumagamit ng protective router

Evidence: `.vscode/launch.json:31`; `tools/dev_router.php:1`; `.htaccess:1`.

May router na nagba-block ng sensitive paths, pero ang bundled VS Code launch ay `php -S localhost:0` na walang router argument. Ang PHP built-in server ay hindi nag-a-apply ng Apache `.htaccess`, kaya wala ang equivalent route restrictions sa launch configuration na iyon. Maaaring ma-serve ang sensitive static files kapag accessible ang dev server at umiiral ang files.

Kailangan: gamitin ang supplied router sa dev launch at i-verify ang sensitive-path denial sa tunay na web server. Conditional configuration risk ito; walang live secret exposure na kinumpirma sa audit.

### 21. [P2] Walang application regression/integration test suite

Evidence: `tests/smtp_server.php` lamang ang laman ng tests folder noong scan.

SMTP sink/helper lang ito, walang test assertions o runner para sa system. Kailangang ma-verify ang OTP expiry/reuse/attempts, CSRF, authorization/ownership, duplicate concurrent submission, upload validation, approval order, threshold eligibility, assessment rounding, at duplicate/partial payments. Isang complete acceptance scenario mula student request hanggang final class roster ang pangunahing missing validation.

### 22. [P2] Kulang ang setup at operational documentation

Evidence: root `README.md`; `tools/setup.php:13`; `app/bootstrap.php:8`; `app/auth.php:55`.

Title/image lang ang root README; missing ang setup guide. Walang documented migration/rollback, backup-and-restore procedure para sa DB at private documents, scheduled cleanup ng expired OTP/rate-limit rows, o release verification. Generic exception class/code lang ang operational error log; kulang ang sanitized diagnostic context para madaling matukoy ang failure.

Kailangan: reproducible install/configure/provision steps, safe diagnostics with request IDs, backup/restore verification, cleanup/retention procedures, at dependency update process. May vendored PHPMailer metadata/license, pero walang Composer manifest/lock para sa reproducible dependency management.

### 23. [P3] UI accessibility at duplicated layout/style maintenance

Evidence: `index.php:25`; shared profile dropdown markup; `assets/js/admin_subject.js`; `assets/js/admin_user.js`; `assets/css/`.

Clickable `div` ang home login cards at profile controls; kulang ang semantic button/link behavior at keyboard handling. Modals lack complete focus management/ARIA dialog behavior. May responsive CSS, pero hindi pa browser-tested ang focus order, screen-reader labels, mobile layouts, at large tables.

Exact duplicate CSS groups sa hash scan:

- `admin_approved.css`, `admin_pending.css`, `admin_rejected.css`, `superadmin_petition_management.css`.
- `campusdirector_dashboard.css`, `president_dashboard.css`, `vicepresident_dashboard.css`.
- `employeelogin.css`, `superadmin_login.css`.

Kailangan: accessible semantic controls at shared templates/styles upang hindi paulit-ulit ang fixes sa maraming role pages. Secondary ito sa core workflow blockers.

## Coverage per module

| Area | Implemented foundation | Kulang / pangunahing findings |
| --- | --- | --- |
| Root: `index.php`, `petition.php`, `logout.php`, `document.php` | Entry routing, POST logout, authorized private-document download | Deployment configuration, keyboard-friendly entry controls |
| `app/config.php`, `bootstrap.php`, `auth.php`, `page.php` | PDO prepared statements, environment loader, sessions, CSRF, role checks, profile lookup, rate limits, audit helper | Complete workflow services; deployment and diagnostic setup |
| Auth controllers + `mail.php` | Employee login, student OTP request/verify, password change, SMTP wrapper | Recovery/reset; consistent password policy; live integration validation |
| `app/petitions.php`, `apply_petition.php`, `student_data.php`, `petition_detail.php` | Offering eligibility query, transactional group/membership creation, private uploads, student/group/assessment reads | Form CSRF integration; evidence review, progression, assignment, issuance, financial presentation |
| Student: all 8 PHP pages | Real account/profile display; petition/assessment/detail queries; OTP forms | Submission blocker, lifecycle actions, filters, timeline, optional OCR/PDF output |
| Employee: all 3 PHP pages | Login and authenticated password change | Reset process, discoverable password change |
| Department Head: all 7 PHP pages | Scoped petition-group list, group detail, document access | Review/endorsement; actual students/reports/metrics; faculty and subject maintenance |
| Accounting: all 3 PHP pages | Role guard and UI shells | Data loading, fee computation/issuance, payment recording/verification |
| Campus Director: 1 PHP page | Role guard/profile/layout | Queue query, real counters, detail link, decisions |
| VPAA: 1 PHP page | Role guard/profile/layout | Queue query, real counters, detail link, decisions |
| President: 1 PHP page | Role guard/profile/layout | Queue query, real counters, detail link, decisions |
| Superadmin: all 11 PHP pages | Role guard, navigation, modal interactions | Live dashboard/data/CRUD/reports/logs/workflow; reset; exports |
| `assets/js/`: all 13 files | Navigation, dropdowns, OTP paste/timer, password visibility, modal toggles | Save/edit handlers, most filters, persistent notifications, null guards, policy alignment |
| `assets/css/`: all 34 files | Existing layouts, responsive rules, existing local asset paths | Browser/accessibility validation, deduplication |
| `assets/database/`: all 3 SQL files + README | Canonical constraints plus richer separate proposal | Authoritative contract/documentation, missing domain tables, migration |
| `tools/`: all 3 PHP files | Fresh install, key generation, CLI provisioning, restrictive dev router | Academic setup/import, actual router wiring, setup documentation |
| `tests/`: 1 PHP helper | Local SMTP sink | Automated application and end-to-end checks |
| `vendor/PHPMailer/` | Vendored source, license/version metadata, application wrapper | Separate dependency security/update review; not re-audited line-by-line here |

## Existing safeguards na dapat panatilihin

May prepared statements, password hashing, server-side role/ownership/department checks sa implemented routes, HTTP-only session cookies, session regeneration at invalidation version, central POST CSRF validation, hashed expiring OTPs, database-backed rate limits, transactional submission, duplicate membership constraints, MIME/size upload checks, random private storage filenames, at authorized downloads.

Hindi “walang backend/security” ang system. Ang problema ay incomplete integration at missing business workflows; halimbawa, tama ang CSRF rejection pero hindi isinama ng form ang token.

## Praktikal na order ng completion

1. Ayusin ang petition CSRF bug, authoritative schema/setup guide, environment, at academic/account provisioning.
2. Kumpletuhin ang staff eligibility/document review at verified-petitioner threshold.
3. Ipatupad ang agreed approval order, queues, decisions, assignment, at status history.
4. Kumpletuhin ang fee assessment, payment recording/verification, at final class creation ayon sa approved policy.
5. Ikonekta ang admin maintenance, dashboards, reports, audit log viewer, notifications, at lifecycle actions sa actual data.
6. Ayusin ang search/status mapping/password UX at patakbuhin ang regression at end-to-end acceptance checks.

Policy decisions bago i-finalize ang domain model: approval order; separate Faculty/Cashier/Registrar roles; eligible grades kabilang ang 4.00; minimum count; fee formula/hours/rates; payment timing/installments/refunds; withdrawal/reopening; class activation conditions; at kung mandatory ang OCR.
