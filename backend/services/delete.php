<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
require_user('admin');
require_csrf();

$id = positive_int(request_data()['service_id'] ?? null);
if (!$id) json_response(['error' => 'Choose a valid service to delete.'], 422);

try {
    $pdo = db();
    $pdo->beginTransaction();
    $lookup = $pdo->prepare('SELECT name FROM services WHERE service_id=? FOR UPDATE');
    $lookup->execute([$id]);
    $name = $lookup->fetchColumn();
    if ($name === false) {
        $pdo->rollBack();
        json_response(['error' => 'Service not found.'], 404);
    }

    $pdo->prepare('DELETE FROM package_services WHERE service_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM services WHERE service_id=?')->execute([$id]);
    $pdo->commit();
    json_response(['ok' => true, 'deleted_service' => $name]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    json_response(['error' => 'Service could not be deleted. Please try again.'], 500);
}
