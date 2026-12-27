<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_method('POST');
require_user('admin');
require_csrf();

$data = request_data();
$serviceId = positive_int($data['service_id'] ?? null);
$name = trim((string) ($data['name'] ?? ''));
$description = trim((string) ($data['description'] ?? ''));
$category = trim((string) ($data['category'] ?? 'Other'));
$price = filter_var($data['price'] ?? 0, FILTER_VALIDATE_FLOAT);
$active = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;
$customerSelectable = isset($data['is_customer_selectable']) ? (int) (bool) $data['is_customer_selectable'] : 1;
$categories = [
    'Catering',
    'Attire & Beauty',
    'Photography & Video',
    'Decor & Flowers',
    'Coordination',
    'Cake & Sweets',
    'Invitations & Souvenirs',
    'Other',
];

if (
    strlen($name) < 2
    || strlen($name) > 120
    || $price === false
    || $price < 0
    || strlen($description) > 4000
    || !in_array($active, [0, 1], true)
    || !in_array($customerSelectable, [0, 1], true)
    || !in_array($category, $categories, true)
) {
    json_response([
        'error' => 'Enter a valid name, description, category, price, and availability.',
    ], 422);
}

try {
    $pdo = db();
    $isNewService = !$serviceId;
    if ($serviceId) {
        $statement = $pdo->prepare(
            'UPDATE services
             SET name=?,description=?,category=?,price=?,is_active=?,is_customer_selectable=? 
             WHERE service_id=?'
        );
        $statement->execute([$name, $description ?: null, $category, $price, $active, $customerSelectable, $serviceId]);

        $check = $pdo->prepare('SELECT 1 FROM services WHERE service_id=?');
        $check->execute([$serviceId]);
        if (!$check->fetchColumn()) {
            json_response(['error' => 'Service not found.'], 404);
        }
    } else {
        $statement = $pdo->prepare(
            'INSERT INTO services(name,description,category,price,is_active,is_customer_selectable)
             VALUES(?,?,?,?,?,?)'
        );
        $statement->execute([$name, $description ?: null, $category, $price, $active, $customerSelectable]);
        $serviceId = (int) $pdo->lastInsertId();
    }

    json_response(['ok' => true, 'service_id' => $serviceId], $isNewService ? 201 : 200);
} catch (PDOException $error) {
    if ($error->getCode() === '23000') {
        json_response(['error' => 'A service with that name already exists.'], 409);
    }
    error_log($error->getMessage());
    json_response(['error' => 'Service could not be saved.'], 500);
}
