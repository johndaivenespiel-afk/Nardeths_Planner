<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/auth/credentials.php';

function api_issue_token(array $data): never
{
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $password = (string) ($data['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        api_json_response(['error' => 'Enter your email and password.'], 422);
    }

    try {
        $user = authenticate_user($email, $password);
        if (!$user) api_json_response(['error' => 'Email or password is incorrect.'], 401);

        $configuredDays = filter_var(getenv('NARDETH_API_TOKEN_TTL_DAYS') ?: '30', FILTER_VALIDATE_INT);
        $ttlDays = $configuredDays !== false && $configuredDays >= 1 && $configuredDays <= 90 ? $configuredDays : 30;
        $expiresAtEpoch = time() + ($ttlDays * 86400);
        $expiresAt = gmdate('Y-m-d H:i:s', $expiresAtEpoch);
        $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $tokenHash = hash('sha256', $rawToken);
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO api_tokens(user_id,token_hash,expires_at) VALUES(?,?,?)')
            ->execute([(int) $user['id'], $tokenHash, $expiresAt]);
        $pdo->prepare('UPDATE users SET last_login=NOW() WHERE id=?')->execute([(int) $user['id']]);
        $pdo->commit();

        api_json_response([
            'access_token' => $rawToken,
            'token_type' => 'Bearer',
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expiresAtEpoch),
            'user' => api_safe_user(authenticated_session_user($user)),
        ], 201);
    } catch (Throwable $error) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('API token issue: ' . $error->getMessage());
        api_json_response(['error' => 'Token could not be issued. Check the API migration and database connection.'], 500);
    }
}

function api_current_identity(): never
{
    $user = api_authenticated_user(true);
    api_json_response(['user' => api_safe_user($user)]);
}

function api_revoke_current_token(): never
{
    $tokenHash = api_require_bearer_hash();
    try {
        db()->prepare('UPDATE api_tokens SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=? AND revoked_at IS NULL')
            ->execute([$tokenHash]);
        api_json_response(['ok' => true]);
    } catch (Throwable $error) {
        error_log('API token revoke: ' . $error->getMessage());
        api_json_response(['error' => 'Token could not be revoked.'], 500);
    }
}
