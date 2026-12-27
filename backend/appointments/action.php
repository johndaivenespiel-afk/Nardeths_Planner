<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
$user = require_user();
require_csrf();
$data = request_data();
$id = positive_int($data['appointment_id'] ?? null);
$action = (string)($data['action'] ?? '');
$message = trim((string)($data['admin_message'] ?? ''));
$admin = ($user['role'] ?? '') === 'admin';
if (!$id || strlen($message) > 1000) json_response(['error'=>'Select an appointment and enter a message under 1,000 characters.'],422);
if (!$admin && ($user['role'] ?? '') !== 'customer') json_response(['error'=>'Forbidden.'],403);
$allowed = $admin ? ['approve','decline','complete','remarks'] : ['cancel'];
if (!in_array($action,$allowed,true)) json_response(['error'=>'This action is not allowed.'],403);
if ($admin && $action === 'decline' && $message === '') json_response(['error'=>'Enter a reason before declining the appointment.'],422);

$pdo = db();
$lockName = null;
try {
    $pdo->beginTransaction();
    $sql = 'SELECT a.*,c.user_id AS customer_user_id FROM appointments a JOIN customers c ON c.customer_id=a.customer_id WHERE a.appointment_id=?' . ($admin ? '' : ' AND a.customer_id=?') . ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($admin ? [$id] : [$id,(int)$user['customer_id']]);
    $appointment = $stmt->fetch();
    if (!$appointment) { $pdo->rollBack(); json_response(['error'=>'Appointment not found.'],404); }

    if ($action === 'remarks' && $admin) {
        $pdo->prepare('UPDATE appointments SET admin_message=? WHERE appointment_id=?')->execute([$message ?: null,$id]);
        $pdo->commit();
        json_response(['ok'=>true,'status'=>$appointment['status']]);
    }

    if ($action === 'cancel' && !$admin && $appointment['status'] === 'pending') {
        $pdo->prepare("UPDATE appointments SET status='cancelled' WHERE appointment_id=?")->execute([$id]);
        $title='Appointment Cancelled';
        $body='The customer cancelled appointment ' . $appointment['reference_number'] . '.';
        $type='appointment_cancelled';
        $pdo->prepare('INSERT INTO notifications(recipient_user_id,appointment_id,title,message,notification_type,is_sample) VALUES(?,?,?,?,?,?)')
            ->execute([(int)$user['id'],$id,$title,'Your appointment ' . $appointment['reference_number'] . ' was cancelled.',$type,(int)$appointment['is_sample']]);
        $admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);
        $notice=$pdo->prepare('INSERT INTO notifications(recipient_user_id,appointment_id,title,message,notification_type,is_sample) VALUES(?,?,?,?,?,?)');
        foreach($admins as $adminId)$notice->execute([(int)$adminId,$id,$title,$body,$type,(int)$appointment['is_sample']]);
        $pdo->commit();
        json_response(['ok'=>true,'status'=>'cancelled']);
    }

    if (!$admin) { $pdo->rollBack(); json_response(['error'=>'Only pending appointments can be cancelled.'],409); }
    $next = $appointment['status'];
    if ($action === 'approve' && $next === 'pending') {
        $date=(string)$appointment['appointment_date'];
        $lockName='nardeth_appt_' . $date;
        $lock=$pdo->prepare('SELECT GET_LOCK(?, 10)');$lock->execute([$lockName]);
        if((int)$lock->fetchColumn()!==1){$pdo->rollBack();json_response(['error'=>'The schedule is being updated. Please try again.'],409);}
        $conflict=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_id<>? AND appointment_date=? AND appointment_time=? AND status='approved'");
        $conflict->execute([$id,$date,$appointment['appointment_time']]);
        if((int)$conflict->fetchColumn()>0){$pdo->rollBack();json_response(['error'=>'Another appointment is already approved for this date and time. Decline this request with an explanation or ask the customer to submit a different time.'],409);}
        $next='approved';$title='Appointment Approved!';$body='Your consultation appointment has been approved for the date and time you selected.';$type='appointment_approved';
    } elseif ($action === 'decline' && $next === 'pending') {
        $next='declined';$title='Appointment Declined';$body='Your appointment was declined. Reason: '.$message;$type='appointment_declined';
    } elseif ($action === 'complete' && $next === 'approved') {
        $next='completed';$title='Appointment Completed';$body='Your consultation appointment has been marked as completed.';$type='appointment_completed';
    } else {
        $pdo->rollBack();json_response(['error'=>'This action is not available for the current appointment status.'],409);
    }
    $pdo->prepare('UPDATE appointments SET status=?,admin_message=? WHERE appointment_id=?')->execute([$next,$action==='decline'?$message:($message?:$appointment['admin_message']),$id]);
    $pdo->prepare('INSERT INTO notifications(recipient_user_id,appointment_id,title,message,notification_type,is_sample) VALUES(?,?,?,?,?,?)')
        ->execute([(int)$appointment['customer_user_id'],$id,$title,$body,$type,(int)$appointment['is_sample']]);
    $pdo->commit();
    json_response(['ok'=>true,'status'=>$next]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    json_response(['error'=>'Appointment update could not be saved.'],500);
} finally {
    if ($lockName !== null) $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($lockName) . ')');
}
