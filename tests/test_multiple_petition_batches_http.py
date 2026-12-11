"""Focused authenticated batch/concurrency tests; prepared synthetic database only."""
import json
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from threading import Barrier

import requests
import test_prerequisite_workflow_http as f


def main():
    assert f.sql('SELECT DATABASE()') == 'evsu_prereq_browser_20261203'
    task = Path(Path('/tmp/evsu-multiple-batches-path').read_text().strip())
    assert task.name.startswith('evsu-multiple-batches-')
    accounts = json.loads((task / 'accounts.json').read_text())
    url = f.BASE + '/superadmin/subject_prerequisite_management.php'
    endpoint = f.BASE + '/student/student_apply.php'
    if (task / 'http-progress.json').exists() and (task / 'admin-cookies.json').exists():
        session = requests.Session()
        for cookie in json.loads((task / 'admin-cookies.json').read_text()):
            session.cookies.set(cookie['name'], cookie['value'], domain=cookie['domain'], path=cookie['path'])
        admins = [session]
    else:
        admins = [f.login('superadmin') for _ in range(4)]

    def post_batch(session, action='create_petition_batch', group=0):
        page = session.get(url)
        return session.post(url, allow_redirects=False, data={
            'csrf': f.csrf(page.text), 'action': action, 'program_id': 1,
            'program_subject_identity_id': 22, 'semester_id': 7, 'group_id': group})

    progress_path = task / 'http-progress.json'
    progress = json.loads(progress_path.read_text()) if progress_path.exists() else None
    if progress:
        batch, ids = progress['batch'], progress['petitions']
        f.checks[:] = progress['checks']
    else:
        before = f.sql('SELECT COUNT(*) FROM petition_groups WHERE program_subject_identity_id=22 AND semester_id=7')
        f.sql("DELIMITER //\nCREATE TRIGGER synthetic_batch_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN "
              "IF NEW.action='petition_batch_created' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic batch failure'; END IF; END//\nDELIMITER ;")
        try:
            response = post_batch(admins[0])
            f.check(response.status_code == 200 and 'notice-error' in response.text and 'notice-success' not in response.text,
                    'Batch audit failure displays error without false success')
            f.check(f.sql('SELECT COUNT(*) FROM petition_groups WHERE program_subject_identity_id=22 AND semester_id=7') == before,
                    'Batch creation and audit roll back together')
        finally:
            f.sql('DROP TRIGGER synthetic_batch_audit_failure')
        with ThreadPoolExecutor(max_workers=4) as pool:
            responses = list(pool.map(post_batch, admins))
        f.check([response.status_code for response in responses].count(303) == 1,
                'Four concurrent Super Admin requests create exactly one batch')
        f.check(sum('An open petition batch already exists' in response.text for response in responses) == 3,
                'Concurrent duplicate creations return explicit existing-batch errors')
        batch = int(f.sql("SELECT group_id FROM petition_groups WHERE program_subject_identity_id=22 AND semester_id=7 AND status='pending'"))
        f.check(f.sql(f'SELECT min_petitioners FROM petition_groups WHERE group_id={batch}') == '1',
                'New batch preserves the saved offering minimum')
        f.check('Only an open batch' in post_batch(admins[0], 'cancel_empty_petition_batch', 23).text,
                'Forged empty-cancellation request cannot modify approved historical batch')
    barrier = Barrier(2)

    def student_session(account):
        session = requests.Session()
        page = session.get(f.BASE + '/student/student_login.php')
        response = session.post(f.BASE + '/student/student_login.php', data={
            'csrf': f.csrf(page.text), 'student_number': account['student_number'], 'password': account['password']})
        assert 'student_dashboard.php' in response.url
        return session

    def context(session, action):
        return {'csrf': f.csrf(session.get(endpoint).text), 'form_action': action,
                'subject': 22, 'curriculum_subject_id': 22, 'semester': 7, 'academic_year': '2023-2024'}

    def upload(session, data, names):
        content = (task / 'combined.pdf').read_bytes()
        # Each evidence field independently carries the same genuine academic records.
        parts = [(name, ('combined.pdf', content, 'application/pdf')) for name in names]
        response = session.post(endpoint, headers={'X-Requested-With': 'XMLHttpRequest'}, data=data, files=parts, timeout=180)
        return response, response.json()

    def submit(account):
        session = student_session(account)
        _, target = upload(session, context(session, 'check_grade_record'), ['grade_record'])
        assert target['eligible'] and target['record']['grade'] == '5.0'
        data = context(session, 'check_prerequisite_record')
        data['prerequisite_curriculum_subject_id'] = 33
        _, prerequisite = upload(session, data, ['prerequisite_proof'])
        assert prerequisite['record']['grade'] == '2.8' and prerequisite['can_submit']
        data = context(session, 'submit_petition')
        data['prerequisite_receipts[33]'] = prerequisite['receipt']
        barrier.wait(timeout=180)
        response, saved = upload(session, data, ['grade_record', 'prerequisite_proofs[33]'])
        return session, data, response, saved

    if not progress:
        with ThreadPoolExecutor(max_workers=2) as pool:
            submissions = list(pool.map(submit, accounts[:2]))
        f.check(all(response.status_code == 200 and saved.get('ok') for _, _, response, saved in submissions),
                'Two concurrent eligible students submit target 5.0 and prerequisite 2.8')
        ids = [int(saved['petition_id']) for _, _, _, saved in submissions]
        f.check(f.sql(f'SELECT COUNT(*) FROM petitions WHERE petition_id IN ({",".join(map(str, ids))}) AND group_id={batch}') == '2',
                'Concurrent student submissions join the single authorized batch')
        f.check(f.sql('SELECT COUNT(*) FROM petition_groups WHERE program_subject_identity_id=22 AND semester_id=7') == str(int(before) + 1),
                'Student submissions never create unintended batches')
        progress_path.write_text(json.dumps({'checks': f.checks, 'batch': batch, 'petitions': ids}, indent=2))
    session = student_session(accounts[0])
    # A successful save consumes OCR receipts; validate again before testing the duplicate guard.
    upload(session, context(session, 'check_grade_record'), ['grade_record'])
    data = context(session, 'submit_petition')
    response, rejected = upload(session, data, ['grade_record', 'prerequisite_proofs[33]'])
    f.check(response.status_code == 422 and 'already have an active petition' in rejected['message'],
            'Duplicate applications remain blocked across batches for the same subject and term')
    f.check('student applications or workflow records' in post_batch(admins[0], 'cancel_empty_petition_batch', batch).text,
            'Empty-batch control cannot cancel a populated batch')
    unauthorized = session.post(url, data={'csrf': context(session, 'submit_petition')['csrf'],
        'action': 'create_petition_batch', 'program_id': 1, 'program_subject_identity_id': 22, 'semester_id': 7})
    f.check(unauthorized.status_code == 403, 'Student cannot create batches')
    f.check(admins[0].post(url, data={'action': 'create_petition_batch'}).status_code == 419,
            'Batch creation requires CSRF protection')
    result = {'checks': f.checks, 'batch': batch, 'petitions': ids}
    (task / 'http-results.json').write_text(json.dumps(result, indent=2) + '\n')
    print(f'{len(f.checks)} focused HTTP/concurrency checks passed.')


if __name__ == '__main__':
    main()
