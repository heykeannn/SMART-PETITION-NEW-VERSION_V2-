<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/subject_identity.php';

function subject_prerequisite_identity_key(string $code,string $title,mixed $units): string {
    return json_encode([trim($code),trim($title),number_format((float)$units,1,'.','')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}

function standalone_subject_prerequisite_schema_ready(): bool {
    static $ready;
    if ($ready === null) {
        $reviews=(int)query("SELECT COUNT(DISTINCT column_name) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='program_subject_prerequisite_reviews' AND column_name IN ('review_id','program_id','target_subject_id','review_status','source_reference')")->fetchColumn();
        $edges=(int)query("SELECT COUNT(DISTINCT column_name) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='program_subject_prerequisite_edges' AND column_name IN ('review_id','prerequisite_subject_id')")->fetchColumn();
        $ready=$reviews===5&&$edges===2;
    }
    return $ready;
}

/** True for the BSIT subjects explicitly out of scope for this configuration. */
function bsit_subject_prerequisite_configuration_excluded(string $code, string $title): bool {
    $code = strtoupper(trim($code));
    $title = trim($title);
    if (in_array($code, ['NSTP 113', 'NSTP 123'], true)) return true;
    if (preg_match('/^Capstone Project and Research\s+[12]\b/i', $title)) return true;
    return (bool)preg_match('/^Practicum\b/i', $title);
}

function program_subject_prerequisite_identity_is_excluded(int $programId, int $subjectId): bool {
    $identity = query('SELECT p.program_code,s.subject_code,s.subject_name
        FROM subject_programs sp JOIN programs p ON p.program_id=sp.program_id
        JOIN subjects s ON s.subject_id=sp.subject_id
        WHERE sp.program_id=? AND sp.subject_id=?', [$programId,$subjectId])->fetch();
    return $identity && $identity['program_code'] === 'BSIT'
        && bsit_subject_prerequisite_configuration_excluded((string)$identity['subject_code'],(string)$identity['subject_name']);
}

function curriculum_subject_prerequisite_identity_is_excluded(int $programId, int $curriculumId, int $curriculumSubjectId): bool {
    $identity = query('SELECT p.program_code,d.subject_code,d.subject_title
        FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
        JOIN programs p ON p.program_id=c.program_id
        JOIN curriculum_subject_definitions d ON d.curriculum_id=cs.curriculum_id AND d.curriculum_subject_id=cs.curriculum_subject_id
        WHERE c.program_id=? AND cs.curriculum_id=? AND cs.curriculum_subject_id=?', [$programId,$curriculumId,$curriculumSubjectId])->fetch();
    return $identity && $identity['program_code'] === 'BSIT'
        && bsit_subject_prerequisite_configuration_excluded((string)$identity['subject_code'],(string)$identity['subject_title']);
}

function standalone_program_subject_identity_schema_ready(): bool {
    static $ready;
    if ($ready === null) $ready = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='program_subject_identities'")->fetchColumn()
        && (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='program_subject_identity_prerequisite_reviews'")->fetchColumn()
        && (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='program_subject_identity_prerequisite_edges'")->fetchColumn()
        && (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='program_subject_identity_requirements' AND column_name='applicability_status'")->fetchColumn();
    return $ready;
}

/** Academic matching uses the exact ID and program, independent of manual review or financial classification. */
function program_subject_identity_is_structurally_valid(int $identityId,int $programId): bool {
    return $identityId>0 && $programId>0 && (bool)query('SELECT 1 FROM program_subject_identities i
        JOIN subjects s ON s.subject_id=i.subject_id JOIN programs p ON p.program_id=i.program_id
        JOIN subject_programs sp ON sp.subject_id=i.subject_id AND sp.program_id=i.program_id
        WHERE i.program_subject_identity_id=? AND i.program_id=?
          AND TRIM(i.subject_code)<>\'\' AND TRIM(i.subject_title)<>\'\' AND i.academic_units>0',[$identityId,$programId])->fetchColumn();
}

function create_program_subject_identity(int $programId,int $subjectId,string $code,string $title,string $units,string $lectureHours,string $laboratoryHours): int {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only an authorized Super Admin can add a program subject identity.');
    if(!standalone_program_subject_identity_schema_ready())throw new DomainException('Apply the standalone subject identity migration first.');
    $code=trim($code);$title=trim($title);
    foreach([$units,$lectureHours,$laboratoryHours] as $decimal)if(!preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9])?$/D',trim($decimal)))throw new DomainException('Enter units and class hours as valid non-negative decimals with at most one decimal place.');
    if($programId<1||$subjectId<1||$code===''||mb_strlen($code)>30||$title===''||mb_strlen($title)>150)throw new DomainException('Program, linked subject, code, and title are required.');
    if((float)$units<=0)throw new DomainException('Academic units must be greater than zero.');
    if(!query('SELECT 1 FROM subject_programs WHERE program_id=? AND subject_id=?',[$programId,$subjectId])->fetchColumn())throw new DomainException('Link the catalog subject to this program before adding its exact identity.');
    $actorEmployee=profile($actor);
    $pdo=db();$pdo->beginTransaction();
    try{
        subject_identity_reserve($programId,$code,$title,(float)$units,$subjectId);
        query("INSERT INTO program_subject_identities (program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES (?,?,?,?,?,?,?,'UNVERIFIED')",
            [$programId,$subjectId,$code,$title,$units,$lectureHours,$laboratoryHours]);
        $id=(int)$pdo->lastInsertId();
        query("INSERT INTO program_subject_identity_prerequisite_reviews (program_subject_identity_id,review_status,source_reference) VALUES (?,'UNVERIFIED','Awaiting authorized academic review')",[$id]);
        audit('program_subject_identity_created',(int)$actor['user_id'],$id,json_encode(['program_id'=>$programId,'subject_id'=>$subjectId,'subject_code'=>$code,'subject_title'=>$title,'academic_units'=>$units,'lecture_hours'=>$lectureHours,'laboratory_hours'=>$laboratoryHours,'created_by_employee_id'=>(int)$actorEmployee['employee_id']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $pdo->commit();return $id;
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();if($error instanceof DomainException)throw $error;throw new DomainException('This exact identity already exists, or the subject identity could not be saved.');}
}

function petition_offering_year_level_supported(): bool {
    return (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='program_subject_identity_offerings' AND column_name='year_level'")->fetchColumn();
}

/** Save the catalog identity, exact program identity, and optional term settings as one change. */
function save_consolidated_program_subject_details(int $programId,int $identityId,int $subjectId,array $values): int {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only a Super Admin can edit subject information.');
    if(!standalone_program_subject_identity_schema_ready()||!subject_identity_registry_ready())throw new DomainException('Subject identity safeguards require the standalone identity and migration 040 tables.');
    $code=trim((string)($values['subject_code']??''));$title=trim((string)($values['subject_title']??''));
    $units=trim((string)($values['academic_units']??''));$lecture=trim((string)($values['lecture_hours']??''));$laboratory=trim((string)($values['laboratory_hours']??''));
    if($programId<1||$subjectId<1||$code===''||mb_strlen($code)>30||$title===''||mb_strlen($title)>150)throw new DomainException('Select a valid program subject, code, and description.');
    foreach([$units,$lecture,$laboratory] as $decimal)if(!preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9])?$/D',$decimal))throw new DomainException('Enter units and class hours as non-negative decimals with at most one decimal place.');
    if((float)$units<=0)throw new DomainException('Academic units must be greater than zero.');
    $active=(string)($values['subject_status']??'');
    if(!in_array($active,['0','1'],true))throw new DomainException('Select a valid subject status.');
    $semesterInput=trim((string)($values['semester_id']??''));
    $semesterId=$semesterInput===''?0:filter_var($semesterInput,FILTER_VALIDATE_INT);
    if($semesterId===false)throw new DomainException('Select an existing academic term.');
    $year=(string)($values['year_level']??'');
    if($year!==''&&!in_array($year,['1','2','3','4'],true))throw new DomainException('Select a valid year level.');
    if($semesterId<0||($semesterId>0&&!query('SELECT 1 FROM semesters WHERE semester_id=?',[$semesterId])->fetchColumn()))throw new DomainException('Select an existing academic term.');
    if($semesterId>0&&$year==='')throw new DomainException('Select the year level for the chosen academic term.');
    $accepts=(string)($values['accepts_petitions']??'0');$regular=(string)($values['is_regular_offered']??'1');
    $minimum=filter_var($values['min_petitioners']??1,FILTER_VALIDATE_INT);
    if(!in_array($accepts,['0','1'],true)||!in_array($regular,['0','1'],true)||$minimum===false||$minimum<1||$minimum>10000)throw new DomainException('Choose valid petition offering settings.');
    if($accepts==='1'&&$regular==='1')throw new DomainException('A regular offering cannot also accept petition enrollment.');
    if($semesterId===0&&($year!==''||$accepts==='1'||$regular!=='1'||$minimum!==1))throw new DomainException('Select an academic term before changing offering settings.');
    $pdo=db();$pdo->beginTransaction();
    try{
        if(!query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE',[$programId])->fetchColumn())throw new DomainException('Select an existing program.');
        $master=query('SELECT s.* FROM subjects s JOIN subject_programs sp ON sp.subject_id=s.subject_id WHERE sp.program_id=? AND s.subject_id=? FOR UPDATE',[$programId,$subjectId])->fetch();
        if(!$master)throw new DomainException('The catalog subject is not linked to this program.');
        $identity=$identityId>0?query('SELECT * FROM program_subject_identities WHERE program_subject_identity_id=? AND program_id=? AND subject_id=? FOR UPDATE',[$identityId,$programId,$subjectId])->fetch():false;
        if($identityId>0&&!$identity)throw new DomainException('Subject identity not found in this program.');
        if(!$identity&&query('SELECT 1 FROM program_subject_identities WHERE program_id=? AND subject_id=? LIMIT 1',[$programId,$subjectId])->fetchColumn())throw new DomainException('This subject already has an exact program identity. Open its existing Manage Subject record.');
        $academicChanged=!$identity||$identity['subject_code']!==$code||$identity['subject_title']!==$title
            ||(float)$identity['academic_units']!==(float)$units||(float)$identity['lecture_hours']!==(float)$lecture||(float)$identity['laboratory_hours']!==(float)$laboratory;
        $hasHistory=$identity&&(query('SELECT 1 FROM petition_groups WHERE program_subject_identity_id=? LIMIT 1',[$identityId])->fetchColumn()
            ||query('SELECT 1 FROM petitions WHERE program_subject_identity_id=? LIMIT 1',[$identityId])->fetchColumn()
            ||query('SELECT 1 FROM student_subject_records WHERE program_subject_identity_id=? LIMIT 1',[$identityId])->fetchColumn());
        $forkRequested=($values['create_new_identity']??'')==='1';
        if($identity&&$academicChanged&&$hasHistory&&!$forkRequested)throw new DomainException('This identity has historical petition or academic records. Select Create a new exact identity to preserve them.');
        if($forkRequested&&(!$identity||!$academicChanged||!$hasHistory))throw new DomainException('A new identity is only available for an academic change to a subject with historical records.');
        if($forkRequested&&$semesterId>0)throw new DomainException('Clear the semester before creating a new exact identity; configure its offering after saving.');
        if($academicChanged){
            $identityKeyChanged=!$identity
                ||subject_identity_normalize_code($identity['subject_code'])!==subject_identity_normalize_code($code)
                ||subject_identity_normalize_title($identity['subject_title'])!==subject_identity_normalize_title($title)
                ||(float)$identity['academic_units']!==(float)$units;
            $siblings=query('SELECT subject_code,subject_title,academic_units,lecture_hours,laboratory_hours FROM program_subject_identities WHERE program_id=? AND program_subject_identity_id<>?',[$programId,$identityId])->fetchAll();
            foreach($siblings as $sibling)if(subject_identity_normalize_code($sibling['subject_code'])===subject_identity_normalize_code($code)
                &&subject_identity_normalize_title($sibling['subject_title'])===subject_identity_normalize_title($title)
                &&(float)$sibling['academic_units']===(float)$units
                &&($identityKeyChanged||((float)$sibling['lecture_hours']===(float)$lecture&&(float)$sibling['laboratory_hours']===(float)$laboratory)))throw new DomainException('This exact program subject identity already exists.');
        }
        subject_identity_reserve($programId,$code,$title,(float)$units,$subjectId);
        if(!$identity||$forkRequested){
            query("INSERT INTO program_subject_identities(program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status,source_reference) VALUES(?,?,?,?,?,?,?,'UNVERIFIED',NULL)",[$programId,$subjectId,$code,$title,$units,$lecture,$laboratory]);
            $identityId=(int)$pdo->lastInsertId();
            query("INSERT INTO program_subject_identity_prerequisite_reviews(program_subject_identity_id,review_status,source_reference) VALUES(?,'UNVERIFIED','Awaiting authorized academic review')",[$identityId]);
        }elseif($academicChanged){
            // Preserve the historical source reference; changed academic values require a fresh authorized review.
            query("UPDATE program_subject_identities SET subject_code=?,subject_title=?,academic_units=?,lecture_hours=?,laboratory_hours=?,identity_review_status='UNVERIFIED',reviewed_by=NULL,reviewed_at=NULL WHERE program_subject_identity_id=?",[$code,$title,$units,$lecture,$laboratory,$identityId]);
        }
        // The catalog master is shared by exact identities. Only synchronize its academic
        // values when it represented this exact identity and has no other exact identity.
        $masterMatches=$identity&&$master['subject_code']===$identity['subject_code']&&$master['subject_name']===$identity['subject_title']&&(float)$master['units']===(float)$identity['academic_units'];
        $soleIdentity=(int)query('SELECT COUNT(*) FROM program_subject_identities WHERE subject_id=?',[$subjectId])->fetchColumn()===1;
        $singleProgram=(int)query('SELECT COUNT(*) FROM subject_programs WHERE subject_id=?',[$subjectId])->fetchColumn()===1;
        $masterHasHistory=query('SELECT 1 FROM petition_groups WHERE subject_id=? LIMIT 1',[$subjectId])->fetchColumn()
            ||query('SELECT 1 FROM subject_offerings WHERE subject_id=? LIMIT 1',[$subjectId])->fetchColumn();
        if($academicChanged&&!$forkRequested&&$masterMatches&&$soleIdentity&&$singleProgram&&!$masterHasHistory)query('UPDATE subjects SET subject_code=?,subject_name=?,units=? WHERE subject_id=?',[$code,$title,$units,$subjectId]);
        if((int)$master['is_active']!==(int)$active)query('UPDATE subjects SET is_active=? WHERE subject_id=?',[(int)$active,$subjectId]);
        if($semesterId>0){
            $offering=query('SELECT * FROM program_subject_identity_offerings WHERE program_subject_identity_id=? AND semester_id=? FOR UPDATE',[$identityId,$semesterId])->fetch();
            if($offering&&$year!==''&&(int)$offering['year_level']!==(int)$year&&query('SELECT 1 FROM petition_groups WHERE program_subject_identity_id=? AND semester_id=? LIMIT 1',[$identityId,$semesterId])->fetchColumn())throw new DomainException('This offering has a petition group. Its year level cannot be changed in place.');
            $programCode=query('SELECT program_code FROM programs WHERE program_id=?',[$programId])->fetchColumn();
            if($programCode==='BSIT'&&bsit_subject_prerequisite_configuration_excluded($code,$title))throw new DomainException('This BSIT subject is excluded from petition offering configuration.');
            query('INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,year_level,accepts_petitions,is_regular_offered,min_petitioners) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE year_level=VALUES(year_level),accepts_petitions=VALUES(accepts_petitions),is_regular_offered=VALUES(is_regular_offered),min_petitioners=VALUES(min_petitioners)',[$identityId,$semesterId,(int)$year,(int)$accepts,(int)$regular,$minimum]);
        }
        audit('program_subject_details_saved',(int)$actor['user_id'],$identityId,json_encode(['program_id'=>$programId,'subject_id'=>$subjectId,'created'=>!$identity||$forkRequested,'forked_from'=>$forkRequested?(int)$identity['program_subject_identity_id']:null,'academic_changed'=>$academicChanged,'before'=>$identity,'after'=>['subject_code'=>$code,'subject_title'=>$title,'academic_units'=>$units,'lecture_hours'=>$lecture,'laboratory_hours'=>$laboratory,'subject_status'=>$active,'semester_id'=>$semesterId,'year_level'=>$year]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $pdo->commit();return $identityId;
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();if($error instanceof PDOException&&subject_identity_duplicate_error($error))throw new DomainException('This subject already exists.');throw $error;}
}

function save_program_subject_identity_details(int $programId,int $identityId,string $code,string $title,string $sourceReference,bool $confirmed): void {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only a Super Admin can edit subject information.');
    $code=trim($code);$title=trim($title);
    if($code===''||mb_strlen($code)>30||$title===''||mb_strlen($title)>150)throw new DomainException('Enter a valid subject code and description.');
    $sourceReference=trim($sourceReference);
    if(!$confirmed||$sourceReference===''||mb_strlen($sourceReference)>255)throw new DomainException('Confirm the changed subject information against an academic source.');
    $pdo=db();$pdo->beginTransaction();
    try {
        query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE',[$programId])->fetchColumn();
        $identity=query('SELECT subject_code,subject_title FROM program_subject_identities WHERE program_subject_identity_id=? AND program_id=? FOR UPDATE',[$identityId,$programId])->fetch();
        if(!$identity)throw new DomainException('Subject identity not found in this program.');
        if($identity['subject_code']!==$code||$identity['subject_title']!==$title){
            if(query('SELECT 1 FROM petition_groups WHERE program_subject_identity_id=? LIMIT 1',[$identityId])->fetchColumn()
                ||query('SELECT 1 FROM petitions WHERE program_subject_identity_id=? LIMIT 1',[$identityId])->fetchColumn()
                ||query('SELECT 1 FROM student_subject_records WHERE program_subject_identity_id=? LIMIT 1',[$identityId])->fetchColumn())
                throw new DomainException('This identity has historical petition or academic records. Create a new exact identity for a changed code or description.');
            $reviewer=profile($actor);
            $subject=query('SELECT subject_id,academic_units FROM program_subject_identities WHERE program_subject_identity_id=? AND program_id=?',[$identityId,$programId])->fetch();
            subject_identity_reserve($programId,$code,$title,(float)$subject['academic_units'],(int)$subject['subject_id']);
            query('UPDATE program_subject_identities SET subject_code=?,subject_title=?,identity_review_status=\'VERIFIED\',source_reference=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE program_subject_identity_id=?',[$code,$title,$sourceReference,(int)$reviewer['employee_id'],$identityId]);
            audit('program_subject_identity_details_changed',(int)$actor['user_id'],$identityId,json_encode(['program_id'=>$programId,'before'=>$identity,'after'=>['subject_code'=>$code,'subject_title'=>$title]],JSON_THROW_ON_ERROR));
        }
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}

function save_program_subject_identity_offering(int $programId,int $identityId,int $semesterId,bool $acceptsPetitions,bool $regularOffered,int $minimum,?int $yearLevel=null): void {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only an authorized Super Admin can manage petition offerings.');
    if(!standalone_program_subject_identity_schema_ready())throw new DomainException('Apply the standalone subject identity migration first.');
    if($minimum<1||$minimum>10000)throw new DomainException('Minimum petitioner count must be a positive whole number.');
    if($yearLevel!==null&&($yearLevel<1||$yearLevel>4))throw new DomainException('Select a year level from First through Fourth Year.');
    if($acceptsPetitions&&$regularOffered)throw new DomainException('A regular offering cannot also accept petition enrollment.');
    $identity=query('SELECT i.subject_id,i.subject_code,i.subject_title,p.program_code FROM program_subject_identities i JOIN programs p ON p.program_id=i.program_id WHERE i.program_id=? AND i.program_subject_identity_id=?',[$programId,$identityId])->fetch();
    if(!$identity||!query('SELECT 1 FROM semesters WHERE semester_id=?',[$semesterId])->fetchColumn())throw new DomainException('Select an exact program identity and an existing term.');
    if($identity['program_code']==='BSIT'&&bsit_subject_prerequisite_configuration_excluded((string)$identity['subject_code'],(string)$identity['subject_title']))throw new DomainException('This BSIT subject is excluded from petition offering configuration.');
    $pdo=db();$pdo->beginTransaction();
    try {
        // Use the same program lock as final petition submission before changing an offering.
        query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE',[$programId])->fetchColumn();
        $hasYear=petition_offering_year_level_supported();
        $existing=$hasYear?query('SELECT year_level FROM program_subject_identity_offerings WHERE program_subject_identity_id=? AND semester_id=? FOR UPDATE',[$identityId,$semesterId])->fetch():null;
        if($hasYear&&$existing&&$yearLevel!==null&&(int)$existing['year_level']!==$yearLevel
            &&query('SELECT 1 FROM petition_groups WHERE program_subject_identity_id=? AND semester_id=? LIMIT 1',[$identityId,$semesterId])->fetchColumn())
            throw new DomainException('This offering has a petition group. Create a new offering for a changed year level to preserve its history.');
        if($hasYear){
            if($yearLevel===null)throw new DomainException('Select the offering year level.');
            query('INSERT INTO program_subject_identity_offerings (program_subject_identity_id,semester_id,year_level,accepts_petitions,is_regular_offered,min_petitioners) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE year_level=VALUES(year_level),accepts_petitions=VALUES(accepts_petitions),is_regular_offered=VALUES(is_regular_offered),min_petitioners=VALUES(min_petitioners)',[$identityId,$semesterId,$yearLevel,$acceptsPetitions?1:0,$regularOffered?1:0,$minimum]);
        }else query('INSERT INTO program_subject_identity_offerings (program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE accepts_petitions=VALUES(accepts_petitions),is_regular_offered=VALUES(is_regular_offered),min_petitioners=VALUES(min_petitioners)',[$identityId,$semesterId,$acceptsPetitions?1:0,$regularOffered?1:0,$minimum]);
        $saved=query('SELECT accepts_petitions,is_regular_offered,min_petitioners FROM program_subject_identity_offerings WHERE program_subject_identity_id=? AND semester_id=?',[$identityId,$semesterId])->fetch();
        if(!$saved||(int)$saved['accepts_petitions']!==($acceptsPetitions?1:0)||(int)$saved['is_regular_offered']!==($regularOffered?1:0)||(int)$saved['min_petitioners']!==$minimum)throw new RuntimeException('Offering persistence verification failed.');
        audit('program_subject_identity_offering_saved',(int)$actor['user_id'],$identityId,json_encode(['program_id'=>$programId,'semester_id'=>$semesterId,'year_level'=>$yearLevel,'accepts_petitions'=>$acceptsPetitions,'is_regular_offered'=>$regularOffered,'min_petitioners'=>$minimum],JSON_THROW_ON_ERROR));
        $pdo->commit();
    } catch(Throwable $error) {
        if($pdo->inTransaction())$pdo->rollBack();
        throw $error;
    }
}

function save_program_subject_identity_requirement_review(int $programId,int $identityId,int $requirementId,string $applicability,int $prerequisiteIdentityId,string $sourceReference,bool $confirmed): void {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only an authorized Super Admin can review subject-specific requirements.');
    if(!in_array($applicability,['PREREQUISITE','SPECIAL','INFORMATIONAL','NOT_APPLICABLE'],true))throw new DomainException('Choose a supported requirement interpretation.');
    if(!$confirmed)throw new DomainException('Confirm that the interpretation matches its cited academic source.');
    $sourceReference=trim($sourceReference);if($sourceReference===''||mb_strlen($sourceReference)>255)throw new DomainException('Provide an official academic source reference.');
    $target=query('SELECT program_id FROM program_subject_identities WHERE program_subject_identity_id=?',[$identityId])->fetchColumn();
    $requirement=query('SELECT requirement_kind,requirement_text FROM program_subject_identity_requirements WHERE requirement_id=? AND program_subject_identity_id=? FOR UPDATE',[$requirementId,$identityId])->fetch();
    if(!$target||(int)$target!==$programId||!$requirement)throw new DomainException('The selected requirement does not belong to this exact program identity.');
    if(program_subject_prerequisite_identity_is_excluded($programId,(int)query('SELECT subject_id FROM program_subject_identities WHERE program_subject_identity_id=?',[$identityId])->fetchColumn()))throw new DomainException('This BSIT subject is excluded from prerequisite configuration.');
    if($applicability==='PREREQUISITE'){
        if($prerequisiteIdentityId<1||$prerequisiteIdentityId===$identityId)throw new DomainException('Select a different exact prerequisite identity.');
        $config=program_subject_identity_prerequisite_configuration_for_student($identityId);
        $valid=$config['review_status']==='VERIFIED_WITH_PREREQUISITES' && in_array($prerequisiteIdentityId,array_map(static fn(array $pre):int=>(int)$pre['program_subject_identity_id'],$config['prerequisites']),true);
        if(!$valid)throw new DomainException('First verify the exact subject identities and add this prerequisite to the target subject’s verified prerequisite graph.');
    }elseif($applicability==='SPECIAL'){
        if(!preg_match('/fourth[- ]year standing|4th[- ]year standing/i',(string)$requirement['requirement_text']))throw new DomainException('This special requirement has no supported server-side eligibility rule.');
    }elseif($prerequisiteIdentityId!==0)throw new DomainException('A prerequisite identity is only used for a prerequisite interpretation.');
    $reviewer=profile($actor);
    query('UPDATE program_subject_identity_requirements SET review_status=\'VERIFIED\',applicability_status=?,resolved_prerequisite_identity_id=?,review_source_reference=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE requirement_id=? AND program_subject_identity_id=?',
        [$applicability,$applicability==='PREREQUISITE'?$prerequisiteIdentityId:null,$sourceReference,(int)$reviewer['employee_id'],$requirementId,$identityId]);
    audit('program_subject_identity_requirement_reviewed',(int)$actor['user_id'],$requirementId,json_encode(['program_id'=>$programId,'identity_id'=>$identityId,'applicability'=>$applicability,'prerequisite_identity_id'=>$applicability==='PREREQUISITE'?$prerequisiteIdentityId:null,'source_reference'=>$sourceReference],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}

function program_subject_identity_prerequisite_configuration(int $identityId): array {
    if (!standalone_program_subject_identity_schema_ready()) return ['review_id'=>null,'review_status'=>'SCHEMA_REQUIRED','source_reference'=>'','prerequisites'=>[]];
    $review=query('SELECT r.review_id,r.review_status,r.source_reference FROM program_subject_identity_prerequisite_reviews r WHERE r.program_subject_identity_id=?',[$identityId])->fetch();
    if (!$review) return ['review_id'=>null,'review_status'=>'UNVERIFIED','source_reference'=>'','prerequisites'=>[]];
    $rows=query('SELECT i.program_subject_identity_id AS id,i.subject_code,i.subject_title AS subject_name,i.identity_review_status
        FROM program_subject_identity_prerequisite_edges e JOIN program_subject_identities i ON i.program_subject_identity_id=e.prerequisite_identity_id
        WHERE e.review_id=? ORDER BY i.subject_code,i.subject_title,i.program_subject_identity_id',[(int)$review['review_id']])->fetchAll();
    return ['review_id'=>(int)$review['review_id'],'review_status'=>(string)$review['review_status'],
        'source_reference'=>(string)($review['source_reference']??''),'prerequisites'=>$rows];
}

/** Explicit Super Admin configurations are the sole runtime prerequisite source. */
function superadmin_prerequisite_schema_ready(): bool {
    return (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='program_subject_prerequisite_configurations'")->fetchColumn()
        && (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='program_subject_prerequisite_configuration_edges'")->fetchColumn()
        && (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='petitions' AND column_name='prerequisite_configuration_id'")->fetchColumn()
        && (bool)query('SELECT 1 FROM schema_versions WHERE version=33')->fetchColumn();
}

function program_subject_identity_prerequisite_configuration_for_student(int $identityId): array {
    $empty=['configuration_id'=>null,'review_status'=>'UNVERIFIED','source_reference'=>'','prerequisites'=>[],'source'=>'superadmin','mapping_error'=>false];
    if(!superadmin_prerequisite_schema_ready())return $empty;
    $configuration=query('SELECT configuration_id,has_prerequisites,source_reference FROM program_subject_prerequisite_configurations WHERE program_subject_identity_id=? ORDER BY configuration_id DESC LIMIT 1',[$identityId])->fetch();
    if(!$configuration)return $empty;
    $rows=query('SELECT i.program_subject_identity_id,i.subject_code,i.subject_title AS subject_name,i.identity_review_status
        FROM program_subject_prerequisite_configuration_edges e JOIN program_subject_identities i ON i.program_subject_identity_id=e.prerequisite_identity_id
        JOIN program_subject_identities target ON target.program_subject_identity_id=? AND target.program_id=i.program_id
        WHERE e.configuration_id=? ORDER BY i.program_subject_identity_id',[$identityId,(int)$configuration['configuration_id']])->fetchAll();
    $count=(int)query('SELECT COUNT(*) FROM program_subject_prerequisite_configuration_edges WHERE configuration_id=?',[(int)$configuration['configuration_id']])->fetchColumn();
    if(count($rows)!==$count || ((bool)$configuration['has_prerequisites'] !== ($count>0)))return $empty+['invalid'=>true];
    return ['configuration_id'=>(int)$configuration['configuration_id'],'review_status'=>$configuration['has_prerequisites']?'VERIFIED_WITH_PREREQUISITES':'VERIFIED_NO_PREREQUISITES',
        'source_reference'=>(string)($configuration['source_reference']??''),'prerequisites'=>$rows,'source'=>'superadmin','mapping_error'=>false];
}

function save_program_subject_identity_review(int $identityId,string $sourceReference,bool $accuracyConfirmed): void {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only an authorized Super Admin can verify subject identities.');
    if(!standalone_program_subject_identity_schema_ready())throw new DomainException('The standalone subject identity migration must be applied first.');
    if($identityId<1)throw new DomainException('Select an exact program subject identity.');
    if(!$accuracyConfirmed)throw new DomainException('Confirm that the program, code, title, and academic units match the cited academic source.');
    $sourceReference=trim($sourceReference);
    if($sourceReference===''||mb_strlen($sourceReference)>255)throw new DomainException('Provide an official academic source reference (up to 255 characters).');
    $employee=profile($actor);
    $pdo=db();$pdo->beginTransaction();
    try{
        $identity=query('SELECT i.program_id,i.subject_code,i.subject_title,i.academic_units FROM program_subject_identities i JOIN subject_programs sp ON sp.program_id=i.program_id AND sp.subject_id=i.subject_id JOIN subjects s ON s.subject_id=i.subject_id JOIN programs p ON p.program_id=i.program_id WHERE i.program_subject_identity_id=? FOR UPDATE',[$identityId])->fetch();
        if(!$identity)throw new DomainException('The exact subject identity has no valid catalog/program association. Correct that association before verification.');
        if(trim((string)$identity['subject_code'])===''||trim((string)$identity['subject_title'])===''||!preg_match('/^(?:0\.[1-9]|[1-9][0-9]{0,2}(?:\.[0-9])?)$/D',(string)$identity['academic_units']))throw new DomainException('The subject identity has incomplete code, title, or units and cannot be verified.');
        query("UPDATE program_subject_identities SET identity_review_status='VERIFIED',source_reference=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE program_subject_identity_id=?",[$sourceReference,(int)$employee['employee_id'],$identityId]);
        audit('program_subject_identity_verified',(int)$actor['user_id'],$identityId,json_encode(['program_id'=>(int)$identity['program_id'],'subject_code'=>$identity['subject_code'],'source_reference'=>$sourceReference],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}

/** Compatibility arguments are retained for callers; an explicit save is effective immediately. */
function save_program_subject_identity_prerequisites(int $programId,int $targetIdentityId,array $prerequisiteIdentityIds,string $hasPrerequisites,string $sourceReference='',string $reviewMode='configured',bool $accuracyConfirmed=false): void {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only an authorized Super Admin can update subject prerequisites.');
    if(!superadmin_prerequisite_schema_ready())throw new DomainException('Prerequisite configuration is temporarily unavailable. Apply migration 033.');
    if(!in_array($hasPrerequisites,['yes','no'],true))throw new DomainException('Choose whether this subject has prerequisites.');
    if(mb_strlen(trim($sourceReference))>255)throw new DomainException('The reference must be at most 255 characters.');
    $ids=[];
    foreach($prerequisiteIdentityIds as $id){
        $parsed=filter_var($id,FILTER_VALIDATE_INT);
        if(!$parsed||$parsed<1)throw new DomainException('Choose valid exact prerequisite identities.');
        $ids[]=(int)$parsed;
    }
    if(count($ids)!==count(array_unique($ids)))throw new DomainException('A prerequisite identity was selected more than once.');
    if(($hasPrerequisites==='yes')!==($ids!==[]))throw new DomainException('Select at least one prerequisite for Yes, or remove all prerequisites for No.');
    if(in_array($targetIdentityId,$ids,true))throw new DomainException('A subject cannot be its own prerequisite.');
    sort($ids);
    $employee=profile($actor);
    $pdo=db();$pdo->beginTransaction();
    try{
        // Serialize all graph edits in this program, including concurrent cycle checks.
        if(!query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE',[$programId])->fetchColumn())throw new DomainException('Choose an existing academic program.');
        $identity=static fn(int $id)=>query('SELECT i.* FROM program_subject_identities i JOIN subject_programs sp ON sp.program_id=i.program_id AND sp.subject_id=i.subject_id WHERE i.program_id=? AND i.program_subject_identity_id=?',[$programId,$id])->fetch();
        $target=$identity($targetIdentityId);
        if(!$target)throw new DomainException('The selected exact identity is not associated with this academic program.');
        $prerequisites=[];
        foreach($ids as $id){$pre=$identity($id);if(!$pre)throw new DomainException('Choose prerequisite identities from the same academic program.');$prerequisites[]=$pre;}
        $edges=query('SELECT c.program_subject_identity_id AS target,e.prerequisite_identity_id AS prereq
            FROM program_subject_prerequisite_configurations c JOIN program_subject_prerequisite_configuration_edges e ON e.configuration_id=c.configuration_id
            JOIN program_subject_identities i ON i.program_subject_identity_id=c.program_subject_identity_id AND i.program_id=?
            WHERE c.configuration_id=(SELECT MAX(v.configuration_id) FROM program_subject_prerequisite_configurations v WHERE v.program_subject_identity_id=c.program_subject_identity_id)
            AND c.program_subject_identity_id<>?',[$programId,$targetIdentityId])->fetchAll();
        $graph=[];foreach($edges as $edge)$graph[(int)$edge['target']][]=(int)$edge['prereq'];
        foreach($ids as $id){
            $stack=[$id];$seen=[];
            while($stack){$node=array_pop($stack);if($node===$targetIdentityId)throw new DomainException('This selection would create a circular prerequisite relationship.');if(isset($seen[$node]))continue;$seen[$node]=true;foreach($graph[$node]??[] as $next)$stack[]=$next;}
        }
        $snapshot=static fn(array $row):array=>array_intersect_key($row,array_flip(['program_subject_identity_id','program_id','subject_id','subject_code','subject_title','academic_units','lecture_hours','laboratory_hours']));
        query('INSERT INTO program_subject_prerequisite_configurations(program_subject_identity_id,configured_by,has_prerequisites,source_reference,identity_snapshot) VALUES(?,?,?,?,?)',
            [$targetIdentityId,(int)$employee['employee_id'],$ids?1:0,trim($sourceReference)?:null,json_encode(['target'=>$snapshot($target),'prerequisites'=>array_map($snapshot,$prerequisites)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        $configurationId=(int)$pdo->lastInsertId();
        foreach($ids as $id)query('INSERT INTO program_subject_prerequisite_configuration_edges(configuration_id,prerequisite_identity_id) VALUES(?,?)',[$configurationId,$id]);
        audit('program_subject_prerequisites_configured',(int)$actor['user_id'],$targetIdentityId,json_encode(['program_id'=>$programId,'configuration_id'=>$configurationId,'prerequisite_identity_ids'=>$ids,'has_prerequisites'=>$hasPrerequisites],JSON_THROW_ON_ERROR));
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}

function program_subject_prerequisite_configuration(int $programId, int $targetSubjectId): array {
    if (!standalone_subject_prerequisite_schema_ready()) return ['review_id'=>null,'review_status'=>'SCHEMA_REQUIRED','source_reference'=>'','prerequisites'=>[]];
    $review = query('SELECT review_id,review_status,source_reference FROM program_subject_prerequisite_reviews WHERE program_id=? AND target_subject_id=?', [$programId,$targetSubjectId])->fetch();
    if (!$review) return ['review_id'=>null,'review_status'=>'UNVERIFIED','source_reference'=>'','prerequisites'=>[]];
    $reviewId = (int)$review['review_id'];
    $prerequisites = query('SELECT s.subject_id,s.subject_code,s.subject_name
        FROM program_subject_prerequisite_edges e JOIN subjects s ON s.subject_id=e.prerequisite_subject_id
        WHERE e.review_id=? ORDER BY s.subject_code,s.subject_name', [$reviewId])->fetchAll();
    foreach ($prerequisites as &$prerequisite) $prerequisite['id'] = (int)$prerequisite['subject_id'];
    unset($prerequisite);
    return [
        'review_id'=>$reviewId,
        'review_status'=>(string)$review['review_status'],
        'source_reference'=>(string)($review['source_reference'] ?? ''),
        'prerequisites'=>$prerequisites,
    ];
}

/** Return exact catalog-matched legacy prerequisite edges for a program when legacy tables exist. */
function legacy_program_subject_prerequisites_for_program(int $programId): array {
    static $available;
    if ($available === null) {
        $required = ['curriculums','curriculum_subjects','curriculum_subject_definitions','subject_prerequisites'];
        $available = (int)query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN (?,?,?,?)',$required)->fetchColumn() === count($required);
        if($available){
            $core=[
                'curriculums'=>['curriculum_id','program_id'],
                'curriculum_subjects'=>['curriculum_subject_id','curriculum_id','subject_id'],
                'curriculum_subject_definitions'=>['curriculum_subject_id','curriculum_id','subject_code','subject_title','academic_units'],
                'subject_prerequisites'=>['curriculum_id','target_curriculum_subject_id','prerequisite_curriculum_subject_id'],
                'subjects'=>['subject_id','subject_code','subject_name','units'],
            ];
            foreach($core as $table=>$columns){
                $found=(int)query('SELECT COUNT(DISTINCT column_name) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name IN ('.implode(',',array_fill(0,count($columns),'?')).')',array_merge([$table],$columns))->fetchColumn();
                if($found!==count($columns)){$available=false;break;}
            }
        }
    }
    if (!$available) return [];
    $hasReviewStatus=(bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn();
    $hasSourceReference=(bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_source_reference'")->fetchColumn();
    $reviewStatus=$hasReviewStatus?'target_curriculum_subject.prerequisite_verification_status':"'UNVERIFIED'";
    $sourceReference=$hasSourceReference?'target_curriculum_subject.prerequisite_source_reference':'NULL';
    return query("SELECT DISTINCT target_curriculum_subject.subject_id AS target_subject_id,
            prerequisite_definition.subject_code,
            prerequisite_definition.subject_title AS subject_name,
            {$reviewStatus} AS review_status,
            {$sourceReference} AS source_reference
        FROM curriculums c
        JOIN curriculum_subjects target_curriculum_subject ON target_curriculum_subject.curriculum_id=c.curriculum_id
        JOIN curriculum_subject_definitions target_definition ON target_definition.curriculum_id=c.curriculum_id AND target_definition.curriculum_subject_id=target_curriculum_subject.curriculum_subject_id
        JOIN subjects target_subject ON target_subject.subject_id=target_curriculum_subject.subject_id
        JOIN subject_prerequisites edge ON edge.curriculum_id=c.curriculum_id AND edge.target_curriculum_subject_id=target_curriculum_subject.curriculum_subject_id
        JOIN curriculum_subjects prerequisite_curriculum_subject ON prerequisite_curriculum_subject.curriculum_id=c.curriculum_id AND prerequisite_curriculum_subject.curriculum_subject_id=edge.prerequisite_curriculum_subject_id
        JOIN curriculum_subject_definitions prerequisite_definition ON prerequisite_definition.curriculum_id=c.curriculum_id AND prerequisite_definition.curriculum_subject_id=prerequisite_curriculum_subject.curriculum_subject_id
        WHERE c.program_id=?
          AND target_subject.subject_code=target_definition.subject_code
          AND target_subject.subject_name=target_definition.subject_title
          AND target_subject.units=target_definition.academic_units
        ORDER BY target_curriculum_subject.subject_id,prerequisite_definition.subject_code,prerequisite_definition.subject_title",[$programId])->fetchAll();
}

/** Save an existing global program-subject relationship, without creating a catalog subject. */
function save_program_subject_prerequisite_management(
    int $programId,
    int $targetSubjectId,
    array $prerequisiteSubjectIds,
    string $hasPrerequisites,
    string $sourceReference,
    string $reviewMode,
    bool $academicAccuracyConfirmed
): void {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only an authorized Super Admin can update subject prerequisites.');
    $resolve=static function(int $subjectId) use($programId):int {
        $rows=query('SELECT i.program_subject_identity_id FROM program_subject_identities i JOIN subject_programs sp ON sp.subject_id=i.subject_id AND sp.program_id=i.program_id WHERE i.program_id=? AND i.subject_id=?',[$programId,$subjectId])->fetchAll(PDO::FETCH_COLUMN);
        if(count($rows)!==1)throw new DomainException('Select the exact subject identity; this catalog subject has no unique program identity.');
        return (int)$rows[0];
    };
    save_program_subject_identity_prerequisites($programId,$resolve($targetSubjectId),array_map(static fn($id):int=>$resolve((int)$id),$prerequisiteSubjectIds),$hasPrerequisites,$sourceReference);
}

function save_curriculum_subject_prerequisite_proposal(int $programId,int $curriculumId,int $targetCsId,array $prerequisiteCsIds,string $hasPrerequisites,string $sourceReference): void {
    $actor=current_user();
    if(!$actor||($actor['role']??'')!=='superadmin')throw new DomainException('Only an authorized Super Admin can update subject prerequisites.');
    if($programId<1||$curriculumId<1||$targetCsId<1)throw new DomainException('Select a valid subject.');
    if(!in_array($hasPrerequisites,['yes','no'],true))throw new DomainException('Choose whether this subject has prerequisites.');
    $sourceReference=trim($sourceReference);
    if($sourceReference===''||mb_strlen($sourceReference)>255)throw new DomainException('Provide an official or review source reference (up to 255 characters).');
    $curriculum=query('SELECT program_id FROM curriculums WHERE curriculum_id=?',[$curriculumId])->fetchColumn();
    if($curriculum===false||(int)$curriculum!==$programId)throw new DomainException('The selected curriculum identity is not part of this academic program.');
    if(curriculum_subject_prerequisite_identity_is_excluded($programId,$curriculumId,$targetCsId))throw new DomainException('This BSIT subject is excluded from the current configuration.');
    $state=query('SELECT prerequisite_verification_status FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id=?',[$curriculumId,$targetCsId])->fetchColumn();
    if($state===false)throw new DomainException('The selected curriculum subject does not exist.');
    if(in_array((string)$state,['VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES'],true))throw new DomainException('This subject already has a verified configuration. Use the verified action to make a reviewed change.');
    $ids=array_map('intval',$prerequisiteCsIds);
    if(count($ids)!==count(array_unique($ids)))throw new DomainException('A prerequisite subject was selected more than once.');
    $ids=array_values($ids);
    if($hasPrerequisites==='yes'&&!$ids)throw new DomainException('Select at least one prerequisite subject.');
    if($hasPrerequisites==='no'&&$ids)throw new DomainException('Remove selected prerequisites before recording a proposal with no listed prerequisites.');
    if(in_array($targetCsId,$ids,true))throw new DomainException('A subject cannot be its own prerequisite.');
    foreach($ids as $id){
        $owner=query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=?',[$id])->fetchColumn();
        if($owner===false||(int)$owner!==$curriculumId)throw new DomainException('Choose prerequisites from this exact curriculum identity set.');
        if(curriculum_subject_prerequisite_identity_is_excluded($programId,$curriculumId,$id))throw new DomainException('The selected prerequisite is excluded from the current BSIT configuration.');
    }
    $existing=query('SELECT target_curriculum_subject_id AS target,prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id<>?',[$curriculumId,$targetCsId])->fetchAll();
    if(has_circular_prerequisite($curriculumId,$targetCsId,$ids,array_map(static fn(array $edge):array=>['target'=>(int)$edge['target'],'prereq'=>(int)$edge['prereq']],$existing)))throw new DomainException('This selection would create a circular prerequisite relationship.');
    $pdo=db();$pdo->beginTransaction();
    try{
        query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?',[$curriculumId,$targetCsId]);
        foreach($ids as $id)query('INSERT INTO subject_prerequisites (curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES (?,?,?)',[$curriculumId,$targetCsId,$id]);
        query("UPDATE curriculum_subjects SET prerequisite_source_reference=? WHERE curriculum_id=? AND curriculum_subject_id=? AND prerequisite_verification_status='UNVERIFIED'",[$sourceReference,$curriculumId,$targetCsId]);
        audit('curriculum_subject_prerequisite_proposal_saved',(int)$actor['user_id'],$targetCsId,json_encode(['program_id'=>$programId,'curriculum_id'=>$curriculumId,'prerequisite_curriculum_subject_ids'=>$ids,'source_reference'=>$sourceReference,'status'=>'UNVERIFIED'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
