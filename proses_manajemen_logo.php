<?php
// proses_manajemen_logo.php
// MASS KENSHI - Manajemen Logo V80 Safe Guard
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

function ml80Redirect(string $message, string $type = 'gagal'): never {
    $_SESSION['notif_pesan'] = $message;
    $_SESSION['notif_tipe'] = $type;
    header('Location: manajemen_logo.php');
    exit;
}

function ml80SafeDeleteLogo(string $relPath): void {
    $relPath = str_replace('\\', '/', trim($relPath));
    if (!preg_match('~^assets/img/(?:logo_kejuaraan|logo_penyelenggara)_[A-Za-z0-9._-]+\.(?:png|jpe?g)$~i', $relPath)) {
        return;
    }

    $root = realpath(__DIR__ . '/assets/img');
    $file = realpath(__DIR__ . '/' . $relPath);
    if (!$root || !$file || !is_file($file)) return;

    $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (str_starts_with($file, $prefix)) {
        @unlink($file);
    }
}

function ml80ValidateImageUpload(array $file, int $maxBytes = 512000): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran file melewati batas upload server.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran file terlalu besar.',
            UPLOAD_ERR_PARTIAL    => 'Upload file terputus sebelum selesai.',
            UPLOAD_ERR_NO_FILE    => 'File logo belum dipilih.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary upload server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Server gagal menulis file upload.',
            UPLOAD_ERR_EXTENSION  => 'Upload dihentikan oleh ekstensi PHP.',
        ];
        throw new InvalidArgumentException($map[$err] ?? 'Upload logo gagal.');
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) throw new InvalidArgumentException('File logo kosong atau tidak valid.');
    if ($size > $maxBytes) throw new InvalidArgumentException('Ukuran logo maksimal 500 KB.');

    $name = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
        throw new InvalidArgumentException('Format logo harus PNG, JPG, atau JPEG.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new InvalidArgumentException('File tidak dikenali sebagai upload yang valid.');
    }

    $info = @getimagesize($tmp);
    $imgType = (int)($info[2] ?? 0);
    if (!$info || !in_array($imgType, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
        throw new InvalidArgumentException('Isi file bukan gambar PNG/JPG yang valid.');
    }

    // Extension dan tipe gambar harus konsisten.
    if ($ext === 'png' && $imgType !== IMAGETYPE_PNG) {
        throw new InvalidArgumentException('Ekstensi PNG tidak sesuai dengan isi file.');
    }
    if (in_array($ext, ['jpg', 'jpeg'], true) && $imgType !== IMAGETYPE_JPEG) {
        throw new InvalidArgumentException('Ekstensi JPG/JPEG tidak sesuai dengan isi file.');
    }

    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = strtolower((string)finfo_file($fi, $tmp));
            finfo_close($fi);
            if ($mime !== '' && !in_array($mime, ['image/png', 'image/jpeg'], true)) {
                throw new InvalidArgumentException('MIME file logo tidak valid.');
            }
        }
    }

    return [$tmp, $ext];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ml80Redirect('Permintaan tidak valid. Gunakan form Manajemen Logo.', 'gagal');
}

$csrfSession = (string)($_SESSION['csrf_token'] ?? '');
$csrfInput = (string)($_POST['csrf_token'] ?? '');
if ($csrfSession === '' || $csrfInput === '' || !hash_equals($csrfSession, $csrfInput)) {
    ml80Redirect('Token keamanan tidak valid atau kedaluwarsa. Muat ulang halaman.', 'gagal');
}

$action = (string)($_POST['action'] ?? '');
if (!in_array($action, ['perbarui_logo', 'perbarui_nama_kejuaraan'], true)) {
    ml80Redirect('Aksi Manajemen Logo tidak dikenali.', 'gagal');
}

try {
    if ($action === 'perbarui_logo') {
        $logoKey = trim((string)($_POST['logo_key'] ?? ''));
        if (!in_array($logoKey, ['logo_kejuaraan', 'logo_penyelenggara'], true)) {
            throw new InvalidArgumentException('Kunci identifikasi logo tidak valid.');
        }
        if (!isset($_FILES['file_logo']) || !is_array($_FILES['file_logo'])) {
            throw new InvalidArgumentException('Silakan pilih file logo.');
        }

        [$tmp, $ext] = ml80ValidateImageUpload($_FILES['file_logo']);

        $uploadDir = __DIR__ . '/assets/img';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('Folder assets/img tidak dapat dibuat.');
        }

        $filename = $logoKey . '_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 12) . '.' . $ext;
        $absNew = $uploadDir . '/' . $filename;
        $relNew = 'assets/img/' . $filename;

        if (!move_uploaded_file($tmp, $absNew)) {
            throw new RuntimeException('File logo gagal disimpan ke server.');
        }

        $oldPath = '';
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT id, file_path FROM pengaturan_logo WHERE logo_key = ? LIMIT 1 FOR UPDATE');
            $st->execute([$logoKey]);
            $old = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $oldPath = trim((string)($old['file_path'] ?? ''));
            $nama = $logoKey === 'logo_kejuaraan' ? 'Logo Resmi Kejuaraan' : 'Logo Penyelenggara';

            if (!empty($old['id'])) {
                $up = $pdo->prepare('UPDATE pengaturan_logo SET file_path=?, nama_logo=?, updated_at=CURRENT_TIMESTAMP WHERE id=?');
                $up->execute([$relNew, $nama, (int)$old['id']]);
            } else {
                $ins = $pdo->prepare('INSERT INTO pengaturan_logo (logo_key, nama_logo, file_path) VALUES (?, ?, ?)');
                $ins->execute([$logoKey, $nama, $relNew]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            @unlink($absNew);
            throw $e;
        }

        // File lama baru dibersihkan setelah database berhasil menunjuk file baru.
        if ($oldPath !== '' && $oldPath !== $relNew && stripos($oldPath, 'default') === false) {
            ml80SafeDeleteLogo($oldPath);
        }

        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        ml80Redirect('Berkas logo berhasil diperbarui.', 'sukses');
    }

    $namaBaru = trim((string)($_POST['nama_kejuaraan'] ?? ''));
    if ($namaBaru === '') {
        throw new InvalidArgumentException('Nama kejuaraan dan sub-judul tidak boleh kosong.');
    }
    $len = function_exists('mb_strlen') ? mb_strlen($namaBaru, 'UTF-8') : strlen($namaBaru);
    if ($len > 1000) {
        throw new InvalidArgumentException('Nama kejuaraan/sub-judul terlalu panjang (maksimal 1000 karakter).');
    }

    $stmt = $pdo->prepare("INSERT INTO pengaturan_sistem (setting_key, setting_value)
                           VALUES ('nama_kejuaraan', :val)
                           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->execute([':val' => $namaBaru]);

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    ml80Redirect('Identitas nama kejuaraan dan sub-judul berhasil diperbarui.', 'sukses');

} catch (InvalidArgumentException $e) {
    ml80Redirect($e->getMessage(), 'gagal');
} catch (Throwable $e) {
    error_log('MassKenshi V80 proses_manajemen_logo: ' . $e->getMessage());
    ml80Redirect('Gagal memproses perubahan Manajemen Logo. Silakan coba lagi atau periksa log server.', 'gagal');
}
