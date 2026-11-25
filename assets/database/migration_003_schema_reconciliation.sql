-- Canonical version 2 -> 3. Run through tools/migrate_database.php after backup.
-- No demo records, password resets, table renames, or record deletion.
ALTER TABLE users ADD COLUMN IF NOT EXISTS must_change_password
    BOOLEAN NOT NULL DEFAULT FALSE AFTER auth_version;

-- The runner records version 3 only after verifying the final structure.
