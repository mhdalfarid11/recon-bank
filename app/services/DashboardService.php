<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class DashboardService
{
    public static function getSummary(): array
    {
        $pdo = Database::connect();

        $summary = [
            'total_internal' => 0,
            'total_bank' => 0,
            'total_transactions' => 0,
            'matched' => 0,
            'pending_review' => 0,
            'discrepancy' => 0,
            'unmatched' => 0,
            'run_id' => null,
            'run_status' => 'BELUM ADA',
            'period_start' => null,
            'period_end' => null,
            'executed_at' => null,
        ];

        // Mengambil proses rekonsiliasi terbaru
        $runQuery = $pdo->query("
            SELECT
                id,
                period_start,
                period_end,
                status,
                total_internal,
                total_bank,
                executed_at
            FROM reconciliation_runs
            ORDER BY executed_at DESC, id DESC
            LIMIT 1
        ");

        $run = $runQuery->fetch();

        if (!$run) {
            return $summary;
        }

        $summary['run_id'] = (int) $run['id'];
        $summary['run_status'] = $run['status'];
        $summary['period_start'] = $run['period_start'];
        $summary['period_end'] = $run['period_end'];
        $summary['executed_at'] = $run['executed_at'];

        $summary['total_internal'] = (int) $run['total_internal'];
        $summary['total_bank'] = (int) $run['total_bank'];

        $summary['total_transactions'] =
            $summary['total_internal'] + $summary['total_bank'];

        // Menghitung status hasil pada proses terbaru saja
        $matchQuery = $pdo->prepare("
            SELECT
                SUM(CASE WHEN match_status = 'MATCHED'
                    THEN 1 ELSE 0 END) AS matched,

                SUM(CASE WHEN match_status = 'PENDING_REVIEW'
                    THEN 1 ELSE 0 END) AS pending_review,

                SUM(CASE WHEN match_status = 'DISCREPANCY'
                    THEN 1 ELSE 0 END) AS discrepancy,

                SUM(CASE WHEN match_status = 'UNMATCHED'
                    THEN 1 ELSE 0 END) AS unmatched

            FROM reconciliation_matches
            WHERE run_id = :run_id
        ");

        $matchQuery->execute([
            'run_id' => $summary['run_id']
        ]);

        $matches = $matchQuery->fetch();

        if ($matches) {
            $summary['matched'] = (int) ($matches['matched'] ?? 0);
            $summary['pending_review'] =
                (int) ($matches['pending_review'] ?? 0);
            $summary['discrepancy'] =
                (int) ($matches['discrepancy'] ?? 0);
            $summary['unmatched'] =
                (int) ($matches['unmatched'] ?? 0);
        }

        return $summary;
    }
}
