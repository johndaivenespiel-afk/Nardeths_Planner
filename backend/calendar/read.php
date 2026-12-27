<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('GET');
require_user('admin');

function calendar_date_parameter(mixed $value, string $label): string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        json_response(['error' => "Provide a valid {$label} date in YYYY-MM-DD format."], 422);
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        json_response(['error' => "Provide a valid {$label} date in YYYY-MM-DD format."], 422);
    }
    return $value;
}

$today = date('Y-m-d');
$defaultStart = date('Y-m-01');
$defaultEnd = date('Y-m-t');
$from = calendar_date_parameter($_GET['from'] ?? $defaultStart, 'start');
$to = calendar_date_parameter($_GET['to'] ?? $defaultEnd, 'end');
$upcomingFrom = calendar_date_parameter($_GET['upcoming_from'] ?? $today, 'upcoming start');
$upcomingTo = calendar_date_parameter($_GET['upcoming_to'] ?? date('Y-m-d', strtotime($today . ' +30 days')), 'upcoming end');
$fromDate = new DateTimeImmutable($from);
$toDate = new DateTimeImmutable($to);
$upcomingStart = new DateTimeImmutable($upcomingFrom);
$upcomingEnd = new DateTimeImmutable($upcomingTo);
if ($fromDate > $toDate || $fromDate->diff($toDate)->days > 400
    || $upcomingStart > $upcomingEnd || $upcomingStart->diff($upcomingEnd)->days > 400) {
    json_response(['error' => 'The requested calendar date range is invalid or too large.'], 422);
}

$pdo = db();
$categories = $pdo->query(
    "SELECT category_id,category_name,category_group
     FROM activity_categories
     ORDER BY FIELD(category_group,'Customer Events','Event Preparation','Business Activities','Appointments'),category_name"
)->fetchAll();

$activitySql =
    "SELECT a.activity_id,a.title,a.description,a.category_id,c.category_name,c.category_group,
            a.booking_id,a.activity_date,a.start_time,a.end_time,a.location,a.status,
            a.created_by,a.created_at,a.updated_at,
            b.event_type AS related_event_type,
            CASE WHEN b.event_type='others' AND LOCATE('Other event type: ',b.special_requests)>0
              THEN CONCAT('Other: ',SUBSTRING_INDEX(SUBSTRING_INDEX(b.special_requests,'Other event type: ',-1),CHAR(10),1))
              ELSE NULL END AS related_other_event_type,
            b.event_date AS related_event_date,
            b.event_location AS related_event_location,b.status AS related_booking_status
     FROM calendar_activities a
     JOIN activity_categories c ON c.category_id=a.category_id
     LEFT JOIN bookings b ON b.booking_id=a.booking_id
     WHERE a.activity_date BETWEEN ? AND ?
     ORDER BY a.activity_date,a.start_time,a.activity_id";
$activityStatement = $pdo->prepare($activitySql);
$activityStatement->execute([$from, $to]);
$activities = $activityStatement->fetchAll();

$bookingSql =
    "SELECT b.booking_id,b.event_type,
            CASE WHEN b.event_type='others' AND LOCATE('Other event type: ',b.special_requests)>0
              THEN CONCAT('Other: ',SUBSTRING_INDEX(SUBSTRING_INDEX(b.special_requests,'Other event type: ',-1),CHAR(10),1))
              ELSE NULL END AS other_event_type,
            b.event_date,b.event_location,b.status
     FROM bookings b
     WHERE b.event_date BETWEEN ? AND ? AND b.is_sample=0
       AND b.status IN ('approved','declined','completed','cancelled')
     ORDER BY b.event_date,b.booking_id";
$bookingStatement = $pdo->prepare($bookingSql);
$bookingStatement->execute([$from, $to]);
$bookings = $bookingStatement->fetchAll();

$appointmentSql =
    "SELECT appointment_id,appointment_purpose,appointment_purpose_custom,
            appointment_date,appointment_time,appointment_type,status
     FROM appointments
     WHERE appointment_date BETWEEN ? AND ? AND is_sample=0
       AND status IN ('pending','approved','declined','completed','cancelled')
     ORDER BY appointment_date,appointment_time,appointment_id";
$appointmentStatement = $pdo->prepare($appointmentSql);
$appointmentStatement->execute([$from, $to]);
$appointments = $appointmentStatement->fetchAll();

$upcomingActivitiesStatement = $pdo->prepare($activitySql);
$upcomingActivitiesStatement->execute([$upcomingFrom, $upcomingTo]);
$upcomingActivities = $upcomingActivitiesStatement->fetchAll();
$upcomingBookingsStatement = $pdo->prepare($bookingSql);
$upcomingBookingsStatement->execute([$upcomingFrom, $upcomingTo]);
$upcomingBookings = $upcomingBookingsStatement->fetchAll();
$upcomingAppointmentsStatement = $pdo->prepare($appointmentSql);
$upcomingAppointmentsStatement->execute([$upcomingFrom, $upcomingTo]);
$upcomingAppointments = $upcomingAppointmentsStatement->fetchAll();

json_response([
    'activities' => $activities,
    'bookings' => $bookings,
    'appointments' => $appointments,
    'upcoming_activities' => $upcomingActivities,
    'upcoming_bookings' => $upcomingBookings,
    'upcoming_appointments' => $upcomingAppointments,
    'categories' => $categories,
    'timezone' => 'local',
]);
