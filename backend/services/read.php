<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
try {
    $rows = db()->query(
        'SELECT service_id,name,description,category,price
         FROM services
         WHERE is_active=1 AND is_customer_selectable=1 AND is_sample=0
         ORDER BY category,name'
    )->fetchAll();
    json_response(['services' => $rows]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_response(['error' => 'Services are temporarily unavailable.'], 500);
}
