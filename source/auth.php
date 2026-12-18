<?php
declare(strict_types=1);

require_once __DIR__ . '/flash.php';

function auth_security_config(): array
{
    return [
        'max_login_attempts' => 5,
        'lockout_minutes'    => 15,
        'debug'              => false,
    ];
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect_to(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function current_user(PDO $pdo): ?array
{
    ensure_session();

    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, email, role, is_active, created_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => (int) $userId]);
    $user = $stmt->fetch();

    if (!$user || (int) ($user['is_active'] ?? 0) !== 1) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function is_logged_in(PDO $pdo): bool
{
    return current_user($pdo) !== null;
}

/**
 * @param list<string> $allowedRoles
 */
function has_role(PDO $pdo, array $allowedRoles): bool
{
    $user = current_user($pdo);
    if (!$user) {
        return false;
    }

    return in_array((string) $user['role'], $allowedRoles, true);
}

function can_edit_catalog(PDO $pdo): bool
{
    return has_role($pdo, ['manager', 'admin']);
}

function can_manage_users(PDO $pdo): bool
{
    return has_role($pdo, ['admin']);
}

function require_login(PDO $pdo): array
{
    $user = current_user($pdo);
    if (!$user) {
        set_flash_message('error', 'Сначала войдите в активный аккаунт.');
        redirect_to('login.php');
    }

    return $user;
}

/**
 * @param list<string> $allowedRoles
 */
function require_role(PDO $pdo, array $allowedRoles): array
{
    $user = require_login($pdo);
    if (!in_array((string) $user['role'], $allowedRoles, true)) {
        set_flash_message('error', 'Недостаточно прав для выполнения этого действия.');
        redirect_to('index.php');
    }

    return $user;
}

function login_user(int $userId): void
{
    ensure_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

function logout_user(): void
{
    ensure_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => true,
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    session_destroy();
}

function is_rate_limited(PDO $pdo, string $identifier, string $ip): bool
{
    $cfg = auth_security_config();
    $maxAttempts = (int) $cfg['max_login_attempts'];
    $windowMinutes = (int) $cfg['lockout_minutes'];

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS cnt
         FROM login_attempts
         WHERE (identifier = :identifier OR ip_address = :ip)
           AND attempted_at >= (NOW() - INTERVAL ' . $windowMinutes . ' MINUTE)'
    );
    $stmt->execute([
        ':identifier' => $identifier,
        ':ip'         => $ip,
    ]);

    $row = $stmt->fetch();
    return ((int) ($row['cnt'] ?? 0)) >= $maxAttempts;
}

function record_failed_attempt(PDO $pdo, string $identifier, string $ip): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO login_attempts (identifier, ip_address) VALUES (:identifier, :ip)'
    );
    $stmt->execute([
        ':identifier' => $identifier,
        ':ip'         => $ip,
    ]);
}

function clear_login_attempts(PDO $pdo, string $identifier, string $ip): void
{
    $stmt = $pdo->prepare(
        'DELETE FROM login_attempts WHERE identifier = :identifier OR ip_address = :ip'
    );
    $stmt->execute([
        ':identifier' => $identifier,
        ':ip'         => $ip,
    ]);
}