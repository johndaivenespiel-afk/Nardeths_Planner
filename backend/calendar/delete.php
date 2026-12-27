<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('POST');
require_user('admin');
require_csrf();
$data = request_data();
$activityId = positive_int($data['activity_id'] ?? null);
if (!$activityId) json_response(['error' => 'Provide a valid activity ID.'], 422);

$statement = db()->prepare('DELETE FROM calendar_activities WHERE activity_id=?');
$statement->execute([$activityId]);
if ($statement->rowCount() === 0) json_response(['error' => 'Activity was not found.'], 404);
json_response(['ok' => true, 'deleted' => true]);
