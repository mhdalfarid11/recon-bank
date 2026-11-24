<?php

declare(strict_types=1);

require_once __DIR__ . '/AuthService.php';

final class Authorization
{
    /**
     * Mengambil data pengguna aktif terbaru dari database.
     */
    private static function getFreshUser(): ?array
    {
        $sessionUser = AuthService::currentUser();

        if (!$sessionUser || empty($sessionUser['id'])) {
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

        $stmt->execute([
            'user_id' => (int) $sessionUser['id']
        ]);

        $user = $stmt->fetch();

        if (!$user) {
            AuthService::logout();
            return null;
        }

        // Perbarui data pengguna di session.
        $_SESSION['user'] = $user;

        return $user;
    }

    /**
     * Memastikan pengguna memiliki salah satu role yang diizinkan.
     *
     * Contoh:
     * Authorization::requireRole(['Administrator', 'Auditor']);
     */
    public static function requireRole(array $allowedRoles): array
    {
        $user = self::getFreshUser();

        if (!$user) {
            http_response_code(401);
            exit('401 - Unauthorized. Silakan login kembali.');
        }

        if (!in_array($user['role_name'], $allowedRoles, true)) {
            http_response_code(403);
            exit('403 - Forbidden. Anda tidak memiliki akses.');
        }

        return $user;
    }
}
