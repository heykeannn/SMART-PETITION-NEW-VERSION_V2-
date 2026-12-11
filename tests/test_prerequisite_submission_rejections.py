"""Exercise final submission guards independently of browser controls."""
import json
import test_prerequisite_workflow_http as f
f.student=f.login('student2');f.admin=f.login('superadmin');f.evidence_prefix='other-'
f.check(f.sql('SELECT DATABASE()')==f.DB,'Synthetic submission fixture guard')
f.config(22,[33])
_,target=f.upload(f.ctx(),{'grade_record':'target.pdf'})
f.check(target.get('preliminary',{}).get('state')=='failed_target','Target receipt ready for server rejection tests')
for name,state in [('failed.pdf','failed'),('inc.pdf','incomplete')]:
    data=f.ctx(action='check_prerequisite_record');data['prerequisite_curriculum_subject_id']='33'
    _,result=f.upload(data,{'prerequisite_proof':name})
    f.check(result['preliminary']['state']==state,'Preliminary '+state+' prerequisite receipt')
    submit=f.ctx(action='submit_petition');submit['prerequisite_receipts[33]']=result['receipt']
    r,body=f.upload(submit,{'grade_record':'target.pdf','prerequisite_proofs[33]':name})
    f.check(r.status_code==422 and 'Recheck the same prerequisite' in body.get('message',''),'Final submission rejects '+state+' prerequisite even with a valid receipt token')
(f.FIX/'other-tampered-target.pdf').write_bytes((f.FIX/'other-target.pdf').read_bytes()+b'\n% Synthetic file change\n')
r,body=f.upload(f.ctx(action='submit_petition'),{'grade_record':'tampered-target.pdf'})
f.check(r.status_code==422 and 'Check your grade record' in body.get('message',''),'Changed target file hash is rejected')
data=f.ctx(action='check_prerequisite_record');data['prerequisite_curriculum_subject_id']='33'
_,passed=f.upload(data,{'prerequisite_proof':'prereq.pdf'})
f.check(passed.get('can_submit'),'Passing prerequisite receipt prepared')
(f.FIX/'other-tampered-prereq.pdf').write_bytes((f.FIX/'other-prereq.pdf').read_bytes()+b'\n% Synthetic proof change\n')
submit=f.ctx(action='submit_petition');submit['prerequisite_receipts[33]']=passed['receipt']
r,body=f.upload(submit,{'grade_record':'target.pdf','prerequisite_proofs[33]':'tampered-prereq.pdf'})
f.check(r.status_code==422 and 'Recheck the same prerequisite' in body.get('message',''),'Changed prerequisite file hash is rejected')
# A fresh group is needed: the browser's CCNA group is already finally approved.
f.sql("INSERT IGNORE INTO subjects(subject_id,subject_code,subject_name,units,department_id,is_active) VALUES(37,'SYN 104','Synthetic Rollback Fixture',3,1,1); INSERT IGNORE INTO subject_programs(subject_id,program_id) VALUES(37,1); INSERT IGNORE INTO program_subject_identities(program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES(37,1,37,'SYN 104','Synthetic Rollback Fixture',3,3,0,'VERIFIED'); INSERT IGNORE INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES(37,7,1,0,1)")
f.config(37,[33])
bytes_=(f.FIX/'other-target.pdf').read_bytes().replace(b'CCNA 223',b'SYN 104 ').replace(b'Routing and Switching Essentials',b'Synthetic Rollback Fixture'.ljust(len(b'Routing and Switching Essentials')))
(f.FIX/'other-rollback.pdf').write_bytes(bytes_)
_,fresh=f.upload(f.ctx(37),{'grade_record':'rollback.pdf'})
f.check(fresh.get('preliminary',{}).get('state')=='failed_target','Fresh target group prepared for transactional failure test')
pre=f.ctx(37,'check_prerequisite_record');pre['prerequisite_curriculum_subject_id']='33'
_,fresh_pre=f.upload(pre,{'prerequisite_proof':'prereq.pdf'})
f.check(fresh_pre.get('can_submit'),'Fresh passing prerequisite receipt prepared for rollback')
submit=f.ctx(37,'submit_petition');submit['prerequisite_receipts[33]']=fresh_pre['receipt']
before=f.sql('SELECT CONCAT((SELECT COUNT(*) FROM petitions),",",(SELECT COUNT(*) FROM academic_proofs),",",(SELECT COUNT(*) FROM student_subject_records),",",(SELECT COUNT(*) FROM academic_proof_records),",",(SELECT COUNT(*) FROM petition_prerequisite_evidence))')
files_before={p.name for p in (f.TASK/'uploads').iterdir()}
f.sql("DELIMITER //\nCREATE TRIGGER synthetic_petition_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='petition_submitted' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic transaction failure'; END IF; END//\nDELIMITER ;")
try:
    r,_=f.upload(submit,{'grade_record':'rollback.pdf','prerequisite_proofs[33]':'prereq.pdf'},allow_non_json=True)
    f.check(r.status_code==503,'New prerequisite upload reaches injected transaction failure')
finally:f.sql('DROP TRIGGER synthetic_petition_failure')
after=f.sql('SELECT CONCAT((SELECT COUNT(*) FROM petitions),",",(SELECT COUNT(*) FROM academic_proofs),",",(SELECT COUNT(*) FROM student_subject_records),",",(SELECT COUNT(*) FROM academic_proof_records),",",(SELECT COUNT(*) FROM petition_prerequisite_evidence))')
f.check(before==after,'New prerequisite proof, pending record and all links roll back together')
f.check(files_before=={p.name for p in (f.TASK/'uploads').iterdir()},'New target, prerequisite and claim files are removed on rollback')
f.check(f.sql("SELECT COUNT(*) FROM petitions p JOIN students s USING(student_id) WHERE s.student_number='SYNTH-002' AND p.subject_id IN (22,37)")=='0','Rejected submissions leave no petition for the test student')
(f.TASK/'submission-rejection-results.json').write_text(json.dumps(f.checks,indent=2))
print(str(len(f.checks))+' focused final-submission checks passed.')
