<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AuditService.php';

final class MatchingService
{
    private static function getConnection(): PDO
    {
        return Database::connect();
    }

    /**
     * Memvalidasi format dan nilai tanggal.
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
     * Memvalidasi parameter rekonsiliasi.
     */
    private static function validateInputs(
        int $accountId,
        int $userId,
        string $periodStart,
        string $periodEnd,
        int $dateTolerance
    ): void {
        if ($accountId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException(
                'Rekening atau pengguna tidak valid.'
            );
        }

        if (
            !self::isValidDate($periodStart) ||
            !self::isValidDate($periodEnd)
        ) {
            throw new InvalidArgumentException(
                'Format tanggal periode tidak valid.'
            );
        }

        if ($periodStart > $periodEnd) {
            throw new InvalidArgumentException(
                'Tanggal awal periode tidak boleh melebihi tanggal akhir.'
            );
        }

        if ($dateTolerance < 0 || $dateTolerance > 7) {
            throw new InvalidArgumentException(
                'Toleransi tanggal harus antara 0 sampai 7 hari.'
            );
        }
    }

    /**
     * Mengambil transaksi dan mengunci baris selama proses berlangsung.
     */
    private static function getTransactions(
        PDO $pdo,
        string $table,
        int $accountId,
        string $periodStart,
        string $periodEnd
    ): array {
        $allowedTables = [
            'internal_transactions',
            'bank_statements'
        ];

        if (!in_array($table, $allowedTables, true)) {
            throw new InvalidArgumentException(
                'Sumber transaksi tidak valid.'
            );
        }

        $sql = "
            SELECT
                id,
                account_id,
                transaction_date,
                reference,
                amount,
                direction
            FROM {$table}
            WHERE account_id = :account_id
              AND transaction_date BETWEEN :period_start AND :period_end
            ORDER BY transaction_date ASC, id ASC
            FOR UPDATE
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            'account_id' => $accountId,
            'period_start' => $periodStart,
            'period_end' => $periodEnd
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Menghitung selisih tanggal dalam hari.
     */
    private static function getDateDifference(
        string $dateA,
        string $dateB
    ): int {
        $first = new DateTimeImmutable($dateA);
        $second = new DateTimeImmutable($dateB);

        return (int) $first->diff($second)->days;
    }

    /**
     * Memeriksa apakah dua transaksi memenuhi aturan Strict Matching.
     */
    private static function isStrictMatch(
        array $internal,
        array $bank,
        int $dateTolerance
    ): bool {
        if (
            (string) $internal['amount'] !==
            (string) $bank['amount']
        ) {
            return false;
        }

        if (
            strtoupper((string) $internal['direction']) !==
            strtoupper((string) $bank['direction'])
        ) {
            return false;
        }

        $internalReference = trim(
            (string) ($internal['reference'] ?? '')
        );

        $bankReference = trim(
            (string) ($bank['reference'] ?? '')
        );

        if (
            $internalReference !== '' &&
            $bankReference !== '' &&
            strcasecmp($internalReference, $bankReference) !== 0
        ) {
            return false;
        }

        $dateDifference = self::getDateDifference(
            (string) $internal['transaction_date'],
            (string) $bank['transaction_date']
        );

        return $dateDifference <= $dateTolerance;
    }

    /**
     * Membuat pasangan yang tidak ambigu.
     *
     * Pasangan hanya dibuat jika:
     * - Satu transaksi internal memiliki tepat satu kandidat bank.
     * - Kandidat bank tersebut juga hanya memiliki satu kandidat internal.
     */
    private static function findStrictMatches(
        array $internalTransactions,
        array $bankStatements,
        int $dateTolerance
    ): array {
        $internalCandidates = [];
        $bankCandidates = [];

        foreach ($internalTransactions as $internalIndex => $internal) {
            $internalCandidates[$internalIndex] = [];

            foreach ($bankStatements as $bankIndex => $bank) {
                if (
                    self::isStrictMatch(
                        $internal,
                        $bank,
                        $dateTolerance
                    )
                ) {
                    $internalCandidates[$internalIndex][] = $bankIndex;
                    $bankCandidates[$bankIndex][] = $internalIndex;
                }
            }
        }

        $matches = [];
        $matchedInternal = [];
        $matchedBank = [];

        foreach ($internalCandidates as $internalIndex => $candidates) {
            if (count($candidates) !== 1) {
                continue;
            }

            $bankIndex = $candidates[0];

            if (
                count($bankCandidates[$bankIndex] ?? []) !== 1
            ) {
                continue;
            }

            $matches[] = [
                'internal' => $internalTransactions[$internalIndex],
                'bank' => $bankStatements[$bankIndex]
            ];

            $matchedInternal[$internalIndex] = true;
            $matchedBank[$bankIndex] = true;
        }

        $unmatchedInternal = [];
        $unmatchedBank = [];

        foreach ($internalTransactions as $index => $transaction) {
            if (!isset($matchedInternal[$index])) {
                $unmatchedInternal[] = $transaction;
            }
        }

        foreach ($bankStatements as $index => $statement) {
            if (!isset($matchedBank[$index])) {
                $unmatchedBank[] = $statement;
            }
        }

        return [
            'matches' => $matches,
            'unmatched_internal' => $unmatchedInternal,
            'unmatched_bank' => $unmatchedBank
        ];
    }

    /**
     * Menyimpan satu hasil rekonsiliasi.
     */
    private static function saveMatchResult(
        PDO $pdo,
        int $runId,
        ?int $internalId,
        ?int $bankId,
        string $status
    ): void {
        $reviewStatus = ($status === 'UNMATCHED')
            ? 'PENDING'
            : 'NOT_REQUIRED';

        $sql = "
            INSERT INTO reconciliation_matches (
                run_id,
                internal_transaction_id,
                bank_statement_id,
                match_status,
                match_method,
                confidence_score,
                review_status
            ) VALUES (
                :run_id,
                :internal_id,
                :bank_id,
                :match_status,
                'AUTOMATIC',
                :confidence_score,
                :review_status
            )
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->bindValue(':run_id', $runId, PDO::PARAM_INT);

        $stmt->bindValue(
            ':internal_id',
            $internalId,
            $internalId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );

        $stmt->bindValue(
            ':bank_id',
            $bankId,
            $bankId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );

        $stmt->bindValue(
            ':match_status',
            $status,
            PDO::PARAM_STR
        );

        if ($status === 'MATCHED') {
            $stmt->bindValue(
                ':confidence_score',
                '100.00',
                PDO::PARAM_STR
            );
        } else {
            $stmt->bindValue(
                ':confidence_score',
                null,
                PDO::PARAM_NULL
            );
        }

        $stmt->bindValue(
            ':review_status',
            $reviewStatus,
            PDO::PARAM_STR
        );

        $stmt->execute();
    }

    /**
     * Menjalankan proses rekonsiliasi Strict Matching.
     */

    public static function runReconciliation(
        int $accountId,
        int $userId,
        string $periodStart,
        string $periodEnd,
        int $dateTolerance = 1
    ): array {

        self::validateInputs(
            $accountId,
            $userId,
            $periodStart,
            $periodEnd,
            $dateTolerance
        );

        $pdo = self::getConnection();

        $pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        // Method ini mengelola transaksi sendiri.
        if ($pdo->inTransaction()) {
            throw new RuntimeException(
                'Koneksi sudah memiliki transaksi aktif.'
            );
        }

        // Pastikan pengguna tersedia sebelum
        // mencatat event RECONCILIATION_STARTED.
        $userStmt = $pdo->prepare("
        SELECT id
        FROM users
        WHERE id = :user_id
        LIMIT 1
    ");

        $userStmt->execute([
            'user_id' => $userId
        ]);

        if (!$userStmt->fetch()) {
            throw new RuntimeException(
                'Pengguna tidak ditemukan.'
            );
        }

        // Correlation ID untuk satu percobaan rekonsiliasi.
        $attemptId = bin2hex(random_bytes(16));

        $auditContext = [
            'module' => 'RECONCILIATION',
            'attempt_id' => $attemptId,
            'account_id' => $accountId,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'date_tolerance' => $dateTolerance
        ];

        // =====================================
        // AUDIT: RECONCILIATION STARTED
        // =====================================

        AuditService::log(
            $pdo,
            $userId,
            'RECONCILIATION_STARTED',
            'RECONCILIATION_RUN',
            null,
            array_merge(
                $auditContext,
                ['status' => 'STARTED']
            )
        );

        $phase = 'TRANSACTION_START';
        $commitAttempted = false;

        try {

            if (!$pdo->beginTransaction()) {
                throw new RuntimeException(
                    'Gagal memulai transaksi rekonsiliasi.'
                );
            }

            // =====================================
            // VALIDASI REKENING
            // =====================================

            $phase = 'ACCOUNT_VALIDATION';

            $accountStmt = $pdo->prepare("
            SELECT id, currency_code
            FROM accounts
            WHERE id = :account_id
              AND status = 'ACTIVE'
            FOR UPDATE
        ");

            $accountStmt->execute([
                'account_id' => $accountId
            ]);

            $account = $accountStmt->fetch();

            if (!$account) {
                throw new RuntimeException(
                    'Rekening tidak ditemukan atau tidak aktif.'
                );
            }

            // =====================================
            // LOAD TRANSACTIONS
            // =====================================

            $phase = 'LOAD_TRANSACTIONS';

            $internalTransactions = self::getTransactions(
                $pdo,
                'internal_transactions',
                $accountId,
                $periodStart,
                $periodEnd
            );

            $bankStatements = self::getTransactions(
                $pdo,
                'bank_statements',
                $accountId,
                $periodStart,
                $periodEnd
            );

            $totalInternal = count($internalTransactions);
            $totalBank = count($bankStatements);

            // =====================================
            // CREATE RECONCILIATION RUN
            // =====================================

            $phase = 'CREATE_RUN';

            $runStmt = $pdo->prepare("
            INSERT INTO reconciliation_runs (
                account_id,
                user_id,
                period_start,
                period_end,
                date_tolerance,
                status,
                total_internal,
                total_bank
            ) VALUES (
                :account_id,
                :user_id,
                :period_start,
                :period_end,
                :date_tolerance,
                'PROCESSING',
                :total_internal,
                :total_bank
            )
        ");

            $runStmt->execute([
                'account_id' => $accountId,
                'user_id' => $userId,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'date_tolerance' => $dateTolerance,
                'total_internal' => $totalInternal,
                'total_bank' => $totalBank
            ]);

            $runId = (int) $pdo->lastInsertId();

            // =====================================
            // STRICT MATCHING ENGINE
            // =====================================

            $phase = 'MATCHING';

            $result = self::findStrictMatches(
                $internalTransactions,
                $bankStatements,
                $dateTolerance
            );

            // =====================================
            // SAVE MATCHED RECORDS
            // =====================================

            $phase = 'SAVE_RESULTS';

            foreach ($result['matches'] as $match) {

                self::saveMatchResult(
                    $pdo,
                    $runId,
                    (int) $match['internal']['id'],
                    (int) $match['bank']['id'],
                    'MATCHED'
                );
            }

            // =====================================
            // SAVE UNMATCHED INTERNAL
            // =====================================

            foreach (
                $result['unmatched_internal']
                as $transaction
            ) {

                self::saveMatchResult(
                    $pdo,
                    $runId,
                    (int) $transaction['id'],
                    null,
                    'UNMATCHED'
                );
            }

            // =====================================
            // SAVE UNMATCHED BANK
            // =====================================

            foreach (
                $result['unmatched_bank']
                as $statement
            ) {

                self::saveMatchResult(
                    $pdo,
                    $runId,
                    null,
                    (int) $statement['id'],
                    'UNMATCHED'
                );
            }

            // =====================================
            // CALCULATE RESULT SUMMARY
            // =====================================

            $matchedCount = count(
                $result['matches']
            );

            $unmatchedInternal = count(
                $result['unmatched_internal']
            );

            $unmatchedBank = count(
                $result['unmatched_bank']
            );

            $unmatchedCount =
                $unmatchedInternal + $unmatchedBank;

            $totalMatchRecords =
                $matchedCount + $unmatchedCount;

            // =====================================
            // UPDATE RUN STATUS
            // =====================================

            $phase = 'UPDATE_RUN';

            $updateRun = $pdo->prepare("
            UPDATE reconciliation_runs
            SET status = 'COMPLETED',
                completed_at = CURRENT_TIMESTAMP
            WHERE id = :run_id
        ");

            $updateRun->execute([
                'run_id' => $runId
            ]);

            // =====================================
            // AUDIT: RECONCILIATION COMPLETED
            // =====================================

            $phase = 'AUDIT_WRITE';

            AuditService::log(
                $pdo,
                $userId,
                'RECONCILIATION_COMPLETED',
                'RECONCILIATION_RUN',
                $runId,
                array_merge(
                    $auditContext,
                    [
                        'status' => 'SUCCESS',
                        'run_id' => $runId,
                        'currency_code' =>
                        $account['currency_code'],
                        'total_internal' => $totalInternal,
                        'total_bank' => $totalBank,
                        'matched_count' => $matchedCount,
                        'unmatched_internal' =>
                        $unmatchedInternal,
                        'unmatched_bank' =>
                        $unmatchedBank,
                        'unmatched_count' =>
                        $unmatchedCount,
                        'total_match_records' =>
                        $totalMatchRecords,
                        'run_status' => 'COMPLETED'
                    ]
                )
            );

            // =====================================
            // COMMIT TRANSACTION
            // =====================================

            $phase = 'COMMIT';
            $commitAttempted = true;

            if (!$pdo->commit()) {
                throw new RuntimeException(
                    'Gagal menyelesaikan transaksi rekonsiliasi.'
                );
            }

            // Pertahankan struktur return existing.
            return [
                'success' => true,
                'run_id' => $runId,
                'account_id' => $accountId,
                'currency_code' => $account['currency_code'],
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'date_tolerance' => $dateTolerance,
                'total_internal' => $totalInternal,
                'total_bank' => $totalBank,
                'matched' => $matchedCount,
                'unmatched_internal' => $unmatchedInternal,
                'unmatched_bank' => $unmatchedBank,
                'status' => 'COMPLETED'
            ];
        } catch (Throwable $e) {

            // =====================================
            // ROLLBACK TRANSACTION
            // =====================================

            try {

                $hadActiveTransaction = $pdo->inTransaction();

                if ($hadActiveTransaction) {

                    if (!$pdo->rollBack()) {
                        throw new RuntimeException(
                            'Rollback rekonsiliasi gagal.'
                        );
                    }
                }
            } catch (Throwable $rollbackError) {

                error_log(
                    'ReconBank Reconciliation Rollback Error: ' .
                        $attemptId . ' | ' .
                        get_class($rollbackError)
                );

                // Pertahankan exception asli.
                throw $e;
            }

            // Jika commit sudah dicoba tetapi transaksi
            // tidak lagi aktif, hasil commit mungkin
            // tidak dapat dipastikan.
            if (
                $commitAttempted &&
                !$hadActiveTransaction
            ) {

                error_log(
                    'ReconBank Reconciliation Commit Uncertain: ' .
                        $attemptId
                );

                throw $e;
            }

            // =====================================
            // AUDIT: RECONCILIATION FAILED
            // =====================================

            try {

                AuditService::log(
                    $pdo,
                    $userId,
                    'RECONCILIATION_FAILED',
                    'RECONCILIATION_RUN',
                    null,
                    array_merge(
                        $auditContext,
                        [
                            'status' => 'FAILED',
                            'failure_phase' => $phase,
                            'reason' =>
                            'RECONCILIATION_EXECUTION_ERROR'
                        ]
                    )
                );
            } catch (Throwable $auditError) {

                error_log(
                    'ReconBank Reconciliation Failed Audit Error: ' .
                        $attemptId . ' | ' .
                        get_class($auditError)
                );
            }

            // Jangan menyembunyikan exception asli.
            throw $e;
        }
    }
}
