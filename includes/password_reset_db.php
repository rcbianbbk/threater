<?php
function passwordResetEnsureTables($connection) {
    $connection->query("CREATE TABLE IF NOT EXISTS password_reset_tokens (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_password_reset_token_hash (token_hash),
        INDEX idx_password_reset_user_created (user_id, created_at),
        INDEX idx_password_reset_expiry (expires_at, used_at),
        CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $connection->query("CREATE TABLE IF NOT EXISTS password_reset_requests (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        email_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        ip_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_password_reset_request_email (email_hash, created_at),
        INDEX idx_password_reset_request_ip (ip_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function passwordResetApplicationBaseUrl() {
    $configuredUrl = trim((string)(getenv('APP_BASE_URL') ?: ''));
    if ($configuredUrl !== '') {
        $parts = parse_url($configuredUrl);
        if (!is_array($parts)
            || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new RuntimeException('APP_BASE_URL must be an absolute HTTP or HTTPS URL without credentials, query, or fragment.');
        }
        return rtrim($configuredUrl, '/');
    }

    $host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
    if (preg_match('/^(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:]+\])(?::[0-9]{1,5})?$/', $host) !== 1) {
        throw new RuntimeException('The application host is not valid for a password reset link.');
    }

    $scheme = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off'
        ? 'https'
        : 'http';
    $directory = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
    $directory = $directory === '/' || $directory === '.' ? '' : '/' . trim($directory, '/');
    return $scheme . '://' . $host . $directory;
}

function passwordResetDatabaseConnection() {
    if (!class_exists('mysqli')) {
        throw new RuntimeException('The MySQLi extension is unavailable.');
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $user = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASS') ?: '';
    $database = getenv('DB_NAME') ?: 'theater_app';
    $port = filter_var(getenv('DB_PORT') ?: '3306', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);

    if ($port === false) {
        throw new RuntimeException('DB_PORT is invalid.');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $connection = new mysqli($host, $user, $password, $database, $port);
    $connection->set_charset('utf8mb4');
    passwordResetEnsureTables($connection);
    return $connection;
}
