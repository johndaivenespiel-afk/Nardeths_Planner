<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('POST');
require_user('admin');
require_csrf();
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
@set_time_limit(0);

$token = (string) ($_POST['upload_token'] ?? '');
$index = filter_var($_POST['chunk_index'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$file = $_FILES['file_chunk'] ?? null;
if (!preg_match('/^[a-f0-9]{64}$/', $token) || $index === false || !is_array($file)) {
    json_response(['error' => 'The upload part is missing or invalid.'], 422);
}
if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
    json_response(['error' => 'An upload part did not complete. Check the PHP upload limits and try again.'], 422);
}

$operationLock = null;
$uploadLock = null;
try {
    $uploadDirectory = backup_incoming_directory() . DIRECTORY_SEPARATOR . $token;
    $manifestPath = $uploadDirectory . DIRECTORY_SEPARATOR . 'manifest.json';
    if (!is_dir($uploadDirectory) || !is_file($manifestPath)) throw new RuntimeException('The upload session expired. Choose the file again.');
    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    if (!is_array($manifest) || ($manifest['token'] ?? '') !== $token
        || ($manifest['database'] ?? '') !== NARDETH_BACKUP_DATABASE
        || (int) ($manifest['created_at'] ?? 0) < time() - NARDETH_BACKUP_STAGE_TTL
        || (int) ($index) >= (int) ($manifest['chunk_count'] ?? 0)) {
        throw new RuntimeException('The upload session expired or could not be verified. Choose the file again.');
    }
    $chunkSize = (int) ($manifest['chunk_size_bytes'] ?? 0);
    $totalSize = (int) ($manifest['size_bytes'] ?? 0);
    $chunkCount = (int) ($manifest['chunk_count'] ?? 0);
    $expectedSize = ((int) $index === $chunkCount - 1)
        ? $totalSize - ((int) $index * $chunkSize)
        : $chunkSize;
    if ($chunkSize < 1 || $expectedSize < 1 || (int) ($file['size'] ?? 0) !== $expectedSize) {
        throw new RuntimeException('An upload part has an unexpected size. Choose the file again.');
    }

    $operationLock = backup_operation_lock(LOCK_SH);
    $lockPath = $uploadDirectory . DIRECTORY_SEPARATOR . 'upload.lock';
    $uploadLock = @fopen($lockPath, 'c');
    if (!$uploadLock || !flock($uploadLock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another part of this backup is still uploading.');
    }
    $chunkPath = $uploadDirectory . DIRECTORY_SEPARATOR . sprintf('%08d.chunk', (int) $index);
    if (is_file($chunkPath)) {
        if ((int) filesize($chunkPath) !== $expectedSize) throw new RuntimeException('An upload part could not be verified. Restart the upload.');
    } elseif (!move_uploaded_file((string) $file['tmp_name'], $chunkPath)) {
        throw new RuntimeException('An upload part could not be stored in protected staging.');
    }
    @chmod($chunkPath, 0600);
    $received = count(glob($uploadDirectory . DIRECTORY_SEPARATOR . '*.chunk') ?: []);
    flock($uploadLock, LOCK_UN);
    fclose($uploadLock);
    $uploadLock = null;
    flock($operationLock, LOCK_UN);
    fclose($operationLock);
    $operationLock = null;
    json_response(['ok' => true, 'chunks_received' => $received, 'chunk_count' => $chunkCount]);
} catch (Throwable $error) {
    if (is_resource($uploadLock)) {
        flock($uploadLock, LOCK_UN);
        fclose($uploadLock);
    }
    if (is_resource($operationLock)) {
        flock($operationLock, LOCK_UN);
        fclose($operationLock);
    }
    error_log('Backup upload part: ' . $error->getMessage());
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The backup upload part could not be stored.'], 422);
}
