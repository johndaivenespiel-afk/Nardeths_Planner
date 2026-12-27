<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('POST');
require_user('admin');
require_csrf();
$data = request_data();
$categoryId = isset($data['category_id']) && $data['category_id'] !== ''
    ? positive_int($data['category_id'])
    : null;
$name = trim((string) ($data['category_name'] ?? ''));
$group = (string) ($data['category_group'] ?? '');
$groups = ['Customer Events','Event Preparation','Business Activities','Appointments'];
if ($name === '' || mb_strlen($name) > 100 || !in_array($group, $groups, true)
    || (array_key_exists('category_id', $data) && $data['category_id'] !== '' && !$categoryId)) {
    json_response(['error' => 'Enter a category name up to 100 characters and choose a valid group.'], 422);
}

$pdo = db();
try {
    if ($categoryId !== null) {
        $exists = $pdo->prepare('SELECT category_id FROM activity_categories WHERE category_id=?');
        $exists->execute([$categoryId]);
        if (!$exists->fetchColumn()) json_response(['error' => 'Category was not found.'], 404);
        $pdo->prepare('UPDATE activity_categories SET category_name=?,category_group=? WHERE category_id=?')
            ->execute([$name, $group, $categoryId]);
        json_response(['ok' => true, 'category_id' => $categoryId, 'updated' => true]);
    }
    $pdo->prepare('INSERT INTO activity_categories (category_name,category_group) VALUES (?,?)')
        ->execute([$name, $group]);
    json_response(['ok' => true, 'category_id' => (int) $pdo->lastInsertId(), 'created' => true], 201);
} catch (PDOException $error) {
    if ((string) $error->getCode() === '23000') {
        json_response(['error' => 'That category name already exists.'], 409);
    }
    error_log($error->getMessage());
    json_response(['error' => 'Category could not be saved.'], 500);
} catch (Throwable $error) {
    error_log($error->getMessage());
    json_response(['error' => 'Category could not be saved.'], 500);
}
