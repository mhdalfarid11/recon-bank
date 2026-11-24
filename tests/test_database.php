
<?php

require_once __DIR__ . '/../app/services/Database.php';

try {
    $pdo = Database::connect();

    $result = $pdo->query(
        'SELECT VERSION() AS database_version,
                DATABASE() AS database_name'
    )->fetch();

    echo "====================================\n";
    echo "       RECONBANK DATABASE TEST\n";
    echo "====================================\n";
    echo "Connection : SUCCESS\n";
    echo "Database   : " . $result['database_name'] . "\n";
    echo "Server     : " . $result['database_version'] . "\n";
    echo "====================================\n";
} catch (Throwable $e) {
    echo "DATABASE CONNECTION FAILED\n";
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
