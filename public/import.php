<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/Authorization.php';
require_once __DIR__ . '/../app/services/ImportService.php';
require_once __DIR__ . '/../app/services/CsrfService.php';

function redirectToTransactions(): void
{
    header('Location: dashboard.php?view=transactions');
    exit;
}

function setImportError(string $message): void
{
    $_SESSION['import_error'] = $message;
    redirectToTransactions();
}

// Endpoint hanya menerima POST.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('405 - Method Not Allowed');
}

// Verifikasi hak akses terbaru dari database.
$user = Authorization::requireRole(['Administrator', 'Finance Staff']);

// Validasi CSRF terpusat.
if (!CsrfService::validate($_POST['csrf_token'] ?? null, 'import')) {
    setImportError(
        'Permintaan tidak valid. Silakan muat ulang halaman.'
    );
}

$action = $_POST['action'] ?? 'upload';

if (!is_string($action)) {
    setImportError('Aksi import tidak valid.');
}

if ($action === 'confirm_import') {
    $preview = $_SESSION['import_preview'] ?? null;
    $submittedPreviewToken = $_POST['preview_token'] ?? null;

    if (!is_array($preview)) {
        setImportError(
            'Data preview tidak ditemukan. Silakan upload ulang.'
        );
    }

    $previewToken = $preview['token'] ?? null;

    if (!CsrfService::validateExpected(
        $submittedPreviewToken,
        $previewToken
    )) {
        setImportError('Token konfirmasi tidak valid.');
    }

    // Preview hanya boleh digunakan oleh pengguna yang membuatnya.
    if (
        !isset($preview['user_id']) ||
        (int) $preview['user_id'] !== (int) $user['id']
    ) {
        unset($_SESSION['import_preview']);
        setImportError(
            'Preview tidak sesuai dengan pengguna aktif. Silakan upload ulang.'
        );
    }

    // Batas waktu konfirmasi preview.
    if (
        !isset($preview['expires_at']) ||
        !is_int($preview['expires_at']) ||
        time() > $preview['expires_at']
    ) {
        unset($_SESSION['import_preview']);
        setImportError(
            'Preview telah kedaluwarsa. Silakan upload ulang.'
        );
    }

    $storedFileName = $preview['stored_file_name'] ?? '';

    if (
        !is_string($storedFileName) ||
        basename($storedFileName) !== $storedFileName ||
        preg_match('/\A[a-f0-9]{32}\.csv\z/', $storedFileName) !== 1
    ) {
        unset($_SESSION['import_preview']);
        setImportError('Identitas file preview tidak valid.');
    }

    $sourceType = $preview['source_type'] ?? '';
    $accountId = $preview['account_id'] ?? null;

    if (
        !in_array($sourceType, ['INTERNAL', 'BANK'], true) ||
        !is_int($accountId) ||
        $accountId <= 0 ||
        !isset($preview['original_name'], $preview['file_hash']) ||
        !is_string($preview['original_name']) ||
        !is_string($preview['file_hash'])
    ) {
        unset($_SESSION['import_preview']);
        setImportError('Data preview tidak valid. Silakan upload ulang.');
    }

    $storedFilePath = __DIR__ . '/../storage/imports/' . $storedFileName;

    try {
        $result = ImportService::saveImport(
            $storedFilePath,
            $sourceType,
            $accountId,
            (int) $user['id'],
            $preview['original_name'],
            $preview['file_hash']
        );

        // Token preview tidak dapat digunakan kembali.
        unset($_SESSION['import_preview']);

        // Rotasi token form setelah aksi sensitif berhasil.
        CsrfService::rotate('import');

        $_SESSION['import_result'] = $result;

        redirectToTransactions();
    } catch (Throwable $e) {
        error_log(
            'ReconBank Save Import Error: ' . get_class($e)
        );

        unset($_SESSION['import_preview']);

        setImportError(
            'Penyimpanan transaksi gagal. Silakan periksa kembali data import.'
        );
    }
}

if ($action !== 'upload') {
    setImportError('Aksi import tidak dikenali.');
}

// Preview lama dibuang ketika upload baru dimulai.
unset($_SESSION['import_preview']);

// Validasi sumber transaksi.
$sourceType = $_POST['source_type'] ?? '';

if (!is_string($sourceType) || !in_array($sourceType, ['INTERNAL', 'BANK'], true)) {
    setImportError('Sumber transaksi tidak valid.');
}

// Validasi rekening.
$accountId = filter_var(
    $_POST['account_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($accountId === false || $accountId === null) {
    setImportError('Rekening yang dipilih tidak valid.');
}

$pdo = Database::connect();
$accountCheck = $pdo->prepare("
    SELECT id
    FROM accounts
    WHERE id = :account_id
      AND status = 'ACTIVE'
    LIMIT 1
");
$accountCheck->execute(['account_id' => (int) $accountId]);

if (!$accountCheck->fetchColumn()) {
    setImportError('Rekening tidak ditemukan atau tidak aktif.');
}

// Validasi file upload.
if (!isset($_FILES['csv_file'])) {
    setImportError('File CSV belum dipilih.');
}

$file = $_FILES['csv_file'];

if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name'], $file['size'])) {
    setImportError('Struktur file upload tidak valid.');
}

if ($file['error'] !== UPLOAD_ERR_OK) {
    setImportError('Upload file gagal. Kode error: ' . (int) $file['error']);
}

if (!is_uploaded_file($file['tmp_name'])) {
    setImportError('File upload tidak valid.');
}

$originalName = basename((string) $file['name']);
$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if ($extension !== 'csv') {
    setImportError('Format file harus CSV.');
}

if ($file['size'] <= 0 || $file['size'] > ImportService::MAX_FILE_SIZE) {
    setImportError('Ukuran file harus lebih dari 0 dan maksimal 5 MB.');
}

// Pemeriksaan MIME sebagai lapisan tambahan.
// Isi file tetap diperiksa oleh parser CSV.
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($file['tmp_name']);

$allowedMimeTypes = [
    'text/plain',
    'text/csv',
    'application/csv',
    'application/vnd.ms-excel',
    'text/comma-separated-values',
    'application/octet-stream',
];

if (!in_array($mimeType, $allowedMimeTypes, true)) {
    setImportError('Tipe file tidak dikenali sebagai file CSV.');
}

// Simpan file di luar public.
$storageDirectory = __DIR__ . '/../storage/imports';

if (
    !is_dir($storageDirectory) &&
    !mkdir($storageDirectory, 0750, true)
) {
    setImportError('Folder penyimpanan import tidak dapat dibuat.');
}

$storedFileName = bin2hex(random_bytes(16)) . '.csv';
$storedFilePath = $storageDirectory . '/' . $storedFileName;

if (!move_uploaded_file($file['tmp_name'], $storedFilePath)) {
    setImportError('File gagal dipindahkan ke penyimpanan.');
}

try {
    $preview = ImportService::previewCsv(
        $storedFilePath,
        $sourceType,
        (int) $accountId
    );

    $now = time();

    $_SESSION['import_preview'] = [
        'token' => CsrfService::generateToken(),
        'user_id' => (int) $user['id'],
        'source_type' => $sourceType,
        'account_id' => (int) $accountId,
        'original_name' => $originalName,
        'stored_file_name' => $storedFileName,
        'file_hash' => hash_file('sha256', $storedFilePath),
        'result' => $preview,
        'created_at' => $now,
        'expires_at' => $now + 900,
    ];

    unset($_SESSION['import_error']);

    redirectToTransactions();
} catch (Throwable $e) {
    if (is_file($storedFilePath)) {
        @unlink($storedFilePath);
    }

    error_log('ReconBank Import Error: ' . get_class($e));

    setImportError(
        'File tidak dapat diproses. Periksa struktur dan isi CSV.'
    );
}
