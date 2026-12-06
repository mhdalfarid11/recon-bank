<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AuditService.php';

final class ImportService
{
    const MAX_FILE_SIZE = 5242880; // 5 MB
    const MAX_ROWS = 5000;

    private static function getConnection(): PDO
    {
        return Database::connect();
    }

    /**
     * Mendapatkan konfigurasi berdasarkan sumber transaksi.
     *
     * @param string $sourceType
     * @return array
     */
    private static function getSourceConfig(string $sourceType): array
    {
        $sources = [
            'INTERNAL' => [
                'table' => 'internal_transactions',
                'id_column' => 'external_transaction_id',
                'id_header' => 'external_transaction_id',
            ],
            'BANK' => [
                'table' => 'bank_statements',
                'id_column' => 'bank_transaction_id',
                'id_header' => 'bank_transaction_id',
            ],
        ];

        if (!isset($sources[$sourceType])) {
            throw new InvalidArgumentException(
                'Jenis sumber transaksi tidak valid.'
            );
        }

        return $sources[$sourceType];
    }

    /**
     * Memvalidasi tanggal dengan format YYYY-MM-DD.
     *
     * @param string $date
     * @return bool
     */
    private static function isValidDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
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
     * Mendeteksi delimiter CSV.
     *
     * @param string $line
     * @return string
     */
    private static function detectDelimiter(string $line): string
    {
        $delimiters = [',', ';', "\t"];
        $selected = ',';
        $highestCount = 0;

        foreach ($delimiters as $delimiter) {
            $columns = str_getcsv($line, $delimiter);
            $count = count($columns);

            if ($count > $highestCount) {
                $highestCount = $count;
                $selected = $delimiter;
            }
        }

        return $selected;
    }

    /**
     * Memeriksa rekening aktif.
     *
     * @param int $accountId
     * @return bool
     */
    private static function accountExists(int $accountId): bool
    {
        $sql = "
            SELECT COUNT(*)
            FROM accounts
            WHERE id = :account_id
              AND status = 'ACTIVE'
        ";

        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute([
            'account_id' => $accountId,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Memeriksa apakah transaksi sudah ada di database.
     *
     * Identitas transaksi menggunakan ID eksternal jika tersedia.
     * Jika tidak tersedia, digunakan kombinasi tanggal, referensi,
     * nominal, arah transaksi, dan rekening.
     *
     * @param array $config
     * @param int $accountId
     * @param array $row
     * @return bool
     */
    private static function isDuplicateInDatabase(
        array $config,
        int $accountId,
        array $row
    ): bool {
        $table = $config['table'];
        $idColumn = $config['id_column'];

        if ($row['transaction_id'] !== '') {
            $sql = "
                SELECT COUNT(*)
                FROM {$table}
                WHERE account_id = :account_id
                  AND {$idColumn} = :transaction_id
            ";

            $params = [
                'account_id' => $accountId,
                'transaction_id' => $row['transaction_id'],
            ];
        } elseif ($row['reference'] !== '') {
            $sql = "
                SELECT COUNT(*)
                FROM {$table}
                WHERE account_id = :account_id
                  AND transaction_date = :transaction_date
                  AND reference = :reference
                  AND amount = :amount
                  AND direction = :direction
            ";

            $params = [
                'account_id' => $accountId,
                'transaction_date' => $row['transaction_date'],
                'reference' => $row['reference'],
                'amount' => $row['amount'],
                'direction' => $row['direction'],
            ];
        } else {
            // Tidak cukup informasi untuk menentukan duplikasi
            // secara aman jika ID dan referensi sama-sama kosong.
            return false;
        }

        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Membuat identitas untuk mendeteksi duplikasi di dalam CSV.
     *
     * @param array $row
     * @return string|null
     */
    private static function createDuplicateKey(array $row): ?string
    {
        if ($row['transaction_id'] !== '') {
            return 'ID:' . $row['transaction_id'];
        }

        if ($row['reference'] !== '') {
            return 'REF:' . implode('|', [
                $row['transaction_date'],
                $row['reference'],
                $row['amount'],
                $row['direction'],
            ]);
        }

        return null;
    }

    /**
     * Membaca, memvalidasi, dan memeriksa duplikasi file CSV.
     *
     * Fungsi ini hanya membuat preview.
     * Belum menyimpan data ke database.
     *
     * @param string $filePath
     * @param string $sourceType
     * @param int $accountId
     * @return array
     */
    public static function previewCsv(
        string $filePath,
        string $sourceType,
        int $accountId
    ): array {
        $config = self::getSourceConfig($sourceType);

        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException(
                'File CSV tidak ditemukan atau tidak dapat dibaca.'
            );
        }

        $fileSize = filesize($filePath);

        if ($fileSize === false || $fileSize <= 0) {
            throw new RuntimeException('File CSV kosong.');
        }

        if ($fileSize > self::MAX_FILE_SIZE) {
            throw new RuntimeException(
                'Ukuran file CSV maksimal 5 MB.'
            );
        }

        if ($accountId <= 0 || !self::accountExists($accountId)) {
            throw new InvalidArgumentException(
                'Rekening tidak ditemukan atau tidak aktif.'
            );
        }

        $handle = fopen($filePath, 'r');

        if ($handle === false) {
            throw new RuntimeException(
                'File CSV gagal dibuka.'
            );
        }

        try {
            $firstLine = fgets($handle);

            if ($firstLine === false) {
                throw new RuntimeException(
                    'File CSV tidak memiliki isi.'
                );
            }

            $delimiter = self::detectDelimiter($firstLine);

            rewind($handle);

            $headers = fgetcsv($handle, 0, $delimiter);

            if (!is_array($headers)) {
                throw new RuntimeException(
                    'Header CSV tidak dapat dibaca.'
                );
            }

            // Menghapus UTF-8 BOM jika terdapat pada header pertama.
            if (isset($headers[0])) {
                $headers[0] = preg_replace(
                    '/^\xEF\xBB\xBF/',
                    '',
                    $headers[0]
                );
            }

            $headers = array_map(
                static function ($header) {
                    return strtolower(trim((string) $header));
                },
                $headers
            );

            $requiredHeaders = [
                'transaction_date',
                'amount',
                'direction',
            ];

            $idHeader = $config['id_header'];

            $missingHeaders = [];

            foreach ($requiredHeaders as $requiredHeader) {
                if (!in_array($requiredHeader, $headers, true)) {
                    $missingHeaders[] = $requiredHeader;
                }
            }

            if ($missingHeaders) {
                throw new InvalidArgumentException(
                    'Kolom CSV belum lengkap: ' .
                        implode(', ', $missingHeaders)
                );
            }

            $columnIndexes = array_flip($headers);

            $validRows = [];
            $invalidRows = [];
            $seenKeys = [];

            $totalRows = 0;
            $rowNumber = 1;

            while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rowNumber++;

                // Lewati baris kosong.
                if (
                    count($data) === 1 &&
                    trim((string) $data[0]) === ''
                ) {
                    continue;
                }

                $totalRows++;

                if ($totalRows > self::MAX_ROWS) {
                    throw new RuntimeException(
                        'Jumlah baris CSV melebihi batas 5.000 data.'
                    );
                }

                $errors = [];

                if (count($data) !== count($headers)) {
                    $errors[] = 'Jumlah kolom tidak sesuai header.';
                }

                $getValue = static function (
                    array $rowData,
                    array $indexes,
                    string $column
                ): string {
                    if (!isset($indexes[$column])) {
                        return '';
                    }

                    $index = $indexes[$column];

                    return isset($rowData[$index])
                        ? trim((string) $rowData[$index])
                        : '';
                };

                $transactionDate = $getValue(
                    $data,
                    $columnIndexes,
                    'transaction_date'
                );

                $reference = $getValue(
                    $data,
                    $columnIndexes,
                    'reference'
                );

                $description = $getValue(
                    $data,
                    $columnIndexes,
                    'description'
                );

                $amountRaw = $getValue(
                    $data,
                    $columnIndexes,
                    'amount'
                );

                $direction = strtoupper(
                    $getValue(
                        $data,
                        $columnIndexes,
                        'direction'
                    )
                );

                $transactionId = $getValue(
                    $data,
                    $columnIndexes,
                    $idHeader
                );

                // Validasi tanggal.
                if (!self::isValidDate($transactionDate)) {
                    $errors[] = 'Format atau nilai tanggal tidak valid.';
                }

                // Validasi nominal sesuai DECIMAL(20,2).
                if (
                    !preg_match('/^(?:0|[1-9][0-9]{0,17})(?:\.[0-9]{1,2})?$/', $amountRaw) ||
                    preg_match('/^0+(?:\.0{1,2})?$/', $amountRaw)
                ) {
                    $errors[] = 'Nominal harus positif, maksimal 18 digit sebelum desimal dan 2 digit setelah desimal.';
                }

                // Validasi arah transaksi.
                if (!in_array($direction, ['CREDIT', 'DEBIT'], true)) {
                    $errors[] = 'Arah transaksi harus CREDIT atau DEBIT.';
                }

                $row = [
                    'transaction_date' => $transactionDate,
                    'reference' => $reference,
                    'description' => $description,
                    'amount' => $amountRaw,
                    'direction' => $direction,
                    'transaction_id' => $transactionId,
                ];

                // Periksa duplikasi dalam file.
                $duplicateKey = self::createDuplicateKey($row);

                if ($duplicateKey !== null) {
                    if (isset($seenKeys[$duplicateKey])) {
                        $errors[] = 'Transaksi duplikat di dalam file CSV.';
                    } else {
                        $seenKeys[$duplicateKey] = true;
                    }
                }

                // Periksa duplikasi di database jika data dasar valid.
                if (!$errors) {
                    if (
                        self::isDuplicateInDatabase(
                            $config,
                            $accountId,
                            $row
                        )
                    ) {
                        $errors[] = 'Transaksi sudah terdapat di database.';
                    }
                }

                if ($errors) {
                    $invalidRows[] = [
                        'row_number' => $rowNumber,
                        'data' => $row,
                        'errors' => $errors,
                    ];
                } else {
                    $validRows[] = $row;
                }
            }

            return [
                'source_type' => $sourceType,
                'account_id' => $accountId,
                'total_rows' => $totalRows,
                'success_rows' => count($validRows),
                'failed_rows' => count($invalidRows),
                'valid_rows' => $validRows,
                'invalid_rows' => $invalidRows,
            ];
        } finally {
            fclose($handle);
        }
    }


    /**
     * Menyimpan hasil import ke database.
     * File akan divalidasi ulang sebelum transaksi database dimulai.
     */
    public static function saveImport(
        string $filePath,
        string $sourceType,
        int $accountId,
        int $userId,
        string $originalName,
        string $expectedHash
    ): array {
        $config = self::getSourceConfig($sourceType);

        if ($userId <= 0) {
            throw new InvalidArgumentException('Pengguna tidak valid.');
        }

        $actualHash = is_file($filePath)
            ? hash_file('sha256', $filePath)
            : false;

        if (
            !is_file($filePath) ||
            !is_readable($filePath) ||
            $actualHash === false ||
            !hash_equals($expectedHash, $actualHash)
        ) {
            throw new RuntimeException(
                'File preview tidak ditemukan atau telah berubah.'
            );
        }

        // Validasi ulang file dan duplikasi sebelum penyimpanan.
        $preview = self::previewCsv(
            $filePath,
            $sourceType,
            $accountId
        );

        if (empty($preview['valid_rows'])) {
            throw new RuntimeException(
                'Tidak ada transaksi valid yang dapat disimpan.'
            );
        }

        $pdo = self::getConnection();

        $pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        if (!$pdo->beginTransaction()) {
            throw new RuntimeException(
                'Gagal memulai transaksi import.'
            );
        }

        try {
            $totalRows = (int) $preview['total_rows'];
            $successRows = 0;

            $insertBatch = $pdo->prepare("
                INSERT INTO import_batches (
                    user_id,
                    source_type,
                    file_name,
                    file_path,
                    file_hash,
                    total_rows,
                    success_rows,
                    failed_rows,
                    status
                ) VALUES (
                    :user_id,
                    :source_type,
                    :file_name,
                    :file_path,
                    :file_hash,
                    :total_rows,
                    0,
                    0,
                    'PROCESSING'
                )
            ");

            $insertBatch->execute([
                'user_id' => $userId,
                'source_type' => $sourceType,
                'file_name' => $originalName,
                'file_path' => 'storage/imports/' . basename($filePath),
                'file_hash' => $expectedHash,
                'total_rows' => $totalRows,
            ]);

            $batchId = (int) $pdo->lastInsertId();

            $table = $config['table'];
            $idColumn = $config['id_column'];

            $insertTransaction = $pdo->prepare("
                INSERT INTO {$table} (
                    account_id,
                    import_batch_id,
                    transaction_date,
                    reference,
                    description,
                    amount,
                    direction,
                    {$idColumn}
                ) VALUES (
                    :account_id,
                    :batch_id,
                    :transaction_date,
                    :reference,
                    :description,
                    :amount,
                    :direction,
                    :transaction_id
                )
            ");

            foreach ($preview['valid_rows'] as $row) {
                // Periksa lagi duplikasi di dalam transaksi database.
                if (
                    self::isDuplicateInDatabase(
                        $config,
                        $accountId,
                        $row
                    )
                ) {
                    continue;
                }

                $insertTransaction->execute([
                    'account_id' => $accountId,
                    'batch_id' => $batchId,
                    'transaction_date' => $row['transaction_date'],
                    'reference' => $row['reference'] !== ''
                        ? $row['reference'] : null,
                    'description' => $row['description'] !== ''
                        ? $row['description'] : null,
                    'amount' => $row['amount'],
                    'direction' => $row['direction'],
                    'transaction_id' => $row['transaction_id'] !== ''
                        ? $row['transaction_id'] : null,
                ]);

                $successRows++;
            }

            if ($successRows === 0) {
                throw new RuntimeException(
                    'Tidak ada transaksi yang berhasil disimpan.'
                );
            }

            $failedRows = $totalRows - $successRows;

            $status = $failedRows > 0
                ? 'PARTIAL'
                : 'COMPLETED';

            $updateBatch = $pdo->prepare("
                UPDATE import_batches
                SET success_rows = :success_rows,
                    failed_rows = :failed_rows,
                    status = :status
                WHERE id = :batch_id
            ");


            $updateBatch->execute([
                'success_rows' => $successRows,
                'failed_rows' => $failedRows,
                'status' => $status,
                'batch_id' => $batchId,
            ]);

            // =========================================
            // TRANSACTION IMPORT AUDIT TRAIL
            // =========================================

            $auditActions = [
                'INTERNAL' => 'IMPORT_INTERNAL',
                'BANK' => 'IMPORT_BANK',
            ];

            if (!isset($auditActions[$sourceType])) {
                throw new RuntimeException(
                    'Jenis aktivitas audit import tidak valid.'
                );
            }

            $auditAction = $auditActions[$sourceType];

            $auditStatus = $status === 'PARTIAL'
                ? 'PARTIAL'
                : 'SUCCESS';

            // Audit menggunakan koneksi PDO dan
            // database transaction yang sama.
            AuditService::log(
                $pdo,
                $userId,
                $auditAction,
                'IMPORT_BATCH',
                $batchId,
                [
                    'module' => 'TRANSACTIONS',
                    'status' => $auditStatus,
                    'source_type' => $sourceType,
                    'account_id' => $accountId,
                    'batch_id' => $batchId,
                    'total_rows' => $totalRows,
                    'success_rows' => $successRows,
                    'failed_rows' => $failedRows,
                    'batch_status' => $status,
                ]
            );

            // Commit hanya setelah audit berhasil.
            if (!$pdo->commit()) {
                throw new RuntimeException(
                    'Gagal menyelesaikan transaksi import.'
                );
            }


            return [
                'batch_id' => $batchId,
                'total_rows' => $totalRows,
                'success_rows' => $successRows,
                'failed_rows' => $failedRows,
                'status' => $status,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }
}
