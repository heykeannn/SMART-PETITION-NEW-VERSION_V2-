<?php require dirname(__DIR__) . '/app/verify_student.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/otpVerify.css')) ?>">
    <title>Student | Code Verification</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
</head>
<body>

    <div class="main">
        <div class="login_card">
            <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo">
            <h2>Verify Your Email</h2>
            <h4>Enter the 6-digit code for <?= e($_SESSION["otp_email"]) ?></h4>
            <div class="userinput"><?php messages($error); ?>
                <form action="otpVerify.php" method="post">
<?= csrf_field() ?>
                    <div class="otp_container">
                        <input type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" autocomplete="one-time-code" required>
                        <input type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" required>
                        <input type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" required>
                        <input type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" required>
                        <input type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" required>
                        <input type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" required>
                    </div>
                        <div class="code_expire">
                            <p>Code expires in <span id="otpTimer" data-expires="<?= (int)$_SESSION["otp_sent_at"] + 300 ?>">05:00</span></p>
                        </div>
                    <div class="clicker">
                        <button type="submit">Verify Code</button>
                    </div>
                    <div class="notReceive_code">
                        <h4>Didn't receive the code?</h4>
                        <button type="submit" name="action" value="resend" formnovalidate id="resend_code">Resend Code</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="backpage">
            <a href="<?= e(url('/student/student_login.php')) ?>">⬅ Back</a>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/otp_copypaste.js')) ?>"></script>
    
</body>
</html>
