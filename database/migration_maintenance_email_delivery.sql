-- Additive, idempotent migration: track owner Gmail delivery status on maintenance_requests
-- Safe to run multiple times on MariaDB / MySQL 8+

SET @db := DATABASE();

SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'maintenance_requests' AND COLUMN_NAME = 'notified_email'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN notified_email VARCHAR(191) NULL AFTER priority'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'maintenance_requests' AND COLUMN_NAME = 'email_status'
        ),
        'SELECT 1',
        "ALTER TABLE maintenance_requests ADD COLUMN email_status ENUM('pending', 'sent', 'queued_local', 'failed') NOT NULL DEFAULT 'pending' AFTER notified_email"
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'maintenance_requests' AND COLUMN_NAME = 'email_sent_at'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN email_sent_at TIMESTAMP NULL AFTER email_status'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Backfill notified_email for existing repair tickets from their property owner
UPDATE maintenance_requests t
JOIN leases l ON l.lease_id = t.lease_id
JOIN rooms r ON r.room_id = l.room_id
JOIN properties p ON p.property_id = r.property_id
JOIN users o ON o.user_id = p.landlord_id
SET t.notified_email = o.email
WHERE t.notified_email IS NULL;
