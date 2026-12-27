<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('POST');
require_user('admin');
require_csrf();
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
@set_time_limit(0);
ignore_user_abort(true);

$data = request_data();
$token = (string) ($data['upload_token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) json_response(['error' => 'Select and upload a SQL backup first.'], 422);

$operationLock = null;
$uploadLock = null;
$stagePath = null;
$stageManifestPath = null;
$finalized = false;
try {
    $operationLock = backup_operation_lock(LOCK_SH);
    $uploadDirectory = backup_incoming_directory() . DIRECTORY_SEPARATOR . $token;
    $manifestPath = $uploadDirectory . DIRECTORY_SEPARATOR . 'manifest.json';
    if (!is_dir($uploadDirectory) || !is_file($manifestPath)) throw new RuntimeException('The upload session expired. Choose the file again.');
    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    if (!is_array($manifest) || ($manifest['token'] ?? '') !== $token
        || ($manifest['database'] ?? '') !== NARDETH_BACKUP_DATABASE
        || (int) ($manifest['created_at'] ?? 0) < time() - NARDETH_BACKUP_STAGE_TTL
        || (int) ($manifest['size_bytes'] ?? 0) < 1
        || (int) ($manifest['size_bytes'] ?? 0) > backup_max_upload_bytes()) {
        throw new RuntimeException('The upload session expired or could not be verified. Choose the file again.');
    }

    $uploadLock = @fopen($uploadDirectory . DIRECTORY_SEPARATOR . 'upload.lock', 'c');
    if (!$uploadLock || !flock($uploadLock, LOCK_EX | LOCK_NB)) throw new RuntimeException('A backup upload part is still being written. Try again shortly.');
    $chunkSize = (int) ($manifest['chunk_size_bytes'] ?? 0);
    $chunkCount = (int) ($manifest['chunk_count'] ?? 0);
    $totalSize = (int) $manifest['size_bytes'];
    if ($chunkSize < 1 || $chunkCount !== (int) ceil($totalSize / $chunkSize) || $chunkCount > 20000) {
        throw new RuntimeException('The uploaded backup parts could not be verified. Start the upload again.');
    }

    $incomingChunks = glob($uploadDirectory . DIRECTORY_SEPARATOR . '*.chunk') ?: [];
    if (count($incomingChunks) !== $chunkCount) throw new RuntimeException('The backup upload is incomplete. Start the upload again.');
    $database = backup_database_name();
    if ($database !== ($manifest['database'] ?? '')) throw new RuntimeException('The uploaded backup targets a different database.');

    $stageDirectory = backup_staging_directory();
    $stagePath = $stageDirectory . DIRECTORY_SEPARATOR . $token . '.sql';
    $output = @fopen($stagePath, 'xb');
    if (!$output) throw new RuntimeException('The uploaded backup could not be assembled in protected storage.');
    @chmod($stagePath, 0600);
    $assembled = 0;
    try {
        for ($index = 0; $index < $chunkCount; $index++) {
            $chunkPath = $uploadDirectory . DIRECTORY_SEPARATOR . sprintf('%08d.chunk', $index);
            $expectedSize = $index === $chunkCount - 1 ? $totalSize - ($index * $chunkSize) : $chunkSize;
            if (!is_file($chunkPath) || is_link($chunkPath) || (int) filesize($chunkPath) !== $expectedSize) {
                throw new RuntimeException('The backup upload is incomplete or corrupted. Start the upload again.');
            }
            $input = @fopen($chunkPath, 'rb');
            if (!$input) throw new RuntimeException('A backup upload part could not be read.');
            try {
                $copied = stream_copy_to_stream($input, $output);
                if ($copied === false || $copied !== $expectedSize) throw new RuntimeException('The uploaded backup could not be assembled.');
                $assembled += $copied;
            } finally {
                fclose($input);
            }
            @unlink($chunkPath);
        }
    } finally {
        fclose($output);
    }
    if ($assembled !== $totalSize) throw new RuntimeException('The assembled SQL backup size does not match the uploaded file.');

    $validated = backup_validate_file($stagePath);
    if ($validated['database'] !== $database) throw new RuntimeException('The uploaded backup targets a different database.');
    $stage = [
        'token' => $token,
        'original_filename' => substr((string) ($manifest['original_filename'] ?? 'backup.sql'), 0, 180),
        'size_bytes' => $validated['size_bytes'],
        'database' => $database,
        'uploaded_at' => date(DATE_ATOM),
    ];
    $stageManifestPath = $stageDirectory . DIRECTORY_SEPARATOR . $token . '.json';
    if (file_put_contents($stageManifestPath, json_encode($stage, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        throw new RuntimeException('The validated backup could not be staged securely.');
    }
    @chmod($stageManifestPath, 0600);
    $finalized = true;

    flock($uploadLock, LOCK_UN);
    fclose($uploadLock);
    $uploadLock = null;
    foreach (glob($uploadDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $item) {
        if (is_file($item) && !is_link($item)) @unlink($item);
    }
    @rmdir($uploadDirectory);
    flock($operationLock, LOCK_UN);
    fclose($operationLock);
    $operationLock = null;
    json_response(['ok' => true, 'staged_backup' => $stage]);
} catch (Throwable $error) {
    if (is_resource($uploadLock)) {
        flock($uploadLock, LOCK_UN);
        fclose($uploadLock);
    }
    if (is_resource($operationLock)) {
        flock($operationLock, LOCK_UN);
        fclose($operationLock);
    }
    if (!$finalized && $stagePath) @unlink($stagePath);
    if (!$finalized && $stageManifestPath) @unlink($stageManifestPath);
    error_log('Backup validation: ' . $error->getMessage());
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The SQL backup could not be validated.'], 422);
}
