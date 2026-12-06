<?php

require_once __DIR__ . '/Database.php';

class ReportService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /**
     * Mengambil daftar rekening untuk filter laporan.
     */
    public function getAccounts(): array
    {
        $sql = "SELECT id, account_name, account_number, currency_code
                FROM accounts
                WHERE status = 'ACTIVE'
                ORDER BY account_name ASC";

        $stmt = $this->db->query($sql);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mengambil laporan rekonsiliasi berdasarkan filter.
     */
    public function getReportRuns(array $filters = []): array
    {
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
                a.account_number,
                a.currency_code,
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

            INNER JOIN accounts a
                ON a.id = r.account_id

            INNER JOIN users u
                ON u.id = r.user_id

            LEFT JOIN reconciliation_matches m
                ON m.run_id = r.id

            WHERE 1 = 1
        ";

        $params = [];

        if (!empty($filters['account_id'])) {
            $sql .= " AND r.account_id = :account_id";
            $params[':account_id'] = $filters['account_id'];
        }

        if (!empty($filters['date_from'])) {
            $sql .= " AND r.period_end >= :date_from";
            $params[':date_from'] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $sql .= " AND r.period_start <= :date_to";
            $params[':date_to'] = $filters['date_to'];
        }

        if (!empty($filters['status'])) {
            $sql .= " AND r.status = :status";
            $params[':status'] = $filters['status'];
        }

        $sql .= "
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
                a.account_number,
                a.currency_code,
                u.full_name

            ORDER BY r.id DESC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mengambil detail transaksi dari satu proses rekonsiliasi.
     */
    public function getReportDetails(int $runId): array
    {
        $sql = "
            SELECT
                m.id,
                m.match_status,
                m.match_method,
                m.confidence_score,
                m.review_status,
                m.review_reason,

                i.transaction_date AS internal_date,
                i.reference  AS internal_reference,
                i.description AS internal_description,
                i.amount AS internal_amount,
                i.direction AS internal_direction,

                b.transaction_date AS bank_date,
                b.reference  AS bank_reference,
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

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':run_id' => $runId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
