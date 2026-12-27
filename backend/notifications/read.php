<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$user = require_user();
$userId = (int) $user['id'];

$notificationStatement = db()->prepare(
    'SELECT notification_id,booking_id,appointment_id,title,message,
            notification_type,is_read,is_sample,created_at
     FROM notifications
     WHERE recipient_user_id=?' . (($user['role'] ?? '') === 'admin' ? '' : ' AND is_sample=0') . '
     ORDER BY created_at DESC,notification_id DESC'
);
$notificationStatement->execute([$userId]);
$notifications = $notificationStatement->fetchAll();

$countStatement = db()->prepare(
    'SELECT COUNT(*) FROM notifications
     WHERE recipient_user_id=? AND is_read=0 AND is_sample=0'
);
$countStatement->execute([$userId]);
$unreadCount = (int) $countStatement->fetchColumn();

json_response([
    'notifications' => $notifications,
    'unread_count' => $unreadCount,
]);
