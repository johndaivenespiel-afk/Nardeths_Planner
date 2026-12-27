<?php
declare(strict_types=1);

function api_json_response(array $data, int $status = 200): never
{
    json_response($data, $status);
}

function api_normalize_origin(string $origin): ?string
{
    $parts = parse_url(trim($origin));
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) return null;
    if (!in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)) return null;
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return null;
    if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') return null;
    $host = strtolower((string) $parts['host']);
    if (str_contains($host, ':')) $host = '[' . trim($host, '[]') . ']';
    $scheme = strtolower((string) $parts['scheme']);
    $portNumber = isset($parts['port']) ? (int) $parts['port'] : null;
    $port = $portNumber !== null && !(($scheme === 'http' && $portNumber === 80) || ($scheme === 'https' && $portNumber === 443))
        ? ':' . $portNumber
        : '';
    return $scheme . '://' . $host . $port;
}

function api_apply_cors(): void
{
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '') return;
    $normalizedOrigin = api_normalize_origin($origin);
    $serverScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $serverOrigin = api_normalize_origin($serverScheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? ''));
    $allowed = $normalizedOrigin !== null && $normalizedOrigin === $serverOrigin;
    $configured = getenv('NARDETH_API_ALLOWED_ORIGINS') ?: '';
    foreach (explode(',', $configured) as $candidate) {
        $candidate = trim($candidate);
        if ($candidate !== '' && $normalizedOrigin !== null && api_normalize_origin($candidate) === $normalizedOrigin) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed) api_json_response(['error' => 'Origin is not allowed.'], 403);
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, X-CSRF-Token');
    header('Access-Control-Max-Age: 600');
}

function api_authorization_header(): string
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    if (!is_array($headers)) $headers = [];
    $header = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? $headers['Authorization']
        ?? $headers['authorization']
        ?? '';
    return trim((string) $header);
}

function api_bearer_token(): ?string
{
    $header = api_authorization_header();
    if ($header === '') return null;
    if (!preg_match('/^Bearer\s+([A-Za-z0-9_-]{43})$/i', $header, $matches)) {
        api_json_response(['error' => 'Invalid bearer token.'], 401);
    }
    return $matches[1];
}

function api_authenticated_user(bool $required = true): ?array
{
    if (defined('NARDETH_API_AUTH_USER')) return (array) constant('NARDETH_API_AUTH_USER');
    $token = api_bearer_token();
    if ($token !== null) {
        try {
            $statement = db()->prepare(
                'SELECT u.id,u.email,u.role,COALESCE(c.full_name,u.full_name) AS full_name,c.customer_id
                 FROM api_tokens t
                 JOIN users u ON u.id=t.user_id
                 LEFT JOIN customers c ON c.user_id=u.id
                 WHERE t.token_hash=? AND t.revoked_at IS NULL AND t.expires_at>UTC_TIMESTAMP()
                   AND u.is_active=1 AND u.is_sample=0
                 LIMIT 1'
            );
            $statement->execute([hash('sha256', $token)]);
            $row = $statement->fetch();
        } catch (Throwable $error) {
            error_log('API authentication: ' . $error->getMessage());
            api_json_response(['error' => 'Authentication is temporarily unavailable.'], 500);
        }
        if (!$row) api_json_response(['error' => 'Authentication required.'], 401);
        $user = [
            'id' => (int) $row['id'],
            'customer_id' => $row['customer_id'] !== null ? (int) $row['customer_id'] : null,
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
            'name' => (string) ($row['full_name'] ?: 'Admin'),
        ];
        define('NARDETH_API_AUTH_USER', $user);
        define('NARDETH_API_BEARER_AUTH', true);
        define('NARDETH_API_TOKEN_HASH', hash('sha256', $token));
        return $user;
    }

    start_secure_session();
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        if ($required) api_json_response(['error' => 'Authentication required.'], 401);
        return null;
    }
    return $user;
}

function api_safe_user(array $user): array
{
    return [
        'id' => (int) ($user['id'] ?? 0),
        'customer_id' => isset($user['customer_id']) ? (int) $user['customer_id'] : null,
        'email' => (string) ($user['email'] ?? ''),
        'role' => (string) ($user['role'] ?? ''),
        'name' => (string) ($user['name'] ?? 'User'),
    ];
}

function api_require_bearer_hash(): string
{
    $user = api_authenticated_user(true);
    if (!defined('NARDETH_API_TOKEN_HASH')) {
        api_json_response(['error' => 'A bearer token is required.'], 401);
    }
    return (string) constant('NARDETH_API_TOKEN_HASH');
}
