<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $host = getenv('NARDETH_DB_HOST') ?: '127.0.0.1';
    $name = getenv('NARDETH_DB_NAME') ?: 'nardeth_catering_db';
    $user = getenv('NARDETH_DB_USER') ?: 'root';
    $pass = getenv('NARDETH_DB_PASS') ?: '';
    $pdo = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ini_set('session.cookie_secure', '1');
    session_start();
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_method(string $method): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== strtoupper($method)) {
        header('Allow: ' . strtoupper($method));
        json_response(['error' => 'Method not allowed.'], 405);
    }
}

function request_data(): array
{
    if (defined('NARDETH_API_REQUEST_ACTIVE')) {
        $apiData = $GLOBALS['NARDETH_API_REQUEST_DATA'] ?? null;
        return is_array($apiData) ? $apiData : [];
    }
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) $data = $_POST;
    return $data;
}

function require_user(?string $role = null): array
{
    if (defined('NARDETH_API_AUTH_USER')) {
        $user = constant('NARDETH_API_AUTH_USER');
    } else {
        start_secure_session();
        $user = $_SESSION['user'] ?? null;
    }
    if (!is_array($user)) json_response(['error' => 'Authentication required.'], 401);
    if ($role !== null && ($user['role'] ?? '') !== $role) json_response(['error' => 'Forbidden.'], 403);
    return $user;
}

function require_csrf(): void
{
    if (defined('NARDETH_API_BEARER_AUTH') && constant('NARDETH_API_BEARER_AUTH') === true) return;
    start_secure_session();
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        $payload = json_decode(file_get_contents('php://input') ?: '', true);
        if (is_array($payload)) $token = (string)($payload['_csrf_token'] ?? $payload['csrf_token'] ?? $token);
    }
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        json_response(['error' => 'Invalid security token. Refresh and try again.'], 419);
    }
}

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function positive_int(mixed $value): ?int
{
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $number === false ? null : $number;
}
