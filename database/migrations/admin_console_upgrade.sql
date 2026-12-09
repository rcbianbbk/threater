-- Optional manual upgrade for the admin dashboard additions; db.php also applies these migrations automatically.
-- db.php also applies these migrations automatically during application startup.

SET @username_column_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'username') = 0,
    'ALTER TABLE users ADD COLUMN username VARCHAR(50) DEFAULT NULL',
    'SELECT 1'
);
PREPARE username_column_stmt FROM @username_column_ddl;
EXECUTE username_column_stmt;
DEALLOCATE PREPARE username_column_stmt;

SET @role_column_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role') = 0,
    'ALTER TABLE users ADD COLUMN role VARCHAR(30) NOT NULL DEFAULT ''member''',
    'SELECT 1'
);
PREPARE role_column_stmt FROM @role_column_ddl;
EXECUTE role_column_stmt;
DEALLOCATE PREPARE role_column_stmt;

SET @account_status_column_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'account_status') = 0,
    'ALTER TABLE users ADD COLUMN account_status VARCHAR(20) NOT NULL DEFAULT ''active''',
    'SELECT 1'
);
PREPARE account_status_column_stmt FROM @account_status_column_ddl;
EXECUTE account_status_column_stmt;
DEALLOCATE PREPARE account_status_column_stmt;

UPDATE users
SET username = CONCAT('member', id)
WHERE username IS NULL OR TRIM(username) = '';

SET @username_duplicates = (
    SELECT COUNT(*) FROM (
        SELECT username
        FROM users
        WHERE username IS NOT NULL AND TRIM(username) <> ''
        GROUP BY username
        HAVING COUNT(*) > 1
    ) AS duplicate_usernames
);

SET @username_index_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uq_users_username') = 0
    AND @username_duplicates = 0,
    'ALTER TABLE users ADD UNIQUE INDEX uq_users_username (username)',
    'SELECT 1'
);
PREPARE username_index_stmt FROM @username_index_ddl;
EXECUTE username_index_stmt;
DEALLOCATE PREPARE username_index_stmt;

CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    user_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @admin_user_id_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'user_id') = 0,
    'ALTER TABLE admins ADD COLUMN user_id INT DEFAULT NULL',
    'SELECT 1'
);
PREPARE admin_user_id_stmt FROM @admin_user_id_ddl;
EXECUTE admin_user_id_stmt;
DEALLOCATE PREPARE admin_user_id_stmt;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    message TEXT NOT NULL,
    type VARCHAR(50) NOT NULL DEFAULT 'announcement',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notifications_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_audit_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    actor VARCHAR(100) NOT NULL,
    action VARCHAR(40) NOT NULL,
    target_user_id INT DEFAULT NULL,
    target_name VARCHAR(100) DEFAULT NULL,
    target_email VARCHAR(100) DEFAULT NULL,
    details TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_admin_audit_action_created (action, created_at),
    INDEX idx_admin_audit_target (target_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Only when no admin account already exists, promote a trusted registered account:
-- UPDATE users SET role = 'admin', account_status = 'active' WHERE email = 'trusted-admin@example.com';
