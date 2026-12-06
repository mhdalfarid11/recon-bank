<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../app/services/Database.php';
require_once __DIR__ . '/../app/services/AuditService.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo '[PASS] ' . $message . PHP_EOL;
}

function expectException(
    callable $callback,
    string $expectedClass,
    string $label
): void {
    try {
        $callback();
    } catch (Throwable $e) {
        if ($e instanceof $expectedClass) {
            check(true, $label);
            return;
        }

        throw new RuntimeException(
            $label . ' - unexpected exception: ' . get_class($e) .
            ' (' . $e->getMessage() . ')'
        );
    }

    throw new RuntimeException($label . ' - exception was not thrown');
}

function getAuditRow(PDO $pdo, string $id): array
{
    $stmt = $pdo->prepare("
        SELECT *
        FROM audit_logs
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!is_array($row)) {
        throw new RuntimeException('Audit row not found: ' . $id);
    }

    return $row;
}

function auditFingerprint(PDO $pdo): string
{
    $stmt = $pdo->query("
        SELECT *
        FROM audit_logs
        ORDER BY id ASC
    ");

    $context = hash_init('sha256');

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        hash_update($context, serialize($row));
    }

    return hash_final($context);
}

$exitCode = 0;
$originalServer = $_SERVER;
$pdo = null;

try {
    echo "========================================\n";
    echo " RECONBANK - AUDIT SERVICE TEST\n";
    echo "========================================\n";

    $pdo = Database::connect();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $userStmt = $pdo->query("
        SELECT id
        FROM users
        WHERE status = 'ACTIVE'
        ORDER BY id ASC
        LIMIT 1
    ");
    $userId = (int) $userStmt->fetchColumn();

    check($userId > 0, 'Active test user available');

    $action = 'TEST_AUDIT_SERVICE';
    $details = [
        'module' => 'TEST',
        'status' => 'SUCCESS',
        'sequence' => 1,
    ];

    $beforeCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM audit_logs'
    )->fetchColumn();
    $beforeHash = auditFingerprint($pdo);

    $insertedIds = [];

    if (!$pdo->beginTransaction()) {
        throw new RuntimeException('Unable to start test transaction.');
    }

    echo "\nTEST 1 - Audit Record Write\n";

    $id = AuditService::log(
        $pdo,
        $userId,
        $action,
        'USER',
        $userId,
        $details,
        '127.0.0.1'
    );
    $insertedIds[] = $id;

    $row = getAuditRow($pdo, $id);

    check(
        (int) $row['user_id'] === $userId,
        'User ID stored correctly'
    );
    check($row['action'] === $action, 'Action stored correctly');
    check(
        $row['entity_type'] === 'USER' &&
            (int) $row['entity_id'] === $userId,
        'Entity stored correctly'
    );
    check(
        $row['ip_address'] === '127.0.0.1',
        'Explicit IP stored correctly'
    );
    check(
        json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR)
            === $details,
        'Audit metadata JSON round-trip'
    );
    check(!empty($row['created_at']), 'Timestamp populated');
    check($pdo->inTransaction(), 'Caller transaction preserved');

    echo "\nTEST 2 - Nullable Audit Fields\n";

    $id = AuditService::log($pdo, null, $action);
    $insertedIds[] = $id;
    $row = getAuditRow($pdo, $id);

    check(
        $row['user_id'] === null &&
            $row['entity_type'] === null &&
            $row['entity_id'] === null &&
            $row['ip_address'] === null,
        'Nullable fields preserved'
    );
    check(
        json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR) === [],
        'Empty metadata is valid JSON'
    );

    echo "\nTEST 3 - Request IP Handling\n";

    $_SERVER['REMOTE_ADDR'] = '::1';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.20';

    check(
        AuditService::getRequestIp() === '::1',
        'IPv6 accepted; forwarded header ignored'
    );

    $id = AuditService::log($pdo, $userId, $action);
    $insertedIds[] = $id;
    check(
        getAuditRow($pdo, $id)['ip_address'] === '::1',
        'Request IP fallback stored'
    );

    $_SERVER['REMOTE_ADDR'] = 'invalid-ip';
    check(
        AuditService::getRequestIp() === null,
        'Invalid request IP rejected'
    );

    $_SERVER['REMOTE_ADDR'] = ['invalid'];
    check(
        AuditService::getRequestIp() === null,
        'Non-string request IP rejected'
    );

    unset($_SERVER['REMOTE_ADDR']);
    check(
        AuditService::getRequestIp() === null,
        'Missing request IP returns null'
    );

    echo "\nTEST 4 - Input Validation\n";

    $invalidCases = [
        'Zero user ID' => [0, $action, null, null, [], null],
        'Negative user ID' => [-1, $action, null, null, [], null],
        'Empty action' => [$userId, '', null, null, [], null],
        'Invalid action' => [$userId, 'INVALID ACTION', null, null, [], null],
        'Oversized action' => [$userId, str_repeat('A', 101), null, null, [], null],
        'Invalid entity type' => [$userId, $action, 'INVALID TYPE', null, [], null],
        'Oversized entity type' => [$userId, $action, str_repeat('A', 51), null, [], null],
        'Zero entity ID' => [$userId, $action, 'USER', 0, [], null],
        'Negative entity ID' => [$userId, $action, 'USER', -1, [], null],
        'Missing entity type' => [$userId, $action, null, $userId, [], null],
        'Invalid explicit IP' => [$userId, $action, null, null, [], 'invalid-ip'],
    ];

    foreach ($invalidCases as $label => $args) {
        expectException(
            static function () use ($pdo, $args): void {
                AuditService::log($pdo, ...$args);
            },
            InvalidArgumentException::class,
            $label . ' rejected'
        );
    }

    echo "\nTEST 5 - JSON Encoding Failure\n";

    expectException(
        static function () use ($pdo, $userId, $action): void {
            AuditService::log(
                $pdo,
                $userId,
                $action,
                null,
                null,
                ['value' => "\xFF"]
            );
        },
        JsonException::class,
        'Invalid UTF-8 metadata rejected'
    );

    check(
        (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()
            === $beforeCount + count($insertedIds),
        'Rejected inputs created no audit rows'
    );

    echo "\nTEST 6 - Foreign Key Protection\n";

    $maxUserId = (int) $pdo->query(
        'SELECT COALESCE(MAX(id), 0) FROM users'
    )->fetchColumn();

    if ($maxUserId >= PHP_INT_MAX) {
        throw new RuntimeException(
            'Cannot safely construct a missing user ID.'
        );
    }

    $missingUserId = $maxUserId + 1;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
    $stmt->execute(['id' => $missingUserId]);
    check(
        (int) $stmt->fetchColumn() === 0,
        'Missing user ID confirmed'
    );

    $fkRejected = false;

    try {
        AuditService::log($pdo, $missingUserId, $action);
    } catch (PDOException $e) {
        if (
            (string) $e->getCode() !== '23000' ||
            (int) ($e->errorInfo[1] ?? 0) !== 1452
        ) {
            throw $e;
        }

        $fkRejected = true;
    }

    check($fkRejected, 'Foreign key rejects nonexistent user');
    check($pdo->inTransaction(), 'Transaction still active');

    echo "\nTEST 7 - Rollback and Data Preservation\n";

    check($pdo->rollBack(), 'Test transaction rolled back');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE id = :id');

    foreach ($insertedIds as $id) {
        $stmt->execute(['id' => $id]);
        check(
            (int) $stmt->fetchColumn() === 0,
            'Temporary audit row removed: ' . $id
        );
    }

    $afterCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM audit_logs'
    )->fetchColumn();

    check($afterCount === $beforeCount, 'Audit record count unchanged');
    check(
        hash_equals($beforeHash, auditFingerprint($pdo)),
        'Existing audit fingerprint unchanged'
    );

    echo "\n========================================\n";
    echo " ALL AUDIT SERVICE TESTS PASSED\n";
    echo "========================================\n";
} catch (Throwable $e) {
    $exitCode = 1;
    echo '[FAIL] ' . $e->getMessage() . PHP_EOL;
    echo 'File: ' . $e->getFile() . PHP_EOL;
    echo 'Line: ' . $e->getLine() . PHP_EOL;
} finally {
    $_SERVER = $originalServer;

    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
            echo '[INFO] Open test transaction rolled back.' . PHP_EOL;
        } catch (Throwable $e) {
            $exitCode = 1;
            echo '[FAIL] Rollback failed: ' . $e->getMessage() . PHP_EOL;
        }
    }
}

exit($exitCode);
