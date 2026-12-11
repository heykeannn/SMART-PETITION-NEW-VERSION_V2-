"""Focused HTTP checks against the existing synthetic fixture; never production."""
import json
from pathlib import Path

import test_prerequisite_workflow_http as f


def write_pdf(path, rows):
    lines = ['SYNTHETIC TEST RECORD - NOT AN OFFICIAL ACADEMIC RECORD',
             'EVSU Student Portal', 'Student Name: Other Petitioner',
             'Program: BSIT', '2023-2024 Second Semester'] + rows
    content = ('BT /F1 13 Tf 40 790 Td ' + ' '.join(
        ('0 -36 Td ' if i else '') + '(' + line + ') Tj'
        for i, line in enumerate(lines)) + ' ET').encode()
    objects = [b'<< /Type /Catalog /Pages 2 0 R >>',
               b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
               b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 900 850] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
               b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
               b'<< /Length ' + str(len(content)).encode() + b' >>\nstream\n' + content + b'\nendstream']
    data = b'%PDF-1.4\n'
    offsets = [0]
    for i, obj in enumerate(objects, 1):
        offsets.append(len(data))
        data += str(i).encode() + b' 0 obj\n' + obj + b'\nendobj\n'
    xref = len(data)
    data += b'xref\n0 6\n0000000000 65535 f \n' + b''.join(
        f'{offset:010d} 00000 n \n'.encode() for offset in offsets[1:])
    data += f'trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n'.encode()
    path.write_bytes(data)


def main():
    task = Path(Path('/tmp/evsu-simplified-eligibility-path').read_text().strip())
    assert task.is_dir() and task.name.startswith('evsu-simplified-eligibility-')
    f.check(f.BASE == 'http://127.0.0.1:8093' and f.sql('SELECT DATABASE()') == 'evsu_prereq_browser_20261203',
            'Isolated synthetic HTTP/database guard')
    f.FIX = task
    f.evidence_prefix = ''
    f.student = f.login('student2')
    f.admin = f.login('superadmin')
    base = int(f.sql('SELECT GREATEST((SELECT MAX(subject_id) FROM subjects),(SELECT MAX(program_subject_identity_id) FROM program_subject_identities))')) + 1
    target, pre, none, unknown, variant = range(base, base + 5)
    codes = {identity: f'SYN {2000 + identity}' for identity in [target, pre, none, unknown]}
    titles = {target: 'Synthetic Networking Target', pre: 'Synthetic Networking Prerequisite',
              none: 'Synthetic Simplified No Prerequisites', unknown: 'Synthetic Unconfigured Target'}
    # Fixture records deliberately retain UNVERIFIED, NULL source/reviewer and 0/0 hours.
    for identity in codes:
        code, title = codes[identity], titles[identity]
        f.sql(f"INSERT INTO subjects(subject_id,subject_code,subject_name,units,department_id,is_active) VALUES({identity},'{code}','{title}',3,1,1);"
              f"INSERT INTO subject_programs(subject_id,program_id) VALUES({identity},1);"
              f"INSERT INTO program_subject_identities(program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES({identity},1,{identity},'{code}','{title}',3,0,0,'UNVERIFIED');"
              f"INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES({identity},7,1,0,1)")
    f.config(target, [pre])
    f.config(none, [])
    write_pdf(task / 'combined.pdf', [f'{codes[target]} {titles[target]} 5.0', f'{codes[pre]} {titles[pre]} 2.8'])
    write_pdf(task / 'failed.pdf', [f'{codes[target]} {titles[target]} 5.0', f'{codes[pre]} {titles[pre]} 5.0'])
    write_pdf(task / 'none.pdf', [f'{codes[none]} {titles[none]} 5.0'])
    write_pdf(task / 'unknown.pdf', [f'{codes[unknown]} {titles[unknown]} 5.0'])
    _, target_result = f.upload(f.ctx(target), {'grade_record': 'combined.pdf'})
    f.check(target_result['eligible'] and target_result['record']['grade'] == '5.0',
            'UNVERIFIED target/prerequisite with explicit configuration permit preliminary eligibility')
    f.check(target_result['prerequisite_items'][0]['identity_status'] == 'resolved',
            'Structurally resolved subject is not falsely described as manually verified')
    pre_data = f.ctx(target, 'check_prerequisite_record')
    pre_data['prerequisite_curriculum_subject_id'] = str(pre)
    _, failed = f.upload(pre_data, {'prerequisite_proof': 'failed.pdf'})
    f.check(failed['preliminary']['state'] == 'failed' and not failed['can_submit'], 'Failed prerequisite remains blocked')
    fields = f.ctx(target, 'submit_petition')
    fields[f'prerequisite_receipts[{pre}]'] = failed['receipt']
    r, rejected = f.upload(fields, {'grade_record': 'combined.pdf', f'prerequisite_proofs[{pre}]': 'failed.pdf'})
    f.check(r.status_code == 422 and not rejected['ok'], 'Final server submission rejects a failed prerequisite despite a valid receipt')
    _, passed = f.upload(pre_data, {'prerequisite_proof': 'combined.pdf'})
    f.check(passed['record']['grade'] == '2.8' and passed['preliminary']['state'] == 'passed', 'Same combined evidence independently validates prerequisite grade 2.8')
    fields[f'prerequisite_receipts[{pre}]'] = passed['receipt']
    r, saved = f.upload(fields, {'grade_record': 'combined.pdf', f'prerequisite_proofs[{pre}]': 'combined.pdf'})
    f.check(r.status_code == 200 and saved.get('petition_id'), 'Valid configured UNVERIFIED identities submit successfully without Verify Identity')
    petition = int(saved['petition_id'])
    f.check(f.sql(f"SELECT CONCAT(p.status,',',d.status,',',proof.verification_status,',',r.verification_status) FROM petitions p JOIN petition_documents d USING(petition_id) JOIN petition_prerequisite_evidence pe USING(petition_id) JOIN academic_proofs proof USING(proof_id) JOIN academic_proof_records pr USING(proof_id) JOIN student_subject_records r USING(record_id) WHERE p.petition_id={petition}") == 'pending,pending,pending,pending',
            'Petition, target evidence, prerequisite proof and academic record save pending review')
    _, no_pre = f.upload(f.ctx(none), {'grade_record': 'none.pdf'})
    f.check(no_pre['eligible'] and no_pre['prerequisite_items'] == [], 'Explicit no prerequisites requires only target grade despite UNVERIFIED identity')
    r, saved_none = f.upload(f.ctx(none, 'submit_petition'), {'grade_record': 'none.pdf'})
    f.check(r.status_code == 200 and saved_none.get('petition_id'), 'Explicit no-prerequisite petition saves successfully')
    f.upload(f.ctx(none), {'grade_record': 'none.pdf'})
    r, rejected = f.upload(f.ctx(none, 'submit_petition'), {'grade_record': 'none.pdf'})
    f.check(r.status_code == 422 and 'already have an active petition' in rejected['message'], 'Duplicate petition prevention remains enforced')
    _, no_config = f.upload(f.ctx(unknown), {'grade_record': 'unknown.pdf'})
    f.check(not no_config['eligible'] and 'not been configured' in no_config['message'], 'Unconfigured is not treated as explicitly no prerequisites')
    # Same catalog subject, different exact identity: code-only requests must fail closed.
    f.sql(f"INSERT INTO program_subject_identities(program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES({variant},1,{target},'SYN 207X','Synthetic Exact Variant',3,0,0,'UNVERIFIED');"
          f"INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES({variant},7,1,0,1)")
    ambiguous = f.ctx(target)
    ambiguous.pop('curriculum_subject_id')
    r, result = f.upload(ambiguous, {'grade_record': 'combined.pdf'})
    f.check(r.status_code == 422 and 'More than one' in result['message'], 'Ambiguous subject without an exact identity is rejected')
    missing = f.ctx(target)
    missing['curriculum_subject_id'] = '999999'
    r, result = f.upload(missing, {'grade_record': 'combined.pdf'})
    f.check(r.status_code == 422, 'Missing exact identity is rejected')
    identities = ','.join(map(str, [target, pre, none, unknown, variant]))
    f.check(f.sql(f"SELECT COUNT(*) FROM program_subject_identities WHERE program_subject_identity_id IN ({identities}) AND identity_review_status='UNVERIFIED' AND source_reference IS NULL AND reviewed_by IS NULL AND reviewed_at IS NULL") == '5',
            'No identity verification records or source references fabricated')
    result = {'checks': f.checks, 'target': target, 'prerequisite': pre, 'none': none, 'unknown': unknown,
              'variant': variant, 'petition_id': petition, 'no_prerequisite_petition_id': int(saved_none['petition_id'])}
    (task / 'focused-results.json').write_text(json.dumps(result, indent=2) + '\n')
    print(f'{len(f.checks)} focused HTTP checks passed.')


if __name__ == '__main__':
    main()
