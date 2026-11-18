<?php
/**
 * Database & Application Configuration
 * Database: gstvv2 on localhost
 */

declare(strict_types=1);

// Application Timezone
date_default_timezone_set('Asia/Kolkata');

// Database Credentials
define('DB_HOST', 'localhost');
define('DB_NAME', 'gstvv2');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Google Analytics Service Account Credentials & Property
define('GA_CREDENTIALS_FILE', __DIR__ . '/google-analytics.json');
define('GA4_PROPERTY_ID', '317253838');

/**
 * Get a shared PDO database connection instance.
 *
 * @return PDO
 * @throws PDOException
 */
function getDb(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ];

        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }

    return $pdo;
}
