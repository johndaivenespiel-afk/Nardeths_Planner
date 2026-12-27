<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
require_user('admin');
require_csrf();
$id=positive_int(request_data()['booking_id']??null);
if (!$id) json_response(['error'=>'Provide a valid booking ID.'],422);
try { $stmt=db()->prepare('DELETE FROM bookings WHERE booking_id=?'); $stmt->execute([$id]); if(!$stmt->rowCount()) json_response(['error'=>'Booking was not found.'],404); json_response(['ok'=>true]); }
catch(PDOException $e) { if($e->getCode()==='23000') json_response(['error'=>'Bookings with payment records cannot be deleted; retain the financial audit trail.'],409); error_log($e->getMessage()); json_response(['error'=>'Booking could not be deleted.'],500); }
