<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$email = strtolower(trim($argv[1] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Usage: php backend/auth/create_admin.php admin@example.com\n"); exit(2); }
$password = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
try {
    $username='admin'.bin2hex(random_bytes(6));
    $stmt=db()->prepare("INSERT INTO users (email,username,password_hash,role,full_name,position) VALUES (?,?,?,'admin',?, 'Administrator')");
    $stmt->execute([$email,$username,password_hash($password,PASSWORD_DEFAULT),'Administrator']);
    fwrite(STDOUT, "Admin created. Save this initial password now: {$password}\n");
} catch (PDOException $e) {
    if($e->getCode()==='23000') fwrite(STDERR,"That email already exists.\n"); else { error_log($e->getMessage()); fwrite(STDERR,"Admin creation failed.\n"); }
    exit(1);
}
