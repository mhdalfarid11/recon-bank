<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../app/services/Database.php';
require_once __DIR__ . '/../app/services/AuditService.php';

function integrityCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo '[PASS] ' . $message . PHP_EOL;
}

function integrityFingerprint(PDO $pdo): string
{
    $stmt = $pdo->query('SELECT * FROM audit_logs ORDER BY id ASC');
    $context = hash_init('sha256');

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        hash_update($context, serialize($row));
    }

    return hash_final($context);
}

function expectAuditWriteDenied(
    PDO $pdo,
    string $sql,
    array $params,
    string $label
): void {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } catch (PDOException $e) {
        $message = (string) $e->getMessage();

        if (strpos($message, 'append-only') !== false) {
            integrityCheck(true, $label);
            return;
        }

        throw new RuntimeException(
            $label . ' - unexpected database error: ' . $message
        );
    }

    throw new RuntimeException($label . ' - write was not blocked');
}

$pdo = null;
$exitCode = 0;

try {
    echo "========================================\n";
    echo " RECONBANK - AUDIT INTEGRITY TEST\n";
    echo "========================================\n";

    $pdo = Database::connect();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "\nTEST - Append-Only Database Policy\n";

    $triggers = $pdo->query("
        SELECT TRIGGER_NAME
        FROM information_schema.TRIGGERS
        WHERE EVENT_OBJECT_TABLE = 'audit_logs'
          AND EVENT_OBJECT_SCHEMA = DATABASE()
        ORDER BY TRIGGER_NAME
    ")->fetchAll(PDO::FETCH_COLUMN);

    integrityCheck(
        in_array('trg_audit_logs_no_update', $triggers, true),
        'UPDATE trigger installed'
    );
    integrityCheck(
        in_array('trg_audit_logs_no_delete', $triggers, true),
        'DELETE trigger installed'
    );

    $userId = (int) $pdo->query("
        SELECT id FROM users WHERE status = 'ACTIVE' ORDER BY id ASC LIMIT 1
    ")->fetchColumn();

    integrityCheck($userId > 0, 'Active user available');

    $beforeCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM audit_logs'
    )->fetchColumn();
    $beforeHash = integrityFingerprint($pdo);

    if (!$pdo->beginTransaction()) {
        throw new RuntimeException('Unable to start test transaction.');
    }

    $auditId = AuditService::log(
        $pdo,
        $userId,
        'TEST_AUDIT_INTEGRITY',
        'USER',
        $userId,
        [
            'module' => 'TEST',
            'status' => 'SUCCESS',
        ],
        '127.0.0.1'
    );

    integrityCheck($auditId !== '', 'Audit record inserted');

    expectAuditWriteDenied(
        $pdo,
        'UPDATE audit_logs SET action = :action WHERE id = :id',
        ['action' => 'TAMPERED', 'id' => $auditId],
        'UPDATE audit record blocked'
    );

    expectAuditWriteDenied(
        $pdo,
        'DELETE FROM audit_logs WHERE id = :id',
        ['id' => $auditId],
        'DELETE audit record blocked'
    );

    $stmt = $pdo->prepare('SELECT action FROM audit_logs WHERE id = :id');
    $stmt->execute(['id' => $auditId]);
    integrityCheck(
        $stmt->fetchColumn() === 'TEST_AUDIT_INTEGRITY',
        'Audit record unchanged after blocked writes'
    );

    integrityCheck($pdo->inTransaction(), 'Transaction remains active');

    integrityCheck($pdo->rollBack(), 'Test transaction rolled back');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE id = :id');
    $stmt->execute(['id' => $auditId]);
    integrityCheck(
        (int) $stmt->fetchColumn() === 0,
        'Temporary audit row removed by rollback'
    );

    $afterCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM audit_logs'
    )->fetchColumn();

    integrityCheck(
        $afterCount === $beforeCount,
        'Audit record count restored'
    );
    integrityCheck(
        hash_equals($beforeHash, integrityFingerprint($pdo)),
        'Audit fingerprint preserved'
    );

    echo "\n========================================\n";
    echo " ALL AUDIT INTEGRITY TESTS PASSED\n";
    echo "========================================\n";
} catch (Throwable $e) {
    $exitCode = 1;
    echo '[FAIL] ' . $e->getMessage() . PHP_EOL;
    echo 'File: ' . $e->getFile() . PHP_EOL;
    echo 'Line: ' . $e->getLine() . PHP_EOL;
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $e) {
            $exitCode = 1;
        }
    }
}

exit($exitCode);
