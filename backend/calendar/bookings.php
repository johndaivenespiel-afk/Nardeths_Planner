<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('GET');
require_user('admin');

$statement = db()->query(
    "SELECT b.booking_id,b.event_type,
            CASE WHEN b.event_type='others' AND LOCATE('Other event type: ',b.special_requests)>0
              THEN CONCAT('Other: ',SUBSTRING_INDEX(SUBSTRING_INDEX(b.special_requests,'Other event type: ',-1),CHAR(10),1))
              ELSE NULL END AS other_event_type,
            b.event_date,b.event_location,b.status
     FROM bookings b
     WHERE is_sample=0
     ORDER BY event_date DESC,booking_id DESC"
);
json_response(['bookings' => $statement->fetchAll()]);
