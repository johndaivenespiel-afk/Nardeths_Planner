<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('POST');
require_user('admin');
require_csrf();
$data = request_data();
$filenames = $data['filenames'] ?? null;
if (!is_array($filenames) || count($filenames) < 1 || count($filenames) > 100) {
    json_response(['error' => 'Select between 1 and 100 backup files to delete.'], 422);
}
$filenames = array_values(array_unique(array_map(static fn($name): string => is_string($name) ? $name : '', $filenames)));
foreach ($filenames as $filename) {
    if (!backup_valid_filename($filename)) json_response(['error' => 'A selected backup filename is invalid. Refresh the list and try again.'], 422);
}

if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$lock = null;
try {
    $lock = backup_operation_lock(LOCK_EX);
    $records = [];
    foreach (backup_history() as $item) $records[$item['filename']] = true;
    foreach ($filenames as $filename) {
        if (!isset($records[$filename])) json_response(['error' => 'A selected backup is no longer in history. Refresh the list and try again.'], 409);
    }

    $directory = backup_directory();
    $deleted = [];
    $failed = [];
    foreach ($filenames as $filename) {
        $path = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path) || !@unlink($path)) {
            $failed[] = $filename;
            continue;
        }
        @unlink($path . '.json');
        $deleted[] = $filename;
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    $lock = null;
    json_response(['ok' => count($failed) === 0, 'deleted' => $deleted, 'failed' => $failed]);
} catch (Throwable $error) {
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    error_log('Backup deletion: ' . $error->getMessage());
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The selected backups could not be deleted.'], 500);
}
