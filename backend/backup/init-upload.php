<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('POST');
require_user('admin');
require_csrf();
$data = request_data();
$filename = basename(str_replace('\\', '/', (string) ($data['filename'] ?? '')));
$size = filter_var($data['size_bytes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'sql' || $size === false) {
    json_response(['error' => 'Choose a non-empty .sql backup file.'], 422);
}
if ($size > backup_max_upload_bytes()) {
    json_response(['error' => 'The selected backup exceeds the configured restore size limit.'], 413);
}
$chunkSize = backup_upload_chunk_bytes();
if ($chunkSize < 1) {
    json_response(['error' => 'The PHP upload limits are too small for chunked restore uploads. Increase upload_max_filesize and post_max_size.'], 503);
}
$chunkCount = (int) ceil($size / $chunkSize);
if ($chunkCount > 20000) json_response(['error' => 'The selected backup would require too many upload parts.'], 413);

if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
try {
    $database = backup_database_name();
    $cleanupLock = backup_operation_lock(LOCK_EX);
    try {
        backup_cleanup_staged();
    } finally {
        flock($cleanupLock, LOCK_UN);
        fclose($cleanupLock);
    }

    $token = bin2hex(random_bytes(32));
    $uploadDirectory = backup_incoming_directory() . DIRECTORY_SEPARATOR . $token;
    if (!@mkdir($uploadDirectory, 0700)) throw new RuntimeException('A protected upload session could not be created.');
    @chmod($uploadDirectory, 0700);
    $manifest = [
        'token' => $token,
        'original_filename' => substr($filename, 0, 180),
        'size_bytes' => (int) $size,
        'database' => $database,
        'chunk_size_bytes' => $chunkSize,
        'chunk_count' => $chunkCount,
        'created_at' => time(),
    ];
    $manifestPath = $uploadDirectory . DIRECTORY_SEPARATOR . 'manifest.json';
    if (file_put_contents($manifestPath, json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        @unlink($manifestPath);
        @rmdir($uploadDirectory);
        throw new RuntimeException('The protected upload session could not be initialized.');
    }
    @chmod($manifestPath, 0600);
    json_response(['ok' => true, 'upload' => [
        'token' => $token,
        'database' => $database,
        'chunk_size_bytes' => $chunkSize,
        'chunk_count' => $chunkCount,
        'size_bytes' => (int) $size,
    ]], 201);
} catch (Throwable $error) {
    error_log('Backup upload initialization: ' . $error->getMessage());
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The restore upload could not be initialized.'], 503);
}
