<?php
declare(strict_types=1);

const SETTING_REQUIRE_EVSU_EMAIL = 'require_evsu_email';

function system_setting(string $key, string $default): string {
    $value = query('SELECT setting_value FROM system_settings WHERE setting_key = ?', [$key])->fetchColumn();
    return $value === false ? $default : (string)$value;
}

function require_evsu_email(): bool {
    // Enabled is the fail-safe default and preserves the pre-feature policy.
    return system_setting(SETTING_REQUIRE_EVSU_EMAIL, '1') === '1';
}

function valid_registration_email(string $email): bool {
    if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) return false;
    if (!require_evsu_email()) return true;
    $at = strrpos($email, '@');
    return $at !== false && strtolower(substr($email, $at + 1)) === 'evsu.edu.ph';
}

function set_require_evsu_email(bool $enabled, int $actorUserId): void {
    query(
        'INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?) '
        . 'ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)',
        [SETTING_REQUIRE_EVSU_EMAIL, $enabled ? '1' : '0', $actorUserId]
    );
    audit('system_setting.require_evsu_email.' . ($enabled ? 'enabled' : 'disabled'), $actorUserId);
}
