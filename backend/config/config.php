<?php
// backend/config/config.php

define('DB_HOST', 'localhost');
define('DB_NAME', 'skill_job_portal');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('BASE_URL', 'http://localhost/jobportal');
define('UPLOAD_PATH', __DIR__ . '/../../uploads/');
define('UPLOAD_URL', BASE_URL . '/uploads/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB

define('JWT_SECRET', 'change_this_to_a_strong_secret_key_32chars');
define('JWT_EXPIRY', 86400 * 7); // 7 days

define('SKILL_WEIGHT', 0.60);
define('EXPERIENCE_WEIGHT', 0.20);
define('LOCATION_WEIGHT', 0.10);
define('SALARY_WEIGHT', 0.10);

// Error reporting (set to 0 in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CORS headers for API
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}