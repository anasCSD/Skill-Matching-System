<?php
// backend/config/Database.php

class Database {
    private static ?PDO $instance = null;

    public static function getInstance(): PDO {
        if (self::$instance === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                http_response_code(500);
                die(json_encode(['success' => false, 'message' => 'Database connection failed']));
            }
        }
        return self::$instance;
    }
}

// Convenience function
function db(): PDO {
    return Database::getInstance();
}

function respond(bool $success, mixed $data = null, string $message = '', int $code = 200): never {
    http_response_code($code);
    $payload = ['success' => $success];
    if ($message) $payload['message'] = $message;
    if ($data !== null) $payload['data'] = $data;
    echo json_encode($payload);
    exit;
}

function respondError(string $message, int $code = 400): never {
    respond(false, null, $message, $code);
}