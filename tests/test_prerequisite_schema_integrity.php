<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
if(env('DB_DATABASE')!=='evsu_prereq_browser_20261203')throw new RuntimeException('Use the isolated synthetic database only.');
function integrity_check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo "PASS: $name\n";}
function integrity_reject(string $sql,array $args,string $name):void{
    db()->beginTransaction();$rejected=false;
    try{query($sql,$args);}catch(PDOException $e){if($e->getCode()!=='23000')throw $e;$rejected=true;}finally{db()->rollBack();}
    integrity_check($rejected,$name);
}
integrity_check(query("SELECT IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='petitions' AND column_name='declared_grade'")->fetchColumn()==='YES','Declared grade is nullable');
$fk=(int)query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name IN ('petition_prerequisite_evidence','petition_document_ocr_claims','program_subject_prerequisite_configurations','program_subject_prerequisite_configuration_edges')")->fetchColumn();
integrity_check($fk===9,'All nine new evidence/configuration foreign keys exist');
$indexes=(int)query("SELECT COUNT(DISTINCT table_name,index_name) FROM information_schema.statistics WHERE table_schema=DATABASE() AND ((table_name='program_subject_prerequisite_configurations' AND index_name='idx_prerequisite_configuration_current') OR (table_name='petition_prerequisite_evidence' AND index_name='PRIMARY') OR (table_name='program_subject_prerequisite_configuration_edges' AND index_name='PRIMARY') OR (table_name='petitions' AND index_name='idx_petition_prerequisite_configuration'))")->fetchColumn();
integrity_check($indexes===4,'Current version, proof uniqueness, edge uniqueness and petition history indexes exist');
$p=query('SELECT petition_id,program_subject_identity_id,semester_id,prerequisite_configuration_id FROM petitions WHERE subject_id=22 ORDER BY petition_id LIMIT 1')->fetch();
$proof=(int)query('SELECT proof_id FROM petition_prerequisite_evidence WHERE petition_id=? LIMIT 1',[(int)$p['petition_id']])->fetchColumn();
$pre=(int)query('SELECT program_subject_identity_id FROM petition_prerequisite_evidence WHERE petition_id=? AND proof_id=?',[(int)$p['petition_id'],$proof])->fetchColumn();
$actor=(int)query('SELECT employee_id FROM employees LIMIT 1')->fetchColumn();
integrity_reject('INSERT INTO petition_prerequisite_evidence(petition_id,proof_id,program_subject_identity_id) VALUES(?,?,?)',[999999,$proof,$pre],'Orphan petition evidence is rejected');
integrity_reject('INSERT INTO petition_prerequisite_evidence(petition_id,proof_id,program_subject_identity_id) VALUES(?,?,?)',[(int)$p['petition_id'],$proof,$pre],'Duplicate evidence association is rejected');
integrity_reject('UPDATE petition_prerequisite_evidence SET program_subject_identity_id=NULL,curriculum_subject_id=NULL WHERE petition_id=? AND proof_id=?',[(int)$p['petition_id'],$proof],'Evidence without exactly one identity is rejected');
integrity_reject('INSERT INTO program_subject_prerequisite_configuration_edges(configuration_id,prerequisite_identity_id) VALUES(?,?)',[(int)$p['prerequisite_configuration_id'],$pre],'Duplicate canonical prerequisite edges are rejected');
integrity_reject('INSERT INTO program_subject_prerequisite_configurations(program_subject_identity_id,configured_by,has_prerequisites,identity_snapshot) VALUES(?,?,2,?)',[22,$actor,'{}'],'Invalid explicit prerequisite answer is rejected');
integrity_reject('UPDATE petition_document_ocr_claims SET extracted_json=? WHERE document_id=(SELECT MIN(document_id) FROM petition_documents)',['invalid json'],'Malformed OCR JSON is rejected');
integrity_reject('INSERT INTO petition_groups(reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners) VALUES(?,33,22,7,1)',['SYN-BAD-'.bin2hex(random_bytes(4))],'Mismatched exact identity/catalog subject is rejected');
integrity_reject('INSERT INTO petition_groups(reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners) VALUES(?,22,22,999999,1)',['SYN-BAD-'.bin2hex(random_bytes(4))],'Missing exact offering/term is rejected');
integrity_check((int)query('SELECT COUNT(*) FROM petitions WHERE prerequisite_configuration_id=?',[(int)$p['prerequisite_configuration_id']])->fetchColumn()>=1,'Petition retains its submitted configuration version');
echo "Schema integrity checks passed; all mutations rolled back.\n";
