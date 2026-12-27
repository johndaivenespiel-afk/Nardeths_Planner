<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_user('admin');
$rows=db()->query("SELECT c.customer_id,c.full_name,c.phone,c.address,c.created_at,u.email,u.is_sample,COUNT(b.booking_id) booking_count,COALESCE(SUM(b.total_amount),0) booking_total FROM customers c JOIN users u ON u.id=c.user_id LEFT JOIN bookings b ON b.customer_id=c.customer_id AND b.is_sample=0 GROUP BY c.customer_id ORDER BY c.created_at DESC")->fetchAll();
json_response(['customers'=>$rows]);
