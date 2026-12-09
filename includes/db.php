<?php
/**
 * Returns one shared PDO connection (prepared statements everywhere).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // real prepared statements
            ]);
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            $detail = APP_DEBUG ? '<pre>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>' : '';
            exit('<h2 style="font-family:sans-serif">Database connection failed</h2>'
               . '<p style="font-family:sans-serif">Make sure MySQL is running in XAMPP, that you imported '
               . '<code>database/schema.sql</code>, and that <code>config/config.php</code> has the right credentials.</p>'
               . $detail);
        }
    }
    return $pdo;
}
