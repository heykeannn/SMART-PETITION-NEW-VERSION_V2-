<?php
declare(strict_types=1);

/**
 * STEP 3: Super Admin Seeding Script
 * CLI-only. Adds must_change_password column if missing, then creates or
 * updates the initial superadmin account securely.
 *
 * Usage:
 *   C:\xampp\php\php.exe tools/seed_superadmin.php
 *   C:\xampp\php\php.exe tools/seed_superadmin.php --reset --account=USERNAME_OR_EMAIL
 *
 * The script reads credentials interactively. It will NOT overwrite an
 * existing active superadmin account that has already had its password
 * changed (last_login_at IS NOT NULL AND must_change_password = 0).
 *
 * Safe to re-run: it is idempotent and will report current state if no
 * action is needed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('This script is only accessible via CLI.');
}

require_once dirname(__DIR__) . '/app/config.php';

$forceReset = in_array('--reset', $argv, true);
$accountSelector = '';
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--account=')) {
        $accountSelector = trim(substr($argument, strlen('--account=')));
    }
}

if ($forceReset && $accountSelector === '') {
    fwrite(STDERR, "[ERROR] --reset requires --account=USERNAME_OR_EMAIL." . PHP_EOL);
    exit(1);
}

// ── Helper: read a line from STDIN, optionally hiding input (Windows-safe) ──
function read_input(string $prompt, bool $hidden = false): string {
    echo $prompt;
    if ($hidden && DIRECTORY_SEPARATOR === '\\') {
        // Windows: use PowerShell to read a masked password
        $pass = shell_exec('powershell -Command "[System.Runtime.InteropServices.Marshal]::PtrToStringAuto([System.Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host -AsSecureString)))"');
        echo PHP_EOL;
        return trim((string)$pass);
    }
    if ($hidden && function_exists('readline')) {
        // Unix with readline — not ideal but acceptable for CLI
        system('stty -echo');
        $input = trim((string)fgets(STDIN));
        system('stty echo');
        echo PHP_EOL;
        return $input;
    }
    return trim((string)fgets(STDIN));
}

// ── Helper: validate password strength ──────────────────────────────────────
function is_strong_password(string $password): bool {
    // Min 12 chars, max 72 (bcrypt limit), must have upper, lower, digit, special
    return strlen($password) >= 12
        && strlen($password) <= 72
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[a-z]/', $password)
        && preg_match('/[0-9]/', $password)
        && preg_match('/[^A-Za-z0-9]/', $password);
}

echo PHP_EOL;
echo "╔══════════════════════════════════════════════════════════════╗" . PHP_EOL;
echo "║      EVSU Petition System — Super Admin Account Setup        ║" . PHP_EOL;
echo "╚══════════════════════════════════════════════════════════════╝" . PHP_EOL;
echo PHP_EOL;

try {
    $pdo = db();

    // ── STEP A: Add must_change_password column if it does not exist ─────────
    $colExists = (bool) query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME   = 'users'
           AND COLUMN_NAME  = 'must_change_password'"
    )->fetchColumn();

    if (!$colExists) {
        // Safe ALTER TABLE — adds column with a default of FALSE (0)
        // All existing employees get must_change_password = FALSE (they already
        // have set passwords via create_account.php). The seeder will set TRUE
        // only on the new/reset admin account it provisions.
        $pdo->exec(
            "ALTER TABLE users
             ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0
             AFTER auth_version"
        );
        echo "[OK] Added 'must_change_password' column to users table." . PHP_EOL;
    } else {
        echo "[OK] 'must_change_password' column already exists." . PHP_EOL;
    }

    // ── STEP B: Check for existing active superadmin accounts ──────────────
    $existing = query(
        "SELECT user_id, email, username, is_active, must_change_password,
                last_login_at, auth_version
         FROM users WHERE role = 'superadmin' AND is_active = 1"
    )->fetchAll();

    if (!empty($existing)) {
        $settled = array_filter($existing, fn($r) =>
            $r['last_login_at'] !== null && (int)$r['must_change_password'] === 0
        );

        if (!empty($settled) && !$forceReset) {
            echo PHP_EOL;
            echo "[INFO] An active Super Admin account already exists and has completed" . PHP_EOL;
            echo "       its initial setup (password has been changed after first login)." . PHP_EOL;
            echo "       Account count: " . count($settled) . PHP_EOL;
            echo PHP_EOL;
            echo "       No changes were made. For local CLI recovery, run:" . PHP_EOL;
            echo "       php tools/seed_superadmin.php --reset --account=USERNAME_OR_EMAIL" . PHP_EOL;
            echo PHP_EOL;
            exit(0);
        }

        if ($forceReset) {
            $matchingAccounts = array_values(array_filter(
                $existing,
                static fn(array $row): bool =>
                    strcasecmp((string)$row['email'], $accountSelector) === 0
                    || strcasecmp((string)($row['username'] ?? ''), $accountSelector) === 0
            ));

            if (count($matchingAccounts) !== 1) {
                fwrite(STDERR, "[ERROR] No unique active superadmin matched --account." . PHP_EOL);
                exit(1);
            }

            $existing = $matchingAccounts;
        }

        // There IS an admin but they have never logged in, or must still change.
        echo PHP_EOL;
        echo "[INFO] Found " . count($existing) . " matching superadmin account(s)." . PHP_EOL;
        foreach ($existing as $r) {
            echo "       - email: " . $r['email'] . "  |  username: " . ($r['username'] ?? '(none)') . PHP_EOL;
        }
        echo PHP_EOL;
        $choice = read_input("Reset the password on the listed account? (yes/no): ");
        if (strtolower(trim($choice)) !== 'yes') {
            echo "Aborted. No changes were made." . PHP_EOL;
            exit(0);
        }

        $targetUser = $existing[0];

        // Collect new password interactively
        $password = '';
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $password = read_input("Enter new Super Admin password: ", true);
            $confirm  = read_input("Confirm password: ", true);

            if ($password !== $confirm) {
                echo "[ERROR] Passwords do not match. Try again." . PHP_EOL;
                continue;
            }
            if (!is_strong_password($password)) {
                echo "[ERROR] Password does not meet requirements:" . PHP_EOL;
                echo "        - Minimum 12 characters, maximum 72" . PHP_EOL;
                echo "        - At least one uppercase letter" . PHP_EOL;
                echo "        - At least one lowercase letter" . PHP_EOL;
                echo "        - At least one digit" . PHP_EOL;
                echo "        - At least one special character (!@#\$%^&* etc.)" . PHP_EOL;
                continue;
            }
            break;
        }

        if (!is_strong_password($password)) {
            fwrite(STDERR, PHP_EOL . "[ABORT] Too many invalid attempts. No changes made." . PHP_EOL);
            exit(1);
        }

        $pdo->beginTransaction();
        query(
            "UPDATE users
             SET password_hash = ?, auth_version = auth_version + 1,
                 must_change_password = 1, updated_at = UTC_TIMESTAMP()
             WHERE user_id = ?",
            [password_hash($password, PASSWORD_DEFAULT), $targetUser['user_id']]
        );
        // Audit the reset without logging the password
        query(
            "INSERT INTO audit_logs (actor_user_id, action, entity_id, ip_address)
             VALUES (NULL, 'superadmin_password_reset_via_seeder', ?, 'cli')",
            [$targetUser['user_id']]
        );
        $pdo->commit();

        // Explicitly clear sensitive variables from memory
        $password = str_repeat("\0", strlen($password));
        unset($password, $confirm);

        echo PHP_EOL;
        echo "[SUCCESS] Super Admin password has been reset." . PHP_EOL;
        echo "          Account   : " . $targetUser['email'] . PHP_EOL;
        echo "          Username  : " . ($targetUser['username'] ?? '(none)') . PHP_EOL;
        echo "          Login at  : " . (env('APP_URL') ?: 'http://localhost/Smart_Petitioned_Subject_Management_System_EVSU-main') . "/employee/employee_login.php" . PHP_EOL;
        echo PHP_EOL;
        echo "          *** The admin MUST change their password on first login. ***" . PHP_EOL;
        echo PHP_EOL;
        exit(0);
    }

    // ── STEP C: No superadmin exists — create one interactively ────────────
    echo "No active Super Admin account found. Creating one now." . PHP_EOL;
    echo PHP_EOL;

    // Collect email
    $email = '';
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $email = strtolower(trim(read_input("Enter Super Admin email address: ")));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo "[ERROR] Invalid email address." . PHP_EOL;
            $email = '';
            continue;
        }
        $taken = query("SELECT COUNT(*) FROM users WHERE email = ?", [$email])->fetchColumn();
        if ((int)$taken > 0) {
            echo "[ERROR] That email address is already registered." . PHP_EOL;
            $email = '';
            continue;
        }
        break;
    }
    if ($email === '') {
        fwrite(STDERR, PHP_EOL . "[ABORT] Valid email not provided. No account created." . PHP_EOL);
        exit(1);
    }

    // Collect username
    $username = '';
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $username = strtolower(trim(read_input("Enter Super Admin username (3–100 alphanumeric/._-): ")));
        if (!preg_match('/^[a-zA-Z0-9._-]{3,100}$/D', $username)) {
            echo "[ERROR] Username must be 3–100 characters, using only letters, digits, '.', '_', '-'." . PHP_EOL;
            $username = '';
            continue;
        }
        $taken = query("SELECT COUNT(*) FROM users WHERE username = ?", [$username])->fetchColumn();
        if ((int)$taken > 0) {
            echo "[ERROR] That username is already in use." . PHP_EOL;
            $username = '';
            continue;
        }
        break;
    }
    if ($username === '') {
        fwrite(STDERR, PHP_EOL . "[ABORT] Valid username not provided. No account created." . PHP_EOL);
        exit(1);
    }

    // Collect employee number
    $empNumber = trim(read_input("Enter employee number (e.g. ADMIN-001): "));
    if (empty($empNumber)) {
        fwrite(STDERR, PHP_EOL . "[ABORT] Employee number is required. No account created." . PHP_EOL);
        exit(1);
    }

    // Collect name
    $firstName = trim(read_input("Enter first name: "));
    $lastName  = trim(read_input("Enter last name: "));
    if (empty($firstName) || empty($lastName)) {
        fwrite(STDERR, PHP_EOL . "[ABORT] First and last name are required." . PHP_EOL);
        exit(1);
    }

    // Collect password with strength validation
    $password = '';
    for ($attempt = 0; $attempt < 3; $attempt++) {
        echo PHP_EOL;
        echo "Password requirements:" . PHP_EOL;
        echo "  - Minimum 12 characters, maximum 72" . PHP_EOL;
        echo "  - At least one uppercase letter (A-Z)" . PHP_EOL;
        echo "  - At least one lowercase letter (a-z)" . PHP_EOL;
        echo "  - At least one digit (0-9)" . PHP_EOL;
        echo "  - At least one special character (!@#\$%^&* etc.)" . PHP_EOL;
        echo PHP_EOL;

        $password = read_input("Enter password: ", true);
        $confirm  = read_input("Confirm password: ", true);

        if ($password !== $confirm) {
            echo "[ERROR] Passwords do not match." . PHP_EOL;
            $password = '';
            continue;
        }
        if (!is_strong_password($password)) {
            echo "[ERROR] Password does not meet requirements." . PHP_EOL;
            $password = '';
            continue;
        }
        break;
    }

    if (!is_strong_password($password)) {
        fwrite(STDERR, PHP_EOL . "[ABORT] Password requirements not met. No account created." . PHP_EOL);
        exit(1);
    }

    // ── Atomic insert: users + employees ─────────────────────────────────────
    $pdo->beginTransaction();

    query(
        "INSERT INTO users (email, username, password_hash, role, is_active,
                            auth_version, must_change_password)
         VALUES (?, ?, ?, 'superadmin', 1, 1, 1)",
        [$email, $username, password_hash($password, PASSWORD_DEFAULT)]
    );
    $newUserId = (int)$pdo->lastInsertId();

    query(
        "INSERT INTO employees (user_id, employee_number, first_name, last_name)
         VALUES (?, ?, ?, ?)",
        [$newUserId, $empNumber, $firstName, $lastName]
    );

    query(
        "INSERT INTO audit_logs (actor_user_id, action, entity_id, ip_address)
         VALUES (NULL, 'superadmin_account_seeded', ?, 'cli')",
        [$newUserId]
    );

    $pdo->commit();

    // Clear password from memory immediately
    $password = str_repeat("\0", strlen($password));
    unset($password, $confirm);

    echo PHP_EOL;
    echo "╔══════════════════════════════════════════════════════════════╗" . PHP_EOL;
    echo "║           Super Admin Account Created Successfully           ║" . PHP_EOL;
    echo "╚══════════════════════════════════════════════════════════════╝" . PHP_EOL;
    echo PHP_EOL;
    echo "  Email     : " . $email      . PHP_EOL;
    echo "  Username  : " . $username   . PHP_EOL;
    echo "  Name      : " . $firstName . ' ' . $lastName . PHP_EOL;
    echo "  Emp. No.  : " . $empNumber  . PHP_EOL;
    echo "  Role      : superadmin"   . PHP_EOL;
    echo PHP_EOL;
    echo "  Login URL : " . (env('APP_URL') ?: 'http://localhost/Smart_Petitioned_Subject_Management_System_EVSU-main');
    echo "/employee/employee_login.php" . PHP_EOL;
    echo PHP_EOL;
    echo "  *** IMPORTANT: The admin MUST change their password on first login. ***" . PHP_EOL;
    echo PHP_EOL;

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    // Do NOT expose PDO messages, passwords, or SQL to output
    fwrite(STDERR, PHP_EOL . "[ERROR] Seeder failed. Check database connectivity and .env configuration." . PHP_EOL);
    error_log('seed_superadmin failed: ' . get_class($e) . ' code=' . $e->getCode());
    exit(1);
}

