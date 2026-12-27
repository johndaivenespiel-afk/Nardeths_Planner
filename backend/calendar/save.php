<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('POST');
$user = require_user('admin');
require_csrf();
$data = request_data();

$activityId = isset($data['activity_id']) && $data['activity_id'] !== ''
    ? positive_int($data['activity_id'])
    : null;
$title = trim((string) ($data['title'] ?? ''));
$description = trim((string) ($data['description'] ?? ''));
$location = trim((string) ($data['location'] ?? ''));
$categoryId = positive_int($data['category_id'] ?? null);
$bookingId = ($data['booking_id'] ?? '') === '' || ($data['booking_id'] ?? null) === null
    ? null
    : positive_int($data['booking_id']);
$activityDate = (string) ($data['activity_date'] ?? '');
$startTime = (string) ($data['start_time'] ?? '');
$endTime = (string) ($data['end_time'] ?? '');
$status = (string) ($data['status'] ?? 'scheduled');
$dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $activityDate);

if (!$categoryId || $title === '' || mb_strlen($title) > 160
    || mb_strlen($description) > 5000 || mb_strlen($location) > 255
    || !$dateObject || $dateObject->format('Y-m-d') !== $activityDate
    || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime)
    || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTime)
    || $endTime <= $startTime
    || !in_array($status, ['scheduled','ongoing','completed','cancelled'], true)
    || (array_key_exists('activity_id', $data) && $data['activity_id'] !== '' && !$activityId)
    || (($data['booking_id'] ?? '') !== '' && ($data['booking_id'] ?? null) !== null && !$bookingId)) {
    json_response(['error' => 'Enter a title, category, valid date, a start and end time (end after start), and a valid activity status.'], 422);
}

$pdo = db();
$categoryStatement = $pdo->prepare('SELECT category_id FROM activity_categories WHERE category_id=?');
$categoryStatement->execute([$categoryId]);
if (!$categoryStatement->fetchColumn()) json_response(['error' => 'Choose an existing activity category.'], 422);
if ($bookingId !== null) {
    $bookingStatement = $pdo->prepare('SELECT booking_id FROM bookings WHERE booking_id=? AND is_sample=0');
    $bookingStatement->execute([$bookingId]);
    if (!$bookingStatement->fetchColumn()) json_response(['error' => 'The selected customer booking was not found.'], 422);
}

try {
    if ($activityId !== null) {
        $exists = $pdo->prepare('SELECT activity_id FROM calendar_activities WHERE activity_id=?');
        $exists->execute([$activityId]);
        if (!$exists->fetchColumn()) json_response(['error' => 'Activity was not found.'], 404);
        $pdo->prepare(
            'UPDATE calendar_activities
             SET title=?,description=?,category_id=?,booking_id=?,activity_date=?,start_time=?,end_time=?,location=?,status=?
             WHERE activity_id=?'
        )->execute([
            $title, $description ?: null, $categoryId, $bookingId, $activityDate,
            $startTime . ':00', $endTime . ':00', $location ?: null, $status, $activityId,
        ]);
        json_response(['ok' => true, 'activity_id' => $activityId, 'updated' => true]);
    }

    $pdo->prepare(
        'INSERT INTO calendar_activities
         (title,description,category_id,booking_id,activity_date,start_time,end_time,location,status,created_by)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $title, $description ?: null, $categoryId, $bookingId, $activityDate,
        $startTime . ':00', $endTime . ':00', $location ?: null, $status, (int) $user['id'],
    ]);
    json_response(['ok' => true, 'activity_id' => (int) $pdo->lastInsertId(), 'created' => true], 201);
} catch (Throwable $error) {
    error_log($error->getMessage());
    json_response(['error' => 'Activity could not be saved.'], 500);
}
