"""Focused offering checks against a prepared, isolated synthetic fixture only."""
import json
from pathlib import Path

import requests
import test_prerequisite_workflow_http as f


def main():
    task = Path(Path('/tmp/evsu-offering-fix-path').read_text().strip())
    assert task.name.startswith('evsu-offering-fix-') and f.sql('SELECT DATABASE()') == f.DB
    fixture = json.loads((task / 'fixture.json').read_text())
    identity, subject, term = (fixture[key] for key in ('identity', 'subject', 'term_a'))
    f.FIX, f.evidence_prefix = task, ''
    f.admin = f.login('superadmin')
    f.config(identity, [])
    f.student = requests.Session()
    login = f.student.get(f.BASE + '/student/student_login.php')
    response = f.student.post(f.BASE + '/student/student_login.php', data={
        'csrf': f.csrf(login.text), 'student_number': fixture['student_number'],
        'password': fixture['password']})
    f.check('student_dashboard.php' in response.url, 'Fresh synthetic student authenticated')
    url = f.BASE + '/superadmin/subject_prerequisite_management.php'

    def offering(accepts=1, regular=0, minimum='3'):
        page = f.admin.get(url)
        return f.admin.post(url, data={'csrf': f.csrf(page.text), 'action': 'save_identity_offering',
            'program_id': 1, 'program_subject_identity_id': identity, 'semester_id': term,
            'accepts_petitions': accepts, 'is_regular_offered': regular, 'min_petitioners': minimum})

    def context(action='check_grade_record'):
        page = f.student.get(f.BASE + '/student/student_apply.php')
        return {'csrf': f.csrf(page.text), 'form_action': action, 'subject': subject,
                'curriculum_subject_id': identity, 'semester': term, 'academic_year': '2024-2025'}

    def saved_values():
        return f.sql(f'SELECT CONCAT(accepts_petitions,",",is_regular_offered,",",min_petitioners) '
                     f'FROM program_subject_identity_offerings WHERE program_subject_identity_id={identity} AND semester_id={term}')

    f.check(saved_values() == '1,0,3', 'Database matches browser-rendered term A settings')
    f.check(f.sql(f'SELECT CONCAT(accepts_petitions,",",is_regular_offered,",",min_petitioners) '
                 f'FROM program_subject_identity_offerings WHERE program_subject_identity_id={identity} '
                 f'AND semester_id={fixture["term_b"]}') == '1,0,8', 'Database matches browser-rendered independent term B settings')
    before = saved_values()
    for args in ({'minimum': '3.5'}, {'accepts': 1, 'regular': 1}):
        response = offering(**args)
        f.check('notice-error' in response.text and 'notice-success' not in response.text
                and saved_values() == before, 'Invalid offering rejected without persistence or success: ' + str(args))
    # Inject failure only in the isolated database and only for this offering's audit event.
    f.sql("DELIMITER //\nCREATE TRIGGER synthetic_offering_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN "
          f"IF NEW.action='program_subject_identity_offering_saved' AND NEW.entity_id={identity} "
          "THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic offering audit failure'; END IF; END//\nDELIMITER ;")
    try:
        response = offering(minimum='9')
        f.check('notice-error' in response.text and 'notice-success' not in response.text,
                'Audit failure displays error without false success')
        f.check(saved_values() == before, 'Audit failure rolls back offering upsert')
    finally:
        f.sql('DROP TRIGGER synthetic_offering_audit_failure')
    response, result = f.upload(context(), {'grade_record': 'target.pdf'})
    f.check(response.status_code == 200 and result['eligible'] and result['record']['grade'] == '5.0',
            'Historical 2023-2024 target evidence validates for enrolled 2024-2025 offering')
    submission = context('submit_petition')
    offering(accepts=0)
    page = f.student.get(f.BASE + '/student/student_apply.php')
    f.check(f'data-curriculum-subject-id="{identity}"' not in page.text,
            'Next Student Application request excludes newly disabled offering')
    response, result = f.upload(submission, {'grade_record': 'target.pdf'})
    f.check(response.status_code == 422 and not result['ok'] and 'available subject' in result['message'],
            'Final submission rejects stale accepted offering after admin disables it')
    f.check(f.sql(f'SELECT COUNT(*) FROM petitions WHERE student_id={fixture["student_id"]}') == '0',
            'Stale final submission leaves no partial petition')
    offering(accepts=0, regular=1)
    f.check(saved_values() == '0,1,3', 'Regular offering setting persists independently')
    offering(accepts=1, regular=0)
    page = f.student.get(f.BASE + '/student/student_apply.php')
    f.check(f'data-curriculum-subject-id="{identity}"' in page.text,
            'Next Student Application request sees newly enabled offering without relogin')
    f.check(f.sql(f'SELECT CONCAT(status,",",min_petitioners) FROM petition_groups '
                 f'WHERE group_id={fixture["historical_group"]}') == 'approved,7',
            'Offering edits leave approved historical group and minimum snapshot unchanged')
    (task / 'http-results.json').write_text(json.dumps(f.checks, indent=2) + '\n')
    print(f'{len(f.checks)} focused HTTP/database checks passed.')


if __name__ == '__main__':
    main()
