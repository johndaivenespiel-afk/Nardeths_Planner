<?php
declare(strict_types=1);

/** Return a login-enabled user when the supplied credentials match. */
function authenticate_user(string $email, string $password): ?array
{
    $statement = db()->prepare(
        'SELECT u.id,u.email,u.password_hash,u.role,u.is_sample,
                c.customer_id,COALESCE(c.full_name,u.full_name) AS full_name
         FROM users u
         LEFT JOIN customers c ON c.user_id=u.id
         WHERE u.email=? AND u.is_active=1
         LIMIT 1'
    );
    $statement->execute([$email]);
    $user = $statement->fetch();

    if (!$user || (int) $user['is_sample'] === 1 || !password_verify($password, $user['password_hash'])) {
        return null;
    }

    return $user;
}

/** Keep the browser session shape shared by login and registration flows. */
function authenticated_session_user(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'customer_id' => !empty($user['customer_id']) ? (int) $user['customer_id'] : null,
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
        'name' => (string) ($user['full_name'] ?: 'Admin'),
    ];
}
