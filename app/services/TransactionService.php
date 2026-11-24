<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class TransactionService
{
    private static function getConnection(): PDO
    {
        return Database::connect();
    }

    /**
     * Mengambil daftar rekening aktif untuk pilihan filter.
     */
    public static function getAccounts(): array
    {
        $sql = "
            SELECT
                id,
                account_name,
                account_number,
                currency_code
            FROM accounts
            WHERE status = 'ACTIVE'
            ORDER BY account_name ASC
        ";

        return self::getConnection()
            ->query($sql)
            ->fetchAll();
    }

    /**
     * Membuat kondisi pencarian dan filter.
     */
    private static function buildConditions(
        string $search,
        array $filters
    ): array {
        $conditions = [];
        $params = [];

        if ($search !== '') {
            $conditions[] = "(
                t.reference LIKE :search_ref
                OR t.description LIKE :search_desc
                OR t.transaction_id_search LIKE :search_id
            )";

            $keyword = '%' . $search . '%';

            $params['search_ref'] = $keyword;
            $params['search_desc'] = $keyword;
            $params['search_id'] = $keyword;
        }

        $accountId = (int) ($filters['account_id'] ?? 0);

        if ($accountId > 0) {
            $conditions[] = 't.account_id = :account_id';
            $params['account_id'] = $accountId;
        }

        $direction = strtoupper(
            (string) ($filters['direction'] ?? '')
        );

        if (in_array($direction, ['CREDIT', 'DEBIT'], true)) {
            $conditions[] = 't.direction = :direction';
            $params['direction'] = $direction;
        }

        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';

        if (self::isValidDate($dateFrom)) {
            $conditions[] = 't.transaction_date >= :date_from';
            $params['date_from'] = $dateFrom;
        }

        if (self::isValidDate($dateTo)) {
            $conditions[] = 't.transaction_date <= :date_to';
            $params['date_to'] = $dateTo;
        }

        $where = $conditions
            ? 'WHERE ' . implode(' AND ', $conditions)
            : '';

        return [$where, $params];
    }



    /**
     * Memvalidasi format dan nilai tanggal.
     *
     * @param mixed $date Tanggal yang akan divalidasi.
     * @return bool
     */
    private static function isValidDate($date): bool
    {
        if (
            !is_string($date) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        ) {
            return false;
        }

        $parts = explode('-', $date);

        return checkdate(
            (int) $parts[1],
            (int) $parts[2],
            (int) $parts[0]
        );
    }


    /**
     * Mengambil transaksi internal.
     */
    public static function getInternalTransactions(
        string $search = '',
        int $limit = 10,
        int $offset = 0,
        array $filters = []
    ): array {
        $pdo = self::getConnection();

        [$where, $params] = self::buildConditions(
            $search,
            $filters
        );

        $sql = "
            SELECT
                t.id,
                t.transaction_date,
                t.reference,
                t.description,
                t.amount,
                t.direction,
                t.external_transaction_id,
                t.account_id,
                a.account_name,
                a.account_number,
                a.currency_code,
                b.file_name
            FROM internal_transactions t
            INNER JOIN accounts a
                ON a.id = t.account_id
            INNER JOIN import_batches b
                ON b.id = t.import_batch_id
            $where
            ORDER BY t.transaction_date DESC, t.id DESC
            LIMIT :limit OFFSET :offset
        ";

        // Kolom ID pencarian menggunakan ID eksternal.
        $sql = str_replace(
            't.transaction_id_search',
            't.external_transaction_id',
            $sql
        );

        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $type = is_int($value)
                ? PDO::PARAM_INT
                : PDO::PARAM_STR;

            $stmt->bindValue(':' . $key, $value, $type);
        }

        $stmt->bindValue(
            ':limit',
            max(1, min($limit, 100)),
            PDO::PARAM_INT
        );

        $stmt->bindValue(
            ':offset',
            max(0, $offset),
            PDO::PARAM_INT
        );

        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Menghitung jumlah transaksi internal sesuai filter.
     */
    public static function countInternalTransactions(
        string $search = '',
        array $filters = []
    ): int {
        return self::countTransactions(
            'internal_transactions',
            'external_transaction_id',
            $search,
            $filters
        );
    }

    /**
     * Mengambil mutasi bank.
     */
    public static function getBankStatements(
        string $search = '',
        int $limit = 10,
        int $offset = 0,
        array $filters = []
    ): array {
        $pdo = self::getConnection();

        [$where, $params] = self::buildConditions(
            $search,
            $filters
        );

        $sql = "
            SELECT
                t.id,
                t.transaction_date,
                t.reference,
                t.description,
                t.amount,
                t.direction,
                t.bank_transaction_id,
                t.account_id,
                a.account_name,
                a.account_number,
                a.currency_code,
                b.file_name
            FROM bank_statements t
            INNER JOIN accounts a
                ON a.id = t.account_id
            INNER JOIN import_batches b
                ON b.id = t.import_batch_id
            $where
            ORDER BY t.transaction_date DESC, t.id DESC
            LIMIT :limit OFFSET :offset
        ";

        $sql = str_replace(
            't.transaction_id_search',
            't.bank_transaction_id',
            $sql
        );

        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $type = is_int($value)
                ? PDO::PARAM_INT
                : PDO::PARAM_STR;

            $stmt->bindValue(':' . $key, $value, $type);
        }

        $stmt->bindValue(
            ':limit',
            max(1, min($limit, 100)),
            PDO::PARAM_INT
        );

        $stmt->bindValue(
            ':offset',
            max(0, $offset),
            PDO::PARAM_INT
        );

        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Menghitung jumlah mutasi bank sesuai filter.
     */
    public static function countBankStatements(
        string $search = '',
        array $filters = []
    ): int {
        return self::countTransactions(
            'bank_statements',
            'bank_transaction_id',
            $search,
            $filters
        );
    }

    /**
     * Query hitung data berdasarkan tabel yang ditentukan.
     */
    private static function countTransactions(
        string $table,
        string $transactionIdColumn,
        string $search,
        array $filters
    ): int {
        $allowedTables = [
            'internal_transactions',
            'bank_statements'
        ];

        $allowedColumns = [
            'external_transaction_id',
            'bank_transaction_id'
        ];

        if (
            !in_array($table, $allowedTables, true) ||
            !in_array($transactionIdColumn, $allowedColumns, true)
        ) {
            throw new InvalidArgumentException(
                'Sumber transaksi tidak valid.'
            );
        }

        [$where, $params] = self::buildConditions(
            $search,
            $filters
        );

        $where = str_replace(
            't.transaction_id_search',
            't.' . $transactionIdColumn,
            $where
        );

        $sql = "
            SELECT COUNT(*)
            FROM $table t
            INNER JOIN accounts a
                ON a.id = t.account_id
            INNER JOIN import_batches b
                ON b.id = t.import_batch_id
            $where
        ";

        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
}
