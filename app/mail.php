<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/vendor/PHPMailer/src/Exception.php';
require_once dirname(__DIR__) . '/vendor/PHPMailer/src/PHPMailer.php';
require_once dirname(__DIR__) . '/vendor/PHPMailer/src/SMTP.php';
function send_otp(string $email, string $otp, string $purpose = 'login'): void {
    $encryption = env('SMTP_ENCRYPTION', 'tls');
    if (!in_array($encryption, ['tls', 'ssl'], true) && !(env('APP_ENV') === 'test' && env('SMTP_HOST') === '127.0.0.1')) {
        throw new RuntimeException('Encrypted SMTP is required.');
    }
    if (env('SMTP_HOST') === '' || !filter_var(env('SMTP_FROM_EMAIL'), FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Configure SMTP sender.');
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = env('SMTP_HOST'); $mail->Port = (int)env('SMTP_PORT', '587');
    $mail->SMTPAuth = env('SMTP_USERNAME') !== '';
    $mail->Username = env('SMTP_USERNAME'); $mail->Password = env('SMTP_PASSWORD');
    $mail->SMTPSecure = $encryption; $mail->SMTPDebug = 0; $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(env('SMTP_FROM_EMAIL'), env('SMTP_FROM_NAME', 'EVSU Petition System'));
    $mail->addAddress($email);
    $label = $purpose === 'password_reset' ? 'password reset' : 'login';
    $mail->Subject = 'Your EVSU petition ' . $label . ' code';
    $mail->Body = "Your {$label} code is: {$otp}\n\nIt expires in 5 minutes and can be used once. Never share this code.\nIf you did not request it, ignore this email.";
    $mail->send();
}
