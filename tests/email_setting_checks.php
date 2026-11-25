<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/system_settings.php';

$original = system_setting(SETTING_REQUIRE_EVSU_EMAIL, '1');
$checks = 0;
function email_setting_expect(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
    echo "PASS: {$message}\n";
}

try {
    query("UPDATE system_settings SET setting_value='1' WHERE setting_key=?", [SETTING_REQUIRE_EVSU_EMAIL]);
    email_setting_expect(valid_registration_email('student@evsu.edu.ph'), 'Enabled accepts EVSU email');
    email_setting_expect(!valid_registration_email('student@gmail.com'), 'Enabled rejects personal email');
    email_setting_expect(!valid_registration_email('student@evsu.edu.ph.fake.com'), 'Enabled rejects deceptive domain');
    query("UPDATE system_settings SET setting_value='0' WHERE setting_key=?", [SETTING_REQUIRE_EVSU_EMAIL]);
    email_setting_expect(valid_registration_email('student@gmail.com'), 'Disabled accepts Gmail');
    email_setting_expect(valid_registration_email('student@yahoo.com'), 'Disabled accepts Yahoo');
    email_setting_expect(valid_registration_email('student@outlook.com'), 'Disabled accepts Outlook');
    email_setting_expect(valid_registration_email('student@evsu.edu.ph'), 'Disabled accepts EVSU email');
    email_setting_expect(!valid_registration_email('invalid-address'), 'Invalid format is always rejected');
} finally {
    query('UPDATE system_settings SET setting_value=? WHERE setting_key=?', [$original, SETTING_REQUIRE_EVSU_EMAIL]);
}
echo "{$checks} email-setting checks passed; original setting restored.\n";
