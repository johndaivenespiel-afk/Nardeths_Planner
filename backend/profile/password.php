<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_method('POST');
$user = require_user();
require_csrf();

$data = request_data();
$currentPassword = (string) ($data['current_password'] ?? '');
$newPassword = (string) ($data['new_password'] ?? '');

if ($currentPassword === '' || strlen($newPassword) < 8 || strlen($newPassword) > 72) {
    json_response([
        'error' => 'Enter your current password and a new password between 8 and 72 characters.',
    ], 422);
}

$statement = db()->prepare('SELECT password_hash FROM users WHERE id=?');
$statement->execute([(int) $user['id']]);
$passwordHash = $statement->fetchColumn();

if (!$passwordHash || !password_verify($currentPassword, $passwordHash)) {
    json_response(['error' => 'Current password is incorrect.'], 422);
}

db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([
    password_hash($newPassword, PASSWORD_DEFAULT),
    (int) $user['id'],
]);

json_response(['ok' => true, 'message' => 'Password changed.']);
