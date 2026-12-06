<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

/**
 * Pengelolaan session terpusat ReconBank.
 *
 * Bertanggung jawab atas konfigurasi cookie, rotasi session ID,
 * fingerprint, idle timeout, absolute lifetime, dan penghancuran session.
 */
final class SessionService
{
    private const COOKIE_NAME = 'RECONBANKSESSID';

    private const DEFAULT_COOKIE_PATH = '/ReconBank/public/';

    private const SESSION_META_KEY = '_reconbank_session';

    private const DEFAULT_IDLE_TIMEOUT = 1800;      // 30 menit
    private const DEFAULT_ABSOLUTE_TIMEOUT = 28800; // 8 jam
    private const DEFAULT_REGENERATE_INTERVAL = 900; // 15 menit

    private static function isHttps(): bool
    {
        if (env_bool('SESSION_COOKIE_SECURE', false)) {
            return true;
        }

        return in_array(
            strtolower((string) ($_SERVER['HTTPS'] ?? '')),
            ['on', '1'],
            true
        );
    }

    public static function idleTimeout(): int
    {
        $value = env_int(
            'SESSION_IDLE_TIMEOUT',
            self::DEFAULT_IDLE_TIMEOUT
        );

        return $value > 0 ? $value : self::DEFAULT_IDLE_TIMEOUT;
    }

    public static function absoluteTimeout(): int
    {
        $value = env_int(
            'SESSION_ABSOLUTE_TIMEOUT',
            self::DEFAULT_ABSOLUTE_TIMEOUT
        );

        return $value > 0 ? $value : self::DEFAULT_ABSOLUTE_TIMEOUT;
    }

    private static function regenerateInterval(): int
    {
        $value = env_int(
            'SESSION_REGENERATE_INTERVAL',
            self::DEFAULT_REGENERATE_INTERVAL
        );

        return $value > 0 ? $value : self::DEFAULT_REGENERATE_INTERVAL;
    }

    private static function cookiePath(): string
    {
        $path = env('SESSION_COOKIE_PATH', self::DEFAULT_COOKIE_PATH);

        return is_string($path) && $path !== ''
            ? $path
            : self::DEFAULT_COOKIE_PATH;
    }

    /**
     * Memulai session dengan konfigurasi terpusat.
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (session_status() === PHP_SESSION_DISABLED) {
            throw new RuntimeException('Session PHP tidak tersedia.');
        }

        if (headers_sent()) {
            throw new RuntimeException(
                'Output telah dikirim sebelum session dimulai.'
            );
        }

        $settings = [
            'session.use_strict_mode' => '1',
            'session.use_cookies' => '1',
            'session.use_only_cookies' => '1',
            'session.use_trans_sid' => '0',
            'session.cookie_httponly' => '1',
            'session.sid_length' => '48',
            'session.sid_bits_per_character' => '6',
        ];

        foreach ($settings as $key => $value) {
            if (
                ini_set($key, $value) === false &&
                (string) ini_get($key) !== $value
            ) {
                throw new RuntimeException(
                    'Gagal mengatur konfigurasi session.'
                );
            }
        }

        if (session_name(self::COOKIE_NAME) === false) {
            throw new RuntimeException('Gagal mengatur nama session.');
        }

        $configured = session_set_cookie_params([
            'lifetime' => 0,
            'path' => self::cookiePath(),
            'domain' => '',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!$configured) {
            throw new RuntimeException('Gagal mengatur session cookie.');
        }

        if (!session_start()) {
            throw new RuntimeException('Gagal memulai session.');
        }

        self::sendNoStoreHeaders();
    }

    /**
     * Mengirim header agar halaman terautentikasi tidak disimpan cache.
     */
    private static function sendNoStoreHeaders(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    /**
     * Fingerprint ringan untuk mendeteksi session yang digunakan
     * pada browser/perangkat berbeda.
     */
    private static function fingerprint(): string
    {
        $key = defined('APP_KEY')
            ? (string) APP_KEY
            : 'reconbank-development-key-change-this-value';

        $userAgent = isset($_SERVER['HTTP_USER_AGENT'])
            && is_string($_SERVER['HTTP_USER_AGENT'])
            ? $_SERVER['HTTP_USER_AGENT']
            : '';

        return hash_hmac('sha256', $userAgent, $key);
    }

    /**
     * Membuat ID session baru tanpa menghapus session lama.
     */
    public static function regenerate(): bool
    {
        self::start();

        if (!session_regenerate_id(true)) {
            return false;
        }

        if (
            isset($_SESSION[self::SESSION_META_KEY]) &&
            is_array($_SESSION[self::SESSION_META_KEY])
        ) {
            $_SESSION[self::SESSION_META_KEY]['regenerated_at'] = time();
        }

        return true;
    }

    /**
     * Menandai session sebagai terautentikasi dan merotasi ID session.
     */
    public static function markAuthenticated(array $user): void
    {
        self::start();

        $userId = isset($user['id']) ? (int) $user['id'] : 0;

        if ($userId <= 0) {
            throw new InvalidArgumentException(
                'Data pengguna session tidak valid.'
            );
        }

        if (!self::regenerate()) {
            throw new RuntimeException('Gagal memperbarui session ID.');
        }

        // Hapus seluruh data lama, termasuk token CSRF pra-login.
        $_SESSION = [];
        $_SESSION['user'] = $user;

        $now = time();

        $_SESSION[self::SESSION_META_KEY] = [
            'user_id' => $userId,
            'created_at' => $now,
            'last_activity' => $now,
            'regenerated_at' => $now,
            'fingerprint' => self::fingerprint(),
        ];
    }

    public static function hasUser(): bool
    {
        return isset($_SESSION['user'])
            && is_array($_SESSION['user']);
    }

    /**
     * Memperbarui waktu aktivitas terakhir.
     */
    public static function touch(): void
    {
        if (
            !isset($_SESSION[self::SESSION_META_KEY]) ||
            !is_array($_SESSION[self::SESSION_META_KEY])
        ) {
            return;
        }

        $_SESSION[self::SESSION_META_KEY]['last_activity'] = time();
    }

    /**
     * Memeriksa validitas session terautentikasi.
     *
     * @return string|null Null jika valid, atau alasan invalidasi.
     */
    public static function validateAuthenticatedSession(): ?string
    {
        $user = $_SESSION['user'] ?? null;
        $meta = $_SESSION[self::SESSION_META_KEY] ?? null;

        if (!is_array($user) || !is_array($meta)) {
            return 'INVALID_SESSION_METADATA';
        }

        $userId = isset($user['id']) ? (int) $user['id'] : 0;

        if ($userId <= 0) {
            return 'INVALID_SESSION_USER';
        }

        if (
            !isset($meta['user_id']) ||
            (int) $meta['user_id'] !== $userId
        ) {
            return 'SESSION_USER_MISMATCH';
        }

        foreach (['created_at', 'last_activity', 'regenerated_at'] as $field) {
            if (!isset($meta[$field]) || !is_int($meta[$field])) {
                return 'INVALID_SESSION_METADATA';
            }
        }

        if (
            !isset($meta['fingerprint']) ||
            !is_string($meta['fingerprint']) ||
            !hash_equals($meta['fingerprint'], self::fingerprint())
        ) {
            return 'SESSION_FINGERPRINT_MISMATCH';
        }

        $now = time();

        if ($now < $meta['created_at'] || $now < $meta['last_activity']) {
            return 'INVALID_SESSION_TIMESTAMP';
        }

        if ($now - $meta['created_at'] > self::absoluteTimeout()) {
            return 'ABSOLUTE_TIMEOUT';
        }

        if ($now - $meta['last_activity'] > self::idleTimeout()) {
            return 'IDLE_TIMEOUT';
        }

        if ($now - $meta['regenerated_at'] > self::regenerateInterval()) {
            if (!self::regenerate()) {
                return 'SESSION_REGENERATION_FAILED';
            }

            $_SESSION[self::SESSION_META_KEY]['regenerated_at'] = $now;
        }

        return null;
    }

    /**
     * Mengakhiri session dan menghapus cookie session.
     */
    public static function destroy(): void
    {
        $_SESSION = [];

        if (
            PHP_SAPI !== 'cli' &&
            ini_get('session.use_cookies')
        ) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!session_destroy()) {
                throw new RuntimeException('Gagal mengakhiri session.');
            }
        }
    }
}
