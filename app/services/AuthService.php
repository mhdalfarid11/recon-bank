<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AuditService.php';
require_once __DIR__ . '/SessionService.php';

final class AuthService
{
    /**
     * Verifikasi kredensial menggunakan koneksi PDO.
     */
    private static function authenticateUser(
        PDO $pdo,
        string $username,
        string $password,
        ?int &$attemptedUserId
    ): ?array {
        $attemptedUserId = null;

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

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return null;
        }

        // Simpan ID untuk kebutuhan audit login gagal.
        $attemptedUserId = (int) $user['id'];

        if ($user['status'] !== 'ACTIVE') {
            return null;
        }

        if (!password_verify($password, $user['password_hash'])) {
            return null;
        }

        unset($user['password_hash']);

        return $user;
    }

    /**
     * Public authentication method tanpa pembuatan session.
     * Dipertahankan untuk kompatibilitas pengujian service.
     */
    public static function authenticate(
        string $username,
        string $password
    ): ?array {
        $pdo = Database::connect();
        $attemptedUserId = null;

        return self::authenticateUser(
            $pdo,
            $username,
            $password,
            $attemptedUserId
        );
    }

    /**
     * Login, pencatatan audit, dan pembentukan session terautentikasi.
     */
    public static function login(
        string $username,
        string $password
    ): bool {
        SessionService::start();
        $pdo = Database::connect();

        $attemptedUserId = null;

        $user = self::authenticateUser(
            $pdo,
            $username,
            $password,
            $attemptedUserId
        );

        if (!$user) {
            try {
                AuditService::log(
                    $pdo,
                    $attemptedUserId,
                    'LOGIN_FAILED',
                    'USER',
                    $attemptedUserId,
                    [
                        'module' => 'AUTHENTICATION',
                        'status' => 'FAILED',
                        'reason' => 'INVALID_CREDENTIALS',
                    ]
                );
            } catch (Throwable $e) {
                error_log(
                    'ReconBank LOGIN_FAILED audit error: ' .
                        get_class($e)
                );
            }

            // Rotasi ID setelah kegagalan login untuk mengurangi
            // risiko session fixation.
            try {
                SessionService::regenerate();
            } catch (Throwable $e) {
                error_log(
                    'ReconBank login regeneration error: ' .
                        get_class($e)
                );
            }

            return false;
        }

        try {
            AuditService::log(
                $pdo,
                (int) $user['id'],
                'LOGIN_SUCCESS',
                'USER',
                (int) $user['id'],
                [
                    'module' => 'AUTHENTICATION',
                    'status' => 'SUCCESS',
                    'role' => $user['role_name'],
                    'message' => 'User successfully authenticated',
                ]
            );
        } catch (Throwable $e) {
            error_log(
                'ReconBank LOGIN_SUCCESS audit error: ' .
                    get_class($e)
            );

            // Jangan memberikan akses jika audit gagal.
            throw new RuntimeException(
                'Gagal mencatat aktivitas login.',
                0,
                $e
            );
        }

        // Session dibuat setelah audit berhasil, dengan ID baru.
        SessionService::markAuthenticated($user);

        return true;
    }

    /**
     * Mengambil data pengguna aktif terbaru dari database.
     */
    private static function refreshUser(array $sessionUser): ?array
    {
        $userId = isset($sessionUser['id'])
            ? (int) $sessionUser['id']
            : 0;

        if ($userId <= 0) {
            return null;
        }

        $pdo = Database::connect();

        $stmt = $pdo->prepare("
            SELECT
                u.id,
                u.full_name,
                u.username,
                u.email,
                u.status,
                r.role_name
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            WHERE u.id = :user_id
              AND u.status = 'ACTIVE'
            LIMIT 1
        ");

        $stmt->execute(['user_id' => $userId]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($user) ? $user : null;
    }

    /**
     * Mengambil pengguna dari session setelah validasi timeout,
     * fingerprint, dan status akun terbaru di database.
     */
    public static function currentUser(): ?array
    {
        SessionService::start();

        $user = $_SESSION['user'] ?? null;

        if (!is_array($user)) {
            return null;
        }

        $reason = SessionService::validateAuthenticatedSession();

        if ($reason !== null) {
            self::terminateSession($user, $reason);
            return null;
        }

        $freshUser = self::refreshUser($user);

        if ($freshUser === null) {
            self::terminateSession($user, 'ACCOUNT_INACTIVE');
            return null;
        }

        // Sinkronkan perubahan role, nama, atau status akun.
        $_SESSION['user'] = $freshUser;

        SessionService::touch();

        return $freshUser;
    }

    /**
     * Mencatat invalidasi session karena timeout atau anomali.
     */
    private static function terminateSession(
        array $user,
        string $reason
    ): void {
        $userId = isset($user['id']) ? (int) $user['id'] : 0;

        $action = in_array(
            $reason,
            ['IDLE_TIMEOUT', 'ABSOLUTE_TIMEOUT'],
            true
        )
            ? 'SESSION_TIMEOUT'
            : 'SESSION_INVALIDATED';

        if ($userId > 0) {
            try {
                $pdo = Database::connect();

                AuditService::log(
                    $pdo,
                    $userId,
                    $action,
                    'USER',
                    $userId,
                    [
                        'module' => 'AUTHENTICATION',
                        'status' => 'FAILED',
                        'reason' => $reason,
                        'role' => $user['role_name'] ?? 'UNKNOWN',
                    ]
                );
            } catch (Throwable $e) {
                error_log(
                    'ReconBank session invalidation audit error: ' .
                        get_class($e)
                );
            }
        }

        try {
            SessionService::destroy();
        } catch (Throwable $e) {
            error_log(
                'ReconBank session destroy error: ' .
                    get_class($e)
            );
        }
    }

    /**
     * Mengakhiri session pengguna.
     *
     * $manual = true untuk logout melalui tombol Keluar.
     * $reason diisi ketika session diinvalidasi oleh sistem.
     */
    public static function logout(
        bool $manual = false,
        ?string $reason = null
    ): void {
        SessionService::start();

        $user = $_SESSION['user'] ?? null;
        $userId = is_array($user) && isset($user['id'])
            ? (int) $user['id']
            : 0;

        if ($userId > 0 && ($manual || $reason !== null)) {
            $action = $manual
                ? 'LOGOUT'
                : (in_array(
                    $reason,
                    ['IDLE_TIMEOUT', 'ABSOLUTE_TIMEOUT'],
                    true
                )
                    ? 'SESSION_TIMEOUT'
                    : 'SESSION_INVALIDATED');

            try {
                $pdo = Database::connect();

                $details = [
                    'module' => 'AUTHENTICATION',
                    'status' => $manual ? 'SUCCESS' : 'FAILED',
                    'role' => $user['role_name'] ?? 'UNKNOWN',
                    'message' => $manual
                        ? 'User session terminated'
                        : 'Session invalidated by system',
                ];

                if (!$manual && $reason !== null) {
                    $details['reason'] = $reason;
                }

                AuditService::log(
                    $pdo,
                    $userId,
                    $action,
                    'USER',
                    $userId,
                    $details
                );
            } catch (Throwable $e) {
                // Logout tetap berhasil walaupun audit gagal.
                error_log(
                    'ReconBank LOGOUT audit error: ' .
                        get_class($e)
                );
            }
        }

        try {
            SessionService::destroy();
        } catch (Throwable $e) {
            error_log(
                'ReconBank session destroy error: ' .
                    get_class($e)
            );
        }
    }
}
