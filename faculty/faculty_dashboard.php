<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'faculty'; require dirname(__DIR__) . '/app/page.php';
?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>"><title>Faculty Dashboard</title></head>
<body><main style="max-width:760px;margin:60px auto;padding:28px;background:#fff;border-radius:12px;font-family:Arial,sans-serif"><h1>Faculty Dashboard</h1><p>Welcome, <?= e($displayName) ?>.</p><p>Your instructor profile is active. Petition assignments and teaching load will appear here as those workflow modules are enabled.</p><form method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit">Logout</button></form></main></body></html>
