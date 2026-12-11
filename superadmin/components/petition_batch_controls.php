<?php
if(!isset($row,$programId,$user)||($user['role']??'')!=='superadmin'){http_response_code(404);exit;}
$selectedBatches=array_values(array_filter($row['batches'],static fn(array $batch):bool=>(int)$batch['semester_id']===(int)$row['selected_semester_id']));
$hasOpenBatch=(bool)array_filter($selectedBatches,'petition_batch_is_open');
?>
<div data-batch-controls="<?= (int)$row['identity_id'] ?>">
    <p class="subject-manage-help">New batches use the saved offering minimum. Approved batches remain closed.</p>
    <form method="post" class="subject-manage-actions" data-create-batch>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_petition_batch">
        <input type="hidden" name="program_id" value="<?= $programId ?>">
        <input type="hidden" name="search" value="<?= e($search) ?>">
        <input type="hidden" name="program_subject_identity_id" value="<?= (int)$row['identity_id'] ?>">
        <input type="hidden" name="semester_id" value="<?= (int)$row['selected_semester_id'] ?>">
        <button class="primary-button" type="submit" <?= !$row['selected_semester_id']||$hasOpenBatch?'disabled':'' ?>>Create Open Batch</button>
    </form>
    <p class="subject-empty-message" data-no-batches <?= $selectedBatches?'hidden':'' ?>><?= $row['selected_semester_id']?'No petition batches exist for this term.':'Select an academic term to manage its batches.' ?></p>
    <?php foreach($row['batches'] as $batch): ?>
    <article class="subject-batch-card" data-batch-term="<?= (int)$batch['semester_id'] ?>" <?= (int)$batch['semester_id']===(int)$row['selected_semester_id']?'':'hidden' ?>>
        <div class="subject-batch-heading"><div><strong><?= e($batch['reference_no']) ?></strong><small>Batch #<?= (int)$batch['group_id'] ?> · <?= e(ucwords(str_replace('_',' ',$batch['status']))) ?></small></div><span class="subject-batch-state <?= petition_batch_is_open($batch)?'is-open':'is-closed' ?>"><?= petition_batch_is_open($batch)?'Open':'Closed' ?></span></div>
        <dl class="subject-batch-stats"><div><dt>Minimum petitioners</dt><dd><?= (int)$batch['min_petitioners'] ?></dd></div><div><dt>Applications</dt><dd><?= (int)$batch['application_count'] ?></dd></div></dl>
        <details class="subject-batch-petitioners"><summary>View Petitioners <span>(<?= (int)$batch['application_count'] ?>)</span></summary>
            <?php $petitioners=array_values(array_filter($row['batch_petitioners']??[],static fn(array $petitioner):bool=>(int)$petitioner['group_id']===(int)$batch['group_id'])); ?>
            <?php if(!$petitioners): ?><p class="subject-manage-help">No applications in this batch.</p><?php else: ?><ul><?php foreach($petitioners as $petitioner): ?><li><div><strong><?= e($petitioner['student_name']) ?></strong><small><?= e($petitioner['student_number']) ?> · <?= e(ucwords(str_replace('_',' ',$petitioner['status']))) ?></small></div><a href="<?= e(url('/superadmin/view_petition.php?id='.(int)$petitioner['petition_id'])) ?>" target="_blank" rel="noopener">View application<span class="subject-screen-reader"> (opens in a new tab)</span></a></li><?php endforeach; ?></ul><?php endif; ?>
        </details>
        <?php if(petition_batch_is_open($batch)&&(int)$batch['application_count']===0): ?>
        <form method="post" class="subject-batch-cancel">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel_empty_petition_batch">
            <input type="hidden" name="program_id" value="<?= $programId ?>">
            <input type="hidden" name="search" value="<?= e($search) ?>">
            <input type="hidden" name="program_subject_identity_id" value="<?= (int)$row['identity_id'] ?>">
            <input type="hidden" name="semester_id" value="<?= (int)$batch['semester_id'] ?>">
            <input type="hidden" name="group_id" value="<?= (int)$batch['group_id'] ?>">
            <button class="edit-button" type="submit">Cancel Empty Batch #<?= (int)$batch['group_id'] ?></button>
        </form>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>

</div>
