<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Demo seed refused: CLI only.\n"); }
require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/auth.php';
require_once dirname(__DIR__).'/app/database_schema.php';
try {
    if (!in_array(env('APP_ENV'), ['local','test'], true))
        throw new RuntimeException('Demo seed refused: APP_ENV must be local or test.');
    if (!in_array('--confirm', $argv, true))
        throw new RuntimeException('Demo seed refused: pass --confirm to continue.');
    $password = getenv('DEMO_ACCOUNT_PASSWORD');
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72)
        throw new RuntimeException('Demo seed refused: set a temporary DEMO_ACCOUNT_PASSWORD environment variable (12-72 characters).');
    validate_database_schema(db());
    db()->beginTransaction();
    // Plain INSERT is intentional: any collision aborts ALL seed inserts.
    // Never replace credentials or attach demo profiles to existing identities.
    $hash = password_hash($password, PASSWORD_DEFAULT);
    foreach ([['IT','Information Technology','BSIT','Alex','Santos','Assistant Professor I',450,2],
              ['BUS','Business Administration','BSBA','Jamie','Reyes','Instructor III',400,1]] as $i=>$row) {
        [$code,$name,$program,$first,$last,$rank,$rate,$load]=$row;
        query('INSERT INTO departments (department_code,department_name) VALUES (?,?)', ['DEMO-'.$code, 'Demo '.$name]);
        $dept=(int)db()->lastInsertId();
        query('INSERT INTO programs (department_id,program_code,program_name) VALUES (?,?,?)', [$dept,$program.'-DEMO',$name.' (Demo)']);
        $pid=(int)db()->lastInsertId();
        foreach (($i===0 ? ['DEMO101','DEMO102'] : ['DEMO201']) as $subject) {
            query('INSERT INTO subjects (subject_code,subject_name,units,department_id) VALUES (?,?,3,?)', [$subject,$name.' sample subject '.$subject,$dept]);
            query('INSERT INTO subject_programs (subject_id,program_id) VALUES (?,?)', [(int)db()->lastInsertId(),$pid]);
        }
        $username='demo.instructor'.($i+1);
        query("INSERT INTO users (email,username,password_hash,role,must_change_password) VALUES (?,?,?,'faculty',1)", [$username.'@example.test',$username,$hash]);
        $uid=(int)db()->lastInsertId();
        query('INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,?,?,?)', [$uid,'DEMO-FAC-00'.($i+1),$first,$last,$dept]);
        query('INSERT INTO faculty_profiles (faculty_id,academic_rank,hourly_rate,external_load_count) VALUES (?,?,NULL,?)', [(int)db()->lastInsertId(),$rank,$load]);
        audit('demo_account_seeded', null, $uid);
    }
    query("INSERT INTO users (email,username,password_hash,role,must_change_password) VALUES ('management.demo.admin@example.test','management.demo.admin',?,'superadmin',1)", [$hash]);
    $uid=(int)db()->lastInsertId();
    query("INSERT INTO employees (user_id,employee_number,first_name,last_name) VALUES (?,'DEMO-MGMT-ADM','Demo','Administrator')", [$uid]);
    audit('demo_account_seeded', null, $uid);
    db()->commit();
    echo "Created 2 departments, 2 programs, 3 subjects, 2 instructors and 1 admin.\n";
    echo "Usernames: demo.instructor1, demo.instructor2, management.demo.admin\n";
    echo "The temporary password was not displayed; all accounts must change it at login.\n";
} catch (Throwable $error) {
    if (isset($password) && isset($hash) && db()->inTransaction()) db()->rollBack();
    fwrite(STDERR, $error->getMessage() . "\nDemo seed stopped; existing records/credentials were not overwritten.\n"); exit(1);
}
