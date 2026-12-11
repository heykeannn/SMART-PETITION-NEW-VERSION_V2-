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
    if ($purpose === 'registration') {
        require_once __DIR__ . '/registration_otp_email.php';
        format_registration_otp_email($mail, $otp);
    } else {
        $label = $purpose === 'password_reset' ? 'password reset' : 'login';
        $mail->Subject = 'Your EVSU petition ' . $label . ' code';
        $mail->isHTML(true);
        $mail->AltBody = "A {$label} was requested for your EVSU Petition System account. This message contains a single-use verification code.\n\nYour {$label} code is: {$otp}\n\nIt expires in 5 minutes and can be used once. Never share this code.\nIf you did not request it, ignore this email.";
        $escapedOtp = htmlspecialchars($otp, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $displayLabel = $purpose === 'password_reset' ? 'Password Reset' : 'Login';
        $escapedLabel = htmlspecialchars($displayLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = 'Smart Petitioned Subject Management System';
        $logoUrl = env('EMAIL_LOGO_URL');
        if (!filter_var($logoUrl, FILTER_VALIDATE_URL) || strcasecmp((string)parse_url($logoUrl, PHP_URL_SCHEME), 'https') !== 0) {
            throw new RuntimeException('Configure EMAIL_LOGO_URL with a permanent HTTPS logo URL.');
        }
        $escapedLogoUrl = htmlspecialchars($logoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mail->Body = <<<HTML
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>EVSU {$escapedLabel} verification</title>
<style>
@media only screen and (max-width:600px) {
  .email-shell { width:100% !important; max-width:100% !important; }
  .email-pad { padding-left:18px !important; padding-right:18px !important; }
  .email-title { font-size:24px !important; line-height:30px !important; }
  .otp-code { font-size:32px !important; letter-spacing:5px !important; }
}
</style></head>
<body style="margin:0;padding:0;width:100%;background-color:#fff;font-family:Arial,Helvetica,sans-serif;color:#302a29;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">
<div style="display:none!important;max-height:0;max-width:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;">A {$escapedLabel} was requested for your EVSU Petition System account.&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f7f3f2" style="width:100%;border-collapse:collapse;table-layout:fixed;">
<tr><td align="center" style="padding:16px 8px;">
<!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"><tr><td><![endif]-->
<table role="presentation" class="email-shell" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;border-collapse:collapse;table-layout:fixed;font-family:Arial,Helvetica,sans-serif;">
<tr><td class="email-pad" bgcolor="#8b1210" style="padding:16px 22px;color:#fff;overflow-wrap:anywhere;"><table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr><td valign="middle"><img src="{$escapedLogoUrl}" width="55" height="55" alt="EVSU" style="display:block;width:55px;height:55px;object-fit:contain;color:#fff;"></td><td valign="middle" style="padding-left:10px;color:#fff;font-size:18px;line-height:24px;font-weight:bold;overflow-wrap:anywhere;word-break:break-word;">{$title}<br><span style="font-size:14px;line-height:20px;font-weight:normal;">Eastern Visayas State University</span></td></tr></table></td></tr>
<tr><td class="email-pad" style="padding:28px 24px 12px;font-size:16px;line-height:24px;overflow-wrap:anywhere;">
<h1 class="email-title" style="margin:0 0 14px;color:#8b1210;font-size:28px;line-height:34px;">Your {$escapedLabel} code</h1>
<p style="margin:0;">Use this verification code to continue with your EVSU Student Petition Portal {$label} request.</p>
</td></tr>
<tr><td align="center" class="email-pad" style="padding:18px 20px 12px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" align="center" style="border-collapse:collapse;margin:0 auto;"><tr><td class="otp-code" align="center" bgcolor="#f7e9e8" style="padding:12px 18px;border-radius:8px;color:#8b1210;font-family:Arial,Helvetica,sans-serif;font-size:38px;line-height:48px;font-weight:bold;letter-spacing:7px;white-space:nowrap;">{$escapedOtp}</td></tr></table>
</td></tr>
<tr><td align="center" class="email-pad" style="padding:0 22px 24px;font-size:14px;line-height:22px;overflow-wrap:anywhere;">
<p style="margin:0;color:#605353;">This code expires in 5 minutes and can be used once.</p>
</td></tr>
<tr><td class="email-pad" style="padding:16px 24px 20px;border-top:1px solid #ecdedd;color:#605353;font-size:14px;line-height:21px;overflow-wrap:anywhere;">
<p style="margin:0 0 8px;">For your security, never share this verification code with anyone.</p><p style="margin:0;">If you did not request this code, you can ignore this email.</p>
</td></tr>
<tr><td class="email-pad" bgcolor="#faf5f4" style="padding:16px 24px;color:#605353;font-size:13px;line-height:20px;overflow-wrap:anywhere;">
<strong>{$title}</strong><br>Eastern Visayas State University<br>Automated verification message — please do not reply.
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
HTML;
    }
    $mail->send();
}
