
<?php

require_once __DIR__ . '/Database.php';

final class AuthService
{
    public static function authenticate(
        string $username,
        string $password
    ): ?array {
        $pdo = Database::connect();

        $sql = "
            SELECT
                u.id,
                u.full_name,
                u.username,
                u.email,
                u.password_hash,
                u.status,
                r.role_name
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            WHERE u.username = :username
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['username' => $username]);

        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'ACTIVE') {
            return null;
        }

        if (!password_verify($password, $user['password_hash'])) {
            return null;
        }

        unset($user['password_hash']);

        return $user;
    }

    public static function login(
        string $username,
        string $password
    ): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (headers_sent()) {
                throw new RuntimeException(
                    'Output telah dikirim sebelum session dimulai.'
                );
            }

            session_start();
        }

        $user = self::authenticate($username, $password);

        if (!$user) {
            return false;
        }

        session_regenerate_id(true);

        $_SESSION['user'] = $user;

        return true;
    }

    public static function currentUser(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        return $_SESSION['user'] ?? null;
    }

    public static function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }
}
