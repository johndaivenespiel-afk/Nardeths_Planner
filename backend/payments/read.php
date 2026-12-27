<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
$user=require_user();
$sql="SELECT p.payment_id,p.booking_id,p.customer_id,c.full_name AS customer_name,p.amount,p.payment_date,p.payment_method,p.payment_status,p.reference_note,b.total_amount,b.event_date,b.payment_due_date,CASE WHEN b.event_type='wedding' THEN pk.name ELSE 'No Package Required' END AS package_name, GREATEST(b.total_amount-(SELECT COALESCE(SUM(px.amount),0) FROM payments px WHERE px.booking_id=b.booking_id AND px.payment_status='completed'),0) AS remaining_balance FROM payments p JOIN customers c ON c.customer_id=p.customer_id JOIN bookings b ON b.booking_id=p.booking_id LEFT JOIN packages pk ON pk.package_id=b.package_id";
if($user['role']==='admin')$rows=db()->query($sql.' WHERE b.is_sample=0 ORDER BY p.payment_date DESC')->fetchAll();
else{$stmt=db()->prepare($sql.' WHERE p.customer_id=? AND b.is_sample=0 ORDER BY p.payment_date DESC');$stmt->execute([$user['customer_id']]);$rows=$stmt->fetchAll();}
json_response(['payments'=>$rows]);
