<?php
declare(strict_types=1);
require_once __DIR__ . '/curriculum_management.php';

const BSIT_BATCH_SOURCE_FILE = 'assets/database/curriculum/BSIT_SUBJECT_BATCH_2025_2026.csv';
const BSIT_BATCH_SOURCE_REFERENCE = 'EVSU BSIT Curriculum Revision effective First Semester S.Y. 2025-2026 (user-supplied dataset)';
const BSIT_BATCH_EXCLUDED = [
    'NSTP 113'=>'CWTS, LTS, MTS', 'NSTP 123'=>'CWTS, LTS, MTS',
    'IT 303A'=>'Capstone Project and Research 1', 'IT 433'=>'Capstone Project and Research 2',
    'IT 426'=>'Practicum',
];

function bsit_subject_batch_dataset(): array {
    static $dataset = null;
    if ($dataset !== null) return $dataset;
    $path=dirname(__DIR__).'/'.BSIT_BATCH_SOURCE_FILE;
    $handle=fopen($path,'rb');
    if (!$handle) throw new RuntimeException('The BSIT batch source dataset is unavailable.');
    try {
        $header=fgetcsv($handle,0,',','"','');
        $expected=['program_code','subject_code','subject_title','lecture_hours','laboratory_hours','academic_units','year_level','semester','classification','prerequisite_codes'];
        if ($header!==$expected) throw new RuntimeException('The BSIT batch source dataset has an invalid header.');
        $rows=[];
        while (($values=fgetcsv($handle,0,',','"',''))!==false) {
            if (count($values)!==count($expected)) throw new RuntimeException('A BSIT source row has an invalid number of fields.');
            $row=array_combine($expected,$values);
            $row['lecture_hours']=(float)$row['lecture_hours'];
            $row['laboratory_hours']=(float)$row['laboratory_hours'];
            $row['academic_units']=(float)$row['academic_units'];
            $row['year_level']=(int)$row['year_level'];
            $row['prerequisite_codes']=$row['prerequisite_codes']===''?[]:explode(';',$row['prerequisite_codes']);
            $rows[]=$row;
        }
    } finally { fclose($handle); }
    $codes=array_column($rows,'subject_code');
    $edgeCount=array_sum(array_map(static fn(array $r):int=>count($r['prerequisite_codes']),$rows));
    if (count($rows)!==47 || count($codes)!==count(array_unique($codes)) || $edgeCount!==27
        || count(array_filter($rows,static fn(array $r):bool=>(bool)$r['prerequisite_codes']))!==24
        || count(array_filter($rows,static fn(array $r):bool=>!$r['prerequisite_codes']))!==23
        || array_intersect($codes,array_keys(BSIT_BATCH_EXCLUDED))) {
        throw new RuntimeException('The BSIT batch source dataset failed its 47-subject / 27-relationship integrity check.');
    }
    foreach ($rows as $row) {
        if ($row['program_code']!=='BSIT' || !in_array($row['semester'],['1st Semester','2nd Semester','Summer'],true)
            || !in_array($row['classification'],['required','elective'],true)) throw new RuntimeException('The BSIT batch source contains an invalid program or academic value.');
    }
    return $dataset=$rows;
}

function bsit_batch_normalize(string $value): string {
    $value=mb_strtolower(trim($value),'UTF-8');
    return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$value)??'');
}

function bsit_subject_batch_backup_is_verified(string $path,string $sha256): bool {
    $path=trim($path); $expected=strtolower(trim($sha256)); $real=realpath($path);
    $prefix=rtrim(sys_get_temp_dir(),DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'evsu_bsit_prebatch_';
    if (!$real || !str_starts_with($real,$prefix) || !preg_match('/^evsu_bsit_prebatch_\d{8}_\d{6}_[a-f0-9]{8}\.sql$/D',basename($real))
        || !is_file($real) || !is_readable($real) || filesize($real)<4096 || !preg_match('/^[a-f0-9]{64}$/D',$expected)) return false;
    $modified=filemtime($real);
    if (!$modified || $modified>time()+60 || time()-$modified>3600) return false;
    if (!hash_equals($expected,(string)hash_file('sha256',$real))) return false;
    $database=(string)query('SELECT DATABASE()')->fetchColumn();
    $needles=['Current Database: `'.$database.'`','CREATE TABLE `curriculum_subjects`','CREATE TABLE `subject_prerequisites`','INSERT INTO `users`'];
    $found=array_fill_keys($needles,false); $stream=fopen($real,'rb');
    if (!$stream) return false;
    $carry='';
    try {
        while (!feof($stream) && in_array(false,$found,true)) {
            $chunk=fread($stream,65536);
            if (!is_string($chunk) || $chunk==='') break;
            $scan=$carry.$chunk;
            foreach ($needles as $needle) if (!$found[$needle] && str_contains($scan,$needle)) $found[$needle]=true;
            $carry=substr($scan,-max(array_map('strlen',$needles)));
        }
    } finally { fclose($stream); }
    return !in_array(false,$found,true);
}

/** Read-only preview against existing exact curriculum identities. Never creates catalog rows. */
function bsit_subject_batch_preview(int $programId,int $curriculumId): array {
    $program=query('SELECT program_code,program_name FROM programs WHERE program_id=?',[$programId])->fetch();
    $curriculum=query('SELECT curriculum_id,curriculum_name,curriculum_version,effective_academic_year,is_active FROM curriculums WHERE curriculum_id=? AND program_id=?',[$curriculumId,$programId])->fetch();
    if (!$program || $program['program_code']!=='BSIT' || !$curriculum || (string)$curriculum['effective_academic_year']!=='2025-2026') {
        throw new DomainException('Select an existing BSIT 2025-2026 identity set. Historical curriculum identities are not batch targets; no curriculum is created or activated.');
    }
    $subjects=curriculum_subjects_list($curriculumId);
    $byCode=[];
    foreach ($subjects as $subject) $byCode[strtoupper(trim((string)$subject['subject_code']))][]=$subject;
    $dataset=bsit_subject_batch_dataset();
    $sourceByCode=[]; foreach ($dataset as $row) $sourceByCode[$row['subject_code']]=$row;
    $rows=[];
    foreach ($dataset as $source) {
        $candidates=$byCode[strtoupper($source['subject_code'])]??[];
        $exact=array_values(array_filter($candidates,static fn(array $s):bool=>bsit_batch_normalize((string)$s['subject_name'])===bsit_batch_normalize($source['subject_title'])));
        $status='exact identity'; $subject=null;
        if (count($exact)===1) $subject=$exact[0];
        elseif (count($exact)>1) $status='duplicate exact identities — targeted review';
        elseif ($candidates) $status='subject code/title conflict — targeted review';
        else $status='missing existing identity — skipped';
        if ($subject) {
            $csId=(int)$subject['curriculum_subject_id'];
            $reviewed=curriculum_subject_identity_is_reviewed($curriculumId,$csId);
            $unambiguous=curriculum_subject_identity_is_unambiguous_for_program($programId,$csId);
            $programMapped=(bool)query('SELECT 1 FROM subject_programs WHERE subject_id=? AND program_id=?',[(int)$subject['subject_id'],$programId])->fetchColumn();
            if (!$unambiguous) $status='historical or duplicate code identity — targeted review';
            elseif (!$programMapped) $status='missing program mapping — targeted review';
            $existingPrereqs=direct_prerequisites($curriculumId,$csId);
            $prereqIds=[]; $prereqLabels=[]; $missingPrerequisites=[];
            foreach ($source['prerequisite_codes'] as $prereqCode) {
                $prereqSource=$sourceByCode[$prereqCode]??null;
                $prereqCandidate=$prereqSource?($byCode[strtoupper($prereqCode)]??[]):[];
                $prereqExact=array_values(array_filter($prereqCandidate,static fn(array $s):bool=>bsit_batch_normalize((string)$s['subject_name'])===bsit_batch_normalize((string)$prereqSource['subject_title'])));
                if (count($prereqExact)!==1 || !curriculum_subject_identity_is_unambiguous_for_program($programId,(int)($prereqExact[0]['curriculum_subject_id']??0))) {
                    $missingPrerequisites[]=$prereqCode; continue;
                }
                $prereqIds[]=(int)$prereqExact[0]['curriculum_subject_id'];
                $prereqLabels[]=$prereqCode.' — '.$prereqSource['subject_title'];
            }
            if ($missingPrerequisites && $status==='exact identity') $status='prerequisite identity conflict — targeted review';
            $offeringRows=query('SELECT t.academic_year,t.semester,o.accepts_petitions,o.is_regular_offered FROM subject_offerings o JOIN semesters t ON t.semester_id=o.semester_id WHERE o.subject_id=? ORDER BY t.academic_year DESC,t.semester_id DESC',[(int)$subject['subject_id']])->fetchAll();
            $existingValues=['title'=>$subject['subject_name'],'units'=>$subject['units'],'lecture_hours'=>$subject['lecture_hours'],'laboratory_hours'=>$subject['laboratory_hours'],
                'year_level'=>(int)$subject['curriculum_year_level'],'semester'=>$subject['curriculum_semester'],'classification'=>$subject['subject_classification']];
            $proposed=['title'=>$source['subject_title'],'units'=>$source['academic_units'],'lecture_hours'=>$source['lecture_hours'],'laboratory_hours'=>$source['laboratory_hours'],
                'year_level'=>$source['year_level'],'semester'=>$source['semester'],'classification'=>$source['classification']];
            $rows[]=['source'=>$source,'status'=>$status,'subject_id'=>$csId,'current'=>$existingValues,'proposed'=>$proposed,
                'prerequisite_labels'=>$prereqLabels,'existing_prerequisites'=>$existingPrereqs,'prerequisite_ids'=>$prereqIds,
                'prerequisite_state'=>$subject['prerequisite_verification_status']??'UNVERIFIED','identity_reviewed'=>$reviewed,'program_mapped'=>$programMapped,
                'offerings'=>$offeringRows,'apply_allowed'=>$status==='exact identity' && count($prereqIds)===count($source['prerequisite_codes'])];
        } else {
            $existingCandidates=[]; $candidatePrerequisites=[]; $candidateOfferings=[];
            foreach ($candidates as $candidate) {
                $existingCandidates[]=['code'=>$candidate['subject_code'],'title'=>$candidate['subject_name'],'units'=>$candidate['units'],
                    'lecture_hours'=>$candidate['lecture_hours'],'laboratory_hours'=>$candidate['laboratory_hours'],'year_level'=>$candidate['curriculum_year_level'],
                    'semester'=>$candidate['curriculum_semester'],'classification'=>$candidate['subject_classification'],
                    'prerequisite_state'=>$candidate['prerequisite_verification_status']??'UNVERIFIED','identity_reviewed'=>curriculum_subject_identity_is_reviewed($curriculumId,(int)$candidate['curriculum_subject_id'])];
                foreach (direct_prerequisites($curriculumId,(int)$candidate['curriculum_subject_id']) as $candidatePrerequisite) {
                    $candidatePrerequisite['target_code']=$candidate['subject_code'];
                    $candidatePrerequisites[]=$candidatePrerequisite;
                }
                foreach (query('SELECT t.academic_year,t.semester,o.accepts_petitions,o.is_regular_offered FROM subject_offerings o JOIN semesters t ON t.semester_id=o.semester_id WHERE o.subject_id=? ORDER BY t.academic_year DESC,t.semester_id DESC',[(int)$candidate['subject_id']])->fetchAll() as $candidateOffering) {
                    $candidateOffering['target_code']=$candidate['subject_code']; $candidateOfferings[]=$candidateOffering;
                }
            }
            $rows[]=['source'=>$source,'status'=>$status,'subject_id'=>null,'current'=>null,'proposed'=>['title'=>$source['subject_title'],'units'=>$source['academic_units'],
                'lecture_hours'=>$source['lecture_hours'],'laboratory_hours'=>$source['laboratory_hours'],'year_level'=>$source['year_level'],'semester'=>$source['semester'],'classification'=>$source['classification']],
                'existing_candidates'=>$existingCandidates,'prerequisite_labels'=>[],'existing_prerequisites'=>$candidatePrerequisites,
                'prerequisite_ids'=>[],'prerequisite_state'=>'Conflict — inspect candidate identities','identity_reviewed'=>false,'program_mapped'=>false,'offerings'=>$candidateOfferings,'apply_allowed'=>false];
        }
    }
    $excluded=[];
    foreach (BSIT_BATCH_EXCLUDED as $code=>$title) $excluded[]=['code'=>$code,'title'=>$title,'action'=>'excluded; existing records and relationships preserved'];
    $hashRows=array_map(static fn(array $r):array=>[$r['source'],$r['status'],$r['subject_id'],$r['current'],$r['existing_candidates']??[],$r['prerequisite_ids'],array_column($r['existing_prerequisites'],'curriculum_subject_id'),$r['prerequisite_state'],$r['identity_reviewed'],$r['program_mapped'],$r['offerings']],$rows);
    $hash=hash('sha256',json_encode([$programId,$curriculum,$hashRows],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    $ready=array_values(array_filter($rows,static fn(array $r):bool=>$r['apply_allowed']));
    return ['program'=>$program,'curriculum'=>$curriculum,'rows'=>$rows,'excluded'=>$excluded,'ready_count'=>count($ready),
        'blocked_count'=>count($rows)-count($ready),'hash'=>$hash,'edge_count'=>27,'listed_prerequisite_subject_count'=>24,'no_listed_prerequisite_count'=>23];
}

function bsit_subject_batch_apply(int $programId,int $curriculumId,string $expectedPreviewHash,string $sourceReference,string $backupPath,string $backupSha256,bool $accuracyConfirmed): array {
    $actor=current_user();
    if (!$actor || ($actor['role']??'')!=='superadmin') throw new DomainException('Only an authorized Super Admin can confirm the BSIT batch.');
    if (!bsit_subject_batch_backup_is_verified($backupPath,$backupSha256)) throw new DomainException('The recent database backup could not be verified. Run the backup command, then enter its exact path and SHA-256.');
    if (!$accuracyConfirmed) throw new DomainException('Confirm the source values, listed-prerequisite AND interpretation, and no-prerequisite rows before applying the batch.');
    $sourceReference=trim($sourceReference);
    if ($sourceReference==='' || mb_strlen($sourceReference)>255) throw new DomainException('Provide a source reference of at most 255 characters.');
    $capabilities=academic_schema_capabilities();
    if (empty($capabilities['curriculum_subject_definitions'])) throw new DomainException('Migration 021 is required for curriculum-specific subject identities and source values.');
    foreach (['document_review_status','document_reviewed_by','document_reviewed_at','prerequisite_verification_status','prerequisite_verified_by','prerequisite_verified_at','prerequisite_source_reference','curriculum_year_level','curriculum_semester','subject_classification'] as $column) {
        if (!query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name=?",[$column])->fetchColumn()) throw new DomainException('The required batch review or prerequisite schema fields are not available; no batch changes were made.');
    }
    $preview=bsit_subject_batch_preview($programId,$curriculumId);
    if (!hash_equals($preview['hash'],$expectedPreviewHash)) throw new DomainException('The subject catalog changed after preview. Review the refreshed batch before confirming.');
    if ($preview['ready_count']===0) throw new DomainException('No conflict-free existing subject identities are ready for batch configuration.');
    $profile=profile($actor); $pdo=db(); $pdo->beginTransaction();
    try {
        query('SELECT curriculum_id FROM curriculums WHERE curriculum_id=? AND program_id=? FOR UPDATE',[$curriculumId,$programId])->fetchColumn();
        query('SELECT curriculum_subject_id FROM curriculum_subjects WHERE curriculum_id=? FOR UPDATE',[$curriculumId])->fetchAll(PDO::FETCH_COLUMN);
        query('SELECT target_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? FOR UPDATE',[$curriculumId])->fetchAll(PDO::FETCH_COLUMN);
        $freshPreview=bsit_subject_batch_preview($programId,$curriculumId);
        if (!hash_equals($freshPreview['hash'],$expectedPreviewHash)) throw new DomainException('The subject catalog changed during confirmation. Review the refreshed batch; no changes were made.');
        $preview=$freshPreview;
        // Validate the complete resulting graph, including unchanged edges for skipped targets.
        $edges=query('SELECT target_curriculum_subject_id AS target,prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=?',[$curriculumId])->fetchAll();
        $overrides=[];
        foreach ($preview['rows'] as $row) if ($row['apply_allowed']) $overrides[(int)$row['subject_id']]=$row['prerequisite_ids'];
        $graph=[];
        foreach ($edges as $edge) if (!array_key_exists((int)$edge['target'],$overrides)) $graph[]=['target'=>(int)$edge['target'],'prereq'=>(int)$edge['prereq']];
        foreach ($overrides as $target=>$ids) foreach ($ids as $prereq) $graph[]=['target'=>$target,'prereq'=>$prereq];
        foreach ($overrides as $target=>$ids) if (has_circular_prerequisite($curriculumId,$target,$ids,array_values(array_filter($graph,static fn(array $e):bool=>(int)$e['target']!==$target)))) throw new DomainException('The proposed batch contains a circular prerequisite dependency. No changes were made.');
        $changed=0; $unchanged=0; $configured=[];
        foreach ($preview['rows'] as $row) {
            if (!$row['apply_allowed']) continue;
            $source=$row['source']; $csId=(int)$row['subject_id'];
            $prereqIds=$row['prerequisite_ids'];
            $existingIds=array_map('intval',query('SELECT prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? ORDER BY prerequisite_curriculum_subject_id',[$curriculumId,$csId])->fetchAll(PDO::FETCH_COLUMN));
            $newIds=$prereqIds; sort($existingIds); sort($newIds);
            $state=$prereqIds?'VERIFIED_WITH_PREREQUISITES':'VERIFIED_NO_PREREQUISITES';
            $same=$row['current']['title']===$source['subject_title'] && (float)$row['current']['units']===$source['academic_units']
                && (float)$row['current']['lecture_hours']===$source['lecture_hours'] && (float)$row['current']['laboratory_hours']===$source['laboratory_hours']
                && (int)$row['current']['year_level']===$source['year_level'] && $row['current']['semester']===$source['semester']
                && $row['current']['classification']===$source['classification'] && $existingIds===$newIds
                && ($row['prerequisite_state']??'UNVERIFIED')===$state && !empty($row['identity_reviewed']);
            query('INSERT INTO curriculum_subject_definitions(curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,source_reference) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE subject_code=VALUES(subject_code),subject_title=VALUES(subject_title),academic_units=VALUES(academic_units),lecture_hours=VALUES(lecture_hours),laboratory_hours=VALUES(laboratory_hours),source_reference=VALUES(source_reference)',
                [$curriculumId,$csId,$source['subject_code'],$source['subject_title'],$source['academic_units'],$source['lecture_hours'],$source['laboratory_hours'],$sourceReference]);
            query('UPDATE curriculum_subjects SET curriculum_year_level=?,curriculum_semester=?,subject_classification=?,prerequisite_verification_status=?,prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=?,document_review_status=\'VERIFIED\',document_reviewed_by=?,document_reviewed_at=UTC_TIMESTAMP() WHERE curriculum_id=? AND curriculum_subject_id=?',
                [$source['year_level'],$source['semester'],$source['classification'],$state,(int)$profile['employee_id'],$sourceReference,(int)$profile['employee_id'],$curriculumId,$csId]);
            query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?',[$curriculumId,$csId]);
            foreach ($newIds as $id) query('INSERT INTO subject_prerequisites(curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES(?,?,?)',[$curriculumId,$csId,$id]);
            if ($same) $unchanged++; else $changed++;
            $configured[]=$source['subject_code'];
        }
        audit('bsit_subject_prerequisite_batch_confirmed',(int)$actor['user_id'],$curriculumId,json_encode(['program_id'=>$programId,'curriculum_id'=>$curriculumId,'source_reference'=>$sourceReference,
            'configured_subject_codes'=>$configured,'changed'=>$changed,'unchanged'=>$unchanged,'blocked'=>$preview['blocked_count'],'excluded'=>array_keys(BSIT_BATCH_EXCLUDED),
            'backup_path'=>basename($backupPath),'backup_sha256'=>strtolower($backupSha256),'backup_confirmed'=>true,'academic_accuracy_confirmed'=>$accuracyConfirmed],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $pdo->commit();
        return ['configured'=>count($configured),'changed'=>$changed,'unchanged'=>$unchanged,'blocked'=>$preview['blocked_count']];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
