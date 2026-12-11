<?php
// PHP development server only; mirrors the sensitive-path blocks in .htaccess.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (preg_match('~(?:^|/)(?:\.|app(?:/|$)|tools(?:/|$)|tests(?:/|$)|vendor(?:/|$)|storage(?:/|$)|tmp(?:/|$))~i', $path)
    || preg_match('~\.(?:sql|md|log|ini|json|lock|zip|bak|old|orig|7z|tar|gz|dump)$~i', $path)
    || preg_match('~(?:^|/)PAOS\.pdf$~i', $path)
    || preg_match('~(?:^|/)(?:run_migration_web|test_paos_pdf)\.php$~i', $path)) {
    http_response_code(404); exit;
}
return false;
