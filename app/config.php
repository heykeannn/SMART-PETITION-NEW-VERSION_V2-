<?php
declare(strict_types=1);

// Minimal dotenv reader: literal values, optional matching quotes, no interpolation.
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key); $value = trim($value);
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) continue;
        if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        }
        if (getenv($key) === false) putenv($key . '=' . $value);
    }
}
function env(string $key, string $default = ''): string {
    $value = getenv($key);
    return $value === false ? $default : $value;
}
function app_key(): string {
    $key = env('APP_KEY');
    if (strlen($key) < 32) throw new RuntimeException('APP_KEY must be configured.');
    return $key;
}
function base_path(): string {
    return rtrim((string) parse_url(env('APP_URL'), PHP_URL_PATH), '/');
}
function url(string $path): string { return base_path() . '/' . ltrim($path, '/'); }
function asset_url(string $path): string {
    $relative = '/' . ltrim($path, '/');
    $absolute = dirname(__DIR__) . $relative;
    $version = is_file($absolute) ? (int) filemtime($absolute) : 0;
    return url($relative) . ($version > 0 ? '?v=' . $version : '');
}
function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
const APP_DISPLAY_TIMEZONE = 'Asia/Manila';

function app_display_datetime(?string $value): string {
    if ($value === null || trim($value) === '') return '—';
    try {
        $utc = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        return $utc->setTimezone(new DateTimeZone(APP_DISPLAY_TIMEZONE))->format('M j, Y, g:i A') . ' PHT';
    } catch (Throwable) {
        return '—';
    }
}

function app_display_date(?string $value): string {
    if ($value === null || trim($value) === '') return '—';
    try {
        $utc = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        return $utc->setTimezone(new DateTimeZone(APP_DISPLAY_TIMEZONE))->format('M j, Y');
    } catch (Throwable) {
        return '—';
    }
}

function app_datetime_local_input(?string $utcValue): string {
    if ($utcValue === null || trim($utcValue) === '') return '';
    try {
        return (new DateTimeImmutable($utcValue, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(APP_DISPLAY_TIMEZONE))->format('Y-m-d\\TH:i');
    } catch (Throwable) {
        return '';
    }
}

function app_local_datetime_to_utc(string $value): ?string {
    $local = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $value, new DateTimeZone(APP_DISPLAY_TIMEZONE));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$local || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
        || $local->format('Y-m-d\\TH:i') !== $value) {
        return null;
    }
    return $local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function redirect(string $path): never { header('Location: ' . url($path), true, 303); exit; }
function db(bool $reset = false): PDO {
    static $pdo;
    if ($reset) {
        $pdo = null;
    }
    if (!$pdo) {
        $host = env('DB_HOST', '127.0.0.1');
        $port = env('DB_PORT', '3306');
        $database = env('DB_DATABASE', 'evsu_petition_system');
        $username = env('DB_USERNAME');
        $password = env('DB_PASSWORD');

        if ($username === '') {
            throw new RuntimeException('Database configuration is incomplete: DB_USERNAME is not set.');
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $pdo = new PDO($dsn, $username, $password, $options);
            $pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            // Log code without leaking credentials, connection string, or trace
            error_log('Database connection error: code=' . $e->getCode());
            throw new RuntimeException('Database connection failed. Please contact the system administrator.');
        }
    }
    return $pdo;
}
function query(string $sql, array $params = []): PDOStatement {
    $stmt = db()->prepare($sql); $stmt->execute($params); return $stmt;
}

/**
 * Phase 5.2 compatibility capabilities. The application can be deployed
 * before migrations 020/021, so optional academic identity objects must be
 * detected rather than referenced unconditionally.
 */
function academic_schema_capabilities(): array {
    static $capabilities;
    if ($capabilities !== null) return $capabilities;
    $table = static function (string $name): bool {
        return (bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$name])->fetchColumn();
    };
    $column = static function (string $tableName, string $name): bool {
        return (bool)query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$tableName, $name])->fetchColumn();
    };
    $capabilities = [
        'curriculum_subject_definitions' => $table('curriculum_subject_definitions'),
        'petition_groups_curriculum_subject_id' => $column('petition_groups', 'curriculum_subject_id'),
        'petitions_curriculum_subject_id' => $column('petitions', 'curriculum_subject_id'),
        'program_subject_identities' => $table('program_subject_identities'),
        'program_subject_identity_legacy_map' => $table('program_subject_identity_legacy_map'),
    ];
    return $capabilities;
}

/** Return safe subject identity expressions and the optional definition join. */
function academic_identity_sql(string $subjectAlias = 's', string $definitionAlias = 'v', ?string $identityAlias = null): array {
    $capabilities = academic_schema_capabilities();
    $identityAlias ??= $subjectAlias;
    $identityTable = $identityAlias === 'g' ? 'petition_groups' : ($identityAlias === 'p' ? 'petitions' : 'curriculum_subjects');
    $identityColumnAvailable = (bool)query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$identityTable, 'curriculum_subject_id'])->fetchColumn();
    $standaloneIdColumn = (bool)query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$identityTable, 'program_subject_identity_id'])->fetchColumn();
    $legacyAlias = $definitionAlias . '_legacy';
    $definitionJoin = $capabilities['curriculum_subject_definitions'] && $identityColumnAvailable
        ? " LEFT JOIN curriculum_subject_definitions {$legacyAlias} ON {$legacyAlias}.curriculum_subject_id={$identityAlias}.curriculum_subject_id"
        : '';
    $standaloneJoin = '';
    $standaloneId = 'NULL';
    if ($capabilities['program_subject_identities'] && $standaloneIdColumn) {
        $standaloneJoin = " LEFT JOIN program_subject_identities {$definitionAlias} ON {$definitionAlias}.program_subject_identity_id={$identityAlias}.program_subject_identity_id";
        $standaloneId = "{$definitionAlias}.program_subject_identity_id";
    } elseif ($capabilities['program_subject_identities'] && $capabilities['program_subject_identity_legacy_map'] && $identityTable === 'curriculum_subjects' && $identityColumnAvailable) {
        $mapAlias = $definitionAlias . '_map';
        $standaloneJoin = " LEFT JOIN program_subject_identity_legacy_map {$mapAlias} ON {$mapAlias}.curriculum_subject_id={$identityAlias}.curriculum_subject_id LEFT JOIN program_subject_identities {$definitionAlias} ON {$definitionAlias}.program_subject_identity_id={$mapAlias}.program_subject_identity_id";
        $standaloneId = "{$definitionAlias}.program_subject_identity_id";
    }
    $join = $definitionJoin . $standaloneJoin;
    $legacyCode = $definitionJoin !== '' ? "{$legacyAlias}.subject_code" : "{$subjectAlias}.subject_code";
    $legacyTitle = $definitionJoin !== '' ? "{$legacyAlias}.subject_title" : "{$subjectAlias}.subject_name";
    $legacyUnits = $definitionJoin !== '' ? "{$legacyAlias}.academic_units" : "{$subjectAlias}.units";
    $legacyLecture = $definitionJoin !== '' ? "COALESCE({$legacyAlias}.lecture_hours,0.0)" : 'NULL';
    $legacyLaboratory = $definitionJoin !== '' ? "COALESCE({$legacyAlias}.laboratory_hours,0.0)" : 'NULL';
    return [
        'join' => $join,
        'code' => $standaloneJoin !== '' ? "COALESCE({$definitionAlias}.subject_code,{$legacyCode})" : $legacyCode,
        'title' => $standaloneJoin !== '' ? "COALESCE({$definitionAlias}.subject_title,{$legacyTitle})" : $legacyTitle,
        'units' => $standaloneJoin !== '' ? "COALESCE({$definitionAlias}.academic_units,{$legacyUnits})" : $legacyUnits,
        'lecture_hours' => $standaloneJoin !== '' ? "{$definitionAlias}.lecture_hours" : $legacyLecture,
        'laboratory_hours' => $standaloneJoin !== '' ? "{$definitionAlias}.laboratory_hours" : $legacyLaboratory,
        'identity_review_status' => $standaloneJoin !== '' ? "COALESCE({$definitionAlias}.identity_review_status,'UNVERIFIED')" : "'UNVERIFIED'",
        'standalone_identity_id' => $standaloneId,
        'group_curriculum_subject_id' => $capabilities['petition_groups_curriculum_subject_id'] ? 'g.curriculum_subject_id' : 'NULL',
        'petition_curriculum_subject_id' => $capabilities['petitions_curriculum_subject_id'] ? 'p.curriculum_subject_id' : 'NULL',
    ];
}
