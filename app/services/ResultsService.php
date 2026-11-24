<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class ResultsService
{
    private static function getConnection(): PDO
    {
        return Database::connect();
    }

    /**
     * Mengambil ringkasan seluruh proses rekonsiliasi.
     */
    public static function getRunSummary(): array
    {
        $pdo = self::getConnection();

        $sql = "
            SELECT
                COUNT(*) AS total_runs,
                COALESCE(SUM(total_internal), 0) AS total_internal,
                COALESCE(SUM(total_bank), 0) AS total_bank,
                SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END)
                    AS completed_runs
            FROM reconciliation_runs
        ";

        return $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Mengambil daftar proses rekonsiliasi.
     */
    public static function getRuns(int $limit = 100): array
    {
        $pdo = self::getConnection();

        $limit = max(1, min($limit, 500));

        $sql = "
            SELECT
                r.id,
                r.account_id,
                r.user_id,
                r.period_start,
                r.period_end,
                r.date_tolerance,
                r.status,
                r.total_internal,
                r.total_bank,
                r.executed_at,
                r.completed_at,
                a.account_name,
                u.full_name,
                COUNT(m.id) AS total_matches,
                SUM(
                    CASE WHEN m.match_status = 'MATCHED'
                    THEN 1 ELSE 0 END
                ) AS matched_count,
                SUM(
                    CASE WHEN m.match_status = 'UNMATCHED'
                    THEN 1 ELSE 0 END
                ) AS unmatched_count
            FROM reconciliation_runs r
            LEFT JOIN accounts a ON a.id = r.account_id
            LEFT JOIN users u ON u.id = r.user_id
            LEFT JOIN reconciliation_matches m ON m.run_id = r.id
            GROUP BY
                r.id,
                r.account_id,
                r.user_id,
                r.period_start,
                r.period_end,
                r.date_tolerance,
                r.status,
                r.total_internal,
                r.total_bank,
                r.executed_at,
                r.completed_at,
                a.account_name,
                u.full_name
            ORDER BY r.id DESC
            LIMIT {$limit}
        ";

        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mengambil detail hasil pencocokan berdasarkan ID proses.
     */
    public static function getRunDetails(int $runId): array
    {
        if ($runId <= 0) {
            throw new InvalidArgumentException(
                'ID rekonsiliasi tidak valid.'
            );
        }

        $pdo = self::getConnection();

        $sql = "
            SELECT
                m.id,
                m.run_id,
                m.internal_transaction_id,
                m.bank_statement_id,
                m.match_status,
                m.match_method,
                m.confidence_score,
                m.review_status,
                m.review_reason,
                m.reviewed_at,

                i.transaction_date AS internal_date,
                i.reference AS internal_reference,
                i.description AS internal_description,
                i.amount AS internal_amount,
                i.direction AS internal_direction,

                b.transaction_date AS bank_date,
                b.reference AS bank_reference,
                b.description AS bank_description,
                b.amount AS bank_amount,
                b.direction AS bank_direction

            FROM reconciliation_matches m

            LEFT JOIN internal_transactions i
                ON i.id = m.internal_transaction_id

            LEFT JOIN bank_statements b
                ON b.id = m.bank_statement_id

            WHERE m.run_id = :run_id

            ORDER BY m.id ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['run_id' => $runId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
