<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/AuthService.php';
require_once __DIR__ . '/../app/services/ImportService.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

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

// Pastikan pengguna sudah login.
$user = AuthService::currentUser();

if (!$user) {
    header('Location: index.php');
    exit;
}

// Auditor tidak diperbolehkan melakukan import.
$allowedRoles = ['Administrator', 'Finance Staff'];

if (!in_array($user['role_name'] ?? '', $allowedRoles, true)) {
    http_response_code(403);
    exit('Anda tidak memiliki izin untuk melakukan import.');
}

// Endpoint hanya menerima POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php?view=transactions');
    exit;
}

// Validasi CSRF.
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    setImportError('Permintaan tidak valid. Silakan muat ulang halaman.');
}


$action = $_POST['action'] ?? 'upload';

if ($action === 'confirm_import') {
    $preview = $_SESSION['import_preview'] ?? null;
    $submittedPreviewToken = $_POST['preview_token'] ?? '';

    if (!is_array($preview)) {
        setImportError('Data preview tidak ditemukan. Silakan upload ulang.');
    }

    if (
        !is_string($submittedPreviewToken) ||
        empty($preview['token']) ||
        !hash_equals($preview['token'], $submittedPreviewToken)
    ) {
        setImportError('Token konfirmasi tidak valid.');
    }

    if (
        !isset($preview['created_at']) ||
        time() - (int) $preview['created_at'] > 900
    ) {
        unset($_SESSION['import_preview']);
        setImportError('Preview telah kedaluwarsa. Silakan upload ulang.');
    }

    $storedFileName = $preview['stored_file_name'] ?? '';

    if (
        !is_string($storedFileName) ||
        basename($storedFileName) !== $storedFileName ||
        !preg_match('/^[a-f0-9]{32}\.csv$/', $storedFileName)
    ) {
        setImportError('Identitas file preview tidak valid.');
    }

    $storedFilePath = __DIR__ . '/../storage/imports/' . $storedFileName;

    try {
        $result = ImportService::saveImport(
            $storedFilePath,
            $preview['source_type'],
            (int) $preview['account_id'],
            (int) $user['id'],
            $preview['original_name'],
            $preview['file_hash']
        );

        // Token preview tidak dapat digunakan kembali.
        unset($_SESSION['import_preview']);

        $_SESSION['import_result'] = $result;

        redirectToTransactions();
    } catch (Throwable $e) {
        error_log('ReconBank Save Import Error: ' . $e->getMessage());

        setImportError(
            'Penyimpanan transaksi gagal. Silakan periksa kembali data import.'
        );
    }
}

if ($action !== 'upload') {
    setImportError('Aksi import tidak dikenali.');
}


// Validasi sumber transaksi.
$sourceType = $_POST['source_type'] ?? '';

if (!in_array($sourceType, ['INTERNAL', 'BANK'], true)) {
    setImportError('Sumber transaksi tidak valid.');
}

// Validasi rekening.
$accountId = filter_var(
    $_POST['account_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($accountId === false || $accountId === null || $accountId <= 0) {
    setImportError('Rekening yang dipilih tidak valid.');
}

// Validasi file upload.
if (!isset($_FILES['csv_file'])) {
    setImportError('File CSV belum dipilih.');
}

$file = $_FILES['csv_file'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    setImportError('Upload file gagal. Kode error: ' . $file['error']);
}

if (!is_uploaded_file($file['tmp_name'])) {
    setImportError('File upload tidak valid.');
}

$originalName = basename($file['name']);

$extension = strtolower(
    pathinfo($originalName, PATHINFO_EXTENSION)
);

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

    $previewToken = bin2hex(random_bytes(32));

    $_SESSION['import_preview'] = [
        'token' => $previewToken,
        'source_type' => $sourceType,
        'account_id' => (int) $accountId,
        'original_name' => $originalName,
        'stored_file_name' => $storedFileName,
        'file_path' => $storedFilePath,
        'file_hash' => hash_file('sha256', $storedFilePath),
        'result' => $preview,
        'created_at' => time(),
    ];

    unset($_SESSION['import_error']);

    redirectToTransactions();
} catch (Throwable $e) {
    error_log('ReconBank Import Error: ' . $e->getMessage());

    setImportError(
        'File tidak dapat diproses. Periksa struktur dan isi CSV.'
    );
}
