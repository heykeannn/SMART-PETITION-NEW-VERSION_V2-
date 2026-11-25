-- Separate password recovery from login/registration without new tables or data loss.
ALTER TABLE student_otps
    MODIFY purpose ENUM('login','registration','password_reset') NOT NULL DEFAULT 'login';
