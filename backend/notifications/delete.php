<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_method('POST');
$user = require_user();
require_csrf();

$data = request_data();
$notificationId = positive_int($data['notification_id'] ?? null);
if (!$notificationId) {
    json_response(['error' => 'Select a notification.'], 422);
}

$statement = db()->prepare(
    'DELETE FROM notifications
     WHERE notification_id=? AND recipient_user_id=?'
);
$statement->execute([$notificationId, (int) $user['id']]);

if (!$statement->rowCount()) {
    json_response(['error' => 'Notification not found.'], 404);
}

json_response(['ok' => true]);
