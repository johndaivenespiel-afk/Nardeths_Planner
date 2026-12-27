<?php
declare(strict_types=1);

function api_static_routes(): array
{
    return [
        'GET' => [
            '' => ['type' => 'health'],
            '/services' => ['legacy' => 'services/read.php', 'auth' => false],
            '/packages' => ['legacy' => 'packages/read.php', 'auth' => false],
            '/auth/me' => ['type' => 'identity', 'auth' => true],
            '/bookings' => ['legacy' => 'bookings/read.php', 'auth' => true],
            '/appointments' => ['legacy' => 'appointments/read.php', 'auth' => true],
            '/payments' => ['legacy' => 'payments/read.php', 'auth' => true],
            '/notifications' => ['legacy' => 'notifications/read.php', 'auth' => true],
            '/profile' => ['legacy' => 'profile/read.php', 'auth' => true],
            '/admin/customers' => ['legacy' => 'customers/read.php', 'auth' => true],
            '/admin/services' => ['legacy' => 'services/manage.php', 'auth' => true],
            '/admin/packages' => ['legacy' => 'packages/manage.php', 'auth' => true],
            '/admin/dashboard' => ['legacy' => 'dashboard/stats.php', 'auth' => true],
            '/admin/reports' => ['legacy' => 'reports/data.php', 'auth' => true],
            '/admin/calendar/activities' => ['legacy' => 'calendar/read.php', 'auth' => true],
            '/admin/calendar/categories' => ['legacy' => 'calendar/categories.php', 'auth' => true],
            '/admin/calendar/bookings' => ['legacy' => 'calendar/bookings.php', 'auth' => true],
        ],
        'POST' => [
            '/auth/token' => ['type' => 'issue_token', 'auth' => false],
            '/bookings' => ['legacy' => 'bookings/create.php', 'auth' => true, 'legacy_method' => 'POST'],
            '/appointments' => ['legacy' => 'appointments/create.php', 'auth' => true, 'legacy_method' => 'POST'],
            '/payments' => ['legacy' => 'payments/create.php', 'auth' => true, 'legacy_method' => 'POST'],
            '/admin/services' => ['legacy' => 'services/save.php', 'auth' => true, 'legacy_method' => 'POST', 'create_only' => true],
            '/admin/calendar/activities' => ['legacy' => 'calendar/save.php', 'auth' => true, 'legacy_method' => 'POST', 'create_only' => true, 'create_id_field' => 'activity_id'],
            '/admin/calendar/categories' => ['legacy' => 'calendar/category-save.php', 'auth' => true, 'legacy_method' => 'POST', 'create_only' => true, 'create_id_field' => 'category_id'],
        ],
        'PUT' => [
            '/profile' => ['legacy' => 'profile/update.php', 'auth' => true, 'legacy_method' => 'POST'],
            '/profile/password' => ['legacy' => 'profile/password.php', 'auth' => true, 'legacy_method' => 'POST'],
        ],
        'PATCH' => [
            '/profile' => ['legacy' => 'profile/update.php', 'auth' => true, 'legacy_method' => 'POST', 'patch_resource' => 'profile'],
            '/profile/password' => ['legacy' => 'profile/password.php', 'auth' => true, 'legacy_method' => 'POST'],
            '/notifications/read' => ['legacy' => 'notifications/update.php', 'auth' => true, 'legacy_method' => 'POST'],
        ],
        'DELETE' => [
            '/auth/token' => ['type' => 'revoke_token', 'auth' => true],
        ],
    ];
}

function api_dynamic_route(string $method, string $path): ?array
{
    $id = '([1-9][0-9]*)';
    $routes = [
        ['GET', '~^/bookings/' . $id . '$~', 'bookings/read.php', 'query_id', 'id'],
        ['GET', '~^/appointments/' . $id . '$~', 'appointments/read.php', 'query_id', 'id'],
        ['PATCH', '~^/(?:admin/)?bookings/' . $id . '/status$~', 'bookings/update.php', 'body_id', 'booking_id'],
        ['PUT', '~^/(?:admin/)?bookings/' . $id . '/status$~', 'bookings/update.php', 'body_id', 'booking_id'],
        ['DELETE', '~^/admin/bookings/' . $id . '$~', 'bookings/delete.php', 'body_id', 'booking_id'],
        ['PATCH', '~^/appointments/' . $id . '$~', 'appointments/action.php', 'body_id', 'appointment_id'],
        ['PUT', '~^/appointments/' . $id . '$~', 'appointments/action.php', 'body_id', 'appointment_id'],
        ['PATCH', '~^/payments/' . $id . '$~', 'payments/update.php', 'body_id', 'payment_id'],
        ['PUT', '~^/payments/' . $id . '$~', 'payments/update.php', 'body_id', 'payment_id'],
        ['PATCH', '~^/admin/services/' . $id . '$~', 'services/save.php', 'body_id', 'service_id'],
        ['PUT', '~^/admin/services/' . $id . '$~', 'services/save.php', 'body_id', 'service_id'],
        ['DELETE', '~^/admin/services/' . $id . '$~', 'services/delete.php', 'body_id', 'service_id'],
        ['PATCH', '~^/admin/calendar/activities/' . $id . '$~', 'calendar/save.php', 'body_id', 'activity_id'],
        ['PUT', '~^/admin/calendar/activities/' . $id . '$~', 'calendar/save.php', 'body_id', 'activity_id'],
        ['DELETE', '~^/admin/calendar/activities/' . $id . '$~', 'calendar/delete.php', 'body_id', 'activity_id'],
        ['PATCH', '~^/admin/calendar/categories/' . $id . '$~', 'calendar/category-save.php', 'body_id', 'category_id'],
        ['PUT', '~^/admin/calendar/categories/' . $id . '$~', 'calendar/category-save.php', 'body_id', 'category_id'],
        ['DELETE', '~^/admin/calendar/categories/' . $id . '$~', 'calendar/category-delete.php', 'body_id', 'category_id'],
        ['PATCH', '~^/admin/packages/' . $id . '$~', 'packages/save.php', 'body_id', 'package_id'],
        ['PUT', '~^/admin/packages/' . $id . '$~', 'packages/save.php', 'body_id', 'package_id'],
        ['PATCH', '~^/notifications/' . $id . '/read$~', 'notifications/update.php', 'body_id', 'notification_id'],
        ['PUT', '~^/notifications/' . $id . '/read$~', 'notifications/update.php', 'body_id', 'notification_id'],
        ['DELETE', '~^/notifications/' . $id . '$~', 'notifications/delete.php', 'body_id', 'notification_id'],
    ];

    foreach ($routes as [$routeMethod, $pattern, $legacy, $idMode, $idField]) {
        if ($method === $routeMethod && preg_match($pattern, $path, $matches)) {
            $parsedId = filter_var($matches[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($parsedId === false) return ['type' => 'invalid_id'];
            $route = [
                'legacy' => $legacy,
                'auth' => true,
                'legacy_method' => in_array($method, ['GET'], true) ? 'GET' : 'POST',
                $idMode => (int) $parsedId,
                'id_field' => $idField,
                'api_method' => $method,
            ];
            if ($method === 'PATCH') {
                if ($legacy === 'services/save.php') $route['patch_resource'] = 'service';
                elseif ($legacy === 'packages/save.php') $route['patch_resource'] = 'package';
                elseif ($legacy === 'payments/update.php') $route['patch_resource'] = 'payment';
                elseif ($legacy === 'bookings/update.php') $route['patch_resource'] = 'booking_status';
                elseif ($legacy === 'calendar/save.php') $route['patch_resource'] = 'calendar_activity';
                elseif ($legacy === 'calendar/category-save.php') $route['patch_resource'] = 'calendar_category';
            }
            return $route;
        }
    }
    return null;
}

function api_merge_patch_payload(array $route, array $data): array
{
    $resource = (string) ($route['patch_resource'] ?? '');
    if ($resource === '') return $data;
    $user = api_authenticated_user(true);
    if (in_array($resource, ['service', 'package', 'payment', 'booking_status', 'calendar_activity', 'calendar_category'], true)
        && ($user['role'] ?? '') !== 'admin') {
        api_json_response(['error' => 'Forbidden.'], 403);
    }

    $pdo = db();
    if ($resource === 'profile') {
        if (($user['role'] ?? '') === 'customer') {
            $statement = $pdo->prepare(
                'SELECT u.email,u.username,c.full_name,c.phone,c.address
                 FROM users u JOIN customers c ON c.user_id=u.id WHERE u.id=?'
            );
        } else {
            $statement = $pdo->prepare(
                'SELECT email,username,full_name,phone,position FROM users WHERE id=?'
            );
        }
        $statement->execute([(int) $user['id']]);
        $current = $statement->fetch();
        if (!$current) api_json_response(['error' => 'Profile not found.'], 404);
        return array_replace($current, $data);
    }

    $id = (int) ($route['body_id'] ?? 0);
    if ($resource === 'service') {
        $statement = $pdo->prepare('SELECT service_id,name,description,category,price,is_active,is_customer_selectable FROM services WHERE service_id=?');
        $statement->execute([$id]);
        $current = $statement->fetch();
    } elseif ($resource === 'package') {
        $statement = $pdo->prepare('SELECT package_id,name,description,price,is_active FROM packages WHERE package_id=?');
        $statement->execute([$id]);
        $current = $statement->fetch();
        if ($current) {
            $services = $pdo->prepare('SELECT service_id FROM package_services WHERE package_id=? ORDER BY service_id');
            $services->execute([$id]);
            $current['service_ids'] = array_map('intval', $services->fetchAll(PDO::FETCH_COLUMN));
        }
    } elseif ($resource === 'payment') {
        $statement = $pdo->prepare('SELECT payment_id,booking_id,amount,payment_method,payment_status,reference_note FROM payments WHERE payment_id=?');
        $statement->execute([$id]);
        $current = $statement->fetch();
    } elseif ($resource === 'calendar_activity') {
        $statement = $pdo->prepare(
            'SELECT title,description,category_id,booking_id,activity_date,start_time,end_time,location,status
             FROM calendar_activities WHERE activity_id=?'
        );
        $statement->execute([$id]);
        $current = $statement->fetch();
        if ($current) {
            $current['start_time'] = substr((string) $current['start_time'], 0, 5);
            $current['end_time'] = substr((string) $current['end_time'], 0, 5);
        }
    } elseif ($resource === 'calendar_category') {
        $statement = $pdo->prepare('SELECT category_name,category_group FROM activity_categories WHERE category_id=?');
        $statement->execute([$id]);
        $current = $statement->fetch();
    } else {
        $statement = $pdo->prepare('SELECT payment_due_date FROM bookings WHERE booking_id=?');
        $statement->execute([$id]);
        $dueDate = $statement->fetchColumn();
        $current = $dueDate === false ? false : ['payment_due_date' => $dueDate];
    }
    if (!$current) api_json_response(['error' => 'Resource not found.'], 404);
    return array_replace($current, $data);
}

function api_resolve_route(string $method, string $path): ?array
{
    $routes = api_static_routes();
    if (isset($routes[$method][$path])) return $routes[$method][$path];
    return api_dynamic_route($method, $path);
}

function api_known_path_methods(string $path): array
{
    $methods = [];
    foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        if (api_resolve_route($method, $path) !== null) $methods[] = $method;
    }
    return $methods;
}

function api_dispatch_legacy(array $route, array $data): never
{
    if (isset($route['query_id'])) {
        $_GET['id'] = (int) $route['query_id'];
    }
    if (isset($route['body_id'])) {
        $data[(string) $route['id_field']] = (int) $route['body_id'];
    }
    $GLOBALS['NARDETH_API_REQUEST_DATA'] = $data;
    $_POST = $data;
    $_SERVER['REQUEST_METHOD'] = (string) ($route['legacy_method'] ?? 'GET');
    $backendPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, (string) $route['legacy']);
    if (!is_file($backendPath)) api_json_response(['error' => 'API operation is unavailable.'], 500);
    require $backendPath;
    api_json_response(['error' => 'API operation did not return a response.'], 500);
}
