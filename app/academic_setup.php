<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

const ENROLLMENT_CSV_MAX_BYTES = 524288;
const ENROLLMENT_CSV_MAX_ROWS = 2000;

function official_roster_table_exists(): bool {
    static $exists;
    if ($exists === null) {
        $exists = (bool)query("SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='official_student_roster'")->fetchColumn();
    }
    return $exists;
}

function official_roster_enforced(): bool {
    return official_roster_table_exists()
        && (bool)query('SELECT 1 FROM official_student_roster LIMIT 1')->fetchColumn();
}

function official_roster_matches(string $studentNumber, string $email): bool {
    if (!official_roster_enforced()) return true;
    return (bool)query('SELECT 1 FROM official_student_roster WHERE student_number=? AND email=? AND is_active=1',
        [$studentNumber, strtolower($email)])->fetchColumn();
}

function student_has_verified_enrollment(int $studentId): bool {
    return (bool)query("SELECT 1 FROM student_term_enrollments
        WHERE student_id=? AND status='enrolled' LIMIT 1", [$studentId])->fetchColumn();
}

function student_verified_terms(int $studentId): array {
    return query("SELECT t.semester_id,t.academic_year,t.semester,en.verified_at
        FROM student_term_enrollments en
        JOIN semesters t ON t.semester_id=en.semester_id
        WHERE en.student_id=? AND en.status='enrolled'
        ORDER BY t.academic_year DESC,t.semester_id DESC", [$studentId])->fetchAll();
}

function pending_enrollment_students(): array {
    return query("SELECT s.student_id,s.student_number,s.first_name,s.last_name,s.program_id,s.year_level,
        u.email,u.created_at,p.program_code,p.program_name
        FROM students s
        JOIN users u ON u.user_id=s.user_id
        JOIN programs p ON p.program_id=s.program_id
        WHERE u.role='student' AND u.is_active=1 AND s.is_deleted=0
          AND NOT EXISTS (SELECT 1 FROM student_term_enrollments en
                          WHERE en.student_id=s.student_id AND en.status='enrolled')
        ORDER BY u.created_at ASC,s.student_id ASC
        LIMIT 200")->fetchAll();
}

function enrollment_student_context(int $studentId): ?array {
    $row = query("SELECT s.student_id,s.student_number,s.first_name,s.last_name,s.program_id,s.year_level,
        u.user_id,u.email,u.created_at,p.program_code,p.program_name
        FROM students s
        JOIN users u ON u.user_id=s.user_id
        JOIN programs p ON p.program_id=s.program_id
        WHERE s.student_id=?", [$studentId])->fetch();
    return $row ?: null;
}

/**
 * Notify active Super Admin accounts that a newly registered student still
 * needs an authoritative term enrollment. Safe to call more than once.
 */
function notify_pending_enrollment(int $studentId): void {
    $student = enrollment_student_context($studentId);
    if (!$student) return;
    $name = trim($student['first_name'] . ' ' . $student['last_name']);
    $registeredAt = gmdate('M j, Y g:i A', strtotime((string)$student['created_at']));
    $message = "Student {$name} ({$student['student_number']}) has registered and requires enrollment verification.\n\n"
        . "Email: {$student['email']}\n"
        . "Program: {$student['program_code']} — {$student['program_name']}\n"
        . "Declared year level: {$student['year_level']}\n"
        . "Registered: {$registeredAt} UTC\n\n"
        . "Review and verify this student's enrollment in Management > Academic Setup.";
    $eventKey = 'enrollment-pending-' . $studentId;
    foreach (query("SELECT user_id FROM users WHERE role='superadmin' AND is_active=1")->fetchAll() as $admin) {
        query("INSERT INTO notifications (user_id,notification_type,title,message,event_key)
            VALUES (?,'enrollment_pending','Enrollment Verification Required',?,?)
            ON DUPLICATE KEY UPDATE notification_id=notification_id",
            [(int)$admin['user_id'], $message, $eventKey]);
    }
}

/**
 * Tell the student that a verified term enrollment now exists. The eligibility
 * query is always read live, so no re-login is required after this write.
 */
function notify_enrollment_verified(int $studentId, int $semesterId): void {
    $row = query("SELECT s.student_id,s.student_number,s.first_name,s.last_name,
        u.user_id,t.academic_year,t.semester
        FROM student_term_enrollments en
        JOIN students s ON s.student_id=en.student_id
        JOIN users u ON u.user_id=s.user_id
        JOIN semesters t ON t.semester_id=en.semester_id
        WHERE en.student_id=? AND en.semester_id=? AND en.status='enrolled' LIMIT 1",
        [$studentId, $semesterId])->fetch();
    if (!$row) return;
    $semesterLabel = $row['semester'] === 'Summer' ? 'Summer Class (S)' : $row['semester'];
    $message = "Your enrollment for {$row['academic_year']} — {$semesterLabel} has been verified.\n\n"
        . "You can now apply for eligible petition subjects in Apply for Petition.";
    query("INSERT INTO notifications (user_id,notification_type,title,message,event_key)
        VALUES (?,'enrollment_verified','Enrollment Verified',?,?)
        ON DUPLICATE KEY UPDATE notification_id=notification_id",
        [(int)$row['user_id'], $message, 'enrollment-verified-' . $studentId . '-' . $semesterId]);
}

function academic_datetime(string $value, string $label): string {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
        || $date->format('Y-m-d\TH:i') !== $value) {
        throw new DomainException("Enter a valid {$label} date and time.");
    }
    return $date->format('Y-m-d H:i:s');
}

function enrollment_semester(string $value): array {
    $value = trim($value);
    if ($value === '') return [null, 'Semester is required.'];
    $academicYear = null;
    $semester = $value;
    if (str_contains($value, '|')) {
        [$academicYear, $semester] = array_map('trim', explode('|', $value, 2));
    }
    if ($academicYear !== null) {
        $row = query('SELECT semester_id,academic_year,semester FROM semesters WHERE academic_year=? AND semester=?',
            [$academicYear, $semester])->fetch();
        return $row ? [$row, null] : [null, 'Semester was not found. Use Academic Year|Semester Name.'];
    }
    $rows = query('SELECT semester_id,academic_year,semester FROM semesters WHERE semester=? ORDER BY academic_year DESC', [$semester])->fetchAll();
    if (count($rows) !== 1) return [null, count($rows) ? 'Semester name is ambiguous. Use Academic Year|Semester Name.' : 'Semester was not found.'];
    return [$rows[0], null];
}

function validate_enrollment_row(array $values, int $rowNumber): array {
    [$studentNumber, $semesterValue, $yearValue, $programCode] = array_map(static fn($value) => trim((string)$value), $values);
    $errors = [];
    if ($studentNumber === '' || strlen($studentNumber) > 30) $errors[] = 'Invalid student_number.';
    $year = filter_var($yearValue, FILTER_VALIDATE_INT);
    if ($year === false || $year < 1 || $year > 32767) $errors[] = 'year_level must be a positive whole number.';
    $program = $programCode === '' ? false : query('SELECT program_id,program_code FROM programs WHERE program_code=?', [$programCode])->fetch();
    if (!$program) $errors[] = 'program_code was not found.';
    [$semester, $semesterError] = enrollment_semester($semesterValue);
    if ($semesterError) $errors[] = $semesterError;
    $student = $studentNumber === '' ? false : query('SELECT student_id,student_number FROM students WHERE student_number=?', [$studentNumber])->fetch();
    if (!$student) $errors[] = 'Student is not registered yet.';
    return [
        'row' => $rowNumber,
        'student_number' => $studentNumber,
        'semester' => $semesterValue,
        'year_level' => $yearValue,
        'program_code' => $programCode,
        'errors' => $errors,
        'student_id' => $student ? (int)$student['student_id'] : null,
        'semester_id' => $semester ? (int)$semester['semester_id'] : null,
        'program_id' => $program ? (int)$program['program_id'] : null,
        'validated_year_level' => $year === false ? null : (int)$year,
    ];
}

function parse_enrollment_csv(string $path, int $size): array {
    if ($size < 1 || $size > ENROLLMENT_CSV_MAX_BYTES || !is_file($path)) {
        throw new DomainException('Upload a non-empty CSV file no larger than 512 KB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mime, ['text/plain','text/csv','application/csv','application/vnd.ms-excel'], true)) {
        throw new DomainException('The uploaded content is not a CSV text file.');
    }
    $handle = fopen($path, 'rb');
    if (!$handle) throw new DomainException('The CSV file could not be read.');
    try {
        $header = fgetcsv($handle);
        if ($header) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        if ($header !== ['student_number','semester','year_level','program_code']) {
            throw new DomainException('CSV header must be: student_number,semester,year_level,program_code');
        }
        $rows = []; $seen = []; $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if ($values === [null] || (count($values) === 1 && trim((string)$values[0]) === '')) continue;
            if (count($rows) >= ENROLLMENT_CSV_MAX_ROWS) throw new DomainException('CSV files are limited to 2,000 data rows.');
            if (count($values) !== 4) {
                $rows[] = ['row'=>$line,'student_number'=>'','semester'=>'','year_level'=>'','program_code'=>'','errors'=>['Expected exactly four columns.']];
                continue;
            }
            $row = validate_enrollment_row($values, $line);
            $key = strtolower($row['student_number']).'|'.$row['semester_id'];
            if ($row['student_number'] !== '' && isset($seen[$key])) $row['errors'][] = 'Duplicate student and semester in this CSV.';
            $seen[$key] = true;
            $rows[] = $row;
        }
    } finally { fclose($handle); }
    if (!$rows) throw new DomainException('The CSV contains no enrollment rows.');
    return $rows;
}

function save_verified_enrollment(int $studentId, int $semesterId, int $programId, int $yearLevel): void {
    if ($yearLevel < 1 || $yearLevel > 32767) throw new DomainException('Enter a valid year level.');
    if (!query('SELECT 1 FROM students WHERE student_id=?', [$studentId])->fetchColumn()) throw new DomainException('Student not found.');
    if (!query('SELECT 1 FROM semesters WHERE semester_id=?', [$semesterId])->fetchColumn()) throw new DomainException('Semester not found.');
    if (!query('SELECT 1 FROM programs WHERE program_id=?', [$programId])->fetchColumn()) throw new DomainException('Program not found.');
    query('UPDATE students SET program_id=?,year_level=? WHERE student_id=?', [$programId,$yearLevel,$studentId]);
    query("INSERT INTO student_term_enrollments (student_id,semester_id,verified_at,status)
        VALUES (?,?,UTC_TIMESTAMP(),'enrolled')
        ON DUPLICATE KEY UPDATE verified_at=UTC_TIMESTAMP(),status='enrolled'", [$studentId,$semesterId]);
    notify_enrollment_verified($studentId,$semesterId);
}
