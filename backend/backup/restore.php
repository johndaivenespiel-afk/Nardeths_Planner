<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

require_method('POST');
require_user('admin');
require_csrf();
$data = request_data();
$database = backup_configured_database_name();
$token = (string) ($data['stage_token'] ?? '');
$confirmation = (string) ($data['confirmation_text'] ?? '');
if (($data['confirmed'] ?? false) !== true
    || ($data['database_name'] ?? '') !== $database
    || $confirmation !== 'RESTORE ' . $database
    || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    json_response(['error' => 'Confirm the target database and type RESTORE nardeth_catering_db to continue.'], 422);
}

if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
@set_time_limit(0);
ignore_user_abort(true);
$lock = null;
$stagePath = null;
$stageManifestPath = null;
$rollbackErrorPath = null;
try {
    $lock = backup_operation_lock(LOCK_EX);
    $stageDirectory = backup_staging_directory();
    $stagePath = $stageDirectory . DIRECTORY_SEPARATOR . $token . '.sql';
    $stageManifestPath = $stageDirectory . DIRECTORY_SEPARATOR . $token . '.json';
    if (!is_file($stagePath) || !is_file($stageManifestPath) || filemtime($stagePath) < time() - NARDETH_BACKUP_STAGE_TTL) {
        json_response(['error' => 'The uploaded backup expired. Select and validate it again.'], 410);
    }
    $manifest = json_decode((string) file_get_contents($stageManifestPath), true);
    if (!is_array($manifest) || ($manifest['token'] ?? '') !== $token || ($manifest['database'] ?? '') !== $database) {
        json_response(['error' => 'The staged backup could not be verified. Upload it again.'], 422);
    }
    backup_validate_file($stagePath);
    $restoreExpectedTables = backup_tables_in_file($stagePath);

    $safetyBackup = backup_create_file('automatic_safety');
    $directory = backup_directory();
    $safetyBackupPath = $directory . DIRECTORY_SEPARATOR . $safetyBackup['filename'];
    backup_validate_file($safetyBackupPath);
    $safetyExpectedTables = backup_tables_in_file($safetyBackupPath);
    $restoreErrorPath = $directory . DIRECTORY_SEPARATOR . '.restore-' . bin2hex(random_bytes(8)) . '.log';
    $restoreFailure = '';
    $verification = null;
    try {
        $restoreResult = backup_restore_file($stagePath, $restoreErrorPath);
        if ($restoreResult['exit_code'] !== 0) {
            $restoreFailure = 'The SQL restore process did not complete.';
        } else {
            $verification = backup_verify_database($restoreExpectedTables);
        }
    } catch (Throwable $restoreError) {
        $restoreFailure = 'The restored database did not match the selected backup.';
        error_log('Backup restore process: ' . $restoreError->getMessage());
    } finally {
        @unlink($restoreErrorPath);
    }

    if ($restoreFailure !== '') {
        $rollbackErrorPath = $directory . DIRECTORY_SEPARATOR . '.rollback-' . bin2hex(random_bytes(8)) . '.log';
        try {
            $rollback = backup_restore_file($safetyBackupPath, $rollbackErrorPath);
            if ($rollback['exit_code'] !== 0) throw new RuntimeException('The safety backup import returned an error.');
            $recoveredDatabase = backup_verify_database($safetyExpectedTables);
        } catch (Throwable $rollbackError) {
            error_log('Backup safety restore failed for ' . $safetyBackup['filename'] . ': ' . $rollbackError->getMessage());
            @unlink($rollbackErrorPath);
            json_response([
                'error' => 'Restore failed and automatic recovery from the safety backup also failed. The safety backup is retained for recovery.',
                'safety_backup' => $safetyBackup['filename'],
            ], 500);
        }
        @unlink($rollbackErrorPath);
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
            $lock = null;
        }
        @unlink($stagePath);
        @unlink($stageManifestPath);
        json_response([
            'error' => $restoreFailure . ' The current database was recovered from the safety backup.',
            'safety_backup' => $safetyBackup['filename'],
            'recovered' => true,
            'table_count' => $recoveredDatabase['table_count'],
        ], 500);
    }

    flock($lock, LOCK_UN);
    fclose($lock);
    $lock = null;
    @unlink($stagePath);
    @unlink($stageManifestPath);
    json_response([
        'ok' => true,
        'database_name' => $database,
        'table_count' => $verification['table_count'],
        'safety_backup' => $safetyBackup['filename'],
        'message' => 'Database restoration completed and required tables were verified.',
    ]);
} catch (Throwable $error) {
    error_log('Database restore: ' . $error->getMessage());
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    if ($stagePath) @unlink($stagePath);
    if ($stageManifestPath) @unlink($stageManifestPath);
    json_response(['error' => $error instanceof RuntimeException ? $error->getMessage() : 'The database could not be restored.'], 500);
}
