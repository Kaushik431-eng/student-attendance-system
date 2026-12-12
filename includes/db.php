<?php
/**
 * db.php - returns one shared PDO connection.
 * PDO + prepared statements protect the whole project from SQL injection.
 */
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;                        // keeps the connection between calls
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // throw errors as exceptions
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // rows as associative arrays
                PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            die('Database connection failed. Start MySQL, import database/schema.sql and check includes/config.php.');
        }
    }
    return $pdo;
}
