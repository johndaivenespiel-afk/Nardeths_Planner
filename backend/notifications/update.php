<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_method('POST');
$user = require_user();
require_csrf();

$data = request_data();
$pdo = db();

if (!empty($data['all'])) {
    $statement = $pdo->prepare(
        'UPDATE notifications SET is_read=1
         WHERE recipient_user_id=? AND is_read=0'
    );
    $statement->execute([(int) $user['id']]);
    json_response(['ok' => true]);
}

$notificationId = positive_int($data['notification_id'] ?? null);
if (!$notificationId) {
    json_response(['error' => 'Select a notification.'], 422);
}

$statement = $pdo->prepare(
    'UPDATE notifications SET is_read=1
     WHERE notification_id=? AND recipient_user_id=?'
);
$statement->execute([$notificationId, (int) $user['id']]);

if (!$statement->rowCount()) {
    $checkStatement = $pdo->prepare(
        'SELECT 1 FROM notifications
         WHERE notification_id=? AND recipient_user_id=?'
    );
    $checkStatement->execute([$notificationId, (int) $user['id']]);
    if (!$checkStatement->fetchColumn()) {
        json_response(['error' => 'Notification not found.'], 404);
    }
}

json_response(['ok' => true]);
