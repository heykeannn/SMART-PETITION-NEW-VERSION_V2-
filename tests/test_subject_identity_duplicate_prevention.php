<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/subject_identity.php';
function subject_claim_assert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
$pdo=db();
$programId=(int)query('SELECT program_id FROM programs WHERE program_code<>\'\' ORDER BY program_id LIMIT 1')->fetchColumn();
$departmentId=(int)query('SELECT department_id FROM programs WHERE program_id=?',[$programId])->fetchColumn();
$code='SYN DEDUP '.strtoupper(bin2hex(random_bytes(3)));$title='Synthetic Duplicate Prevention';
$insert=query('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES(?,?,3,?,1)',[$code,$title,$departmentId]);
$first=(int)$pdo->lastInsertId();
$insert=query('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES(?,?,3,?,1)',[str_replace(' ','-',$code),$title,$departmentId]);
$second=(int)$pdo->lastInsertId();
try{
    subject_identity_reserve($programId,$code,$title,3.0,$first);
    $rejected=false;
    try{subject_identity_reserve($programId,str_replace(' ','-',$code),$title,3.0,$second);}catch(DomainException $error){$rejected=$error->getMessage()==='This subject already exists.';}
    subject_claim_assert($rejected,'Equivalent code formatting cannot reserve a second master record and returns the clear validation message.');
    query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,?)',[$first,$programId]);
    $rawRejected=false;try{query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,?)',[$second,$programId]);}catch(PDOException $error){$rawRejected=str_contains($error->getMessage(),'This subject already exists.');}
    subject_claim_assert($rawRejected,'Database trigger blocks a duplicate program mapping with the same clear validation message.');
    query('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES(?,?,3,?,1)',['EDIT-'.strtoupper(bin2hex(random_bytes(3))),'Synthetic Editable Subject',$departmentId]);$editable=(int)$pdo->lastInsertId();
    query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,?)',[$editable,$programId]);
    $editRejected=false;try{query('UPDATE subjects SET subject_code=?,subject_name=?,units=3 WHERE subject_id=?',[$code,$title,$editable]);}catch(PDOException $error){$editRejected=str_contains($error->getMessage(),'This subject already exists.');}
    subject_claim_assert($editRejected,'Database trigger rejects an edit that would introduce an equivalent program subject.');
    subject_claim_assert(subject_identity_find($programId,str_replace(' ','-',$code),$title,3.0)===$first,'Import lookup resolves equivalent formatting to the canonical existing subject.');

    $thirdProgram=(int)query('SELECT program_id FROM programs WHERE program_id<>? ORDER BY program_id LIMIT 1',[$programId])->fetchColumn();
    if($thirdProgram){
        query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,?)',[$second,$thirdProgram]);
        subject_claim_assert((int)query('SELECT COUNT(*) FROM subject_identity_registry WHERE program_id=? AND normalized_code=? AND normalized_title=? AND academic_units=3.0',[$thirdProgram,subject_identity_normalize_code($code),subject_identity_normalize_title($title)])->fetchColumn()===1,'The same canonical identity can exist in a separate program scope.');
    }

    $raceCode='SYN-RACE-'.strtoupper(bin2hex(random_bytes(4)));$raceTitle='Concurrent Synthetic Subject';
    query('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES(?,?,3,?,1)',[$raceCode,$raceTitle,$departmentId]);$raceA=(int)$pdo->lastInsertId();
    query('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES(?,?,3,?,1)',[str_replace('-',' ',$raceCode),$raceTitle,$departmentId]);$raceB=(int)$pdo->lastInsertId();
    // The two independent connections race for the same scoped UNIQUE key.
    $racePrefix="\$programId=".$programId.";\$subjectId=";
    $child="require ".var_export(dirname(__DIR__).'/app/bootstrap.php',true)."; require ".var_export(dirname(__DIR__).'/app/subject_identity.php',true)."; ".$racePrefix;
    $makeChild=static function(int $subjectId)use($child,$programId){$code=$child.$subjectId."; try{query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,?)',[\$subjectId,\$programId]);echo 'CREATED';}catch(Throwable \$e){echo 'REJECTED';}";$pipes=[];$process=proc_open([PHP_BINARY,'-r',$code],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,null);if(!is_resource($process))throw new RuntimeException('Unable to start concurrency fixture.');fclose($pipes[0]);return [$process,$pipes];};
    [$p1,$io1]=$makeChild($raceA);[$p2,$io2]=$makeChild($raceB);
    $out1=stream_get_contents($io1[1]);$out2=stream_get_contents($io2[1]);fclose($io1[1]);fclose($io1[2]);fclose($io2[1]);fclose($io2[2]);$s1=proc_close($p1);$s2=proc_close($p2);
    $outcomes=[$out1,$out2];sort($outcomes);
    subject_claim_assert($s1===0&&$s2===0&&$outcomes===['CREATED','REJECTED'],'Concurrent database mapping requests result in exactly one canonical subject claim; observed '.json_encode(['status'=>[$s1,$s2],'outcomes'=>$outcomes]).'.');
    query('DELETE FROM subject_identity_registry WHERE program_id=? AND normalized_code=? AND normalized_title=? AND academic_units=3.0',[$programId,subject_identity_normalize_code($code),subject_identity_normalize_title($title)]);
    query('DELETE FROM subject_identity_registry WHERE program_id=? AND normalized_code=? AND normalized_title=? AND academic_units=3.0',[$programId,subject_identity_normalize_code($raceCode),subject_identity_normalize_title($raceTitle)]);
    if($thirdProgram){query('DELETE FROM subject_identity_registry WHERE program_id=? AND normalized_code=? AND normalized_title=? AND academic_units=3.0',[$thirdProgram,subject_identity_normalize_code($code),subject_identity_normalize_title($title)]);query('DELETE FROM subject_programs WHERE subject_id=? AND program_id=?',[$second,$thirdProgram]);}
    query('DELETE FROM subject_identity_registry WHERE program_id=? AND canonical_subject_id=?',[$programId,$editable]);
    query('DELETE FROM subject_programs WHERE subject_id IN (?,?,?,?,?)',[$first,$second,$raceA,$raceB,$editable]);
    query('DELETE FROM subjects WHERE subject_id IN (?,?,?,?,?)',[$first,$second,$raceA,$raceB,$editable]);
    echo "PASS: scoped duplicate rejection, formatting normalization, import reuse, guarded editing, clear validation, and concurrent uniqueness.\n";
}catch(Throwable $error){
    if($pdo->inTransaction())$pdo->rollBack();
    throw $error;
}
