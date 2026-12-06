<?php
require_once __DIR__ . '/../../app/services/CsrfService.php';

$reviewFlash = $_SESSION['review_flash'] ?? null;
unset($_SESSION['review_flash']);

if (!isset($reviewToken) || !is_string($reviewToken)) {
    $reviewToken = CsrfService::token('manual_review');
}
// Data disediakan oleh dashboard.php melalui ReviewService.
$summary = $summary ?? [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0
];

$pending = $pending ?? [];
$history = $history ?? [];

function reviewEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<?php if ($reviewFlash): ?>
    <div class="review-alert <?= $reviewFlash['type'] === 'success' ? 'review-alert-success' : 'review-alert-error'; ?>">
        <?= reviewEscape($reviewFlash['message']); ?>
    </div>
<?php endif; ?>

<div class="page-heading review-heading">
    <div>
        <h2>Pemeriksaan Manual</h2>
        <p>Periksa transaksi yang belum berhasil dicocokkan secara otomatis.</p>
    </div>
</div>

<!-- Ringkasan pemeriksaan -->
<div class="review-summary-grid">

    <div class="review-summary-card">
        <div class="review-summary-label">Menunggu Pemeriksaan</div>
        <div class="review-summary-value">
            <?= (int) $summary['pending']; ?>
        </div>
        <span class="review-status review-pending">Pending</span>
    </div>

    <div class="review-summary-card">
        <div class="review-summary-label">Disetujui</div>
        <div class="review-summary-value">
            <?= (int) $summary['approved']; ?>
        </div>
        <span class="review-status review-approved">Approved</span>
    </div>

    <div class="review-summary-card">
        <div class="review-summary-label">Ditolak</div>
        <div class="review-summary-value">
            <?= (int) $summary['rejected']; ?>
        </div>
        <span class="review-status review-rejected">Rejected</span>
    </div>

</div>

<!-- Antrean pemeriksaan -->
<section class="panel review-panel">
    <div class="panel-header">
        <div>
            <h3>Antrean Pemeriksaan</h3>
            <p>Daftar transaksi yang membutuhkan keputusan pemeriksa.</p>
        </div>
        <span class="review-count">
            <?= count($pending); ?> data
        </span>
    </div>

    <?php if (empty($pending)): ?>

        <div class="review-empty">
            <strong>Tidak ada pemeriksaan tertunda.</strong>
            <p>Seluruh transaksi yang masuk antrean sudah diperiksa.</p>
        </div>

    <?php else: ?>

        <div class="review-table-wrapper">
            <table class="review-table">
                <thead>
                    <tr>
                        <th>Match ID</th>
                        <th>Periode</th>
                        <th>Transaksi Internal</th>
                        <th>Rekening Koran</th>
                        <th>Status</th>
                        <th>Keputusan</th>
                    </tr>
                </thead>
                <tbody>

                    <?php foreach ($pending as $item): ?>
                        <tr>
                            <td>
                                <strong>#<?= (int) $item['match_id']; ?></strong>
                            </td>

                            <td>
                                <?= reviewEscape($item['period_start']); ?>
                                <br>
                                <span class="review-muted">
                                    s.d. <?= reviewEscape($item['period_end']); ?>
                                </span>
                            </td>

                            <td>
                                <?php if (!empty($item['internal_id'])): ?>
                                    <strong>
                                        <?= reviewEscape($item['internal_reference'] ?: 'Tanpa Referensi'); ?>
                                    </strong>
                                    <br>
                                    <span class="review-muted">
                                        ID: <?= (int) $item['internal_id']; ?>
                                    </span>
                                    <br>
                                    Rp <?= number_format((float) $item['internal_amount'], 2, ',', '.'); ?>
                                    <br>
                                    <span class="review-muted">
                                        <?= reviewEscape($item['internal_direction']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="review-muted">Tidak tersedia</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if (!empty($item['bank_id'])): ?>
                                    <strong>
                                        <?= reviewEscape($item['bank_reference'] ?: 'Tanpa Referensi'); ?>
                                    </strong>
                                    <br>
                                    <span class="review-muted">
                                        ID: <?= (int) $item['bank_id']; ?>
                                    </span>
                                    <br>
                                    Rp <?= number_format((float) $item['bank_amount'], 2, ',', '.'); ?>
                                    <br>
                                    <span class="review-muted">
                                        <?= reviewEscape($item['bank_direction']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="review-muted">Tidak tersedia</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="review-status review-pending">
                                    Pending
                                </span>
                                <br>
                                <span class="review-muted">
                                    <?= reviewEscape($item['match_status']); ?>
                                </span>
                            </td>

                            <td>
                                <button
                                    type="button"
                                    class="review-detail-button"
                                    onclick="toggleReviewDetail(<?= (int) $item['match_id']; ?>)">
                                    Periksa Detail
                                </button>
                            </td>
                        </tr>

                        <tr
                            id="review-detail-<?= (int) $item['match_id']; ?>"
                            class="review-detail-row"
                            hidden>
                            <td colspan="6">
                                <div class="review-detail-content">
                                    <div>
                                        <strong>Informasi Pemeriksaan</strong>
                                        <p>
                                            Metode:
                                            <?= reviewEscape($item['match_method']); ?>
                                        </p>
                                        <p>
                                            Confidence Score:
                                            <?= $item['confidence_score'] !== null
                                                ? reviewEscape($item['confidence_score']) . '%'
                                                : 'Tidak tersedia'; ?>
                                        </p>
                                        <p>
                                            Tanggal transaksi internal:
                                            <?= reviewEscape($item['internal_date'] ?: '-'); ?>
                                        </p>
                                        <p>
                                            Tanggal rekening koran:
                                            <?= reviewEscape($item['bank_date'] ?: '-'); ?>
                                        </p>
                                    </div>


                                    <div class="review-detail-action">
                                        <strong>Keputusan Pemeriksa</strong>

                                        <form
                                            action="manual_review_action.php"
                                            method="POST"
                                            class="review-decision-form"
                                            onsubmit="return confirmReviewDecision(this);">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= reviewEscape($reviewToken); ?>">

                                            <input
                                                type="hidden"
                                                name="match_id"
                                                value="<?= (int) $item['match_id']; ?>">

                                            <label for="reason-<?= (int) $item['match_id']; ?>">
                                                Alasan Pemeriksaan <span>*</span>
                                            </label>

                                            <textarea
                                                id="reason-<?= (int) $item['match_id']; ?>"
                                                name="reason"
                                                rows="3"
                                                maxlength="2000"
                                                required
                                                placeholder="Tuliskan alasan keputusan pemeriksaan..."></textarea>

                                            <div class="review-decision-buttons">
                                                <button
                                                    type="submit"
                                                    name="decision"
                                                    value="APPROVED"
                                                    class="review-approve-button">
                                                    Setujui
                                                </button>

                                                <button
                                                    type="submit"
                                                    name="decision"
                                                    value="REJECTED"
                                                    class="review-reject-button">
                                                    Tolak
                                                </button>
                                            </div>
                                        </form>
                                    </div>

                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>
        </div>

    <?php endif; ?>
</section>

<!-- Riwayat pemeriksaan -->
<section class="panel review-panel">
    <div class="panel-header">
        <div>
            <h3>Riwayat Pemeriksaan</h3>
            <p>Keputusan yang telah diberikan oleh pemeriksa.</p>
        </div>
        <span class="review-count">
            <?= count($history); ?> data
        </span>
    </div>

    <?php if (empty($history)): ?>

        <div class="review-empty">
            <strong>Belum ada riwayat pemeriksaan.</strong>
            <p>Keputusan pemeriksaan akan ditampilkan di sini.</p>
        </div>

    <?php else: ?>

        <div class="review-table-wrapper">
            <table class="review-table">
                <thead>
                    <tr>
                        <th>Match ID</th>
                        <th>Internal</th>
                        <th>Rekening Koran</th>
                        <th>Keputusan</th>
                        <th>Pemeriksa</th>
                        <th>Waktu Pemeriksaan</th>
                    </tr>
                </thead>
                <tbody>

                    <?php foreach ($history as $item): ?>
                        <tr>
                            <td>
                                <strong>#<?= (int) $item['match_id']; ?></strong>
                            </td>

                            <td>
                                <?= reviewEscape($item['internal_reference'] ?: '-'); ?>
                                <br>
                                <span class="review-muted">
                                    <?= $item['internal_amount'] !== null
                                        ? 'Rp ' . number_format((float) $item['internal_amount'], 2, ',', '.')
                                        : '-'; ?>
                                </span>
                            </td>

                            <td>
                                <?= reviewEscape($item['bank_reference'] ?: '-'); ?>
                                <br>
                                <span class="review-muted">
                                    <?= $item['bank_amount'] !== null
                                        ? 'Rp ' . number_format((float) $item['bank_amount'], 2, ',', '.')
                                        : '-'; ?>
                                </span>
                            </td>

                            <td>
                                <?php if ($item['review_status'] === 'APPROVED'): ?>
                                    <span class="review-status review-approved">Approved</span>
                                <?php else: ?>
                                    <span class="review-status review-rejected">Rejected</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= reviewEscape($item['reviewer_name'] ?: 'Tidak diketahui'); ?>
                            </td>

                            <td>
                                <?= reviewEscape($item['reviewed_at']); ?>
                            </td>
                        </tr>

                        <?php if (!empty($item['review_reason'])): ?>
                            <tr>
                                <td colspan="6" class="review-reason-cell">
                                    <strong>Alasan pemeriksaan:</strong>
                                    <?= reviewEscape($item['review_reason']); ?>
                                </td>
                            </tr>
                        <?php endif; ?>

                    <?php endforeach; ?>

                </tbody>
            </table>
        </div>

    <?php endif; ?>
</section>

<script>
    function toggleReviewDetail(matchId) {
        const row = document.getElementById('review-detail-' + matchId);

        if (!row) {
            return;
        }

        row.hidden = !row.hidden;
    }

    function confirmReviewDecision(form) {
        const reason = form.querySelector('[name="reason"]').value.trim();
        const decision = form.querySelector('[name="decision"]:focus')?.value;

        if (!reason) {
            alert('Alasan pemeriksaan wajib diisi.');
            return false;
        }

        const action = decision === 'REJECTED' ? 'MENOLAK' : 'MENYETUJUI';

        return confirm(
            'Apakah Anda yakin ingin ' + action +
            ' hasil pemeriksaan ini?'
        );
    }
</script>