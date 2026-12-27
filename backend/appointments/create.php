<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
$user = require_user('customer');
require_csrf();
$data = request_data();

$date = (string)($data['appointment_date'] ?? '');
$time = (string)($data['appointment_time'] ?? '');
$purpose = (string)($data['appointment_purpose'] ?? '');
$customPurpose = trim((string)($data['appointment_purpose_custom'] ?? ''));
$method = (string)($data['appointment_type'] ?? '');
$guests = positive_int($data['estimated_guests'] ?? null);
$phone = trim((string)($data['contact_number'] ?? ''));
$message = trim((string)($data['customer_message'] ?? ''));
$timezone = new DateTimeZone('Asia/Manila');
$dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
$timeValue = DateTimeImmutable::createFromFormat('!H:i', $time, $timezone);
$requestedAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, $timezone);
$now = new DateTimeImmutable('now', $timezone);
$validPurpose = ['wedding_consultation','catering_inquiry','decoration_consultation','package_inquiry','event_planning','other'];

if (!$dateValue || $dateValue->format('Y-m-d') !== $date) json_response(['error'=>'Choose a valid appointment date.'],422);
if (!$timeValue || $timeValue->format('H:i') !== $time || !$requestedAt || $requestedAt->format('Y-m-d H:i') !== $date . ' ' . $time) json_response(['error'=>'Choose a valid appointment time.'],422);
if ($requestedAt <= $now) json_response(['error'=>'Choose a date and time in the future.'],422);
if (!in_array($purpose,$validPurpose,true)) json_response(['error'=>'Choose an appointment purpose.'],422);
if ($purpose === 'other') {
    if ($customPurpose === '' || mb_strlen($customPurpose) > 120) json_response(['error'=>'Enter a custom appointment purpose between 1 and 120 characters.'],422);
} else {
    $customPurpose = null;
}
if (!in_array($method,['in_person','online'],true)) json_response(['error'=>'Choose a consultation method.'],422);
if (!$guests || $guests > 500) json_response(['error'=>'Enter an estimated guest count from 1 to 500.'],422);
if (strlen($phone) < 7 || strlen($phone) > 30) json_response(['error'=>'Enter a contact number between 7 and 30 characters.'],422);
if (strlen($message) > 5000) json_response(['error'=>'Keep the additional message under 5,000 characters.'],422);

$pdo = db();
$lockName = 'nardeth_appt_' . $date;
$locked = false;
try {
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    $locked = (int)$lock->fetchColumn() === 1;
    if (!$locked) json_response(['error' => 'The schedule is being updated. Please submit again.'], 409);

    $conflict = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date=? AND appointment_time=? AND status='approved'");
    $conflict->execute([$date, $time . ':00']);
    if ((int)$conflict->fetchColumn() > 0) json_response(['error' => 'An appointment is already confirmed for that date and time. Please choose another time.'], 409);

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE customers SET phone=? WHERE customer_id=?')->execute([$phone, (int)$user['customer_id']]);
    $reference = 'APT-' . strtoupper(bin2hex(random_bytes(5)));
    $stmt = $pdo->prepare("INSERT INTO appointments (customer_id,reference_number,appointment_purpose,appointment_purpose_custom,contact_number,appointment_date,appointment_time,appointment_type,event_type,estimated_guests,customer_message,status) VALUES (?,?,?,?,?,?,?,?,'other',?,?,'pending')");
    $stmt->execute([(int)$user['customer_id'],$reference,$purpose,$customPurpose,$phone,$date,$time . ':00',$method,$guests,$message ?: null]);
    $appointmentId = (int)$pdo->lastInsertId();

    $adminNotice = $pdo->prepare("INSERT INTO notifications (recipient_user_id,appointment_id,title,message,notification_type) VALUES (?,?,'New appointment request',?,'appointment_submitted')");
    $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $adminId) $adminNotice->execute([(int)$adminId,$appointmentId,'A customer submitted appointment ' . $reference . '.']);
    $pdo->prepare("INSERT INTO notifications (recipient_user_id,appointment_id,title,message,notification_type) VALUES (?,?, 'Appointment request received', ?, 'appointment_submitted')")
        ->execute([(int)$user['id'],$appointmentId,'Your appointment request ' . $reference . ' was submitted successfully.']);
    $pdo->commit();
    json_response(['ok'=>true,'reference_number'=>$reference,'status'=>'pending'],201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    json_response(['error'=>'Appointment could not be saved. Please try again.'],500);
} finally {
    if ($locked) $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($lockName) . ')');
}
