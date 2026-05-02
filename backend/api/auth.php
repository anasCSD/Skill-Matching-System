<?php
// backend/api/auth.php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/Auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

match (true) {
    $method === 'POST' && $action === 'register' => register($body),
    $method === 'POST' && $action === 'login'    => login($body),
    $method === 'POST' && $action === 'logout'   => logout(),
    $method === 'GET'  && $action === 'me'       => getMe(),
    default => respondError('Invalid action', 404),
};

function register(array $data): void {
    $email    = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    $role     = $data['role'] ?? 'candidate';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respondError('Invalid email');
    if (strlen($password) < 8) respondError('Password must be at least 8 characters');
    if (!in_array($role, ['candidate', 'employer', 'institute'])) respondError('Invalid role');

    $db = db();

    // Check duplicate
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) respondError('Email already registered');

    // Create user
    $hash = Auth::hashPassword($password);
    $stmt = $db->prepare("INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)");
    $stmt->execute([$email, $hash, $role]);
    $userId = (int)$db->lastInsertId();

    // Create profile stub
    if ($role === 'candidate') {
        $name = trim($data['full_name'] ?? '') ?: 'Candidate';
        $stmt = $db->prepare("INSERT INTO candidate_profiles (user_id, full_name) VALUES (?, ?)");
        $stmt->execute([$userId, $name]);
    }

    $token = Auth::generateToken(['user_id' => $userId, 'role' => $role, 'email' => $email]);
    respond(true, ['token' => $token, 'role' => $role, 'user_id' => $userId], 'Registration successful', 201);
}

function login(array $data): void {
    $email    = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    if (!$email || !$password) respondError('Email and password required');

    $db = db();
    $stmt = $db->prepare("SELECT id, password_hash, role, is_active FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !Auth::verifyPassword($password, $user['password_hash'])) {
        respondError('Invalid credentials', 401);
    }

    if (!$user['is_active']) respondError('Account is deactivated', 403);

    // Update last login
    $db->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([$user['id']]);

    $token = Auth::generateToken([
        'user_id' => $user['id'],
        'role'    => $user['role'],
        'email'   => $email,
    ]);

    respond(true, [
        'token'   => $token,
        'role'    => $user['role'],
        'user_id' => $user['id'],
    ], 'Login successful');
}

function logout(): void {
    // Stateless JWT - client discards token
    respond(true, null, 'Logged out');
}

function getMe(): void {
    $payload = Auth::requireAuth();
    $db = db();

    $stmt = $db->prepare("SELECT id, email, role, is_active, created_at FROM users WHERE id = ?");
    $stmt->execute([$payload['user_id']]);
    $user = $stmt->fetch();

    if (!$user) respondError('User not found', 404);

    if ($user['role'] === 'candidate') {
        $stmt2 = $db->prepare("SELECT * FROM candidate_profiles WHERE user_id = ?");
        $stmt2->execute([$user['id']]);
        $user['profile'] = $stmt2->fetch();
    }

    respond(true, $user);
}