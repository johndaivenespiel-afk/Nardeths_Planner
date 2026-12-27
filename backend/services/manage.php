<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';require_user('admin');
$rows=db()->query('SELECT service_id,name,description,category,price,is_active,is_customer_selectable,is_sample,image_path,created_at FROM services ORDER BY category,name')->fetchAll();
json_response(['services'=>$rows]);
