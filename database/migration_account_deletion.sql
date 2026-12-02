-- Additive, idempotent migration: email verification codes for student/landlord self-deletion
-- and nullable audit_logs.actor_id (ON DELETE SET NULL) so immutable audit history survives account deletion.
-- Safe to run multiple times on MariaDB / MySQL 8+

CREATE TABLE IF NOT EXISTS account_deletion_codes (
    code_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_deletion_code_user (user_id, expires_at),
    CONSTRAINT fk_deletion_code_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET @db := DATABASE();

-- Drop fk_audit_actor if it exists without ON DELETE SET NULL
SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = @db
              AND TABLE_NAME = 'audit_logs'
              AND CONSTRAINT_NAME = 'fk_audit_actor'
              AND DELETE_RULE <> 'SET NULL'
        ),
        'ALTER TABLE audit_logs DROP FOREIGN KEY fk_audit_actor',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Allow NULL in audit_logs.actor_id when an account is permanently deleted
SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db
              AND TABLE_NAME = 'audit_logs'
              AND COLUMN_NAME = 'actor_id'
              AND IS_NULLABLE = 'NO'
        ),
        'ALTER TABLE audit_logs MODIFY COLUMN actor_id BIGINT UNSIGNED NULL',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Re-add fk_audit_actor with ON DELETE SET NULL if missing
SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = @db
              AND TABLE_NAME = 'audit_logs'
              AND CONSTRAINT_NAME = 'fk_audit_actor'
        ),
        'SELECT 1',
        'ALTER TABLE audit_logs ADD CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(user_id) ON DELETE SET NULL'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
