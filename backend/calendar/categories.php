<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('GET');
require_user('admin');

$categories = db()->query(
    "SELECT category_id,category_name,category_group
     FROM activity_categories
     ORDER BY FIELD(category_group,'Customer Events','Event Preparation','Business Activities','Appointments'),category_name"
)->fetchAll();
json_response(['categories' => $categories]);
