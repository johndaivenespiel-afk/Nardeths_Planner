<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
require_user();
require_csrf();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
json_response(['ok' => true]);
