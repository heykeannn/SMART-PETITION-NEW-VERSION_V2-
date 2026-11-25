<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Petition Details | EVSU</title><link rel="stylesheet" href="<?= e(url('/assets/css/student_myPetition.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_myPetition.css') ?>">
<link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>"><?php if (($user['role'] ?? '') === 'student'): ?><link rel="stylesheet" href="<?= e(url('/assets/css/student_layout.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_layout.css') ?>"><?php endif; ?></head><body>
<div class="main"><div class="main2"><header><div class="brand"><img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="EVSU"><p>Smart Petitioned Subject Management System</p></div><p><?= e($displayName) ?></p></header></div>
<div class="main_content"><aside class="sidebar"><nav class="sidebar_nav"><a href="<?= e(url($back)) ?>">Back to petitions</a><form method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button class="logout_button">Logout</button></form></nav></aside>
<main class="content"><div class="content_title"><h3>Petition Details</h3><p>Documents and declared grades require staff review.</p></div>
<?php foreach ($records as $record): ?>
<div class="auth_message"><h4><?= e($record['reference_no']) ?> — <?= e($record['subject_code']) ?></h4>
<p><?= e($record['subject_name']) ?> | <?= e($record['academic_year']) ?> <?= e($record['semester']) ?></p>
<?php if (isset($record['student_number'])): ?><p><?= e($record['first_name'] . ' ' . $record['last_name']) ?> — <?= e($record['student_number']) ?></p><?php endif; ?>
<p>Status: <?= e($record['status']) ?> | Declared grade: <?= e($record['declared_grade']) ?></p>
<?php if (!empty($record['administrative_cancellation_reason'])): ?>
<p><strong>Administrative cancellation reason:</strong> <?= e($record['administrative_cancellation_reason']) ?></p>
<?php if (!empty($record['administrative_cancelled_by'])): ?><p><strong>Cancelled by:</strong> <?= e($record['administrative_cancelled_by']) ?></p><?php endif; ?>
<p><strong>Cancelled:</strong> <?= e($record['administrative_cancelled_at']) ?> UTC</p>
<?php endif; ?>
<p><?= e($record['reason']) ?></p>
<?php foreach (query('SELECT document_id, original_filename, status FROM petition_documents WHERE petition_id=?', [$record['petition_id']])->fetchAll() as $document): ?>
<?php if (($user['role'] ?? '') === 'superadmin'): ?><p><?= e($document['original_filename']) ?> | <?= e($document['status']) ?></p><?php continue; endif; ?>
<p><a href="<?= e(url('/document.php?id=' . $document['document_id'])) ?>">Download <?= e($document['original_filename']) ?></a> — <?= e($document['status']) ?></p>
<?php endforeach; ?></div>
<?php endforeach; ?></main></div></div></body></html>
