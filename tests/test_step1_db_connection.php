<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/app/config.php';

echo "=== STEP 1: DATABASE CONNECTION VERIFICATION ===" . PHP_EOL . PHP_EOL;

$errors = [];

// Test 1: Connect to MySQL via db()
try {
    $pdo = db();
    echo "[PASS] Successfully established MySQL connection via PDO." . PHP_EOL;
} catch (Throwable $e) {
    $errors[] = "Failed to connect to MySQL: " . $e->getMessage();
    echo "[FAIL] Connection failed: " . $e->getMessage() . PHP_EOL;
}

// Test 2: Verify active database
try {
    $stmt = db()->query("SELECT DATABASE() AS current_db");
    $currentDb = $stmt->fetchColumn();
    $expectedDb = env('DB_DATABASE', 'evsu_petition_system');
    if ($currentDb === $expectedDb) {
        echo "[PASS] Correct database selected: {$currentDb}" . PHP_EOL;
    } else {
        $errors[] = "Expected database '{$expectedDb}', but got '{$currentDb}'";
        echo "[FAIL] Expected database '{$expectedDb}', but got '{$currentDb}'" . PHP_EOL;
    }
} catch (Throwable $e) {
    $errors[] = "Failed to verify database name: " . $e->getMessage();
    echo "[FAIL] Failed to verify database name: " . $e->getMessage() . PHP_EOL;
}

// Test 3: Verify character encoding utf8mb4
try {
    $stmt = db()->query("SHOW VARIABLES LIKE 'character_set_connection'");
    $charsetRow = $stmt->fetch();
    $charset = $charsetRow['Value'] ?? 'unknown';
    if (str_starts_with($charset, 'utf8mb4')) {
        echo "[PASS] Character encoding configured as {$charset}." . PHP_EOL;
    } else {
        $errors[] = "Character set is '{$charset}', expected utf8mb4";
        echo "[FAIL] Character set is '{$charset}', expected utf8mb4" . PHP_EOL;
    }
} catch (Throwable $e) {
    $errors[] = "Failed to verify character encoding: " . $e->getMessage();
    echo "[FAIL] Failed to verify character encoding: " . $e->getMessage() . PHP_EOL;
}

// Test 4: Verify PDO attributes and prepared statement behavior
try {
    $errmode = db()->getAttribute(PDO::ATTR_ERRMODE);
    $fetchMode = db()->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE);
    $emulatePrepares = db()->getAttribute(PDO::ATTR_EMULATE_PREPARES);

    if ($errmode === PDO::ERRMODE_EXCEPTION && $fetchMode === PDO::FETCH_ASSOC && (int)$emulatePrepares === 0) {
        echo "[PASS] PDO configured with ERRMODE_EXCEPTION, FETCH_ASSOC, and EMULATE_PREPARES=false." . PHP_EOL;
    } else {
        $errors[] = "PDO attributes did not match expected security settings.";
        echo "[FAIL] PDO attributes did not match expected security settings." . PHP_EOL;
    }
} catch (Throwable $e) {
    $errors[] = "Failed to verify PDO attributes: " . $e->getMessage();
    echo "[FAIL] Failed to verify PDO attributes: " . $e->getMessage() . PHP_EOL;
}

// Test 5: Verify secure error handling and masking of credentials on connection failure
try {
    $origUser = getenv('DB_USERNAME');
    putenv('DB_USERNAME=nonexistent_invalid_user_' . bin2hex(random_bytes(4)));
    
    $threwExpected = false;
    try {
        db(true); // force reset
    } catch (RuntimeException $re) {
        $threwExpected = true;
        // Verify exception does not leak credentials or connection details
        $msg = $re->getMessage();
        if (str_contains($msg, 'nonexistent_invalid_user_') || str_contains($msg, 'SQLSTATE') || str_contains($msg, 'password')) {
            $errors[] = "Exception message leaked sensitive database details: " . $msg;
            echo "[FAIL] Exception leaked sensitive info: " . $msg . PHP_EOL;
        } else {
            echo "[PASS] Error handling caught connection failure and securely masked sensitive details: '{$msg}'" . PHP_EOL;
        }
    } finally {
        putenv('DB_USERNAME=' . $origUser);
        db(true); // restore legitimate connection
    }

    if (!$threwExpected) {
        $errors[] = "Invalid connection attempt did not throw expected RuntimeException.";
        echo "[FAIL] Invalid connection attempt did not throw expected RuntimeException." . PHP_EOL;
    }
} catch (Throwable $e) {
    $errors[] = "Error testing connection failure masking: " . $e->getMessage();
    echo "[FAIL] Error testing connection failure masking: " . $e->getMessage() . PHP_EOL;
}

// Test 6: Verify prepared statement query() helper works on live database
try {
    $stmt = query("SELECT 1 AS alive, UTC_TIMESTAMP() AS server_utc");
    $row = $stmt->fetch();
    if ($row && (int)$row['alive'] === 1 && !empty($row['server_utc'])) {
        echo "[PASS] query() prepared statement execution succeeded (UTC: {$row['server_utc']})." . PHP_EOL;
    } else {
        $errors[] = "query() helper returned unexpected result.";
        echo "[FAIL] query() helper returned unexpected result." . PHP_EOL;
    }
} catch (Throwable $e) {
    $errors[] = "Failed to run query(): " . $e->getMessage();
    echo "[FAIL] Failed to run query(): " . $e->getMessage() . PHP_EOL;
}

echo PHP_EOL . "=== SUMMARY ===" . PHP_EOL;
if (empty($errors)) {
    echo "ALL 6 STEP 1 TESTS PASSED SUCCESSFULLY!" . PHP_EOL;
    exit(0);
} else {
    echo count($errors) . " TEST(S) FAILED:" . PHP_EOL;
    foreach ($errors as $err) {
        echo " - " . $err . PHP_EOL;
    }
    exit(1);
}
