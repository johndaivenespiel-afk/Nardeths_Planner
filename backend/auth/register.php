<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
start_secure_session();
require_csrf();
$data = request_data();
$name = trim((string)($data['full_name'] ?? ''));
$email = strtolower(trim((string)($data['email'] ?? '')));
$password = (string)($data['password'] ?? '');
if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 72) {
    json_response(['error' => 'Enter a valid name and email, and a password between 8 and 72 characters.'], 422);
}
try {
    $pdo = db();
    $pdo->beginTransaction();
    $username='customer'.bin2hex(random_bytes(6));
    $stmt = $pdo->prepare('INSERT INTO users (email, username, password_hash, role) VALUES (?, ?, ?, \'customer\')');
    $stmt->execute([$email, $username, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();
    $stmt = $pdo->prepare('INSERT INTO customers (user_id, full_name) VALUES (?, ?)');
    $stmt->execute([$userId, $name]);
    $customerId = (int)$pdo->lastInsertId();
    $admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);
    $notice=$pdo->prepare("INSERT INTO notifications (recipient_user_id,title,message,notification_type) VALUES (?, 'New customer registration', ?, 'customer_registered')");
    foreach($admins as $adminId)$notice->execute([(int)$adminId, $name.' created a customer account.']);
    $pdo->commit();
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => $userId, 'customer_id' => $customerId, 'email' => $email, 'role' => 'customer', 'name' => $name];
    json_response(['ok' => true, 'redirect' => 'index.html', 'csrf_token' => csrf_token()], 201);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if ($e->getCode() === '23000') json_response(['error' => 'An account with that email already exists.'], 409);
    error_log($e->getMessage());
    json_response(['error' => 'Registration could not be completed.'], 500);
}
