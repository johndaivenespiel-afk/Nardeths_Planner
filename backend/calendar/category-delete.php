<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('POST');
require_user('admin');
require_csrf();
$data = request_data();
$categoryId = positive_int($data['category_id'] ?? null);
if (!$categoryId) json_response(['error' => 'Provide a valid category ID.'], 422);

try {
    $statement = db()->prepare('DELETE FROM activity_categories WHERE category_id=?');
    $statement->execute([$categoryId]);
    if ($statement->rowCount() === 0) json_response(['error' => 'Category was not found.'], 404);
    json_response(['ok' => true, 'deleted' => true]);
} catch (PDOException $error) {
    if ((string) $error->getCode() === '23000') {
        json_response(['error' => 'This category is used by one or more activities. Reassign those activities before deleting it.'], 409);
    }
    error_log($error->getMessage());
    json_response(['error' => 'Category could not be deleted.'], 500);
}
