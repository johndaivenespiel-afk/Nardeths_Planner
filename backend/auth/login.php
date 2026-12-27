<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/credentials.php';
require_method('POST');
start_secure_session();
require_csrf();
$data = request_data();
$email = strtolower(trim((string)($data['email'] ?? '')));
$password = (string)($data['password'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') json_response(['error' => 'Enter your email and password.'], 422);
try {
    $user = authenticate_user($email, $password);
    if (!$user) json_response(['error' => 'Email or password is incorrect.'], 401);
    session_regenerate_id(true);
    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([(int)$user['id']]);
    $_SESSION['user'] = authenticated_session_user($user);
    json_response(['ok' => true, 'role' => $user['role'], 'redirect' => $user['role'] === 'admin' ? 'Admin-dashboard.html' : 'index.html', 'csrf_token' => csrf_token()]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_response(['error' => 'Login is temporarily unavailable.'], 500);
}
