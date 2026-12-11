<?php
declare(strict_types=1);

function temporary_employee_password_blocklist(): array {
    return [
        'password', 'password1', 'password12', 'password123', 'password1234',
        '12345678', '123456789', '1234567890', '87654321', 'qwerty', 'qwerty123',
        'qwertyui', 'asdfghjk', 'zxcvbnm', 'letmein', 'welcome', 'welcome1',
        'admin', 'admin123', 'administrator', 'changeme', 'temporary', 'temp1234',
        'temppass', 'evsu2026', 'evsu1234', 'employee', 'iloveyou', 'monkey',
        'football', 'abc12345', 'abcd1234', 'test1234', 'secret123',
    ];
}

function temporary_employee_password_error(string $password): ?string {
    if (!preg_match('//u', $password)) return 'Temporary password must use valid text.';
    $characters = mb_strlen($password, 'UTF-8');
    if ($characters < 8) return 'Temporary password must contain at least 8 characters.';
    if (strlen($password) > 72) return 'Temporary password must be no more than 72 bytes.';

    $normalized = strtolower((string)preg_replace('/[^a-z0-9]/i', '', $password));
    $blocked = temporary_employee_password_blocklist();
    if (in_array($normalized, $blocked, true)
        || preg_match('/(.)\1{7,}/', $normalized)
        || preg_match('/(?:password|welcome|letmein|qwerty|admin|changeme|temporary|evsu)/', $normalized)) {
        return 'Choose a less common temporary password.';
    }

    $sequences = ['01234567','12345678','23456789','98765432','87654321','76543210',
        'abcdefgh','bcdefghi','cdefghij','ijklmnop','mnopqrst','qrstuvwx',
        'zyxwvuts','ponmlkji','hgfedcba'];
    foreach ($sequences as $sequence) {
        if (str_contains($normalized, $sequence)) return 'Choose a less predictable temporary password.';
    }
    return null;
}
