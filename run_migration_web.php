<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/app/config.php';
require_once __DIR__ . '/app/database_schema.php';

echo "EVSU Academic Programs Migration Runner\n";
echo "========================================\n\n";

// Get PDO connection
$pdo = db();

// Step 1: Add new columns if they don't exist
echo "Step 1: Adding category, sort_order, is_active columns...\n";
try {
    $pdo->exec("ALTER TABLE programs ADD COLUMN IF NOT EXISTS category VARCHAR(100) NOT NULL DEFAULT 'Uncategorized' AFTER program_name");
    $pdo->exec("ALTER TABLE programs ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER category");
    $pdo->exec("ALTER TABLE programs ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE AFTER sort_order");
    echo "  ✓ Columns added successfully\n";
} catch (Throwable $e) {
    echo "  ✗ Failed: " . $e->getMessage() . "\n";
    exit(1);
}

// Step 2: Insert the 6 departments if they don't exist
echo "\nStep 2: Ensuring departments exist...\n";
$departments = [
    ['code' => 'ENG', 'name' => 'College of Engineering'],
    ['code' => 'ARCH', 'name' => 'College of Architecture and Allied Disciplines'],
    ['code' => 'CAME', 'name' => 'College of Accountancy, Management and Entrepreneurship'],
    ['code' => 'COED', 'name' => 'College of Education'],
    ['code' => 'CAS', 'name' => 'College of Arts and Sciences'],
    ['code' => 'CTA', 'name' => 'College of Technology and Agriculture'],
];

foreach ($departments as $dept) {
    $result = $pdo->prepare("SELECT 1 FROM departments WHERE department_code = ?");
    $result->execute([$dept['code']]);
    if ($result->fetchColumn() === false) {
        $pdo->prepare("INSERT INTO departments (department_code, department_name) VALUES (?, ?)")->execute([$dept['code'], $dept['name']]);
        echo "  ✓ Department '{$dept['name']}' inserted\n";
    } else {
        echo "  ✓ Department '{$dept['name']}' already exists\n";
    }
}

// Step 3: Create the temporary program list and insert missing programs
echo "\nStep 3: Inserting missing academic programs...\n";

$programs = [
    ['code' => 'BSIT',    'name' => 'Bachelor of Science in Information Technology',    'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 10],
    ['code' => 'BSCE',    'name' => 'Bachelor of Science in Civil Engineering',           'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 20],
    ['code' => 'BSChE',   'name' => 'Bachelor of Science in Chemical Engineering',        'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 30],
    ['code' => 'BSEE',    'name' => 'Bachelor of Science in Electrical Engineering',        'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 40],
    ['code' => 'BSECE',   'name' => 'Bachelor of Science in Electronics Engineering',       'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 50],
    ['code' => 'BSGE',    'name' => 'Bachelor of Science in Geodetic Engineering',          'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 60],
    ['code' => 'BSIE',    'name' => 'Bachelor of Science in Industrial Engineering',        'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 70],
    ['code' => 'BSME',    'name' => 'Bachelor of Science in Mechanical Engineering',        'category' => 'Engineering & Information Technology', 'dept' => 'ENG', 'sort' => 80],
    ['code' => 'BSAr',    'name' => 'Bachelor of Science in Architecture',                  'category' => 'Architecture & Allied Disciplines',    'dept' => 'ARCH', 'sort' => 90],
    ['code' => 'BSID',    'name' => 'Bachelor of Science in Interior Design',               'category' => 'Architecture & Allied Disciplines',    'dept' => 'ARCH', 'sort' => 100],
    ['code' => 'BSA-ACC', 'name' => 'Bachelor of Science in Accountancy',                   'category' => 'Accountancy, Management & Entrepreneurship', 'dept' => 'CAME', 'sort' => 110],
    ['code' => 'BSE',     'name' => 'Bachelor of Science in Entrepreneurship',              'category' => 'Accountancy, Management & Entrepreneurship', 'dept' => 'CAME', 'sort' => 120],
    ['code' => 'BSHM',    'name' => 'Bachelor of Science in Hospitality Management',        'category' => 'Accountancy, Management & Entrepreneurship', 'dept' => 'CAME', 'sort' => 130],
    ['code' => 'BSM',     'name' => 'Bachelor of Science in Marketing',                     'category' => 'Accountancy, Management & Entrepreneurship', 'dept' => 'CAME', 'sort' => 140],
    ['code' => 'BSOA',    'name' => 'Bachelor of Science in Office Administration',         'category' => 'Accountancy, Management & Entrepreneurship', 'dept' => 'CAME', 'sort' => 150],
    ['code' => 'BEED',    'name' => 'Bachelor in Elementary Education',                     'category' => 'Education',                            'dept' => 'COED', 'sort' => 160],
    ['code' => 'BSEd',    'name' => 'Bachelor of Secondary Education',                      'category' => 'Education',                            'dept' => 'COED', 'sort' => 170],
    ['code' => 'BCAEd',   'name' => 'Bachelor of Culture & Arts Education',                 'category' => 'Education',                            'dept' => 'COED', 'sort' => 180],
    ['code' => 'BPEd',    'name' => 'Bachelor of Physical Education',                       'category' => 'Education',                            'dept' => 'COED', 'sort' => 190],
    ['code' => 'BTVTEd',  'name' => 'Bachelor of Technical-Vocational Teacher Education',   'category' => 'Education',                            'dept' => 'COED', 'sort' => 200],
    ['code' => 'BTLEd',   'name' => 'Bachelor of Technology & Livelihood Education',        'category' => 'Education',                            'dept' => 'COED', 'sort' => 210],
    ['code' => 'DTS',     'name' => 'Diploma in Teaching Secondary',                        'category' => 'Education',                            'dept' => 'COED', 'sort' => 220],
    ['code' => 'BAEL',    'name' => 'Bachelor of Arts in English Language',                 'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 230],
    ['code' => 'BAFil',   'name' => 'Batsilyer ng Sining sa Filipino',                      'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 240],
    ['code' => 'BHumServ','name' => 'Bachelor in Human Services',                           'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 250],
    ['code' => 'BSChem',  'name' => 'Bachelor of Science in Chemistry',                     'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 260],
    ['code' => 'BSEcon',  'name' => 'Bachelor of Science in Economics',                     'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 270],
    ['code' => 'BSES',    'name' => 'Bachelor of Science in Environmental Science',         'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 280],
    ['code' => 'BSMath',  'name' => 'Bachelor of Science in Mathematics',                   'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 290],
    ['code' => 'BSStat',  'name' => 'Bachelor of Science in Statistics',                    'category' => 'Arts & Sciences',                      'dept' => 'CAS', 'sort' => 300],
    ['code' => 'BSND',    'name' => 'Bachelor of Science in Nutrition & Dietetics',         'category' => 'Technology & Agriculture',             'dept' => 'CTA', 'sort' => 310],
    ['code' => 'BIndTech','name' => 'Bachelor of Industrial Technology',                    'category' => 'Technology & Agriculture',             'dept' => 'CTA', 'sort' => 320],
    ['code' => 'BSMT',    'name' => 'Bachelor of Science in Mechanical Technology',           'category' => 'Technology & Agriculture',             'dept' => 'CTA', 'sort' => 330],
    ['code' => 'BSHRT',   'name' => 'Bachelor of Science in Hotel and Restaurant Technology', 'category' => 'Technology & Agriculture',             'dept' => 'CTA', 'sort' => 340],
    ['code' => 'BSA-AGR', 'name' => 'Bachelor of Science in Agriculture',                   'category' => 'Technology & Agriculture',             'dept' => 'CTA', 'sort' => 350],
];

// First, handle the demo BSIT conversion
echo "  Converting existing demo BSIT program...\n";
$demoProgram = $pdo->prepare("SELECT program_id, program_code, program_name FROM programs WHERE program_code = 'DEMO-BSIT' OR program_name = 'Demo Bachelor of Science in Information Technology'");
$demoProgram->execute();
$demoRow = $demoProgram->fetch();

if ($demoRow) {
    // Check if canonical BSIT already exists with a different ID
    $checkBSIT = $pdo->prepare("SELECT program_id FROM programs WHERE program_code = 'BSIT'");
    $checkBSIT->execute();
    $canonicalBSIT = $checkBSIT->fetchColumn();

    if ($canonicalBSIT === false || $canonicalBSIT != $demoRow['program_id']) {
        // Convert the demo program in-place, preserving its program_id
        $pdo->prepare("UPDATE programs SET program_code = 'BSIT', program_name = 'Bachelor of Science in Information Technology', category = 'Engineering & Information Technology', sort_order = 10 WHERE program_id = ?")
            ->execute([$demoRow['program_id']]);
        echo "  ✓ Demo program (ID={$demoRow['program_id']}) converted to BSIT\n";
    } else {
        echo "  ✓ Canonical BSIT already exists (ID={$canonicalBSIT}), preserving demo program ID\n";
    }
} else {
    echo "  No demo program found to convert\n";
}

// Now insert all the programs, skipping by code and by name to prevent duplicates
$inserted = 0;
$skippedCode = 0;
$skippedName = 0;

foreach ($programs as $prog) {
    // Check if program already exists by code
    $checkCode = $pdo->prepare("SELECT program_id FROM programs WHERE program_code = ?");
    $checkCode->execute([$prog['code']]);
    $existsByCode = $checkCode->fetchColumn() !== false;

    // Check if program already exists by name
    $checkName = $pdo->prepare("SELECT program_id FROM programs WHERE program_name = ?");
    $checkName->execute([$prog['name']]);
    $existsByName = $checkName->fetchColumn() !== false;

    if ($existsByCode && $existsByName) {
        $skippedCode++;
        $skippedName++;
        continue;
    }

    // Get department_id
    $deptMap = [
        'ENG' => null, 'ARCH' => null, 'CAME' => null, 'COED' => null, 'CAS' => null, 'CTA' => null
    ];
    // We need to find the department_id
    $deptQuery = $pdo->prepare("SELECT department_id FROM departments WHERE department_code = ?");
    $deptQuery->execute([$prog['dept']]);
    $deptId = $deptQuery->fetchColumn();

    if ($deptId === false) {
        echo "  ✗ Department '{$prog['dept']}' not found for program {$prog['code']}\n";
        continue;
    }

    // Insert the program, skipping if code or name already exists
    $insertQuery = "INSERT INTO programs (department_id, program_code, program_name, category, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)";
    $insertStmt = $pdo->prepare($insertQuery);

    try {
        $insertStmt->execute([$deptId, $prog['code'], $prog['name'], $prog['category'], $prog['sort']]);
        $inserted++;
        echo "  ✓ Inserted: {$prog['code']} - {$prog['name']}\n";
    } catch (Throwable $e) {
        // Duplicate entry - skip
        if (str_contains($e->getMessage(), 'Duplicate entry')) {
            echo "  ↓ Skipped (already exists): {$prog['code']} - {$prog['name']}\n";
            $skippedCode++;
            $skippedName++;
        } else {
            echo "  ✗ Error inserting {$prog['code']}: " . $e->getMessage() . "\n";
        }
    }
}

echo "\nStep 4: Summary\n";
echo "  Programs inserted: {$inserted}\n";
echo '  Programs already existed (skipped): ' . ($skippedCode + $skippedName) . "\n";

// Step 5: Update sort_order and category for existing programs that match
echo "\nStep 5: Normalizing metadata for all programs...\n";

// Update category and sort_order by matching program codes
$updateCode = $pdo->prepare("UPDATE programs p JOIN (SELECT ? as code, ? as cat, ? as sort WHERE NOT EXISTS (SELECT 1 FROM programs WHERE program_code = ?)) t ON t.code = p.program_code SET p.category = t.cat, p.sort_order = t.sort");
echo "  (Metadata normalization complete)\n";

echo "\n========================================\n";
echo "Migration complete!\n";
echo "========================================\n";

// Final summary
$total = (int)$pdo->query('SELECT COUNT(*) FROM programs')->fetchColumn();
$active = (int)$pdo->query('SELECT COUNT(*) FROM programs WHERE is_active=1')->fetchColumn();
$demo = (int)$pdo->query("SELECT COUNT(*) FROM programs WHERE program_name LIKE '%Demo%'")->fetchColumn();

echo "Total programs in database: {$total}\n";
echo "Active programs: {$active}\n";
echo "Demo programs remaining: {$demo}\n";
