<?php
if(!isset($row,$programId,$user)||($user['role']??'')!=='superadmin'){http_response_code(404);exit;}
$identityId=(int)$row['identity_id'];
$modalKey=(string)$row['modal_key'];
$selectedOffering=null;
foreach($row['offers'] as $existing)if((int)$existing['semester_id']===(int)$row['selected_semester_id']){$selectedOffering=$existing;break;}
$prefix='manage-subject-'.$modalKey;
$rowJson=json_encode($row,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT);
$petitionAvailability=$availabilityBySubjectId[(int)$row['subject_id']]??null;
$petitionOpen=($petitionAvailability['status']??'CLOSED')==='OPEN';
$petitionAction=$petitionOpen?'close':(!empty($petitionAvailability['closed_at'])?'reopen':'open');
?>
<dialog class="subject-manage-dialog" id="<?= $prefix ?>" data-subject-management-dialog="<?= e($modalKey) ?>" aria-labelledby="<?= $prefix ?>-title" aria-describedby="<?= $prefix ?>-subject">
    <div class="subject-manage-header">
        <div><h2 id="<?= $prefix ?>-title">Manage Subject</h2><p id="<?= $prefix ?>-subject"><?= e($row['subject_code'].' — '.$row['subject_name']) ?></p><small><?= e($row['program_code']) ?> · <?= e((string)$row['units']) ?> units <span data-selected-term-label></span></small></div>
        <button type="button" class="subject-manage-x" data-close-subject aria-label="Close Manage Subject">×</button>
    </div>
    <div class="subject-manage-tabs" role="tablist" aria-label="Subject management">
        <?php foreach(['details'=>'Subject Details','batches'=>'Petition Batches','prerequisites'=>'Prerequisites'] as $key=>$label): ?>
        <button type="button" role="tab" id="<?= $prefix ?>-tab-<?= $key ?>" aria-controls="<?= $prefix ?>-panel-<?= $key ?>" aria-selected="<?= $key==='details'?'true':'false' ?>" tabindex="<?= $key==='details'?'0':'-1' ?>" data-subject-tab="<?= $key ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
    </div>
    <div class="subject-manage-body">
        <div class="subject-manage-feedback" aria-live="polite"></div>
        <section role="tabpanel" id="<?= $prefix ?>-panel-details" aria-labelledby="<?= $prefix ?>-tab-details" data-subject-panel="details">
            <h3>Subject Details</h3><p class="subject-manage-help">Academic changes remain unverified until the existing academic review confirms them. Existing petition and academic records protect their historical values.</p>
            <form method="post" data-offering-form="<?= e($modalKey) ?>" data-explicit-selection="<?= $row['explicit_offering_selection']?'1':'0' ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_subject_details"><input type="hidden" name="program_id" value="<?= $programId ?>"><input type="hidden" name="subject_id" value="<?= (int)$row['subject_id'] ?>"><input type="hidden" name="search" value="<?= e($search) ?>"><input type="hidden" name="program_subject_identity_id" value="<?= $identityId ?>">
                <div class="subject-offering-grid">
                    <label>Subject Code<input name="subject_code" value="<?= e($row['subject_code']) ?>" maxlength="30" required></label>
                    <label>Subject Description<input name="subject_title" value="<?= e($row['subject_name']) ?>" maxlength="150" required></label>
                    <label>Program<span class="subject-manage-readonly"><?= e($row['program_code'].' — '.$row['program_name']) ?></span></label>
                    <label>Academic Units<input type="number" name="academic_units" min="0.1" max="999.9" step="0.1" value="<?= e((string)$row['academic_units']) ?>" required></label>
                    <label>Lecture Hours<input type="number" name="lecture_hours" min="0" max="999.9" step="0.1" value="<?= e((string)$row['lecture_hours']) ?>" placeholder="Enter verified hours" required></label>
                    <label>Laboratory Hours<input type="number" name="laboratory_hours" min="0" max="999.9" step="0.1" value="<?= e((string)$row['laboratory_hours']) ?>" placeholder="Enter verified hours" required></label>
                    <label>Year Level<select name="year_level"><option value="">Not recorded</option><?php foreach([1=>'1st Year',2=>'2nd Year',3=>'3rd Year',4=>'4th Year'] as $year=>$label): ?><option value="<?= $year ?>" <?= (int)($selectedOffering['year_level']??0)===$year?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
                    <label>Semester<select name="semester_id"><option value="">Select academic term</option><?php foreach($terms as $term): $configured=false; foreach($row['offers'] as $existing)if((int)$existing['semester_id']===(int)$term['semester_id']){$configured=true;break;} ?><option value="<?= (int)$term['semester_id'] ?>" <?= (int)$row['selected_semester_id']===(int)$term['semester_id']?'selected':'' ?>><?= e($term['academic_year'].' — '.$term['semester']) ?><?= $configured?' · configured':'' ?></option><?php endforeach; ?></select></label>
                    <label>Subject Status<select name="subject_status"><option value="1" <?= (int)$row['subject_active']===1?'selected':'' ?>>Active</option><option value="0" <?= (int)$row['subject_active']===0?'selected':'' ?>>Inactive</option></select></label>
                    <p class="subject-manage-status">Academic identity: <strong><?= e($row['identity_review_status']==='VERIFIED'?'Verified':($identityId?'Unverified':'Not yet registered')) ?></strong><?php if($identityId&&!empty($row['source_reference'])): ?> · Source: <?= e($row['source_reference']) ?><?php endif; ?></p>
                    <?php if(!empty($row['has_academic_history'])): ?><label class="confirm-line subject-manage-confirm subject-manage-fork"><input type="checkbox" name="create_new_identity" value="1"><span>Create a new unverified exact identity for a changed academic record. The historical identity and its term offerings will remain unchanged.</span></label><?php endif; ?>
                </div>
                <?php if($identityId): ?><h3 class="subject-manage-subheading">Petition offering for selected term</h3><div class="subject-offering-grid">
                    <label>Term Offering Setting<select name="accepts_petitions"><option value="0" <?= (int)($selectedOffering['accepts_petitions']??0)===0?'selected':'' ?>>Not available for petitions</option><option value="1" <?= (int)($selectedOffering['accepts_petitions']??0)===1?'selected':'' ?>>Accept petitions</option></select><small>Use Petition availability below to control new student selections.</small></label>
                    <label>Regularly Offered<select name="is_regular_offered"><option value="0" <?= (int)($selectedOffering['is_regular_offered']??0)===0?'selected':'' ?>>No</option><option value="1" <?= (int)($selectedOffering['is_regular_offered']??0)===1?'selected':'' ?>>Yes</option></select></label>
                    <label>Minimum Petitioners<input type="number" name="min_petitioners" min="1" max="10000" value="<?= (int)($selectedOffering['min_petitioners']??1) ?>" required></label>
                </div><?php endif; ?>
                <div class="subject-manage-actions"><button class="primary-button" type="submit">Save Changes</button></div>
            </form>
            <div class="subject-petition-availability">
                <div><h3>Petition availability</h3><span class="status-pill <?= $petitionOpen?'available':'unavailable' ?>"><?= $petitionOpen?'Open':'Closed' ?></span></div>
                <p>Controls whether eligible students can select this subject for a new petition. Existing petitions remain unchanged.</p>
                <?php if($identityId&&$petitionAvailability): ?><button type="button" class="edit-button" data-active-petition-action="<?= e($petitionAction) ?>" data-subject-id="<?= (int)$row['subject_id'] ?>" data-subject-label="<?= e($row['subject_code'].' — '.$row['subject_name']) ?>"><?= $petitionOpen?'Close for Petitions':'Open for Petitions' ?></button>
                <?php else: ?><p class="subject-empty-message"><?= $identityId?'Activate this subject before changing petition availability.':'Save Subject Details to create the exact program identity before opening petitions.' ?></p><?php endif; ?>
            </div>
        </section>
        <section role="tabpanel" id="<?= $prefix ?>-panel-batches" aria-labelledby="<?= $prefix ?>-tab-batches" data-subject-panel="batches" hidden>
            <h3>Petition batches</h3><p class="subject-manage-help">Batches follow the selected academic term. <button class="subject-inline-button" type="button" data-change-term>Change term</button></p>
            <?php if($identityId): require __DIR__.'/petition_batch_controls.php'; else: ?><p class="subject-empty-message">Save Subject Details to create the exact program identity before managing batches.</p><?php endif; ?>
        </section>
        <section role="tabpanel" id="<?= $prefix ?>-panel-prerequisites" aria-labelledby="<?= $prefix ?>-tab-prerequisites" data-subject-panel="prerequisites" hidden>
            <h3>Assigned prerequisites</h3><p class="subject-manage-help">Current saved configuration for this subject.</p>
            <div class="subject-prerequisite-summary">
                <?php if($row['prerequisites']): ?><ul><?php foreach($row['prerequisites'] as $prerequisite): ?><li><strong><?= e($prerequisite['subject_code']) ?></strong><span><?= e($prerequisite['subject_name']) ?></span></li><?php endforeach; ?></ul>
                <?php elseif($row['prerequisite_verification_status']==='VERIFIED_NO_PREREQUISITES'): ?><p>No prerequisites required.</p>
                <?php else: ?><p>Prerequisites have not been configured.</p><?php endif; ?>
            </div>
            <?php if($row['can_configure_prerequisites']): ?><div class="subject-manage-actions"><button class="primary-button" type="button" data-edit-subject="<?= e($rowJson) ?>">Edit Prerequisites</button></div><?php else: ?><p class="subject-empty-message">Save Subject Details before configuring prerequisites.</p><?php endif; ?>
        </section>
    </div>
    <div class="subject-manage-footer"><span data-unsaved-indicator hidden>Unsaved offering changes</span><button type="button" class="secondary-button" data-close-subject>Close</button></div>
</dialog>
