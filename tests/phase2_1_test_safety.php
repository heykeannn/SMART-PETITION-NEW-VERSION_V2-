<?php
declare(strict_types=1);

/** Provision a fresh, uniquely identified Phase 2.2 test schema; never drops an unowned target. */
function phase2_1_safe_test_begin(): PDO {
    $database = getenv('TEST_DB') ?: '';
    if (!preg_match('/^evsu_phase22_disposable_[a-f0-9]{12}$/D', $database) || $database === 'evsu_petition_system') {
        throw new RuntimeException('Set TEST_DB to a newly generated evsu_phase22_disposable_<12 hex> identity.');
    }
    $admin = new PDO('mysql:unix_socket=/opt/lampp/var/mysql/mysql.sock;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($admin->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=' . $admin->quote($database))->fetchColumn() !== false) {
        throw new RuntimeException('Refusing existing database target; test will not overwrite or drop a pre-existing database.');
    }
    $suffix = substr($database, -12);
    $user = 'p22_' . $suffix;
    $password = bin2hex(random_bytes(24));
    $createdDb = false;
    $createdUser = false;
    try {
        $admin->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $createdDb = true;
        if ($admin->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=' . $admin->quote($database))->fetchColumn() !== $database) {
            throw new RuntimeException('Created database identity verification failed.');
        }
        $schema = str_replace('evsu_petition_system', $database, (string) file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
        foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $schema)) as $statement) if (trim($statement) !== '') $admin->exec($statement);
        $admin->exec((string) file_get_contents(dirname(__DIR__) . '/assets/database/migrations/030_standalone_program_subject_identities.sql'));
        $admin->exec('CREATE USER ' . $admin->quote($user) . "@'127.0.0.1' IDENTIFIED BY " . $admin->quote($password));
        $createdUser = true;
        $admin->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `' . $database . '`.* TO ' . $admin->quote($user) . "@'127.0.0.1'");
        $runtime = new PDO('mysql:host=127.0.0.1;port=3306;dbname=' . $database . ';charset=utf8mb4', $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($runtime->query('SELECT DATABASE()')->fetchColumn() !== $database) throw new RuntimeException('Restricted runtime identity verification failed.');
        try {
            $runtime->query('SELECT COUNT(*) FROM evsu_petition_system.users');
            throw new RuntimeException('Restricted test user unexpectedly accessed production.');
        } catch (PDOException $error) {
            if (!in_array((string) $error->getCode(), ['42000','1044'], true)) throw $error;
        }
        putenv('DB_HOST=127.0.0.1'); putenv('DB_PORT=3306'); putenv('DB_DATABASE=' . $database);
        putenv('DB_USERNAME=' . $user); putenv('DB_PASSWORD=' . $password);
        $_ENV['DB_DATABASE'] = $database; $_ENV['DB_USERNAME'] = $user; $_ENV['DB_PASSWORD'] = $password;
        $GLOBALS['phase2_1_owned_test_resource'] = compact('database', 'user', 'admin', 'createdDb', 'createdUser');
        return $admin;
    } catch (Throwable $error) {
        if ($createdDb && preg_match('/^evsu_phase22_disposable_[a-f0-9]{12}$/D', $database)
            && $admin->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=' . $admin->quote($database))->fetchColumn() === $database) {
            $admin->exec('DROP DATABASE `' . $database . '`');
        }
        if ($createdUser && preg_match('/^p22_[a-f0-9]{12}$/D', $user)) $admin->exec('DROP USER ' . $admin->quote($user) . "@'127.0.0.1'");
        throw $error;
    }
}

function phase2_1_safe_test_cleanup(): void {
    $owned = $GLOBALS['phase2_1_owned_test_resource'] ?? null;
    if (!$owned) return;
    $db = $owned['database']; $user = $owned['user']; $admin = $owned['admin'];
    if (!preg_match('/^evsu_phase22_disposable_[a-f0-9]{12}$/D', $db) || $db === 'evsu_petition_system'
        || getenv('DB_DATABASE') !== $db || !preg_match('/^p22_[a-f0-9]{12}$/D', $user)) {
        throw new RuntimeException('Cleanup identity verification failed; disposable resources were left intact.');
    }
    if ($admin->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=' . $admin->quote($db))->fetchColumn() !== $db) {
        throw new RuntimeException('Owned database disappeared or identity changed; cleanup stopped.');
    }
    $admin->exec('DROP DATABASE `' . $db . '`');
    $admin->exec('DROP USER ' . $admin->quote($user) . "@'127.0.0.1'");
    unset($GLOBALS['phase2_1_owned_test_resource']);
    echo "PASS: removed only resources created by this invocation after rechecking exact disposable identities.\n";
}
