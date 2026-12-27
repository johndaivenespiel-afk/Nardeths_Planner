<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

const NARDETH_BACKUP_DATABASE = 'nardeth_catering_db';
const NARDETH_BACKUP_PREFIX = 'nardeth_catering_backup_';
const NARDETH_BACKUP_FORMAT = '1';
const NARDETH_BACKUP_STAGE_TTL = 3600;

function backup_core_tables(): array
{
    return ['users', 'bookings'];
}

function backup_valid_filename(string $filename): bool
{
    return preg_match('/^' . preg_quote(NARDETH_BACKUP_PREFIX, '/') . '\\d{4}-\\d{2}-\\d{2}_\\d{6}(?:_[a-f0-9]{6})?\\.sql$/', $filename) === 1;
}

function backup_configured_database_name(): string
{
    $configured = getenv('NARDETH_DB_NAME') ?: NARDETH_BACKUP_DATABASE;
    if ($configured !== NARDETH_BACKUP_DATABASE) {
        throw new RuntimeException('Backup operations are restricted to nardeth_catering_db.');
    }
    return $configured;
}

function backup_database_name(): string
{
    $configured = backup_configured_database_name();
    $actual = (string) db()->query('SELECT DATABASE()')->fetchColumn();
    if ($actual !== $configured) {
        throw new RuntimeException('The configured database is not nardeth_catering_db.');
    }
    return $actual;
}

function backup_normalize_path(string $path): string
{
    $path = str_replace('\\', '/', $path);
    $path = rtrim($path, '/');
    return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
}

function backup_path_is_inside(string $path, string $parent): bool
{
    $path = backup_normalize_path($path);
    $parent = backup_normalize_path($parent);
    return $path === $parent || str_starts_with($path, $parent . '/');
}

function backup_directory(): string
{
    $configured = trim((string) (getenv('NARDETH_BACKUP_DIR') ?: ''));
    $projectRoot = dirname(__DIR__, 2);
    $documentRootSetting = trim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $documentRoot = $documentRootSetting !== '' ? realpath($documentRootSetting) : false;
    if ($documentRoot === false) $documentRoot = realpath(dirname($projectRoot));
    $defaultParent = $documentRoot ? dirname($documentRoot) : dirname($projectRoot);
    $path = $configured !== ''
        ? $configured
        : rtrim($defaultParent, '\\/') . DIRECTORY_SEPARATOR . 'nardeth-catering-backups';
    $hasDriveRoot = strlen($path) >= 3
        && ctype_alpha($path[0])
        && $path[1] === ':'
        && in_array($path[2], ['\\', '/'], true);
    $absolute = str_starts_with($path, DIRECTORY_SEPARATOR) || $hasDriveRoot;
    if (!$absolute) throw new RuntimeException('NARDETH_BACKUP_DIR must be an absolute path.');

    if ($documentRoot && backup_path_is_inside($path, $documentRoot)) {
        throw new RuntimeException('Backup storage must be outside the public web root.');
    }

    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Protected backup storage is unavailable. Configure NARDETH_BACKUP_DIR to a writable directory outside the web root.');
    }
    @chmod($path, 0700);
    $realPath = realpath($path);
    if ($realPath === false || !is_writable($realPath)) {
        throw new RuntimeException('Protected backup storage is not writable.');
    }
    if ($documentRoot && backup_path_is_inside($realPath, $documentRoot)) {
        throw new RuntimeException('Backup storage must be outside the public web root.');
    }
    return $realPath;
}

function backup_staging_directory(): string
{
    $path = backup_directory() . DIRECTORY_SEPARATOR . 'staged-restores';
    if (!is_dir($path) && !@mkdir($path, 0700) && !is_dir($path)) {
        throw new RuntimeException('Protected restore staging is unavailable.');
    }
    @chmod($path, 0700);
    return $path;
}

function backup_incoming_directory(): string
{
    $path = backup_staging_directory() . DIRECTORY_SEPARATOR . 'incoming';
    if (!is_dir($path) && !@mkdir($path, 0700) && !is_dir($path)) {
        throw new RuntimeException('Protected upload staging is unavailable.');
    }
    @chmod($path, 0700);
    return $path;
}

function backup_signing_key(): string
{
    $path = backup_directory() . DIRECTORY_SEPARATOR . '.backup-signing-key';
    if (is_file($path)) {
        $key = trim((string) @file_get_contents($path));
        if (preg_match('/^[a-f0-9]{64}$/', $key)) return $key;
        throw new RuntimeException('The backup signing key is invalid.');
    }

    $key = bin2hex(random_bytes(32));
    $handle = @fopen($path, 'x');
    if (!$handle) {
        if (is_file($path)) return backup_signing_key();
        throw new RuntimeException('The backup signing key could not be created.');
    }
    try {
        if (fwrite($handle, $key . PHP_EOL) === false) {
            throw new RuntimeException('The backup signing key could not be written.');
        }
    } finally {
        fclose($handle);
    }
    @chmod($path, 0600);
    return $key;
}

function backup_mysql_binary(string $kind): string
{
    $envName = $kind === 'dump' ? 'NARDETH_MYSQLDUMP_PATH' : 'NARDETH_MYSQL_PATH';
    $binary = trim((string) (getenv($envName) ?: ''));
    if ($binary === '') {
        $name = $kind === 'dump' ? 'mysqldump.exe' : 'mysql.exe';
        $binary = 'C:\\xampp\\mysql\\bin\\' . $name;
    }
    if (!is_file($binary)) {
        throw new RuntimeException("The MySQL {$kind} utility is unavailable. Set {$envName} to its executable path.");
    }
    return $binary;
}

function backup_mysql_option(string $value): string
{
    if (str_contains($value, "\0")) throw new RuntimeException('A database connection setting is invalid.');
    return '"' . str_replace(["\\", '"', "\r", "\n"], ["\\\\", '\\"', '\\r', '\\n'], $value) . '"';
}

function backup_client_config(): string
{
    $directory = backup_directory();
    $host = getenv('NARDETH_DB_HOST') ?: '127.0.0.1';
    $user = getenv('NARDETH_DB_USER') ?: 'root';
    $password = getenv('NARDETH_DB_PASS') ?: '';
    // The existing PDO DSN uses MySQL's default port and does not configure a
    // separate port setting. Avoid querying PDO because restore can replace
    // the schema while the mysql client is running.
    $configuredPort = 3306;
    $content = "[client]\n"
        . 'host=' . backup_mysql_option($host) . "\n"
        . 'port=' . (int) $configuredPort . "\n"
        . "protocol=TCP\n"
        . 'user=' . backup_mysql_option($user) . "\n"
        . 'password=' . backup_mysql_option($password) . "\n"
        . "default-character-set=utf8mb4\n";
    $path = $directory . DIRECTORY_SEPARATOR . '.client-' . bin2hex(random_bytes(12)) . '.cnf';
    if (file_put_contents($path, $content, LOCK_EX) === false) {
        throw new RuntimeException('A protected MySQL client configuration could not be created.');
    }
    @chmod($path, 0600);
    return $path;
}

function backup_run_process(array $command, string $errorPath, ?string $inputPath = null, ?string $outputPath = null): array
{
    if (!function_exists('proc_open')) throw new RuntimeException('PHP proc_open is required for MySQL backup and restore.');
    $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => $inputPath ? ['file', $inputPath, 'r'] : ['file', $nullDevice, 'r'],
        1 => $outputPath ? ['file', $outputPath, 'w'] : ['file', $nullDevice, 'w'],
        2 => ['file', $errorPath, 'w'],
    ];
    $process = @proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('The MySQL utility could not be started.');
    $exitCode = proc_close($process);
    $error = is_file($errorPath) ? (string) @file_get_contents($errorPath) : '';
    if ($exitCode !== 0 && $error !== '') error_log('Nardeth backup utility: ' . substr($error, 0, 1200));
    return ['exit_code' => $exitCode, 'error' => $error];
}

function backup_signed_metadata(string $database, int $size, string $sha256): string
{
    return "NARDETH_BACKUP_FORMAT=" . NARDETH_BACKUP_FORMAT . "\nDATABASE={$database}\nSIZE={$size}\nSHA256={$sha256}\n";
}

function backup_create_file(string $backupType = 'manual'): array
{
    if (!in_array($backupType, ['manual', 'automatic_safety'], true)) {
        throw new RuntimeException('The backup type is invalid.');
    }
    $database = backup_database_name();
    $directory = backup_directory();
    $key = backup_signing_key();
    $clientConfig = backup_client_config();
    $workId = bin2hex(random_bytes(12));
    $rawPath = $directory . DIRECTORY_SEPARATOR . '.dump-' . $workId . '.sql';
    $errorPath = $directory . DIRECTORY_SEPARATOR . '.dump-' . $workId . '.log';
    $partialPath = $directory . DIRECTORY_SEPARATOR . '.backup-' . $workId . '.partial';
    try {
        $command = [
            backup_mysql_binary('dump'),
            '--defaults-extra-file=' . $clientConfig,
            '--single-transaction',
            '--routines',
            '--triggers',
            '--events',
            '--hex-blob',
            '--add-drop-database',
            '--default-character-set=utf8mb4',
            '--databases',
            $database,
            '--result-file=' . $rawPath,
        ];
        $result = backup_run_process($command, $errorPath);
        if ($result['exit_code'] !== 0 || !is_file($rawPath) || filesize($rawPath) < 1) {
            throw new RuntimeException('MySQL could not create the database export. Check the database and backup utility configuration.');
        }
        @chmod($rawPath, 0600);

        $rawSize = (int) filesize($rawPath);
        $rawHash = hash_file('sha256', $rawPath);
        if (!is_string($rawHash)) throw new RuntimeException('The database export could not be verified.');
        $signature = hash_hmac('sha256', backup_signed_metadata($database, $rawSize, $rawHash), $key);
        $header = "-- NARDETH_BACKUP_FORMAT: " . NARDETH_BACKUP_FORMAT . "\n"
            . "-- NARDETH_DATABASE: {$database}\n"
            . "-- NARDETH_SIZE_BYTES: {$rawSize}\n"
            . "-- NARDETH_SHA256: {$rawHash}\n"
            . "-- NARDETH_HMAC_SHA256: {$signature}\n\n";
        $output = @fopen($partialPath, 'xb');
        $input = @fopen($rawPath, 'rb');
        if (!$output || !$input) {
            if (is_resource($output)) fclose($output);
            if (is_resource($input)) fclose($input);
            throw new RuntimeException('The database export could not be stored in protected backup storage.');
        }
        try {
            if (fwrite($output, $header) === false || stream_copy_to_stream($input, $output) === false) {
                throw new RuntimeException('The database export could not be finalized.');
            }
        } finally {
            fclose($input);
            fclose($output);
        }
        $stamp = date('Y-m-d_His');
        $filename = NARDETH_BACKUP_PREFIX . $stamp . '.sql';
        $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
        if (file_exists($finalPath)) {
            $filename = NARDETH_BACKUP_PREFIX . $stamp . '_' . bin2hex(random_bytes(3)) . '.sql';
            $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
        }
        if (!@rename($partialPath, $finalPath)) throw new RuntimeException('The database export could not be finalized.');
        @chmod($finalPath, 0600);
        $size = (int) filesize($finalPath);
        $manifest = [
            'filename' => $filename,
            'database' => $database,
            'created_at' => date(DATE_ATOM),
            'size_bytes' => $size,
            'status' => 'available',
            'backup_type' => $backupType,
        ];
        $manifestPayload = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $manifest['hmac'] = hash_hmac('sha256', $manifestPayload, $key);
        if (file_put_contents($finalPath . '.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            @unlink($finalPath);
            throw new RuntimeException('The backup was created but its protected history record could not be saved.');
        }
        @chmod($finalPath . '.json', 0600);
        return $manifest;
    } finally {
        @unlink($clientConfig);
        @unlink($rawPath);
        @unlink($errorPath);
        @unlink($partialPath);
    }
}

function backup_validate_file(string $path): array
{
    $handle = @fopen($path, 'rb');
    if (!$handle) throw new RuntimeException('The SQL backup file could not be read.');
    try {
        $lines = [];
        for ($index = 0; $index < 5; $index++) {
            $line = fgets($handle, 512);
            if ($line === false || strlen($line) >= 511) throw new RuntimeException('This is not a supported Nardeth SQL backup.');
            $lines[] = rtrim($line, "\r\n");
        }
        $blank = fgets($handle, 16);
        if ($blank === false || trim($blank) !== '') throw new RuntimeException('This is not a supported Nardeth SQL backup.');
        $patterns = [
            '/^-- NARDETH_BACKUP_FORMAT: ([0-9]+)$/',
            '/^-- NARDETH_DATABASE: ([A-Za-z0-9_]+)$/',
            '/^-- NARDETH_SIZE_BYTES: ([0-9]+)$/',
            '/^-- NARDETH_SHA256: ([a-f0-9]{64})$/',
            '/^-- NARDETH_HMAC_SHA256: ([a-f0-9]{64})$/',
        ];
        $values = [];
        foreach ($patterns as $index => $pattern) {
            if (!preg_match($pattern, $lines[$index], $matches)) throw new RuntimeException('This is not a supported Nardeth SQL backup.');
            $values[] = $matches[1];
        }
        [$format, $database, $declaredSize, $declaredHash, $signature] = $values;
        if ($format !== NARDETH_BACKUP_FORMAT || $database !== NARDETH_BACKUP_DATABASE) {
            throw new RuntimeException('The backup format or database name is not supported.');
        }
        $actualSize = (int) filesize($path) - (int) ftell($handle);
        if ($actualSize < 1 || $actualSize !== (int) $declaredSize) throw new RuntimeException('The SQL backup is incomplete or has been modified.');
        $context = hash_init('sha256');
        hash_update_stream($context, $handle);
        $actualHash = hash_final($context);
        if (!hash_equals($declaredHash, $actualHash)) throw new RuntimeException('The SQL backup checksum does not match.');
        $expectedSignature = hash_hmac(
            'sha256',
            backup_signed_metadata($database, (int) $declaredSize, $actualHash),
            backup_signing_key()
        );
        if (!hash_equals($signature, $expectedSignature)) throw new RuntimeException('This SQL file was not signed by this Nardeth backup system.');
        return ['database' => $database, 'size_bytes' => (int) filesize($path), 'sha256' => $actualHash];
    } finally {
        fclose($handle);
    }
}

function backup_history(): array
{
    $directory = backup_directory();
    $key = backup_signing_key();
    $items = [];
    foreach (glob($directory . DIRECTORY_SEPARATOR . '*.sql') ?: [] as $path) {
        if (!is_file($path)) continue;
        $filename = basename($path);
        if (!backup_valid_filename($filename)) continue;
        $manifestPath = $path . '.json';
        $manifest = is_file($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : null;
        $status = 'unavailable';
        $backupType = 'unknown';
        $createdAt = date(DATE_ATOM, (int) filemtime($path));
        if (is_array($manifest) && isset($manifest['hmac'], $manifest['size_bytes'], $manifest['created_at'])) {
            $signature = (string) $manifest['hmac'];
            unset($manifest['hmac']);
            $payload = json_encode($manifest, JSON_UNESCAPED_SLASHES);
            if (is_string($payload) && hash_equals(hash_hmac('sha256', $payload, $key), $signature)
                && (int) $manifest['size_bytes'] === (int) filesize($path)
                && ($manifest['database'] ?? '') === NARDETH_BACKUP_DATABASE) {
                $status = 'available';
                $createdAt = (string) $manifest['created_at'];
                $recordedType = $manifest['backup_type'] ?? null;
                if (in_array($recordedType, ['manual', 'automatic_safety'], true)) $backupType = $recordedType;
            }
        }
        $items[] = [
            'filename' => $filename,
            'created_at' => $createdAt,
            'size_bytes' => (int) filesize($path),
            'status' => $status,
            'backup_type' => $backupType,
        ];
    }
    usort($items, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));
    return $items;
}

function backup_max_upload_bytes(): int
{
    $configured = filter_var(getenv('NARDETH_BACKUP_MAX_UPLOAD_BYTES') ?: '1073741824', FILTER_VALIDATE_INT);
    return $configured !== false && $configured > 0 ? $configured : 1073741824;
}

function backup_php_request_limit_bytes(): int
{
    $limits = [backup_max_upload_bytes()];
    foreach (['upload_max_filesize','post_max_size'] as $setting) {
        $value = trim((string) ini_get($setting));
        if ($value === '' || $value === '0') continue;
        $unit = strtolower(substr($value, -1));
        $number = (float) $value;
        $multiplier = match ($unit) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 };
        $limits[] = (int) ($number * $multiplier);
    }
    return min($limits);
}

function backup_upload_chunk_bytes(): int
{
    $requestLimit = backup_php_request_limit_bytes();
    if ($requestLimit < 131072) return 0;
    return min(4 * 1024 * 1024, max(65536, (int) floor($requestLimit * 0.75)));
}

function backup_cleanup_staged(): void
{
    $directory = backup_staging_directory();
    $expiry = time() - NARDETH_BACKUP_STAGE_TTL;
    foreach (glob($directory . DIRECTORY_SEPARATOR . '*.sql') ?: [] as $path) {
        $expectedManifest = substr($path, 0, -4) . '.json';
        $legacyManifest = $path . '.json';
        $isExpired = is_file($path) && filemtime($path) < $expiry;
        $isBrokenLegacyStage = is_file($path) && !is_file($expectedManifest) && is_file($legacyManifest);
        if ($isExpired || $isBrokenLegacyStage) {
            @unlink($path);
            @unlink($expectedManifest);
            @unlink($legacyManifest);
        }
    }
    $incoming = $directory . DIRECTORY_SEPARATOR . 'incoming';
    foreach (glob($incoming . DIRECTORY_SEPARATOR . '*') ?: [] as $uploadDirectory) {
        if (!is_dir($uploadDirectory) || is_link($uploadDirectory) || filemtime($uploadDirectory) >= $expiry
            || !preg_match('/^[a-f0-9]{64}$/', basename($uploadDirectory))) continue;
        foreach (glob($uploadDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $item) {
            $name = basename($item);
            if (is_file($item) && !is_link($item)
                && ($name === 'manifest.json' || $name === 'upload.lock' || preg_match('/^\d{8}\.chunk$/', $name))) {
                @unlink($item);
            }
        }
        @rmdir($uploadDirectory);
    }
}

function backup_operation_lock(int $operation): mixed
{
    $path = backup_directory() . DIRECTORY_SEPARATOR . '.restore-operation.lock';
    $handle = @fopen($path, 'c');
    if (!$handle || !flock($handle, $operation | LOCK_NB)) {
        if (is_resource($handle)) fclose($handle);
        throw new RuntimeException('Another backup or restore operation is in progress. Try again shortly.');
    }
    return $handle;
}

function backup_restore_file(string $path, string $errorPath): array
{
    $database = backup_configured_database_name();
    $clientConfig = backup_client_config();
    try {
        $command = [
            backup_mysql_binary('client'),
            '--defaults-extra-file=' . $clientConfig,
            '--default-character-set=utf8mb4',
            '--binary-mode=1',
            '--database=' . $database,
        ];
        return backup_run_process($command, $errorPath, $path);
    } finally {
        @unlink($clientConfig);
    }
}

function backup_tables_in_file(string $path): array
{
    $handle = @fopen($path, 'rb');
    if (!$handle) throw new RuntimeException('The backup table list could not be read.');
    $tables = [];
    try {
        while (($line = fgets($handle)) !== false) {
            if (preg_match('/^CREATE TABLE(?: IF NOT EXISTS)?\s+`([A-Za-z0-9_]+)`\s*\(/i', $line, $matches)) {
                $tables[] = $matches[1];
            }
        }
    } finally {
        fclose($handle);
    }
    $tables = array_values(array_unique($tables));
    sort($tables, SORT_STRING);
    if (array_diff(backup_core_tables(), $tables)) {
        throw new RuntimeException('The backup is missing required Nardeth core tables.');
    }
    return $tables;
}

function backup_verify_database(array $expectedTables): array
{
    $expectedTables = array_values(array_unique(array_filter($expectedTables, 'is_string')));
    if (array_diff(backup_core_tables(), $expectedTables)) {
        throw new RuntimeException('The backup table list is missing required Nardeth core tables.');
    }
    $database = backup_configured_database_name();
    $directory = backup_directory();
    $clientConfig = backup_client_config();
    $outputPath = $directory . DIRECTORY_SEPARATOR . '.verify-' . bin2hex(random_bytes(8)) . '.txt';
    $errorPath = $directory . DIRECTORY_SEPARATOR . '.verify-' . bin2hex(random_bytes(8)) . '.log';
    try {
        $command = [
            backup_mysql_binary('client'),
            '--defaults-extra-file=' . $clientConfig,
            '--database=' . $database,
            '--batch',
            '--skip-column-names',
            '--execute=SHOW TABLES',
        ];
        $result = backup_run_process($command, $errorPath, null, $outputPath);
        if ($result['exit_code'] !== 0) throw new RuntimeException('The database connection check failed after restoration.');
        $tables = array_values(array_filter(array_map('trim', file($outputPath, FILE_IGNORE_NEW_LINES) ?: [])));
        $missing = array_values(array_diff($expectedTables, $tables));
        if ($missing) {
            throw new RuntimeException('The restored database is missing tables from the selected backup: ' . implode(', ', $missing) . '.');
        }
        return ['connection' => 'Connected', 'table_count' => count($tables)];
    } finally {
        @unlink($clientConfig);
        @unlink($outputPath);
        @unlink($errorPath);
    }
}
