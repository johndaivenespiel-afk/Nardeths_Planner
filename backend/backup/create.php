<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('POST');
require_user('admin');
require_csrf();
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
@set_time_limit(0);
ignore_user_abort(true);

$lock = null;
try {
    backup_database_name();
    $lock = backup_operation_lock(LOCK_SH);
    $backup = backup_create_file('manual');
    flock($lock, LOCK_UN);
    fclose($lock);
    unset($backup['hmac']);
    json_response(['ok' => true, 'backup' => $backup], 201);
} catch (Throwable $error) {
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    error_log('Backup creation: ' . $error->getMessage());
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The database backup could not be created.'], 500);
}
