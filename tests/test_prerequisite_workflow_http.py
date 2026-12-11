"""Synthetic HTTP acceptance checks. Requires the dedicated isolated PHP server/fixture."""
import json, os, re, subprocess
from pathlib import Path
import requests
BASE='http://127.0.0.1:8093'
DB='evsu_prereq_browser_20261203'
ROOT=Path(__file__).resolve().parents[1]
TASK=Path(Path('/tmp/evsu-prerequisite-validation-path').read_text().strip())
FIX=TASK/'fixtures'
checks=[]
def check(ok,name):
    if not ok: raise AssertionError(name)
    checks.append(name);print('PASS: '+name,flush=True)
def csrf(text):return re.search(r'name="csrf" value="([^"]+)"',text).group(1)
def login(role):
    s=requests.Session();student=role.startswith('student')
    path='/student/student_login.php' if student else '/employee/employee_login.php'
    r=s.get(BASE+path);data={'csrf':csrf(r.text),'password':'SyntheticE2E!20261203'}
    data.update({'student_number':'SYNTH-002' if role=='student2' else 'SYNTH-001'} if student else {'user':'synthetic_'+role})
    r=s.post(BASE+path,data=data);check(('student_dashboard.php' if student else ('admin.php' if role=='superadmin' else 'dashboard.php')) in r.url,'Synthetic '+role+' login')
    return s
def ctx(subject=22,action='check_grade_record'):
    r=student.get(BASE+'/student/student_apply.php')
    return {'csrf':csrf(r.text),'subject':str(subject),'curriculum_subject_id':str(subject),'semester':'7','academic_year':'2023-2024','form_action':action}
def upload(data,files,allow_non_json=False):
    handles=[];parts={}
    try:
        for key,name in files.items():
            if evidence_prefix and name.endswith('.pdf'): name=evidence_prefix+name
            f=(FIX/name).open('rb');handles.append(f);parts[key]=(name,f,'application/pdf' if name.endswith('.pdf') else 'image/png')
        r=student.post(BASE+'/student/student_apply.php',headers={'X-Requested-With':'XMLHttpRequest'},data=data,files=parts,timeout=180)
        try:return r,r.json()
        except ValueError:
            if allow_non_json:return r,{}
            raise AssertionError('Non-JSON response: '+str(r.status_code)+' '+r.text[:120])
    finally:
        for f in handles:f.close()
def config(subject,ids):
    page=admin.get(BASE+'/superadmin/subject_prerequisite_management.php')
    data=[('csrf',csrf(page.text)),('program_id','1'),('identity_kind','standalone'),('program_subject_identity_id',str(subject)),('has_prerequisites','yes' if ids else 'no'),('review_action','save_configuration')]+[('prereq_ids[]',str(i)) for i in ids]
    r=admin.post(BASE+'/superadmin/subject_prerequisite_management.php',data=data)
    check(r.status_code==200 and 'Prerequisites saved.' in r.text,'HTTP configuration save '+str(subject)+' '+str(ids))
def sql(query):
    r=subprocess.run(['/opt/lampp/bin/mysql','--socket=/opt/lampp/var/mysql/mysql.sock','-u','root','-N',DB],input=query,text=True,capture_output=True,check=True)
    return r.stdout.strip()
def main():
    global student,admin,evidence_prefix
    student=login('student2');admin=login('superadmin');evidence_prefix='other-'
    # Test database/server identity is verified before creating a failure-injection trigger.
    check(sql('SELECT DATABASE()')==DB,'HTTP fixture database guard')
    config(22,[33,34])
    r=admin.post(BASE+'/superadmin/subject_prerequisite_management.php',data={'review_action':'save_configuration'})
    check(r.status_code==419,'CSRF is enforced')
    r=student.post(BASE+'/superadmin/subject_prerequisite_management.php',data={'csrf':ctx()['csrf'],'review_action':'save_configuration'})
    check(r.status_code==403,'Student cannot modify prerequisites through HTTP')
    r,result=upload(ctx(),{'grade_record':'target-passing.pdf'})
    check(result.get('preliminary',{}).get('state')=='blocked_passing' and not result.get('eligible'),'Passing target blocks failed-subject route')
    r,target=upload(ctx(),{'grade_record':'target.pdf'})
    check(target.get('preliminary',{}).get('state')=='failed_target','5.0 target passes native PDF extraction')
    config(22,[33])
    for name,expected in [('failed.pdf','failed'),('inc.pdf','incomplete')]:
        data=ctx(action='check_prerequisite_record');data['prerequisite_curriculum_subject_id']='33'
        r,result=upload(data,{'prerequisite_proof':name})
        check(result.get('preliminary',{}).get('state')==expected and not result.get('can_submit'),name+' blocks prerequisite screening')
        submit_data=ctx(action='submit_petition');submit_data['prerequisite_receipts[33]']=result['receipt']
        denied,body=upload(submit_data,{'grade_record':'target.pdf','prerequisite_proofs[33]':name})
        check(denied.status_code==422 and 'Recheck the same prerequisite' in body.get('message',''),name+' blocks final server-side submission')
    for name in ['wrong-owner.pdf','wrong-subject.pdf']:
        data=ctx(action='check_prerequisite_record');data['prerequisite_curriculum_subject_id']='33'
        r,result=upload(data,{'prerequisite_proof':name})
        check(r.status_code==422 and not result.get('ok'),name+' is rejected')
    data=ctx(action='check_prerequisite_record');data['prerequisite_curriculum_subject_id']='33'
    r,result=upload(data,{'prerequisite_proof':'unreadable.png'})
    check(result.get('preliminary',{}).get('state')=='unresolved' and not result.get('can_submit'),'Unreadable evidence stays unresolved')
    config(35,[])
    r,result=upload(ctx(35),{'grade_record':'no-prereq.pdf'})
    check(result.get('eligible') and result.get('prerequisite_items')==[],'Explicit no prerequisites needs no uploaders')
    config(35,[36])
    r,result=upload(ctx(35,'submit_petition'),{'grade_record':'no-prereq.pdf'})
    check(r.status_code==422 and 'Upload preliminary passing evidence' in result.get('message',''),'Changed configuration is enforced during submission')
    # Reuse the prerequisite that the Department Head verified in the browser.
    student=login('student');evidence_prefix=''
    r,result=upload(ctx(35),{'grade_record':'no-prereq.pdf'})
    check(sql("SELECT COUNT(*) FROM academic_proofs WHERE verification_status='verified'")=='2','Browser prerequisite records are explicitly verified')
    config(35,[33])
    r,result=upload(ctx(35),{'grade_record':'no-prereq.pdf'})
    check(result.get('prerequisite_items',[{}])[0].get('completion_state')=='passed','Existing passing evidence is reused')
    before=sql('SELECT CONCAT((SELECT COUNT(*) FROM petitions),",",(SELECT COUNT(*) FROM petition_groups),",",(SELECT COUNT(*) FROM academic_proofs),",",(SELECT COUNT(*) FROM petition_documents))')
    files_before={p.name for p in (TASK/'uploads').iterdir()}
    sql("DELIMITER //\nCREATE TRIGGER synthetic_petition_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='petition_submitted' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic transaction failure'; END IF; END//\nDELIMITER ;")
    try:
        r,result=upload(ctx(35,'submit_petition'),{'grade_record':'no-prereq.pdf'},allow_non_json=True)
        check(r.status_code==503,'Injected persistence failure reaches the transaction rollback path')
    finally:sql('DROP TRIGGER synthetic_petition_failure')
    after=sql('SELECT CONCAT((SELECT COUNT(*) FROM petitions),",",(SELECT COUNT(*) FROM petition_groups),",",(SELECT COUNT(*) FROM academic_proofs),",",(SELECT COUNT(*) FROM petition_documents))')
    check(before==after,'Failed submission leaves no petition/group/document/proof records')
    check(files_before=={p.name for p in (TASK/'uploads').iterdir()},'Failed submission leaves no orphan uploads')
    r,result=upload(ctx(35,'submit_petition'),{'grade_record':'no-prereq.pdf'})
    check(result.get('ok') and result.get('petition_id'),'Valid petition persists with reused prerequisite evidence')
    petition=int(result['petition_id']);check(sql(f'SELECT COUNT(*) FROM petition_prerequisite_evidence WHERE petition_id={petition}')=='1','Reused evidence is linked to the new petition')
    check(sql('SELECT COUNT(*) FROM academic_proofs')=='2','Reusing evidence does not duplicate proof records')
    r,result=upload(ctx(35),{'grade_record':'no-prereq.pdf'})
    r,result=upload(ctx(35,'submit_petition'),{'grade_record':'no-prereq.pdf'})
    check(r.status_code==422 and 'already have an active petition' in result.get('message',''),'Duplicate active petitions are prevented')
    r=student.get(BASE+'/department_head/prerequisite_evidence_file.php?proof_id=1')
    check(r.status_code==403,'Student cannot access Department Head evidence endpoint')
    (TASK/'http-results.json').write_text(json.dumps(checks,indent=2))
    print(f'{len(checks)} HTTP checks passed.')

if __name__=='__main__':main()
