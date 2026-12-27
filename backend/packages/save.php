<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_method('POST');
require_user('admin');
require_csrf();

$data = request_data();
$packageId = positive_int($data['package_id'] ?? null);
$name = trim((string) ($data['name'] ?? ''));
$description = trim((string) ($data['description'] ?? ''));
$price = filter_var($data['price'] ?? null, FILTER_VALIDATE_FLOAT);
$active = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;
$serviceIds = $data['service_ids'] ?? [];

if (
    !$packageId
    || !in_array($name, ['Basic Package', 'Standard Package', 'Premium Package'], true)
    || strlen($description) > 4000
    || $price === false
    || $price < 0
    || !in_array($active, [0, 1], true)
    || !is_array($serviceIds)
) {
    json_response(['error' => 'Select one of the existing Basic, Standard, or Premium packages.'], 422);
}

$serviceIds = array_values(
    array_unique(
        array_filter(array_map('positive_int', $serviceIds))
    )
);

try {
    $pdo = db();
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'UPDATE packages SET description=?,price=?,is_active=? WHERE package_id=? AND name=?'
    );
    $statement->execute([$description ?: null, $price, $active, $packageId, $name]);

    $check = $pdo->prepare('SELECT 1 FROM packages WHERE package_id=? AND name=?');
    $check->execute([$packageId, $name]);
    if (!$check->fetchColumn()) {
        $pdo->rollBack();
        json_response([
            'error' => 'That package does not exist. Choose one of the existing three packages.',
        ], 404);
    }

    if ($serviceIds) {
        $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
        $check = $pdo->prepare(
            "SELECT service_id FROM services WHERE is_active=1 AND service_id IN ($placeholders)"
        );
        $check->execute($serviceIds);
        if (count($check->fetchAll()) !== count($serviceIds)) {
            $pdo->rollBack();
            json_response(['error' => 'One or more selected services are unavailable.'], 422);
        }
    }

    $pdo->prepare('DELETE FROM package_services WHERE package_id=?')->execute([$packageId]);
    $link = $pdo->prepare(
        'INSERT INTO package_services(package_id,service_id,quantity,inclusion_details)
         VALUES(?,?,?,?)'
    );
    foreach ($serviceIds as $serviceId) {
        $link->execute([$packageId, $serviceId, 1, null]);
    }

    $pdo->commit();
    json_response(['ok' => true, 'package_id' => $packageId]);
} catch (PDOException $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($error->getCode() === '23000') {
        json_response(['error' => 'A package with that name already exists.'], 409);
    }
    error_log($error->getMessage());
    json_response(['error' => 'Package could not be saved.'], 500);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($error->getMessage());
    json_response(['error' => 'Package could not be saved.'], 500);
}
