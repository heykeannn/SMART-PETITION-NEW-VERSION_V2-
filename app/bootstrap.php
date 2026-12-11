<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
// Keep PHP's implicit timezone UTC for internal expiry and database logic.
// User-visible conversion is centralized in the app_display_* helpers.
date_default_timezone_set('UTC');
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $error): void {
    // Do not log SQL bindings, email contents, passwords, OTPs or SMTP credentials.
    error_log('EVSU request failed: ' . get_class($error) . ' code=' . $error->getCode());
    http_response_code(503);
    echo 'The service is temporarily unavailable. Please contact the system administrator.';
});
if (PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('EVSUPETITION');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => base_path() . '/',
        'secure' => env('SESSION_SECURE', '1') === '1', 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
}
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function check_csrf(): void {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf_token(), $_POST['csrf'])) {
        http_response_code(419); exit('Your form expired. Reload the page and try again.');
    }
}
function post(string $name): string { return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : ''; }
function flash(string $message): void { $_SESSION['flash'] = $message; }
function messages(string $error = ''): void {
    if ($error !== '') echo '<p class="auth_message" role="alert">' . e($error) . '</p>';
    if (isset($_SESSION['flash'])) {
        echo '<p class="auth_message" role="status">' . e($_SESSION['flash']) . '</p>';
        unset($_SESSION['flash']);
    }
}
require_once __DIR__ . '/auth.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') check_csrf();
