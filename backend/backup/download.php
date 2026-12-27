<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('GET');
require_user('admin');
$filename = (string) ($_GET['filename'] ?? '');
if (!backup_valid_filename($filename)) {
    json_response(['error' => 'Choose an available backup file.'], 422);
}

try {
    $lock = backup_operation_lock(LOCK_SH);
    $record = null;
    foreach (backup_history() as $item) {
        if ($item['filename'] === $filename) {
            $record = $item;
            break;
        }
    }
    if (!$record || $record['status'] !== 'available') {
        json_response(['error' => 'Backup file is unavailable or failed its integrity check.'], 404);
    }
    $path = backup_directory() . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($path)) json_response(['error' => 'Backup file was not found.'], 404);
    backup_validate_file($path);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    @set_time_limit(0);
    ignore_user_abort(true);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('X-Accel-Buffering: no');
    $stream = fopen($path, 'rb');
    if ($stream) {
        fpassthru($stream);
        fclose($stream);
    }
    exit;
} catch (Throwable $error) {
    error_log('Backup download: ' . $error->getMessage());
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The backup file could not be downloaded.'], 500);
}
