-- 018: Soft deletion support for student records (Super Admin)
ALTER TABLE students
  ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN deleted_at DATETIME NULL,
  ADD COLUMN deleted_by INT NULL,
  ADD COLUMN deletion_reason VARCHAR(255) NULL;