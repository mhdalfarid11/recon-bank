<?php

declare(strict_types=1);

require_once __DIR__ . '/SessionService.php';

/**
 * Layanan CSRF terpusat.
 *
 * Token disimpan per konteks formulir sehingga token untuk satu aksi
 * tidak dapat dipakai pada aksi lain.
 */
final class CsrfService
{
    private const SESSION_KEY = '_reconbank_csrf';

    private const TOKEN_LENGTH = 64;

    private static function normalizeContext(string $context): string
    {
        $context = strtolower(trim($context));

        if (
            $context === '' ||
            preg_match('/\A[a-z0-9_]{1,40}\z/', $context) !== 1
        ) {
            throw new InvalidArgumentException(
                'Konteks CSRF tidak valid.'
            );
        }

        return $context;
    }

    private static function storage(): array
    {
        if (
            !isset($_SESSION[self::SESSION_KEY]) ||
            !is_array($_SESSION[self::SESSION_KEY])
        ) {
            $_SESSION[self::SESSION_KEY] = [];
        }

        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Menghasilkan token acak yang aman secara kriptografis.
     */
    public static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function isWellFormedToken($token): bool
    {
        return is_string($token)
            && strlen($token) === self::TOKEN_LENGTH
            && ctype_xdigit($token);
    }

    /**
     * Mengambil atau membuat token untuk konteks tertentu.
     */
    public static function token(string $context = 'default'): string
    {
        SessionService::start();

        $context = self::normalizeContext($context);
        $storage = self::storage();
        $token = $storage[$context] ?? null;

        if (!self::isWellFormedToken($token)) {
            $token = self::generateToken();
            $_SESSION[self::SESSION_KEY][$context] = $token;
        }

        return (string) $token;
    }

    /**
     * Memvalidasi token yang dikirim pengguna.
     */
    public static function validate(
        $submittedToken,
        string $context = 'default'
    ): bool {
        SessionService::start();

        $context = self::normalizeContext($context);

        if (!self::isWellFormedToken($submittedToken)) {
            return false;
        }

        $storage = self::storage();
        $expected = $storage[$context] ?? null;

        if (!self::isWellFormedToken($expected)) {
            return false;
        }

        return hash_equals((string) $expected, (string) $submittedToken);
    }

    /**
     * Memvalidasi token yang tidak disimpan pada storage CSRF,
     * misalnya token konfirmasi import yang tersimpan pada preview session.
     */
    public static function validateExpected(
        $submittedToken,
        $expectedToken
    ): bool {
        if (
            !self::isWellFormedToken($submittedToken) ||
            !self::isWellFormedToken($expectedToken)
        ) {
            return false;
        }

        return hash_equals(
            (string) $expectedToken,
            (string) $submittedToken
        );
    }

    /**
     * Merotasi token setelah aksi sensitif berhasil.
     */
    public static function rotate(string $context = 'default'): string
    {
        SessionService::start();

        $context = self::normalizeContext($context);
        $token = self::generateToken();

        $_SESSION[self::SESSION_KEY][$context] = $token;

        return $token;
    }

    /**
     * Menghapus token pada satu atau seluruh konteks.
     */
    public static function clear(?string $context = null): void
    {
        if ($context === null) {
            unset($_SESSION[self::SESSION_KEY]);
            return;
        }

        $context = self::normalizeContext($context);

        if (
            isset($_SESSION[self::SESSION_KEY]) &&
            is_array($_SESSION[self::SESSION_KEY])
        ) {
            unset($_SESSION[self::SESSION_KEY][$context]);
        }
    }
}
