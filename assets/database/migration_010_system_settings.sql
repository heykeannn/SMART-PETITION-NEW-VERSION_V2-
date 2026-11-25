-- Persistent application settings. Safe to apply once to an existing installation.
CREATE TABLE system_settings (
 setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
 setting_value VARCHAR(255) NOT NULL,
 updated_by INT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (updated_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

-- Enabled preserves the existing restricted registration policy on deployment.
INSERT INTO system_settings (setting_key, setting_value)
VALUES ('require_evsu_email', '1');

INSERT INTO schema_versions (version) VALUES (10);
