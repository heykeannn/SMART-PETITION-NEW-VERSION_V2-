<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/auth.php';
try {
    $data = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    foreach (['email','role','number','first_name','last_name'] as $field) if (empty($data[$field]) || !is_string($data[$field])) throw new RuntimeException('Missing profile field.');
    $email = strtolower(trim($data['email'])); $role = $data['role'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(DASHBOARDS[$role])) throw new RuntimeException('Invalid email or role.');
    if ($role === 'student' && !valid_student_email($email)) throw new RuntimeException('Student domain is not approved.');
    if ($role !== 'student' && !preg_match('/^[a-zA-Z0-9._-]{3,100}$/D', $data['username'] ?? '')) throw new RuntimeException('Invalid employee username.');
    if ($role === 'department_head' && empty($data['department_id'])) throw new RuntimeException('Department Head requires department_id.');
    if ($role === 'faculty') {
        if (empty($data['department_id']) || !is_string($data['academic_rank'] ?? null) || trim($data['academic_rank']) === '' || strlen($data['academic_rank']) > 100)
            throw new RuntimeException('Faculty requires department_id and academic_rank.');
        if (array_key_exists('hourly_rate', $data)) throw new RuntimeException('Only Super Admin can set hourly rates through Instructor Rate Management.');
        $load = filter_var($data['external_load_count'] ?? null, FILTER_VALIDATE_INT);
        if ($load === false || $load < 0) throw new RuntimeException('Invalid faculty load.');
    }
    $password = $role === 'student' ? null : 'Aa9!' . bin2hex(random_bytes(16));
    $pdo = db(); $pdo->beginTransaction();
    query('INSERT INTO users (email, username, password_hash, role) VALUES (?, ?, ?, ?)', [$email, $role==='student' ? null : strtolower($data['username']), $password === null ? null : password_hash($password, PASSWORD_DEFAULT), $role]);
    $id = (int)$pdo->lastInsertId();
    if ($role === 'student') {
        query('INSERT INTO students (user_id, student_number, first_name, last_name, program_id, year_level) VALUES (?, ?, ?, ?, ?, ?)', [$id, $data['number'], $data['first_name'], $data['last_name'], $data['program_id'] ?? 0, $data['year_level'] ?? 0]);
    } else {
        query('INSERT INTO employees (user_id, employee_number, first_name, last_name, department_id) VALUES (?, ?, ?, ?, ?)', [$id, $data['number'], $data['first_name'], $data['last_name'], $data['department_id'] ?? null]);
        if ($role === 'faculty') query('INSERT INTO faculty_profiles (faculty_id, academic_rank, hourly_rate, external_load_count) VALUES (?, ?, NULL, ?)', [(int)$pdo->lastInsertId(), trim($data['academic_rank']), $load]);
        query('UPDATE users SET must_change_password=1 WHERE user_id=?', [$id]);
    }
    audit('account_provisioned', null, $id); $pdo->commit();
    echo "Created {$role} account: {$email}\n";
    if ($password !== null) echo "Initial password (store securely; shown only now): {$password}\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Account was not created. Check profile fields, unique email/username/number and referenced program/department. No existing account was changed.' . PHP_EOL); exit(1);
}
