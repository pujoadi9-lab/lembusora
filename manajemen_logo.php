<?php
// manajemen_logo.php
// MASS KENSHI - Manajemen Logo V80 Safe Guard
require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function mlaCsrfValid(): bool {
    $s = (string)($_SESSION['csrf_token'] ?? '');
    $i = (string)($_POST['csrf_token'] ?? '');
    return $s !== '' && $i !== '' && hash_equals($s, $i);
}

function mlaRotateCsrf(): void {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function mlaRedirect(string $message, string $type = 'error'): never {
    $_SESSION['notif_pesan'] = $message;
    $_SESSION['notif_tipe'] = $type;
    header('Location: manajemen_logo.php');
    exit;
}

// ============================================================
// LOGO LAPORAN AKHIR - SAFE GUARD V80
// ============================================================
function mlaLogoAkhirSafeDelete(string $relPath): void {
    $relPath = str_replace('\\', '/', trim($relPath));
    if (!preg_match('~^assets/img/logo_laporan_akhir_[A-Za-z0-9._-]+\.(?:png|jpe?g)$~i', $relPath)) return;

    $root = realpath(__DIR__ . '/assets/img');
    $file = realpath(__DIR__ . '/' . $relPath);
    if (!$root || !$file || !is_file($file)) return;

    $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (str_starts_with($file, $prefix)) {
        @unlink($file);
    }
}

function mlaValidateLogoAkhir(array $file): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran file melewati batas upload server.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran file terlalu besar.',
            UPLOAD_ERR_PARTIAL    => 'Upload file terputus sebelum selesai.',
            UPLOAD_ERR_NO_FILE    => 'File logo belum dipilih.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary upload server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Server gagal menulis file.',
            UPLOAD_ERR_EXTENSION  => 'Upload dihentikan oleh ekstensi PHP.',
        ];
        throw new InvalidArgumentException($map[$err] ?? 'Upload logo gagal.');
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) throw new InvalidArgumentException('File logo kosong atau tidak valid.');
    if ($size > 500 * 1024) throw new InvalidArgumentException('Ukuran Logo Laporan Akhir maksimal 500 KB.');

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['png','jpg','jpeg'], true)) {
        throw new InvalidArgumentException('Format Logo Laporan Akhir harus PNG, JPG, atau JPEG.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new InvalidArgumentException('File upload tidak dikenali sebagai upload yang valid.');
    }

    $info = @getimagesize($tmp);
    $type = (int)($info[2] ?? 0);
    if (!$info || !in_array($type, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
        throw new InvalidArgumentException('Isi file bukan gambar PNG/JPG yang valid.');
    }
    if ($ext === 'png' && $type !== IMAGETYPE_PNG) {
        throw new InvalidArgumentException('Ekstensi PNG tidak sesuai dengan isi file.');
    }
    if (in_array($ext, ['jpg','jpeg'], true) && $type !== IMAGETYPE_JPEG) {
        throw new InvalidArgumentException('Ekstensi JPG/JPEG tidak sesuai dengan isi file.');
    }

    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = strtolower((string)finfo_file($fi, $tmp));
            finfo_close($fi);
            if ($mime !== '' && !in_array($mime, ['image/png','image/jpeg'], true)) {
                throw new InvalidArgumentException('MIME Logo Laporan Akhir tidak valid.');
            }
        }
    }

    return [$tmp, $ext];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array((string)($_POST['action'] ?? ''), ['upload_logo_laporan_akhir','hapus_logo_laporan_akhir'], true)) {
    try {
        if (!mlaCsrfValid()) {
            throw new InvalidArgumentException('Token keamanan tidak valid. Muat ulang halaman.');
        }

        $actionLogoAkhir = (string)($_POST['action'] ?? '');
        $stOld = $pdo->prepare("SELECT id, file_path FROM pengaturan_logo WHERE logo_key='logo_laporan_akhir' ORDER BY id DESC LIMIT 1");
        $stOld->execute();
        $old = $stOld->fetch(PDO::FETCH_ASSOC) ?: [];
        $oldPath = trim((string)($old['file_path'] ?? ''));

        if ($actionLogoAkhir === 'hapus_logo_laporan_akhir') {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("DELETE FROM pengaturan_logo WHERE logo_key='logo_laporan_akhir'")->execute();
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            if ($oldPath !== '') mlaLogoAkhirSafeDelete($oldPath);
            mlaRotateCsrf();
            mlaRedirect('Logo Laporan Akhir berhasil dihapus.', 'sukses');
        }

        if (!isset($_FILES['file_logo_laporan_akhir']) || !is_array($_FILES['file_logo_laporan_akhir'])) {
            throw new InvalidArgumentException('File Logo Laporan Akhir belum dipilih.');
        }
        [$tmp, $ext] = mlaValidateLogoAkhir($_FILES['file_logo_laporan_akhir']);

        $uploadDir = __DIR__ . '/assets/img';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('Folder assets/img tidak dapat dibuat.');
        }

        $filename = 'logo_laporan_akhir_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 12) . '.' . $ext;
        $dest = $uploadDir . '/' . $filename;
        $rel = 'assets/img/' . $filename;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('Logo Laporan Akhir gagal disimpan.');
        }

        try {
            $pdo->beginTransaction();
            $stLock = $pdo->prepare("SELECT id, file_path FROM pengaturan_logo WHERE logo_key='logo_laporan_akhir' ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $stLock->execute();
            $lockedOld = $stLock->fetch(PDO::FETCH_ASSOC) ?: [];
            $oldPath = trim((string)($lockedOld['file_path'] ?? $oldPath));

            if (!empty($lockedOld['id'])) {
                $pdo->prepare("UPDATE pengaturan_logo SET file_path=?, nama_logo='Logo Laporan Akhir', updated_at=CURRENT_TIMESTAMP WHERE id=?")
                    ->execute([$rel, (int)$lockedOld['id']]);
                $pdo->prepare("DELETE FROM pengaturan_logo WHERE logo_key='logo_laporan_akhir' AND id<>?")
                    ->execute([(int)$lockedOld['id']]);
            } else {
                $pdo->prepare("INSERT INTO pengaturan_logo (logo_key,file_path,nama_logo) VALUES ('logo_laporan_akhir',?,'Logo Laporan Akhir')")
                    ->execute([$rel]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            @unlink($dest);
            throw $e;
        }

        if ($oldPath !== '' && $oldPath !== $rel) mlaLogoAkhirSafeDelete($oldPath);
        mlaRotateCsrf();
        mlaRedirect('Logo Laporan Akhir berhasil diupload dan disimpan.', 'sukses');

    } catch (InvalidArgumentException $e) {
        mlaRedirect($e->getMessage(), 'error');
    } catch (Throwable $e) {
        error_log('MassKenshi V80 logo laporan akhir: ' . $e->getMessage());
        mlaRedirect('Gagal menyimpan Logo Laporan Akhir. Silakan coba lagi atau periksa log server.', 'error');
    }
}

// ============================================================
// VIDEO STANDBY TV - SAFE GUARD V80
// ============================================================
function phpIniBytes(string $value): int {
    $value = trim($value);
    if ($value === '') return 0;
    $last = strtolower(substr($value, -1));
    $n = (float)$value;
    switch ($last) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return (int)round($n);
}

function standbySettingGet(PDO $pdo, string $key, string $default = ''): string {
    try {
        $st = $pdo->prepare('SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? LIMIT 1');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : trim((string)$v);
    } catch (Throwable $e) {
        return $default;
    }
}

function standbySettingSet(PDO $pdo, string $key, string $value): void {
    $st = $pdo->prepare('INSERT INTO pengaturan_sistem (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    $st->execute([$key, $value]);
}

function standbyVideoDeleteIfSafe(string $relPath): void {
    $relPath = str_replace('\\', '/', trim($relPath));
    if (!preg_match('~^uploads/standby/standby_[A-Za-z0-9._-]+\.(?:mp4|webm)$~i', $relPath)) return;

    $root = realpath(__DIR__ . '/uploads/standby');
    $file = realpath(__DIR__ . '/' . $relPath);
    if (!$root || !$file || !is_file($file)) return;

    $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (str_starts_with($file, $prefix)) {
        @unlink($file);
    }
}

function standbyVideoSignatureValid(string $path, string $ext): bool {
    $fh = @fopen($path, 'rb');
    if (!$fh) return false;
    $head = (string)fread($fh, 64);
    fclose($fh);

    if ($ext === 'webm') {
        return strlen($head) >= 4 && substr($head, 0, 4) === "\x1A\x45\xDF\xA3";
    }
    if ($ext === 'mp4') {
        return strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp';
    }
    return false;
}

function standbyValidateVideoFile(string $path, string $ext): void {
    if (!in_array($ext, ['mp4','webm'], true)) {
        throw new InvalidArgumentException('Format video harus MP4 atau WebM.');
    }
    if (!is_file($path) || !standbyVideoSignatureValid($path, $ext)) {
        throw new InvalidArgumentException('Isi file tidak memiliki signature video MP4/WebM yang valid.');
    }

    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = strtolower((string)finfo_file($fi, $path));
            finfo_close($fi);
            $allowed = $ext === 'webm'
                ? ['video/webm','application/octet-stream']
                : ['video/mp4','application/mp4','video/x-m4v','application/x-m4v','video/quicktime','application/octet-stream'];
            if ($mime !== '' && !in_array($mime, $allowed, true)) {
                throw new InvalidArgumentException('MIME file tidak sesuai dengan format video yang dipilih.');
            }
        }
    }
}

function standbyCleanupChunks(string $chunkRoot, int $totalChunks): void {
    for ($i = 0; $i < $totalChunks; $i++) {
        @unlink($chunkRoot . '/' . sprintf('chunk_%05d.part', $i));
    }
    @unlink($chunkRoot . '/meta.json');
    @rmdir($chunkRoot);
}

// Chunk upload agar file besar tetap dapat melalui shared hosting.
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array((string)($_POST['action'] ?? ''), ['upload_video_standby_chunk','finalize_video_standby_chunk'], true)) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        if (!mlaCsrfValid()) throw new InvalidArgumentException('Token keamanan tidak valid.');

        $uploadId = trim((string)($_POST['upload_id'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{16,80}$/', $uploadId)) {
            throw new InvalidArgumentException('Upload ID tidak valid.');
        }

        $fileName = trim((string)($_POST['file_name'] ?? ''));
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4','webm'], true)) throw new InvalidArgumentException('Format video harus MP4 atau WebM.');

        $totalSize = (int)($_POST['total_size'] ?? 0);
        $appMax = 150 * 1024 * 1024;
        if ($totalSize <= 0 || $totalSize > $appMax) throw new InvalidArgumentException('Ukuran video tidak valid atau melebihi 150 MB.');

        $chunkRoot = __DIR__ . '/uploads/standby/.chunks/' . $uploadId;
        if (!is_dir($chunkRoot) && !mkdir($chunkRoot, 0775, true) && !is_dir($chunkRoot)) {
            throw new RuntimeException('Folder sementara upload tidak dapat dibuat.');
        }

        $action = (string)$_POST['action'];
        if ($action === 'upload_video_standby_chunk') {
            $chunkIndex = (int)($_POST['chunk_index'] ?? -1);
            $totalChunks = (int)($_POST['total_chunks'] ?? 0);
            if ($chunkIndex < 0 || $totalChunks <= 0 || $chunkIndex >= $totalChunks || $totalChunks > 1000) {
                throw new InvalidArgumentException('Nomor chunk tidak valid.');
            }
            if (!isset($_FILES['chunk_file']) || !is_array($_FILES['chunk_file'])) {
                throw new InvalidArgumentException('Chunk video tidak ditemukan.');
            }

            $f = $_FILES['chunk_file'];
            if ((int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Upload chunk gagal.');
            }
            $chunkSize = (int)($f['size'] ?? 0);
            if ($chunkSize <= 0 || $chunkSize > 2 * 1024 * 1024) {
                throw new InvalidArgumentException('Ukuran chunk tidak valid.');
            }
            $tmp = (string)($f['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                throw new InvalidArgumentException('Chunk bukan file upload yang valid.');
            }

            $metaPath = $chunkRoot . '/meta.json';
            $meta = [
                'file_name'=>$fileName,
                'ext'=>$ext,
                'total_size'=>$totalSize,
                'total_chunks'=>$totalChunks,
                'updated_at'=>time(),
            ];
            if (is_file($metaPath)) {
                $oldMeta = json_decode((string)file_get_contents($metaPath), true);
                if (!is_array($oldMeta)
                    || (string)($oldMeta['file_name'] ?? '') !== $fileName
                    || (string)($oldMeta['ext'] ?? '') !== $ext
                    || (int)($oldMeta['total_size'] ?? 0) !== $totalSize
                    || (int)($oldMeta['total_chunks'] ?? 0) !== $totalChunks) {
                    throw new InvalidArgumentException('Metadata upload berubah di tengah proses. Mulai upload ulang.');
                }
            }
            if (file_put_contents($metaPath, json_encode($meta, JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
                throw new RuntimeException('Metadata upload tidak dapat disimpan.');
            }

            $chunkPath = $chunkRoot . '/' . sprintf('chunk_%05d.part', $chunkIndex);
            if (!move_uploaded_file($tmp, $chunkPath)) {
                throw new RuntimeException('Gagal menyimpan chunk video.');
            }

            echo json_encode(['status'=>'success','chunk_index'=>$chunkIndex,'total_chunks'=>$totalChunks], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            exit;
        }

        $metaPath = $chunkRoot . '/meta.json';
        if (!is_file($metaPath)) throw new InvalidArgumentException('Metadata upload tidak ditemukan.');
        $meta = json_decode((string)file_get_contents($metaPath), true);
        if (!is_array($meta)) throw new InvalidArgumentException('Metadata upload rusak.');

        $totalChunks = (int)($meta['total_chunks'] ?? 0);
        if ($totalChunks <= 0
            || (int)($meta['total_size'] ?? 0) !== $totalSize
            || (string)($meta['file_name'] ?? '') !== $fileName
            || (string)($meta['ext'] ?? '') !== $ext) {
            throw new InvalidArgumentException('Metadata upload tidak konsisten.');
        }

        $uploadDir = __DIR__ . '/uploads/standby';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('Folder uploads/standby tidak dapat dibuat.');
        }

        $filename = 'standby_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 12) . '.' . $ext;
        $dest = $uploadDir . '/' . $filename;
        $out = fopen($dest, 'xb');
        if (!$out) throw new RuntimeException('File video tujuan tidak dapat dibuat.');

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $part = $chunkRoot . '/' . sprintf('chunk_%05d.part', $i);
                if (!is_file($part)) throw new InvalidArgumentException('Chunk video belum lengkap.');
                $in = fopen($part, 'rb');
                if (!$in) throw new RuntimeException('Chunk video tidak dapat dibaca.');
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
        } finally {
            fclose($out);
        }

        clearstatcache(true, $dest);
        $finalSize = is_file($dest) ? (int)filesize($dest) : 0;
        if ($finalSize !== $totalSize) {
            @unlink($dest);
            throw new InvalidArgumentException('Ukuran file akhir tidak sesuai. Upload dibatalkan.');
        }
        try {
            standbyValidateVideoFile($dest, $ext);
        } catch (Throwable $e) {
            @unlink($dest);
            throw $e;
        }

        $oldPath = standbySettingGet($pdo, 'standby_video_path', '');
        $newPath = 'uploads/standby/' . $filename;
        try {
            $pdo->beginTransaction();
            standbySettingSet($pdo, 'standby_video_path', $newPath);
            standbySettingSet($pdo, 'standby_video_enabled', '1');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            @unlink($dest);
            throw $e;
        }

        if ($oldPath !== '' && $oldPath !== $newPath) standbyVideoDeleteIfSafe($oldPath);
        standbyCleanupChunks($chunkRoot, $totalChunks);
        mlaRotateCsrf();

        echo json_encode([
            'status'=>'success',
            'message'=>'Video standby berhasil diupload dan diaktifkan.',
            'file_path'=>$newPath,
            'size'=>$finalSize,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

    } catch (InvalidArgumentException $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        error_log('MassKenshi V80 chunk video standby: ' . $e->getMessage());
        echo json_encode(['status'=>'error','message'=>'Upload video gagal diproses server. Silakan coba lagi.'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array((string)($_POST['action'] ?? ''), ['simpan_video_standby','hapus_video_standby'], true)) {
    $newFileToCleanup = '';
    try {
        if (!mlaCsrfValid()) throw new InvalidArgumentException('Token keamanan tidak valid. Muat ulang halaman.');

        $action = (string)($_POST['action'] ?? '');
        $oldPath = standbySettingGet($pdo, 'standby_video_path', '');

        if ($action === 'hapus_video_standby') {
            $pdo->beginTransaction();
            try {
                standbySettingSet($pdo, 'standby_video_path', '');
                standbySettingSet($pdo, 'standby_video_enabled', '0');
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            if ($oldPath !== '') standbyVideoDeleteIfSafe($oldPath);
            mlaRotateCsrf();
            mlaRedirect('Video standby berhasil dihapus. Layar TV kembali memakai branding logo.', 'sukses');
        }

        $mode = strtolower(trim((string)($_POST['standby_mode'] ?? 'logo')));
        if (!in_array($mode, ['logo','video'], true)) $mode = 'logo';

        $newPath = $oldPath;
        $hasUpload = isset($_FILES['video_standby'])
            && is_array($_FILES['video_standby'])
            && (int)($_FILES['video_standby']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($hasUpload) {
            $file = $_FILES['video_standby'];
            $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($err !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Upload video gagal atau terputus.');

            $size = (int)($file['size'] ?? 0);
            if ($size <= 0 || $size > 150 * 1024 * 1024) throw new InvalidArgumentException('Ukuran video harus 1 byte sampai maksimal 150 MB.');

            $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($ext, ['mp4','webm'], true)) throw new InvalidArgumentException('Format video harus MP4 atau WebM.');

            $tmp = (string)($file['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) throw new InvalidArgumentException('File video bukan upload yang valid.');
            standbyValidateVideoFile($tmp, $ext);

            $uploadDir = __DIR__ . '/uploads/standby';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                throw new RuntimeException('Folder uploads/standby tidak dapat dibuat.');
            }

            $filename = 'standby_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 12) . '.' . $ext;
            $dest = $uploadDir . '/' . $filename;
            if (!move_uploaded_file($tmp, $dest)) throw new RuntimeException('Video gagal disimpan ke server.');
            $newFileToCleanup = $dest;
            $newPath = 'uploads/standby/' . $filename;
            $mode = 'video';
        }

        if ($mode === 'video' && ($newPath === '' || !is_file(__DIR__ . '/' . ltrim($newPath, '/')))) {
            throw new InvalidArgumentException('Mode Video belum dapat diaktifkan karena belum ada file video standby.');
        }

        try {
            $pdo->beginTransaction();
            if ($hasUpload) standbySettingSet($pdo, 'standby_video_path', $newPath);
            standbySettingSet($pdo, 'standby_video_enabled', $mode === 'video' ? '1' : '0');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($newFileToCleanup !== '') @unlink($newFileToCleanup);
            throw $e;
        }

        if ($hasUpload && $oldPath !== '' && $oldPath !== $newPath) standbyVideoDeleteIfSafe($oldPath);
        mlaRotateCsrf();
        mlaRedirect($mode === 'video'
            ? 'Video standby berhasil disimpan dan DIAKTIFKAN untuk Layar TV.'
            : 'Mode standby Logo/Branding berhasil diaktifkan.', 'sukses');

    } catch (InvalidArgumentException $e) {
        if ($newFileToCleanup !== '' && is_file($newFileToCleanup)) @unlink($newFileToCleanup);
        mlaRedirect($e->getMessage(), 'error');
    } catch (Throwable $e) {
        if ($newFileToCleanup !== '' && is_file($newFileToCleanup)) @unlink($newFileToCleanup);
        error_log('MassKenshi V80 media standby: ' . $e->getMessage());
        mlaRedirect('Gagal menyimpan media standby. Silakan coba lagi atau periksa log server.', 'error');
    }
}

try {
    $stmt_logo = $pdo->prepare("SELECT * FROM pengaturan_logo WHERE logo_key = 'logo_kejuaraan' LIMIT 1");
    $stmt_logo->execute();
    $logo_data = $stmt_logo->fetch(PDO::FETCH_ASSOC);

    $stmt_penyelenggara = $pdo->prepare("SELECT * FROM pengaturan_logo WHERE logo_key = 'logo_penyelenggara' LIMIT 1");
    $stmt_penyelenggara->execute();
    $penyelenggara_data = $stmt_penyelenggara->fetch(PDO::FETCH_ASSOC);

    $stmt_laporan_akhir = $pdo->prepare("SELECT * FROM pengaturan_logo WHERE logo_key = 'logo_laporan_akhir' ORDER BY id DESC LIMIT 1");
    $stmt_laporan_akhir->execute();
    $laporan_akhir_logo_data = $stmt_laporan_akhir->fetch(PDO::FETCH_ASSOC) ?: [
        'logo_key' => 'logo_laporan_akhir',
        'nama_logo' => 'Logo Laporan Akhir',
        'file_path' => ''
    ];

    $stmt_nama = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key = 'nama_kejuaraan' LIMIT 1");
    $stmt_nama->execute();
    $nama_kejuaraan = $stmt_nama->fetchColumn() ?: "Piala Tugu Muda Cup 2026\nShorinji Kempo Championship";

    $video_standby_path = standbySettingGet($pdo, 'standby_video_path', '');
    $video_standby_enabled = standbySettingGet($pdo, 'standby_video_enabled', '0') === '1';
    if ($video_standby_path !== '' && !is_file(__DIR__ . '/' . ltrim($video_standby_path, '/'))) {
        $video_standby_path = '';
        $video_standby_enabled = false;
    }

} catch (PDOException $e) {
    $logo_data = ['logo_key' => 'logo_kejuaraan', 'nama_logo' => 'Logo Resmi Kejuaraan', 'file_path' => 'assets/img/logo_default_kejuaraan.png'];
    $penyelenggara_data = ['logo_key' => 'logo_penyelenggara', 'nama_logo' => 'Logo Penyelenggara', 'file_path' => 'assets/img/logo_default_penyelenggara.png'];
    $laporan_akhir_logo_data = ['logo_key' => 'logo_laporan_akhir', 'nama_logo' => 'Logo Laporan Akhir', 'file_path' => ''];
    $nama_kejuaraan = "Piala Tugu Muda Cup 2026\nShorinji Kempo Championship";
    $video_standby_path = '';
    $video_standby_enabled = false;
}

$server_upload_limit = (string)ini_get('upload_max_filesize');
$server_post_limit = (string)ini_get('post_max_size');
$server_upload_limit_bytes = phpIniBytes($server_upload_limit);
$server_post_limit_bytes = phpIniBytes($server_post_limit);
$server_effective_limit_bytes = 0;
if ($server_upload_limit_bytes > 0 && $server_post_limit_bytes > 0) {
    $server_effective_limit_bytes = min($server_upload_limit_bytes, $server_post_limit_bytes);
} else {
    $server_effective_limit_bytes = max($server_upload_limit_bytes, $server_post_limit_bytes);
}
$video_standby_size_mb = 0;
if (!empty($video_standby_path) && is_file(__DIR__ . '/' . ltrim($video_standby_path, '/'))) {
    $video_standby_size_mb = round(filesize(__DIR__ . '/' . ltrim($video_standby_path, '/')) / 1048576, 1);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Logo, Media & Backup Sistem - Panitia Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        adminbg: '#0f172a', cardbg: '#1e293b', inputbg: '#0f172a',
                        bordergray: '#334155', kempo_red: '#b91c1c', kempo_red_hover: '#991b1b'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-adminbg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">

    <!-- MOBILE HEADER NAVBAR -->
    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-adminbg border border-bordergray">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-bold text-white text-sm tracking-wide">LOGO & SISTEM</span>
        </div>
        <div class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full">
            PANITIA
        </div>
    </header>

    <!-- SIDEBAR WRAPPER (Responsive Drawer) -->
    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">
        <?php include 'sidebar.php'; ?>
    </div>

    <!-- BACKDROP OVERLAY -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 md:space-y-8 w-full max-w-full">

        <div class="flex justify-between items-center border-b border-bordergray pb-6">
            <div>
                <h1 class="text-xl sm:text-2xl font-black text-white tracking-wide">Manajemen Logo, Media & Backup Sistem</h1>
                <p class="text-gray-400 text-xs mt-1">Perbarui logo resmi, Logo Laporan Akhir, nama kejuaraan, media video standby Layar TV, serta lakukan pencadangan dan pemulihan data kejuaraan.</p>
            </div>
        </div>

        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium border <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
            </div>
            <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 md:gap-8">

            <!-- KARTU 1: LOGO RESMI KEJUARAAN -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-6">
                <div class="space-y-4">
                    <div class="flex justify-between items-start border-b border-bordergray pb-3">
                        <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest">Logo Resmi Kejuaraan</h3>
                        <span class="text-[10px] font-mono text-gray-500 bg-inputbg px-2 py-0.5 rounded border border-bordergray">logo_kejuaraan</span>
                    </div>
                    <div class="h-40 bg-inputbg border border-bordergray rounded-xl flex items-center justify-center p-4">
                        <?php if (!empty($logo_data['file_path']) && file_exists($logo_data['file_path'])): ?>
                            <img src="<?= htmlspecialchars($logo_data['file_path']); ?>?t=<?= time(); ?>" alt="Logo" class="max-h-full max-w-full object-contain">
                        <?php else: ?>
                            <span class="text-xs text-gray-500 italic">Belum ada berkas logo</span>
                        <?php endif; ?>
                    </div>
                </div>

                <form action="proses_manajemen_logo.php" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4 border-t border-bordergray">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="perbarui_logo">
                    <input type="hidden" name="logo_key" value="logo_kejuaraan">
                    <div>
                        <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Ganti Berkas (PNG/JPG, Maks 500KB)</label>
                        <input type="file" name="file_logo" accept=".png, .jpg, .jpeg" required class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-gray-800 file:text-white hover:file:bg-gray-700 cursor-pointer">
                    </div>
                    <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-red-900/30 uppercase tracking-wider cursor-pointer">
                        Perbarui Logo Kejuaraan
                    </button>
                </form>
            </div>

            <!-- KARTU 2: LOGO PENYELENGGARA -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-6">
                <div class="space-y-4">
                    <div class="flex justify-between items-start border-b border-bordergray pb-3">
                        <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest">Logo Penyelenggara</h3>
                        <span class="text-[10px] font-mono text-gray-500 bg-inputbg px-2 py-0.5 rounded border border-bordergray">logo_penyelenggara</span>
                    </div>
                    <div class="h-40 bg-inputbg border border-bordergray rounded-xl flex items-center justify-center p-4">
                        <?php if (!empty($penyelenggara_data['file_path']) && file_exists($penyelenggara_data['file_path'])): ?>
                            <img src="<?= htmlspecialchars($penyelenggara_data['file_path']); ?>?t=<?= time(); ?>" alt="Logo Penyelenggara" class="max-h-full max-w-full object-contain">
                        <?php else: ?>
                            <span class="text-xs text-gray-500 italic">Belum ada berkas logo penyelenggara</span>
                        <?php endif; ?>
                    </div>
                </div>

                <form action="proses_manajemen_logo.php" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4 border-t border-bordergray">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="perbarui_logo">
                    <input type="hidden" name="logo_key" value="logo_penyelenggara">
                    <div>
                        <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Ganti Berkas (PNG/JPG, Maks 500KB)</label>
                        <input type="file" name="file_logo" accept=".png, .jpg, .jpeg" required class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-gray-800 file:text-white hover:file:bg-gray-700 cursor-pointer">
                    </div>
                    <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-red-900/30 uppercase tracking-wider cursor-pointer">
                        Perbarui Logo Penyelenggara
                    </button>
                </form>
            </div>

            <!-- KARTU 3: LOGO LAPORAN AKHIR -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-6">
                <div class="space-y-4">
                    <div class="flex justify-between items-start gap-3 border-b border-bordergray pb-3">
                        <div>
                            <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest">Logo Laporan Akhir</h3>
                            <p class="text-[10px] text-gray-500 mt-1">Logo khusus untuk identitas/cover laporan akhir kejuaraan.</p>
                        </div>
                        <span class="text-[10px] font-mono text-cyan-400 bg-cyan-950/30 px-2 py-0.5 rounded border border-cyan-900/60">logo_laporan_akhir</span>
                    </div>

                    <div class="h-40 bg-inputbg border border-bordergray rounded-xl flex items-center justify-center p-4">
                        <?php
                        $logo_laporan_akhir_path = trim((string)($laporan_akhir_logo_data['file_path'] ?? ''));
                        if ($logo_laporan_akhir_path !== '' && is_file(__DIR__ . '/' . ltrim($logo_laporan_akhir_path, '/'))):
                        ?>
                            <img src="<?= htmlspecialchars($logo_laporan_akhir_path); ?>?t=<?= time(); ?>" alt="Logo Laporan Akhir" class="max-h-full max-w-full object-contain">
                        <?php else: ?>
                            <div class="text-center">
                                <div class="text-3xl mb-2">📄</div>
                                <span class="text-xs text-gray-500 italic">Belum ada Logo Laporan Akhir</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="rounded-xl border border-cyan-900/40 bg-cyan-950/20 px-3 py-2 text-[10px] leading-relaxed text-cyan-200">
                        Logo disimpan terpisah dari Logo Kejuaraan dan Logo Penyelenggara, sehingga tidak mengubah tampilan keduanya.
                    </div>
                </div>

                <form action="manajemen_logo.php" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4 border-t border-bordergray">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="upload_logo_laporan_akhir">
                    <div>
                        <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Upload / Ganti Logo (PNG/JPG, Maks 500KB)</label>
                        <input type="file" name="file_logo_laporan_akhir" accept=".png,.jpg,.jpeg,image/png,image/jpeg" required
                               class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-gray-800 file:text-white hover:file:bg-gray-700 cursor-pointer">
                    </div>
                    <button type="submit" class="w-full bg-cyan-700 hover:bg-cyan-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-cyan-900/30 uppercase tracking-wider cursor-pointer">
                        📤 Upload Logo Laporan Akhir
                    </button>
                </form>

                <?php if (!empty($logo_laporan_akhir_path) && is_file(__DIR__ . '/' . ltrim($logo_laporan_akhir_path, '/'))): ?>
                <form action="manajemen_logo.php" method="POST" onsubmit="return confirm('Hapus Logo Laporan Akhir yang tersimpan?');">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="hapus_logo_laporan_akhir">
                    <button type="submit" class="w-full border border-red-900/70 bg-red-950/30 hover:bg-red-950/60 text-red-300 text-xs font-bold py-3 px-4 rounded-xl uppercase tracking-wider cursor-pointer">
                        🗑 Hapus Logo Laporan Akhir
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <!-- KARTU 4: IDENTITAS NAMA KEJUARAAN -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-6">
                <div class="space-y-4">
                    <div class="flex justify-between items-start border-b border-bordergray pb-3">
                        <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest">Identitas Nama Kejuaraan & Sub Judul</h3>
                        <span class="text-[10px] font-mono text-gray-500 bg-inputbg px-2 py-0.5 rounded border border-bordergray">setting_nama</span>
                    </div>

                    <div class="p-4 bg-inputbg border border-bordergray rounded-xl space-y-2">
                        <span class="text-[10px] font-bold text-red-500 uppercase tracking-widest block">Pratinjau Tampilan Aktif</span>
                        <div class="text-sm sm:text-base font-black text-white tracking-wide whitespace-pre-line"><?= htmlspecialchars($nama_kejuaraan); ?></div>
                        <p class="text-xs text-gray-400 leading-relaxed pt-1">
                            Mendukung multi-baris (sub judul, kategori kejuaraan, atau piala bergilir).
                        </p>
                    </div>
                </div>

                <form action="proses_manajemen_logo.php" method="POST" class="space-y-4 pt-4 border-t border-bordergray">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="perbarui_nama_kejuaraan">

                    <div>
                        <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Nama Kejuaraan & Sub Judul (Bebas Huruf Besar/Kecil)</label>
                        <textarea name="nama_kejuaraan" rows="4" required placeholder="Contoh: Kejuaraan Terbuka Shorinji Kempo 2026&#10;Piala Bergilir Rektor Cup - Seri III" class="w-full bg-inputbg border border-bordergray rounded-xl p-4 text-xs sm:text-sm text-white font-bold focus:outline-none focus:border-red-500 leading-relaxed"><?= htmlspecialchars($nama_kejuaraan); ?></textarea>
                    </div>

                    <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-bold py-3.5 px-4 rounded-xl transition-colors shadow-lg shadow-red-900/30 uppercase tracking-wider cursor-pointer">
                        Simpan Nama Kejuaraan
                    </button>
                </form>
            </div>

            <!-- KARTU 5: VIDEO STANDBY LAYAR TV -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-6 lg:col-span-2">
                <div class="space-y-4">
                    <div class="flex flex-wrap justify-between items-start gap-2 border-b border-bordergray pb-3">
                        <div>
                            <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest">Video Standby Layar TV</h3>
                            <p class="text-[10px] text-gray-500 mt-1">Diputar otomatis, mute, dan loop saat Court standby. MP4 H.264 direkomendasikan.</p>
                        </div>
                        <span class="text-[10px] font-mono <?= $video_standby_enabled ? 'text-emerald-300 bg-emerald-950/40 border-emerald-900' : 'text-gray-400 bg-inputbg border-bordergray' ?> px-2 py-1 rounded border">
                            <?= $video_standby_enabled ? 'VIDEO AKTIF' : 'LOGO / BRANDING' ?>
                        </span>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="min-h-56 bg-black border border-bordergray rounded-xl overflow-hidden flex items-center justify-center">
                            <?php if (!empty($video_standby_path)): ?>
                                <video controls muted playsinline preload="metadata" class="w-full max-h-[360px] bg-black">
                                    <source src="<?= htmlspecialchars($video_standby_path) ?>?t=<?= time() ?>">
                                    Browser tidak mendukung preview video.
                                </video>
                            <?php else: ?>
                                <div class="text-center px-5 py-8">
                                    <div class="text-4xl mb-3">🎬</div>
                                    <div class="text-xs font-bold text-gray-400 uppercase">Belum ada video standby</div>
                                    <div class="text-[10px] text-gray-600 mt-1">Jika mode Video gagal dimuat, Layar TV otomatis kembali ke branding logo.</div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="rounded-xl border border-bordergray bg-inputbg p-4 space-y-3">
                            <div>
                                <div class="text-[10px] font-black text-gray-500 uppercase tracking-wider">Status Saat Ini</div>
                                <div class="mt-1 text-sm font-black <?= $video_standby_enabled ? 'text-emerald-400' : 'text-white' ?>">
                                    <?= $video_standby_enabled ? 'VIDEO STANDBY AKTIF' : 'LOGO / BRANDING AKTIF' ?>
                                </div>
                            </div>
                            <div class="text-[11px] text-gray-400 leading-relaxed">
                                <?php if (!empty($video_standby_path)): ?>
                                    File: <span class="font-mono text-gray-300 break-all"><?= htmlspecialchars($video_standby_path) ?></span><br>
                                    Ukuran: <b class="text-gray-300"><?= number_format($video_standby_size_mb, 1) ?> MB</b>
                                <?php else: ?>
                                    Belum ada file video tersimpan.
                                <?php endif; ?>
                            </div>
                            <div class="rounded-lg border border-amber-900/50 bg-amber-950/20 px-3 py-2 text-[10px] leading-relaxed text-amber-300">
                                Batas aplikasi: <b>150 MB</b>. Server: upload_max_filesize <b><?= htmlspecialchars($server_upload_limit) ?></b>, post_max_size <b><?= htmlspecialchars($server_post_limit) ?></b>.<br>
                                <span class="text-emerald-300">V4 memakai chunk upload dan menerima MIME keluarga MP4/M4V. Beberapa file .mp4 memang dibaca server sebagai video/x-m4v walaupun tetap dapat diputar sebagai MP4.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <form id="standby-video-form" action="manajemen_logo.php" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4 border-t border-bordergray">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="simpan_video_standby">

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Upload / Ganti Video</label>
                            <input type="file" name="video_standby" accept=".mp4,.webm,video/mp4,video/webm"
                                   class="w-full text-xs text-gray-400 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-gray-800 file:text-white hover:file:bg-gray-700 cursor-pointer">
                            <div class="mt-2 text-[10px] text-emerald-500/80">Upload video baru akan otomatis mengaktifkan mode VIDEO. Kosongkan jika hanya ingin mengganti mode.</div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Tampilan Saat Standby</label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="cursor-pointer rounded-xl border border-bordergray bg-inputbg px-3 py-3 flex items-center gap-2">
                                    <input type="radio" name="standby_mode" value="logo" <?= !$video_standby_enabled ? 'checked' : '' ?> class="accent-red-600">
                                    <span class="text-xs font-bold text-white">🖼️ Logo / Branding</span>
                                </label>
                                <label class="cursor-pointer rounded-xl border border-bordergray bg-inputbg px-3 py-3 flex items-center gap-2">
                                    <input type="radio" name="standby_mode" value="video" <?= $video_standby_enabled ? 'checked' : '' ?> class="accent-emerald-600">
                                    <span class="text-xs font-bold text-white">🎬 Video</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div id="standby-upload-progress-wrap" class="hidden rounded-xl border border-sky-900/60 bg-sky-950/20 p-3">
                        <div class="flex items-center justify-between gap-3 mb-2">
                            <div id="standby-upload-status" class="text-[10px] font-black uppercase tracking-wider text-sky-300">Menyiapkan upload...</div>
                            <div id="standby-upload-percent" class="text-[10px] font-black text-white">0%</div>
                        </div>
                        <div class="h-2.5 overflow-hidden rounded-full bg-slate-800">
                            <div id="standby-upload-bar" class="h-full w-0 rounded-full bg-sky-500 transition-all duration-200"></div>
                        </div>
                        <div class="mt-2 text-[9px] leading-relaxed text-slate-500">
                            Upload menggunakan potongan kecil agar tetap bekerja walaupun <code>upload_max_filesize</code> server rendah.
                        </div>
                    </div>

                    <button type="submit" class="w-full bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold py-3.5 px-4 rounded-xl transition-colors shadow-lg shadow-emerald-900/30 uppercase tracking-wider cursor-pointer">
                        🎬 Upload / Simpan & Aktifkan Standby
                    </button>
                </form>

                <?php if (!empty($video_standby_path)): ?>
                <form action="manajemen_logo.php" method="POST" onsubmit="return confirm('Hapus video standby? Layar TV akan kembali menggunakan logo/branding.');">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="hapus_video_standby">
                    <button type="submit" class="w-full border border-red-900/70 bg-red-950/30 hover:bg-red-950/60 text-red-300 text-xs font-bold py-3 px-4 rounded-xl uppercase tracking-wider cursor-pointer">
                        🗑 Hapus Video Standby
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <!-- KARTU 6: BACKUP & RESTORE SISTEM -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-6">
                <div class="space-y-4">
                    <div class="flex justify-between items-start border-b border-bordergray pb-3">
                        <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest">Backup & Restore Sistem</h3>
                        <span class="text-[10px] font-mono text-emerald-400 bg-emerald-950/40 px-2 py-0.5 rounded border border-emerald-900">JSON Format</span>
                    </div>
                    <p class="text-xs text-gray-400 leading-relaxed">
                        Unduh seluruh basis data kejuaraan sebagai berkas cadangan JSON, atau pulihkan kembali data sistem dari berkas cadangan sebelumnya.
                    </p>
                    <div class="pt-2">
                        <a href="proses_backup_restore.php?action=backup&csrf_token=<?= $_SESSION['csrf_token']; ?>" class="block w-full text-center bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold py-3.5 px-4 rounded-xl transition-colors shadow-lg shadow-emerald-900/30 uppercase tracking-wider">
                            📥 Download Backup Data (.json)
                        </a>
                    </div>
                </div>

                <form action="proses_backup_restore.php" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4 border-t border-bordergray" onsubmit="return confirm('PERINGATAN: Memulihkan data (Restore) akan mengganti data sistem saat ini. Lanjutkan?');">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="restore">
                    <div>
                        <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Unggah Berkas Backup (.json)</label>
                        <input type="file" name="file_backup" accept=".json" required class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-gray-800 file:text-white hover:file:bg-gray-700 cursor-pointer">
                    </div>
                    <button type="submit" class="w-full bg-amber-700 hover:bg-amber-600 text-white text-xs font-bold py-3.5 px-4 rounded-xl transition-colors shadow-lg shadow-amber-900/30 uppercase tracking-wider cursor-pointer">
                        🔄 Restore / Pulihkan Data
                    </button>
                </form>
            </div>

        </div>

    </main>

    <!-- VIDEO STANDBY CHUNK UPLOADER V3 -->
    <script>
    (function () {
        const form = document.getElementById('standby-video-form');
        if (!form) return;

        const fileInput = form.querySelector('input[name="video_standby"]');
        const modeInputs = form.querySelectorAll('input[name="standby_mode"]');
        const progressWrap = document.getElementById('standby-upload-progress-wrap');
        const progressBar = document.getElementById('standby-upload-bar');
        const progressPct = document.getElementById('standby-upload-percent');
        const progressStatus = document.getElementById('standby-upload-status');
        const submitBtn = form.querySelector('button[type="submit"]');

        // 512 KB aman untuk kebanyakan hosting bahkan bila upload_max_filesize hanya 1M/2M.
        const CHUNK_SIZE = 512 * 1024;
        const APP_MAX = 150 * 1024 * 1024;

        function setProgress(percent, label) {
            const p = Math.max(0, Math.min(100, Math.round(percent)));
            if (progressWrap) progressWrap.classList.remove('hidden');
            if (progressBar) progressBar.style.width = p + '%';
            if (progressPct) progressPct.textContent = p + '%';
            if (progressStatus && label) progressStatus.textContent = label;
        }

        function randomUploadId() {
            if (window.crypto && crypto.getRandomValues) {
                const a = new Uint8Array(16);
                crypto.getRandomValues(a);
                return Array.from(a).map(b => b.toString(16).padStart(2,'0')).join('');
            }
            return 'u' + Date.now().toString(36) + Math.random().toString(36).slice(2,20);
        }

        async function postChunk(url, fd) {
            const res = await fetch(url, {
                method: 'POST',
                body: fd,
                cache: 'no-store',
                credentials: 'same-origin'
            });
            const text = await res.text();
            let data = null;
            try { data = JSON.parse(text); }
            catch (e) { throw new Error('Respons server bukan JSON. Kemungkinan request masih terlalu besar atau diblok server.'); }

            if (!data || data.status !== 'success') {
                throw new Error((data && data.message) || 'Upload chunk gagal.');
            }
            return data;
        }

        form.addEventListener('submit', async function (e) {
            const file = fileInput && fileInput.files ? fileInput.files[0] : null;

            // Bila tidak ada file baru, biarkan submit normal untuk mengganti mode logo/video.
            if (!file) return;

            e.preventDefault();

            if (file.size <= 0) {
                alert('File video kosong/tidak valid.');
                return;
            }
            if (file.size > APP_MAX) {
                alert('Ukuran video maksimal 150 MB.');
                return;
            }

            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!['mp4','webm'].includes(ext)) {
                alert('Format video harus MP4 atau WebM.');
                return;
            }

            // Upload video baru selalu aktifkan mode VIDEO.
            modeInputs.forEach(function (r) {
                if (r.value === 'video') r.checked = true;
            });

            const csrf = form.querySelector('input[name="csrf_token"]').value;
            const uploadId = randomUploadId();
            const totalChunks = Math.ceil(file.size / CHUNK_SIZE);
            const endpoint = 'manajemen_logo.php';

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-50','cursor-not-allowed');
            }
            if (fileInput) fileInput.disabled = true;

            try {
                setProgress(0, 'Memulai upload...');

                for (let i = 0; i < totalChunks; i++) {
                    const start = i * CHUNK_SIZE;
                    const end = Math.min(file.size, start + CHUNK_SIZE);
                    const blob = file.slice(start, end);

                    const fd = new FormData();
                    fd.append('action', 'upload_video_standby_chunk');
                    fd.append('csrf_token', csrf);
                    fd.append('upload_id', uploadId);
                    fd.append('file_name', file.name);
                    fd.append('total_size', String(file.size));
                    fd.append('chunk_index', String(i));
                    fd.append('total_chunks', String(totalChunks));
                    fd.append('chunk_file', blob, 'chunk.part');

                    await postChunk(endpoint, fd);

                    const pct = ((i + 1) / totalChunks) * 92;
                    setProgress(pct, `Mengunggah bagian ${i + 1} / ${totalChunks}...`);
                }

                setProgress(95, 'Menyatukan file video...');

                const finalFd = new FormData();
                finalFd.append('action', 'finalize_video_standby_chunk');
                finalFd.append('csrf_token', csrf);
                finalFd.append('upload_id', uploadId);
                finalFd.append('file_name', file.name);
                finalFd.append('total_size', String(file.size));

                await postChunk(endpoint, finalFd);

                setProgress(100, 'Video standby berhasil diaktifkan.');
                window.setTimeout(function () {
                    window.location.href = 'manajemen_logo.php';
                }, 700);

            } catch (err) {
                setProgress(0, 'Upload gagal');
                alert('Gagal upload video standby: ' + (err && err.message ? err.message : err));
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('opacity-50','cursor-not-allowed');
                }
                if (fileInput) fileInput.disabled = false;
            }
        });
    })();
    </script>

    <!-- SCRIPT MOBILE DRAWER TOGGLE -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const menuBtn = document.getElementById('mobile-menu-btn');
            const sidebarContainer = document.getElementById('sidebar-container');
            const backdrop = document.getElementById('sidebar-backdrop');
            function toggleSidebar() {
                sidebarContainer.classList.toggle('-translate-x-full');
                backdrop.classList.toggle('hidden');
            }
            if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
            if(backdrop) backdrop.addEventListener('click', toggleSidebar);
        });
    </script>
</body>
</html>