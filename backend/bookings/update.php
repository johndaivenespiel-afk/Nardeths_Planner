<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
require_user('admin');
require_csrf();
$d=request_data(); $id=positive_int($d['booking_id']??null); $status=$d['status']??''; $due=$d['payment_due_date']??null;
$reason=trim((string)($d['decline_reason']??''));
$dueDateLabel='No payment due date has been set.';
if ($due===null || $due==='') {
    $due=null;
} elseif (!is_string($due) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$due)) {
    json_response(['error'=>'Provide a valid payment due date.'],422);
} else {
    $dueDate=DateTimeImmutable::createFromFormat('!Y-m-d',$due);
    if (!$dueDate || $dueDate->format('Y-m-d')!==$due) json_response(['error'=>'Provide a valid payment due date.'],422);
    $dueDateLabel=$dueDate->format('F j, Y');
}
if (!$id || !in_array($status,['pending','approved','declined','completed','cancelled'],true) || strlen($reason)>500) json_response(['error'=>'Provide a booking, valid status, optional decline reason, and optional valid due date.'],422);
try {
    $pdo=db(); $pdo->beginTransaction();
    $stmt=$pdo->prepare('SELECT b.customer_id,c.user_id AS customer_user_id,b.status,b.payment_due_date,b.is_sample FROM bookings b JOIN customers c ON c.customer_id=b.customer_id WHERE b.booking_id=? FOR UPDATE'); $stmt->execute([$id]); $booking=$stmt->fetch();
    if (!$booking) { $pdo->rollBack(); json_response(['error'=>'Booking was not found.'],404); }
    $previous=$booking['status'];
    $previousDueDate=$booking['payment_due_date'] ?: null;
    $dueDateChanged=$due!==$previousDueDate;
    $declineReason=$status==='declined' ? ($reason ?: null) : null;
    $pdo->prepare('UPDATE bookings SET status=?,payment_due_date=?,decline_reason=? WHERE booking_id=?')->execute([$status,$due ?: null,$declineReason,$id]);
    $approvalNoticeNeeded=$status==='approved' && ($previous!=='approved' || $dueDateChanged);
    $declineNoticeNeeded=$status==='declined' && $previous!=='declined';
    if ($approvalNoticeNeeded || $declineNoticeNeeded) {
        if ($status==='approved') {
            if ($previous==='approved') {
                $title='Payment due date updated';
                $message='Your booking remains approved. ' . $dueDateLabel;
            } else {
                $title='Booking Approved!';
                $message='Good news! Your booking has been approved by the administrator. ' . $dueDateLabel . ' Please check your booking details for more information.';
            }
            $type='booking_approved';
        } else {
            $title='Booking Declined'; $message='Unfortunately, your booking has been declined by the administrator. Please check your booking details for more information.';
            if ($declineReason) $message .= ' Reason: ' . $declineReason;
            $type='booking_declined';
        }
        $pdo->prepare('INSERT INTO notifications (recipient_user_id,booking_id,title,message,notification_type,is_sample) VALUES (?,?,?,?,?,?)')->execute([(int)$booking['customer_user_id'],$id,$title,$message,$type,(int)$booking['is_sample']]);
    }
    $pdo->commit(); json_response(['ok'=>true,'status'=>$status,'status_changed'=>$status!==$previous]);
} catch (Throwable $e) { if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack(); error_log($e->getMessage()); json_response(['error'=>'Booking update could not be saved.'],500); }
