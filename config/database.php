<?php
/**
 * SIRNET.NET - Configuración de Base de Datos
 * Usa variables de entorno para producción (Railway/Render)
 */

define('DB_HOST', getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: 'yamabiko.proxy.rlwy.net');
define('DB_PORT', getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: '46749');
define('DB_NAME', getenv('DB_NAME') ?: getenv('MYSQLDATABASE') ?: 'railway');
define('DB_USER', getenv('DB_USER') ?: getenv('MYSQLUSER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: getenv('MYSQLPASSWORD') ?: '');
define('DB_CHARSET', 'utf8mb4');

define('SITE_URL', getenv('SITE_URL') ?: 'http://localhost');
define('SITE_NAME', 'SIRNET.NET');
define('BASE_PATH', '');

date_default_timezone_set('America/Bogota');

function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
        } catch (PDOException $e) {
            die("Error de conexión: " . $e->getMessage());
        }
    }
    return $pdo;
}
