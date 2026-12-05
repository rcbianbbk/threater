<?php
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
    return $connection;
}
