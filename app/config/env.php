<?php

declare(strict_types=1);

/**
 * Pemuatan konfigurasi environment ReconBank.
 *
 * Nilai diambil dari environment proses terlebih dahulu, kemudian dari
 * file .env di root project. File .env tidak boleh di-commit ke repository.
 */
if (!function_exists('env')) {
    function env(string $key, $default = null)
    {
        static $loaded = false;

        if (!$loaded) {
            $loaded = true;
            $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env';

            if (is_file($path) && is_readable($path)) {
                $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

                if ($lines !== false) {
                    foreach ($lines as $line) {
                        $line = trim($line);

                        if ($line === '' || $line[0] === '#') {
                            continue;
                        }

                        if (strpos($line, 'export ') === 0) {
                            $line = trim(substr($line, 7));
                        }

                        $separator = strpos($line, '=');

                        if ($separator === false) {
                            continue;
                        }

                        $name = trim(substr($line, 0, $separator));
                        $value = trim(substr($line, $separator + 1));

                        if (
                            $name === '' ||
                            preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $name) !== 1
                        ) {
                            continue;
                        }

                        $length = strlen($value);

                        if ($length >= 2) {
                            $first = $value[0];
                            $last = $value[$length - 1];

                            if (
                                ($first === '"' && $last === '"') ||
                                ($first === "'" && $last === "'")
                            ) {
                                $value = substr($value, 1, -1);
                            }
                        }

                        // Environment proses memiliki prioritas lebih tinggi.
                        if (getenv($name) === false) {
                            putenv($name . '=' . $value);
                            $_ENV[$name] = $value;
                        }
                    }
                }
            }
        }

        $value = getenv($key);

        if ($value === false) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
        }

        return $value === null ? $default : $value;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $value = env($key);

        if ($value === null) {
            return $default;
        }

        $normalized = strtolower(trim((string) $value));

        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }

        if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }

        return $default;
    }
}

if (!function_exists('env_int')) {
    function env_int(string $key, int $default): int
    {
        $value = env($key);

        if ($value === null || !is_numeric($value)) {
            return $default;
        }

        return (int) $value;
    }
}
