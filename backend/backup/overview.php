<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('GET');
require_user('admin');

try {
    $database = backup_database_name();
    $tableCount = (int) db()->query(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type="BASE TABLE"'
    )->fetchColumn();
    $history = backup_history();
    $available = array_values(array_filter($history, static fn(array $item): bool => $item['status'] === 'available'));
    json_response([
        'database_name' => $database,
        'connection_status' => 'Connected',
        'table_count' => $tableCount,
        'last_successful_backup' => $available[0] ?? null,
        'available_backup_count' => count($available),
        'max_upload_bytes' => backup_max_upload_bytes(),
        'upload_chunk_bytes' => backup_upload_chunk_bytes(),
        'history' => $history,
    ]);
} catch (Throwable $error) {
    error_log('Backup overview: ' . $error->getMessage());
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'Database backup information is temporarily unavailable.'], 503);
}
