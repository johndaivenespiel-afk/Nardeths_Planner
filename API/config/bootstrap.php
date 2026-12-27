<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../middleware/auth.php';

if (!defined('NARDETH_API_REQUEST_ACTIVE')) {
    define('NARDETH_API_REQUEST_ACTIVE', true);
}

function api_request_payload(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 1048577);
    if ($raw === false || trim($raw) === '') return [];
    if (strlen($raw) > 1048576) api_json_response(['error' => 'Request body is too large.'], 413);
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($contentType !== 'application/json') {
        api_json_response(['error' => 'Send request data as application/json.'], 415);
    }
    if (!str_starts_with(ltrim($raw), '{')) {
        api_json_response(['error' => 'The JSON request body must be an object.'], 400);
    }
    try {
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        api_json_response(['error' => 'The request body contains invalid JSON.'], 400);
    }
    if (!is_array($data)) api_json_response(['error' => 'The JSON request body must be an object.'], 400);
    return $data;
}

function api_request_path(): ?string
{
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $uriPath = rawurldecode(is_string($uriPath) ? $uriPath : '/');
    if (!preg_match('~(?:^|/)api(?:/|$)(.*)$~i', $uriPath, $matches)) return null;
    $path = (string) $matches[1];
    $path = preg_replace('~^index\.php/?~i', '', $path) ?? $path;
    if (!preg_match('~^v1(?:/|$)~i', $path)) return null;
    $path = preg_replace('~^v1/?~i', '', $path) ?? $path;
    $path = '/' . trim($path, '/');
    return $path === '/' ? '' : $path;
}
