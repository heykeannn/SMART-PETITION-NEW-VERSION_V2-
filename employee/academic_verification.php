<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/academic_evidence.php';
$verifierRoles = array_values(array_filter(array_map('trim', explode(',', env('ACADEMIC_FOUNDATION_VERIFIER_ROLES', '')))));
$user = require_role($verifierRoles ?: ['__academic_verifier_not_configured__']);
academic_foundation_verifier();
header('Cache-Control: no-store');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'review_evidence') academic_evidence_review((int)post('proof_id'),post('decision'),post('remarks'),post('completion_status'));
        elseif ($action === 'verify_cohort') curriculum_cohort_verify((int)post('curriculum_id'),post('admission_academic_year'),post('source_reference'));
        elseif ($action === 'verify_assignment') student_curriculum_assignment_verify((int)post('student_id'),(int)post('curriculum_id'),post('admission_academic_year'),post('source_reference'));
        elseif ($action === 'verify_standing') student_fourth_year_standing_verify((int)post('student_id'),post('standing_met')==='1',(int)post('proof_id'),post('source_reference'));
        elseif ($action === 'review_curriculum_note_scope') {
            $subjectIds = isset($_POST['curriculum_subject_ids']) && is_array($_POST['curriculum_subject_ids']) ? $_POST['curriculum_subject_ids'] : [];
            curriculum_academic_note_scope_review((int)post('curriculum_id'),(int)post('note_id'),post('applicability_status'),$subjectIds,post('scope_source_reference'),post('confirm_note_text_review')==='1');
            flash('Academic note scope review was recorded. Subject eligibility is rechecked from the reviewed scope and existing verified requirements.');
            redirect('/employee/academic_verification.php?note_curriculum_id='.(int)post('curriculum_id'));
        }
        else throw new DomainException('Select a supported review action.');
        flash('Academic verification was recorded.');
        redirect('/employee/academic_verification.php');
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
    catch (Throwable $exception) { error_log('Academic verification failed: '.get_class($exception)); $error = 'The verification could not be saved.'; }
}
$pending = academic_evidence_pending_review();
$curriculums = query('SELECT curriculum_id,curriculum_name,curriculum_version,program_id,is_active FROM curriculums ORDER BY curriculum_name,curriculum_id')->fetchAll();
$noteCurriculumId = filter_var($_GET['note_curriculum_id'] ?? '',FILTER_VALIDATE_INT) ?: 0;
$noteCurriculumExists = $noteCurriculumId > 0 && (bool)query('SELECT 1 FROM curriculums WHERE curriculum_id=?',[$noteCurriculumId])->fetchColumn();
if (!$noteCurriculumExists) $noteCurriculumId = 0;
$noteScopeReady = curriculum_academic_note_scope_schema_ready();
$academicNotes = $noteScopeReady && $noteCurriculumId ? curriculum_academic_notes_for_review($noteCurriculumId) : [];
$academicNoteSubjects = $noteScopeReady && $noteCurriculumId ? curriculum_subjects_list($noteCurriculumId) : [];
?>
<!doctype html><html lang="en"><head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Academic Verification</title><link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>">
    <script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head><body><main class="auth_card" style="max-width:1100px">
<h1>Academic Verification</h1><p>Review source evidence before verifying student cohort, curriculum assignment, or standing. Do not apply unsupported university standing criteria.</p><?php messages($error); ?>
<h2>Pending Student Evidence</h2>
<?php if (!$pending): ?><p>No evidence is waiting for review.</p><?php else: ?><table><thead><tr><th>Student</th><th>Type</th><th>Evidence</th><th>Submitted</th><th>Decision</th></tr></thead><tbody>
<?php foreach ($pending as $item): ?><tr><td><?= e(trim($item['first_name'].' '.$item['last_name'])) ?> (ID <?= (int)$item['student_id'] ?>)</td><td><?= e(str_replace('_',' ',$item['evidence_purpose'])) ?><?php if($item['evidence_purpose']==='subject_record'): ?><br><?= e(($item['subject_code'] ?? 'Unlinked subject').' — '.($item['subject_title'] ?? '')) ?> (curriculum subject ID <?= (int)$item['curriculum_subject_id'] ?>)<?php endif; ?></td><td><a href="<?= e(url('/employee/academic_evidence_file.php?proof_id='.(int)$item['proof_id'])) ?>">View <?= e($item['original_filename']) ?></a>
<?php if (!empty($item['claim'])): $claim = $item['claim']; ?>
<details><summary>Preliminary OCR information</summary>
<p>Compare with the original before recording an outcome; OCR is not verification.</p>
<?php foreach (($claim['attempts'] ?: [$claim]) as $attempt): ?>
<p><?= e(implode(' · ', array_filter([
    $attempt['grade'] ?? '', $attempt['year'] ?? '', $attempt['semester'] ?? '',
    !empty($attempt['section']) ? 'Section ' . $attempt['section'] : '',
    !empty($attempt['completion_grade']) ? 'Completion grade ' . $attempt['completion_grade'] : '',
    isset($attempt['confidence']) ? 'Estimated confidence ' . $attempt['confidence'] . '%' : '',
]))) ?></p>
<?php endforeach; ?>
<?php if (!empty($claim['program'])): ?><p><?= e($claim['program']) ?></p><?php endif; ?>
</details>
<?php endif; ?></td><td><?= e(app_display_datetime((string)$item['uploaded_at'])) ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="review_evidence"><input type="hidden" name="proof_id" value="<?= (int)$item['proof_id'] ?>"><select name="decision" required><option value="">Decision</option><option value="verified">Verify</option><option value="rejected">Reject</option></select><?php if($item['evidence_purpose']==='subject_record'): ?><label>Verified academic outcome <select name="completion_status"><option value="">Select outcome</option><option value="passed">Passed</option><option value="failed">Failed</option><option value="incomplete">Incomplete / INC</option></select></label><?php endif; ?><input name="remarks" maxlength="2000" required placeholder="Evidence review notes"><button type="submit">Record Decision</button></form></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
<h2>Verify Curriculum Applicability Cohort</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="verify_cohort"><label>Curriculum <select name="curriculum_id" required><option value="">Select</option><?php foreach($curriculums as $c): ?><option value="<?= (int)$c['curriculum_id'] ?>"><?= e($c['curriculum_name'].' — '.$c['curriculum_version'].' (program '.$c['program_id'].')') ?></option><?php endforeach; ?></select></label><label>Admission academic year <input name="admission_academic_year" placeholder="2025-2026" pattern="\d{4}-\d{4}" required></label><label>Official source reference <input name="source_reference" maxlength="255" required></label><button type="submit">Verify Cohort Mapping</button></form>
<h2>Verify Student Curriculum Assignment</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="verify_assignment"><label>Student ID <input type="number" name="student_id" min="1" required></label><label>Curriculum <select name="curriculum_id" required><option value="">Select</option><?php foreach($curriculums as $c): ?><option value="<?= (int)$c['curriculum_id'] ?>"><?= e($c['curriculum_name'].' — '.$c['curriculum_version'].' (program '.$c['program_id'].')') ?></option><?php endforeach; ?></select></label><label>Admission academic year <input name="admission_academic_year" placeholder="2025-2026" pattern="\d{4}-\d{4}" required></label><label>Verified source reference <input name="source_reference" maxlength="255" required></label><button type="submit">Verify Assignment</button></form>
<h2>Verify Fourth Year Standing</h2><p>Only use approved academic evidence and institution-approved standing criteria. This form records the reviewer’s explicit determination; it does not define policy.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="verify_standing"><label>Student ID <input type="number" name="student_id" min="1" required></label><label>Verified standing <select name="standing_met" required><option value="">Select</option><option value="1">Meets approved criteria</option><option value="0">Does not meet approved criteria</option></select></label><label>Verified Fourth Year Standing proof ID <input type="number" name="proof_id" min="1" required></label><label>Policy/source reference <input name="source_reference" maxlength="255" required></label><button type="submit">Record Standing Decision</button></form>
<h2>Review Curriculum Academic Note Applicability</h2>
<p>Unreviewed scope blocks all petition subjects in that curriculum. Global requirements remain blocking. Subject-scoped notes block only their mapped exact identities. Mark a note resolved only after the affected subjects have separately verified subject-specific requirement records. These decisions require source-backed review; they do not create or verify prerequisite records.</p>
<?php if (!$noteScopeReady): ?><p>Migration 028 is required before note applicability can be reviewed. Existing eligibility remains fail-closed.</p><?php else: ?>
<form method="get"><label>Curriculum <select name="note_curriculum_id" required><option value="">Select curriculum</option><?php foreach($curriculums as $c): ?><option value="<?= (int)$c['curriculum_id'] ?>" <?= $noteCurriculumId===(int)$c['curriculum_id']?'selected':'' ?>><?= e($c['curriculum_name'].' — '.$c['curriculum_version'].' (program '.$c['program_id'].')') ?></option><?php endforeach; ?></select></label><button type="submit">Load Academic Notes</button></form>
<?php if ($noteCurriculumId && !$academicNotes): ?><p>No curriculum academic notes are recorded for this curriculum.</p><?php endif; ?>
<?php foreach($academicNotes as $note): $mappedIds=$note['mapped_subject_ids']; ?>
<section class="auth_card" style="margin:1rem 0;padding:1rem"><h3>Source note #<?= (int)$note['note_id'] ?></h3>
<p><?= nl2br(e($note['note_text'])) ?></p><p>Source: <?= e($note['source_reference'] ?: 'Not recorded') ?> · Meaning review: <?= e($note['review_status']) ?> · Scope: <?= e($note['applicability_status']) ?></p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="review_curriculum_note_scope"><input type="hidden" name="curriculum_id" value="<?= $noteCurriculumId ?>"><input type="hidden" name="note_id" value="<?= (int)$note['note_id'] ?>">
<label>Applicability decision<select name="applicability_status" required>
<?php foreach(['UNREVIEWED'=>'Needs review — blocks all subjects','GLOBAL'=>'Global requirement — blocks all subjects','SUBJECTS'=>'Applies to selected subjects — blocks those subjects','RESOLVED'=>'Resolved through verified subject requirements','INFORMATIONAL'=>'Reviewed informational note — no eligibility effect'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $note['applicability_status']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?>
</select></label>
<?php if($academicNoteSubjects): ?><fieldset><legend>Affected exact subject identities (required for subject-scoped and resolved decisions)</legend><?php foreach($academicNoteSubjects as $subject): ?><label style="display:block"><input type="checkbox" name="curriculum_subject_ids[]" value="<?= (int)$subject['curriculum_subject_id'] ?>" <?= in_array((int)$subject['curriculum_subject_id'],$mappedIds,true)?'checked':'' ?>> <?= e($subject['subject_code'].' — '.$subject['subject_name'].' (Year '.$subject['curriculum_year_level'].' · '.$subject['curriculum_semester'].')') ?></label><?php endforeach; ?></fieldset><?php else: ?><p>This curriculum has no exact subject identities to map.</p><?php endif; ?>
<label>Official source or review reference <input name="scope_source_reference" maxlength="255" value="<?= e($note['scope_source_reference'] ?? '') ?>" placeholder="Resolution, official curriculum page, or review record"></label>
<?php if($note['review_status']!=='VERIFIED'): ?><label><input type="checkbox" name="confirm_note_text_review" value="1"> I reviewed the note text against its official source. This records source review; it does not decide prerequisite completion.</label><?php endif; ?>
<button type="submit">Save Note Applicability Review</button></form></section>
<?php endforeach; ?><?php endif; ?>
<p><a href="<?= e(url('/')) ?>">Return</a></p></main></body></html>
