<?php

declare(strict_types=1);

// Pengujian hanya dapat dijalankan melalui CLI.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ .
    '/../app/services/AuditLogService.php';
require_once __DIR__ .
    '/../app/services/SessionService.php';

ob_start();

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo '[PASS] ' . $message . PHP_EOL;
}

function getExpectedIds(
    PDO $pdo,
    string $condition = '1 = 1',
    array $params = []
): array {
    $stmt = $pdo->prepare("
        SELECT a.id
        FROM audit_logs a
        LEFT JOIN users u ON u.id = a.user_id
        WHERE " . $condition . "
        ORDER BY a.id DESC
    ");

    $stmt->execute($params);

    return array_map(
        'strval',
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );
}

function verifyFilter(
    PDO $pdo,
    string $label,
    array $filters,
    string $condition,
    array $params = []
): void {
    $expected = getExpectedIds(
        $pdo,
        $condition,
        $params
    );

    $data = AuditLogService::getDashboardData(
        $filters
    );

    $actual = array_map(
        'strval',
        array_column($data['logs'], 'id')
    );

    check(
        $data['pagination']['total_records']
            === count($expected),
        $label . ' - Total records'
    );

    check(
        $actual === array_slice($expected, 0, 10),
        $label . ' - Record accuracy'
    );
}

function expectInvalid(
    array $input,
    string $label
): void {
    try {
        AuditLogService::getDashboardData($input);
    } catch (InvalidArgumentException $e) {
        check(true, $label);
        return;
    }

    throw new RuntimeException(
        'Invalid input accepted: ' . $label
    );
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

$exitCode = 1;

try {

    if (!session_start([
        'use_cookies' => 0,
        'cache_limiter' => ''
    ])) {
        throw new RuntimeException(
            'Unable to start test session.'
        );
    }

    $pdo = Database::connect();

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    echo "========================================\n";
    echo " RECONBANK - AUDIT LOG SERVICE TEST\n";
    echo "========================================\n";

    check(true, 'Database connection');

    // Gunakan akun pengujian yang aktif.
    $stmt = $pdo->query("
        SELECT u.id, u.username, r.role_name
        FROM users u
        INNER JOIN roles r ON r.id = u.role_id
        WHERE u.status = 'ACTIVE'
          AND r.role_name IN (
              'Administrator',
              'Auditor'
          )
        ORDER BY u.id ASC
        LIMIT 1
    ");

    $testUser = $stmt->fetch(PDO::FETCH_ASSOC);

    check(
        $testUser !== false,
        'Authorized test user available'
    );

    // Sesi CLI terisolasi, bukan login browser.
    SessionService::markAuthenticated([
        'id' => (int) $testUser['id'],
        'username' => $testUser['username'],
        'role_name' => $testUser['role_name'],
        'full_name' => $testUser['username'],
    ]);

    echo 'Test user: ' .
        $testUser['username'] . PHP_EOL;

    $fingerprintBefore = auditFingerprint($pdo);

    $allIds = getExpectedIds($pdo);

    $total = count($allIds);

    echo 'Existing audit logs: ' .
        $total . PHP_EOL;

    // =====================================
    // TEST 1 - SUMMARY
    // =====================================

    echo "\nTEST 1 - Global Summary\n";

    $data = AuditLogService::getDashboardData();

    check(
        $data['summary']['total_activity'] === $total,
        'Global summary count'
    );

    check(
        $data['summary']['failed_activity'] ===
            count(getExpectedIds(
                $pdo,
                "a.action IN (
                'LOGIN_FAILED',
                'RECONCILIATION_FAILED',
                'SESSION_TIMEOUT',
                'SESSION_INVALIDATED'
            )"
            )),
        'Failed activity count'
    );

    check(
        $data['summary']['export_activity'] ===
            count(getExpectedIds(
                $pdo,
                "a.action IN (
                'EXPORT_EXCEL',
                'EXPORT_PDF'
            )"
            )),
        'Export activity count'
    );

    check(
        $data['summary']['review_activity'] ===
            count(getExpectedIds(
                $pdo,
                "a.action IN (
                'MANUAL_REVIEW_APPROVED',
                'MANUAL_REVIEW_REJECTED'
            )"
            )),
        'Manual review activity count'
    );

    // =====================================
    // TEST 2 - PAGINATION
    // =====================================

    echo "\nTEST 2 - Pagination\n";

    $expectedPages = max(
        1,
        (int) ceil($total / 10)
    );

    check(
        $data['pagination']['per_page'] === 10,
        'Page size = 10'
    );

    check(
        $data['pagination']['total_pages']
            === $expectedPages,
        'Total pages calculated correctly'
    );

    $collectedIds = [];

    for ($page = 1; $page <= $expectedPages; $page++) {

        $pageData =
            AuditLogService::getDashboardData([
                'page' => (string) $page
            ]);

        $pageIds = array_map(
            'strval',
            array_column($pageData['logs'], 'id')
        );

        $expectedIds = array_slice(
            $allIds,
            ($page - 1) * 10,
            10
        );

        check(
            $pageIds === $expectedIds,
            'Page ' . $page . ' records and sorting'
        );

        check(
            $pageData['pagination']['current_page']
                === $page,
            'Page ' . $page . ' current page'
        );

        $collectedIds = array_merge(
            $collectedIds,
            $pageIds
        );
    }

    check(
        $collectedIds === $allIds,
        'No missing or duplicated records'
    );

    // =====================================
    // TEST 3 - MODULE FILTER
    // =====================================

    echo "\nTEST 3 - Module Filter\n";

    $modules = [
        'AUTHENTICATION' =>
        "(LEFT(a.action, 6) = 'LOGIN_'
            OR a.action = 'LOGOUT')",

        'TRANSACTIONS' =>
        "LEFT(a.action, 7) = 'IMPORT_'",

        'RECONCILIATION' =>
        "LEFT(a.action, 15) = 'RECONCILIATION_'",

        'MANUAL_REVIEW' =>
        "LEFT(a.action, 14) = 'MANUAL_REVIEW_'",

        'REPORTING' =>
        "LEFT(a.action, 7) = 'EXPORT_'"
    ];

    $modules['SYSTEM'] = 'NOT (' .
        implode(' OR ', $modules) . ')';

    foreach ($modules as $module => $condition) {

        verifyFilter(
            $pdo,
            'Module ' . $module,
            ['module' => $module],
            $condition
        );
    }

    // =====================================
    // TEST 4 - ACTION FILTER
    // =====================================

    echo "\nTEST 4 - Action Filter\n";

    foreach (
        [
            'LOGIN_FAILED',
            'EXPORT_EXCEL',
            'EXPORT_PDF',
            'MANUAL_REVIEW_REJECTED'
        ] as $action
    ) {

        verifyFilter(
            $pdo,
            'Action ' . $action,
            ['action' => $action],
            'a.action = :action',
            [':action' => $action]
        );
    }

    // =====================================
    // TEST 5 - USER FILTER
    // =====================================

    echo "\nTEST 5 - User Filter\n";

    verifyFilter(
        $pdo,
        'Specific user',
        ['user_id' => (string) $testUser['id']],
        'a.user_id = :user_id',
        [':user_id' => $testUser['id']]
    );

    verifyFilter(
        $pdo,
        'Anonymous user',
        ['user_id' => 'anonymous'],
        'a.user_id IS NULL'
    );

    // =====================================
    // TEST 6 - SEARCH
    // =====================================

    echo "\nTEST 6 - Search\n";

    foreach (
        [
            'EXPORT',
            'auditor_test',
            '::1',
            '%',
            '_',
            "' OR 1=1 --"
        ] as $search
    ) {

        $searchColumns = [
            'a.action',
            'u.username',
            'u.full_name',
            'a.entity_type',
            'a.ip_address'
        ];

        $conditions = [];
        $params = [];

        foreach ($searchColumns as $index => $column) {

            $key = ':term' . $index;

            $conditions[] =
                'LOCATE(' . $key . ', ' .
                $column . ') > 0';

            $params[$key] = $search;
        }

        verifyFilter(
            $pdo,
            'Literal search: ' . $search,
            ['search' => $search],
            '(' . implode(' OR ', $conditions) . ')',
            $params
        );
    }

    // =====================================
    // TEST 7 - DATE FILTER
    // =====================================

    echo "\nTEST 7 - Date Filter\n";

    verifyFilter(
        $pdo,
        'Date range',
        [
            'date_from' => '2026-11-30',
            'date_to' => '2026-11-30'
        ],
        "DATE(a.created_at) = '2026-11-30'"
    );

    // =====================================
    // TEST 8 - COMBINED FILTERS
    // =====================================

    echo "\nTEST 8 - Combined Filters\n";

    verifyFilter(
        $pdo,
        'Reporting + Auditor',
        [
            'module' => 'REPORTING',
            'user_id' => '3'
        ],
        "LEFT(a.action, 7) = 'EXPORT_'
            AND a.user_id = 3"
    );

    verifyFilter(
        $pdo,
        'Authentication + Failed Login',
        [
            'module' => 'AUTHENTICATION',
            'action' => 'LOGIN_FAILED'
        ],
        "a.action = 'LOGIN_FAILED'"
    );

    // =====================================
    // TEST 9 - EMPTY RESULTS
    // =====================================

    echo "\nTEST 9 - Empty Results\n";

    $emptyAction = 'TEST_EMPTY_' .
        strtoupper(bin2hex(random_bytes(8)));

    $empty = AuditLogService::getDashboardData([
        'action' => $emptyAction
    ]);

    check(
        empty($empty['logs']),
        'Empty result supported'
    );

    check(
        $empty['pagination']['total_records'] === 0,
        'Empty result count = 0'
    );

    check(
        $empty['pagination']['total_pages'] === 1 &&
            $empty['pagination']['current_page'] === 1,
        'Empty pagination remains valid'
    );

    check(
        $empty['pagination']['from'] === 0 &&
            $empty['pagination']['to'] === 0,
        'Empty result range = 0 - 0'
    );

    check(
        $empty['summary']['total_activity'] === $total,
        'Global summary unaffected by filters'
    );

    // =====================================
    // TEST 10 - PAGE BOUNDARY
    // =====================================

    echo "\nTEST 10 - Page Boundary\n";

    $last = AuditLogService::getDashboardData([
        'page' => (string) ($expectedPages + 100)
    ]);

    check(
        $last['pagination']['current_page']
            === $expectedPages,
        'Out-of-range page clamped'
    );

    // =====================================
    // TEST 11 - INVALID INPUT
    // =====================================

    echo "\nTEST 11 - Invalid Input\n";

    expectInvalid(
        ['module' => 'INVALID_MODULE'],
        'Invalid module rejected'
    );

    expectInvalid(
        ['action' => "EXPORT' OR 1=1"],
        'Invalid action rejected'
    );

    expectInvalid(
        ['user_id' => '-1'],
        'Negative user ID rejected'
    );

    expectInvalid(
        ['user_id' => 'abc'],
        'Non-numeric user ID rejected'
    );

    expectInvalid(
        ['date_from' => '2026-02-30'],
        'Invalid calendar date rejected'
    );

    expectInvalid(
        [
            'date_from' => '2026-12-01',
            'date_to' => '2026-11-01'
        ],
        'Reversed date range rejected'
    );

    expectInvalid(
        ['page' => '0'],
        'Zero page rejected'
    );

    expectInvalid(
        ['page' => '-1'],
        'Negative page rejected'
    );

    expectInvalid(
        ['page' => 'abc'],
        'Non-numeric page rejected'
    );

    expectInvalid(
        ['search' => str_repeat('A', 101)],
        'Oversized search rejected'
    );

    expectInvalid(
        ['search' => ['invalid']],
        'Array search parameter rejected'
    );

    expectInvalid(
        ['page' => ['invalid']],
        'Array page parameter rejected'
    );

    // =====================================
    // TEST 12 - SAFE METADATA
    // =====================================

    echo "\nTEST 12 - Metadata Protection\n";

    $metadataChecked = 0;

    for ($page = 1; $page <= $expectedPages; $page++) {

        $pageData =
            AuditLogService::getDashboardData([
                'page' => (string) $page
            ]);

        foreach ($pageData['logs'] as $log) {

            if (array_key_exists('details', $log)) {
                throw new RuntimeException(
                    'Raw metadata exposed.'
                );
            }

            $safe = json_decode(
                $log['safe_details'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            foreach (
                [
                    'password',
                    'password_hash',
                    'token',
                    'csrf_token',
                    'session_id',
                    'review_reason',
                    'message'
                ] as $blockedKey
            ) {

                if (array_key_exists(
                    $blockedKey,
                    $safe
                )) {
                    throw new RuntimeException(
                        'Restricted metadata key exposed.'
                    );
                }
            }

            $metadataChecked++;
        }
    }

    check(
        $metadataChecked === $total,
        'All existing audit metadata inspected'
    );

    // =====================================
    // TEST 13 - DATA PRESERVATION
    // =====================================

    echo "\nTEST 13 - Data Preservation\n";

    $fingerprintAfter = auditFingerprint($pdo);

    check(
        hash_equals(
            $fingerprintBefore,
            $fingerprintAfter
        ),
        'Audit records remain unchanged'
    );

    echo "\n========================================\n";
    echo " ALL AUDIT LOG SERVICE TESTS PASSED\n";
    echo "========================================\n";

    $exitCode = 0;
} catch (Throwable $e) {

    echo "\n[FAIL] " .
        $e->getMessage() . PHP_EOL;

    echo 'File: ' .
        $e->getFile() . PHP_EOL;

    echo 'Line: ' .
        $e->getLine() . PHP_EOL;
} finally {

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
}

exit($exitCode);
