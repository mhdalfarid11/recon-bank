<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

final class Database
{
    private static ?PDO $connection = null;

    private static function configuration(): array
    {
        $configPath = __DIR__ . '/../config/database.php';

        if (is_file($configPath)) {
            $config = require $configPath;

            if (is_array($config)) {
                return $config;
            }
        }

        // Fallback berbasis environment untuk instalasi baru yang belum
        // memiliki app/config/database.php.
        return [
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env_int('DB_PORT', 3306),
            'database' => env('DB_DATABASE', 'reconbank_db'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
        ];
    }

    public static function connect(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $config = self::configuration();

        foreach (['host', 'port', 'database', 'username', 'charset'] as $key) {
            if (!array_key_exists($key, $config)) {
                throw new RuntimeException(
                    'Konfigurasi database tidak lengkap: ' . $key
                );
            }
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            (int) $config['port'],
            $config['database'],
            $config['charset']
        );

        self::$connection = new PDO(
            $dsn,
            (string) $config['username'],
            (string) ($config['password'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        return self::$connection;
    }
}
