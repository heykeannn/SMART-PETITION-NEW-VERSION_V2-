<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/standalone_subject_prerequisites.php';
require_once dirname(__DIR__) . '/app/petition_batches.php';
require_once dirname(__DIR__) . '/app/active_petition_subjects.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';

$programs = query('SELECT program_id,program_code,program_name FROM programs ORDER BY program_code')->fetchAll();
$programId = filter_var($_GET['program_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$search = trim((string)($_GET['search'] ?? ''));
$offeringIdentityId = filter_var($_GET['identity_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$offeringSemesterId = filter_var($_GET['semester_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$error = '';
$savedMessage = (string)($_SESSION['offering_saved_message'] ?? '');
unset($_SESSION['offering_saved_message']);
$saved = $savedMessage !== '';
$submittedState = null;
if (!$programId) {
    foreach ($programs as $program) if ($program['program_code'] === 'BSIT') { $programId = (int)$program['program_id']; break; }
    if (!$programId && $programs) $programId = (int)$programs[0]['program_id'];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        check_csrf();
        if (post('action') === 'set_active_petition_status') {
            $programId=(int)post('program_id');
            $result=active_petition_set_status($programId,(int)post('subject_id'),post('active_action'));
            $activeAction=post('active_action');
            $verb=$activeAction==='close'?'closed':($activeAction==='reopen'?'reopened':'opened');
            $_SESSION['offering_saved_message']='Active petition subject '.$verb.'.'.($result['group_id']?' Open batch #'.$result['group_id'].' is ready.':' Existing petitions were not changed.');
            header('Location: '.url('/superadmin/subject_prerequisite_management.php?'.http_build_query(['program_id'=>$programId,'search'=>post('search'),'identity_id'=>(int)$result['identity_id'],'manage'=>1,'ui_tab'=>'details'])),true,303);
            exit;
        } elseif (post('action') === 'verify_subject_identity') {
            $programId=(int)post('program_id');
            $search=trim(post('search'));
            save_program_subject_identity_review((int)post('program_subject_identity_id'),post('identity_source_reference'),post('identity_accuracy_confirmed')==='1');
            $saved=true;
            $savedMessage='Exact subject identity verified against the cited academic source.';
        } elseif (post('action') === 'save_subject_details') {
            $programId=(int)post('program_id');$search=trim(post('search'));
            $offeringIdentityId=save_consolidated_program_subject_details($programId,(int)post('program_subject_identity_id'),(int)post('subject_id'),$_POST);
            $offeringSemesterId=(int)post('semester_id');
            $_SESSION['offering_saved_message']=post('create_new_identity')==='1'
                ?'New unverified exact identity created. The historical identity remains unchanged; configure a new term offering when appropriate.'
                :'Subject details saved. Academic changes remain unverified until authorized review.';
            header('Location: '.url('/superadmin/subject_prerequisite_management.php?'.http_build_query(['program_id'=>$programId,'search'=>$search,'identity_id'=>$offeringIdentityId,'semester_id'=>$offeringSemesterId,'ui_tab'=>'details'])),true,303);
            exit;
        } elseif (in_array(post('action'),['create_petition_batch','cancel_empty_petition_batch'],true)) {
            $programId=(int)post('program_id');$search=trim(post('search'));
            $offeringIdentityId=(int)post('program_subject_identity_id');$offeringSemesterId=(int)post('semester_id');
            $creating=post('action')==='create_petition_batch';
            $batchId=manage_petition_batch($programId,$offeringIdentityId,$offeringSemesterId,$creating?'create':'cancel_empty',(int)post('group_id'));
            $_SESSION['offering_saved_message']=$creating?'Open petition batch #'.$batchId.' created. Eligible students can now submit to this batch.':'Empty petition batch #'.$batchId.' cancelled.';
            header('Location: '.url('/superadmin/subject_prerequisite_management.php?'.http_build_query(['program_id'=>$programId,'search'=>$search,'identity_id'=>$offeringIdentityId,'semester_id'=>$offeringSemesterId])),true,303);
            exit;
        } elseif (post('action') === 'save_identity_offering') {
            $programId=(int)post('program_id');$search=trim(post('search'));
            $offeringIdentityId=(int)post('program_subject_identity_id');$offeringSemesterId=(int)post('semester_id');
            $minimum=filter_var(post('min_petitioners'),FILTER_VALIDATE_INT);
            if($minimum===false)throw new DomainException('Minimum petitioner count must be a positive whole number.');
            if(!in_array(post('accepts_petitions'),['0','1'],true)||!in_array(post('is_regular_offered'),['0','1'],true))throw new DomainException('Choose the petition and regular offering settings.');
            $yearLevel=filter_var(post('year_level'),FILTER_VALIDATE_INT) ?: null;
            save_program_subject_identity_offering($programId,$offeringIdentityId,$offeringSemesterId,post('accepts_petitions')==='1',post('is_regular_offered')==='1',$minimum,$yearLevel);
            $_SESSION['offering_saved_message']='Standalone term offering saved for the exact subject identity.';
            header('Location: '.url('/superadmin/subject_prerequisite_management.php?'.http_build_query(['program_id'=>$programId,'search'=>$search,'identity_id'=>$offeringIdentityId,'semester_id'=>$offeringSemesterId])),true,303);
            exit;
        } elseif (post('action') === 'review_identity_requirement') {
            $programId=(int)post('program_id');$search=trim(post('search'));
            save_program_subject_identity_requirement_review($programId,(int)post('program_subject_identity_id'),(int)post('requirement_id'),post('applicability_status'),(int)post('resolved_prerequisite_identity_id'),post('requirement_source_reference'),post('requirement_accuracy_confirmed')==='1');
            $saved=true;$savedMessage='Subject-specific requirement review saved with an explicit source and eligibility interpretation.';
        } else {
        $identityKind = post('identity_kind');
        $prerequisiteIds = is_array($_POST['prereq_ids'] ?? null) ? $_POST['prereq_ids'] : [];
        $reviewAction = post('review_action');
        if ($reviewAction !== 'save_configuration') throw new DomainException('Choose Save Prerequisites.');
        $hasPrerequisites = post('has_prerequisites');
        if (!in_array($hasPrerequisites,['yes','no'],true)) throw new DomainException('Choose Yes or No for whether this subject has prerequisites.');
        $reviewMode = 'configured';
        $submittedState = [
            'identity_kind'=>$identityKind,
            'target_id'=>$identityKind === 'global' ? (int)post('target_subject_id') : ($identityKind === 'standalone' ? (int)post('program_subject_identity_id') : (int)post('target_cs_id')),
            'answer'=>$hasPrerequisites,
            'source'=>post('source_reference'),
            'prerequisite_ids'=>array_map('intval',$prerequisiteIds),
        ];
        $programId = (int)post('program_id');
        $search = trim(post('search'));
        if ($identityKind === 'global') {
            save_program_subject_prerequisite_management($programId,(int)post('target_subject_id'),$prerequisiteIds,
                $hasPrerequisites,post('source_reference'),$reviewMode,false);
        } elseif ($identityKind === 'standalone') {
            save_program_subject_identity_prerequisites($programId,(int)post('program_subject_identity_id'),$prerequisiteIds,
                $hasPrerequisites,post('source_reference'),$reviewMode,false);
        } else {
            throw new DomainException('Select an existing subject identity.');
        }
        $saved = true;
        $savedMessage = 'Prerequisites saved.';
        }
    } catch (Throwable $exception) { $error = $exception instanceof DomainException ? $exception->getMessage() : 'The requested subject configuration could not be saved. Please try again.'; }
}

$selectedProgram = null;
foreach ($programs as $program) if ((int)$program['program_id'] === $programId) $selectedProgram = $program;
if (!$selectedProgram && $programs) { $selectedProgram = $programs[0]; $programId = (int)$selectedProgram['program_id']; }
$activePetitionReady = active_petition_subject_schema_ready();
$activeCatalog = $activePetitionReady ? active_petition_subject_catalog($programId) : [];
$activeSummary = active_petition_subject_summary($activeCatalog);
$availabilityBySubjectId = [];
foreach ($activeCatalog as $activeSubject) $availabilityBySubjectId[(int)$activeSubject['subject_id']] = $activeSubject;
$openSubjects = array_values(array_filter($activeCatalog,static fn(array $subject): bool => $subject['status'] === 'OPEN'));
$activePageSize = 8;
$activePageCount = max(1,(int)ceil(count($openSubjects)/$activePageSize));
$activePage = min($activePageCount,max(1,(int)($_GET['active_page'] ?? 1)));
$activeRows = array_slice($openSubjects,($activePage-1)*$activePageSize,$activePageSize);
$rows=[];
$identitySchemaReady=standalone_program_subject_identity_schema_ready();
$configurationReady=superadmin_prerequisite_schema_ready();
$catalogRows=$selectedProgram?query('SELECT s.* FROM subject_programs sp JOIN subjects s ON s.subject_id=sp.subject_id WHERE sp.program_id=? ORDER BY s.subject_code',[$programId])->fetchAll():[];
$standaloneRows=$identitySchemaReady?query('SELECT i.*,p.program_code,p.program_name,s.is_active AS subject_active,s.subject_code AS master_code,s.subject_name AS master_name,s.units AS master_units FROM program_subject_identities i JOIN programs p ON p.program_id=i.program_id JOIN subject_programs sp ON sp.program_id=i.program_id AND sp.subject_id=i.subject_id JOIN subjects s ON s.subject_id=i.subject_id WHERE i.program_id=? ORDER BY i.subject_code,i.subject_title,i.program_subject_identity_id',[$programId])->fetchAll():[];
$standaloneOptions=array_map(static fn(array $i):array=>['id'=>(int)$i['program_subject_identity_id'],'code'=>$i['subject_code'],'title'=>$i['subject_title']],$standaloneRows);
$catalogOptions=[];
foreach($standaloneRows as $identity){
    $id=(int)$identity['program_subject_identity_id'];
    $config=program_subject_identity_prerequisite_configuration_for_student($id);
    $row=$identity;
    $row['id']=$id;$row['identity_id']=$id;$row['modal_key']=(string)$id;$row['identity_kind']='standalone';
    $row['subject_name']=$identity['subject_title'];$row['units']=$identity['academic_units'];
    $row['identity_source_label']='Exact program subject identity';
    $row['identity_reviewed']=$identity['identity_review_status']==='VERIFIED';
    $row['identity_status_label']=$row['identity_reviewed']?'Identity — Verified':'Identity — Unverified';
    $row['prerequisite_verification_status']=$config['review_status'];
    $row['prerequisite_source_reference']=$config['source_reference'];
    $row['prerequisites']=array_map(static fn(array $pre):array=>$pre+['id'=>(int)$pre['program_subject_identity_id']],$config['prerequisites']);
    $row['legacy_prerequisites']=[];
    $row['excluded_from_configuration']=false;
    $row['can_configure_prerequisites']=$configurationReady;
    $row['status_label']=$config['configuration_id']?($config['prerequisites']?'Configured':'No Prerequisites'):'Not Configured';
    $row['offers']=query('SELECT * FROM program_subject_identity_offerings WHERE program_subject_identity_id=?',[$id])->fetchAll();
    $row['batches']=query("SELECT g.*,EXISTS(SELECT 1 FROM petition_approvals a WHERE a.group_id=g.group_id AND a.sequence_no=1 AND a.status='approved') AS department_head_approved,
        (SELECT COUNT(*) FROM petitions p WHERE p.group_id=g.group_id) AS application_count
        FROM petition_groups g WHERE g.program_subject_identity_id=? ORDER BY g.group_id DESC",[$id])->fetchAll();
    $row['batch_petitioners']=query("SELECT p.group_id,p.petition_id,p.status,st.student_number,CONCAT(st.first_name,' ',st.last_name) AS student_name FROM petitions p JOIN petition_groups g ON g.group_id=p.group_id JOIN students st ON st.student_id=p.student_id WHERE g.program_subject_identity_id=? ORDER BY st.last_name,st.first_name,p.petition_id",[$id])->fetchAll();
    $row['has_academic_history']=(bool)$row['batches']||(bool)query('SELECT 1 FROM student_subject_records WHERE program_subject_identity_id=? LIMIT 1',[$id])->fetchColumn();
    // Require an explicit choice when several terms exist; never infer a term from its ID.
    $row['selected_semester_id']=$offeringIdentityId===$id?$offeringSemesterId:(count($row['offers'])===1?(int)$row['offers'][0]['semester_id']:0);
    $row['explicit_offering_selection']=$offeringIdentityId===$id;
    $row['requirements']=query('SELECT * FROM program_subject_identity_requirements WHERE program_subject_identity_id=?',[$id])->fetchAll();
    if($search===''||stripos((string)$row['subject_code'],$search)!==false||stripos((string)$row['subject_name'],$search)!==false)$rows[]=$row;
}
// Catalog subjects without an exact identity are completed in the same Subject Details modal.
$identitySubjectIds=array_fill_keys(array_map(static fn($i)=>(int)$i['subject_id'],$standaloneRows),true);
foreach($catalogRows as $catalog){
    $subjectId=(int)$catalog['subject_id'];
    if(isset($identitySubjectIds[$subjectId])||($search!==''&&stripos((string)$catalog['subject_code'],$search)===false&&stripos((string)$catalog['subject_name'],$search)===false))continue;
    $row=['id'=>0,'identity_id'=>0,'modal_key'=>'new-'.$subjectId,'identity_kind'=>'pending_identity','subject_id'=>$subjectId,
        'subject_code'=>$catalog['subject_code'],'subject_name'=>$catalog['subject_name'],'subject_title'=>$catalog['subject_name'],
        'academic_units'=>$catalog['units'],'units'=>$catalog['units'],'lecture_hours'=>'','laboratory_hours'=>'',
        'subject_active'=>$catalog['is_active'],'program_code'=>$selectedProgram['program_code'],'program_name'=>$selectedProgram['program_name'],
        'identity_review_status'=>'UNVERIFIED','identity_source_label'=>'Exact program identity missing','identity_reviewed'=>false,
        'identity_status_label'=>'Identity — Missing','status_label'=>'Identity needed','prerequisites'=>[],'legacy_prerequisites'=>[],
        'prerequisite_verification_status'=>'UNVERIFIED','prerequisite_source_reference'=>'','offers'=>[],'batches'=>[],
        'batch_petitioners'=>[],'requirements'=>[],'selected_semester_id'=>0,'explicit_offering_selection'=>false,
        'can_configure_prerequisites'=>false,'excluded_from_configuration'=>false,'has_academic_history'=>false];
    $rows[]=$row;
}
$terms=query('SELECT * FROM semesters ORDER BY academic_year DESC,semester_id DESC')->fetchAll();
$clientRows=[];
foreach($rows as $row){unset($row['options']);$clientRows[]=$row;}
$pageData = ['rows'=>$clientRows,'program'=>$selectedProgram,'catalog_options'=>$catalogOptions,'standalone_options'=>$standaloneOptions,'offering_preference_user'=>(int)$user['user_id']];
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="app-base" content="<?= e(base_path()) ?>">
<link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
<link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_dashboard.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_layout.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_sidebar.css')) ?>"><link rel="stylesheet" href="<?= e(asset_url('/assets/css/subject_prerequisite_management.css')) ?>">
<script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script><title>Subject &amp; Prerequisite Management - EVSU</title>    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head><body>
<div class="main"><div class="main2"><header><div class="brand"><img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="EVSU"><p>Smart Petitioned Subject Management System</p></div><div class="student_profile" id="profileButton"><div class="student_container"><p><?= e($displayName) ?></p><span class="dropdown_arrow">⌄</span></div><div class="profile_dropdown" id="profileDropdown"><div class="profile_info"><p><?= e($user['email']) ?></p><span><?= e($profileLabel) ?></span></div><div class="profile_divider"></div><form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form></div></div></header></div>
<div class="main_content"><?php require __DIR__ . '/components/superadmin_sidebar.php'; ?><main class="content"><section class="subject-prereq-page">
<div class="subject-prereq-heading"><div><p class="eyebrow">ACADEMIC SETUP</p><h1>Subject &amp; Prerequisite Management</h1><p>Search existing subject identities, review units, and configure prerequisite relationships.</p></div><a class="primary-button" href="<?= e(url('/superadmin/management.php?section=subjects')) ?>">＋ Add Subject</a></div>
<?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?><?php if ($saved): ?><div class="notice notice-success" role="status"><?= e($savedMessage) ?></div><?php endif; ?>
<?php if (!$configurationReady): ?><div class="notice notice-error" role="status">Existing program subjects remain visible. Prerequisite editing is disabled because the prerequisite configuration tables are unavailable.</div><?php endif; ?>
<?php if (!$activePetitionReady): ?><div class="notice notice-error" role="status">Active Petition Subjects is unavailable until migration 042 is applied. Student petition availability fails closed in the meantime.</div><?php endif; ?>

<section class="active-petition-section" aria-labelledby="activePetitionHeading">
    <div class="active-petition-heading">
        <div>
            <p class="eyebrow">PETITION AVAILABILITY</p>
            <h2 id="activePetitionHeading">Active Petition Subjects</h2>
            <p>Subjects currently open for petitions in the selected academic program.</p>
        </div>
        <div class="active-petition-summary" aria-label="Petition subject summary">
            <div><strong><?= (int)$activeSummary['total'] ?></strong><span>Total subjects</span></div>
            <div class="is-open"><strong><?= (int)$activeSummary['open'] ?></strong><span>Open</span></div>
            <div class="is-closed"><strong><?= (int)$activeSummary['closed'] ?></strong><span>Closed</span></div>
        </div>
    </div>
    <div class="subject-table-wrap active-petition-table-wrap">
        <table class="active-petition-table">
            <thead><tr><th>Subject Code</th><th>Subject Description</th><th>Program</th><th>Petition Status</th></tr></thead>
            <tbody>
            <?php foreach ($activeRows as $activeRow): ?>
                <tr>
                    <td><strong><?= e($activeRow['subject_code']) ?></strong></td>
                    <td><?= e($activeRow['subject_name']) ?></td>
                    <td><?= e($activeRow['program_code']) ?></td>
                    <td><span class="status-pill available">Open</span></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$activeRows): ?><tr><td colspan="4" class="empty-state">No subjects currently open for petitions.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($activePageCount > 1): ?><nav class="active-petition-pagination" aria-label="Active petition subjects pages">
        <?php for ($page=1;$page<=$activePageCount;$page++): ?><a href="<?= e(url('/superadmin/subject_prerequisite_management.php?'.http_build_query(['program_id'=>$programId,'search'=>$search,'active_page'=>$page]))) ?>" <?= $page===$activePage?'aria-current="page"':'' ?>><?= $page ?></a><?php endfor; ?>
    </nav><?php endif; ?>
</section>

<dialog class="edit-dialog active-petition-dialog" id="activePetitionDialog" aria-labelledby="activePetitionTitle">
    <form method="post" id="activePetitionForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="set_active_petition_status">
        <input type="hidden" name="program_id" value="<?= $programId ?>">
        <input type="hidden" name="active_action" id="activePetitionAction">
        <input type="hidden" name="subject_id" id="activePetitionSubject">
        <input type="hidden" name="search" value="<?= e($search) ?>">
        <div class="dialog-header"><div><p>PETITION AVAILABILITY</p><h2 id="activePetitionTitle">Open subject?</h2></div><button type="button" class="dialog-x" data-close-active-petition aria-label="Close">×</button></div>
        <div class="dialog-body">
            <p class="active-petition-confirm-intro" id="activePetitionIntro"></p>
            <div class="subject-facts active-petition-facts">
                <div><span>Subject</span><strong id="activePetitionSubjectLabel">—</strong></div>
                <div><span>Program</span><strong><?= e($selectedProgram['program_code'].' — '.$selectedProgram['program_name']) ?></strong></div>
                <div><span>Effect on students</span><strong id="activePetitionEffect">—</strong></div>
                <div><span>Existing records</span><strong>Petitions, evidence, and historical batches are never deleted.</strong></div>
            </div>
            <p class="active-petition-note" id="activePetitionNote"></p>
        </div>
        <div class="dialog-footer"><button type="button" class="secondary-button" data-close-active-petition>Cancel</button><button type="submit" class="primary-button" id="activePetitionConfirm">Confirm</button></div>
    </form>
</dialog>

<form class="subject-filter" method="get"><label>Academic program<select name="program_id" onchange="this.form.submit()"><?php foreach ($programs as $p): ?><option value="<?= (int)$p['program_id'] ?>" <?= $programId === (int)$p['program_id'] ? 'selected' : '' ?>><?= e($p['program_code'].' — '.$p['program_name']) ?></option><?php endforeach; ?></select></label><label class="search-field">Search subject<input type="search" name="search" value="<?= e($search) ?>" placeholder="Subject code or title"></label><button type="submit" class="filter-button">Search</button></form>

<div class="subject-table-wrap"><table><thead><tr><th>Subject Code</th><th>Subject Title / Identity</th><th>Units</th><th>Prerequisites</th><th>Status</th><th>Petition Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $row): $statusClass = in_array($row['status_label'],['Configured','Existing Curriculum Prerequisites','Verified With Prerequisites','Verified — No Prerequisites'],true) ? 'configured' : ($row['status_label'] === 'Excluded' ? 'unconfigured' : 'review'); $rowClient=$row; unset($rowClient['options']); $rowJson = json_encode($rowClient,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT); ?>
<tr><td><strong><?= e($row['subject_code']) ?></strong></td><td><?= e($row['subject_name']) ?><small class="identity-note"><?= e($row['identity_source_label']) ?></small></td><td><?= e($row['units'] === null ? '—' : (string)$row['units']) ?></td><td><?php if ($row['prerequisites']): ?><?php foreach ($row['prerequisites'] as $pre): ?><span class="prerequisite-chip"><?= e($pre['subject_code'].' — '.$pre['subject_name']) ?></span><?php endforeach; ?><?php endif; ?><?php foreach ($row['legacy_prerequisites'] as $pre): ?><span class="prerequisite-chip"><?= e($pre['subject_code'].' — '.$pre['subject_name']) ?><?php if(isset($pre['review_status'])): ?><small>Historical prerequisite record · <?= e(str_replace('_',' ',strtolower((string)$pre['review_status']))) ?></small><?php endif; ?></span><?php endforeach; ?><?php if (!$row['prerequisites']&&!$row['legacy_prerequisites']&&in_array(($row['prerequisite_verification_status'] ?? ''),['VERIFIED_NO_PREREQUISITES'],true)): ?>None required<?php elseif (!$row['prerequisites']&&!$row['legacy_prerequisites']&&($row['prerequisite_verification_status'] ?? '') === 'PENDING_CONFIRMATION'): ?>Prerequisite decision pending<?php elseif (!$row['prerequisites']&&!$row['legacy_prerequisites']): ?>Not yet reviewed<?php endif; ?></td><td><span class="status-pill <?= e($statusClass) ?>"><?= e($row['status_label']) ?></span><?php if(!empty($row['identity_status_label'])): ?><span class="status-pill identity-review-pill"><?= e($row['identity_status_label']) ?></span><?php endif; ?></td><td><span class="status-pill <?= ($availabilityBySubjectId[(int)$row['subject_id']]['status'] ?? 'CLOSED') === 'OPEN' ? 'available' : 'unavailable' ?>"><?= ($availabilityBySubjectId[(int)$row['subject_id']]['status'] ?? 'CLOSED') === 'OPEN' ? 'Open' : 'Closed' ?></span></td><td><?php if($row['identity_kind']==='global'&&!empty($row['exact_identity_id'])): ?><details class="row-management"><summary>Review exact identity #<?= (int)$row['exact_identity_id'] ?></summary><?php if($row['exact_identity_status']!=='VERIFIED'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="verify_subject_identity"><input type="hidden" name="program_id" value="<?= $programId ?>"><input type="hidden" name="search" value="<?= e($search) ?>"><input type="hidden" name="program_subject_identity_id" value="<?= (int)$row['exact_identity_id'] ?>"><p>This existing exact identity is reviewed separately from its prerequisite decision.</p><label>Identity source reference<input name="identity_source_reference" maxlength="255" required></label><label class="confirm-line"><input type="checkbox" name="identity_accuracy_confirmed" value="1" required><span>Program, code, title, and academic units match this source.</span></label><button class="edit-button" type="submit">Verify Exact Identity</button></form><?php else: ?><p>Verified against: <?= e($row['exact_identity_source']??'official academic source') ?></p><?php endif; ?></details><?php endif; ?><?php if (in_array($row['identity_kind'],['standalone','pending_identity'],true)): ?><button class="edit-button" type="button" data-manage-subject="<?= e($row['modal_key']) ?>">Manage Subject</button><?php elseif ($row['excluded_from_configuration']): ?><span class="status-pill unconfigured">Excluded from setup</span><?php elseif ($row['can_configure_prerequisites']): ?><button class="edit-button" type="button" data-edit-subject="<?= e($rowJson) ?>">Edit Prerequisites</button><?php else: ?><span class="identity-note"><?= $row['identity_kind']==='legacy_curriculum' ? 'Historical curriculum identity; independently editable only through its exact standalone identity.' : 'Prerequisite storage is unavailable; listing remains enabled.' ?></span><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="empty-state"><strong><?= $search !== '' ? 'No matching subjects' : 'No subjects associated with this program yet' ?></strong><span><?= $search !== '' ? 'Try another code or title.' : 'Existing program subject associations will appear here.' ?></span></td></tr><?php endif; ?>
</tbody></table></div>
<?php foreach($rows as $row): if(in_array($row['identity_kind'],['standalone','pending_identity'],true)): require __DIR__.'/components/subject_management_modal.php'; endif; endforeach; ?>
<details class="subject-advanced-review"><summary>Advanced academic record review</summary><p>Optional historical verification tools. These records do not control petition eligibility.</p><?php foreach($rows as $row): if($row['identity_kind']==='standalone'&&(!$row['identity_reviewed']||$row['requirements'])): require __DIR__.'/components/subject_identity_advanced_review.php'; endif; endforeach; ?></details>
</section></main></div></div>
<dialog class="edit-dialog" id="editDialog" aria-labelledby="editTitle"><form method="post" id="editSubjectForm"><?= csrf_field() ?><input type="hidden" name="program_id" value="<?= $programId ?>"><input type="hidden" name="search" value="<?= e($search) ?>"><input type="hidden" name="identity_kind" id="editIdentityKind"><input type="hidden" name="curriculum_id" id="editCurriculumId"><input type="hidden" name="target_cs_id" id="editTargetId"><input type="hidden" name="target_subject_id" id="editGlobalTargetId"><input type="hidden" name="program_subject_identity_id" id="editStandaloneIdentityId">
<div class="dialog-header"><div><p>EDIT SUBJECT</p><h2 id="editTitle">Subject details</h2></div></div><div class="dialog-body">
<div class="subject-facts"><div><span>Academic Program</span><strong id="editProgram"></strong></div><div><span>Subject Code</span><strong id="editCode"></strong></div><div><span>Subject Title</span><strong id="editName"></strong></div><div><span>Academic Units</span><strong id="editUnits"></strong></div><div><span>Identity Source</span><strong id="editIdentitySource"></strong></div></div>
<fieldset><legend>Does this subject have prerequisites?</legend><label class="radio-option"><input type="radio" name="has_prerequisites" value="yes" required> Yes, it has prerequisites.</label><label class="radio-option"><input type="radio" name="has_prerequisites" value="no" required> No prerequisites required.</label></fieldset>
<div id="prerequisitePicker" hidden><label class="field-label" for="prerequisiteSearch">Find a prerequisite subject</label><input type="search" id="prerequisiteSearch" placeholder="Search by code or title" autocomplete="off"><div class="subject-options" id="subjectOptions"></div><div class="selected-prerequisites" id="selectedPrerequisites"></div></div>
<p class="no-prereq-confirm" id="noPrereqConfirm" hidden></p>
<label class="field-label" for="sourceReference">Reference (optional)</label><input type="text" name="source_reference" id="sourceReference" maxlength="255" placeholder="Catalog, policy reference, or configuration notes">

<p class="form-validation-error" id="prerequisiteSelectionError" role="alert" hidden></p>
</div><div class="dialog-footer"><button type="button" class="secondary-button" data-close-dialog>Cancel</button><button type="submit" name="review_action" value="save_configuration" class="primary-button" id="saveAndConfirmButton">Save Prerequisites</button></div></form></dialog>
<script>window.subjectManagementUiResult=<?= json_encode(['saved'=>$saved,'error'=>$error],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;window.subjectManagementData=<?= json_encode($pageData,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;window.subjectManagementFormState=<?= json_encode($error !== '' ? $submittedState : null,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;</script><script src="<?= e(url('/assets/js/subject_prerequisite_management.js')) ?>?v=<?= filemtime(dirname(__DIR__).'/assets/js/subject_prerequisite_management.js') ?>"></script><script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script><script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>
</body></html>
