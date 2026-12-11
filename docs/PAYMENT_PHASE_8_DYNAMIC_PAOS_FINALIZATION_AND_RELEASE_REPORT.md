# Payment Phase 8 — Dynamic PAOS Finalization and Authorized Student Release

Date: 2026-12-06 (Asia/Manila)  
Status: **ISOLATED ACCEPTANCE COMPLETE — no deployment or Phase 9 work was performed.**

## Executive summary

Phase 8 work was performed in the private staging tree at `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205`; the active application and `evsu_petition_system` were not changed. Existing PAOS snapshot/revision, manual approval, mock executive approval, private storage, and document-access services were reused. Staging-only release authorization now requires a genuine five-stage manual provenance chain in addition to the existing finalized-V6, payment, certification, membership, release-flag, and stored-hash checks. Student My Petition shows **READY FOR SIGNATURE** only when the student can actually access the released final V6 and provides physical-signature instructions.

The manual and mock paths each completed isolated V1–V6 workflow regression. Authenticated browser testing completed a fresh synthetic manual approval flow and verified the student-facing release. PDF inspection confirmed the original EVSU form header/logo, control code, single control number across revisions, exact financial snapshot, signer names, unsigned-document notice, legal page dimensions, and stored/download SHA-256 agreement. A long-name/large-group stress render found and received a narrowly scoped signature-name fit correction.

The supplied EVSU watermark is now integrated only in the private staging renderer. It is centered on each page, fitted inside a 288 × 288 pt box without distorting aspect ratio, drawn at 24% opacity behind the existing header and document content, and followed by an explicit restoration to full opacity. A fresh synthetic V6 PDF and an 80-petitioner three-page continuation render were visually inspected. Financial details, petitioner names, signature areas, legal-size layout, existing header logo, and the Phase 7 test-only simulated-approval warning remain intact and readable. No registered historical PAOS document was regenerated or modified.

## Documentation and implementation reused

The project reports consulted were:

- [Phase 3.3 financial workflow deployment report](./PAYMENT_PHASE_3_3_FINANCIAL_WORKFLOW_DEPLOYMENT_REPORT.md)
- [Phase 5 group payment tracker report](./PAYMENT_PHASE_5_GROUP_PAYMENT_TRACKER_AND_CONFIRMATIONS_REPORT.md)
- [Phase 6 certification implementation report](./PAYMENT_PHASE_6_GROUP_PAYMENT_CERTIFICATION_IMPLEMENTATION_REPORT.md)
- [Phase 6.1 final certification acceptance report](./PAYMENT_PHASE_6_1_FINAL_CERTIFICATION_ACCEPTANCE_REPORT.md)
- [Phase 7 executive mock approval implementation report](./PAYMENT_PHASE_7_EXECUTIVE_MOCK_APPROVAL_IMPLEMENTATION_REPORT.md)
- [PAOS final implementation status](./PAOS_FINAL_IMPLEMENTATION_STATUS.md)

The PAOS implementation in [app/paos.php](../app/paos.php) and [app/paos_pdf.php](../app/paos_pdf.php) was reused. No PAOS migration or database schema change was made. Existing revisions retain V1 Department Head/instructor assignment, V2 published assessment, V3 Accounting, V4 Campus Director, V5 VPAA, and V6 President. Group Payment Certification itself does not create an approval revision.

## Phase 8 staging changes

Only the following Phase 8 code/test files differ from the reconstructed Phase 7 staging baseline:

- [app/paos.php](../app/paos.php): added `paos_genuine_approval_chain()` and used it for final-release notification and student-document eligibility. When provenance columns exist, the chain must contain ordered manual approvals with employee identities and no mock actor label; legacy fallback still requires attributed approvers. Existing document integrity, student membership, enrollment, payment/certification, and release-policy checks remain in force.
- [student/student_myPetition.php](../student/student_myPetition.php): uses the distribution-enforced final-document authorization result for status display; renders **READY FOR SIGNATURE**, V6/control number and wet-signature/unsigned-document guidance only when authorized. Simulated approval remains visibly test-only and does not unlock student release.
- [app/paos_pdf.php](../app/paos_pdf.php): long signatory names are reduced to fit the existing signature-name line (with a bounded minimum size and horizontal fit), preventing horizontal spill into adjacent content. It now draws the supplied watermark immediately after each `AddPage()` and restores normal alpha before any header, banner, or body content is drawn. Short names and existing layout remain unchanged.
- [assets/icons/evsu_paos_watermark.png](../assets/icons/evsu_paos_watermark.png): supplied 225 × 225 px EVSU watermark copied into private staging (SHA-256 `b52ab43e42c57ebe8dc520b9694ef6c3f9b004bada3b699a9cfb5b1947eecb03`).
- [tests/test_paos_full_workflow_regression.php](../tests/test_paos_full_workflow_regression.php): isolated regression assertions for manual versus simulated provenance, release eligibility, integrity, and idempotent finalization.
- [tests/phase11_servers.py](../tests/phase11_servers.py): the isolated browser server explicitly disables mock executive automation. Its separate test release flag remains controlled per loopback port.

The initial browser attempt on group 62 was not accepted as manual-path evidence: its inherited mock flag caused the expected test-only VPAA/President automation. No genuine release was enabled by that run. A fresh synthetic group 63 was then prepared and completed using the normal manual UI with mock automation explicitly disabled.

## Isolated environment and safety

- Disposable database identity: `evsu_phase11_test_429cb3d812`; staging schema markers include 40. The source fixture and cloned users/students were validated as synthetic by the existing `phase7_environment.php verify` check.
- The restricted runtime account connects to that explicit disposable schema and is denied access to `evsu_petition_system`.
- Private upload/document storage is outside the webroot under `/home/kean/.local/share/evsu/phase3_staging/phase4-private-storage-20261205/phase7-phase8-20261206/`, with private task storage. HTTP services were loopback-only on ports 8111/8112; port 8111 enabled test release, port 8112 disabled it. SMTP was captured by the local no-relay sink on 8113; no external email was sent.
- The active database was read-only checked at schema marker 35. No migration, production setting change, PAOS distribution change, payment, account change, or active database write occurred.
- Synthetic browser fixture group 63 had eight synthetic members. Test passwords and restore hashes remain only in mode-0600 private evidence files and are not reproduced here.

## Acceptance results

### Automated workflow regression

Fresh post-renderer regression logs:

- [Manual release regression](/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/manual-final-acceptance.log): **65 PASS**, zero failed assertions; all five stages are manual; the final release is permitted only in the isolated enabled fixture.
- [Mock release-denial regression](/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/mock-final-acceptance.log): **62 PASS**, zero failed assertions; simulated executive records and PDF provenance are test-labeled, and genuine student release/notifications remain denied.
- Combined: **127 PASS, 0 FAIL** across those two fresh runs.

Covered behavior includes the Department Head prerequisite/eligibility checks, instructor assignment, Cashier publication and existing verified payments, exact eight-member centavo allocation, GPC and Accounting approval gates, the five-stage sequence, V1–V6, stable control number, immutable snapshots/PDF hashes, duplicate revision prevention, manual actor completeness/inactive denial, mock provenance separation, release-disabled denial, cross-group denial, document corruption and invalid identifier rejection, notification idempotency, and preservation of published financial data after a rate change.

### Authenticated browser acceptance

Fresh synthetic group 63 was tested with normal employee and student logins on the loopback staging server:

1. Campus Director manually approved; the UI advanced PAOS to V4 and left VPAA as the next stage.
2. VPAA manually approved through the authenticated approval queue; the UI advanced to V5.
3. University President manually approved through the authenticated approval queue; the group became approved and the UI showed V6.
4. Student login showed **READY FOR SIGNATURE**, control number `EVSU-PAOS-2026-000019`, V6, and explicit unsigned/physical-signature instructions.
5. Authorized student download returned HTTP 200, `application/pdf`, 140,253 bytes, beginning `%PDF-1.7`; browser-computed SHA-256 matched the stored V6 hash `c6e94c0a9ad5c3465725c8c691d843f20731c86e09c40564c465ed704b630f31`.
6. The same authenticated student against the distribution-disabled port received the application’s not-found denial (HTTP 404); no PDF bytes were returned.
7. Authenticated Campus Director registry/history displayed V1–V6, approval actors/stages, one unchanged control number, and per-version hash prefixes.

Captured browser/PDF evidence (all synthetic and private):

- [Student My Petition — Ready for Signature](/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/browser-student-my-petitions.png)
- [Authorized student PDF viewer](/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/browser-student-final-paos.png)
- [Distribution-disabled denial](/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/browser-release-disabled-denial.png)
- [PAOS registry and revision history](/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/browser-paos-registry-history.png)
- [Rendered final V6 PDF page](/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/final-paos-v6-1.png)

### PDF and immutable snapshot checks

- All six registered revisions in the fresh manual group passed `paos_version_file()` SHA-256 verification; repeated finalization retained exactly six versions. The final V6’s browser download digest matched the stored DB digest.
- `pdfinfo` reported **612 × 1008 pt**, one page for the eight-member final document, PDF 1.7. Extracted text showed the EVSU heading, `EVSU-ACA-F-012`, control number, subject, units, term, formula and exact allocations, eight synthetic petitioner entries, signatory names, and the notice that populated names are recorded actors and no digital signatures exist. Missing time/day/room fields remained blank; no schedule was invented.
- A non-registered, in-memory stress fixture rendered 80 synthetic petitioners and long subject/instructor names into **three** legal-size pages, with all 80 identifiers preserved. Visual inspection confirmed continuation headers/footers and no subject-field overlap. The long instructor name now remains within its existing signature line, though its font shrinks to the renderer’s 5.5 pt lower bound under the deliberately extreme stress value.
- The original EVSU header logo remains present and unchanged. The new watermark is centered at the page center; this square source image is rendered at 288 × 288 pt (4 × 4 inches) on the 612 × 1008 pt legal page. TCPDF output inspection confirms watermark alpha `/CA 0.240000` and `/ca 0.240000`, followed by normal `/CA 1.000000` and `/ca 1.000000` before text rendering. The helper derives dimensions from the image and fits it within the requested square while preserving its aspect ratio.
- Fresh synthetic visual evidence: [watermarked V6 page](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-v6-page-1.png>), [mock V6 with preserved warning](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-mock-page-1.png>), and [continuation stress page 1](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-stress-page1-1.png>), [page 2](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-stress-page2-2.png>), and [page 3](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-stress-page3-3.png>). Visual inspection found the overlaid content readable, including assessment values and signature fields. Text extraction retained all eight individual assessment entries, the exact group total and centavo allocations, all eight synthetic stress identifiers, signer labels/names, the unsigned-document notice, and the mock-only warning.
- Fresh rendered PDFs are [synthetic manual V6](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-v6.pdf>), [test-only mock V6](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-v6-mock.pdf>), and the [three-page synthetic continuation stress PDF](</home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase7-phase8-20261206/watermark-continuation-stress.pdf>). Their SHA-256 values are `905a6304f4bef0c373abdb3c1b352ff18a293abcc142f003c4a5ca815d0188de`, `6f9c63ad4ed65555bd3540d2522e430c5a821f1661f31cae49170e09c1dc5692`, and `e7a10c12458f9586dfab1e70c87e9562f7a06a96e7b76a49222b1bd77c75beb0`, respectively. All are unregistered test artifacts in mode-0600 private evidence storage. The registered historical V6 remains unchanged and still verifies against stored SHA-256 `c6e94c0a9ad5c3465725c8c691d843f20731c86e09c40564c465ed704b630f31`.
- Mock V6 rendering is covered by the mock regression and carries explicit test-only labeling; the mock actor is not represented as an actual signer. No handwritten, electronic, or fabricated signature was added. No simulated document is released to students.

### Other validation

- PHP syntax: PASS for `app/paos.php`, `app/paos_pdf.php`, `student/student_myPetition.php`, and `tests/test_paos_full_workflow_regression.php`.
- Python syntax parse: PASS for the isolated `tests/phase11_servers.py` change.
- Browser release flag behavior: PASS (enabled permits eligible synthetic member; disabled denies).
- Schema changes: none. No migration was created or applied.
- No active application files or active database records were modified. The active schema remains marker 35; the disposable staging database is marker 40.

## Results classification

| Classification | Result |
|---|---:|
| PASS | 127 previously completed Phase 8 automated assertions and authenticated browser/PDF observations; fresh focused watermark rendering, integrity, and patch checks all passed |
| FAIL | 0 |
| BLOCKED / NOT IMPLEMENTED | 0 for the requested isolated Phase 8 acceptance scope |
| PARTIAL | 0 for isolated acceptance; deployment remains unauthorized and unperformed |
| NOT TESTED | External email delivery and production release; intentionally excluded |

The first misconfigured browser attempt is documented above and is not counted as a passing manual test. Its mock output remained isolated and test-labeled.

## Sanitized patch and compatibility

Incremental patch: `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/artifacts/PAYMENT_PHASE_8_DYNAMIC_PAOS_FINALIZATION_AND_RELEASE.patch`  
SHA-256: `c863bd2a9dac2bb3df9310aeeca15afa1aa29edb803177930eb8dc21bbb5c86a`

The patch includes the five Phase 8 source/test paths and the supplied watermark asset. Headers are relative (`a/...`, `b/...`); no `.env`, credentials, test password, private records, storage files, or generated PDFs are included. It is incremental to the accepted Phase 7 baseline. Phase 4, 5, 6/6.1, and 7 dependencies must be present first, then Phase 8. A reconstructed Phase 7 baseline accepted `git apply --check` and patch application; all six resulting paths byte-compared equal to tested staging. This compatibility check is not authorization to apply the patch to the active application.

## Remaining prerequisite and readiness

Phase 8’s workflow, genuine/manual provenance, mock separation, student authorization, notifications, PDF integrity checks, and supplied EVSU watermark are accepted in isolated synthetic testing. The watermark was tested in fresh non-registered renders only; no historical PAOS file or stored hash was rewritten. The sanitized patch remains private staging output and has not been applied to the active application. No migration was created or applied, no active release policy was changed, and no Phase 9 work was performed.

No Phase 9 work was started.
