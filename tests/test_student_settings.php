<?php
declare(strict_types=1);
// All fixtures and updates roll back, including audits. No existing student is edited.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/student_settings.php';
require_once dirname(__DIR__) . '/app/petitions.php';
function settings_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS: ' . $label . PHP_EOL;
}
function settings_reject(array $fields): void {
    try { update_student_settings($fields); } catch (DomainException $error) { return; }
    throw new RuntimeException('Invalid update was accepted.');
}
$pdo = db();
$pdo->beginTransaction();
try {
    $protected = [];
    foreach (['students','petitions','payments','student_term_enrollments'] as $table) $protected[$table] = query('SELECT * FROM ' . $table)->fetchAll();
    $source = query('SELECT * FROM students ORDER BY student_id LIMIT 1')->fetch();
    if (!$source) throw new RuntimeException('A program-linked student is required as a read-only enrollment template.');
    $suffix = bin2hex(random_bytes(6));
    query("INSERT INTO users (email,role) VALUES (?, 'student')", ['settings-'.$suffix.'@example.test']);
    $uid = (int)$pdo->lastInsertId();
    query('INSERT INTO students (user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,?,?,?,?,3)', [$uid,'SET-'.$suffix,'Settings','Fixture',$source['program_id']]);
    $sid = (int)$pdo->lastInsertId();
    query('INSERT INTO student_term_enrollments (student_id,semester_id,verified_at,status) SELECT ?,semester_id,verified_at,status FROM student_term_enrollments WHERE student_id=?', [$sid,$source['student_id']]);
    $_SESSION = ['user_id'=>$uid,'auth_version'=>1,'last_seen'=>time()];
    $actor = current_user();
    $before = profile($actor);
    $offers = available_offerings($before);
    settings_check(count($offers)>0, 'Enrolled test student has eligible subjects before correction');
    $fields = ['first_name'=>'Updated','last_name'=>'Student','middle_name'=>'','year_level'=>'2','user_id'=>$source['user_id'],'student_id'=>$source['student_id'],'program_id'=>'999999','email'=>'ignored@example.test'];
    update_student_settings($fields);
    $after = profile(current_user());
    settings_check($after['first_name']==='Updated' && (int)$after['year_level']===2, 'Year 3 to Year 2 and name saved; fresh profile in same session');
    settings_check($after['student_number']===$before['student_number'] && $after['program_id']===$before['program_id'] && current_user()['email']===$actor['email'], 'Forged identity and read-only field values ignored');
    settings_check(available_offerings($after)===$offers, 'Year correction preserves enrollment-based subject eligibility');
    settings_check((bool)query("SELECT 1 FROM audit_logs WHERE actor_user_id=? AND action='student_profile_updated'", [$uid])->fetchColumn(), 'Profile changes audited');
    foreach (['0','5','-1','2.5','2x','', ['2']] as $bad) settings_reject(array_replace($fields,['year_level'=>$bad]));
    settings_reject(array_replace($fields,['first_name'=>' ']));
    settings_reject(array_replace($fields,['last_name'=>str_repeat('x',101)]));
    settings_reject(array_replace($fields,['first_name'=>['bad']]));
    settings_check(profile($actor)===$after, 'Invalid years and names leave profile unchanged');
    if (student_middle_name_supported()) {
        update_student_settings(array_replace($fields,['middle_name'=>'Middle']));
        settings_check(profile($actor)['middle_name']==='Middle', 'Middle name saved');
        update_student_settings($fields);
        settings_check(profile($actor)['middle_name']===null, 'Optional middle name can be cleared');
    } else echo "SKIP: Middle name migration has not been applied.\n";
    $_SESSION=[];
    settings_reject($fields);
    $_SESSION=['user_id'=>$uid,'auth_version'=>1,'last_seen'=>time()];
    settings_check((int)profile(current_user())['year_level']===2, 'Fresh authenticated session reads corrected year');
    query("UPDATE users SET role='faculty',username=?,password_hash='test-only' WHERE user_id=?", ['settings-'.$suffix,$uid]);
    settings_reject($fields);
    query("UPDATE users SET role='student' WHERE user_id=?", [$uid]);
    settings_check(true, 'Anonymous and non-student updates rejected');
    foreach (['student_settings.php','student_profile.php'] as $page) {
        $_SERVER['REQUEST_METHOD']='GET';
        ob_start(); require dirname(__DIR__) . '/student/' . $page; $html=ob_get_clean();
        settings_check(str_contains($html,'Updated') && str_contains($html,'Student'), $page . ' renders database profile');
        settings_check(strpos($html,'>My Profile</a>') < strpos($html,'>Settings</a>') && strpos($html,'>Settings</a>') < strpos($html,'>Logout</button>'), 'Account menu order on '.$page);
    }
    foreach ($protected as $table=>$rows) {
        $where = in_array($table,['students','student_term_enrollments'],true) ? ' WHERE student_id<>'. $sid : '';
        settings_check(query('SELECT * FROM '.$table.$where)->fetchAll()===$rows, 'Existing '.$table.' records unchanged');
    }
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
echo "All settings checks passed; fixture records rolled back.\n";
