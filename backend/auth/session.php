<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
start_secure_session();
json_response(['user' => $_SESSION['user'] ?? null, 'csrf_token' => csrf_token()]);
