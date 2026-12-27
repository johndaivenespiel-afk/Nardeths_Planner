<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
$user=require_user();
$requestedId=null;
if(array_key_exists('id',$_GET)){
    $requestedId=positive_int($_GET['id']);
    if(!$requestedId)json_response(['error'=>'Provide a valid appointment ID.'],422);
}
$pdo=db();
if(($user['role']??'')==='admin'){
    $sql="SELECT a.*,c.full_name AS customer_name,c.phone AS customer_phone,u.email FROM appointments a JOIN customers c ON c.customer_id=a.customer_id JOIN users u ON u.id=c.user_id";
    if($requestedId){$stmt=$pdo->prepare($sql.' WHERE a.appointment_id=? ORDER BY a.created_at DESC,a.appointment_id DESC');$stmt->execute([$requestedId]);$rows=$stmt->fetchAll();}
    else $rows=$pdo->query($sql.' ORDER BY a.created_at DESC,a.appointment_id DESC')->fetchAll();
}else{
    $sql='SELECT * FROM appointments WHERE customer_id=? AND is_sample=0';
    $params=[(int)$user['customer_id']];
    if($requestedId){$sql.=' AND appointment_id=?';$params[]=$requestedId;}
    $stmt=$pdo->prepare($sql.' ORDER BY created_at DESC,appointment_id DESC');
    $stmt->execute($params);
    $rows=$stmt->fetchAll();
}
if($requestedId&&!$rows)json_response(['error'=>'Appointment not found.'],404);
if($requestedId)json_response(['appointment'=>$rows[0]]);
json_response(['appointments'=>$rows]);
