<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function format_registration_otp_email(PHPMailer $mail, string $otp): void {
    $title = 'Smart Petitioned Subject Management System';
    $message = 'Use the verification code below to complete your EVSU Student Petition Portal account registration.';
    // request_otp() sets expires_at to the issue time plus 300 seconds.
    $expiry = 'This verification code expires in 5 minutes.';
    $security = 'For your security, never share this verification code with anyone.';
    $ignore = 'If you did not request this verification, you may safely ignore this email.';
    $footer = 'Automated verification message — please do not reply.';
    $logoUrl = env('EMAIL_LOGO_URL');
    if (!filter_var($logoUrl, FILTER_VALIDATE_URL) || strcasecmp((string)parse_url($logoUrl, PHP_URL_SCHEME), 'https') !== 0) {
        throw new RuntimeException('Configure EMAIL_LOGO_URL with a permanent HTTPS logo URL.');
    }
    $escapedLogoUrl = htmlspecialchars($logoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mail->isHTML(true);
    $mail->Subject = 'Your EVSU student registration verification code';
    $mail->AltBody = "A registration verification was requested for your EVSU Petition System account. This message contains a single-use verification code.\n\n$title\n\nOne Step Away!\nHello, Student!\n$message\n\nVerification code: $otp\n$expiry\n\n$security\n$ignore\n\n$title\nEastern Visayas State University\n$footer";

    $code = htmlspecialchars($otp, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mail->Body = <<<HTML
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Student registration verification</title>
<style>
@media only screen and (max-width:600px) {
  .email-shell { width:100% !important; max-width:100% !important; }
  .email-pad { padding-left:18px !important; padding-right:18px !important; }
  .email-title { font-size:24px !important; line-height:30px !important; }
  .otp-code { font-size:32px !important; letter-spacing:5px !important; }
}
</style></head>
<body style="margin:0;padding:0;width:100%;background:#fff;font-family:Arial,Helvetica,sans-serif;color:#302a29;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">
<div style="display:none!important;max-height:0;max-width:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;">A registration verification was requested for your EVSU Petition System account.&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#fff" style="width:100%;border-collapse:collapse;table-layout:fixed;"><tr><td align="center" style="padding:0;">
<!--[if mso]><table role="presentation" width="560" cellspacing="0" cellpadding="0" border="0"><tr><td><![endif]-->
<table role="presentation" class="email-shell" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:560px;border-collapse:collapse;table-layout:fixed;font-family:Arial,Helvetica,sans-serif;">
<tr><td class="email-pad" bgcolor="#8b1210" style="padding:16px 20px;overflow-wrap:anywhere;word-break:break-word;">
  <table role="presentation" cellspacing="0" cellpadding="0"><tr>
    <td valign="middle"><img src="$escapedLogoUrl" width="55" height="55" alt="EVSU" style="display:block;width:55px;height:55px;object-fit:contain;color:#fff;"></td>
    <td valign="middle" style="padding-left:10px;color:#fff;font-size:18px;line-height:24px;font-weight:bold;overflow-wrap:anywhere;word-break:break-word;">$title</td>
  </tr></table>
</td></tr>
<tr><td class="email-pad" style="padding:28px 20px 22px;font-size:16px;line-height:24px;overflow-wrap:anywhere;word-break:break-word;">
  <h1 class="email-title" style="margin:0 0 20px;color:#8b1210;font-size:28px;line-height:34px;">One Step Away!</h1>
  <p style="margin:0 0 8px;"><strong>Hello, Student!</strong></p>
  <p style="margin:0;">$message</p>
</td></tr>
<tr><td align="center" class="email-pad" style="padding:0 12px 18px;">
  <table role="presentation" aria-label="Verification code" cellspacing="0" cellpadding="0" border="0" align="center" style="border-collapse:collapse;margin:0 auto;"><tr><td class="otp-code" align="center" bgcolor="#f7e9e8" style="padding:10px 16px;border-radius:8px;color:#8b1210;font-size:36px;line-height:46px;font-weight:bold;letter-spacing:6px;white-space:nowrap;user-select:text;">$code</td></tr></table>
</td></tr>
<tr><td align="center" class="email-pad" style="padding:0 20px 24px;font-size:14px;line-height:22px;overflow-wrap:anywhere;word-break:break-word;">
  <p style="margin:0;color:#605353;"><span aria-hidden="true">&#9201;</span> $expiry</p>
</td></tr>
<tr><td class="email-pad" style="padding:18px 20px 22px;border-top:1px solid #ecdedd;color:#605353;font-size:14px;line-height:21px;overflow-wrap:anywhere;word-break:break-word;">
  <p style="margin:0 0 8px;">$security</p><p style="margin:0;">$ignore</p>
</td></tr>
<tr><td class="email-pad" bgcolor="#faf5f4" style="padding:18px 20px;color:#605353;font-size:13px;line-height:20px;overflow-wrap:anywhere;word-break:break-word;">
  <strong>$title</strong><br>Eastern Visayas State University<br>$footer
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
HTML;
}
