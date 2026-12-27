<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
$user=require_user();
$stmt=db()->prepare("SELECT u.id,u.email,u.username,u.role,u.full_name AS admin_name,u.phone AS admin_phone,u.position,u.profile_picture,u.created_at,u.last_login,c.customer_id,c.full_name,c.phone,c.address,c.created_at AS customer_created_at FROM users u LEFT JOIN customers c ON c.user_id=u.id WHERE u.id=?");
$stmt->execute([(int)$user['id']]); $profile=$stmt->fetch();
if (!$profile) json_response(['error'=>'Profile not found.'],404);
$profile['username']=$profile['username']?:'user'.$profile['id'];
$profile['name']=$user['role']==='customer'?$profile['full_name']:$profile['admin_name'];
$profile['phone']=$user['role']==='customer'?$profile['phone']:$profile['admin_phone'];
$profile['created_at']=$user['role']==='customer'?$profile['customer_created_at']:$profile['created_at'];
$profile['booking_summary']=['total'=>0,'pending'=>0,'approved'=>0,'declined'=>0,'completed'=>0];
if ($user['role']==='customer') {
 $q=db()->prepare("SELECT COUNT(*) total,SUM(status='pending') pending,SUM(status='approved') approved,SUM(status='declined') declined,SUM(status='completed') completed FROM bookings WHERE customer_id=?");
 $q->execute([(int)$profile['customer_id']]); $counts=$q->fetch();
 foreach ($profile['booking_summary'] as $key=>$value) $profile['booking_summary'][$key]=(int)($counts[$key]??0);
}
unset($profile['password_hash']); json_response(['profile'=>$profile]);
