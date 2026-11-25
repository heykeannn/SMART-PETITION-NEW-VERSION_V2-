-- Apply once to the existing application database before deploying student registration.
-- Existing accounts, OTP rows, primary keys and foreign keys are retained.
ALTER TABLE student_otps
    MODIFY student_id INT NULL,
    ADD COLUMN email VARCHAR(254) NULL AFTER student_id,
    ADD COLUMN purpose ENUM('login','registration') NOT NULL DEFAULT 'login' AFTER email,
    ADD INDEX idx_otp_registration_email (email, purpose);
