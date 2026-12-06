<?php

declare(strict_types=1);

if (!isset($systemAuditData)) {
    http_response_code(403);
    return;
}

$auditEscape = static function ($value): string {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

$auditSummary = $systemAuditData['summary'] ?? [];
$auditLogs = $systemAuditData['logs'] ?? [];

$auditCards = [
    [
        'label' => 'Total Aktivitas',
        'value' => $auditSummary['total_activity'] ?? 0,
        'description' => 'Seluruh aktivitas sistem',
        'class' => 'audit-primary'
    ],
    [
        'label' => 'Aktivitas Gagal',
        'value' => $auditSummary['failed_activity'] ?? 0,
        'description' => 'Login dan rekonsiliasi gagal',
        'class' => 'audit-danger'
    ],
    [
        'label' => 'Export Laporan',
        'value' => $auditSummary['export_activity'] ?? 0,
        'description' => 'File Excel dan PDF dihasilkan',
        'class' => 'audit-success'
    ],
    [
        'label' => 'Manual Review',
        'value' => $auditSummary['review_activity'] ?? 0,
        'description' => 'Keputusan approve dan reject',
        'class' => 'audit-neutral'
    ]
];

$statusClasses = [
    'SUCCESS' => 'audit-status-success',
    'FAILED' => 'audit-status-danger',
    'STARTED' => 'audit-status-warning',
    'PARTIAL' => 'audit-status-warning',
    'UNKNOWN' => 'audit-status-neutral'
];

?>

<div class="rb-audit-page">

    <div class="page-heading">
        <div>
            <span class="eyebrow">
                RECONBANK WORKSPACE
            </span>

            <h1>System Audit Trail</h1>

            <p>
                Monitoring dan riwayat aktivitas
                pengguna dalam sistem ReconBank.
            </p>
        </div>

        <span class="rb-audit-readonly">
            Read-only Access
        </span>
    </div>

    <?php if ($systemAuditError !== null): ?>

        <div class="panel rb-audit-error">
            <?= $auditEscape($systemAuditError) ?>
        </div>

    <?php else: ?>

        <div class="rb-audit-summary">

            <?php foreach ($auditCards as $card): ?>

                <article class="panel rb-audit-card
                    <?= $auditEscape($card['class']) ?>">

                    <span class="rb-audit-card-label">
                        <?= $auditEscape($card['label']) ?>
                    </span>

                    <strong class="rb-audit-card-value">
                        <?= number_format(
                            (int) $card['value'],
                            0,
                            ',',
                            '.'
                        ) ?>
                    </strong>

                    <small>
                        <?= $auditEscape(
                            $card['description']
                        ) ?>
                    </small>

                </article>

            <?php endforeach; ?>

        </div>

        <section class="panel rb-audit-log-panel">

            <div class="rb-audit-panel-heading">

                <div>
                    <h2>Riwayat Aktivitas Sistem</h2>

                    <p>
                        Menampilkan maksimal 50
                        aktivitas terbaru.
                    </p>
                </div>

                <a
                    href="dashboard.php?view=system_audit"
                    class="rb-audit-refresh">
                    Refresh
                </a>

            </div>

            <div class="rb-audit-table-wrapper">

                <table class="rb-audit-table">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Aktivitas</th>
                            <th>Status</th>
                            <th>Entity</th>
                            <th>IP Address</th>
                            <th>Detail</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($auditLogs)): ?>

                            <tr>
                                <td colspan="8"
                                    class="rb-audit-empty">
                                    Belum ada aktivitas audit.
                                </td>
                            </tr>

                        <?php endif; ?>

                        <?php foreach ($auditLogs as $log): ?>

                            <?php

                            $activityStatus =
                                $log['activity_status'];

                            $statusClass =
                                $statusClasses[$activityStatus]
                                ?? 'audit-status-neutral';

                            ?>

                            <tr>

                                <td>
                                    #<?= $auditEscape(
                                            $log['id']
                                        ) ?>
                                </td>

                                <td class="rb-audit-time">
                                    <?= $auditEscape(
                                        $log['created_at']
                                    ) ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= $auditEscape(
                                            $log['full_name']
                                                ?? 'Tidak tersedia'
                                        ) ?>
                                    </strong>

                                    <small>
                                        <?= $auditEscape(
                                            $log['username']
                                                ?? '-'
                                        ) ?>
                                    </small>

                                    <small>
                                        Role saat ini:
                                        <?= $auditEscape(
                                            $log['user_role']
                                                ?? '-'
                                        ) ?>
                                    </small>

                                    <small>
                                        User ID:
                                        <?= $auditEscape(
                                            $log['user_id']
                                                ?? '-'
                                        ) ?>
                                    </small>
                                </td>

                                <td>
                                    <strong
                                        class="rb-audit-action">
                                        <?= $auditEscape(
                                            $log['action']
                                        ) ?>
                                    </strong>

                                    <small>
                                        <?= $auditEscape(
                                            $log['module']
                                        ) ?>
                                    </small>
                                </td>

                                <td>
                                    <span class="rb-audit-status
                                    <?= $auditEscape(
                                        $statusClass
                                    ) ?>">

                                        <?= $auditEscape(
                                            $activityStatus
                                        ) ?>

                                    </span>
                                </td>

                                <td>
                                    <?= $auditEscape(
                                        $log['entity_type']
                                            ?? '-'
                                    ) ?>

                                    <small>
                                        ID:
                                        <?= $auditEscape(
                                            $log['entity_id']
                                                ?? '-'
                                        ) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= $auditEscape(
                                        $log['ip_address']
                                            ?? '-'
                                    ) ?>
                                </td>

                                <td>
                                    <details
                                        class="rb-audit-details">

                                        <summary>
                                            Lihat Detail
                                        </summary>

                                        <?php if (
                                            $log['valid_details']
                                        ): ?>

                                            <pre><?= $auditEscape(
                                                        $log['safe_details']
                                                    ) ?></pre>

                                        <?php else: ?>

                                            <p>
                                                Metadata tidak
                                                tersedia atau
                                                tidak valid.
                                            </p>

                                        <?php endif; ?>

                                    </details>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div class="rb-audit-footer">
                Menampilkan
                <?= count($auditLogs) ?>
                dari
                <?= (int) (
                    $auditSummary['total_activity'] ?? 0
                ) ?>
                aktivitas.
            </div>

        </section>

    <?php endif; ?>

</div>