<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
$admin=require_user('admin');
require_csrf();
$d=request_data(); $bookingId=positive_int($d['booking_id']??null); $amount=filter_var($d['amount']??null,FILTER_VALIDATE_FLOAT); $method=$d['payment_method']??'';
$methods=['cash','gcash'];
if(!$bookingId || $amount===false || $amount<=0 || !in_array($method,$methods,true)) json_response(['error'=>'Provide a valid booking, positive payment amount, and method.'],422);
try {
 $pdo=db(); $pdo->beginTransaction();
 $stmt=$pdo->prepare('SELECT customer_id,total_amount,is_sample FROM bookings WHERE booking_id=? FOR UPDATE');
 $stmt->execute([$bookingId]); $b=$stmt->fetch();
 if(!$b){$pdo->rollBack();json_response(['error'=>'Booking not found.'],404);}
 if((int)$b['is_sample']===1){$pdo->rollBack();json_response(['error'=>'Payments cannot be recorded for sample bookings.'],422);}
 $stmt=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE booking_id=? AND payment_status='completed'");$stmt->execute([$bookingId]);$b['paid']=(float)$stmt->fetchColumn();
 $balance=(float)$b['total_amount']-(float)$b['paid'];
 if($amount>$balance+0.001){$pdo->rollBack();json_response(['error'=>'Payment exceeds the remaining balance.'],422);}
 $stmt=$pdo->prepare('INSERT INTO payments (booking_id,customer_id,amount,payment_method,reference_note,recorded_by) VALUES (?,?,?,?,?,?)');
 $stmt->execute([$bookingId,$b['customer_id'],$amount,$method,trim((string)($d['reference_note']??''))?:null,$admin['id']]);
 $paymentId=(int)$pdo->lastInsertId();
 $paid=(float)$b['paid']+$amount;
 $paymentStatus=$paid+0.001 >= (float)$b['total_amount'] ? 'paid' : 'partial';
 $pdo->prepare('UPDATE bookings SET payment_status=? WHERE booking_id=?')->execute([$paymentStatus,$bookingId]);
 $pdo->commit(); json_response(['ok'=>true,'payment_id'=>$paymentId,'payment_status'=>$paymentStatus,'booking_payment_status'=>$paymentStatus,'payment'=>['payment_id'=>$paymentId,'booking_id'=>$bookingId,'amount'=>(float)$amount,'payment_method'=>$method,'payment_status'=>'completed']],201);
} catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();error_log($e->getMessage());json_response(['error'=>'Payment could not be recorded.'],500);}
