<?php
// Copy this file to config.php, then set private values for this installation.
define('JY_DB_HOST', '127.0.0.1');
define('JY_DB_NAME', 'jy_trading_journal');
define('JY_DB_USER', 'jy_trading_journal');
define('JY_DB_PASS', 'CHANGE_ME_DATABASE_PASSWORD');

// Generate a unique random value and set the same token in InpApiToken in the EA.
define('JY_API_TOKEN', 'CHANGE_ME_WITH_A_LONG_RANDOM_TOKEN');

date_default_timezone_set('Asia/Jakarta');

function jy_get_db() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . JY_DB_HOST . ";port=3306;dbname=" . JY_DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $pdo = new PDO($dsn, JY_DB_USER, JY_DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode([
                'status' => 'error',
                'message' => 'DB Error: ' . $e->getMessage()
            ]));
        }
    }
    return $pdo;
}
