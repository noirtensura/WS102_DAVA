-- Idempotent migration: replace all Administrator accounts with a single Admin account
-- Email: kimshanelledava@dayon.antique.ph
-- Safe to run multiple times on MariaDB / MySQL 8+

SET @admin_role := (SELECT role_id FROM roles WHERE role_name = 'admin' LIMIT 1);
SET @primary_admin_id := (
    SELECT u.user_id
    FROM users u
    WHERE u.role_id = @admin_role
    ORDER BY (u.email = 'kimshanelledava@dayon.antique.ph') DESC, u.user_id ASC
    LIMIT 1
);

-- Insert primary admin if no admin account exists yet
INSERT INTO users (role_id, email, password_hash, first_name, last_name, phone_number, account_status)
SELECT @admin_role,
       'kimshanelledava@dayon.antique.ph',
       '$2y$10$rU5lT8c2Hqy4Y.dKYMc6.OXCRFJ9UmOrT/o4PppU5Z1RKqIpaUO12',
       'Kim Shanelle',
       'Dava',
       '0917-900-4410',
       'active'
FROM DUAL
WHERE @primary_admin_id IS NULL;

SET @primary_admin_id := (
    SELECT u.user_id
    FROM users u
    WHERE u.role_id = @admin_role
    ORDER BY (u.email = 'kimshanelledava@dayon.antique.ph') DESC, u.user_id ASC
    LIMIT 1
);

-- Update the single primary admin account in-place (preserves immutable audit_logs FKs)
UPDATE users
SET email = 'kimshanelledava@dayon.antique.ph',
    password_hash = '$2y$10$rU5lT8c2Hqy4Y.dKYMc6.OXCRFJ9UmOrT/o4PppU5Z1RKqIpaUO12',
    first_name = 'Kim Shanelle',
    last_name = 'Dava',
    phone_number = '0917-900-4410',
    account_status = 'active'
WHERE user_id = @primary_admin_id;

-- Reassign nullable admin references from any other admin accounts to the single admin
UPDATE landlord_profiles
SET verified_by = @primary_admin_id
WHERE verified_by IN (
    SELECT u.user_id FROM users u WHERE u.role_id = @admin_role AND u.user_id <> @primary_admin_id
);

UPDATE landlord_permits
SET verified_by = @primary_admin_id
WHERE verified_by IN (
    SELECT u.user_id FROM users u WHERE u.role_id = @admin_role AND u.user_id <> @primary_admin_id
);

UPDATE properties
SET approved_by = @primary_admin_id
WHERE approved_by IN (
    SELECT u.user_id FROM users u WHERE u.role_id = @admin_role AND u.user_id <> @primary_admin_id
);

UPDATE reports
SET reviewed_by = @primary_admin_id
WHERE reviewed_by IN (
    SELECT u.user_id FROM users u WHERE u.role_id = @admin_role AND u.user_id <> @primary_admin_id
);

-- Remove all other administrator accounts
DELETE FROM users
WHERE role_id = @admin_role
  AND user_id <> @primary_admin_id
  AND NOT EXISTS (SELECT 1 FROM audit_logs a WHERE a.actor_id = users.user_id);
