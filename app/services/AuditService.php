<?php

declare(strict_types=1);

final class AuditService
{
    /**
     * Mengambil IP address dari request.
     *
     * Tidak menggunakan HTTP_X_FORWARDED_FOR
     * karena header tersebut dapat dimanipulasi.
     */
    public static function getRequestIp(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        if (!is_string($ip)) {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return $ip;
    }

    /**
     * Mencatat aktivitas pengguna atau sistem.
     *
     * Menggunakan koneksi PDO dari caller agar
     * mendukung transaksi database yang sama.
     */
    public static function log(
        PDO $pdo,
        ?int $userId,
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        array $details = [],
        ?string $ipAddress = null
    ): string {

        // Validasi user ID.
        if ($userId !== null && $userId <= 0) {
            throw new InvalidArgumentException(
                'Audit user ID tidak valid.'
            );
        }

        // Validasi nama aktivitas.
        if (
            preg_match(
                '/\A[A-Za-z][A-Za-z0-9_]{0,99}\z/',
                $action
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'Audit action tidak valid.'
            );
        }

        // Validasi entity type.
        if ($entityType !== null) {

            if (
                preg_match(
                    '/\A[A-Za-z][A-Za-z0-9_]{0,49}\z/',
                    $entityType
                ) !== 1
            ) {
                throw new InvalidArgumentException(
                    'Audit entity type tidak valid.'
                );
            }
        }

        // Validasi entity ID.
        if ($entityId !== null && $entityId <= 0) {
            throw new InvalidArgumentException(
                'Audit entity ID tidak valid.'
            );
        }

        if ($entityId !== null && $entityType === null) {
            throw new InvalidArgumentException(
                'Entity type diperlukan jika entity ID tersedia.'
            );
        }

        // Ambil IP address dari request jika tidak diberikan.
        if ($ipAddress === null) {
            $ipAddress = self::getRequestIp();
        }

        if (
            $ipAddress !== null &&
            filter_var(
                $ipAddress,
                FILTER_VALIDATE_IP
            ) === false
        ) {
            throw new InvalidArgumentException(
                'Audit IP address tidak valid.'
            );
        }

        /*
         * Caller hanya boleh mengirim metadata
         * yang diperlukan untuk audit.
         *
         * Jangan menyertakan password, token,
         * session ID, atau kredensial lainnya.
         */
        $detailsJson = json_encode(
            $details,
            JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
        );

        // Simpan audit record.
        $sql = "
            INSERT INTO audit_logs (
                user_id,
                action,
                entity_type,
                entity_id,
                ip_address,
                details
            ) VALUES (
                :user_id,
                :action,
                :entity_type,
                :entity_id,
                :ip_address,
                :details
            )
        ";

        $stmt = $pdo->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Gagal menyiapkan query audit log.'
            );
        }

        $stmt->bindValue(
            ':user_id',
            $userId,
            $userId === null
                ? PDO::PARAM_NULL
                : PDO::PARAM_INT
        );

        $stmt->bindValue(
            ':action',
            $action,
            PDO::PARAM_STR
        );

        $stmt->bindValue(
            ':entity_type',
            $entityType,
            $entityType === null
                ? PDO::PARAM_NULL
                : PDO::PARAM_STR
        );

        $stmt->bindValue(
            ':entity_id',
            $entityId,
            $entityId === null
                ? PDO::PARAM_NULL
                : PDO::PARAM_INT
        );

        $stmt->bindValue(
            ':ip_address',
            $ipAddress,
            $ipAddress === null
                ? PDO::PARAM_NULL
                : PDO::PARAM_STR
        );

        $stmt->bindValue(
            ':details',
            $detailsJson,
            PDO::PARAM_STR
        );

        if (!$stmt->execute()) {
            throw new RuntimeException(
                'Gagal menyimpan audit log.'
            );
        }

        $auditId = $pdo->lastInsertId();

        if (
            $auditId === false ||
            $auditId === '' ||
            $auditId === '0' ||
            !ctype_digit($auditId)
        ) {
            throw new RuntimeException(
                'Gagal mendapatkan audit log ID.'
            );
        }

        return $auditId;
    }
}
