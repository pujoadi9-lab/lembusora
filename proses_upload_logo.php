<?php
/**
 * proses_upload_logo.php - Security Hardening V73
 * Mendukung upload oleh Admin dan Kontingen tanpa memberi akses lintas Kontingen.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function mkLogoJsonError(string $message, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    mkLogoJsonError('Metode HTTP request tidak valid. Gunakan POST.', 405);
}

$isAdmin = !empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
$isKontingen = !empty($_SESSION['kontingen_logged_in']) && $_SESSION['kontingen_logged_in'] === true;
if (!$isAdmin && !$isKontingen) {
    mkLogoJsonError('Sesi tidak valid. Silakan login kembali.', 401);
}

// Admin boleh memilih Kontingen dari halaman Manajemen, tetapi wajib CSRF.
// Kontingen selalu dikunci ke kontingen_id milik session sehingga POST tidak bisa dipakai lintas Kontingen.
if ($isAdmin) {
    $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
    $inputToken   = (string)($_POST['csrf_token'] ?? '');
    if ($sessionToken === '' || $inputToken === '' || !hash_equals($sessionToken, $inputToken)) {
        mkLogoJsonError('Token keamanan CSRF tidak valid. Muat ulang halaman lalu coba lagi.', 403);
    }
    $kontingenId = max(0, (int)($_POST['kontingen_id'] ?? 0));
} else {
    // Kompatibel dengan halaman Kontingen existing yang belum mengirim CSRF pada AJAX logo.
    // Keamanan lintas Kontingen tetap dijaga karena ID POST diabaikan sepenuhnya.
    $kontingenId = max(0, (int)($_SESSION['kontingen_id'] ?? 0));
}

if ($kontingenId <= 0) {
    mkLogoJsonError('ID Kontingen tidak valid atau sesi berakhir.');
}

// Pastikan target Kontingen benar-benar ada sebelum file dipindahkan.
try {
    $stKontingen = $pdo->prepare('SELECT id, logo_kontingen FROM kontingen WHERE id = :id LIMIT 1');
    $stKontingen->execute([':id' => $kontingenId]);
    $kontingenRow = $stKontingen->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    mkLogoJsonError('Gagal memeriksa data Kontingen.', 500);
}
if (!$kontingenRow) {
    mkLogoJsonError('Kontingen tidak ditemukan.', 404);
}

if (!isset($_FILES['logo']) || $_FILES['logo']['error'] === UPLOAD_ERR_NO_FILE) {
    mkLogoJsonError('Tidak ada file logo yang dipilih untuk diunggah.');
}

$fileError = (int)$_FILES['logo']['error'];
if ($fileError !== UPLOAD_ERR_OK) {
    $errorMessage = match ($fileError) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas maksimal server.',
        UPLOAD_ERR_PARTIAL => 'File hanya terunggah sebagian.',
        default => 'Terjadi kesalahan sistem saat unggah file.'
    };
    mkLogoJsonError($errorMessage);
}

$fileTmpPath = (string)$_FILES['logo']['tmp_name'];
$fileSize = (int)$_FILES['logo']['size'];
if ($fileTmpPath === '' || !is_uploaded_file($fileTmpPath)) {
    mkLogoJsonError('Sumber file unggahan tidak valid.');
}

$maxFileSize = 2 * 1024 * 1024;
if ($fileSize <= 0 || $fileSize > $maxFileSize) {
    mkLogoJsonError('Ukuran file tidak valid. Batas maksimal adalah 2MB.');
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = $finfo ? (string)finfo_file($finfo, $fileTmpPath) : '';
if ($finfo) finfo_close($finfo);

$mimeToExtension = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];
if (!isset($mimeToExtension[$mimeType])) {
    mkLogoJsonError('File yang diunggah bukan gambar JPG, PNG, atau WEBP yang valid.');
}
$extension = $mimeToExtension[$mimeType];

$uploadDirAbsolute = __DIR__ . '/uploads/logo';
$uploadDirRelative = 'uploads/logo';
if (!is_dir($uploadDirAbsolute) && !mkdir($uploadDirAbsolute, 0755, true) && !is_dir($uploadDirAbsolute)) {
    mkLogoJsonError('Direktori penyimpanan logo tidak dapat dibuat.', 500);
}

try {
    $random = bin2hex(random_bytes(8));
} catch (Throwable $e) {
    $random = str_replace('.', '', uniqid('', true));
}
$newFileName = 'logo_kontingen_' . $kontingenId . '_' . $random . '.' . $extension;
$destinationAbsolute = $uploadDirAbsolute . '/' . $newFileName;
$destinationRelative = $uploadDirRelative . '/' . $newFileName;

if (!move_uploaded_file($fileTmpPath, $destinationAbsolute)) {
    mkLogoJsonError('Gagal memindahkan file ke direktori server.', 500);
}

$oldLogo = trim((string)($kontingenRow['logo_kontingen'] ?? ''));

try {
    $stmt = $pdo->prepare('UPDATE kontingen SET logo_kontingen = :logo WHERE id = :id');
    $stmt->execute([
        ':logo' => $destinationRelative,
        ':id'   => $kontingenId,
    ]);

    if ($stmt->rowCount() < 1) {
        // UPDATE dapat 0 bila nilai identik; nama random memastikan kondisi ini praktis hanya jika target hilang.
        $check = $pdo->prepare('SELECT 1 FROM kontingen WHERE id = :id LIMIT 1');
        $check->execute([':id' => $kontingenId]);
        if (!$check->fetchColumn()) {
            throw new RuntimeException('Kontingen tidak ditemukan saat penyimpanan.');
        }
    }

    // Hapus logo lama hanya SETELAH path baru berhasil tersimpan ke DB.
    if ($oldLogo !== '' && str_starts_with($oldLogo, 'uploads/logo/')) {
        $oldAbsolute = __DIR__ . '/' . ltrim($oldLogo, '/');
        if ($oldAbsolute !== $destinationAbsolute && is_file($oldAbsolute)) {
            @unlink($oldAbsolute);
        }
    }

    echo json_encode([
        'status'    => 'success',
        'message'   => 'Logo kontingen berhasil diunggah dan diperbarui.',
        'file_path' => $destinationRelative,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    if (is_file($destinationAbsolute)) {
        @unlink($destinationAbsolute);
    }
    mkLogoJsonError('Gagal memperbarui logo Kontingen.', 500);
}
