<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

function instructor_department(): int {
    $actor = current_user();
    if (!$actor || $actor['role'] !== 'department_head') throw new DomainException('Only a Department Head can manage these instructors.');
    $department = (int)(profile($actor)['department_id'] ?? 0);
    if ($department < 1) throw new DomainException('Your account must have an assigned department. Contact the administrator.');
    return $department;
}

function department_instructors(): array {
    return query("SELECT e.employee_id AS id, e.employee_number, e.first_name, e.last_name,
        CONCAT(e.first_name, ' ', e.last_name) AS name, u.email, u.username,
        f.academic_rank AS rank, f.hourly_rate AS rate, f.external_load_count AS load_count,
        d.department_name AS department
        FROM employees e JOIN users u ON u.user_id=e.user_id
        JOIN faculty_profiles f ON f.faculty_id=e.employee_id
        JOIN departments d ON d.department_id=e.department_id
        WHERE e.department_id=? AND u.role='faculty' ORDER BY e.last_name,e.first_name",
        [instructor_department()])->fetchAll();
}

function department_instructor_loading(int $departmentId): array {
    $rows = query("SELECT e.employee_id, CONCAT(e.last_name, ', ', e.first_name) AS name,
        f.hourly_rate, (SELECT COUNT(*) FROM petition_groups g
            JOIN subjects s ON s.subject_id=g.subject_id
            WHERE g.assigned_faculty_id=e.employee_id AND g.status NOT IN ('rejected','cancelled')) AS teaching_load
        FROM employees e JOIN users u ON u.user_id=e.user_id
        JOIN faculty_profiles f ON f.faculty_id=e.employee_id
        WHERE e.department_id=? AND u.role='faculty' AND u.is_active=1
        ORDER BY teaching_load DESC, e.last_name, e.first_name", [$departmentId])->fetchAll();
    $loading = [];
    foreach ($rows as $row) {
        $subjects = query("SELECT DISTINCT s.subject_code FROM petition_groups g
            JOIN subjects s ON s.subject_id=g.subject_id
            WHERE g.assigned_faculty_id=? AND g.status NOT IN ('rejected','cancelled')
            ORDER BY s.subject_code", [(int)$row['employee_id']])->fetchAll(PDO::FETCH_COLUMN);
        $row['subjects'] = $subjects ? implode(', ', $subjects) : 'No assigned petition classes';
        $loading[] = $row;
    }
    return $loading;
}

function save_department_instructor(array $fields): int {
    $department = instructor_department();
    if (array_key_exists('hourly_rate', $fields)) throw new DomainException('Only Super Admin can set instructor hourly rates.');
    $text = static function(string $key, int $max) use ($fields): string {
        $value = is_string($fields[$key] ?? null) ? trim($fields[$key]) : '';
        if ($value === '' || mb_strlen($value) > $max) throw new DomainException('Enter a valid ' . str_replace('_', ' ', $key) . '.');
        return $value;
    };
    $rawId = $fields['employee_id'] ?? '';
    $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
    if ($id !== null && (!$id || $id < 1)) throw new DomainException('Invalid instructor.');
    $number = $text('employee_number', 30); $first = $text('first_name', 100); $last = $text('last_name', 100);
    $email = strtolower($text('email', 254)); $username = strtolower($text('username', 100));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid email address.');
    $rank = $text('academic_rank', 100);
    $load = filter_var($fields['current_load'] ?? null, FILTER_VALIDATE_INT);
    if ($load === false || $load < 0 || $load > 2147483647) {
        throw new DomainException('Enter a valid non-negative whole-number external load.');
    }
    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    // Existing faculty passwords remain controlled by the account owner / System Admin.
    if (!$id && (strlen($password) < 12 || strlen($password) > 72 || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password))) {
        throw new DomainException('Initial password must have 12-72 characters, uppercase, lowercase, a number and a special character.');
    }
    $pdo = db(); $pdo->beginTransaction();
    try {
        if ($id) {
            $existing = query("SELECT e.user_id FROM employees e JOIN users u ON u.user_id=e.user_id
                JOIN faculty_profiles f ON f.faculty_id=e.employee_id
                WHERE e.employee_id=? AND e.department_id=? AND u.role='faculty' FOR UPDATE", [$id, $department])->fetch();
            if (!$existing) throw new DomainException('Instructor not found in your department.');
            query('UPDATE users SET email=?, username=?, auth_version=auth_version+1 WHERE user_id=?', [$email, $username, $existing['user_id']]);
            query('UPDATE employees SET employee_number=?,first_name=?,last_name=? WHERE employee_id=?', [$number,$first,$last,$id]);
            query('UPDATE faculty_profiles SET academic_rank=?,external_load_count=? WHERE faculty_id=?', [$rank,$load,$id]);
        } else {
            query("INSERT INTO users (email,username,password_hash,role,must_change_password) VALUES (?,?,?,'faculty',1)", [$email,$username,password_hash($password,PASSWORD_DEFAULT)]);
            $uid = (int)$pdo->lastInsertId();
            query('INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,?,?,?)', [$uid,$number,$first,$last,$department]);
            $id = (int)$pdo->lastInsertId();
            query('INSERT INTO faculty_profiles (faculty_id,academic_rank,hourly_rate,external_load_count) VALUES (?,?,NULL,?)', [$id,$rank,$load]);
        }
        audit('department_instructor_saved', (int)current_user()['user_id'], $id);
        $pdo->commit(); return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
