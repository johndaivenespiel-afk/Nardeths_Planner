<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/controllers/auth.php';
require_once __DIR__ . '/routes.php';

set_exception_handler(static function (Throwable $error): void {
    error_log('REST API: ' . $error->getMessage());
    if (!headers_sent()) api_json_response(['error' => 'The request could not be completed.'], 500);
    exit;
});

api_apply_cors();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$path = api_request_path();
if ($path === null) {
    api_json_response(['error' => 'Use the versioned API path /api/v1.'], 404);
}

$route = api_resolve_route($method, $path);
if (!$route) {
    $allowed = api_known_path_methods($path);
    if ($allowed) {
        header('Allow: ' . implode(', ', $allowed) . ', OPTIONS');
        api_json_response(['error' => 'Method not allowed.'], 405);
    }
    api_json_response(['error' => 'API route not found.'], 404);
}
if (($route['type'] ?? '') === 'invalid_id') api_json_response(['error' => 'The resource ID is invalid.'], 400);

$data = [];
if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    $data = api_request_payload();
    if (($route['create_only'] ?? false) === true) {
        unset($data[(string) ($route['create_id_field'] ?? 'service_id')]);
    }
    $GLOBALS['NARDETH_API_REQUEST_DATA'] = $data;
}

if (($route['auth'] ?? false) === true) api_authenticated_user(true);

if (($route['api_method'] ?? '') === 'PATCH' || ($route['patch_resource'] ?? '') === 'profile') {
    $data = api_merge_patch_payload($route, $data);
    $GLOBALS['NARDETH_API_REQUEST_DATA'] = $data;
}

switch ($route['type'] ?? '') {
    case 'health':
        api_json_response(['ok' => true, 'api_version' => 'v1']);
    case 'issue_token':
        api_issue_token($data);
    case 'identity':
        api_current_identity();
    case 'revoke_token':
        api_revoke_current_token();
}

if (isset($route['legacy'])) api_dispatch_legacy($route, $data);
api_json_response(['error' => 'API route is not configured.'], 500);
