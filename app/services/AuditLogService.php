<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Authorization.php';

final class AuditLogService
{
    /**
     * Mengambil ringkasan seluruh aktivitas audit.
     */
    private static function getSummary(PDO $pdo): array
    {
        $stmt = $pdo->query("
            SELECT
                COUNT(*) AS total_activity,

                COALESCE(SUM(
                    CASE WHEN action IN (
                        'LOGIN_FAILED',
                        'RECONCILIATION_FAILED',
                        'SESSION_TIMEOUT',
                        'SESSION_INVALIDATED'
                    ) THEN 1 ELSE 0 END
                ), 0) AS failed_activity,

                COALESCE(SUM(
                    CASE WHEN action IN (
                        'EXPORT_EXCEL',
                        'EXPORT_PDF'
                    ) THEN 1 ELSE 0 END
                ), 0) AS export_activity,

                COALESCE(SUM(
                    CASE WHEN action IN (
                        'MANUAL_REVIEW_APPROVED',
                        'MANUAL_REVIEW_REJECTED'
                    ) THEN 1 ELSE 0 END
                ), 0) AS review_activity

            FROM audit_logs
        ");

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'total_activity' =>
            (int) $row['total_activity'],

            'failed_activity' =>
            (int) $row['failed_activity'],

            'export_activity' =>
            (int) $row['export_activity'],

            'review_activity' =>
            (int) $row['review_activity']
        ];
    }

    /**
     * Menentukan modul berdasarkan action.
     * Mendukung audit historis.
     */
    private static function getModule(string $action): string
    {
        if (
            strpos($action, 'LOGIN_') === 0 ||
            strpos($action, 'SESSION_') === 0 ||
            $action === 'LOGOUT'
        ) {
            return 'AUTHENTICATION';
        }

        if (strpos($action, 'IMPORT_') === 0) {
            return 'TRANSACTIONS';
        }

        if (strpos($action, 'RECONCILIATION_') === 0) {
            return 'RECONCILIATION';
        }

        if (strpos($action, 'MANUAL_REVIEW_') === 0) {
            return 'MANUAL_REVIEW';
        }

        if (strpos($action, 'EXPORT_') === 0) {
            return 'REPORTING';
        }

        return 'SYSTEM';
    }

    /**
     * Menentukan status aktivitas audit.
     */
    private static function getStatus(
        string $action,
        array $details
    ): string {
        if (in_array($action, [
            'LOGIN_FAILED',
            'RECONCILIATION_FAILED',
            'SESSION_TIMEOUT',
            'SESSION_INVALIDATED'
        ], true)) {
            return 'FAILED';
        }

        if ($action === 'RECONCILIATION_STARTED') {
            return 'STARTED';
        }

        if (in_array($action, [
            'IMPORT_INTERNAL',
            'IMPORT_BANK'
        ], true)) {
            if (
                ($details['status'] ?? null) === 'PARTIAL' ||
                ($details['batch_status'] ?? null) === 'PARTIAL'
            ) {
                return 'PARTIAL';
            }
        }

        if (in_array($action, [
            'LOGIN_SUCCESS',
            'LOGOUT',
            'IMPORT_INTERNAL',
            'IMPORT_BANK',
            'RECONCILIATION_COMPLETED',
            'MANUAL_REVIEW_APPROVED',
            'MANUAL_REVIEW_REJECTED',
            'EXPORT_EXCEL',
            'EXPORT_PDF'
        ], true)) {
            return 'SUCCESS';
        }

        return 'UNKNOWN';
    }

    /**
     * Metadata yang diizinkan tampil pada dashboard.
     */
    private static function getSafeDetails(
        array $details
    ): array {
        $allowedKeys = [
            'module',
            'status',
            'role',
            'reason',
            'attempt_id',
            'account_id',
            'batch_id',
            'source_type',
            'batch_status',
            'total_rows',
            'success_rows',
            'failed_rows',
            'run_id',
            'run_status',
            'match_id',
            'match_status',
            'period_start',
            'period_end',
            'date_tolerance',
            'currency_code',
            'total_internal',
            'total_bank',
            'matched_count',
            'unmatched_count',
            'unmatched_internal',
            'unmatched_bank',
            'total_match_records',
            'previous_review_status',
            'new_review_status',
            'failure_phase',
            'format',
            'delivery_status',
            'total_runs',
            'file_size_bytes'
        ];

        $safeDetails = [];

        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $details)) {
                $value = $details[$key];

                if (is_scalar($value) || $value === null) {
                    $safeDetails[$key] = $value;
                }
            }
        }

        if (
            isset($details['filters']) &&
            is_array($details['filters'])
        ) {
            $safeFilters = [];

            foreach (
                [
                    'account_id',
                    'date_from',
                    'date_to',
                    'status'
                ] as $key
            ) {
                if (array_key_exists(
                    $key,
                    $details['filters']
                )) {
                    $value = $details['filters'][$key];

                    if (
                        is_scalar($value) ||
                        $value === null
                    ) {
                        $safeFilters[$key] = $value;
                    }
                }
            }

            $safeDetails['filters'] = $safeFilters;
        }

        return $safeDetails;
    }


    private static function normalizeFilters(array $input): array
    {
        $filters = [];

        $fields = [
            'search',
            'module',
            'action',
            'user_id',
            'date_from',
            'date_to'
        ];

        foreach ($fields as $field) {
            $value = $input[$field] ?? '';

            if (!is_string($value)) {
                throw new InvalidArgumentException(
                    'Parameter filter tidak valid: ' . $field
                );
            }

            $filters[$field] = trim($value);
        }

        if (strlen($filters['search']) > 100) {
            throw new InvalidArgumentException(
                'Pencarian maksimal 100 karakter.'
            );
        }

        $allowedModules = [
            '',
            'AUTHENTICATION',
            'TRANSACTIONS',
            'RECONCILIATION',
            'MANUAL_REVIEW',
            'REPORTING',
            'SYSTEM'
        ];

        if (!in_array(
            $filters['module'],
            $allowedModules,
            true
        )) {
            throw new InvalidArgumentException(
                'Filter module tidak valid.'
            );
        }

        if (
            $filters['action'] !== '' &&
            !preg_match(
                '/\A[A-Za-z][A-Za-z0-9_]{0,99}\z/',
                $filters['action']
            )
        ) {
            throw new InvalidArgumentException(
                'Filter action tidak valid.'
            );
        }

        if (
            $filters['user_id'] !== '' &&
            $filters['user_id'] !== 'anonymous'
        ) {
            $userId = filter_var(
                $filters['user_id'],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($userId === false) {
                throw new InvalidArgumentException(
                    'Filter pengguna tidak valid.'
                );
            }

            $filters['user_id'] = (string) $userId;
        }

        foreach (['date_from', 'date_to'] as $field) {

            if ($filters[$field] === '') {
                continue;
            }

            $date = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $filters[$field]
            );

            if (
                $date === false ||
                $date->format('Y-m-d') !== $filters[$field] ||
                substr($filters[$field], 0, 4) === '0000'
            ) {
                throw new InvalidArgumentException(
                    'Format tanggal tidak valid.'
                );
            }
        }

        if (
            $filters['date_from'] !== '' &&
            $filters['date_to'] !== '' &&
            $filters['date_from'] > $filters['date_to']
        ) {
            throw new InvalidArgumentException(
                'Tanggal mulai tidak boleh melebihi tanggal akhir.'
            );
        }

        return $filters;
    }


    private static function buildWhere(array $filters): array
    {
        $conditions = [];
        $params = [];

        if ($filters['search'] !== '') {

            // Escape wildcard LIKE agar pencarian literal.
            $search = strtr(
                $filters['search'],
                [
                    '!' => '!!',
                    '%' => '!%',
                    '_' => '!_'
                ]
            );

            $search = '%' . $search . '%';

            $searchColumns = [
                'a.action',
                'u.username',
                'u.full_name',
                'a.entity_type',
                'a.ip_address'
            ];

            $searchConditions = [];

            foreach ($searchColumns as $index => $column) {

                $placeholder = ':search_' . $index;

                $searchConditions[] =
                    $column . ' LIKE ' .
                    $placeholder . " ESCAPE '!'";

                $params[$placeholder] = $search;
            }

            $conditions[] =
                '(' . implode(' OR ', $searchConditions) . ')';
        }

        if ($filters['module'] !== '') {

            $moduleExpression = "
            CASE
                WHEN a.action LIKE 'LOGIN!_%' ESCAPE '!'
                    OR a.action = 'LOGOUT'
                    THEN 'AUTHENTICATION'

                WHEN a.action LIKE 'IMPORT!_%' ESCAPE '!'
                    THEN 'TRANSACTIONS'

                WHEN a.action LIKE 'RECONCILIATION!_%' ESCAPE '!'
                    THEN 'RECONCILIATION'

                WHEN a.action LIKE 'MANUAL!_REVIEW!_%' ESCAPE '!'
                    THEN 'MANUAL_REVIEW'

                WHEN a.action LIKE 'EXPORT!_%' ESCAPE '!'
                    THEN 'REPORTING'

                ELSE 'SYSTEM'
            END
        ";

            $conditions[] =
                '(' . $moduleExpression . ') = :module';

            $params[':module'] = $filters['module'];
        }

        if ($filters['action'] !== '') {

            $conditions[] = 'a.action = :action';

            $params[':action'] = $filters['action'];
        }

        if ($filters['user_id'] === 'anonymous') {

            $conditions[] = 'a.user_id IS NULL';
        } elseif ($filters['user_id'] !== '') {

            $conditions[] = 'a.user_id = :user_id';

            $params[':user_id'] = $filters['user_id'];
        }

        if ($filters['date_from'] !== '') {

            $conditions[] = 'a.created_at >= :date_from';

            $params[':date_from'] =
                $filters['date_from'] . ' 00:00:00';
        }

        if ($filters['date_to'] !== '') {

            $conditions[] = 'a.created_at <= :date_to';

            $params[':date_to'] =
                $filters['date_to'] . ' 23:59:59';
        }

        return [
            'sql' => empty($conditions)
                ? ''
                : ' WHERE ' . implode(' AND ', $conditions),

            'params' => $params
        ];
    }


    private static function countFilteredLogs(
        PDO $pdo,
        array $where
    ): int {
        $sql = "
        SELECT COUNT(*)
        FROM audit_logs a

        LEFT JOIN users u
            ON u.id = a.user_id
    ";

        $sql .= $where['sql'];

        $stmt = $pdo->prepare($sql);

        $stmt->execute($where['params']);

        return (int) $stmt->fetchColumn();
    }


    /**
     * Mengambil aktivitas terbaru.
     */
    private static function getRecentLogs(
        PDO $pdo,
        array $where,
        int $limit = 10,
        int $offset = 0
    ): array {

        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);

        $sql = "
    SELECT
        a.id,
        a.user_id,
        a.action,
        a.entity_type,
        a.entity_id,
        a.ip_address,
        a.details,
        a.created_at,

        u.username,
        u.full_name,
        r.role_name AS user_role

    FROM audit_logs a

    LEFT JOIN users u
        ON u.id = a.user_id

    LEFT JOIN roles r
        ON r.id = u.role_id
";

        $sql .= $where['sql'];

        $sql .= "
    ORDER BY a.id DESC
    LIMIT :limit OFFSET :offset
";

        $stmt = $pdo->prepare($sql);

        foreach ($where['params'] as $key => $value) {
            $stmt->bindValue(
                $key,
                $value,
                PDO::PARAM_STR
            );
        }

        $stmt->bindValue(
            ':limit',
            $limit,
            PDO::PARAM_INT
        );

        $stmt->bindValue(
            ':offset',
            $offset,
            PDO::PARAM_INT
        );

        $stmt->execute();

        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);


        foreach ($logs as &$log) {
            $action = (string) $log['action'];

            $details = json_decode(
                (string) ($log['details'] ?? ''),
                true
            );

            $validDetails = is_array($details);

            if (!$validDetails) {
                $details = [];
            }

            $log['module'] = self::getModule($action);

            $log['activity_status'] = self::getStatus(
                $action,
                $details
            );

            $safeDetails = self::getSafeDetails($details);

            $log['safe_details'] = json_encode(
                (object) $safeDetails,
                JSON_PRETTY_PRINT |
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES |
                    JSON_INVALID_UTF8_SUBSTITUTE |
                    JSON_THROW_ON_ERROR
            );

            $log['valid_details'] = $validDetails;

            // Jangan teruskan JSON mentah ke view.
            unset($log['details']);
        }

        unset($log);

        return $logs;
    }


    private static function getFilterOptions(PDO $pdo): array
    {
        $actions = $pdo->query("
        SELECT DISTINCT action
        FROM audit_logs
        ORDER BY action ASC
    ")->fetchAll(PDO::FETCH_COLUMN);

        $users = $pdo->query("
        SELECT
            id,
            username,
            full_name
        FROM users
        ORDER BY username ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'actions' => $actions,
            'users' => $users,
            'modules' => [
                'AUTHENTICATION',
                'TRANSACTIONS',
                'RECONCILIATION',
                'MANUAL_REVIEW',
                'REPORTING',
                'SYSTEM'
            ]
        ];
    }


    /**
     * Entry point dashboard audit.
     * Authorization selalu diperiksa ulang.
     */

    public static function getDashboardData(
        array $input = []
    ): array {
        // Authorization sebelum membaca data audit.
        $user = Authorization::requireRole([
            'Administrator',
            'Auditor'
        ]);

        $filters = self::normalizeFilters($input);

        $requestedPage = $input['page'] ?? '1';

        if (!is_string($requestedPage)) {
            throw new InvalidArgumentException(
                'Parameter halaman tidak valid.'
            );
        }

        $page = filter_var(
            $requestedPage,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($page === false) {
            throw new InvalidArgumentException(
                'Nomor halaman tidak valid.'
            );
        }

        $perPage = 10;

        $pdo = Database::connect();

        $pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        // Membentuk kondisi filter.
        $where = self::buildWhere($filters);

        // Menghitung jumlah data sesuai filter.
        $totalFiltered = self::countFilteredLogs(
            $pdo,
            $where
        );

        // Menghitung pagination.
        $totalPages = max(
            1,
            (int) ceil($totalFiltered / $perPage)
        );

        $page = min($page, $totalPages);

        $offset = ($page - 1) * $perPage;

        // Mengambil data halaman aktif.
        $logs = self::getRecentLogs(
            $pdo,
            $where,
            $perPage,
            $offset
        );

        return [
            'user' => $user,

            'summary' => self::getSummary($pdo),

            'logs' => $logs,

            'filters' => $filters,

            'filter_options' =>
            self::getFilterOptions($pdo),

            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total_records' => $totalFiltered,
                'total_pages' => $totalPages,

                'from' => empty($logs)
                    ? 0
                    : $offset + 1,

                'to' => empty($logs)
                    ? 0
                    : $offset + count($logs)
            ]
        ];
    }
}
