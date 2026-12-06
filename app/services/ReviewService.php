<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Authorization.php';
require_once __DIR__ . '/AuditService.php';

final class ReviewService
{
    /**
     * Memastikan pengguna memiliki akses pemeriksaan.
     */
    private static function authorizeReviewer(): array
    {
        return Authorization::requireRole([
            'Administrator',
            'Auditor'
        ]);
    }

    /**
     * Mengambil ringkasan status pemeriksaan.
     */
    public static function getReviewSummary(): array
    {
        self::authorizeReviewer();

        $pdo = Database::connect();

        $stmt = $pdo->query("
            SELECT
                review_status,
                COUNT(*) AS total
            FROM reconciliation_matches
            WHERE review_status IN (
                'PENDING',
                'APPROVED',
                'REJECTED'
            )
            GROUP BY review_status
        ");

        $summary = [
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0
        ];

        foreach ($stmt->fetchAll() as $row) {
            $status = strtolower($row['review_status']);

            if (array_key_exists($status, $summary)) {
                $summary[$status] = (int) $row['total'];
            }
        }

        return $summary;
    }

    /**
     * Mengambil daftar transaksi yang menunggu pemeriksaan.
     */
    public static function getPendingReviews(
        int $limit = 100,
        int $offset = 0
    ): array {
        self::authorizeReviewer();

        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $pdo = Database::connect();

        $stmt = $pdo->prepare("
            SELECT
                rm.id AS match_id,
                rm.run_id,
                rm.match_status,
                rm.review_status,
                rm.match_method,
                rm.confidence_score,
                rm.created_at,

                rr.account_id,
                rr.period_start,
                rr.period_end,

                it.id AS internal_id,
                it.transaction_date AS internal_date,
                it.reference AS internal_reference,
                it.amount AS internal_amount,
                it.direction AS internal_direction,

                bs.id AS bank_id,
                bs.transaction_date AS bank_date,
                bs.reference AS bank_reference,
                bs.amount AS bank_amount,
                bs.direction AS bank_direction

            FROM reconciliation_matches rm

            INNER JOIN reconciliation_runs rr
                ON rr.id = rm.run_id

            LEFT JOIN internal_transactions it
                ON it.id = rm.internal_transaction_id

            LEFT JOIN bank_statements bs
                ON bs.id = rm.bank_statement_id

            WHERE rm.review_status = 'PENDING'
              AND rm.match_status = 'UNMATCHED'

            ORDER BY rm.created_at ASC, rm.id ASC

            LIMIT :limit OFFSET :offset
        ");

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Mengambil riwayat keputusan pemeriksaan.
     */
    public static function getReviewHistory(
        int $limit = 100,
        int $offset = 0
    ): array {
        self::authorizeReviewer();

        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $pdo = Database::connect();

        $stmt = $pdo->prepare("
            SELECT
                rm.id AS match_id,
                rm.run_id,
                rm.match_status,
                rm.review_status,
                rm.review_reason,
                rm.reviewed_at,

                u.id AS reviewer_id,
                u.full_name AS reviewer_name,
                u.username AS reviewer_username,

                it.reference AS internal_reference,
                it.amount AS internal_amount,

                bs.reference AS bank_reference,
                bs.amount AS bank_amount

            FROM reconciliation_matches rm

            LEFT JOIN users u
                ON u.id = rm.reviewed_by

            LEFT JOIN internal_transactions it
                ON it.id = rm.internal_transaction_id

            LEFT JOIN bank_statements bs
                ON bs.id = rm.bank_statement_id

            WHERE rm.review_status IN (
                'APPROVED',
                'REJECTED'
            )

            ORDER BY rm.reviewed_at DESC, rm.id DESC

            LIMIT :limit OFFSET :offset
        ");

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Menyimpan keputusan pemeriksaan.
     */
    public static function submitDecision(
        int $matchId,
        string $decision,
        string $reason
    ): array {
        $user = self::authorizeReviewer();

        $matchId = (int) $matchId;
        $decision = strtoupper(trim($decision));
        $reason = trim($reason);

        if ($matchId <= 0) {
            throw new InvalidArgumentException(
                'ID hasil rekonsiliasi tidak valid.'
            );
        }

        if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
            throw new InvalidArgumentException(
                'Keputusan pemeriksaan tidak valid.'
            );
        }

        if ($reason === '') {
            throw new InvalidArgumentException(
                'Alasan pemeriksaan wajib diisi.'
            );
        }

        if (strlen($reason) > 2000) {
            throw new InvalidArgumentException(
                'Alasan pemeriksaan maksimal 2000 karakter.'
            );
        }

        $pdo = Database::connect();

        $pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        if ($pdo->inTransaction()) {
            throw new RuntimeException(
                'Koneksi sudah memiliki transaksi aktif.'
            );
        }

        try {
            if (!$pdo->beginTransaction()) {
                throw new RuntimeException(
                    'Gagal memulai transaksi pemeriksaan.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    run_id,
                    match_status,
                    review_status
                FROM reconciliation_matches
                WHERE id = :match_id
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                'match_id' => $matchId
            ]);

            $match = $stmt->fetch();

            if (!$match) {
                throw new RuntimeException(
                    'Data hasil rekonsiliasi tidak ditemukan.'
                );
            }

            if ($match['match_status'] !== 'UNMATCHED') {
                throw new RuntimeException(
                    'Hanya transaksi UNMATCHED yang dapat diperiksa.'
                );
            }

            if ($match['review_status'] !== 'PENDING') {
                throw new RuntimeException(
                    'Data ini sudah diperiksa atau tidak menunggu pemeriksaan.'
                );
            }

            $update = $pdo->prepare("
                UPDATE reconciliation_matches
                SET
                    review_status = :decision,
                    reviewed_by = :reviewed_by,
                    reviewed_at = NOW(),
                    review_reason = :reason
                WHERE id = :match_id
                  AND review_status = 'PENDING'
            ");

            $update->execute([
                'decision' => $decision,
                'reviewed_by' => (int) $user['id'],
                'reason' => $reason,
                'match_id' => $matchId
            ]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException(
                    'Keputusan pemeriksaan gagal disimpan.'
                );
            }


            // =========================================
            // CENTRALIZED MANUAL REVIEW AUDIT TRAIL
            // =========================================

            AuditService::log(
                $pdo,
                (int) $user['id'],
                'MANUAL_REVIEW_' . $decision,
                'RECONCILIATION_MATCH',
                $matchId,
                [
                    'module' => 'MANUAL_REVIEW',
                    'status' => 'SUCCESS',
                    'run_id' => (int) $match['run_id'],
                    'match_id' => $matchId,
                    'match_status' => $match['match_status'],
                    'previous_review_status' =>
                    $match['review_status'],
                    'new_review_status' => $decision,
                    'review_reason' => $reason
                ]
            );

            // Commit hanya setelah audit berhasil.
            if (!$pdo->commit()) {
                throw new RuntimeException(
                    'Gagal menyelesaikan transaksi pemeriksaan.'
                );
            }


            return [
                'success' => true,
                'match_id' => $matchId,
                'decision' => $decision,
                'reviewed_by' => (int) $user['id']
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }
}
