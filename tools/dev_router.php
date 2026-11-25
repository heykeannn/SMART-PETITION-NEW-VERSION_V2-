<?php
// PHP development server only; mirrors the sensitive-path blocks in .htaccess.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (preg_match('~(?:^|/)(?:\.|app(?:/|$)|tools(?:/|$)|tests(?:/|$)|vendor(?:/|$)|storage(?:/|$))|\.(?:sql|md|log|ini|json|lock)$~i', $path)) { http_response_code(404); exit; }
return false;
